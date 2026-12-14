<?php

use ModxPro\PdoTools\Fetch;
use MODX\Revolution\modResource;

/** @var array $scriptProperties */
/** @var modX $modx */

if (!empty($input)) {
    $id = $input;
}
if (!isset($default)) {
    $default = '';
}
if (!isset($output)) {
    $output = '';
}
$class = $modx->getOption('class', $scriptProperties, modResource::class, true);
$alias = $modx->getAlias($class);
$isResource = $class === modResource::class || in_array($class, $modx->getDescendants(modResource::class));

if (empty($field)) {
    $field = 'pagetitle';
}
$top = isset($top) ? (int)$top : 0;
$topLevel = isset($topLevel) ? (int)$topLevel : 0;
if (!empty($options) && is_string($options)) {
    $options = trim($options);
    if ($options[0] == '{') {
        $tmp = json_decode($options, true);
        if (is_array($tmp)) {
            extract($tmp, EXTR_OVERWRITE);
            $scriptProperties = array_merge($scriptProperties, $tmp);
        }
    } else {
        $field = $options;
    }
}
if (empty($id)) {
    if (!empty($modx->resource)) {
        $id = $modx->resource->id;
    } else {
        return 'You must specify an id of ' . $alias;
    }
}
if (!isset($context)) {
    $context = '';
}

// Normalize once, after &options extraction: a tag-passed string
// 'false' is truthy in PHP, so exempt it explicitly (like forceXML
// handling in pdoSitemap) (#72 re-review).
$ultimate = !empty($ultimate) && !(is_string($ultimate) && strtolower($ultimate) === 'false');

// #73: topId is the dedicated ancestor-id parameter for ultimate
// mode (returns that ancestor itself); top keeps its climb-count
// meaning elsewhere and is a deprecated alias of topId inside
// ultimate mode (warned about below, once the fetch service exists).
$topId = isset($topId) ? (int)$topId : 0;
$targetId = $topId > 0 ? $topId : ($ultimate ? $top : 0);
$targetFromTopId = $topId > 0;
$targetNotReached = false;

// Gets the parent from root of context, if specified
// #72: &ultimate alone (without &top/&topLevel) must also enter this
// block — the ultimate branch below climbs to the topmost ancestor
// on its own when both bounds are zero.
if ($isResource && $id && ($top || $topLevel || $ultimate)) {
    // Select needed context for parents functionality
    if (empty($context)) {
        $q = $modx->newQuery($class, $id);
        $q->select('context_key');
        $tstart = microtime(true);
        if ($q->prepare() && $q->stmt->execute()) {
            $modx->queryTime += microtime(true) - $tstart;
            $modx->executedQueries++;
            $context = $q->stmt->fetch(PDO::FETCH_COLUMN);
        }
    }
    // Original pdoField logic
    if (empty($ultimate)) {
        if ($topLevel) {
            $pids = $modx->getChildIds(0, $topLevel, ['context' => $context]);
            $pid = $id;
            while (true) {
                $tmp = $modx->getParentIds($pid, 1, ['context' => $context]);
                if (!$pid = current($tmp)) {
                    break;
                } elseif (in_array($pid, $pids)) {
                    $id = $pid;
                    break;
                }
            }
        } elseif ($top) {
            $pid = $id;
            for ($i = 1; $i <= $top; $i++) {
                $tmp = $modx->getParentIds($pid, 1, ['context' => $context]);
                if (!$pid = current($tmp)) {
                    break;
                }
                $id = $pid;
            }
        }
    }
    // UltimateParent logic
    // https://github.com/splittingred/UltimateParent/blob/develop/core/components/ultimateparent/snippet.ultimateparent.php
    elseif ($id != $targetId) {
        // getParentIds() appends a 0 sentinel at the root; it must
        // not count as an ancestor (#73).
        $countAncestors = static function ($parentIds): int {
            return count(array_filter($parentIds, static function ($p) {
                return (int)$p > 0;
            }));
        };
        $foundTarget = false;
        $pid = $id;
        $pids = $modx->getParentIds($id, 10, ['context' => $context]);
        if (!$topLevel || $countAncestors($pids) >= $topLevel) {
            while ($parentIds = $modx->getParentIds($id, 1, ['context' => $context])) {
                $pid = array_pop($parentIds);
                if ((int)$pid <= 0) {
                    break;
                }
                if ($targetId > 0 && (int)$pid === (int)$targetId) {
                    // topId returns the ancestor itself; the deprecated
                    // top alias keeps its previous result (its child).
                    if ($targetFromTopId) {
                        $id = $pid;
                    }
                    $foundTarget = true;
                    break;
                }
                $id = $pid;
                $parentIds = $modx->getParentIds($id, 10, ['context' => $context]);
                if ($topLevel && $countAncestors($parentIds) < $topLevel) {
                    break;
                }
            }
        }
        $targetNotReached = $targetId > 0 && !$foundTarget;
    }
}

