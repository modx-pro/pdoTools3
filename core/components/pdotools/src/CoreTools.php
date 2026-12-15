<?php

namespace ModxPro\PdoTools;

use xPDO\xPDO;
use MODX\Revolution\modX;
use MODX\Revolution\modAccessibleObject;
use MODX\Revolution\modChunk;
use MODX\Revolution\modElement;
use MODX\Revolution\modScript;
use MODX\Revolution\modSnippet;
use MODX\Revolution\modTemplateVar;
use MODX\Revolution\Sources\modFileMediaSource;
use ModxPro\PdoTools\Parsing\Fenom\Fenom;
use ModxPro\PdoTools\Parsing\Fenom\Providers\File;
use ModxPro\PdoTools\Support\CacheKey;


#[AllowDynamicProperties]
class CoreTools
{
    /** @var modX $modx */
    protected $modx;
    /** @var Fenom $fenom */
    protected $fenom;
    /** @var array $config Array with class config */
    protected $config = [];
    /** @var bool $contentExplicitlySelected Whether the caller explicitly selected the content column (#204) */
    protected $contentExplicitlySelected = false;
    /** @var array $store Array for cache elements and user data */
    protected $store = [
        'chunk' => [],
        'snippet' => [],
        'tv' => [],
        'data' => [],
        'resource' => [],
    ];
    /** @var int $idx Index of iterator of rows processing */
    public $idx = 1;
    /** @var array $timings Array with query log */
    protected $timings = [];
    /** @var array $warnOnceKeys Warn-once registry keys already warned about in this process (per request under FPM; snippet calls create fresh service instances, so instance state would not dedup across tags) */
    protected static $warnOnceKeys = [];
    /** @var int $time Time of script start */
    protected $time;
    /** @var int $count Total number of results for chunks processing */
    protected $count = 0;
    /** @var bool $preparing Specifies that now is the preparation */
    protected $preparing = false;
    /** @var int  */
    protected $start = 0;

    private $tags = [];


    /**
     * @param modX $modx
     * @param array $config
     */
    public function __construct(modX $modx, array $config = [])
    {
        $this->time = $this->start = microtime(true);
        $this->modx = $modx;

        $this->setConfig($config);
    }


