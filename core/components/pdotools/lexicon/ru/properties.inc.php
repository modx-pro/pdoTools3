<?php
/**
 * Properties Russian Lexicon Entries for pdoTools
 *
 * @package pdotools
 * @subpackage lexicon
 * @language ru
 */
$_lang['pdotools_prop_class'] = 'Класс объекта выборки (по умолчанию modUser). pdoUsers принимает modUser или его наследника, резолвит короткие имена в MODX\\Revolution и откатывается к modUser с предупреждением при недопустимом значении.';
$_lang['pdotools_prop_context'] = 'Ограничение выборки по контексту ресурсов.';
$_lang['pdotools_prop_field_context'] = 'Контекст ресурса, для выборки его родителей. Нужен для работы параметров "&top" и "&topLevel".';
$_lang['pdotools_prop_depth'] = 'Глубина поиска дочерних ресурсов от родителя.';
$_lang['pdotools_prop_fastMode'] = 'Быстрый режим обработки чанков. Все необработанные теги (условия, сниппеты и т.п.) будут вырезаны.';
$_lang['pdotools_prop_first'] = 'Номер первой итерации вывода результатов.';
$_lang['pdotools_prop_hideContainers'] = 'Отключает вывод контейнеров, то есть, ресурсов с isfolder = 1.';
$_lang['pdotools_prop_idx'] = 'Вы можете указать стартовый номер итерации вывода результатов.';
$_lang['pdotools_prop_includeContent'] = 'Включаем поле "content" в выборку. Явное указание content в &select также возвращает поле (pdoCrumbs/pdoNeighbors используют собственные списки полей).';

$_lang['pdotools_prop_includeTVs'] = 'Список ТВ параметров для выборки, через запятую. Например: "action,time" дадут плейсхолдеры [[+action]] и [[+time]]. Устаревший алиас includeTVList при указании вливается в этот список.';
$_lang['pdotools_prop_prepareTVs'] = 'Список ТВ параметров, которые нужно подготовить перед выводом. По умолчанию, установлено в "1", что означает подготовку всех ТВ, указанных в "&includeTVs=``"';
$_lang['pdotools_prop_processTVs'] = 'Список ТВ параметров, которые нужно обработать перед выводом. Если установить в "1" - будут обработаны все ТВ, указанные в "&includeTVs=``". По умолчанию параметр пуст.';
$_lang['pdotools_prop_tvFilters'] = 'Список фильтров по ТВ, с разделителями AND и OR. Разделитель, указанный в параметре "&tvFiltersOrDelimiter" представляет логическое условие OR и по нему условия группируются в первую очередь.  Внутри каждой группы вы можете задать список значений, разделив их "&tvFiltersAndDelimiter". Поиск значений может проводиться в каком-то конкретном ТВ, если он указан ("myTV==value"), или в любом из перечисленных в "&includeTVs" ("value"; без &includeTVs форма пропускается). Пример вызова: "&tvFilters=`filter2==one,filter1==bar%||filter1==foo`". <br />Обратите внимание: фильтрация использует оператор LIKE и знак "%" является метасимволом. <br />И еще: Поиск идёт по значениям, которые физически находятся в БД, то есть, сюда не подставляются значения по умолчанию из настроек ТВ.';
$_lang['pdotools_prop_tvFiltersAndDelimiter'] = 'Разделитель для условий AND в параметре "&tvFilters". По умолчанию: ",".';
$_lang['pdotools_prop_tvFiltersOrDelimiter'] = 'Разделитель для условий OR в параметре "&tvFilters". По умолчанию: "||".';

