<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Fetch;

use MODX\Revolution\modResource;
use MODX\Revolution\modUser;
use ModxPro\PdoTools\Fetch;
use ModxPro\PdoTools\Tests\TestCase;

/**
 * #118: a sort field the queried class does not have falls back to
 * PK sorting instead of breaking the query with an SQL error.
 */
class AddSortMissingFieldTest extends TestCase
{
    /**
     * @return array<int, array{column: string, direction: string}>
     */
    private function capturedSorts(array $config): array
    {
        $query = new class {
            /** @var array<string, mixed> */
            public $query = ['sortby' => []];
        };

        $fetch = new Fetch($this->modx, $config);
        $property = new \ReflectionProperty(Fetch::class, 'query');
        $property->setAccessible(true);
        $property->setValue($fetch, $query);

        $fetch->addSort();

        return $query->query['sortby'];
    }

    public function testMissingFieldOnForeignClassFallsBackToPk(): void
    {
        // The snippet-default scenario: sortby=publishedon injected by
        // pdoResources properties on a modUser query.
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => 'publishedon',
            'sortdir' => 'DESC',
        ]);

        $this->assertSame('modUser.id', $sorts[0]['column']);
        $this->assertSame('DESC', $sorts[0]['direction']);
    }

    public function testMissingAliasedFieldFallsBackToPk(): void
    {
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => 'modUser.publishedon',
            'sortdir' => 'ASC',
        ]);

        $this->assertSame('modUser.id', $sorts[0]['column']);
    }

    public function testMissingBacktickedFieldFallsBackToPk(): void
    {
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => '`modUser`.`publishedon`',
            'sortdir' => 'ASC',
        ]);

        $this->assertSame('modUser.id', $sorts[0]['column']);
    }

    public function testValidFieldKeepsSorting(): void
    {
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => 'username',
            'sortdir' => 'ASC',
        ]);

        $this->assertSame('modUser.username', $sorts[0]['column']);
    }

    public function testValidAliasedFieldIsNotRewritten(): void
    {
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => 'modUser.username',
            'sortdir' => 'ASC',
        ]);

        $this->assertSame('modUser.username', $sorts[0]['column']);
    }

    public function testNullDefaultFieldIsNotTreatedAsMissing(): void
    {
        // modResource.uri has a null schema default; existence must be
        // checked with array_key_exists, not isset.
        $sorts = $this->capturedSorts([
            'class' => modResource::class,
            'sortby' => 'modResource.uri',
            'sortdir' => 'ASC',
        ]);

        $this->assertSame('modResource.uri', $sorts[0]['column']);
    }

    public function testCompositeReplacesOnlyMissingPart(): void
    {
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => 'publishedon DESC, username ASC',
            'sortdir' => 'ASC',
        ]);

        $this->assertStringContainsString('`modUser`.`id`DESC', $sorts[0]['column']);
        $this->assertStringContainsString('username', $sorts[0]['column']);
    }

    public function testFunctionalSortPassesThrough(): void
    {
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => 'RAND()',
            'sortdir' => '',
        ]);

        $this->assertSame('RAND()', $sorts[0]['column']);
    }

    public function testForeignAliasPassesThrough(): void
    {
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => 'modUserProfile.custom',
            'sortdir' => 'ASC',
        ]);

        $this->assertSame('modUserProfile.custom', $sorts[0]['column']);
    }

    public function testFqcnPrefixedMissingFieldFallsBackToPk(): void
    {
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => 'MODX\\Revolution\\modUser.publishedon',
            'sortdir' => 'ASC',
        ]);

        $this->assertSame('modUser.id', $sorts[0]['column']);
    }

    public function testFqcnPrefixedValidFieldPassesThrough(): void
    {
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => 'MODX\\Revolution\\modUser.username',
            'sortdir' => 'ASC',
        ]);

        $this->assertSame('MODX\\Revolution\\modUser.username', $sorts[0]['column']);
    }

    public function testArithmeticExpressionPassesThrough(): void
    {
        $sorts = $this->capturedSorts([
            'class' => modResource::class,
            'sortby' => 'pagetitle + 0',
            'sortdir' => 'ASC',
        ]);

        $this->assertSame('pagetitle + 0', $sorts[0]['column']);
    }

    public function testGroupedInListStillDrivesFieldOrdering(): void
    {
        // #129: addTVFilters() may nest the user where one level down;
        // the FIELD() ordering for sortby=resources/ids must still
        // find the :IN list there instead of degrading to PK ASC.
        $sorts = $this->capturedSorts([
            'class' => modResource::class,
            'sortby' => '',
            'where' => [['modResource.id:IN' => [3, 1, 2]]],
        ]);

        $this->assertStringContainsString("FIELD(`modResource`.`id`,'3','1','2')", $sorts[0]['column']);
    }

    public function testGroupedWhereWithoutInListFallsBackToPk(): void
    {
        // #129: grouped where without any :IN key — the recursive
        // finder misses everywhere and ordering degrades to PK ASC.
        $sorts = $this->capturedSorts([
            'class' => modResource::class,
            'sortby' => '',
            'where' => [['pagetitle' => 'x']],
        ]);

        $this->assertSame('modResource.id', $sorts[0]['column']);
        $this->assertSame('ASC', $sorts[0]['direction']);
    }

    public function testResourceDefaultFieldUnchanged(): void
    {
        $sorts = $this->capturedSorts([
            'class' => modResource::class,
            'sortby' => 'publishedon',
            'sortdir' => 'DESC',
        ]);

        $this->assertSame('modResource.publishedon', $sorts[0]['column']);
        $this->assertSame('DESC', $sorts[0]['direction']);
    }
}