    /**
     * Set config from default values and given array.
     *
     * @param array $config
     * @param bool $clean_timings Clean timings array
     */
    public function setConfig(array $config = [], bool $clean_timings = true)
    {
        $this->config = array_merge([
            'fastMode' => false,
            'nestedChunkPrefix' => 'pdotools_',
            'offset' => 0,

            'checkPermissions' => '',
            'loadModels' => '',
            'prepareSnippet' => '',
            'prepareTVs' => '',
            'processTVs' => '',

            'outputSeparator' => "\n",
            'decodeJSON' => true,
            'scheme' => '',
            'fenomSyntax' => $this->modx->getOption('pdotools_fenom_syntax', null, '#\{(\$|\/|\w+(\s|\(|\|)|\(|\')#', true),
        ], $config);
        // #204: remember whether the caller explicitly selected the
        // content column, before Fetch overwrites config['select']
        // with its internal auto-list (which may contain content
        // for a weblink target without exposing it).
        $this->contentExplicitlySelected = $this->selectIncludesContent($config['select'] ?? null);
        // System settings are defaults only: a non-empty per-call value
        // wins (#44). Empty/non-string means "not set" — the same
        // skipEmpty semantics getOption() uses for the settings.
        if (!is_string($this->config['elementsPath'] ?? null) || $this->config['elementsPath'] === '') {
            $this->config['elementsPath'] = $this->modx->getOption('pdotools_elements_path', null, MODX_CORE_PATH . 'elements/', true);
        }
        if (!is_string($this->config['cachePath'] ?? null) || $this->config['cachePath'] === '') {
            $this->config['cachePath'] = $this->modx->getOption('pdotools_cache_path', null, MODX_CORE_PATH . 'cache/pdotools', true);
        }

        if ($clean_timings) {
            $this->timings = [];
        }

        if (empty($this->config['scheme'])) {
            $this->config['scheme'] = $this->modx->getOption('link_tag_scheme');
        }
        if (is_numeric($this->config['scheme'])) {
            $this->config['scheme'] = (int)$this->config['scheme'];
        }
        $this->config['useFenom'] = $this->modx->getOption('pdotools_fenom_default', null, true);
        $this->config['useFenomParser'] = $this->modx->getOption('pdotools_fenom_parser', null, false);
        $this->config['useFenomCache'] = $this->modx->getOption('pdotools_fenom_cache', null, false);
        $this->config['useFenomMODX'] = $this->modx->getOption('pdotools_fenom_modx', null, false);
        $this->config['useFenomPHP'] = $this->modx->getOption('pdotools_fenom_php', null, false);
        $this->config['useFenomSafeInput'] = $this->modx->getOption('pdotools_fenom_safe_input', null, true);
        // #151: like elementsPath (#44), a per-call filterPath wins
        // over the system setting — including '0'/0/false, which are
        // meaningful off-values here, so the #44 is_string guard does
        // not apply. Only an absent, null, empty-string or
        // unrecognized value falls back to the setting (an
        // unrecognized value must not silently disable filtering).
        $perCallFilterPath = $config['filterPath'] ?? null;
        $normalizedFilterPath = ($perCallFilterPath === null || $perCallFilterPath === '')
            ? null
            : filter_var($perCallFilterPath, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $this->config['filterPath'] = $normalizedFilterPath === null
            ? $this->modx->getOption('pdotools_filter_path', null, true)
            : $normalizedFilterPath;

        // Chunk file extensions
        $this->config['chunkExtensions'] = explode(',', str_replace(' ', '', $this->modx->getOption('pdotools_file_chunk_extensions', null, 'html,tpl')));
        // Prepare paths
        $pl = [
            'core_path' => MODX_CORE_PATH,
            'assets_path' => MODX_ASSETS_PATH,
            'base_path' => MODX_BASE_PATH,
        ];
        $pl1 = $this->makePlaceholders($pl, '', '{', '}', false);
        $pl2 = $this->makePlaceholders($pl, '', '[[+', ']]', false);
        foreach (['elementsPath', 'cachePath'] as $k) {
            $this->config[$k] = str_replace($pl1['pl'], $pl1['vl'],
                str_replace($pl2['pl'], $pl2['vl'], $this->config[$k])
            );
        }
    }

    /**
     * @param string|array|null $key Key to get or array to set.
     * @param mixed $default
     * @return mixed
     */
    public function config($key = null, $default = null)
    {
        if (null === $key) {
            return $this->config;
        }
        if (is_array($key)) {
            $this->config = array_merge($this->config, $key);
            if (array_key_exists('select', $key)) {
                // #204: keep the explicit-content latch in sync when
                // the select is changed through the config() setter.
                $this->contentExplicitlySelected = $this->selectIncludesContent($key['select']);
            }

            return $this;
        }
        return $this->config[$key] ?? $default;
    }

    /**
     * Backward compatibility with 2.x, where $modx/$config/$store/$timings
     * were public properties of the old pdoTools class. External code and
     * templates written against 2.x still read/write them directly; since
     * 3.x they are protected, so mirror the old public surface through
     * magic accessors instead of letting external access fatal (#50).
     * Prefer the explicit accessors (config(), getStore()/setStore(),
     * getTime()) in new code. __get returns by reference so element
     * writes like $obj->config['x'] = 1 keep working.
     *
     * @param string $name
     * @return mixed
     */
    public function &__get($name)
    {
        if (in_array($name, ['modx', 'config', 'store', 'timings'], true)) {
            return $this->$name;
        }
        $property = $this->resolveDeclaredProperty($name);
        if ($property !== null && !$property->isPublic()) {
            $this->throwInaccessiblePropertyError($name, $property);
        }
        // Native undefined-property reads warn with E_WARNING, which
        // trigger_error() cannot emit (E_USER_* only) — closest equivalent.
        trigger_error('Undefined property: ' . static::class . '::$' . $name, E_USER_WARNING);
        $value = null;

        return $value;
    }

    /**
     * @param string $name
     * @return bool
     */
    public function __isset($name)
    {
        return in_array($name, ['modx', 'config', 'store', 'timings'], true) && isset($this->$name);
    }

    /**
     * Writes stay limited to the mutable-by-design properties: replacing
     * $modx or wiping $timings (the audit log) from outside — e.g. from a
     * template with $pdoTools access — must not become possible through
     * the compat layer. Undeclared names keep native dynamic-property
     * semantics.
     *
     * @param string $name
     * @param mixed $value
     */
    public function __set($name, $value)
    {
        if (in_array($name, ['config', 'store'], true)) {
            $this->$name = $value;

            return;
        }
        $property = $this->resolveDeclaredProperty($name);
        if ($property !== null && !$property->isPublic()) {
            $this->throwInaccessiblePropertyError($name, $property);
        }
        $this->$name = $value;
    }

    /**
     * External unset() of a writable compat property (config/store)
     * resets it to its declared default instead of leaving it
     * uninitialized for internal readers. modx/timings stay read-only
     * here too: unsetting them must not bypass the __set protection
     * (a wiped audit log or a nulled modx would be a silent footgun).
     * Undeclared names are a silent no-op, as natively.
     *
     * @param string $name
     */
    public function __unset($name)
    {
        $property = $this->resolveDeclaredProperty($name);
        if ($property === null) {
            return;
        }
        if (!in_array($name, ['config', 'store'], true)) {
            $this->throwInaccessiblePropertyError($name, $property);
        }
        $this->$name = $property->getDefaultValue();
    }

    /**
     * @param string $name
     * @return \ReflectionProperty|null the declaring-class property, if any
     */
    private function resolveDeclaredProperty($name)
    {
        for ($class = static::class; $class; $class = get_parent_class($class)) {
            if (property_exists($class, $name)) {
                return new \ReflectionProperty($class, $name);
            }
        }

        return null;
    }

    /**
     * @param string $name
     * @param \ReflectionProperty $property
     * @throws \Error
     */
    private function throwInaccessiblePropertyError($name, $property)
    {
        $visibility = $property->isPrivate() ? 'private' : 'protected';
        throw new \Error('Cannot access ' . $visibility . ' property ' . static::class . '::$' . $name);
    }

    /**
     * Format a timestamp with a strftime-style format string.
     *
     * strftime() is deprecated since PHP 8.1, so the format is converted to
     * an IntlDateFormatter (ICU) pattern when ext-intl is available, and to
     * a date() format otherwise (month/weekday names are then always
     * English). A format without any '%' token is treated as a ready
     * date() format, so both '%H:%M' and 'H:i' keep working. Week tokens
     * %U/%W map to the ISO week number as an approximation.
     *
     * @param string $format strftime-style format or plain date() format
     * @param int|string|null $timestamp Unix timestamp or strtotime()-able date
     * @param string|null $locale Intl locale, defaults to the intl default locale
     * @return string
     */
    public static function formatDateTime($format, $timestamp, $locale = null)
    {
        $time = is_numeric($timestamp) ? (int)$timestamp : strtotime((string)$timestamp);
        if ($time === false) {
            return '';
        }
        $format = (string)$format;
        if (strpos($format, '%') === false) {
            return date($format, $time);
        }

        $placeholders = [];
        if (class_exists('\IntlDateFormatter')) {
            $pattern = self::convertStrftimeFormat($format, true, $placeholders);
            $formatter = new \IntlDateFormatter(
                $locale,
                \IntlDateFormatter::NONE,
                \IntlDateFormatter::NONE,
                null,
                null,
                $pattern
            );
            $formatted = $formatter !== false ? $formatter->format($time) : false;
            // An empty result (e.g. ICU 'RRRR' week-year without week
            // context) is a failure too: fall through to date() below.
            if ($formatted !== false && $formatted !== '') {
                return self::replaceDatePlaceholders((string)$formatted, $placeholders, $time);
            }
        }

        $dateFormat = self::convertStrftimeFormat($format, false, $placeholders);

        return self::replaceDatePlaceholders(date($dateFormat, $time), $placeholders, $time);
    }

    /**
     * Convert a strftime format to an ICU pattern ($icu) or a date() format.
     * Tokens without a direct equivalent (%e/%k/%l space-padded fields, %j
     * ordinal day, %s unix timestamp in ICU mode) become placeholders that
     * replaceDatePlaceholders() substitutes after formatting.
     *
     * @param string $format
     * @param bool $icu
     * @param array<int, string> $placeholders
     * @return string
     */
    protected static function convertStrftimeFormat($format, $icu, array &$placeholders)
    {
        $tokens = $icu
            ? [
                'Y' => 'yyyy', 'y' => 'yy', 'm' => 'MM', 'd' => 'dd',
                'H' => 'HH', 'I' => 'hh', 'M' => 'mm', 'S' => 'ss',
                'p' => 'a', 'B' => 'LLLL', 'b' => 'LLL', 'h' => 'LLL',
                'A' => 'cccc', 'a' => 'ccc', 'j' => 'DDD',
                'G' => 'RRRR', 'g' => 'RR', 'V' => 'ww', 'U' => 'ww', 'W' => 'ww',
            ]
            : [
                'Y' => 'Y', 'y' => 'y', 'm' => 'm', 'd' => 'd',
                'H' => 'H', 'I' => 'h', 'M' => 'i', 'S' => 's',
                'p' => 'A', 'B' => 'F', 'b' => 'M', 'h' => 'M',
                'A' => 'l', 'a' => 'D', 'G' => 'o', 'V' => 'W',
                'U' => 'W', 'W' => 'W', 's' => 'U',
            ];
        // Tokens handled via placeholders after formatting.
        $special = ['e' => 'day-space', 'k' => 'hour24-space', 'l' => 'hour12-space'];
        if (!$icu) {
            $special['j'] = 'ordinal';
            $special['g'] = 'iso-year-2';
        } else {
            $special['s'] = 'timestamp';
        }
        $dateTokens = 'dDjlNSwzWFmMntLoeyYyaABbgGhHisuvUocre';

        $out = '';
        $literal = '';
        $flushLiteral = static function () use (&$out, &$literal, $icu, $dateTokens) {
            if ($literal === '') {
                return;
            }
            if ($icu) {
                // ICU pattern letters must be quoted to stay literal.
                $out .= preg_match('/[A-Za-z\']/', $literal)
                    ? "'" . str_replace("'", "''", $literal) . "'"
                    : $literal;
            } else {
                // date() interprets letters as format tokens: escape them.
                $out .= strtr($literal, array_combine(
                    str_split($dateTokens . '\\'),
                    array_map(static fn($c) => '\\' . $c, str_split($dateTokens . '\\'))
                ));
            }
            $literal = '';
        };

        $length = strlen($format);
        for ($i = 0; $i < $length; $i++) {
            $char = $format[$i];
            if ($char === '%' && $i + 1 < $length) {
                $token = $format[$i + 1];
                if ($token === '%') {
                    $literal .= '%';
                    $i++;
                    continue;
                }
                if (isset($special[$token])) {
                    $flushLiteral();
                    $placeholders[] = $special[$token];
                    $out .= chr(1 + count($placeholders) - 1);
                    $i++;
                    continue;
                }
                if (isset($tokens[$token])) {
                    $flushLiteral();
                    $out .= $tokens[$token];
                    $i++;
                    continue;
                }
                $literal .= '%' . $token;
                $i++;
                continue;
            }
            $literal .= $char;
        }
        $flushLiteral();

        return $out;
    }

    /**
     * Substitute placeholders produced by convertStrftimeFormat().
     *
     * @param string $formatted
     * @param array<int, string> $placeholders
     * @param int $time
     * @return string
     */
    protected static function replaceDatePlaceholders($formatted, array $placeholders, $time)
    {
        foreach ($placeholders as $index => $kind) {
            switch ($kind) {
                case 'day-space':
                    $value = str_pad(date('j', $time), 2, ' ', STR_PAD_LEFT);
                    break;
                case 'hour24-space':
                    $value = str_pad(date('G', $time), 2, ' ', STR_PAD_LEFT);
                    break;
                case 'hour12-space':
                    $value = str_pad(date('g', $time), 2, ' ', STR_PAD_LEFT);
                    break;
                case 'ordinal':
                    $value = str_pad((string)((int)date('z', $time) + 1), 3, '0', STR_PAD_LEFT);
                    break;
                case 'iso-year-2':
                    $value = substr(date('o', $time), -2);
                    break;
                case 'timestamp':
                    $value = (string)$time;
                    break;
                default:
                    $value = '';
            }
            $formatted = str_replace(chr(1 + $index), $value, $formatted);
        }

        return $formatted;
    }

    /**
     * Resolve a configured service class override (#82): the value
     * must name the default class or an instantiable subclass of it
     * constructible with the two factory arguments (modX + config).
     * Anything else falls back to the default instead of fataling.
     * Same acceptance rules as Fetch::resolveCollectionClass() (#87).
     *
     * @param mixed $configuredClass
     * @param string $defaultClass
     * @return string
     */
    public static function resolveServiceClass($configuredClass, $defaultClass)
    {
        if (!is_string($configuredClass)) {
            return $defaultClass;
        }
        $configuredClass = ltrim(trim($configuredClass), '\\');
        if ($configuredClass === '' || strcasecmp($configuredClass, $defaultClass) === 0) {
            return $defaultClass;
        }
        if (!is_subclass_of($configuredClass, $defaultClass)) {
            return $defaultClass;
        }
        $reflection = new \ReflectionClass($configuredClass);
        $constructor = $reflection->getConstructor();
        if (!$reflection->isInstantiable()
            || ($constructor !== null
                && (!$constructor->isPublic() || $constructor->getNumberOfRequiredParameters() > 2))
        ) {
            return $defaultClass;
        }

        return $reflection->getName();
    }

    /**
     * @return Fenom
     */
    public function getFenom()
    {
        // #205: only compile-directory failures degrade; genuine
        // initialization bugs in custom classes/handlers rethrow.
        $isCompileDirFailure = static function (\Throwable $e): bool {
            do {
                $failureMessage = $e->getMessage();
                if (stripos($failureMessage, 'not writable') !== false
                    || stripos($failureMessage, 'Cache directory') !== false
                ) {
                    return true;
                }
            } while ($e = $e->getPrevious());

            return false;
        };
        try {
            if (!$this->modx->services->has('fenom')) {
                // #82: same validation as the bootstrap factory.
                $class = self::resolveServiceClass(
                    $this->modx->getOption('pdotools_fenom_class', null, Fenom::class, true),
                    Fenom::class
                );
                $this->modx->services->add('fenom', new $class($this->modx, $this));
            }
            // The Fenom service is shared between snippet calls; keep its
            // compile directory in sync with the current per-call cachePath
            // (#44). setCompileDir() is idempotent for an unchanged path.
            $fenom = $this->modx->services->get('fenom');
        } catch (\Throwable $e) {
            if (!$isCompileDirFailure($e)) {
                throw $e;
            }
            // #205: a custom Fenom class (or the bootstrap factory
            // wrapping this one) can still throw on an unwritable
            // compile directory during construction. Degrade to the
            // wrapper with the historical under-core compile dir
            // instead of fataling the whole request.
            $this->warnOnce(
                'fenom-init:compile-dir',
                '[pdoTools] Fenom initialization failed (' . $e->getMessage()
                . '); retrying with the default compile directory'
            );
            $hadCachePath = array_key_exists('cachePath', $this->config);
            $previousCachePath = $this->config['cachePath'] ?? null;
            // '' resolves to the historical under-core 'file'
            // compile directory in Fenom::setCompileDir().
            $this->config['cachePath'] = '';
            try {
                $fenom = new Fenom($this->modx, $this);
            } catch (\Throwable $fallbackError) {
                throw $e;
            } finally {
                if ($hadCachePath) {
                    $this->config['cachePath'] = $previousCachePath;
                } else {
                    unset($this->config['cachePath']);
                }
            }
            $this->modx->services->add('fenom', $fenom);
        }
        $pathsChanged = false;
        // Compare stripped forms: the wrapper's no-arg getCompileDir()
        // returns the MODX-relative path, other Fenom classes return
        // the absolute one; normalizing both sides makes either work
        // (an empty cacheBase becomes 'file').
        $rawCachePath = rtrim((string)$this->config('cachePath'), '/');
        $cacheBase = trim(str_replace(MODX_CORE_PATH, '', $rawCachePath), '/');
        $compileDir = $cacheBase === '' ? 'file' : $cacheBase . '/file';
        $customized = method_exists($fenom, 'isCompileDirCustomized') && $fenom->isCompileDirCustomized();
        $currentCompileDir = method_exists($fenom, 'getCompileDir') ? $fenom->getCompileDir() : null;
        $currentStripped = $currentCompileDir !== null
            ? trim(str_replace(MODX_CORE_PATH, '', $currentCompileDir), '/')
            : null;
        $compileDirFailed = method_exists($fenom, 'isCompileDirFailed') && $fenom->isCompileDirFailed();
        if (!$customized && ($currentStripped !== $compileDir || $compileDirFailed)) {
            // #96: pass the absolute cachePath as given; the stripped
            // form above is only for comparison (and for the empty/
            // root cachePath fallback, which stays relative 'file').
            // #205: a failed switch keeps the previous directory and
            // must NOT mark paths changed — clearAllCompiles() on the
            // vendor default directory would wipe unrelated files.
            $directoryBefore = method_exists($fenom, 'getCompileDir') ? $fenom->getCompileDir(null) : null;
            try {
                $fenom->setCompileDir($cacheBase === '' ? $compileDir : $rawCachePath . '/file');
                $directoryAfter = method_exists($fenom, 'getCompileDir') ? $fenom->getCompileDir(null) : null;
                $pathsChanged = $directoryBefore !== $directoryAfter;
            } catch (\Throwable $e) {
                if (!$isCompileDirFailure($e)) {
                    throw $e;
                }
                // #205: a custom Fenom class may bypass the wrapper's
                // degradation; keep the previous compile directory.
                $this->warnOnce(
                    'fenom-compile-dir',
                    '[pdoTools] Fenom compile directory switch failed (' . $e->getMessage()
                    . '); keeping the previous compile directory'
                );
            }
        }
        // The file provider captures elementsPath in its constructor;
        // rebuild it too so @FILE chunks honour the per-call path on
        // every snippet call, not just the first one (#44). A custom
        // Fenom class may not register a 'file' provider at all —
        // getProvider() throws in that case, so guard it.
        try {
            $fileProvider = $fenom->getProvider('file');
        } catch (\Throwable $e) {
            $fileProvider = null;
        }
        if ($fileProvider instanceof File) {
            // #97: compare requested paths; the provider constructor
            // owns the missing-dir fallback (and its one-time warning).
            // The effective path is compared too, so a directory created
            // or removed since the provider was built also retargets it.
            $requestedElementsPath = (string)$this->config('elementsPath');
            $effectiveElementsPath = is_dir($requestedElementsPath)
                ? $requestedElementsPath
                : MODX_CORE_PATH . 'cache/';
            if ($fileProvider->getRequestedElementsPath() !== $requestedElementsPath
                || $fileProvider->getElementsPath() !== $effectiveElementsPath
            ) {
                $fenom->addProvider('file', new File($this->modx, $this));
                $pathsChanged = true;
            }
        }
        if ($pathsChanged && method_exists($fenom, 'clearAllCompiles')) {
            // Compiled templates from a previous path must not be reused.
            $fenom->clearAllCompiles();
        }

        return $fenom;
    }

    /**
     * Add new record to time log
     *
     * @param $message
     * @param null $delta
     */
    public function addTime($message, $delta = null)
    {
        $time = microtime(true);
        // #84: an explicit zero delta is a real value, not "unset":
        // only null means "compute from the previous entry". The
        // float cast keeps '' at 0 instead of a TypeError in round().
        if ($delta === null) {
            $delta = $time - $this->time;
        }

        $this->timings[] = [
            'time' => number_format(round((float)$delta, 7), 7),
            'message' => $message,
        ];
        $this->time = $time;
    }


    /**
     * Return timings log
     *
     * @param bool $string Return array or formatted string
     *
     * @return array|string
     */
    public function getTime($string = true)
    {
        // #83: totals are presentation, not log entries: append them
        // to a copy so repeated reads stay idempotent and addTime()
        // calls between reads land before fresh totals.
        $timings = $this->timings;
        $timings[] = [
            'time' => number_format(round(microtime(true) - $this->start, 7), 7),
            'message' => '<b>Total time</b>',
        ];
        $timings[] = [
            'time' => number_format(round((memory_get_usage(true)), 2), 0, ',', ' '),
            'message' => '<b>Memory usage</b>',
        ];

        if (!$string) {
            return $timings;
        }

        $res = '';
        foreach ($timings as $v) {
            $res .= $v['time'] . ': ' . $v['message'] . "\n";
        }

        return $res;
    }


    /**
     * Set data to cache
     *
     * @param string $name
     * @param mixed $object
     * @param string $type
     */
    public function setStore($name, $object, $type = 'data')
    {
        $this->store[$type][$name] = $object;
    }


    /**
     * Get data from cache
     *
     * @param string $name
     * @param string $type
     *
     * @return mixed|null
     */
    public function getStore($name, $type = 'data')
    {
        return $this->store[$type][$name] ?? null;
    }


    /**
     * Loads specified list of packages models
     */
    public function loadModels()
    {
        if (empty($this->config['loadModels'])) {
            return;
        }

        $time = microtime(true);
        $models = [];
        if (strpos(ltrim($this->config['loadModels']), '{') === 0) {
            $tmp = json_decode($this->config['loadModels'], true);
            foreach ($tmp as $k => $v) {
                if (!is_array($v)) {
                    $v = [
                        'path' => trim($v),
                    ];
                }
                $v = array_merge([
                    'path' => MODX_CORE_PATH . 'components/' . strtolower($k) . '/model/',
                    'prefix' => null,
                ], $v);
                if (strpos($v['path'], MODX_CORE_PATH) === false) {
                    $v['path'] = MODX_CORE_PATH . ltrim($v['path'], '/');
                }
                $models[$k] = $v;
            }
        } else {
            $tmp = array_map('trim', explode(',', $this->config['loadModels']));
            foreach ($tmp as $v) {
                $parts = explode(':', $v, 2);
                $models[$parts[0]] = [
                    'path' => MODX_CORE_PATH . 'components/' . strtolower($parts[0]) . '/model/',
                    'prefix' => count($parts) > 1 ? $parts[1] : null,
                ];
            }
        }

        if (!empty($models)) {
            foreach ($models as $k => $v) {
                $t = '/' . str_replace([MODX_BASE_PATH, MODX_CORE_PATH], '', $v['path']);
                if ($this->modx->addPackage(strtolower($k), $v['path'], $v['prefix'])) {
                    $this->addTime('Loaded model "' . $k . '" from "' . $t . '"', microtime(true) - $time);
                } else {
                    $this->addTime('Could not load model "' . $k . '" from "' . $t . '"', microtime(true) - $time);
                }
                $time = microtime(true);
            }
        }

        $this->config['loadModels'] = '';
    }


    /**
     * Transform array to placeholders
     *
     * @param array $array
     * @param string $plPrefix
     * @param string $prefix
     * @param string $suffix
     * @param bool $uncacheable
     *
     * @return array
     */
    public function makePlaceholders(
        array $array = [],
        $plPrefix = '',
        $prefix = '[[+',
        $suffix = ']]',
        $uncacheable = true
    ) {
        $result = ['pl' => [], 'vl' => []];

        $uncached_prefix = str_replace('[[', '[[!', $prefix);
        foreach ($array as $k => $v) {
            if (is_array($v)) {
                $result = array_merge_recursive($result,
                    $this->makePlaceholders($v, $plPrefix . $k . '.', $prefix, $suffix, $uncacheable));
            } else {
                $pl = $plPrefix . $k;
                $result['pl'][$pl] = $prefix . $pl . $suffix;
                $result['vl'][$pl] = $v;
                if ($uncacheable) {
                    $result['pl']['!' . $pl] = $uncached_prefix . $pl . $suffix;
                    $result['vl']['!' . $pl] = $v;
                }
            }
        }

        return $result;
    }


    /**
     * Process and return the output from a snippet
     *
     * @param string $name The name of the snippet.
     * @param array $properties An associative array of properties to pass them as snippet parameters.
     *
     * @return mixed The processed output of the Snippet.
     */
    public function runSnippet($name, array $properties = [])
    {
        $name = trim($name);
        /** @var array $data */
        if (!empty($name)) {
            $data = $this->_loadElement($name, 'modSnippet', $properties);
        }
        if (empty($data) || !($data['object'] instanceof modSnippet)) {
            $this->modx->log(MODX_LOG_LEVEL_ERROR, "[pdoTools] Could not load snippet \"{$name}\"");

            return false;
        }

        $snippet = $data['object'];
        $snippet->_cacheable = $data['cacheable'];
        $snippet->_processed = false;
        $snippet->_propertyString = '';
        $snippet->_tag = '';
        if ($data['cacheable'] && !$this->modx->getParser()->isProcessingUncacheable()) {
            $scripts = ['jscripts', 'sjscripts', 'loadedjscripts'];
            $regScriptsBefore = $regScriptsAfter = [];
            foreach ($scripts as $prop) {
                $regScriptsBefore[$prop] = count($this->modx->$prop);
            }
            $output = $snippet->process(array_merge($data['properties'], $properties));
            foreach ($scripts as $prop) {
                $regScriptsAfter[$prop] = count($this->modx->$prop);
            }
            if (!empty($this->modx->resource)) {
                if ($regScriptsBefore['loadedjscripts'] < $regScriptsAfter['loadedjscripts']) {
                    foreach ($scripts as $prop) {
                        if ($regScriptsBefore[$prop] != $regScriptsAfter[$prop]) {
                            $resProp = '_' . $prop;
                            foreach (array_slice($this->modx->{$prop}, $regScriptsBefore[$prop]) as $key => $value) {
                                if (!is_array($this->modx->resource->{$resProp})) {
                                    $this->modx->resource->{$resProp} = [];
                                }

                                if ($prop == 'loadedjscripts') {
                                    $this->modx->resource->{$resProp}[$key] = $value;
                                } else {
                                    array_push($this->modx->resource->{$resProp}, $value);
                                }
                            }
                        }
                    }
                }
            }

            return $output;
        }

        return $snippet->process(array_merge($data['properties'], $properties));
    }


    /**
     * Whether the content field may be selected and exposed: it is
     * needed with &includeContent on, when &useWeblinkUrl must
     * resolve a weblink target (#80), or when the caller explicitly
     * listed content in &select (#204).
     *
     * @return bool
     */
    public function shouldSelectContent()
    {
        return $this->contentExplicitlySelected
            || !(isset($this->config['includeContent'])
                && empty($this->config['includeContent'])
                && empty($this->config['useWeblinkUrl']));
    }


    /**
     * Remove the content field from a row unless &includeContent is on
     * (#80). content may still be selected to resolve a weblink target;
     * call this after [[+link]] has been computed. An explicit content
     * in the caller's &select counts as a request for the field and
     * keeps it (#204), restoring the pre-#80 workaround.
     *
     * @param array $row
     * @return array
     */
    public function hideContentUnlessIncluded(array $row)
    {
        if (!$this->contentExplicitlySelected
            && isset($this->config['includeContent'])
            && empty($this->config['includeContent'])
        ) {
            unset($row['content']);
        }

        return $row;
    }


    /**
     * Override the explicit-content latch (#204). Snippets that
     * substitute their own internal select list (pdoCrumbs,
     * pdoNeighbors) call this with false after setConfig() so the
     * internal list is not mistaken for a user request.
     *
     * @param bool $selected
     * @return $this
     */
    public function setContentExplicitlySelected($selected)
    {
        $this->contentExplicitlySelected = (bool)$selected;

        return $this;
    }


    /**
     * Whether a select definition explicitly exposes the content
     * column under the `content` key (#204). Handles the forms
     * Fetch accepts: CSV lists (plain, qualified `alias.content`,
     * backticked, `content AS alias`), `*`/`all`, JSON-string
     * definitions and arrays (alias => fields or plain lists).
     * Expression fields (functions) expose their full text as key,
     * so they do not count — except an explicit `AS content`.
     *
     * @param string|array|null $select Omitted reads the latched intent
     * @return bool
     */
    public function selectIncludesContent($select = null)
    {
        if (func_num_args() === 0) {
            // No-arg reads the latched intent, not the current
            // config['select'] (Fetch may have replaced it with the
            // internal auto-list by now); an explicit null argument
            // (e.g. a null element in an array select) is just false.
            return $this->contentExplicitlySelected;
        }
        if (is_array($select)) {
            foreach ($select as $fields) {
                if ($this->selectIncludesContent($fields)) {
                    return true;
                }
            }

            return false;
        }
        if (!is_string($select) && !is_numeric($select)) {
            return false;
        }
        $select = trim((string)$select);
        if ($select === '') {
            return false;
        }
        if ($select[0] === '{' || $select[0] === '[') {
            $decoded = json_decode($select, true);

            // Malformed JSON selects nothing in Fetch either: do
            // not fall through to the CSV scan.
            return is_array($decoded) ? $this->selectIncludesContent($decoded) : false;
        }
        if (strcasecmp($select, 'all') === 0) {
            return true;
        }
        foreach ($this->splitSelectList($select) as $token) {
            $token = trim($token);
            if ($token === '') {
                continue;
            }
            if ($token === '*' || preg_match('/(?:`?[\w]+`?\.)?\*$/', $token)) {
                return true;
            }
            $key = $this->selectFieldKey($token);
            if ($key !== null && strcasecmp($key, 'content') === 0) {
                return true;
            }
        }

        return false;
    }


    /**
     * Output key a single select fragment produces in fetched
     * rows: the AS alias when present, otherwise the trailing
     * column name for plain/qualified fields. Expressions without
     * AS produce their full text as key, so they have no short
     * key (null). Shared by the content latch (#204) and the PK
     * presence check in Fetch.
     *
     * @param string $field
     * @return string|null
     */
    protected function selectFieldKey($field)
    {
        $field = trim((string)$field);
        if (preg_match('/\bAS\s+`([^`]+)`\s*$/i', $field, $matches)) {
            return $matches[1];
        }
        if (preg_match('/\bAS\s+`?([\w]+)`?\s*$/i', $field, $matches)) {
            return $matches[1];
        }
        if (strpos($field, '(') === false
            && preg_match('/(?:`?[\w]+`?\.)?`?([\w]+)`?\s*$/', $field, $matches)
        ) {
            return $matches[1];
        }

        return null;
    }


    /**
     * Split a select list on top-level commas (commas inside
     * parentheses stay with their function field).
     *
     * @param string $fields
     * @return array<int, string>
     */
    protected function splitSelectList($fields)
    {
        $parts = [];
        $depth = 0;
        $current = '';
        $length = strlen($fields);
        for ($i = 0; $i < $length; $i++) {
            $char = $fields[$i];
            if ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth = max(0, $depth - 1);
            }
            if ($char === ',' && $depth === 0) {
                $parts[] = $current;
                $current = '';
                continue;
            }
            $current .= $char;
        }
        if (trim($current) !== '') {
            $parts[] = $current;
        }

        return $parts;
    }


