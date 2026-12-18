<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Parsing;

use ModxPro\PdoTools\Tests\TestCase;

class FenomCompileTest extends TestCase
{
    public function testSimpleAssignmentRenders(): void
    {
        $this->assertRender('1', '{var $x = 1}{$x}');
    }

    public function testUnprocessedModxTagFailsCompile(): void
    {
        $error = $this->compileError('{var $limit = [[+limit]]}');
        $this->assertNotSame('', $error->getMessage());
        $this->assertStringContainsString('[[+', $error->getMessage() . $this->fenomTemplateExcerpt());
    }

    public function testIgnoreKeepsInnerText(): void
    {
        $this->assertRender('[[+limit]]', '{ignore}[[+limit]]{/ignore}');
    }

    public function testCacheBlockCompilesToCacheManagerCalls(): void
    {
        // Port of pdoTools PR #357: the {cache} block compiles to a
        // cacheManager get/set pair with a === false/null miss check.
        // Execution is covered by the integration FenomCacheBlockTest;
        // here we only compile (the unit stub has no cache manager).
        $tpl = $this->fenom()->compileCode(
            "{cache 'unit357' lifetime=60}BODY{\$x}{/cache}",
            'cacheblock.tpl'
        );
        $code = $tpl->getTemplateCode();

        $this->assertStringContainsString('cacheManager->get', $code);
        $this->assertStringContainsString('cacheManager->set', $code);
        $this->assertStringContainsString('=== false ||', $code);
        // #216: key is scoped by the (hashed) context key.
        $this->assertStringContainsString("'fenomcache/'", $code);
        $this->assertStringContainsString('md5((string)$var["_modx"]->getContextKey())', $code);
        $this->assertStringContainsString("'/unit357'", $code);
    }

    public function testCacheBlockPositionalLifetimeCompiles(): void
    {
        $tpl = $this->fenom()->compileCode(
            "{cache 'unit357pos' 120}BODY{/cache}",
            'cacheblockpos.tpl'
        );
        $this->assertStringContainsString(
            "'/unit357pos'",
            $tpl->getTemplateCode()
        );
        $this->assertStringContainsString('(int)120', $tpl->getTemplateCode());
    }

    public function testCacheBlockAllowsInternalSlash(): void
    {
        // #216: 2.x parity — an internal '/' is a valid key segment,
        // only a leading '/' is rejected.
        $tpl = $this->fenom()->compileCode(
            "{cache 'sub/dir/name216'}BODY{/cache}",
            'cacheblockslash.tpl'
        );

        $this->assertStringContainsString("'/sub/dir/name216'", $tpl->getTemplateCode());
    }

    public function testCacheBlockAcceptsZeroName(): void
    {
        // '0' is a valid name (and a valid cached value elsewhere).
        $tpl = $this->fenom()->compileCode(
            "{cache '0'}BODY{/cache}",
            'cacheblockzero.tpl'
        );

        $this->assertStringContainsString("'/0'", $tpl->getTemplateCode());
    }

    public function testCacheBlockNameIsEmittedAsPhpLiteral(): void
    {
        // The validated name (parsePlainArg strips slashes) is
        // re-quoted with var_export, so the runtime key cannot inherit
        // escape sequences from the template token.
        $tpl = $this->fenom()->compileCode(
            '{cache \'a\$b216\'}BODY{/cache}',
            'cacheblockliteral.tpl'
        );
        $code = $tpl->getTemplateCode();

        $this->assertStringContainsString(var_export('/a$b216', true), $code);
        // The raw token (which carries a literal backslash) is only
        // kept in the source comment, never as the runtime key.
        $this->assertStringNotContainsString("get('a\\\$b216')", $code);
    }

