<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Integration;

use MODX\Revolution\modDocument;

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