    /**
     * Process and return the output from a Chunk by name.
     *
     * @param string $name The name of the chunk.
     * @param array $properties An associative array of properties to process the Chunk with,
     * treated as placeholders within the scope of the Element.
     * @param bool $fastMode If false, all MODX tags in chunk will be processed.
     *
     * @return mixed The processed output of the Chunk.
     */

    public function getChunk($name = '', array $properties = [], $fastMode = false)
    {
        $properties = $this->prepareRow($properties);
        $name = trim($name);

        /** @var array $data */
        if (!empty($name)) {
            $data = $this->_loadElement($name, 'modChunk', $properties);
        }
        if (empty($name) || empty($data) || !($data['object'] instanceof modElement)) {
            return !empty($properties)
                ? str_replace(['[', ']', '`'], ['&#91;', '&#93;', '&#96;'],
                    htmlentities(print_r($properties, true), ENT_QUOTES, 'UTF-8'))
                : '';
        }

        $properties = array_merge($data['properties'], $properties);
        $content = $this->config['useFenom']
            ? $this->getFenom()->process($data, $properties)
            : $data['content'];

        // Processing quick placeholders from <!--pdotools_...-->
        // comments (2.x parity, #45): a regular name inserts its
        // content when the property is non-empty (else clears the
        // placeholder); a '!name' inserts when the property is empty.
        if (!empty($data['placeholders']) && strpos($content, '[[') !== false) {
            $flat = $this->flattenArray($properties);
            $pl = $data['placeholders'];
            foreach ($pl as $k => $v) {
                if (($k[0] ?? '') === '!') {
                    if (empty($flat[substr($k, 1)])) {
                        $pl[substr($k, 1)] = $v;
                    }
                    unset($pl[$k]);
                } elseif (empty($flat[$k])) {
                    $pl[$k] = '';
                }
            }
            if (!empty($pl)) {
                $mpl = $this->makePlaceholders($pl);
                $content = str_replace($mpl['pl'], $mpl['vl'], $content);
            }
        }

        // Processing given placeholders
        if ((strpos($content, '[[') !== false) && !empty($properties)) {
            $pl = $this->makePlaceholders($properties);
            $content = str_replace($pl['pl'], $pl['vl'], $content);
        }

        // Processing other placeholders
        if (strpos($content, '[[') !== false) {
            if ($fastMode) {
                $content = $this->fastProcess($content, true);
            } else {
                /** @var modChunk $chunk */
                $chunk = $data['object'];
                $chunk->_cacheable = false;
                $chunk->_processed = false;
                $chunk->_content = '';

                $content = $chunk->process($properties, $content);
            }
        }

        return $content;
    }


