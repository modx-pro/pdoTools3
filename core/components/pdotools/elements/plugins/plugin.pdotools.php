<?php
/** @var \MODX\Revolution\modX $modx */

switch ($modx->event->name) {
    case 'OnHandleRequest':
        // Only front-end requests, and only when whole pages go through Fenom
        if ($modx->context->get('key') === 'mgr' || !$modx->getOption('pdotools_fenom_parser', null, false)) {
            break;
        }
        $sources = array_filter(array_map('trim', explode(',',
            strtolower($modx->getOption('pdotools_sanitize_request', null, 'get'))
        )), static fn($source) => $source !== '');
        if (!empty($sources)) {
            $skip = array_filter(array_map('trim', explode(',',
                $modx->getOption('pdotools_sanitize_skip_keys', null, '')
            )));
            ModxPro\PdoTools\Support\RequestSanitizer::sanitize($sources, $skip, $modx);
        }
        break;
    case 'OnSiteRefresh':
        /** @var ModxPro\PdoTools\CoreTools $coreTools */
        if ($coreTools = $modx->services->get('pdotools')) {
            if ($coreTools->clearFileCache()) {
                $modx->log(modX::LOG_LEVEL_INFO, $modx->lexicon('refresh_default') . ': pdoTools');
            }
        }
        break;
    case 'OnWebPagePrerender':
        /** @var ModxPro\PdoTools\Parsing\Parser $parser */
        $parser = $modx->getParser();
        if ($parser instanceof ModxPro\PdoTools\Parsing\Parser) {
            foreach ($parser->ignores as $key => $val) {
                $modx->resource->_output = str_replace($key, $val, $modx->resource->_output);
            }
        }
        break;
}