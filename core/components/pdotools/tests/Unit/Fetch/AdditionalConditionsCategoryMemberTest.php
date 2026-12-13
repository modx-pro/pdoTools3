<?php

declare(strict_types=1);

namespace MiniShop3\Model {
    if (!class_exists(msProduct::class, false)) {
        class msProduct
        {
        }
    }
}

namespace ModxPro\PdoTools\Tests\Unit\Fetch {
    use MiniShop3\Model\msProduct;
    use ModxPro\PdoTools\Fetch;
    use MODX\Revolution\modResource;
    use MODX\Revolution\modX;
    use PHPUnit\Framework\TestCase;

    final class AdditionalConditionsCategoryMemberTest extends TestCase
    {
        private function makeFetch(
            string $class,
            string $parents,
            bool $includeParents,
            bool $disableMs3 = false,
            ?string $memberTable = '`modx_ms3_category_members`',
            string $alias = 'Product'
        ): array {
            $modx = new class($alias, $memberTable) extends modX {
                public int $tableRequests = 0;

                public function __construct(private string $alias, private ?string $memberTable)
                {
                    parent::__construct();
                    $this->classMap = [
                        modResource::class => ['MiniShop3\\Model\\msCategory'],
                    ];
                }

                public function getAlias($class): string
                {
                    return $this->alias;
                }

                public function getTableName($class): ?string
                {
                    $this->tableRequests++;

                    return $this->memberTable;
                }
            };

            $fetch = (new \ReflectionClass(Fetch::class))->newInstanceWithoutConstructor();
            $values = [
                'modx' => $modx,
                'ancestry' => [modResource::class, $class],
                'config' => [
                    'class' => $class,
                    'parents' => $parents,
                    'includeParents' => $includeParents,
                    'disableMS3' => $disableMs3,
                    'depth' => 0,
                ],
                'time' => microtime(true),
            ];
            foreach ($values as $property => $value) {
                $prop = new \ReflectionProperty(Fetch::class, $property);
                $prop->setAccessible(true);
                $prop->setValue($fetch, $value);
            }

            return [$fetch, $modx];
        }

        public function testIncludeUsesCanonicalAliasAndIncludesParents(): void
        {
            [$fetch] = $this->makeFetch(msProduct::class, '10,11', true);

            $where = $fetch->additionalConditions();

            self::assertSame([
                '(`Product`.`parent` IN (10,11) OR `Product`.`id` IN (10,11)'
                    . ' OR EXISTS (SELECT 1 FROM `modx_ms3_category_members` `cm`'
                    . ' WHERE `cm`.`product_id` = `Product`.`id` AND `cm`.`category_id` IN (10,11)))',
            ], $where);
        }

        public function testIncludeWithoutIncludeParentsDoesNotIncludeParentIds(): void
        {
            [$fetch] = $this->makeFetch(msProduct::class, '10', false);

            $where = $fetch->additionalConditions();

            self::assertSame([
                '(`Product`.`parent` IN (10)'
                    . ' OR EXISTS (SELECT 1 FROM `modx_ms3_category_members` `cm`'
                    . ' WHERE `cm`.`product_id` = `Product`.`id` AND `cm`.`category_id` IN (10)))',
            ], $where);
        }

        public function testIncludeAndExcludeAreIndependentSoExcludeWins(): void
        {
            [$fetch] = $this->makeFetch(msProduct::class, '10,-20', true);

            $where = $fetch->additionalConditions();

            self::assertSame([
                '(`Product`.`parent` IN (10) OR `Product`.`id` IN (10)'
                    . ' OR EXISTS (SELECT 1 FROM `modx_ms3_category_members` `cm`'
                    . ' WHERE `cm`.`product_id` = `Product`.`id` AND `cm`.`category_id` IN (10)))',
                '`Product`.`parent` NOT IN (20)',
                'NOT EXISTS (SELECT 1 FROM `modx_ms3_category_members` `cmo`'
                    . ' WHERE `cmo`.`product_id` = `Product`.`id` AND `cmo`.`category_id` IN (20))',
                '`Product`.`id` NOT IN (20)',
            ], $where);
        }

        public function testExcludeMembershipWithoutIncludeParents(): void
        {
            [$fetch] = $this->makeFetch(msProduct::class, '-20', false);

            $where = $fetch->additionalConditions();

            self::assertSame([
                '`Product`.`parent` NOT IN (20)',
                'NOT EXISTS (SELECT 1 FROM `modx_ms3_category_members` `cmo`'
                    . ' WHERE `cmo`.`product_id` = `Product`.`id` AND `cmo`.`category_id` IN (20))',
            ], $where);
        }

        public function testNonProductKeepsXPdoConditionsWithoutMemberLookup(): void
        {
            [$fetch, $modx] = $this->makeFetch(modResource::class, '10,-20', true, false, null, 'modResource');

            $where = $fetch->additionalConditions();

            self::assertSame([
                ['modResource.parent:IN' => [10], 'OR:modResource.id:IN' => [10]],
                ['modResource.parent:NOT IN' => [20], 'AND:modResource.id:NOT IN' => [20]],
            ], $where);
            self::assertSame(0, $modx->tableRequests);
        }

        public function testDisableMs3KeepsXPdoConditionsWithoutMemberLookup(): void
        {
            [$fetch, $modx] = $this->makeFetch(msProduct::class, '10', true, true);

            $where = $fetch->additionalConditions();

            self::assertSame([
                ['Product.parent:IN' => [10], 'OR:Product.id:IN' => [10]],
            ], $where);
            self::assertSame(0, $modx->tableRequests);
        }

