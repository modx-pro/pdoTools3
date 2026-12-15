<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Fetch;

use ModxPro\PdoTools\Fetch;
use ModxPro\PdoTools\Tests\TestCase;
use MODX\Revolution\modX;

/**
 * #80: &includeContent governs whether the content column is exposed.
 * content may still be selected for a weblink target, but it is
 * removed from the row after [[+link]] has been computed.
 */
class IncludeContentGateTest extends TestCase
{
    private function modxWithExec(): modX
    {
        $modx = new class extends modX {
            public function exec($sql)
            {
                return 0;
            }

            public function makeUrl($id, $context = '', $args = '', $scheme = '')
            {
                return 'url-' . $id;
            }

            public function getFieldMeta($class, $package = '')
            {
                return ['id' => [], 'pagetitle' => [], 'content' => [], 'class_key' => []];
            }
        };

        // The stub's selectable list drives getSelectColumns().
        $modx->selectableColumns = [
            'modResource' => ['id', 'pagetitle', 'content', 'class_key'],
            'MODX\\Revolution\\modResource' => ['id', 'pagetitle', 'content', 'class_key'],
        ];

        return $modx;
    }

    public function testHideContentUnlessIncluded(): void
    {
        $fetch = new Fetch($this->modx, []);
        $row = ['id' => 1, 'content' => 'body'];

        // Not configured at all: historical behaviour, keep.
        $this->assertSame($row, $fetch->hideContentUnlessIncluded($row));

        $fetch = new Fetch($this->modx, ['includeContent' => 0]);
        $this->assertSame(['id' => 1], $fetch->hideContentUnlessIncluded($row));

        $fetch = new Fetch($this->modx, ['includeContent' => 1]);
        $this->assertSame($row, $fetch->hideContentUnlessIncluded($row));
    }

    /**
     * @param bool|string $includeContent
     * @param bool|string $useWeblinkUrl
     * @dataProvider selectGateProvider
     */
    public function testShouldSelectContent($includeContent, $useWeblinkUrl, bool $expected): void
    {
        $config = ['useWeblinkUrl' => $useWeblinkUrl];
        if ($includeContent !== 'unset') {
            $config['includeContent'] = $includeContent;
        }
        $fetch = new Fetch($this->modx, $config);

        $this->assertSame($expected, $fetch->shouldSelectContent());
    }

    public static function selectGateProvider(): array
    {
        return [
            'unset includeContent is kept' => ['unset', false, true],
            'off and no weblink dropped' => [0, false, false],
            'off with weblink kept for target' => [0, true, true],
            'on kept' => [1, false, true],
        ];
    }

    /**
     * @return array<int, string>
     */
    private function capturedSelects(array $config): array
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

        $fetch = new Fetch($this->modxWithExec(), $config);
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

    public function testAddSelectsExcludesContentWhenGateClosed(): void
    {
        $joined = implode(',', $this->capturedSelects(['includeContent' => 0, 'useWeblinkUrl' => 0]));
        $this->assertStringNotContainsString('`content`', $joined);
        $this->assertStringContainsString('`pagetitle`', $joined);
    }

    public function testAddSelectsKeepsContentForWeblinkTarget(): void
    {
        $joined = implode(',', $this->capturedSelects(['includeContent' => 0, 'useWeblinkUrl' => 1]));
        $this->assertStringContainsString('`content`', $joined);
    }

