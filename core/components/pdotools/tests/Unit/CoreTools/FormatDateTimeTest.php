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

    public function testLocalizedMonthNameViaIntl(): void
    {
        if (!class_exists('\IntlDateFormatter')) {
            $this->markTestSkipped('ext-intl is not available; date() fallback uses English names.');
        }

        $this->assertSame('декабрь', CoreTools::formatDateTime('%B', $this->timestamp(), 'ru'));
    }
}
