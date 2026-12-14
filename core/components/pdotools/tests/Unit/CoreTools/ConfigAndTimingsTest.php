<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\CoreTools;

use ModxPro\PdoTools\Tests\TestCase;

class NoFileProviderFenomStub44 extends \ModxPro\PdoTools\Parsing\Fenom\Fenom
{
    public function __construct(\MODX\Revolution\modX $modx, \ModxPro\PdoTools\CoreTools $pdoTools)
    {
        // Deliberately skip parent::__construct(): no 'file' provider.
        $this->modx = $modx;
        $this->pdoTools = $pdoTools;
    }
}

abstract class ServiceClass82Abstract extends \ModxPro\PdoTools\Fetch
{
}

class ServiceClass82PrivateCtor extends \ModxPro\PdoTools\Fetch
{
    private function __construct()
    {
    }
}

class ServiceClass82ManyArgs extends \ModxPro\PdoTools\Fetch
{
    public function __construct($modx, $config, $extra)
    {
    }
}

class ConfigAndTimingsTest extends TestCase
{
    public function testConfigGetSetAndRead(): void
    {
        $this->pdoTools->config(['limit' => 25]);
        $this->assertSame(25, $this->pdoTools->config('limit'));
        $this->assertIsArray($this->pdoTools->config());
    }

    public function testAddTimeGrowsTheLog(): void
    {
        $this->pdoTools->addTime('unit step');
        $log = $this->pdoTools->getTime(false);
        $this->assertIsArray($log);
        $this->assertNotEmpty($log);
        $this->assertStringContainsString('unit step', $this->pdoTools->getTime());
    }

    public function testGetTimeIsIdempotent(): void
    {
        // #83: reading the log must not append the totals to it:
        // repeated calls (either form) show each total once, the
        // timings property is unchanged, and an addTime() between
        // reads lands before fresh totals.
        $this->pdoTools->addTime('unit step83');

        $this->pdoTools->getTime();
        $second = $this->pdoTools->getTime();
        $this->assertSame(1, substr_count($second, 'Total time'));
        $this->assertSame(1, substr_count($second, 'Memory usage'));
        $this->assertStringContainsString('unit step83', $second);

        $messages = static fn(array $rows): array => array_column($rows, 'message');
        $totalCount = static fn(array $msgs): int => count(array_filter(
            $msgs,
            static fn($m): bool => str_contains($m, 'Total time')
        ));

        $arr1 = $this->pdoTools->getTime(false);
        $arr2 = $this->pdoTools->getTime(false);
        $this->assertSame(1, $totalCount($messages($arr2)));
        $this->assertSame($messages($arr1), $messages($arr2));

        $this->pdoTools->addTime('between83');
        $thirdMessages = $messages($this->pdoTools->getTime(false));
        $this->assertSame(1, $totalCount($thirdMessages));
        $betweenIndex = array_search('between83', $thirdMessages, true);
        $this->assertNotFalse($betweenIndex);
        $this->assertLessThan(
            array_search('<b>Total time</b>', $thirdMessages, true),
            $betweenIndex
        );

        // An empty log still renders exactly the two totals, once.
        $fresh = new \ModxPro\PdoTools\CoreTools($this->modx, []);
        $emptyMessages = $messages($fresh->getTime(false));
        $this->assertSame(['<b>Total time</b>', '<b>Memory usage</b>'], $emptyMessages);
        $this->assertSame($emptyMessages, $messages($fresh->getTime(false)));

        $property = new \ReflectionProperty(\ModxPro\PdoTools\CoreTools::class, 'timings');
        $property->setAccessible(true);
        $stored = $property->getValue($this->pdoTools);
        $this->assertSame(0, count(array_filter(
            array_column($stored, 'message'),
            static fn($m): bool => str_contains($m, 'Total time') || str_contains($m, 'Memory usage')
        )));
    }

    public function testAddTimePreservesExplicitZeroDelta(): void
    {
        // #84: an explicit zero delta is recorded as zero; only the
        // omitted (null) delta is computed from the previous entry.
        // '' casts to 0 instead of fataling in round().
        $this->pdoTools->addTime('zero84-int', 0);
        $this->pdoTools->addTime('zero84-float', 0.0);
        $this->pdoTools->addTime('zero84-string', '0');
        $this->pdoTools->addTime('zero84-empty', '');
        $this->pdoTools->addTime('zero84-false', false);
        $this->pdoTools->addTime('explicit84', 1.5);
        $this->pdoTools->addTime('computed84');

        $byMessage = array_column($this->pdoTools->getTime(false), 'time', 'message');

        $this->assertSame('0.0000000', $byMessage['zero84-int']);
        $this->assertSame('0.0000000', $byMessage['zero84-float']);
        $this->assertSame('0.0000000', $byMessage['zero84-string']);
        $this->assertSame('0.0000000', $byMessage['zero84-empty']);
        $this->assertSame('0.0000000', $byMessage['zero84-false']);
        $this->assertSame('1.5000000', $byMessage['explicit84']);
        $this->assertGreaterThanOrEqual(0.0, (float)$byMessage['computed84']);
    }

