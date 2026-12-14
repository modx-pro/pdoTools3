<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Integration;

use MODX\Revolution\modDocument;
use MODX\Revolution\modTemplateVar;
use MODX\Revolution\modTemplateVarResource;
use MODX\Revolution\modWebLink;

class SnippetPdoArchiveTest extends ModxTestCase
{
    public function testRunsWithoutFatal(): void
    {
        $out = $this->runPdoSnippet('pdoArchive', [
            'parents' => 0,
            'limit' => 5,
            'showHidden' => 1,
        ]);

        $this->assertTrue(is_string($out) || $out === null);
    }

    public function testStringAndUnparsableDatesAgreeWithTree(): void
    {
        // #79: [[+date]] must format the same normalized date the tree
        // grouped by — string dates parse, unparsable/missing values
        // land in the 1970-01-01 bucket in both places.
        $tv = self::$modx->getObject(modTemplateVar::class, ['name' => 'Port79DateMarker']);
        if (!$tv) {
            $tv = self::$modx->newObject(modTemplateVar::class);
            $tv->set('name', 'Port79DateMarker');
            $tv->set('caption', 'Port79DateMarker');
            $tv->set('type', 'textfield');
            $tv->save();
        }

        $template = (int)self::$modx->resource->get('template');
        $parent = $this->createResource('__test_parch79_parent', 0, $template);
        $strDate = $this->createResource('Parch79Str', (int)$parent->get('id'), $template);
        $badDate = $this->createResource('Parch79Bad', (int)$parent->get('id'), $template);
        $missing = $this->createResource('Parch79Missing', (int)$parent->get('id'), $template);
        $this->setTvValue($tv, $strDate, '2024-01-15 13:45:00');
        $this->setTvValue($tv, $badDate, 'not-a-date');
        self::$modx->cacheManager->clearCache();

        try {
            $out = (string)$this->runPdoSnippet('pdoArchive', [
                'parents' => $parent->get('id'),
                'depth' => 0,
                'dateField' => 'tv.Port79DateMarker',
                'includeTVs' => 'Port79DateMarker',
                'dateFormat' => '%Y-%m-%d %H:%M',
                'tpl' => '@INLINE [[+pagetitle]]|[[+date]];',
                'limit' => 0,
            ]);

            $this->assertStringContainsString('Parch79Str|2024-01-15 13:45', $out);
            $this->assertStringContainsString('Parch79Bad|1970-01-01 00:00', $out);
            $this->assertStringContainsString('Parch79Missing|1970-01-01 00:00', $out);
        } finally {
            foreach ([$missing, $badDate, $strDate, $parent] as $resource) {
                $resource->remove();
            }
            self::$modx->cacheManager->clearCache();
        }
    }

    public function testProgrammaticIncludeUsesArchivePropertiesFallback(): void
    {
        // #52: without $this (direct include), the properties fallback
        // must load pdoArchive's own list: a pdoResources-only key
        // (tplOdd) becomes an additional placeholder, an archive-only
        // key (dateFormat) does not.
        $template = (int)self::$modx->resource->get('template');
        $parent = $this->createResource('__test_parch52_parent', 0, $template);
        $child = $this->createResource('Parch52Child', (int)$parent->get('id'), $template);
        self::$modx->cacheManager->clearCache();

        try {
            $includeArchive = static function () use ($parent) {
                $modx = self::$modx;
                $scriptProperties = [
                    'parents' => $parent->get('id'),
                    'depth' => 0,
                    'limit' => 0,
                    'tpl' => '@INLINE [[+pagetitle]];',
                    // additionalPlaceholders are guaranteed in the
                    // wrapper channel (merged at render), not in rows.
                    'tplWrapper' => '@INLINE [[+tplOdd]]|[[+dateFormat]]|[[+output]]',
                    'tplOdd' => 'MARK52RES',
                    'dateFormat' => 'MARK52DATE',
                ];

                return include MODX_CORE_PATH . 'components/pdotools/elements/snippets/snippet.pdoarchive.php';
            };
            $out = $includeArchive();

            $this->assertIsString($out);
            $this->assertStringContainsString('MARK52RES', (string)$out);
            $this->assertStringNotContainsString('MARK52DATE', (string)$out);
        } finally {
            $child->remove();
            $parent->remove();
            self::$modx->cacheManager->clearCache();
        }
    }

