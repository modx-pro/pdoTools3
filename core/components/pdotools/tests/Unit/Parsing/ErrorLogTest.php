<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Parsing;

use Exception;
use ModxPro\PdoTools\Parsing\Fenom\ErrorLog;
use PHPUnit\Framework\TestCase;

class ErrorLogTest extends TestCase
{
    public function testLabelForNamedChunk(): void
    {
        $this->assertSame(
            'chunk:tpl.product.row (#12)',
            ErrorLog::label([
                'binding' => 'modchunk',
                'id' => 12,
                'elementName' => 'tpl.product.row',
            ], 'modchunk/12')
        );
    }

    public function testLabelForFileAndInlineOrigins(): void
    {
        $file = rtrim(str_replace('\\', '/', MODX_CORE_PATH), '/') . '/elements/chunks/item.tpl';
        $this->assertSame(
            'file:core/elements/chunks/item.tpl',
            ErrorLog::label([
                'binding' => 'modchunk',
                'origin' => 'FILE',
                'sourceFile' => $file,
            ], 'modchunk/' . md5('file'))
        );
        $this->assertSame(
            'inline',
            ErrorLog::label(['binding' => 'modchunk', 'origin' => 'INLINE'], 'inline')
        );
    }

    public function testLabelFallsBackToFileWithoutOrigin(): void
    {
        $file = rtrim(str_replace('\\', '/', MODX_CORE_PATH), '/') . '/elements/chunks/item.tpl';
        $this->assertSame(
            'file:core/elements/chunks/item.tpl',
            ErrorLog::label([
                'binding' => 'modchunk',
                'sourceFile' => $file,
            ], 'modchunk/' . md5('file'))
        );
    }

    public function testLabelForResourceWithTemplate(): void
    {
        $this->assertSame(
            'resource:#42 (web:catalog/item), template:#5',
            ErrorLog::label([
                'resourceId' => 42,
                'resourceContext' => 'web',
                'resourceUri' => 'catalog/item',
                'templateId' => 5,
            ], md5('page'))
        );
    }

    public function testFormatReplacesHashAndAddsHint(): void
    {
        $hash = 'ee058690d9fd7413748b95b0960e006b';
        $content = "one\ntwo\nthree\nfour\nfive\n{var \$limit = [[+limit]]}\nseven";
        $e = new Exception(
            "Unexpected token '+' in expression in {$hash} line 6, near '{var \$limit = [[+' <- there"
        );
        $message = ErrorLog::format(
            $e,
            $hash,
            $content,
            'chunk:tpl.product.row (#12)',
            'compile'
        );

        $this->assertStringContainsString('[pdoTools][Fenom] compile error in chunk:tpl.product.row (#12)', $message);
        $this->assertStringContainsString('cache name: ' . $hash, $message);
        $this->assertStringContainsString('chunk:tpl.product.row (#12) line 6', $message);
        $this->assertStringNotContainsString(' in ' . $hash . ' ', $message);
        $this->assertStringContainsString('> 6:', $message);
        $this->assertStringContainsString('{$limit}', $message);
        // #208: the first line is the searchable one-line summary,
        // detail lines carry the continuation prefix.
        $lines = explode("\n", $message);
        $this->assertStringContainsString("line 6: Unexpected token '+' in expression", $lines[0]);
        $this->assertStringContainsString("\n  cache name: " . $hash, $message);
    }

    public function testFormatAddsResourceLineAndSourceDump(): void
    {
        $hash = md5('broken');
        $e = new Exception("Unexpected token '+' in expression in {$hash} line 1, near '{var'");
        $dump = rtrim(str_replace('\\', '/', MODX_CORE_PATH), '/') . '/cache/pdotools/error/' . $hash;
        $message = ErrorLog::format(
            $e,
            $hash,
            '{var $limit = [[+limit]]}',
            'inline',
            'compile',
            [
                'resource' => [
                    'resourceId' => 42,
                    'resourceContext' => 'web',
                    'resourceUri' => 'catalog/item',
                ],
                'sourceDump' => $dump,
            ]
        );

        $this->assertStringContainsString('resource:#42 (web:catalog/item)', $message);
        $this->assertStringContainsString('source dump: core/cache/pdotools/error/' . $hash, $message);
        $this->assertStringContainsString('{$limit}', $message);
    }

