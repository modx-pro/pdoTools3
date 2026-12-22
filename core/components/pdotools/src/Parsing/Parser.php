<?php

namespace ModxPro\PdoTools\Parsing;

use xPDO\xPDO;
use MODX\Revolution\modX;
use ModxPro\PdoTools\CoreTools;
use MODX\Revolution\modResource;
use MODX\Revolution\modParser;
use ModxPro\PdoTools\Parsing\Fenom\Fenom;


class Parser extends modParser
{
    /** @var modX $modx */
    public $modx;
    /** @var CoreTools $pdoTools */
    protected $pdoTools;
    /**  @var array */
    public $ignores = [];
    /** @var int Nesting depth of processElementTags() calls (#203) */
    private $fenomPagePassDepth = 0;

    /**
     * @param modX $modx
     * @param CoreTools $pdoTools
     */
    public function __construct(modX $modx, CoreTools $pdoTools)
    {
        parent::__construct($modx);

        $this->modx = $modx;
        $this->pdoTools = $pdoTools;
    }


    /**
     * Trying to process MODX pages with Fenom template engine
     *
     * @param string $parentTag
     * @param string $content
     * @param bool $processUncacheable
     * @param bool $removeUnprocessed
     * @param string $prefix
     * @param string $suffix
     * @param array $tokens
     * @param int $depth
     *
     * @return int
     */
    public function processElementTags(
        $parentTag,
        & $content,
        $processUncacheable = false,
        $removeUnprocessed = false,
        $prefix = "[[",
        $suffix = "]]",
        $tokens = array(),
        $depth = 0
    ) {
        $fenomPassConditions = is_string($content) && $processUncacheable
            && !empty($this->pdoTools->config('useFenomParser'));
        // #203: the parent parser re-enters this method for inner
        // tag content (without the [[ ]] wrapper), where a second
        // Fenom pass would consume {$...} from tag parameters that
        // masking no longer covers. The page pass therefore runs
        // only on the outermost call.
        $runFenomPass = $fenomPassConditions && $this->fenomPagePassDepth === 0;
        $maskedTags = [];
        if ($fenomPassConditions) {
            // #554: replace block by block instead of a global str_replace -
            // an identical body elsewhere (e.g. the prefix of another block)
            // must not be rewritten with a key stashed for a different block.
            // The wrapper is dropped after stashing: Fenom would print the
            // body verbatim anyway, and a surviving {ignore} wrapper can be
            // extracted again by the next pass (or leak when no pass follows).
            $processed = preg_replace_callback(
                '#{ignore}(.*?){/ignore}#is',
                function ($matches) {
                    $ignoreBody = $matches[1];
                    // A body that is already a stashed key is left alone:
                    // extracting it again would chain keys and the prerender
                    // restore would print a key instead of the content.
                    if (isset($this->ignores[$ignoreBody])) {
                        return $ignoreBody;
                    }
                    $key = 'ignore_' . md5($ignoreBody);
                    $this->ignores[$key] = $ignoreBody;

                    return $key;
                },
                $content
            );
            if ($processed !== null) {
                $content = $processed;
            }
            if ($runFenomPass) {
                // {$...} inside MODX tag parameters belongs to the
                // snippet call, not to this page-level Fenom pass.
                // Mask matching tags for the duration of
                // Fenom::process (restored right after, before the
                // parent parser runs them), mirroring the {ignore}
                // extraction above.
                $maskedTags = $this->maskFenomSyntaxTags($content, $prefix, $suffix);
            }
        }

        $this->fenomPagePassDepth++;
        try {
            if ($runFenomPass) {
                $_processingUncacheable = $this->_processingUncacheable;
                $this->_processingUncacheable = true;
                try {
                    $content = $this->pdoTools->getFenom()->process(
                        $this->fenomSourcePayload($content),
                        $this->modx->placeholders
                    );
                } finally {
                    $this->_processingUncacheable = $_processingUncacheable;
                    if ($maskedTags !== []) {
                        $content = strtr($content, $maskedTags);
                    }
                }
            }

            return parent::processElementTags($parentTag, $content, $processUncacheable, $removeUnprocessed, $prefix,
                $suffix, $tokens, $depth
            );
        } finally {
            $this->fenomPagePassDepth--;
        }
    }

    /**
     * Restore stashed {ignore} bodies in the final output (#554).
     *
     * A body may itself contain another stashed key (user content quoting a
     * key, or a chain left by a nested pass), so resolve to a fixpoint
     * instead of trusting insertion order. The iteration cap keeps a
     * self-referential entry from looping forever.
     *
     * @param string $output
     * @return string
     */
    public function restoreIgnores($output)
    {
        if (empty($this->ignores)) {
            return $output;
        }

        $limit = count($this->ignores) + 1;
        for ($i = 0; $i < $limit; $i++) {
            $previous = $output;
            $output = str_replace(array_keys($this->ignores), array_values($this->ignores), $output);
            if ($output === $previous) {
                break;
            }
        }

        return $output;
    }

