<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Fetch;

use ModxPro\PdoTools\Fetch;
use ModxPro\PdoTools\Tests\TestCase;

/**
 * #89: TVs named explicitly in prepareTVs/processTVs are selected
 * even without includeTVs; the '=1' form with an empty includeTVs
 * list is noted in the timings log instead of silently ignored.
 */
class PrepareTvIncludeTest extends TestCase
{
    public function testExplicitPrepareListFeedsIncludeTVs(): void
    {
        $fetch = new Fetch($this->modx, ['prepareTVs' => 'tvA, tvB']);

        $this->assertSame('tvA,tvB', $fetch->config('includeTVs'));
    }

    public function testExplicitProcessListUnionsWithIncludeTVs(): void
    {
        $fetch = new Fetch($this->modx, [
            'includeTVs' => 'tvA',
            'processTVs' => 'tvB,tvA',
        ]);

        $this->assertSame('tvA,tvB', $fetch->config('includeTVs'));
    }

    public function testPrepareAllFormLeavesIncludeTVsUntouched(): void
    {
        $fetch = new Fetch($this->modx, ['prepareTVs' => 1, 'processTVs' => '1']);

        $this->assertSame('', $fetch->config('includeTVs'));
    }

    public function testArrayFormIsNormalizedAndMerged(): void
    {
        $fetch = new Fetch($this->modx, ['prepareTVs' => ['tvA', 'tvB']]);
        $this->assertSame('tvA,tvB', $fetch->config('includeTVs'));
        $this->assertSame('tvA,tvB', $fetch->config('prepareTVs'));

        $fetchAll = new Fetch($this->modx, ['processTVs' => ['1']]);
        $this->assertSame('1', $fetchAll->config('processTVs'));
        $this->assertSame('', $fetchAll->config('includeTVs'));
    }

    public function testNonResourceClassDoesNotUnion(): void
    {
        // #64/#89: prepare/process lists must not resurrect includeTVs
        // for non-resource classes (pdoUsers unsets them, direct Fetch
        // users get no TV selection either).
        $fetch = new Fetch($this->modx, [
            'class' => 'MODX\\Revolution\\modUser',
            'prepareTVs' => 'tvA',
        ]);

        $this->assertSame('', $fetch->config('includeTVs'));
    }

    public function testConfigSetterRenormalizesIdempotently(): void
    {
        $fetch = new Fetch($this->modx, ['prepareTVs' => 'tvA']);
        $fetch->config(['processTVs' => 'tvB,tvA']);

        $method = new \ReflectionMethod(Fetch::class, 'normalizeIncludeTVList');
        $method->setAccessible(true);
        $method->invoke($fetch);
        $method->invoke($fetch);

        $this->assertSame('tvA,tvB', $fetch->config('includeTVs'));
    }

    public function testZeroNameIsNotMerged(): void
    {
        $fetch = new Fetch($this->modx, ['prepareTVs' => '0,tvA']);

        $this->assertSame('tvA', $fetch->config('includeTVs'));
    }
}
