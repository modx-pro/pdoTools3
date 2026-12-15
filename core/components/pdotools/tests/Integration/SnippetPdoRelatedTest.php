<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Integration;

use MODX\Revolution\modDocument;
use MODX\Revolution\modTemplateVar;
use MODX\Revolution\modTemplateVarResource;

class SnippetPdoRelatedTest extends ModxTestCase
{
    /** @var array<string, mixed> */
    private array $previousPlaceholders = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['relData146', 'relJson146'] as $key) {
            $this->previousPlaceholders[$key] = self::$modx->getPlaceholder($key);
        }
    }

    protected function tearDown(): void
    {
        // #146: TVs are intentionally left in place (like Smoke's
        // SmokeMarker): deleting and recreating a same-named TV
        // inside one process leaves MODX's name->id resolution
        // stale, and later tests then read empty source values.
        self::$modx->cacheManager->clearCache();
        foreach ($this->previousPlaceholders as $key => $value) {
            self::$modx->setPlaceholder($key, $value);
        }
        parent::tearDown();
    }

    public function testRankingByMatchCount(): void
    {
        $tree = $this->createTree();
        try {
            $rows = $this->runPdoSnippet('pdoRelated', [
                'id' => $tree['source']->get('id'),
                'tvs' => 'tags,price',
                'return' => 'data',
            ]);
            $this->assertIsArray($rows);
            // A: 2 shared tags. C: 1 tag + numeric price match.
            // B: 1 tag (case-insensitive). Tie broken by publishedon DESC.
            $this->assertSame(
                ['RelCandA146', 'RelCandC146', 'RelCandB146'],
                array_column($rows, 'pagetitle')
            );
            $this->assertSame([2, 2, 1], array_column($rows, 'matches'));
            $this->assertSame('tags', $rows[0]['matchedTvs']);
            $this->assertEqualsCanonicalizing(['price', 'tags'], explode(',', $rows[1]['matchedTvs']));
            $this->assertSame([1, 2, 3], array_map('intval', array_column($rows, 'idx')));
            $this->assertStringContainsString((string)$tree['a']->get('id'), (string)$rows[0]['link']);
        } finally {
            $this->removeTree($tree);
        }
    }

    public function testMinMatchesCutsSingleMatches(): void
    {
        $tree = $this->createTree();
        try {
            $rows = $this->runPdoSnippet('pdoRelated', [
                'id' => $tree['source']->get('id'),
                'tvs' => 'tags,price',
                'minMatches' => 2,
                'return' => 'data',
            ]);
            $this->assertSame(['RelCandA146', 'RelCandC146'], array_column($rows, 'pagetitle'));
        } finally {
            $this->removeTree($tree);
        }
    }

    public function testNumericAndCaseNormalization(): void
    {
        $tree = $this->createTree();
        try {
            // price is a number TV: 100 (source) matches 100.0 (C) only.
            $rows = $this->runPdoSnippet('pdoRelated', [
                'id' => $tree['source']->get('id'),
                'tvs' => 'price',
                'return' => 'data',
            ]);
            $this->assertSame(['RelCandC146'], array_column($rows, 'pagetitle'));

            // tags are strings: B's ALPHA matches source alpha.
            $rows = $this->runPdoSnippet('pdoRelated', [
                'id' => $tree['source']->get('id'),
                'tvs' => 'tags',
                'return' => 'data',
            ]);
            $this->assertContains('RelCandB146', array_column($rows, 'pagetitle'));
        } finally {
            $this->removeTree($tree);
        }
    }

    public function testByParentCountsAsMatch(): void
    {
        $tree = $this->createTree();
        try {
            $rows = $this->runPdoSnippet('pdoRelated', [
                'id' => $tree['source']->get('id'),
                'tvs' => 'tags',
                'byParent' => 1,
                'return' => 'data',
            ]);
            $byTitle = [];
            foreach ($rows as $row) {
                $byTitle[$row['pagetitle']] = $row;
            }
            // Same-parent candidates gain one parent match: D shares
            // no tag but the parent, so it is included with matches=1.
            $this->assertArrayHasKey('RelCandD146', $byTitle);
            $this->assertSame(1, (int)$byTitle['RelCandD146']['matches']);
        } finally {
            $this->removeTree($tree);
        }
    }

    public function testReturnModesAndSliceAfterSort(): void
    {
        $tree = $this->createTree();
        try {
            $data = $this->runPdoSnippet('pdoRelated', [
                'id' => $tree['source']->get('id'),
                'tvs' => 'tags,price',
                'return' => 'data',
                'toPlaceholder' => 'relData146',
            ]);
            $this->assertIsArray($data);
            $this->assertSame($data, self::$modx->getPlaceholder('relData146'));

            $json = (string)$this->runPdoSnippet('pdoRelated', [
                'id' => $tree['source']->get('id'),
                'tvs' => 'tags,price',
                'return' => 'json',
                'toPlaceholder' => 'relJson146',
            ]);
            $decoded = json_decode($json, true);
            $this->assertIsArray($decoded);
            $this->assertSame(array_column($data, 'pagetitle'), array_column($decoded, 'pagetitle'));
            $this->assertSame($json, self::$modx->getPlaceholder('relJson146'));

            $sliced = $this->runPdoSnippet('pdoRelated', [
                'id' => $tree['source']->get('id'),
                'tvs' => 'tags,price',
                'return' => 'data',
                'limit' => 1,
                'offset' => 1,
            ]);
            $this->assertSame(['RelCandC146'], array_column($sliced, 'pagetitle'));
            $this->assertSame(2, (int)$sliced[0]['idx']);
        } finally {
            $this->removeTree($tree);
        }
    }

    public function testMissingSourceAndEmptyTvsGiveEmptyResult(): void
    {
        $tree = $this->createTree();
        try {
            $rows = $this->runPdoSnippet('pdoRelated', [
                'id' => 999999999,
                'tvs' => 'tags',
                'return' => 'data',
            ]);
            $this->assertSame([], $rows);

            $rows = $this->runPdoSnippet('pdoRelated', [
                'id' => $tree['source']->get('id'),
                'return' => 'data',
            ]);
            $this->assertSame([], $rows);
        } finally {
            $this->removeTree($tree);
        }
    }

    public function testTplRendering(): void
    {
        $tree = $this->createTree();
        try {
            $out = (string)$this->runPdoSnippet('pdoRelated', [
                'id' => $tree['source']->get('id'),
                'tvs' => 'tags',
                'limit' => 1,
                'tpl' => '@INLINE [[+idx]]:[[+pagetitle]]=[[+matches]];',
            ]);
            $this->assertSame('1:RelCandA146=2;', $out);
        } finally {
            $this->removeTree($tree);
        }
    }

    public function testTextModesWordsAndStem(): void
    {
        // #200: default whole-value comparison is unchanged; the
        // opt-in words/stem modes compare textual TVs token by
        // token (+1 per shared word/stem), with the EN false
        // friends (cat/catalog, testing/tester) staying apart.
        $template = (int)self::$modx->resource->get('template');
        $parent = $this->createResource('RelTextParent200', 0, $template);
        $made = [$parent];
        $make = function (string $title) use (&$made, $parent, $template): modDocument {
            $resource = $this->createResource($title, (int)$parent->get('id'), $template);
            $made[] = $resource;

            return $resource;
        };
        $byTitle = static function ($rows): array {
            $map = [];
            foreach ((array)$rows as $row) {
                $map[(string)$row['pagetitle']] = (int)$row['matches'];
            }

            return $map;
        };

        try {
            $tv = $this->ensureTv('text200', 'textfield');
            $source = $make('RelTextSource200');
            $exact = $make('RelTextExact200');
            $word = $make('RelTextWord200');
            $stem = $make('RelTextStem200');
            $this->setTvValue($tv, (int)$source->get('id'), 'красная машина');
            $this->setTvValue($tv, (int)$exact->get('id'), 'красная машина');
            $this->setTvValue($tv, (int)$word->get('id'), 'машина едет быстро');
            $this->setTvValue($tv, (int)$stem->get('id'), 'машины');

            $catSource = $make('RelCatSource200');
            $catExact = $make('RelCatExact200');
            $catalog = $make('RelCatalog200');
            $this->setTvValue($tv, (int)$catSource->get('id'), 'cat');
            $this->setTvValue($tv, (int)$catExact->get('id'), 'cat');
            $this->setTvValue($tv, (int)$catalog->get('id'), 'catalog');

            $testSource = $make('RelTestSource200');
            $testExact = $make('RelTestExact200');
            $tester = $make('RelTester200');
            $this->setTvValue($tv, (int)$testSource->get('id'), 'testing');
            $this->setTvValue($tv, (int)$testExact->get('id'), 'testing');
            $this->setTvValue($tv, (int)$tester->get('id'), 'tester');

            $fileSource = $make('RelFileSource200');
            $fileExact = $make('RelFileExact200');
            $fileCand = $make('RelFileCand200');
            $this->setTvValue($tv, (int)$fileSource->get('id'), 'filing');
            $this->setTvValue($tv, (int)$fileExact->get('id'), 'filing');
            $this->setTvValue($tv, (int)$fileCand->get('id'), 'file');

            self::$modx->cacheManager->clearCache();
            self::$modx->getContext('web')->prepare(true);

            $base = ['tvs' => 'text200', 'return' => 'data'];
            $run = function (int $id, array $extra) use ($base): array {
                $rows = $this->runPdoSnippet('pdoRelated', array_merge($base, ['id' => $id], $extra));
                $this->assertIsArray($rows);

                return $rows;
            };

            // Default: whole-value comparison, unchanged.
            $default = $byTitle($run((int)$source->get('id'), []));
            $this->assertSame(['RelTextExact200' => 1], $default);

            // words: shared whole word машина counts, stem-only form does not.
            $words = $byTitle($run((int)$source->get('id'), ['textMode' => 'words']));
            $this->assertSame(2, $words['RelTextExact200'] ?? null);
            $this->assertSame(1, $words['RelTextWord200'] ?? null);
            $this->assertArrayNotHasKey('RelTextStem200', $words);

            // stem: машины shares the stem машин with машина.
            $stems = $byTitle($run((int)$source->get('id'), ['textMode' => 'stem']));
            $this->assertSame(2, $stems['RelTextExact200'] ?? null);
            $this->assertSame(1, $stems['RelTextWord200'] ?? null);
            $this->assertSame(1, $stems['RelTextStem200'] ?? null);

            // Custom stop words via the snippet parameter are honored.
            $customStop = $byTitle($run((int)$source->get('id'), [
                'textMode' => 'words',
                'textStopWords' => 'машина',
            ]));
            $this->assertSame(1, $customStop['RelTextExact200'] ?? null);
            $this->assertArrayNotHasKey('RelTextWord200', $customStop);

            // EN false friends stay apart in stem mode.
            $cat = $byTitle($run((int)$catSource->get('id'), ['textMode' => 'stem']));
            $this->assertSame(['RelCatExact200' => 1], $cat);
            $testing = $byTitle($run((int)$testSource->get('id'), ['textMode' => 'stem']));
            $this->assertSame(['RelTestExact200' => 1], $testing);

            // Pool recall: stem file is not a substring of filing,
            // so surface forms must pool the identical candidate.
            $filing = $byTitle($run((int)$fileSource->get('id'), ['textMode' => 'stem']));
            $this->assertSame(1, $filing['RelFileExact200'] ?? null);
            $this->assertSame(1, $filing['RelFileCand200'] ?? null);
        } finally {
            foreach (array_reverse($made) as $resource) {
                $resource->remove();
            }
            self::$modx->cacheManager->clearCache();
        }
    }

    /** @return array<string, modDocument> */
    private function createTree(): array
    {
        $template = (int)self::$modx->resource->get('template');
        $parent = $this->createResource('RelParent146', 0, $template);
        $source = $this->createResource('RelSource146', (int)$parent->get('id'), $template, [
            'publishedon' => '2024-01-01 00:00:00',
        ]);
        $a = $this->createResource('RelCandA146', (int)$parent->get('id'), $template, [
            'publishedon' => '2025-01-01 00:00:00',
        ]);
        $b = $this->createResource('RelCandB146', (int)$parent->get('id'), $template, [
            'publishedon' => '2023-01-01 00:00:00',
        ]);
        $c = $this->createResource('RelCandC146', (int)$parent->get('id'), $template, [
            'publishedon' => '2024-06-01 00:00:00',
        ]);
        $d = $this->createResource('RelCandD146', (int)$parent->get('id'), $template, [
            'publishedon' => '2022-01-01 00:00:00',
        ]);

        $tagsTv = $this->ensureTv('tags', 'textfield');
        $priceTv = $this->ensureTv('price', 'number');
        $this->setTvValue($tagsTv, (int)$source->get('id'), 'alpha@@beta@@gamma');
        $this->setTvValue($priceTv, (int)$source->get('id'), '100');
        $this->setTvValue($tagsTv, (int)$a->get('id'), 'alpha@@beta');
        $this->setTvValue($priceTv, (int)$a->get('id'), '999');
        $this->setTvValue($tagsTv, (int)$b->get('id'), ' ALPHA ');
        $this->setTvValue($tagsTv, (int)$c->get('id'), 'beta@@delta');
        $this->setTvValue($priceTv, (int)$c->get('id'), '100.0');
        $this->setTvValue($tagsTv, (int)$d->get('id'), 'delta');

        self::$modx->cacheManager->clearCache();
        self::$modx->getContext('web')->prepare(true);

        return ['parent' => $parent, 'source' => $source, 'a' => $a, 'b' => $b, 'c' => $c, 'd' => $d];
    }

    /** @param array<string, modDocument> $tree */
    private function removeTree(array $tree): void
    {
        foreach (['d', 'c', 'b', 'a', 'source', 'parent'] as $key) {
            $tree[$key]->remove();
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
            'content' => 'related resource ' . $pagetitle,
        ], $extra), '', true, true);
        $resource->save();

        return $resource;
    }

    private function ensureTv(string $name, string $type): modTemplateVar
    {
        $tv = self::$modx->getObject(modTemplateVar::class, ['name' => $name]);
        if (!$tv) {
            $tv = self::$modx->newObject(modTemplateVar::class);
            $tv->set('name', $name);
            $tv->set('caption', $name);
            $tv->set('type', $type);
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
