<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Integration;

use MODX\Revolution\modChunk;

class FenomCacheBlockTest extends ModxTestCase
{
    /** @var array<int, array{0: string, 1: mixed}> */
    private $cleanup = [];

    protected function tearDown(): void
    {
        foreach (array_reverse($this->cleanup) as [$kind, $value]) {
            if ($kind === 'chunk' && $chunk = self::$modx->getObject(modChunk::class, ['name' => $value])) {
                $chunk->remove();
            } elseif ($kind === 'cache') {
                self::$modx->cacheManager->delete($value);
            }
        }
        $this->cleanup = [];
        parent::tearDown();
    }

    private function makeChunk(string $name, string $content): string
    {
        $chunk = self::$modx->getObject(modChunk::class, ['name' => $name]);
        if (!$chunk) {
            $chunk = self::$modx->newObject(modChunk::class);
            $chunk->set('name', $name);
            $this->cleanup[] = ['chunk', $name];
        }
        $chunk->set('content', $content);
        $chunk->set('locked', false);
        $chunk->save();

        return $name;
    }

    private function pdoTools()
    {
        return self::$modx->services->get('pdotools');
    }

    public function testCacheBlockMemoizesFenomOutput(): void
    {
        // Port of pdoTools PR #357: {cache 'name' lifetime=N} renders
        // its body once and serves the cached output afterwards (the
        // Fenom-stage value {$x} must not be re-evaluated on a hit).
        $this->makeChunk('__test_fenom_cache357', "{cache 'port357int' lifetime=3600}VAL{\$x}{/cache}");
        $this->cleanup[] = ['cache', 'port357int'];
        self::$modx->cacheManager->delete('port357int');

        $first = $this->pdoTools()->getChunk('__test_fenom_cache357', ['x' => 'ONE']);
        $this->assertSame('VALONE', $first);

        $second = $this->pdoTools()->getChunk('__test_fenom_cache357', ['x' => 'TWO']);
        $this->assertSame('VALONE', $second);
    }

    public function testFalsyContentsAreCached(): void
    {
        // The cache-miss check must be === false/null, not falsiness:
        // '0' and '' bodies are hits on the second render.
        $this->makeChunk('__test_fenom_cache357_falsy', "{cache 'port357falsy' lifetime=3600}{\$x}{/cache}");
        $this->cleanup[] = ['cache', 'port357falsy'];
        self::$modx->cacheManager->delete('port357falsy');

        $this->assertSame('0', $this->pdoTools()->getChunk('__test_fenom_cache357_falsy', ['x' => '0']));
        $this->assertSame('0', $this->pdoTools()->getChunk('__test_fenom_cache357_falsy', ['x' => '1']));

        $this->makeChunk('__test_fenom_cache357_empty', "{cache 'port357empty' lifetime=3600}{\$x}{/cache}");
        $this->cleanup[] = ['cache', 'port357empty'];
        self::$modx->cacheManager->delete('port357empty');

        $this->assertSame('', $this->pdoTools()->getChunk('__test_fenom_cache357_empty', ['x' => '']));
        $this->assertSame('', $this->pdoTools()->getChunk('__test_fenom_cache357_empty', ['x' => 'ZZ']));
    }

    public function testNestedCacheBlocksRender(): void
    {
        $this->makeChunk(
            '__test_fenom_cache357_nested',
            "{cache 'port357outer' lifetime=3600}O[{cache 'port357inner' lifetime=3600}I{\$x}{/cache}]{/cache}"
        );
        $this->cleanup[] = ['cache', 'port357outer'];
        $this->cleanup[] = ['cache', 'port357inner'];
        self::$modx->cacheManager->delete('port357outer');
        self::$modx->cacheManager->delete('port357inner');

        $this->assertSame('O[I1]', $this->pdoTools()->getChunk('__test_fenom_cache357_nested', ['x' => '1']));
        $this->assertSame('O[I1]', $this->pdoTools()->getChunk('__test_fenom_cache357_nested', ['x' => '2']));
    }

    public function testExceptionInsideBlockKeepsBufferBalanced(): void
    {
        // A throwing body must not leak the cache output buffer level
        // (Fenom fetch() cleans exactly one level on exceptions).
        $this->makeChunk(
            '__test_fenom_cache357_boom',
            "{cache 'port357boom' lifetime=60}{\$x->boom357()}{/cache}"
        );
        $this->cleanup[] = ['cache', 'port357boom'];
        self::$modx->cacheManager->delete('port357boom');

        $boom = new class {
            public function boom357()
            {
                throw new \RuntimeException('boom357');
            }
        };

        $levelBefore = ob_get_level();
        try {
            $this->pdoTools()->getChunk('__test_fenom_cache357_boom', ['x' => $boom]);
        } catch (\Throwable $e) {
            // Propagated or swallowed by the Fenom wrapper — either way
            // the buffer level must be restored by the block itself.
        }
        $this->assertSame($levelBefore, ob_get_level());
    }

    public function testInvalidCacheNameDegradesToRawContent(): void
    {
        // Only plain string-literal names are accepted. The invalid
        // name is a compile error, and #196 makes compile errors
        // degrade to the raw content (uniformly with runtime ones)
        // instead of an empty template.
        $this->makeChunk('__test_fenom_cache357_badname', '{cache $x}T{/cache}');

        $this->assertSame('{cache $x}T{/cache}', $this->pdoTools()->getChunk('__test_fenom_cache357_badname', ['x' => 'name']));
    }
}
