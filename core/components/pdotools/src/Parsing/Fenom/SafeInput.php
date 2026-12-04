<?php

namespace ModxPro\PdoTools\Parsing\Fenom;

use Fenom\Accessor;
use Fenom\Template;
use Fenom\Tokenizer;

/**
 * Replaces Fenom's request accessors ($.get, $.post, ...) with versions that
 * neutralise template syntax in the returned value.
 *
 * With pdotools_fenom_parser enabled the output of one Fenom pass is compiled
 * again in the next pass of the MODX parser. A raw request value such as
 * {$.get.search} would then be executed as Fenom code and could produce MODX
 * tags. Encoding "{", "}", "[[" and "]]" as HTML entities keeps the visible
 * value the same in HTML, but stops both parsers from seeing it as code.
 */
class SafeInput
{
    /** Accessors that expose request data. */
    public const ACCESSORS = ['get', 'post', 'request', 'cookie', 'server', 'files'];

    /**
     * Fenom accessor parser: compiles $.get.x to SafeInput::clean($_GET["x"] ?? null).
     *
     * @param Tokenizer $tokens
     * @param Template $tpl
     *
     * @return string
     */
    public static function accessor(Tokenizer $tokens, Template $tpl)
    {
        return '\\' . self::class . '::clean(' . Accessor::getVar($tokens, $tpl) . ')';
    }

    /**
     * @param mixed $value
     *
     * @return mixed
     */
    public static function clean($value)
    {
        if (is_array($value)) {
            $output = [];
            foreach ($value as $key => $item) {
                $output[is_string($key) ? self::cleanString($key) : $key] = self::clean($item);
            }

            return $output;
        }

        return is_string($value)
            ? self::cleanString($value)
            : $value;
    }

    /**
     * @param string $value
     *
     * @return string
     */
    public static function cleanString($value)
    {
        return strtr($value, [
            '{' => '&#123;',
            '}' => '&#125;',
            '[[' => '&#91;&#91;',
            ']]' => '&#93;&#93;',
        ]);
    }
}
