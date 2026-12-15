<?php

use ModxPro\PdoTools\Fetch;
use MODX\Revolution\modResource;
use MODX\Revolution\modWebLink;

/** @var \MODX\Revolution\modX $modx */
/** @var array $scriptProperties */

$modx->services['pdotools_config'] = $scriptProperties;
$pdoFetch = $modx->services->get(Fetch::class);
$pdoFetch->addTime('pdoTools loaded');

if (empty($id)) {
    $id = $modx->resource->id;
}
// #67: unset/null/''/non-numeric keep the default of 1; 0 means
// unlimited neighbors on both sides (as &limit=0 elsewhere in
// pdoTools); any negative value (checked before the cast, so -0.5
// clamps too) falls back to the default 1.
$limitValue = isset($limit) && is_numeric($limit) ? (float)$limit : 1;
$limit = $limitValue < 0 ? 1 : (int)$limitValue;
// #48: align the programmatic path with the snippet property default
// (depth=0: only direct children are expanded when &parents is given).
// Without this, calls lacking &depth (or passing ''/null) inherited
// Fetch's 10-level expansion while manager/tag calls got 0.
if (empty($scriptProperties['depth'])) {
    $scriptProperties['depth'] = 0;
}
if (!isset($outputSeparator)) {
    $outputSeparator = "\n";
}
$fastMode = !empty($fastMode);
if (!isset($return)) {
    $return = 'chunks';
}
// Fetch compares return modes case-insensitively; do the same here so
// &return=`Data`/`JSON` from a tag behave like their lowercase forms.
$return = strtolower(is_scalar($return) ? (string)$return : 'chunks');
if ($return === 'tpl') {
    $pdoFetch->warnDeprecatedAlias('tpl', 'chunks', 'pdoNeighbors');
}

$class = modResource::class;
$alias = $modx->getAlias($class);
$resource = ($id == $modx->resource->id)
    ? $modx->resource
    : $modx->getObject($class, $id);
if (!$resource) {
    return '';
}

// We need to determine ids of neighbors
$params = $scriptProperties;
$params['select'] = 'id';
$params['limit'] = 0;
// The ids query must always return rows, whatever &return the caller
// asked for; the user-facing return mode is applied to the final
// output below (#69).
$params['return'] = 'data';
// Programmatic calls may pass parents as an array; normalize it to the
// string form (in every copy that reaches Fetch) so it goes through the
// same branch below instead of reaching Fetch::run() explode() as an
// array (#70). Without the $params/$scriptProperties sync the else
// branch would still hand the raw array to Fetch, where [0] restricts
// the query while '0' is empty() and skips the parents filter entirely.
if (isset($parents) && is_array($parents)) {
    $parents = implode(',', array_filter($parents, 'is_scalar'));
    $params['parents'] = $parents;
    $scriptProperties['parents'] = $parents;
}
if (!empty($parents) && is_string($parents)) {
    $parents = array_map('trim', explode(',', $parents));
    if (!in_array($resource->parent, $parents)) {
        $parents[] = $resource->parent;
    }
    $key = array_search($resource->parent * -1, $parents);
    if ($key !== false) {
        unset($parents[$key]);
    }
    $params['parents'] = implode(',', $parents);
    $ids = $pdoFetch->getCollection(modResource::class, [], $params);
    unset($scriptProperties['parents']);
} else {
    $ids = $pdoFetch->getCollection(modResource::class, ['parent' => $resource->parent], $params);
}

