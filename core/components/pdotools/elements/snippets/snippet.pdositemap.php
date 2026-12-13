<?php

use ModxPro\PdoTools\Fetch;
use MODX\Revolution\modResource;
use MODX\Revolution\modWebLink;

/** @var array $scriptProperties */
/** @var \MODX\Revolution\modX $modx */

$modx->services['pdotools_config'] = [];
$pdoFetch = $modx->services->get(Fetch::class);
$pdoFetch->addTime('pdoTools loaded');

// Default variables
if (empty($tpl)) {
    $tpl = "@INLINE \n<url>\n\t<loc>[[+url]]</loc>\n\t<lastmod>[[+date]]</lastmod>\n\t<changefreq>[[+update]]</changefreq>\n\t<priority>[[+priority]]</priority>\n</url>";
}
if (empty($tplWrapper)) {
    $tplWrapper = "@INLINE <?xml version=\"1.0\" encoding=\"[[++modx_charset]]\"?>\n<urlset xmlns=\"[[+schema]]\">\n[[+output]]\n</urlset>";
}
if (empty($sitemapSchema)) {
    $sitemapSchema = 'http://www.sitemaps.org/schemas/sitemap/0.9';
}
if (empty($outputSeparator)) {
    $outputSeparator = "\n";
}
// #48: normalize the user-facing mode once, up front. It drives both
// the final output below and the cache key, so the chunked and data
// representations cached under one key never mix (an explicitly given
// cacheKey gets the mode appended for the same reason).
if (isset($return) && is_string($return) && strtolower($return) === 'tpl') {
    $pdoFetch->warnDeprecatedAlias('tpl', 'chunks', 'pdoSitemap');
}
$return = isset($return) && is_string($return) && strtolower($return) === 'data' ? 'data' : 'chunks';
// #49: a user cache_key migrates into cacheKey via the shared helper
// (cache_key wins when both are given, as getCacheKey() preferred it),
// so the mode suffix below separates representations under one name.
$pdoFetch->normalizeCacheKeyAlias($scriptProperties, 'pdoSitemap');
if (empty($scriptProperties['cacheKey'])) {
    $cacheHashSource = $scriptProperties;
    $cacheHashSource['return'] = $return;
    $scriptProperties['cacheKey'] = 'sitemap/' . substr(md5(json_encode($cacheHashSource)), 0, 6);
} else {
    $scriptProperties['cacheKey'] .= '/' . $return;
}

// Convert parameters from GoogleSiteMap if exists
if (!empty($itemTpl)) {
    $tpl = $itemTpl;
}
if (!empty($containerTpl)) {
    $tplWrapper = $containerTpl;
}
if (!empty($allowedtemplates)) {
    $scriptProperties['templates'] = $allowedtemplates;
}
if (!empty($maxDepth)) {
    $scriptProperties['depth'] = $maxDepth;
}
if (isset($hideDeleted)) {
    $scriptProperties['showDeleted'] = !$hideDeleted;
}
if (isset($published)) {
    $scriptProperties['showUnpublished'] = !$published;
}
if (isset($searchable) && $searchable !== '') {
    // &searchable wins over a directly passed &hideUnsearchable and
    // over the injected property default (hideUnsearchable=true), so
    // write both spellings: hideUnsearchable carries the flag for
    // Fetch, showUnsearchable is its inverse for the show* family
    // (#46). A tag-passed string 'false' is truthy in PHP, so exempt
    // it explicitly, as with forceXML below.
    $searchableEnabled = !empty($searchable) && !(is_string($searchable) && strtolower($searchable) === 'false');
    $scriptProperties['hideUnsearchable'] = $searchableEnabled;
    $scriptProperties['showUnsearchable'] = !$searchableEnabled;
}
if (!empty($googleSchema)) {
    $sitemapSchema = $googleSchema;
}
if (!empty($excludeResources)) {
    $tmp = array_map('trim', explode(',', $excludeResources));
    foreach ($tmp as $v) {
        if (!empty($scriptProperties['resources'])) {
            $scriptProperties['resources'] .= ',-' . $v;
        } else {
            $scriptProperties['resources'] = '-' . $v;
        }
    }
}
if (!empty($excludeChildrenOf)) {
    $tmp = array_map('trim', explode(',', $excludeChildrenOf));
    foreach ($tmp as $v) {
        if (!empty($scriptProperties['parents'])) {
            $scriptProperties['parents'] .= ',-' . $v;
        } else {
            $scriptProperties['parents'] = '-' . $v;
        }
    }
}
if (!empty($startId)) {
    if (!empty($scriptProperties['parents'])) {
        $scriptProperties['parents'] .= ',' . $startId;
    } else {
        $scriptProperties['parents'] = $startId;
    }
}
if (!empty($sortBy)) {
    $scriptProperties['sortby'] = $sortBy;
}
if (!empty($sortDir)) {
    $scriptProperties['sortdir'] = $sortDir;
}
if (!empty($priorityTV)) {
    if (!empty($scriptProperties['includeTVs'])) {
        $scriptProperties['includeTVs'] .= ',' . $priorityTV;
    } else {
        $scriptProperties['includeTVs'] = $priorityTV;
    }
}
if (!empty($itemSeparator)) {
    $outputSeparator = $itemSeparator;
}
//---


