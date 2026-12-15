<?php

use ModxPro\PdoTools\Fetch;
use ModxPro\PdoTools\Support\TextStemmer;
use MODX\Revolution\modResource;
use MODX\Revolution\modSnippet;
use MODX\Revolution\modTemplateVar;
use MODX\Revolution\modWebLink;

/** @var array $scriptProperties */
/** @var \MODX\Revolution\modX $modx */

// #146: pdoRelated finds resources sharing TV values with the source
// resource (&id, default current), counts the matches per candidate
// (multiselect values count per shared element) and sorts by matches
// DESC with the standard Fetch sortby/sortdir as the tiebreak. TV
// values are compared as whole normalized values (trimmed,
// case-insensitive strings; numeric canonicalization for number TV
// types). With &textMode=words|stem (#200, opt-in; default off =
// whole values), textual TVs (textfield/textarea/richtext) are
// compared word by word (+1 per shared word/stem) — stemming is a
// light built-in RU/EN stemmer, language by token script.
// Rendering is a manual loop: tplFirst/
// tplOdd/tplLast family and conditional templates are not supported.

$toBool = static function ($value, $default) {
    if ($value === null || $value === '') {
        return $default;
    }
    $normalized = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

    return $normalized === null ? $default : $normalized;
};

if (empty($id)) {
    $id = $modx->resource->id ?? 0;
}
$byParent = $toBool($byParent ?? null, false);
$sameClass = $toBool($sameClass ?? null, true);
$fastMode = $toBool($fastMode ?? null, false);
$showLog = $toBool($showLog ?? null, false);
$limit = isset($limit) && is_numeric($limit) ? (int)$limit : 10;
if ($limit < 0) {
    $limit = 10;
}
$offset = isset($offset) && is_numeric($offset) ? max(0, (int)$offset) : 0;
$poolLimit = isset($poolLimit) && is_numeric($poolLimit) ? max(0, (int)$poolLimit) : 500;
$minMatches = isset($minMatches) && is_numeric($minMatches) ? max(1, (int)$minMatches) : 1;
if (!isset($outputSeparator)) {
    $outputSeparator = "\n";
}
if (!isset($return)) {
    $return = 'chunks';
}
$return = strtolower(is_scalar($return) ? (string)$return : 'chunks');
$charset = (string)$modx->getOption('modx_charset', null, 'UTF-8');
// #200: text comparison modes for textual TVs (see header). Unknown
// modes fall back to whole-value comparison.
$textModeProvided = $textMode ?? 'off';
$textMode = is_scalar($textModeProvided) ? strtolower(trim((string)$textModeProvided)) : 'off';
$textModeInvalid = in_array($textMode, ['off', 'words', 'stem'], true)
    ? null
    : (is_scalar($textModeProvided) ? (string)$textModeProvided : 'array');
if ($textModeInvalid !== null) {
    $textMode = 'off';
}
$textMinLength = isset($textMinLength) && is_numeric($textMinLength) ? max(1, (int)$textMinLength) : 3;
$textStopWordsRawValue = $scriptProperties['textStopWords'] ?? '';
$textStopWordsRaw = is_array($textStopWordsRawValue)
    ? implode(',', array_filter($textStopWordsRawValue, 'is_scalar'))
    : (is_scalar($textStopWordsRawValue) ? (string)$textStopWordsRawValue : '');
$textStopWords = [];
foreach (explode(',', $textStopWordsRaw) as $stopWord) {
    $stopWord = trim(mb_strtolower($stopWord, $charset));
    if ($stopWord !== '') {
        $textStopWords[$stopWord] = true;
    }
}
// pdoRelated-only keys that must never leak into Fetch configs.
$ownKeys = [
    'tvFilters', 'tvs', 'byParent', 'minMatches', 'poolLimit', 'sameClass',
    'textMode', 'textMinLength', 'textStopWords',
    'tpl', 'tplWrapper', 'tplFirst', 'tplLast', 'tplOdd', 'tplEven',
    'toPlaceholder', 'toSeparatePlaceholders', 'returnIds',
];

$tvNames = [];
$tvsList = is_array($tvs ?? null)
    ? implode(',', array_filter($tvs, 'is_scalar'))
    : (string)($tvs ?? '');
foreach (explode(',', $tvsList) as $tvName) {
    $tvName = trim($tvName);
    if ($tvName !== '') {
        $tvNames[] = $tvName;
    }
}