    /**
     * Parse a chunk using an associative array of replacement variables.
     *
     * @param string $name The name of the chunk.
     * @param array $properties An array of properties to replace in the chunk.
     * @param string $prefix The placeholder prefix, defaults to [[+.
     * @param string $suffix The placeholder suffix, defaults to ]].
     *
     * @return string The processed chunk with the placeholders replaced.
     */
    public function parseChunk($name = '', array $properties = [], $prefix = '[[+', $suffix = ']]')
    {
        $properties = $this->prepareRow($properties);
        $name = trim($name);

        /** @var array $chunk */
        if (!empty($name)) {
            $chunk = $this->_loadElement($name, 'modChunk', $properties);
        }
        // #85: '0' is valid content; empty() would treat it as missing.
        if (empty($name) || (($chunk['content'] ?? '') === '')) {
            return !empty($properties)
                ? str_replace(['[', ']', '`'], ['&#91;', '&#93;', '&#96;'],
                    htmlentities(print_r($properties, true), ENT_QUOTES, 'UTF-8'))
                : '';
        }

        $properties = array_merge($chunk['properties'], $properties);
        $content = $this->config['useFenom']
            ? $this->getFenom()->process($chunk, $properties)
            : $chunk['content'];

        if (strpos($content, '[[') !== false) {
            $pl = $this->makePlaceholders($properties, '', $prefix, $suffix);
            $content = str_replace($pl['pl'], $pl['vl'], $content);
        }

        return $content;
    }


