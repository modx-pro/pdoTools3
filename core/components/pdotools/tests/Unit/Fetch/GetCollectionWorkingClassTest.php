<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Fetch;

use ModxPro\PdoTools\Fetch;
use ModxPro\PdoTools\Tests\TestCase;

class GetCollectionWorkingClassTestFetchStub extends Fetch
{
}

class GetCollectionWorkingClassTestOtherFetchStub extends Fetch
{
}

abstract class GetCollectionWorkingClassTestAbstractFetchStub extends Fetch
{
}

class GetCollectionWorkingClassTestManyParamsFetchStub extends Fetch
{
    public function __construct($modx, $config, $fenom, $extra)
    {
    }
}

class GetCollectionWorkingClassTest extends TestCase
{
    private function workingClass(Fetch $fetch): string
    {
        $method = new \ReflectionMethod(Fetch::class, 'resolveCollectionClass');
        $method->setAccessible(true);

        return $method->invoke($fetch);
    }

    public function testBaseInstanceHonoursFetchClassSetting(): void
    {
        // #87: a plain Fetch instance must not lose the configured
        // subclass inside getCollection().
        $this->modx->config['pdotools_fetch_class'] = GetCollectionWorkingClassTestFetchStub::class;

        $this->assertSame(
            GetCollectionWorkingClassTestFetchStub::class,
            $this->workingClass(new Fetch($this->modx, []))
        );
    }

    public function testBaseInstanceWithoutSettingStaysBase(): void
    {
        $this->assertSame(
            Fetch::class,
            $this->workingClass(new Fetch($this->modx, []))
        );
    }

    public function testExplicitBaseClassSettingStaysBase(): void
    {
        $this->modx->config['pdotools_fetch_class'] = Fetch::class;

        $this->assertSame(
            Fetch::class,
            $this->workingClass(new Fetch($this->modx, []))
        );
    }

    public function testSettingWithLeadingSlashAndWhitespaceIsNormalized(): void
    {
        // MODX settings are commonly written as FQCN with a leading
        // backslash; that form must resolve the same as the plain one.
        $this->modx->config['pdotools_fetch_class'] = ' \\ModxPro\\PdoTools\\Tests\\Unit\\Fetch\\GetCollectionWorkingClassTestFetchStub ';

        $this->assertSame(
            GetCollectionWorkingClassTestFetchStub::class,
            $this->workingClass(new Fetch($this->modx, []))
        );

        $this->modx->config['pdotools_fetch_class'] = '\\' . Fetch::class;

        $this->assertSame(
            Fetch::class,
            $this->workingClass(new Fetch($this->modx, []))
        );
    }

    public function testSettingClassCaseIsCanonicalized(): void
    {
        // Class names are case-insensitive in PHP; a lower-cased FQCN
        // in the setting must resolve to the canonical ::class form.
        $this->modx->config['pdotools_fetch_class'] = strtolower(GetCollectionWorkingClassTestFetchStub::class);

        $this->assertSame(
            GetCollectionWorkingClassTestFetchStub::class,
            $this->workingClass(new Fetch($this->modx, []))
        );

        $this->modx->config['pdotools_fetch_class'] = strtolower(Fetch::class);

        $this->assertSame(
            Fetch::class,
            $this->workingClass(new Fetch($this->modx, []))
        );
    }

    public function testInvalidSettingFallsBackToBase(): void
    {
        $this->modx->config['pdotools_fetch_class'] = 'NoSuchFetchClass87';

        $this->assertSame(
            Fetch::class,
            $this->workingClass(new Fetch($this->modx, []))
        );

        $this->modx->config['pdotools_fetch_class'] = \stdClass::class;

        $this->assertSame(
            Fetch::class,
            $this->workingClass(new Fetch($this->modx, []))
        );
    }

    public function testNonStringSettingFallsBackToBase(): void
    {
        $this->modx->config['pdotools_fetch_class'] = ['not-a-class-name'];

        $this->assertSame(
            Fetch::class,
            $this->workingClass(new Fetch($this->modx, []))
        );
    }

    public function testAbstractSubclassSettingFallsBackToBase(): void
    {
        // An abstract subclass passes is_subclass_of() but cannot be
        // instantiated; the setting must fall back instead of failing
        // every getCollection() call with an Error.
        $this->modx->config['pdotools_fetch_class'] = GetCollectionWorkingClassTestAbstractFetchStub::class;

        $this->assertSame(
            Fetch::class,
            $this->workingClass(new Fetch($this->modx, []))
        );
    }

    public function testSubclassWithUnsupportedConstructorFallsBackToBase(): void
    {
        // Four required constructor parameters cannot be satisfied by
        // the ($modx, $config, $fenom) instantiation in getCollection().
        $this->modx->config['pdotools_fetch_class'] = GetCollectionWorkingClassTestManyParamsFetchStub::class;

        $this->assertSame(
            Fetch::class,
            $this->workingClass(new Fetch($this->modx, []))
        );
    }

    public function testSubclassInstanceKeepsOwnClassOverSetting(): void
    {
        // An explicitly created subclass wins over a different
        // configured subclass: the programmatic choice is more
        // specific than the global default.
        $this->modx->config['pdotools_fetch_class'] = GetCollectionWorkingClassTestOtherFetchStub::class;

        $this->assertSame(
            GetCollectionWorkingClassTestFetchStub::class,
            $this->workingClass(new GetCollectionWorkingClassTestFetchStub($this->modx, []))
        );
    }
}