$found = false;
$prev = $next = [];
foreach ($ids as $v) {
    if ($v['id'] == $id) {
        $found = true;
        continue;
    } elseif (!$found) {
        $prev[] = $v['id'];
    } else {
        $next[] = $v['id'];
        if ($limit > 0 && count($next) >= $limit) {
            break;
        }
    }
}
// #67: 0 = unlimited, keep the whole prev side.
if ($limit > 0) {
    $prev = array_splice($prev, $limit * -1);
}
if (!empty($loop)) {
    // #68: fill the empty side cyclically from the opposite end, up
    // to $limit elements (a single wrap element when unlimited),
    // never including the resource itself; finite limits also
    // exclude ids already in the opposite bucket.
    $others = array_values(array_filter($ids, static function ($v) use ($id) {
        return (int)$v['id'] !== (int)$id;
    }));
    $fillCount = $limit > 0 ? $limit : 1;
    if (!count($prev)) {
        // With an unlimited next side every other id is already in
        // $next, so the single wrap element is taken unfiltered
        // (the #67 pinned behavior); finite limits exclude the
        // opposite bucket to avoid duplicate neighbors.
        $pool = $limit > 0
            ? array_values(array_filter($others, static function ($v) use ($next) {
                return !in_array($v['id'], $next);
            }))
            : $others;
        $prev = array_column(array_slice($pool, -$fillCount), 'id');
    } elseif (!count($next)) {
        $pool = $limit > 0
            ? array_values(array_filter($others, static function ($v) use ($prev) {
                return !in_array($v['id'], $prev);
            }))
            : $others;
        $next = array_column(array_slice($pool, 0, $fillCount), 'id');
    }
}
$ids = array_merge($prev, $next, [$resource->parent]);
$pdoFetch->addTime('Found ids of neighbors: ' . implode(',', $ids));

// Query conditions
$where = [$alias . '.id:IN' => $ids];

// Fields to select
$resourceColumns = array_keys($modx->getFieldMeta($class));
// #80: shared gate with Fetch/pdoCrumbs (content stays when included
// or needed for a weblink target).
if (!$pdoFetch->shouldSelectContent()) {
    $key = array_search('content', $resourceColumns);
    if ($key !== false) {
        unset($resourceColumns[$key]);
    }
}
$select = [$alias => implode(',', $resourceColumns)];

// Add custom parameters
foreach (['where', 'select'] as $v) {
    if (!empty($scriptProperties[$v])) {
        $tmp = $scriptProperties[$v];
        if (!is_array($tmp)) {
            $tmp = json_decode($tmp, true);
        }
        if (is_array($tmp)) {
            $$v = array_merge($$v, $tmp);
        }
    }
    unset($scriptProperties[$v]);
}
$pdoFetch->addTime('Conditions prepared');

// Default parameters
$default = [
    'class' => $class,
    'where' => $where,
    'select' => $select,
    //'groupby' => $class.'.id',
    'sortby' => $class . '.menuindex',
    'sortdir' => 'ASC',
    'return' => 'data',
    'limit' => 0,
    'totalVar' => 'pdoneighbors.total',
];

// Merge all properties and run!
// Force the internal query to data mode for the same reason as $params
// above: a user &return must not change what run() hands to the loop.
unset($scriptProperties['limit']);
$scriptProperties['return'] = 'data';
$pdoFetch->addTime('Query parameters ready');
$pdoFetch->setConfig(array_merge($default, $scriptProperties), false);
// #204: the select above is the internal all-columns list, not a
// user explicit content request: keep the pre-#204 hide semantics.
$pdoFetch->setContentExplicitlySelected(false);