    /**
     * Mask MODX tags containing Fenom syntax (#203).
     *
     * The page-level Fenom pass would otherwise consume `{$...}`
     * inside tag parameters (e.g. a snippet `&tpl` argument) before
     * the parent parser ever runs the tag. Tags are collected with
     * the inherited collectElementTags() — the same matches the
     * parent parser will execute — and only tags matching the
     * Fenom syntax gate (plus `{*` comments and `{ $var}` forms the
     * gate pattern misses) are masked, for the duration of that one
     * Fenom::process() call. The caller restores them with strtr()
     * right after the pass, before parent::processElementTags().
     *
     * @param string $content Page content, masked in place
     * @param string $prefix
     * @param string $suffix
     * @return array<string, string> Mask key => original tag text
     */
    private function maskFenomSyntaxTags(&$content, $prefix = '[[', $suffix = ']]')
    {
        $fenomSyntax = (string)$this->pdoTools->config('fenomSyntax');
        // #218: `{* ... *}` is stripped by the Fenom pass even when the
        // gate does not match it, so tags carrying comments need the
        // same masking as tags carrying {$...} forms.
        if ($fenomSyntax === ''
            || (!preg_match($fenomSyntax, $content) && strpos($content, '{*') === false)
        ) {
            return [];
        }

        $matches = [];
        $this->collectElementTags($content, $matches, $prefix, $suffix);

        $masked = [];
        foreach ($matches as $match) {
            $tagText = $match[0];
            if (!preg_match($fenomSyntax, $tagText)
                && strpos($tagText, '{*') === false
                && !preg_match('/\{\s+\$/', $tagText)
            ) {
                continue;
            }
            $key = 'pdotools_masked_tag_' . md5($tagText);
            $keyCollisionCounter = 0;
            while (strpos($content, $key) !== false && !isset($masked[$key])) {
                $key .= '_' . (++$keyCollisionCounter);
            }
            $masked[$key] = $tagText;
        }

        if ($masked !== []) {
            // Single-pass longest-match replacement: nested tags
            // (an autonomous tag whose text also appears inside an
            // outer tag) cannot corrupt each other. The map is
            // key => tag text, so masking needs it flipped.
            $content = strtr($content, array_flip($masked));
        }

        return $masked;
    }