    /**
     * Fast processing of MODX tags.
     *
     * @param string $content
     * @param bool $processUncacheable
     *
     * @return mixed
     */
    public function fastProcess($content, $processUncacheable = true)
    {
        $matches = [];
        $this->modx->getParser()->collectElementTags($content, $matches);

        $unprocessed = $pl = $vl = [];
        foreach ($matches as $tag) {
            $tmp = $this->modx->getParser()->processTag($tag, $processUncacheable);

            if ($tmp === $tag[0]) {
                $unprocessed[] = $tmp;
            } else {
                $pl[] = $tag[0];
                $vl[] = $tmp;
            }
        }

        $content = str_replace($pl, $vl, $content);
        $content = str_replace($unprocessed, '', $content);

        return $content;
    }


    /**
     * Method for define name of a chunk serving as resource template
     * This algorithm taken from snippet getResources by opengeek
     *
     * @param array $properties Resource fields
     *
     * @return mixed
     */
    public function defineChunk(array $properties = [])
    {
        $idx = isset($properties['idx']) ? (int)$properties['idx'] : $this->idx++;
        $idx -= (int)$this->config['offset'];

        // #112: thresholds are compared in local numbering (global idx
        // minus offset), so the defaults derive from the effective base
        // idx rather than offset alone — otherwise tplFirst/tplLast never
        // match the first/last rendered row when offset or &first is set.
        $base = isset($this->config['idx']) && is_numeric($this->config['idx'])
            ? (int)$this->config['idx']
            : 1;
        $first = isset($this->config['first']) && is_numeric($this->config['first'])
            ? (int)$this->config['first']
            : $base;
        $last = isset($this->config['last']) && is_numeric($this->config['last'])
            ? (int)$this->config['last']
            : $base + $this->count - 1;

        $odd = !($idx & 1);
        $resourceTpl = '';
        if ($idx === $first && !empty($this->config['tplFirst'])) {
            $resourceTpl = $this->config['tplFirst'];
        } elseif ($idx === $last && !empty($this->config['tplLast'])) {
            $resourceTpl = $this->config['tplLast'];
        } elseif (!empty($this->config['tpl_' . $idx])) {
            $resourceTpl = $this->config['tpl_' . $idx];
        } elseif ($idx > 1) {
            $divisors = [];
            for ($i = $idx; $i > 1; $i--) {
                if (($idx % $i) === 0) {
                    $divisors[] = $i;
                }
            }
            if (!empty($divisors)) {
                foreach ($divisors as $divisor) {
                    if (!empty($this->config['tpl_n' . $divisor])) {
                        $resourceTpl = $this->config['tpl_n' . $divisor];
                        break;
                    }
                }
            }
        }

        if (empty($resourceTpl) && $odd && !empty($this->config['tplOdd'])) {
            $resourceTpl = $this->config['tplOdd'];
        } elseif (empty($resourceTpl) && !empty($this->config['tplCondition']) && !empty($this->config['conditionalTpls'])) {
            $conTpls = json_decode($this->config['conditionalTpls'], true);
            if (isset($properties[$this->config['tplCondition']])) {
                $subject = $properties[$this->config['tplCondition']];
                $tplOperator = !empty($this->config['tplOperator'])
                    ? strtolower($this->config['tplOperator'])
                    : '=';
                $tplCon = '';
                foreach ($conTpls as $operand => $conditionalTpl) {
                    switch ($tplOperator) {
                        case '!=':
                        case 'neq':
                        case 'not':
                        case 'isnot':
                        case 'isnt':
                        case 'unequal':
                        case 'notequal':
                            $tplCon = (($subject != $operand) ? $conditionalTpl : $tplCon);
                            break;
                        case '<':
                        case 'lt':
                        case 'less':
                        case 'lessthan':
                            $tplCon = (($subject < $operand) ? $conditionalTpl : $tplCon);
                            break;
                        case '>':
                        case 'gt':
                        case 'greater':
                        case 'greaterthan':
                            $tplCon = (($subject > $operand) ? $conditionalTpl : $tplCon);
                            break;
                        case '<=':
                        case 'lte':
                        case 'lessthanequals':
                        case 'lessthanorequalto':
                            $tplCon = (($subject <= $operand) ? $conditionalTpl : $tplCon);
                            break;
                        case '>=':
                        case 'gte':
                        case 'greaterthanequals':
                        case 'greaterthanequalto':
                            $tplCon = (($subject >= $operand) ? $conditionalTpl : $tplCon);
                            break;
                        case 'isempty':
                        case 'empty':
                            $tplCon = empty($subject) ? $conditionalTpl : $tplCon;
                            break;
                        case '!empty':
                        case 'notempty':
                        case 'isnotempty':
                            $tplCon = !empty($subject) && $subject != '' ? $conditionalTpl : $tplCon;
                            break;
                        case 'isnull':
                        case 'null':
                            $tplCon = $subject == null || strtolower($subject) == 'null'
                                ? $conditionalTpl
                                : $tplCon;
                            break;
                        case 'inarray':
                        case 'in_array':
                        case 'ia':
                            $operand = explode(',', $operand);
                            $tplCon = in_array($subject, $operand) ? $conditionalTpl : $tplCon;
                            break;
                        case 'between':
                        case 'range':
                        case '>=<':
                        case '><':
                            $operand = explode(',', $operand);
                            $tplCon = ($subject >= min($operand) && $subject <= max($operand))
                                ? $conditionalTpl
                                : $tplCon;
                            break;
                        case 'contains':
                            $tplCon = is_string($subject) &&
                                (strpos($subject, $operand) !== false ? $conditionalTpl : $tplCon);
                            break;
                        case '==':
                        case '=':
                        case 'eq':
                        case 'is':
                        case 'equal':
                        case 'equals':
                        case 'equalto':
                        default:
                            $tplCon = (($subject == $operand) ? $conditionalTpl : $tplCon);
                            break;
                    }
                }
            }
            if (!empty($tplCon)) {
                $resourceTpl = $tplCon;
            }
        }

        if (empty($resourceTpl) && !empty($this->config['tpl'])) {
            $resourceTpl = $this->config['tpl'];
        }

        return $resourceTpl;
    }


