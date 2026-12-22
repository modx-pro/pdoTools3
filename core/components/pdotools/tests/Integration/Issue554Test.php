<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Integration;

use MODX\Revolution\modChunk;
use ModxPro\PdoTools\CoreTools;
use ModxPro\PdoTools\Parsing\Parser;

/**
 * #554: a {ignore} block from a chunk parsed in a nested pass was stashed
 * twice (ignore_B => ignore_A) and the prerender restore left an
 * ignore_<md5> literal in the page instead of the chunk's JS/CSS.
 */
class Issue554Test extends ModxTestCase
{
    public function testIgnoreInUncachedChunkIsRestoredToItsBody(): void
    {
        $name = '__test_issue554_' . bin2hex(random_bytes(4));
        $body = '<script>var i554 = {a: 1, b: {c: 2}};</script>';

        $chunk = self::$modx->newObject(modChunk::class);
        $this->assertNotNull($chunk);
        $chunk->set('name', $name);
        $chunk->setContent('{ignore}' . $body . '{/ignore}');
        $this->assertTrue((bool)$chunk->save());

        $previousParser = self::$modx->parser;
        $previousFenom = self::$modx->getOption('pdotools_fenom_parser', null, null);
        self::$modx->setOption('pdotools_fenom_parser', true);

        $parser = new Parser(self::$modx, new CoreTools(self::$modx, [
            'useFenom' => true,
            'useFenomCache' => false,
        ]));
        self::$modx->parser = $parser;

        try {
            $content = 'I554_BEGIN[[!$' . $name . ']]I554_END';

            // Same sequence as modResource::parseContent(): the cacheable
            // pass, then the uncacheable pass where the chunk is parsed
            // after the page-level Fenom pass, then the final pass.
            $parser->processElementTags('', $content, false, false, '[[', ']]', [], 10);
            $parser->processElementTags('', $content, true, false, '[[', ']]', [], 10);
            $parser->processElementTags('', $content, true, true, '[[', ']]', [], 10);

            // The nested pass must not chain a second key: on the buggy
            // parser this stash holds ignore_B => ignore_A.
            $this->assertCount(1, $parser->ignores);

            // Emulate OnWebPagePrerender.
            $content = $parser->restoreIgnores($content);

            $this->assertStringContainsString($body, $content);
            $this->assertStringNotContainsString('ignore_', $content);
        } finally {
            self::$modx->parser = $previousParser;
            self::$modx->setOption('pdotools_fenom_parser', $previousFenom);
            $chunk->remove();
        }
    }
}