    public function testPrepareRowsNotesIgnoredPrepareWithoutIncludeTVs(): void
    {
        // #89: '=1' prepare form without includeTVs is noted in the
        // timings log (showLog channel), rows stay unchanged.
        $tools = new \ModxPro\PdoTools\CoreTools($this->modx, ['prepareTVs' => 1]);

        $rows = $tools->prepareRows([['id' => 1, 'pagetitle' => 'T89']]);
        $this->assertSame([['id' => 1, 'pagetitle' => 'T89']], $rows);

        $this->assertStringContainsString(
            'prepareTVs/processTVs ignored: includeTVs is empty',
            implode("\n", array_column($tools->getTime(false), 'message'))
        );

        // The array form goes through the same normalization on the
        // direct CoreTools path instead of fataling in explode().
        $arrayTools = new \ModxPro\PdoTools\CoreTools($this->modx, [
            'includeTVs' => 'tvA89',
            'prepareTVs' => ['tvA89'],
        ]);
        $arrayRows = $arrayTools->prepareRows([['id' => 1, 'pagetitle' => 'T89']]);
        $this->assertSame([['id' => 1, 'pagetitle' => 'T89']], $arrayRows);
    }

    public function testGetCacheOptionsHonoursExplicitCacheTime(): void
    {
        // #92/#179 (Codecov follow-up): the explicit cacheTime branch
        // of getCacheOptions() casts with (int) since PHP 8.5 deprecates
        // the (integer) spelling.
        $method = new \ReflectionMethod(\ModxPro\PdoTools\CoreTools::class, 'getCacheOptions');
        $method->setAccessible(true);

        $withTime = $method->invoke($this->pdoTools, ['cacheTime' => '42']);
        $this->assertSame(42, $withTime[\xPDO\xPDO::OPT_CACHE_EXPIRES]);

        $withoutTime = $method->invoke($this->pdoTools, []);
        $this->assertSame(0, $withoutTime[\xPDO\xPDO::OPT_CACHE_EXPIRES]);
    }

    public function testDeprecatedAliasWarnsOncePerAlias(): void
    {
        // #49: warnDeprecatedAlias logs a WARN once per alias per
        // request (repeated uses of the same alias stay silent).
        // Unique alias names: the registry is static (per process), so
        // CacheKeyTest may already have warmed the real alias names.
        $this->modx->logs = [];
        $this->pdoTools->warnDeprecatedAlias('cache_key_unit49', 'cacheKey', 'Unit');
        $this->pdoTools->warnDeprecatedAlias('cache_key_unit49', 'cacheKey', 'Unit');
        $this->pdoTools->warnDeprecatedAlias('tpl_unit49', 'chunks', 'Unit');

        $filterWarnings = static function (array $logs): array {
            return array_values(array_filter(
                $logs,
                static fn(array $l): bool => ($l['level'] ?? null) === \MODX\Revolution\modX::LOG_LEVEL_WARN
                    && str_contains((string)($l['message'] ?? ''), 'deprecated alias')
            ));
        };
        $warnings = $filterWarnings($this->modx->logs);
        $this->assertCount(2, $warnings);
        $joined = implode("\n", array_column($warnings, 'message'));
        $this->assertStringContainsString('deprecated alias', $joined);
        $this->assertStringContainsString('"cache_key_unit49" is a deprecated alias of "cacheKey"', $joined);
        $this->assertStringContainsString('"tpl_unit49" is a deprecated alias of "chunks"', $joined);

        // The registry is request-wide (static), not per instance:
        // snippet calls create fresh Fetch instances via the factory.
        $other = new \ModxPro\PdoTools\CoreTools($this->modx);
        $other->warnDeprecatedAlias('cache_key_unit49', 'cacheKey', 'Unit');
        $this->assertCount(2, $filterWarnings($this->modx->logs));
    }

