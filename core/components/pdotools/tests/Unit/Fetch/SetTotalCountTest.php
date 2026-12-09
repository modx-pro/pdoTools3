<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Fetch;

use ModxPro\PdoTools\Fetch;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * MySQL 8.4 removed SQL_CALC_FOUND_ROWS: setTotal() must count via the same
 * SELECT wrapped as a derived table, without LIMIT/OFFSET and with bindings.
 */
final class SetTotalCountTest extends TestCase
{
    private function makeQuery(int $limit, int $offset, array $columns = [], array $metadata = [], array $options = []): object
    {
        return new class($limit, $offset, $columns, $metadata, $options) {
            public array $query;
            public string $sql = '';
            public array $bindings = [];
            public object $stmt;
            public int $constructs = 0;
            private array $options;

            public function __construct(int $limit, int $offset, array $columns, array $metadata, array $options)
            {
                $this->options = $options;
                $this->query = [
                    'limit' => $limit,
                    'offset' => $offset,
                    'columns' => $columns ?: ['`modResource`.`id`', '`Data`.`price`'],
                    'distinct' => $options['distinct'] ?? '',
                    'sortby' => $options['sortby'] ?? [],
                ];
                $metadata = $metadata ?: [
                    ['name' => 'id', 'table' => 'modResource'],
                    ['name' => 'price', 'table' => 'Data'],
                ];
                $this->stmt = new class($metadata) {
                    private array $metadata;

                    public function __construct(array $metadata)
                    {
                        $this->metadata = $metadata;
                    }

                    public function columnCount(): int
                    {
                        return count($this->metadata);
                    }

                    public function getColumnMeta(int $column): array
                    {
                        return $this->metadata[$column];
                    }
                };
                $this->construct();
            }

            public function limit(int $limit, int $offset = 0): self
            {
                $this->query['limit'] = $limit;
                $this->query['offset'] = $offset;

                return $this;
            }

            public function construct(): bool
            {
                $this->constructs++;
                if (!empty($this->options['failOnConstruct']) && $this->constructs > 1) {
                    return false;
                }
                $this->bindings = [
                    ['value' => 100, 'type' => PDO::PARAM_INT, 'length' => 0],
                ];
                $columns = [];
                foreach ($this->query['columns'] as $alias => $column) {
                    $ignoreAlias = is_int($alias);
                    $escape = !preg_match('/\bAS\b/i', $column) && !preg_match('/\./', $column) && !preg_match('/\(/', $column);
                    $column = $escape ? '`' . trim($column, '`') . '`' : trim($column);
                    if (!$ignoreAlias) {
                        $alias = $escape ? '`' . trim($alias, '`') . '`' : $alias;
                        $columns[] = $column . ' AS ' . $alias;
                    } else {
                        $columns[] = $column;
                    }
                }
                $this->sql = 'SELECT '
                    . ($this->query['distinct'] !== '' ? $this->query['distinct'] . ' ' : '')
                    . implode(', ', $columns)
                    . ' FROM `modx_site_content` AS `modResource`'
                    . ' LEFT JOIN `modx_ms3_products` AS `Data` ON `modResource`.`id` = `Data`.`id`'
                    . ' WHERE `Data`.`price` > ?';
                $groupby = $this->options['groupby'] ?? '`modResource`.`id`';
                if ($groupby !== '') {
                    $this->sql .= ' GROUP BY ' . $groupby;
                }
                $having = $this->options['having'] ?? 'COUNT(`Data`.`id`) > 0';
                if ($having !== '') {
                    $this->sql .= ' HAVING ' . $having;
                }
                foreach ($this->query['sortby'] as $sortby) {
                    $this->sql .= ' ORDER BY ' . $sortby['column'] . ' ' . $sortby['direction'];
                }
                if ($this->query['limit'] > 0) {
                    $this->sql .= ' LIMIT ';
                    if ($this->query['offset'] > 0) {
                        $this->sql .= $this->query['offset'] . ', ';
                    }
                    $this->sql .= $this->query['limit'];
                }

                return true;
            }
        };
    }

