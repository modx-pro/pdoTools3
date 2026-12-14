<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Integration;

use MODX\Revolution\modDocument;

class SnippetPdoMenuTest extends ModxTestCase
{
    public function testCachedMenuInWebContext(): void
    {
        $props = [
            'parents' => 0,
            'limit' => 5,
            'cache' => 1,
            'showHidden' => 1,
        ];
        $first = $this->runPdoSnippet('pdoMenu', $props);
        $second = $this->runPdoSnippet('pdoMenu', $props);

        $this->assertIsString($first);
        $this->assertSame($first, $second);
    }

    public function testReturnModesApplyToTree(): void
    {
        // #126: &return=json|ids|sql|serialize used to render HTML
        // chunks like the default; they now encode the built tree.
        $template = (int)self::$modx->resource->get('template');
        $parent = $this->createResource('__test_pmenu126_parent', 0, $template);
        $child1 = $this->createResource('Port126Child1', (int)$parent->get('id'), $template);
        $grandchild = $this->createResource('Port126Grandchild', (int)$child1->get('id'), $template);
        $child2 = $this->createResource('Port126Child2', (int)$parent->get('id'), $template);
        self::$modx->cacheManager->clearCache();
        // The menu resolves descendants through the context resource
        // map built at initialize() time; rebuild it so the new
        // grandchild is visible (same as in the #72 test).
        self::$modx->getContext('web')->prepare(true);

        $base = [
            'parents' => $parent->get('id'),
        ];

        try {
            $data = $this->runPdoSnippet('pdoMenu', $base + ['return' => 'data']);
            $this->assertIsArray($data);

            $json = (string)$this->runPdoSnippet('pdoMenu', $base + ['return' => 'json']);
            $decoded = json_decode($json, true);
            $this->assertIsArray($decoded);
            $this->assertSame(
                $this->collectTitles($data),
                $this->collectTitles($decoded)
            );
            $this->assertStringNotContainsString('<ul', $json);
            // The JSON form is the tree, not a flat row list: the
            // grandchild must be nested under its parent's entry
            // (top level is reindexed by the snippet merge, nested
            // children stay keyed by resource id).
            $this->assertSame((int)$child1->get('id'), (int)$decoded[0]['id']);
            $this->assertArrayHasKey('children', $decoded[0]);
            $this->assertArrayHasKey((int)$grandchild->get('id'), $decoded[0]['children']);

            $serialized = (string)$this->runPdoSnippet('pdoMenu', $base + ['return' => 'serialize']);
            $this->assertSame($data, unserialize($serialized));

            // #80: raw data/json/serialize returns honor &includeContent.
            $dataHidden = $this->runPdoSnippet('pdoMenu', $base + ['return' => 'data', 'includeContent' => 0]);
            $this->assertIsArray($dataHidden);
            $this->assertArrayNotHasKey('content', $dataHidden[0]);
            $this->assertArrayNotHasKey('content', $dataHidden[0]['children'][(int)$grandchild->get('id')]);
            $jsonHidden = (string)$this->runPdoSnippet('pdoMenu', $base + ['return' => 'json', 'includeContent' => 0]);
            $this->assertStringNotContainsString('"content"', $jsonHidden);
            $jsonShown = (string)$this->runPdoSnippet('pdoMenu', $base + ['return' => 'json', 'includeContent' => 1]);
            $this->assertStringContainsString('"content"', $jsonShown);

            $ids = (string)$this->runPdoSnippet('pdoMenu', $base + ['return' => 'ids']);
            $expectedIds = implode(',', array_map(
                static fn (modDocument $r): string => (string)$r->get('id'),
                [$child1, $grandchild, $child2]
            ));
            $this->assertSame($expectedIds, $ids);

            $sql = (string)$this->runPdoSnippet('pdoMenu', $base + ['return' => 'sql']);
            $this->assertStringContainsStringIgnoringCase('select', $sql);
            $this->assertStringNotContainsString('<ul', $sql);

            // Case-insensitive mode names, like in Fetch.
            $jsonUpper = (string)$this->runPdoSnippet('pdoMenu', $base + ['return' => 'JSON']);
            $this->assertSame($json, $jsonUpper);

            // String modes honor toPlaceholder like other output.
            $this->runPdoSnippet('pdoMenu', $base + [
                'return' => 'json',
                'toPlaceholder' => 'menu126Json',
            ]);
            $this->assertSame($json, (string)self::$modx->getPlaceholder('menu126Json'));
            self::$modx->setPlaceholder('menu126Json', '');

            // sql is stable across miss/hit (no tree-cache involvement).
            $cachedProps = $base + ['return' => 'sql', 'cache' => 1];
            $sqlFirst = (string)$this->runPdoSnippet('pdoMenu', $cachedProps);
            $sqlSecond = (string)$this->runPdoSnippet('pdoMenu', $cachedProps);
            $this->assertSame($sqlFirst, $sqlSecond);
            $this->assertSame($sql, $sqlSecond);
        } finally {
            foreach ([$grandchild, $child2, $child1, $parent] as $resource) {
                $resource->remove();
            }
            self::$modx->cacheManager->clearCache();
        }
    }

