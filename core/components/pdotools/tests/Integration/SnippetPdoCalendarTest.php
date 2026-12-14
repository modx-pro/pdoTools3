<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Integration;

use MODX\Revolution\modDocument;
use MODX\Revolution\modTemplateVar;
use MODX\Revolution\modTemplateVarResource;

class SnippetPdoCalendarTest extends ModxTestCase
{
    /** @var array<string, mixed> */
    private array $previousPlaceholders = [];

    /** @var array<string, mixed> */
    private array $previousGet = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousGet = $_GET;
        foreach (['calPrev', 'calNext', 'calTitle', 'calYear', 'calMonth', 'calData147'] as $key) {
            $this->previousPlaceholders[$key] = self::$modx->getPlaceholder($key);
        }
    }

    protected function tearDown(): void
    {
        $_GET = $this->previousGet;
        foreach ($this->previousPlaceholders as $key => $value) {
            self::$modx->setPlaceholder($key, $value);
        }
        parent::tearDown();
    }

    public function testMonthGroupingBothDateForms(): void
    {
        $tree = $this->createTree();
        try {
            $out = (string)$this->runPdoSnippet('pdoCalendar', [
                'parents' => $tree['parent']->get('id'),
                'depth' => 0,
                'dateTv' => 'event_date',
                'mode' => 'month',
                'year' => 2026,
                'month' => 12,
                'tplEvent' => '@INLINE [[+eventDate]] [[+eventTime]] [[+pagetitle]];',
                'tplDay' => '@INLINE DAY[[+date]]:[[+events]];',
            ]);

            $this->assertStringContainsString('2026-12-20 19:00 CalTs147;', $out);
            $this->assertStringContainsString('2026-12-20 19:00 CalStr147;', $out);
            $this->assertStringContainsString('DAY2026-12-20', $out);
            $this->assertStringNotContainsString('CalNov147', $out);
            $this->assertStringNotContainsString('CalEmpty147', $out);
            $this->assertStringNotContainsString('CalBroken147', $out);
        } finally {
            $this->removeTree($tree);
        }
    }

    public function testMultiDayEventClonedPerDay(): void
    {
        $tree = $this->createTree();
        try {
            $data = $this->runPdoSnippet('pdoCalendar', [
                'parents' => $tree['parent']->get('id'),
                'depth' => 0,
                'dateTv' => 'event_date',
                'endDateTv' => 'event_end',
                'mode' => 'range',
                'dateFrom' => '2026-12-09',
                'dateTo' => '2026-12-13',
                'return' => 'data',
            ]);
            $this->assertIsArray($data);
            $multiRows = [];
            foreach ($data as $dayRows) {
                foreach ((array)$dayRows as $row) {
                    if (($row['pagetitle'] ?? '') === 'CalMulti147') {
                        $multiRows[] = $row;
                    }
                }
            }
            $this->assertSame(
                ['2026-12-10', '2026-12-11', '2026-12-12'],
                array_column($multiRows, 'eventDate')
            );
            foreach ($multiRows as $multiRow) {
                $this->assertSame('10:00', $multiRow['eventTime']);
            }
        } finally {
            $this->removeTree($tree);
        }
    }

    public function testUpcomingExcludesPastUnlessIncluded(): void
    {
        $tree = $this->createTree();
        try {
            $base = [
                'parents' => $tree['parent']->get('id'),
                'depth' => 0,
                'dateTv' => 'event_date',
                'mode' => 'upcoming',
                'daysAhead' => 0,
                'return' => 'data',
            ];
            $data = $this->runPdoSnippet('pdoCalendar', $base);
            $titles = $this->titlesOf($data);
            $this->assertContains('CalToday147', $titles);
            $this->assertNotContains('CalYesterday147', $titles);

            $data = $this->runPdoSnippet('pdoCalendar', $base + ['includePast' => 1]);
            $titles = $this->titlesOf($data);
            $this->assertContains('CalYesterday147', $titles);

            // An explicit dateFrom in the past wins over includePast=0.
            $data = $this->runPdoSnippet('pdoCalendar', $base + [
                'dateFrom' => date('Y-m-d', strtotime('-1 day')),
            ]);
            $titles = $this->titlesOf($data);
            $this->assertContains('CalYesterday147', $titles);
        } finally {
            $this->removeTree($tree);
        }
    }

    public function testReturnDataTreeShape(): void
    {
        $tree = $this->createTree();
        try {
            $data = $this->runPdoSnippet('pdoCalendar', [
                'parents' => $tree['parent']->get('id'),
                'depth' => 0,
                'dateTv' => 'event_date',
                'mode' => 'month',
                'year' => 2026,
                'month' => 12,
                'return' => 'data',
                'toPlaceholder' => 'calData147',
            ]);
            $this->assertIsArray($data);
            $this->assertSame($data, self::$modx->getPlaceholder('calData147'));
            $this->assertArrayHasKey('2026-12-20', $data);
            $this->assertSame('2026-12-20', $data['2026-12-20'][0]['eventDate']);
            $this->assertSame(20, (int)$data['2026-12-20'][0]['day']);
            $this->assertSame(12, (int)$data['2026-12-20'][0]['month']);
        } finally {
            $this->removeTree($tree);
        }
    }

    public function testShowEmptyDaysAndEmptyMonthWrapper(): void
    {
        $tree = $this->createTree();
        try {
            $out = (string)$this->runPdoSnippet('pdoCalendar', [
                'parents' => $tree['parent']->get('id'),
                'depth' => 0,
                'dateTv' => 'event_date',
                'mode' => 'month',
                'year' => 2026,
                'month' => 12,
                'showEmptyDays' => 1,
                'tplEvent' => '@INLINE [[+pagetitle]];',
                'tplEmptyDay' => '@INLINE EMPTY[[+date]];',
            ]);
            $this->assertStringContainsString('EMPTY2026-12-01;', $out);
            $this->assertStringNotContainsString('EMPTY2026-12-20;', $out);

            $out = (string)$this->runPdoSnippet('pdoCalendar', [
                'parents' => $tree['parent']->get('id'),
                'depth' => 0,
                'dateTv' => 'event_date',
                'mode' => 'month',
                'year' => 2030,
                'month' => 3,
                'tplWrapper' => '@INLINE W[[+output]]W',
                'tplEvent' => '@INLINE [[+pagetitle]];',
            ]);
            $this->assertSame('', $out);
        } finally {
            $this->removeTree($tree);
        }
    }

    public function testNavPlaceholdersPreserveGet(): void
    {
        $tree = $this->createTree();
        try {
            $_GET['foo'] = 'bar147';
            $_GET['year'] = '2026';
            $_GET['month'] = '12';
            $this->runPdoSnippet('pdoCalendar', [
                'parents' => $tree['parent']->get('id'),
                'depth' => 0,
                'dateTv' => 'event_date',
            ]);

            $this->assertSame(2026, (int)self::$modx->getPlaceholder('calYear'));
            $this->assertSame(12, (int)self::$modx->getPlaceholder('calMonth'));
            $this->assertNotSame('', (string)self::$modx->getPlaceholder('calTitle'));
            $prev = (string)self::$modx->getPlaceholder('calPrev');
            $next = (string)self::$modx->getPlaceholder('calNext');
            $this->assertStringContainsString('year=2026', $prev);
            $this->assertStringContainsString('month=11', $prev);
            $this->assertStringContainsString('foo=bar147', $prev);
            $this->assertStringContainsString('year=2027', $next);
            $this->assertStringContainsString('month=1', $next);
        } finally {
            $this->removeTree($tree);
        }
    }

    /** @param mixed $data */
    private function titlesOf($data): array
    {
        $titles = [];
        foreach ((array)$data as $dayRows) {
            foreach ((array)$dayRows as $row) {
                $titles[] = $row['pagetitle'] ?? '';
            }
        }

        return $titles;
    }

    /** @return array<string, modDocument> */
    private function createTree(): array
    {
        $template = (int)self::$modx->resource->get('template');
        $parent = $this->createResource('CalParent147', 0, $template);
        $tsEvent = strtotime('2026-12-20 19:00');
        $today = strtotime(date('Y-m-d'));
        $yesterday = $today - 86400;

        $ts = $this->createResource('CalTs147', (int)$parent->get('id'), $template, [
            'publishedon' => '2026-12-20 18:00:00',
        ]);
        $str = $this->createResource('CalStr147', (int)$parent->get('id'), $template, [
            'publishedon' => '2026-12-20 19:00:00',
        ]);
        $multi = $this->createResource('CalMulti147', (int)$parent->get('id'), $template, [
            'publishedon' => '2026-12-10 10:00:00',
        ]);
        $empty = $this->createResource('CalEmpty147', (int)$parent->get('id'), $template, [
            'publishedon' => '2026-06-15 10:00:00',
        ]);
        $broken = $this->createResource('CalBroken147', (int)$parent->get('id'), $template, [
            'publishedon' => '2026-06-16 10:00:00',
        ]);
        $todayRes = $this->createResource('CalToday147', (int)$parent->get('id'), $template);
        $yesterdayRes = $this->createResource('CalYesterday147', (int)$parent->get('id'), $template);

        $dateTv = $this->ensureTv('event_date');
        $endTv = $this->ensureTv('event_end');
        $this->setTvValue($dateTv, (int)$ts->get('id'), (string)$tsEvent);
        $this->setTvValue($dateTv, (int)$str->get('id'), '2026-12-20 19:00');
        $this->setTvValue($dateTv, (int)$multi->get('id'), '2026-12-10 10:00');
        $this->setTvValue($endTv, (int)$multi->get('id'), '2026-12-12 18:00');
        $this->setTvValue($dateTv, (int)$empty->get('id'), '');
        $this->setTvValue($dateTv, (int)$broken->get('id'), 'not-a-date');
        $this->setTvValue($dateTv, (int)$todayRes->get('id'), (string)$today);
        $this->setTvValue($dateTv, (int)$yesterdayRes->get('id'), (string)$yesterday);

        self::$modx->cacheManager->clearCache();
        self::$modx->getContext('web')->prepare(true);

        return [
            'parent' => $parent, 'ts' => $ts, 'str' => $str, 'multi' => $multi,
            'empty' => $empty, 'broken' => $broken, 'today' => $todayRes, 'yesterday' => $yesterdayRes,
        ];
    }

    /** @param array<string, modDocument> $tree */
    private function removeTree(array $tree): void
    {
        foreach (array_reverse($tree) as $resource) {
            $resource->remove();
        }
        self::$modx->cacheManager->clearCache();
    }

    private function createResource(string $pagetitle, int $parent, int $template, array $extra = []): modDocument
    {
        $resource = self::$modx->newObject(modDocument::class);
        $resource->fromArray(array_merge([
            'pagetitle' => $pagetitle,
            'alias' => $pagetitle,
            'parent' => $parent,
            'template' => $template,
            'published' => 1,
            'deleted' => 0,
            'hidemenu' => 0,
            'content' => 'calendar resource ' . $pagetitle,
        ], $extra), '', true, true);
        $resource->save();

        return $resource;
    }

    private function ensureTv(string $name): modTemplateVar
    {
        $tv = self::$modx->getObject(modTemplateVar::class, ['name' => $name]);
        if (!$tv) {
            $tv = self::$modx->newObject(modTemplateVar::class);
            $tv->set('name', $name);
            $tv->set('caption', $name);
            $tv->set('type', 'textfield');
            $tv->save();
        }

        return $tv;
    }

    private function setTvValue(modTemplateVar $tv, int $resourceId, string $value): void
    {
        $tvValue = self::$modx->getObject(modTemplateVarResource::class, [
            'tmplvarid' => $tv->get('id'),
            'contentid' => $resourceId,
        ]);
        if (!$tvValue) {
            $tvValue = self::$modx->newObject(modTemplateVarResource::class);
            $tvValue->set('tmplvarid', $tv->get('id'));
            $tvValue->set('contentid', $resourceId);
        }
        $tvValue->set('value', $value);
        $tvValue->save();
    }
}