    /**
     * Quickly processes a simple tag and returns the result.
     *
     * @param string $tag A full tag string parsed from content.
     * @param boolean $processUncacheable
     *
     * @return mixed The output of the processed element represented by the specified tag.
     */
    public function processTag($tag, $processUncacheable = true)
    {
        $outerTag = $tag[0];
        $innerTag = $tag[1];
        $processed = false;
        $output = $token = '';

        // Disabled tag
        if (empty($innerTag[0]) || $innerTag[0] == '-') {
            return '';
        } // Uncacheable tag
        elseif ($innerTag[0] == '!' && !$processUncacheable) {
            $this->processElementTags($outerTag, $innerTag, $processUncacheable);
            $outerTag = '[[' . $innerTag . ']]';

            return $outerTag;
        } // We processing only certain types of tags without parameters
        elseif (strpos($innerTag, '?') === false && preg_match('/^(?:!|)[-|%|~|+|*|#]+/', $innerTag, $matches)) {
            if (strpos($innerTag, '[[') !== false) {
                $this->processElementTags($outerTag, $innerTag, $processUncacheable);
                $outerTag = '[[' . $innerTag . ']]';
            }

            $innerTag = ltrim($this->realname($innerTag), '!');
            $token = $innerTag[0];
            $innerTag = substr($innerTag, 1);
            switch ($token) {
                // Lexicon tag
                case '%':
                    $tmp = $this->modx->lexicon($innerTag);
                    if ($tmp != $innerTag) {
                        $output = $tmp;
                        $processed = true;
                    }
                    break;
                // Link tag
                case '~':
                    if (is_numeric($innerTag)) {
                        if ($tmp = $this->modx->makeUrl($innerTag, '', '',
                            $this->modx->getOption('link_tag_scheme', null, -1, true))
                        ) {
                            $output = $tmp;
                            $processed = true;
                        }
                    }
                    break;
                // Usual placeholder
                // and
                // System setting
                case '+':
                    if (isset($this->modx->placeholders[$innerTag])) {
                        $output = $this->modx->placeholders[$innerTag];
                        $processed = true;
                    }
                    break;
                // Resource tag and TVs
                case '*':
                    if (is_object($this->modx->resource) && $this->modx->resource instanceof modResource) {
                        if ($innerTag == 'content') {
                            $output = $this->modx->resource->getContent();
                        } elseif (is_array($this->modx->resource->_fieldMeta) && isset($this->modx->resource->_fieldMeta[$innerTag])) {
                            $output = $this->modx->resource->get($innerTag);
                        } else {
                            $output = $this->modx->resource->getTVValue($innerTag);
                        }
                        $processed = true;
                    }
                    break;
                // FastField tag
                // Thanks to Argnist and Dimlight Studio (http://dimlight.ru) for the original idea
                case '#':
                    $processed = true;
                    $tmp = array_map('trim', explode('.', $innerTag));
                    $length = count($tmp);
                    // Resource tag
                    if (is_numeric($tmp[0])) {
                        /** @var modResource $resource */
                        if (!$resource = $this->pdoTools->getStore($tmp[0], 'resource')) {
                            $resource = $this->modx->getObject(modResource::class, ['id' => $tmp[0]]);
                            $this->pdoTools->setStore($tmp[0], $resource, 'resource');
                        }
                        $output = '';
                        if ($resource !== null) {
                            // Field specified
                            if (!empty($tmp[1])) {
                                $tmp[1] = strtolower($tmp[1]);
                                if ($tmp[1] === 'content') {
                                    $output = $resource->getContent();
                                } // Resource field
                                // #91: fetch first, then branch on !== null:
                                // 0/'0'/''/false are legitimate values and
                                // must not fall through to the TV branch.
                                // false is normalized to '' below: the parent
                                // parser treats a false return as "not
                                // processed" and would leave the literal tag.
                                elseif (($field = $resource->get($tmp[1])) !== null) {
                                    if (is_array($field) && $length > 2) {
                                        $tmp2 = array_slice($tmp, 2);
                                        $count = count($tmp2);
                                        foreach ($tmp2 as $k => $v) {
                                            if (isset($field[$v])) {
                                                if ($k === ($count - 1)) {
                                                    $output = $field[$v] === false ? '' : $field[$v];
                                                } else {
                                                    $field = $field[$v];
                                                }
                                            }
                                        }
                                    } else {
                                        $output = $field === false ? '' : $field;
                                    }
                                } // Template variable
                                else {
                                    unset($tmp[0]);
                                    $tmp = preg_replace('/^tv\./', '', implode('.', $tmp));
                                    $output = $resource->getTVValue($tmp);
                                }
                            } // No field specified - print the whole resource
                            else {
                                $output = $resource->toArray();
                            }
                        }
                    } // Global array tag
                    else {
                        switch (strtolower($tmp[0])) {
                            case 'post':
                                $array = $_POST;
                                break;
                            case 'get':
                                $array = $_GET;
                                break;
                            case 'request':
                                $array = $_REQUEST;
                                break;
                            case 'server':
                                $array = $_SERVER;
                                break;
                            case 'files':
                                $array = $_FILES;
                                break;
                            case 'cookie':
                                $array = $_COOKIE;
                                break;
                            case 'session':
                                $array = $_SESSION;
                                break;
                            default:
                                $array = array();
                                $processed = false;
                        }
                        // Field specified
                        if (!empty($tmp[1])) {
                            $field = $array[$tmp[1]] ?? '';
                            $output = $field;
                            if (is_array($field) && $length > 2) {
                                foreach ($tmp as $k => $v) {
                                    if ($k === 0) {
                                        continue;
                                    }
                                    if (isset($field[$v])) {
                                        $output = $field[$v];
                                    }
                                }
                            }
                        } else {
                            $output = $array;
                        }
                        if (is_string($output)) {
                            $output = $this->modx->stripTags($output);
                        }
                    }
                    break;
            }
        }

        // Processing output filters
        if ($processed) {
            if (strpos($outerTag, ':') !== false) {
                $tagObj = new Tag($this->modx);
                $tagObj->_content = $output;
                $tagObj->setTag($outerTag);
                $tagObj->setToken($token);
                $tagObj->setContent(ltrim(rtrim($outerTag, ']'), '[!' . $token));
                $tagObj->setCacheable(!$processUncacheable);
                $tagObj->process();
                $output = $tagObj->_output;
            }
            if ($this->modx->getDebug() === true) {
                $this->modx->log(xPDO::LOG_LEVEL_DEBUG,
                    "Processing {$outerTag} as {$innerTag}:\n" . print_r($output, 1) . "\n\n");
            }
            // Print array
            if (is_array($output)) {
                $output = htmlentities(print_r($output, true), ENT_QUOTES, 'UTF-8');
            }
        } else {
            $output = parent::processTag($tag, $processUncacheable);
        }

        return $output;
    }

    /**
     * Facts for Fenom page-parser error labels. Not a cache key.
     *
     * @param string $content
     * @return array
     */
    protected function fenomSourcePayload($content)
    {
        $payload = ['content' => $content];
        $resource = $this->modx->resource;
        if (!is_object($resource) || !method_exists($resource, 'get')) {
            return $payload;
        }
        $payload['resourceId'] = (int)$resource->get('id');
        $uri = (string)$resource->get('uri');
        if ($uri === '') {
            $uri = (string)$resource->get('alias');
        }
        $payload['resourceUri'] = $uri;
        $payload['templateId'] = (int)$resource->get('template');
        if (is_object($this->modx->context) && method_exists($this->modx->context, 'get')) {
            $payload['resourceContext'] = (string)$this->modx->context->get('key');
        }

        return $payload;
    }

}
