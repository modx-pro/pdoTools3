<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Fetch;

use MODX\Revolution\modResource;
use MODX\Revolution\modUser;
use MODX\Revolution\modX;
use ModxPro\PdoTools\Fetch;
use ModxPro\PdoTools\Tests\TestCase;

/**
 * #118: a sort field the queried class does not have falls back to
 * PK sorting instead of breaking the query with an SQL error.
 * #63: list-form sortby entries (JSON/typed) sort by the named fields
 * with the config direction; invalid direction elements are skipped
 * with a warning instead of a TypeError.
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

    public function testJsonListNamesUseConfigDirection(): void
    {
        // #63: a JSON list of field names sorts by those fields with
        // the direction from &sortdir (used to silently sort by the
        // constants 0, 1 instead).
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => '["username","id"]',
            'sortdir' => 'DESC',
        ]);

        $this->assertSame('modUser.username', $sorts[0]['column']);
        $this->assertSame('DESC', $sorts[0]['direction']);
        $this->assertSame('modUser.id', $sorts[1]['column']);
        $this->assertSame('DESC', $sorts[1]['direction']);
    }

    public function testTypedNumericListUsesConfigDirection(): void
    {
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => ['username', 'id'],
            'sortdir' => 'ASC',
        ]);

        $this->assertSame('modUser.username', $sorts[0]['column']);
        $this->assertSame('ASC', $sorts[0]['direction']);
        $this->assertSame('modUser.id', $sorts[1]['column']);
        $this->assertSame('ASC', $sorts[1]['direction']);
    }

    public function testArrayOfObjectsIsSkippedWithoutError(): void
    {
        // #63: [{"username":"ASC"}] used to fatal with a TypeError at
        // strtoupper(); the element is now skipped with a warning.
        // Unique field names per warn test: the warnOnce registry is
        // static per process, so a common name could already be warmed
        // by an earlier test and suppress this warning.
        $this->modx->logs = [];
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => '[{"usernameUnit63":"ASC"}]',
            'sortdir' => 'ASC',
        ]);

        $this->assertSame([], $sorts);

        $warnings = array_values(array_filter(
            $this->modx->logs,
            static fn(array $l): bool => ($l['level'] ?? null) === modX::LOG_LEVEL_WARN
                && str_contains((string)($l['message'] ?? ''), 'invalid sort direction')
        ));
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('"usernameUnit63"', $warnings[0]['message']);
    }

    public function testArrayOfObjectsMixedSkipsOnlyInvalid(): void
    {
        // #63: a valid list element next to the invalid one still
        // applies, with the config direction.
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => '[{"idUnit63":"ASC"},"username"]',
            'sortdir' => 'DESC',
        ]);

        $this->assertCount(1, $sorts);
        $this->assertSame('modUser.username', $sorts[0]['column']);
        $this->assertSame('DESC', $sorts[0]['direction']);
    }

    public function testMalformedJsonFallsBackToSingleField(): void
    {
        // #63: broken JSON must not fall through as null; the raw
        // string is treated as a single (unknown) field and lands on
        // the #118 PK fallback instead of a TypeError downstream.
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => '["username"',
            'sortdir' => 'ASC',
        ]);

        $this->assertSame('modUser.id', $sorts[0]['column']);
        $this->assertSame('ASC', $sorts[0]['direction']);
    }

    public function testListEmbeddedDirectionWinsOverConfig(): void
    {
        // #63: a list element carrying its own trailing direction
        // ("id DESC") keeps it — applied once, not doubled by &sortdir.
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => '["id DESC","username ASC"]',
            'sortdir' => 'ASC',
        ]);

        $this->assertSame('modUser.id', $sorts[0]['column']);
        $this->assertSame('DESC', $sorts[0]['direction']);
        $this->assertSame('modUser.username', $sorts[1]['column']);
        $this->assertSame('ASC', $sorts[1]['direction']);
    }

    public function testEmptyJsonListFallsBackToPk(): void
    {
        // #63: '[]' decodes to an empty list and must not silently drop
        // sorting — it lands on the same PK fallback as an empty sortby.
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => '[]',
            'sortdir' => 'ASC',
        ]);

        $this->assertSame('modUser.id', $sorts[0]['column']);
        $this->assertSame('ASC', $sorts[0]['direction']);
    }

    public function testSortbyTVNotDuplicatedForListForm(): void
    {
        // #63: a TV named in list form is not appended a second time
        // by the sortbyTV handling (dedup checks values, not only keys).
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => ['username', 'id'],
            'sortdir' => 'ASC',
            'sortbyTV' => 'username',
        ]);

        $this->assertCount(2, $sorts);
        $this->assertSame('modUser.username', $sorts[0]['column']);
    }

    public function testCompositeStringWithEmptySortdirKeepsEmbeddedDirections(): void
    {
        // #63 regression guard: an empty config direction must stay
        // empty (append nothing), so per-part embedded directions in
        // a composite string form are not doubled into "ASC ASC".
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => 'username DESC, id ASC',
            'sortdir' => '',
        ]);

        $this->assertSame('', $sorts[0]['direction']);
        $this->assertStringContainsString('username DESC', $sorts[0]['column']);
        $this->assertStringContainsString('id ASC', $sorts[0]['column']);
    }

    public function testListCommaElementKeepsEmbeddedDirections(): void
    {
        // #63: a comma-carrying list element keeps its per-part
        // directions and gets no appended config direction.
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => '["username DESC, id ASC"]',
            'sortdir' => 'DESC',
        ]);

        $this->assertSame('', $sorts[0]['direction']);
        $this->assertStringContainsString('username DESC', $sorts[0]['column']);
    }

    public function testSortbyTVNotDuplicatedWithEmbeddedDirection(): void
    {
        // #63: "username DESC" in list form already covers sortbyTV.
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => ['username DESC', 'id'],
            'sortdir' => 'ASC',
            'sortbyTV' => 'username',
        ]);

        $this->assertCount(2, $sorts);
        $this->assertSame('modUser.username', $sorts[0]['column']);
        $this->assertSame('DESC', $sorts[0]['direction']);
    }

    public function testCommaListElementWithoutDirectionsUsesConfigDirection(): void
    {
        // #63: a comma element without any embedded direction keeps
        // the config direction (applied to its last part, as in the
        // plain string form) instead of silently dropping it.
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => '["username, id"]',
            'sortdir' => 'DESC',
        ]);

        $this->assertSame('DESC', $sorts[0]['direction']);
        $this->assertStringContainsString('username', $sorts[0]['column']);
    }

    public function testSortbyTVNotDuplicatedForCommaElement(): void
    {
        // #63: the TV field inside a comma element (with its own
        // embedded direction) also counts as already present.
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => ['username DESC, id ASC'],
            'sortdir' => 'ASC',
            'sortbyTV' => 'username',
        ]);

        $this->assertCount(1, $sorts);
    }

    public function testSortdirNormalizationGarbageArrayAndNull(): void
    {
        // #63: garbage/non-string config directions normalize to ASC
        // instead of reaching strtoupper() as-is; null/'' stay empty.
        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => 'username',
            'sortdir' => 'garbage',
        ]);
        $this->assertSame('ASC', $sorts[0]['direction']);

        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => 'username',
            'sortdir' => ['DESC'],
        ]);
        $this->assertSame('ASC', $sorts[0]['direction']);

        $sorts = $this->capturedSorts([
            'class' => modUser::class,
            'sortby' => 'username',
            'sortdir' => null,
        ]);
        $this->assertSame('', $sorts[0]['direction']);
    }
}
