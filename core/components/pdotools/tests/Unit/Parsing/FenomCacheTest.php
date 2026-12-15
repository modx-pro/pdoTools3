<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Parsing;

use ModxPro\PdoTools\CoreTools;
use ModxPro\PdoTools\Parsing\Fenom\Fenom;
use ModxPro\PdoTools\Tests\TestCase;

class FenomCacheTest extends TestCase
{
    private function cleanCompileDir(string $fileDir): void
    {
        if (is_dir($fileDir)) {
            foreach (glob($fileDir . '/*.php') ?: [] as $f) {
                @unlink($f);
            }
        } else {
            $this->ensureCompileDir($fileDir);
        }
    }

    private function makeFileFenom(string $cachePath, string $root): Fenom
    {
        $tools = new CoreTools($this->modx, ['useFenom' => true]);
        $tools->config([
            'useFenomCache' => true,
            'cachePath' => $cachePath,
            'elementsPath' => $root,
        ]);

        return new Fenom($this->modx, $tools);
    }

    public function testUseFenomCacheWritesAndReloadsCompileFile(): void
    {
        // Absolute cachePaths are used as given (#96); this one sits under MODX_CORE_PATH.
        $cachePath = rtrim(MODX_CORE_PATH, '/') . '/cache/pdotools-filecache';
        $fileDir = $cachePath . '/file';
        $this->cleanCompileDir($fileDir);

        $tools = new CoreTools($this->modx, ['useFenom' => true]);
        $tools->config([
            'useFenomCache' => true,
            'cachePath' => $cachePath,
        ]);

        $fenom1 = new Fenom($this->modx, $tools);
        $this->assertSame(0, $fenom1->getOptions() & \Fenom::FORCE_COMPILE);
        $this->assertSame(0, $fenom1->getOptions() & \Fenom::DISABLE_CACHE);
        $this->assertNotSame(0, $fenom1->getOptions() & \Fenom::AUTO_RELOAD);

        $this->assertSame('42', $fenom1->process('{var $x = 42}{$x}'));

        $files = glob(rtrim($fenom1->getCompileDir(null), '/') . '/*.php') ?: [];
        $this->assertNotEmpty($files, 'useFenomCache must write a compile file');

        // A fresh tools/fenom pair (no shared request store) must hit
        // the file cache written above and render the same output.
        $tools2 = new CoreTools($this->modx, ['useFenom' => true]);
        $tools2->config([
            'useFenomCache' => true,
            'cachePath' => $cachePath,
        ]);
        $fenom2 = new Fenom($this->modx, $tools2);
        $name = md5('{var $x = 42}{$x}');
        $compileFile = rtrim($fenom2->getCompileDir(null), '/') . '/' . $fenom2->getCompileName($name);
        $this->assertFileExists($compileFile);
        clearstatcache(true, $compileFile);
        $mtimeBefore = filemtime($compileFile);
        $this->assertSame('42', $fenom2->process('{var $x = 42}{$x}'));
        // A cache hit must not rewrite the file (a silent recompile
        // after a broken include would still pass the output assert).
        clearstatcache(true, $compileFile);
        $this->assertSame($mtimeBefore, filemtime($compileFile));
    }