// Adding extra parameters into special place so we can put them in a results
/** @var modSnippet $snippet */
$additionalPlaceholders = $properties = [];
if (isset($this) && $this instanceof modSnippet && $this->get('properties')) {
    $properties = $this->get('properties');
} elseif ($snippet = $modx->getObject(modSnippet::class, ['name' => 'pdoRelated'])) {
    $properties = $snippet->get('properties');
}
if (!empty($properties)) {
    foreach ($scriptProperties as $k => $v) {
        if (!isset($properties[$k])) {
            $additionalPlaceholders[$k] = $v;
        }
    }
}
$scriptProperties['additionalPlaceholders'] = $additionalPlaceholders;

$modx->services['pdotools_config'] = $scriptProperties;
/** @var Fetch $pdoFetch */
$pdoFetch = $modx->services->get(Fetch::class);
$pdoFetch->addTime('pdoTools loaded');
if ($textModeInvalid !== null) {
    $pdoFetch->addTime('pdoRelated: unknown textMode "' . $textModeInvalid . '" — falling back to off');
}
if ($return === 'tpl') {
    $pdoFetch->warnDeprecatedAlias('tpl', 'chunks', 'pdoRelated');
}

$normalizeValue = static function ($value, $isNumeric) use ($charset) {
    $value = trim((string)$value);
    if ($value === '') {
        return null;
    }
    if ($isNumeric && is_numeric($value)) {
        if (preg_match('/^-?\d+(\.\d+)?$/', $value)) {
            $negative = $value[0] === '-';
            $parts = explode('.', ltrim($value, '-'), 2);
            $intPart = ltrim($parts[0], '0');
            $fracPart = isset($parts[1]) ? rtrim($parts[1], '0') : '';
            $canonical = ($intPart === '' ? '0' : $intPart) . ($fracPart !== '' ? '.' . $fracPart : '');
            if ($canonical === '0') {
                $negative = false;
            }

            return ($negative ? '-' : '') . $canonical;
        }
        $float = rtrim(rtrim(sprintf('%.10F', (float)$value), '0'), '.');

        return $float === '' || $float === '-' || $float === '-0' ? '0' : $float;
    }

    return mb_strtolower($value, $charset);
};
$splitValues = static function ($raw) {
    return ($raw === null || (string)$raw === '') ? [] : explode('@@', (string)$raw);
};
$normalizedSet = static function ($raw, $isNumeric, $isTextual = false) use (
    $splitValues, $normalizeValue, $textMode, $textMinLength, $textStopWords, $charset
) {
    $set = [];
    foreach ($splitValues($raw) as $single) {
        if ($isTextual) {
            // #200: textual TVs in words/stem mode compare as token
            // sets (@@ elements tokenized and unioned).
            $normalized = $normalizeValue($single, false);
            if ($normalized === null) {
                continue;
            }
            foreach (TextStemmer::tokens($normalized, $textMode === 'stem', $textMinLength, $textStopWords, $charset) as $token) {
                $set[$token] = true;
            }
            continue;
        }
        $normalized = $normalizeValue($single, $isNumeric);
        if ($normalized !== null) {
            $set[$normalized] = true;
        }
    }

    return $set;
};

// -- source resource and its TV values (independent of includeTVs) --
/** @var modResource|false $resource */
$resource = ($id == ($modx->resource->id ?? 0) && $modx->resource)
    ? $modx->resource
    : $modx->getObject(modResource::class, $id);

$sourceValues = [];
$sourceSurfaceTokens = [];
$tvIsNumeric = [];
$tvIsTextual = [];
$sourceParent = 0;
if ($resource) {
    $sourceParent = (int)$resource->get('parent');
    foreach ($tvNames as $tvName) {
        $tv = $modx->getObject(modTemplateVar::class, ['name' => $tvName]);
        if (!$tv) {
            $pdoFetch->addTime('pdoRelated: unknown TV "' . $tvName . '" skipped');
            continue;
        }
        // MODX number input types are 'number'/'numberfield' depending
        // on the version that created the TV.
        $tvType = strtolower((string)$tv->get('type'));
        $isNumeric = strpos($tvType, 'number') !== false;
        $tvIsNumeric[$tvName] = $isNumeric;
        // #200: word/stem modes tokenize only textual TV types;
        // every other type keeps whole-value comparison.
        $tvIsTextual[$tvName] = $textMode !== 'off' && !$isNumeric
            && in_array($tvType, ['textfield', 'textarea', 'richtext'], true);
        $sourceValues[$tvName] = $normalizedSet($resource->getTVValue($tvName), $isNumeric, $tvIsTextual[$tvName]);
        if ($tvIsTextual[$tvName] && $textMode === 'stem') {
            // #200 review: pool patterns also need the surface
            // forms — a stem is not always a substring of its
            // source word (filing→file, happy→happi).
            $surface = [];
            foreach ($splitValues($resource->getTVValue($tvName)) as $single) {
                $normalizedSingle = $normalizeValue($single, false);
                if ($normalizedSingle === null) {
                    continue;
                }
                foreach (TextStemmer::tokens($normalizedSingle, false, $textMinLength, $textStopWords, $charset) as $surfaceToken) {
                    $surface[$surfaceToken] = true;
                }
            }
            $sourceSurfaceTokens[$tvName] = array_keys($surface);
        }
    }
}

