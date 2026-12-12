<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Support;

use MODX\Revolution\modWebLink;
use ModxPro\PdoTools\Tests\Support\CapturingTools;
use ModxPro\PdoTools\Tests\Support\MenuBuilderHarness;
use ModxPro\PdoTools\Tests\TestCase;

class MenuBuilderFlagsTest extends TestCase
{
    public function testTemplateBranchMergesFlagsAndClasses(): void
    {
        $tools = new CapturingTools($this->modx, [
            'hereId' => 5,
            'firstClass' => 'first',
            'selfClass' => 'self',
            'hereClass' => 'active',
            'tplHere' => '@INLINE here',
            'tpl' => '@INLINE row',
        ]);
        $menu = new MenuBuilderHarness($this->modx, $tools, [5 => 0]);

        $out = $menu->templateBranch([
            'id' => 5,
            'idx' => 1,
            'last' => false,
            'pagetitle' => 'Home',
            'children' => [],
        ]);

        $this->assertSame('@INLINE here', $out);
        $this->assertSame('@INLINE here', $tools->lastChunkName);
        $pls = $tools->lastChunkProperties;
        $this->assertSame(1, $pls['isActive']);
        $this->assertSame(1, $pls['isFirst']);
        $this->assertSame(1, $pls['isHere']);
        $this->assertSame(0, $pls['hasChildren']);
        $this->assertSame(0, $pls['hasChilds']);
        $this->assertSame('Home', $pls['menutitle']);
        $this->assertSame('/id/5', $pls['link']);
        $this->assertStringContainsString('first', $pls['classNames']);
        $this->assertStringContainsString('self', $pls['classNames']);
        $this->assertStringContainsString('active', $pls['classNames']);
    }

    public function testCheckResourceHonoursShowUnsearchableAlias(): void
    {
        // #46 re-review: MenuBuilder must treat an empty
        // showUnsearchable like hideUnsearchable, symmetrically to
        // Fetch::additionalConditions.
        $makeMenu = static function ($showUnsearchable) {
            $modx = new class extends \MODX\Revolution\modX {
                /** @var array<string, mixed>|null */
                public $lastCriteria = null;

                public function getCount($class, $criteria = null)
                {
                    $this->lastCriteria = $criteria;

                    return 1;
                }
            };
            $tools = new CapturingTools($modx, [
                'showHidden' => true,
                'showUnpublished' => true,
                'showUnsearchable' => $showUnsearchable,
            ]);
            $menu = new MenuBuilderHarness($modx, $tools);

            return [$menu, $modx];
        };

        [$menu, $modx] = $makeMenu(false);
        $this->assertTrue($menu->checkResource(5));
        $this->assertSame(1, $modx->lastCriteria['searchable'] ?? null);

        [$menu, $modx] = $makeMenu(true);
        $this->assertTrue($menu->checkResource(5));
        $this->assertArrayNotHasKey('searchable', $modx->lastCriteria ?? []);
    }

    public function testTemplateTreeWithOffsetMarksFirstAndLastRows(): void
    {
        // #56: with an offset (starting idx 3) the first rendered row
        // is still first and the last rendered row is last.
        $tools = new CapturingTools($this->modx, [
            'firstClass' => 'first',
            'lastClass' => 'last',
            'tpl' => '@INLINE row',
        ]);
        $tools->idx = 3;
        $menu = new MenuBuilderHarness($this->modx, $tools);

        $menu->templateTree([
            ['id' => 1, 'pagetitle' => 'A'],
        ]);
        $this->assertSame(1, $tools->lastChunkProperties['isFirst']);
        $this->assertSame(1, $tools->lastChunkProperties['isLast']);
        $this->assertStringContainsString('first', $tools->lastChunkProperties['classNames']);

        $tools->idx = 3;
        $menu->templateTree([
            ['id' => 1, 'pagetitle' => 'A'],
            ['id' => 2, 'pagetitle' => 'B'],
            ['id' => 3, 'pagetitle' => 'C'],
        ]);
        $this->assertSame(5, $tools->lastChunkProperties['idx']);
        $this->assertSame(1, $tools->lastChunkProperties['isLast']);
        $this->assertSame(0, $tools->lastChunkProperties['isFirst']);
    }

    public function testTemplateTreeSkipsEmptyIdRowsInLastBoundary(): void
    {
        // #56 re-review: rows skipped for empty id must not inflate
        // the last-idx boundary.
        $tools = new CapturingTools($this->modx, [
            'firstClass' => 'first',
            'lastClass' => 'last',
            'tpl' => '@INLINE row',
        ]);
        $tools->idx = 3;
        $menu = new MenuBuilderHarness($this->modx, $tools);

        $menu->templateTree([
            ['id' => '', 'pagetitle' => 'Skip'],
            ['id' => 1, 'pagetitle' => 'A'],
            ['id' => 2, 'pagetitle' => 'B'],
        ]);

        $this->assertSame(4, $tools->lastChunkProperties['idx']);
        $this->assertSame(1, $tools->lastChunkProperties['isLast']);
    }