    public function testReturnModesOnEmptyMenu(): void
    {
        $template = (int)self::$modx->resource->get('template');
        $parent = $this->createResource('__test_pmenu126_empty', 0, $template);
        self::$modx->cacheManager->clearCache();

        try {
            $this->assertSame('[]', (string)$this->runPdoSnippet('pdoMenu', [
                'parents' => $parent->get('id'),
                'return' => 'json',
            ]));
            $this->assertSame('a:0:{}', (string)$this->runPdoSnippet('pdoMenu', [
                'parents' => $parent->get('id'),
                'return' => 'serialize',
            ]));
            $this->assertSame('', (string)$this->runPdoSnippet('pdoMenu', [
                'parents' => $parent->get('id'),
                'return' => 'ids',
            ]));
            $sql = (string)$this->runPdoSnippet('pdoMenu', [
                'parents' => $parent->get('id'),
                'return' => 'sql',
            ]);
            $this->assertStringContainsStringIgnoringCase('select', $sql);
        } finally {
            $parent->remove();
            self::$modx->cacheManager->clearCache();
        }
    }

    public function testCountChildrenCountsBeyondDepthTen(): void
    {
        // #57: &countChildren used the MODX getChildIds() default depth
        // of 10, undercounting deeper trees. A chain deeper than the
        // conventional 100-level menu depth must still report the full
        // descendant count (root: 102 chain nodes + leaf = 103).
        $template = (int)self::$modx->resource->get('template');
        $created = [];
        $parentId = 0;
        try {
            $root = $this->createResource('__test_pmenu57_parent', 0, $template);
            $created[] = $root;
            $parentId = (int)$root->get('id');
            for ($i = 1; $i <= 102; $i++) {
                $node = $this->createResource(sprintf('Port57Chain%02d', $i), $parentId, $template);
                $created[] = $node;
                $parentId = (int)$node->get('id');
            }
            $created[] = $this->createResource('Port57Leaf', $parentId, $template);
            self::$modx->cacheManager->clearCache();
            self::$modx->getContext('web')->prepare(true);

            $out = (string)$this->runPdoSnippet('pdoMenu', [
                'parents' => 0,
                'countChildren' => 1,
                'tpl' => '@INLINE [[+pagetitle]]=[[+children]];[[+wrapper]]',
            ]);

            $this->assertStringContainsString('__test_pmenu57_parent=103', $out);
            $this->assertStringContainsString('Port57Chain01=102', $out);
            $this->assertStringContainsString('Port57Leaf=0', $out);
        } finally {
            foreach (array_reverse($created) as $resource) {
                $resource->remove();
            }
            self::$modx->cacheManager->clearCache();
            self::$modx->getContext('web')->prepare(true);
        }
    }

