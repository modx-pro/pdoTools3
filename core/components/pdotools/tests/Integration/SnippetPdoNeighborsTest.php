<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Integration;

use MODX\Revolution\modDocument;
use MODX\Revolution\modResource;
use ModxPro\PdoTools\Fetch;

class SnippetPdoNeighborsTest extends ModxTestCase
{
    public function testRunsForCurrentResource(): void
    {
        $out = $this->runPdoSnippet('pdoNeighbors', [
            'id' => self::$modx->resource->id,
            'tplWrapper' => '@INLINE [[+prev]][[+next]]',
        ]);

        $this->assertTrue(is_string($out) || $out === null);
    }

    public function testParentsArrayMatchesStringForm(): void
    {
        // #70: parents as an array used to fall through to Fetch and die
        // with a TypeError in explode(). Both forms must behave the same,
        // including the snippet string branch (forced current parent) —
        // hence real resources instead of the site_start-only smoke test.
        [$parent, $children] = $this->createNeighborsTree();

        try {
            $common = [
                'id' => (int)$children[1]->get('id'),
                'limit' => 1,
                'tplWrapper' => '@INLINE [[+prev]][[+up]][[+next]]',
            ];

            $fromString = $this->runPdoSnippet('pdoNeighbors', $common + ['parents' => (string)$parent->get('id')]);
            $fromArray = $this->runPdoSnippet('pdoNeighbors', $common + ['parents' => [(int)$parent->get('id')]]);

            $this->assertSame($fromString, $fromArray);
            $this->assertStringContainsString('__test_neighbor_1', (string)$fromArray);
            $this->assertStringContainsString('__test_neighbors_parent', (string)$fromArray);
            $this->assertStringContainsString('__test_neighbor_3', (string)$fromArray);

            // Empty array must not crash and must behave like unset parents.
            $fromEmptyArray = $this->runPdoSnippet('pdoNeighbors', $common + ['parents' => []]);
            $fromUnset = $this->runPdoSnippet('pdoNeighbors', $common);
            $this->assertSame($fromUnset, $fromEmptyArray);
        } finally {
            $this->removeTestResources(array_merge([$parent], $children));
        }
    }

    public function testParentsZeroArrayMatchesStringFormAndFetchAcceptsArray(): void
    {
        // [0] must behave exactly like '0' in the snippet (both skip the
        // parents filter via empty()) — regression coverage for the
        // normalization sync of $params/$scriptProperties. The direct
        // Fetch call pins the Fetch-side array handling used by other
        // snippets' programmatic calls.
        [$parent, $children] = $this->createNeighborsTree();

        try {
            $common = [
                'id' => (int)$children[1]->get('id'),
                'limit' => 1,
                'tplWrapper' => '@INLINE [[+prev]][[+up]][[+next]]',
            ];

            $fromString = $this->runPdoSnippet('pdoNeighbors', $common + ['parents' => '0']);
            $fromArray = $this->runPdoSnippet('pdoNeighbors', $common + ['parents' => [0]]);

            $this->assertSame($fromString, $fromArray);
            $this->assertStringContainsString('__test_neighbor_1', (string)$fromArray);

            /** @var Fetch $fetch */
            $fetch = self::$modx->services->get(Fetch::class);
            $rows = $fetch->getCollection(modResource::class, ['published' => 1], [
                'parents' => [(int)$parent->get('id')],
                'select' => 'id',
                'limit' => 0,
            ]);

            $this->assertIsArray($rows);
            $rowIds = array_map(static fn($row) => (int)($row['id'] ?? 0), $rows);
            $this->assertContains((int)$children[0]->get('id'), $rowIds);
            $this->assertContains((int)$children[2]->get('id'), $rowIds);
            $this->assertNotContains(1, $rowIds);
        } finally {
            $this->removeTestResources(array_merge([$parent], $children));
        }
    }