    public function testTemplateBranchChildrenWithOffsetMarkFirstAndLast(): void
    {
        // #56 re-review: the children loop got the same startIdx
        // treatment; children render before their parent chunk.
        $tools = new class($this->modx, [
            'showHidden' => 1,
            'showUnpublished' => 1,
            'firstClass' => 'first',
            'lastClass' => 'last',
            'tpl' => '@INLINE row',
        ]) extends CapturingTools {
            /** @var array<int, array<string, mixed>> */
            public $allChunks = [];

            public function getChunk($name = '', array $properties = [], $fastMode = false)
            {
                $this->allChunks[] = $properties;

                return parent::getChunk($name, $properties, $fastMode);
            }
        };
        $tools->idx = 3;
        $menu = new MenuBuilderHarness($this->modx, $tools);

        $menu->templateTree([
            [
                'id' => 10,
                'pagetitle' => 'P',
                'children' => [
                    ['id' => 11, 'pagetitle' => 'C1'],
                    ['id' => 12, 'pagetitle' => 'C2'],
                ],
            ],
        ]);

        $this->assertCount(3, $tools->allChunks);
        $this->assertSame(3, $tools->allChunks[0]['idx']);
        $this->assertSame(1, $tools->allChunks[0]['isFirst']);
        $this->assertSame(4, $tools->allChunks[1]['idx']);
        $this->assertSame(1, $tools->allChunks[1]['isLast']);
    }

    public function testWebLinkParentKeepsHereClassWhenTargetIsNotCurrent(): void
    {
        // Current resource is child 12 of weblink row 10; the weblink target
        // (child 11) is not the current resource. The weblink itself is on
        // the path, so it must keep isHere/hereClass even though its
        // resolved rowId (11) is not an ancestor of the current resource.
        $tools = new CapturingTools($this->modx, [
            'hereId' => 12,
            'hereClass' => 'active',
            'selfClass' => 'self',
            'useWeblinkUrl' => 1,
            'tpl' => '@INLINE row',
        ]);
        $menu = new MenuBuilderHarness($this->modx, $tools, [10 => 0, 12 => 0]);

        $menu->templateBranch([
            'id' => 10,
            'idx' => 1,
            'last' => false,
            'pagetitle' => 'WL',
            'children' => [11, 12],
            'class_key' => modWebLink::class,
            'content' => '~11',
        ]);

        $pls = $tools->lastChunkProperties;
        $this->assertSame(1, $pls['isHere']);
        $this->assertSame(0, $pls['isActive']);
        $this->assertStringContainsString('active', $pls['classNames']);
        $this->assertStringNotContainsString('self', $pls['classNames']);
    }

    public function testWebLinkTargetIsCurrentKeepsSelfClass(): void
    {
        // Current resource is the weblink target itself: resolved rowId
        // equals hereId, so the row stays active/self as before.
        $tools = new CapturingTools($this->modx, [
            'hereId' => 11,
            'hereClass' => 'active',
            'selfClass' => 'self',
            'useWeblinkUrl' => 1,
            'tpl' => '@INLINE row',
        ]);
        $menu = new MenuBuilderHarness($this->modx, $tools, [10 => 0, 11 => 0]);

        $classes = $menu->getClasses([
            'id' => 10,
            'idx' => 1,
            'last' => false,
            'level' => 1,
            'children' => [11, 12],
            'class_key' => modWebLink::class,
            'content' => '~11',
        ]);

        $this->assertStringContainsString('active', $classes);
        $this->assertStringContainsString('self', $classes);
    }

    public function testGetTplPrefersSpecializedChunk(): void
    {
        $tools = new CapturingTools($this->modx, [
            'hereId' => 9,
            'tplHere' => '@INLINE here',
            'tpl' => '@INLINE row',
        ]);
        $menu = new MenuBuilderHarness($this->modx, $tools, [9 => 0]);

        $this->assertSame(
            '@INLINE here',
            $menu->getTpl(['id' => 9, 'idx' => 2, 'level' => 1, 'children' => 0])
        );
    }

    public function testGetClassesUsesFrozenConfig(): void
    {
        $tools = new CapturingTools($this->modx, [
            'hereId' => 1,
            'firstClass' => 'first',
            'lastClass' => 'last',
        ]);
        $menu = new MenuBuilderHarness($this->modx, $tools);

        $classes = $menu->getClasses([
            'id' => 2,
            'idx' => 1,
            'last' => false,
            'level' => 1,
            'children' => 0,
        ]);
        $this->assertStringContainsString('first', $classes);
    }
}
