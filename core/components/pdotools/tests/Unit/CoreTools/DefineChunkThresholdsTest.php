<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\CoreTools;

use ModxPro\PdoTools\CoreTools;
use ModxPro\PdoTools\Tests\TestCase;

/**
 * #112: tplFirst/tplLast default thresholds derive from the effective
 * base idx in local numbering (global idx minus offset).
 */
class DefineChunkThresholdsTest extends TestCase
{
    private function toolsWith(array $config, int $count): CoreTools
    {
        $tools = new CoreTools($this->modx, array_merge([
            'tpl' => 'tpl',
            'tplFirst' => 'tplFirst',
            'tplLast' => 'tplLast',
            'offset' => 0,
            'idx' => null,
            'first' => null,
            'last' => null,
        ], $config));

        $countProperty = new \ReflectionProperty(CoreTools::class, 'count');
        $countProperty->setAccessible(true);
        $countProperty->setValue($tools, $count);

        return $tools;
    }

    public function testDefaultsMatchFirstAndLastRow(): void
    {
        $tools = $this->toolsWith([], 3);

        $this->assertSame('tplFirst', $tools->defineChunk(['idx' => 1]));
        $this->assertSame('tpl', $tools->defineChunk(['idx' => 2]));
        $this->assertSame('tplLast', $tools->defineChunk(['idx' => 3]));
    }

    public function testOffsetKeepsThresholdsOnRenderedEdges(): void
    {
        $tools = $this->toolsWith(['offset' => 2], 3);

        // Global idx 3,4,5 are the rendered rows; local numbering is 1,2,3.
        $this->assertSame('tplFirst', $tools->defineChunk(['idx' => 3]));
        $this->assertSame('tpl', $tools->defineChunk(['idx' => 4]));
        $this->assertSame('tplLast', $tools->defineChunk(['idx' => 5]));
    }

    public function testFirstBaseShiftsBothThresholds(): void
    {
        $tools = $this->toolsWith(['idx' => 5, 'first' => 5], 3);

        $this->assertSame('tplFirst', $tools->defineChunk(['idx' => 5]));
        $this->assertSame('tpl', $tools->defineChunk(['idx' => 6]));
        $this->assertSame('tplLast', $tools->defineChunk(['idx' => 7]));
    }

    public function testExplicitIdxBecomesDefaultFirstThreshold(): void
    {
        $tools = $this->toolsWith(['idx' => 5], 3);

        $this->assertSame('tplFirst', $tools->defineChunk(['idx' => 5]));
        $this->assertSame('tplLast', $tools->defineChunk(['idx' => 7]));
    }

    public function testZeroFirstIsHonoured(): void
    {
        $tools = $this->toolsWith(['idx' => 0, 'first' => 0], 3);

        $this->assertSame('tplFirst', $tools->defineChunk(['idx' => 0]));
        $this->assertSame('tplLast', $tools->defineChunk(['idx' => 2]));
    }

    public function testNonNumericFirstFallsBackToBase(): void
    {
        $tools = $this->toolsWith(['idx' => 1, 'first' => 'abc'], 3);

        $this->assertSame('tplFirst', $tools->defineChunk(['idx' => 1]));
    }

    public function testExplicitLastIsAbsoluteThreshold(): void
    {
        $tools = $this->toolsWith(['last' => 2], 3);

        $this->assertSame('tplLast', $tools->defineChunk(['idx' => 2]));
        $this->assertSame('tpl', $tools->defineChunk(['idx' => 3]));
    }
}
