<?php

namespace ModxPro\PdoTools;


use MODX\Revolution\modResource;
use MODX\Revolution\modTemplateVar;
use MODX\Revolution\modTemplateVarResource;
use MODX\Revolution\modUser;
use MODX\Revolution\modUserProfile;
use MODX\Revolution\modWebLink;
use MODX\Revolution\modX;
use PDO;
use PDOStatement;
use xPDO\Om\xPDOCriteria;
use xPDO\Om\xPDOQuery;
use xPDO\xPDO;

class Fetch extends CoreTools
{
    /** @var string $pk Primary key of class */
    protected $pk;
    /** @var array $ancestry Array with ancestors of class */
    protected $ancestry = [];
    /** @var string|null Memoized categoryMemberTable() result */
    protected $categoryMemberTableCache;
    /** @var xPDOQuery $query */
    protected $query;
    /** @var array $aliases Array with aliases of classes */
    public $aliases;
    /** @var bool $rejected Query was rejected by a security check */
    protected $rejected = false;


    /**
     * {@inheritdoc}
     */
    public function setConfig(array $config = [], $clean_timings = true)
    {
        $this->categoryMemberTableCache = null;
        $config += [
            'class' => modResource::class,
            'limit' => 10,
            'sortby' => '',
            'sortdir' => '',
            'groupby' => '',
            'totalVar' => 'total',
            'setTotal' => false,
            'tpl' => '',
            'return' => 'chunks',    // chunks (tpl is a deprecated alias), data, json, sql, ids or serialize

            'select' => '',
            'leftJoin' => '',
            'rightJoin' => '',
            'innerJoin' => '',

            'includeTVs' => '',
            'tvPrefix' => '',
            'tvsJoin' => [],
            'tvsSelect' => [],

            'tvFiltersAndDelimiter' => ',',
            'tvFiltersOrDelimiter' => '||',

            'additionalPlaceholders' => '',
            'useWeblinkUrl' => false,
        ];
        parent::setConfig($config, $clean_timings);

        if (empty($this->config['class'])) {
            $this->config['class'] = modResource::class;
        }
        $this->loadModels();
        $this->ancestry = $this->modx->getAncestry($this->config['class']);
        $pk = $this->modx->getPK($this->config['class']);
        $this->pk = is_array($pk)
            ? implode(',', $pk)
            : $pk;
        if (!isset($this->config['idx']) || !is_numeric($this->config['idx'])) {
            // #112: &first defines the starting idx when &idx is not given
            // explicitly (lexicon: "idx which represents the first resource");
            // a numeric '0' is a valid value, non-numeric falls back to 1.
            $this->config['idx'] = isset($this->config['first']) && is_numeric($this->config['first'])
                ? (int)$this->config['first']
                : 1;
        }
        $this->idx = !empty($this->config['offset'])
            ? (int)$this->config['offset'] + $this->config['idx']
            : (int)$this->config['idx'];

        $this->normalizeIncludeTVList();
    }


    /**
     * Normalize a TV list option (CSV string or array) to a list of names.
     *
     * @param mixed $value
     * @return array
     */
    protected function normalizeTVList($value)
    {
        if (is_array($value)) {
            $parts = [];
            foreach ($value as $item) {
                if (is_scalar($item) && trim((string)$item) !== '') {
                    $parts[] = trim((string)$item);
                }
            }

            return $parts;
        }
        if (is_string($value)) {
            return array_values(array_filter(array_map('trim', explode(',', $value)), static function ($part) {
                return $part !== '';
            }));
        }

        return [];
    }


    /**
     * #49: includeTVList is a deprecated alias of includeTVs. Merge both
     * into a single CSV list in the config: arrays become CSV, a numeric
     * includeTVs counts as absent (legacy flag), and the alias list is
     * merged in (deduplicated) instead of being silently dropped whenever
     * includeTVs is a non-empty string. Called from setConfig() and again
     * at run() start, so the config() setter path is covered too. The
     * deprecation warning is only raised for resource classes: for
     * non-resource classes (e.g. pdoUsers) TVs are unsupported anyway and
     * the snippet reports that itself.
     */
    protected function normalizeIncludeTVList()
    {
        $merge = static function (array $list, array $extra): array {
            return array_values(array_unique(array_merge($list, $extra)));
        };
        $tvList = is_numeric($this->config['includeTVs'] ?? null)
            ? []
            : $this->normalizeTVList($this->config['includeTVs'] ?? '');
        // Live hierarchy check (not the cached ancestry property):
        // the class config may have been changed through the config()
        // setter meanwhile. getAncestry() additionally resolves the
        // legacy short class names ('modResource', package shorts)
        // that is_a() misses without a global class alias.
        $class = $this->config['class'] ?? '';
        $isResourceClass = is_string($class) && $class !== '' && (
            is_a($class, modResource::class, true)
            || in_array(modResource::class, $this->modx->getAncestry($class) ?: [], true)
        );
        $aliasList = isset($this->config['includeTVList']) ? $this->normalizeTVList($this->config['includeTVList']) : [];
        if ($aliasList !== []) {
            if ($isResourceClass) {
                $this->warnDeprecatedAlias('includeTVList', 'includeTVs', 'Fetch');
            }
            $tvList = $merge($tvList, $aliasList);
        }
        // #89: TVs named explicitly in prepareTVs/processTVs must be
        // selected or preparation silently does nothing. The string
        // '1' form ("all included TVs") stays as is; prepareRows()
        // notes in the timings log when that list ends up empty.
        // Resource classes only (pdoUsers unsets these params anyway,
        // and selecting TVs for other classes only logs errors).
        foreach (['prepareTVs', 'processTVs'] as $key) {
            $value = $this->config[$key] ?? '';
            if (is_array($value)) {
                $names = array_values(array_filter(
                    $this->normalizeTVList($value),
                    static fn($n): bool => $n !== '0'
                ));
                // Keep prepareRows() string-based: ['1'] becomes the
                // '=1' form, other lists become CSV.
                $this->config[$key] = $names === ['1'] ? '1' : implode(',', $names);
                $value = $this->config[$key];
            }
            if ($isResourceClass && is_string($value) && $value !== '' && $value != 1) {
                $names = array_values(array_filter(
                    $this->normalizeTVList($value),
                    static fn($n): bool => $n !== '0'
                ));
                $tvList = $merge($tvList, $names);
            }
        }
        $this->config['includeTVs'] = implode(',', $tvList);
        unset($this->config['includeTVList']);
    }


    /**
     * Main method for query processing and fetching rows
     * It can return string with SQL query, array or raw rows or processed HTML chunks
     *
     * @return array|bool|string
     */
    public function run()
    {
        // #49: normalize the TV-list alias again here so values set via
        // the config() setter after construction are covered too, and
        // warn on the deprecated 'tpl' return spelling (unknown modes
        // fall back to chunks as before, but warn once per value
        // instead of silently rendering rows in a guessed mode).
        $this->normalizeIncludeTVList();
        if (!is_scalar($this->config['return'] ?? null)) {
            $this->config['return'] = 'chunks';
        }
        $returnValue = $this->config['return'] ?? '';
        $returnMode = strtolower(is_scalar($returnValue) ? (string)$returnValue : '');
        if ($returnMode === 'tpl') {
            $this->warnDeprecatedAlias('tpl', 'chunks', 'Fetch return mode');
        } elseif ($returnMode !== '' && !in_array($returnMode, ['chunks', 'data', 'json', 'sql', 'ids', 'serialize'], true)) {
            $safeMode = str_replace(["\r", "\n"], ' ', $returnMode);
            $this->warnOnce(
                'return:' . $returnMode,
                '[pdoTools] Fetch: unknown return mode "' . $safeMode . '"; falling back to "chunks"'
            );
        }

        $this->makeQuery();
        $this->addTVFilters();
        $this->addTVs();
        $this->addJoins();
        $this->addGrouping();
        $this->addSelects();
        $this->addWhere();
        $this->addSort();
        $this->prepareQuery();

        $output = '';
        if (!$this->isQueryAllowed()) {
            return $output;
        }
        if (strtolower($this->config['return']) == 'sql') {
            $this->addTime('Returning raw sql query');
            $output = $this->query->toSQL();
        } else {
            $this->modx->exec('SET SQL_BIG_SELECTS = 1');
            $this->addTime('SQL prepared <small>"' . $this->query->toSQL() . '"</small>');
            $tstart = microtime(true);
            if ($this->query->stmt->execute()) {
                $this->modx->queryTime += microtime(true) - $tstart;
                $this->modx->executedQueries++;
                $this->addTime('SQL executed', microtime(true) - $tstart);
                $this->setTotal();

                $rows = $this->query->stmt->fetchAll(PDO::FETCH_ASSOC);
                $this->addTime('Rows fetched');
                $rows = $this->checkPermissions($rows);
                $this->count = count($rows);
                if (strtolower($this->config['return']) === 'ids') {
                    $ids = [];
                    foreach ($rows as $row) {
                        $ids[] = $row[$this->pk];
                    }
                    $output = implode(',', $ids);
                } elseif (strtolower($this->config['return']) === 'data') {
                    $rows = $this->prepareRows($rows);
                    $this->addTime('Returning raw data');
                    $output = &$rows;
                } elseif (strtolower($this->config['return']) === 'json') {
                    $rows = $this->prepareRows($rows);
                    // #80: terminal encodings still output the rows.
                    $rows = array_map([$this, 'hideContentUnlessIncluded'], $rows);
                    $this->addTime('Returning raw data as JSON string');
                    $output = json_encode($rows);
                } elseif (strtolower($this->config['return']) === 'serialize') {
                    $rows = $this->prepareRows($rows);
                    $rows = array_map([$this, 'hideContentUnlessIncluded'], $rows);
                    $this->addTime('Returning raw data as serialized string');
                    $output = serialize($rows);
                } else {
                    $rows = $this->prepareRows($rows);
                    $time = microtime(true);
                    $output = [];
                    foreach ($rows as $row) {
                        if (!empty($this->config['additionalPlaceholders'])) {
                            $row = array_merge($this->config['additionalPlaceholders'], $row);
                        }
                        $row['idx'] = $this->idx++;

                        // Add placeholder [[+link]] if specified
                        if (!empty($this->config['useWeblinkUrl'])) {
                            if (!isset($row['context_key'])) {
                                $row['context_key'] = '';
                            }
                            if (isset($row['class_key']) && ($row['class_key'] === modWebLink::class)) {
                                $row['link'] = isset($row['content']) && is_numeric(trim($row['content'], '[]~ '))
                                    ? $this->makeUrl((int)trim($row['content'], '[]~ '), $row)
                                    : (isset($row['content']) ? $row['content'] : '');
                            } else {
                                $row['link'] = $this->makeUrl($row['id'], $row);
                            }
                        } elseif (!isset($row['link'])) {
                            $row['link'] = '';
                        }

                        // #80: &includeContent governs whether content is
                        // exposed. It may still be selected above for the
                        // weblink target, but the link is already computed.
                        $row = $this->hideContentUnlessIncluded($row);

                        $tpl = $this->defineChunk($row);
                        if ($this->modx->getOption('pdotools_remove_user_sensitive_data', null, true)) {
                            $row = array_diff_key(
                                $row,
                                ['sessionid' => 1, 'password' => 1, 'cachepwd' => 1, 'salt' => 1, 'session_stale' => 1, 'remote_key' => 1, 'remote_data' => 1, 'hash_class' => 1]
                            );
                        }
                        if (empty($tpl)) {
                            $output[] = '<pre>' . $this->getChunk('', $row) . '</pre>';
                        } else {
                            $output[] = $this->getChunk($tpl, $row, $this->config['fastMode']);
                        }
                    }
                    $this->addTime('Returning processed chunks', microtime(true) - $time);

                    if (!empty($this->config['toSeparatePlaceholders'])) {
                        $this->modx->setPlaceholders($output, $this->config['toSeparatePlaceholders']);
                        $output = '';
                    } else {
                        $output = implode($this->config['outputSeparator'], $output);
                    }
                }
            } else {
                $this->modx->log(xPDO::LOG_LEVEL_INFO, '[pdoTools] ' . $this->query->toSQL());
                $errors = $this->query->stmt->errorInfo();
                $this->modx->log(xPDO::LOG_LEVEL_ERROR, '[pdoTools] Error ' . $errors[0] . ': ' . $errors[2]);
                $this->addTime('Could not process query, error #' . $errors[1] . ': ' . $errors[2]);
            }
        }

        return $output;
    }


