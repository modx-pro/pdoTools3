<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Integration;

class SnippetPdoSitemapTest extends ModxTestCase
{
    public function testReturnDataReturnsArrayWithoutExit(): void
    {
        // #66: return=data must return the array even when forceXML is on;
        // before the fix this branch called exit() on the array. Checked
        // both with the property default (forceXML=true) and explicitly.
        $base = [
            'parents' => 0,
            'limit' => 5,
            'showHidden' => 1,
            'return' => 'data',
        ];

        $out = $this->runPdoSnippet('pdoSitemap', $base + ['forceXML' => 1]);
        $this->assertIsArray($out);
        $this->assertNotEmpty($out);
        $firstUrl = array_key_first($out);
        $this->assertIsString($firstUrl);
        $this->assertStringContainsString('://', $firstUrl);
        $this->assertIsArray(array_values($out)[0]);

        $outDefault = $this->runPdoSnippet('pdoSitemap', $base);
        $this->assertIsArray($outDefault);
        $this->assertNotEmpty($outDefault);

        // Tag-passed string 'false' must not trigger the forceXML exit either.
        $outFalseString = $this->runPdoSnippet('pdoSitemap', $base + ['forceXML' => 'false']);
        $this->assertIsArray($outFalseString);
        $this->assertNotEmpty($outFalseString);

        // Cached path: second identical call returns the same data shape.
        $cached = $this->runPdoSnippet('pdoSitemap', $base + ['forceXML' => 1, 'cache' => 1]);
        $cachedAgain = $this->runPdoSnippet('pdoSitemap', $base + ['forceXML' => 1, 'cache' => 1]);
        $this->assertIsArray($cached);
        $this->assertSame(array_keys($cached), array_keys($cachedAgain));

        // Empty result in data mode is an empty array, not an exit.
        // array_merge (not +): $base already carries 'parents'.
        $empty = $this->runPdoSnippet('pdoSitemap', array_merge($base, [
            'parents' => 999999999,
            'forceXML' => 1,
        ]));
        $this->assertSame([], $empty);
    }

    public function testBuildsXml(): void
    {
        // forceXML=0: return the XML string instead of terminating the
        // whole suite process via exit() (asserts below were unreachable
        // before, and every later test was silently skipped).
        $out = $this->runPdoSnippet('pdoSitemap', [
            'parents' => 0,
            'limit' => 5,
            'showHidden' => 1,
            'forceXML' => 0,
        ]);

        $this->assertIsString($out);
        $this->assertStringContainsString('urlset', (string)$out);
    }
}
