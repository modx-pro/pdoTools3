<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Integration;

use MODX\Revolution\modDocument;

class SnippetPdoPageTest extends ModxTestCase
{
    public function testPaginatesResourcesWithoutAjax(): void
    {
        $out = $this->runPdoSnippet('pdoPage', [
            'element' => 'pdoResources',
            'parents' => 0,
            'limit' => 1,
            'page' => 1,
            'return' => 'ids',
            'showHidden' => 1,
            'showUnpublished' => 1,
        ]);

        $this->assertIsString($out);
    }

    public function testSetMetaCanonicalIsSelfReferencingPerPage(): void
    {
        // PR #43: canonical is built via makePageLink for the current
        // page, so page 2+ canonicals carry the page parameter (and,
        // like prev/next links, the remaining GET parameters except
        // id/pageVarKey — a conscious decision pinned here). Page 1
        // canonical stays the plain base URL.
        $template = (int)self::$modx->resource->get('template');
        $parent = $this->createResource('__test_pdopage43_parent', 0, $template);
        $children = [];
        foreach (['A', 'B', 'C', 'D', 'E'] as $suffix) {
            $children[] = $this->createResource(
                'Port43Child' . $suffix,
                (int)$parent->get('id'),
                $template
            );
        }
        self::$modx->cacheManager->clearCache();

        $base = [
            'element' => 'pdoResources',
            'parents' => $parent->get('id'),
            'depth' => 0,
            'limit' => 2,
            'setMeta' => 1,
            'sortby' => 'pagetitle',
            'sortdir' => 'ASC',
            'tpl' => '@INLINE [[+pagetitle]]',
        ];

        $previousGet = $_GET;
        $previousRequest = $_REQUEST;
        $previousStartup = self::$modx->sjscripts;
        $previousLoaded = self::$modx->loadedjscripts;

        try {
            // Page 1: canonical without any page parameter, no trailing slash.
            // Startup blocks are deduplicated by exact string in
            // loadedjscripts, so reset them before each scenario
            // instead of diffing accumulated output.
            $_GET = [];
            $_REQUEST = [];
            $this->resetStartupScripts();
            $this->runPdoSnippet('pdoPage', $base + ['page' => 1]);
            $startup1 = (string)self::$modx->getRegisteredClientStartupScripts();
            $this->assertMatchesRegularExpression('/<link rel="canonical" href="[^"]*">/', $startup1);
            $this->assertStringNotContainsString('page=', $this->canonicalHref($startup1));

            // Page 2 with an extra GET parameter: canonical is
            // self-referencing with the page number and keeps the
            // remaining parameters (except id/pageVarKey), matching
            // the prev/next URLs.
            $_GET = ['page' => '2', 'utm_campaign' => 'smoke43', 'id' => '999'];
            $_REQUEST = ['page' => '2'];
            $this->resetStartupScripts();
            $this->runPdoSnippet('pdoPage', $base);
            $startup2 = (string)self::$modx->getRegisteredClientStartupScripts();
            $href = $this->canonicalHref($startup2);
            $this->assertStringContainsString('page=2', $href);
            $this->assertSame(1, substr_count($href, 'page='));
            $this->assertStringContainsString('utm_campaign=smoke43', $href);
            // The resource id from $_GET is not appended a second time
            // by makePageLink (it stays only inside the base URL).
            $this->assertSame(1, substr_count($href, 'id='));
            $this->assertMatchesRegularExpression('/<link rel="canonical" href="[^"]*">/', $startup2);
            $this->assertMatchesRegularExpression('/<link rel="prev" href="[^"]*">/', $startup2);
            $this->assertMatchesRegularExpression('/<link rel="next" href="[^"]*page=3[^"]*">/', $startup2);

            // Page 1 under ajax config: makePageLink would append
            // page=1 there; the canonical must stay the plain base URL.
            $_GET = [];
            $_REQUEST = [];
            $this->resetStartupScripts();
            $this->runPdoSnippet('pdoPage', $base + ['page' => 1, 'ajaxMode' => 'button']);
            $startup3 = (string)self::$modx->getRegisteredClientStartupScripts();
            $this->assertStringNotContainsString('page=', $this->canonicalHref($startup3));

            // scheme=full page 2: absolute canonical with the page number.
            $_GET = ['page' => '2'];
            $_REQUEST = ['page' => '2'];
            $this->resetStartupScripts();
            $this->runPdoSnippet('pdoPage', $base + ['scheme' => 'full']);
            $startup4 = (string)self::$modx->getRegisteredClientStartupScripts();
            $hrefFull = $this->canonicalHref($startup4);
            $this->assertStringContainsString('page=2', $hrefFull);
            $this->assertStringStartsWith('http', $hrefFull);
        } finally {
            $_GET = $previousGet;
            $_REQUEST = $previousRequest;
            self::$modx->sjscripts = $previousStartup;
            self::$modx->loadedjscripts = $previousLoaded;
            foreach (array_reverse($children) as $child) {
                $child->remove();
            }
            $parent->remove();
            self::$modx->cacheManager->clearCache();
        }
    }

