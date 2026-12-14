<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Integration;

use MODX\Revolution\modDocument;

class SnippetPdoCrumbsTest extends ModxTestCase
{
    public function testShowHomeWithStringParentsDoesNotFatal(): void
    {
        $out = $this->runPdoSnippet('pdoCrumbs', [
            'showHome' => 1,
            'parents' => '0',
            'tpl' => '@INLINE [[+pagetitle]]',
            'tplCurrent' => '@INLINE [[+pagetitle]]',
            'tplHome' => '@INLINE [[+pagetitle]]',
            'outputSeparator' => ' / ',
        ]);

        $this->assertIsString($out);
    }

    public function testTplMaxFiresOnlyBeyondLimit(): void
    {
        // #60: tplMax is added when the rendered chain is longer than
        // &limit — not at &limit - 1 (the old idx-based threshold), and
        // a hidden current row does not count towards the threshold.
        $template = (int)self::$modx->resource->get('template');
        $created = [];

        try {
            $parentId = 0;
            $nodes = [];
            foreach (['__test_pcrumbs60_parent', 'N1_60', 'N2_60', 'N3_60', 'N4_60', 'N5_60'] as $title) {
                $node = $this->createResource($title, $parentId, $template);
                $created[] = $node;
                $nodes[$title] = $node;
                $parentId = (int)$node->get('id');
            }
            self::$modx->cacheManager->clearCache();
            // getParentIds() reads the in-memory resourceMap snapshot;
            // rebuild it so the new chain nodes are visible.
            self::$modx->getContext('web')->prepare(true);

            $base = [
                'limit' => 4,
                'showHome' => 0,
                'tpl' => '@INLINE [[+pagetitle]];',
                'tplCurrent' => '@INLINE [[+pagetitle]];',
                'outputSeparator' => '/',
                'tplMax' => '@INLINE MAX;',
            ];

            // Displayed 3 == limit - 1 (Top60, N1_60, current N2_60): no marker.
            $out = (string)$this->runPdoSnippet('pdoCrumbs', $base + [
                'to' => (int)$nodes['N2_60']->get('id'),
                'showCurrent' => 1,
            ]);
            $this->assertStringNotContainsString('MAX;', $out);

            // Displayed 4 == limit (current N3_60): still no marker.
            $out = (string)$this->runPdoSnippet('pdoCrumbs', $base + [
                'to' => (int)$nodes['N3_60']->get('id'),
                'showCurrent' => 1,
            ]);
            $this->assertStringNotContainsString('MAX;', $out);

            // Displayed 5 > limit (current N5_60, depth-capped chain): marker present.
            $out = (string)$this->runPdoSnippet('pdoCrumbs', $base + [
                'to' => (int)$nodes['N5_60']->get('id'),
                'showCurrent' => 1,
            ]);
            $this->assertStringContainsString('MAX;', $out);

            // Hidden current row does not count: displayed 4 == limit.
            $out = (string)$this->runPdoSnippet('pdoCrumbs', $base + [
                'to' => (int)$nodes['N4_60']->get('id'),
                'showCurrent' => 0,
            ]);
            $this->assertStringNotContainsString('MAX;', $out);

            // Hidden current row with an explicit longer chain:
            // displayed 5 > limit -> marker present.
            $out = (string)$this->runPdoSnippet('pdoCrumbs', $base + [
                'to' => (int)$nodes['N5_60']->get('id'),
                'parents' => implode(',', array_map(
                    static fn (modDocument $r): string => (string)$r->get('id'),
                    [$nodes['N4_60'], $nodes['N3_60'], $nodes['N2_60'], $nodes['N1_60'], $nodes['__test_pcrumbs60_parent']]
                )),
                'showCurrent' => 0,
            ]);
            $this->assertStringContainsString('MAX;', $out);
        } finally {
            foreach (array_reverse($created) as $resource) {
                $resource->remove();
            }
            self::$modx->cacheManager->clearCache();
            self::$modx->getContext('web')->prepare(true);
        }
    }

    public function testIncludeContentGatesContent(): void
    {
        // #80: crumb rows selected every field unconditionally and content
        // ignored &includeContent; it is now gated like in Fetch.
        $template = (int)self::$modx->resource->get('template');
        $parent = $this->createResource('__test_pcrumbs80_parent', 0, $template);
        $child = $this->createResource('Crumbs80Child', (int)$parent->get('id'), $template);
        self::$modx->cacheManager->clearCache();
        self::$modx->getContext('web')->prepare(true);

        try {
            $base = [
                'to' => (int)$child->get('id'),
                'showCurrent' => 1,
                'tpl' => '@INLINE [[+pagetitle]]|[[+content]];',
                'tplCurrent' => '@INLINE [[+pagetitle]]|[[+content]];',
                'outputSeparator' => '/',
            ];

            $out = (string)$this->runPdoSnippet('pdoCrumbs', $base + ['includeContent' => 0]);
            $this->assertStringContainsString('Crumbs80Child|[[+content]]', $out);
            $this->assertStringNotContainsString('test resource Crumbs80Child', $out);

            $out = (string)$this->runPdoSnippet('pdoCrumbs', $base + ['includeContent' => 1]);
            $this->assertStringContainsString('Crumbs80Child|test resource Crumbs80Child', $out);

            // The select gate also keeps content when includeContent is on
            // and useWeblinkUrl is off.
            $out = (string)$this->runPdoSnippet('pdoCrumbs', $base + ['includeContent' => 1, 'useWeblinkUrl' => 0]);
            $this->assertStringContainsString('Crumbs80Child|test resource Crumbs80Child', $out);

            // Both off: the select drops content and the row helper is a no-op.
            $out = (string)$this->runPdoSnippet('pdoCrumbs', $base + ['includeContent' => 0, 'useWeblinkUrl' => 0]);
            $this->assertStringContainsString('Crumbs80Child|[[+content]]', $out);

            // Default call keeps the historical output (property true).
            $out = (string)$this->runPdoSnippet('pdoCrumbs', $base);
            $this->assertStringContainsString('Crumbs80Child|test resource Crumbs80Child', $out);
        } finally {
            $child->remove();
            $parent->remove();
            self::$modx->cacheManager->clearCache();
            self::$modx->getContext('web')->prepare(true);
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
