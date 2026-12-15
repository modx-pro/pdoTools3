<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Integration;

use MODX\Revolution\modDocument;

class SnippetPdoResourcesTest extends ModxTestCase
{
    public function testListsSiteStart(): void
    {
        $out = $this->runPdoSnippet('pdoResources', [
            'parents' => 0,
            'limit' => 5,
            'return' => 'ids',
            'showHidden' => 1,
            'showUnpublished' => 1,
        ]);

        $this->assertIsString($out);
        $this->assertNotSame('', trim((string)$out));
    }

    public function testFirstSetsStartingIdxAndTemplateThresholds(): void
    {
        // #112: &first defines the starting [[+idx]] when &idx is not
        // given, and tplFirst/tplLast match the first/last rendered
        // row also when &offset is set.
        $template = (int)self::$modx->resource->get('template');
        $parent = $this->createResource('__test_pres112_parent', 0, $template);
        $children = [];
        foreach (['A', 'B', 'C'] as $suffix) {
            $children[] = $this->createResource(
                'Port112Child' . $suffix,
                (int)$parent->get('id'),
                $template
            );
        }
        self::$modx->cacheManager->clearCache();

        $base = [
            'parents' => $parent->get('id'),
            'depth' => 0,
            'sortby' => 'pagetitle',
            'sortdir' => 'ASC',
            'limit' => 10,
            'tpl' => '@INLINE [[+idx]]:[[+pagetitle]];',
        ];

        try {
            $out = (string)$this->runPdoSnippet('pdoResources', $base + ['first' => 5]);
            $this->assertStringContainsString('5:Port112ChildA;', $out);
            $this->assertStringContainsString('7:Port112ChildC;', $out);
            $this->assertStringNotContainsString('1:Port112ChildA;', $out);

            $out = (string)$this->runPdoSnippet('pdoResources', $base + [
                'first' => 5,
                'tplFirst' => '@INLINE FIRST[[+idx]]:[[+pagetitle]];',
            ]);
            $this->assertStringContainsString('FIRST5:Port112ChildA;', $out);

            $out = (string)$this->runPdoSnippet('pdoResources', array_merge($base, [
                'offset' => 1,
                'limit' => 2,
                'tplFirst' => '@INLINE FIRST[[+idx]]:[[+pagetitle]];',
                'tplLast' => '@INLINE LAST[[+idx]]:[[+pagetitle]];',
            ]));
            $this->assertStringContainsString('FIRST2:Port112ChildB;', $out);
            $this->assertStringContainsString('LAST3:Port112ChildC;', $out);

            $out = (string)$this->runPdoSnippet('pdoResources', $base + ['first' => 0]);
            $this->assertStringContainsString('0:Port112ChildA;', $out);
        } finally {
            foreach (array_reverse($children) as $child) {
                $child->remove();
            }
            $parent->remove();
            self::$modx->cacheManager->clearCache();
        }
    }

    public function testDataReturnHidesContentUnlessIncluded(): void
    {
        // #80: raw data rows honor &includeContent too (content may be
        // selected for a weblink target, but it is not exposed).
        $template = (int)self::$modx->resource->get('template');
        $parent = $this->createResource('__test_pres80_parent', 0, $template);
        $child = $this->createResource('Res80Child', (int)$parent->get('id'), $template);
        self::$modx->cacheManager->clearCache();

        try {
            $base = [
                'parents' => $parent->get('id'),
                'depth' => 0,
                'return' => 'data',
                'useWeblinkUrl' => 1,
            ];

            $rows = $this->runPdoSnippet('pdoResources', $base + ['includeContent' => 0]);
            $this->assertIsArray($rows);
            $this->assertArrayNotHasKey('content', $rows[0]);

            $rows = $this->runPdoSnippet('pdoResources', $base + ['includeContent' => 1]);
            $this->assertIsArray($rows);
            $this->assertSame('test resource Res80Child', $rows[0]['content']);

            // Terminal encodings are gated too (Fetch json/serialize).
            // Note: array_merge, not +, so 'return' actually overrides.
            $json = (string)$this->runPdoSnippet('pdoResources', array_merge($base, ['return' => 'json', 'includeContent' => 0]));
            $this->assertStringNotContainsString('"content"', $json);
            $json = (string)$this->runPdoSnippet('pdoResources', array_merge($base, ['return' => 'json', 'includeContent' => 1]));
            $this->assertStringContainsString('"content"', $json);

            $serialized = (string)$this->runPdoSnippet('pdoResources', array_merge($base, ['return' => 'serialize', 'includeContent' => 0]));
            $decoded = unserialize($serialized);
            $this->assertIsArray($decoded);
            $this->assertArrayNotHasKey('content', $decoded[0]);
        } finally {
            $child->remove();
            $parent->remove();
            self::$modx->cacheManager->clearCache();
        }
    }