    /**
     * Checks a raw SQL fragment (select, groupby) that is put into the query as is.
     * Blocks what xPDO blocks for sortby (sleep, benchmark, union, ";") and, unless
     * pdotools_allow_subqueries is enabled, subqueries and file/schema access.
     *
     * @param string|array $fragment
     *
     * @return bool
     */
    protected function isSafeFragment($fragment)
    {
        if (is_array($fragment)) {
            foreach ($fragment as $key => $value) {
                if (!$this->isSafeFragment((string)$key) || !$this->isSafeFragment($value)) {
                    return false;
                }
            }

            return true;
        }
        if (!is_string($fragment) || $fragment === '') {
            return true;
        }
        if (!xPDOQuery::isValidClause($fragment)) {
            return false;
        }
        // Ignore quoted string literals, as xPDOQuery::isValidClause() does
        $fragment = preg_replace(["/'(?:[^'\\\\]|\\\\.)*'/s", '/"(?:[^"\\\\]|\\\\.)*"/s'], "''", $fragment);
        if (preg_match('/\bload_file\s*\(|\binto\s+(out|dump)file\b|information_schema|--|#|\/\*/i', $fragment)) {
            return false;
        }
        if (!$this->modx->getOption('pdotools_allow_subqueries', null, false)
            && preg_match('/\bselect\b/i', $fragment)
        ) {
            return false;
        }

        return true;
    }


    /**
     * Last check on the complete query: no denied tables, and no sensitive user
     * columns when user tables are involved. Covers subqueries in where/having too.
     *
     * @return bool
     */
    protected function isQueryAllowed()
    {
        if ($this->rejected) {
            return false;
        }
        $sql = $this->query->toSQL();

        $denied = array_filter(array_map('trim', explode(',', $this->modx->getOption('pdotools_denied_classes', null,
            'MODX\\Revolution\\modSession,MODX\\Revolution\\modSystemSetting,MODX\\Revolution\\modUserSetting'
        ))));
        foreach ($denied as $class) {
            if ($this->sqlHasTable($sql, $class)) {
                $this->reject('class', $class);

                return false;
            }
        }

        if ($this->modx->getOption('pdotools_remove_user_sensitive_data', null, true)
            && ($this->sqlHasTable($sql, modUser::class) || $this->sqlHasTable($sql, modUserProfile::class))
            && preg_match('/\b(password|cachepwd|salt|hash_class|sessionid|session_stale|remote_key|remote_data)\b/i', $sql)
        ) {
            $this->reject('user field', 'sensitive column of modUser/modUserProfile');

            return false;
        }

        return true;
    }


    /**
     * Columns that are never selected by default for user classes.
     *
     * @param string $class
     *
     * @return array
     */
    protected function sensitiveColumns($class)
    {
        if (!$this->modx->getOption('pdotools_remove_user_sensitive_data', null, true)) {
            return [];
        }
        $class = $this->modx->loadClass($class) ?: $class;
        foreach ([modUser::class, modUserProfile::class] as $userClass) {
            if ($class === $userClass || is_subclass_of($class, $userClass)) {
                return ['password', 'cachepwd', 'salt', 'hash_class', 'sessionid', 'session_stale', 'remote_key', 'remote_data'];
            }
        }

        return [];
    }


    /**
     * @param string $sql
     * @param string $class
     *
     * @return bool
     */
    protected function sqlHasTable($sql, $class)
    {
        $table = $this->modx->getTableName($class);
        if (empty($table)) {
            return false;
        }
        $table = trim($table, '`');

        return (bool)preg_match('/\b' . preg_quote($table, '/') . '\b/i', $sql);
    }


    /**
     * @param string $part
     * @param mixed $value
     */
    protected function reject($part, $value)
    {
        $this->rejected = true;
        $value = is_array($value) ? json_encode($value) : (string)$value;
        $message = '[pdoTools] Query rejected by security check (' . $part . '): ' . $value;
        $this->modx->log(modX::LOG_LEVEL_ERROR, $message);
        $this->addTime($message);
    }


    /**
     * Create object with xPDOQuery
     */
    public function makeQuery()
    {
        $time = microtime(true);
        $this->query = $this->modx->newQuery($this->config['class']);
        $this->addTime('xPDO query object created', microtime(true) - $time);
    }


    /**
     * Normalize a condition value (where/having) given as array,
     * JSON string or bare condition into an array (#129).
     *
     * @param mixed $value
     * @return array
     */
    protected function decodeConditionValue($value)
    {
        if (is_string($value) && $value !== '' && ($value[0] === '{' || $value[0] === '[')) {
            $value = json_decode($value, true);
        }

        return is_array($value) ? $value : [$value];
    }


    /**
     * Adds where and having conditions
     */
    public function addWhere()
    {
        $time = microtime(true);
        $where = [];
        if (!empty($this->config['where'])) {
            $where = $this->replaceTVCondition($this->decodeConditionValue($this->config['where']));
        }
        $where = $this->additionalConditions($where);
        if (!empty($where)) {
            $this->query->where($where);
            $whereLog = json_encode($where);
            $this->addTime('Added where condition: ' . ($whereLog !== false ? $whereLog : print_r($where, true)) . ' ', microtime(true) - $time);
        }
        $time = microtime(true);
        if (!empty($this->config['having'])) {
            $having = $this->replaceTVCondition($this->decodeConditionValue($this->config['having']));
            $this->query->having($having);
            $havingLog = json_encode($having);
            $this->addTime('Added having condition: ' . ($havingLog !== false ? $havingLog : print_r($having, true)) . ' ', microtime(true) - $time);
        }
    }


    /**
     * Set "total" placeholder for pagination
     */
    public function setTotal()
    {
        if (!empty($this->config['setTotal'])
            && !in_array(strtolower((string)($this->config['return'] ?? '')), ['sql', 'ids'], true)
        ) {
            $time = microtime(true);

            // Rebuild a clone without LIMIT/OFFSET so the original query, its
            // statement and bindings remain untouched. xPDOCriteria preserves
            // the bindings when executing the derived-table count. The clone
            // is shallow: condition objects inside the definition stay shared,
            // but the stock xPDOQuery construct only reads them (verified by
            // the integration snapshot test), and the top-level definition is
            // restored in finally as a guard.
            $originalQuery = $this->query->query;
            $originalBindings = $this->query->bindings;
            $countQuery = clone $this->query;
            try {
                $countQuery->limit(0);
                $countQuery->query['sortby'] = [];
                $normalized = $this->normalizeCountColumns($countQuery);
                $constructed = $normalized && $countQuery->construct();
                if ($constructed) {
                    // Keep bindings construct() did not regenerate (manual
                    // bind() calls whose placeholders are not condition-bound).
                    // xPDO keys bindings by placeholder (outer array key),
                    // so merge by that key.
                    foreach ($originalBindings as $key => $binding) {
                        if (!array_key_exists($key, $countQuery->bindings)) {
                            $countQuery->bindings[$key] = $binding;
                        }
                    }
                }
            } finally {
                $this->query->query = $originalQuery;
                $this->query->bindings = $originalBindings;
            }
            if (!$normalized) {
                $message = '[pdoTools] Could not normalize total rows query columns';
                $this->modx->log(xPDO::LOG_LEVEL_ERROR, $message);
                $this->addTime($message, microtime(true) - $time);

                return;
            }
            if (!$constructed) {
                $message = '[pdoTools] Could not construct total rows query';
                $this->modx->log(xPDO::LOG_LEVEL_ERROR, $message);
                $this->addTime($message, microtime(true) - $time);

                return;
            }
            $q = new xPDOCriteria(
                $this->modx,
                'SELECT COUNT(*) FROM (' . $countQuery->sql . ') AS `_pdo_total`',
                $countQuery->bindings
            );
            if (!$q->stmt) {
                $message = '[pdoTools] Could not prepare total rows query';
                $this->modx->log(xPDO::LOG_LEVEL_ERROR, $message);
                $this->addTime($message, microtime(true) - $time);

                return;
            }

            $tstart = microtime(true);
            if (!$q->stmt->execute()) {
                $errors = $q->stmt->errorInfo();
                $message = '[pdoTools] Could not execute total rows query: ' . $errors[2];
                $this->modx->log(xPDO::LOG_LEVEL_ERROR, $message);
                $this->addTime($message, microtime(true) - $time);

                return;
            }
            $this->modx->queryTime += microtime(true) - $tstart;
            $this->modx->executedQueries++;

            $total = $q->stmt->fetch(PDO::FETCH_COLUMN);
            if ($total === false) {
                $message = '[pdoTools] Could not fetch total rows count';
                $this->modx->log(xPDO::LOG_LEVEL_ERROR, $message);
                $this->addTime($message, microtime(true) - $time);

                return;
            }
            $this->modx->setPlaceholder($this->config['totalVar'], $total);

            $this->addTime('Total rows: <b>' . $total . '</b>', microtime(true) - $time);
        }
    }