// -- candidate pool: one Fetch query per matching source (TV values
//    superset via LIKE, and the parent when byParent), user filters
//    applied on top; counting/sorting happens below in PHP --
$poolRows = [];
if ($resource) {
    $userWhere = $scriptProperties['where'] ?? null;
    if (is_string($userWhere) && $userWhere !== '') {
        $decodedWhere = json_decode($userWhere, true);
        $userWhere = is_array($decodedWhere) ? $decodedWhere : [$userWhere];
    }
    $baseWhere = is_array($userWhere) ? $userWhere : [];
    // Exclusions keep the criteria form (raw conditions are
    // ambiguous under TV joins) and never overwrite user keys;
    // the recount below also skips the source row unconditionally.
    if (!isset($baseWhere['id:!=']) && !isset($baseWhere['id:IN'])) {
        $baseWhere['id:!='] = (int)$resource->get('id');
    }
    if ($sameClass && !isset($baseWhere['class_key'])) {
        $baseWhere['class_key'] = (string)$resource->get('class_key');
    }

    $includeTVsRaw = $scriptProperties['includeTVs'] ?? '';
    if (is_array($includeTVsRaw)) {
        $includeTVsRaw = implode(',', array_filter($includeTVsRaw, 'is_scalar'));
    }
    $userIncludeTVs = array_filter(array_map('trim', explode(',', (string)$includeTVsRaw)));
    $includeTVs = implode(',', array_unique(array_merge($userIncludeTVs, array_keys($sourceValues))));

    $poolBase = array_merge($scriptProperties, [
        'return' => 'data',
        'limit' => $poolLimit,
        'offset' => 0,
        'prepareTVs' => 0,
        'processTVs' => 0,
        'tvPrefix' => '',
        'includeTVs' => $includeTVs,
        'where' => $baseWhere,
    ]);
    $poolBase = array_diff_key($poolBase, array_flip($ownKeys));

    $poolQueries = [];
    // Patterns are built from the canonicalized source values, so a
    // numeric source '100.00' still pools candidates stored as '100'
    // (the PHP recount then decides exact equality). Fetch::
    // addTVFilters understands symbolic operators only: '==' maps
    // to LIKE, so the explicit %...% gives the substring superset.
    $tvFilterGroups = [];
    $maxPoolPatterns = 100;
    foreach ($sourceValues as $tvName => $sourceSet) {
        $patternValues = array_keys($sourceSet);
        if (!empty($tvIsTextual[$tvName]) && $textMode === 'stem') {
            // #200 review: pool by surface forms and stems (plus
            // stem-minus-last-char prefixes): a stem is not always
            // a substring of its source word (filing→file,
            // happy→happi, ponies→poni), so stem-only patterns
            // would lose even identical candidates before recount.
            $patternValues = array_values(array_unique(array_merge(
                $patternValues,
                $sourceSurfaceTokens[$tvName] ?? []
            )));
            foreach (array_keys($sourceSet) as $stemValue) {
                if (mb_strlen($stemValue, $charset) > 3) {
                    $patternValues[] = mb_substr($stemValue, 0, -1, $charset);
                }
            }
            $patternValues = array_values(array_unique($patternValues));
        }
        if (!empty($tvIsTextual[$tvName]) && count($patternValues) > $maxPoolPatterns) {
            // #200 pool strategy: frequent/short tokens would flood
            // the pool (poolLimit) before the recount can judge, so
            // cap the LIKE patterns per textual TV at the 100
            // longest tokens (the most specific ones).
            usort($patternValues, static function ($a, $b) use ($charset) {
                $byLength = mb_strlen($b, $charset) <=> mb_strlen($a, $charset);

                return $byLength !== 0 ? $byLength : strcmp($a, $b);
            });
            $patternValues = array_slice($patternValues, 0, $maxPoolPatterns);
        }
        foreach ($patternValues as $normalizedValue) {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $normalizedValue);
            $tvFilterGroups[] = $tvName . '==%' . $escaped . '%';
        }
    }
    $userTvFilters = trim((string)($scriptProperties['tvFilters'] ?? ''));
    if (!empty($tvFilterGroups)) {
        if ($userTvFilters !== '') {
            // AND the user's tvFilters with the snippet OR-groups via
            // DNF expansion (Fetch groups are OR of AND-groups).
            $combinedGroups = [];
            foreach (explode('||', $userTvFilters) as $userGroup) {
                foreach ($tvFilterGroups as $snippetGroup) {
                    $combinedGroups[] = trim($userGroup) . ',' . $snippetGroup;
                }
            }
            $tvFilters = implode('||', $combinedGroups);
        } else {
            $tvFilters = implode('||', $tvFilterGroups);
        }
        $poolQueries[] = array_merge($poolBase, ['tvFilters' => $tvFilters]);
    }
    if ($byParent && $sourceParent > 0) {
        $parentWhere = $baseWhere;
        if (!array_key_exists('parent', $parentWhere)) {
            $parentWhere['parent'] = $sourceParent;
        }
        $parentQuery = array_merge($poolBase, ['where' => $parentWhere]);
        if ($userTvFilters !== '') {
            $parentQuery['tvFilters'] = $userTvFilters;
        }
        $poolQueries[] = $parentQuery;
    }

    foreach ($poolQueries as $poolConfig) {
        $pdoFetch->setConfig($poolConfig, false);
        foreach ((array)$pdoFetch->run() as $poolRow) {
            if (!is_array($poolRow) || !isset($poolRow['id'])) {
                continue;
            }
            $poolRows[(int)$poolRow['id']] = $poolRow;
        }
    }
    $pdoFetch->addTime(
        'pdoRelated pool: ' . count($poolRows) . ' candidates'
        . ($poolLimit > 0 ? ' (poolLimit ' . $poolLimit . ')' : ' (poolLimit off)')
    );
}

