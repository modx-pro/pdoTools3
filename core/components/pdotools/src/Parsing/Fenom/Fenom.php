<?php

namespace ModxPro\PdoTools\Parsing\Fenom;

use Fenom\Render;
use LogicException;
use ModxPro\PdoTools\CoreTools;
use ModxPro\PdoTools\Parsing\Fenom\Support\App;
use ModxPro\PdoTools\Parsing\Fenom\Providers\Chunk;
use ModxPro\PdoTools\Parsing\Fenom\Providers\File;
use ModxPro\PdoTools\Parsing\Fenom\Providers\Template;
use MODX\Revolution\modX;
use MODX\Revolution\modUser;
use MODX\Revolution\modResource;
use MODX\Revolution\modLexicon;
use xPDO\xPDO;

class Fenom extends \Fenom
{
    /** @var modX $modx */
    protected $modx;
    /** @var CoreTools $pdoTools */
    protected $pdoTools;
    /** @var string|null Last compile directory requested (upstream Fenom has no getter) */
    private $compileDir = null;
    /** @var bool Compile dir changed by a pdoToolsOnFenomInit handler (#44) */
    private $compileDirCustomized = false;
    /** @var array<string, bool> Chunk names whose compile error was already logged (#196) */
    private $compileErrorNotified = [];
    /** @var bool Compile directory is unavailable; process() degrades to raw content (#205) */
    private $compileDirFailed = false;
    /** @var array<string, bool> Compile-dir paths already reported (#205) */
    private $compileDirErrorNotified = [];

    /**
     * Fenom constructor.
     *
     * @param modX $modx
     * @param CoreTools $pdoTools
     */
    public function __construct(modX $modx, CoreTools $pdoTools)
    {
        $this->pdoTools = $pdoTools;
        $this->modx = $modx;

        $provider = new Chunk($modx, $pdoTools);

        parent::__construct($provider);

        // #96: an empty/root cachePath means the historical relative
        // 'file' under the core path, not the filesystem root.
        $initialCachePath = rtrim((string)$pdoTools->config('cachePath'), '/');
        $this->setCompileDir($initialCachePath === '' ? 'file' : $initialCachePath . '/file');
        $initialCompileDir = $this->compileDir;
        $this->addProvider('template', new Template($modx, $pdoTools));
        $this->addProvider('file', new File($modx, $pdoTools));

        $default_options = [
            'disable_cache' => !$pdoTools->config('useFenomCache'),
            'force_compile' => !$pdoTools->config('useFenomCache'),
            // Never inline {include} bodies into the outer template: an
            // inlined template shares the outer $.tpl, so $.tpl.name and
            // $.tpl.basename never reflect the included template (#17).
            // Users can re-enable it via pdotools_fenom_options.
            'force_include' => false,
            'auto_reload' => $pdoTools->config('useFenomCache'),
        ];
        $rawOptions = $modx->getOption('pdotools_fenom_options');
        if (is_string($rawOptions) && $rawOptions !== '' && ($options = json_decode($rawOptions, true))) {
            $options = array_merge($default_options, $options);
        } else {
            $options = $default_options;
        }
        if (!$pdoTools->config('useFenomPHP')) {
            $this->removeAccessor('php');
            $options['disable_native_funcs'] = true;
        }
        if ($pdoTools->config('useFenomSafeInput')) {
            foreach (SafeInput::ACCESSORS as $accessor) {
                // Must be a string callable: Fenom treats an array as accessor config
                $this->addAccessor($accessor, SafeInput::class . '::accessor');
            }
        }
        $this->setOptions($options);

        $this->_addDefaultModifiers();

        // #225: nested invokeEvent() replaces $modx->event, and current
        // MODX does not restore the outer event. A static plugin that
        // first loads while Fenom initializes would otherwise see
        // pdoToolsOnFenomInit instead of its own event name.
        $previousEvent = $this->modx->event;
        $previousEventClone = $this->modx->Event;
        try {
            $this->modx->invokeEvent(
                'pdoToolsOnFenomInit',
                [
                    'fenom' => $this,
                    'config' => $pdoTools->config(),
                ]
            );
        } finally {
            $this->modx->event = $previousEvent;
            $this->modx->Event = $previousEventClone;
        }
        // A handler that retargeted the compile dir wins over the
        // cachePath sync in CoreTools::getFenom() (#44 re-review).
        $this->compileDirCustomized = $this->compileDir !== $initialCompileDir;
    }