$_lang['pdotools_prop_last'] = 'Номер последней итерации вывода результатов. По умолчанию он рассчитается автоматически, по формуле (total + first - 1).';
$_lang['pdotools_prop_limit'] = 'Ограничение количества результатов выборки. Можно использовать "0".';
$_lang['pdotools_prop_limitOnPage'] = 'Размер одной страницы пагинации для pdoPage независимо от &limit. При значении больше 0 перекрывает &limit (включая ?limit= в URL) и пробрасывается внутреннему элементу как его limit (собственный limit набора свойств проигрывает); total этим не ограничивается — пул задаётся критериями выборки (&where, родители, даты).';
$_lang['pdotools_prop_neighbors_limit'] = 'Количество соседних документов справа и слева. По умолчанию - 1. Значение "0" означает без ограничения с обеих сторон.';
$_lang['pdotools_prop_offset'] = 'Пропуск результатов от начала.';
$_lang['pdotools_prop_outputSeparator'] = 'Необязательная строка для разделения результатов работы.';
$_lang['pdotools_prop_parents'] = 'Список родителей, через запятую, для поиска результатов. По умолчанию выборка ограничена текущим родителем. Если поставить 0 - выборка не ограничивается. Если id родителя начинается с дефиса, он и его потомки исключается из выборки.';
$_lang['pdotools_prop_resources'] = 'Список ресурсов, через запятую, для вывода в результатах. Если id ресурса начинается с дефиса, этот ресурс исключается из выборки.';
$_lang['pdotools_prop_templates'] = 'Список шаблонов, через запятую, для фильтрации результатов. Если id шаблона начинается с дефиса, ресурсы с ним исключается из выборки.';
$_lang['pdotools_prop_from'] = 'Id ресурса, от которого строить хлебные крошки. Обычно это корень сайта, то есть "0".';
$_lang['pdotools_prop_to'] = 'Id ресурса для которого строятся хлебные крошки. По умолчанию это id текущей страницы.';
$_lang['pdotools_prop_customParents'] = 'Список id через запятую для кастомного построения хлебных крошек. Для pdoCrumbs список идёт от корня сайта вниз (внутри разворачивается); обычный &parents ожидается от ближайшего предка к корню.';
$_lang['pdotools_prop_users'] = 'Список пользователей для вывода, через запятую. Можно использовать usernames и id. Если значение начинается с тире, этот пользователь исключается из выборки.';
$_lang['pdotools_prop_groups'] = 'Список групп пользователей, через запятую. Можно использовать имена и id. Если значение начинается с тире, значит пользователь не должен присутствовать в этой группе.';
$_lang['pdotools_prop_roles'] = 'Список ролей пользователей, через запятую. Можно использовать имена и id. Если значение начинается с тире, значит такой роли у пользователя быть не должно.';
$_lang['pdotools_prop_exclude'] = 'Список id ресурсов, которые нужно исключить из выборки.';
$_lang['pdotools_prop_returnIds'] = 'Возвращать строку со списком id ресурсов, вместо оформленных результатов.';
$_lang['pdotools_prop_showDeleted'] = 'Показывать удалённые ресурсы.';
$_lang['pdotools_prop_showHidden'] = 'Показывать ресурсы, скрытые в меню.';
$_lang['pdotools_prop_showLog'] = 'Показывать дополнительную информацию о работе сниппета. Только для авторизованных в контекте "mgr".';
$_lang['pdotools_prop_showUnpublished'] = 'Показывать неопубликованные ресурсы.';
$_lang['pdotools_prop_showBlocked'] = 'Если включено, показывать пользователей вне зависимости от того, заблокированы они или нет.';
$_lang['pdotools_prop_showInactive'] = 'Если включено, показывать пользователей вне зависимости от того, активны они или нет.';
$_lang['pdotools_prop_showAtHome'] = 'Показывать хлебные крошки на главной странице сайта.';
$_lang['pdotools_prop_showHome'] = 'Выводить ссылку на главную в начале навигации.';
$_lang['pdotools_prop_showCurrent'] = 'Выводить текущий документ в навигации.';
$_lang['pdotools_prop_hideSingle'] = 'Не выводить результат, если он один единственный.';
$_lang['pdotools_prop_hideUnsearchable'] = 'Скрыть ресурсы, которые не участвуют в поиске.';

