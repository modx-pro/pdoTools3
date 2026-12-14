<?php

$properties = [];

$tmp = [
    'id' => [
        'type' => 'numberfield',
        'value' => 0,
    ],
    'usePdoTitle' => [
        'type' => 'combo-boolean',
        'value' => true,
    ],
    'titleField' => [
        'type' => 'textfield',
        'value' => 'longtitle',
    ],
    'titleTpl' => [
        'type' => 'textfield',
        'value' => '@INLINE [[+pagetitle]]',
    ],
    'descriptionFields' => [
        'type' => 'textfield',
        'value' => 'description,introtext',
    ],
    'descriptionTpl' => [
        'type' => 'textfield',
        'value' => '',
    ],
    'descriptionMaxLength' => [
        'type' => 'numberfield',
        'value' => 160,
    ],
    'stripTags' => [
        'type' => 'combo-boolean',
        'value' => true,
    ],
    'imageField' => [
        'type' => 'textfield',
        'value' => 'og_image',
    ],
    'imageDefault' => [
        'type' => 'textfield',
        'value' => '',
    ],
    'canonical' => [
        'type' => 'combo-boolean',
        'value' => true,
    ],
    'pageVarKey' => [
        'type' => 'textfield',
        'value' => 'page',
    ],
    'noindexPagination' => [
        'type' => 'combo-boolean',
        'value' => true,
    ],
    'noindexSearch' => [
        'type' => 'combo-boolean',
        'value' => true,
    ],
    'queryKey' => [
        'type' => 'textfield',
        'value' => 'query',
    ],
    'robotsIndex' => [
        'type' => 'combo-boolean',
        'value' => true,
    ],
    'ogType' => [
        'type' => 'textfield',
        'value' => 'website',
    ],
    'twitterCard' => [
        'type' => 'textfield',
        'value' => 'summary_large_image',
    ],
    'twitterSite' => [
        'type' => 'textfield',
        'value' => '',
    ],
    'jsonLd' => [
        'type' => 'combo-boolean',
        'value' => true,
    ],
    'tplJsonLd' => [
        'type' => 'textfield',
        'value' => '',
    ],
    'tplHead' => [
        'type' => 'textfield',
        'value' => '',
    ],
    'toPlaceholder' => [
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