    public function testReturnModesDoNotBreakNeighbors(): void
    {
        // #69: an explicit &return used to leak into the internal Fetch
        // query — data turned placeholders into "Array", other modes
        // emptied the output. Internal queries always run in data mode;
        // the user-facing return only shapes the final output.
        [$parent, $children] = $this->createNeighborsTree();

        try {
            $common = [
                'id' => (int)$children[1]->get('id'),
                'limit' => 1,
                'tplWrapper' => '@INLINE [[+prev]][[+up]][[+next]]',
            ];

            $data = $this->runPdoSnippet('pdoNeighbors', $common + ['return' => 'data']);
            $this->assertIsArray($data);
            $this->assertSame('__test_neighbor_1', $data['prev'][0]['pagetitle'] ?? null);
            $this->assertSame('__test_neighbors_parent', $data['up'][0]['pagetitle'] ?? null);
            $this->assertSame('__test_neighbor_3', $data['next'][0]['pagetitle'] ?? null);

            $json = $this->runPdoSnippet('pdoNeighbors', $common + ['return' => 'json']);
            $this->assertIsString($json);
            $decoded = json_decode((string)$json, true);
            $this->assertIsArray($decoded);
            $this->assertSame('__test_neighbor_1', $decoded['prev'][0]['pagetitle'] ?? null);
            $this->assertSame('__test_neighbors_parent', $decoded['up'][0]['pagetitle'] ?? null);
            $this->assertSame('__test_neighbor_3', $decoded['next'][0]['pagetitle'] ?? null);

            // Case-insensitive modes, placeholder-carrying data mode, and
            // loop wrapping must all survive the internal data forcing.
            $dataUpper = $this->runPdoSnippet('pdoNeighbors', $common + ['return' => 'DATA']);
            $this->assertIsArray($dataUpper);
            $this->assertSame('__test_neighbor_1', $dataUpper['prev'][0]['pagetitle'] ?? null);

            $loopCommon = $common;
            unset($loopCommon['id']);
            $loopCommon['id'] = (int)$children[0]->get('id');
            $loopData = $this->runPdoSnippet('pdoNeighbors', $loopCommon + ['return' => 'data', 'loop' => 1]);
            $this->assertIsArray($loopData);
            $this->assertSame('__test_neighbor_3', $loopData['prev'][0]['pagetitle'] ?? null);

            $placed = $this->runPdoSnippet('pdoNeighbors', $common + [
                'return' => 'data',
                'toSeparatePlaceholders' => 'nbt',
                'toPlaceholder' => 'nbd',
            ]);
            $this->assertSame($data, $placed);
            // modX::setPlaceholders flattens nested arrays into indexed
            // placeholder names (nbtprev0pagetitle), it does not keep them.
            $this->assertSame('__test_neighbor_1', self::$modx->getPlaceholder('nbtprev0pagetitle'));
            $this->assertSame($data, self::$modx->getPlaceholder('nbd'));

            $jsonPlaced = $this->runPdoSnippet('pdoNeighbors', $common + [
                'return' => 'json',
                'toSeparatePlaceholders' => 'nbj',
            ]);
            $this->assertIsString($jsonPlaced);
            $nbjPrev = json_decode((string)self::$modx->getPlaceholder('nbjprev'), true);
            $this->assertSame('__test_neighbor_1', $nbjPrev[0]['pagetitle'] ?? null);

            // Empty result in data mode: empty buckets, no exit, no crash.
            $empty = $this->runPdoSnippet('pdoNeighbors', [
                'id' => (int)$children[1]->get('id'),
                'parents' => 999999999,
                'return' => 'data',
            ]);
            $this->assertSame(['prev' => [], 'up' => [], 'next' => []], $empty);

            $default = $this->runPdoSnippet('pdoNeighbors', $common);
            $this->assertStringContainsString('__test_neighbor_1', (string)$default);
            foreach (['sql', 'ids', 'serialize'] as $mode) {
                $this->assertSame(
                    $default,
                    $this->runPdoSnippet('pdoNeighbors', $common + ['return' => $mode]),
                    "return=$mode must fall back to chunks rendering"
                );
            }
        } finally {
            $this->removeTestResources(array_merge([$parent], $children));
        }
    }

