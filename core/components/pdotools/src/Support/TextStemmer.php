<?php

namespace ModxPro\PdoTools\Support;

/**
 * Light word/stem tokenization for pdoRelated text modes (#200).
 *
 * Deliberately NOT a Snowball port: compact ending rules for
 * English (Porter-style step 1) and Russian (RV-region suffixes),
 * selected per token by script (mixed-script tokens follow the
 * Cyrillic branch). False friends from the issue acceptance set
 * are pinned by unit tests (cat/catalog and testing/tester stay
 * distinct; RU forms of one noun stem equal), but full Snowball
 * equivalence is not claimed — e.g. RU новость/новости and
 * день/дня do not fully converge, and EN -us/-is endings only
 * get the plain -s treatment.
 */
class TextStemmer
{
    /** @var array<string, bool> */
    private static $stopWordsEn = [
        'the' => true, 'and' => true, 'for' => true, 'with' => true,
        'that' => true, 'this' => true, 'from' => true, 'are' => true,
        'was' => true, 'were' => true, 'has' => true, 'have' => true,
        'had' => true, 'not' => true, 'but' => true, 'all' => true,
        'can' => true, 'her' => true, 'his' => true, 'its' => true,
        'our' => true, 'their' => true, 'there' => true, 'these' => true,
        'those' => true, 'been' => true, 'will' => true, 'would' => true,
        'when' => true, 'what' => true, 'which' => true, 'into' => true,
        'than' => true, 'then' => true, 'them' => true, 'they' => true,
        'she' => true, 'you' => true, 'your' => true,
    ];

    /** @var array<string, bool> */
    private static $stopWordsRu = [
        'что' => true, 'это' => true, 'как' => true, 'для' => true,
        'при' => true, 'про' => true, 'над' => true, 'под' => true,
        'без' => true, 'все' => true, 'всю' => true, 'там' => true,
        'тут' => true, 'так' => true, 'уже' => true, 'был' => true,
        'была' => true, 'было' => true, 'были' => true, 'быть' => true,
        'есть' => true, 'его' => true, 'её' => true, 'ее' => true, 'ему' => true,
        'неё' => true, 'нее' => true, 'них' => true, 'нам' => true, 'вас' => true, 'еще' => true,
        'всех' => true, 'или' => true, 'они' => true, 'она' => true,
        'оно' => true, 'ещё' => true, 'этой' => true, 'этого' => true,
        'этом' => true, 'эту' => true, 'этот' => true,
    ];

    /** @var array<int, string>|null RU endings sorted longest-first, built once */
    private static $russianEndings = null;

    /**
     * Split already-lowercased text into word tokens for the
     * pdoRelated words/stem modes. Tokens are letter/digit runs;
     * stop words (built-in RU/EN lists by token script, plus the
     * caller-supplied extra set) and tokens shorter than
     * $minLength are dropped. With $stem, each token is reduced
     * with stemWord() and dropped again if the stem is too short.
     *
     * @param string $text Lowercased by the caller (whole-value
     * normalization); lowercased again defensively.
     * @param bool $stem
     * @param int $minLength
     * @param array<string, bool>|string[] $stopWords Extra stop words (set or list)
     * @param string $charset
     * @return array<int, string>
     */
    public static function tokens($text, $stem, $minLength = 3, array $stopWords = [], $charset = 'UTF-8')
    {
        $text = mb_strtolower(trim((string)$text), $charset);
        if ($text === '') {
            return [];
        }
        $extra = [];
        foreach ($stopWords as $key => $value) {
            $word = is_int($key) ? (string)$value : (string)$key;
            $word = mb_strtolower(trim($word), $charset);
            if ($word !== '') {
                $extra[$word] = true;
            }
        }
        $matchResult = preg_match_all('/[\p{L}\p{N}]+/u', $text, $matches);
        if ($matchResult === false) {
            // Invalid UTF-8 for the /u modifier: keep the whole
            // value as one token (v1-like degradation).
            return mb_strlen($text, $charset) >= $minLength ? [$text] : [];
        }
        if ($matchResult === 0) {
            return [];
        }
        $tokens = [];
        foreach ($matches[0] as $token) {
            if (mb_strlen($token, $charset) < $minLength || isset($extra[$token]) || self::isStopWord($token)) {
                continue;
            }
            if ($stem && !preg_match('/\d/', $token)) {
                $token = self::stemWord($token, $charset);
                // Stop words are re-checked on the stem: having→have
                // (a stop word) and a custom stop entry given as a
                // stem (машин for машины) must not slip through.
                if (mb_strlen($token, $charset) < $minLength || isset($extra[$token]) || self::isStopWord($token)) {
                    continue;
                }
            }
            $tokens[] = $token;
        }

        return $tokens;
    }

