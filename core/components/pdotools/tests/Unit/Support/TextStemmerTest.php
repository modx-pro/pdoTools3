<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Unit\Support;

use ModxPro\PdoTools\Support\TextStemmer;
use PHPUnit\Framework\TestCase;

class TextStemmerTest extends TestCase
{
    public function testTokensSplitWordsAndDropShortAndStopWords(): void
    {
        $this->assertSame(
            ['cat', 'dog'],
            TextStemmer::tokens('the cat and a dog', false)
        );
        $this->assertSame(
            ['quick', 'brown'],
            TextStemmer::tokens('the quick brown fox', false, 4)
        );
        $this->assertSame(
            ['красная', 'машина', 'машина', 'едет'],
            TextStemmer::tokens('красная машина, машина едет!', false)
        );
    }

    public function testTokensWithExtraStopWordsAndDigits(): void
    {
        $this->assertSame(
            ['alpha', 'abc123'],
            TextStemmer::tokens('alpha secret abc123', true, 3, ['secret' => true])
        );
        // Digit-bearing tokens are kept whole even in stem mode.
        $this->assertSame(['abc123'], TextStemmer::tokens('abc123', true));
    }

    public function testEnglishStemmerPairs(): void
    {
        $this->assertSame('cat', TextStemmer::stemWord('cats'));
        $this->assertSame('catalog', TextStemmer::stemWord('catalog'));
        $this->assertNotSame(TextStemmer::stemWord('cats'), TextStemmer::stemWord('catalog'));
        $this->assertSame('test', TextStemmer::stemWord('testing'));
        $this->assertSame('tester', TextStemmer::stemWord('tester'));
        $this->assertNotSame(TextStemmer::stemWord('testing'), TextStemmer::stemWord('tester'));
        $this->assertSame('run', TextStemmer::stemWord('running'));
        $this->assertSame('caress', TextStemmer::stemWord('caresses'));
        $this->assertSame('poni', TextStemmer::stemWord('ponies'));
        $this->assertSame('agree', TextStemmer::stemWord('agreed'));
        $this->assertSame('feed', TextStemmer::stemWord('feed'));
        $this->assertSame('file', TextStemmer::stemWord('filing'));
        $this->assertSame('happi', TextStemmer::stemWord('happy'));
    }

    public function testRussianStemmerFormsShareStem(): void
    {
        $noun = TextStemmer::stemWord('машина');
        $this->assertSame($noun, TextStemmer::stemWord('машины'));
        $this->assertSame($noun, TextStemmer::stemWord('машиной'));
        $this->assertSame($noun, TextStemmer::stemWord('машину'));
        $this->assertSame(
            TextStemmer::stemWord('красная'),
            TextStemmer::stemWord('красный')
        );
        $this->assertSame(
            TextStemmer::stemWord('синий'),
            TextStemmer::stemWord('синего')
        );
        $this->assertSame('машин', $noun);
    }

    public function testTokensPostStemStopWordsAndPunctuation(): void
    {
        // Stop check runs again after stemming: having→have (stop).
        $this->assertSame(['cat'], TextStemmer::tokens('having cats', true));
        // A custom stop word given as a stem stops its surface forms.
        $this->assertSame([], TextStemmer::tokens('машины', true, 3, ['машин' => true]));
        // ё/е spellings hit the same stop entries.
        $this->assertSame(['машина'], TextStemmer::tokens('еще машина', false));
        $this->assertSame(['машина'], TextStemmer::tokens('ещё машина', false));
        // Punctuation-only values tokenize to nothing.
        $this->assertSame([], TextStemmer::tokens('!!! ---', false));
        // Digit-bearing words are never stemmed, guard lives in stemWord too.
        $this->assertSame('test123s', TextStemmer::stemWord('test123s'));
    }

    public function testEdgeBranches(): void
    {
        // Empty and punctuation-only values tokenize to nothing.
        $this->assertSame([], TextStemmer::tokens('', false));
        $this->assertSame([], TextStemmer::tokens('!!! ---', false));
        // A non-UTF8 charset makes the /u scan fail: degrade to one whole token.
        $this->assertSame(
            [str_repeat("\xFF", 5)],
            TextStemmer::tokens(str_repeat("\xFF", 5), false, 3, [], 'ISO-8859-1')
        );
        // Non-Cyrillic/non-Latin scripts and short words pass through.
        $this->assertSame('αλφα', TextStemmer::stemWord('αλφα'));
        $this->assertSame('go', TextStemmer::stemWord('go'));
        // EN: -at/-bl/-iz completion, vowel-less stems stay intact,
        // measure break on a vowel-final -eed stem.
        $this->assertSame('conflate', TextStemmer::stemWord('conflated'));
        $this->assertSame('sing', TextStemmer::stemWord('sing'));
        $this->assertSame('abeee', TextStemmer::stemWord('abeeed'));
        // RU: short word, no-vowel word, soft-sign and double-н cleanup.
        $this->assertSame('да', TextStemmer::stemWord('да'));
        $this->assertSame('впр', TextStemmer::stemWord('впр'));
        $this->assertSame('ател', TextStemmer::stemWord('ателье'));
        // Ending strip leaves a trailing soft sign for the cleanup step.
        $this->assertSame('ател', TextStemmer::stemWord('ательо'));
        $this->assertSame('длин', TextStemmer::stemWord('длинный'));
    }

    public function testStemTokensIntersectOnSharedStem(): void
    {
        $source = TextStemmer::tokens('красные машины', true);
        $candidate = TextStemmer::tokens('машиной', true);
        $this->assertNotSame([], array_intersect($source, $candidate));
        $this->assertSame([], array_intersect(
            TextStemmer::tokens('машины', false),
            TextStemmer::tokens('машиной', false)
        ));
    }
}
