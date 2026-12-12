<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Fetch;

use ModxPro\PdoTools\Fetch;
use ModxPro\PdoTools\Tests\TestCase;

class AddSelectsPkTest extends TestCase
{
    /**
     * @param object|null $modx custom stub modX (defaults to the TestCase stub)
     * @return array<int, string>
     */
    private function capturedSelects(array $config, $modx = null): array
    {
        $query = new class {
            /** @var array<int, mixed> */
            public $selects = [];

            public function select($fields)
            {
                $this->selects[] = $fields;

                return $this;
            }
        };

        $fetch = new Fetch($modx ?? $this->modx, $config);
        $property = new \ReflectionProperty(Fetch::class, 'query');
        $property->setAccessible(true);
        $property->setValue($fetch, $query);

        $fetch->addSelects();

        $flat = [];
        foreach ($query->selects as $select) {
            $flat[] = is_array($select) ? implode(',', $select) : (string)$select;
        }

        return $flat;
    }

    public function testCheckPermissionsForcesPkIntoSelect(): void
    {
        // #88: without the PK in the row, checkPermissions() cannot bind
        // policies and protected rows leak — so addSelects must add it.
        $selects = $this->capturedSelects([
            'select' => 'pagetitle',
            'checkPermissions' => 'list',
        ]);
        $joined = implode(',', $selects);

        $this->assertStringContainsString('`modResource`.`pagetitle`', $joined);
        $this->assertStringContainsString('`modResource`.`id`', $joined);
    }

    public function testNoPkForcedWithoutCheckPermissions(): void
    {
        $selects = $this->capturedSelects(['select' => 'pagetitle']);
        $joined = implode(',', $selects);

        $this->assertStringContainsString('`modResource`.`pagetitle`', $joined);
        $this->assertStringNotContainsString('`modResource`.`id`', $joined);
    }

    public function testRawBacktickedSelectGetsPkAppended(): void
    {
        $joined = implode(',', $this->capturedSelects([
            'select' => '`modResource`.`pagetitle`',
            'checkPermissions' => 'list',
        ]));

        $this->assertStringContainsString('`modResource`.`id`', $joined);
    }

    public function testSelectWithAsAliasGetsPkAppended(): void
    {
        $joined = implode(',', $this->capturedSelects([
            'select' => 'pagetitle AS title',
            'checkPermissions' => 'list',
        ]));

        $this->assertStringContainsString('`modResource`.`id`', $joined);
    }

    public function testIdAliasedAwayStillForcesRealPk(): void
    {
        $joined = implode(',', $this->capturedSelects([
            'select' => 'id AS rid',
            'checkPermissions' => 'list',
        ]));

        $this->assertStringContainsString('`modResource`.`id`', $joined);
    }

    public function testFunctionSelectDoesNotCountAsPk(): void
    {
        $joined = implode(',', $this->capturedSelects([
            'select' => 'MD5(id) AS h',
            'checkPermissions' => 'list',
        ]));

        $this->assertStringContainsString('`modResource`.`id`', $joined);
    }

    public function testAlreadySelectedPkIsNotDuplicated(): void
    {
        $joined = implode(',', $this->capturedSelects([
            'select' => 'id,pagetitle',
            'checkPermissions' => 'list',
        ]));

        $this->assertSame(1, substr_count($joined, '`modResource`.`id`'));
    }

    public function testNonIdPkIsForced(): void
    {
        $modx = new class extends \MODX\Revolution\modX {
            public function getPK($class)
            {
                return 'uid';
            }
        };
        $modx->selectableColumns = [\MODX\Revolution\modResource::class => ['uid', 'pagetitle']];

        $joined = implode(',', $this->capturedSelects([
            'select' => 'pagetitle',
            'checkPermissions' => 'list',
        ], $modx));

        $this->assertStringContainsString('`modResource`.`uid`', $joined);
    }

    public function testShortClassNameStillForcesPk(): void
    {
        // Snippet DB properties default the class to the short name
        // 'modResource'; the loop resolves it to the FQCN — normalization
        // must still recognize the main alias (pass 2 re-review, #88).
        $joined = implode(',', $this->capturedSelects([
            'class' => 'modResource',
            'select' => 'pagetitle',
            'checkPermissions' => 'list',
        ]));

        $this->assertStringContainsString('`modResource`.`id`', $joined);
    }

    public function testBacktickedAsAliasWithSpaceStillForcesPk(): void
    {
        $joined = implode(',', $this->capturedSelects([
            'select' => '`modResource`.`id` AS `my id`',
            'checkPermissions' => 'list',
        ]));

        $this->assertSame(2, substr_count($joined, '`modResource`.`id`'));
    }

    public function testArraySelectGetsPkAppended(): void
    {
        // #88 Codecov follow-up: the array (JSON) form of select reaches
        // the force block as an array, so the PK must be appended as an
        // element rather than concatenated into a string.
        $joined = implode(',', $this->capturedSelects([
            'select' => ['modResource' => ['pagetitle']],
            'checkPermissions' => 'list',
        ]));

        $this->assertStringContainsString('pagetitle', $joined);
        $this->assertStringContainsString('`modResource`.`id`', $joined);
    }

    public function testEmptyFieldInSelectListIsSkipped(): void
    {
        // #88 Codecov follow-up: an empty element between commas in a
        // raw select string must be skipped by the PK detection, and
        // the real PK still forced.
        $joined = implode(',', $this->capturedSelects([
            'select' => '`modResource`.`pagetitle`,,`modResource`.`menuindex`',
            'checkPermissions' => 'list',
        ]));

        $this->assertStringContainsString('`modResource`.`id`', $joined);
    }

    public function testCompositePkForcesAllComponents(): void
    {
        $modx = new class extends \MODX\Revolution\modX {
            public function getPK($class)
            {
                return ['a', 'b'];
            }
        };
        $modx->selectableColumns = [\MODX\Revolution\modResource::class => ['a', 'b', 'pagetitle']];

        $joined = implode(',', $this->capturedSelects([
            'select' => 'pagetitle',
            'checkPermissions' => 'list',
        ], $modx));

        $this->assertStringContainsString('`modResource`.`a`', $joined);
        $this->assertStringContainsString('`modResource`.`b`', $joined);
    }
}
