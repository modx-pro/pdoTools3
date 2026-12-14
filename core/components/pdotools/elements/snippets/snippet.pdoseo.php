<?php

use ModxPro\PdoTools\Fetch;
use MODX\Revolution\modResource;

/** @var array $scriptProperties */
/** @var \MODX\Revolution\modX $modx */

// #145: pdoSeo composes page metadata (title, description, image,
// canonical, robots, OpenGraph/Twitter values, JSON-LD) into global
// placeholders and optionally renders a <head> block from &tplHead.
// It only composes values: chains and templates are configured by
// parameters, empty values stay empty. The snippet reads $_GET
// (pagination/search), so call it as [[!pdoSeo]] (uncached) or on an
// uncacheable resource.

// -- parameters (defaults follow the snippet properties) --
if (empty($id)) {
    $id = $modx->resource->id ?? 0;
}
$toBool = static function ($value, $default) {
    if ($value === null || $value === '') {
        return $default;
    }
    $normalized = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

    return $normalized === null ? $default : $normalized;
};
$usePdoTitle = $toBool($usePdoTitle ?? null, true);
$titleField = !empty($titleField) ? $titleField : 'longtitle';
$titleTpl = !empty($titleTpl) ? $titleTpl : '@INLINE [[+pagetitle]]';
$descriptionFields = !empty($descriptionFields) ? $descriptionFields : 'description,introtext';
$descriptionTpl = $descriptionTpl ?? '';
$descriptionMaxLength = isset($descriptionMaxLength) ? max(0, (int)$descriptionMaxLength) : 160;
$stripTags = $toBool($stripTags ?? null, true);
$imageField = $imageField ?? 'og_image';
$imageDefault = $imageDefault ?? '';
$canonicalEnabled = $toBool($canonical ?? null, true);
$pageVarKey = !empty($pageVarKey) ? $pageVarKey : 'page';
$noindexPagination = $toBool($noindexPagination ?? null, true);
$noindexSearch = $toBool($noindexSearch ?? null, true);
$queryKey = !empty($queryKey) ? $queryKey : 'query';
$robotsIndex = $toBool($robotsIndex ?? null, true);
$ogType = !empty($ogType) ? $ogType : 'website';
$twitterCard = $twitterCard ?? 'summary_large_image';
$twitterSite = $twitterSite ?? '';
$jsonLdEnabled = $toBool($jsonLd ?? null, true);
$tplJsonLd = $tplJsonLd ?? '';
$tplHead = $tplHead ?? '';
$toPlaceholder = $toPlaceholder ?? '';
$fastMode = $toBool($fastMode ?? null, false);

$showLog = $toBool($showLog ?? null, false);

$modx->services['pdotools_config'] = $scriptProperties;
/** @var Fetch $pdoFetch */
$pdoFetch = $modx->services->get(Fetch::class);
$pdoFetch->addTime('pdoTools loaded');

/** @var array<string, string> $seo */
$seo = [
    'seoTitle' => '',
    'seoDescription' => '',
    'seoImage' => '',
    'seoCanonical' => '',
    'seoRobots' => '',
    'seoUrl' => '',
    'seoType' => (string)$ogType,
    'seoLocale' => '',
    'seoSiteName' => (string)$modx->getOption('site_name', null, ''),
    'seoTwitterSite' => (string)$twitterSite,
    'seoTwitterCard' => (string)$twitterCard,
    'seoPublishedTime' => '',
    'seoModifiedTime' => '',
    'jsonLd' => '',
];

/** @var modResource|false $resource */
$resource = ($id == ($modx->resource->id ?? 0) && $modx->resource)
    ? $modx->resource
    : $modx->getObject(modResource::class, $id);

if (!$resource) {
    $modx->setPlaceholders($seo);
    return '';
}

$fieldMeta = $modx->getFieldMeta(modResource::class);
$fieldValue = static function ($name) use ($resource, $fieldMeta) {
    $name = trim((string)$name);
    if ($name === '') {
        return '';
    }
    $value = isset($fieldMeta[$name])
        ? $resource->get($name)
        : $resource->getTVValue($name);

    return $value === null ? '' : (string)$value;
};
$cleanText = static function ($text) {
    $text = strip_tags((string)$text);
    $text = preg_replace('/\s+/u', ' ', $text);

    return trim((string)$text);
};
$charset = (string)$modx->getOption('modx_charset', null, 'UTF-8');
$escape = static function ($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
};
// #145: a template starting with a JSON object ('{"...') containing
// Fenom variables makes the Fenom tokenizer choke on the leading
// brace. Swap that first brace for a sentinel while rendering and
// restore it afterwards (the rest renders as usual, both syntaxes).
$renderTemplate = static function ($template, array $placeholders) use ($pdoFetch, $fastMode) {
    $template = (string)$template;
    $sentinel = "\u{E000}pdoseoLBRACE\u{E001}";
    $guarded = preg_match('/^(\s*(?:@[A-Z]+\s*)?)(\{")/', $template, $matches) === 1
        && strpos($template, '{$') !== false;
    if ($guarded) {
        $template = $matches[1] . $sentinel . substr($template, strlen($matches[0]) - 1);
    }
    $rendered = (string)$pdoFetch->getChunk($template, $placeholders, $fastMode);

    return $guarded ? str_replace($sentinel, '{', $rendered) : $rendered;
};