    public function testLimitOnPageWinsOverLimitInAjaxInit(): void
    {
        // #15: limitOnPage is resolved before the Paginator snapshot,
        // so the ajax init config (pageLimit and the [[+limit]]
        // placeholder in ajaxTplMore) carries the effective page size,
        // not the caller's &limit.
        $template = (int)self::$modx->resource->get('template');
        $parent = $this->createResource('__test_pdopage15_parent', 0, $template);
        $children = [];
        foreach (['A', 'B', 'C', 'D', 'E'] as $suffix) {
            $children[] = $this->createResource(
                'Port15Child' . $suffix,
                (int)$parent->get('id'),
                $template
            );
        }
        self::$modx->cacheManager->clearCache();

        $previousGet = $_GET;
        $previousRequest = $_REQUEST;
        $previousStartup = self::$modx->sjscripts;
        $previousLoaded = self::$modx->loadedjscripts;
        $previousJscripts = self::$modx->jscripts;

        try {
            $_GET = [];
            $_REQUEST = [];
            $this->resetStartupScripts();
            // loadJsCss() registers the initialize block via
            // regClientScript(..., plaintext), which lands in jscripts,
            // not in the startup scripts reset above.
            self::$modx->jscripts = [];
            $out = (string)$this->runPdoSnippet('pdoPage', [
                'element' => 'pdoResources',
                'parents' => $parent->get('id'),
                'depth' => 0,
                'limit' => 2,
                'limitOnPage' => 5,
                'ajaxMode' => 'button',
                'ajaxTplMore' => '@INLINE <button data-limit="[[+limit]]">more</button>',
                'page' => 1,
                'sortby' => 'pagetitle',
                'sortdir' => 'ASC',
                'tpl' => '@INLINE [[+pagetitle]];',
            ]);

            // Effective page size 5: all five rows are on page 1.
            $this->assertStringContainsString('Port15ChildE;', $out);
            $startup = (string)self::$modx->getRegisteredClientScripts();
            $this->assertStringContainsString('data-limit=\"5\"', $startup);
            $this->assertStringNotContainsString('data-limit=\"2\"', $startup);
            $this->assertStringContainsString('"pageLimit":5', $startup);
        } finally {
            $_GET = $previousGet;
            $_REQUEST = $previousRequest;
            self::$modx->sjscripts = $previousStartup;
            self::$modx->loadedjscripts = $previousLoaded;
            self::$modx->jscripts = $previousJscripts;
            foreach (array_reverse($children) as $child) {
                $child->remove();
            }
            $parent->remove();
            self::$modx->cacheManager->clearCache();
        }
    }