    /**
     * Give every derived-table column a unique output name without changing the source query.
     *
     * @param xPDOQuery $countQuery
     * @return bool
     */
    protected function normalizeCountColumns($countQuery)
    {
        if (empty($this->query->stmt)
            || !method_exists($this->query->stmt, 'columnCount')
            || !method_exists($this->query->stmt, 'getColumnMeta')
            || empty($countQuery->query['columns'])
            || !is_array($countQuery->query['columns'])
        ) {
            return false;
        }

        $metadata = [];
        $columnCount = $this->query->stmt->columnCount();
        for ($i = 0; $i < $columnCount; $i++) {
            $meta = $this->query->stmt->getColumnMeta($i);
            if (!is_array($meta) || !array_key_exists('name', $meta)) {
                return false;
            }
            $metadata[] = [
                'name' => (string)$meta['name'],
                'table' => isset($meta['table']) ? (string)$meta['table'] : '',
            ];
        }
        if (empty($metadata)) {
            return false;
        }

        $entries = [];
        foreach ($countQuery->query['columns'] as $key => $expression) {
            $expression = $this->stripCountSqlComments(trim($expression));
            if ($expression === false || trim($expression) === '') {
                return false;
            }
            $entries[] = ['key' => $key, 'expression' => trim($expression)];
        }
        $items = $this->resolveCountColumnItems($entries, $metadata);
        if ($items === false) {
            return false;
        }

        $reserved = [];
        foreach ($items as $item) {
            if ($item['alias'] !== null) {
                $reserved[strtolower($item['alias'])] = true;
            }
        }
        $columns = [];
        $used = [];
        $suffix = 0;
        foreach ($items as $item) {
            $alias = $item['alias'];
            $expression = $item['escape']
                ? $this->quoteCountIdentifier($item['expression'])
                : $item['expression'];
            if ($alias === null) {
                // Implicit output name (plain/qualified field or wildcard
                // expansion): the first occurrence keeps its natural name
                // without an AS clause, so GROUP BY/HAVING by that name
                // keeps resolving inside the derived table. Later
                // duplicates and expression columns are uniquified below.
                $implicitName = null;
                if (preg_match('/^(`(?:``|[^`])+`|[A-Za-z_][A-Za-z0-9_$]*)(?:\s*\.\s*(`(?:``|[^`])+`|[A-Za-z_][A-Za-z0-9_$]*))?$/', trim($expression), $matches)) {
                    $implicitName = $this->unquoteCountIdentifier(isset($matches[2]) && $matches[2] !== '' ? $matches[2] : $matches[1]);
                }
                if ($implicitName !== null
                    && !isset($used[strtolower($implicitName)])
                    && !isset($reserved[strtolower($implicitName)])
                ) {
                    $used[strtolower($implicitName)] = true;
                    $columns[] = $expression;
                    continue;
                }
            }
            if ($alias === null || isset($used[strtolower($alias)])) {
                do {
                    $alias = '_pdo_total_' . $suffix++;
                } while (isset($reserved[strtolower($alias)]) || isset($used[strtolower($alias)]));
            }
            $used[strtolower($alias)] = true;
            $columns[] = $expression . ' AS ' . $this->quoteCountIdentifier($alias);
        }
        $countQuery->query['columns'] = $columns;

        return true;
    }


    /**
     * Align select entries with result metadata, backtracking wildcard lengths at explicit column anchors.
     *
     * @param array $entries
     * @param array $metadata
     * @param int $index
     * @param int $offset
     * @return array|bool
     */
    protected function resolveCountColumnItems($entries, $metadata, $index = 0, $offset = 0)
    {
        if ($index >= count($entries)) {
            return $offset === count($metadata) ? [] : false;
        }
        $entry = $entries[$index];
        $remaining = count($entries) - $index - 1;
        $max = count($metadata) - $offset - $remaining;
        $wildcard = $this->getCountWildcard($entry['expression']);
        if ($wildcard !== false) {
            $items = [];
            for ($length = 0; $length < $max; $length++) {
                if (!isset($metadata[$offset + $length])) {
                    return false;
                }
                $meta = $metadata[$offset + $length];
                if ($wildcard !== '' && strcasecmp($meta['table'], $wildcard) !== 0) {
                    break;
                }
                $name = $this->quoteCountIdentifier($meta['name']);
                $expression = $meta['table'] !== ''
                    ? $this->quoteCountIdentifier($meta['table']) . '.' . $name
                    : $name;
                $items[] = ['expression' => $expression, 'alias' => null, 'escape' => false];
                $rest = $this->resolveCountColumnItems($entries, $metadata, $index + 1, $offset + $length + 1);
                if ($rest !== false) {
                    return array_merge($items, $rest);
                }
            }

            return false;
        }

        if (!isset($metadata[$offset])) {
            return false;
        }
        $meta = $metadata[$offset];
        $escape = !preg_match('/\bAS\b/i', $entry['expression'])
            && !preg_match('/\./', $entry['expression'])
            && !preg_match('/\(/', $entry['expression']);
        list($expression, $alias) = $this->splitCountColumnAlias($entry['key'], $entry['expression'], $meta['name']);
        if ($expression === '' || ($alias !== null && strcasecmp($alias, $meta['name']) !== 0)) {
            return false;
        }
        if ($alias === null && !$this->matchesCountImplicitColumn($expression, $meta)) {
            return false;
        }
        $rest = $this->resolveCountColumnItems($entries, $metadata, $index + 1, $offset + 1);
        if ($rest === false) {
            return false;
        }

        return array_merge([
            ['expression' => $expression, 'alias' => $alias, 'escape' => $escape],
        ], $rest);
    }


    /**
     * Anchor simple qualified and unqualified fields to their actual metadata column.
     *
     * @param string $expression
     * @param array $meta
     * @return bool
     */
    protected function matchesCountImplicitColumn($expression, $meta)
    {
        $identifier = '(?:`(?:``|[^`])+`|[a-zA-Z_][a-zA-Z0-9_$]*)';
        if (!preg_match('/^(' . $identifier . ')(?:\.(' . $identifier . '))?$/', $expression, $matches)) {
            return true;
        }
        $field = $this->unquoteCountIdentifier(isset($matches[2]) && $matches[2] !== '' ? $matches[2] : $matches[1]);
        if (strcasecmp($field, $meta['name']) !== 0) {
            return false;
        }
        if (isset($matches[2]) && $matches[2] !== '' && $meta['table'] !== '') {
            return strcasecmp($this->unquoteCountIdentifier($matches[1]), $meta['table']) === 0;
        }

        return true;
    }


    /**
     * Split a top-level explicit alias from a select expression.
     *
     * @param int|string $key
     * @param string $expression
     * @param string $metadataName
     * @return array
     */
    protected function splitCountColumnAlias($key, $expression, $metadataName)
    {
        if (!is_int($key)) {
            return [$expression, $this->unquoteCountIdentifier((string)$key)];
        }

        $identifier = '(?:`(?:``|[^`])+`|\'(?:\'\'|\\\\.|[^\'\\\\])*\'|"(?:""|\\\\.|[^"\\\\])*"|[a-zA-Z_][a-zA-Z0-9_$]*)';
        if (preg_match('/\s+AS\s+(' . $identifier . ')\s*$/i', $expression, $matches, PREG_OFFSET_CAPTURE)
            && $this->isCountSqlTopLevel($expression, $matches[0][1])
        ) {
            $body = trim(substr($expression, 0, $matches[0][1]));
            if ($body !== '') {
                return [$body, $this->unquoteCountIdentifier($matches[1][0])];
            }
        }

        if (preg_match('/\s+(' . $identifier . ')\s*$/', $expression, $matches, PREG_OFFSET_CAPTURE)
            && $this->isCountSqlTopLevel($expression, $matches[0][1])
        ) {
            $alias = $this->unquoteCountIdentifier($matches[1][0]);
            $body = trim(substr($expression, 0, $matches[0][1]));
            if ($body !== '' && substr($body, -1) !== '.' && strcasecmp($metadataName, $alias) === 0) {
                return [$body, $alias];
            }
        }

        return [$expression, null];
    }


