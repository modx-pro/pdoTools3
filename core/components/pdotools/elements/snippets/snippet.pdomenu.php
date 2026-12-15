<?php

use ModxPro\PdoTools\Fetch;
use ModxPro\PdoTools\Support\MenuBuilder;
use MODX\Revolution\modResource;

/** @var \MODX\Revolution\modX $modx */
/** @var array $scriptProperties */

// Convert parameters from Wayfinder if exists
if (isset($startId)) {
    $scriptProperties['parents'] = $startId;
}
if (!empty($includeDocs)) {
    $tmp = array_map('trim', explode(',', $includeDocs));
    foreach ($tmp as $v) {
        if (!empty($scriptProperties['resources'])) {
            $scriptProperties['resources'] .= ',' . $v;
        } else {
            $scriptProperties['resources'] = $v;
        }
    }
}
if (!empty($excludeDocs)) {
    $tmp = array_map('trim', explode(',', $excludeDocs));
    foreach ($tmp as $v) {
        if (!empty($scriptProperties['resources'])) {
            $scriptProperties['resources'] .= ',-' . $v;
        } else {
            $scriptProperties['resources'] = '-' . $v;
        }
    }
}

if (!empty($previewUnpublished) && $modx->hasPermission('view_unpublished')) {
    $scriptProperties['showUnpublished'] = 1;
}

$scriptProperties['depth'] = empty($level) ? 100 : abs($level) - 1;
if (!empty($contexts)) {
    $scriptProperties['context'] = $contexts;
}
if (empty($scriptProperties['context'])) {
    $scriptProperties['context'] = $modx->resource->context_key;
}

// Save original parents specified by user
$specified_parents = array_map('trim', explode(',', $scriptProperties['parents']));

if ($scriptProperties['parents'] === '') {
    $scriptProperties['parents'] = $modx->resource->id;
} elseif ($scriptProperties['parents'] === 0 || $scriptProperties['parents'] === '0') {
    if ($scriptProperties['depth'] !== '' && $scriptProperties['depth'] !== 100) {
        $contexts = array_map('trim', explode(',', $scriptProperties['context']));
        $parents = [];
        if (!empty($scriptProperties['showDeleted'])) {
            /** @var Fetch $pdoFetch */
            $pdoFetch = $modx->services->get('pdofetch');
            foreach ($contexts as $ctx) {
                $parents = array_merge($parents, $pdoFetch->getChildIds(modResource::class, 0, $scriptProperties['depth'], ['context' => $ctx]));
            }
        } else {
            foreach ($contexts as $ctx) {
                $parents = array_merge($parents, $modx->getChildIds(0, $scriptProperties['depth'], ['context' => $ctx]));
            }
        }
        $scriptProperties['parents'] = !empty($parents) ? implode(',', $parents) : '+0';
        $scriptProperties['depth'] = 0;
    }
    $scriptProperties['includeParents'] = 1;
    $scriptProperties['displayStart'] = 0;
} else {
    $parents = array_map('trim', explode(',', $scriptProperties['parents']));
    $parents_in = $parents_out = [];
    foreach ($parents as $v) {
        if (!is_numeric($v)) {
            continue;
        }
        if ($v[0] == '-') {
            $parents_out[] = abs($v);
        } else {
            $parents_in[] = abs($v);
        }
    }

    if (empty($parents_in)) {
        $scriptProperties['includeParents'] = 1;
        $scriptProperties['displayStart'] = 0;
    }
}

if (!empty($displayStart)) {
    $scriptProperties['includeParents'] = 1;
}
if (!empty($ph)) {
    $toPlaceholder = $ph;
}
if (!empty($sortOrder)) {
    $scriptProperties['sortdir'] = $sortOrder;
}
if (!empty($sortBy)) {
    $scriptProperties['sortby'] = $sortBy;
}
if (!empty($permissions)) {
    $scriptProperties['checkPermissions'] = $permissions;
}
if (!empty($cacheResults)) {
    $scriptProperties['cache'] = $cacheResults;
}
if (!empty($ignoreHidden)) {
    $scriptProperties['showHidden'] = $ignoreHidden;
}

$wfTemplates = [
    'outerTpl' => 'tplOuter',
    'rowTpl' => 'tpl',
    'parentRowTpl' => 'tplParentRow',
    'parentRowHereTpl' => 'tplParentRowHere',
    'hereTpl' => 'tplHere',
    'innerTpl' => 'tplInner',
    'innerRowTpl' => 'tplInnerRow',
    'innerHereTpl' => 'tplInnerHere',
    'activeParentRowTpl' => 'tplParentRowActive',
    'categoryFoldersTpl' => 'tplCategoryFolder',
    'startItemTpl' => 'tplStart',
];
foreach ($wfTemplates as $k => $v) {
    if (isset(${$k})) {
        $scriptProperties[$v] = ${$k};
    }
}
//---