    /**
     * Parse content with Fenom syntax
     *
     * @param $chunk
     * @param array $properties
     * @return string
     */
    public function process($chunk, array $properties = [])
    {
        $content = is_array($chunk)
            ? trim($chunk['content'])
            : trim($chunk);
        if ($this->compileDirFailed) {
            // #205: no writable compile directory — degrade to raw
            // content like a compile error (#196), never fatal.
            // Fenom counts as unavailable here (as with useFenom off),
            // so comments are left alone (#218).
            return $content;
        }
        if (empty($this->pdoTools->config('useFenom'))) {
            return $content;
        }
        $fenomSyntax = $this->pdoTools->config('fenomSyntax');
        if (!preg_match($fenomSyntax, $content)) {
            // #218: comments are Fenom syntax of their own and are
            // never output, but the gate does not match `{*`. When the
            // content is not compiled (e.g. a chunk rendered by the
            // `chunk` modifier that contains only a comment), Fenom's
            // tokenizer never runs and the comment would leak
            // verbatim. Strip it here, with the same "up to the first
            // *}" lexing. Compiled content is left to Fenom itself.
            return $this->stripComments($content);
        }

        $name = '';
        if (is_array($chunk)) {
            if (!empty($chunk['binding'])) {
                $name = $chunk['binding'] . '/';
            }
            if (!empty($chunk['id'])) {
                $name .= $chunk['id'];
            } elseif (!empty($chunk['name'])) {
                $name .= $chunk['name'];
            } else {
                $name .= md5($content);
            }
        } else {
            $name = md5($content);
        }
        /** @var \Fenom\Template $tpl */
        $source = is_array($chunk) ? $chunk : [];
        if (!$tpl = $this->pdoTools->getStore($name, 'fenom')) {
            $useCache = !empty($this->pdoTools->config('useFenomCache'));
            $file = rtrim((string)$this->_compile_dir, '/') . '/' . $this->getCompileName($name);
            if ($useCache && is_file($file)) {
                // Named (DB) chunks can go stale: with AUTO_RELOAD on,
                // reuse the file only while it is not older than the
                // element. Content-addressed (md5) names never stale.
                $fresh = true;
                if (($this->getOptions() & \Fenom::AUTO_RELOAD)
                    && $name !== md5($content)
                ) {
                    try {
                        clearstatcache(true, $file);
                        if (!empty($source['sourceFile'])) {
                            // @FILE elements carry a synthetic md5 name, so
                            // the DB provider lookup below always misses;
                            // freshness comes from the source file itself.
                            $sourceFile = (string)$source['sourceFile'];
                            $fresh = is_file($sourceFile) && filemtime($file) >= filemtime($sourceFile);
                        } elseif (($slash = strpos($name, '/')) !== false) {
                            $binding = $source['binding'] ?? substr($name, 0, $slash);
                            $provider = $this->getProvider($binding === 'modtemplate' ? 'template' : null);
                            $fresh = filemtime($file) >= $provider->getLastModified(substr($name, $slash + 1));
                        }
                    } catch (\Throwable $e) {
                        $fresh = false;
                    }
                }
                if ($fresh) {
                    try {
                        // Compiled templates expect $fenom in scope (#116).
                        $fenom = $this;
                        $loaded = include $file;
                        if ($loaded instanceof Render) {
                            $tpl = $loaded;
                        }
                    } catch (\Throwable $e) {
                        // A torn/stale compile file must not fatal the
                        // request: drop it and recompile below.
                        @unlink($file);
                    }
                }
            }
            if (!$tpl) {
                $tpl = $this->_compileChunk($content, $name, $source);
                if ($tpl === null) {
                    // #196: raw content (uniformly with the runtime
                    // phase); drop any stale compile file so an
                    // outdated template cannot resurrect on later
                    // requests (e.g. with AUTO_RELOAD off).
                    // #218: comments are never output, not even in the
                    // degraded raw result.
                    @unlink($file);

                    return $this->stripComments($content);
                }
                if ($tpl && $useCache) {
                    // Atomic publish: concurrent first hits must never
                    // include a partially written compile file.
                    $tmpFile = $file . '.' . uniqid('', true) . '.tmp';
                    $written = @file_put_contents($tmpFile, $tpl->getTemplateCode()) !== false;
                    if (!$written || !@rename($tmpFile, $file)) {
                        @unlink($tmpFile);
                    }
                }
            }
            if ($tpl) {
                $this->pdoTools->setStore($name, $tpl, 'fenom');
            }
        }

        if ($tpl instanceof Render) {
            $properties['_modx'] = new App($this->modx, $this->pdoTools);
            $properties['_pls'] = $properties;

            // Add system objects
            if (!empty($this->pdoTools->config('useFenomMODX'))) {
                $properties['modx'] = $this->modx;
                // Deliberately the CoreTools instance, not $this (Fenom):
                // templates use {$pdoTools} as pdoTools, as in 2.x (#90).
                $properties['pdoTools'] = $this->pdoTools;
            }
            $obLevel = ob_get_level();
            try {
                $content = $tpl->fetch($properties);
            } catch (\Throwable $e) {
                // #196: Fenom cleans its output buffer only on
                // \Exception; an eval ParseError would leave the
                // buffer unbalanced and swallow the rest of the
                // page. Restore the level before degrading to raw.
                while (ob_get_level() > $obLevel) { ob_end_clean(); }
                $this->logFenomError($e, $name, $content, $source, 'runtime');
                // #218: comments are never output, not even in the
                // degraded raw result (same as the compile-error path).
                $content = $this->stripComments($content);
            }
        }

        return $content;
    }

    /**
     * Remove Fenom comment blocks `{* ... *}` (#218).
     *
     * For template text this matches Fenom's lexing: a comment runs
     * from `{*` up to the first `*}`. Deliberate limits: an unclosed
     * comment is left intact (Fenom would raise a compile error, but
     * content that is not compiled must not be mangled), and the scan
     * is not quote-aware, so a `{*` inside a tag argument can differ
     * from Fenom's tokenizer on templates that do not compile anyway
     * (compilable ones are handled by Fenom itself).
     *
     * @param string $content
     * @return string
     */
    protected function stripComments(string $content): string
    {
        $result = '';
        $offset = 0;
        while (($start = strpos($content, '{*', $offset)) !== false) {
            $end = strpos($content, '*}', $start);
            if ($end === false) {
                break;
            }
            $result .= substr($content, $offset, $start - $offset);
            $offset = $end + 2;
        }

        return $result . substr($content, $offset);
    }

