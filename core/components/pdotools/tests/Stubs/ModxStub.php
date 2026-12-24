<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Stubs {

    class ServiceBag implements \ArrayAccess
    {
        /** @var array<string, mixed> */
        private $items = [];

        public function has($key): bool
        {
            return array_key_exists($key, $this->items);
        }

        public function add($key, $value): void
        {
            $this->items[$key] = $value;
        }

        public function get($key)
        {
            return $this->items[$key] ?? null;
        }

        public function offsetExists($offset): bool
        {
            return $this->has($offset);
        }

        public function offsetGet($offset)
        {
            return $this->get($offset);
        }

        public function offsetSet($offset, $value): void
        {
            $this->add($offset, $value);
        }

        public function offsetUnset($offset): void
        {
            unset($this->items[$offset]);
        }
    }
}

namespace MODX\Revolution {

    if (!class_exists(modX::class, false)) {
        class modX
        {
            public const LOG_LEVEL_ERROR = 0;
            public const LOG_LEVEL_WARN = 1;
            public const LOG_LEVEL_INFO = 2;
            public const LOG_LEVEL_DEBUG = 3;

            public $user;
            public $context;
            public $resource;
            public $cacheManager;
            /** @var \ModxPro\PdoTools\Tests\Stubs\ServiceBag */
            public $services;
            /** @var array<string, mixed> */
            public $config = [];
            /** @var array<string, mixed> */
            public $placeholders = [];
            /** @var array<string, mixed> */
            public $classMap = [];
            /** @var array<string, array<int, string>> field universe per class for getSelectColumns() */
            public $selectableColumns = [];
            /** @var array<string, mixed> */
            public $elementCache = [];
            public $queryTime = 0;
            public $executedQueries = 0;
            /** @var object|null */
            public $parser = null;
            /** @var object|null */
            public $event = null;
            /** @var object|null */
            public $Event = null;
            /** @var string[] */
            public $logs = [];
            /** @var array<int, string> */
            public $sjscripts = [];
            /** @var array<int, string> */
            public $jscripts = [];
            /** @var array<int, string> */
            public $csscripts = [];

            public function __construct()
            {
                $this->user = new \stdClass();
                $this->user->id = 0;
                $this->context = new \stdClass();
                $this->context->key = 'web';
                $this->services = new \ModxPro\PdoTools\Tests\Stubs\ServiceBag();
                $this->services->add('lexicon', new class {
                    public function load($topic = null): void
                    {
                    }
                });
            }

            public function getOption($key, $options = null, $default = null, $skipEmpty = false)
            {
                if (is_array($options) && array_key_exists($key, $options)) {
                    $value = $options[$key];
                    if (!$skipEmpty || ($value !== '' && $value !== null)) {
                        return $value;
                    }
                }
                if (array_key_exists($key, $this->config)) {
                    $value = $this->config[$key];
                    if (!$skipEmpty || ($value !== '' && $value !== null)) {
                        return $value;
                    }
                }

                return $default;
            }

            public function log($level, $message): void
            {
                $this->logs[] = ['level' => $level, 'message' => $message];
            }

            public function regClientStartupScript($src, $plaintext = false): void
            {
                $this->sjscripts[] = $plaintext ? $src : '<script src="' . $src . '"></script>';
            }

            public function regClientScript($src, $plaintext = false): void
            {
                $this->jscripts[] = $plaintext ? $src : '<script src="' . $src . '"></script>';
            }

            public function regClientCSS($src): void
            {
                $this->csscripts[] = '<link rel="stylesheet" href="' . $src . '" />';
            }

            // Fixture simplification: the real modX delegates to PDO::quote()
            // (also escapes backslashes/NUL depending on driver). Do not
            // rely on this stub for security-sensitive quoting tests.
            public function quote($string)
            {
                return "'" . str_replace("'", "''", (string)$string) . "'";
            }

            public function setPlaceholder($key, $value)
            {
                $this->placeholders[$key] = $value;
            }

            public function getPlaceholder($key, $default = null)
            {
                return $this->placeholders[$key] ?? $default;
            }

            public function lexicon($key, array $params = [], $language = '')
            {
                return $key;
            }

            public function getCacheManager()
            {
                return new class {
                    private $store = [];

                    public function get($key, $options = [])
                    {
                        return $this->store[$key] ?? null;
                    }

                    public function set($key, $var, $lifetime = 0)
                    {
                        $this->store[$key] = $var;

                        return true;
                    }
                };
            }

            public function invokeEvent($name, array $params = [])
            {
                // Match MODX: a nested invokeEvent() replaces the shared
                // event object and does not restore the outer one (#225).
                $this->event = new \stdClass();
                $this->event->name = $name;
                $this->Event = clone $this->event;

                return [];
            }

            public function getCount($class, $criteria = null)
            {
                return 0;
            }

            public function getObject($class, $criteria = null)
            {
                return null;
            }

            public function newQuery($class, $criteria = null)
            {
                return new class {
                    public $stmt = null;

                    public function select($columns): void
                    {
                    }

                    public function prepare(): bool
                    {
                        return false;
                    }
                };
            }

            public function getAncestry($class)
            {
                return [$class];
            }

            public function getAlias($class)
            {
                $parts = explode('\\', (string)$class);

                return (string)end($parts);
            }

            public function getPK($class)
            {
                return 'id';
            }

            public function getFields($class)
            {
                // Field lists mirror the real schema (modx.mysql.schema.xml,
                // ancestry merged) for the classes unit tests sort by;
                // values are placeholder defaults — only keys (and the
                // null default of e.g. modResource.uri) are meaningful.
                $map = [
                    'modUser' => ['id', 'username', 'password', 'cachepwd', 'class_key', 'active', 'remote_key', 'remote_data', 'hash_class', 'salt', 'primary_group', 'session_stale', 'sudo', 'createdon'],
                    'modResource' => ['id', 'type', 'pagetitle', 'longtitle', 'description', 'alias', 'link_attributes', 'published', 'pub_date', 'unpub_date', 'parent', 'isfolder', 'introtext', 'content', 'richtext', 'template', 'menuindex', 'searchable', 'cacheable', 'createdby', 'createdon', 'editedby', 'editedon', 'deleted', 'deletedon', 'deletedby', 'publishedon', 'publishedby', 'menutitle', 'content_dispo', 'hidemenu', 'class_key', 'context_key', 'content_type', 'uri', 'uri_override', 'hide_children_in_tree', 'show_in_tree', 'properties', 'alias_visible'],
                ];
                $parts = explode('\\', (string)$class);
                $short = (string)end($parts);

                return isset($map[$short])
                    ? array_fill_keys($map[$short], null)
                    : ['id' => null];
            }

            public function getTableName($class)
            {
                return $this->classMap[$class]['table'] ?? null;
            }

            public function getChildIds($id, $depth = 10, array $options = [])
            {
                return [];
            }

            public function getParentIds($id, $height = 10, array $options = [])
            {
                return [];
            }

            public function getDebug()
            {
                return false;
            }

            public function loadClass($className, $path = null, $ignoreCase = false, $load = true)
            {
                if (class_exists($className)) {
                    return $className;
                }
                $fqcn = 'MODX\\Revolution\\' . ltrim((string)$className, '\\');

                return class_exists($fqcn) ? $fqcn : false;
            }

            // Mirrors xPDO::getSelectColumns(): $columns is an include list
            // unless $exclude is truthy, in which case it is the exclude list.
            public function getSelectColumns($className, $tableAlias = '', $columnPrefix = '', $columns = [], $exclude = false)
            {
                $all = $this->selectableColumns[$className] ?? ['id', 'pagetitle'];
                if (!$exclude && !empty($columns) && is_array($columns)) {
                    $names = array_values(array_intersect($columns, $all));
                } elseif ($exclude && is_array($columns)) {
                    $names = array_values(array_diff($all, $columns));
                } else {
                    $names = $all;
                }
                $aliasPart = $tableAlias !== '' ? '`' . $tableAlias . '`.' : '';

                return implode(', ', array_map(
                    static function ($field) use ($aliasPart, $columnPrefix) {
                        $column = $aliasPart . '`' . $field . '`';

                        return $columnPrefix !== ''
                            ? $column . ' AS ' . $columnPrefix . $field
                            : $column;
                    },
                    $names
                ));
            }
        }
    }

