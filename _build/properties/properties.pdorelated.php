<?php

$properties = [];

$tmp = [
    'id' => [
        'type' => 'numberfield',
        'value' => 0,
    ],
    'tvs' => [
        'type' => 'textfield',
        'value' => '',
    ],
    'byParent' => [
        'type' => 'combo-boolean',
        'value' => false,
    ],
    'minMatches' => [
        'type' => 'numberfield',
        'value' => 1,
    ],
    'limit' => [
        'type' => 'numberfield',
        'value' => 10,
    ],
    'offset' => [
        'type' => 'numberfield',
        'value' => 0,
    ],
    'poolLimit' => [
        'type' => 'numberfield',
        'value' => 500,
    ],
    'textMode' => [
        'type' => 'list',
        'options' => [
            ['text' => 'off', 'value' => 'off'],
            ['text' => 'words', 'value' => 'words'],
            ['text' => 'stem', 'value' => 'stem'],
        ],
        'value' => 'off',
    ],
    'textMinLength' => [
        'type' => 'numberfield',
        'value' => 3,
    ],
    'textStopWords' => [
        'type' => 'textfield',
        'value' => '',
    ],
    'sameClass' => [
        'type' => 'combo-boolean',
        'value' => true,
    ],
    'sortby' => [
        'type' => 'textfield',
        'value' => 'publishedon',
    ],
    'sortdir' => [
        'type' => 'list',
        'options' => [
            ['text' => 'ASC', 'value' => 'ASC'],
            ['text' => 'DESC', 'value' => 'DESC'],
        ],
        'value' => 'DESC',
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
    'tpl' => [
        'type' => 'textfield',
        'value' => '',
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
        'value' => 'chunks',
        'options' => [
            ['text' => 'chunks', 'value' => 'chunks'],
            ['text' => 'data', 'value' => 'data'],
            ['text' => 'json', 'value' => 'json'],
        ],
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