    public function testLimitZeroMeansUnlimitedNeighbors(): void
    {
        // #67: &limit=0 used to collapse into the default 1 via
        // empty(); 0 now means unlimited on both sides (as elsewhere
        // in pdoTools), ''/unset still defaults to 1 and negatives
        // clamp to 1. With &loop=1 at an edge the wrap-around
        // neighbor is rendered once, in the prev bucket (bucket
        // priority in the renderer — pinned as documented behavior).
        $template = (int)self::$modx->resource->get('template');
        $created = [];

        try {
            $parent = $this->createTestResource('__test_neighbors67_parent', 0, $template);
            $created[] = $parent;
            $children = [];
            for ($i = 1; $i <= 5; $i++) {
                $child = $this->createTestResource('__test_neighbor67_' . $i, (int)$parent->get('id'), $template);
                $child->set('menuindex', $i);
                $child->save();
                $created[] = $child;
                $children[$i] = $child;
            }
            self::$modx->cacheManager->clearCache();

            $base = [
                'tplPrev' => '@INLINE [[+pagetitle]];',
                'tplUp' => '@INLINE [[+pagetitle]];',
                'tplNext' => '@INLINE [[+pagetitle]];',
                'tplWrapper' => '@INLINE P:[[+prev]]U:[[+up]]N:[[+next]]',
                'loop' => 0,
                'outputSeparator' => '',
            ];
            $run = function (int $current, array $extra) use ($base): string {
                // array_merge (not +): extras must override $base keys
                // such as loop=0.
                return (string)$this->runPdoSnippet('pdoNeighbors', array_merge($base, $extra, ['id' => $current]));
            };

            // Middle child, limit=0: every neighbor on both sides.
            $out = $run((int)$children[3]->get('id'), ['limit' => '0']);
            $this->assertSame(
                'P:__test_neighbor67_1;__test_neighbor67_2;U:__test_neighbors67_parent;N:__test_neighbor67_4;__test_neighbor67_5;',
                $out
            );

            // Empty limit keeps the default of 1 per side.
            $out = $run((int)$children[3]->get('id'), ['limit' => '']);
            $this->assertSame(
                'P:__test_neighbor67_2;U:__test_neighbors67_parent;N:__test_neighbor67_4;',
                $out
            );

            // Negative limit clamps to the default of 1 per side.
            $out = $run((int)$children[3]->get('id'), ['limit' => '-1']);
            $this->assertSame(
                'P:__test_neighbor67_2;U:__test_neighbors67_parent;N:__test_neighbor67_4;',
                $out
            );

            // limit=2 caps both sides at two.
            $out = $run((int)$children[3]->get('id'), ['limit' => '2']);
            $this->assertSame(
                'P:__test_neighbor67_1;__test_neighbor67_2;U:__test_neighbors67_parent;N:__test_neighbor67_4;__test_neighbor67_5;',
                $out
            );

            // First child with limit=0 and loop=1: the wrap-around
            // neighbor is rendered once, in the prev bucket (bucket
            // priority), not duplicated in the unlimited next list.
            $out = $run((int)$children[1]->get('id'), ['limit' => '0', 'loop' => '1']);
            $this->assertSame(
                'P:__test_neighbor67_5;U:__test_neighbors67_parent;N:__test_neighbor67_2;__test_neighbor67_3;__test_neighbor67_4;',
                $out
            );

            // Int 0 behaves exactly like the string '0' above.
            $out = $run((int)$children[3]->get('id'), ['limit' => 0]);
            $this->assertSame(
                'P:__test_neighbor67_1;__test_neighbor67_2;U:__test_neighbors67_parent;N:__test_neighbor67_4;__test_neighbor67_5;',
                $out
            );

            // Last child with limit=0 and loop=1: the wrap candidate
            // (first child) is already in the unlimited prev list, so
            // the loop adds nothing new and next stays empty.
            $out = $run((int)$children[5]->get('id'), ['limit' => '0', 'loop' => '1']);
            $this->assertSame(
                'P:__test_neighbor67_1;__test_neighbor67_2;__test_neighbor67_3;__test_neighbor67_4;U:__test_neighbors67_parent;N:',
                $out
            );
        } finally {
            $this->removeTestResources($created);
        }
    }

