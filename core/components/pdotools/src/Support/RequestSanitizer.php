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
    /**
     * @param array $sources Any of "get", "post", "cookie"
     * @param array $skipKeys Top-level keys that are left untouched
     *
     * @return int Number of changed values
     */
    public static function sanitize(array $sources, array $skipKeys = [])
    {
        $changed = 0;
        foreach ($sources as $source) {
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