    public function testWarnIgnoredParameterWarnsOncePerNameAndDetail(): void
    {
        // #73: warnIgnoredParameter dedups per (context, name, detail):
        // repeating the same ignored-parameter warning stays silent,
        // a different detail (another reason/id) warns again.
        $this->modx->logs = [];
        $this->pdoTools->warnIgnoredParameter('topIdUnit73', 'Unit');
        $this->pdoTools->warnIgnoredParameter('topIdUnit73', 'Unit');
        $this->pdoTools->warnIgnoredParameter('topIdUnit73', 'Unit', 'ancestor id 1 not found; closest ancestor used');

        $warnings = array_values(array_filter(
            $this->modx->logs,
            static fn(array $l): bool => ($l['level'] ?? null) === \MODX\Revolution\modX::LOG_LEVEL_WARN
                && str_contains((string)($l['message'] ?? ''), 'topIdUnit73')
        ));
        $this->assertCount(2, $warnings);
        $this->assertStringContainsString('"topIdUnit73" has no effect here; ignored', $warnings[0]['message']);
        $this->assertStringContainsString('ancestor id 1 not found', $warnings[1]['message']);
    }

    public function testResolveServiceClassFallsBackOnInvalidOverrides(): void
    {
        // #82: a service class override must name the default class or
        // an instantiable subclass constructible with ($modx, $config);
        // anything else resolves to the default instead of fataling.
        $default = \ModxPro\PdoTools\Fetch::class;

        $this->assertSame($default, \ModxPro\PdoTools\CoreTools::resolveServiceClass(null, $default));
        $this->assertSame($default, \ModxPro\PdoTools\CoreTools::resolveServiceClass('', $default));
        $this->assertSame($default, \ModxPro\PdoTools\CoreTools::resolveServiceClass($default, $default));
        $this->assertSame($default, \ModxPro\PdoTools\CoreTools::resolveServiceClass('modxpro\\pdotools\\fetch', $default));
        $this->assertSame($default, \ModxPro\PdoTools\CoreTools::resolveServiceClass('\\' . $default, $default));
        $this->assertSame($default, \ModxPro\PdoTools\CoreTools::resolveServiceClass('NoSuchClass82', $default));
        $this->assertSame($default, \ModxPro\PdoTools\CoreTools::resolveServiceClass(\stdClass::class, $default));

        $subclass = new class extends \ModxPro\PdoTools\Fetch {
            public function __construct()
            {
            }
        };
        $this->assertSame(
            $subclass::class,
            \ModxPro\PdoTools\CoreTools::resolveServiceClass('  ' . $subclass::class . '  ', $default)
        );

        $this->assertSame(
            $default,
            \ModxPro\PdoTools\CoreTools::resolveServiceClass(ServiceClass82Abstract::class, $default)
        );
        $this->assertSame(
            $default,
            \ModxPro\PdoTools\CoreTools::resolveServiceClass(ServiceClass82PrivateCtor::class, $default)
        );
        $this->assertSame(
            $default,
            \ModxPro\PdoTools\CoreTools::resolveServiceClass(ServiceClass82ManyArgs::class, $default)
        );
    }

    public function testPrepareRowsDecodesJson(): void
    {
        $this->pdoTools->config(['decodeJSON' => true, 'includeTVs' => '']);
        $rows = $this->pdoTools->prepareRows([
            ['id' => 1, 'props' => '{"a":1}'],
        ]);

        $this->assertSame(['a' => 1], $rows[0]['props']);
    }

    public function testPathSystemSettingsAreDefaultsNotOverwrites(): void
    {
        // #44: setConfig() used to re-read pdotools_elements_path /
        // pdotools_cache_path AFTER merging the per-call config, so
        // &elementsPath from a snippet was silently ignored.
        $this->modx->config['pdotools_elements_path'] = '/system/elements/';
        $this->modx->config['pdotools_cache_path'] = '/system/cache/';

        $fresh = new \ModxPro\PdoTools\CoreTools($this->modx, [
            'elementsPath' => '/custom/elements/',
            'cachePath' => '/custom/cache/',
        ]);

        $this->assertSame('/custom/elements/', $fresh->config('elementsPath'));
        $this->assertSame('/custom/cache/', $fresh->config('cachePath'));

        $defaults = new \ModxPro\PdoTools\CoreTools($this->modx, []);
        $this->assertSame('/system/elements/', $defaults->config('elementsPath'));
        $this->assertSame('/system/cache/', $defaults->config('cachePath'));

        // Empty/non-string is "not set" and still falls back, like
        // getOption(..., true) for the system setting (#44 re-review).
        foreach (['', null, [], 42, false] as $empty) {
            $fallback = new \ModxPro\PdoTools\CoreTools($this->modx, [
                'elementsPath' => $empty,
                'cachePath' => $empty,
            ]);
            $this->assertSame('/system/elements/', $fallback->config('elementsPath'));
            $this->assertSame('/system/cache/', $fallback->config('cachePath'));
        }
    }