$modx->services['pdotools_config'] = $scriptProperties;
$pdoFetch = $modx->services->get(Fetch::class);
$pdoFetch->addTime('pdoTools loaded');
// #73: warn once about the deprecated top-as-id alias in ultimate
// mode, and about a topId that has no effect without it.
if ($ultimate && $top > 0) {
    $pdoFetch->warnDeprecatedAlias('top', 'topId', 'pdoField');
}
if (!$ultimate && $topId > 0) {
    $pdoFetch->warnIgnoredParameter('topId', 'pdoField', 'has no effect without &ultimate; ignored');
}
if ($targetNotReached) {
    $pdoFetch->warnIgnoredParameter(
        $targetFromTopId ? 'topId' : 'top',
        'pdoField',
        'ancestor id ' . $targetId . ' not reached; closest available ancestor (or the resource itself) is used'
    );
}

$where = [$alias . '.id' => $id];
// Add custom parameters
foreach (['where'] as $v) {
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

// Fields to select
// #74: compare column names case-insensitively, but never lowercase
// the name passed to includeTVs — TV names are case-sensitive, and
// destroying their case breaks the lookup entirely on binary
// collations (ci collations happen to mask it).
$foldCase = static function ($value) {
    $value = (string)$value;
    return function_exists('mb_strtolower') ? mb_strtolower($value) : strtolower($value);
};
$resourceColumns = array_keys($modx->getFieldMeta($class));
$columnByLower = [];
foreach ($resourceColumns as $column) {
    $columnByLower[$foldCase($column)] = $column;
}
$field = trim((string)$field);
$fieldLower = $foldCase($field);
if (isset($columnByLower[$fieldLower])) {
    $scriptProperties['select'] = [$alias => $columnByLower[$fieldLower]];
    $scriptProperties['includeTVs'] = '';
} elseif ($isResource) {
    $scriptProperties['select'] = [$alias => 'id'];
    $scriptProperties['includeTVs'] = $field;
}
// Additional default field
$defaultLower = '';
if (!empty($default)) {
    $default = trim((string)$default);
    $defaultLower = $foldCase($default);
    if (isset($columnByLower[$defaultLower])) {
        $scriptProperties['select'][$alias] .= ',' . $columnByLower[$defaultLower];
    } elseif ($isResource) {
        $scriptProperties['includeTVs'] = empty($scriptProperties['includeTVs'])
            ? $default
            : $scriptProperties['includeTVs'] . ',' . $default;
    }
}

$scriptProperties['disableConditions'] = true;
if ($row = $pdoFetch->getArray($class, $where, $scriptProperties)) {
    foreach ($row as $k => $v) {
        if ($foldCase($k) == $fieldLower && $v != '') {
            $output = $v;
            break;
        }
    }

    if (empty($output) && !empty($default)) {
        foreach ($row as $k => $v) {
            if ($foldCase($k) == $defaultLower && $v != '') {
                $output = $v;
                break;
            }
        }
    }
}

if (!empty($toPlaceholder)) {
    $modx->setPlaceholder($toPlaceholder, $output);
} else {
    return $output;
}