    /**
     * Set compile directory.
     *
     * #205: never throws for an unwritable directory — the failure
     * is logged once per path, the previous compile directory is
     * kept, and process() degrades to raw content while
     * isCompileDirFailed() is true.
     *
     * @param string $dir directory to store compiled templates in
     */
    public function setCompileDir(string $dir): static
    {
        // #96: an absolute path (Unix or Windows drive) is used as
        // given (a cachePath outside MODX_CORE_PATH must not be rebuilt
        // under the core path); a relative path keeps the historical
        // under-core resolution.
        $dir = str_replace('\\', '/', $dir);
        if (str_starts_with($dir, '/') || preg_match('#^[A-Za-z]:/#', $dir)) {
            $path = rtrim($dir, '/') . '/';
        } else {
            $relative = trim($dir, '/');
            $path = MODX_CORE_PATH . ($relative === '' ? '' : $relative . '/');
        }
        if (!is_dir($path) && !@mkdir($path, 0777, true) && !is_dir($path)) {
            if (!isset($this->compileDirErrorNotified['mkdir:' . $path])) {
                $this->compileDirErrorNotified['mkdir:' . $path] = true;
                $this->modx->log(xPDO::LOG_LEVEL_ERROR, sprintf('Directory "%s" was not created', $path));
            }
        }

        try {
            $result = parent::setCompileDir($path);
        } catch (\LogicException $e) {
            // #205: an unwritable compile directory (e.g. an absolute
            // cachePath created by another user) must not fatal the
            // whole request. Log once per path and degrade:
            // process() returns raw content while this flag is set.
            $this->compileDirFailed = true;
            if (!isset($this->compileDirErrorNotified['throw:' . $path])) {
                $this->compileDirErrorNotified['throw:' . $path] = true;
                $message = '[pdoTools][Fenom] compile directory "' . $path . '" is not writable; '
                    . 'Fenom disabled for this request (' . $e->getMessage() . ')';
                $this->modx->log(modX::LOG_LEVEL_ERROR, $message);
                $this->pdoTools->addTime($message);
            }

            return $this;
        }
        $this->compileDirFailed = false;
        // Keep the stripped path for getCompileDir()/change detection;
        // computed from the resolved absolute path so outside-core
        // locations stay absolute-derived (just slash-trimmed).
        $this->compileDir = trim(str_replace(MODX_CORE_PATH, '', $path), '/');

        return $result;
    }

    /**
     * Directory currently used for compiled templates (#44).
     * Fenom 3.1.1 internal compile/load paths always call
     * getCompileDir($scm) with an explicit argument (null for the
     * default provider): those must get the parent's absolute path,
     * or native cache writes land relative to the process CWD.
     * External no-argument calls keep the historical stripped
     * MODX-relative form that CoreTools change detection compares
     * against; CoreTools::getFenom() now normalizes both sides, so
     * either form compares correctly there.
     */
    public function getCompileDir(?string $scm = null): string
    {
        if (func_num_args() === 0) {
            return $this->compileDir ?? parent::getCompileDir($scm);
        }

        return parent::getCompileDir($scm);
    }

    /**
     * Compiled template name with the file provider root mixed in
     * (#206). The vendor name hashes only "NAME:options", so a fresh
     * process created with a different elementsPath reused the
     * compiled file of the previous root (stale content when the
     * source mtimes matched). Per-root discriminator segments let
     * both roots coexist in the compile directory; in-process
     * provider resync (#44/#205) still flushes the memory store.
     */
    public function getCompileName(array|string $tpl, int $options = 0): string
    {
        $name = parent::getCompileName($tpl, $options);
        $root = $this->fileTemplateRoot($tpl);
        if ($root === null) {
            return $name;
        }
        $discriminator = hash('crc32b', $root);

        return substr($name, -4) === '.php'
            ? substr($name, 0, -4) . '.' . $discriminator . '.php'
            : $name . '.' . $discriminator;
    }

    /**
     * #206: vendor _load() throws "failed to store cache" when a
     * compiled file exists but is invalid (the source changed) and
     * no fresh compile was requested. Recompile instead of failing
     * the render; genuine compile/write failures keep throwing and
     * degrade in process() as before (#196).
     */
    protected function _load(array|string $template, int $opts, ?\Fenom\Template $compiled = null): Render
    {
        try {
            return parent::_load($template, $opts, $compiled);
        } catch (\Fenom\Error\CompileException $e) {
            if (stripos($e->getMessage(), 'failed to store cache') === false) {
                throw $e;
            }

            return $this->compile($template, true, $opts);
        }
    }

    /**
     * Effective elementsPath of the file provider for file:
     * templates, or null for other templates / missing provider.
     *
     * @param array|string $tpl
     * @return string|null
     */
    private function fileTemplateRoot($tpl)
    {
        $name = is_array($tpl) ? ($tpl[0] ?? null) : $tpl;
        if (!is_string($name) || strstr($name, ':', true) !== 'file') {
            return null;
        }
        try {
            $provider = $this->getProvider('file');
        } catch (\Throwable $e) {
            return null;
        }
        if (!$provider instanceof File) {
            return null;
        }
        $root = (string)$provider->getElementsPath();
        $realRoot = realpath($root);
        if ($realRoot !== false) {
            $root = $realRoot;
        }
        $root = rtrim($root, '/\\');

        return $root === '' ? null : $root;
    }

    /**
     * Whether a pdoToolsOnFenomInit handler changed the compile dir (#44).
     *
     * @return bool
     */
    public function isCompileDirCustomized()
    {
        return $this->compileDirCustomized;
    }

    /**
     * Whether the compile directory is unavailable and process()
     * degrades to raw content (#205).
     *
     * @return bool
     */
    public function isCompileDirFailed()
    {
        return $this->compileDirFailed;
    }

