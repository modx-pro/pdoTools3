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

    /**
     * Cache key of a {cache} block for the current context (#216).
     */
    private function cacheKey(string $name): string
    {
        return 'fenomcache/' . md5((string)self::$modx->context->get('key')) . '/' . $name;
    }

    public function testCacheBlockMemoizesFenomOutput(): void
    {
        // Port of pdoTools PR #357: {cache 'name' lifetime=N} renders
        // its body once and serves the cached output afterwards (the
        // Fenom-stage value {$x} must not be re-evaluated on a hit).
        $this->makeChunk('__test_fenom_cache357', "{cache 'port357int' lifetime=3600}VAL{\$x}{/cache}");
        $this->cleanup[] = ['cache', $this->cacheKey('port357int')];
        self::$modx->cacheManager->delete($this->cacheKey('port357int'));

        $first = $this->pdoTools()->getChunk('__test_fenom_cache357', ['x' => 'ONE']);
        $this->assertSame('VALONE', $first);
        // #216: the fragment is stored under the context-scoped key.
        $this->assertSame('VALONE', self::$modx->cacheManager->get($this->cacheKey('port357int')));

        $second = $this->pdoTools()->getChunk('__test_fenom_cache357', ['x' => 'TWO']);
        $this->assertSame('VALONE', $second);
    }

    public function testCacheNameWithInternalSlash(): void
    {
        // #216: 2.x parity — an internal '/' is allowed (only a
        // leading '/', '..' segments, backslashes and control chars
        // are rejected).
        $this->makeChunk('__test_fenom_cache216_slash', "{cache 'sub/dir/slash216' lifetime=3600}S{\$x}{/cache}");
        $key = $this->cacheKey('sub/dir/slash216');
        $this->cleanup[] = ['cache', $key];
        self::$modx->cacheManager->delete($key);

        $this->assertSame('S1', $this->pdoTools()->getChunk('__test_fenom_cache216_slash', ['x' => '1']));
        $this->assertSame('S1', $this->pdoTools()->getChunk('__test_fenom_cache216_slash', ['x' => '2']));
        $this->assertSame('S1', self::$modx->cacheManager->get($key));
    }

    public function testCacheIsScopedByContext(): void
    {
        // #216: the same block name in another context must not serve
        // the first context's fragment. The context key has to be read
        // at render time: the compiled template is shared between
        // contexts.
        $this->makeChunk('__test_fenom_cache216_ctx', "{cache 'ctx216' lifetime=3600}CTX{\$x}{/cache}");
        $webKey = $this->cacheKey('ctx216');
        $mgrKey = 'fenomcache/' . md5('mgr') . '/ctx216';
        $legacyKey = 'ctx216';
        $this->cleanup[] = ['cache', $webKey];
        $this->cleanup[] = ['cache', $mgrKey];
        $this->cleanup[] = ['cache', $legacyKey];
        self::$modx->cacheManager->delete($webKey);
        self::$modx->cacheManager->delete($mgrKey);
        self::$modx->cacheManager->delete($legacyKey);
        // Pre-#216 flat key: never served any more.
        $legacy = 'LEGACY';
        self::$modx->cacheManager->set($legacyKey, $legacy, 3600);

        try {
            $this->assertSame('CTXONE', $this->pdoTools()->getChunk('__test_fenom_cache216_ctx', ['x' => 'ONE']));
            $this->assertSame('CTXONE', self::$modx->cacheManager->get($webKey));

            self::$modx->switchContext('mgr');
            $this->assertSame('CTXTWO', $this->pdoTools()->getChunk('__test_fenom_cache216_ctx', ['x' => 'TWO']));
            $this->assertSame('CTXTWO', self::$modx->cacheManager->get($mgrKey));

            self::$modx->switchContext('web');
            $this->assertSame('CTXONE', $this->pdoTools()->getChunk('__test_fenom_cache216_ctx', ['x' => 'THREE']));
        } finally {
            self::$modx->switchContext('web');
        }
    }

    public function testCacheFailuresAreFailOpen(): void
    {
        // #216 (2.x parity): a throwing cache handler must not break
        // the rendered block, neither on get() nor on set().
        $this->makeChunk('__test_fenom_cache216_failopen', "{cache 'failopen216' lifetime=3600}OPEN{\$x}{/cache}");

        $modx = self::$modx;
        $original = $modx->cacheManager;
        $modx->cacheManager = new class($modx) extends \MODX\Revolution\modCacheManager {
            public function get($key, $options = [])
            {
                throw new \RuntimeException('cache get failed');
            }

            public function set($key, &$var, $lifetime = 0, $options = [])
            {
                throw new \RuntimeException('cache set failed');
            }
        };
        try {
            $this->assertSame('OPENONE', $this->pdoTools()->getChunk('__test_fenom_cache216_failopen', ['x' => 'ONE']));
        } finally {
            $modx->cacheManager = $original;
        }
    }

    public function testFalsyContentsAreCached(): void
    {
        // The cache-miss check must be === false/null, not falsiness:
        // '0' and '' bodies are hits on the second render.
        $this->makeChunk('__test_fenom_cache357_falsy', "{cache 'port357falsy' lifetime=3600}{\$x}{/cache}");
        $this->cleanup[] = ['cache', $this->cacheKey('port357falsy')];
        self::$modx->cacheManager->delete($this->cacheKey('port357falsy'));

        $this->assertSame('0', $this->pdoTools()->getChunk('__test_fenom_cache357_falsy', ['x' => '0']));
        $this->assertSame('0', $this->pdoTools()->getChunk('__test_fenom_cache357_falsy', ['x' => '1']));

        $this->makeChunk('__test_fenom_cache357_empty', "{cache 'port357empty' lifetime=3600}{\$x}{/cache}");
        $this->cleanup[] = ['cache', $this->cacheKey('port357empty')];
        self::$modx->cacheManager->delete($this->cacheKey('port357empty'));

        $this->assertSame('', $this->pdoTools()->getChunk('__test_fenom_cache357_empty', ['x' => '']));
        $this->assertSame('', $this->pdoTools()->getChunk('__test_fenom_cache357_empty', ['x' => 'ZZ']));
    }

    public function testNestedCacheBlocksRender(): void
    {
        $this->makeChunk(
            '__test_fenom_cache357_nested',
            "{cache 'port357outer' lifetime=3600}O[{cache 'port357inner' lifetime=3600}I{\$x}{/cache}]{/cache}"
        );
        $this->cleanup[] = ['cache', $this->cacheKey('port357outer')];
        $this->cleanup[] = ['cache', $this->cacheKey('port357inner')];
        self::$modx->cacheManager->delete($this->cacheKey('port357outer'));
        self::$modx->cacheManager->delete($this->cacheKey('port357inner'));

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
        $this->cleanup[] = ['cache', $this->cacheKey('port357boom')];
        self::$modx->cacheManager->delete($this->cacheKey('port357boom'));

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

    public function testUnsafeCacheNameDegradesToRawContent(): void
    {
        // #216: an internal '/' is allowed, path traversal is not.
        $this->makeChunk('__test_fenom_cache216_badpath', "{cache 'a/../b'}T{/cache}");

        $this->assertSame("{cache 'a/../b'}T{/cache}", $this->pdoTools()->getChunk('__test_fenom_cache216_badpath'));
    }
}
