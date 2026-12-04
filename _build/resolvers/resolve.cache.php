<?php
/**
 * Removes compiled Fenom templates on install/upgrade, so the changed
 * accessors ($.get etc.) are used right away.
 */
if ($object->xpdo) {
    /** @var MODX\Revolution\modX $modx */
    $modx = $object->xpdo;
    switch ($options[xPDOTransport::PACKAGE_ACTION]) {
        case xPDOTransport::ACTION_INSTALL:
        case xPDOTransport::ACTION_UPGRADE:
            $path = $modx->getOption('pdotools_cache_path', null, MODX_CORE_PATH . 'cache/pdotools', true);
            $path = str_replace(['{core_path}', '[[+core_path]]'], MODX_CORE_PATH, $path);
            $dir = rtrim($path, '/') . '/file';
            if (is_dir($dir)) {
                foreach (glob($dir . '/*') ?: [] as $file) {
                    if (is_file($file)) {
                        @unlink($file);
                    }
                }
            }
            break;
    }
}

return true;