// -- recount matches per candidate, filter, sort, slice --
$scored = [];
foreach ($poolRows as $row) {
    if ($resource && (int)$row['id'] === (int)$resource->get('id')) {
        continue;
    }
    $matches = 0;
    $matchedTvs = [];
    foreach ($sourceValues as $tvName => $sourceSet) {
        if ($sourceSet === []) {
            continue;
        }
        $candidateSet = $normalizedSet($row[$tvName] ?? '', $tvIsNumeric[$tvName] ?? false, $tvIsTextual[$tvName] ?? false);
        $shared = count(array_intersect_key($sourceSet, $candidateSet));
        if ($shared > 0) {
            $matches += $shared;
            $matchedTvs[] = $tvName;
        }
    }
    if ($byParent && $sourceParent > 0 && (int)($row['parent'] ?? 0) === $sourceParent) {
        $matches++;
    }
    if ($matches >= $minMatches) {
        $scored[] = ['row' => $row, 'matches' => $matches, 'matchedTvs' => $matchedTvs];
    }
}
$pdoFetch->addTime('pdoRelated after minMatches: ' . count($scored));
// Matches DESC first; a plain single-field sortby/sortdir breaks
// ties across both pools (the pool order alone is segment-wise).
$sortField = trim((string)($scriptProperties['sortby'] ?? 'publishedon'));
$sortField = trim((string)preg_replace('/^.*\./', '', $sortField), " \t\n\r\0\x0B`");
$sortDesc = strtoupper((string)($scriptProperties['sortdir'] ?? 'DESC')) !== 'ASC';
if ($sortField !== '' && strpos($sortField, ',') === false && strpos($sortField, '(') === false) {
    usort($scored, static function (array $a, array $b) use ($sortField, $sortDesc): int {
        $byMatches = $b['matches'] <=> $a['matches'];
        if ($byMatches !== 0) {
            return $byMatches;
        }
        $va = $a['row'][$sortField] ?? null;
        $vb = $b['row'][$sortField] ?? null;
        $cmp = (is_numeric($va) && is_numeric($vb))
            ? ((float)$va <=> (float)$vb)
            : strcmp((string)$va, (string)$vb);

        return $sortDesc ? -$cmp : $cmp;
    });
} else {
    usort($scored, static fn(array $a, array $b): int => $b['matches'] <=> $a['matches']);
}
$sliced = array_slice($scored, $offset, $limit > 0 ? $limit : null);

