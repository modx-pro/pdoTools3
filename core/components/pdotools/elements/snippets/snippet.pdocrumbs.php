<?php

use ModxPro\PdoTools\Fetch;
use ModxPro\PdoTools\Support\TemplateFlags;
use MODX\Revolution\modChunk;
use MODX\Revolution\modResource;
use MODX\Revolution\modWebLink;

/** @var array $scriptProperties */
/** @var \MODX\Revolution\modX $modx */


$modx->services['pdotools_config'] = $scriptProperties;
$pdoFetch = $modx->services->get(Fetch::class);

$pdoFetch->addTime('pdoTools loaded');

if (!isset($from) || $from == '') {
    $from = 0;
}
if (empty($to)) {
    $to = $modx->resource->id;
}
if (empty($direction)) {
    $direction = 'ltr';
}
if ($outputSeparator == '&nbsp;&rarr;&nbsp;' && $direction == 'rtl') {
    $outputSeparator = '&nbsp;&larr;&nbsp;';
}
$limit = $limit ?: 10;

// For compatibility with BreadCrumb
$usedMaxCrumbs = false;
if (!empty($maxCrumbs)) {
    // #49: maxCrumbs is a deprecated alias of limit (BreadCrumb compat);
    // it also wins over an explicitly given &limit (baseline priority).
    $usedMaxCrumbs = true;
    $pdoFetch->warnDeprecatedAlias('maxCrumbs', 'limit', 'pdoCrumbs');
    $limit = $maxCrumbs;
}
// #48: the Fetch query must not re-limit what the normalized $limit
// already bounds. Previously a tag-passed &limit=`0` became 10 locally
// (getParentIds depth below) but stayed 0 in $scriptProperties, and
// syncing the value verbatim would cut the farthest ancestor out of
// the query (the id list also contains the resource itself and the
// optional home crumb). The id list is already bounded by the depth
// above, so drop the query LIMIT entirely.
$scriptProperties['limit'] = 0;
if (isset($return) && is_string($return)) {
    $return = strtolower($return);
}
if (isset($return) && $return === 'tpl') {
    $pdoFetch->warnDeprecatedAlias('tpl', 'chunks', 'pdoCrumbs');
}
if (!empty($containerTpl)) {
    $tplWrapper = $containerTpl;
}
if (!empty($currentCrumbTpl)) {
    $tplCurrent = $currentCrumbTpl;
}
if (!empty($linkCrumbTpl)) {
    $scriptProperties['tpl'] = $linkCrumbTpl;
}
if (!empty($maxCrumbTpl)) {
    $tplMax = $maxCrumbTpl;
}
if (isset($showBreadCrumbsAtHome)) {
    $showAtHome = $showBreadCrumbsAtHome;
}
if (isset($showHomeCrumb)) {
    $showHome = $showHomeCrumb;
}
if (isset($showCurrentCrumb)) {
    $showCurrent = $showCurrentCrumb;
}
// --
$fastMode = !empty($fastMode);
$siteStart = (int)$modx->getOption('siteStart', $scriptProperties, $modx->getOption('site_start'));

if (empty($showAtHome) && $modx->resource->id === $siteStart) {
    return '';
}

$class = modResource::class;
$alias = $modx->getAlias($class);
// Start building "Where" expression
$where = [];
if (empty($showUnpublished) && empty($showUnPub)) {
    $where['published'] = 1;
}
if (empty($showHidden)) {
    $where['hidemenu'] = 0;
}
if (empty($showDeleted)) {
    $where['deleted'] = 0;
}
if (!empty($hideContainers) && empty($showContainer)) {
    $where['isfolder'] = 0;
}

$resource = ($to == $modx->resource->id)
    ? $modx->resource
    : $modx->getObject($class, $to);

if (!$resource) {
    $message = 'Could not build breadcrumbs to resource "' . $to . '"';

    return '';
}