    public function testExplicitSelectExposesContentWithoutIncludeContent(): void
    {
        // #204: listing content in &select is an explicit request
        // for the field, even with &includeContent off (the #1
        // workaround restored after #80).
        $template = (int)self::$modx->resource->get('template');
        $parent = $this->createResource('__test_pres204_parent', 0, $template);
        $child = $this->createResource('Res204Child', (int)$parent->get('id'), $template);
        self::$modx->cacheManager->clearCache();

        try {
            $base = [
                'parents' => $parent->get('id'),
                'depth' => 0,
                'select' => 'id,pagetitle,content',
                'includeContent' => 0,
            ];

            $out = (string)$this->runPdoSnippet('pdoResources', array_merge($base, [
                'tpl' => '@INLINE [[+pagetitle]]::[[+content]];',
            ]));
            $this->assertStringContainsString('Res204Child::test resource Res204Child;', $out);

            $rows = $this->runPdoSnippet('pdoResources', array_merge($base, ['return' => 'data']));
            $this->assertIsArray($rows);
            $this->assertSame('test resource Res204Child', $rows[0]['content']);

            $json = (string)$this->runPdoSnippet('pdoResources', array_merge($base, ['return' => 'json']));
            $this->assertStringContainsString('"content"', $json);
            $this->assertStringContainsString('test resource Res204Child', $json);

            // Guard: &includeContent=1 alone does not force a
            // column the select did not ask for.
            $out = (string)$this->runPdoSnippet('pdoResources', array_merge($base, [
                'select' => 'id,pagetitle',
                'includeContent' => 1,
                'tpl' => '@INLINE [[+pagetitle]]::[[+content]];',
            ]));
            // L1 runSnippet leaves an unknown [[+content]] placeholder
            // literal (it renders empty only on HTTP pages): the
            // guard is that the resource text is not exposed.
            $this->assertStringContainsString('Res204Child::[[+content]];', $out);
            $this->assertStringNotContainsString('test resource Res204Child', $out);
        } finally {
            $child->remove();
            $parent->remove();
            self::$modx->cacheManager->clearCache();
        }
    }

    public function testToPlaceholderHonoredInDataMode(): void
    {
        // #160: &return=data must set &toPlaceholder (and separate
        // placeholders) before returning the array for programmatic
        // callers, like pdoUsers (#65) already does.
        $template = (int)self::$modx->resource->get('template');
        $parent = $this->createResource('__test_pres160_parent', 0, $template);
        $childA = $this->createResource('Res160Alpha', (int)$parent->get('id'), $template);
        $childB = $this->createResource('Res160Beta', (int)$parent->get('id'), $template);
        self::$modx->cacheManager->clearCache();

        $previous = self::$modx->getPlaceholder('resData160');
        $previousSeparate = self::$modx->getPlaceholder('sep1600pagetitle');
        try {
            $base = [
                'parents' => $parent->get('id'),
                'depth' => 0,
                'return' => 'data',
                'sortby' => 'pagetitle',
                'sortdir' => 'ASC',
            ];

            $out = $this->runPdoSnippet('pdoResources', $base + ['toPlaceholder' => 'resData160']);
            $this->assertIsArray($out);
            $stored = self::$modx->getPlaceholder('resData160');
            $this->assertIsArray($stored);
            $this->assertSame($out, $stored);
            $this->assertSame(['Res160Alpha', 'Res160Beta'], array_column($stored, 'pagetitle'));

            // The placeholder receives the post-#80 rows: with
            // includeContent off, content is absent there too.
            $out = $this->runPdoSnippet('pdoResources', $base + [
                'includeContent' => 0,
                'toPlaceholder' => 'resData160',
            ]);
            $this->assertIsArray($out);
            $stored = self::$modx->getPlaceholder('resData160');
            $this->assertIsArray($stored);
            $this->assertArrayNotHasKey('content', $stored[0]);

            // Both placeholder parameters in a single data call: the
            // separate placeholders are flattened by setPlaceholders
            // into <prefix><index><field> keys (sep1600pagetitle).
            $out = $this->runPdoSnippet('pdoResources', $base + [
                'toPlaceholder' => 'resData160',
                'toSeparatePlaceholders' => 'sep160',
            ]);
            $this->assertIsArray($out);
            $this->assertSame('Res160Alpha', self::$modx->getPlaceholder('sep1600pagetitle'));
            $stored = self::$modx->getPlaceholder('resData160');
            $this->assertIsArray($stored);
            $this->assertSame(['Res160Alpha', 'Res160Beta'], array_column($stored, 'pagetitle'));

            // Empty result in data mode still sets the placeholder.
            $out = $this->runPdoSnippet('pdoResources', array_merge($base, [
                'parents' => 999999999,
                'toPlaceholder' => 'resData160',
            ]));
            $this->assertSame([], $out);
            $this->assertSame([], self::$modx->getPlaceholder('resData160'));

            // Direct return still works without toPlaceholder.
            $out = $this->runPdoSnippet('pdoResources', $base);
            $this->assertIsArray($out);
        } finally {
            $childA->remove();
            $childB->remove();
            $parent->remove();
            self::$modx->setPlaceholder('resData160', $previous);
            self::$modx->setPlaceholder('sep1600pagetitle', $previousSeparate);
            self::$modx->cacheManager->clearCache();
        }
    }

    private function createResource(string $pagetitle, int $parent, int $template): modDocument
    {
        $resource = self::$modx->newObject(modDocument::class);
        $resource->fromArray([
            'pagetitle' => $pagetitle,
            'alias' => $pagetitle,
            'parent' => $parent,
            'template' => $template,
            'published' => 1,
            'deleted' => 0,
            'hidemenu' => 0,
            'content' => 'test resource ' . $pagetitle,
        ], '', true, true);
        $resource->save();

        return $resource;
    }
}
