<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Fetch;

use ModxPro\PdoTools\Fetch;
use ModxPro\PdoTools\Tests\TestCase;

class TvFiltersBareValueTest extends TestCase
{
    /**
     * @param array<string, mixed> $config
     * @return array<int, mixed>
     */
    private function whereFor(array $config): array
    {
        $fetch = new Fetch($this->modx, $config);
        $fetch->addTVFilters();

        return $fetch->config('where') ?? [];
    }

    public function testBareValueSearchesAnyIncludedTv(): void
    {
        // #55: lexicon promises the bare form — search the value in any TV.
        $this->assertSame(
            ["(tvA LIKE 'needle' OR tvB LIKE 'needle')"],
            $this->whereFor(['includeTVs' => 'tvA,tvB', 'tvFilters' => 'needle'])
        );
    }

    public function testBareNumericValueStaysUnquoted(): void
    {
        $this->assertSame(
            ['(tvA LIKE 42)'],
            $this->whereFor(['includeTVs' => 'tvA', 'tvFilters' => '42'])
        );
    }

    public function testBareValueWithoutIncludeTVsIsSkipped(): void
    {
        $where = $this->whereFor(['tvFilters' => 'needle']);
        $this->assertSame([], $where);

        $fetch = new Fetch($this->modx, ['tvFilters' => 'needle']);
        $fetch->addTVFilters();
        $this->assertStringContainsString(
            'Skipped bare tvFilters value without includeTVs: needle',
            $fetch->getTime()
        );
    }

    public function testSpecificTvEqualsStaysUnchanged(): void
    {
        $this->assertSame(
            ["tvA LIKE 'x'"],
            $this->whereFor(['tvFilters' => 'tvA==x'])
        );
    }

    public function testBareValueInsideAndGroup(): void
    {
        $this->assertSame(
            ["tvA LIKE 'x' AND (tvA LIKE 'needle' OR tvB LIKE 'needle')"],
            $this->whereFor(['includeTVs' => 'tvA,tvB', 'tvFilters' => 'tvA==x,needle'])
        );
    }

    public function testBareBeforeSpecificWithoutPresetIsOrderIndependent(): void
    {
        // Bare scope is the configured includeTVs snapshot taken before
        // the loop: a later specific filter must not leak its TV into the
        // bare OR group, and a leading bare filter must not be skipped
        // just because its TV comes later in the same group.
        $this->assertSame(
            ["(tvA LIKE 'needle' OR tvB LIKE 'needle') AND tvA LIKE 'x'"],
            $this->whereFor(['includeTVs' => 'tvA,tvB', 'tvFilters' => 'needle,tvA==x'])
        );
        $this->assertSame(
            ["tvA LIKE 'x'"],
            $this->whereFor(['tvFilters' => 'needle,tvA==x'])
        );
    }

    public function testBareValueInOrGroup(): void
    {
        $this->assertSame(
            ["((tvA LIKE 'x') OR ((tvA LIKE 'needle' OR tvB LIKE 'needle')))"],
            $this->whereFor(['includeTVs' => 'tvA,tvB', 'tvFilters' => 'tvA==x||needle'])
        );
    }

    public function testBareZeroValueIsKept(): void
    {
        $this->assertSame(
            ['(tvA LIKE 0)'],
            $this->whereFor(['includeTVs' => 'tvA', 'tvFilters' => '0'])
        );
    }

    public function testEmptyIncludeTVsSegmentsAreIgnored(): void
    {
        $this->assertSame(
            ["(tvA LIKE 'needle')"],
            $this->whereFor(['includeTVs' => 'tvA,,tvA', 'tvFilters' => 'needle'])
        );
    }

    public function testSpecificValueContainingOperatorIsKeptWhole(): void
    {
        $this->assertSame(
            ["tvA LIKE 'a==b'"],
            $this->whereFor(['tvFilters' => 'tvA==a==b'])
        );
    }

    public function testSpecificFilterAddsTvToIncludeConfig(): void
    {
        $fetch = new Fetch($this->modx, ['tvFilters' => 'tvA==x']);
        $fetch->addTVFilters();

        $this->assertSame('tvA', $fetch->config('includeTVs'));
    }

    public function testArrayWhereIsKeptAndGroupedWithTvConditions(): void
    {
        // #129: array-form where must survive addTVFilters(), grouped
        // as its own AND branch ahead of the TV conditions.
        $this->assertSame(
            [['id' => 5], "tvA LIKE 'x'"],
            $this->whereFor(['where' => ['id' => 5], 'tvFilters' => 'tvA==x'])
        );
    }

    public function testBareStringWhereIsKeptAndGroupedWithTvConditions(): void
    {
        $this->assertSame(
            [['modResource.published=1'], "tvA LIKE 'x'"],
            $this->whereFor(['where' => 'modResource.published=1', 'tvFilters' => 'tvA==x'])
        );
    }

    public function testJsonWhereIsDecodedAndGroupedWithTvConditions(): void
    {
        $this->assertSame(
            [['id' => 5], "tvA LIKE 'x'"],
            $this->whereFor(['where' => '{"id":5}', 'tvFilters' => 'tvA==x'])
        );
    }

    public function testArrayWhereSurvivesWhenNoTvConditionsProduced(): void
    {
        // Bare tvFilters without includeTVs produces no condition;
        // the user where must stay flat and untouched.
        $this->assertSame(
            ['id' => 5],
            $this->whereFor(['where' => ['id' => 5], 'tvFilters' => 'needle'])
        );
    }
}
