<?php
/**
 * Default English Lexicon Entries for pdoTools
 *
 * @package pdotools
 * @subpackage lexicon
 * @language en
 */
$_lang['pdotools'] = 'pdoTools';

$_lang['area_pdotools_main'] = 'Main';

$_lang['setting_pdotools_elements_path'] = 'Path to elements';
$_lang['setting_pdotools_elements_path_desc'] = 'Directory with file elements to load via @FILE binding.';
$_lang['setting_pdotools_cache_path'] = 'Cache path';
$_lang['setting_pdotools_cache_path_desc'] = 'Directory for compiled Fenom templates. Placeholder {core_path} is expanded on init.';
$_lang['setting_pdotools_fenom_syntax'] = 'Fenom syntax pattern';
$_lang['setting_pdotools_fenom_syntax_desc'] = 'PCRE pattern delimiting Fenom syntax in templates. Leave the default unless you know what you are doing.';
$_lang['setting_pdotools_file_chunk_extensions'] = 'File chunk extensions';
$_lang['setting_pdotools_file_chunk_extensions_desc'] = 'Comma separated list of file extensions recognized as file chunks for @FILE bindings.';
$_lang['setting_pdotools_remove_user_sensitive_data'] = 'Remove sensitive user data';
$_lang['setting_pdotools_remove_user_sensitive_data_desc'] = 'Strip password/session fields from user rows and reject queries selecting them.';
$_lang['setting_pdotools_fenom_default'] = 'Use Fenom for chunks';
$_lang['setting_pdotools_fenom_default_desc'] = 'pdoTools snippets will use the templating engine Fenom for chunk processing.';
$_lang['setting_pdotools_fenom_parser'] = 'Use Fenom for pages';
$_lang['setting_pdotools_fenom_parser_desc'] = 'pdoParser will use the templating engine Fenom when processing pages and site templates. Of course, it must be activated.';
$_lang['setting_pdotools_fenom_php'] = 'Allow PHP in Fenom';
$_lang['setting_pdotools_fenom_php_desc'] = 'If enabled, you can use PHP functions in templates and chunks, for example {$.php.phpinfo()}.';
$_lang['setting_pdotools_fenom_safe_input'] = 'Safe request accessors in Fenom';
$_lang['setting_pdotools_fenom_safe_input_desc'] = 'If enabled, {$.get}, {$.post}, {$.request}, {$.cookie}, {$.server} and {$.files} return values in which "{", "}", "[[" and "]]" are HTML entities, so request data can never be executed as Fenom or MODX code. Strongly recommended when "Use Fenom for pages" is enabled.';
$_lang['setting_pdotools_sanitize_request'] = 'Remove Fenom syntax from request';
$_lang['setting_pdotools_sanitize_request_desc'] = 'Comma separated list of get, post, cookie. When "Use Fenom for pages" is enabled, "{" and "}" are removed from these request variables on front-end requests, like MODX removes "[[" and "]]". Empty to disable. Unknown values are ignored with a warning in the log.';
$_lang['setting_pdotools_sanitize_skip_keys'] = 'Request keys to keep';
$_lang['setting_pdotools_sanitize_skip_keys_desc'] = 'Comma separated list of top-level request keys that are not sanitized, for example a field that contains JSON.';
$_lang['setting_pdotools_allow_subqueries'] = 'Allow subqueries in select';
$_lang['setting_pdotools_allow_subqueries_desc'] = 'If disabled, the "select" and "groupby" properties of pdoTools snippets may not contain subqueries.';
$_lang['setting_pdotools_denied_classes'] = 'Denied classes';
$_lang['setting_pdotools_denied_classes_desc'] = 'Comma separated list of classes whose tables may not be used in pdoTools queries (as class, join or subquery).';
$_lang['setting_pdotools_fenom_modx'] = 'Allow MODX in Fenom';
$_lang['setting_pdotools_fenom_modx_desc'] = 'This options allows you to use MODX and pdoTools in Fenom via {$modx} and {$pdoTools} variables.';
$_lang['setting_pdotools_fenom_options'] = 'Fenom options';
$_lang['setting_pdotools_fenom_options_desc'] = 'JSON string with array of settings described on <a href="https://github.com/fenom-template/fenom/blob/master/docs/en/configuration.md" target="_blank">official documentation</a>. For example: {"auto_escape":true,"force_include":true}';
$_lang['setting_pdotools_fenom_cache'] = 'Caching compiled chunks';
$_lang['setting_pdotools_fenom_cache_desc'] = 'If you use large and complex Fenom chunks, you can enable caching of its compiled versions. They will be updated only when you clear the system cache. Not recommended for the development of the site.';
$_lang['setting_pdotools_fenom_save_on_errors'] = 'Save errors';
$_lang['setting_pdotools_fenom_save_on_errors_desc'] = 'Enable this option to save Fenom compilation errors to the "core/cache/pdotools/error" directory for later debugging.';

$_lang['setting_pdotools_filter_path'] = 'Filter the file element\'s path.';
$_lang['setting_pdotools_filter_path_desc'] = 'Confines @FILE paths to the elements path. When enabled, ".." segments staying inside it work; escapes are refused like missing files. To load elements outside the elements path, point elementsPath directly at that directory (absolute path) or pass &filterPath=0 (a per-call value wins over this setting).';
// #82: service class overrides read by bootstrap.php.
$_lang['setting_pdotools_pdotools_class'] = 'CoreTools service class';
$_lang['setting_pdotools_pdotools_class_desc'] = 'Class name (or subclass) used for the CoreTools service. An unknown or unrelated class falls back to the default.';
$_lang['setting_pdotools_fetch_class'] = 'Fetch (pdoFetch) service class';
$_lang['setting_pdotools_fetch_class_desc'] = 'Class name (or subclass) used for the Fetch service. An unknown or unrelated class falls back to the default.';
$_lang['setting_pdotools_paginator_class'] = 'Paginator service class';
$_lang['setting_pdotools_paginator_class_desc'] = 'Class name (or subclass) used for the Paginator service. An unknown or unrelated class falls back to the default.';
$_lang['setting_pdotools_menubuilder_class'] = 'MenuBuilder service class';
$_lang['setting_pdotools_menubuilder_class_desc'] = 'Class name (or subclass) used for the MenuBuilder service. An unknown or unrelated class falls back to the default.';
$_lang['setting_pdotools_fenom_class'] = 'Fenom service class';
$_lang['setting_pdotools_fenom_class_desc'] = 'Class name (or subclass) used for the Fenom service. An unknown or unrelated class falls back to the default.';

// pdoCalendar month names (#147, intl fallback)
$_lang['pdocalendar_month_01'] = 'January';
$_lang['pdocalendar_month_02'] = 'February';
$_lang['pdocalendar_month_03'] = 'March';
$_lang['pdocalendar_month_04'] = 'April';
$_lang['pdocalendar_month_05'] = 'May';
$_lang['pdocalendar_month_06'] = 'June';
$_lang['pdocalendar_month_07'] = 'July';
$_lang['pdocalendar_month_08'] = 'August';
$_lang['pdocalendar_month_09'] = 'September';
$_lang['pdocalendar_month_10'] = 'October';
$_lang['pdocalendar_month_11'] = 'November';
$_lang['pdocalendar_month_12'] = 'December';