    private function makeModx(bool $prepareSucceeds = true, bool $executeSucceeds = true, bool $fetchSucceeds = true): object
    {
        return new class($prepareSucceeds, $executeSucceeds, $fetchSucceeds) {
            public ?string $sql = null;
            public array $bindings = [];
            public array $placeholders = [];
            public array $logs = [];
            public float $queryTime = 0.0;
            public int $executedQueries = 0;
            public int $prepareCalls = 0;
            public int $executeCalls = 0;

            public function __construct(private bool $prepareSucceeds, private bool $executeSucceeds, private bool $fetchSucceeds)
            {
            }

            public function prepare(string $sql)
            {
                $this->prepareCalls++;
                $this->sql = $sql;
                if (!$this->prepareSucceeds) {
                    return false;
                }

                return new class($this, $this->executeSucceeds, $this->fetchSucceeds) {
                    public function __construct(private object $captured, private bool $executeSucceeds, private bool $fetchSucceeds)
                    {
                    }

                    public function bindValue($key, $value, int $type = PDO::PARAM_STR): bool
                    {
                        $this->captured->bindings[] = ['key' => $key, 'value' => $value, 'type' => $type];

                        return true;
                    }

                    public function execute(): bool
                    {
                        $this->captured->executeCalls++;

                        return $this->executeSucceeds;
                    }

                    public function fetch(int $mode = PDO::FETCH_ASSOC)
                    {
                        return $this->fetchSucceeds ? 42 : false;
                    }

                    public function errorInfo(): array
                    {
                        return ['HY000', 1234, 'count failed'];
                    }
                };
            }

            public function setPlaceholder(string $key, $value): void
            {
                $this->placeholders[$key] = $value;
            }

            public function log(int $level, string $message): void
            {
                $this->logs[] = $message;
            }
        };
    }

    private function makeFetch(object $query, object $modx): Fetch
    {
        $fetch = (new \ReflectionClass(Fetch::class))->newInstanceWithoutConstructor();

        foreach (['modx' => $modx, 'config' => ['setTotal' => true, 'return' => 'data', 'totalVar' => 'total'], 'query' => $query, 'time' => microtime(true)] as $property => $value) {
            $prop = new \ReflectionProperty(Fetch::class, $property);
            $prop->setAccessible(true);
            $prop->setValue($fetch, $value);
        }

        return $fetch;
    }

    public static function limitProvider(): array
    {
        return [
            'without limit' => [0, 0],
            'limit' => [10, 0],
            'limit with offset' => [10, 20],
        ];
    }

    /**
     * @dataProvider limitProvider
     */
    public function testTotalUsesDerivedCountWithBindingsAndWithoutLimit(int $limit, int $offset): void
    {
        $query = $this->makeQuery($limit, $offset);
        $originalSql = $query->sql;
        $originalBindings = $query->bindings;
        $originalStatement = $query->stmt;
        $originalLimit = $query->query;
        $modx = $this->makeModx();

        $fetch = $this->makeFetch($query, $modx);
        $fetch->setTotal();

        self::assertStringStartsWith('SELECT COUNT(*) FROM (SELECT `modResource`.`id`', (string) $modx->sql);
        self::assertStringEndsWith(') AS `_pdo_total`', (string) $modx->sql);
        self::assertStringContainsString('GROUP BY `modResource`.`id` HAVING COUNT(`Data`.`id`) > 0', (string) $modx->sql);
        self::assertStringNotContainsString('SQL_CALC_FOUND_ROWS', (string) $modx->sql);
        self::assertStringNotContainsString('LIMIT', (string) $modx->sql);
        self::assertSame([
            ['key' => 1, 'value' => 100, 'type' => PDO::PARAM_INT],
        ], $modx->bindings);
        self::assertSame(['total' => 42], $modx->placeholders);
        self::assertSame(1, $modx->prepareCalls);
        self::assertSame(1, $modx->executeCalls);
        self::assertSame(1, $modx->executedQueries);

        self::assertSame($originalSql, $query->sql);
        self::assertSame($originalBindings, $query->bindings);
        self::assertSame($originalStatement, $query->stmt);
        self::assertSame($originalLimit, $query->query);
        self::assertSame(1, $query->constructs);
    }

    public function testTotalSkippedWhenSetTotalDisabled(): void
    {
        $query = $this->makeQuery(10, 20);
        $modx = $this->makeModx();
        $fetch = $this->makeFetch($query, $modx);

        $config = new \ReflectionProperty(Fetch::class, 'config');
        $config->setAccessible(true);
        $config->setValue($fetch, ['setTotal' => false, 'return' => 'data', 'totalVar' => 'total']);

        $fetch->setTotal();

        self::assertSame(0, $modx->prepareCalls);
        self::assertSame([], $modx->placeholders);
        self::assertSame(1, $query->constructs);
    }

