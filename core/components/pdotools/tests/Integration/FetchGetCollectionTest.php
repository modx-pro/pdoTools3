<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Integration;

use MODX\Revolution\modSystemSetting;
use MODX\Revolution\modUser;
use ModxPro\PdoTools\Fetch;

class FetchGetCollectionTest extends ModxTestCase
{
    private function pinSecurityOptions(): void
    {
        // Pin the documented defaults at runtime so the test does not
        // depend on whatever a customized stand DB happens to carry.
        self::$modx->setOption(
            'pdotools_denied_classes',
            'MODX\\Revolution\\modSession,MODX\\Revolution\\modSystemSetting,MODX\\Revolution\\modUserSetting'
        );
        self::$modx->setOption('pdotools_remove_user_sensitive_data', true);
    }

    public function testRejectSetsPdoToolsLogPlaceholder(): void
    {
        $this->pinSecurityOptions();
        // #50: modSystemSetting is in the default denied classes, so the
        // query is rejected. The pdoTools.log placeholder must still be
        // populated (with the reject timings), not left null/stale.
        self::$modx->setPlaceholder('pdoTools.log', null);

        /** @var Fetch $fetch */
        $fetch = self::$modx->services->get(Fetch::class);
        $rows = $fetch->getCollection(modSystemSetting::class, [], []);

        $this->assertSame([], $rows);
        $log = self::$modx->getPlaceholder('pdoTools.log');
        $this->assertIsString($log);
        $this->assertStringContainsString('Query rejected by security check (class)', $log);
        $this->assertStringContainsString('modSystemSetting', $log);
    }

    public function testSensitiveFieldRejectSetsPdoToolsLogPlaceholder(): void
    {
        $this->pinSecurityOptions();
        self::$modx->setPlaceholder('pdoTools.log', null);

        /** @var Fetch $fetch */
        $fetch = self::$modx->services->get(Fetch::class);
        $rows = $fetch->getCollection(modUser::class, [], [
            'select' => 'id,password',
        ]);

        $this->assertSame([], $rows);
        $log = self::$modx->getPlaceholder('pdoTools.log');
        $this->assertIsString($log);
        $this->assertStringContainsString('Query rejected by security check (user field)', $log);
    }
}