    /**
     * Loads and returns chunk by various methods.
     *
     * @param string $name Name or binding
     * @param string $type Type of element
     * @param array $row Current row with results being processed
     *
     * @return array|bool
     */
    protected function _loadElement($name, $type, $row = [])
    {
        $binding = $content = $propertySet = '';

        $name = trim($name);
        if (preg_match('#^!?@([A-Z]+)#', $name, $matches)) {
            $binding = $matches[1];
            $content = preg_replace('#^!?@' . $binding . '#', '', $name);
            $content = ltrim($content, ' :');
        }
        // Get property set
        if (!$binding && $pos = strpos($name, '@')) {
            $propertySet = substr($name, $pos + 1);
            $name = substr($name, 0, $pos);
        } elseif (in_array($binding, ['CHUNK', 'TEMPLATE', 'SNIPPET']) && $pos = strpos($content, '@')) {
            $propertySet = substr($content, $pos + 1);
            $content = substr($content, 0, $pos);
        }

        if ($type === 'modChunk' || $type === 'modTemplate') {
            // Replace inline tags in chunks
            $content = str_replace(['{{', '}}'], ['[[', ']]'], $content);

            // Change name for empty TEMPLATE binding so will be used template of given row
            if ($binding === 'TEMPLATE' && empty($content) && isset($row['template'])) {
                $name = '@TEMPLATE ' . $row['template'];
                $content = $row['template'];
            }
        }

        $cache_name = !empty($binding) && !in_array($binding, ['CHUNK', 'SNIPPET'])
            ? md5($name)
            : $name;
        if (strpos($cache_name, '!') === 0) {
            $cache_name = substr($cache_name, 1);
            $cacheable = false;
        } else {
            $cacheable = true;
        }
        // #100: an empty element name ('@CHUNK'/'@SNIPPET' without a
        // name recurse here with ''; '@TEMPLATE' only when the row
        // gives no template) has nothing to load; indexing it warned
        // on PHP 8, and a hypothetical empty-name row would pollute
        // the '' store key below. The md5() names above can never be
        // empty, so only plain names reach this guard.
        if ($cache_name === '') {
            $this->addTime('Could not load or create "' . $type . '" with name "' . $name . '".');

            return false;
        }
        // Load from cache
        $cache_key = !empty($propertySet)
            ? $cache_name . '@' . $propertySet
            : $cache_name;
        if ($element = $this->getStore($cache_key, $type)) {
            $element['cacheable'] = $cacheable && empty($binding);

            return $element;
        }

        $properties = [];
        $sourceFile = '';
        /** @var modElement $element */
        switch ($binding) {
            case 'CODE':
            case 'INLINE':
                $element = $this->modx->newObject($type, ['name' => $cache_name]);
                if ($element instanceof modScript) {
                    if (empty($this->config['useFenomPHP']) || empty($this->config['useFenomMODX'])) {
                        $this->addTime('Could not create inline "' . $type . '" because of system settings.');

                        return false;
                    }
                    /** @var modScript $element */
                    $element->_scriptName = $element->getScriptName() . $cache_name;
                }
                $element->setContent($content);
                $this->addTime('Created inline "' . $type . '" with name "' . $cache_name . '"');
                $cacheable = false;
                break;
            case 'FILE':
                // TODO: Сделать несколько путей.
                $path = $this->config['elementsPath'];
                $filename = $content;
                if (strpos($path, MODX_BASE_PATH) === false && strpos($path, './') === 0) {
                    $path = MODX_BASE_PATH . $path;
                }
                // #151: with filtering on, resolve the path instead of
                // stripping dots (the old regex mangled '../' anywhere
                // in the concatenated string). '..' segments staying
                // inside the elements path resolve normally; escapes
                // are refused like missing files below. Point
                // elementsPath (absolute path) at an outside-base
                // directory directly (plain file names keep
                // working), or pass &filterPath=0 to load beyond
                // the root.
                $path = $this->config['filterPath']
                    ? $this->resolveFilteredElementPath($path, $filename)
                    : $path . $filename;
                //$rel_path = str_replace([MODX_BASE_PATH, MODX_CORE_PATH], '', $path);
                if ($path === false || !file_exists($path)) {
                    $message = 'Could not find the element file "' . $content . '".';
                    $this->modx->log(MODX_LOG_LEVEL_ERROR, $message);
                    $this->addTime($message);

                    return false;
                }
                $fileExtension = pathinfo($path, PATHINFO_EXTENSION);
                if (!$this->isAllowedFileExtension($fileExtension, $type)) {
                    $message = 'File extension "' . $fileExtension . '" is not allowed for element type ' . $type . '!';
                    $this->modx->log(MODX_LOG_LEVEL_ERROR, $message);
                    $this->addTime($message);

                    return false;
                }
                $sourceFile = $path;
                // #99: '0' (and '') are valid file contents that PHP
                // treats as falsy; only a failed read (false) is missing.
                if (($content = file_get_contents($path)) !== false) {
                    $element = $this->modx->newObject($type, ['name' => $cache_name]);
                    $element->setContent($content);
                    $element->setProperties($properties);
                    if ($element instanceof modScript) {
                        /** @var modScript $element */
                        $element->_scriptName = $element->getScriptName() . $cache_name;
                    }
                    //$element->set('static', true);
                    //$element->set('static_file', $path);
                    $this->addTime('Created "' . $type . '" from file "' . $filename . '"');
                }
                $cacheable = false;
                break;
            case 'TEMPLATE':
                if ($type !== 'modSnippet') {
                    return $this->_loadElement($content, 'modTemplate', $row);
                }
                break;
            case 'CHUNK':
                if ($type === 'modChunk') {
                    return $this->_loadElement($content, 'modChunk', $row);
                }
                break;
            case 'SNIPPET':
                if ($type === 'modSnippet') {
                    return $this->_loadElement($content, 'modSnippet', $row);
                }
                break;
            default:
                $column = $type === 'modTemplate'
                    ? 'templatename'
                    : 'name';
                $c = filter_var($cache_name, FILTER_VALIDATE_INT) === false
                    ? [$column . ':=' => $cache_name]
                    : ['id:=' => $cache_name, 'OR:' . $column . ':=' => $cache_name];
                if ($element = $this->modx->getObject($type, $c)) {
                    $content = $element->getContent();
                    if (!empty($propertySet)) {
                        if ($tmp = $element->getPropertySet($propertySet)) {
                            $properties = $tmp;
                        }
                    } else {
                        $properties = $element->getProperties();
                    }
                    $this->addTime('Loaded "' . $type . '" with name "' . $cache_name . '"');
                }
        }

        if (!$element) {
            $this->addTime('Could not load or create "' . $type . '" with name "' . $name . '".');

            return false;
        }

        // Extract <!--pdotools_<name> <content>--> quick-placeholder
        // comments (2.x parity, #45): the comment is removed from the
        // content and its inner part is kept as a placeholder that
        // getChunk() substitutes conditionally on the properties.
        // Intentional deviations from 2.x: the prefix is preg_quote()d,
        // and an empty nestedChunkPrefix disables extraction entirely
        // instead of matching every HTML comment.
        $placeholders = [];
        $nestedChunkPrefix = (string)($this->config['nestedChunkPrefix'] ?? '');
        if (!($element instanceof modScript)
            && $nestedChunkPrefix !== ''
            && is_string($content)
            && strpos($content, '<!--' . $nestedChunkPrefix) !== false
        ) {
            $matches = [];
            if (preg_match_all(
                '#<!--' . preg_quote($nestedChunkPrefix, '#') . '(.*?)[\s|\n|\r\n](.*?)-->#s',
                $content,
                $matches
            )) {
                $src = [];
                foreach ($matches[1] as $k => $v) {
                    $src[] = $matches[0][$k];
                    $placeholders[$v] = $matches[2][$k];
                }
                if (!empty($src)) {
                    $content = str_replace($src, '', $content);
                }
            }
        }

        if ($sourceFile === '' && $element instanceof modElement && method_exists($element, 'isStatic') && $element->isStatic()) {
            $file = $element->getSourceFile();
            if (!empty($file)) {
                $sourceFile = $file;
            }
        }
        $elementName = $type === 'modTemplate'
            ? (string)$element->get('templatename')
            : (string)$element->get('name');

        $data = [
            'object' => $element,
            'content' => $content,
            'properties' => $properties,
            'name' => $cache_name,
            'id' => (int)$element->get('id'),
            'binding' => strtolower($type),
            'origin' => $binding,
            'cacheable' => $cacheable,
            'elementName' => $elementName,
            'sourceFile' => $sourceFile,
            'placeholders' => $placeholders,
        ];
        $this->setStore($cache_key, $data, $type);

        return $data;
    }

    /**
     * Builds a hierarchical tree from given array
     *
     * @param array $tmp Array with rows
     * @param string $id Name of primary key
     * @param string $parent Name of parent key
     * @param array $roots Allowed roots of nodes
     *
     * @return array
     */
    public function buildTree($tmp = [], $id = 'id', $parent = 'parent', array $roots = [])
    {
        $time = microtime(true);

        if (empty($id)) {
            $id = 'id';
        }
        if (empty($parent)) {
            $parent = 'parent';
        }

        if (count($tmp) === 1) {
            $row = current($tmp);
            $tree = [
                $row[$parent] => [
                    'children' => [
                        $row[$id] => $row,
                    ],
                ],
            ];
        } else {
            $rows = $tree = [];
            foreach ($tmp as $v) {
                $rows[$v[$id]] = $v;
            }

            foreach ($rows as $rid => &$row) {
                if (empty($row[$parent]) || (!isset($rows[$row[$parent]]) && in_array($rid, $roots))) {
                    $tree[$rid] = &$row;
                } else {
                    $rows[$row[$parent]]['children'][$rid] = &$row;
                }
            }
        }

        $this->addTime('Tree was built', microtime(true) - $time);

        return $tree;
    }


    /**
     * Prepares fetched rows and process template variables
     *
     * @param array $rows
     *
     * @return array
     */
    public function prepareRows(array $rows = [])
    {
        $time = microtime(true);
        $prepare = $process = $prepareTypes = [];
        $tvs = [];
        // #89: programmatic callers may pass prepare/process as arrays;
        // normalize to the CSV/'1' forms the checks below expect
        // (Fetch does this in normalizeIncludeTVList(), direct
        // CoreTools use does not go through Fetch).
        $normalizeMode = static function ($value) {
            if (!is_array($value)) {
                return $value;
            }
            $names = array_values(array_filter(array_map(
                static fn($v): string => is_scalar($v) ? trim((string)$v) : '',
                $value
            ), static fn($n): bool => $n !== '' && $n !== '0'));

            return $names === ['1'] ? '1' : implode(',', $names);
        };
        $prepareRaw = $normalizeMode($this->config['prepareTVs'] ?? '');
        $processRaw = $normalizeMode($this->config['processTVs'] ?? '');
        if (!empty($this->config['includeTVs']) && (!empty($prepareRaw) || !empty($processRaw))) {
            $tvs = array_map('trim', explode(',', $this->config['includeTVs']));
            $prepare = ($prepareRaw == 1)
                ? $tvs
                : array_map('trim', explode(',', $prepareRaw));
            $prepareTypes = array_map('trim',
                explode(',', $this->modx->getOption('manipulatable_url_tv_output_types', null, 'image,file')));
            $process = ($processRaw == 1)
                ? $tvs
                : array_map('trim', explode(',', $processRaw));

            $prepare = array_flip($prepare);
            $prepareTypes = array_flip($prepareTypes);
            $process = array_flip($process);
        } elseif (!empty($prepareRaw) || !empty($processRaw)) {
            // #89: preparation requested but nothing is included
            // (the '=1' form without includeTVs, or explicit lists on
            // the direct CoreTools path): say so in the timings log
            // instead of silently ignoring it. Visible only via
            // showLog, so default calls stay quiet in logs.
            $this->addTime('prepareTVs/processTVs ignored: includeTVs is empty');
        }

        foreach ($rows as & $row) {
            // Extract JSON fields
            if ($this->config['decodeJSON']) {
                foreach ($row as $k => $v) {
                    if (!empty($v) && is_string($v) && ($v[0] === '[' || $v[0] === '{')) {
                        $tmp = json_decode($v, true);
                        if (json_last_error() === JSON_ERROR_NONE) {
                            $row[$k] = $tmp;
                        }
                    }
                }
            }

            // Prepare and process TVs
            if (!empty($tvs)) {
                foreach ($tvs as $tv) {
                    if (!isset($process[$tv]) && !isset($prepare[$tv])) {
                        continue;
                    }

                    /** @var modTemplateVar $templateVar */
                    if (!$templateVar = $this->getStore($tv, 'tv')) {
                        if ($templateVar = $this->modx->getObject(modTemplateVar::class, ['name' => $tv])) {
                            $sourceCache = isset($prepareTypes[$templateVar->type])
                                ? $templateVar->getSourceCache($this->modx->context->get('key'))
                                : null;
                            $templateVar->set('sourceCache', $sourceCache);
                            $this->setStore($tv, $templateVar, 'tv');
                        } else {
                            $this->addTime('Could not process or prepare TV "' . $tv . '"');
                            continue;
                        }
                    }

                    $tvPrefix = !empty($this->config['tvPrefix']) ? trim($this->config['tvPrefix']) : '';
                    $key = $tvPrefix . $templateVar->name;
                    if (isset($process[$tv])) {
                        $row[$key] = $templateVar->renderOutput($row['id']);
                    } elseif (isset($prepare[$tv]) && is_string($row[$key]) && strpos($row[$key],
                            '://') === false && method_exists($templateVar, 'prepareOutput')
                    ) {
                        if (isset($templateVar->sourceCache) && $source = $templateVar->sourceCache) {
                            if ($source['class_key'] === modFileMediaSource::class) {
                                if (!empty($source['baseUrl']) && !empty($row[$key])) {
                                    $row[$key] = $source['baseUrl'] . $row[$key];
                                    if (isset($source['baseUrlRelative']) && !empty($source['baseUrlRelative'])) {
                                        $row[$key] = $this->modx->context->getOption('base_url', null,
                                                MODX_BASE_URL) . $row[$key];
                                    }
                                }
                            } else {
                                $row[$key] = $templateVar->prepareOutput($row[$key]);
                            }
                        }
                    }
                }
            }
        }

        if (!empty($tvs)) {
            $this->addTime('Prepared and processed TVs', microtime(true) - $time);
        }

        return $rows;
    }


