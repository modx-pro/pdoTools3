<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Integration;

use MODX\Revolution\modDocument;
use MODX\Revolution\modTemplateVar;
use MODX\Revolution\modTemplateVarResource;

/**
 * Smoke coverage with parameter variations: every public snippet is
 * exercised in several configurations (return modes, tpl forms,
 * parents/limit/offset/sort axes, visibility flags, TV inclusion)
 * against a small created tree, asserting output shape and key
 * values. Deep behavioural contracts live in the per-snippet test
 * classes; this class guards whole-package wiring against fatals
 * after upgrades/refactors.
 *
 * pdoPage ajax mode is intentionally absent: the snippet terminates
 * the process with exit(json_encode(...)) in the ajax branch, so it
 * cannot run in-process; ajax payloads are covered by stand matrices.
 * pdoSitemap defaults to forceXML=1 (also process-terminating), so
 * only its data/string-safe modes run here.
 */
class SmokeSnippetsTest extends ModxTestCase
{
    private int $parentId = 0;

    /** @var array<string, int> */
    private array $childIds = [];

    /** @var array<int, modDocument> */
    private array $created = [];

    private ?modDocument $previousResource = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->previousResource = self::$modx->resource instanceof modDocument
            ? self::$modx->resource
            : null;

        $template = (int)self::$modx->resource->get('template');
        $parent = $this->createResource('__test_smoke_parent', 0, $template);
        $this->parentId = (int)$parent->get('id');

        foreach (['A', 'B', 'C', 'D', 'E'] as $suffix) {
            $child = $this->createResource('SmokeChild' . $suffix, $this->parentId, $template);
            $this->childIds[$suffix] = (int)$child->get('id');
        }
        $hidden = $this->createResource('SmokeChildHidden', $this->parentId, $template, [
            'hidemenu' => 1,
        ]);
        $this->childIds['H'] = (int)$hidden->get('id');
        $unpublished = $this->createResource('SmokeChildUnpublished', $this->parentId, $template, [
            'published' => 0,
        ]);
        $this->childIds['U'] = (int)$unpublished->get('id');

        $marker = $this->ensureTv('SmokeMarker');
        $date = $this->ensureTv('SmokeDate');
        foreach (['A', 'B', 'C', 'D', 'E'] as $suffix) {
            $this->setTvValue($marker, $this->childIds[$suffix], 'SMOKE_' . $suffix);
        }
        $this->setTvValue($date, $this->childIds['A'], '2024-01-15 13:45:00');