if (!empty($customParents)) {
    $customParents = is_array($customParents) ? $customParents : array_map('trim', explode(',', $customParents));
    $parents = is_array($customParents) ? array_reverse($customParents) : [];
} elseif (!empty($parents) && !is_array($parents)) {
    $parents = array_map('trim', explode(',', (string)$parents));
}
if (empty($parents)) {
    $parents = $modx->getParentIds($resource->id, $limit, ['context' => $resource->get('context_key')]);
}
// Empty segments from string lists (e.g. "1,,2") never count (#49).
$parents = array_values(array_filter($parents, static function ($parent) {
    return $parent !== '' && $parent !== null;
}));
// #49: the maxCrumbs alias now also bounds explicitly given chains
// (nearest ancestors kept, list taken nearest-first as getParentIds
// returns it). Scoped to the alias on purpose: the canonical &limit
// keeps its baseline behavior for explicit lists (unbounded), so
// deep explicit chains are not silently truncated by the default 10.
// The query-side invariant from #48 is untouched.
if ($usedMaxCrumbs && !empty($parents) && count($parents) > (int)$limit) {
    $parents = array_slice($parents, 0, (int)$limit);
}
if (!empty($showHome)) {
    $parents[] = $siteStart;
}

$ids = [$resource->id];
foreach ($parents as $parent) {
    if (!empty($parent)) {
        $ids[] = $parent;
    }
    if (!empty($from) && $parent == $from) {
        break;
    }
}
$where['id:IN'] = $ids;

if (!empty($exclude)) {
    $where['id:NOT IN'] = array_map('trim', explode(',', $exclude));
}

// Fields to select
$resourceColumns = array_keys($modx->getFieldMeta($class));
// #80: same gate as Fetch: content is selected only when it can be
// exposed (&includeContent explicitly on) or feeds the weblink
// target (&useWeblinkUrl); without the parameter nothing is dropped.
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
    'groupby' => $alias . '.id',
    'sortby' => "find_in_set(`$alias`.`id`,'" . implode(',', $ids) . "')",
    'sortdir' => '',
    'return' => 'data',
    'totalVar' => 'pdocrumbs.total',
    'disableConditions' => true,
];

// Merge all properties and run! The internal query must always
// return rows: a user &return (declared in properties since #48)
// governs only the final output below, so force data here like
// pdoNeighbors/pdoArchive do instead of letting it leak into Fetch.
$scriptProperties['return'] = 'data';
$pdoFetch->addTime('Query parameters ready');
$pdoFetch->setConfig(array_merge($default, $scriptProperties), false);
// #204: the select above is the internal all-columns list, not a
// user explicit content request: keep the pre-#204 hide semantics.
$pdoFetch->setContentExplicitlySelected(false);
$rows = $pdoFetch->run();

$output = [];
$prepared = [];
if (!empty($rows) && is_array($rows)) {
    if (strtolower($direction) == 'ltr') {
        $rows = array_reverse($rows);
    }

    foreach ($rows as $row) {
        if (!empty($useWeblinkUrl) && $row['class_key'] === modWebLink::class) {
            $row['link'] = is_numeric(trim($row['content'], '[]~ '))
                ? $pdoFetch->makeUrl((int)trim($row['content'], '[]~ '), $row)
                : $row['content'];
        } else {
            $row['link'] = $pdoFetch->makeUrl($row['id'], $row);
        }

        // #80: content is a weblink-target input, not output.
        $row = $pdoFetch->hideContentUnlessIncluded($row);

        $row = array_merge(
            $scriptProperties,
            $row,
            ['idx' => $pdoFetch->idx++]
        );
        if (empty($row['menutitle'])) {
            $row['menutitle'] = $row['pagetitle'];
        }

        if (isset($return) && $return === 'data') {
            $prepared[] = $row;
            continue;
        }
        if ($row['id'] == $resource->id && empty($showCurrent)) {
            continue;
        }
        $prepared[] = $row;
    }

    $total = count($prepared);
    foreach ($prepared as $index => $row) {
        $row = array_merge(
            $row,
            TemplateFlags::toPlaceholders([
                'isFirst' => $index === 0,
                'isLast' => $total > 0 && $index === $total - 1,
                'isActive' => (int)$row['id'] === (int)$resource->id,
                'isHome' => (int)$row['id'] === (int)$siteStart,
            ])
        );
        if (isset($return) && $return === 'data') {
            $output[] = $row;
            continue;
        }
        if ($row['id'] == $resource->id && !empty($tplCurrent)) {
            $tpl = $tplCurrent;
        } elseif ($row['id'] == $siteStart && !empty($tplHome)) {
            $tpl = $tplHome;
        } else {
            $tpl = $pdoFetch->defineChunk($row);
        }
        $output[] = empty($tpl)
            ? '<pre>' . $pdoFetch->getChunk('', $row) . '</pre>'
            : $pdoFetch->getChunk($tpl, $row, $fastMode);
    }
}
if (isset($return) && $return === 'data') {
    // #48: honor the placeholder parameters in data mode too (like
    // pdoNeighbors), instead of returning the array past them.
    if (!empty($toSeparatePlaceholders)) {
        $modx->setPlaceholders($output, $toSeparatePlaceholders);
    }
    if (!empty($toPlaceholder)) {
        $modx->setPlaceholder($toPlaceholder, $output);
    }
    if (!empty($showLog) && $modx->user->isAuthenticated('mgr')) {
        $modx->setPlaceholder('pdoCrumbsLog', print_r($pdoFetch->getTime(), true));
    }

    return $output;
}