    public function testLoopFillsUpToLimitWithoutSelf(): void
    {
        // #68: &loop used to add exactly one wrap-around neighbor
        // regardless of &limit, and a solo resource became its own
        // prev. The empty side is now filled cyclically up to &limit
        // elements (excluding the resource itself and ids already in
        // the opposite bucket); a solo resource stays neighborless.
        $template = (int)self::$modx->resource->get('template');
        $created = [];

        try {
            $parent = $this->createTestResource('__test_neighbors68_parent', 0, $template);
            $created[] = $parent;
            $children = [];
            for ($i = 1; $i <= 6; $i++) {
                $child = $this->createTestResource('__test_neighbor68_' . $i, (int)$parent->get('id'), $template);
                $child->set('menuindex', $i);
                $child->save();
                $created[] = $child;
                $children[$i] = $child;
            }
            $soloParent = $this->createTestResource('__test_neighbors68_solo_parent', 0, $template);
            $created[] = $soloParent;
            $solo = $this->createTestResource('__test_neighbor68_solo', (int)$soloParent->get('id'), $template);
            $created[] = $solo;
            self::$modx->cacheManager->clearCache();

            $base = [
                'tplPrev' => '@INLINE [[+pagetitle]];',
                'tplUp' => '@INLINE [[+pagetitle]];',
                'tplNext' => '@INLINE [[+pagetitle]];',
                'tplWrapper' => '@INLINE P:[[+prev]]U:[[+up]]N:[[+next]]',
                'outputSeparator' => '',
                'loop' => 1,
            ];
            $run = function (int $current, array $extra) use ($base): string {
                return (string)$this->runPdoSnippet('pdoNeighbors', array_merge($base, $extra, ['id' => $current]));
            };

            // Last child, limit=3: next wraps to the first two
            // (the third is already in prev and not duplicated).
            $out = $run((int)$children[6]->get('id'), ['limit' => '3']);
            $this->assertSame(
                'P:__test_neighbor68_3;__test_neighbor68_4;__test_neighbor68_5;U:__test_neighbors68_parent;N:__test_neighbor68_1;__test_neighbor68_2;',
                $out
            );

            // First child, limit=3: prev wraps to the last two
            // (the rest are already in next).
            $out = $run((int)$children[1]->get('id'), ['limit' => '3']);
            $this->assertSame(
                'P:__test_neighbor68_5;__test_neighbor68_6;U:__test_neighbors68_parent;N:__test_neighbor68_2;__test_neighbor68_3;__test_neighbor68_4;',
                $out
            );

            // Solo resource: no neighbors at all, never itself.
            $out = $run((int)$solo->get('id'), ['limit' => '3']);
            $this->assertSame('P:U:__test_neighbors68_solo_parent;N:', $out);
        } finally {
            $this->removeTestResources($created);
        }
    }