        self::$modx->cacheManager->clearCache();
        // Ancestry-based snippets (pdoCrumbs, pdoField &ultimate) walk
        // the context resource map built at initialize() time; force a
        // rebuild so the freshly created tree is visible in chains.
        self::$modx->getContext('web')->prepare(true);
    }

    protected function tearDown(): void
    {
        self::$modx->resource = $this->previousResource;
        foreach (array_reverse($this->created) as $resource) {
            $resource->remove();
        }
        $this->created = [];
        $this->childIds = [];
        self::$modx->cacheManager->clearCache();

        parent::tearDown();
    }

    public function testSmokePdoResources(): void
    {
        $base = [
            'parents' => $this->parentId,
            'depth' => 0,
            'sortby' => 'pagetitle',
            'sortdir' => 'ASC',
            'tpl' => '@INLINE [[+pagetitle]];',
        ];

        // Default listing: ASC by pagetitle. The snippet default
        // includes hidemenu rows (showHidden defaults on) but not
        // unpublished ones.
        $out = (string)$this->runPdoSnippet('pdoResources', $base);
        $this->assertStringContainsString('SmokeChildA;', $out);
        $this->assertStringContainsString('SmokeChildE;', $out);
        $this->assertStringContainsString('SmokeChildHidden;', $out);
        $this->assertStringNotContainsString('SmokeChildUnpublished', $out);

        // Explicit visibility flags.
        $out = (string)$this->runPdoSnippet('pdoResources', $base + ['showHidden' => 0]);
        $this->assertStringNotContainsString('SmokeChildHidden', $out);
        $out = (string)$this->runPdoSnippet('pdoResources', $base + ['showUnpublished' => 1]);
        $this->assertStringContainsString('SmokeChildUnpublished;', $out);

        // Sorting + limit/offset window.
        $out = (string)$this->runPdoSnippet('pdoResources', array_merge($base, [
            'sortdir' => 'DESC',
            'limit' => 2,
        ]));
        $this->assertStringContainsString('SmokeChildE;', $out);
        $this->assertStringNotContainsString('SmokeChildA;', $out);

        $out = (string)$this->runPdoSnippet('pdoResources', $base + [
            'offset' => 2,
            'limit' => 2,
        ]);
        $this->assertStringContainsString('SmokeChildC;', $out);
        $this->assertStringContainsString('SmokeChildD;', $out);
        $this->assertStringNotContainsString('SmokeChildA;', $out);

        // parents as array matches the string form.
        $out = (string)$this->runPdoSnippet('pdoResources', array_merge($base, [
            'parents' => [$this->parentId],
        ]));
        $this->assertStringContainsString('SmokeChildA;', $out);

        // Explicit resource id list (parents=0 keeps the snippet
        // default parent set from intersecting the id list to empty).
        $out = (string)$this->runPdoSnippet('pdoResources', [
            'parents' => 0,
            'resources' => $this->childIds['A'] . ',' . $this->childIds['C'],
            'sortby' => 'pagetitle',
            'sortdir' => 'ASC',
            'tpl' => '@INLINE [[+pagetitle]];',
        ]);
        $this->assertStringContainsString('SmokeChildA;', $out);
        $this->assertStringContainsString('SmokeChildC;', $out);
        $this->assertStringNotContainsString('SmokeChildB;', $out);

        // where filter (array form).
        $out = (string)$this->runPdoSnippet('pdoResources', $base + [
            'where' => ['pagetitle' => 'SmokeChildC'],
        ]);
        $this->assertStringContainsString('SmokeChildC;', $out);
        $this->assertStringNotContainsString('SmokeChildA;', $out);

        // TV inclusion, prefixed and bare keys.
        $out = (string)$this->runPdoSnippet('pdoResources', array_merge($base, [
            'includeTVs' => 'SmokeMarker',
            'tpl' => '@INLINE [[+tv.SmokeMarker]];',
            'limit' => 1,
        ]));
        $this->assertStringContainsString('SMOKE_A;', $out);

        $out = (string)$this->runPdoSnippet('pdoResources', array_merge($base, [
            'includeTVs' => 'SmokeMarker',
            'tvPrefix' => '',
            'tpl' => '@INLINE [[+SmokeMarker]];',
            'limit' => 1,
        ]));
        $this->assertStringContainsString('SMOKE_A;', $out);

        // Return modes (hidden rows excluded for deterministic counts).
        $out = $this->runPdoSnippet('pdoResources', $base + [
            'return' => 'data',
            'showHidden' => 0,
        ]);
        $this->assertIsArray($out);
        $this->assertCount(5, $out);
        $this->assertSame('SmokeChildA', $out[0]['pagetitle']);

        $out = (string)$this->runPdoSnippet('pdoResources', $base + ['return' => 'ids']);
        $this->assertStringContainsString((string)$this->childIds['A'], $out);

        $out = $this->runPdoSnippet('pdoResources', $base + ['return' => 'json', 'showHidden' => 0]);
        $decoded = json_decode((string)$out, true);
        $this->assertIsArray($decoded);
        $this->assertCount(5, $decoded);

        $out = (string)$this->runPdoSnippet('pdoResources', $base + ['return' => 'sql']);
        $this->assertStringContainsStringIgnoringCase('select', $out);
    }

    public function testSmokePdoUsers(): void
    {
        $out = $this->runPdoSnippet('pdoUsers', [
            'return' => 'data',
            'limit' => 5,
        ]);
        $this->assertIsArray($out);
        $this->assertNotEmpty($out);
        $this->assertArrayHasKey('username', $out[0]);

        $out = (string)$this->runPdoSnippet('pdoUsers', [
            'return' => 'chunks',
            'limit' => 1,
            'tpl' => '@INLINE [[+username]];',
        ]);
        $this->assertNotSame('', trim($out));
        $this->assertStringContainsString(';', $out);

        $out = (string)$this->runPdoSnippet('pdoUsers', [
            'return' => 'ids',
            'limit' => 2,
        ]);
        $this->assertNotSame('', trim($out));

        // Sorting + active/blocked filters keep the shape.
        $out = $this->runPdoSnippet('pdoUsers', [
            'return' => 'data',
            'limit' => 1,
            'sortby' => 'username',
            'sortdir' => 'ASC',
            'active' => 1,
            'blocked' => 0,
        ]);
        $this->assertIsArray($out);
        $this->assertCount(1, $out);
    }

    public function testSmokePdoMenu(): void
    {
        $out = $this->runPdoSnippet('pdoMenu', [
            'parents' => 0,
            'limit' => 5,
            'showHidden' => 1,
        ]);
        $this->assertIsString($out);

        // Listing the created children as top-level items.
        $out = (string)$this->runPdoSnippet('pdoMenu', [
            'parents' => $this->parentId,
            'tpl' => '@INLINE [[+pagetitle]];',
        ]);
        $this->assertStringContainsString('SmokeChildA;', $out);
        $this->assertStringContainsString('SmokeChildE;', $out);

        // Cache mode is stable across calls.
        $props = [
            'parents' => $this->parentId,
            'cache' => 1,
            'tpl' => '@INLINE [[+pagetitle]];',
        ];
        $first = $this->runPdoSnippet('pdoMenu', $props);
        $second = $this->runPdoSnippet('pdoMenu', $props);
        $this->assertIsString($first);
        $this->assertSame($first, $second);

        // Data return.
        $out = $this->runPdoSnippet('pdoMenu', [
            'parents' => $this->parentId,
            'return' => 'data',
        ]);
        $this->assertIsArray($out);
        $this->assertNotEmpty($out);
    }

    public function testSmokePdoPage(): void
    {
        $base = [
            'element' => 'pdoResources',
            'parents' => $this->parentId,
            'depth' => 0,
            'sortby' => 'pagetitle',
            'sortdir' => 'ASC',
            'tpl' => '@INLINE [[+pagetitle]]',
        ];

        $out = (string)$this->runPdoSnippet('pdoPage', $base + [
            'limit' => 2,
            'page' => 1,
        ]);
        $this->assertStringContainsString('SmokeChildA', $out);
        $this->assertStringContainsString('SmokeChildB', $out);
        $this->assertStringNotContainsString('SmokeChildC', $out);

        $out = (string)$this->runPdoSnippet('pdoPage', $base + [
            'limit' => 2,
            'page' => 2,
        ]);
        $this->assertStringContainsString('SmokeChildC', $out);
        $this->assertStringNotContainsString('SmokeChildA', $out);

        // Page beyond the end: strictMode defaults on in the snippet
        // properties and redirects (exit) to the first page, so pin
        // the non-strict empty behaviour explicitly.
        $out = $this->runPdoSnippet('pdoPage', $base + [
            'limit' => 2,
            'page' => 99,
            'strictMode' => 0,
        ]);
        $this->assertIsString($out);

        // Separator joins rows inside one page render.
        $out = (string)$this->runPdoSnippet('pdoPage', $base + [
            'limit' => 3,
            'page' => 1,
            'outputSeparator' => '<hr>',
        ]);
        $this->assertStringContainsString('SmokeChildA<hr>SmokeChildB<hr>SmokeChildC', $out);

        // #15: limitOnPage sets the page size independently of limit.
        $out = (string)$this->runPdoSnippet('pdoPage', $base + [
            'limit' => 10,
            'limitOnPage' => 2,
            'page' => 2,
        ]);
        $this->assertStringContainsString('SmokeChildC', $out);
        $this->assertStringNotContainsString('SmokeChildB', $out);
        $this->assertStringNotContainsString('SmokeChildA', $out);

        // #15: ?limit= in the URL is ignored when limitOnPage is set.
        $previousRequestLimit = $_REQUEST['limit'] ?? null;
        $_REQUEST['limit'] = '10';
        try {
            $out = (string)$this->runPdoSnippet('pdoPage', $base + [
                'limit' => 10,
                'limitOnPage' => 2,
                'page' => 2,
            ]);
            $this->assertStringContainsString('SmokeChildC', $out);
            $this->assertStringNotContainsString('SmokeChildA', $out);
        } finally {
            if ($previousRequestLimit === null) {
                unset($_REQUEST['limit']);
            } else {
                $_REQUEST['limit'] = $previousRequestLimit;
            }
        }

        // #15: maxLimit caps the effective limitOnPage value.
        $out = (string)$this->runPdoSnippet('pdoPage', $base + [
            'limit' => 10,
            'limitOnPage' => 5,
            'maxLimit' => 2,
            'page' => 1,
        ]);
        $this->assertStringContainsString('SmokeChildB', $out);
        $this->assertStringNotContainsString('SmokeChildC', $out);

        // toPlaceholder stores the output instead of returning it.
        $this->runPdoSnippet('pdoPage', $base + [
            'limit' => 2,
            'page' => 1,
            'toPlaceholder' => 'smokePageOut',
        ]);
        $stored = (string)self::$modx->getPlaceholder('smokePageOut');
        $this->assertStringContainsString('SmokeChildA', $stored);
        self::$modx->setPlaceholder('smokePageOut', '');

        // Custom pageVarKey is read from the request.
        $_REQUEST['smokepg'] = '3';
        try {
            $out = (string)$this->runPdoSnippet('pdoPage', $base + [
                'limit' => 2,
                'pageVarKey' => 'smokepg',
            ]);
            $this->assertStringContainsString('SmokeChildE', $out);
            $this->assertStringNotContainsString('SmokeChildA', $out);
        } finally {
            unset($_REQUEST['smokepg']);
        }
    }

    public function testSmokePdoField(): void
    {
        // Plain resource field by explicit id.
        $out = $this->runPdoSnippet('pdoField', [
            'id' => $this->childIds['B'],
            'field' => 'pagetitle',
        ]);
        $this->assertSame('SmokeChildB', $out);

        // Content field.
        $out = $this->runPdoSnippet('pdoField', [
            'id' => $this->childIds['B'],
            'field' => 'content',
        ]);
        $this->assertSame('smoke resource SmokeChildB', $out);

        // TV value by exact name.
        $out = $this->runPdoSnippet('pdoField', [
            'id' => $this->childIds['C'],
            'field' => 'SmokeMarker',
        ]);
        $this->assertSame('SMOKE_C', $out);

        // Empty TV value falls back to the &default field (another
        // field name, not a literal).
        $out = $this->runPdoSnippet('pdoField', [
            'id' => $this->childIds['H'],
            'field' => 'SmokeMarker',
            'default' => 'pagetitle',
        ]);
        $this->assertSame('SmokeChildHidden', $out);
    }

    public function testSmokePdoArchive(): void
    {
        // Default grouping by createdon.
        $out = (string)$this->runPdoSnippet('pdoArchive', [
            'parents' => $this->parentId,
            'depth' => 0,
            'limit' => 10,
        ]);
        $this->assertStringContainsString('SmokeChildA', $out);
        $this->assertStringContainsString('SmokeChildE', $out);

        // Grouping by a TV date string with a custom date format.
        $out = (string)$this->runPdoSnippet('pdoArchive', [
            'parents' => $this->parentId,
            'depth' => 0,
            'limit' => 10,
            'includeTVs' => 'SmokeDate',
            'dateField' => 'tv.SmokeDate',
            'dateFormat' => '%Y-%m-%d %H:%M',
            'tpl' => '@INLINE [[+pagetitle]]|[[+date]];',
        ]);
        $this->assertStringContainsString('SmokeChildA|2024-01-15 13:45;', $out);

        // Custom outer wrapper + limit window. Explicit sort: all
        // children share one createdon second, so the default
        // createdon order is not deterministic under LIMIT.
        $out = (string)$this->runPdoSnippet('pdoArchive', [
            'parents' => $this->parentId,
            'depth' => 0,
            'limit' => 2,
            'sortby' => 'pagetitle',
            'sortdir' => 'ASC',
            'tpl' => '@INLINE [[+pagetitle]];',
            'tplWrapper' => '@INLINE WRAP[[+output]]',
        ]);
        $this->assertStringContainsString('WRAP', $out);
        $this->assertStringContainsString('SmokeChildA;', $out);
        $this->assertStringNotContainsString('SmokeChildE;', $out);
    }

    public function testSmokePdoNeighbors(): void
    {
        // Middle child, default prev/next rendering.
        $out = (string)$this->runPdoSnippet('pdoNeighbors', [
            'id' => $this->childIds['C'],
            'limit' => 1,
            'tplWrapper' => '@INLINE [[+prev]][[+next]]',
        ]);
        $this->assertStringContainsString('SmokeChildB', (string)$out);
        $this->assertStringContainsString('SmokeChildD', (string)$out);

        // Two-step neighbours.
        $out = (string)$this->runPdoSnippet('pdoNeighbors', [
            'id' => $this->childIds['C'],
            'limit' => 2,
            'tplWrapper' => '@INLINE [[+prev]]|[[+prev2]]|[[+next]]|[[+next2]]',
        ]);
        $this->assertStringContainsString('SmokeChildA', (string)$out);
        $this->assertStringContainsString('SmokeChildE', (string)$out);

        // Edge resource: prev side empty, still a string.
        $out = $this->runPdoSnippet('pdoNeighbors', [
            'id' => $this->childIds['A'],
            'limit' => 1,
            'tplWrapper' => '@INLINE [[+prev]][[+next]]',
        ]);
        $this->assertIsString($out);
        $this->assertStringContainsString('SmokeChildB', (string)$out);

        // Parents restricted to the created parent (array form).
        $out = (string)$this->runPdoSnippet('pdoNeighbors', [
            'id' => $this->childIds['C'],
            'parents' => [$this->parentId],
            'limit' => 1,
            'tplWrapper' => '@INLINE [[+prev]][[+next]]',
        ]);
        $this->assertStringContainsString('SmokeChildB', (string)$out);
    }

    public function testSmokePdoCrumbs(): void
    {
        $child = self::$modx->getObject(modDocument::class, $this->childIds['C']);
        self::$modx->resource = $child;

        $out = (string)$this->runPdoSnippet('pdoCrumbs', [
            'showHome' => 1,
            'tpl' => '@INLINE [[+pagetitle]]',
            'tplCurrent' => '@INLINE CUR[[+pagetitle]]',
            'tplHome' => '@INLINE [[+pagetitle]]',
            'outputSeparator' => ' / ',
        ]);
        $this->assertStringContainsString('__test_smoke_parent', $out);
        $this->assertStringContainsString('CURSmokeChildC', $out);
        $this->assertStringContainsString(' / ', $out);

        // Without home the chain is parent + current only.
        $out = (string)$this->runPdoSnippet('pdoCrumbs', [
            'showHome' => 0,
            'tpl' => '@INLINE [[+pagetitle]];',
            'tplCurrent' => '@INLINE [[+pagetitle]];',
        ]);
        $this->assertStringContainsString('__test_smoke_parent;', $out);
        $this->assertStringContainsString('SmokeChildC;', $out);
    }

    public function testSmokePdoTitle(): void
    {
        // Plain title for an explicit resource.
        $out = (string)$this->runPdoSnippet('pdoTitle', [
            'id' => $this->childIds['A'],
        ]);
        $this->assertNotSame('', trim($out));
        $this->assertStringContainsString('SmokeChildA', $out);

        // Search chunk appended when the query var is present.
        $_GET['query'] = 'SmokeQ';
        try {
            $out = (string)$this->runPdoSnippet('pdoTitle', [
                'id' => $this->childIds['A'],
                'tplSearch' => '@INLINE S:[[+query]]',
            ]);
            $this->assertStringContainsString('S:SmokeQ', $out);
        } finally {
            unset($_GET['query']);
        }

        // Pagination chunk appended when the page var is present.
        $_GET['page'] = '2';
        try {
            $out = (string)$this->runPdoSnippet('pdoTitle', [
                'id' => $this->childIds['A'],
                'tplPages' => '@INLINE p[[+page]]',
            ]);
            $this->assertStringContainsString('p2', $out);
        } finally {
            unset($_GET['page']);
        }

        // #51: the default tplPages has no dead [[+pageCount]] segment.
        $_GET['page'] = '2';
        try {
            $out = (string)$this->runPdoSnippet('pdoTitle', [
                'id' => $this->childIds['A'],
            ]);
            $this->assertStringContainsString('page 2', $out);
            $this->assertStringNotContainsString('[[+pageCount]]', $out);
        } finally {
            unset($_GET['page']);
        }

        // #51: an existing pageCount placeholder is passed through to
        // a custom tplPages (e.g. pdoPage already ran in this request).
        $_GET['page'] = '2';
        $previousPageCount = self::$modx->getPlaceholder('pageCount');
        self::$modx->setPlaceholder('pageCount', 7);
        try {
            $out = (string)$this->runPdoSnippet('pdoTitle', [
                'id' => $this->childIds['A'],
                'tplPages' => '@INLINE p[[+page]]/[[+pageCount]]',
            ]);
            $this->assertStringContainsString('p2/7', $out);
        } finally {
            unset($_GET['page']);
            if ($previousPageCount === null) {
                self::$modx->setPlaceholder('pageCount', null);
            } else {
                self::$modx->setPlaceholder('pageCount', $previousPageCount);
            }
        }

        // #51: without a preset placeholder a custom [[+pageCount]] is
        // left untouched (previous behavior preserved exactly).
        $_GET['page'] = '2';
        $previousPageCount = self::$modx->getPlaceholder('pageCount');
        self::$modx->setPlaceholder('pageCount', null);
        try {
            $out = (string)$this->runPdoSnippet('pdoTitle', [
                'id' => $this->childIds['A'],
                'tplPages' => '@INLINE p[[+page]]/[[+pageCount]]',
            ]);
            $this->assertStringContainsString('p2/[[+pageCount]]', $out);
        } finally {
            unset($_GET['page']);
            if ($previousPageCount === null) {
                self::$modx->setPlaceholder('pageCount', null);
            } else {
                self::$modx->setPlaceholder('pageCount', $previousPageCount);
            }
        }
    }

    public function testSmokePdoSeo(): void
    {
        // #145: placeholders by default, rendered head block on
        // request, pagination robots (both syntaxes of tplHead are
        // covered by the stand matrix; MODX syntax here).
        $childId = $this->childIds['A'];

        $out = (string)$this->runPdoSnippet('pdoSeo', ['id' => $childId]);
        $this->assertSame('', $out);
        $this->assertStringContainsString('SmokeChildA', (string)self::$modx->getPlaceholder('seoTitle'));
        $this->assertSame('index,follow', self::$modx->getPlaceholder('seoRobots'));
        $this->assertIsArray(json_decode((string)self::$modx->getPlaceholder('jsonLd'), true));

        $out = (string)$this->runPdoSnippet('pdoSeo', [
            'id' => $childId,
            'tplHead' => '@INLINE <title>[[+seoTitle]]</title>',
        ]);
        $this->assertStringContainsString('<title>SmokeChildA', $out);

        $_GET['page'] = '2';
        try {
            $out = (string)$this->runPdoSnippet('pdoSeo', [
                'id' => $childId,
                'tplHead' => '@INLINE C:[[+seoCanonical]] R:[[+seoRobots]]',
            ]);
            $this->assertStringContainsString('page=2', $out);
            $this->assertStringContainsString('R:noindex,follow', $out);
        } finally {
            unset($_GET['page']);
        }
    }

    public function testSmokePdoRelated(): void
    {
        // #146: shared SmokeMarker value ranks the sibling first;
        // data mode returns the same rows with match counters.
        $marker = $this->ensureTv('SmokeMarker');
        $this->setTvValue($marker, $this->childIds['B'], 'SMOKE_A');
        self::$modx->cacheManager->clearCache();

        $out = (string)$this->runPdoSnippet('pdoRelated', [
            'id' => $this->childIds['A'],
            'tvs' => 'SmokeMarker',
            'tpl' => '@INLINE [[+pagetitle]]=[[+matches]];',
        ]);
        $this->assertStringContainsString('SmokeChildB=1;', $out);

        $rows = $this->runPdoSnippet('pdoRelated', [
            'id' => $this->childIds['A'],
            'tvs' => 'SmokeMarker',
            'return' => 'data',
        ]);
        $this->assertIsArray($rows);
        $this->assertSame(['SmokeChildB'], array_column($rows, 'pagetitle'));

        $rows = $this->runPdoSnippet('pdoRelated', [
            'id' => 999999999,
            'tvs' => 'SmokeMarker',
            'return' => 'data',
        ]);
        $this->assertSame([], $rows);
    }

    public function testSmokePdoCalendar(): void
    {
        // #147: range mode over the smoke date TV (child A carries
        // 2024-01-15), data tree shape, and the month navigation
        // placeholders.
        $data = $this->runPdoSnippet('pdoCalendar', [
            'parents' => $this->parentId,
            'depth' => 0,
            'dateTv' => 'SmokeDate',
            'mode' => 'range',
            'dateFrom' => '2024-01-01',
            'dateTo' => '2024-01-31',
            'return' => 'data',
        ]);
        $this->assertIsArray($data);
        $titles = [];
        foreach ($data as $dayRows) {
            foreach ((array)$dayRows as $row) {
                $titles[] = $row['pagetitle'] ?? '';
            }
        }
        $this->assertSame(['SmokeChildA'], $titles);
        $this->assertArrayHasKey('2024-01-15', $data);
        $this->assertSame('13:45', $data['2024-01-15'][0]['eventTime']);

        $_GET['year'] = '2024';
        $_GET['month'] = '1';
        try {
            $out = (string)$this->runPdoSnippet('pdoCalendar', [
                'parents' => $this->parentId,
                'depth' => 0,
                'dateTv' => 'SmokeDate',
                'tplEvent' => '@INLINE [[+pagetitle]];',
            ]);
            $this->assertStringContainsString('SmokeChildA;', $out);
            $this->assertStringContainsString('year=2023', (string)self::$modx->getPlaceholder('calPrev'));
            $this->assertStringContainsString('year=2024', (string)self::$modx->getPlaceholder('calNext'));
        } finally {
            unset($_GET['year'], $_GET['month']);
        }
    }

    public function testSmokePdoSitemap(): void
    {
        // Data return (safe in-process mode).
        $out = $this->runPdoSnippet('pdoSitemap', [
            'return' => 'data',
            'limit' => 5,
        ]);
        $this->assertIsArray($out);

        $out = $this->runPdoSnippet('pdoSitemap', [
            'return' => 'data',
            'forceXML' => 1,
            'limit' => 5,
        ]);
        $this->assertIsArray($out);

        // XML string mode (forceXML=0 avoids process termination).
        $out = (string)$this->runPdoSnippet('pdoSitemap', [
            'parents' => 0,
            'limit' => 5,
            'showHidden' => 1,
            'forceXML' => 0,
        ]);
        $this->assertStringContainsString('urlset', $out);
    }

    /**
     * @param array<string, mixed> $extra
     */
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
            'content' => 'smoke resource ' . $pagetitle,
        ], $extra), '', true, true);
        $resource->save();
        $this->created[] = $resource;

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