    /**
     * Remove non-executable SQL comments from a count-only select expression.
     *
     * @param string $expression
     * @return string|bool
     */
    protected function stripCountSqlComments($expression)
    {
        $result = '';
        $length = strlen($expression);
        for ($i = 0; $i < $length; $i++) {
            $char = $expression[$i];
            if ($char === '`' || $char === "'" || $char === '"') {
                $quote = $char;
                $result .= $char;
                for ($i++; $i < $length; $i++) {
                    $char = $expression[$i];
                    $result .= $char;
                    if ($char === '\\' && $quote !== '`' && $i + 1 < $length) {
                        $result .= $expression[++$i];
                    } elseif ($char === $quote) {
                        if ($i + 1 < $length && $expression[$i + 1] === $quote) {
                            $result .= $expression[++$i];
                        } else {
                            break;
                        }
                    }
                }
                continue;
            }
            if ($char === '/' && $i + 1 < $length && $expression[$i + 1] === '*') {
                $executable = isset($expression[$i + 2])
                    && ($expression[$i + 2] === '!' || substr($expression, $i + 2, 2) === 'M!');
                $end = strpos($expression, '*/', $i + 2);
                if ($executable || $end === false) {
                    return false;
                }
                $result .= ' ';
                $i = $end + 1;
                continue;
            }
            $lineComment = $char === '#'
                || ($char === '-' && $i + 1 < $length && $expression[$i + 1] === '-'
                    && (!isset($expression[$i + 2]) || ctype_space($expression[$i + 2])));
            if ($lineComment) {
                while ($i < $length && $expression[$i] !== "\n" && $expression[$i] !== "\r") {
                    $i++;
                }
                $result .= ' ';
                if ($i < $length) {
                    $result .= $expression[$i];
                }
                continue;
            }
            $result .= $char;
        }

        return $result;
    }


    /**
     * Check that a position is outside parentheses and quoted strings.
     *
     * @param string $sql
     * @param int $offset
     * @return bool
     */
    protected function isCountSqlTopLevel($sql, $offset)
    {
        $depth = 0;
        $quote = null;
        for ($i = 0; $i < $offset; $i++) {
            $char = $sql[$i];
            if ($quote !== null) {
                if ($char === '\\' && $quote !== '`') {
                    $i++;
                } elseif ($char === $quote) {
                    if ($i + 1 < $offset && $sql[$i + 1] === $quote) {
                        $i++;
                    } else {
                        $quote = null;
                    }
                }
                continue;
            }
            if ($char === '`' || $char === "'" || $char === '"') {
                $quote = $char;
            } elseif ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth--;
            }
        }

