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

    public function testUltimateTopIdSelectsAncestorItself(): void
    {
        // #73: &topId is the dedicated ancestor-id parameter for
        // ultimate mode and returns that ancestor itself; &top is a
        // deprecated alias there keeping its previous result (the
        // child of the named ancestor), and topLevel counting no
        // longer includes the getParentIds() 0 sentinel.
        $template = (int)self::$modx->resource->get('template');
        $created = [];

        try {
            $root = $this->createResource('__test_pfield73_root', 0, $template);
            $created[] = $root;
            $a = $this->createResource('__test_pfield73_a', (int)$root->get('id'), $template);
            $created[] = $a;
            $b = $this->createResource('__test_pfield73_b', (int)$a->get('id'), $template);
            $created[] = $b;
            $leaf = $this->createResource('__test_pfield73_leaf', (int)$b->get('id'), $template);
            $created[] = $leaf;
            self::$modx->cacheManager->clearCache();
            self::$modx->getContext('web')->prepare(true);

            $out = $this->runPdoSnippet('pdoField', [
                'id' => $leaf->get('id'),
                'field' => 'pagetitle',
                'ultimate' => 1,
                'topId' => (int)$a->get('id'),
            ]);
            $this->assertSame('__test_pfield73_a', $out);

            // Deprecated alias: previous result preserved (the child
            // of the named ancestor), unlike topId above.
            $out = $this->runPdoSnippet('pdoField', [
                'id' => $leaf->get('id'),
                'field' => 'pagetitle',
                'ultimate' => 1,
                'top' => (int)$a->get('id'),
            ]);
            $this->assertSame('__test_pfield73_b', $out);

            // A null topId behaves like an unset one (alias path).
            $out = $this->runPdoSnippet('pdoField', [
                'id' => $leaf->get('id'),
                'field' => 'pagetitle',
                'ultimate' => 1,
                'topId' => null,
                'top' => (int)$a->get('id'),
            ]);
            $this->assertSame('__test_pfield73_b', $out);

            // topLevel=2: stop when fewer than 2 ancestors remain
            // (the 0 sentinel no longer inflates the count).
            $out = $this->runPdoSnippet('pdoField', [
                'id' => $leaf->get('id'),
                'field' => 'pagetitle',
                'ultimate' => 1,
                'topLevel' => 2,
            ]);
            $this->assertSame('__test_pfield73_a', $out);

            // topId without ultimate is ignored.
            $out = $this->runPdoSnippet('pdoField', [
                'id' => $leaf->get('id'),
                'field' => 'pagetitle',
                'topId' => (int)$a->get('id'),
            ]);
            $this->assertSame('__test_pfield73_leaf', $out);
        } finally {
            foreach (array_reverse($created) as $resource) {
                $resource->remove();
            }
            self::$modx->cacheManager->clearCache();
            self::$modx->getContext('web')->prepare(true);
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

    public function testShortClassNameResolvesAsResource(): void
    {
        // #75: the legacy short class name ('modResource', as in 2.x)
        // must pass the strict resource check, otherwise the parent
        // climb (top/ultimate) and both TV branches are silently
        // disabled. A leading-slash FQCN and a short descendant name
        // ('modDocument') resolve the same way; a non-resource class
        // stays rejected.
        $tv = self::$modx->getObject(modTemplateVar::class, ['name' => 'Port75IntMarker']);
        if (!$tv) {
            $tv = self::$modx->newObject(modTemplateVar::class);
            $tv->set('name', 'Port75IntMarker');
            $tv->set('caption', 'Port75IntMarker');
            $tv->set('type', 'textfield');
            $tv->save();
        }
        $template = (int)self::$modx->resource->get('template');
        $created = [];
        $tvValue = null;

        try {
            $parent = $this->createResource('__test_pfield75_parent', 0, $template);
            $created[] = $parent;
            $child = $this->createResource('__test_pfield75_child', (int)$parent->get('id'), $template);
            $created[] = $child;
            $tvValue = self::$modx->getObject(modTemplateVarResource::class, [
                'tmplvarid' => $tv->get('id'),
                'contentid' => $child->get('id'),
            ]);
            if (!$tvValue) {
                $tvValue = self::$modx->newObject(modTemplateVarResource::class);
                $tvValue->set('tmplvarid', $tv->get('id'));
                $tvValue->set('contentid', $child->get('id'));
            }
            $tvValue->set('value', 'INT75_OK');
            $tvValue->save();
            self::$modx->cacheManager->clearCache();
            self::$modx->getContext('web')->prepare(true);

            $out = $this->runPdoSnippet('pdoField', [
                'id' => $child->get('id'),
                'field' => 'Port75IntMarker',
                'class' => 'modResource',
            ]);
            $this->assertSame('INT75_OK', $out);

            $out = $this->runPdoSnippet('pdoField', [
                'id' => $child->get('id'),
                'field' => 'pagetitle',
                'class' => 'modResource',
                'top' => 1,
            ]);
            $this->assertSame('__test_pfield75_parent', $out);

            $out = $this->runPdoSnippet('pdoField', [
                'id' => $child->get('id'),
                'field' => 'Port75IntMarker',
                'class' => 'modDocument',
            ]);
            $this->assertSame('INT75_OK', $out);

            $out = $this->runPdoSnippet('pdoField', [
                'id' => $child->get('id'),
                'field' => 'Port75IntMarker',
                'class' => '\\MODX\\Revolution\\modResource',
            ]);
            $this->assertSame('INT75_OK', $out);

            $out = $this->runPdoSnippet('pdoField', [
                'id' => $child->get('id'),
                'field' => 'Port75IntMarker',
                'class' => 'modUser',
            ]);
            $this->assertSame('', $out);

            // Differently cased and whitespace-padded spellings
            // canonicalize the same way (#75 review).
            $out = $this->runPdoSnippet('pdoField', [
                'id' => $child->get('id'),
                'field' => 'Port75IntMarker',
                'class' => 'modresource',
            ]);
            $this->assertSame('INT75_OK', $out);

            $out = $this->runPdoSnippet('pdoField', [
                'id' => $child->get('id'),
                'field' => 'Port75IntMarker',
                'class' => '  modResource  ',
            ]);
            $this->assertSame('INT75_OK', $out);

            // An unknown class name stays unresolvable and is not
            // promoted to a resource.
            $out = $this->runPdoSnippet('pdoField', [
                'id' => $child->get('id'),
                'field' => 'Port75IntMarker',
                'class' => 'NoSuchClass75',
            ]);
            $this->assertSame('', $out);
        } finally {
            if ($tvValue) {
                $tvValue->remove();
            }
            foreach (array_reverse($created) as $resource) {
                $resource->remove();
            }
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