// -- title --
if ($usePdoTitle) {
    $rawTitle = (string)$pdoFetch->runSnippet('!pdoTitle', [
        'id' => $resource->get('id'),
        'titleField' => $titleField,
        'pageVarKey' => $pageVarKey,
        'queryVarKey' => $queryKey,
    ]);
} else {
    $rawTitle = $renderTemplate($titleTpl, array_merge($resource->toArray(), [
        'site_name' => $seo['seoSiteName'],
        'title' => $fieldValue($titleField),
    ]));
    if ($stripTags) {
        $rawTitle = $cleanText($rawTitle);
    }
}

// -- description: first non-empty value of the field/TV chain --
$rawDescription = '';
if ($descriptionTpl !== '') {
    $rawDescription = $renderTemplate($descriptionTpl, array_merge($resource->toArray(), [
        'site_name' => $seo['seoSiteName'],
    ]));
} else {
    foreach (array_map('trim', explode(',', (string)$descriptionFields)) as $fieldName) {
        $rawDescription = $fieldValue($fieldName);
        if ($rawDescription !== '') {
            break;
        }
    }
}
if ($stripTags) {
    $rawDescription = $cleanText($rawDescription);
}
if ($descriptionMaxLength > 0 && mb_strlen($rawDescription, $charset) > $descriptionMaxLength) {
    $cut = mb_substr($rawDescription, 0, $descriptionMaxLength, $charset);
    $lastSpace = mb_strrpos($cut, ' ', 0, $charset);
    if ($lastSpace !== false && $lastSpace > 0) {
        $cut = mb_substr($cut, 0, $lastSpace, $charset);
    }
    $rawDescription = rtrim($cut) . '…';
}

// -- image (absolute URL) --
$rawImage = $fieldValue($imageField);
if (trim($rawImage) === '') {
    $rawImage = (string)$imageDefault;
}
$seoImage = '';
if (trim($rawImage) !== '') {
    $image = trim($rawImage);
    if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $image)) {
        $seoImage = $image;
    } else {
        $siteUrl = (string)$modx->getOption('site_url', null, '');
        $siteParts = parse_url($siteUrl);
        $siteScheme = $siteParts['scheme'] ?? 'http';
        if (strpos($image, '//') === 0) {
            $seoImage = $siteScheme . ':' . $image;
        } elseif (strpos($image, '/') === 0) {
            $siteHost = ($siteParts['host'] ?? '') . (isset($siteParts['port']) ? ':' . $siteParts['port'] : '');
            $seoImage = ($siteScheme . '://' . $siteHost) . $image;
        } else {
            $seoImage = rtrim($siteUrl, '/') . '/' . $image;
        }
    }
}

// -- URLs, robots --
$contextKey = (string)($resource->get('context_key') ?? '');
$seoUrl = (string)$pdoFetch->makeUrl($resource->get('id'), [
    'scheme' => 'full',
    'context_key' => $contextKey,
]);
$page = isset($_GET[$pageVarKey]) ? (int)$_GET[$pageVarKey] : 0;
$seoCanonical = '';
if ($canonicalEnabled) {
    $seoCanonical = $seoUrl;
    if ($page > 1) {
        $seoCanonical .= (strpos($seoUrl, '?') === false ? '?' : '&') . $pageVarKey . '=' . $page;
    }
}
$robots = $robotsIndex ? 'index,follow' : 'noindex,follow';
if ($page > 1 && $noindexPagination) {
    $robots = 'noindex,follow';
}
if (!empty($_GET[$queryKey]) && $noindexSearch) {
    $robots = 'noindex,follow';
}

