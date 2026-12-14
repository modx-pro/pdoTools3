<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Integration;

class SnippetPdoTitleTest extends ModxTestCase
{
    public function testBuildsTitle(): void
    {
        $out = $this->runPdoSnippet('pdoTitle', [
            'id' => self::$modx->resource->id,
        ]);

        $this->assertIsString($out);
        $this->assertNotSame('', trim((string)$out));
    }

    public function testSearchAndPagePlaceholdersAreConsistent(): void
    {
        // #76: the default tplSearch referenced [[+mse2_query]] while
        // the snippet passes the query under $queryVarKey, so without
        // an mSearch2 global placeholder the title showed empty
        // quotes. The query is now passed under its configured key
        // plus 'query' and the legacy 'mse2_query', and the page
        // number under $pageVarKey plus the historical 'page'.
        $previousGet = $_GET;

        try {
            // Default template + default query key.
            $_GET = ['query' => 'StandText76'];
            $out = $this->runPdoSnippet('pdoTitle', [
                'id' => self::$modx->resource->id,
            ]);
            $this->assertStringContainsString('«StandText76»', (string)$out);

            // Custom search key + default template.
            $_GET = ['q76' => 'StandText76'];
            $out = $this->runPdoSnippet('pdoTitle', [
                'id' => self::$modx->resource->id,
                'queryVarKey' => 'q76',
            ]);
            $this->assertStringContainsString('«StandText76»', (string)$out);

            // Legacy mse2_query template without any global placeholder:
            // clear the global explicitly (SmokeSnippetsTest pattern).
            $_GET = ['query' => 'StandText76'];
            $previousMse2 = self::$modx->getPlaceholder('mse2_query');
            self::$modx->setPlaceholder('mse2_query', null);
            try {
                $out = $this->runPdoSnippet('pdoTitle', [
                    'id' => self::$modx->resource->id,
                    'tplSearch' => '@INLINE «[[+mse2_query]]»',
                ]);
                $this->assertStringContainsString('«StandText76»', (string)$out);
            } finally {
                self::$modx->setPlaceholder('mse2_query', $previousMse2);
            }

            // Page number under the configured key and the historical
            // hardcoded 'page' key at a custom &pageVarKey.
            $_GET = ['p76' => '2'];
            $out = $this->runPdoSnippet('pdoTitle', [
                'id' => self::$modx->resource->id,
                'pageVarKey' => 'p76',
                'tplPages' => '@INLINE P[[+p76]]/[[+page]]',
            ]);
            $this->assertStringContainsString('P2/2', (string)$out);
        } finally {
            $_GET = $previousGet;
        }
    }

    public function testMinQueryCountsCharactersNotBytes(): void
    {
        // #77: &minQuery is a character threshold; Cyrillic letters
        // are 2 bytes each in UTF-8, so strlen() let 2-character
        // queries past the default minimum of 3.
        $previousGet = $_GET;

        try {
            $_GET = ['query' => 'аб'];
            $out = $this->runPdoSnippet('pdoTitle', [
                'id' => self::$modx->resource->id,
            ]);
            $this->assertStringNotContainsString('«аб»', (string)$out);

            $_GET = ['query' => 'абв'];
            $out = $this->runPdoSnippet('pdoTitle', [
                'id' => self::$modx->resource->id,
            ]);
            $this->assertStringContainsString('«абв»', (string)$out);

            $_GET = ['query' => 'абвг'];
            $out = $this->runPdoSnippet('pdoTitle', [
                'id' => self::$modx->resource->id,
                'minQuery' => 5,
            ]);
            $this->assertStringNotContainsString('«абвг»', (string)$out);

            // A non-string query value is skipped by the gate instead
            // of fataling (#77 review; previously strlen(array)).
            $_GET = ['query' => ['StandText77']];
            $out = $this->runPdoSnippet('pdoTitle', [
                'id' => self::$modx->resource->id,
            ]);
            $this->assertIsString($out);
            $this->assertStringNotContainsString('«StandText77»', (string)$out);
        } finally {
            $_GET = $previousGet;
        }
    }
}
