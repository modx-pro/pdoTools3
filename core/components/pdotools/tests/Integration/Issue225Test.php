<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Integration;

use MODX\Revolution\modPlugin;
use MODX\Revolution\modPluginEvent;
use ModxPro\PdoTools\Parsing\Parser;

/**
 * #225: initializing Fenom fires pdoToolsOnFenomInit. MODX leaves that
 * nested event on $modx->event, so a static plugin loaded afterwards
 * sees the wrong name and skips its own switch branch.
 */
class Issue225Test extends ModxTestCase
{
    public function testFenomInitDoesNotReplaceTheOuterEvent(): void
    {
        $modx = self::$modx;
        $outer = $modx->event;
        $outerClone = $modx->Event;

        $event = new \stdClass();
        $event->name = 'OnSiteRefresh';
        $modx->event = $event;
        $modx->Event = clone $event;

        try {
            $this->resetFenomService();
            $modx->services->get('pdotools')->getFenom();

            $this->assertSame('OnSiteRefresh', $modx->event->name);
        } finally {
            $modx->event = $outer;
            $modx->Event = $outerClone;
        }
    }

    public function testStaticPluginKeepsOnSiteRefreshWhenFenomInitializes(): void
    {
        $modx = self::$modx;
        $parser = $modx->getParser();
        if (!$parser instanceof Parser) {
            $this->markTestSkipped('modParser.class is not pdoTools on this install.');
        }

        $suffix = bin2hex(random_bytes(4));
        $tmpDir = MODX_CORE_PATH . 'components/pdotools/tests/tmp';
        if (!is_dir($tmpDir) && !mkdir($tmpDir, 0777, true) && !is_dir($tmpDir)) {
            $this->fail('Cannot create tests/tmp for issue 225 fixtures');
        }

        $pluginFile = $tmpDir . '/issue225_plugin_' . $suffix . '.php';
        $markerFile = $tmpDir . '/issue225_seen_' . $suffix . '.txt';
        $fenomMarker = $tmpDir . '/issue225_fenom_' . $suffix . '.txt';
        $pluginAName = '__test_issue225_fenom_' . $suffix;
        $pluginBName = '__test_issue225_static_' . $suffix;

        $pluginA = null;
        $pluginB = null;
        $previousFenomParser = $modx->getOption('pdotools_fenom_parser', null, null);
        $previousEvent = $modx->event;
        $previousEventClone = $modx->Event;

        file_put_contents(
            $pluginFile,
            "<?php\nfile_put_contents(" . var_export($markerFile, true)
            . ", (string)\$modx->event->name);\n"
        );

        try {
            $pluginA = $this->createPlugin(
                $pluginAName,
                'file_put_contents(' . var_export($fenomMarker, true) . ", '1');\n",
                false,
                ''
            );
            $this->attachEvent($pluginA, 'pdoToolsOnFenomInit');

            $relativeStatic = 'core/components/pdotools/tests/tmp/issue225_plugin_' . $suffix . '.php';
            $pluginB = $this->createPlugin($pluginBName, '', true, $relativeStatic);
            // Run before the static pdoTools plugin: otherwise that plugin
            // loads first, initializes Fenom, and invokeEvent() resets the
            // event name before this fixture runs.
            $this->attachEvent($pluginB, 'OnSiteRefresh', -200);

            $modx->setOption('pdotools_fenom_parser', true);
            $modx->services->get('pdotools')->setConfig();

            $modx->cacheManager->refresh();
            if ($modx->context) {
                $modx->context->prepare(true);
            }

            $this->resetFenomService();
            $includes = $modx->getCachePath() . 'includes/';
            if (is_dir($includes)) {
                $modx->cacheManager->deleteTree($includes);
            }
            if (is_file($markerFile)) {
                unlink($markerFile);
            }
            if (is_file($fenomMarker)) {
                unlink($fenomMarker);
            }

            $modx->invokeEvent('OnSiteRefresh');

            $this->assertFileExists($fenomMarker, 'pdoToolsOnFenomInit did not run during OnSiteRefresh');
            $this->assertFileExists($markerFile, 'Static OnSiteRefresh plugin did not run');
            $this->assertSame('OnSiteRefresh', (string)file_get_contents($markerFile));
        } finally {
            $modx->event = $previousEvent;
            $modx->Event = $previousEventClone;
            $modx->setOption('pdotools_fenom_parser', $previousFenomParser);
            if ($modx->services->has('pdotools')) {
                $modx->services->get('pdotools')->setConfig();
            }
            if ($pluginA instanceof modPlugin) {
                $pluginA->remove();
            }
            if ($pluginB instanceof modPlugin) {
                $pluginB->remove();
            }
            if (is_file($pluginFile)) {
                unlink($pluginFile);
            }
            if (is_file($markerFile)) {
                unlink($markerFile);
            }
            if (is_file($fenomMarker)) {
                unlink($fenomMarker);
            }
            $modx->cacheManager->refresh();
            if ($modx->context) {
                $modx->context->prepare(true);
            }
        }
    }

    private function createPlugin(string $name, string $code, bool $static, string $staticFile): modPlugin
    {
        $plugin = self::$modx->newObject(modPlugin::class);
        $plugin->set('name', $name);
        $plugin->set('disabled', false);
        $plugin->set('static', $static);
        $plugin->set('source', 1);
        $plugin->set('static_file', $staticFile);
        if (!$static) {
            $plugin->setContent($code);
        }
        $this->assertTrue((bool)$plugin->save(), 'Cannot save plugin ' . $name);

        return $plugin;
    }

    private function attachEvent(modPlugin $plugin, string $eventName, int $priority = 0): void
    {
        $pluginEvent = self::$modx->newObject(modPluginEvent::class);
        $pluginEvent->fromArray([
            'pluginid' => $plugin->get('id'),
            'event' => $eventName,
            'priority' => $priority,
            'propertyset' => 0,
        ], '', true, true);
        $this->assertTrue((bool)$pluginEvent->save(), 'Cannot attach ' . $eventName);
    }

    private function resetFenomService(): void
    {
        if (self::$modx->services->offsetExists('fenom')) {
            self::$modx->services->offsetUnset('fenom');
        }
    }
}
