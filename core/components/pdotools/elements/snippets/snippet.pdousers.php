<?php

use ModxPro\PdoTools\Fetch;
use MODX\Revolution\modUser;
use MODX\Revolution\modUserGroup;
use MODX\Revolution\modUserGroupMember;
use MODX\Revolution\modUserGroupRole;
use MODX\Revolution\modUserProfile;

/** @var array $scriptProperties */
/** @var \MODX\Revolution\modX $modx */

if (!empty($returnIds)) {
    $scriptProperties['return'] = $return = 'ids';
} elseif (!isset($return)) {
    $scriptProperties['return'] = $return = 'chunks';
}
// &class must be resolved once, before the Fetch service is created
// and before anything is derived from it: previously the raw value
// leaked into the final array_merge() and changed only the FROM
// table, breaking the SQL built for modUser (#47).
$class = modUser::class;
$classWarning = '';
$requestedClass = trim((string)($scriptProperties['class'] ?? ''));
if ($requestedClass !== '') {
    $requestedClass = ltrim($requestedClass, '\\');
    if (strpos($requestedClass, '\\') === false && class_exists('MODX\\Revolution\\' . $requestedClass)) {
        $requestedClass = 'MODX\\Revolution\\' . $requestedClass;
    }
    if (class_exists($requestedClass)) {
        // Canonicalize case: xPDO class maps are case-sensitive.
        $requestedClass = (new \ReflectionClass($requestedClass))->getName();
    }
    if ($requestedClass === modUser::class || is_subclass_of($requestedClass, modUser::class)) {
        $class = $requestedClass;
    } else {
        $safeRequestedClass = str_replace(["\r", "\n"], ' ', $requestedClass);
        $classWarning = '[pdoTools] pdoUsers: class "' . $safeRequestedClass . '" is not modUser or a subclass of it, falling back to modUser.';
    }
}
$scriptProperties['class'] = $class;

$modx->services['pdotools_config'] = $scriptProperties;
$pdoFetch = $modx->services->get(Fetch::class);
$pdoFetch->addTime('pdoTools loaded');
if ($classWarning !== '') {
    $modx->log(\MODX\Revolution\modX::LOG_LEVEL_WARN, $classWarning);
    $pdoFetch->addTime($classWarning);
}
$alias_class = $modx->getAlias($class);
$profile = modUserProfile::class;
$alias_profile = $modx->getAlias($profile);
$member = modUserGroupMember::class;
$alias_member = $modx->getAlias($member);

// Start building "Where" expression
$where = [];
if (empty($showInactive)) {
    $where[$alias_class . '.active'] = 1;
}
if (empty($showBlocked)) {
    $where[$alias_profile . '.blocked'] = 0;
}

// Add users profiles and groups
$innerJoin = [
    $profile => ['class' => $profile, 'alias' => $alias_profile, 'on' => "$alias_class.id = $alias_profile.internalKey"],
];