$_lang['pdotools_prop_sortby'] = 'Любое поле ресурса для сортировки, включая ТВ параметр, если он указан в параметре "includeTVs". Можно указывать JSON строку с массивом нескольких полей. Для случайно сортировки укажите "RAND()"';
$_lang['pdotools_prop_sortbyTV'] = 'Сортировка по ТВ параметру. Если он не указан в &includeTVs, то будет подключен автоматически.';
$_lang['pdotools_prop_sortbyTVType'] = 'Тип сортировки по ТВ параметру. Возможные варианты: string, integer, decimal и datetime. Если пусто, то ТВ будет отсортирован в зависимости от его типа: как текст, число или дата.';
$_lang['pdotools_prop_sortdir'] = 'Направление сортировки: по убыванию или возрастанию.';
$_lang['pdotools_prop_sortdirTV'] = 'Направление сортировки ТВ: по убыванию или возрастанию. Пустое значение (по умолчанию, As &sortdir) следует за &sortdir.';
$_lang['pdotools_prop_toPlaceholder'] = 'Если не пусто, сниппет сохранит все данные в плейсхолдер с этим именем, вместо вывода не экран.';
$_lang['pdotools_prop_toSeparatePlaceholders'] = 'Если вы укажете слово в этом параметре, то ВСЕ результаты будут выставлены в разные плейсхолдеры, начинающиеся с этого слова и заканчивающиеся порядковым номером строки, от нуля. Например, указав в параметре "myPl", вы получите плейсхолдеры [[+myPl0]], [[+myPl1]] и т.д.';
$_lang['pdotools_prop_totalVar'] = 'Имя плейсхолдера с общим количеством подходящих строк без учёта &limit. Заполняется только при &setTotal=1 или внутри pdoPage; в режимах возврата sql/ids подсчёт пропускается.';

$_lang['pdotools_prop_tpl'] = 'Имя чанка для оформления ресурса. Если не указан, то содержимое полей ресурса будет распечатано на экран.';
$_lang['pdotools_prop_tplFirst'] = 'Имя чанка для первого ресурса в результатах.';
$_lang['pdotools_prop_tplLast'] = 'Имя чанка для последнего ресурса в результатах.';
$_lang['pdotools_prop_tplOdd'] = 'Имя чанка для каждого чётного ресурса (хоть "odd" значит "нечётный", работает для чётных ресурсов).';
$_lang['pdotools_prop_tplWrapper'] = 'Чанк-обёртка, для заворачивания всех результатов. Понимает один плейсхолдер: [[+output]]. В pdoNeighbors обёртка по-прежнему рендерит значение для toPlaceholder при заданном также и toSeparatePlaceholders. В pdoCrumbs значение также доступно как [[+crumbs]] (устаревший алиас [[+output]]).';
$_lang['pdotools_prop_neighbors_tplWrapper'] = 'Чанк-обёртка для заворачивания результатов. Понимает плейсхолдеры: [[+prev]], [[+up]], [[+next]] и [[+log]]. При заданном toSeparatePlaceholders обёртка по-прежнему рендерит значение для toPlaceholder.';
$_lang['pdotools_prop_tvPrefix'] = 'Префикс для ТВ параметров.';
$_lang['pdotools_prop_where'] = 'Массив дополнительных параметров выборки, закодированный в JSON.';
$_lang['pdotools_prop_wrapIfEmpty'] = 'Включает вывод чанка-обертки (tplWrapper) даже если результатов нет.';
$_lang['pdotools_prop_tplOperator'] = 'Необязательный оператор для проведения сравнения поля ресурса в "tplCondition" с массивом значений и чанков в "conditionalTpls".';
$_lang['pdotools_prop_tplCondition'] = 'Поле ресурса, из которого будет получено значение для выбора чанка по условию в "conditionalTpls".';
$_lang['pdotools_prop_conditionalTpls'] = 'JSON строка с массивом, у которого в ключах указано то, с чем будет сравниваться "tplCondition", а в значениях - чанки, которые будут использованы для вывода, если сравнение будет успешно. Оператор сравнения указывается в "tplOperator". Для операторов типа "isempty" можно использовать массив без ключей.';
$_lang['pdotools_prop_tplCurrent'] = 'Чанк оформления текущего документа в навигации.';
$_lang['pdotools_prop_tplHome'] = 'Чанк оформления ссылки на главную страницу.';
$_lang['pdotools_prop_tplMax'] = 'Чанк, который добавляется в начало результатов, если их больше чем "&limit".';
$_lang['pdotools_prop_tplPrev'] = 'Чанк ссылки на предыдущий документ.';
$_lang['pdotools_prop_tplUp'] = 'Чанк ссылки на родительский документ.';
$_lang['pdotools_prop_tplNext'] = 'Чанк ссылки на следующий документ.';

