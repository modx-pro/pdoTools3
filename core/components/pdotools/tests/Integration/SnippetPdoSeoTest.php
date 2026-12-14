<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Integration;

use MODX\Revolution\modDocument;
use MODX\Revolution\modTemplateVar;
use MODX\Revolution\modTemplateVarResource;

class SnippetPdoSeoTest extends ModxTestCase
{
    /** @var array<string, mixed> */
    private array $previousPlaceholders = [];

    /** @var string[] */
    private array $placeholderKeys = [
        'seoTitle', 'seoDescription', 'seoImage', 'seoCanonical', 'seoRobots',
        'seoUrl', 'seoType', 'seoLocale', 'seoSiteName', 'seoTwitterSite', 'seoTwitterCard',
        'seoPublishedTime', 'seoModifiedTime', 'jsonLd', 'seoHeadBlock',
    ];

    private ?modDocument $previousResource = null;

    private ?modTemplateVar $ogImageTv = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousResource = self::$modx->resource instanceof modDocument
            ? self::$modx->resource
            : null;
        foreach ($this->placeholderKeys as $key) {
            $this->previousPlaceholders[$key] = self::$modx->getPlaceholder($key);
        }
    }

    protected function tearDown(): void
    {
        self::$modx->resource = $this->previousResource;
        // #145: remove the og_image TV and its values created by
        // this class (the cross-instance render redeclare fatal is
        // handled in ModxTestCase; this is plain test isolation).
        if ($this->ogImageTv) {
            $values = self::$modx->getCollection(modTemplateVarResource::class, [
                'tmplvarid' => $this->ogImageTv->get('id'),
            ]);
            foreach ($values ?: [] as $value) {
                $value->remove();
            }
            $this->ogImageTv->remove();
            $this->ogImageTv = null;
            self::$modx->cacheManager->clearCache();
        }
        foreach ($this->previousPlaceholders as $key => $value) {
            self::$modx->setPlaceholder($key, $value);
        }
        unset($_GET['page'], $_GET['query']);
        parent::tearDown();
    }

    public function testDefaultPlaceholders(): void
    {
        // #145: one call populates every placeholder; the title is
        // delegated to pdoTitle (longtitle + parent segment), the
        // description falls back description -> introtext with tags
        // stripped, the image is absolutized.
        $tree = $this->createTree();
        try {
            // pdoTitle builds its crumbs for the current resource.
            self::$modx->resource = $tree['child'];
            $out = $this->runPdoSnippet('pdoSeo', ['id' => $tree['child']->get('id')]);
            $this->assertSame('', (string)$out);

            $this->assertStringContainsString('SeoChild145 Long', (string)self::$modx->getPlaceholder('seoTitle'));
            $this->assertStringContainsString('SeoParent145', (string)self::$modx->getPlaceholder('seoTitle'));
            $this->assertSame(
                'Intro description 145 with tags and spaces',
                self::$modx->getPlaceholder('seoDescription')
            );
            $this->assertMatchesRegularExpression(
                '#^https?://[^ ]*/assets/img/seo145\.jpg$#',
                (string)self::$modx->getPlaceholder('seoImage')
            );
            $this->assertStringContainsString('://', (string)self::$modx->getPlaceholder('seoCanonical'));
            $this->assertSame((string)self::$modx->getPlaceholder('seoUrl'), (string)self::$modx->getPlaceholder('seoCanonical'));
            $this->assertSame('index,follow', self::$modx->getPlaceholder('seoRobots'));
            $this->assertSame('website', self::$modx->getPlaceholder('seoType'));
            $this->assertSame('summary_large_image', self::$modx->getPlaceholder('seoTwitterCard'));

            $decoded = json_decode((string)self::$modx->getPlaceholder('jsonLd'), true);
            $this->assertIsArray($decoded);
            $this->assertSame('BreadcrumbList', $decoded['@graph'][1]['@type'] ?? null);
            $names = array_column($decoded['@graph'][1]['itemListElement'] ?? [], 'name');
            $this->assertContains('SeoParent145', $names);
            $this->assertContains('SeoChild145', $names);
        } finally {
            $this->removeTree($tree);
        }
    }

    public function testPaginationAndSearchRobots(): void
    {
        $tree = $this->createTree();
        try {
            $_GET['page'] = '2';
            $this->runPdoSnippet('pdoSeo', ['id' => $tree['child']->get('id')]);
            $this->assertStringContainsString('page=2', (string)self::$modx->getPlaceholder('seoCanonical'));
            $this->assertStringNotContainsString('page=2', (string)self::$modx->getPlaceholder('seoUrl'));
            $this->assertSame('noindex,follow', self::$modx->getPlaceholder('seoRobots'));
            unset($_GET['page']);

            $_GET['query'] = 'abc145';
            $this->runPdoSnippet('pdoSeo', ['id' => $tree['child']->get('id')]);
            $this->assertSame('noindex,follow', self::$modx->getPlaceholder('seoRobots'));
        } finally {
            $this->removeTree($tree);
        }
    }

    public function testTitleTplPathAndTplHead(): void
    {
        $tree = $this->createTree();
        try {
            $out = $this->runPdoSnippet('pdoSeo', [
                'id' => $tree['child']->get('id'),
                'usePdoTitle' => 0,
                'titleTpl' => '@INLINE [[+pagetitle]] — [[+site_name]]',
                'tplHead' => '@INLINE <title>[[+seoTitle]]</title>',
            ]);
            $this->assertStringContainsString('<title>SeoChild145 — ', (string)$out);
            $this->assertStringContainsString((string)self::$modx->getOption('site_name', null, ''), (string)$out);

            // titleField is live in both paths: [[+title]] in the
            // manual template, and forwarded to pdoTitle when delegating.
            $out = $this->runPdoSnippet('pdoSeo', [
                'id' => $tree['child']->get('id'),
                'usePdoTitle' => 0,
                'titleField' => 'longtitle',
                'titleTpl' => '@INLINE [[+title]]',
            ]);
            $this->assertSame('SeoChild145 Long Title', self::$modx->getPlaceholder('seoTitle'));

            self::$modx->resource = $tree['child'];
            $this->runPdoSnippet('pdoSeo', [
                'id' => $tree['child']->get('id'),
                'titleField' => 'pagetitle',
            ]);
            $this->assertStringContainsString('SeoChild145', (string)self::$modx->getPlaceholder('seoTitle'));
            $this->assertStringNotContainsString('Long Title', (string)self::$modx->getPlaceholder('seoTitle'));

            $out = $this->runPdoSnippet('pdoSeo', [
                'id' => $tree['child']->get('id'),
                'tplHead' => '@INLINE H:[[+seoTitle]]',
                'toPlaceholder' => 'seoHeadBlock',
            ]);
            $this->assertSame('', (string)$out);
            $this->assertStringStartsWith('H:', (string)self::$modx->getPlaceholder('seoHeadBlock'));
        } finally {
            $this->removeTree($tree);
        }
    }

    public function testEscapingAndJsonLdValidity(): void
    {
        $tree = $this->createTree();
        try {
            $this->runPdoSnippet('pdoSeo', ['id' => $tree['quoted']->get('id')]);

            $title = (string)self::$modx->getPlaceholder('seoTitle');
            $this->assertStringContainsString('&quot;', $title);
            $this->assertStringContainsString('&lt;em&gt;', $title);

            $rawJsonLd = (string)self::$modx->getPlaceholder('jsonLd');
            $this->assertStringNotContainsString('<em>', $rawJsonLd);
            $decoded = json_decode($rawJsonLd, true);
            $this->assertIsArray($decoded);
            $this->assertSame('WebPage', $decoded['@graph'][0]['@type'] ?? null);
        } finally {
            $this->removeTree($tree);
        }
    }

    public function testDescriptionTruncationIsMbSafe(): void
    {
        $tree = $this->createTree();
        try {
            $this->runPdoSnippet('pdoSeo', [
                'id' => $tree['quoted']->get('id'),
                'descriptionMaxLength' => 20,
            ]);
            $description = (string)self::$modx->getPlaceholder('seoDescription');
            $this->assertTrue(mb_check_encoding($description, 'UTF-8'));
            $this->assertLessThanOrEqual(23, mb_strlen($description, 'UTF-8'));
            $this->assertStringStartsWith('Описание', $description);
            $this->assertStringEndsWith('…', $description);
            $this->assertStringNotContainsString('длинное', $description);
        } finally {
            $this->removeTree($tree);
        }
    }

    public function testMissingResourceSetsEmptyPlaceholders(): void
    {
        $out = $this->runPdoSnippet('pdoSeo', ['id' => 999999999]);
        $this->assertSame('', (string)$out);
        $this->assertSame('', self::$modx->getPlaceholder('seoTitle'));
        $this->assertSame('', self::$modx->getPlaceholder('seoCanonical'));
        $this->assertSame('', self::$modx->getPlaceholder('jsonLd'));
    }

    /** @return array{parent: modDocument, child: modDocument, quoted: modDocument} */
    private function createTree(): array
    {
        $template = (int)self::$modx->resource->get('template');
        $parent = $this->createResource('SeoParent145', 0, $template);
        $child = $this->createResource('SeoChild145', (int)$parent->get('id'), $template, [
            'longtitle' => 'SeoChild145 Long Title',
            'introtext' => '<p>Intro  description   145 with <b>tags</b> and spaces</p>',
        ]);
        $quoted = $this->createResource('SeoQuoted145', (int)$parent->get('id'), $template, [
            'pagetitle' => 'Seo "Quoted" <em>145</em>',
            'introtext' => 'Описание сорок пять длинное описание для обрезки текста',
        ]);
        $this->ogImageTv = $this->ensureTv('og_image');
        $this->setTvValue($this->ogImageTv, (int)$child->get('id'), '/assets/img/seo145.jpg');
        self::$modx->cacheManager->clearCache();
        self::$modx->getContext('web')->prepare(true);

        return ['parent' => $parent, 'child' => $child, 'quoted' => $quoted];
    }

    /** @param array{parent: modDocument, child: modDocument, quoted: modDocument} $tree */
    private function removeTree(array $tree): void
    {
        $tree['child']->remove();
        $tree['quoted']->remove();
        $tree['parent']->remove();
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
            'content' => 'seo resource ' . $pagetitle,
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
