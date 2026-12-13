<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Fetch;

use ModxPro\PdoTools\Fetch;
use ModxPro\PdoTools\Tests\TestCase;

/**
 * #112: &first defines the starting idx when &idx is not given explicitly.
 */
class FirstIdxTest extends TestCase
{
    public function testFirstSetsStartingIdx(): void
    {
        $fetch = new Fetch($this->modx, ['first' => '5']);

        $this->assertSame(5, $fetch->idx);
        $this->assertSame(5, $fetch->config('idx'));
    }

    public function testExplicitIdxWinsOverFirst(): void
    {
        $fetch = new Fetch($this->modx, ['idx' => '2', 'first' => '5']);

        $this->assertSame(2, $fetch->idx);
    }

    public function testZeroFirstIsHonoured(): void
    {
        $fetch = new Fetch($this->modx, ['first' => '0']);

        $this->assertSame(0, $fetch->idx);
    }

    public function testNonNumericFirstFallsBackToOne(): void
    {
        $fetch = new Fetch($this->modx, ['first' => 'abc']);

        $this->assertSame(1, $fetch->idx);
    }

    public function testNoFirstNoIdxDefaultsToOne(): void
    {
        $fetch = new Fetch($this->modx, []);

        $this->assertSame(1, $fetch->idx);
    }

    public function testOffsetIsAddedToFirstBase(): void
    {
        $fetch = new Fetch($this->modx, ['first' => '5', 'offset' => '10']);

        $this->assertSame(15, $fetch->idx);
    }

    public function testExplicitIdxWithoutFirst(): void
    {
        $fetch = new Fetch($this->modx, ['idx' => '5']);

        $this->assertSame(5, $fetch->idx);
    }
}
