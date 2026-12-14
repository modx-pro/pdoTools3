<?php

use ModxPro\PdoTools\CoreTools;
use MODX\Revolution\modResource;

/** @var array $scriptProperties */
/** @var \MODX\Revolution\modX $modx */

if (empty($outputSeparator)) {
    $outputSeparator = ' / ';
}
if (empty($titleField)) {
    $titleField = 'longtitle';
}
if (!isset($pageVarKey)) {
    $pageVarKey = 'page';
}
if (!isset($queryVarKey)) {
    $queryVarKey = 'query';
}
if (empty($tplPages)) {
    // #51: no [[+pageCount]] here — this snippet has no listing
    // total/limit context to compute it from (pdoPage does, from its
    // inner element's total placeholder), so the default segment is
    // just the page number. Custom templates may still reference
    // [[+pageCount]]; an existing placeholder is passed through below.
    $tplPages = '@INLINE [[%pdopage_page]] [[+page]]';
}
if (empty($tplSearch)) {
    // #76: default to the canonical 'query' placeholder this snippet
    // passes below; the previous 'mse2_query' name only resolved via
    // a global placeholder of that name (mSearch2 by default), never
    // from the value this snippet itself passes.
    $tplSearch = '@INLINE «[[+query]]»';
}
if (empty($minQuery)) {
    $minQuery = 3;
}
if (empty($id)) {
    $id = $modx->resource->id;
}
if (empty($cacheKey)) {
    $cacheKey = 'title_crumbs';
}
if (!isset($cacheTime)) {
    $cacheTime = 0;
}
/** @var CoreTools $pdoTools */
$modx->services['pdotools_config'] = $scriptProperties;
$pdoTools = $modx->services->get(CoreTools::class);
$modx->lexicon->load('pdotools:pdopage');

/** @var modResource $resource */
$resource = ($id == $modx->resource->id)
    ? $modx->resource
    : $modx->getObject(modResource::class, $id);
if (!$resource) {
    return '';
}

$title = [];
$pagetitle = trim($resource->get($titleField));
if (empty($pagetitle)) {
    $pagetitle = $resource->get('pagetitle');
}

// Add search request if exists
// #77: the &minQuery threshold counts characters, not bytes: for
// multibyte queries (e.g. Cyrillic, several bytes per character in
// UTF-8) strlen() let the segment in below the documented minimum.
$query = $_GET[$queryVarKey] ?? '';
$queryLength = 0;
if (is_string($query) && $query !== '') {
    $charset = $modx->getOption('modx_charset', null, 'UTF-8') ?: 'UTF-8';
    $queryLength = function_exists('mb_strlen')
        ? mb_strlen($query, $charset)
        : strlen($query);
}
if (is_string($query) && !empty($query) && $queryLength >= $minQuery && !empty($tplSearch)) {
    $queryValue = $modx->stripTags($query);
    // #76: pass the query under its configured key plus the canonical
    // 'query' and the legacy 'mse2_query' names (duplicates collapse
    // in the array), so custom templates written against any of the
    // three spellings render without relying on a global placeholder
    // set by another package.
    $pagetitle .= ' ' . $pdoTools->getChunk($tplSearch, [
            $queryVarKey => $queryValue,
            'query' => $queryValue,
            'mse2_query' => $queryValue,
        ]);
}
$title[] = $pagetitle;

// Add pagination if exists
if (!empty($_GET[$pageVarKey]) && !empty($tplPages)) {
    // #76: pass the page number under the configured key as well as
    // the historical hardcoded 'page' (duplicates collapse), so both
    // the default template and custom [[+page]] templates keep
    // working at any &pageVarKey, and templates using the configured
    // key name work too.
    $pageNumber = (int)$_GET[$pageVarKey];
    $pagesProps = [
        'page' => $pageNumber,
    ];
    // 'pageCount' is excluded: it is owned by the pass-through below
    // (#51) and must stay absent when no global placeholder exists.
    if ($pageVarKey !== 'page' && $pageVarKey !== 'pageCount') {
        $pagesProps[$pageVarKey] = $pageNumber;
    }
    // #51: pass an already-set pageCount placeholder through for custom
    // templates (e.g. pdoPage with its default pageCountVar and empty
    // plPrefix already ran earlier in this request). Absent stays
    // absent — the tag is left untouched, preserving the previous
    // parser behavior exactly.
    $existingPageCount = $modx->getPlaceholder('pageCount');
    if ($existingPageCount !== null) {
        $pagesProps['pageCount'] = $existingPageCount;
    }
    $title[] = $pdoTools->getChunk($tplPages, $pagesProps);
}

// Add parents
$cacheKey = $resource->getCacheKey() . '/' . $cacheKey;
$cacheOptions = ['cache_key' => $modx->getOption('cache_resource_key', null, 'resource')];
$crumbs = '';
if (empty($cache) || !$crumbs = $modx->cacheManager->get($cacheKey, $cacheOptions)) {
    $crumbs = $pdoTools->runSnippet('!pdoCrumbs', array_merge(
        [
            'to' => $resource->id,
            'outputSeparator' => $outputSeparator,
            'showHome' => 0,
            'showAtHome' => 0,
            'showCurrent' => 0,
            'direction' => 'rtl',
            'tpl' => '@INLINE [[+menutitle]]',
            'tplCurrent' => '@INLINE [[+menutitle]]',
            'tplWrapper' => '@INLINE [[+output]]',
            'tplMax' => '',
            'tplHome' => '',
        ], $scriptProperties
    ));
}
if (!empty($crumbs)) {
    if (!empty($cache)) {
        $modx->cacheManager->set($cacheKey, $crumbs, $cacheTime, $cacheOptions);
    }
    $title[] = $crumbs;
}

if (!empty($registerJs)) {
    $jsTpl = $pdoTools->getChunk($tplPages);
    // #76: the JS updater only knows {page}/{pageCount}; map the
    // configured key onto {page} so a custom tplPages using
    // [[+<pageVarKey>]] also works in ajax title updates.
    if ($pageVarKey !== 'page' && $pageVarKey !== 'pageCount') {
        $jsTpl = str_replace('[[+' . $pageVarKey . ']]', '{page}', $jsTpl);
    }
    $config = [
        'separator' => $outputSeparator,
        'tpl' => str_replace(['[[+', ']]'], ['{', '}'], $jsTpl),
    ];
    /** @noinspection Annotator */
    $modx->regClientStartupScript('<script>pdoTitle = ' . json_encode($config) . ';</script>',
        true);
}

return implode($outputSeparator, $title);
