<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Fetch;

use ModxPro\PdoTools\Fetch;
use ModxPro\PdoTools\Tests\TestCase;

class ParentsArrayTest extends TestCase
{
    /**
     * @param mixed $parents
     * @return array<string, mixed>
     */
    private function whereForParents($parents): array
    {
        $config = ['depth' => 0];
        if ($parents !== null) {
            $config['parents'] = $parents;
        }
        $fetch = new Fetch($this->modx, $config);

        return $fetch->additionalConditions([]);
    }

    public function testParentsArrayMatchesStringForm(): void
    {
        $fromArray = $this->whereForParents([2, 5]);
        $fromString = $this->whereForParents('2, 5');

        $this->assertSame($fromString, $fromArray);
        $this->assertEquals([2, 5], $fromArray['modResource.parent:IN'] ?? null);
    }

    public function testParentsArrayWithExclusionMatchesStringForm(): void
    {
        $fromArray = $this->whereForParents(['2', '-5']);
        $fromString = $this->whereForParents('2,-5');

        $this->assertSame($fromString, $fromArray);
        $this->assertEquals([2], $fromArray['modResource.parent:IN'] ?? null);
        $this->assertEquals([5], $fromArray['modResource.parent:NOT IN'] ?? null);
    }

    public function testParentsZeroArrayMatchesStringForm(): void
    {
        // #70 regression: [0] must not restrict the query while '0' skips
        // the parents filter via empty() — both forms must be identical
        // (no parent condition at all).
        $fromArray = $this->whereForParents([0]);
        $fromString = $this->whereForParents('0');

        $this->assertSame($fromString, $fromArray);
        $this->assertArrayNotHasKey('modResource.parent:IN', $fromArray);
    }

    public function testParentsEmptyArrayMatchesUnset(): void
    {
        $this->assertSame($this->whereForParents(null), $this->whereForParents([]));
    }

    public function testParentsNonScalarElementsAreFiltered(): void
    {
        $fromArray = $this->whereForParents([2, [5], null, '7']);
        $fromString = $this->whereForParents('2,7');

        $this->assertSame($fromString, $fromArray);
    }
}
