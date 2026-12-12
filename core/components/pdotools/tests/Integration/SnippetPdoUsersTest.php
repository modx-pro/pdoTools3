<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Integration;

class SnippetPdoUsersTest extends ModxTestCase
{
    public function testListsAdminUser(): void
    {
        $out = $this->runPdoSnippet('pdoUsers', [
            'limit' => 5,
            'return' => 'ids',
        ]);

        $this->assertIsString($out);
    }

    public function testInvalidClassFallsBackToModUser(): void
    {
        // #47: a non-existent / non-modUser class must fall back to
        // modUser instead of breaking the selection.
        $out = $this->runPdoSnippet('pdoUsers', [
            'limit' => 5,
            'return' => 'ids',
            'class' => 'NoSuchUserClass47',
        ]);

        $this->assertIsString($out);
        $this->assertNotSame('', $out);
    }

    public function testShortAndLowercaseClassNamesResolve(): void
    {
        // #47: short names and wrong case canonicalize to modUser.
        $out = $this->runPdoSnippet('pdoUsers', [
            'limit' => 5,
            'return' => 'ids',
            'class' => 'moduser',
        ]);

        $this->assertIsString($out);
        $this->assertNotSame('', $out);
    }
}