// -- dates (ISO 8601) and locale --
$isoDate = static function ($value) use ($pdoFetch) {
    $value = trim((string)($value ?? ''));
    if ($value === '' || strpos($value, '0000-00-00') === 0) {
        return '';
    }

    return $pdoFetch->formatDateTime('c', $value);
};
$seoPublishedTime = $isoDate($resource->get('publishedon'));
$seoModifiedTime = $isoDate($resource->get('editedon'));
$culture = trim((string)($resource->get('culture') ?? ''));
if ($culture === '') {
    $context = $contextKey !== '' ? $modx->getContext($contextKey) : null;
    $culture = $context ? trim((string)$context->getOption('cultureKey', '')) : '';
}
if ($culture === '') {
    $culture = trim((string)$modx->getOption('culture', null, ''));
}
$seoLocale = '';
if ($culture !== '') {
    $culture = str_replace('-', '_', strtolower($culture));
    if (strpos($culture, '_') !== false) {
        $cultureParts = explode('_', $culture);
        $langPart = $cultureParts[0];
        // Drop a script subtag (zh_Hans_CN -> zh_CN).
        $regionPart = (count($cultureParts) > 2 && strlen($cultureParts[1]) === 4)
            ? $cultureParts[2]
            : $cultureParts[1];
        $seoLocale = $langPart . '_' . strtoupper($regionPart);
    } else {
        $locales = [
            'en' => 'en_US', 'ru' => 'ru_RU', 'de' => 'de_DE', 'uk' => 'uk_UA',
            'fr' => 'fr_FR', 'it' => 'it_IT', 'es' => 'es_ES', 'pt' => 'pt_BR',
            'zh' => 'zh_CN', 'ja' => 'ja_JP', 'ko' => 'ko_KR', 'tr' => 'tr_TR',
            'pl' => 'pl_PL', 'nl' => 'nl_NL',
        ];
        $seoLocale = $locales[$culture] ?? ($culture . '_' . strtoupper($culture));
    }
}

// -- placeholders (title/description are escaped; JSON-LD uses raw values) --
$seo['seoTitle'] = $escape($rawTitle);
$seo['seoDescription'] = $escape($rawDescription);
$seo['seoImage'] = $seoImage;
$seo['seoCanonical'] = $seoCanonical;
$seo['seoRobots'] = $robots;
$seo['seoUrl'] = $seoUrl;
$seo['seoLocale'] = $seoLocale;
$seo['seoPublishedTime'] = $seoPublishedTime;
$seo['seoModifiedTime'] = $seoModifiedTime;

// -- JSON-LD: WebPage + BreadcrumbList over the parent chain --
if ($jsonLdEnabled) {
    if ($tplJsonLd !== '') {
        // Custom JSON-LD templates get raw (unescaped) title/description.
        $jsonLdProps = $seo;
        $jsonLdProps['seoTitle'] = $rawTitle;
        $jsonLdProps['seoDescription'] = $rawDescription;
        $seo['jsonLd'] = $renderTemplate($tplJsonLd, $jsonLdProps);
    } else {
        $webPage = [
            '@type' => 'WebPage',
            'name' => $rawTitle,
            'description' => $rawDescription,
            'url' => $seoCanonical !== '' ? $seoCanonical : $seoUrl,
        ];
        if ($seoLocale !== '') {
            $webPage['inLanguage'] = $seoLocale;
        }
        if ($seoPublishedTime !== '') {
            $webPage['datePublished'] = $seoPublishedTime;
        }
        if ($seoModifiedTime !== '') {
            $webPage['dateModified'] = $seoModifiedTime;
        }

        $parentIds = array_filter(array_map('intval', (array)$modx->getParentIds(
            $resource->get('id'),
            10,
            $contextKey !== '' ? ['context' => $contextKey] : []
        )));
        $crumbIds = array_reverse($parentIds);
        $crumbIds[] = (int)$resource->get('id');
        $items = [];
        $position = 1;
        foreach ($crumbIds as $crumbId) {
            $crumb = $crumbId === (int)$resource->get('id')
                ? $resource
                : $modx->getObject(modResource::class, $crumbId);
            if (!$crumb) {
                continue;
            }
            $items[] = [
                '@type' => 'ListItem',
                'position' => $position++,
                'name' => (string)$crumb->get('pagetitle'),
                'item' => (string)$pdoFetch->makeUrl($crumbId, [
                    'scheme' => 'full',
                    'context_key' => (string)($crumb->get('context_key') ?? $contextKey),
                ]),
            ];
        }

        $encoded = json_encode([
            '@context' => 'https://schema.org',
            '@graph' => [
                $webPage,
                [
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => $items,
                ],
            ],
        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
        $seo['jsonLd'] = $encoded === false ? '' : $encoded;
    }
}

$modx->setPlaceholders($seo);

if ($modx->user->isAuthenticated('mgr') && !empty($showLog)) {
    $modx->setPlaceholder('pdoSeoLog', print_r($pdoFetch->getTime(), true));
}

if ($tplHead === '') {
    return '';
}

$output = $renderTemplate($tplHead, $seo);
if (!empty($toPlaceholder)) {
    $modx->setPlaceholder($toPlaceholder, $output);

    return '';
}

return $output;
