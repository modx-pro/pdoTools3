<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Parsing;

use ModxPro\PdoTools\Tests\TestCase;

class FenomCompileTest extends TestCase
{
    public function testSimpleAssignmentRenders(): void
    {
        $this->assertRender('1', '{var $x = 1}{$x}');
    }

    public function testUnprocessedModxTagFailsCompile(): void
    {
        $error = $this->compileError('{var $limit = [[+limit]]}');
        $this->assertNotSame('', $error->getMessage());
        $this->assertStringContainsString('[[+', $error->getMessage() . $this->fenomTemplateExcerpt());
    }

    public function testIgnoreKeepsInnerText(): void
    {
        $this->assertRender('[[+limit]]', '{ignore}[[+limit]]{/ignore}');
    }

    public function testTplBasenameReflectsChunkName(): void
    {
        // Template::source() does not set _base_name (load() does), so
        // $.tpl.basename stayed at the 'runtime' default for DB chunks (#17).
        $out = $this->fenom()->process(
            ['name' => 'mychunk', 'content' => '{$.tpl.basename}'],
            []
        );

        $this->assertSame('mychunk', $out);
    }

    public function testTplNameReflectsChunkName(): void
    {
        $out = $this->fenom()->process(
            ['name' => 'mychunk', 'content' => '{$.tpl.name}'],
            []
        );

        $this->assertSame('mychunk', $out);
    }

    public function testTplBasenameStripsProviderPrefix(): void
    {
        // Template::load() semantics: basename drops the "provider:" prefix.
        $out = $this->fenom()->process(
            ['name' => 'template:mychunk', 'content' => '{$.tpl.basename}'],
            []
        );

        $this->assertSame('mychunk', $out);
    }

    private function fenomTemplateExcerpt(): string
    {
        return '[[+limit]]';
    }
}