    public function testChunksHonorsToPlaceholderAlongsideSeparatePlaceholders(): void
    {
        // #71: in chunks mode toPlaceholder used to be silently lost
        // whenever toSeparatePlaceholders was also given (opposite
        // branches). Both are now honored, like in data/json modes.
        [$parent, $children] = $this->createNeighborsTree();

        $previous = self::$modx->getPlaceholder('nbt71out');
        $previousSepPrev = self::$modx->getPlaceholder('nbt71sepprev');
        $previousSepNext = self::$modx->getPlaceholder('nbt71sepnext');
        $soloCreated = [];
        try {
            $common = [
                'id' => (int)$children[1]->get('id'),
                'tplPrev' => '@INLINE [[+pagetitle]];',
                'tplUp' => '@INLINE [[+pagetitle]];',
                'tplNext' => '@INLINE [[+pagetitle]];',
                'tplWrapper' => '@INLINE [[+prev]][[+up]][[+next]]',
            ];

            $this->runPdoSnippet('pdoNeighbors', $common + [
                'toPlaceholder' => 'nbt71out',
            ]);
            $expected = (string)self::$modx->getPlaceholder('nbt71out');
            $this->assertNotSame('', $expected);

            $out = $this->runPdoSnippet('pdoNeighbors', $common + [
                'toPlaceholder' => 'nbt71out',
                'toSeparatePlaceholders' => 'nbt71sep',
            ]);
            $this->assertEmpty($out);
            $this->assertSame($expected, self::$modx->getPlaceholder('nbt71out'));
            $this->assertStringContainsString('__test_neighbor_1', (string)self::$modx->getPlaceholder('nbt71sepprev'));
            $this->assertStringContainsString('__test_neighbor_3', (string)self::$modx->getPlaceholder('nbt71sepnext'));

            // Solo resource: both placeholders are honored, prev/next
            // buckets stay empty (never the resource itself).
            $template = (int)self::$modx->resource->get('template');
            $soloParent = $this->createTestResource('__test_neighbors71_solo_parent', 0, $template);
            $soloCreated[] = $soloParent;
            $solo = $this->createTestResource('__test_neighbor71_solo', (int)$soloParent->get('id'), $template);
            $soloCreated[] = $solo;
            self::$modx->cacheManager->clearCache();

            $out = $this->runPdoSnippet('pdoNeighbors', array_merge($common, [
                'id' => (int)$solo->get('id'),
                'toPlaceholder' => 'nbt71out',
                'toSeparatePlaceholders' => 'nbt71sep',
            ]));
            $this->assertEmpty($out);
            $this->assertSame('__test_neighbors71_solo_parent;', self::$modx->getPlaceholder('nbt71out'));
            $this->assertSame('', self::$modx->getPlaceholder('nbt71sepprev'));
            $this->assertSame('', self::$modx->getPlaceholder('nbt71sepnext'));
        } finally {
            self::$modx->setPlaceholder('nbt71out', $previous);
            self::$modx->setPlaceholder('nbt71sepprev', $previousSepPrev);
            self::$modx->setPlaceholder('nbt71sepnext', $previousSepNext);
            $this->removeTestResources($soloCreated);
            $this->removeTestResources(array_merge([$parent], $children));
        }
    }

    public function testIncludeContentGatesContent(): void
    {
        // #80: content is a weblink-target input, not output: rows keep
        // it only with &includeContent=1.
        [$parent, $children] = $this->createNeighborsTree();

        try {
            $base = [
                'id' => (int)$children[1]->get('id'),
                'tplPrev' => '@INLINE [[+pagetitle]]|[[+content]];',
                'tplNext' => '@INLINE [[+pagetitle]]|[[+content]];',
                'tplUp' => '@INLINE [[+pagetitle]]|[[+content]];',
                'tplWrapper' => '@INLINE [[+prev]][[+up]][[+next]]',
            ];

            $out = (string)$this->runPdoSnippet('pdoNeighbors', $base + ['includeContent' => 0]);
            $this->assertStringContainsString('__test_neighbor_1|[[+content]]', $out);
            $this->assertStringNotContainsString('test resource __test_neighbor_1', $out);

            $out = (string)$this->runPdoSnippet('pdoNeighbors', $base + ['includeContent' => 1]);
            $this->assertStringContainsString('__test_neighbor_1|test resource __test_neighbor_1', $out);
        } finally {
            $this->removeTestResources(array_merge([$parent], $children));
        }
    }

    /**
     * @return array{0: modResource, 1: array<int, modResource>}
     */
    private function createNeighborsTree(): array
    {
        $template = (int)self::$modx->resource->get('template');
        $parent = $this->createTestResource('__test_neighbors_parent', 0, $template);
        $children = [];
        for ($i = 1; $i <= 3; $i++) {
            $children[] = $this->createTestResource('__test_neighbor_' . $i, (int)$parent->get('id'), $template);
        }
        // Ids are needed by the snippet collection query right away.
        self::$modx->cacheManager->clearCache();

        return [$parent, $children];
    }

    /**
     * @param array<int, modResource> $resources parent first, children after
     */
    private function removeTestResources(array $resources): void
    {
        foreach (array_reverse($resources) as $resource) {
            $resource->remove();
        }
        self::$modx->cacheManager->clearCache();
    }

    private function createTestResource(string $pagetitle, int $parent, int $template): modResource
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