    public function testOutsideCoreCachePathIsUsedAsGiven(): void
    {
        // #96: a cachePath outside MODX_CORE_PATH must be honored
        // verbatim instead of being rebuilt under the core path.
        $outside = sys_get_temp_dir() . '/pdotools96-' . uniqid('', true);
        $this->ensureCompileDir($outside);

        try {
            $tools = new CoreTools($this->modx, ['useFenom' => true]);
            $tools->config([
                'useFenomCache' => true,
                'cachePath' => $outside,
            ]);

            $fenom = new Fenom($this->modx, $tools);
            $this->assertSame($outside . '/file', rtrim($fenom->getCompileDir(null), '/'));
            $this->assertSame('42', $fenom->process('{var $x = 42}{$x}'));
            $this->assertFileExists(
                $outside . '/file/' . $fenom->getCompileName(md5('{var $x = 42}{$x}'))
            );
        } finally {
            foreach (glob($outside . '/file/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($outside . '/file');
            @rmdir($outside);
        }
    }

    public function testFileOriginChunkRefreshesOnSourceMtime(): void
    {
        // #96 (Codecov follow-up): @FILE-origin chunks have synthetic
        // md5 names, so AUTO_RELOAD freshness must come from the
        // source file mtime, not the provider lookup.
        $base = sys_get_temp_dir() . '/pdotools96file-' . uniqid('', true);
        $this->ensureCompileDir($base);
        $sourceFile = $base . '/item.tpl';
        file_put_contents($sourceFile, 'V1-{$x}');
        $cachePath = $base . '/cache';

        try {
            $chunk = [
                'content' => 'V1-{$x}',
                'binding' => 'modchunk',
                'origin' => 'FILE',
                'sourceFile' => $sourceFile,
                'name' => 'file96name',
            ];

            $tools = new CoreTools($this->modx, ['useFenom' => true]);
            $tools->config(['useFenomCache' => true, 'cachePath' => $cachePath]);
            $fenom = new Fenom($this->modx, $tools);
            $this->assertSame('V1-A', $fenom->process($chunk, ['x' => 'A']));

            // Fresh instance: compile file exists and is newer than source.
            $tools2 = new CoreTools($this->modx, ['useFenom' => true]);
            $tools2->config(['useFenomCache' => true, 'cachePath' => $cachePath]);
            $fenom2 = new Fenom($this->modx, $tools2);
            $chunk['content'] = 'V2-{$x}';
            file_put_contents($sourceFile, 'V2-{$x}');
            touch($sourceFile, time() + 2);
            $this->assertSame('V2-A', $fenom2->process($chunk, ['x' => 'A']));
        } finally {
            foreach (glob($cachePath . '/file/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($cachePath . '/file');
            @rmdir($cachePath);
            @unlink($sourceFile);
            @rmdir($base);
        }
    }

    public function testFileOriginBrokenContentFallsBackToRawWithCacheOn(): void
    {
        // #196: with useFenomCache on, a previously valid @FILE
        // chunk whose new content no longer compiles must degrade
        // to the raw content — never the stale compiled template,
        // never an empty page — and the stale compile file is
        // dropped so it cannot resurrect on later requests.
        $base = sys_get_temp_dir() . '/pdotools196-' . uniqid('', true);
        $this->ensureCompileDir($base);
        $sourceFile = $base . '/item196.tpl';
        $broken = "(function(m,e,t,r,i){m[i]=m[i]||function(){(m[i].a=m[i].a||[]).push(arguments)};})(window,document,'script','x'); ym(87654321, 'init', {clickmap:true});";
        file_put_contents($sourceFile, 'V1-{$x}');
        $cachePath = $base . '/cache';

        try {
            $chunk = [
                'content' => 'V1-{$x}',
                'binding' => 'modchunk',
                'origin' => 'FILE',
                'sourceFile' => $sourceFile,
                'name' => 'file196name',
            ];

            $tools = new CoreTools($this->modx, ['useFenom' => true]);
            $tools->config(['useFenomCache' => true, 'cachePath' => $cachePath]);
            $fenom = new Fenom($this->modx, $tools);
            $this->assertSame('V1-A', $fenom->process($chunk, ['x' => 'A']));
            $this->assertNotSame([], glob($cachePath . '/file/*') ?: []);

            $tools2 = new CoreTools($this->modx, ['useFenom' => true]);
            $tools2->config(['useFenomCache' => true, 'cachePath' => $cachePath]);
            $fenom2 = new Fenom($this->modx, $tools2);
            $chunk['content'] = $broken;
            file_put_contents($sourceFile, $broken);
            touch($sourceFile, time() + 2);

            $this->assertSame($broken, $fenom2->process($chunk, ['x' => 'A']));
            $this->assertSame([], glob($cachePath . '/file/*') ?: []);
        } finally {
            foreach (glob($cachePath . '/file/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($cachePath . '/file');
            @rmdir($cachePath);
            @unlink($sourceFile);
            @rmdir($base);
        }
    }

    public function testUnwritableCompileDirDegradesToRawContent(): void
    {
        // #205: a compile directory that cannot be created/written
        // (here: a path under a regular file) must not fatal the
        // Fenom construction; process() degrades to raw content
        // and logs the failure once per path.
        $base = sys_get_temp_dir() . '/pdotools205-' . uniqid('', true);
        mkdir($base, 0777, true);
        $blocker = $base . '/blocker';
        file_put_contents($blocker, 'x');

        try {
            $tools = new CoreTools($this->modx, ['useFenom' => true]);
            $tools->config(['useFenomCache' => true, 'cachePath' => $blocker . '/cache']);
            $fenom = new Fenom($this->modx, $tools);

            $chunk = [
                'content' => 'Hello {$x}!',
                'binding' => 'modchunk',
                'origin' => '',
                'id' => 205,
                'name' => 'tpl.unwritable.205',
                'elementName' => 'tpl.unwritable.205',
            ];
            $this->assertSame('Hello {$x}!', $fenom->process($chunk, ['x' => 'A']));

            $errors = array_values(array_filter(
                $this->modx->logs,
                static fn(array $l): bool => ($l['level'] ?? null) === \MODX\Revolution\modX::LOG_LEVEL_ERROR
                    && str_contains((string)($l['message'] ?? ''), 'compile directory')
            ));
            $this->assertCount(1, $errors);

            // Second call stays raw and does not re-log.
            $this->assertSame('Hello {$x}!', $fenom->process($chunk, ['x' => 'A']));
            $errors = array_values(array_filter(
                $this->modx->logs,
                static fn(array $l): bool => ($l['level'] ?? null) === \MODX\Revolution\modX::LOG_LEVEL_ERROR
                    && str_contains((string)($l['message'] ?? ''), 'compile directory')
            ));
            $this->assertCount(1, $errors);

            // Retrying the same bad path exercises the dedup
            // registries themselves (mkdir log + parent-throw log).
            $fenom->setCompileDir($blocker . '/cache/file');
            $mkdirLogs = array_filter(
                $this->modx->logs,
                static fn(array $l): bool => str_contains((string)($l['message'] ?? ''), 'was not created')
            );
            $this->assertCount(1, $mkdirLogs);
            $errors = array_values(array_filter(
                $this->modx->logs,
                static fn(array $l): bool => ($l['level'] ?? null) === \MODX\Revolution\modX::LOG_LEVEL_ERROR
                    && str_contains((string)($l['message'] ?? ''), 'compile directory')
            ));
            $this->assertCount(1, $errors);

            // Recovery: a writable directory re-enables rendering.
            $fenom->setCompileDir($base . '/good');
            $this->assertSame('Hello A!', $fenom->process($chunk, ['x' => 'A']));
        } finally {
            @unlink($blocker);
            @rmdir($base);
        }
    }

    public function testUseFenomCacheOffWritesNoCompileFile(): void
    {
        $cachePath = rtrim(MODX_CORE_PATH, '/') . '/cache/pdotools-filecache';
        $fileDir = $cachePath . '/file';
        $this->cleanCompileDir($fileDir);

        $tools = new CoreTools($this->modx, ['useFenom' => true]);
        $tools->config([
            'useFenomCache' => false,
            'cachePath' => $cachePath,
        ]);

        $fenom = new Fenom($this->modx, $tools);
        $this->assertSame('42', $fenom->process('{var $x = 42}{$x}'));
        $this->assertSame([], glob(rtrim($fenom->getCompileDir(null), '/') . '/*.php') ?: []);
    }

    public function testFileTemplatesFromDifferentRootsDoNotShareCompileFile(): void
    {
        // #206: fresh Fenom instances (cross-process simulation)
        // with different elementsPath roots and equal source mtimes
        // must not reuse each other's compiled file for the same
        // file: name.
        $base = sys_get_temp_dir() . '/pdotools206-' . uniqid('', true);
        $rootA = $base . '/a';
        $rootB = $base . '/b';
        $cachePath = $base . '/cache';
        $this->ensureCompileDir($rootA);
        $this->ensureCompileDir($rootB);
        file_put_contents($rootA . '/item206.tpl', 'ROOT_A-{$x}');
        file_put_contents($rootB . '/item206.tpl', 'ROOT_B-{$x}');
        touch($rootA . '/item206.tpl', 1700000000);
        touch($rootB . '/item206.tpl', 1700000000);
        clearstatcache();

        try {
            $include = "{include 'file:item206.tpl'}";
            $this->assertSame('ROOT_A-1', $this->makeFileFenom($cachePath, $rootA)->process($include, ['x' => '1']));
            $this->assertSame('ROOT_B-1', $this->makeFileFenom($cachePath, $rootB)->process($include, ['x' => '1']));
            $this->assertSame('ROOT_A-1', $this->makeFileFenom($cachePath, $rootA)->process($include, ['x' => '1']));
            $nameA = $this->makeFileFenom($cachePath, $rootA)->getCompileName('file:item206.tpl');
            $this->assertNotSame($nameA, $this->makeFileFenom($cachePath, $rootB)->getCompileName('file:item206.tpl'));
            $this->assertSame($nameA, $this->makeFileFenom($cachePath, $rootA)->getCompileName('file:item206.tpl'));
        } finally {
            foreach (glob($cachePath . '/file/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($cachePath . '/file');
            @rmdir($cachePath);
            @unlink($rootA . '/item206.tpl');
            @unlink($rootB . '/item206.tpl');
            @rmdir($rootA);
            @rmdir($rootB);
            @rmdir($base);
        }
    }

    public function testFileTemplateRecompilesWhenCompiledFileIsInvalid(): void
    {
        // #206: vendor _load() throws "failed to store cache" when
        // a compiled file exists but the source changed; the
        // wrapper recompiles instead of degrading to raw content.
        $base = sys_get_temp_dir() . '/pdotools206b-' . uniqid('', true);
        $root = $base . '/root';
        $cachePath = $base . '/cache';
        $this->ensureCompileDir($root);
        $sourceFile = $root . '/item206b.tpl';
        file_put_contents($sourceFile, 'V1-{$x}');
        touch($sourceFile, 1700000000);
        clearstatcache();

        try {
            $include = "{include 'file:item206b.tpl'}";
            $this->assertSame('V1-1', $this->makeFileFenom($cachePath, $root)->process($include, ['x' => '1']));

            file_put_contents($sourceFile, 'V2-{$x}');
            touch($sourceFile, time() + 2);
            clearstatcache();
            $this->assertSame('V2-1', $this->makeFileFenom($cachePath, $root)->process($include, ['x' => '1']));
        } finally {
            foreach (glob($cachePath . '/file/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($cachePath . '/file');
            @rmdir($cachePath);
            @unlink($sourceFile);
            @rmdir($root);
            @rmdir($base);
        }
    }

    public function testLoadRethrowsNonStoreCompileExceptions(): void
    {
        // #206 (Codecov follow-up): a CompileException that is not
        // the vendor store-cache failure (here: the compile write
        // fails) propagates from _load() untouched — the recompile
        // catch is message-scoped.
        $base = sys_get_temp_dir() . '/pdotools206c-' . uniqid('', true);
        $root = $base . '/root';
        $blocker = $base . '/blocker';
        $this->ensureCompileDir($root);
        file_put_contents($root . '/item206.tpl', 'X-{$x}');
        file_put_contents($blocker, 'x');

        try {
            $fenom = $this->makeFileFenom($base . '/cache', $root);
            $compileDir = new \ReflectionProperty(\Fenom::class, '_compile_dir');
            $compileDir->setAccessible(true);
            $compileDir->setValue($fenom, $blocker);
            $load = new \ReflectionMethod(Fenom::class, '_load');
            $load->setAccessible(true);
            // The vendor write failure also raises a PHP warning;
            // swallow just that one (failOnWarning would trip on it).
            set_error_handler(static function (int $severity, string $message): bool {
                return $severity === E_WARNING && str_contains($message, 'file_put_contents');
            });
            try {
                try {
                    $load->invoke($fenom, 'file:item206.tpl', 0);
                    $this->fail('Expected a CompileException for the unwritable compile dir');
                } catch (\Fenom\Error\CompileException $e) {
                    $this->assertStringContainsString("Can't to write", $e->getMessage());
                }
            } finally {
                restore_error_handler();
            }
        } finally {
            @unlink($blocker);
            @unlink($root . '/item206.tpl');
            @rmdir($root);
            @rmdir($base);
        }
    }

    public function testCompileNameFallsBackWithoutOurFileProvider(): void
    {
        // #206 (Codecov follow-up): without our File provider (not
        // registered at all, or replaced by a foreign provider) the
        // compile name stays the plain vendor one.
        $base = sys_get_temp_dir() . '/pdotools206d-' . uniqid('', true);
        $root = $base . '/root';
        $cachePath = $base . '/cache';
        $this->ensureCompileDir($root);

        try {
            $tools = new CoreTools($this->modx, ['useFenom' => true]);
            $tools->config([
                'useFenomCache' => true,
                'cachePath' => $cachePath,
                'elementsPath' => $root,
            ]);
            $fenom = new Fenom($this->modx, $tools);
            $parentName = (string)(new \ReflectionMethod(\Fenom::class, 'getCompileName'))
                ->invoke($fenom, 'file:item206.tpl', 0);

            $fenom->addProvider(
                'file',
                new \ModxPro\PdoTools\Parsing\Fenom\Providers\Chunk($this->modx, $tools)
            );
            $this->assertSame($parentName, $fenom->getCompileName('file:item206.tpl'));

            $providers = new \ReflectionProperty(\Fenom::class, '_providers');
            $providers->setAccessible(true);
            $all = $providers->getValue($fenom);
            unset($all['file']);
            $providers->setValue($fenom, $all);
            $this->assertSame($parentName, $fenom->getCompileName('file:item206.tpl'));
        } finally {
            foreach (glob($cachePath . '/file/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($cachePath . '/file');
            @rmdir($cachePath);
            @rmdir($root);
            @rmdir($base);
        }
    }
}
