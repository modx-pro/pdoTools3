<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Parsing;

use ModxPro\PdoTools\CoreTools;
use ModxPro\PdoTools\Parsing\Parser;
use ModxPro\PdoTools\Tests\TestCase;

class ParserMaskTagsTest extends TestCase
{
    private function parser(): Parser
    {
        $this->modx->config['pdotools_fenom_parser'] = true;
        $tools = new CoreTools($this->modx, ['useFenom' => true]);
        $this->modx->setPlaceholder('user203', 'U203');

        return new Parser($this->modx, $tools);
    }

    public function testFenomSyntaxInsideTagParamsSurvivesPagePass(): void
    {
        // #203: {$...} inside a MODX tag parameter belongs to the
        // snippet call, not to the page-level Fenom pass.
        $content = 'A [[!pdoResources? &tpl=`@INLINE {$pagetitle};`]] B {$user203} C';

        $this->parser()->processElementTags('', $content, true);

        $this->assertStringContainsString('[[!pdoResources? &tpl=`@INLINE {$pagetitle};`]]', $content);
        $this->assertStringContainsString('B U203 C', $content);
        $this->assertStringNotContainsString('pdotools_masked_tag_', $content);
    }

    public function testNestedModxTagInsideParamsSurvives(): void
    {
        $content = 'A [[!pdoResources? &tpl=`@INLINE [[+inner203]] {$pagetitle};`]] B';

        $this->parser()->processElementTags('', $content, true);

        $this->assertStringContainsString('[[!pdoResources? &tpl=`@INLINE [[+inner203]] {$pagetitle};`]]', $content);
        $this->assertStringNotContainsString('pdotools_masked_tag_', $content);
    }

    public function testDuplicateTagsAreAllRestored(): void
    {
        $tag = '[[!pdoResources? &tpl=`@INLINE {$pagetitle};`]]';
        $content = $tag . ' mid ' . $tag;

        $this->parser()->processElementTags('', $content, true);

        $this->assertSame($tag . ' mid ' . $tag, $content);
    }

    public function testPlainTagsAreUntouched(): void
    {
        $content = 'A [[+foo203]] B {$user203} C';

        $this->parser()->processElementTags('', $content, true);

        $this->assertStringContainsString('[[+foo203]]', $content);
        $this->assertStringContainsString('U203', $content);
    }
}
