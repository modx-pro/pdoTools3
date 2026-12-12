<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\CoreTools;

use ModxPro\PdoTools\CoreTools;
use PHPUnit\Framework\TestCase;

class FormatDateTimeTest extends TestCase
{
    private function timestamp(): int
    {
        // 2026-12-02 10:30:05 local time (a Wednesday).
        return mktime(10, 30, 5, 12, 2, 2026);
    }

    /**
     * @return array<string, array{0:string,1:string}>
     */
    public function formatProvider(): array
    {
        $ts = $this->timestamp();

        return [
            'time 12h' => ['%I:%M %p', '10:30 AM'],
            'short date' => ['%b %e', 'Dec  2'],
            'long date' => ['%B %e, %Y', 'December  2, 2026'],
            'iso-like' => ['%Y-%m-%d %H:%M:%S', '2026-12-02 10:30:05'],
            'weekday' => ['%A', 'Wednesday'],
            'ordinal day' => ['%j', '336'],
            'literal text' => ['at %H:%M', 'at 10:30'],
            'escaped percent' => ['%%', '%'],
            'unix timestamp' => ['%s', (string)$ts],
            'plain date() format passes through' => ['H:i', '10:30'],
            'hour 24 padded' => ['%k', '10'],
            'hour 12 padded' => ['%l', '10'],
            'ISO year' => ['%G', '2026'],
            'ISO year short' => ['%g', '26'],
            'unknown token stays literal' => ['%Q', '%Q'],
        ];
    }

    /**
     * @dataProvider formatProvider
     */
    public function testFormatDateTime(string $format, string $expected): void
    {
        $this->assertSame($expected, CoreTools::formatDateTime($format, $this->timestamp(), 'en'));
    }

    public function testStringTimestampIsAccepted(): void
    {
        $this->assertSame(
            '2026-12-02',
            CoreTools::formatDateTime('%Y-%m-%d', '2026-12-02 10:30:05', 'en')
        );
    }

    public function testInvalidTimestampReturnsEmptyString(): void
    {
        $this->assertSame('', CoreTools::formatDateTime('%Y-%m-%d', '', 'en'));
        $this->assertSame('', CoreTools::formatDateTime('%Y-%m-%d', null, 'en'));
    }

    public function testDateFallbackConverterAndPlaceholders(): void
    {
        // The date() fallback (no ext-intl) cannot be reached through the
        // public API while intl is loaded, so exercise its converter and
        // placeholder replacement directly.
        $placeholders = [];
        $pattern = $this->callConverter('%Y-%m-%d %j %e %k %l %g literal', false, $placeholders);

        $this->assertSame(
            ['ordinal', 'day-space', 'hour24-space', 'hour12-space', 'iso-year-2'],
            $placeholders
        );

        $ts = $this->timestamp();
        $replaced = $this->callReplacePlaceholders(date($pattern, $ts), $placeholders, $ts);
        $this->assertSame('2026-12-02 336  2 10 10 26 literal', $replaced);
    }

    public function testReplacePlaceholdersAllKinds(): void
    {
        $ts = $this->timestamp();
        $formatted = implode('|', [chr(1), chr(2), chr(3), chr(4), chr(5), chr(6), chr(7)]);
        $placeholders = ['day-space', 'hour24-space', 'hour12-space', 'ordinal', 'timestamp', 'iso-year-2', 'bogus'];

        $this->assertSame(
            ' 2|10|10|336|' . $ts . '|26|',
            $this->callReplacePlaceholders($formatted, $placeholders, $ts)
        );
    }

    /**
     * @param array<int, string> $placeholders
     */
    private function callConverter(string $format, bool $icu, array &$placeholders): string
    {
        $method = new \ReflectionMethod(CoreTools::class, 'convertStrftimeFormat');
        $method->setAccessible(true);
        $args = [$format, $icu, &$placeholders];

        return $method->invokeArgs(null, $args);
    }

    /**
     * @param array<int, string> $placeholders
     */
    private function callReplacePlaceholders(string $formatted, array $placeholders, int $time): string
    {
        $method = new \ReflectionMethod(CoreTools::class, 'replaceDatePlaceholders');
        $method->setAccessible(true);

        return $method->invokeArgs(null, [$formatted, $placeholders, $time]);
    }

    public function testLocalizedMonthNameViaIntl(): void
    {
        if (!class_exists('\IntlDateFormatter')) {
            $this->markTestSkipped('ext-intl is not available; date() fallback uses English names.');
        }

        $this->assertSame('декабрь', CoreTools::formatDateTime('%B', $this->timestamp(), 'ru'));
    }
}