    /**
     * Light stem of one lowercase word; language by token script
     * (Cyrillic → Russian rules, Latin → English rules, anything
     * else unchanged). Digit-bearing tokens are not stemmed.
     *
     * @param string $word
     * @param string $charset
     * @return string
     */
    public static function stemWord($word, $charset = 'UTF-8')
    {
        $word = (string)$word;
        if (preg_match('/\d/', $word)) {
            return $word;
        }
        if (preg_match('/\p{Cyrillic}/u', $word)) {
            return self::stemRussian($word, $charset);
        }
        if (preg_match('/\p{Latin}/u', $word)) {
            return self::stemEnglish($word);
        }

        return $word;
    }

    /**
     * @param string $word
     * @return bool
     */
    private static function isStopWord($word)
    {
        if (preg_match('/\p{Cyrillic}/u', $word)) {
            // ё-typed and е-typed spellings hit the same entries.
            return isset(self::$stopWordsRu[$word])
                || isset(self::$stopWordsRu[str_replace('ё', 'е', $word)]);
        }

        return isset(self::$stopWordsEn[$word]);
    }

    /**
     * Porter-style step 1 only (plurals, -eed, -ed/-ing with
     * undoubling/short-word e, terminal y→i). Stems like
     * testing→test vs tester→tester stay distinct by design.
     *
     * @param string $word
     * @return string
     */
    private static function stemEnglish($word)
    {
        $length = strlen($word);
        if ($length <= 2) {
            return $word;
        }
        if (substr($word, -4) === 'sses') {
            $word = substr($word, 0, -2);
        } elseif (substr($word, -3) === 'ies') {
            $word = substr($word, 0, -3) . 'i';
        } elseif (substr($word, -2) !== 'ss' && substr($word, -1) === 's') {
            $word = substr($word, 0, -1);
        }
        if (substr($word, -3) === 'eed') {
            $stem = substr($word, 0, -3);

            return self::englishMeasure($stem) > 0 ? $stem . 'ee' : $word;
        }
        $removed = false;
        foreach (['ing', 'ed'] as $suffix) {
            if (substr($word, -strlen($suffix)) === $suffix) {
                $stem = substr($word, 0, -strlen($suffix));
                if (self::englishHasVowel($stem)) {
                    $word = $stem;
                    $removed = true;
                }
                break;
            }
        }
        if ($removed) {
            $tail = substr($word, -2);
            if ($tail === 'at' || $tail === 'bl' || $tail === 'iz') {
                $word .= 'e';
            } elseif (strlen($word) >= 2 && $word[strlen($word) - 1] === $word[strlen($word) - 2]
                && self::englishIsConsonant($word[strlen($word) - 1])
                && !in_array($word[strlen($word) - 1], ['l', 's', 'z'], true)
            ) {
                $word = substr($word, 0, -1);
            } elseif (self::englishIsShort($word)) {
                $word .= 'e';
            }
        }
        if (substr($word, -1) === 'y' && self::englishHasVowel(substr($word, 0, -1))) {
            $word = substr($word, 0, -1) . 'i';
        }

        return $word;
    }

    /**
     * @param string $word
     * @param int $index
     * @return bool
     */
    private static function englishIsVowel($word, $index)
    {
        $char = $word[$index];
        if (strpos('aeiou', $char) !== false) {
            return true;
        }

        return $char === 'y' && $index > 0 && !self::englishIsVowel($word, $index - 1);
    }

    /**
     * @param string $char
     * @return bool
     */
    private static function englishIsConsonant($char)
    {
        return strpos('aeiou', $char) === false;
    }