$_lang['pdotools_prop_select'] = 'Список полей для выборки, через запятую. Можно указывать JSON строку с массивом, например {"modResource":"id,pagetitle,content"}.';
$_lang['pdotools_prop_loadModels'] = 'Список компонентов, через запятую, чьи модели нужно загрузить для построения запроса. Например: "&loadModels=`minishop3,tickets`".';
$_lang['pdotools_prop_direction'] = 'Направление навигации: слева направо (ltr) или справа налево (rtl), например для Арабского языка.';
$_lang['pdotools_prop_id'] = 'Идентификатор ресурса. Пустое значение или 0 — текущий ресурс.';
$_lang['pdotools_prop_field'] = 'Поле ресурса.';
$_lang['pdotools_prop_top'] = 'Выбирает родителя указанного "&id" на уровне "&top". В режиме "&ultimate" "&top" — устаревший алиас "&topId" и по-прежнему возвращает ребёнка указанного предка.';
$_lang['pdotools_prop_topId'] = 'ID предка, до которого поднимаемся в режиме "&ultimate" (возвращается сам предок). Без "&ultimate" параметр не действует. "&top" — его устаревший алиас в ultimate-режиме (сохранён для совместимости: возвращает ребёнка указанного предка, в отличие от topId). При обоих параметрах выигрывает topId.';
$_lang['pdotools_prop_topLevel'] = 'Выбирает родителя указанного "&id" на уровне "&topLevel" от корня контекста. Без "&ultimate" — уровень глубины от корня; с "&ultimate" — минимальное число остающихся предков (корень считается за 1).';

$_lang['pdotools_prop_forceXML'] = 'Принудительно выводить страницу как xml.';
$_lang['pdotools_prop_sitemapSchema'] = 'Схема карты сайта.';
$_lang['pdotools_prop_scheme'] = 'Схема формирования ссылок: "uri" для подстановки поля uri документа (очень быстро) или параметр для modX::makeUrl().';

$_lang['pdotools_prop_field_default'] = 'Укажите дополнительное поле ресурса, которое вернётся, если "&field" окажется пуст.';
$_lang['pdotools_prop_field_output'] = 'Указанная здесь строка вернётся, если и "&default" и "&field" оказались пустыми.';

$_lang['pdotools_prop_cache'] = 'Кэширование результатов работы сниппета.';
$_lang['pdotools_prop_cachePageKey'] = 'Имя ключа кэширования.';
$_lang['pdotools_prop_cacheTime'] = 'Время актуальности кэша в секундах.';
$_lang['pdotools_prop_cacheAnonymous'] = 'Включить кэширование только для неавторизованных посетителей.';
$_lang['pdotools_prop_setTotal'] = 'Подсчитать все подходящие строки и установить плейсхолдер totalVar.';
$_lang['pdotools_prop_disableMS3'] = 'Отключить условия по дополнительным категориям MiniShop3.';
$_lang['pdotools_prop_return'] = 'Формат вывода (доступные режимы зависят от сниппета): chunks, data, json, sql, ids или serialize. Написание "tpl" — устаревший алиас "chunks".';
$_lang['pdotools_prop_titleOfLinks'] = 'Поле ресурса для заголовка ссылки ([[+title]]). Пустое значение — pagetitle.';
$_lang['pdotools_prop_priorityTV'] = 'ТВ-параметр, значение которого переопределяет приоритет элемента sitemap.';
$_lang['pdotools_prop_disableModernPagination'] = 'Отключить современный вид пагинации (использовать классический).';
$_lang['pdotools_prop_cacheKey'] = 'Ключ кэширования. Сохраняется в "core/cache/default/вашключ". Написание "cache_key" — устаревший алиас cacheKey.';
$_lang['pdotools_prop_element'] = 'Имя сниппета для запуска.';
$_lang['pdotools_prop_maxLimit'] = 'Максимально возможный лимит выборки. Перекрывает лимит, указанный пользователем через url.';
$_lang['pdotools_prop_page'] = 'Номер страницы для вывода. Перекрывается номером, указанным пользователем через url.';
$_lang['pdotools_prop_pageLimit'] = 'Количество ссылок на страницы. Если больше или равно 7 - включается продвинутый режим отображения.';
$_lang['pdotools_prop_pageNavVar'] = 'Имя плейсхолдера для вывода пагинации.';
$_lang['pdotools_prop_pageCountVar'] = 'Имя плейсхолдера для вывода количества страниц.';
$_lang['pdotools_prop_pageVarKey'] = 'Имя переменной для поиска номера страницы в url.';
$_lang['pdotools_prop_pageLinkScheme'] = 'Схема генерации ссылки на страницу. Можно использовать плейсхолдеры [[+pageVarKey]] и [[+page]]';
$_lang['pdotools_prop_plPrefix'] = 'Префикс для выставляемых плейсхолдеров, по умолчанию "wf.".';

