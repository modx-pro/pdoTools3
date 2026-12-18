<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Parsing;

use ModxPro\PdoTools\CoreTools;
use ModxPro\PdoTools\Parsing\Fenom\Fenom;
use ModxPro\PdoTools\Parsing\Parser;
use ModxPro\PdoTools\Tests\TestCase;

class FenomCommentTest extends TestCase
{
    /**
     * Build a Parser whose MODX instance resolves every element lookup
     * to the given chunk, with the Fenom parser and Fenom chunks on.
     */
    private function parserWithChunk(string $chunkContent): Parser
    {
        $element = new \MODX\Revolution\modChunk();
        $element->name = 'test_comment';
        $element->setContent($chunkContent);
        $element->setProperties([]);

        $modx = new class($element) extends \MODX\Revolution\modX {
            /** @var \MODX\Revolution\modChunk */
            public $fakeElement;

            public function __construct($element)
            {
                parent::__construct();
                $this->fakeElement = $element;
            }

            public function getObject($class, $criteria = null)
            {
                return $this->fakeElement;
            }
        };
        $modx->config['pdotools_fenom_parser'] = true;
        $modx->config['pdotools_fenom_default'] = true;
        $tools = new CoreTools($modx, [
            'useFenom' => true,
            'useFenomCache' => false,
            'cachePath' => dirname(__DIR__, 3) . '/tests/tmp/cache/pdotools',
        ]);

        return new Parser($modx, $tools);
    }

    public function testCommentOnlyChunkRenderedByModifierIsStripped(): void
    {
        // #218: the chunk contains only a comment, so the fenomSyntax
        // gate misses it and the chunk is never compiled; the comment
        // used to leak into the page verbatim.
        $parser = $this->parserWithChunk('{* COMMENT_X *}<div>X</div>');
        $content = "{'test_comment' | chunk}";

        $parser->processElementTags('', $content, true, false, '[[', ']]', [], 10);

        $this->assertSame('<div>X</div>', $content);
    }

    public function testCommentStrippedAlongsideRenderedFenomTag(): void
    {
        $parser = $this->parserWithChunk(
            '{* COMMENT_X *}{$_modx->lexicon->load(\'core:default\')}<div>X</div>'
        );
        $content = "{'test_comment' | chunk}";

        $parser->processElementTags('', $content, true, false, '[[', ']]', [], 10);

        // The comment and the Fenom tag leave no trace, the markup stays.
        $this->assertSame('<div>X</div>', $content);
    }

    public function testCommentStrippedWithoutOtherFenomSyntax(): void
    {
        $this->assertSame('Plain', $this->fenom()->process('{* hidden *}Plain', []));
    }

    /**
     * Closed comments are stripped exactly as Fenom's own tokenizer
     * would strip them when compiling the same source.
     */
    public function testClosedCommentsMatchFenomTokenizer(): void
    {
        $sources = [
            'A{* x *}B',
            '{* one *}A{* two *}B',
            "A{* line1\nline2 *}B",
            '{*}A',
            '{**}A',
            '{* a *} b *}c',
            '{* a {* b *} c *}',
        ];
        foreach ($sources as $i => $source) {
            $compiled = $this->fenom()->compileCode($source, 'comment-parity-' . $i . '.tpl');

            $this->assertSame(
                $compiled->fetch([]),
                $this->fenom()->process($source, []),
                'Comment lexing diverged for: ' . $source
            );
        }
    }

    /**
     * @dataProvider unclosedCommentProvider
     */
    public function testUnclosedCommentIsLeftIntact(string $source, string $expected): void
    {
        // Fenom would raise a compile error; uncompiled content must
        // not be mangled or throw.
        $this->assertSame($expected, $this->fenom()->process($source, []));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function unclosedCommentProvider(): array
    {
        return [
            'unclosed' => ['A{* open B', 'A{* open B'],
            'unclosed after closed' => ['A{* closed *}B{* open', 'AB{* open'],
            'first closing wins' => ['{* a *} b *}c', ' b *}c'],
            // A space after '{' is not comment syntax for Fenom.
            'spaced star' => ['{ * }A', '{ * }A'],
        ];
    }

    public function testCommentInsideIgnoreBlockFollowsFenom(): void
    {
        // The closing {/ignore} matches the gate, so this goes through
        // Fenom's compiler, which strips comments inside {ignore} too.
        $this->assertSame('x', $this->fenom()->process('{ignore}{* hidden *}x{/ignore}', []));
    }

    public function testCommentOpeningInsideQuotedTagArgumentIsPreserved(): void
    {
        // The gate matches {var ...}, so Fenom compiles the template and
        // its tokenizer owns comment lexing: a '{*' inside a quoted
        // argument is plain text, not a comment.
        $this->assertSame(
            '{* x *}',
            $this->fenom()->process("{var \$s = '{* x *}'}{\$s}", [])
        );
    }

    public function testCommentStrippedFromCompileErrorFallback(): void
    {
        // {foo bar} passes the gate and fails to compile; the degraded
        // raw result still must not print comments.
        $this->assertSame('{foo bar}', $this->fenom()->process('{* hidden *}{foo bar}', []));
    }

    public function testCommentStrippedFromRuntimeErrorFallback(): void
    {
        // {* ... *}BEFORE {$x|upper} AFTER compiles, then throws at
        // runtime (upper() on an array); the raw fallback keeps the
        // template body but not the comment.
        $out = $this->fenom()->process([
            'content' => '{* RUNTIME218 *}BEFORE {$x|upper} AFTER',
            'binding' => 'modchunk',
            'origin' => '',
            'id' => 21801,
            'name' => 'tpl.runtime.218',
            'elementName' => 'tpl.runtime.218',
        ], ['x' => []]);

        $this->assertSame('BEFORE {$x|upper} AFTER', $out);
    }

    public function testCommentKeptWhenFenomDisabled(): void
    {
        $this->modx->config['pdotools_fenom_default'] = false;
        $tools = new CoreTools($this->modx, ['useFenom' => false]);
        $fenom = new Fenom($this->modx, $tools);

        $this->assertSame('{* kept *}A', $fenom->process('{* kept *}A', []));
    }

    public function testLiteralCommentMarkersInPlainTextFollowFenomSemantics(): void
    {
        // Accepted trade-off of #218: `{* ... *}` is Fenom comment
        // syntax, so content rendered as Fenom drops it even when the
        // rest of the content is not Fenom. This is exactly what Fenom
        // does with the same source whenever it compiles it.
        $this->assertSame('Docs: ', $this->fenom()->process('Docs: {* hidden *}', []));
    }
}
