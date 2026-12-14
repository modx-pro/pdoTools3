<?php

use ModxPro\PdoTools\Fetch;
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
// types) — word-level text similarity/stemming is deliberately out
// of scope (follow-up #200).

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
$limit = isset($limit) && is_numeric($limit) ? max(0, (int)$limit) : 10;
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

$tvNames = [];
foreach (explode(',', (string)($tvs ?? '')) as $tvName) {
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

        return $float === '' || $float === '-' ? '0' : $float;
    }

    return mb_strtolower($value, $charset);
};
$splitValues = static function ($raw) {
    return ($raw === null || (string)$raw === '') ? [] : explode('@@', (string)$raw);
};
$normalizedSet = static function ($raw, $isNumeric) use ($splitValues, $normalizeValue) {
    $set = [];
    foreach ($splitValues($raw) as $single) {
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
$sourceRawValues = [];
$tvIsNumeric = [];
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
        $isNumeric = strpos(strtolower((string)$tv->get('type')), 'number') !== false;
        $tvIsNumeric[$tvName] = $isNumeric;
        $rawValues = [];
        foreach ($splitValues($resource->getTVValue($tvName)) as $single) {
            $single = trim($single);
            if ($single !== '') {
                $rawValues[] = $single;
            }
        }
        $sourceRawValues[$tvName] = $rawValues;
        $sourceValues[$tvName] = $normalizedSet($resource->getTVValue($tvName), $isNumeric);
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
    if (is_string($userWhere) && $userWhere !== '') {
        $baseWhere[] = $userWhere;
    }
    $baseWhere['id:!='] = (int)$resource->get('id');
    if ($sameClass) {
        $baseWhere['class_key'] = (string)$resource->get('class_key');
    }

    $userIncludeTVs = array_filter(array_map('trim', explode(',', (string)($scriptProperties['includeTVs'] ?? ''))));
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
    unset(
        $poolBase['tvFilters'], $poolBase['tvs'], $poolBase['byParent'], $poolBase['minMatches'],
        $poolBase['poolLimit'], $poolBase['sameClass'], $poolBase['tpl'], $poolBase['tplWrapper'],
        $poolBase['tplFirst'], $poolBase['tplLast'], $poolBase['tplOdd'], $poolBase['tplEven'],
        $poolBase['toPlaceholder'], $poolBase['toSeparatePlaceholders'], $poolBase['returnIds']
    );

    $poolQueries = [];
    $tvFilterGroups = [];
    foreach ($sourceRawValues as $tvName => $rawValues) {
        foreach ($rawValues as $rawValue) {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $rawValue);
            // Fetch::addTVFilters understands symbolic operators only:
            // '==' maps to LIKE, so the explicit %...% gives the
            // substring superset the PHP recount then matches exactly.
            $tvFilterGroups[] = $tvName . '==%' . $escaped . '%';
        }
    }
    if (!empty($tvFilterGroups)) {
        $poolQueries[] = array_merge($poolBase, ['tvFilters' => implode('||', $tvFilterGroups)]);
    }
    if ($byParent && $sourceParent > 0) {
        $parentWhere = $baseWhere;
        $parentWhere['parent'] = $sourceParent;
        $poolQueries[] = array_merge($poolBase, ['where' => $parentWhere]);
    }

    foreach ($poolQueries as $poolConfig) {
        $pdoFetch->setConfig($poolConfig, false);
        foreach ((array)$pdoFetch->run() as $poolRow) {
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
    $matches = 0;
    $matchedTvs = [];
    foreach ($sourceValues as $tvName => $sourceSet) {
        if ($sourceSet === []) {
            continue;
        }
        $candidateSet = $normalizedSet($row[$tvName] ?? '', $tvIsNumeric[$tvName] ?? false);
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
usort($scored, static fn(array $a, array $b): int => $b['matches'] <=> $a['matches']);
$sliced = array_slice($scored, $offset, $limit > 0 ? $limit : null);

// -- final rows with the caller's prepare/include settings, in
//    scored order (pool rows above were forced raw for counting) --
$rows = [];
if ($sliced !== []) {
    $slicedIds = array_map(static fn(array $entry): int => (int)$entry['row']['id'], $sliced);
    $finalConfig = $scriptProperties;
    unset(
        $finalConfig['where'], $finalConfig['tvFilters'], $finalConfig['tvs'], $finalConfig['byParent'],
        $finalConfig['minMatches'], $finalConfig['poolLimit'], $finalConfig['sameClass'],
        $finalConfig['tpl'], $finalConfig['tplWrapper'], $finalConfig['toPlaceholder'],
        $finalConfig['toSeparatePlaceholders'], $finalConfig['returnIds'], $finalConfig['additionalPlaceholders']
    );
    $finalConfig['return'] = 'data';
    $finalConfig['limit'] = 0;
    $finalConfig['offset'] = 0;
    $finalById = [];
    foreach ((array)$pdoFetch->getCollection(modResource::class, ['id:IN' => $slicedIds], $finalConfig) as $finalRow) {
        $finalById[(int)$finalRow['id']] = $finalRow;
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