    /**
     * Compiles Fenom chunk
     *
     * @param $content
     * @param string $name
     * @param array $source Element/resource facts for error labels
     *
     * @return \Fenom\Template|null Null on compile error (#196):
     *         the caller then returns the raw content instead of an
     *         empty template, uniformly with the runtime phase.
     */
    protected function _compileChunk($content, $name = '', array $source = [])
    {
        if (empty($name)) {
            $name = md5($content);
        }
        try {
            $tpl = $this->getRawTemplate()->source($name, $content, false);
            $this->setTemplateBaseName($tpl, $name);
            $tpl->compile();
            $this->pdoTools->addTime('Compiled Fenom chunk with name "' . $name . '"');
        } catch (\Throwable $e) {
            // #196: log once per chunk per process (a broken chunk
            // rendered in a loop must not flood error.log).
            if (!isset($this->compileErrorNotified[$name])) {
                $this->compileErrorNotified[$name] = true;
                if ($this->modx->getOption('pdotools_fenom_save_on_errors')) {
                    // #92: section/key mirrored by the sourceDump path in logFenomError().
                    $this->pdoTools->setExactCache('error/' . $name, $content);
                }
                $this->logFenomError($e, $name, $content, $source, 'compile');
            }
            // #196: no empty-template fallback (it turned a compile
            // error into a white page / empty chunk). Returning null
            // makes process() yield the raw content, like the
            // runtime phase; the failure is deliberately not cached
            // (neither store nor compile file — process() also drops
            // a stale compile file), so the next request recompiles
            // instead of hiding the error behind a cached empty page.
            return null;
        }

        return $tpl;
    }

    /**
     * Fenom Template::source() sets only _name; _base_name is populated by
     * load() only, so $.tpl.basename stays at the 'runtime' default for
     * DB-compiled templates. Mirror load(): drop the provider prefix
     * before the first ':' if there is one. Must run before compile(),
     * because the compiled template code exports base_name verbatim.
     *
     * @param \Fenom\Template $tpl
     * @param string $name
     */
    protected function setTemplateBaseName($tpl, $name)
    {
        $baseName = $name;
        if (($pos = strpos($name, ':')) !== false) {
            $baseName = substr($name, $pos + 1);
        }
        $property = new \ReflectionProperty($tpl, '_base_name');
        // No setAccessible(): reflection ignores visibility since PHP 8.1,
        // and the call itself is deprecated since PHP 8.5.
        $property->setValue($tpl, $baseName);
    }

    /**
     * @param \Throwable $e
     * @param string $name
     * @param string $content
     * @param array $source
     * @param string $phase
     */
    protected function logFenomError(\Throwable $e, $name, $content, array $source, $phase)
    {
        $label = ErrorLog::label($source, $name);
        $extra = [
            'resource' => $this->currentResourceFacts(),
        ];
        $compiled = $this->compiledPathIfExists($name);
        if ($compiled !== '') {
            $extra['compiled'] = $compiled;
        }
        if ($phase === 'compile' && $this->modx->getOption('pdotools_fenom_save_on_errors')) {
            // #92: the dump is written via setExactCache() into the fixed
            // MODX cache section 'pdotools', NOT under the configurable
            // cachePath: report that location (default cache layout;
            // custom handlers/keys may differ).
            $extra['sourceDump'] = MODX_CORE_PATH . 'cache/pdotools/error/' . $name;
        }
        $message = ErrorLog::format($e, $name, $content, $label, $phase, $extra);
        $this->modx->log(modX::LOG_LEVEL_ERROR, $message);
        $this->pdoTools->addTime($message);
    }

    /**
     * Current page facts for a secondary log line (no template id).
     *
     * @return array
     */
    protected function currentResourceFacts()
    {
        $resource = $this->modx->resource;
        if (!is_object($resource) || !method_exists($resource, 'get')) {
            return [];
        }
        $id = (int)$resource->get('id');
        if ($id <= 0) {
            return [];
        }
        $uri = (string)$resource->get('uri');
        if ($uri === '') {
            $uri = (string)$resource->get('alias');
        }
        $facts = [
            'resourceId' => $id,
            'resourceUri' => $uri,
        ];
        if (is_object($this->modx->context) && method_exists($this->modx->context, 'get')) {
            $facts['resourceContext'] = (string)$this->modx->context->get('key');
        }

        return $facts;
    }

    /**
     * Absolute path to a compiled template file, if it exists.
     *
     * @param string $name
     * @return string
     */
    protected function compiledPathIfExists($name)
    {
        if ($name === '' || empty($this->_compile_dir)) {
            return '';
        }
        $file = rtrim((string)$this->_compile_dir, '/\\') . '/' . $this->getCompileName($name);
        if (!is_file($file)) {
            return '';
        }

        return $file;
    }