$_lang['pdotools_prop_tplPage'] = 'Чанк оформления обычной ссылки на страницу. Устаревшие классы page-item/page-link deprecated и будут удалены в следующем мажорном релизе.';
$_lang['pdotools_prop_tplPageActive'] = 'Чанк оформления ссылки на текущую страницу. Устаревшие классы page-item/page-link deprecated и будут удалены в следующем мажорном релизе.';
$_lang['pdotools_prop_tplPageFirst'] = 'Чанк оформления ссылки на первую страницу. Устаревшие классы page-item/page-link deprecated и будут удалены в следующем мажорном релизе.';
$_lang['pdotools_prop_tplPagePrev'] = 'Чанк оформления ссылки на предыдущую страницу. Устаревшие классы page-item/page-link deprecated и будут удалены в следующем мажорном релизе.';
$_lang['pdotools_prop_tplPageLast'] = 'Чанк оформления ссылки на последнюю страницу. Устаревшие классы page-item/page-link deprecated и будут удалены в следующем мажорном релизе.';
$_lang['pdotools_prop_tplPageNext'] = 'Чанк оформления ссылки на следующую страницу. Устаревшие классы page-item/page-link deprecated и будут удалены в следующем мажорном релизе.';
$_lang['pdotools_prop_tplPageFirstEmpty'] = 'Чанк, выводящийся при отсутствии ссылки на первую страницу. Устаревшие классы page-item/page-link deprecated и будут удалены в следующем мажорном релизе.';
$_lang['pdotools_prop_tplPagePrevEmpty'] = 'Чанк, выводящийся при отсутствии ссылки на предыдущую страницу. Устаревшие классы page-item/page-link deprecated и будут удалены в следующем мажорном релизе.';
$_lang['pdotools_prop_tplPageLastEmpty'] = 'Чанк, выводящийся при отсутствии ссылки на последнюю страницу. Устаревшие классы page-item/page-link deprecated и будут удалены в следующем мажорном релизе.';
$_lang['pdotools_prop_tplPageNextEmpty'] = 'Чанк, выводящийся при отсутствии ссылки на следующую страницу. Устаревшие классы page-item/page-link deprecated и будут удалены в следующем мажорном релизе.';
$_lang['pdotools_prop_tplPageSkip'] = 'Чанк оформления пропущенных страниц при продвинутом режиме отображения (&pageLimit >= 7). Устаревшие классы page-item/page-link deprecated и будут удалены в следующем мажорном релизе.';
$_lang['pdotools_prop_tplPageWrapper'] = 'Чанк оформления всего блока пагинации, содержит плейсхолдеры страниц.';

$_lang['pdotools_prop_previewUnpublished'] = 'Включить показ неопубликованных документов, если у пользователя есть на это разрешение.';
$_lang['pdotools_prop_checkPermissions'] = 'Укажите, какие разрешения нужно проверять у пользователя при выводе документов.';
$_lang['pdotools_prop_displayStart'] = 'Включить показ начальных узлов меню. Полезно при указании более одного "parents".';
$_lang['pdotools_prop_hideSubMenus'] = 'Спрятать неактивные ветки меню.';
$_lang['pdotools_prop_useWeblinkUrl'] = 'Генерировать ссылку с учетом класса ресурса.';
$_lang['pdotools_prop_rowIdPrefix'] = 'Префикс id="" для выставления идентификатора в чанк.';
$_lang['pdotools_prop_level'] = 'Уровень генерируемого меню.';
$_lang['pdotools_prop_hereId'] = 'Id документа, текущего для генерируемого меню. Нужно указывать только если скрипт сам его неверно определяет, например при выводе меню из чанка другого сниппета.';

$_lang['pdotools_prop_webLinkClass'] = 'Класс документа-ссылки.';
$_lang['pdotools_prop_firstClass'] = 'Класс для первого пункта меню.';
$_lang['pdotools_prop_hereClass'] = 'Класс для активного пункта меню.';
$_lang['pdotools_prop_innerClass'] = 'Класс внутренних ссылок меню.';
$_lang['pdotools_prop_lastClass'] = 'Класс последнего пункта меню.';
$_lang['pdotools_prop_levelClass'] = 'Класс уровня меню. Например, если укажите "level", то будет "level1", "level2" и т.д.';
$_lang['pdotools_prop_outerClass'] = 'Класс обертки меню.';
$_lang['pdotools_prop_parentClass'] = 'Класс категории меню.';
$_lang['pdotools_prop_rowClass'] = 'Класс одной строки меню.';
$_lang['pdotools_prop_selfClass'] = 'Класс текущего документа в меню.';

