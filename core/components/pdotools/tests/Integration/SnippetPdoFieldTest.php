<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Integration;

use MODX\Revolution\modDocument;
use MODX\Revolution\modTemplateVar;
use MODX\Revolution\modTemplateVarResource;

class SnippetPdoFieldTest extends ModxTestCase
{
    public function testReadsPagetitle(): void
    {
        $out = $this->runPdoSnippet('pdoField', [
            'id' => self::$modx->resource->id,
            'field' => 'pagetitle',
        ]);

        $this->assertIsString($out);
        $this->assertSame(self::$modx->resource->get('pagetitle'), $out);
    }

    public function testUltimateAloneSelectsTopmostAncestor(): void
    {
        // #72: &ultimate without &top/&topLevel climbs to the root
        // ancestor; the string 'false' means off.
        $template = (int)self::$modx->resource->get('template');
        $root = $this->createResource('__test_pfield72_root', 0, $template);
        $mid = $this->createResource('__test_pfield72_mid', (int)$root->get('id'), $template);
        $leaf = $this->createResource('__test_pfield72_leaf', (int)$mid->get('id'), $template);
        self::$modx->cacheManager->clearCache();
        // getParentIds() walks the context resource map built at
        // initialize() time; force a rebuild so the new chain is seen.
        self::$modx->getContext('web')->prepare(true);

        try {
            $out = $this->runPdoSnippet('pdoField', [
                'id' => $leaf->get('id'),
                'field' => 'pagetitle',
                'ultimate' => 1,
            ]);
            $this->assertSame('__test_pfield72_root', $out);

            $off = $this->runPdoSnippet('pdoField', [
                'id' => $leaf->get('id'),
                'field' => 'pagetitle',
                'ultimate' => 'false',
            ]);
            $this->assertSame('__test_pfield72_leaf', $off);
        } finally {
            foreach ([$leaf, $mid, $root] as $resource) {
                $resource->remove();
            }
            self::$modx->cacheManager->clearCache();
        }
    }

    public function testMixedCaseTvNameResolvesByExactAndLowerCase(): void
    {
        // #74: the TV name must not be lowercased before includeTVs —
        // on binary collations the lookup then misses entirely; on
        // the default ci collation both spellings resolve.
        $tv = self::$modx->getObject(modTemplateVar::class, ['name' => 'Port74IntMarker']);
        if (!$tv) {
            $tv = self::$modx->newObject(modTemplateVar::class);
            $tv->set('name', 'Port74IntMarker');
            $tv->set('caption', 'Port74IntMarker');
            $tv->set('type', 'textfield');
            $tv->save();
        }
        $resource = $this->createResource(
            '__test_pfield74_tv',
            0,
            (int)self::$modx->resource->get('template')
        );
        $tvValue = self::$modx->getObject(modTemplateVarResource::class, [
            'tmplvarid' => $tv->get('id'),
            'contentid' => $resource->get('id'),
        ]);
        if (!$tvValue) {
            $tvValue = self::$modx->newObject(modTemplateVarResource::class);
            $tvValue->set('tmplvarid', $tv->get('id'));
            $tvValue->set('contentid', $resource->get('id'));
        }
        $tvValue->set('value', 'INT74_OK');
        $tvValue->save();
        self::$modx->cacheManager->clearCache();
        self::$modx->getContext('web')->prepare(true);

        try {
            $exact = $this->runPdoSnippet('pdoField', [
                'id' => $resource->get('id'),
                'field' => 'Port74IntMarker',
            ]);
            $this->assertSame('INT74_OK', $exact);

            $lower = $this->runPdoSnippet('pdoField', [
                'id' => $resource->get('id'),
                'field' => 'port74intmarker',
            ]);
            $this->assertSame('INT74_OK', $lower);
        } finally {
            $tvValue->remove();
            $resource->remove();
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
            'hidemenu' => 1,
            'content' => 'test resource ' . $pagetitle,
        ], '', true, true);
        $resource->save();

        return $resource;
    }
}
