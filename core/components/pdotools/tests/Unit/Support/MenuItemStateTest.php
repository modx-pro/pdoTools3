<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Support;

use MODX\Revolution\modWebLink;
use ModxPro\PdoTools\Support\MenuItemState;
use PHPUnit\Framework\TestCase;

class MenuItemStateTest extends TestCase
{
    public function testSelfRowFlags(): void
    {
        $state = MenuItemState::fromRow(
            [
                'id' => 42,
                'idx' => 1,
                'last' => false,
                'level' => 1,
                'children' => 3,
                'template' => 1,
                'link_attributes' => '',
            ],
            ['hereId' => 42, 'displayStart' => true],
            true
        );

        $this->assertTrue($state->isFirst);
        $this->assertFalse($state->isLast);
        $this->assertTrue($state->isActive);
        $this->assertTrue($state->isHere);
        $this->assertTrue($state->hasChildren);
        $this->assertTrue($state->isStart);
        $this->assertFalse($state->isInner);
        $this->assertSame(1, $state->placeholders()['hasChildren']);
        $this->assertSame(1, $state->placeholders()['hasChilds']);
    }

    public function testOffsetFirstRowUsesFirstFlag(): void
    {
        // #56: with an offset the first rendered row has idx > 1;
        // the explicit 'first' flag from MenuBuilder must win.
        $state = MenuItemState::fromRow(
            [
                'id' => 7,
                'idx' => 3,
                'first' => true,
                'last' => false,
                'level' => 1,
                'children' => 0,
                'template' => 1,
                'link_attributes' => '',
            ],
            ['hereId' => 0, 'firstClass' => 'first'],
            false
        );

        $this->assertTrue($state->isFirst);
        $this->assertStringContainsString('first', $state->classes());

        $legacy = MenuItemState::fromRow(
            [
                'id' => 7,
                'idx' => 3,
                'level' => 1,
                'children' => 0,
                'template' => 1,
                'link_attributes' => '',
            ],
            ['hereId' => 0],
            false
        );
        $this->assertFalse($legacy->isFirst);

        // An explicit first=false beats the legacy idx===1 fallback.
        $notFirst = MenuItemState::fromRow(
            [
                'id' => 7,
                'idx' => 1,
                'first' => false,
                'level' => 1,
                'children' => 0,
                'template' => 1,
                'link_attributes' => '',
            ],
            ['hereId' => 0],
            false
        );
        $this->assertFalse($notFirst->isFirst);

        // Single-row list: both flags set, but classes give firstClass only.
        $single = MenuItemState::fromRow(
            [
                'id' => 7,
                'idx' => 3,
                'first' => true,
                'last' => true,
                'level' => 1,
                'children' => 0,
                'template' => 1,
                'link_attributes' => '',
            ],
            ['hereId' => 0, 'firstClass' => 'first', 'lastClass' => 'last'],
            false
        );
        $this->assertTrue($single->isFirst);
        $this->assertTrue($single->isLast);
        $this->assertSame('first', $single->classes());
    }

    public function testTplKeyPrefersTplHereWhenConfigured(): void
    {
        $config = ['hereId' => 5, 'tplHere' => '@INLINE here'];
        $state = MenuItemState::fromRow(
            [
                'id' => 5,
                'idx' => 2,
                'last' => true,
                'level' => 1,
                'children' => 0,
            ],
            $config,
            true
        );

        $this->assertSame('tplHere', $state->tplKey());

        $without = MenuItemState::fromRow(
            [
                'id' => 5,
                'idx' => 2,
                'last' => true,
                'level' => 1,
                'children' => 0,
            ],
            ['hereId' => 5],
            true
        );
        $this->assertNull($without->tplKey());
    }

    public function testCategoryAndParentTpl(): void
    {
        $state = MenuItemState::fromRow(
            [
                'id' => 9,
                'idx' => 2,
                'last' => false,
                'level' => 2,
                'children' => 2,
                'template' => 0,
                'link_attributes' => '',
            ],
            ['hereId' => 99, 'tplCategoryFolder' => '@INLINE cat'],
            false
        );

        $this->assertTrue($state->isCategory);
        $this->assertTrue($state->isInner);
        $this->assertSame('tplCategoryFolder', $state->tplKey());

        $parentOnly = MenuItemState::fromRow(
            [
                'id' => 9,
                'idx' => 2,
                'last' => false,
                'level' => 2,
                'children' => 2,
                'template' => 0,
                'link_attributes' => '',
            ],
            ['hereId' => 99, 'tplParentRow' => '@INLINE parent'],
            false
        );
        $this->assertSame('tplParentRow', $parentOnly->tplKey());
    }

    public function testCategoryFromLinkAttributesAtOffsetZero(): void
    {
        $state = MenuItemState::fromRow(
            [
                'id' => 9,
                'idx' => 1,
                'last' => false,
                'level' => 1,
                'children' => 2,
                'template' => 3,
                'link_attributes' => 'category',
            ],
            ['hereId' => 99],
            false
        );

        $this->assertTrue($state->isCategory);
    }

    public function testWeblinkRowIdAndClasses(): void
    {
        $state = MenuItemState::fromRow(
            [
                'id' => 10,
                'idx' => 1,
                'last' => false,
                'level' => 1,
                'children' => 0,
                'class_key' => modWebLink::class,
                'content' => '[[~20]]',
            ],
            [
                'hereId' => 20,
                'useWeblinkUrl' => true,
                'firstClass' => 'first',
                'selfClass' => 'self',
                'hereClass' => 'active',
                'webLinkClass' => 'weblink',
            ],
            true
        );

        $this->assertSame(20, $state->rowId);
        $this->assertTrue($state->isActive);
        $this->assertTrue($state->isWebLink);
        $classes = $state->classes();
        $this->assertStringContainsString('first', $classes);
        $this->assertStringContainsString('self', $classes);
        $this->assertStringContainsString('active', $classes);
        $this->assertStringContainsString('weblink', $classes);
    }
}