    /**
     * Add default modifiers
     */
    protected function _addDefaultModifiers()
    {
        $modx = $this->modx;
        $pdo = $this->pdoTools;
        $fenom = $this;
        $micro = new App($modx, $pdo);

        // PHP Functions
        $this->_allowed_funcs = array_merge(
            $this->_allowed_funcs,
            [
                'rand' => 1,
                'number_format' => 1,
                'array_merge' => 1,
            ]
        );

        $this->_modifiers = array_merge(
            $this->_modifiers,
            [
                'md5' => 'md5',
                'sha1' => 'sha1',
                'crc32' => 'crc32',
                'urldecode' => 'urldecode',
                'urlencode' => 'urlencode',
                'rawurldecode' => 'rawurldecode',
                'base64_decode' => 'base64_decode',
                'base64_encode' => 'base64_encode',
                'http_build_query' => 'http_build_query',
                'print_r' => 'print_r',
                'var_dump' => 'var_dump',
                'dump' => 'var_dump',
                'nl2br' => 'nl2br',
                'ellipsis' => 'Fenom\Modifier::truncate',
                'len' => 'Fenom\Modifier::length',
                'length' => 'Fenom\Modifier::length',
                'strlen' => 'Fenom\Modifier::length',
                'number_format' => 'number_format',
                'number' => 'number_format',
                'reset' => 'reset',
                'end' => 'end',

                // Casts
                'boolval' => 'boolval',
                'doubleval' => 'doubleval',
                'floatval' => 'floatval',
                'intval' => 'intval',
                'strval' => 'strval',
            ]
        );

        // String Modifiers

        $this->_modifiers['lower'] =
        $this->_modifiers['low'] =
        $this->_modifiers['lcase'] =
        $this->_modifiers['lowercase'] =
        $this->_modifiers['strtolower'] = function ($string, $enc = 'utf-8') {
            return function_exists('mb_strtolower')
                ? mb_strtolower($string, $enc)
                : strtolower($string);
        };

        $this->_modifiers['upper'] =
        $this->_modifiers['up'] =
        $this->_modifiers['ucase'] =
        $this->_modifiers['uppercase'] =
        $this->_modifiers['strtoupper'] = function ($string, $enc = 'utf-8') {
            return function_exists('mb_strtoupper')
                ? mb_strtoupper($string, $enc)
                : strtoupper($string);
        };

        $this->_modifiers['ucwords'] = function ($string, $enc = 'utf-8') {
            return function_exists('mb_convert_case')
                ? mb_convert_case($string, MB_CASE_TITLE, $enc)
                : ucwords($string);
        };

        $this->_modifiers['ucfirst'] = function ($string, $enc = 'utf-8') {
            return function_exists('mb_strtoupper')
                ? mb_strtoupper(mb_substr($string, 0, 1, $enc), $enc)
                . mb_strtolower(mb_substr($string, 1, null, $enc), $enc)
                : ucfirst($string);
        };

        $this->_modifiers['htmlent'] =
        $this->_modifiers['htmlentities'] = function ($string, $enc = 'utf-8') {
            return htmlentities($string, ENT_QUOTES, $enc);
        };

        $this->_modifiers['limit'] = function ($string, $limit = 100, $enc = 'utf-8') {
            $string = html_entity_decode($string, ENT_COMPAT, $enc);

            return function_exists('mb_substr')
                ? mb_substr($string, 0, $limit, $enc)
                : substr($string, 0, $limit);
        };

        $this->_modifiers['esc'] =
        $this->_modifiers['tag'] = function ($string) {
            $string = preg_replace('/&amp;(#[0-9]+|[a-z]+);/i', '&$1;', htmlspecialchars($string));

            return str_replace(
                ['[', ']', '`', '{', '}'],
                ['&#91;', '&#93;', '&#96;', '&#123;', '&#125;'],
                $string
            );
        };

        $this->_modifiers['notags'] =
        $this->_modifiers['striptags'] =
        $this->_modifiers['stripTags'] =
        $this->_modifiers['strip_tags'] = function ($string, $allowable_tags = null) {
            return strip_tags($string, $allowable_tags);
        };

        $this->_modifiers['stripmodxtags'] = function ($string) {
            return preg_replace("/\\[\\[([^\\[\\]]++|(?R))*?]]/s", '', $string);
        };

        $this->_modifiers['cdata'] = function ($string, $enc = 'utf-8') {
            if (function_exists('mb_strlen')) {
                $len = mb_strlen($string, $enc);
                if (mb_strpos($string, '[', 0, $enc) === 0) {
                    $string = ' ' . $string;
                }
                if (mb_strpos($string, ']', 0, $enc) === $len) {
                    $string = $string . ' ';
                }
            } else {
                $len = strlen($string);
                if (strpos($string, '[') === 0) {
                    $string = ' ' . $string;
                }
                if (strpos($string, ']') === $len) {
                    $string = $string . ' ';
                }
            }

            return "<![CDATA[{$string}]]>";
        };


        $this->_modifiers['reverse'] =
        $this->_modifiers['strrev'] = function ($string) {
            if (is_array($string)) {
                $string = array_reverse($string);
            } else {
                $ar = [];
                preg_match_all('/(\d+)?./us', $string, $ar);
                $string = join('', array_reverse($ar[0]));
            }

            return $string;
        };

        $this->_modifiers['wordwrap'] = function ($string, $width = null, $break = "<br />\n ") {
            if (!$width) {
                $width = 70;
            }

            return wordwrap($string, $width, $break, false);
        };

        $this->_modifiers['wordwrapcut'] = function ($string, $width = null, $break = "<br />\n ") {
            if (!$width) {
                $width = 70;
            }

            return wordwrap($string, $width, $break, true);
        };

        $this->_modifiers['fuzzydate'] = function ($date, $format = '%b %e') use ($modx) {
            $output = '&mdash;';

            if (!empty($date)) {
                /** @var modLexicon $lexicon */
                if ($lexicon = $modx->services->get('lexicon')) {
                    $lexicon->load('filters');
                }
                $time = !is_numeric($date)
                    ? strtotime($date)
                    : $date;
                $culture = $modx->getOption('culture', null, 'en');
                if ($time >= strtotime('today')) {
                    $output = $modx->lexicon('today_at', ['time' => CoreTools::formatDateTime('%I:%M %p', $time, $culture)]);
                } elseif ($time >= strtotime('yesterday')) {
                    $output = $modx->lexicon('yesterday_at', ['time' => CoreTools::formatDateTime('%I:%M %p', $time, $culture)]);
                } else {
                    $output = CoreTools::formatDateTime($format, $time, $culture);
                }
            }

            return $output;
        };

        // Conditional Operators

        $this->_modifiers['ismember'] =
        $this->_modifiers['memberof'] =
        $this->_modifiers['mo'] = function ($id, $groups = [], $matchAll = false) use ($modx, $pdo) {
            $pdo->debugParserModifier($id, 'ismember', $groups);
            if (is_string($groups)) {
                $groups = array_map('trim', explode(',', $groups));
            }

            /** @var $user modUser */
            if (empty($id)) {
                $id = $modx->user->get('id');
                $user = $modx->user;
            } else {
                $user = $modx->getObject(modUser::class, ['id' => (int)$id]);
            }
            $member = is_object($user) ? $user->isMember($groups, $matchAll) : false;
            $pdo->debugParserModifier($id, 'ismember', $groups);

            return $member;
        };

        $this->_modifiers['isloggedin'] = function ($ctx = null) use ($modx) {
            if (empty($ctx)) {
                $ctx = $modx->context->get('key');
            }

            return $modx->user->isAuthenticated($ctx);
        };

        $this->_modifiers['isnotloggedin'] = function ($ctx = null) use ($modx) {
            if (empty($ctx)) {
                $ctx = $modx->context->get('key');
            }

            return !$modx->user->isAuthenticated($ctx);
        };

        // Custom modifiers

        $this->_modifiers['declension'] =
        $this->_modifiers['decl'] = function ($amount, $variants, $number = false, $delimiter = '|') use ($modx) {
            $variants = explode($delimiter, $variants);
            if (count($variants) < 2) {
                $variants = array_fill(0, 3, $variants[0]);
            } elseif (count($variants) < 3) {
                $variants[2] = $variants[1];
            }
            $modulusOneHundred = $amount % 100;
            switch ($amount % 10) {
                case 1:
                    $text = $modulusOneHundred === 11
                        ? $variants[2]
                        : $variants[0];
                    break;
                case 2:
                case 3:
                case 4:
                    $text = ($modulusOneHundred > 10) && ($modulusOneHundred < 20)
                        ? $variants[2]
                        : $variants[1];
                    break;
                default:
                    $text = $variants[2];
            }

            return $number
                ? $amount . ' ' . $text
                : $text;
        };

        // MODX Functions

        $this->_modifiers['url'] = function ($id, $options = [], $args = []) use ($pdo) {
            $properties = array_merge($options, $args);
            $pdo->debugParserModifier($id, 'url', $properties);
            $url = $pdo->makeUrl($id, $options, $args);
            $pdo->debugParserModifier($id, 'url', $properties);

            return $url;
        };

        $this->_modifiers['lexicon'] = function ($key, $params = [], $language = '') use ($modx) {
            return $modx->lexicon($key, $params, $language);
        };

        $this->_modifiers['user'] =
        $this->_modifiers['userinfo'] = function ($id, $field = 'username') use ($modx, $pdo) {
            $pdo->debugParserModifier($id, 'user', $field);
            if (empty($id)) {
                $id = $modx->user->get('id');
            }
            $output = '';
            /** @var modUser $user */
            if ($user = $modx->getObjectGraph(modUser::class, '{"Profile":{}}', $id)) {
                $data = array_merge($user->toArray(), $user->Profile->toArray());
                unset($data['cachepwd'], $data['salt'], $data['sessionid'], $data['password'], $data['session_stale'], $data['remote_key'], $data['remote_data'], $data['hash_class']);

                if (strpos($field, 'extended.') === 0 && isset($data['extended'][substr($field, 9)])) {
                    $output = $data['extended'][substr($field, 9)];
                } elseif (strpos($field, 'remote_data.') === 0 && isset($data['remote_data'][substr($field, 12)])) {
                    $output = $data['remote_data'][substr($field, 12)];
                } elseif (isset($data[$field])) {
                    $output = $data[$field];
                }
            }
            $pdo->debugParserModifier($id, 'user', $field);

            return $output;
        };

        $this->_modifiers['resource'] = function ($id, $field = null) use ($pdo, $modx, $fenom) {
            $pdo->debugParserModifier($id, 'resource');
            /** @var modResource $resource */
            if (empty($id)) {
                $resource = $modx->resource;
            } elseif (!is_numeric($id)) {
                $field = $id;
                $resource = $modx->resource;
            } elseif (!$resource = $pdo->getStore($id, 'resource')) {
                $resource = $modx->getObject(modResource::class, ['id' => (int)$id]);
                $pdo->setStore($id, $resource, 'resource');
            }

            $output = '';
            if (!empty($resource)) {
                if (!empty($field)) {
                    if (strtolower($field) === 'content') {
                        $output = $resource->getContent();
                    } else {
                        $output = $resource->get($field);
                        if (is_null($output)) {
                            $output = $resource->getTVValue(preg_replace('#^tv\.#i', '', $field));
                        }
                    }
                } else {
                    $output = $resource->toArray();
                }
            }
            $pdo->debugParserModifier($id, 'resource');

            return $output;
        };

        // #134: a leading '!' in a Fenom modifier name mimics the
        // uncacheable MODX tag syntax, but deferred execution is
        // impossible inside a Fenom render — warn instead of letting
        // the template author rely on a guarantee that does not exist.
        // Internal runSnippet('!...') calls bypass these modifiers.
        // Detection mirrors _loadElement(): surrounding whitespace and
        // an optional binding prefix (@SNIPPET/@CHUNK ...) are ignored.
        // Each distinct name warns once per request (loop renders of
        // the same call must not flood the log).
        $warnedBang = [];
        $warnBangPrefix = static function ($name, $modifier) use ($modx, $pdo, &$warnedBang): void {
            if (!is_string($name)) {
                return;
            }
            $check = trim($name);
            $check = preg_replace('/^@\w+\s*:?\s*/', '', $check) ?? $check;
            if (strpos($check, '!') !== 0) {
                return;
            }
            $key = $modifier . ':' . $check;
            if (isset($warnedBang[$key])) {
                return;
            }
            $warnedBang[$key] = true;
            $cleanName = str_replace(["\r", "\n"], ' ', $check);
            $hint = $modifier === 'chunk'
                ? 'use an uncacheable [[!$chunk]] tag outside Fenom, or an uncacheable resource'
                : 'use an uncacheable [[!...]] tag or an uncacheable resource instead';
            $message = "[pdoTools] Fenom modifier '{$modifier}': leading '!' in '{$cleanName}' does not make the call uncacheable in Fenom (the template runs inline and its output is cached with the resource); {$hint}.";
            $modx->log(modX::LOG_LEVEL_WARN, $message);
            $pdo->addTime($message);
        };

        $this->_modifiers['snippet'] = function ($name, $params = []) use ($pdo, $warnBangPrefix) {
            $warnBangPrefix($name, 'snippet');
            $pdo->debugParserModifier($name, 'snippet', $params);
            $result = $pdo->runSnippet($name, $params);
            $pdo->debugParserModifier($name, 'snippet', $params);

            return $result;
        };

        $this->_modifiers['chunk'] = function ($name, $params = []) use ($pdo, $warnBangPrefix) {
            $warnBangPrefix($name, 'chunk');
            $pdo->debugParserModifier($name, 'chunk', $params);
            $result = $pdo->getChunk($name, $params);
            $pdo->debugParserModifier($name, 'chunk', $params);

            return $result;
        };

        // Developer Functions

        $this->_modifiers['print'] = function ($var, $wrap = true) use ($fenom) {
            $output = print_r($var, true);
            $output = $fenom->_modifiers['esc']($output);
            if ($wrap) {
                $output = '<pre>' . $output . '</pre>';
            }

            return $output;
        };

        $this->_modifiers['setPlaceholder'] =
        $this->_modifiers['toPlaceholder'] = function ($value, $key) use ($modx) {
            $modx->toPlaceholder($key, $value);
        };

        $this->_modifiers['placeholder'] =
        $this->_modifiers['fromPlaceholder'] = function ($key) use ($modx) {
            return $modx->getPlaceholder($key);
        };

        $this->_modifiers['cssToHead'] = function ($string, $media = null) use ($micro) {
            $micro->regClientCSS($string, $media);
        };

        $this->_modifiers['htmlToHead'] = function ($string) use ($micro) {
            $micro->regClientStartupHTMLBlock($string);
        };

        $this->_modifiers['htmlToBottom'] = function ($string) use ($micro) {
            $micro->regClientHTMLBlock($string);
        };

        $this->_modifiers['jsToHead'] = function ($string, $plaintext = false) use ($micro) {
            $micro->regClientStartupScript($string, $plaintext);
        };

        $this->_modifiers['jsToBottom'] = function ($string, $plaintext = false) use ($micro) {
            $micro->regClientScript($string, $plaintext);
        };

        $this->_modifiers['json_encode'] =
        $this->_modifiers['toJSON'] = function ($array, $options = 0, $depth = 512) use ($modx) {
            return PHP_VERSION_ID < 50500
                ? json_encode($array, $options)
                : json_encode($array, $options, $depth);
        };

        $this->_modifiers['json_decode'] =
        $this->_modifiers['fromJSON'] = function ($string, $assoc = true, $depth = 512, $options = 0) use ($modx) {
            return PHP_VERSION_ID < 50400
                ? json_decode($string, $assoc, $depth)
                : json_decode($string, $assoc, $depth, $options);
        };

        $this->_modifiers['getOption'] =
        $this->_modifiers['option'] =
        $this->_modifiers['config'] = function ($key) use ($modx) {
            return $modx->getOption($key);
        };


        // PCRE Modifiers
        // Took from https://github.com/jasny/twig-extensions/blob/master/src/Jasny/Twig/PcreExtension.php

        $this->_modifiers['preg_quote'] = function ($value, $delimiter = '/') {
            return preg_quote($value, $delimiter);
        };

        $this->_modifiers['preg_match'] = function ($value, $pattern) {
            return preg_match($pattern, $value);
        };

        // fnmatch(): Fenom passes the value first, PHP expects the pattern first.
        // 'match' is an alias kept for compatibility with Fenom\Modifier::match().
        $this->_modifiers['fnmatch'] =
        $this->_modifiers['match'] = function ($value, $pattern) {
            return fnmatch((string)$pattern, (string)$value);
        };

        // Since PHP 8.0 'match' is a reserved token (T_MATCH) and the Fenom
        // tokenizer does not classify it as a name, '|match:' in a template
        // fails to compile ("Unexpected token 'match'", issue #19). Teach the
        // tokenizer to treat T_MATCH as a string token like other keywords.
        if (defined('T_MATCH') && !isset(\Fenom\Tokenizer::$macros[\Fenom\Tokenizer::MACRO_STRING][T_MATCH])) {
            \Fenom\Tokenizer::$macros[\Fenom\Tokenizer::MACRO_STRING][T_MATCH] = 1;
        }

        $this->_modifiers['preg_get'] = function ($value, $pattern, $group = 0) {
            if (!preg_match($pattern, $value, $matches)) {
                return null;
            }

            return $matches[$group] ?? null;
        };

        $this->_modifiers['preg_get_all'] = function ($value, $pattern, $group = 0) {
            if (!preg_match_all($pattern, $value, $matches, PREG_PATTERN_ORDER)) {
                return [];
            }

            return $matches[$group] ?? [];
        };

        $this->_modifiers['preg_grep'] = function ($value, $pattern, $flags = '') {
            if (is_string($flags)) {
                $flags = $flags === 'invert'
                    ? PREG_GREP_INVERT
                    : 0;
            }

            return preg_grep($pattern, $value, $flags);
        };

        $this->_modifiers['preg_replace'] = function ($value, $pattern, $replacement = '', $limit = -1) use ($fenom) {
            return preg_replace($pattern, $replacement, $value, $limit);
        };

        $this->_modifiers['preg_filter'] = function ($value, $pattern, $replacement = '', $limit = -1) use ($fenom) {
            return preg_filter($pattern, $replacement, $value, $limit);
        };

        $this->_modifiers['preg_split'] = function ($value, $pattern) use ($fenom) {
            return preg_split($pattern, $value);
        };

        // {cache 'name' lifetime=3600}...{/cache} — memoize the block
        // output in the MODX cache under
        // 'fenomcache/<md5(context key)>/<name>' (#216, 2.x parity),
        // so the same block name cannot serve another context. Names
        // are static string literals: an internal '/' is allowed;
        // backslashes, control characters and empty/'.'/'..' segments
        // (also the trailing-dot/space forms Win32 normalizes to them)
        // are rejected. A cache hit is checked with === false/null
        // (xPDO providers return null on miss), so empty and '0'
        // contents are cached correctly too. get()/set() are
        // fail-open: a broken cache must not break the page.
        // WARNING: lifetime 0 = never expires by default and the key
        // is scoped only by the request context: the fragment must be
        // language- and user-neutral (a language switch inside one
        // context, or a cross-context listing, still shares a bucket).
        $this->addBlockCompiler(
            'cache',
            static function ($tokens, $scope) {
                $name = false;
                $scope->tpl->parsePlainArg($tokens, $name);
                $params = ['lifetime' => 0];
                $params = $scope->tpl->parseParams($tokens, $params);
                if (isset($params[0])) {
                    $params['lifetime'] = $params[0];
                }

                if ($name === false || $name === ''
                    || preg_match('#\\\\#', $name)
                    || preg_match('/[\x00-\x1F\x7F]/', $name)
                ) {
                    throw new \RuntimeException('Invalid cache name');
                }
                // The key doubles as a cache file path: no empty, '.'
                // or '..' segments, also after Win32 strips trailing
                // dots/spaces ('.. ' normalizes to '..').
                foreach (explode('/', $name) as $segment) {
                    $segment = rtrim($segment, ' .');
                    if ($segment === '' || $segment === '..') {
                        throw new \RuntimeException('Invalid cache name');
                    }
                }

                // Emit the validated name as a PHP literal instead of
                // the raw template token, so escape sequences in the
                // token cannot smuggle separators into the runtime key.
                $scope['name'] = $scope->tpl->tmpVar();
                $scope['params'] = $params;
                $scope['var'] = $scope->tpl->tmpVar();
                $scope['context'] = $scope->tpl->tmpVar();
                $nameLiteral = var_export('/' . $name, true);

                // The context key is hashed: it comes from the DB and
                // may contain path separators, which must not shape
                // the cache path.
                return "{$scope['context']} = md5((string)\$var[\"_modx\"]->getContextKey());\n"
                    . "{$scope['name']} = 'fenomcache/' . {$scope['context']} . {$nameLiteral};\n"
                    . "{$scope['var']} = null;\n"
                    . "try {\n"
                    . "{$scope['var']} = \$var[\"_modx\"]->cacheManager->get({$scope['name']});\n"
                    . "} catch (\\Throwable \$e) {\n"
                    . "}\n"
                    . "if ({$scope['var']} === false || {$scope['var']} === null) {\n"
                    . "ob_start();\n"
                    . "try {\n";
            },
            static function ($tokens, $scope) {
                return "} catch (\\Throwable \$e) { ob_end_clean(); throw \$e; }\n"
                    . "{$scope['var']} = ob_get_clean();\n"
                    . "try {\n"
                    . "\$var[\"_modx\"]->cacheManager->set({$scope['name']}, {$scope['var']}, (int){$scope['params']['lifetime']});\n"
                    . "} catch (\\Throwable \$e) {\n"
                    . "}\n"
                    . "}\n"
                    . "echo {$scope['var']};\n";
            }
        );

    }


    /**
     * Resolve a modifier: registered / allowed first, then a MODX snippet of the same name.
     *
     * Do not delegate to parent::getModifier() for unknown names: in
     * Fenom 3.1.1 _loadModifier() must return ?string (a file path), so
     * a snippet Closure cannot come from that path; compiled templates
     * also invoke getModifier($name) with a null template at runtime.
     */
    public function getModifier(string $modifier, ?\Fenom\Template $template = null): ?callable
    {
        if (isset($this->_modifiers[$modifier])) {
            return $this->_modifiers[$modifier];
        }
        if ($this->isAllowedFunction($modifier)) {
            return $modifier;
        }

        $pdo = $this->pdoTools;

        return $this->_modifiers[$modifier] = function ($input, $options = null) use ($modifier, $pdo) {
            $pdo->debugParserModifier($input, $modifier, $options);
            $result = $pdo->runSnippet($modifier, [
                'input' => $input,
                'options' => $options,
                'pdoTools' => $pdo,
            ]);
            $pdo->debugParserModifier($input, $modifier, $options);

            return $result === false
                ? $input
                : $result;
        };
    }
}
