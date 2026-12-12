<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Fetch;

use MODX\Revolution\modSystemSetting;
use ModxPro\PdoTools\Fetch;
use ModxPro\PdoTools\Tests\TestCase;

class RejectLogTest extends TestCase
{
    public function testGetCollectionRejectSetsPdoToolsLogPlaceholder(): void
    {
        // #50/#108: the reject path in getCollection() must populate the
        // pdoTools.log placeholder exactly like the success path. The
        // harness skips query building/execution (no DB in unit env) but
        // keeps the real isQueryAllowed() security check.
        $this->modx->classMap[modSystemSetting::class] = ['table' => 'modx_system_settings'];
        $this->modx->setPlaceholder('pdoTools.log', null);

        $fetch = new class($this->modx, []) extends Fetch {
            public function makeQuery()
            {
                $this->query = new class {
                    public function where($where)
                    {
                        return $this;
                    }

                    public function having($having)
                    {
                        return $this;
                    }

                    public function toSQL()
                    {
                        return 'SELECT id FROM modx_system_settings';
                    }

                    public function __call($name, $args)
                    {
                        return $this;
                    }
                };
            }

            public function addTVFilters()
            {
            }

            public function addTVs()
            {
            }

            public function addJoins()
            {
            }

            public function addGrouping()
            {
            }

            public function addSelects()
            {
            }

            public function addSort()
            {
            }

            public function prepareQuery()
            {
            }
        };

        $rows = $fetch->getCollection(modSystemSetting::class, [], []);

        $this->assertSame([], $rows);
        $log = $this->modx->getPlaceholder('pdoTools.log');
        $this->assertIsString($log);
        $this->assertStringContainsString('Query rejected by security check (class)', $log);
        $this->assertStringContainsString('modSystemSetting', $log);
    }
}
