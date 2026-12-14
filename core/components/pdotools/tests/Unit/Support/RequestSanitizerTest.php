<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Support;

use ModxPro\PdoTools\Support\RequestSanitizer;
use ModxPro\PdoTools\Tests\TestCase;

class RequestSanitizerTest extends TestCase
{
    /** @var array */
    private $backups = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['GET', 'POST', 'COOKIE', 'REQUEST', 'SERVER'] as $name) {
            $this->backups[$name] = $GLOBALS['_' . $name] ?? null;
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->backups as $name => $value) {
            if ($value === null) {
                unset($GLOBALS['_' . $name]);
            } else {
                $GLOBALS['_' . $name] = $value;
            }
        }
        parent::tearDown();
    }

    private function warningsAbout(string $needle): array
    {
        return array_values(array_filter(
            $this->modx->logs,
            static fn(array $l): bool => ($l['level'] ?? null) === \MODX\Revolution\modX::LOG_LEVEL_WARN
                && str_contains((string)($l['message'] ?? ''), $needle)
        ));
    }

    public function testKnownSourcesAreCleanedWithoutWarning(): void
    {
        $_GET['x102'] = 'G{102}';
        $_POST['x102'] = 'P{102}';
        $_COOKIE['x102'] = 'C{102}';

        $changed = RequestSanitizer::sanitize(['get', 'post', 'cookie'], [], $this->modx);

        $this->assertSame(3, $changed);
        $this->assertSame('G102', $_GET['x102']);
        $this->assertSame('P102', $_POST['x102']);
        $this->assertSame('C102', $_COOKIE['x102']);
        $this->assertSame([], $this->warningsAbout('RequestSanitizer'));
    }

    public function testUnknownSourceWarnsOnceAndCleansNothing(): void
    {
        // #102: unique token — the warned registry is static per process.
        $_SERVER['HTTP_X102'] = 'S{102}header';

        $changed = RequestSanitizer::sanitize(['srv102unknown'], [], $this->modx);

        $this->assertSame(0, $changed);
        $this->assertSame('S{102}header', $_SERVER['HTTP_X102']);
        $warnings = $this->warningsAbout('srv102unknown');
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('supported sources: get, post, cookie', (string)$warnings[0]['message']);

        // Once per unknown source per process.
        RequestSanitizer::sanitize(['srv102unknown'], [], $this->modx);
        $this->assertCount(1, $this->warningsAbout('srv102unknown'));
    }

    public function testMixedListWarnsAboutUnknownAndCleansKnown(): void
    {
        $_GET['x102'] = 'G{102}';
        $_POST['x102'] = 'P{102}';

        $changed = RequestSanitizer::sanitize(['get', 'req102unknown', 'post'], [], $this->modx);

        $this->assertSame(2, $changed);
        $this->assertSame('G102', $_GET['x102']);
        $this->assertSame('P102', $_POST['x102']);
        $this->assertCount(1, $this->warningsAbout('req102unknown'));
    }

    public function testEmptyAndBlankSourcesDoNotWarn(): void
    {
        $_GET['x102'] = 'G{102}';

        $this->assertSame(0, RequestSanitizer::sanitize([''], [], $this->modx));
        $this->assertSame(0, RequestSanitizer::sanitize(['   '], [], $this->modx));
        $this->assertSame(0, RequestSanitizer::sanitize([], [], $this->modx));
        $this->assertSame('G{102}', $_GET['x102']);
        $this->assertSame([], $this->warningsAbout('RequestSanitizer'));
    }

    public function testSourceNamesAreCaseInsensitive(): void
    {
        $_GET['x102'] = 'G{102}';

        $changed = RequestSanitizer::sanitize([' GET '], [], $this->modx);

        $this->assertSame(1, $changed);
        $this->assertSame('G102', $_GET['x102']);
        $this->assertSame([], $this->warningsAbout('RequestSanitizer'));
    }

    public function testUnknownSourceWithoutModxIsSilent(): void
    {
        // Direct API callers without a logger keep the historical
        // silent-ignore; the plugin (the settings path) passes $modx.
        $_GET['x102'] = 'G{102}';

        $changed = RequestSanitizer::sanitize(['nomod102unknown']);

        $this->assertSame(0, $changed);
        $this->assertSame('G{102}', $_GET['x102']);
    }

    public function testZeroSourceIsUnknownNotEmpty(): void
    {
        // #102: '0' is a (bogus) source name, not an empty entry —
        // the plugin's array_filter must keep it so it reaches the
        // warning branch instead of vanishing as "empty".
        $changed = RequestSanitizer::sanitize(['0'], [], $this->modx);

        $this->assertSame(0, $changed);
        $this->assertCount(1, $this->warningsAbout('"0"'));
    }
}