/** @var MenuBuilder $menuBuilder */
$modx->services['pdotools_config'] = $scriptProperties;
$menuBuilder = $modx->services->get(MenuBuilder::class);
$menuBuilder->pdoTools->addTime('MenuBuilder loaded');

// #49: tplCategoryFolders (with an s) is a deprecated typo alias of the
// canonical tplCategoryFolder; MenuItemState keeps honoring it.
if (!empty($scriptProperties['tplCategoryFolders'])) {
    $menuBuilder->pdoTools->warnDeprecatedAlias('tplCategoryFolders', 'tplCategoryFolder', 'pdoMenu');
}

$cache = !empty($cache) || (!$modx->user->id && !empty($cacheAnonymous));
// #49: migrate a user cache_key into the canonical cacheKey (it wins
// when both are given, as getCacheKey() preferred it); only generate
// the hash when neither spelling was given, so user keys are honored.
$menuBuilder->pdoTools->normalizeCacheKeyAlias($scriptProperties, 'pdoMenu');
if (empty($scriptProperties['cacheKey'])) {
    $scriptProperties['cacheKey'] = 'pdomenu/' . sha1(serialize($scriptProperties));
}

$output = '';
$tree = [];
$returnMode = isset($return) && is_string($return) ? strtolower($return) : '';
if ($returnMode === 'tpl') {
    $menuBuilder->pdoTools->warnDeprecatedAlias('tpl', 'chunks', 'pdoMenu');
}
if ($returnMode === 'sql') {
    // #126: answer with the Fetch query behind the menu. This runs
    // before any tree building, on the unmutated builder config:
    // a single run() that returns the SQL without executing it and
    // without touching the tree cache. (A second run() after the
    // data run would see config already rewritten by addTVFilters()
    // and could return a different query than the executed one.)
    $menuBuilder->pdoTools->config(['return' => 'sql']);
    $output = $menuBuilder->pdoTools->run();
} else {
    if ($cache) {
        $tree = $menuBuilder->pdoTools->getCache($scriptProperties);
    }
    if (empty($tree)) {
        $data = $menuBuilder->pdoTools->run();
        $data = $menuBuilder->pdoTools->buildTree($data, 'id', 'parent', $specified_parents);
        $tree = [];
        foreach ($data as $k => $v) {
            if (empty($v['id'])) {
                if (!in_array($k, $specified_parents) && !$menuBuilder->checkResource($k)) {
                    continue;
                } else {
                    $tree = array_merge($tree, $v['children']);
                }
            } else {
                $tree[$k] = $v;
            }
        }
        if ($cache) {
            $menuBuilder->pdoTools->setCache($tree, $scriptProperties);
        }
    }
    if (in_array($returnMode, ['data', 'json', 'serialize'], true)) {
        // #80: these modes return the raw tree: hide content unless included.
        // #204: an explicit content in &select counts as included here too.
        $includeContent = $menuBuilder->pdoTools->config('includeContent');
        if (!$menuBuilder->pdoTools->selectIncludesContent()
            && isset($includeContent) && empty($includeContent)
        ) {
            $stripContent = static function (array $row) use (&$stripContent): array {
                unset($row['content']);
                if (isset($row['children']) && is_array($row['children'])) {
                    $row['children'] = array_map($stripContent, $row['children']);
                }

                return $row;
            };
            $tree = array_map($stripContent, $tree);
        }
    }
    if ($returnMode === 'data') {
        return $tree;
    }
    // #126: the remaining common &return modes apply to the built
    // menu tree and, like chunks output, honor toPlaceholder below.
    if ($returnMode === 'json') {
        $encoded = json_encode($tree, JSON_INVALID_UTF8_SUBSTITUTE);
        $output = $encoded === false ? '' : $encoded;
    } elseif ($returnMode === 'serialize') {
        $output = serialize($tree);
    } elseif ($returnMode === 'ids') {
        $ids = [];
        $walk = static function (array $nodes) use (&$walk, &$ids): void {
            foreach ($nodes as $node) {
                if (!empty($node['id'])) {
                    $ids[] = $node['id'];
                }
                if (!empty($node['children']) && is_array($node['children'])) {
                    $walk($node['children']);
                }
            }
        };
        $walk($tree);
        $output = implode(',', $ids);
    } elseif (!empty($tree)) {
        $output = $menuBuilder->templateTree($tree);
    }
}

if ($modx->user->isAuthenticated('mgr') && !empty($showLog)) {
    $modx->setPlaceholder('pdoMenuLog', print_r($menuBuilder->pdoTools->getTime(), true));
}

if (!empty($toPlaceholder)) {
    $modx->setPlaceholder($toPlaceholder, $output);
} else {
    return $output;
}