    public function testFormatRuntimeFirstLineHasReasonWithoutLine(): void
    {
        // #208: runtime messages carry no template line, so the
        // summary omits the segment instead of printing line 0.
        $e = new Exception(
            'unhandled exception in the template `modchunk/7`: mb_strtoupper(): '
            . 'Argument #1 ($string) must be of type string, array given'
        );
        $message = ErrorLog::format($e, 'modchunk/7', '{$x|upper}', 'chunk:tpl.runtime (#7)', 'runtime');

        $lines = explode("\n", $message);
        $this->assertSame(
            '[pdoTools][Fenom] runtime error in chunk:tpl.runtime (#7): '
            . 'mb_strtoupper(): Argument #1 ($string) must be of type string, array given',
            $lines[0]
        );
        $this->assertStringContainsString("\n  cache name: modchunk/7", $message);
    }

    public function testFormatAddsIgnoreHintForJsNearToken(): void
    {
        // #208: a JS-style near token ({m[) gets the {ignore}
        // advice even without <script>/function( in the content;
        // genuine Fenom syntax errors (near {var) do not.
        $e = new Exception("Unexpected tag 'm' in abc123 line 1, near '{m[' <- there");
        $message = ErrorLog::format($e, 'abc123', "{m['x']}", 'chunk:js (#1)', 'compile');

        $lines = explode("\n", $message);
        $this->assertSame(
            "[pdoTools][Fenom] compile error in chunk:js (#1) line 1: Unexpected tag 'm'",
            $lines[0]
        );
        $this->assertStringContainsString('{ignore}', $message);
    }

    public function testFormatUsesWrapperLineForMismatchedClosingTag(): void
    {
        // The inner message mentions the opened line first; the
        // vendor wrapper suffix carries the actual error line.
        $content = implode("\n", ['{if $x}', 'a', 'b', 'c', 'd', 'e', '{/f}']);
        $e = new Exception(
            "Unexpected closing of the tag 'f' (expecting 'if', opened in line 3) "
            . "in hashX line 7, near '{/f}' <- there"
        );
        $message = ErrorLog::format($e, 'hashX', $content, 'chunk:tpl.bad (#3)', 'compile');

        $lines = explode("\n", $message);
        $this->assertStringContainsString("line 7: Unexpected closing of the tag 'f'", $lines[0]);
        $this->assertStringContainsString("\n  > 7:", $message);
    }

    public function testFormatCapsLongReasonAndFallsBackToClassName(): void
    {
        $e = new Exception(str_repeat('x', 250) . ' in hashY line 1');
        $message = ErrorLog::format($e, 'hashY', 'content', 'inline', 'compile');
        $firstLine = explode("\n", $message)[0];
        $this->assertStringContainsString(str_repeat('x', 200) . '…', $firstLine);
        $this->assertStringNotContainsString(str_repeat('x', 201), $firstLine);

        $empty = ErrorLog::format(new Exception(''), 'hashY', 'content', 'inline', 'compile');
        $this->assertSame(
            '[pdoTools][Fenom] compile error in inline: Exception',
            explode("\n", $empty)[0]
        );
    }

    public function testFormatSkipsResourceLineWhenLabelIsResource(): void
    {
        $e = new Exception('syntax error near token');
        $message = ErrorLog::format(
            $e,
            md5('x'),
            '{var $x = 1}',
            'resource:#1 (web:home), template:#2',
            'compile',
            [
                'resource' => [
                    'resourceId' => 1,
                    'resourceContext' => 'web',
                    'resourceUri' => 'home',
                ],
            ]
        );

        $lines = explode("\n", $message);
        $resourceLines = array_filter($lines, static function ($line) {
            return strpos($line, 'resource:#') === 0;
        });
        $this->assertCount(0, $resourceLines);
        $this->assertStringContainsString('compile error in resource:#1 (web:home), template:#2', $message);
    }
}