    public function testPrepareFailureDoesNotExecuteOrOverwriteTotal(): void
    {
        $query = $this->makeQuery(10, 20);
        $modx = $this->makeModx(false);
        $modx->placeholders = ['total' => 7];
        $fetch = $this->makeFetch($query, $modx);

        $fetch->setTotal();

        self::assertSame(1, $modx->prepareCalls);
        self::assertSame(0, $modx->executeCalls);
        self::assertSame(['total' => 7], $modx->placeholders);
        self::assertSame(['[pdoTools] Could not prepare total rows query'], $modx->logs);
    }

    public function testExecuteFailureDoesNotOverwriteTotal(): void
    {
        $query = $this->makeQuery(10, 20);
        $modx = $this->makeModx(true, false);
        $modx->placeholders = ['total' => 7];
        $fetch = $this->makeFetch($query, $modx);

        $fetch->setTotal();

        self::assertSame(1, $modx->executeCalls);
        self::assertSame(['total' => 7], $modx->placeholders);
        self::assertSame(['[pdoTools] Could not execute total rows query: count failed'], $modx->logs);
    }

    public function testFetchFailureDoesNotOverwriteTotal(): void
    {
        $query = $this->makeQuery(10, 20);
        $modx = $this->makeModx(true, true, false);
        $modx->placeholders = ['total' => 7];
        $fetch = $this->makeFetch($query, $modx);

        $fetch->setTotal();

        self::assertSame(1, $modx->executeCalls);
        self::assertSame(['total' => 7], $modx->placeholders);
        self::assertSame(['[pdoTools] Could not fetch total rows count'], $modx->logs);
    }

    public function testConstructFailureDoesNotPrepareOrOverwriteTotal(): void
    {
        $query = $this->makeQuery(10, 20, [], [], ['failOnConstruct' => true]);
        $modx = $this->makeModx();
        $modx->placeholders = ['total' => 7];
        $fetch = $this->makeFetch($query, $modx);

        $fetch->setTotal();

        self::assertSame(0, $modx->prepareCalls);
        self::assertSame(0, $modx->executeCalls);
        self::assertSame(['total' => 7], $modx->placeholders);
        self::assertSame(['[pdoTools] Could not construct total rows query'], $modx->logs);
    }

    public function testDuplicateImplicitColumnsReceiveSyntheticAliases(): void
    {
        $query = $this->makeQuery(0, 0, ['`Person`.`id`', '`Data`.`id`'], [
            ['name' => 'id', 'table' => 'Person'],
            ['name' => 'id', 'table' => 'Data'],
        ]);
        $modx = $this->makeModx();

        $this->makeFetch($query, $modx)->setTotal();

        self::assertStringContainsString(
            'SELECT `Person`.`id` AS `_pdo_total_0`, `Data`.`id` AS `_pdo_total_1` FROM',
            (string) $modx->sql
        );
    }

    public function testAssociativeAndUniqueExplicitAliasesArePreserved(): void
    {
        $query = $this->makeQuery(0, 0, [
            'first' => '`Person`.`id`',
            '`Data`.`id` AS second',
            'COUNT(*) AS total',
        ], [
            ['name' => 'first', 'table' => 'Person'],
            ['name' => 'second', 'table' => 'Data'],
            ['name' => 'total', 'table' => ''],
        ]);
        $modx = $this->makeModx();

        $this->makeFetch($query, $modx)->setTotal();

        self::assertStringContainsString(
            'SELECT `Person`.`id` AS `first`, `Data`.`id` AS `second`, COUNT(*) AS `total` FROM',
            (string) $modx->sql
        );
    }

    public function testSimpleColumnsKeepXpdoIdentifierEscaping(): void
    {
        $query = $this->makeQuery(0, 0, ['rank', 'first' => 'order'], [
            ['name' => 'rank', 'table' => 'Person'],
            ['name' => 'first', 'table' => 'Person'],
        ]);
        $modx = $this->makeModx();

        $this->makeFetch($query, $modx)->setTotal();

        self::assertStringContainsString('SELECT `rank` AS `_pdo_total_0`, `order` AS `first` FROM', (string) $modx->sql);
    }

