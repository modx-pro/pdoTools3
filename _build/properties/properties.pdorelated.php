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
        'value' => 'DESC',
        'options' => [
            ['value' => 'ASC', 'text' => 'ASC'],
            ['value' => 'DESC', 'text' => 'DESC'],
        ],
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
            ['value' => 'chunks', 'text' => 'chunks'],
            ['value' => 'data', 'text' => 'data'],
            ['value' => 'json', 'text' => 'json'],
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
