<?php

/** @var \MODX\Revolution\modX $modx */

$settings = [];

$tmp = [
    'fenom_default' => [
        'xtype' => 'combo-boolean',
        'value' => true,
    ],
    'fenom_parser' => [
        'xtype' => 'combo-boolean',
        'value' => false,
    ],
    'fenom_php' => [
        'xtype' => 'combo-boolean',
        'value' => false,
    ],
    'fenom_modx' => [
        'xtype' => 'combo-boolean',
        'value' => false,
    ],
    'fenom_options' => [
        'xtype' => 'textarea',
        'value' => '',
    ],
    'fenom_safe_input' => [
        'xtype' => 'combo-boolean',
        'value' => true,
    ],
    'sanitize_request' => [
        'xtype' => 'textfield',
        'value' => 'get',
    ],
    'sanitize_skip_keys' => [
        'xtype' => 'textfield',
        'value' => '',
    ],
    'allow_subqueries' => [
        'xtype' => 'combo-boolean',
        'value' => false,
    ],
    'denied_classes' => [
        'xtype' => 'textfield',
        'value' => 'MODX\Revolution\modSession,MODX\Revolution\modSystemSetting,MODX\Revolution\modUserSetting',
    ],
    'fenom_cache' => [
        'xtype' => 'combo-boolean',
        'value' => false,
    ],
    'fenom_save_on_errors' => [
        'xtype' => 'combo-boolean',
        'value' => false,
    ],
    'elements_path' => [
        'xtype' => 'textfield',
        'value' => '{core_path}elements/',
    ],
    'filter_path' => [
        'xtype' => 'combo-boolean',
        'value' => true,
    ],
    // #95: settings read via getOption() with code defaults but never
    // registered (same registration style as the #82 class overrides
    // below). Values mirror the code defaults in CoreTools/Fetch exactly.
    'cache_path' => [
        'xtype' => 'textfield',
        'value' => '{core_path}cache/pdotools',
    ],
    'fenom_syntax' => [
        'xtype' => 'textfield',
        'value' => '#\{(\$|\/|\w+(\s|\(|\|)|\(|\')#',
    ],
    'file_chunk_extensions' => [
        'xtype' => 'textfield',
        'value' => 'html,tpl',
    ],
    'remove_user_sensitive_data' => [
        'xtype' => 'combo-boolean',
        'value' => true,
    ],
    // #82: class overrides read by bootstrap.php; registered here so
    // they are created (with descriptions) on install, like in 2.x.
    'pdotools_class' => [
        'xtype' => 'textfield',
        'value' => 'ModxPro\\PdoTools\\CoreTools',
    ],
    'fetch_class' => [
        'xtype' => 'textfield',
        'value' => 'ModxPro\\PdoTools\\Fetch',
    ],
    'paginator_class' => [
        'xtype' => 'textfield',
        'value' => 'ModxPro\\PdoTools\\Support\\Paginator',
    ],
    'menubuilder_class' => [
        'xtype' => 'textfield',
        'value' => 'ModxPro\\PdoTools\\Support\\MenuBuilder',
    ],
    'fenom_class' => [
        'xtype' => 'textfield',
        'value' => 'ModxPro\\PdoTools\\Parsing\\Fenom\\Fenom',
    ],
];

foreach ($tmp as $k => $v) {
    /** @var MODX\Revolution\modSystemSetting $setting */
    $setting = $modx->newObject(MODX\Revolution\modSystemSetting::class);
    $setting->fromArray(
        array_merge(
            [
                'key' => PKG_NAME_LOWER . '_' . $k,
                'namespace' => PKG_NAME_LOWER,
                'area' => 'pdotools_main',
            ],
            $v
        ),
        '',
        true,
        true
    );

    $settings[] = $setting;
}
unset($tmp);

return $settings;