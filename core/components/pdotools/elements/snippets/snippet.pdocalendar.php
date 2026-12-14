<?php

use ModxPro\PdoTools\Fetch;
use ModxPro\PdoTools\Support\Paginator;
use MODX\Revolution\modResource;
use MODX\Revolution\modSnippet;
use MODX\Revolution\modTemplateVar;

/** @var array $scriptProperties */
/** @var \MODX\Revolution\modX $modx */

// #147: pdoCalendar selects resources through the usual Fetch chain
// and groups them by their event date (a TV, or a resource field
// when &dateTv is empty) into days for three modes: a month with
// navigation, upcoming events, or an explicit range. The snippet
// reads $_GET only in month mode without explicit &year/&month, so
// call it uncached ([[!pdoCalendar]]) or on an uncacheable resource.

$toBool = static function ($value, $default) {
    if ($value === null || $value === '') {
        return $default;
    }
    $normalized = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

    return $normalized === null ? $default : $normalized;
};

$dateTv = trim((string)($dateTv ?? 'event_date'));
$dateField = !empty($dateField) ? trim((string)$dateField) : 'publishedon';
$endDateTv = trim((string)($endDateTv ?? ''));
$mode = isset($mode) ? strtolower(trim((string)$mode)) : 'month';
if (!in_array($mode, ['month', 'upcoming', 'range'], true)) {
    $mode = 'month';
}
$yearKey = !empty($yearKey) ? trim((string)$yearKey) : 'year';
$monthKey = !empty($monthKey) ? trim((string)$monthKey) : 'month';
$daysAhead = isset($daysAhead) && is_numeric($daysAhead) ? max(0, (int)$daysAhead) : 30;
$includePast = $toBool($includePast ?? null, false);
$showEmptyDays = $toBool($showEmptyDays ?? null, false);
$fastMode = $toBool($fastMode ?? null, false);
$showLog = $toBool($showLog ?? null, false);
$wrapIfEmpty = $toBool($wrapIfEmpty ?? null, false);
$tplEvent = !empty($tplEvent) ? $tplEvent : '@INLINE [[+pagetitle]]';
if (!isset($outputSeparator)) {
    $outputSeparator = "\n";
}
if (!isset($return)) {
    $return = 'chunks';
}
$return = strtolower(is_scalar($return) ? (string)$return : 'chunks');
if ($return === 'tpl') {
    $return = 'chunks';
}