    public function testOnlyFirstDuplicateExplicitAliasIsPreserved(): void
    {
        $query = $this->makeQuery(0, 0, [
            '`Person`.`id` AS dup',
            '`Data`.`id` AS dup',
            '`Person`.`security_level` AS level',
        ], [
            ['name' => 'dup', 'table' => 'Person'],
            ['name' => 'dup', 'table' => 'Data'],
            ['name' => 'level', 'table' => 'Person'],
        ]);
        $modx = $this->makeModx();

        $this->makeFetch($query, $modx)->setTotal();

        self::assertStringContainsString(
            'SELECT `Person`.`id` AS `dup`, `Data`.`id` AS `_pdo_total_0`, `Person`.`security_level` AS `level` FROM',
            (string) $modx->sql
        );
    }

    public function testBareAliasesAreDetectedThroughMetadata(): void
    {
        $query = $this->makeQuery(0, 0, ['`Person`.`id` dup', '`Data`.`id` dup'], [
            ['name' => 'dup', 'table' => 'Person'],
            ['name' => 'dup', 'table' => 'Data'],
        ]);
        $modx = $this->makeModx();

        $this->makeFetch($query, $modx)->setTotal();

        self::assertStringContainsString(
            'SELECT `Person`.`id` AS `dup`, `Data`.`id` AS `_pdo_total_0` FROM',
            (string) $modx->sql
        );
    }

    public function testDistinctStructureIsPreserved(): void
    {
        $query = $this->makeQuery(0, 0, ['`Person`.`security_level`', '`Data`.`security_level`'], [
            ['name' => 'security_level', 'table' => 'Person'],
            ['name' => 'security_level', 'table' => 'Data'],
        ], ['distinct' => 'DISTINCT']);
        $modx = $this->makeModx();

        $this->makeFetch($query, $modx)->setTotal();

        self::assertStringStartsWith('SELECT COUNT(*) FROM (SELECT DISTINCT `Person`.`security_level`', (string) $modx->sql);
        self::assertStringContainsString('`Data`.`security_level` AS `_pdo_total_1` FROM', (string) $modx->sql);
    }

    public function testGroupByAndHavingAliasArePreserved(): void
    {
        $query = $this->makeQuery(0, 0, [
            '`Person`.`security_level`',
            '`Data`.`security_level`',
            'COUNT(*) AS total',
        ], [
            ['name' => 'security_level', 'table' => 'Person'],
            ['name' => 'security_level', 'table' => 'Data'],
            ['name' => 'total', 'table' => ''],
        ], [
            'groupby' => '`Person`.`security_level`, `Data`.`security_level`',
            'having' => '`total` >= ?',
        ]);
        $modx = $this->makeModx();

        $this->makeFetch($query, $modx)->setTotal();

        self::assertStringContainsString('COUNT(*) AS `total` FROM', (string) $modx->sql);
        self::assertStringContainsString('GROUP BY `Person`.`security_level`, `Data`.`security_level` HAVING `total` >= ?', (string) $modx->sql);
    }

    public function testAsInsideExpressionsIsNotTreatedAsAlias(): void
    {
        $expressions = [
            'CAST(`Person`.`id` AS CHAR)',
            'CASE WHEN `Person`.`id` > 0 THEN `Person`.`id` ELSE 0 END',
            '`Person`.`first_name` COLLATE utf8mb4_bin',
            '`Person`.`id` > 0 AND `Data`.`id` > 0',
            '(SELECT 1 AS one)',
        ];
        $metadata = [];
        foreach ($expressions as $expression) {
            $metadata[] = ['name' => $expression, 'table' => ''];
        }
        $query = $this->makeQuery(0, 0, $expressions, $metadata);
        $modx = $this->makeModx();

        $this->makeFetch($query, $modx)->setTotal();

        foreach ($expressions as $index => $expression) {
            self::assertStringContainsString($expression . ' AS `_pdo_total_' . $index . '`', (string) $modx->sql);
        }
    }

