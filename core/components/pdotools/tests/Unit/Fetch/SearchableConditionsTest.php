<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Fetch;

use ModxPro\PdoTools\Fetch;
use ModxPro\PdoTools\Tests\TestCase;

class SearchableConditionsTest extends TestCase
{
    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function whereFor(array $extra): array
    {
        $fetch = new Fetch($this->modx, array_merge(['depth' => 0], $extra));

        return $fetch->additionalConditions([]);
    }

    public function testHideUnsearchableLimitsToSearchable(): void
    {
        $where = $this->whereFor(['hideUnsearchable' => true]);

        $this->assertSame(1, $where['modResource.searchable'] ?? null);
    }

    public function testShowUnsearchableIsInverseAlias(): void
    {
        // #46: symmetric to showUnpublished/showDeleted — an empty
        // showUnsearchable hides unsearchable rows, a truthy one
        // leaves the selection unrestricted.
        $hidden = $this->whereFor(['showUnsearchable' => false]);
        $this->assertSame(1, $hidden['modResource.searchable'] ?? null);

        $shown = $this->whereFor(['showUnsearchable' => true]);
        $this->assertArrayNotHasKey('modResource.searchable', $shown);
    }

    public function testNoSearchableParamLeavesSelectionUnrestricted(): void
    {
        $where = $this->whereFor([]);

        $this->assertArrayNotHasKey('modResource.searchable', $where);
    }

    public function testSnippetEmittedPairIsConsistent(): void
    {
        // #46 re-review: the snippet writes both keys together
        // (hideUnsearchable=$searchable, showUnsearchable=!searchable);
        // the combined pair must behave like either key alone.
        $onlySearchable = $this->whereFor([
            'hideUnsearchable' => true,
            'showUnsearchable' => false,
        ]);
        $this->assertSame(1, $onlySearchable['modResource.searchable'] ?? null);

        $all = $this->whereFor([
            'hideUnsearchable' => false,
            'showUnsearchable' => true,
        ]);
        $this->assertArrayNotHasKey('modResource.searchable', $all);
    }

    public function testStringFormsFollowEmptySemantics(): void
    {
        // Tag-passed values arrive as strings: '0' is empty in PHP.
        $this->assertSame(
            1,
            $this->whereFor(['showUnsearchable' => '0'])['modResource.searchable'] ?? null
        );
        $this->assertArrayNotHasKey(
            'modResource.searchable',
            $this->whereFor(['showUnsearchable' => '1'])
        );
        $this->assertSame(
            1,
            $this->whereFor(['hideUnsearchable' => '1'])['modResource.searchable'] ?? null
        );
        $this->assertArrayNotHasKey(
            'modResource.searchable',
            $this->whereFor(['hideUnsearchable' => '0'])
        );
    }
}
