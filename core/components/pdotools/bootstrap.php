<?php
/** @var MODX\Revolution\modX $modx */

if (!class_exists(\ModxPro\PdoTools\CoreTools::class)) {
    require_once MODX_CORE_PATH . 'components/pdotools/vendor/autoload.php';
}

// #82: resolve a service class override from its system setting,
// falling back to the default when the value does not name the
// service class or a subclass of it (a typo used to fatal every
// request with an uncaught Error from `new $class(...)`).
$resolveServiceClass = function ($key, $default) use ($modx) {
    static $warned = [];
    $configured = $modx->getOption($key, null, $default, true);
    $resolved = \ModxPro\PdoTools\CoreTools::resolveServiceClass($configured, $default);
    // A non-empty override that did not resolve is a typo (or a class
    // removed after being configured): say so once per setting instead
    // of silently using the default forever.
    $trimmed = is_string($configured) ? ltrim(trim($configured), '\\') : '';
    if ($trimmed !== ''
        && strcasecmp($trimmed, $default) !== 0
        && $resolved === $default
        && !isset($warned[$key])
    ) {
        $warned[$key] = true;
        $modx->log(
            \MODX\Revolution\modX::LOG_LEVEL_WARN,
            '[pdoTools] System setting "' . $key . '" is set to "' . $trimmed
                . '", which is not ' . $default . ' or a usable subclass; using the default class.'
        );
    }

    return $resolved;
};

// Add factories
$modx->services[ModxPro\PdoTools\CoreTools::class] = $modx->services->factory(function ($c) use ($modx, $resolveServiceClass) {
    $class = $resolveServiceClass('pdotools_pdotools_class', ModxPro\PdoTools\CoreTools::class);
    $config = $c['pdotools_config'] ?? [];
    $c['pdotools_config'] = [];
    return new $class($modx, $config);
});
$modx->services[ModxPro\PdoTools\Fetch::class] = $modx->services->factory(function ($c) use ($modx, $resolveServiceClass) {
    $class = $resolveServiceClass('pdotools_fetch_class', ModxPro\PdoTools\Fetch::class);
    $config = $c['pdotools_config'] ?? [];
    $c['pdotools_config'] = [];
    return new $class($modx, $config);
});
$modx->services[ModxPro\PdoTools\Support\Paginator::class] = $modx->services->factory(function ($c) use ($modx, $resolveServiceClass) {
    $class = $resolveServiceClass('pdotools_paginator_class', ModxPro\PdoTools\Support\Paginator::class);
    $config = $c['pdotools_config'] ?? [];
    $c['pdotools_config'] = [];
    return new $class($modx, $config);
});
$modx->services[ModxPro\PdoTools\Support\MenuBuilder::class] = $modx->services->factory(function ($c) use ($modx, $resolveServiceClass) {
    $class = $resolveServiceClass('pdotools_menubuilder_class', ModxPro\PdoTools\Support\MenuBuilder::class);
    $config = $c['pdotools_config'] ?? [];
    $c['pdotools_config'] = [];
    return new $class($modx, $config);
});
// Add services
$modx->services->add('fenom', function ($c) use ($modx, $resolveServiceClass) {
    $class = $resolveServiceClass('pdotools_fenom_class', ModxPro\PdoTools\Parsing\Fenom\Fenom::class);
    return new $class($modx, $c->get('pdotools'));
});
$modx->services->add('parser', function ($c) use ($modx) {
    $class = $modx->getOption('modParser.class', null, ModxPro\PdoTools\Parsing\Parser::class, true);
    return new $class($modx, $c->get('pdotools'));
});
$modx->services->add('pdotools', function ($c) {
    return $c->get(ModxPro\PdoTools\CoreTools::class);
});
$modx->services->add('pdofetch', function ($c){
    return $c->get(ModxPro\PdoTools\Fetch::class);
});
$modx->services->add('pdoTools', function ($c) {
    return $c->get('pdotools');
});
$modx->services->add('pdoFetch', function ($c){
    return $c->get('pdofetch');
});