    public function testSyntheticAliasesAvoidExplicitAliasesCaseInsensitively(): void
    {
        $query = $this->makeQuery(0, 0, [
            '`Person`.`id`',
            '`Data`.`id` AS _pdo_total_0',
            '`Person`.`security_level`',
            '`Data`.`security_level` AS _PDO_TOTAL_2',
        ], [
            ['name' => 'id', 'table' => 'Person'],
            ['name' => '_pdo_total_0', 'table' => 'Data'],
            ['name' => 'security_level', 'table' => 'Person'],
            ['name' => '_PDO_TOTAL_2', 'table' => 'Data'],
        ]);
        $modx = $this->makeModx();

        $this->makeFetch($query, $modx)->setTotal();

        self::assertStringContainsString('SELECT `Person`.`id` AS `_pdo_total_1`', (string) $modx->sql);
        self::assertStringContainsString('`Data`.`id` AS `_pdo_total_0`', (string) $modx->sql);
        self::assertStringContainsString('`Person`.`security_level` AS `_pdo_total_3`', (string) $modx->sql);
        self::assertStringContainsString('`Data`.`security_level` AS `_PDO_TOTAL_2`', (string) $modx->sql);
    }

    public function testRawWildcardsAreExpandedThroughMetadata(): void
    {
        $query = $this->makeQuery(0, 0, ['Person.*', 'Data.*'], [
            ['name' => 'id', 'table' => 'Person'],
            ['name' => 'security_level', 'table' => 'Person'],
            ['name' => 'id', 'table' => 'Data'],
            ['name' => 'security_level', 'table' => 'Data'],
        ]);
        $modx = $this->makeModx();

        $this->makeFetch($query, $modx)->setTotal();

        self::assertStringContainsString(
            'SELECT `Person`.`id` AS `_pdo_total_0`, `Person`.`security_level` AS `_pdo_total_1`, '
            . '`Data`.`id` AS `_pdo_total_2`, `Data`.`security_level` AS `_pdo_total_3` FROM',
            (string) $modx->sql
        );
    }

    public function testRawUnqualifiedWildcardIsExpandedThroughMetadata(): void
    {
        $query = $this->makeQuery(0, 0, ['*'], [
            ['name' => 'id', 'table' => 'Person'],
            ['name' => 'id', 'table' => 'Data'],
        ]);
        $modx = $this->makeModx();

        $this->makeFetch($query, $modx)->setTotal();

        self::assertStringContainsString(
            'SELECT `Person`.`id` AS `_pdo_total_0`, `Data`.`id` AS `_pdo_total_1` FROM',
            (string) $modx->sql
        );
    }

    public static function rawWildcardCombinationProvider(): array
    {
        return [
            'wildcard and implicit column' => [
                ['*', '`Person`.`id`'],
                [
                    ['name' => 'id', 'table' => 'Person'],
                    ['name' => 'id', 'table' => 'Data'],
                    ['name' => 'id', 'table' => 'Person'],
                ],
                'SELECT DISTINCT `Person`.`id` AS `_pdo_total_0`, `Data`.`id` AS `_pdo_total_1`, '
                . '`Person`.`id` AS `_pdo_total_2` FROM',
            ],
            'two wildcards' => [
                ['*', '*'],
                [
                    ['name' => 'id', 'table' => 'Person'],
                    ['name' => 'id', 'table' => 'Data'],
                    ['name' => 'id', 'table' => 'Person'],
                    ['name' => 'id', 'table' => 'Data'],
                ],
                'SELECT `Person`.`id` AS `_pdo_total_0`, `Data`.`id` AS `_pdo_total_1`, '
                . '`Person`.`id` AS `_pdo_total_2`, `Data`.`id` AS `_pdo_total_3` FROM',
            ],
            'wildcard explicit alias and qualified wildcard' => [
                ['*', '`Data`.`id` AS `extra`', 'Data.*'],
                [
                    ['name' => 'id', 'table' => 'Person'],
                    ['name' => 'id', 'table' => 'Data'],
                    ['name' => 'extra', 'table' => 'Data'],
                    ['name' => 'id', 'table' => 'Data'],
                    ['name' => 'security_level', 'table' => 'Data'],
                ],
                'SELECT DISTINCT `Person`.`id` AS `_pdo_total_0`, `Data`.`id` AS `_pdo_total_1`, '
                . '`Data`.`id` AS `extra`, `Data`.`id` AS `_pdo_total_2`, '
                . '`Data`.`security_level` AS `_pdo_total_3` FROM',
            ],
        ];
    }

