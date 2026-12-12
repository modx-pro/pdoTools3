<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Support;

use ModxPro\PdoTools\Tests\Support\CapturingTools;
use ModxPro\PdoTools\Tests\Support\PaginatorHarness;
use ModxPro\PdoTools\Tests\TestCase;

class PaginatorPageLinkSchemeTest extends TestCase
{
    /** @var array<string, mixed> */
    private $getBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->getBackup = $_GET;
    }

    protected function tearDown(): void
    {
        $_GET = $this->getBackup;
        parent::tearDown();
    }

    private function paginatorWithScheme(string $scheme, array $extra = []): PaginatorHarness
    {
        $tools = new CapturingTools($this->modx, array_merge([
            'pageVarKey' => 'page',
            'pageLinkScheme' => $scheme,
        ], $extra));

        return new PaginatorHarness($this->modx, $tools);
    }

    public function testCurrentPageSegmentIsReplacedNotDuplicated(): void
    {
        // #59: preg_quote() ran over the already-built pattern and
        // escaped the (\d+) group, so digit segments never matched
        // and the old segment stayed in the URL.
        $paginator = $this->paginatorWithScheme('page-[[+page]]');

        $this->assertSame(
            'http://example.com/page-4',
            $paginator->makePageLink('http://example.com/page-3', 4)
        );
    }

    public function testSlashSchemeSegmentIsReplaced(): void
    {
        $paginator = $this->paginatorWithScheme('/page/[[+page]]/');

        // The current URL was itself built by this scheme, so it
        // carries the trailing slash the scheme ends with.
        $this->assertSame(
            'http://example.com/page/4/',
            $paginator->makePageLink('http://example.com/page/3/', 4)
        );
    }

    public function testFirstPageStripsCurrentSegment(): void
    {
        $paginator = $this->paginatorWithScheme('page-[[+page]]');

        $this->assertSame(
            'http://example.com/',
            $paginator->makePageLink('http://example.com/page-3', 1)
        );
    }

    public function testPageGroupNotAtEndIsReplaced(): void
    {
        $paginator = $this->paginatorWithScheme('page-[[+page]]-x');

        $this->assertSame(
            'http://example.com/page-4-x',
            $paginator->makePageLink('http://example.com/page-3-x', 4)
        );
    }

    public function testLeftoverGetParamsAreAppendedAfterSegment(): void
    {
        $_GET = ['foo' => 'bar'];
        $paginator = $this->paginatorWithScheme('page-[[+page]]');

        $this->assertSame(
            'http://example.com/page-4?foo=bar',
            $paginator->makePageLink('http://example.com/page-3', 4)
        );
    }

    public function testSlashSchemeMatchesUrlWithoutTrailingSlash(): void
    {
        $paginator = $this->paginatorWithScheme('/page/[[+page]]/');

        $this->assertSame(
            'http://example.com/page/4/',
            $paginator->makePageLink('http://example.com/page/3', 4)
        );
    }

    public function testStaticDigitsInSchemeStayLiteralAnchors(): void
    {
        $paginator = $this->paginatorWithScheme('v2-page-[[+page]]');

        $this->assertSame(
            'http://example.com/v2-page-4',
            $paginator->makePageLink('http://example.com/v2-page-3', 4)
        );
        // A different static digit must not be treated as the page
        // segment: nothing is stripped, the new link is appended.
        $this->assertSame(
            'http://example.com/v9-page-3v2-page-4',
            $paginator->makePageLink('http://example.com/v9-page-3', 4)
        );
    }

    public function testRegexMetacharsInSchemeAreQuoted(): void
    {
        $paginator = $this->paginatorWithScheme('page.[[+page]]+');

        $this->assertSame(
            'http://example.com/page.4+',
            $paginator->makePageLink('http://example.com/page.3+', 4)
        );
    }

    public function testFragmentInSchemeIsKeptInLinkButNotInPattern(): void
    {
        $paginator = $this->paginatorWithScheme('page-[[+page]]#sec');

        $this->assertSame(
            'http://example.com/page-4#sec',
            $paginator->makePageLink('http://example.com/page-3', 4)
        );
    }

    public function testAjaxFirstPageStripsThenAppendsSegment(): void
    {
        $paginator = $this->paginatorWithScheme('page-[[+page]]', ['ajax' => true]);

        $this->assertSame(
            'http://example.com/page-1',
            $paginator->makePageLink('http://example.com/page-3', 1)
        );
    }

    public function testXhtmlUrlsEscapeAmpersands(): void
    {
        $_GET = ['foo' => 'bar', 'baz' => 'qux'];
        $this->modx->config['xhtml_urls'] = true;
        $paginator = $this->paginatorWithScheme('page-[[+page]]');

        $href = $paginator->makePageLink('http://example.com/page-3', 4);

        $this->assertStringContainsString('page-4?foo=bar', $href);
        $this->assertStringContainsString('&amp;baz=qux', $href);
    }
}
