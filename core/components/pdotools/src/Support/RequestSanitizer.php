<?php

namespace ModxPro\PdoTools\Support;

/**
 * Removes Fenom delimiters from incoming request data, the same way MODX core
 * already removes "[[" and "]]" (modRequest::sanitizeRequest()).
 *
 * Called from the pdoTools plugin on OnHandleRequest, so it only runs for
 * front-end requests through index.php: manager, connectors and the action.php
 * endpoints of extras are not affected.
 */
class RequestSanitizer
{
    /** @var array<string, bool> Unknown sources already warned about (#102) */
    private static $warnedUnknownSources = [];

    /**
     * @param array $sources Any of "get", "post", "cookie" (case-insensitive);
     *                       anything else is ignored, with a one-time-per-process
     *                       warning when $modx is given (#102)
     * @param array $skipKeys Top-level keys that are left untouched
     * @param \MODX\Revolution\modX|null $modx Logger for unknown-source warnings
     *
     * @return int Number of changed values
     */
    public static function sanitize(array $sources, array $skipKeys = [], $modx = null)
    {
        $changed = 0;
        foreach ($sources as $source) {
            $source = strtolower(trim((string)$source));
            if ($source === '') {
                continue;
            }
            switch ($source) {
                case 'get':
                    $changed += self::sanitizeArray($_GET, $skipKeys);
                    break;
                case 'post':
                    $changed += self::sanitizeArray($_POST, $skipKeys);
                    break;
                case 'cookie':
                    $changed += self::sanitizeArray($_COOKIE, $skipKeys);
                    break;
                default:
                    // #102: a typo'd (or unsupported, e.g. "server")
                    // source used to be dropped silently, so the user
                    // believed that superglobal was cleaned while it
                    // was not. Warn once per source per process; the
                    // valid sources around it are still processed.
                    if ($modx !== null && !isset(self::$warnedUnknownSources[$source])) {
                        self::$warnedUnknownSources[$source] = true;
                        $modx->log(
                            \MODX\Revolution\modX::LOG_LEVEL_WARN,
                            '[pdoTools] RequestSanitizer: unknown source "'
                            . str_replace(["\r", "\n"], ' ', $source)
                            . '" ignored; supported sources: get, post, cookie'
                        );
                    }
                    break;
            }
        }

        return $changed;
    }

    /**
     * @param array $array
     * @param array $skipKeys
     *
     * @return int
     */
    protected static function sanitizeArray(array &$array, array $skipKeys)
    {
        $changed = 0;
        foreach ($array as $key => $value) {
            if (in_array((string)$key, $skipKeys, true)) {
                continue;
            }
            $clean = self::strip($value);
            if ($clean !== $value) {
                $array[$key] = $clean;
                // $_REQUEST is a copy made by PHP before MODX starts: keep it in sync
                if (isset($_REQUEST[$key]) && $_REQUEST[$key] === $value) {
                    $_REQUEST[$key] = $clean;
                }
                $changed++;
            }
        }

        return $changed;
    }

    /**
     * @param mixed $value
     *
     * @return mixed
     */
    public static function strip($value)
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = self::strip($item);
            }

            return $value;
        }

        return is_string($value)
            ? str_replace(['{', '}'], '', $value)
            : $value;
    }
}
