<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Build;

use PHPUnit\Framework\TestCase;

/**
 * Pins the snippet property manifests that the transport build ships.
 */
class SnippetPropertiesTest extends TestCase
{
    private function repoRoot(): string
    {
        // Same walk-up convention as ResolverParserTest: the test may run
        // from the repository checkout or from an installed copy.
        $dir = __DIR__;
        for ($i = 0; $i < 8; $i++) {
            if (is_dir($dir . '/_build/properties')) {
                return $dir;
            }
            $dir = dirname($dir);
        }
        $this->markTestSkipped('_build/properties not found walking up from ' . __DIR__);

        return '';
    }

    /**
     * @return array<string, array<string, mixed>> property name => definition
     */
    private function snippetProperties(string $snippet): array
    {
        $properties = include $this->repoRoot() . '/_build/properties/properties.' . $snippet . '.php';

        $byName = [];
        foreach ($properties as $property) {
            $byName[$property['name']] = $property;
        }

        return $byName;
    }

    public function testPdoUsersDeclaresClassProperty(): void
    {
        // #217: the snippet reads and validates &class at runtime; the
        // manager and the transport only know declared properties.
        $class = $this->snippetProperties('pdousers')['class'] ?? null;

        $this->assertIsArray($class, 'pdoUsers must declare the &class property');
        $this->assertSame('textfield', $class['type']);
        $this->assertSame('modUser', $class['value']);
        $this->assertSame('pdotools_prop_class', $class['desc']);
        $this->assertSame('pdotools:properties', $class['lexicon']);
    }

    public function testPdoUsersClassPropertyHasLexiconEntries(): void
    {
        $files = glob($this->repoRoot() . '/core/components/pdotools/lexicon/*/properties.inc.php') ?: [];
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $_lang = [];
            include $file;
            $language = basename(dirname($file));
            $this->assertArrayHasKey('pdotools_prop_class', $_lang, 'Missing pdotools_prop_class in ' . $language);
            $this->assertNotSame('', $_lang['pdotools_prop_class'], 'Empty pdotools_prop_class in ' . $language);
        }
    }
}