$_lang['pdotools_prop_tplCategoryFolder'] = 'Специальный чанк оформления категории. Категория - это документ с потомками и или нулевым шаблоном, или с атрибутом "rel=\"category\"". Ошибочное написание tplCategoryFolders и Wayfinder-имя categoryFoldersTpl также принимаются как алиасы (tplCategoryFolders устарел).';
$_lang['pdotools_prop_tplHere'] = 'Чанк текущего документа';
$_lang['pdotools_prop_tplInner'] = 'Чанк-обёртка внутренних пунктов меню. Если пуст - будет использовать "tplOuter".';
$_lang['pdotools_prop_tplInnerHere'] = 'Чанк оформления активного пункта меню.';
$_lang['pdotools_prop_tplInnerRow'] = 'Чанк оформления одного пункта меню.';
$_lang['pdotools_prop_tplOuter'] = 'Чанк-обёртка всего блока меню.';
$_lang['pdotools_prop_tplParentRow'] = 'Чанк оформления контейнера с потомками.';
$_lang['pdotools_prop_tplParentRowActive'] = 'Чанк оформления активного контейнера с потомками.';
$_lang['pdotools_prop_tplParentRowHere'] = 'Чанк оформления текущего контейнера с потомками.';
$_lang['pdotools_prop_tplStart'] = 'Чанк оформления корневого пункта, при условии, что включен "displayStart".';

$_lang['pdotools_prop_ultimate'] = 'Параметры &top и &topLevel работают как в сниппете UltimateParent. Без &top, &topLevel и &topId выбирает самого верхнего предка. "&topId" задаёт предка по ID.';
$_lang['pdotools_prop_loop'] = 'Закольцевать выводимые страницы. Если нет ссылки на следующую страницу, выводить ссылку на первую и наоборот. Пустая сторона дозаполняется с противоположного конца на не более чем &limit соседей; при &limit=0 используется один закольцовывающий сосед.';

$_lang['pdotools_prop_countChildren'] = 'Вывести точное количество активных потомков документа на любой глубине вложенности в плейсхолдер [[+children]].';

$_lang['pdotools_prop_ajax'] = 'Включить поддержку ajax запросов.';
$_lang['pdotools_prop_ajaxMode'] = 'Ajax пагинация "из коробки". Доступны 3 режима: "default", "button" и "scroll".';
$_lang['pdotools_prop_ajaxElemWrapper'] = 'CSS-селектор элемента-обёртки с результатами и пагинацией.';
$_lang['pdotools_prop_ajaxElemRows'] = 'CSS-селектор элемента с результатами.';
$_lang['pdotools_prop_ajaxElemPagination'] = 'CSS-селектор элемента с пагинацией.';
$_lang['pdotools_prop_ajaxElemLink'] = 'CSS-селектор ссылки на страницу.';
$_lang['pdotools_prop_ajaxElemMore'] = 'CSS-селектор кнопки загрузки результатов при ajaxMode = button.';
$_lang['pdotools_prop_ajaxTplMore'] = 'Шаблон кнопки для загрузки новых результатов при ajaxMode = button. Должен включать селектор, указанный в "ajaxElemMore".';
$_lang['pdotools_prop_ajaxHistory'] = 'Сохранять номер страницы в url при работе в режиме ajax.';

$_lang['pdotools_prop_frontend_js'] = 'Ссылка на javascript для подключения сниппетом.';
$_lang['pdotools_prop_frontend_css'] = 'Ссылка на css стили оформления для подключения сниппетом.';

$_lang['pdotools_prop_setMeta'] = 'Регистрация мета-тегов со ссылками на предыдущую и следующую страницу.';