    public function testFilterPathPerCallWinsOverSystemSetting(): void
    {
        // #151: setConfig() used to overwrite filterPath with the
        // system setting unconditionally, so &filterPath=0 from a
        // snippet was ignored. Unlike elementsPath, '0'/0/false are
        // meaningful values here and must win over the setting.
        $this->modx->config['pdotools_filter_path'] = '1';

        foreach (['0', 0, false, 'false'] as $off) {
            $tools = new \ModxPro\PdoTools\CoreTools($this->modx, ['filterPath' => $off]);
            $this->assertFalse($tools->config('filterPath'), 'per-call ' . var_export($off, true) . ' must win over system 1');
        }

        $this->modx->config['pdotools_filter_path'] = '0';

        foreach (['1', 1, true] as $on) {
            $tools = new \ModxPro\PdoTools\CoreTools($this->modx, ['filterPath' => $on]);
            $this->assertTrue($tools->config('filterPath'), 'per-call ' . var_export($on, true) . ' must win over system 0');
        }

        // Absent/null/'' still fall back to the system setting.
        $this->modx->config['pdotools_filter_path'] = '1';
        foreach ([[], ['filterPath' => null], ['filterPath' => '']] as $config) {
            $tools = new \ModxPro\PdoTools\CoreTools($this->modx, $config);
            $this->assertTrue((bool)$tools->config('filterPath'), 'fallback for ' . var_export($config, true));
        }
        $this->modx->config['pdotools_filter_path'] = '0';
        foreach ([[], ['filterPath' => null], ['filterPath' => '']] as $config) {
            $tools = new \ModxPro\PdoTools\CoreTools($this->modx, $config);
            $this->assertFalse((bool)$tools->config('filterPath'), 'fallback for ' . var_export($config, true));
        }

        // Unrecognized values fall back too — never fail open.
        $this->modx->config['pdotools_filter_path'] = '1';
        foreach (['banana', []] as $garbage) {
            $tools = new \ModxPro\PdoTools\CoreTools($this->modx, ['filterPath' => $garbage]);
            $this->assertTrue((bool)$tools->config('filterPath'), 'fallback for garbage ' . var_export($garbage, true));
        }
        $this->modx->config['pdotools_filter_path'] = '0';
        foreach (['banana', []] as $garbage) {
            $tools = new \ModxPro\PdoTools\CoreTools($this->modx, ['filterPath' => $garbage]);
            $this->assertFalse((bool)$tools->config('filterPath'), 'fallback for garbage ' . var_export($garbage, true));
        }
    }

    public function testSharedFenomCompileDirFollowsCurrentCachePath(): void
    {
        // #44: Fenom is a shared service; a per-call cachePath must
        // also retarget the compile dir on the second call in the same
        // request (the service itself is created only once).
        // #96: absolute cachePaths outside MODX_CORE_PATH are used as
        // given (temp dirs keep this off the real filesystem root).
        $base96 = sys_get_temp_dir() . '/pdotools44sync-' . uniqid('', true);
        $firstCache = $base96 . '/first';
        $secondCache = $base96 . '/second';
        $first = new \ModxPro\PdoTools\CoreTools($this->modx, ['cachePath' => $firstCache]);
        $fenom = $first->getFenom();
        $initial = $fenom->getCompileDir();

        $second = new \ModxPro\PdoTools\CoreTools($this->modx, ['cachePath' => $secondCache]);
        $this->assertSame($fenom, $second->getFenom());
        $this->assertNotSame($initial, $fenom->getCompileDir());
        $this->assertSame(
            $secondCache . '/file',
            rtrim($fenom->getCompileDir(null), '/')
        );
        $this->assertSame(
            ltrim($secondCache . '/file', '/'),
            $fenom->getCompileDir()
        );

        // The File provider captures elementsPath in its constructor;
        // a per-call value must retarget it as well (#44 re-review).
        $base = sys_get_temp_dir() . '/pdotools44-' . uniqid('', true);
        $firstElements = $base . '/first';
        $secondElements = $base . '/second';
        mkdir($firstElements, 0777, true);
        mkdir($secondElements, 0777, true);
        $first->config(['elementsPath' => $firstElements]);
        $first->getFenom();
        $this->assertSame(
            $firstElements,
            $fenom->getProvider('file')->getElementsPath()
        );
        $second->config(['elementsPath' => $secondElements]);
        $second->getFenom();
        $this->assertSame(
            $secondElements,
            $fenom->getProvider('file')->getElementsPath()
        );

        foreach ([$firstCache . '/file', $secondCache . '/file'] as $madeDir) {
            foreach (glob($madeDir . '/*') ?: [] as $madeFile) {
                @unlink($madeFile);
            }
            @rmdir($madeDir);
        }
        @rmdir($firstCache);
        @rmdir($secondCache);
        @rmdir($base96);
    }