    /**
     * Allow user to prepare single row by custom snippet before render chunk
     * This method was developed in cooperation with Agel_Nash
     *
     * @param array $row
     *
     * @return array
     */
    public function prepareRow(array $row = [])
    {
        if ($this->preparing) {
            return $row;
        }

        if (!empty($this->config['prepareSnippet'])) {
            $this->preparing = true;
            $name = trim($this->config['prepareSnippet']);

            array_walk_recursive($row, function (&$value) {
                $value = str_replace(
                    ['[', ']', '{', '}'],
                    ['*(*(*(*(*(*', '*)*)*)*)*)*', '~(~(~(~(~(~', '~)~)~)~)~)~'],
                    $value
                );
            });

            $tmp = $this->runSnippet($name, array_merge($this->config, [
                'pdoTools' => $this,
                'pdoFetch' => $this,
                'row' => $row,
            ]));

            if (!is_array($tmp)) {
                $tmp = ($tmp[0] == '[' || $tmp[0] == '{')
                    ? json_decode($tmp, true)
                    : unserialize($tmp);
            }

            if (!is_array($tmp)) {
                $this->addTime('Preparation snippet must return an array, instead of "' . gettype($tmp) . '"');
            } else {
                $row = array_merge($row, $tmp);
            }
            $this->preparing = false;

            array_walk_recursive($row, function (&$value) {
                $value = str_replace(
                    ['*(*(*(*(*(*', '*)*)*)*)*)*', '~(~(~(~(~(~', '~)~)~)~)~)~'],
                    ['[', ']', '{', '}'],
                    $value
                );
            });
        }

        return $row;
    }


    /**
     * Checks user permissions to view the results
     *
     * @param array $rows
     *
     * @return array
     */
    public function checkPermissions(array $rows = [])
    {
        $permissions = [];
        if (!empty($this->config['checkPermissions'])) {
            $tmp = array_map('trim', explode(',', $this->config['checkPermissions']));
            foreach ($tmp as $v) {
                $permissions[$v] = true;
            }
        } else {
            return $rows;
        }
        $total = !empty($this->config['totalVar'])
            ? (int) $this->modx->getPlaceholder($this->config['totalVar'])
            : 0;

        // The PK is defined by the class and need not be 'id' (#88).
        $pkRaw = $this->modx->getPK($this->config['class']);
        $pks = array_values(array_filter(
            is_array($pkRaw) ? $pkRaw : [$pkRaw],
            static fn($pk) => is_string($pk) && $pk !== ''
        ));

        foreach ($rows as $key => $row) {
            /** @var modAccessibleObject $object */
            $object = $this->modx->newObject($this->config['class']);
            $pkValues = [];
            $missingPk = empty($pks);
            if (is_array($row)) {
                // Hydrate from the row so findPolicy() sees every selected
                // field it may bind (not only the PK): modElement binds
                // 'category', modTemplateVar its own fields, etc. (#88).
                $object->fromArray($row);
                foreach ($pks as $pk) {
                    if (array_key_exists($pk, $row)) {
                        $pkValues[$pk] = $row[$pk];
                    } else {
                        foreach ($row as $rowKey => $rowValue) {
                            if (strcasecmp((string)$rowKey, $pk) === 0) {
                                $pkValues[$pk] = $rowValue;
                                continue 2;
                            }
                        }
                        $missingPk = true;
                    }
                }
            } elseif (count($pks) === 1) {
                // Scalar rows (return=ids shape) carry the PK directly.
                $pkValues[$pks[0]] = $row;
            } else {
                $missingPk = true;
            }
            foreach ($pkValues as $pk => $pkValue) {
                $object->_fields[$pk] = $pkValue;
            }
            if ($missingPk) {
                // Fail closed: without the PK the policy cannot be bound
                // and checkPolicy() would pass the row through (#88).
                unset($rows[$key]);
                $this->addTime($this->config['class'] . ' row was excluded from results, because its primary key is missing from the selected fields');
                $total = max(0, $total - 1);
                continue;
            }
            if ($object instanceof modAccessibleObject && !$object->checkPolicy($permissions)) {
                unset($rows[$key]);
                $this->addTime($this->config['class'] . ' #' . implode(',', $pkValues) . ' was excluded from results, because you do not have enough permissions');
                $total = max(0, $total - 1);
            }
        }

        $this->addTime('Checked for permissions "' . implode(',', array_keys($permissions)) . '"');
        if (!empty($this->config['totalVar']) && !empty($this->config['setTotal'])) {
            $this->modx->setPlaceholder($this->config['totalVar'], $total);
        }

        return $rows;
    }


    /**
     * Returns data from cache
     *
     * @param mixed $options
     *
     * @return mixed
     */
    public function getCache($options = [])
    {
        return $this->readCache($this->getCacheKey($options), $this->getCacheOptions($options));
    }

    /**
     * Read a cache entry by exact key, without a context suffix.
     * Used for Fenom compile dumps that are source-based, not request-based.
     *
     * @param string $key
     * @return mixed
     */
    public function getExactCache($key)
    {
        return $this->readCache($key, $this->getCacheOptions(['cacheKey' => $key]));
    }


    /**
     * Sets data to cache
     *
     * @param mixed $data
     * @param mixed $options
     *
     * @return string $cacheKey
     */
    public function setCache($data = [], $options = [])
    {
        return $this->writeCache($this->getCacheKey($options), $data, $this->getCacheOptions($options));
    }

    /**
     * Write a cache entry by exact key, without a context suffix.
     *
     * @param string $key
     * @param mixed $data
     * @return string
     */
    public function setExactCache($key, $data)
    {
        return $this->writeCache($key, $data, $this->getCacheOptions(['cacheKey' => $key]));
    }


    /**
     * @return bool
     */
    public function clearFileCache()
    {
        $count = 0;
        $dir = rtrim($this->config['cachePath'], '/') . '/file';
        if (is_dir($dir)) {
            $list = scandir($dir);
            foreach ($list as $file) {
                if ($file[0] === '.') {
                    continue;
                }
                if (is_file($dir . '/' . $file)) {
                    @unlink($dir . '/' . $file);
                    $count++;
                }
            }
        }

        return $count > 0;
    }


    /**
     * @param $id
     * @param array $options
     * @param array $args
     *
     * @return mixed|string
     */
    public function makeUrl($id, $options = [], $args = [])
    {
        $scheme = !empty($options['scheme'])
            ? $options['scheme']
            : $this->config['scheme'];
        if (strtolower($scheme) == 'uri' && !empty($options['uri'])) {
            $url = $options['uri'];
            if (!empty($args)) {
                if (is_array($args)) {
                    $args = rtrim(modX::toQueryString($args), '?&');
                }
                $url .= strpos($url, '?') !== false
                    ? '&'
                    : '?';
                $url .= ltrim(trim($args), '?&');
            }
        } else {
            if (!empty($options['context_key'])) {
                $context = $options['context_key'];
            } elseif (!empty($options['context'])) {
                $context = $options['context'];
            } else {
                $context = '';
            }
            if (strtolower($scheme) === 'uri') {
                $scheme = -1;
            }
            $url = $this->modx->makeUrl($id, $context, $args, $scheme, $options);
        }

        return $url;
    }


    /**
     * Returns array with options for cache
     *
     * @param $options
     *
     * @return array
     */
    protected function getCacheOptions($options = [])
    {
        if (empty($options)) {
            $options = $this->config;
        }

        $cacheOptions = [
            xPDO::OPT_CACHE_KEY => !empty($options['cache_key']) || !empty($options['cacheKey'])
                ? 'pdotools'
                : (!empty($this->modx->resource)
                    ? $this->modx->getOption('cache_resource_key', null, 'resource')
                    : 'pdotools'),

            xPDO::OPT_CACHE_HANDLER => !empty($options['cache_handler'])
                ? $options['cache_handler']
                : $this->modx->getOption('cache_resource_handler', null, 'xPDOFileCache'),

            xPDO::OPT_CACHE_EXPIRES => isset($options['cacheTime']) && $options['cacheTime'] !== ''
                ? (int)$options['cacheTime']
                : (int)$this->modx->getOption('cache_resource_expires', null, 0),
        ];

        return $cacheOptions;
    }


