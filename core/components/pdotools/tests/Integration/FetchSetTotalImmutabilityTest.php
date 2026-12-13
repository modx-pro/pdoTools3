<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Integration;

use MODX\Revolution\modDocument;
use MODX\Revolution\modResource;
use ModxPro\PdoTools\Fetch;

/**
 * Snapshots the real xPDOQuery around Fetch::setTotal() to prove the
 * derived-table count leaves the original query (definition,
 * bindings, statement) untouched on a live database query.
 */
class FetchSetTotalSnapshotFetch extends Fetch
{
    /** @var array<string, mixed>|null */
    public ?array $beforeSnapshot = null;

    /** @var array<string, mixed>|null */
    public ?array $afterSnapshot = null;

    public function setTotal()
    {
        $this->beforeSnapshot = $this->snapshot();
        parent::setTotal();
        $this->afterSnapshot = $this->snapshot();
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(): array
    {
        return [
            'sql' => $this->query->sql ?? null,
            'bindings' => serialize($this->query->bindings ?? []),
            'stmt' => $this->query->stmt ?? null,
            'limit' => $this->query->query['limit'] ?? null,
            'offset' => $this->query->query['offset'] ?? null,
            'columns' => serialize($this->query->query['columns'] ?? null),
            'sortby' => serialize($this->query->query['sortby'] ?? null),
            'where' => serialize($this->query->query['where'] ?? null),
            'groupby' => serialize($this->query->query['groupby'] ?? null),
            'having' => serialize($this->query->query['having'] ?? null),
            'distinct' => serialize($this->query->query['distinct'] ?? null),
        ];
    }
}

class FetchSetTotalImmutabilityTest extends ModxTestCase
{
    public function testSetTotalLeavesOriginalQueryUntouchedOnRealQuery(): void
    {
        $template = (int)self::$modx->resource->get('template');
        $parent = $this->createResource('__test_settotal38_parent', 0, $template);
        $children = [];
        foreach (['A', 'B', 'C'] as $suffix) {
            $children[] = $this->createResource(
                'Port38Child' . $suffix,
                (int)$parent->get('id'),
                $template
            );
        }
        self::$modx->cacheManager->clearCache();

        try {
            $fetch = new FetchSetTotalSnapshotFetch(self::$modx, [
                'class' => modResource::class,
                'parents' => $parent->get('id'),
                'depth' => 0,
                'where' => [
                    'published' => 1,
                    'pagetitle:LIKE' => '%Port38Child%',
                ],
                'setTotal' => true,
                'totalVar' => 'total',
                'return' => 'data',
                'limit' => 2,
                'offset' => 0,
                'sortby' => 'pagetitle',
                'sortdir' => 'ASC',
            ]);

            $rows = $fetch->run();

            // Limited page returned, total counts all matching rows
            // through the derived COUNT with the same bindings.
            $this->assertCount(2, $rows);
            $this->assertSame(3, (int)self::$modx->getPlaceholder('total'));

            self::assertNotNull($fetch->beforeSnapshot);
            self::assertNotNull($fetch->afterSnapshot);
            self::assertSame($fetch->beforeSnapshot, $fetch->afterSnapshot);
            self::assertStringNotContainsString('SQL_CALC_FOUND_ROWS', (string)$fetch->afterSnapshot['sql']);
            self::assertGreaterThanOrEqual(2, count(unserialize((string)$fetch->beforeSnapshot['bindings'], ['allowed_classes' => false]) ?: []));
        } finally {
            foreach (array_reverse($children) as $child) {
                $child->remove();
            }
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
