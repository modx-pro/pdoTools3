<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Parsing;

use ModxPro\PdoTools\Tests\TestCase;

class FenomErrorLogTest extends TestCase
{
    public function testProcessLogsCompileErrorWithoutChangingCacheName(): void
    {
        $chunk = [
            'content' => '{var $limit = [[+limit]]}',
            'binding' => 'modchunk',
            'origin' => '',
            'id' => 12,
            'name' => 'tpl.product.row',
            'elementName' => 'tpl.product.row',
        ];
        $out = $this->fenom()->process($chunk);

        // #196: a compile error returns the raw content (uniformly
        // with the runtime phase) instead of an empty template, and
        // the failure is not cached.
        $this->assertSame('{var $limit = [[+limit]]}', $out);
        $errorLogs = array_values(array_filter(
            $this->modx->logs,
            static fn(array $l): bool => ($l['level'] ?? null) === \MODX\Revolution\modX::LOG_LEVEL_ERROR
                && str_contains((string)($l['message'] ?? ''), 'compile error')
        ));
        $this->assertNotEmpty($errorLogs);
        $logged = (string)$errorLogs[0]['message'];
        $this->assertStringContainsString('chunk:tpl.product.row (#12)', $logged);
        $this->assertStringContainsString('cache name: modchunk/12', $logged);
        // #208: one-line summary first (label + line + short reason).
        $firstLine = explode("\n", $logged)[0];
        $this->assertStringContainsString(
            "compile error in chunk:tpl.product.row (#12) line 1: Unexpected token '+' in expression",
            $firstLine
        );
        $this->assertStringContainsString('{$limit}', $logged);
        // Not script-looking content: no {ignore} hint (#196 gate).
        $this->assertStringNotContainsString('{ignore}', $logged);
        $this->assertNull($this->pdoTools->getStore('modchunk/12', 'fenom'));
    }

    public function testCompileErrorOnScriptReturnsRawContent(): void
    {
        // #196: a Yandex-Metrika-like script trips the fenomSyntax
        // gate and dies in the tokenizer on the first non-Fenom
        // brace; the raw script must come back (logged), not ''.
        $script = "(function(m,e,t,r,i){m[i]=m[i]||function(){(m[i].a=m[i].a||[]).push(arguments)};})"
            . "(window,document,'script','x'); ym(87654321, 'init', {clickmap:true});";
        $chunk = [
            'content' => $script,
            'binding' => 'modchunk',
            'origin' => '',
            'id' => 196,
            'name' => 'tpl.metrika.196',
            'elementName' => 'tpl.metrika.196',
        ];

        $fenom = $this->fenom();
        $out = $fenom->process($chunk);

        $this->assertSame($script, $out);
        $this->assertNull($this->pdoTools->getStore('modchunk/196', 'fenom'));
        $errors = array_values(array_filter(
            $this->modx->logs,
            static fn(array $l): bool => ($l['level'] ?? null) === \MODX\Revolution\modX::LOG_LEVEL_ERROR
                && str_contains((string)($l['message'] ?? ''), 'compile error')
        ));
        $this->assertCount(1, $errors);
        $this->assertStringContainsString('{ignore}', (string)$errors[0]['message']);

        // #196: the failure is logged once per chunk per process.
        $this->assertSame($script, $fenom->process($chunk));
        $errors = array_values(array_filter(
            $this->modx->logs,
            static fn(array $l): bool => ($l['level'] ?? null) === \MODX\Revolution\modX::LOG_LEVEL_ERROR
                && str_contains((string)($l['message'] ?? ''), 'compile error')
        ));
        $this->assertCount(1, $errors);
    }

    public function testRuntimeErrorReturnsRawContent(): void
    {
        // #196 follow-up (Codecov): the fetch() catch path — a
        // template that compiles but throws at runtime degrades to
        // the raw content with a runtime-error log line.
        $content = 'RUNTIME196_BEFORE {$x|upper} RUNTIME196_AFTER';
        $out = $this->fenom()->process([
            'content' => $content,
            'binding' => 'modchunk',
            'origin' => '',
            'id' => 197,
            'name' => 'tpl.runtime.197',
            'elementName' => 'tpl.runtime.197',
        ], ['x' => []]);

        $this->assertSame($content, $out);
        $errors = array_values(array_filter(
            $this->modx->logs,
            static fn(array $l): bool => ($l['level'] ?? null) === \MODX\Revolution\modX::LOG_LEVEL_ERROR
                && str_contains((string)($l['message'] ?? ''), 'runtime error')
        ));
        $this->assertCount(1, $errors);
        // #208: runtime summary carries label + reason; the
        // runtime message has no template line, so no line segment.
        $firstLine = explode("\n", (string)$errors[0]['message'])[0];
        $this->assertStringContainsString('runtime error in chunk:tpl.runtime.197 (#197):', $firstLine);
        $this->assertStringContainsString('must be of type string', $firstLine);
        $this->assertStringNotContainsString(' line ', $firstLine);
    }