// Filter by users, groups and roles
$tmp = [
    'users' => [
        'class' => $class,
        'name' => 'username',
        'join' => $alias_class . '.id',
    ],
    'groups' => [
        'class' => modUserGroup::class,
        'name' => 'name',
        'join' => $alias_member . '.user_group',
    ],
    'roles' => [
        'class' => modUserGroupRole::class,
        'name' => 'name',
        'join' => $alias_member . '.role',
    ],
];
$excludeUserIds = [];
$forceEmptyResult = false;
// Case-folding must cover non-ASCII names (ci collations fold them,
// plain strtolower() does not) (#62 re-review).
$foldCase = static function ($value) {
    $value = (string)$value;
    return function_exists('mb_strtolower') ? mb_strtolower($value) : strtolower($value);
};
foreach ($tmp as $k => $p) {
    if (!empty($$k)) {
        $$k = array_map('trim', explode(',', $$k));
        ${$k . '_in'} = ${$k . '_out'} = $fetch_in = $fetch_out = [];
        foreach ($$k as $v) {
            if ($v === '' || $v === '-') {
                continue;
            }
            if (is_numeric($v)) {
                if ($v[0] == '-') {
                    ${$k . '_out'}[] = abs($v);
                } else {
                    ${$k . '_in'}[] = abs($v);
                }
            } else {
                if ($v[0] == '-') {
                    $fetch_out[] = substr($v, 1);
                } else {
                    $fetch_in[] = $v;
                }
            }
        }

        $foundFetchIn = $foundFetchOut = [];
        $lookupOk = true;
        if (!empty($fetch_in) || !empty($fetch_out)) {
            // The lookup may return names in DB case while the tag used
            // another case (ci collations): classify case-insensitively.
            $fetchInMap = array_fill_keys(array_map($foldCase, $fetch_in), true);
            $fetchOutMap = array_fill_keys(array_map($foldCase, $fetch_out), true);
            $q = $modx->newQuery($p['class'], [$p['name'] . ':IN' => array_merge($fetch_in, $fetch_out)]);
            $q->select('id,' . $p['name']);
            $tstart = microtime(true);
            if ($q->prepare() && $q->stmt->execute()) {
                $modx->queryTime += microtime(true) - $tstart;
                $modx->executedQueries++;
                while ($row = $q->stmt->fetch(PDO::FETCH_ASSOC)) {
                    $lowerRowName = $foldCase((string)$row[$p['name']]);
                    $isIn = isset($fetchInMap[$lowerRowName]);
                    $isOut = isset($fetchOutMap[$lowerRowName]);
                    if ($isIn) {
                        ${$k . '_in'}[] = $row['id'];
                        $foundFetchIn[$lowerRowName] = true;
                        if ($isOut) {
                            $foundFetchOut[$lowerRowName] = true;
                        }
                    } elseif ($isOut) {
                        ${$k . '_out'}[] = $row['id'];
                        $foundFetchOut[$lowerRowName] = true;
                    }
                }
            } else {
                // A failed lookup must not masquerade as unresolved
                // names (previous fail-open behaviour is kept here).
                $lookupOk = false;
            }
        }

        // #62: names that resolved to nothing must not silently drop
        // the filter. Warn about every unresolved name; a positive
        // filter that resolved to an empty id list forces an empty
        // result instead of showing everyone.
        if ($lookupOk) {
            $unresolvedIn = [];
            foreach ($fetch_in as $name) {
                if (!isset($foundFetchIn[$foldCase($name)])) {
                    $unresolvedIn[] = $name;
                }
            }
            $unresolvedOut = [];
            foreach ($fetch_out as $name) {
                if (!isset($foundFetchOut[$foldCase($name)])) {
                    $unresolvedOut[] = $name;
                }
            }
            $unresolvedIn = array_values(array_unique($unresolvedIn));
            $unresolvedOut = array_values(array_unique($unresolvedOut));
            if (!empty($unresolvedIn) || !empty($unresolvedOut)) {
                $clean = static fn($names) => str_replace(["\r", "\n"], ' ', implode(',', $names));
                $parts = [];
                if (!empty($unresolvedIn)) {
                    $parts[] = 'unresolved &' . $k . ' name(s): ' . $clean($unresolvedIn);
                }
                if (!empty($unresolvedOut)) {
                    $parts[] = 'unresolved excluded &' . $k . ' name(s): -' . $clean($unresolvedOut);
                }
                $message = '[pdoTools] pdoUsers: ' . implode('; ', $parts) . '.';
                $modx->log(\MODX\Revolution\modX::LOG_LEVEL_WARN, $message);
                $pdoFetch->addTime($message);
            }
            if (!empty($fetch_in) && empty(${$k . '_in'})) {
                $where[$alias_class . '.id:IN'] = [0];
                $forceEmptyResult = true;
            }
        }

        if (!empty(${$k . '_in'})) {
            $where[$p['join'] . ':IN'] = ${$k . '_in'};
        }
        if (!empty(${$k . '_out'})) {
            if ($k === 'users') {
                $where[$p['join'] . ':NOT IN'] = ${$k . '_out'};
            } else {
                // #61: exclude the users themselves, not the membership
                // row — a NOT IN on user_group/role lets a user through
                // via any other membership row.
                $memberField = substr($p['join'], strpos($p['join'], '.') + 1);
                $mq = $modx->newQuery($member, [$memberField . ':IN' => ${$k . '_out'}]);
                $mq->select('member');
                $mtstart = microtime(true);
                if ($mq->prepare() && $mq->stmt->execute()) {
                    $modx->queryTime += microtime(true) - $mtstart;
                    $modx->executedQueries++;
                    while ($mrow = $mq->stmt->fetch(PDO::FETCH_ASSOC)) {
                        if (!empty($mrow['member'])) {
                            $excludeUserIds[] = $mrow['member'];
                        }
                    }
                }
            }
        }
    }
}