$pdoFetch->addTime('Chunks processed');

if (count($output) == 1 && !empty($hideSingle)) {
    $pdoFetch->addTime('The only result was hidden, because the parameter "hideSingle" activated');
    $output = [];
}

$log = '';
if (!empty($showLog) && $modx->user->isAuthenticated('mgr')) {
    $modx->setPlaceholder('pdoCrumbsLog', print_r($pdoFetch->getTime(), true));
}

if (!empty($toSeparatePlaceholders)) {
    $modx->setPlaceholders($output, $toSeparatePlaceholders);
} else {
    $output = implode($outputSeparator, $output);
    // #60: threshold by the number of crumbs actually output, not by
    // the fetch idx counter (1-based post-increment over fetched rows,
    // including a current row hidden by an empty showCurrent) — the
    // old comparison fired already at &limit - 1 displayed crumbs.
    if (count($prepared) > (int)$limit && !empty($tplMax) && !empty($output)) {
        $output = ($direction == 'ltr')
            ? $pdoFetch->getChunk($tplMax, [], $fastMode) . $output
            : $output . $pdoFetch->getChunk($tplMax, [], $fastMode);
    }
    $output .= $log;

    if (!empty($tplWrapper) && (!empty($wrapIfEmpty) || !empty($output))) {
        // #49: [[+crumbs]] is a deprecated alias of [[+output]] here;
        // both keys are filled for BC, but warn on the alias use. The
        // wrapper is usually a chunk name, so its stored content is
        // checked too (modifiers and the uncacheable form included);
        // Fenom file wrappers remain undetected (accepted residual).
        $crumbsAliasPattern = '/\[\[!?\+crumbs(?=[\]:])/';
        $crumbsAliasUsed = is_string($tplWrapper)
            && preg_match($crumbsAliasPattern, $tplWrapper) === 1;
        if (!$crumbsAliasUsed && is_string($tplWrapper)) {
            $wrapperChunk = $modx->getObject(modChunk::class, ['name' => $tplWrapper]);
            $wrapperContent = $wrapperChunk ? (string)$wrapperChunk->getContent() : '';
            $crumbsAliasUsed = preg_match($crumbsAliasPattern, $wrapperContent) === 1;
        }
        if ($crumbsAliasUsed) {
            $pdoFetch->warnDeprecatedAlias('crumbs', 'output', 'pdoCrumbs tplWrapper');
        }
        $output = $pdoFetch->getChunk($tplWrapper, ['output' => $output, 'crumbs' => $output], $fastMode);
    }

    if (!empty($toPlaceholder)) {
        $modx->setPlaceholder($toPlaceholder, $output);
    } else {
        return $output;
    }
}