// -- final rows with the caller's prepare/include settings, in
//    scored order (pool rows above were forced raw for counting) --
$rows = [];
if ($sliced !== []) {
    $slicedIds = array_map(static fn(array $entry): int => (int)$entry['row']['id'], $sliced);
    $finalConfig = array_diff_key(
        $scriptProperties,
        array_flip(array_merge($ownKeys, ['where', 'additionalPlaceholders']))
    );
    $finalConfig['return'] = 'data';
    $finalConfig['limit'] = 0;
    $finalConfig['offset'] = 0;
    $finalById = [];
    foreach ((array)$pdoFetch->getCollection(modResource::class, ['id:IN' => $slicedIds], $finalConfig) as $finalRow) {
        if (is_array($finalRow) && isset($finalRow['id'])) {
            $finalById[(int)$finalRow['id']] = $finalRow;
        }
    }

    $useWeblinkUrl = !empty($scriptProperties['useWeblinkUrl']);
    foreach ($sliced as $position => $entry) {
        $row = $finalById[(int)$entry['row']['id']] ?? $entry['row'];
        if (!empty($useWeblinkUrl) && ($row['class_key'] ?? '') === modWebLink::class) {
            $row['link'] = is_numeric(trim((string)($row['content'] ?? ''), '[]~ '))
                ? $pdoFetch->makeUrl((int)trim((string)$row['content'], '[]~ '), $row)
                : (string)($row['content'] ?? '');
        } else {
            $row['link'] = $pdoFetch->makeUrl($row['id'], $row);
        }
        $row = $pdoFetch->hideContentUnlessIncluded($row);
        $row['matches'] = $entry['matches'];
        $row['matchedTvs'] = implode(',', $entry['matchedTvs']);
        $row['idx'] = $offset + $position + 1;
        $rows[] = $row;
    }
}
$pdoFetch->addTime('pdoRelated returned: ' . count($rows));

// -- tail: data / json / chunks with placeholders (pattern of
//    pdoresources + pdoneighbors, incl. #65/#160 data placeholders) --
$log = '';
if ($modx->user->isAuthenticated('mgr') && $showLog) {
    $log = print_r($pdoFetch->getTime(), true);
    $modx->setPlaceholder('pdoRelatedLog', $log);
}

if ($return === 'data') {
    if (!empty($toSeparatePlaceholders)) {
        $modx->setPlaceholders($rows, $toSeparatePlaceholders);
    }
    if (!empty($toPlaceholder)) {
        $modx->setPlaceholder($toPlaceholder, $rows);
    }

    return $rows;
}

if ($return === 'json') {
    $json = json_encode($rows, JSON_INVALID_UTF8_SUBSTITUTE);
    $json = $json === false ? '[]' : $json;
    if (!empty($toSeparatePlaceholders)) {
        $modx->setPlaceholders($rows, $toSeparatePlaceholders);
    }
    if (!empty($toPlaceholder)) {
        $modx->setPlaceholder($toPlaceholder, $json);
    }

    return $json;
}

$renderedRows = [];
foreach ($rows as $row) {
    $renderedRows[] = !empty($tpl)
        ? $pdoFetch->getChunk($tpl, $row, $fastMode)
        : $pdoFetch->getChunk('', $row);
}
$imploded = implode($outputSeparator, $renderedRows);

if (!empty($toSeparatePlaceholders)) {
    $modx->setPlaceholders($rows, $toSeparatePlaceholders);
}
$rendered = '';
if (empty($toSeparatePlaceholders) || !empty($toPlaceholder)) {
    $rendered = (!empty($rows) || !empty($wrapIfEmpty))
        ? (!empty($tplWrapper)
            ? $pdoFetch->getChunk($tplWrapper, array_merge($additionalPlaceholders, ['output' => $imploded]), $fastMode)
            : $imploded)
        : '';
}
if (!empty($toPlaceholder)) {
    $modx->setPlaceholder($toPlaceholder, $rendered);
}
if (empty($toSeparatePlaceholders) && empty($toPlaceholder)) {
    return $rendered;
}