    public function testGetFenomToleratesCustomClassWithoutFileProvider(): void
    {
        // #44 re-review: a custom pdotools_fenom_class that does not
        // register a 'file' provider must not fatal in getFenom().
        $this->modx->config['pdotools_fenom_class'] = 'ModxPro\\PdoTools\\Tests\\Unit\\CoreTools\\NoFileProviderFenomStub44';

        $tools = new \ModxPro\PdoTools\CoreTools($this->modx, ['cachePath' => '/tmp/pdotools44-nofile']);

        $this->assertInstanceOf(
            NoFileProviderFenomStub44::class,
            $tools->getFenom()
        );
    }

    public function testEventCustomizedCompileDirIsNotOverwrittenBySync(): void
    {
        // #44 re-review: a compile dir retargeted from a
        // pdoToolsOnFenomInit handler must win over the cachePath sync.
        $modx = new class extends \MODX\Revolution\modX {
            public function invokeEvent($name, array $params = [])
            {
                if ($name === 'pdoToolsOnFenomInit' && isset($params['fenom'])) {
                    $params['fenom']->setCompileDir('custom/compile44');
                }

                return [];
            }
        };

        $tools = new \ModxPro\PdoTools\CoreTools($modx, ['cachePath' => '/tmp/pdotools44-a']);
        $fenom = $tools->getFenom();
        $this->assertTrue($fenom->isCompileDirCustomized());
        $this->assertSame('custom/compile44', $fenom->getCompileDir());

        $other = new \ModxPro\PdoTools\CoreTools($modx, ['cachePath' => '/tmp/pdotools44-b']);
        $other->getFenom();
        $this->assertSame('custom/compile44', $fenom->getCompileDir());

        // #96: an absolute customized path is likewise kept as given.
        $absoluteCustom = sys_get_temp_dir() . '/pdotools44abs-' . uniqid('', true);
        $modxAbsolute = new class($absoluteCustom) extends \MODX\Revolution\modX {
            private string $customDir;

            public function __construct(string $customDir)
            {
                parent::__construct();
                $this->customDir = $customDir;
            }

            public function invokeEvent($name, array $params = [])
            {
                if ($name === 'pdoToolsOnFenomInit' && isset($params['fenom'])) {
                    $params['fenom']->setCompileDir($this->customDir);
                }

                return [];
            }
        };
        $absoluteTools = new \ModxPro\PdoTools\CoreTools($modxAbsolute, ['cachePath' => '/tmp/pdotools44-c']);
        $absoluteFenom = $absoluteTools->getFenom();
        $this->assertTrue($absoluteFenom->isCompileDirCustomized());
        $this->assertSame($absoluteCustom, rtrim($absoluteFenom->getCompileDir(null), '/'));
        $otherAbsolute = new \ModxPro\PdoTools\CoreTools($modxAbsolute, ['cachePath' => '/tmp/pdotools44-d']);
        $otherAbsolute->getFenom();
        $this->assertSame($absoluteCustom, rtrim($absoluteFenom->getCompileDir(null), '/'));
        @rmdir($absoluteCustom);
    }

    public function testEmptyCacheBaseNormalizesToFileDir(): void
    {
        // #44 re-review: cachePath='/' must not flip-flop the compile
        // dir between '/file' and 'file' on every getFenom() call.
        $tools = new \ModxPro\PdoTools\CoreTools($this->modx, ['cachePath' => '/']);

        $this->assertSame('file', $tools->getFenom()->getCompileDir());
        $this->assertSame('file', $tools->getFenom()->getCompileDir());
    }

    public function testPathPlaceholdersAreExpandedForCallValues(): void
    {
        // The placeholder expansion below the merge must still apply
        // to a per-call value (#44).
        $fresh = new \ModxPro\PdoTools\CoreTools($this->modx, [
            'elementsPath' => '{core_path}elements/custom/',
        ]);
        $this->assertStringEndsWith('elements/custom/', $fresh->config('elementsPath'));
        $this->assertStringNotContainsString('{core_path}', $fresh->config('elementsPath'));
    }
}