if (!empty($excludeUserIds)) {
    $where[$alias_class . '.id:NOT IN'] = array_values(array_unique(array_merge(
        $excludeUserIds,
        $where[$alias_class . '.id:NOT IN'] ?? []
    )));
}

// The membership join is only needed for positive group/role
// filters; exclusions above work on the user id directly (#61). It
// stays when a custom where/select/sortby/groupby references the
// member alias, so such queries keep working in exclusion-only calls.
$customRefsMember = false;
foreach (['where', 'innerJoin', 'select', 'sortby', 'groupby'] as $customKey) {
    $customValue = $scriptProperties[$customKey] ?? null;
    if (is_string($customValue) && strpos($customValue, $alias_member) !== false) {
        $customRefsMember = true;
        break;
    }
    if (is_array($customValue) && strpos((string)json_encode($customValue), $alias_member) !== false) {
        $customRefsMember = true;
        break;
    }
}
if (!empty($groups_in) || !empty($roles_in) || $customRefsMember) {
    $innerJoin[$alias_member] = ['class' => $member, 'alias' => $alias_member, 'on' => "$alias_class.id = $alias_member.member"];
}

// Fields to select
$select = [
    $profile => implode(',', array_diff(array_keys($modx->getFieldMeta($profile)), ['sessionid'])),
    $class => implode(',', array_diff(array_keys($modx->getFieldMeta($class)), ['password', 'cachepwd', 'salt', 'session_stale', 'remote_key', 'remote_data', 'hash_class'])),
];

// Add custom parameters
$computedNotIn = $where[$alias_class . '.id:NOT IN'] ?? null;
foreach (['where', 'innerJoin', 'select'] as $v) {
    if (!empty($scriptProperties[$v])) {
        $tmp = $scriptProperties[$v];
        if (!is_array($tmp)) {
            $decoded = is_string($tmp) ? json_decode($tmp, true) : null;
            $tmp = $decoded;
            if (!is_array($tmp) && $v === 'select' && is_string($scriptProperties[$v])) {
                $rawSelect = trim($scriptProperties[$v]);
                if (is_string($decoded)) {
                    $rawSelect = $decoded;
                }
                if ($rawSelect !== '' && $rawSelect[0] !== '{' && $rawSelect[0] !== '[') {
                    // #64: a plain comma-separated &select string (the
                    // documented form) applies to the user class fields.
                    $tmp = [$class => $rawSelect];
                } elseif ($rawSelect !== '' && ($rawSelect[0] === '{' || $rawSelect[0] === '[')) {
                    $message = '[pdoTools] pdoUsers: &select looks like JSON but cannot be decoded, ignoring it.';
                    $modx->log(\MODX\Revolution\modX::LOG_LEVEL_WARN, $message);
                    $pdoFetch->addTime($message);
                }
            }
        }
        if (is_array($tmp)) {
            $$v = array_merge($$v, $tmp);
        }
    }
    unset($scriptProperties[$v]);
}
if ($computedNotIn !== null) {
    // A custom where with the same key must not silently drop the
    // computed exclusions — union them back in (#61 re-review).
    $where[$alias_class . '.id:NOT IN'] = array_values(array_unique(array_merge(
        (array)$computedNotIn,
        (array)($where[$alias_class . '.id:NOT IN'] ?? [])
    )));
}
if ($forceEmptyResult) {
    // A custom where with the same key must not resurrect rows for a
    // positive filter that resolved to nothing (#62 re-review).
    $where[$alias_class . '.id:IN'] = [0];
}
$pdoFetch->addTime('Conditions prepared');

