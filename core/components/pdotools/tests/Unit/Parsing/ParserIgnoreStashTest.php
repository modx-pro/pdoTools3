<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Parsing;

use ModxPro\PdoTools\CoreTools;
use ModxPro\PdoTools\Parsing\Parser;
use ModxPro\PdoTools\Tests\TestCase;

class ParserIgnoreStashTest extends TestCase
{
    private function parser(): Parser
    {
        $this->modx->config['pdotools_fenom_parser'] = true;
        $tools = new CoreTools($this->modx, ['useFenom' => true]);

        return new Parser($this->modx, $tools);
    }

    /**
     * Emulate the nested chunk pass: depth is preset to 1, so Fenom
     * does not run and the {ignore} wrapper survives (#203).
     */
    private function nestedPass(Parser $parser, string &$content): void
    {
        $depth = new \ReflectionProperty(Parser::class, 'fenomPagePassDepth');
        $depth->setValue($parser, 1);
        try {
            $parser->processElementTags('[[$chunk554]]', $content, true);
        } finally {
            $depth->setValue($parser, 0);
        }
    }

    public function testIgnoreBodyFromNestedPassIsNotStashedTwice(): void
    {
        // #554: an uncached chunk is parsed in a nested pass after the page
        // Fenom pass, so {ignore} is stashed without Fenom consuming the
        // wrapper. The next page pass must not extract the stashed key again.
        $parser = $this->parser();
        $body = '<script>var d554 = {a: 1};</script>';
        $content = 'I554_BEGIN {ignore}' . $body . '{/ignore} I554_END';

        $this->nestedPass($parser, $content);
        // The wrapper is dropped right after stashing, so no later pass can
        // extract the key again.
        $this->assertStringNotContainsString('{ignore}', $content);
        $this->assertCount(1, $parser->ignores);
        // Page pass.
        $parser->processElementTags('', $content, true);

        $this->assertStringNotContainsString('{ignore}', $content);
        $this->assertCount(1, $parser->ignores);
        $this->assertSame('I554_BEGIN ' . $body . ' I554_END', $parser->restoreIgnores($content));
    }

    public function testSecondBlockSharingAPrefixIsNotCorruptedByTheFirst(): void
    {
        // The two bodies share a prefix: a global str_replace of the first
        // body would rewrite the second block with the first block's key.
        $parser = $this->parser();
        $first = 'AAA554';
        $second = 'AAA554 plus';
        $content = 'X {ignore}' . $first . '{/ignore} Y {ignore}' . $second . '{/ignore} Z';

        $this->nestedPass($parser, $content);
        $this->assertCount(2, $parser->ignores);
        $parser->processElementTags('', $content, true);

        $this->assertSame(
            'X ' . $first . ' Y ' . $second . ' Z',
            $parser->restoreIgnores($content)
        );
    }

    public function testDuplicateAndEmptyBodiesRoundTrip(): void
    {
        $parser = $this->parser();
        $content = 'A {ignore}{/ignore} B {ignore}dup554{/ignore} C {ignore}dup554{/ignore} D';

        $this->nestedPass($parser, $content);
        $parser->processElementTags('', $content, true);

        $this->assertSame('A  B dup554 C dup554 D', $parser->restoreIgnores($content));
    }

    public function testRestoreResolvesChainedKeysToAFixpoint(): void
    {
        // Even a chain (a body quoting another key) must resolve in one
        // restore call, independent of the array order.
        $parser = $this->parser();
        $parser->ignores = [
            'ignore_A' => 'final body',
            'ignore_B' => 'prefix ignore_A',
        ];

        $this->assertSame('prefix final body', $parser->restoreIgnores('ignore_B'));
    }
}