    /**
     * @dataProvider rawWildcardCombinationProvider
     */
    public function testRawWildcardCombinationsKeepColumnSequenceAndDistinct(array $columns, array $metadata, string $expected): void
    {
        $options = strpos($expected, 'SELECT DISTINCT') === 0 ? ['distinct' => 'DISTINCT'] : [];
        $query = $this->makeQuery(0, 0, $columns, $metadata, $options);
        $modx = $this->makeModx();

        $this->makeFetch($query, $modx)->setTotal();

        self::assertStringContainsString($expected, (string) $modx->sql);
    }

    public function testBackslashEscapedQuotedAliasesAreNormalized(): void
    {
        $query = $this->makeQuery(0, 0, [
            "`Person`.`id` AS 'a\\'b'",
            '`Data`.`id` AS "a\\"b"',
        ], [
            ['name' => "a'b", 'table' => 'Person'],
            ['name' => 'a"b', 'table' => 'Data'],
        ]);
        $modx = $this->makeModx();

        $this->makeFetch($query, $modx)->setTotal();

        self::assertStringContainsString(
            'SELECT `Person`.`id` AS `a\'b`, `Data`.`id` AS `a"b` FROM',
            (string) $modx->sql
        );
    }

    public function testSqlCommentsAroundAliasesDoNotBreakCountColumns(): void
    {
        $query = $this->makeQuery(0, 0, [
            '`Person`.`id` AS dup /* trailing comment */',
            '`Data`.`id` AS /* before alias */ dup',
            '`Person`.`security_level` /* before bare */ bare_level',
            '`Data`.`security_level` bare_level -- trailing comment' . "\n",
            '/* ( ignored ` quote ) */ `Person`.`id` AS commented',
            '`Person`.`id` -- implicit comment',
        ], [
            ['name' => 'dup', 'table' => 'Person'],
            ['name' => 'dup', 'table' => 'Data'],
            ['name' => 'bare_level', 'table' => 'Person'],
            ['name' => 'bare_level', 'table' => 'Data'],
            ['name' => 'commented', 'table' => 'Person'],
            ['name' => 'id', 'table' => 'Person'],
        ]);
        $originalSql = $query->sql;
        $modx = $this->makeModx();

        $this->makeFetch($query, $modx)->setTotal();

        self::assertStringContainsString(
            'SELECT `Person`.`id` AS `dup`, `Data`.`id` AS `_pdo_total_0`, '
            . '`Person`.`security_level` AS `bare_level`, `Data`.`security_level` AS `_pdo_total_1`, '
            . '`Person`.`id` AS `commented`, `Person`.`id` AS `_pdo_total_2` FROM',
            (string) $modx->sql
        );
        self::assertSame($originalSql, $query->sql);
    }

    public function testXpdoExpandedWildcardAliasesArePreserved(): void
    {
        $query = $this->makeQuery(0, 0, [
            '`Person`.`id` AS `Person_id`',
            '`Person`.`security_level` AS `Person_security_level`',
            'Data.*',
        ], [
            ['name' => 'Person_id', 'table' => 'Person'],
            ['name' => 'Person_security_level', 'table' => 'Person'],
            ['name' => 'id', 'table' => 'Data'],
            ['name' => 'security_level', 'table' => 'Data'],
        ]);
        $modx = $this->makeModx();

        $this->makeFetch($query, $modx)->setTotal();

        self::assertStringContainsString(
            'SELECT `Person`.`id` AS `Person_id`, `Person`.`security_level` AS `Person_security_level`, '
            . '`Data`.`id` AS `_pdo_total_0`, `Data`.`security_level` AS `_pdo_total_1` FROM',
            (string) $modx->sql
        );
    }

    public function testSortIsClearedOnlyOnCountClone(): void
    {
        $query = $this->makeQuery(2, 1, ['`Person`.`id` AS sort_id', '`Data`.`id`'], [
            ['name' => 'sort_id', 'table' => 'Person'],
            ['name' => 'id', 'table' => 'Data'],
        ], [
            'sortby' => [['column' => 'sort_id', 'direction' => 'ASC']],
        ]);
        $originalDefinition = $query->query;
        $originalSql = $query->sql;
        $modx = $this->makeModx();

        $this->makeFetch($query, $modx)->setTotal();

        self::assertStringNotContainsString('ORDER BY', (string) $modx->sql);
        self::assertStringContainsString('`Person`.`id` AS `sort_id`, `Data`.`id` AS `_pdo_total_0`', (string) $modx->sql);
        self::assertSame($originalDefinition, $query->query);
        self::assertSame($originalSql, $query->sql);
    }
}