$_lang['pdotools_prop_title_limit'] = 'Лимит выборки родителей ресурса.';
$_lang['pdotools_prop_title_cache'] = 'Кэширование выборки родителей ресурса для заголовка страницы.';
$_lang['pdotools_prop_title_outputSeparator'] = 'Разделитель элементов в заголовке страницы.';
$_lang['pdotools_prop_registerJs'] = 'Вставить на страницу javascript с переменными для поддержки &ajaxMode сниппета pdoPage.';
$_lang['pdotools_prop_tplPages'] = 'Шаблон оформления пагинации в заголовке страницы.';
$_lang['pdotools_prop_tplSearch'] = 'Шаблон оформления поискового запроса в заголовке страницы.';
$_lang['pdotools_prop_minQuery'] = 'Минимальная длина поискового запроса для вывода в заголовке страницы.';
$_lang['pdotools_prop_queryVarKey'] = 'Имя переменной поискового запроса в url.';
$_lang['pdotools_prop_titleField'] = 'Поле текущего ресурса для вывода в заголовке страницы.';
$_lang['pdotools_prop_strictMode'] = 'Строгий режим работы. pdoPage делает редиректы при загрузке несуществующих страниц.';

$_lang['pdotools_prop_tplYear'] = 'Шаблон для оформления года';
$_lang['pdotools_prop_tplMonth'] = 'Шаблон для оформления месяца';
$_lang['pdotools_prop_tplDay'] = 'Шаблон для оформления дня';
$_lang['pdotools_prop_dateField'] = 'Поле ресурса для получения даты документа: createdon, publishedon или editedon.';
$_lang['pdotools_prop_dateFormat'] = 'Формат даты (strftime-стиль %Y-%m-%d %H:%M или date()-стиль Y-m-d H:i)';
// pdoSeo (#145)
$_lang['pdotools_prop_usePdoTitle'] = 'Делегировать заголовок страницы сниппету pdoTitle (с его сегментами пагинации и поиска). Отключите, чтобы собирать заголовок из titleTpl.';
$_lang['pdotools_prop_titleTpl'] = 'Шаблон заголовка при выключенном usePdoTitle. Плейсхолдеры: поля ресурса, site_name и title (значение titleField).';
$_lang['pdotools_prop_descriptionFields'] = 'Цепочка полей/ТВ ресурса для мета-описания через запятую: побеждает первое непустое значение.';
$_lang['pdotools_prop_descriptionTpl'] = 'Необязательный шаблон описания (плейсхолдеры: поля ресурса и site_name). Пусто — значение цепочки как есть.';
$_lang['pdotools_prop_descriptionMaxLength'] = 'Максимальная длина описания в символах, обрезка по словам. 0 отключает обрезку.';
$_lang['pdotools_prop_stripTags'] = 'Срезать теги и схлопывать пробелы в описании (и в заголовке при выключенном usePdoTitle).';
$_lang['pdotools_prop_imageField'] = 'Поле/ТВ ресурса с картинкой для OpenGraph/Twitter.';
$_lang['pdotools_prop_imageDefault'] = 'Запасной URL картинки, если imageField пуст.';
$_lang['pdotools_prop_canonical'] = 'Ставить плейсхолдер canonical URL; номер страницы пагинации из URL учитывается.';
$_lang['pdotools_prop_noindexPagination'] = 'Страницы дальше первой (по pageVarKey) получают директиву noindex,follow.';
$_lang['pdotools_prop_noindexSearch'] = 'Запросы с непустым параметром queryKey получают директиву noindex,follow.';
$_lang['pdotools_prop_queryKey'] = 'Имя параметра поискового запроса в URL (для директивы robots и делегированного pdoTitle).';
$_lang['pdotools_prop_robotsIndex'] = 'Базовая директива robots для обычных страниц: index,follow при включении, noindex,follow при отключении.';
$_lang['pdotools_prop_ogType'] = 'Значение og:type (website, article, ...).';
$_lang['pdotools_prop_twitterCard'] = 'Значение twitter:card.';
$_lang['pdotools_prop_twitterSite'] = 'Значение twitter:site (плейсхолдер seoTwitterSite), используется если задано.';
$_lang['pdotools_prop_jsonLd'] = 'Собирать плейсхолдер JSON-LD (WebPage + BreadcrumbList по цепочке родителей).';
$_lang['pdotools_prop_tplJsonLd'] = 'Необязательный кастомный шаблон JSON-LD. Внутри доступны плейсхолдеры сниппета (seoTitle/seoDescription там без HTML-экранирования).';
$_lang['pdotools_prop_tplHead'] = 'Необязательный шаблон готового блока <head>: если задан, сниппет возвращает отрендеренный блок вместо пустой строки. Работает и с MODX [[+...]], и с Fenom {$...} плейсхолдерами.';
// pdoRelated (#146)
$_lang['pdotools_prop_tvs'] = 'Список ТВ для сравнения через запятую. Значения сравниваются целиком (элементы мультиселекта — по отдельности): с обрезкой пробелов, без учёта регистра для строк, численно для числовых ТВ. Пусто при выключенном byParent даёт пустой результат.';
$_lang['pdotools_prop_byParent'] = 'Считать общего родителя одним совпадением.';
$_lang['pdotools_prop_minMatches'] = 'Минимум совпадений для попадания кандидата в выборку.';
$_lang['pdotools_prop_poolLimit'] = 'Максимум кандидатов, загружаемых до подсчёта и сортировки (на каждый пул: по ТВ и по родителю). 0 — без ограничения.';
$_lang['pdotools_prop_sameClass'] = 'Ограничивать кандидатов классом ресурса-источника.';
$_lang['pdotools_prop_textMode'] = 'off: сравнивать значения ТВ целиком (по умолчанию). words: текстовые ТВ (textfield/textarea/richtext) сравниваются пословно. stem: как words, но слова стеммятся лёгкими встроенными правилами RU/EN (язык — по скрипту токена). Пул-паттерны по текстовому ТВ ограничены 100 самыми длинными токенами.';
$_lang['pdotools_prop_textMinLength'] = 'Минимальная длина слова при разбиении текстовых ТВ в режимах words/stem. Более короткие слова игнорируются.';
$_lang['pdotools_prop_textStopWords'] = 'Дополнительные стоп-слова через запятую для режимов words/stem (поверх встроенных списков RU/EN).';

