<?php
/**
 * Default Russian Lexicon Entries for pdoTools
 *
 * @package pdotools
 * @subpackage lexicon
 * @language ru
 */
$_lang['pdotools'] = 'pdoTools';

$_lang['area_pdotools_main'] = 'Основные';

$_lang['setting_pdotools_elements_path'] = 'Путь к элементам';
$_lang['setting_pdotools_elements_path_desc'] = 'Директория, в которой хранятся файлы элементов для загрузки через @FILE.';
$_lang['setting_pdotools_cache_path'] = 'Путь к кэшу';
$_lang['setting_pdotools_cache_path_desc'] = 'Директория скомпилированных шаблонов Fenom. Плейсхолдер {core_path} раскрывается при инициализации.';
$_lang['setting_pdotools_fenom_syntax'] = 'Паттерн синтаксиса Fenom';
$_lang['setting_pdotools_fenom_syntax_desc'] = 'PCRE-паттерн, ограничивающий синтаксис Fenom в шаблонах. Не меняйте значение, если не понимаете, как оно работает.';
$_lang['setting_pdotools_file_chunk_extensions'] = 'Расширения файловых чанков';
$_lang['setting_pdotools_file_chunk_extensions_desc'] = 'Список расширений файлов через запятую, распознаваемых как файловые чанки для @FILE-биндингов.';
$_lang['setting_pdotools_remove_user_sensitive_data'] = 'Удалять чувствительные данные пользователей';
$_lang['setting_pdotools_remove_user_sensitive_data_desc'] = 'Исключать поля с паролями и сессиями из данных пользователей и отклонять запросы с их выборкой.';
$_lang['setting_pdotools_fenom_default'] = 'Использовать Fenom в чанках';
$_lang['setting_pdotools_fenom_default_desc'] = 'Сниппеты pdoTools будут использовать шаблонизатор Fenom для обработки чанков.';
$_lang['setting_pdotools_fenom_parser'] = 'Использовать Fenom на страницах';
$_lang['setting_pdotools_fenom_parser_desc'] = 'pdoParser будет использовать шаблонизатор Fenom для обработки страниц и шаблонов сайта. Конечно, он сам должен быть активирован.';
$_lang['setting_pdotools_fenom_php'] = 'Разрешить PHP в Fenom';
$_lang['setting_pdotools_fenom_php_desc'] = 'В чанках и на страницах сайта можно использовать функции PHP для оформления, например {$.php.phpinfo()}.';
$_lang['setting_pdotools_fenom_safe_input'] = 'Безопасные данные запроса в Fenom';
$_lang['setting_pdotools_fenom_safe_input_desc'] = 'Если включено, {$.get}, {$.post}, {$.request}, {$.cookie}, {$.server} и {$.files} возвращают значения, в которых символы "{", "}", "[[" и "]]" заменены на HTML-сущности. Это не даёт данным запроса выполниться как код Fenom или MODX. Настоятельно рекомендуется, если включена опция «Использовать Fenom на страницах».';
$_lang['setting_pdotools_sanitize_request'] = 'Удалять синтаксис Fenom из запроса';
$_lang['setting_pdotools_sanitize_request_desc'] = 'Список через запятую: get, post, cookie. Когда включена опция «Использовать Fenom на страницах», символы "{" и "}" удаляются из этих переменных запроса на фронтенде — так же, как MODX удаляет "[[" и "]]". Пустое значение отключает очистку. Неизвестные значения игнорируются с предупреждением в логе.';
$_lang['setting_pdotools_sanitize_skip_keys'] = 'Ключи запроса без очистки';
$_lang['setting_pdotools_sanitize_skip_keys_desc'] = 'Список ключей верхнего уровня через запятую, которые не нужно очищать, например поле с JSON.';
$_lang['setting_pdotools_allow_subqueries'] = 'Разрешить подзапросы в select';
$_lang['setting_pdotools_allow_subqueries_desc'] = 'Если отключено, свойства "select" и "groupby" в сниппетах pdoTools не могут содержать подзапросы.';
$_lang['setting_pdotools_denied_classes'] = 'Запрещённые классы';
$_lang['setting_pdotools_denied_classes_desc'] = 'Список классов через запятую, таблицы которых нельзя использовать в запросах pdoTools (как class, join или подзапрос).';
$_lang['setting_pdotools_fenom_modx'] = 'Разрешить MODX в Fenom';
$_lang['setting_pdotools_fenom_modx_desc'] = 'Эта опция разрешает доступ к объектам MODX и pdoTools из Fenom через переменные {$modx} и {$pdoTools}.';
$_lang['setting_pdotools_fenom_options'] = 'Настройки Fenom';
$_lang['setting_pdotools_fenom_options_desc'] = 'JSON строка с массивом настроек согласно <a href="https://github.com/fenom-template/fenom/blob/master/docs/ru/configuration.md" target="_blank">официальной документации</a>. Например: {"auto_escape":true,"force_include":true}';
$_lang['setting_pdotools_fenom_cache'] = 'Кэширование скомпилированных чанков';
$_lang['setting_pdotools_fenom_cache_desc'] = 'Если вы используете большие и сложные чанки Fenom, то можно включить кэширование их скомпилированных версий. Они будут обновляться только при очистке системного кэша. Не рекомендуется при разработке сайта.';
$_lang['setting_pdotools_fenom_save_on_errors'] = 'Сохранять ошибки';
$_lang['setting_pdotools_fenom_save_on_errors_desc'] = 'Включите эту опцию, чтобы сохранять ошибки компиляции Fenom в директорию "core/cache/pdotools/error" для последующей отладки.';
$_lang['setting_pdotools_filter_path'] = 'Фильтровать путь к файлу';
$_lang['setting_pdotools_filter_path_desc'] = 'Ограничивает пути @FILE каталогом элементов. Когда включено, сегменты «..» внутри него работают; выход за его пределы отклоняется как отсутствующий файл. Чтобы грузить элементы вне каталога элементов, укажите elementsPath прямо на нужный каталог (абсолютный путь) или передайте &filterPath=0 (переданное значение побеждает эту настройку).';
// #82: service class overrides read by bootstrap.php.
$_lang['setting_pdotools_pdotools_class'] = 'Класс сервиса CoreTools';
$_lang['setting_pdotools_pdotools_class_desc'] = 'Имя класса (или подкласса) сервиса CoreTools. Несуществующий или посторонний класс: используется класс по умолчанию.';
$_lang['setting_pdotools_fetch_class'] = 'Класс сервиса Fetch (pdoFetch)';
$_lang['setting_pdotools_fetch_class_desc'] = 'Имя класса (или подкласса) сервиса Fetch. Несуществующий или посторонний класс: используется класс по умолчанию.';
$_lang['setting_pdotools_paginator_class'] = 'Класс сервиса Paginator';
$_lang['setting_pdotools_paginator_class_desc'] = 'Имя класса (или подкласса) сервиса Paginator. Несуществующий или посторонний класс: используется класс по умолчанию.';
$_lang['setting_pdotools_menubuilder_class'] = 'Класс сервиса MenuBuilder';
$_lang['setting_pdotools_menubuilder_class_desc'] = 'Имя класса (или подкласса) сервиса MenuBuilder. Несуществующий или посторонний класс: используется класс по умолчанию.';
$_lang['setting_pdotools_fenom_class'] = 'Класс сервиса Fenom';
$_lang['setting_pdotools_fenom_class_desc'] = 'Имя класса (или подкласса) сервиса Fenom. Несуществующий или посторонний класс: используется класс по умолчанию.';

// pdoCalendar month names (#147, intl fallback)
$_lang['pdocalendar_month_01'] = 'январь';
$_lang['pdocalendar_month_02'] = 'февраль';
$_lang['pdocalendar_month_03'] = 'март';
$_lang['pdocalendar_month_04'] = 'апрель';
$_lang['pdocalendar_month_05'] = 'май';
$_lang['pdocalendar_month_06'] = 'июнь';
$_lang['pdocalendar_month_07'] = 'июль';
$_lang['pdocalendar_month_08'] = 'август';
$_lang['pdocalendar_month_09'] = 'сентябрь';
$_lang['pdocalendar_month_10'] = 'октябрь';
$_lang['pdocalendar_month_11'] = 'ноябрь';
$_lang['pdocalendar_month_12'] = 'декабрь';