    /**
     * Log a warning once per registry key per process (per request
     * under FPM). Shared by warnDeprecatedAlias(), warnIgnoredParameter()
     * and one-off warnings that are not alias-shaped (e.g. unknown
     * Fetch return modes).
     *
     * @param string $key Deduplication key
     * @param string $message Full message to log
     */
    protected function warnOnce($key, $message)
    {
        if (isset(static::$warnOnceKeys[$key])) {
            return;
        }
        static::$warnOnceKeys[$key] = true;
        $this->modx->log(modX::LOG_LEVEL_WARN, $message);
        $this->addTime($message);
    }


    /**
     * Warn once per (context, name, detail) combination per process
     * (per request under FPM), for parameters that are silently
     * ignored in the current mode (#73). Different details (e.g.
     * different unreachable ancestor ids) warn separately. Message
     * lands in the timings log as well.
     *
     * @param string $name Parameter name as given by the caller
     * @param string $context Place label for the message
     * @param string $detail Why it is ignored / what happens instead
     */
    public function warnIgnoredParameter($name, $context, $detail = 'has no effect here; ignored')
    {
        $message = '[pdoTools] ' . $context . ': "' . $name . '" ' . $detail;
        $this->warnOnce('ignored:' . $context . ':' . $name . ':' . $detail, $message);
    }


    /**
     * Warn once per alias per process (per request under FPM) that a
     * deprecated parameter name was used (#49, pattern from the Fenom
     * '!' modifier warning #134). The message also lands in the
     * timings log shown by showLog.
     *
     * @param string $alias Deprecated name that was used
     * @param string $canonical Canonical name to use instead
     * @param string $context Optional place label for the message
     */
    public function warnDeprecatedAlias($alias, $canonical, $context = '')
    {
        $message = '[pdoTools] '
            . ($context !== '' ? $context . ': ' : '')
            . '"' . $alias . '" is a deprecated alias of "' . $canonical . '"; use "' . $canonical . '" instead';
        $this->warnOnce($alias, $message);
    }


    /**
     * Migrate a user-given deprecated cache_key option into the
     * canonical cacheKey (#49): when both spellings are given,
     * cache_key wins — exactly the precedence getCacheKey() applies —
     * so existing cache slots do not move. Warns once.
     *
     * @param array $options Options array, modified in place
     * @param string $context Warning message context
     */
    public function normalizeCacheKeyAlias(array &$options, $context = '')
    {
        if (empty($options['cache_key'])) {
            return;
        }
        $this->warnDeprecatedAlias('cache_key', 'cacheKey', $context);
        $options['cacheKey'] = $options['cache_key'];
        unset($options['cache_key']);
    }


    /**
     * Returns key for cache of specified options
     *
     * @var mixed $options
     *
     * @return string
     */
    protected function getCacheKey($options = [])
    {
        if (empty($options)) {
            $options = $this->config;
        }

        if (!empty($options['cache_key']) || !empty($options['cacheKey'])) {
            // #49: cache_key remains accepted (and still wins) for BC,
            // but cacheKey is the canonical spelling.
            $this->normalizeCacheKeyAlias($options, 'Cache key');
            $key = $options['cacheKey'];
        } else {
            $key = !empty($this->modx->resource)
                ? $this->modx->resource->getCacheKey()
                : '';
            if (is_array($options)) {
                $options['cache_user'] = isset($options['cache_user'])
                    ? (int)$options['cache_user']
                    : $this->modx->user->id;
            }
            $key .= '/' . sha1(serialize($options));
        }

        return CacheKey::withContext($key, $this->currentContextKey());
    }

    /**
     * @return string
     */
    protected function currentContextKey()
    {
        if (!is_object($this->modx->context) || empty($this->modx->context->key)) {
            return '';
        }

        return (string)$this->modx->context->key;
    }

    /**
     * @param string $cacheKey
     * @param array $cacheOptions
     * @return mixed
     */
    protected function readCache($cacheKey, array $cacheOptions)
    {
        $cached = '';
        if (!empty($cacheOptions) && !empty($cacheKey) && $this->modx->getCacheManager()) {
            if ($cached = $this->modx->cacheManager->get($cacheKey, $cacheOptions)) {
                $this->addTime('Retrieved data from cache "' . $cacheOptions[xPDO::OPT_CACHE_KEY] . '/' . $cacheKey . '"');
            } else {
                $this->addTime('No cached data for key "' . $cacheOptions[xPDO::OPT_CACHE_KEY] . '/' . $cacheKey . '"');
            }
        } else {
            $this->addTime('Could not check cached data for key "' . $cacheOptions[xPDO::OPT_CACHE_KEY] . '/' . $cacheKey . '"');
        }

        return $cached;
    }

    /**
     * @param string $cacheKey
     * @param mixed $data
     * @param array $cacheOptions
     * @return string
     */
    protected function writeCache($cacheKey, $data, array $cacheOptions)
    {
        if (!empty($cacheKey) && !empty($cacheOptions) && $this->modx->getCacheManager()) {
            $this->modx->cacheManager->set(
                $cacheKey,
                $data,
                $cacheOptions[xPDO::OPT_CACHE_EXPIRES],
                $cacheOptions
            );
            $this->addTime('Saved data to cache "' . $cacheOptions[xPDO::OPT_CACHE_KEY] . '/' . $cacheKey . '"');
        }

        return $cacheKey;
    }


    /**
     * Flatten array of placeholders with nested arrays
     *
     * @param array $array
     * @param string $plPrefix
     *
     * @return array
     */
    protected function flattenArray(array $array, $plPrefix = '')
    {
        $result = [];

        foreach ($array as $k => $v) {
            if (is_array($v)) {
                $result = array_merge($result, $this->flattenArray($v, $plPrefix . $k . '.'));
            } else {
                $result[$plPrefix . $k] = $v;
            }
        }

        return $result;
    }


    /**
     * Log Fenom modifier call
     *
     * @param $value
     * @param $filter
     * @param array $properties
     */
    public function debugParserModifier($value, $filter, $properties = [])
    {
        if (is_array($value)) {
            $value = trim(print_r($value, true));
        }
        if (!empty($properties)) {
            $properties = htmlentities(print_r($properties, true), ENT_QUOTES, 'UTF-8');
            $tag = '{' . $value . ' | ' . $filter . ' : ' . $properties . '}';
        } else {
            $tag = '{' . $value . ' | ' . $filter . '}';
        }

        $this->debugParser($tag);
    }


    /**
     * Log Fenom method call
     *
     * @param string $method
     * @param string $name
     * @param array $properties
     */
    public function debugParserMethod($method, $name, array $properties = [])
    {
        if (is_array($name)) {
            $name = trim(print_r($name, true));
        }
        if (!empty($properties)) {
            $properties = htmlentities(print_r($properties, true), ENT_QUOTES, 'UTF-8');
            $tag = '{$_modx->' . $method . '("' . $name . '", ' . $properties . ')}';
        } else {
            $tag = '{$_modx->' . $method . '("' . $name . '")}';
        }

        $this->debugParser($tag);
    }


    /**
     * Pass data to debugParser
     *
     * @param $tag
     */
    protected function debugParser($tag)
    {
        if ($this->modx->parser instanceof debugPdoParser) {
            /** @var debugPdoParser $parser */
            $parser = $this->modx->parser;
            $hash = sha1($tag);

            if (!isset($this->tags[$hash])) {
                $this->tags[$hash] = [
                    'queries' => $this->modx->executedQueries,
                    'queries_time' => $this->modx->queryTime,
                    'parse_time' => microtime(true),
                ];
            } else {
                $queries = $this->modx->executedQueries - $this->tags[$hash]['queries'];
                $queries_time = number_format(round($this->modx->queryTime - $this->tags[$hash]['queries_time'], 7), 7);
                $parse_time = number_format(round(microtime(true) - $this->tags[$hash]['parse_time'], 7), 7);
                if (!isset($parser->tags[$hash])) {
                    $parser->tags[$hash] = [
                        'tag' => $tag,
                        'attempts' => 1,
                        'queries' => $queries,
                        'queries_time' => $queries_time,
                        'parse_time' => $parse_time,
                    ];
                } else {
                    $parser->tags[$hash]['attempts'] += 1;
                    $parser->tags[$hash]['queries'] += $queries;
                    $parser->tags[$hash]['queries_time'] += $queries_time;
                    $parser->tags[$hash]['parse_time'] += $parse_time;
                }
                unset($this->tags[$hash]);
            }
        }
    }

    /**
     * Resolve an @FILE name inside the elements path (#151).
     *
     * With filterPath on, the file must live under the elements
     * path root itself: '..' segments that stay inside resolve
     * normally, escapes return false and are reported by the caller
     * exactly like a missing file.
     *
     * @param string $elementsPath
     * @param string $filename
     * @return string|false Resolved absolute path, or false when the
     *                      root or the file is missing, or the file
     *                      escapes the root
     */
    private function resolveFilteredElementPath($elementsPath, $filename)
    {
        $rootPath = realpath($elementsPath);
        if ($rootPath === false) {
            return false;
        }
        // The pre-#151 regex also normalized Windows separators.
        $resolvedPath = realpath($elementsPath . str_replace('\\', '/', $filename));
        if ($resolvedPath === false) {
            return false;
        }
        $rootPrefix = rtrim($rootPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

        return strpos($resolvedPath, $rootPrefix) === 0 ? $resolvedPath : false;
    }

    /**
     * @param string $extension
     * @param string $type
     * @return bool
     */
    private function isAllowedFileExtension($extension, $type = '')
    {
        switch ($type) {
            case 'modChunk':
                $result = in_array($extension, $this->config['chunkExtensions'], true);
                break;
            case 'modSnippet':
                $result = $extension === 'php';
                break;
            default:
                $result = false;
        }

        return $result;
    }
}
