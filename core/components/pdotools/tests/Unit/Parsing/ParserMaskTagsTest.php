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

    public function testNestedCallSkipsFenomPass(): void
    {
        // #203: the parent parser re-enters processElementTags()
        // for inner tag content (no [[ ]] wrapper); a second Fenom
        // pass there would consume {$...} from tag parameters.
        // Simulate the nested call by pre-setting the depth counter.
        $parser = $this->parser();
        $depth = new \ReflectionProperty(Parser::class, 'fenomPagePassDepth');
        $depth->setValue($parser, 1);

        $content = '@INLINE {$pagetitle};';
        $parser->processElementTags('[[!snippet]]', $content, true);

        $this->assertSame('@INLINE {$pagetitle};', $content);
        // The counter returns to its preset value after the call.
        $this->assertSame(1, $depth->getValue($parser));
    }

    public function testFenomIfInsideTagParamsSurvives(): void
    {
        $content = 'A [[!snippet? &tpl=`@INLINE {if $x}YES{/if} {$pagetitle};`]] B';

        $this->parser()->processElementTags('', $content, true);

        $this->assertStringContainsString('[[!snippet? &tpl=`@INLINE {if $x}YES{/if} {$pagetitle};`]]', $content);
        $this->assertStringNotContainsString('pdotools_masked_tag_', $content);
    }

    public function testContentWithoutFenomSyntaxSkipsMasking(): void
    {
        // No Fenom syntax anywhere: masking is skipped entirely
        // (maskFenomSyntaxTags early return), content unchanged.
        $content = 'A [[+foo203]] B plain203 C';

        $this->parser()->processElementTags('', $content, true);

        $this->assertSame('A [[+foo203]] B plain203 C', $content);
    }

    public function testMaskKeyCollisionWithLiteralContent(): void
    {
        // A literal mask key already present in the content forces
        // the suffixed key; the literal text itself must survive
        // masking/restore untouched.
        $tag = '[[!snippet? &tpl=`@INLINE {$pagetitle};`]]';
        $key = 'pdotools_masked_tag_' . md5($tag);
        $content = 'X ' . $key . ' ' . $tag . ' Y {$user203}';

        $this->parser()->processElementTags('', $content, true);

        $this->assertStringContainsString($key . ' ' . $tag, $content);
        $this->assertStringContainsString('Y U203', $content);
        $this->assertStringNotContainsString($key . '_1', $content);
    }

    public function testCommentInsideTagParamsSurvivesPagePass(): void
    {
        // #218: comments are stripped by the Fenom pass even when no
        // other Fenom syntax is present, so a comment inside a MODX tag
        // parameter must still be masked with the tag.
        $tag = '[[!snippet? &tpl=`@INLINE {* keep *}plain;`]]';
        $content = 'A ' . $tag . ' B';

        $this->parser()->processElementTags('', $content, true);

        $this->assertStringContainsString($tag, $content);
        $this->assertStringNotContainsString('pdotools_masked_tag_', $content);
    }

    public function testCommentOnlyPageContentIsStripped(): void
    {
        // #218: no other Fenom syntax, so the page is not compiled; the
        // comment is still stripped by the pass.
        $content = 'A {* drop *} B';

        $this->parser()->processElementTags('', $content, true);

        $this->assertSame('A  B', $content);
    }

    public function testCommentOutsideTagsIsStrippedByPagePass(): void
    {
        $content = 'A {* drop *} B {$user203} C';

        $this->parser()->processElementTags('', $content, true);

        $this->assertStringNotContainsString('drop', $content);
        $this->assertStringContainsString('B U203 C', $content);
    }

    public function testPlainTagsAreUntouched(): void
    {
        $content = 'A [[+foo203]] B {$user203} C';

        $this->parser()->processElementTags('', $content, true);

        $this->assertStringContainsString('[[+foo203]]', $content);
        $this->assertStringContainsString('U203', $content);
    }
}