    public function testBangPrefixedModifierNamesWarnOncePerName(): void
    {
        // #134: '!' in a Fenom modifier name mimics the uncacheable
        // MODX tag but has no such effect in Fenom — warn once per
        // distinct name, keep the name itself out of the output path.
        // Distinct chunk ids: Fenom caches compiled templates per
        // chunk identity, so reusing one id would replay the first
        // compilation instead of executing each modifier call.
        $makeChunk = static fn(string $content, int $id): array => [
            'content' => $content,
            'binding' => 'modchunk',
            'origin' => '',
            'id' => $id,
            'name' => 'tpl.bang.probe' . $id,
            'elementName' => 'tpl.bang.probe' . $id,
        ];

        $this->fenom()->process($makeChunk("{'!missingSnippet134' | snippet}", 21));
        $this->fenom()->process($makeChunk("{'!missingSnippet134' | snippet}", 22));
        $this->fenom()->process($makeChunk("{'!missingChunk134' | chunk}", 23));
        $this->fenom()->process($makeChunk("{'missingSnippet134' | snippet}", 24));

        $warnings = array_values(array_filter(
            $this->modx->logs,
            static fn(array $l): bool => ($l['level'] ?? null) === \MODX\Revolution\modX::LOG_LEVEL_WARN
                && str_contains((string)($l['message'] ?? ''), "leading '!'")
        ));
        self::assertCount(2, $warnings);
        self::assertStringContainsString("'snippet': leading '!' in '!missingSnippet134'", $warnings[0]['message']);
        self::assertStringContainsString("'chunk': leading '!' in '!missingChunk134'", $warnings[1]['message']);
    }

    public function testNonStringModifierNameDoesNotWarn(): void
    {
        // #134: the guard only fires for string names; an integer
        // argument must pass through without a warning (and without
        // a TypeError from the prefix check).
        $this->fenom()->process([
            'content' => '{123 | snippet}',
            'binding' => 'modchunk',
            'origin' => '',
            'id' => 25,
            'name' => 'tpl.bang.intarg',
            'elementName' => 'tpl.bang.intarg',
        ]);

        $warnings = array_filter(
            $this->modx->logs,
            static fn(array $l): bool => ($l['level'] ?? null) === \MODX\Revolution\modX::LOG_LEVEL_WARN
                && str_contains((string)($l['message'] ?? ''), "leading '!'")
        );
        self::assertCount(0, $warnings);
    }

    public function testExactCacheEvalPathRendersCompiledTemplate(): void
    {
        // #116: with useFenomCache on, the second render in a fresh
        // process state goes through getExactCache + eval(), where the
        // compiled code expects a $fenom variable in scope.
        $this->modx->cacheManager = $this->modx->getCacheManager();
        $this->pdoTools->config(['useFenomCache' => true]);

        $chunk = [
            'content' => "Hello {'World' | upper}!",
            'binding' => 'modchunk',
            'origin' => '',
            'id' => 31,
            'name' => 'tpl.cache.eval',
            'elementName' => 'tpl.cache.eval',
        ];

        $first = $this->fenom()->process($chunk);
        self::assertStringContainsString('Hello WORLD!', (string)$first);

        // Drop the in-memory template so the next process() call must
        // take the exact-cache eval path, like a fresh request would.
        $this->pdoTools->setStore('modchunk/31', null, 'fenom');
        $second = $this->fenom()->process($chunk);

        self::assertSame($first, $second);
    }

    public function testProcessFileOriginUsesCanonicalFileLabel(): void
    {
        $file = rtrim(str_replace('\\', '/', MODX_CORE_PATH), '/') . '/elements/chunks/item.tpl';
        $this->fenom()->process([
            'content' => '{var $limit = [[+limit]]}',
            'binding' => 'modchunk',
            'origin' => 'FILE',
            'sourceFile' => $file,
            'name' => md5('@FILE item'),
        ]);

        $logged = (string)$this->modx->logs[0]['message'];
        $this->assertStringContainsString('compile error in file:core/elements/chunks/item.tpl', $logged);
        $this->assertStringNotContainsString('chunk file:', $logged);
        $firstLine = explode("\n", $logged)[0];
        $this->assertStringContainsString(
            'compile error in file:core/elements/chunks/item.tpl line 1:',
            $firstLine
        );
    }

    public function testSaveOnErrorsListsSourceDump(): void
    {
        $this->modx->config['pdotools_fenom_save_on_errors'] = true;
        $this->modx->cacheManager = $this->modx->getCacheManager();
        // #92: a custom cachePath must not leak into the reported dump
        // location: the dump lives in the fixed MODX cache section.
        $customPath = sys_get_temp_dir() . '/pdotools92-' . uniqid('', true);
        $this->pdoTools->config(['cachePath' => $customPath]);
        $this->fenom()->process([
            'content' => '{var $limit = [[+limit]]}',
            'binding' => 'modchunk',
            'origin' => 'INLINE',
            'name' => 'inline-broken',
        ]);

        $logged = (string)$this->modx->logs[0]['message'];
        $this->assertStringContainsString('compile error in inline', $logged);
        $this->assertStringContainsString('source dump:', $logged);
        $this->assertStringContainsString('core/cache/pdotools/error/modchunk/inline-broken', $logged);
        $this->assertStringNotContainsString($customPath . '/error/', $logged);
        // The dump itself is retrievable by the key the log path mirrors.
        $this->assertStringContainsString(
            '{var $limit = [[+limit]]}',
            (string)$this->pdoTools->getExactCache('error/modchunk/inline-broken')
        );

        foreach (glob($customPath . '/file/*') ?: [] as $madeFile) {
            @unlink($madeFile);
        }
        @rmdir($customPath . '/file');
        @rmdir($customPath);
    }
}