$rows = $pdoFetch->run();
$prev = array_flip($prev);
$next = array_flip($next);
$output = ['prev' => [], 'up' => [], 'next' => []];
foreach ($rows as $row) {
    if (empty($row['menutitle'])) {
        $row['menutitle'] = $row['pagetitle'];
    }
    if (!empty($useWeblinkUrl) && $row['class_key'] === modWebLink::class) {
        $row['link'] = is_numeric(trim($row['content'], '[]~ '))
            ? $pdoFetch->makeUrl((int)trim($row['content'], '[]~ '), $row)
            : $row['content'];
    } else {
        $row['link'] = $pdoFetch->makeUrl($row['id'], $row);
    }

    // #80: content is a weblink-target input, not output.
    $row = $pdoFetch->hideContentUnlessIncluded($row);

    if (isset($prev[$row['id']])) {
        if ($return === 'data' || $return === 'json') {
            $output['prev'][] = $row;
        } else {
            $output['prev'][] = !empty($tplPrev)
                ? $pdoFetch->getChunk($tplPrev, $row, $fastMode)
                : $pdoFetch->getChunk('', $row);
        }
    } elseif (isset($next[$row['id']])) {
        if ($return === 'data' || $return === 'json') {
            $output['next'][] = $row;
        } else {
            $output['next'][] = !empty($tplNext)
                ? $pdoFetch->getChunk($tplNext, $row, $fastMode)
                : $pdoFetch->getChunk('', $row);
        }
    } else {
        if ($return === 'data' || $return === 'json') {
            $output['up'][] = $row;
        } else {
            $output['up'][] = !empty($tplUp)
                ? $pdoFetch->getChunk($tplUp, $row, $fastMode)
                : $pdoFetch->getChunk('', $row);
        }
    }
}
$pdoFetch->addTime('Chunks processed');

$log = '';
if ($modx->user->hasSessionContext('mgr') && !empty($showLog)) {
    $log .= '<pre class="pdoNeighborsLog">' . print_r($pdoFetch->getTime(), 1) . '</pre>';
}

// Programmatic return modes hand the structured neighbor rows to the
// caller instead of rendering placeholders/chunks (#69). Placeholder
// requests are still honored so tag callers do not silently lose output.
if ($return === 'data' || $return === 'json') {
    if (!empty($log)) {
        $modx->setPlaceholder('pdoNeighborsLog', $log);
    }
    if ($return === 'data') {
        if (!empty($toSeparatePlaceholders)) {
            $placeholders = $output;
            $placeholders['log'] = $log;
            $modx->setPlaceholders($placeholders, $toSeparatePlaceholders);
        }
        if (!empty($toPlaceholder)) {
            $modx->setPlaceholder($toPlaceholder, $output);
        }

        return $output;
    }

    $json = (string)json_encode($output, JSON_INVALID_UTF8_SUBSTITUTE);
    if (!empty($toSeparatePlaceholders)) {
        $placeholders = [];
        foreach ($output as $key => $bucket) {
            $placeholders[$key] = (string)json_encode($bucket, JSON_INVALID_UTF8_SUBSTITUTE);
        }
        $placeholders['log'] = $log;
        $modx->setPlaceholders($placeholders, $toSeparatePlaceholders);
    }
    if (!empty($toPlaceholder)) {
        $modx->setPlaceholder($toPlaceholder, $json);
    }

    return $json;
}

foreach ($output as &$row) {
    $row = implode($outputSeparator, $row);
}

// #71: toSeparatePlaceholders and toPlaceholder are independent
// (like the data/json branches above): set both when given. In
// chunks mode the toPlaceholder value is the same rendered output
// the else branch used to produce (the tplWrapper render over the
// imploded buckets, or '' when there is nothing to wrap, plus $log).
if (!empty($toSeparatePlaceholders)) {
    $placeholders = $output;
    $placeholders['log'] = $log;
    $modx->setPlaceholders($placeholders, $toSeparatePlaceholders);
}
$rendered = '';
if (empty($toSeparatePlaceholders) || !empty($toPlaceholder)) {
    $rendered = (!empty($rows) || !empty($wrapIfEmpty))
        ? (!empty($tplWrapper)
            ? $pdoFetch->getChunk($tplWrapper, $output, $fastMode)
            : $pdoFetch->getChunk('', $output))
        : '';
    $rendered .= $log;
}
if (!empty($toPlaceholder)) {
    $modx->setPlaceholder($toPlaceholder, $rendered);
}
if (empty($toSeparatePlaceholders) && empty($toPlaceholder)) {
    return $rendered;
}