    /**
     * @param string $word
     * @return bool
     */
    private static function englishHasVowel($word)
    {
        $length = strlen($word);
        for ($i = 0; $i < $length; $i++) {
            if (self::englishIsVowel($word, $i)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Porter measure m of [C](VC)^m[V].
     *
     * @param string $word
     * @return int
     */
    private static function englishMeasure($word)
    {
        $length = strlen($word);
        $measure = 0;
        $i = 0;
        while ($i < $length && self::englishIsConsonant($word[$i]) && !self::englishIsVowel($word, $i)) {
            $i++;
        }
        while ($i < $length) {
            while ($i < $length && self::englishIsVowel($word, $i)) {
                $i++;
            }
            if ($i >= $length) {
                break;
            }
            $measure++;
            while ($i < $length && !self::englishIsVowel($word, $i)) {
                $i++;
            }
        }

        return $measure;
    }

    /**
     * @param string $word
     * @return bool
     */
    private static function englishIsShort($word)
    {
        return strlen($word) === 3
            && self::englishIsConsonant($word[0]) && !self::englishIsVowel($word, 0)
            && self::englishIsVowel($word, 1)
            && self::englishIsConsonant($word[2]) && !self::englishIsVowel($word, 2)
            && !in_array($word[2], ['w', 'x', 'y'], true);
    }

    /**
     * Light Russian stemmer: strip the longest known ending that
     * lies in the RV region (after the first vowel), then a final
     * soft sign / doubled н. ё is folded to е. No derivational
     * (R2) step — by design below Snowball fidelity.
     *
     * @param string $word
     * @param string $charset
     * @return string
     */
    private static function stemRussian($word, $charset)
    {
        $word = str_replace('ё', 'е', $word);
        $length = mb_strlen($word, $charset);
        if ($length <= 2) {
            return $word;
        }
        $vowels = ['а' => true, 'е' => true, 'и' => true, 'о' => true, 'у' => true, 'ы' => true, 'э' => true, 'ю' => true, 'я' => true];
        $rvStart = null;
        for ($i = 1; $i < $length; $i++) {
            if (isset($vowels[mb_substr($word, $i, 1, $charset)])) {
                $rvStart = $i + 1;
                break;
            }
        }
        if ($rvStart === null) {
            return $word;
        }
        if (self::$russianEndings === null) {
            $endings = [
                // adjective
                'ими', 'йми', 'его', 'ого', 'ему', 'ому', 'ее', 'ие', 'ые', 'ое', 'ей', 'ий', 'ый', 'ой',
                'ем', 'им', 'ым', 'ом', 'их', 'ых', 'ую', 'юю', 'ая', 'яя', 'ою', 'ею',
                // noun
                'иями', 'ями', 'ами', 'ией', 'иям', 'ием', 'иях', 'ию', 'ью', 'ия', 'ья',
                'ев', 'ов', 'ье', 'а', 'е', 'и', 'й', 'ям', 'ем', 'ам', 'ом', 'о', 'у', 'ах', 'ях',
                'ы', 'ь', 'ю', 'я',
                // verb (common conjugation/infinitive tails)
                'уей', 'ать', 'ять', 'еть', 'ить', 'уть', 'ыть', 'ешь', 'ишь', 'ете', 'ите', 'ил', 'ыл',
                'ет', 'ит', 'ут', 'ют', 'ат', 'ят', 'ти', 'чь',
                // superlative
                'ейше', 'ейш',
            ];
            usort($endings, static function ($a, $b) use ($charset) {
                return mb_strlen($b, $charset) <=> mb_strlen($a, $charset);
            });
            self::$russianEndings = $endings;
        }
        foreach (self::$russianEndings as $ending) {
            $endingLength = mb_strlen($ending, $charset);
            if ($endingLength >= $length || mb_substr($word, -$endingLength, null, $charset) !== $ending) {
                continue;
            }
            $stemLength = $length - $endingLength;
            if ($stemLength >= $rvStart && $stemLength >= 3) {
                $word = mb_substr($word, 0, $stemLength, $charset);
                $length = $stemLength;
                break;
            }
        }
        if ($length > 3 && mb_substr($word, -1, null, $charset) === 'ь') {
            $word = mb_substr($word, 0, -1, $charset);
            $length--;
        }
        if ($length > 3 && mb_substr($word, -2, null, $charset) === 'нн') {
            $word = mb_substr($word, 0, -1, $charset);
        }

        return $word;
    }
}