    if (!class_exists(modAccessibleObject::class, false)) {
        class modAccessibleObject
        {
            /** @var array<string, mixed> */
            public $_fields = [];

            public function checkPolicy($context = '')
            {
                return true;
            }
        }
    }

    if (!class_exists(modResource::class, false)) {
        class modResource
        {
        }
    }

    if (!class_exists(modElement::class, false)) {
        class modElement
        {
            /** @var bool */
            public $_cacheable = true;
            /** @var bool */
            public $_processed = false;
            /** @var string */
            public $_content = '';
            /** @var string */
            public $name = '';
            /** @var string */
            protected $content = '';
            /** @var array<string, mixed> */
            protected $properties = [];

            public function setContent($content): void
            {
                $this->content = (string)$content;
            }

            public function getContent()
            {
                return $this->content;
            }

            public function setProperties(array $properties): void
            {
                $this->properties = $properties;
            }

            public function getProperties()
            {
                return $this->properties;
            }

            public function get($key, $default = null)
            {
                if ($key === 'name') {
                    return $this->name;
                }
                if ($key === 'id') {
                    return 0;
                }

                return $default;
            }

            public function process(array $properties = [], $content = '')
            {
                return $content;
            }
        }

        class modChunk extends modElement
        {
        }

        class modScript extends modElement
        {
        }
    }