    public function testWrapperClassesOmitEmptyAttribute(): void
    {
        // #58: [[+classes]] at wrappers must follow the row rule — an
        // empty class list yields no attribute at all, not class="".
        // The middle sibling row has no classes at all and pins the
        // row side of the same helper.
        $template = (int)self::$modx->resource->get('template');
        $created = [];

        try {
            $parent = $this->createResource('__test_pmenu58_parent', 0, $template);
            $created[] = $parent;
            $child = $this->createResource('Port58Child', (int)$parent->get('id'), $template);
            $created[] = $child;
            $created[] = $this->createResource('Port58Grandchild', (int)$child->get('id'), $template);
            $created[] = $this->createResource('Port58Middle', (int)$parent->get('id'), $template);
            $created[] = $this->createResource('Port58Child2', (int)$parent->get('id'), $template);
            self::$modx->cacheManager->clearCache();
            self::$modx->getContext('web')->prepare(true);

            $tpl = '@INLINE [[+pagetitle]];[[+wrapper]]<span[[+classes]]></span>';
            $out = (string)$this->runPdoSnippet('pdoMenu', [
                'parents' => (int)$parent->get('id'),
                'tpl' => $tpl,
            ]);
            $this->assertStringNotContainsString('class=""', $out);
            $this->assertStringContainsString('<ul>', $out);
            $this->assertStringContainsString('<span class="first">', $out);
            $this->assertStringContainsString('<span>', $out);

            $out = (string)$this->runPdoSnippet('pdoMenu', [
                'parents' => (int)$parent->get('id'),
                'tpl' => $tpl,
                'outerClass' => 'outer58',
                'innerClass' => 'inner58',
            ]);
            $this->assertStringContainsString('<ul class="outer58">', $out);
            $this->assertStringContainsString('<ul class="inner58">', $out);
        } finally {
            foreach (array_reverse($created) as $resource) {
                $resource->remove();
            }
            self::$modx->cacheManager->clearCache();
            self::$modx->getContext('web')->prepare(true);
        }
    }

    /**
     * @param array<mixed> $nodes
     * @return array<int, string>
     */
    private function collectTitles(array $nodes): array
    {
        $titles = [];
        foreach ($nodes as $node) {
            if (is_array($node)) {
                if (!empty($node['pagetitle'])) {
                    $titles[] = (string)$node['pagetitle'];
                }
                if (!empty($node['children']) && is_array($node['children'])) {
                    $titles = array_merge($titles, $this->collectTitles($node['children']));
                }
            }
        }

        return $titles;
    }

    public function testIncludeContentGatesContent(): void
    {
        // #80: content reaches the menu row only with &includeContent=1,
        // even though &useWeblinkUrl defaults to true and keeps the
        // column selected for weblink targets.
        $template = (int)self::$modx->resource->get('template');
        $parent = $this->createResource('__test_pmenu80_parent', 0, $template);
        $child = $this->createResource('Menu80Child', (int)$parent->get('id'), $template);
        self::$modx->cacheManager->clearCache();

        try {
            $base = [
                'parents' => $parent->get('id'),
                'depth' => 0,
                'tpl' => '@INLINE [[+pagetitle]]|[[+content]];',
            ];

            $out = (string)$this->runPdoSnippet('pdoMenu', $base + ['includeContent' => 0]);
            $this->assertStringContainsString('Menu80Child|[[+content]]', $out);
            $this->assertStringNotContainsString('test resource Menu80Child', $out);

            $out = (string)$this->runPdoSnippet('pdoMenu', $base + ['includeContent' => 1]);
            $this->assertStringContainsString('Menu80Child|test resource Menu80Child', $out);
        } finally {
            $child->remove();
            $parent->remove();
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
