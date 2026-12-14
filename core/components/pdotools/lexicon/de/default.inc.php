<?php
/**
 * Default German Lexicon Entries for pdoTools
 *
 * @package pdotools
 * @subpackage lexicon
 * @language de
 */
$_lang['pdotools'] = 'pdoTools';

$_lang['area_pdotools_main'] = 'Grundeinstellungen';

$_lang['setting_pdotools_elements_path'] = 'Pfad zu den Elementen';
$_lang['setting_pdotools_elements_path_desc'] = 'Verzeichnis mit Datei-Elementen, die mittels @FILE-Bindung geladen werden können.';
$_lang['setting_pdotools_cache_path'] = 'Cache-Pfad';
$_lang['setting_pdotools_cache_path_desc'] = 'Verzeichnis für kompilierte Fenom-Templates. Platzhalter {core_path} wird bei der Initialisierung aufgelöst.';
$_lang['setting_pdotools_fenom_syntax'] = 'Fenom-Syntaxmuster';
$_lang['setting_pdotools_fenom_syntax_desc'] = 'PCRE-Muster, das die Fenom-Syntax in Templates begrenzt. Lassen Sie den Standard, wenn Sie nicht wissen, was Sie tun.';
$_lang['setting_pdotools_file_chunk_extensions'] = 'Datei-Chunk-Erweiterungen';
$_lang['setting_pdotools_file_chunk_extensions_desc'] = 'Kommagetrennte Liste der Dateiendungen, die als Datei-Chunks für @FILE-Bindungen erkannt werden.';
$_lang['setting_pdotools_remove_user_sensitive_data'] = 'Sensible Benutzerdaten entfernen';
$_lang['setting_pdotools_remove_user_sensitive_data_desc'] = 'Passwort- und Sitzungsfelder aus Benutzerdaten entfernen und Abfragen mit deren Auswahl ablehnen.';
$_lang['setting_pdotools_fenom_default'] = 'Fenom für Chunks verwenden';
$_lang['setting_pdotools_fenom_default_desc'] = 'pdoTools-Snippets verwenden die Template-Engine Fenom für die Verarbeitung von Chunks.';
$_lang['setting_pdotools_fenom_parser'] = 'Fenom für Seiten verwenden';
$_lang['setting_pdotools_fenom_parser_desc'] = 'pdoParser verwendet die Template-Engine Fenom bei der Verarbeitung von Seiten und Templates. Sie muss dafür natürlich aktiviert sein.';
$_lang['setting_pdotools_fenom_php'] = 'Erlaube PHP in Fenom';
$_lang['setting_pdotools_fenom_php_desc'] = 'Wenn diese Einstellung aktiviert ist, können Sie PHP-Funktionen in Templates und Chunks nutzen, zum Beispiel {$.php.phpinfo()}.';
$_lang['setting_pdotools_fenom_safe_input'] = 'Sichere Request-Accessors in Fenom';
$_lang['setting_pdotools_fenom_safe_input_desc'] = 'Wenn aktiviert, geben {$.get}, {$.post}, {$.request}, {$.cookie}, {$.server} und {$.files} Werte zurück, in denen "{", "}", "[[" und "]]" als HTML-Entities kodiert sind. Dadurch können Request-Daten niemals als Fenom- oder MODX-Code ausgeführt werden. Dringend empfohlen, wenn "Fenom für Seiten verwenden" aktiviert ist.';
$_lang['setting_pdotools_sanitize_request'] = 'Fenom-Syntax aus Request entfernen';
$_lang['setting_pdotools_sanitize_request_desc'] = 'Kommagetrennte Liste aus get, post, cookie. Wenn "Fenom für Seiten verwenden" aktiviert ist, werden "{" und "}" bei Frontend-Anfragen aus diesen Request-Variablen entfernt — so wie MODX "[[" und "]]" entfernt. Leer lassen zum Deaktivieren. Unbekannte Werte werden mit einer Warnung im Log ignoriert.';
$_lang['setting_pdotools_sanitize_skip_keys'] = 'Request-Schlüssel nicht bereinigen';
$_lang['setting_pdotools_sanitize_skip_keys_desc'] = 'Kommagetrennte Liste von Request-Schlüsseln der obersten Ebene, die nicht bereinigt werden, zum Beispiel ein Feld mit JSON.';
$_lang['setting_pdotools_allow_subqueries'] = 'Unterabfragen in select erlauben';
$_lang['setting_pdotools_allow_subqueries_desc'] = 'Wenn deaktiviert, dürfen die Eigenschaften "select" und "groupby" von pdoTools-Snippets keine Unterabfragen enthalten.';
$_lang['setting_pdotools_denied_classes'] = 'Verbotene Klassen';
$_lang['setting_pdotools_denied_classes_desc'] = 'Kommagetrennte Liste von Klassen, deren Tabellen in pdoTools-Abfragen nicht verwendet werden dürfen (als class, join oder Unterabfrage).';
$_lang['setting_pdotools_fenom_modx'] = 'Erlaube MODX in Fenom';
$_lang['setting_pdotools_fenom_modx_desc'] = 'Diese Option ermöglicht die Verwendung von MODX und pdoTools in Fenom über die Variablen {$modx} und {$pdoTools}.';
$_lang['setting_pdotools_fenom_options'] = 'Fenom-Optionen';
$_lang['setting_pdotools_fenom_options_desc'] = 'JSON-String mit einem Array von Einstellungen, die in der <a href="https://github.com/fenom-Vorlage/fenom/blob/master/docs/de/Konfiguration.md" target="_blank">offiziellen Dokumentation</a> beschrieben werden. Beispiel: {"auto_escape": true, "force_include": true}';
$_lang['setting_pdotools_fenom_cache'] = 'Caching verarbeiteter Chunks';
$_lang['setting_pdotools_fenom_cache_desc'] = 'Wenn Sie große und komplexe Fenom-Chunks verwenden, können Sie das Caching der verarbeiteten Versionen aktivieren. Diese werden nur aktualisiert, wenn Sie den System-Cache leeren. Nicht empfohlen während der Entwicklung der Website.';
$_lang['setting_pdotools_fenom_save_on_errors'] = 'Fehlermeldungen speichern';
$_lang['setting_pdotools_fenom_save_on_errors_desc'] = 'Aktivieren Sie diese Einstellung, um die Fenom-Compiler-Fehlermeldungen im Verzeichnis "core/cache/pdotools/error" zum späteren Debuggen zu speichern.';
$_lang['setting_pdotools_filter_path'] = 'Pfad des Datei-Elements filtern.';
$_lang['setting_pdotools_filter_path_desc'] = 'Begrenzt @FILE-Pfade auf den Element-Pfad. Wenn aktiviert, funktionieren „..“-Segmente innerhalb dieses Pfades; ein Verlassen wird wie bei fehlenden Dateien abgelehnt. Um Elemente außerhalb des Element-Pfades zu laden, verweisen Sie elementsPath direkt auf das Zielverzeichnis (absoluter Pfad) oder übergeben Sie &filterPath=0 (ein übergebener Wert hat Vorrang vor dieser Einstellung).';
// #82: service class overrides read by bootstrap.php.
$_lang['setting_pdotools_pdotools_class'] = 'Klasse des CoreTools-Dienstes';
$_lang['setting_pdotools_pdotools_class_desc'] = 'Klassenname (oder Unterklasse) für den CoreTools-Dienst. Eine unbekannte oder fremde Klasse wird durch den Standard ersetzt.';
$_lang['setting_pdotools_fetch_class'] = 'Klasse des Fetch-Dienstes (pdoFetch)';
$_lang['setting_pdotools_fetch_class_desc'] = 'Klassenname (oder Unterklasse) für den Fetch-Dienst. Eine unbekannte oder fremde Klasse wird durch den Standard ersetzt.';
$_lang['setting_pdotools_paginator_class'] = 'Klasse des Paginator-Dienstes';
$_lang['setting_pdotools_paginator_class_desc'] = 'Klassenname (oder Unterklasse) für den Paginator-Dienst. Eine unbekannte oder fremde Klasse wird durch den Standard ersetzt.';
$_lang['setting_pdotools_menubuilder_class'] = 'Klasse des MenuBuilder-Dienstes';
$_lang['setting_pdotools_menubuilder_class_desc'] = 'Klassenname (oder Unterklasse) für den MenuBuilder-Dienst. Eine unbekannte oder fremde Klasse wird durch den Standard ersetzt.';
$_lang['setting_pdotools_fenom_class'] = 'Klasse des Fenom-Dienstes';
$_lang['setting_pdotools_fenom_class_desc'] = 'Klassenname (oder Unterklasse) für den Fenom-Dienst. Eine unbekannte oder fremde Klasse wird durch den Standard ersetzt.';

// pdoCalendar month names (#147, intl fallback)
$_lang['pdocalendar_month_01'] = 'Januar';
$_lang['pdocalendar_month_02'] = 'Februar';
$_lang['pdocalendar_month_03'] = 'März';
$_lang['pdocalendar_month_04'] = 'April';
$_lang['pdocalendar_month_05'] = 'Mai';
$_lang['pdocalendar_month_06'] = 'Juni';
$_lang['pdocalendar_month_07'] = 'Juli';
$_lang['pdocalendar_month_08'] = 'August';
$_lang['pdocalendar_month_09'] = 'September';
$_lang['pdocalendar_month_10'] = 'Oktober';
$_lang['pdocalendar_month_11'] = 'November';
$_lang['pdocalendar_month_12'] = 'Dezember';