$class = modResource::class;
$alias = $modx->getAlias($class);
$where = [];
if (empty($showHidden)) {
    $where[] = [
        $alias . '.hidemenu' => 0,
        'OR:' . $alias . '.class_key:IN' => ['Ticket', 'Article'],
    ];
}
if (empty($context)) {
    $scriptProperties['context'] = $modx->context->key;
}

$select = [$alias => 'id,editedon,createdon,context_key,class_key,uri'];
if (!empty($useWeblinkUrl)) {
    $select[$alias] .= ',content';
}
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
    'sortby' => "{$alias}.parent ASC, {$alias}.menuindex",
    'sortdir' => 'ASC',
    'return' => 'data',
    'scheme' => 'full',
    'limit' => 0,
];
// Merge all properties and run! The internal query must always
// return rows: a user &return (declared in properties since #48)
// governs only the final output below, so force data here instead of
// letting it leak into Fetch (the cache key above already carries
// the effective mode, so cached modes stay separated).
$scriptProperties['return'] = 'data';
$pdoFetch->addTime('Query parameters ready');
$pdoFetch->setConfig(array_merge($default, $scriptProperties), false);

if (!empty($cache)) {
    $data = $pdoFetch->getCache($scriptProperties);
}
if (empty($data)) {
    $now = time();
    $data = $urls = [];
    $rows = $pdoFetch->run();
    foreach ($rows as $row) {
        if (!empty($useWeblinkUrl) && $row['class_key'] == modWebLink::class) {
            $row['url'] = is_numeric(trim($row['content'], '[]~ '))
                ? $pdoFetch->makeUrl((int)trim($row['content'], '[]~ '), $row)
                : $row['content'];
        } else {
            $row['url'] = $pdoFetch->makeUrl($row['id'], $row);
        }
        unset($row['content']);
        $time = !empty($row['editedon'])
            ? $row['editedon']
            : $row['createdon'];
        $row['date'] = date('c', $time);

        $datediff = floor(($now - $time) / 86400);
        if ($datediff <= 1) {
            $row['priority'] = '1.0';
            $row['update'] = 'daily';
        } elseif (($datediff > 1) && ($datediff <= 7)) {
            $row['priority'] = '0.75';
            $row['update'] = 'weekly';
        } elseif (($datediff > 7) && ($datediff <= 30)) {
            $row['priority'] = '0.50';
            $row['update'] = 'weekly';
        } else {
            $row['priority'] = '0.25';
            $row['update'] = 'monthly';
        }
        if (!empty($priorityTV) && !empty($row[$priorityTV])) {
            $row['priority'] = $row[$priorityTV];
        }

        // Fix possible duplicates made by modWebLink
        if (!empty($urls[$row['url']])) {
            if ($urls[$row['url']] > $row['date']) {
                continue;
            }
        }
        $urls[$row['url']] = $row['date'];

        // Add item to output
        if ($return === 'data') {
            $data[$row['url']] = $row;
        } else {
            $data[$row['url']] = $pdoFetch->parseChunk($tpl, $row);
            if (strpos($data[$row['url']], '[[') !== false) {
                $modx->parser->processElementTags('', $data[$row['url']], true, true, '[[', ']]', array(), 10);
            }
        }
    }
    $pdoFetch->addTime('Rows processed');
    if (!empty($cache)) {
        $pdoFetch->setCache($data, $scriptProperties);
    }
}

if ($return === 'data') {
    $output = $data;
} else {
    $output = implode($outputSeparator, $data);
    $output = $pdoFetch->getChunk($tplWrapper, [
        'schema' => $sitemapSchema,
        'output' => $output,
        'items' => $output,
    ]);
    $pdoFetch->addTime('Rows wrapped');
}

if ($modx->user->isAuthenticated('mgr') && !empty($showLog)) {
    $modx->setPlaceholder('pdoSitemapLog', print_r($pdoFetch->getTime(), true));
}
// forceXML sends the XML body and terminates the request; it must not
// apply to return=data, whose output is an array meant for the caller (#66).
// A tag-passed string 'false' is truthy in PHP, so exempt it explicitly.
$forceXMLEnabled = !empty($forceXML) && !(is_string($forceXML) && strtolower($forceXML) === 'false');
if ($forceXMLEnabled && $return !== 'data') {
    header("Content-Type:text/xml");
    @session_write_close();
    exit($output);
}

return $output;