$default = [
    'class' => $class,
    'innerJoin' => $innerJoin,
    'where' => $where,
    'select' => $select,
    'groupby' => $alias_class . '.id',
    'sortby' => $alias_class . '.id',
    'sortdir' => 'ASC',
    'fastMode' => false,
    'return' => $return,
    'disableConditions' => true,
];

if (!empty($users_in) && (empty($scriptProperties['sortby']) || $scriptProperties['sortby'] == $alias_class . '.id')) {
    $scriptProperties['sortby'] = "find_in_set(`$alias_class`.`id`,'" . implode(',', $users_in) . "')";
    $scriptProperties['sortdir'] = '';
}

// Resource-only parameters have no effect for modUser and must not
// leak to Fetch: TV parameters make it log an error per call,
// &useWeblinkUrl would fabricate a resource URL from the user id,
// and there is no content column to include (#64). &includeTVList,
// &sortbyTV and &tvFilters resurrect the same TV paths inside Fetch,
// so they are gated here too.
$ignoredResourceParams = [];
foreach (['includeTVs', 'includeTVList', 'sortbyTV', 'tvFilters', 'prepareTVs', 'processTVs', 'includeContent', 'useWeblinkUrl'] as $resourceParam) {
    $resourceValue = $scriptProperties[$resourceParam] ?? null;
    if (!empty($resourceValue) && !(is_string($resourceValue) && strtolower($resourceValue) === 'false')) {
        $ignoredResourceParams[] = '&' . $resourceParam;
    }
    unset($scriptProperties[$resourceParam]);
}
if (!empty($ignoredResourceParams)) {
    $message = '[pdoTools] pdoUsers: ' . implode(', ', $ignoredResourceParams)
        . ' not supported for modUser and ignored.';
    $modx->log(\MODX\Revolution\modX::LOG_LEVEL_WARN, $message);
    $pdoFetch->addTime($message);
}

// Merge all properties and run!
$pdoFetch->addTime('Query parameters ready');
$pdoFetch->setConfig(array_merge($default, $scriptProperties), false);
$output = $pdoFetch->run();

$log = '';
if ($modx->user->isAuthenticated('mgr') && !empty($showLog)) {
    $modx->setPlaceholder('pdoUsersLog',  print_r($pdoFetch->getTime(), true));
}

// Return output
if (!empty($returnIds)) {
    if (!empty($toPlaceholder)) {
        $modx->setPlaceholder($toPlaceholder, $output);
    } else {
        return $output;
    }
} elseif ($return === 'data') {
    // #65: honor toPlaceholder/toSeparatePlaceholders in data mode too
    // (as pdoNeighbors/pdoCrumbs do), then return the array for
    // programmatic callers.
    if (!empty($toSeparatePlaceholders)) {
        $modx->setPlaceholders($output, $toSeparatePlaceholders);
    }
    if (!empty($toPlaceholder)) {
        $modx->setPlaceholder($toPlaceholder, $output);
    }

    return $output;
} elseif (!empty($toSeparatePlaceholders)) {
    $modx->setPlaceholders($output, $toSeparatePlaceholders);
} else {
    if (!empty($tplWrapper) && (!empty($wrapIfEmpty) || !empty($output))) {
        $output = $pdoFetch->getChunk($tplWrapper, ['output' => $output], $pdoFetch->config('fastMode'));
    }

    if (!empty($toPlaceholder)) {
        $modx->setPlaceholder($toPlaceholder, $output);
    } else {
        return $output;
    }
}