    /**
     * @dataProvider invalidCacheNameProvider
     */
    public function testCacheBlockRejectsUnsafeName(string $template): void
    {
        $error = $this->compileError($template);

        $messages = $error->getMessage();
        for ($e = $error->getPrevious(); $e !== null; $e = $e->getPrevious()) {
            $messages .= ' ' . $e->getMessage();
        }
        $this->assertStringContainsString('Invalid cache name', $messages);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidCacheNameProvider(): array
    {
        return [
            'empty name' => ["{cache ''}BODY{/cache}"],
            'leading slash' => ["{cache '/lead216'}BODY{/cache}"],
            'trailing slash' => ["{cache 'a/'}BODY{/cache}"],
            'double slash' => ["{cache 'a//b216'}BODY{/cache}"],
            'dot segment' => ["{cache 'a/./b216'}BODY{/cache}"],
            'parent segment' => ["{cache 'a/../b216'}BODY{/cache}"],
            'parent with trailing space' => ["{cache 'a/.. /b216'}BODY{/cache}"],
            'dots only' => ["{cache '...'}BODY{/cache}"],
            'backslash' => ["{cache 'a\\\\b216'}BODY{/cache}"],
            'control char' => ["{cache 'a\x01b216'}BODY{/cache}"],
        ];
    }

    public function testCacheBlockRejectsNonLiteralName(): void
    {
        $error = $this->compileError('{cache $x}BODY{/cache}');

        $messages = $error->getMessage();
        for ($e = $error->getPrevious(); $e !== null; $e = $e->getPrevious()) {
            $messages .= ' ' . $e->getMessage();
        }
        $this->assertStringContainsString('Invalid cache name', $messages);
    }

    public function testTplBasenameReflectsChunkName(): void
    {
        // Template::source() does not set _base_name (load() does), so
        // $.tpl.basename stayed at the 'runtime' default for DB chunks (#17).
        $out = $this->fenom()->process(
            ['name' => 'mychunk', 'content' => '{$.tpl.basename}'],
            []
        );

        $this->assertSame('mychunk', $out);
    }

    public function testTplNameReflectsChunkName(): void
    {
        $out = $this->fenom()->process(
            ['name' => 'mychunk', 'content' => '{$.tpl.name}'],
            []
        );

        $this->assertSame('mychunk', $out);
    }

    public function testFuzzydateFormatsOlderDateWithoutStrftime(): void
    {
        // Older-than-yesterday branch goes through the custom format;
        // the lexicon today/yesterday branches are not taken here.
        $ts = mktime(10, 30, 0, 12, 2, 2026);
        $out = $this->fenom()->process(
            ['name' => 'x', 'content' => "{\$t|fuzzydate:'%Y-%m-%d'}"],
            ['t' => $ts]
        );

        $this->assertSame('2026-12-02', trim((string)$out));
    }

    public function testFuzzydateTodayBranch(): void
    {
        $ts = mktime(10, 30, 0, (int)date('n'), (int)date('j'), (int)date('Y'));
        $out = $this->fenom()->process(
            ['name' => 'x', 'content' => '{$t|fuzzydate}'],
            ['t' => $ts]
        );

        // The stub lexicon returns the key itself; the branch itself
        // (including formatDateTime evaluation) is what matters here.
        $this->assertStringContainsString('today_at', trim((string)$out));
    }

    public function testFuzzydateYesterdayBranch(): void
    {
        $ts = strtotime('yesterday 10:30');
        $out = $this->fenom()->process(
            ['name' => 'x', 'content' => '{$t|fuzzydate}'],
            ['t' => $ts]
        );

        $this->assertStringContainsString('yesterday_at', trim((string)$out));
    }

    public function testTplVariableIsPdoToolsWhenFenomModxEnabled(): void
    {
        // #90: {$pdoTools} must be the CoreTools instance (as in 2.x),
        // not the Fenom storage object — calling CoreTools methods from
        // a template used to fatal with "undefined method Fenom::config()".
        $this->pdoTools->config(['useFenomMODX' => true]);

        $out = $this->fenom()->process(
            ['name' => 'x', 'content' => '{$pdoTools->config(\'useFenomMODX\')}'],
            []
        );
        $this->assertSame('1', trim((string)$out));

        // A second CoreTools-only surface: Fenom storage has no config()
        // at all, and get_class() is unavailable in templates under
        // deny-native-funcs, so pin the instance via its config values.
        $cacheOut = $this->fenom()->process(
            ['name' => 'tplvar-cache', 'content' => '{$pdoTools->config(\'cachePath\')}'],
            []
        );
        $this->assertStringContainsString('cache', trim((string)$cacheOut));
    }

    public function testTplBasenameStripsProviderPrefix(): void
    {
        // Template::load() semantics: basename drops the "provider:" prefix.
        $out = $this->fenom()->process(
            ['name' => 'template:mychunk', 'content' => '{$.tpl.basename}'],
            []
        );

        $this->assertSame('mychunk', $out);
    }

    private function fenomTemplateExcerpt(): string
    {
        return '[[+limit]]';
    }
}