        public function testDisableMs3ExcludeKeepsXPdoConditionsWithoutMemberLookup(): void
        {
            [$fetch, $modx] = $this->makeFetch(msProduct::class, '-20', false, true);

            $where = $fetch->additionalConditions();

            self::assertSame(['Product.parent:NOT IN' => [20]], $where);
            self::assertSame(0, $modx->tableRequests);
        }

        public function testCategoryMemberCapabilityIsExposed(): void
        {
            [$fetch] = $this->makeFetch(msProduct::class, '10', false);

            self::assertTrue($fetch->supportsCategoryMemberExists());
        }

        public function testCategoryMemberCapabilityRejectsExistingParentConditions(): void
        {
            [$fetch] = $this->makeFetch(msProduct::class, '10', false);

            self::assertFalse($fetch->supportsCategoryMemberExists(['msProduct.parent:>' => 0]));
            self::assertFalse($fetch->supportsCategoryMemberExists([
                ['OR:msProduct.parent:IN' => [10]],
            ]));
            // Operator prefix without any alias dot must be recognized too.
            self::assertFalse($fetch->supportsCategoryMemberExists(['OR:parent:IN' => [10]]));
            self::assertFalse($fetch->supportsCategoryMemberExists(['AND:parent:NOT IN' => [10]]));
            self::assertFalse($fetch->supportsCategoryMemberExists([
                '(`msProduct`.`parent` IN (10))',
            ]));
            self::assertTrue($fetch->supportsCategoryMemberExists(['msProduct.deleted' => 0]));
            // Mirrors the core suppression check: the core treats a raw
            // fragment containing the alias and the word parent as a
            // parent condition (parents param is then skipped), so the
            // capability must report false here too — delegating would
            // silently lose the adapter's category scope.
            self::assertFalse($fetch->supportsCategoryMemberExists([
                "msProduct.pagetitle LIKE '%parent%'",
            ]));
            self::assertFalse($fetch->supportsCategoryMemberExists(['parent_id:>' => 0]));
        }

        public function testCategoryMemberCapabilityRequiresAncestryAndEnabledConditions(): void
        {
            [$fetch] = $this->makeFetch(msProduct::class, '10', false);
            $ancestry = new \ReflectionProperty(Fetch::class, 'ancestry');
            $ancestry->setAccessible(true);
            $ancestry->setValue($fetch, []);
            self::assertFalse($fetch->supportsCategoryMemberExists());

            [$fetch2] = $this->makeFetch(msProduct::class, '10', false);
            $fetch2->config(['disableConditions' => 1]);
            self::assertFalse($fetch2->supportsCategoryMemberExists());

            [$fetch3] = $this->makeFetch(msProduct::class, '10', false, false, 'bad table; DROP');
            self::assertFalse($fetch3->supportsCategoryMemberExists());
        }

        public function testSpaceInAliasIsQuotedInExistsConditions(): void
        {
            [$fetch] = $this->makeFetch(msProduct::class, '10', true, false, '`modx_ms3_category_members`', 'Bad Alias');

            $where = $fetch->additionalConditions();

            self::assertStringContainsString('`Bad Alias`.`parent` IN (10)', $where[0]);
        }

        public function testCategoryMemberCapabilityRequiresProductContext(): void
        {
            [$nonProduct] = $this->makeFetch(modResource::class, '10', false, false, null, 'modResource');
            self::assertFalse($nonProduct->supportsCategoryMemberExists());

            [$disabled] = $this->makeFetch(msProduct::class, '10', false, true);
            self::assertFalse($disabled->supportsCategoryMemberExists());

            [$noTable] = $this->makeFetch(msProduct::class, '10', false, false, null);
            self::assertFalse($noTable->supportsCategoryMemberExists());
        }

        public function testBacktickedAliasIsEscapedInExistsConditions(): void
        {
            [$fetch] = $this->makeFetch(msProduct::class, '10', true, false, '`modx_ms3_category_members`', 'Bad`Alias');

            $where = $fetch->additionalConditions();

            self::assertStringContainsString('`Bad``Alias`.`parent` IN (10)', $where[0]);
            self::assertStringContainsString('`cm`.`product_id` = `Bad``Alias`.`id`', $where[0]);
        }

        public function testInvalidMemberTableKeepsXPdoConditions(): void
        {
            [$fetch, $modx] = $this->makeFetch(msProduct::class, '10', true, false, 'bad table; DROP');

            $where = $fetch->additionalConditions();

            self::assertSame([
                ['Product.parent:IN' => [10], 'OR:Product.id:IN' => [10]],
            ], $where);
            self::assertSame(1, $modx->tableRequests);
            $messages = implode("\n", array_column($fetch->getTime(false), 'message'));
            self::assertStringContainsString('not a plain identifier', $messages);
        }

        public function testMissingMemberTableExcludeKeepsXPdoConditions(): void
        {
            [$fetch, $modx] = $this->makeFetch(msProduct::class, '-20', false, false, null);

            $where = $fetch->additionalConditions();

            self::assertSame([
                'Product.parent:NOT IN' => [20],
            ], $where);
            self::assertSame(1, $modx->tableRequests);
        }

        public function testMissingMemberTableKeepsXPdoConditions(): void
        {
            [$fetch, $modx] = $this->makeFetch(msProduct::class, '10', true, false, null);

            $where = $fetch->additionalConditions();

            self::assertSame([
                ['Product.parent:IN' => [10], 'OR:Product.id:IN' => [10]],
            ], $where);
            self::assertSame(1, $modx->tableRequests);
        }
    }
}