    if (!class_exists(modParser::class, false)) {
        class modParser
        {
            /** @var modX */
            public $modx;
            /** @var bool */
            protected $_processingUncacheable = false;

            public function __construct($modx)
            {
                $this->modx = $modx;
            }

            public function processElementTags(
                $parentTag,
                &$content,
                $processUncacheable = false,
                $removeUnprocessed = false,
                $prefix = '[[',
                $suffix = ']]',
                $tokens = [],
                $depth = 0
            ) {
                return 0;
            }

            public function isProcessingUncacheable(): bool
            {
                return $this->_processingUncacheable;
            }

            // Mirrors modParser::collectElementTags (recursive
            // pattern, PREG_SET_ORDER rows) for Parser tests (#203).
            public function collectElementTags($origContent, array &$matches, $prefix = '[[', $suffix = ']]')
            {
                $subPrefix = $prefix;
                $subSuffix = $suffix;
                if (strlen($prefix) % 2 === 0) {
                    $uniqueCharactersPrefix = count_chars($prefix, 3);
                    if (strlen($uniqueCharactersPrefix) === 1) {
                        $subPrefix = substr($prefix, 0, 1);
                    }
                }
                if (strlen($suffix) % 2 === 0) {
                    $uniqueCharactersSuffix = count_chars($suffix, 3);
                    if (strlen($uniqueCharactersSuffix) === 1) {
                        $subSuffix = substr($suffix, 0, 1);
                    }
                }
                $pattern = '/\Q' . $prefix . '\E((?:(?:[^' . $subSuffix . $subPrefix . ']++[\s\S]*?|(?R))*?))\Q' . $suffix . '\E/x';
                preg_match_all($pattern, $origContent, $matches, PREG_SET_ORDER);

                return count($matches);
            }

            public function realname($unfiltered)
            {
                $filtered = explode(':', (string)$unfiltered)[0];

                return explode('@', $filtered)[0];
            }
        }
    }

    if (!class_exists(modTag::class, false)) {
        class modTag
        {
            /** @var modX|null */
            public $modx;
            /** @var string */
            protected $_tag = '';
            /** @var string */
            protected $_output = '';
            /** @var string */
            protected $_content = '';
            /** @var array<string, mixed> */
            protected $_properties = [];
            /** @var bool */
            protected $_result = true;
            /** @var bool */
            protected $_processed = false;

            public function filterInput(): void
            {
            }

            public function filterOutput(): void
            {
            }

            public function isCacheable(): bool
            {
                return false;
            }

            public function get($key)
            {
                return $key;
            }
        }
    }
}

namespace xPDO {

    if (!class_exists(xPDO::class, false)) {
        class xPDO
        {
            public const LOG_LEVEL_ERROR = 0;
            public const LOG_LEVEL_WARN = 1;
            public const LOG_LEVEL_INFO = 2;
            public const LOG_LEVEL_DEBUG = 3;
            public const OPT_CACHE_KEY = 'cache_key';
            public const OPT_CACHE_HANDLER = 'cache_handler';
            public const OPT_CACHE_EXPIRES = 'cache_expires';
        }
    }
}

namespace {

    if (!defined('MODX_LOG_LEVEL_ERROR')) {
        define('MODX_LOG_LEVEL_ERROR', 0);
    }
    if (!defined('MODX_LOG_LEVEL_INFO')) {
        define('MODX_LOG_LEVEL_INFO', 2);
    }
}
