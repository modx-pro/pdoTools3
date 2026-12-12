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
