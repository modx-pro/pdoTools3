<?php

$properties = [];

$tmp = [
    'dateTv' => [
        'type' => 'textfield',
        'value' => 'event_date',
    ],
    'dateField' => [
        'type' => 'textfield',
        'value' => 'publishedon',
    ],
    'endDateTv' => [
        'type' => 'textfield',
        'value' => '',
    ],
    'mode' => [
        'type' => 'list',
        'options' => [
            ['text' => 'month', 'value' => 'month'],
            ['text' => 'upcoming', 'value' => 'upcoming'],
            ['text' => 'range', 'value' => 'range'],
        ],
        'value' => 'month',
    ],
    'year' => [
        'type' => 'numberfield',
        'value' => '',
    ],
    'month' => [
        'type' => 'numberfield',
        'value' => '',
    ],
    'yearKey' => [
        'type' => 'textfield',
        'value' => 'year',
    ],
    'monthKey' => [
        'type' => 'textfield',
        'value' => 'month',
    ],
    'dateFrom' => [
        'type' => 'textfield',
        'value' => '',
    ],
    'dateTo' => [
        'type' => 'textfield',
        'value' => '',
    ],
    'daysAhead' => [
        'type' => 'numberfield',
        'value' => 30,
    ],
    'includePast' => [
        'type' => 'combo-boolean',
        'value' => false,
    ],
    'showEmptyDays' => [
        'type' => 'combo-boolean',
        'value' => false,
    ],
    'tplDay' => [
        'type' => 'textfield',
        'value' => '',
        'desc' => 'pdotools_prop_calendar_tplDay',
    ],
    'tplEvent' => [
        'type' => 'textfield',
        'value' => '@INLINE [[+pagetitle]]',
    ],
    'tplEmptyDay' => [
        'type' => 'textfield',
        'value' => '',
    ],
    'tplOuter' => [
        'type' => 'textfield',
        'value' => '',
        'desc' => 'pdotools_prop_calendar_tplOuter',
    ],
    'parents' => [
        'type' => 'textfield',
        'value' => '',
    ],
    'resources' => [
        'type' => 'textfield',
        'value' => '',
    ],
    'where' => [
        'type' => 'textfield',
        'value' => '',
    ],
    'context' => [
        'type' => 'textfield',
        'value' => '',
    ],
    'depth' => [
        'type' => 'numberfield',
        'value' => 10,
    ],
    'tplWrapper' => [
        'type' => 'textfield',
        'value' => '',
    ],
    'wrapIfEmpty' => [
        'type' => 'combo-boolean',
        'value' => false,
    ],
    'toPlaceholder' => [
        'type' => 'textfield',
        'value' => '',
    ],
    'return' => [
        'type' => 'list',
        'options' => [
            ['text' => 'chunks', 'value' => 'chunks'],
            ['text' => 'data', 'value' => 'data'],
        ],
        'value' => 'chunks',
    ],
    'showUnpublished' => [
        'type' => 'combo-boolean',
        'value' => false,
    ],
    'showDeleted' => [
        'type' => 'combo-boolean',
        'value' => false,
    ],
    'showHidden' => [
        'type' => 'combo-boolean',
        'value' => true,
    ],
    'includeContent' => [
        'type' => 'combo-boolean',
        'value' => false,
    ],
    'includeTVs' => [
        'type' => 'textfield',
        'value' => '',
    ],
    'prepareTVs' => [
        'type' => 'textfield',
        'value' => '1',
    ],
    'processTVs' => [
        'type' => 'textfield',
        'value' => '',
    ],
    'tvPrefix' => [
        'type' => 'textfield',
        'value' => 'tv.',
    ],
    'useWeblinkUrl' => [
        'type' => 'combo-boolean',
        'value' => false,
    ],
    'outputSeparator' => [
        'type' => 'textfield',
        'value' => "\n",
    ],
    'toSeparatePlaceholders' => [
        'type' => 'textfield',
        'value' => '',
    ],
    'showLog' => [
        'type' => 'combo-boolean',
        'value' => false,
    ],
    'fastMode' => [
        'type' => 'combo-boolean',
        'value' => false,
    ],
];

foreach ($tmp as $k => $v) {
    $properties[] = array_merge([
        'name' => $k,
        'desc' => 'pdotools_prop_' . $k,
        'lexicon' => 'pdotools:properties',
    ], $v);
}

return $properties;
