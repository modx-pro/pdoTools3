<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\CoreTools;

use ModxPro\PdoTools\Tests\TestCase;

class PropertyCompatTest extends TestCase
{
    public function testTwoXPublicPropertiesAreReadable(): void
    {
        // #50: in 2.x $modx/$config/$store/$timings were public; external
        // code keeps reading them in 3.x through the compat magic accessors.
        $this->assertSame($this->modx, $this->pdoTools->modx);

        $config = $this->pdoTools->config;
        $this->assertIsArray($config);
        $this->assertArrayHasKey('useFenom', $config);

        $store = $this->pdoTools->store;
        $this->assertIsArray($store);
        $this->assertArrayHasKey('chunk', $store);

        $this->assertIsArray($this->pdoTools->timings);
        $this->assertTrue(isset($this->pdoTools->store));
        $this->assertFalse(isset($this->pdoTools->noSuchProperty));
    }

    public function testTwoXPublicPropertiesAreWritable(): void
    {
        $this->pdoTools->config = ['customKey' => 42];
        $this->assertSame(42, $this->pdoTools->config('customKey'));

        $this->pdoTools->config['anotherKey'] = 7;
        $this->assertSame(7, $this->pdoTools->config('anotherKey'));
    }

    public function testOtherProtectedPropertiesStillError(): void
    {
        $this->expectException(\Error::class);
        $this->expectExceptionMessage('Cannot access protected property');
        $value = $this->pdoTools->fenom;
    }

    public function testModxAndTimingsAreReadOnlyExternally(): void
    {
        // Writing $modx/$timings from outside (e.g. a template with
        // $pdoTools access) must stay impossible; config/store remain
        // writable as the mutable-by-design properties.
        try {
            $this->pdoTools->modx = null;
            $this->fail('Writing modx from outside must throw');
        } catch (\Error $e) {
            $this->assertStringContainsString('Cannot access protected property', $e->getMessage());
        }

        $this->assertSame($this->modx, $this->pdoTools->modx);

        $this->pdoTools->store = ['chunk' => ['x' => 1]];
        $this->assertSame(1, $this->pdoTools->store['chunk']['x']);

        // Unsetting must not bypass the read-only protection either:
        // wiping $timings would erase the audit log, nulling $modx breaks
        // every subsequent internal access.
        foreach (['modx', 'timings'] as $name) {
            try {
                unset($this->pdoTools->$name);
                $this->fail("unset($name) from outside must throw");
            } catch (\Error $e) {
                $this->assertStringContainsString('Cannot access protected property', $e->getMessage());
            }
        }
        $this->assertSame($this->modx, $this->pdoTools->modx);
    }

    public function testUnsetResetsCompatPropertiesToDefaults(): void
    {
        unset($this->pdoTools->config);
        $this->assertSame([], $this->pdoTools->config);

        unset($this->pdoTools->store);
        $store = $this->pdoTools->store;
        $this->assertIsArray($store);
        $this->assertArrayHasKey('chunk', $store);
        $this->assertArrayHasKey('resource', $store);

        // Unknown names are a silent no-op, like native unset().
        unset($this->pdoTools->noSuchProperty);
        $this->assertFalse(isset($this->pdoTools->noSuchProperty));
    }

    public function testUndeclaredPropertyWriteAndWarningRead(): void
    {
        $this->pdoTools->scratchProperty = 42;
        $this->assertSame(42, $this->pdoTools->scratchProperty);

        $warnings = [];
        set_error_handler(static function ($severity, $message) use (&$warnings) {
            $warnings[] = $message;

            return true;
        });
        try {
            $value = $this->pdoTools->noSuchProperty;
        } finally {
            restore_error_handler();
        }

        $this->assertNull($value);
        $this->assertNotEmpty($warnings);
        $this->assertStringContainsString('Undefined property', $warnings[0]);
    }
}