    public function testPaginationCarriesBemClassesAlongsideLegacy(): void
    {
        // #30: default templates emit BEM classes next to the legacy
        // Bootstrap ones (additive, legacy kept for existing CSS).
        $template = (int)self::$modx->resource->get('template');
        $parent = $this->createResource('__test_pdopage30_parent', 0, $template);
        $children = [];
        foreach (range('A', 'L') as $suffix) {
            $children[] = $this->createResource(
                'Port30Child' . $suffix,
                (int)$parent->get('id'),
                $template
            );
        }
        self::$modx->cacheManager->clearCache();

        $previousGet = $_GET;
        $previousRequest = $_REQUEST;
        $previousStartup = self::$modx->sjscripts;
        $previousLoaded = self::$modx->loadedjscripts;

        $base = [
            'element' => 'pdoResources',
            'parents' => $parent->get('id'),
            'depth' => 0,
            'sortby' => 'pagetitle',
            'sortdir' => 'ASC',
            'tpl' => '@INLINE [[+pagetitle]];',
        ];

        try {
            $_GET = [];
            $_REQUEST = [];

            // Classic pagination, page 2: active item carries both the
            // legacy marks and the BEM element/modifier.
            $this->runPdoSnippet('pdoPage', $base + ['limit' => 2, 'page' => 2]);
            $nav = (string)self::$modx->getPlaceholder('page.nav');
            $this->assertStringContainsString('page-item pagination__item', $nav);
            $this->assertStringContainsString(
                'page-item active pagination__item pagination__item_active',
                $nav
            );
            $this->assertStringContainsString('page-link pagination__link', $nav);

            // Page 1: first/prev are disabled with the BEM modifier.
            $this->runPdoSnippet('pdoPage', $base + ['limit' => 2, 'page' => 1]);
            $nav = (string)self::$modx->getPlaceholder('page.nav');
            $this->assertStringContainsString(
                'page-item disabled pagination__item pagination__item_disabled',
                $nav
            );

            // Modern pagination (pageLimit >= 7): the skip item is a
            // disabled BEM item as well.
            $this->runPdoSnippet('pdoPage', $base + [
                'limit' => 1,
                'page' => 6,
                'pageLimit' => 10,
            ]);
            $nav = (string)self::$modx->getPlaceholder('page.nav');
            $this->assertStringContainsString(
                'page-item disabled pagination__item pagination__item_disabled',
                $nav
            );
            $this->assertStringContainsString(
                'page-item active pagination__item pagination__item_active',
                $nav
            );

            // Last page: next/last fall back to the Empty templates
            // (the stray space in tplPageNextEmpty is fixed too), and
            // the wrapper markup is unchanged.
            $this->runPdoSnippet('pdoPage', $base + ['limit' => 2, 'page' => 6]);
            $nav = (string)self::$modx->getPlaceholder('page.nav');
            $this->assertStringContainsString('<ul class="pagination">', $nav);
            $this->assertStringContainsString(
                'page-item disabled pagination__item pagination__item_disabled',
                $nav
            );
            $this->assertStringNotContainsString('class="page-link" >', $nav);
            $this->assertStringNotContainsString('class="page-link pagination__link" >', $nav);
        } finally {
            $_GET = $previousGet;
            $_REQUEST = $previousRequest;
            self::$modx->sjscripts = $previousStartup;
            self::$modx->loadedjscripts = $previousLoaded;
            foreach (array_reverse($children) as $child) {
                $child->remove();
            }
            $parent->remove();
            self::$modx->cacheManager->clearCache();
        }
    }

    private function resetStartupScripts(): void
    {
        self::$modx->sjscripts = [];
        self::$modx->loadedjscripts = [];
    }

    private function canonicalHref(string $html): string
    {
        $this->assertMatchesRegularExpression('/<link rel="canonical" href="([^"]*)">/', $html);
        preg_match('/<link rel="canonical" href="([^"]*)">/', $html, $matches);

        return $matches[1];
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