    private function makeRunFetch(array $config): Fetch
    {
        $rows = [['id' => 1, 'pagetitle' => 'T80', 'content' => 'SECRET80']];
        $stmt = new class($rows) {
            private array $rows;

            public function __construct(array $rows)
            {
                $this->rows = $rows;
            }

            public function execute(): bool
            {
                return true;
            }

            public function fetchAll($mode = null): array
            {
                return $this->rows;
            }
        };
        $query = new class($stmt) {
            public object $stmt;

            public function __construct(object $stmt)
            {
                $this->stmt = $stmt;
            }

            public function prepare(): bool
            {
                return true;
            }

            public function toSQL(): string
            {
                return 'SELECT 1';
            }
        };

        $fetch = new class($this->modxWithExec(), $config) extends Fetch {
            // run() rebuilds the query and re-applies all add* steps;
            // isolate it to the output branches under test.
            public function makeQuery()
            {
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

            public function addWhere()
            {
            }

            public function addSort()
            {
            }

            public function prepareQuery()
            {
                return true;
            }

            protected function isQueryAllowed()
            {
                return true;
            }

            public function getChunk($name = '', array $properties = [], $fastMode = false)
            {
                return json_encode($properties);
            }
        };

        $property = new \ReflectionProperty(Fetch::class, 'query');
        $property->setAccessible(true);
        $property->setValue($fetch, $query);

        return $fetch;
    }

    public function testRunJsonHidesContentUnlessIncluded(): void
    {
        $fetch = $this->makeRunFetch(['return' => 'json', 'includeContent' => 0, 'useWeblinkUrl' => 1]);
        $out = (string)$fetch->run();
        $this->assertStringNotContainsString('SECRET80', $out);
        $this->assertStringNotContainsString('"content"', $out);

        $fetch = $this->makeRunFetch(['return' => 'json', 'includeContent' => 1]);
        $out = (string)$fetch->run();
        $this->assertStringContainsString('SECRET80', $out);
    }

    public function testRunSerializeHidesContentUnlessIncluded(): void
    {
        $fetch = $this->makeRunFetch(['return' => 'serialize', 'includeContent' => 0, 'useWeblinkUrl' => 1]);
        $rows = unserialize((string)$fetch->run());
        $this->assertIsArray($rows);
        $this->assertArrayNotHasKey('content', $rows[0]);
    }

    public function testRunChunksHidesContentUnlessIncluded(): void
    {
        $fetch = $this->makeRunFetch(['includeContent' => 0, 'useWeblinkUrl' => 1]);
        $out = (string)$fetch->run();
        $this->assertStringNotContainsString('SECRET80', $out);
        $this->assertStringContainsString('T80', $out);
    }

    /**
     * #204: an explicit content in the caller's &select counts as
     * a request for the field even with &includeContent off.
     *
     * @dataProvider explicitContentSelectProvider
     * @param string|array $select
     */
    public function testHideKeepsExplicitlySelectedContent($select): void
    {
        $fetch = new Fetch($this->modx, ['includeContent' => 0, 'select' => $select]);
        $row = ['id' => 1, 'content' => 'body'];

        $this->assertTrue($fetch->selectIncludesContent($select));
        $this->assertSame($row, $fetch->hideContentUnlessIncluded($row));
        $this->assertTrue($fetch->shouldSelectContent());
    }

    public static function explicitContentSelectProvider(): array
    {
        return [
            'plain CSV' => ['id,pagetitle,content'],
            'qualified' => ['modResource.id,modResource.content'],
            'backticked' => ['`modResource`.`id`,`modResource`.`content`'],
            'any alias' => ['res.content'],
            'case-insensitive column' => ['id,Content'],
            'star' => ['id,*'],
            'all' => ['all'],
            'AS content' => ['id,MD5(pagetitle) AS content'],
            'JSON string' => ['{"modResource":"id,content"}'],
            'JSON list' => ['["id","content"]'],
            'array alias fields' => [['modResource' => 'id,content']],
            'array plain list' => [['id', 'content']],
        ];
    }

    /**
     * #204: without an explicit content in &select the #80 gate
     * is unchanged.
     *
     * @dataProvider noContentSelectProvider
     * @param string|array $select
     */
    public function testHideStillHidesWhenContentNotSelected($select): void
    {
        $fetch = new Fetch($this->modx, ['includeContent' => 0, 'select' => $select]);
        $row = ['id' => 1, 'content' => 'body'];

        $this->assertFalse($fetch->selectIncludesContent($select));
        $this->assertSame(['id' => 1], $fetch->hideContentUnlessIncluded($row));
        $this->assertFalse($fetch->shouldSelectContent());
    }

    public static function noContentSelectProvider(): array
    {
        return [
            'empty' => [''],
            'plain without content' => ['id,pagetitle'],
            'qualified without content' => ['modResource.id,modResource.pagetitle'],
            'similar column name' => ['id,mycontent'],
            'expression over content' => ['id,MD5(content)'],
            'renamed away by AS' => ['id,content AS body204'],
            'JSON without content' => ['{"modResource":"id,pagetitle"}'],
        ];
    }

    public function testExplicitSelectViaConfigSetterIsHonored(): void
    {
        $fetch = new Fetch($this->modx, ['includeContent' => 0]);
        $row = ['id' => 1, 'content' => 'body'];

        $this->assertSame(['id' => 1], $fetch->hideContentUnlessIncluded($row));

        $fetch->config(['select' => 'id,content']);
        $this->assertSame($row, $fetch->hideContentUnlessIncluded($row));
    }

    public function testSelectIncludesContentHandlesNullAndMalformedJson(): void
    {
        $fetch = new Fetch($this->modx, ['includeContent' => 0, 'select' => 'id,content']);

        // No-arg reads the latch; explicit nulls are plain false
        // (no recursion back into the current config).
        $this->assertTrue($fetch->selectIncludesContent());
        $this->assertFalse($fetch->selectIncludesContent(null));
        $this->assertFalse($fetch->selectIncludesContent(['id', null, 'pagetitle']));
        $this->assertFalse($fetch->selectIncludesContent('{"modResource":null}'));
        $this->assertFalse($fetch->selectIncludesContent('[content,'));
        $this->assertFalse($fetch->selectIncludesContent('{"modResource":"id,content"'));
    }

    public function testLatchTransitionsFollowSetConfigAndReset(): void
    {
        $fetch = new Fetch($this->modx, ['includeContent' => 0, 'select' => 'id,content']);
        $row = ['id' => 1, 'content' => 'body'];
        $this->assertSame($row, $fetch->hideContentUnlessIncluded($row));

        // A fresh setConfig without select resets the latch.
        $fetch->setConfig(['includeContent' => 0]);
        $this->assertFalse($fetch->selectIncludesContent());
        $this->assertSame(['id' => 1], $fetch->hideContentUnlessIncluded($row));

        // The config() setter with select turns it back on.
        $fetch->config(['select' => 'id,content']);
        $this->assertSame($row, $fetch->hideContentUnlessIncluded($row));

        // Snippets with an internal select list reset it explicitly.
        $fetch->setContentExplicitlySelected(false);
        $this->assertFalse($fetch->selectIncludesContent());
        $this->assertSame(['id' => 1], $fetch->hideContentUnlessIncluded($row));
    }

    public function testInternalAutoSelectDoesNotCountAsExplicit(): void
    {
        // #80+#204: the weblink auto-select includes content
        // internally, but that list must not keep the field exposed.
        $query = new class {
            /** @var array<int, mixed> */
            public $selects = [];

            public function select($fields)
            {
                $this->selects[] = $fields;

                return $this;
            }
        };
        $fetch = new Fetch($this->modxWithExec(), ['includeContent' => 0, 'useWeblinkUrl' => 1]);
        $property = new \ReflectionProperty(Fetch::class, 'query');
        $property->setAccessible(true);
        $property->setValue($fetch, $query);

        $fetch->addSelects();

        $this->assertFalse($fetch->selectIncludesContent());
        $this->assertSame(['id' => 1], $fetch->hideContentUnlessIncluded(['id' => 1, 'content' => 'body']));
    }

    public function testRunJsonKeepsExplicitlySelectedContent(): void
    {
        $fetch = $this->makeRunFetch([
            'return' => 'json',
            'includeContent' => 0,
            'select' => 'id,pagetitle,content',
        ]);
        $out = (string)$fetch->run();
        $this->assertStringContainsString('SECRET80', $out);
        $this->assertStringContainsString('"content"', $out);
    }
}