// Adding extra parameters into special place so we can put them in a results
/** @var modSnippet $snippet */
$additionalPlaceholders = $properties = [];
if (isset($this) && $this instanceof modSnippet && $this->get('properties')) {
    $properties = $this->get('properties');
} elseif ($snippet = $modx->getObject(modSnippet::class, ['name' => 'pdoCalendar'])) {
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
if (isset($parents) && $parents === '') {
    $scriptProperties['parents'] = $modx->resource->id ?? 0;
}

// -- period determination --
$parseDate = static function ($raw) {
    $raw = trim((string)($raw ?? ''));
    if ($raw === '') {
        return null;
    }
    // Timestamps arrive as digit strings (strtotime cannot parse
    // them); shorter numeric strings are real dates ('2026').
    $timestamp = (is_numeric($raw) && strlen(ltrim($raw, '-')) >= 9)
        ? (int)$raw
        : strtotime($raw);
    if ($timestamp === false) {
        return null;
    }
    $year = (int)date('Y', $timestamp);
    if ($year < 1970 || $year > 2100) {
        return null;
    }

    return $timestamp;
};
$explicitDay = static function ($raw) use ($parseDate) {
    $ts = $parseDate($raw);

    return $ts === null ? null : strtotime(date('Y-m-d', $ts));
};
$todayStart = strtotime(date('Y-m-d'));
$periodFrom = $todayStart;
$periodTo = $todayStart;
$calYear = (int)date('Y');
$calMonth = (int)date('n');

if ($mode === 'month') {
    // 0 means "not set" here (the DB property default), like an
    // absent value: the URL period then applies.
    $year = (isset($year) && is_numeric($year) && (int)$year !== 0) ? (int)$year : null;
    $month = (isset($month) && is_numeric($month) && (int)$month !== 0) ? (int)$month : null;
    if ($year === null && isset($_GET[$yearKey]) && is_numeric($_GET[$yearKey])) {
        $year = (int)$_GET[$yearKey];
    }
    if ($month === null && isset($_GET[$monthKey]) && is_numeric($_GET[$monthKey])) {
        $month = (int)$_GET[$monthKey];
    }
    if ($year === null || $year < 1970 || $year > 2100) {
        $year = $calYear;
    }
    if ($month === null || $month < 1 || $month > 12) {
        $month = $calMonth;
    }
    $calYear = $year;
    $calMonth = $month;
    $periodFrom = strtotime(sprintf('%04d-%02d-01', $year, $month));
    $periodTo = strtotime('-1 day', strtotime('+1 month', $periodFrom));
} elseif ($mode === 'upcoming') {
    $explicitFrom = $explicitDay($dateFrom ?? '');
    $explicitTo = $explicitDay($dateTo ?? '');
    $periodFrom = $explicitFrom !== null
        ? $explicitFrom
        : ($includePast ? null : $todayStart);
    $periodTo = $explicitTo !== null
        ? $explicitTo
        : strtotime('+' . $daysAhead . ' days', $todayStart);
    if ($periodFrom !== null) {
        $calYear = (int)date('Y', $periodFrom);
        $calMonth = (int)date('n', $periodFrom);
    }
} else {
    $explicitFrom = $explicitDay($dateFrom ?? '');
    $explicitTo = $explicitDay($dateTo ?? '');
    $periodFrom = $explicitFrom !== null ? $explicitFrom : $todayStart;
    $periodTo = $explicitTo !== null ? $explicitTo : $periodFrom;
    $calYear = (int)date('Y', $periodFrom);
    $calMonth = (int)date('n', $periodFrom);
}

// -- fetch rows (forced data mode; user return applies below) --
$modx->services['pdotools_config'] = $scriptProperties;
/** @var Fetch $pdoFetch */
$pdoFetch = $modx->services->get(Fetch::class);
$pdoFetch->addTime('pdoTools loaded');
if (($scriptProperties['return'] ?? '') === 'tpl') {
    $pdoFetch->warnDeprecatedAlias('tpl', 'chunks', 'pdoCalendar');
}

// Date source: the TV when &dateTv names an existing TV, otherwise
// the resource field (per-row fallback does NOT apply: a row with an
// empty/unreadable TV date is skipped and counted, per criterion 2).
$useDateField = $dateTv === '';
if (!$useDateField && !$modx->getObject(modTemplateVar::class, ['name' => $dateTv])) {
    $useDateField = true;
    $pdoFetch->addTime('pdoCalendar: unknown date TV "' . $dateTv . '", using field "' . $dateField . '"');
}
$useEndDateTv = false;
if ($endDateTv !== '') {
    $useEndDateTv = (bool)$modx->getObject(modTemplateVar::class, ['name' => $endDateTv]);
    if (!$useEndDateTv) {
        $pdoFetch->addTime('pdoCalendar: unknown end-date TV "' . $endDateTv . '" skipped');
    }
}

$includeTVs = array_filter(array_map('trim', explode(',', (string)($scriptProperties['includeTVs'] ?? ''))));
if (!$useDateField) {
    $includeTVs[] = $dateTv;
}
if ($useEndDateTv) {
    $includeTVs[] = $endDateTv;
}
$scriptProperties['includeTVs'] = implode(',', array_unique($includeTVs));
$scriptProperties['return'] = 'data';

$pdoFetch->setConfig($scriptProperties, false);
$rows = (array)$pdoFetch->run();

// -- normalize dates, clone multi-day events, group by day --
$tvPrefix = (string)($scriptProperties['tvPrefix'] ?? '');
$days = [];
$unreadable = 0;
foreach ($rows as $row) {
    if (!is_array($row)) {
        continue;
    }
    $rawDate = $useDateField
        ? ($row[$dateField] ?? '')
        : ($row[$tvPrefix . $dateTv] ?? '');
    // Fetch data rows are plain arrays; TV values ride along under
    // the configured prefix (forced includeTVs above guarantees the
    // keys when the TV exists).
    if (!$useDateField && !array_key_exists($tvPrefix . $dateTv, $row)) {
        $rowObject = $modx->getObject(modResource::class, ['id' => $row['id'] ?? 0]);
        $rawDate = $rowObject ? $rowObject->getTVValue($dateTv) : '';
    }
    $startTs = $parseDate($rawDate);
    if ($startTs === null) {
        $unreadable++;
        continue;
    }
    $startDay = strtotime(date('Y-m-d', $startTs));
    $endDay = $startDay;
    if ($useEndDateTv) {
        $rawEnd = $row[$tvPrefix . $endDateTv] ?? '';
        $endTs = $parseDate($rawEnd);
        if ($endTs !== null) {
            $endDay = strtotime(date('Y-m-d', $endTs));
            if ($endDay < $startDay) {
                $endDay = $startDay;
            }
        }
    }
    if ($periodFrom !== null && $endDay < $periodFrom) {
        continue;
    }
    if ($startDay > $periodTo) {
        continue;
    }

    // Calendar steps (DST-safe), not fixed 86400-second strides.
    for ($dayTs = $startDay; $dayTs <= $endDay; $dayTs = strtotime('+1 day', $dayTs)) {
        if ($periodFrom !== null && $dayTs < $periodFrom) {
            continue;
        }
        if ($dayTs > $periodTo) {
            break;
        }
        $dayRow = $row;
        $dayRow['eventDate'] = date('Y-m-d', $dayTs);
        $dayRow['eventTime'] = date('H:i', $startTs);
        $dayRow['day'] = (int)date('d', $dayTs);
        $dayRow['month'] = (int)date('n', $dayTs);
        $dayRow['year'] = (int)date('Y', $dayTs);
        $weekday = (int)date('N', $dayTs);
        $dayRow['weekday'] = $weekday;
        $dayRow['isWeekend'] = $weekday >= 6 ? 1 : 0;
        if (empty($dayRow['link'])) {
            $dayRow['link'] = $pdoFetch->makeUrl($dayRow['id'], $dayRow);
        }
        // Sort key is the day-local start (continuation days keep
        // the start time-of-day, so within-day order follows eventTime).
        $days[date('Y-m-d', $dayTs)][] = ['__ts' => $startTs + ($dayTs - $startDay), 'row' => $dayRow];
    }
}
$pdoFetch->addTime('pdoCalendar: ' . $unreadable . ' resources with unreadable dates skipped');
ksort($days);
foreach ($days as $dayKey => $entries) {
    usort($entries, static fn(array $a, array $b): int => $a['__ts'] <=> $b['__ts']);
    $days[$dayKey] = array_map(static function (array $entry, int $index): array {
        $entry['row']['idx'] = $index + 1;

        return $entry['row'];
    }, $entries, array_keys($entries));
}

// Locale for calTitle: resource context cultureKey -> system culture.
$locale = '';
if ($modx->resource) {
    $contextKey = (string)($modx->resource->get('context_key') ?? '');
    $context = $contextKey !== '' ? $modx->getContext($contextKey) : null;
    $locale = $context ? trim((string)$context->getOption('cultureKey', '')) : '';
}
if ($locale === '') {
    $locale = trim((string)$modx->getOption('culture', null, 'en'));
}
$locale = str_replace('-', '_', strtolower($locale));
if (strpos($locale, '_') !== false) {
    $cultureParts = explode('_', $locale);
    $regionPart = (count($cultureParts) > 2 && strlen($cultureParts[1]) === 4)
        ? $cultureParts[2]
        : $cultureParts[1];
    $locale = $cultureParts[0] . '_' . strtoupper($regionPart);
} elseif ($locale !== '') {
    $knownLocales = [
        'en' => 'en_US', 'ru' => 'ru_RU', 'de' => 'de_DE', 'uk' => 'uk_UA',
        'fr' => 'fr_FR', 'it' => 'it_IT', 'es' => 'es_ES', 'pt' => 'pt_BR',
        'zh' => 'zh_CN', 'ja' => 'ja_JP', 'ko' => 'ko_KR', 'tr' => 'tr_TR',
        'pl' => 'pl_PL', 'nl' => 'nl_NL',
    ];
    $locale = $knownLocales[$locale] ?? ($locale . '_' . strtoupper($locale));
}

$monthStartTs = strtotime(sprintf('%04d-%02d-01', $calYear, $calMonth));
if (extension_loaded('intl')) {
    $calTitle = trim((string)$pdoFetch->formatDateTime('%B %Y', $monthStartTs, $locale));
} else {
    $modx->lexicon->load('pdotools:pdocalendar');
    $monthName = (string)$modx->lexicon('pdocalendar_month_' . sprintf('%02d', $calMonth));
    $calTitle = trim($monthName . ' ' . $calYear);
}

// -- navigation (month mode only) --
$calPrev = '';
$calNext = '';
if ($mode === 'month') {
    try {
        $paginator = $modx->services->get(Paginator::class);
        $baseUrl = $paginator instanceof Paginator ? (string)$paginator->getBaseUrl() : '';
    } catch (\Throwable $e) {
        $baseUrl = '';
    }
    if ($baseUrl === '' && $modx->resource) {
        $baseUrl = (string)$pdoFetch->makeUrl($modx->resource->get('id'));
    }
    $navParams = $_GET;
    unset($navParams[$yearKey], $navParams[$monthKey]);
    // The routing vars are already part of the base URL.
    unset($navParams[(string)$modx->getOption('request_param_id', null, 'id')]);
    if ($modx->getOption('friendly_urls')) {
        unset($navParams[(string)$modx->getOption('request_param_alias', null, 'q')]);
    }
    $prevTs = strtotime('-1 month', $monthStartTs);
    $nextTs = strtotime('+1 month', $monthStartTs);
    $makeNavUrl = static function ($ts) use ($baseUrl, $navParams, $yearKey, $monthKey) {
        $query = [$yearKey => (int)date('Y', $ts), $monthKey => (int)date('n', $ts)] + $navParams;

        return $baseUrl . (strpos($baseUrl, '?') === false ? '?' : '&') . http_build_query($query);
    };
    if ($baseUrl !== '') {
        $calPrev = $makeNavUrl($prevTs);
        $calNext = $makeNavUrl($nextTs);
    }
}

$modx->setPlaceholders([
    'calPrev' => $calPrev,
    'calNext' => $calNext,
    'calTitle' => $calTitle,
    'calYear' => $calYear,
    'calMonth' => $calMonth,
]);

// -- tail: data tree / chunks with day templates --
if ($modx->user->isAuthenticated('mgr') && $showLog) {
    $modx->setPlaceholder('pdoCalendarLog', print_r($pdoFetch->getTime(), true));
}

if ($return === 'data') {
    if (!empty($toSeparatePlaceholders)) {
        $modx->setPlaceholders($days, $toSeparatePlaceholders);
    }
    if (!empty($toPlaceholder)) {
        $modx->setPlaceholder($toPlaceholder, $days);
    }

    return $days;
}

$dayKeys = [];
if ($showEmptyDays && $periodFrom !== null && $periodTo >= $periodFrom) {
    for ($dayTs = $periodFrom; $dayTs <= $periodTo; $dayTs = strtotime('+1 day', $dayTs)) {
        $dayKeys[] = date('Y-m-d', $dayTs);
    }
} else {
    $dayKeys = array_keys($days);
}

$renderedDays = [];
foreach ($dayKeys as $dayKey) {
    $dayTs = strtotime($dayKey);
    $dayRows = $days[$dayKey] ?? [];
    $eventRenders = [];
    foreach ($dayRows as $dayRow) {
        if (!empty($tplEvent)) {
            $eventRenders[] = $pdoFetch->getChunk($tplEvent, $dayRow, $fastMode);
        }
    }
    $dayProps = [
        'day' => (int)date('d', $dayTs),
        'month' => (int)date('n', $dayTs),
        'year' => (int)date('Y', $dayTs),
        'weekday' => (int)date('N', $dayTs),
        'date' => $dayKey,
        'isWeekend' => ((int)date('N', $dayTs) >= 6) ? 1 : 0,
        'events' => implode($outputSeparator, $eventRenders),
        'count' => count($dayRows),
    ];
    if ($dayRows === []) {
        if (!empty($tplEmptyDay)) {
            $renderedDays[] = $pdoFetch->getChunk($tplEmptyDay, $dayProps, $fastMode);
        }
        continue;
    }
    $renderedDays[] = !empty($tplDay)
        ? $pdoFetch->getChunk($tplDay, $dayProps, $fastMode)
        : $dayProps['events'];
}
$imploded = implode($outputSeparator, $renderedDays);

if (!empty($toSeparatePlaceholders)) {
    $modx->setPlaceholders($days, $toSeparatePlaceholders);
}

$rendered = '';
if (!empty($days) || !empty($renderedDays) || !empty($wrapIfEmpty)) {
    if (!empty($tplOuter)) {
        $rendered = $pdoFetch->getChunk($tplOuter, array_merge($additionalPlaceholders, [
            'output' => $imploded,
            'title' => $calTitle,
            'year' => $calYear,
            'month' => $calMonth,
            'prev' => $calPrev,
            'next' => $calNext,
        ]), $fastMode);
    } elseif (!empty($tplWrapper)) {
        $rendered = $pdoFetch->getChunk($tplWrapper, array_merge($additionalPlaceholders, [
            'output' => $imploded,
        ]), $fastMode);
    } else {
        $rendered = $imploded;
    }
}
if (!empty($toPlaceholder)) {
    $modx->setPlaceholder($toPlaceholder, $rendered);
}
if (empty($toSeparatePlaceholders) && empty($toPlaceholder)) {
    return $rendered;
}