    public function testTotalVarIsOptIn(): void
    {
        // #78: &totalVar only names the placeholder; it is filled
        // only with &setTotal=1 (or inside pdoPage, which forces it),
        // as the lexicon now states. Counting costs an extra derived
        // COUNT query, so the opt-in default is deliberate (#48).
        $template = (int)self::$modx->resource->get('template');
        $parent = $this->createResource('__test_parch78_parent', 0, $template);
        $first = $this->createResource('Parch78A', (int)$parent->get('id'), $template);
        $second = $this->createResource('Parch78B', (int)$parent->get('id'), $template);
        self::$modx->cacheManager->clearCache();
        $previousTotal = self::$modx->getPlaceholder('total78');

        try {
            $out = (string)$this->runPdoSnippet('pdoArchive', [
                'parents' => $parent->get('id'),
                'depth' => 0,
                'totalVar' => 'total78',
                'tpl' => '@INLINE [[+pagetitle]];',
            ]);
            $this->assertStringContainsString('Parch78A', $out);
            $this->assertNull(self::$modx->getPlaceholder('total78'));

            // limit=1 keeps the total (2) different from the rendered
            // row count, pinning "unlimited total" rather than count($rows).
            $out = (string)$this->runPdoSnippet('pdoArchive', [
                'parents' => $parent->get('id'),
                'depth' => 0,
                'totalVar' => 'total78',
                'setTotal' => 1,
                'limit' => 1,
                'tpl' => '@INLINE [[+pagetitle]];',
            ]);
            $this->assertSame(1, substr_count($out, ';'));
            $this->assertSame(2, (int)self::$modx->getPlaceholder('total78'));
        } finally {
            if ($previousTotal === null) {
                self::$modx->unsetPlaceholder('total78');
            } else {
                self::$modx->setPlaceholder('total78', $previousTotal);
            }
            $second->remove();
            $first->remove();
            $parent->remove();
            self::$modx->cacheManager->clearCache();
        }
    }

    public function testIncludeContentGatesContent(): void
    {
        // #80: content may be selected for the weblink target, but it is
        // exposed only with &includeContent=1. The archive declares the
        // property with a false default, so the default call hides it too.
        $template = (int)self::$modx->resource->get('template');
        $parent = $this->createResource('__test_parch80_parent', 0, $template);
        $child = $this->createResource('Parch80Child', (int)$parent->get('id'), $template);
        self::$modx->cacheManager->clearCache();

        try {
            $base = [
                'parents' => $parent->get('id'),
                'depth' => 0,
                'tpl' => '@INLINE [[+pagetitle]]|[[+content]];',
            ];

            $out = (string)$this->runPdoSnippet('pdoArchive', $base);
            $this->assertStringContainsString('Parch80Child|[[+content]];', $out);
            $this->assertStringNotContainsString('test resource Parch80Child', $out);

            $out = (string)$this->runPdoSnippet('pdoArchive', $base + ['includeContent' => 1]);
            $this->assertStringContainsString('Parch80Child|test resource Parch80Child', $out);
        } finally {
            $child->remove();
            $parent->remove();
            self::$modx->cacheManager->clearCache();
        }
    }

    public function testWeblinkLinkResolvesBeforeContentIsHidden(): void
    {
        // #80: content is the weblink target and is removed only after
        // [[+link]] has been computed.
        $template = (int)self::$modx->resource->get('template');
        $parent = $this->createResource('__test_parch80wl_parent', 0, $template);
        $target = $this->createResource('parch80wl-target', 0, $template);
        $weblink = self::$modx->newObject(modWebLink::class);
        $weblink->fromArray([
            'pagetitle' => 'Parch80WlLink',
            'alias' => 'parch80-wl-link',
            'parent' => (int)$parent->get('id'),
            'template' => $template,
            'published' => 1,
            'deleted' => 0,
            'hidemenu' => 1,
            'content' => '[[~' . $target->get('id') . ']]',
        ], '', true, true);
        $weblink->save();
        self::$modx->cacheManager->clearCache();

        try {
            $out = (string)$this->runPdoSnippet('pdoArchive', [
                'parents' => $parent->get('id'),
                'depth' => 0,
                'tpl' => '@INLINE [[+pagetitle]]|[[+link]]|[[+content]];',
            ]);

            $this->assertSame(1, preg_match('/Parch80WlLink\|([^|]+)\|/', $out, $matches));
            $this->assertStringNotContainsString('[[~', $matches[1]);
            $this->assertStringContainsString('|[[+content]];', $out);
        } finally {
            $weblink->remove();
            $target->remove();
            $parent->remove();
            self::$modx->cacheManager->clearCache();
        }
    }

    private function setTvValue(modTemplateVar $tv, modDocument $resource, string $value): void
    {
        $tvValue = self::$modx->getObject(modTemplateVarResource::class, [
            'tmplvarid' => $tv->get('id'),
            'contentid' => $resource->get('id'),
        ]);
        if (!$tvValue) {
            $tvValue = self::$modx->newObject(modTemplateVarResource::class);
            $tvValue->set('tmplvarid', $tv->get('id'));
            $tvValue->set('contentid', $resource->get('id'));
        }
        $tvValue->set('value', $value);
        $tvValue->save();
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