// pdoCalendar (#147)
$_lang['pdotools_prop_dateTv'] = 'ТВ с датой события (timestamp или читаемая дата/время). Пустое или неизвестное ТВ откатывает все строки на dateField.';
$_lang['pdotools_prop_endDateTv'] = 'Необязательное ТВ с датой окончания; событие показывается в каждый день диапазона. Пустое/невалидное значение трактуется как отсутствие окончания.';
$_lang['pdotools_prop_mode'] = 'month: один месяц с навигацией prev/next; upcoming: ближайшие события; range: явный диапазон dateFrom/dateTo.';
$_lang['pdotools_prop_year'] = 'Год для режима month. 0/пусто — из URL (yearKey) или текущий период.';
$_lang['pdotools_prop_month'] = 'Месяц (1–12) для режима month. 0/пусто — из URL (monthKey) или текущий период.';
$_lang['pdotools_prop_yearKey'] = 'Имя параметра URL с годом для навигации по месяцам.';
$_lang['pdotools_prop_monthKey'] = 'Имя параметра URL с месяцем для навигации по месяцам.';
$_lang['pdotools_prop_dateFrom'] = 'Явное начало периода для режима range (и нижняя граница для upcoming).';
$_lang['pdotools_prop_dateTo'] = 'Явный конец периода для режима range (и верхняя граница для upcoming).';
$_lang['pdotools_prop_daysAhead'] = 'Для режима upcoming: события от сегодня на столько дней вперёд (перекрывается явными dateFrom/dateTo).';
$_lang['pdotools_prop_includePast'] = 'Для режима upcoming: не отбрасывать прошедшие события.';
$_lang['pdotools_prop_showEmptyDays'] = 'Рендерить дни без событий через tplEmptyDay (для сетки календаря).';
$_lang['pdotools_prop_tplEvent'] = 'Шаблон события внутри дня. Плейсхолдеры: поля ресурса плюс eventDate, eventTime, day, month, year, weekday, isWeekend, idx.';
$_lang['pdotools_prop_tplEmptyDay'] = 'Шаблон дня без событий (при включённом showEmptyDays).';
$_lang['pdotools_prop_calendar_tplDay'] = 'Шаблон дня. Плейсхолдеры: day, month, year, weekday, date, isWeekend, events (события через outputSeparator), count.';
$_lang['pdotools_prop_calendar_tplOuter'] = 'Необязательный шаблон всего периода. Плейсхолдеры: output, title, year, month, prev, next. Работает и с MODX [[+...]], и с Fenom {$...} плейсхолдерами.';