        return $depth === 0 && $quote === null;
    }


    /**
     * Return an empty string for *, a table alias for alias.*, or false.
     *
     * @param string $expression
     * @return string|bool
     */
    protected function getCountWildcard($expression)
    {
        if ($expression === '*') {
            return '';
        }
        if (preg_match('/^(`(?:``|[^`])+`|[a-zA-Z_][a-zA-Z0-9_$]*)\.\*$/', $expression, $matches)) {
            return $this->unquoteCountIdentifier($matches[1]);
        }

        return false;
    }


    /**
     * @param string $identifier
     * @return string
     */
    protected function unquoteCountIdentifier($identifier)
    {
        $identifier = trim($identifier);
        $length = strlen($identifier);
        if ($length > 1) {
            $quote = $identifier[0];
            if (($quote === '`' || $quote === "'" || $quote === '"') && $identifier[$length - 1] === $quote) {
                $identifier = substr($identifier, 1, -1);
                if ($quote === '`') {
                    $identifier = str_replace('``', '`', $identifier);
                } else {
                    $identifier = str_replace($quote . $quote, $quote, $identifier);
                    $unescaped = '';
                    $length = strlen($identifier);
                    for ($i = 0; $i < $length; $i++) {
                        if ($identifier[$i] === '\\' && $i + 1 < $length) {
                            $next = $identifier[++$i];
                            $map = ['0' => "\0", 'b' => "\x08", 'n' => "\n", 'r' => "\r", 't' => "\t", 'Z' => "\x1a"];
                            if ($next === '%' || $next === '_') {
                                $unescaped .= '\\' . $next;
                            } elseif (array_key_exists($next, $map)) {
                                $unescaped .= $map[$next];
                            } else {
                                $unescaped .= $next;
                            }
                        } else {
                            $unescaped .= $identifier[$i];
                        }
                    }
                    $identifier = $unescaped;
                }
            }
        }

        return $identifier;
    }


    /**
     * @param string $identifier
     * @return string
     */
    protected function quoteCountIdentifier($identifier)
    {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }


    /**
     * Add tables join to query
     */
    public function addJoins()
    {
        $time = microtime(true);
        // left join is always needed because of TVs
        if (empty($this->config['leftJoin'])) {
            $this->config['leftJoin'] = '[]';
        }

        $joinSequence = ['innerJoin', 'leftJoin', 'rightJoin'];
        if (!empty($this->config['joinSequence'])) {
            if (is_string($this->config['joinSequence'])) {
                $this->config['joinSequence'] = array_map('trim', explode(',', $this->config['joinSequence']));
            }
            if (is_array($this->config['joinSequence'])) {
                $joinSequence = $this->config['joinSequence'];
            }
        }

        foreach ($joinSequence as $join) {
            if (!empty($this->config[$join])) {
                $tmp = $this->config[$join];
                if (is_string($tmp) && ($tmp[0] === '{' || $tmp[0] === '[')) {
                    $tmp = json_decode($tmp, true);
                }
                if ($join == 'leftJoin' && !empty($this->config['tvsJoin'])) {
                    $tmp = array_merge($tmp, $this->config['tvsJoin']);
                }
                foreach ($tmp as $k => $v) {
                    $class = !empty($v['class']) ? $v['class'] : $k;
                    $alias = $this->modx->getAlias(!empty($v['alias']) ? $v['alias'] : $k);
                    $on = !empty($v['on']) ? $v['on'] : [];
                    if (!is_numeric($alias) && !is_numeric($class)) {
                        $this->query->$join($class, $alias, $on);
                        $this->addTime($join . 'ed <i>' . $class . '</i> as <b>' . $alias . '</b>',
                            microtime(true) - $time);
                        $this->aliases[$alias] = $class;
                    } else {
                        $this->addTime('Could not ' . $join . ' <i>' . $class . '</i> as <b>' . $alias . '</b>',
                            microtime(true) - $time);
                    }
                    $time = microtime(true);
                }
            }
        }
    }


    /**
     * Add select of fields
     */
    public function addSelects()
    {
        $time = microtime(true);

        $alias = $this->modx->getAlias($this->config['class']);

        if ($this->config['return'] == 'ids') {
            $this->query->select("`{$alias}`.`{$this->pk}`");
            $this->addTime('Parameter "return" set to "ids", so we select only primary key', microtime(true) - $time);
        } elseif ($tmp = $this->config['select']) {
            if (!is_array($tmp)) {
                $tmp = (!empty($tmp) && ($tmp[0] === '{' || $tmp[0] === '['))
                    ? json_decode($tmp, true)
                    : [$alias => $tmp];
            }
            if (!is_array($tmp)) {
                $tmp = [];
            }
            $tmp = array_merge($tmp, $this->config['tvsSelect']);
            $i = 0;
            foreach ($tmp as $alias => $fields) {
                if (is_numeric($alias)) {
                    $class = $this->config['class'];
                    $alias = $this->modx->getAlias($class);
                } elseif (isset($this->aliases[$alias])) {
                    $class = $this->aliases[$alias];
                } else {
                    $class = class_exists('MODX\Revolution\\' . $alias)
                        ? 'MODX\Revolution\\' . $alias
                        : $alias;
                    $alias = $this->modx->getAlias($class);
                }

                if (is_string($fields) && !preg_match('/\b' . $alias . '\b|\bAS\b|\(|`/i', $fields)) {
                    if ($fields == 'all' || $fields == '*' || empty($fields)) {
                        $fields = ($exclude = $this->sensitiveColumns($class))
                            ? $this->modx->getSelectColumns($class, $alias, '', $exclude, true)
                            : $this->modx->getSelectColumns($class, $alias);
                    } else {
                        $fields = $this->modx->getSelectColumns($class, $alias, '', array_map('trim', explode(',', $fields)));
                    }
                }

                // checkPermissions() needs the main class PK (every
                // component of it) in every row; a select without it made
                // policy checks bind a null PK and leak protected rows
                // (#88). Presence is judged by the field's output name,
                // so `id AS rid` or MD5(id) do not count as the PK.
                $configClass = ltrim($this->config['class'], '\\');
                if (strpos($configClass, '\\') === false) {
                    $configClass = 'MODX\\Revolution\\' . $configClass;
                }
                if (ltrim($class, '\\') === $configClass
                    && !empty($this->config['checkPermissions'])
                ) {
                    foreach (array_map('trim', explode(',', (string)$this->pk)) as $pkComponent) {
                        if ($pkComponent === '' || $this->fieldsContainPk($fields, $pkComponent)) {
                            continue;
                        }
                        $pkColumn = "`{$alias}`.`{$pkComponent}`";
                        if (is_array($fields)) {
                            $fields[] = $pkColumn;
                        } else {
                            $fields = ((string)$fields === '' ? '' : rtrim((string)$fields) . ',') . $pkColumn;
                        }
                    }
                }

                if (!$this->isSafeFragment($fields)) {
                    $this->reject('select', $fields);

                    return;
                }


                if (is_string($fields) && strpos($fields, '(') !== false) {
                    // Commas in functions
                    $fields = preg_replace_callback('/\(.*?\)/', function ($matches) {
                        return str_replace(",", "|", $matches[0]);
                    }, $fields);
                    $fields = explode(',', $fields);
                    foreach ($fields as &$field) {
                        $field = str_replace('|', ',', $field);
                    }
                    $this->query->select($fields);
                    $this->addTime('Added selection of <b>' . $alias . '</b>: <small>' . str_replace('`' . $alias . '`.', '', implode(',', $fields)) . '</small>', microtime(true) - $time);
                } else {
                    $this->query->select($fields);
                    if (is_array($fields)) {
                        $fields = current($fields) . ' AS ' . current(array_flip($fields));
                    }
                    $this->addTime('Added selection of <b>' . $alias . '</b>: <small>' . str_replace('`' . $alias . '`.', '', $fields) . '</small>', microtime(true) - $time);
                }

                $i++;
                $time = microtime(true);
            }
        } else {
            $columns = array_diff(
                array_keys($this->modx->getFieldMeta($this->config['class'])),
                $this->sensitiveColumns($this->config['class'])
            );
            if (!$this->shouldSelectContent()) {
                $key = array_search('content', $columns);
                if ($key !== false) {
                    unset($columns[$key]);
                }
            }
            $this->config['select'] = [$this->config['class'] => implode(',', $columns)];
            $this->addSelects();
        }
    }


    /**
     * Whether a select-fields fragment already produces the PK column
     * under its own name (what FETCH_ASSOC rows will carry as key).
     * Expressions without an AS alias produce their full text as key,
     * so MD5(id) deliberately does not count as containing the PK.
     *
     * @param string|array $fields
     * @param string $pk
     * @return bool
     */
    protected function fieldsContainPk($fields, $pk)
    {
        $list = is_array($fields) ? $fields : $this->splitSelectList((string)$fields);
        foreach ($list as $field) {
            $field = trim((string)$field);
            if ($field === '') {
                continue;
            }
            $key = null;
            if (preg_match('/\bAS\s+`([^`]+)`\s*$/i', $field, $m)) {
                $key = $m[1];
            } elseif (preg_match('/\bAS\s+`?([A-Za-z0-9_]+)`?\s*$/i', $field, $m)) {
                $key = $m[1];
            } elseif (strpos($field, '(') === false
                && preg_match('/(?:`?[\w]+`?\.)?`?([\w]+)`?\s*$/', $field, $m)
            ) {
                $key = $m[1];
            }
            if ($key !== null && strcasecmp($key, $pk) === 0) {
                return true;
            }
        }

        return false;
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
     * Group query by given field
     */
    public function addGrouping()
    {
        if (!empty($this->config['groupby'])) {
            $time = microtime(true);
            $groupby = $this->config['groupby'];
            if (!$this->isSafeFragment($groupby)) {
                $this->reject('groupby', $groupby);

                return;
            }
            $this->query->groupby($groupby);
            $this->addTime('Grouped by <b>' . $groupby . '</b>', microtime(true) - $time);
        }
    }


    /**
     * Add sort to query
     */
    public function addSort()
    {
        $time = microtime(true);
        $alias = $this->modx->getAlias($this->config['class']);
        $tmp = $this->config['sortby'];
        // #63: one validated config direction shared by the PK fallback,
        // the single-field fallback, the sortbyTV fallback and list-form
        // entries below (the loop variable $sortdir shadows the config
        // key inside the loop). An empty/null config direction stays
        // empty ("append nothing") so composite string forms carrying
        // their own per-part directions keep working; garbage strings
        // and non-strings normalize to ASC instead of reaching
        // strtoupper().
        $rawSortDir = $this->config['sortdir'] ?? null;
        $upperSortDir = is_string($rawSortDir) ? strtoupper($rawSortDir) : null;
        $defaultSortDir = $rawSortDir === null
            ? ''
            : ($upperSortDir !== null && in_array($upperSortDir, ['ASC', 'DESC', ''], true) ? $upperSortDir : 'ASC');
        if (empty($tmp) || (is_string($tmp) && in_array(strtolower($tmp), ['resources', 'ids']))) {
            $resources = $alias . '.' . $this->pk . ':IN';
            // #129: addTVFilters() may have nested the user where one
            // level down when grouping it with TV conditions — look
            // for the IN list recursively so FIELD() ordering survives.
            $inList = $this->config['where'][$resources] ?? null;
            if ($inList === null && is_array($this->config['where'] ?? null)) {
                $findInList = static function ($conditions) use (&$findInList, $resources) {
                    foreach ((array)$conditions as $k => $v) {
                        if ($k === $resources) {
                            return $v;
                        }
                        if (is_array($v)) {
                            $found = $findInList($v);
                            if ($found !== null) {
                                return $found;
                            }
                        }
                    }

                    return null;
                };
                $inList = $findInList($this->config['where']);
            }
            if (!empty($inList)) {
                $tmp = [
                    'FIELD(`' . $alias . '`.`' . $this->pk . '`,\'' . implode('\',\'',
                        $inList) . '\')' => '',
                ];
            } else {
                $tmp = [
                    // The synthesized PK fallback always carries an
                    // explicit direction (pinned since #129) — unlike
                    // pass-through forms where '' means "append nothing".
                    $alias . '.' . $this->pk => $defaultSortDir !== '' ? $defaultSortDir : 'ASC',
                ];
            }
        } elseif (is_string($tmp)) {
            if ($tmp[0] === '{' || $tmp[0] === '[') {
                $decoded = json_decode($tmp, true);
                // #63: malformed or empty JSON must not fall through as
                // null/[] into replaceTVCondition() (silently unsorted);
                // treat the raw string as a single sort field (the
                // field validation below then applies).
                $tmp = is_array($decoded) && $decoded !== [] ? $decoded : [$tmp => $defaultSortDir];
            } else {
                $tmp = [$tmp => $defaultSortDir];
            }
        }
        // #63: in list form the TV field lives in a value, not a key —
        // check both (values may carry a trailing direction or backticks)
        // so sortbyTV is not appended twice.
        $sortbyTVAlreadyPresent = false;
        if (!empty($this->config['sortbyTV'])) {
            $normalizedListValues = [];
            foreach ($tmp as $listValue) {
                if (!is_string($listValue)) {
                    continue;
                }
                foreach (explode(',', $listValue) as $listPart) {
                    $normalizedListValues[] = trim(str_replace('`', '', preg_replace('/\s+(ASC|DESC)$/i', '', trim($listPart)) ?? $listPart));
                }
            }
            $sortbyTVAlreadyPresent = array_key_exists($this->config['sortbyTV'], $tmp)
                || in_array($this->config['sortbyTV'], $normalizedListValues, true);
        }
        if (!empty($this->config['sortbyTV']) && !$sortbyTVAlreadyPresent) {
            $tmp2[$this->config['sortbyTV']] = !empty($this->config['sortdirTV'])
                ? $this->config['sortdirTV']
                : $defaultSortDir;
            $tmp = array_merge($tmp2, $tmp);
            if (!empty($this->config['sortbyTVType'])) {
                $tv = strtolower($this->config['sortbyTV']);
                if (array_key_exists($tv, $this->config['tvsJoin'])) {
                    if (!empty($this->config['tvsJoin'][$tv]['tv'])) {
                        $this->config['tvsJoin'][$tv]['tv']['type'] = $this->config['sortbyTVType'];
                    }
                }
            }
        }

        $fields = $this->modx->getFields($this->config['class']);
        $fieldsLower = array_change_key_case($fields, CASE_LOWER);
        $sorts = $this->replaceTVCondition($tmp);
        foreach ($sorts as $sortby => $sortdir) {
            // #63: a list-form entry (numeric key, string value) names
            // the field; the direction comes from &sortdir. A
            // non-string direction (array-of-objects form) is rejected
            // with a warning instead of a TypeError at strtoupper().
            if (is_numeric($sortby) && is_string($sortdir)) {
                $sortby = $sortdir;
                $sortdir = $defaultSortDir;
                if (strpos($sortby, ',') !== false) {
                    // Composite element ("id DESC, username ASC"): keep
                    // the per-part directions as-is (the #118 branch
                    // below preserves them). Append nothing after the
                    // whole column only when its last part already
                    // carries a direction; otherwise the config
                    // direction applies to that last part.
                    if (preg_match('/\s+(ASC|DESC)\s*$/i', $sortby) === 1) {
                        $sortdir = '';
                    }
                } elseif (preg_match('/^(.*?)\s+(ASC|DESC)$/i', trim($sortby), $embeddedMatch) === 1
                    && trim($embeddedMatch[1]) !== ''
                ) {
                    // An embedded trailing direction ("id DESC") wins
                    // over the config direction and is stripped from
                    // the field name, so it is not applied twice.
                    $sortby = trim($embeddedMatch[1]);
                    $sortdir = strtoupper($embeddedMatch[2]);
                }
            } elseif (!is_string($sortdir)) {
                // Name the rejected field when the element carries one
                // (array-of-objects form), not just its numeric index.
                $offending = is_array($sortdir) && $sortdir !== []
                    ? (string)array_key_first($sortdir)
                    : (string)$sortby;
                $this->warnOnce(
                    'sortby-direction:' . $offending,
                    '[pdoTools] Fetch: invalid sort direction (' . gettype($sortdir) . ') for sortby "' . str_replace(["\r", "\n"], ' ', $offending) . '"; element skipped'
                );
                continue;
            }
            $sortby = (string)$sortby;
            if (preg_match_all('#`TV(.*?)`#', $sortby, $matches)) {
                foreach ($matches[1] as $tv) {
                    if (array_key_exists($tv, $this->config['tvsJoin'])) {
                        $params = $this->config['tvsJoin'][$tv]['tv'];
                        switch ($params['type']) {
                            case 'number':
                            case 'decimal':
                                $sortby = preg_replace('#(TV' . $tv . '\.value|`TV' . $tv . '`\.`value`)#',
                                    'CAST($1 AS DECIMAL(13,3))', $sortby);
                                break;
                            case 'int':
                            case 'integer':
                                $sortby = preg_replace('#(TV' . $tv . '\.value|`TV' . $tv . '`\.`value`)#',
                                    'CAST($1 AS SIGNED INTEGER)', $sortby);
                                break;
                            case 'date':
                            case 'datetime':
                                $sortby = preg_replace('#(TV' . $tv . '\.value|`TV' . $tv . '`\.`value`)#',
                                    'CAST($1 AS DATETIME)', $sortby);
                                break;
                        }
                    }
                }
            } elseif (array_key_exists($sortby, $fields)) {
                $sortby = $alias . '.' . $sortby;
            } else {
                // #118: a plain sort field the class does not have (e.g.
                // the snippet default sortby=publishedon queried on a
                // non-modResource class) used to break the whole query
                // with an SQL error. Fall back to PK sorting instead,
                // per comma-separated part (direction words preserved).
                // Functional expressions, TV casts above and fields
                // carrying another alias prefix pass through untouched.
                if (is_string($sortby) && strpos($sortby, '(') === false) {
                    $parts = explode(',', $sortby);
                    foreach ($parts as &$part) {
                        $check = trim(str_replace('`', '', $part));
                        $direction = '';
                        if (preg_match('/^(.*?)\s+(ASC|DESC)$/i', $check, $matches)) {
                            $check = trim($matches[1]);
                            $direction = ' ' . strtoupper($matches[2]);
                        }
                        if ($check === '' || preg_match('/[+\-*\/%]/', $check)) {
                            continue;
                        }
                        $field = $check;
                        if (strpos($check, '.') !== false) {
                            [$prefix, $field] = explode('.', $check, 2);
                            $prefixPos = strrpos($prefix, '\\');
                            if ($prefixPos !== false) {
                                $prefix = substr($prefix, $prefixPos + 1);
                            }
                            if (strcasecmp($prefix, $alias) !== 0) {
                                continue;
                            }
                        }
                        if (!array_key_exists(strtolower($field), $fieldsLower)) {
                            $this->addTime('Sort field <b>' . $field . '</b> not found in class <b>' . $this->config['class'] . '</b>, falling back to PK <b>' . $this->pk . '</b>');
                            $part = $alias . '.' . $this->pk . $direction;
                        }
                    }
                    unset($part);
                    $sortby = implode(',', $parts);
                }
            }
            // Escaping of columns names
            $tmp = explode(',', $sortby);
            array_walk($tmp, function (&$value) {
                if (strpos($value, '`') === false) {
                    $value = preg_replace('#(.*?)\.(.*?)\s#', '`$1`.`$2`', $value);
                }
            });
            $sortby = implode(',', $tmp);
            if (!in_array(strtoupper($sortdir), ['ASC', 'DESC', ''], true)) {
                $sortdir = 'ASC';
            }

            if (!xPDOQuery::isValidClause($sortby)) {
                $message = 'SQL injection attempt detected in sortby column; clause rejected';
                $this->modx->log(xPDO::LOG_LEVEL_ERROR, $message);
                $this->addTime($message . ': ' . $sortby);
            } elseif (!empty($sortby)) {
                $this->query->query['sortby'][] = [
                    'column' => $sortby,
                    'direction' => $sortdir,
                ];
                $this->addTime('Sorted by <b>' . $sortby . '</b>, <b>' . $sortdir . '</b>', microtime(true) - $time);
            }
        }
    }


    /**
     * Set parameters and prepare query
     *
     * @return PDOStatement
     */
    public function prepareQuery()
    {
        if ($limit = (int)$this->config['limit']) {
            $offset = (int)$this->config['offset'];
            $time = microtime(true);
            $this->query->limit($limit, $offset);
            $this->addTime('Limited to <b>' . $limit . '</b>, offset <b>' . $offset . '</b>', microtime(true) - $time);
        }

        return $this->query->prepare();
    }


    /**
     * Add selection of template variables to query
     */
    public function addTVs()
    {
        $time = microtime(true);

        $includeTVs = $this->config['includeTVs'];
        $tvPrefix = !empty($this->config['tvPrefix']) ?
            trim($this->config['tvPrefix'])
            : '';

        // #49: the deprecated includeTVList alias was already merged into
        // includeTVs by setConfig(); nothing to do here anymore.
        if (!empty($this->config['sortbyTV'])) {
            $includeTVs .= empty($includeTVs)
                ? $this->config['sortbyTV']
                : ',' . $this->config['sortbyTV'];
        }

        if (!empty($includeTVs)) {
            $class = !empty($this->config['joinTVsTo'])
                ? $this->config['joinTVsTo']
                : $this->config['class'];
            $alias = $this->modx->getAlias($class);
            if ($alias !== 'modResource' && !in_array($class, $this->modx->classMap[modResource::class])) {
                $this->modx->log(
                    xPDO::LOG_LEVEL_ERROR,
                    '[pdoTools] Could not join TVs to the class "' . $class . '" that is not a subclass of the "modResource". Try to specify correct class in the "joinTVsTo" parameter.');

                    return;
            }

            $tvs = array_map('trim', explode(',', $includeTVs));
            $tvs = array_unique($tvs);
            if (!empty($tvs)) {
                $q = $this->modx->newQuery(modTemplateVar::class, ['name:IN' => $tvs]);
                $q->select('id,name,type,default_text');
                $tstart = microtime(true);
                if ($q->prepare() && $q->stmt->execute()) {
                    $this->modx->queryTime += microtime(true) - $tstart;
                    $this->modx->executedQueries++;
                    $tvs = [];
                    while ($tv = $q->stmt->fetch(PDO::FETCH_ASSOC)) {
                        $name = strtolower($tv['name']);
                        $alias_tv = 'TV' . $name;
                        $this->config['tvsJoin'][$name] = [
                            'class' => modTemplateVarResource::class,
                            'alias' => $alias_tv,
                            'on' => "`{$alias_tv}`.`contentid` = `{$alias}`.`id` AND `{$alias_tv}`.`tmplvarid` = {$tv['id']}",
                            'tv' => $tv,
                        ];
                        $this->config['tvsSelect'][$alias_tv] = ["`{$tvPrefix}{$tv['name']}`" => "IFNULL(`{$alias_tv}`.`value`, {$this->modx->quote($tv['default_text'])})"];
                        $tvs[] = $tv['name'];
                    }

                    $this->addTime('Included list of tvs: <b>' . implode(', ', $tvs) . '</b>', microtime(true) - $time);
                }
            }
        }
    }


    /**
     * Whether category membership can be delegated to core EXISTS predicates.
     *
     * Applies the same gates as the EXISTS branch in
     * additionalConditions(): modResource ancestry, conditions not
     * disabled, a MiniShop3 product class with MS3 enabled and a
     * usable member table, and no parent conditions already present
     * in $where (those suppress the core parents processing, so an
     * adapter must keep its own category scope in that case).
     *
     * @param array $where Current conditions
     * @return bool
     */
    public function supportsCategoryMemberExists($where = [])
    {
        if (!empty($this->config['disableConditions'])
            || !in_array(modResource::class, $this->ancestry, true)
            || $this->categoryMemberTable() === ''
        ) {
            return false;
        }

        return !$this->hasCategoryMemberParentCondition($where);
    }


    /**
     * Member table for the SQL EXISTS path, or '' when the path does
     * not apply (non-product class, MS3 disabled, missing/invalid table).
     * The result is memoized: adapters typically probe the capability
     * and the query build then reuses the same lookup. An invalid
     * table name on a product class is noted in the timings once,
     * at first computation, whichever path asks first.
     *
     * @return string
     */
    protected function categoryMemberTable()
    {
        if ($this->categoryMemberTableCache !== null) {
            return $this->categoryMemberTableCache;
        }
        $class = $this->config['class'] ?? '';
        if (!is_string($class) || $class === '' || !empty($this->config['disableMS3'])) {
            return $this->categoryMemberTableCache = '';
        }
        $resourceMap = $this->modx->classMap[modResource::class] ?? [];
        $isProduct = (is_a($class, 'msProduct', true) || is_a($class, 'MiniShop3\\Model\\msProduct', true))
            && in_array('MiniShop3\\Model\\msCategory', $resourceMap, true);
        if (!$isProduct) {
            return $this->categoryMemberTableCache = '';
        }
        $table = $this->modx->getTableName('MiniShop3\\Model\\msCategoryMember');
        if (!is_string($table) || !preg_match('/^(?:[A-Za-z0-9_]+|`[^`]+`)$/', $table)) {
            $this->addTime('MiniShop3 member table <b>' . (is_string($table) ? $table : gettype($table)) . '</b> is not a plain identifier, category membership falls back to xPDO conditions');

            return $this->categoryMemberTableCache = '';
        }

        return $this->categoryMemberTableCache = $table;
    }


    /**
     * Existing parent conditions disable core parents processing in additionalConditions().
     *
     * This detector intentionally mirrors the suppression check there
     * (key starts with the field name or contains "alias.parent";
     * raw fragments containing the alias and the word parent), and
     * recurses into nested arrays where the core only looks one
     * level deep — conservative on purpose: a false positive only
     * makes the adapter keep its own scope.
     *
     * @param array $where
     * @return bool
     */
    protected function hasCategoryMemberParentCondition($where)
    {
        $alias = $this->modx->getAlias($this->config['class'] ?? '');
        foreach ((array)$where as $key => $value) {
            if (is_string($key)) {
                // xPDO operator prefixes (OR:/AND:/AND NOT:) without an
                // alias are not seen by the core suppression check, but
                // they are still live parent conditions — strip the
                // prefix and apply the same checks as the core.
                $bare = (string)preg_replace('/^(?:OR|AND)(?: NOT)?\s*:\s*/i', '', $key);
                if (strpos($bare, 'parent') === 0 || strpos($bare, $alias . '.parent') !== false) {
                    return true;
                }
            }
            if (is_array($value) && $this->hasCategoryMemberParentCondition($value)) {
                return true;
            }
            if (is_numeric($key) && is_string($value) && strpos($value, $alias) !== false && preg_match('/\bparent\b/i', $value)) {
                return true;
            }
        }

        return false;
    }


    /**
     * This method handles popular parameters and adds conditions to query
     *
     * @param array $where Current conditions
     *
     * @return array
     */
    public function additionalConditions($where = [])
    {
        $config = $this->config;
        $class = $this->config['class'];
        $alias = $this->modx->getAlias($this->config['class']);

        // These rules works only for descendants of modResource
        if (!in_array(modResource::class, $this->ancestry) || !empty($config['disableConditions'])) {
            return $where;
        }
        $time = microtime(true);

        $params = [
            'resources' => 'id',
            'parents' => 'parent',
            'templates' => 'template',
            'showUnpublished' => 'published',
            'showHidden' => 'hidemenu',
            'showDeleted' => 'deleted',
            'hideContainers' => 'isfolder',
            'hideUnsearchable' => 'searchable',
            'showUnsearchable' => 'searchable',
            'context' => 'context_key',
        ];

        // Exclude parameters that may already have been processed.
        // #129: the scan recurses into numeric groups, because
        // addTVFilters() may have nested the user where one level
        // down — raw conditions there must still suppress the
        // corresponding default instead of gaining a contradictory AND.
        $containsCondition = static function ($conditions, $field) use ($alias, &$containsCondition): bool {
            foreach ((array)$conditions as $k => $v) {
                if (is_string($k) && (strpos($k, $field) === 0 || strpos($k, $alias . '.' . $field) !== false)) {
                    return true;
                }
                if (is_array($v) && $containsCondition($v, $field)) {
                    return true;
                }
                if (is_numeric($k) && is_string($v) && strpos($v, $alias) !== false && preg_match('/\b' . $field . '\b/i', $v)) {
                    return true;
                }
            }

            return false;
        };
        foreach ($params as $param => $field) {
            if (isset($config[$param]) && !$containsCondition($where, $field)) {
                $params[$param] = $config[$param];
            } else {
                unset($params[$param]);
            }
        }

        // Process the remaining parameters
        foreach ($params as $param => $value) {
            switch ($param) {
                case 'showUnpublished':
                    if (empty($value)) {
                        $where[$alias . '.published'] = 1;
                    }
                    break;
                case 'showHidden':
                    if (empty($value)) {
                        $where[$alias . '.hidemenu'] = 0;
                    }
                    break;
                case 'showDeleted':
                    if (empty($value)) {
                        $where[$alias . '.deleted'] = 0;
                    }
                    break;
                case 'hideContainers':
                    if (!empty($value)) {
                        $where[$alias . '.isfolder'] = 0;
                    }
                    break;
                case 'hideUnsearchable':
                    if (!empty($value)) {
                        $where[$alias . '.searchable'] = 1;
                    }
                    break;
                case 'showUnsearchable':
                    if (empty($value)) {
                        $where[$alias . '.searchable'] = 1;
                    }
                    break;
                case 'context':
                    if (!empty($value)) {
                        $context = array_map('trim', explode(',', $value));
                        if (!empty($context) && is_array($context)) {
                            if (count($context) === 1) {
                                $where[$alias . '.context_key'] = $context[0];
                            } else {
                                $where[$alias . '.context_key:IN'] = $context;
                            }
                        }
                    }
                    break;
                case 'resources':
                    if (!empty($value)) {
                        $resources = array_map('trim', explode(',', $value));
                        $resources_in = $resources_out = [];
                        foreach ($resources as $v) {
                            if (!is_numeric($v)) {
                                continue;
                            }
                            if ($v < 0) {
                                $resources_out[] = abs($v);
                            } else {
                                $resources_in[] = abs($v);
                            }
                        }
                        if (!empty($resources_in)) {
                            $where[$alias . '.id:IN'] = $resources_in;
                        }
                        if (!empty($resources_out)) {
                            $where[$alias . '.id:NOT IN'] = $resources_out;
                        }
                    }
                    break;
                case 'parents':
                    // Programmatic calls may pass parents as an array;
                    // normalize before the empty() check so [0] and '0'
                    // stay equivalent (both empty for empty()), and
                    // explode() never sees an array in PHP 8 (#70).
                    if (is_array($value)) {
                        $value = implode(',', array_filter($value, 'is_scalar'));
                    }
                    if (!empty($value)) {
                        $parents = array_map('trim', explode(',', (string)$value));
                        $parents_in = $parents_out = [];
                        foreach ($parents as $v) {
                            if (!is_numeric($v)) {
                                continue;
                            }
                            if ($v[0] === '-') {
                                $parents_out[] = abs($v);
                            } else {
                                $parents_in[] = abs($v);
                            }
                        }
                        $depth = (isset($config['depth']) && $config['depth'] !== '')
                            ? (int)$config['depth']
                            : 10;
                        if (!empty($depth) && $depth > 0) {
                            $pids = [];
                            $q = $this->modx->newQuery($class, ['id:IN' => array_merge($parents_in, $parents_out)]);
                            $q->select('id,context_key');
                            $tstart = microtime(true);
                            if ($q->prepare() && $q->stmt->execute()) {
                                $this->modx->queryTime += microtime(true) - $tstart;
                                $this->modx->executedQueries++;
                                while ($row = $q->stmt->fetch(PDO::FETCH_ASSOC)) {
                                    $pids[$row['id']] = $row['context_key'];
                                }
                            }
                            foreach ($pids as $k => $v) {
                                if (!is_numeric($k)) {
                                    continue;
                                } elseif (in_array($k, $parents_in)) {
                                    $parents_in = array_merge($parents_in,
                                        $this->modx->getChildIds($k, $depth, ['context' => $v]));
                                } else {
                                    $parents_out = array_merge($parents_out,
                                        $this->modx->getChildIds($k, $depth, ['context' => $v]));
                                }
                            }
                            if (empty($parents_in)) {
                                $parents_in = $this->modx->getChildIds(0, $depth, ['context' => $this->config['context']]);
                            }
                        }
                        // Support of MiniShop3 extra categories via SQL EXISTS
                        $memberTable = $this->categoryMemberTable();
                        $escapedAlias = str_replace('`', '``', $alias);

                        // Add parent to conditions
                        if (!empty($parents_in)) {
                            $inList = implode(',', array_map('intval', $parents_in));
                            if (!empty($memberTable)) {
                                $parentCond = "`{$escapedAlias}`.`parent` IN ({$inList})";
                                if (!empty($this->config['includeParents'])) {
                                    $parentCond .= " OR `{$escapedAlias}`.`id` IN ({$inList})";
                                }
                                $existsCond = "EXISTS (SELECT 1 FROM {$memberTable} `cm` WHERE `cm`.`product_id` = `{$escapedAlias}`.`id` AND `cm`.`category_id` IN ({$inList}))";
                                $where[] = "({$parentCond} OR {$existsCond})";
                            } elseif (!empty($this->config['includeParents'])) {
                                $where[] = [
                                    $alias . '.parent:IN' => $parents_in,
                                    'OR:' . $alias . '.id:IN' => $parents_in,
                                ];
                            } else {
                                $where[$alias . '.parent:IN'] = $parents_in;
                            }
                        }

                        if (!empty($parents_out)) {
                            // Exclusions are independent, so they win when include/exclude overlap.
                            $outList = implode(',', array_map('intval', $parents_out));
                            if (!empty($memberTable)) {
                                $where[] = "`{$escapedAlias}`.`parent` NOT IN ({$outList})";
                                $where[] = "NOT EXISTS (SELECT 1 FROM {$memberTable} `cmo` WHERE `cmo`.`product_id` = `{$escapedAlias}`.`id` AND `cmo`.`category_id` IN ({$outList}))";
                                if (!empty($this->config['includeParents'])) {
                                    $where[] = "`{$escapedAlias}`.`id` NOT IN ({$outList})";
                                }
                            } elseif (!empty($this->config['includeParents'])) {
                                $where[] = [
                                    $alias . '.parent:NOT IN' => $parents_out,
                                    'AND:' . $alias . '.id:NOT IN' => $parents_out,
                                ];
                            } else {
                                $where[$alias . '.parent:NOT IN'] = $parents_out;
                            }
                        }
                    }
                    break;
                case 'templates':
                    if (!empty($value)) {
                        $templates = array_map('trim', explode(',', $value));
                        $templates_in = $templates_out = [];
                        foreach ($templates as $v) {
                            if (!is_numeric($v)) {
                                continue;
                            }
                            if ($v[0] == '-') {
                                $templates_out[] = abs($v);
                            } else {
                                $templates_in[] = abs($v);
                            }
                        }
                        if (!empty($templates_in)) {
                            $where[$alias . '.template:IN'] = $templates_in;
                        }
                        if (!empty($templates_out)) {
                            $where[$alias . '.template:NOT IN'] = $templates_out;
                        }
                    }
                    break;
            }
        }
        $this->config['where'] = $where;

        $this->addTime('Processed additional conditions', microtime(true) - $time);

        return $where;
    }


    /**
     * Convert tvFilters string to SQL and add to "where" condition
     * This algorithm taken from snippet getResources by opengeek
     */
    public function addTVFilters()
    {
        $time = microtime(true);

        // Strict empty check: the string '0' is a valid bare filter value
        // and must not be discarded by empty() (#55).
        if (!isset($this->config['tvFilters']) || $this->config['tvFilters'] === '' || $this->config['tvFilters'] === []) {
            return;
        }
        $tvFiltersAndDelimiter = $this->config['tvFiltersAndDelimiter'];
        $tvFiltersOrDelimiter = $this->config['tvFiltersOrDelimiter'];

        $tvFilters = array_map('trim', explode($tvFiltersOrDelimiter, $this->config['tvFilters']));
        $operators = [
            '<=>' => '<=>',
            '===' => '=',
            '!==' => '!=',
            '<>' => '<>',
            '==' => 'LIKE',
            '!=' => 'NOT LIKE',
            '<<' => '<',
            '<=' => '<=',
            '=<' => '=<',
            '>>' => '>',
            '>=' => '>=',
            '=>' => '=>',
        ];

        $includeTVs = !empty($this->config['includeTVs'])
            ? array_map('trim', explode(',', $this->config['includeTVs']))
            : [];
        // Bare tvFilters values search only the TVs configured up front.
        // Snapshot them before the loop below mutates $includeTVs with
        // specific-filter names, so bare expansion is order-independent
        // and does not leak TVs between OR groups (#55).
        $bareTVs = array_values(array_unique(array_filter(
            $includeTVs,
            static fn($tv) => $tv !== ''
        )));
        // #129: every where form reaches addTVFilters() intact via the
        // shared decoder; previously an array-form where was dropped
        // here and replaced by the TV conditions only.
        $where = !empty($this->config['where'])
            ? $this->decodeConditionValue($this->config['where'])
            : [];

        $conditions = [];
        foreach ($tvFilters as $tvFilter) {
            $condition = [];
            $filters = explode($tvFiltersAndDelimiter, $tvFilter);
            foreach ($filters as $filter) {
                $operator = null;
                $sqlOperator = 'LIKE';
                foreach ($operators as $op => $opSymbol) {
                    if (strpos($filter, $op, 1) !== false) {
                        $operator = $op;
                        $sqlOperator = $opSymbol;
                        break;
                    }
                }
                if ($operator === null) {
                    // Bare value form promised by the lexicon: search the
                    // value in any TV from includeTVs. Without included TVs
                    // the filter cannot be applied and is skipped instead
                    // of degenerating into a `value LIKE ''` condition (#55).
                    $value = trim($filter);
                    if ($value !== '' && !empty($bareTVs)) {
                        $quoted = is_numeric($value) ? $value : $this->modx->quote($value);
                        $ors = [];
                        foreach ($bareTVs as $tvName) {
                            $ors[] = $tvName . ' LIKE ' . $quoted;
                        }
                        $condition[] = '(' . implode(' OR ', $ors) . ')';
                    } elseif ($value !== '') {
                        $this->addTime('Skipped bare tvFilters value without includeTVs: ' . $value);
                    }
                    continue;
                }
                $filter = array_map('trim', explode($operator, $filter, 2));
                if (!in_array($filter[0], $includeTVs)) {
                    $includeTVs[] = $filter[0];
                }
                if (!is_numeric($filter[1])) {
                    $condition[] = $filter[0] . ' ' . $sqlOperator . ' ' . $this->modx->quote($filter[1]);
                } else {
                    $condition[] = $filter[0] . ' ' . $sqlOperator . ' ' . $filter[1];
                }
            }
            if (!empty($condition)) {
                $conditions[] = implode(' AND ', $condition);
            }
        }
        $tvWhere = [];
        if (count($conditions) > 1) {
            $tvWhere[] = '((' . implode(') OR (', $conditions) . '))';
        } elseif (!empty($conditions)) {
            $tvWhere[] = $conditions[0];
        }
        if (!empty($tvWhere)) {
            // #129: keep the user where as its own AND group when TV
            // conditions are appended. Appending flat entries to a
            // flat OR chain would bind them to the last OR branch
            // only (SQL AND precedence over OR).
            $where = !empty($where) ? array_merge([$where], $tvWhere) : $tvWhere;
        }

        $this->config['includeTVs'] = implode(',', $includeTVs);
        $this->config['where'] = $where;
        $this->addTime('Added TVs filters', microtime(true) - $time);
    }


    /**
     * Replaces tv fields to full name format.
     * For example, field "test" will be replaced with "TVtest.value", if template variable "test" was joined in query.
     *
     * @param array $array Array for replacement
     *
     * @return array $sorts Array with replaced conditions
     */
    public function replaceTVCondition(array $array)
    {
        if (empty($this->config['tvsJoin'])) {
            return $array;
        }

        $time = microtime(true);
        $tvs = implode('|', array_keys($this->config['tvsJoin']));

        $sorts = [];
        foreach ($array as $k => $v) {
            $callback = function ($matches) {
                return '`TV' . strtolower($matches[1]) . '`.`value`';
            };
            if (is_numeric($k) && is_string($v)) {
                $tmp = preg_replace_callback('/\b(' . $tvs . ')\b/i', $callback, $v);
                $sorts[$k] = $tmp;
            } elseif (is_numeric($k) && is_array($v)) {
                $sorts[$k] = $this->replaceTVCondition($v);
            } else {
                $tmp = preg_replace_callback('/\b(' . $tvs . ')\b/i', $callback, $k);
                $sorts[$tmp] = $v;
            }
        }
        $this->addTime('Replaced TV conditions', microtime(true) - $time);

        return $sorts;
    }


    /**
     * Alias for getArray method
     *
     * @param $class
     * @param string $where
     * @param array $config
     *
     * @return array
     */
    public function getObject($class, $where = '', $config = [])
    {
        return $this->getArray($class, $where, $config);
    }


    /**
     * PDO replacement for modX::getObject()
     * Returns array instead of object
     *
     * @param $class
     * @param string $where
     * @param array $config
     *
     * @return array
     */
    public function getArray($class, $where = '', $config = [])
    {
        $config['limit'] = 1;
        $rows = $this->getCollection($class, $where, $config);

        return !empty($rows[0])
            ? $rows[0]
            : [];
    }


    /**
     * Class used for the fresh instance inside getCollection().
     *
     * An explicitly created subclass instance keeps its own class;
     * a plain Fetch instance honours the pdotools_fetch_class setting
     * (the same class the service factory in bootstrap.php creates),
     * so the configured subclass is not lost on this path (#87).
     * An unset, malformed or non-instantiable setting falls back to the
     * current class.
     *
     * @return string
     */
    protected function resolveCollectionClass()
    {
        if (static::class !== self::class) {
            return static::class;
        }
        $configuredClass = $this->modx->getOption('pdotools_fetch_class', null, '', true);
        if (!is_string($configuredClass)) {
            return static::class;
        }
        $configuredClass = ltrim(trim($configuredClass), '\\');
        if ($configuredClass === '' || strcasecmp($configuredClass, self::class) === 0) {
            return static::class;
        }
        if (!is_subclass_of($configuredClass, self::class)) {
            return static::class;
        }
        // A subclass we cannot construct with the three arguments passed
        // in getCollection() below must fall back instead of failing
        // every getCollection() call.
        $reflection = new \ReflectionClass($configuredClass);
        $constructor = $reflection->getConstructor();
        if (!$reflection->isInstantiable()
            || ($constructor !== null
                && (!$constructor->isPublic() || $constructor->getNumberOfRequiredParameters() > 3))
        ) {
            return static::class;
        }

        return $reflection->getName();
    }


    /**
     * PDO replacement for modX::getCollection()
     *
     * @param string $class
     * @param string|int|array $where
     * @param array $config
     *
     * @return array|boolean
     */
    public function getCollection($class, $where = '', array $config = [])
    {
        $fetchClass = $this->resolveCollectionClass();
        $instance = new $fetchClass($this->modx, $config, $this->fenom);

        $config['class'] = $class;
        $config['limit'] = !isset($config['limit'])
            ? 0
            : (int)$config['limit'];
        if (!empty($where)) {
            unset($config['where']);
            if (is_numeric($where)) {
                $where = [$instance->modx->getPK($class) => (int)$where];
            } elseif (is_string($where) && ($where[0] === '{' || $where[0] === '[')) {
                $where = json_decode($where, true);
            }
            if (is_array($where)) {
                $config['where'] = $where;
            }
        }

        $instance->setConfig($config, true);
        $instance->makeQuery();
        $instance->addTVFilters();
        $instance->addTVs();
        $instance->addJoins();
        $instance->addGrouping();
        $instance->addSelects();
        $instance->addWhere();
        $instance->addSort();
        $instance->prepareQuery();
        if (!$instance->isQueryAllowed()) {
            // Keep the timings placeholder populated on the reject path
            // too, exactly like the success path below (#50).
            $this->modx->setPlaceholder('pdoTools.log', $instance->getTime());

            return [];
        }
        $instance->modx->exec('SET SQL_BIG_SELECTS = 1');
        $instance->addTime('SQL prepared <small>"' . $instance->query->toSQL() . '"</small>');

        $rows = '';
        $tstart = microtime(true);
        if ($instance->query->stmt->execute()) {
            $instance->addTime('SQL executed', microtime(true) - $tstart);
            $instance->modx->queryTime += microtime(true) - $tstart;
            $instance->modx->executedQueries++;
            $tstart = microtime(true);
            if (!$rows = $instance->query->stmt->fetchAll(PDO::FETCH_ASSOC)) {
                $rows = [];
            } else {
                $rows = $instance->checkPermissions($rows);
                $rows = $instance->prepareRows($rows);
            }
            $instance->addTime('Total rows: ' . count($rows));
            $instance->addTime('Rows are fetched', microtime(true) - $tstart);
        } else {
            $errors = $instance->query->stmt->errorInfo();
            $instance->modx->log(modX::LOG_LEVEL_ERROR,
                '[pdoTools] Could not load collection of "' . $class . '": Error ' . $errors[0] . ': ' . $errors[2]);
            $instance->addTime('Could not process query, error #' . $errors[1] . ': ' . $errors[2]);
        }

        $this->modx->setPlaceholder('pdoTools.log', $instance->getTime());

        return $rows;
    }


    /**
     * Gets all of the child objects ids for a given object.
     *
     * @param string $class Object class
     * @param integer $id The object parent id for the starting node.
     * @param integer $depth How many levels max to search for children (default 10).
     * @param array $options An array of options, such as 'where','parent_field','depth', 'sortby' etc.
     *
     * @return array
     */
    public function getChildIds($class, $id, $depth = 10, array $options = [])
    {
        $ids = [];
        $where = isset($options['where']) && is_array($options['where'])
            ? $options['where']
            : [];
        $id_field = !empty($options['id_field'])
            ? $options['id_field']
            : 'id';
        $parent_field = !empty($options['parent_field'])
            ? $options['parent_field']
            : 'parent';
        if (empty($options['select'])) {
            $options['select'] = $id_field;
        }
        $options['return'] = 'ids';

        if ($id !== null && (int)$depth >= 1) {
            $where[$parent_field] = (int)$id;
            $children = $this->getCollection($class, $where, $options);
            foreach ($children as $child) {
                $ids[] = $child[$id_field];
                if ($tmp = $this->getChildIds($class, $child[$id_field], $depth - 1, $options)) {
                    $ids = array_merge($ids, $tmp);
                }
            }
        }

        return $ids;
    }
}
