<?php
/**
 * Properties German Lexicon Entries for pdoTools
 *
 * @package pdotools
 * @subpackage lexicon
 * @language de
 */
$_lang['pdotools_prop_class'] = 'Klasse der abzufragenden Objekte (Standard modUser). pdoUsers akzeptiert modUser oder eine Unterklasse, löst kurze Namen unter MODX\\Revolution auf und fällt bei ungültigen Werten mit einer Warnung auf modUser zurück.';
$_lang['pdotools_prop_context'] = 'Gibt an, in welchem Kontext gesucht werden soll.';
$_lang['pdotools_prop_field_context'] = 'Kontext der Ressource zum Ermitteln ihrer Elternelemente. Wird bei Verwendung der Eigenschaften "&top" und "&topLevel" benötigt.';
$_lang['pdotools_prop_depth'] = 'Integer-Wert, der angibt, bis zu welcher Tiefe (im Ressourcenbaum) nach Ressourcen gesucht werden soll, ausgehend von jedem der angegebenen Elternelemente. Die erste Ebene von Ressourcen unterhalb des Elternelements hat die Tiefe 1.';
$_lang['pdotools_prop_fastMode'] = 'Schnelle Chunk-Verarbeitung. Wenn diese Einstellung auf "Ja" gesetzt wird, wird der MODX-Parser nicht verwendet und unverarbeitete Tags werden aus dem Ergebnis entfernt.';
$_lang['pdotools_prop_first'] = 'Geben Sie den idx-Wert an, der die erste Ressource repräsentiert (siehe Eigenschaften "idx" und "tplFirst").';
$_lang['pdotools_prop_hideContainers'] = 'Wenn diese Einstellung auf "Ja" gesetzt wird, werden keine Ressourcen angezeigt, die als Container gekennzeichnet sind (Ressourcen-Feld "isfolder").';
$_lang['pdotools_prop_idx'] = 'Sie können den Startwert für idx vorgeben; dies ist ein Wert, der mit jeder verarbeiteten Ressource um 1 erhöht wird.';
$_lang['pdotools_prop_includeContent'] = 'Gibt an, ob die Inhalte der Ressourcen mit zurückgegeben werden sollen. Die explizite Angabe von content in &select gibt das Feld ebenfalls zurück (pdoCrumbs/pdoNeighbors verwenden eigene Feldlisten).';

$_lang['pdotools_prop_includeTVs'] = 'Eine optionale kommaseparierte Liste von Template-Variablen, die enthalten sein sollen. Der veraltete Alias includeTVList wird beim Angeben in diese Liste eingemischt.';
$_lang['pdotools_prop_prepareTVs'] = 'Kommaseparierte Liste von Template-Variablen, die vorbereitet werden sollen (weil sie von Medienquellen abhängig sind). Standardmäßig ist diese Einstellung auf "1" gesetzt, was bedeutet, dass alle in "&includeTVs" aufgeführten Template-Variablen vorbereitet werden.';
$_lang['pdotools_prop_processTVs'] = 'Kommaseparierte Liste von Template-Variablen, die verarbeitet werden sollen. Wenn Sie diese Einstellung auf "1" setzen, werden alle Template-Vaiablen in "&includeTVs" verarbeitet. Standardmäßig ist dieses Feld leer.';
$_lang['pdotools_prop_tvFilters'] = 'Liste von Template-Variablen-Werten, nach denen die Ressourcen gefiltert werden. Unterstützt zwei Trennsymbole und zwei Suchformate. Das erste Trennsymbol || repräsentiert ein logisches ODER und den primären Gruppierungs-Mechanismus. Innerhalb jeder Gruppe können Sie eine kommaseparierte Liste von Werten angeben (das Komma ist das zweite Trennsymbol und repräsentiert ein logisches UND). Diese Werte können entweder durch Angabe des Namens einer bestimmten Template-Variablen zugeordnet werden, z.B. myTV==Wert, oder es wird nur der Wert angegeben, was bedeutet, dass der Wert in allen in "&includeTVs" angegebenen Template-Variablen gesucht wird (ohne "&includeTVs" wird diese Form übersprungen). Ein Beispiel wäre &tvFilters=`filter2==one,filter1==bar%||filter1==foo`.<br />HINWEIS: Beim Filtern nach Werten wird eine Abfrage mit LIKE verwendet, und das Prozentzeichen (%) gilt als Platzhalter.<br />NOCH EIN HINWEIS: Hierbei wird nur auf die "rohen" Werte der jeweiligen Ressource geschaut, d.h. es muss ein Wert speziell für die Ressource gesetzt sein, und er wird nicht weiter ausgewertet.';
$_lang['pdotools_prop_tvFiltersAndDelimiter'] = 'Die Zeichenkette, die in "&tvFilters" verwendet wird, um zwei logische Ausdrücke, die durch ein logisches UND verbunden sind, zu trennen (oder anders ausgedrückt: Die hier eingegebene Zeichenkette ersetzt das UND). Der Standardwert ist ",".';
$_lang['pdotools_prop_tvFiltersOrDelimiter'] = 'Die Zeichenkette, die in "&tvFilters" verwendet wird, um zwei logische Ausdrücke, die durch ein logisches ODER verbunden sind, zu trennen (oder anders ausgedrückt: Die hier eingegebene Zeichenkette ersetzt das ODER). Der Standardwert ist "||".';

$_lang['pdotools_prop_last'] = 'Geben Sie den idx-Wert an, der die letzte Ressource repräsentiert (siehe Eigenschaften "idx" und "tplLast"). Standardmäßig ist dies die Anzahl der verarbeiteten Ressourcen + der erste idx-Wert - 1.';
$_lang['pdotools_prop_neighbors_limit'] = 'Die Anzahl der benachbarten Dokumente zur Linken und Rechten. Die Standardeinstellung ist 1. "0" bedeutet unbegrenzt auf beiden Seiten.';
$_lang['pdotools_prop_limit'] = 'Begrenzt die Anzahl der zurückgegebenen Ressourcen. Geben Sie "0" ein, wenn die Anzahl nicht begrenzt werden soll.';
$_lang['pdotools_prop_limitOnPage'] = 'Seitengröße einer Paginierungsseite für pdoPage, unabhängig von &limit. Überschreibt &limit (einschließlich ?limit= in der URL), wenn größer als 0, und wird dem inneren Element als dessen limit übergeben (dessen eigenes Property-Set-Limit verliert); das Total wird dadurch nicht begrenzt — den Pool über Auswahlkriterien (&where, Parents, Daten) begrenzen.';
$_lang['pdotools_prop_offset'] = 'Gibt an, wie viele der bei der Suche gefundenen Ressourcen übersprungen werden sollen. Der Standardwert ist "0".';
$_lang['pdotools_prop_outputSeparator'] = 'Eine optionale Zeichenkette, mittels derer die Ausgaben der einzelnen Template-Chunks voneinander getrennt werden.';
$_lang['pdotools_prop_parents'] = 'Kommaseparierte Liste von IDs, die als Elternelemente (Ausgangspunkte für die Suche) dienen. Geben Sie "0" ein, um Elternelemente zu ignorieren, wenn Sie mittels der Eigenschaft "resources" einzelne Ressourcen angeben, die enthalten sein sollen. Wenn Sie einer ID eines Elternelements ein Minuszeichen voranstellen, so wird dieses samt aller Kindelemente von der Suche ausgeschlossen.';
$_lang['pdotools_prop_resources'] = 'Kommaseparierte Liste von IDs von Ressourcen, die im Ergebnis enthalten sein sollen. Stellen Sie einer ID ein Minuszeichen voran, um die zugehörige Ressource von der Suche auszuschließen.';
$_lang['pdotools_prop_templates'] = 'Kommaseparierte Liste von Templates, die zur Filterung der Ergebnisse verwendet wird. Stellen Sie einer Template-ID ein Minuszeichen voran, um die Ressourcen, die dieses Template verwenden, von der Suche auszuschließen.';
$_lang['pdotools_prop_from'] = 'ID der Ressource, von der ausgehend die Breadcrumb-Navigation erstellt wird. Normalerweise ist dies der Ursprung der Site (im Ressourcen-Baum), z.B. "0".';
$_lang['pdotools_prop_to'] = 'ID der Ressource, für die die Breadcrumb-Navigation erstellt wird. Standardmäßig ist dies die ID der aktuellen Ressource.';
$_lang['pdotools_prop_customParents'] = 'Die id-Liste ist kommagetrennt, um Brotkrümel zu bauen. Für pdoCrumbs von der Site-Wurzel abwärts auflisten (wird intern umgekehrt); eine gewöhnliche &parents-Liste wird vom nächsten Vorfahren aufwärts erwartet.';
$_lang['pdotools_prop_users'] = 'Kommaseparierte Liste von Benutzern, deren Daten ausgegeben werden sollen. Sie können sowohl Benutzernamen als auch IDs verwenden. Wenn ein Wert mit einem Minuszeichen beginnt, wird dieser Benutzer von der Abfrage ausgeschlossen.';
$_lang['pdotools_prop_groups'] = 'Kommaseparierte Liste von Benutzergruppen. Sie können sowohl Namen als auch IDs verwenden. Wenn ein Wert mit einem Minuszeichen beginnt, so werden die dieser Benutzergruppe zugeordneten Benutzer von der Suche ausgeschlossen.';
$_lang['pdotools_prop_roles'] = 'Kommaseparierte Liste von Benutzer-Rollen. Sie können sowohl Namen als auch IDs verwenden. Wenn ein Wert mit einem Minuszeichen beginnt, so werden die dieser Rolle zugeordneten Benutzer von der Suche ausgeschlossen.';
$_lang['pdotools_prop_exclude'] = 'Kommaseparierte Liste von Ressourcen-IDs, die von der Abfrage ausgeschlossen werden sollen.';
$_lang['pdotools_prop_returnIds'] = 'Wenn diese Einstellung auf "Ja" gesetzt wird, gibt das Snippet nur eine kommaseparierte Liste von Ressourcen-IDs zurück anstatt der kompletten Ergebnisse.';
$_lang['pdotools_prop_showBlocked'] = 'Wenn diese Einstellung auf "Ja" gesetzt wird, werden auch geblockte Benutzer angezeigt.';
$_lang['pdotools_prop_showInactive'] = 'Wenn diese Einstellung auf "Ja" gesetzt wird, werden auch deaktivierte Benutzer angezeigt.';
$_lang['pdotools_prop_showDeleted'] = 'Wenn diese Einstellung auf "Ja" gesetzt wird, werden auch als gelöscht markierte Ressourcen angezeigt.';
$_lang['pdotools_prop_showHidden'] = 'Wenn diese Einstellung auf "Ja" gesetzt wird, werden auch versteckte Ressourcen angezeigt.';
$_lang['pdotools_prop_showLog'] = 'Wenn diese Einstellung auf "Ja" gesetzt wird, fügt das Snippet einen detaillierten Bericht über den Verlauf der Abfrage hinzu (für Entwickler).';
$_lang['pdotools_prop_showUnpublished'] = 'Wenn diese Einstellung auf "Ja" gesetzt wird, werden auch unveröffentlichte Ressourcen angezeigt.';
$_lang['pdotools_prop_showAtHome'] = 'Breadcrums-Navigation auf der Startseite der Site anzeigen.';
$_lang['pdotools_prop_showHome'] = 'Einen Link zur Startseite der Site am Anfang der Breadcrumbs-Navigation anzeigen.';
$_lang['pdotools_prop_showCurrent'] = 'Aktuelles Dokument in der Navigation anzeigen.';
$_lang['pdotools_prop_hideSingle'] = 'Ergebnis nicht anzeigen, wenn es nur ein einziges Element enthält.';
$_lang['pdotools_prop_hideUnsearchable'] = 'Keine Ressourcen anzeigen, die nicht durchsuchbar sind.';

$_lang['pdotools_prop_sortby'] = 'Ein beliebiges Ressourcen-Feld (einschließlich Template-Variablen, wenn diese über die Eigenschaft "includeTVs" einbezogen wurden), nach dem sortiert werden soll. Einige Felder, nach denen üblicherweise sortiert wird, sind publishedon, menuindex, pagetitle etc.; eine Liste aller Ressourcen-Felder finden Sie in der MODX-Dokumentation. Geben Sie nur die Namen der Felder ein, keine MODX-Tags. Bitte beachten Sie, dass bei Verwendung von Feldern wie template, publishedby und ähnlichen für die Sortierung nach den "rohen" Werten sortiert wird, also nach Template- oder Benutzer-IDs und NICHT den zugehörigen Namen. Sie können auch eine zufällige Sortierung wählen, indem Sie "RAND()" eingeben.';
$_lang['pdotools_prop_sortbyTV'] = 'Nach der hier angegebenen TV sortieren. Wenn sie im Parameter &includeTVs nicht angegeben ist, wird sie automatisch mit einbezogen.';
$_lang['pdotools_prop_sortbyTVType'] = 'Gibt an, wie die Daten der TV beim Sortieren interpretiert werden sollen. Die Optionen sind "string", "integer", "decimal" und "datetime". Wenn diese Einstellung leer gelassen wird, wird die TV abhängig von ihrem Typ sortiert: Text, Zahl oder Datum.';
$_lang['pdotools_prop_sortdir'] = 'Sortierrichtung: absteigend oder aufsteigend';
$_lang['pdotools_prop_sortdirTV'] = 'Sortierrichtung der TV: aufsteigend bzw. absteigend. Leer (Snippet-Standard, As &sortdir) folgt &sortdir.';
$_lang['pdotools_prop_toPlaceholder'] = 'Wenn hier etwas eingegeben wird, wird das Ergebnis an den hier angegebenen Platzhalter übergeben, anstatt direkt ausgegeben zu werden.';
$_lang['pdotools_prop_toSeparatePlaceholders'] = 'Wenn hier etwas eingegeben wird, wird JEDES Ergebnis einem eigenen Platzhalter zugeordnet, der die hier eingegebene Bezeichnung hat, gefolgt von einer aufsteigenden Nummer (beginnend bei 0).';
$_lang['pdotools_prop_totalVar'] = 'Name des Platzhalters mit der Gesamtzahl passender Zeilen ohne Berücksichtigung von &limit. Er wird nur mit &setTotal=1 oder innerhalb von pdoPage gefüllt; die Rückgabemodi sql/ids überspringen die Zählung.';

$_lang['pdotools_prop_tpl'] = 'Name eines Chunks, der als Ressourcen-Template dient. Wird kein Chunk angegeben, so werden die Eigenschaften der im Suchergebnis enthaltenen Ressourcen direkt ausgegeben (in Array-Notation).';
$_lang['pdotools_prop_tplFirst'] = 'Name eines Chunks, der als Ressourcen-Template für die erste Ressource dient (siehe Eigenschaft "first").';
$_lang['pdotools_prop_tplLast'] = 'Name eines Chunks, der als Ressourcen-Template für die letzte Ressource dient (siehe Eigenschaft "last").';
$_lang['pdotools_prop_tplOdd'] = 'Name eines Chunks, der als Ressourcen-Template für Ressourcen mit einem ungeraden idx-Wert dient (siehe Eigenschaft "idx").';
$_lang['pdotools_prop_tplWrapper'] = 'Name eines Chunks, der als äußeres Template für die Ausgabe dient (und diese quasi umschließt). In pdoNeighbors rendert der Wrapper weiterhin den Wert für toPlaceholder, wenn auch toSeparatePlaceholders angegeben ist. In pdoCrumbs ist der Wert auch als [[+crumbs]] verfügbar (veralteter Alias von [[+output]]).';
$_lang['pdotools_prop_neighbors_tplWrapper'] = 'Name eines Chunks, der als äußeres Template für die Ausgabe dient (und diese quasi umschließt). Mit toSeparatePlaceholders rendert der Wrapper weiterhin den Wert für toPlaceholder.';
$_lang['pdotools_prop_tvPrefix'] = 'Das Präfix für Template-Variablen-Eigenschaften.';
$_lang['pdotools_prop_where'] = 'Ein Ausdruck im JSON-Stil mit Kriterien, aus denen zusätzliche WHERE-Bedingungen erstellt werden können.';
$_lang['pdotools_prop_wrapIfEmpty'] = 'Wenn diese Einstellung auf "Ja" gesetzt wird, wird der Inhalt des in "&tplWrapper" angegebenen Chunks auch dann ausgegeben, wenn die Ausgabe leer ist.';
$_lang['pdotools_prop_tplOperator'] = 'Ein optionaler Operator, der für den Vergleich der "tplCondition" mit den in "conditionalTpls" definierten Operanden verwendet wird. Standardwert ist == (ist gleich).';
$_lang['pdotools_prop_tplCondition'] = 'Eine Bedingung zum Vergleich mit der Eigenschaft conditionalTpls, um Ressourcen verschiedenen Templates zuzuordnen, basierend auf benutzerdefinierten Bedingungen.';
$_lang['pdotools_prop_conditionalTpls'] = 'Eine JSON-Map von Bedingungs-Operanden und Templates zum Vergleich mit der tplCondition-Eigenschaft unter Verwendung des angegebenen tplOperator.';
$_lang['pdotools_prop_tplCurrent'] = 'Сhunk für das aktuelle Dokument in der Navigation.';
$_lang['pdotools_prop_tplHome'] = 'Сhunk für den Link zur Startseite der Site.';
$_lang['pdotools_prop_tplMax'] = 'Сhunk, der am Anfang der Breadcrumb-Navigation eingefügt wird, wenn es mehr Elemente gibt, als durch "&limit" zugelassen werden.';
$_lang['pdotools_prop_tplPrev'] = 'Сhunk mit einem Link zum vorhergehenden Dokument.';
$_lang['pdotools_prop_tplUp'] = 'Сhunk mit einem Link zum übergeordneten Dokument (Elternelement).';
$_lang['pdotools_prop_tplNext'] = 'Сhunk mit einem Link zum nächsten Dokument.';

$_lang['pdotools_prop_select'] = 'Kommaseparierte Liste von Tabellenspalten, die aus der Datenbank ausgelesen werden sollen (schränkt die Abfrage auf die angegebenen Felder ein). Sie können einen JSON-String mit einem Array angeben, z.B. {"modResource":"id,pagetitle,content"}.';
$_lang['pdotools_prop_loadModels'] = 'Kommaseparierte Liste von zusätzlichen Komponenten, die für die Abfrage benötigt werden. Beispiel: "&loadModels=`minishop3,tickets`".';
$_lang['pdotools_prop_direction'] = 'Textrichtung oder Breadcrumbs-Sortierung: von links nach rechts (ltr) oder von rechts nach links (rtl), z.B. für arabischen Text.';
$_lang['pdotools_prop_id'] = 'ID der Ressource. Leer oder 0 bedeutet die aktuelle Ressource.';
$_lang['pdotools_prop_field'] = 'Feld der Ressource.';
$_lang['pdotools_prop_top'] = 'Wählt das Elternelement der angegebenen "&id" auf der Ebene "&top". Im "&ultimate"-Modus ist "&top" ein veralteter Alias von "&topId" und gibt weiterhin das Kind des genannten Vorfahren zurück.';  // von der Ressource aus gesehen nach oben?
$_lang['pdotools_prop_topId'] = 'ID des Vorfahren, zu dem im "&ultimate"-Modus aufgestiegen wird (der Vorfahre selbst wird zurückgegeben). Ohne "&ultimate" wirkungslos. "&top" ist sein veralteter Alias im Ultimate-Modus (aus Kompatibilität beibehalten: es gibt das Kind des genannten Vorfahren zurück, anders als topId; bei beiden gewinnt topId).';
$_lang['pdotools_prop_topLevel'] = 'Wählt das Elternelement der angegebenen "&id" auf der Ebene "&topLevel" vom Ursprung des Kontexts aus gesehen (im Ressourcen-Baum). Ohne "&ultimate" ist es die Tiefenebene ab der Wurzel; mit "&ultimate" ist es die Mindestanzahl verbleibender Vorfahren (die Wurzel zählt als 1).';

$_lang['pdotools_prop_forceXML'] = 'Erzwingt die Ausgabe der Seite im XML-Format.';
$_lang['pdotools_prop_sitemapSchema'] = 'Schema der Sitemap.';
$_lang['pdotools_prop_scheme'] = 'Schema der Generierung der Links: "uri" für die Ersetzung des Dokument-URI (sehr schnell) oder ein Parameter für modX::makeUrl().';

$_lang['pdotools_prop_field_default'] = 'Geben Sie ein zusätzliches Ressourcen-Feld an, dessen Inhalt zurückgegeben wird, wenn das in "&field" angegebene Feld der Ressource leer ist.';
$_lang['pdotools_prop_field_output'] = 'Der hier eingegebene Text wird zurückgegeben, wenn die in "&default" und "&field" definierten Felder der Ressource leer sind.';

$_lang['pdotools_prop_cache'] = 'Ergebnisse der Snippet-Ausführung cachen.';
$_lang['pdotools_prop_cachePageKey'] = 'Der Name des Schlüssel-Caches.';
$_lang['pdotools_prop_cacheTime'] = 'Zeit, bis der Cache ungültig wird, in Sekunden.';
$_lang['pdotools_prop_cacheKey'] = 'Cache-Schlüssel. Gespeichert in "core/cache/default/yourkey". Die Schreibweise "cache_key" ist ein veralteter Alias von cacheKey.';
$_lang['pdotools_prop_cacheAnonymous'] = 'Aktivieren Sie das Caching nur für nicht autorisierte Besucher.';
$_lang['pdotools_prop_setTotal'] = 'Alle passenden Zeilen zählen und den Platzhalter totalVar setzen.';
$_lang['pdotools_prop_disableMS3'] = 'Bedingungen für MiniShop3-Zusatzkategorien deaktivieren.';
$_lang['pdotools_prop_return'] = 'Ausgabeformat (verfügbare Modi hängen vom Snippet ab): chunks, data, json, sql, ids oder serialize. Die Schreibweise "tpl" ist ein veralteter Alias von "chunks".';
$_lang['pdotools_prop_titleOfLinks'] = 'Ressourcenfeld für den Linktitel ([[+title]]). Leer bedeutet pagetitle.';
$_lang['pdotools_prop_priorityTV'] = 'TV-Parameter, dessen Wert die Priorität des Sitemap-Eintrags überschreibt.';
$_lang['pdotools_prop_disableModernPagination'] = 'Modernes Paginierungs-Layout deaktivieren (klassisches verwenden).';
$_lang['pdotools_prop_element'] = 'Der Name des auszuführenden Snippets.';
$_lang['pdotools_prop_maxLimit'] = 'Das maximale Limit der Abfrage. Hat Vorrang vor dem Limit, das der Benutzer in einer URL angibt.';
$_lang['pdotools_prop_page'] = 'Die Nummer der Seite für die Ausgabe. Hat Vorrang vor der Nummer, die der Benutzer in der URL angegeben hat.';
$_lang['pdotools_prop_pageLimit'] = 'Anzahl der Links zu anderen Seiten. Ist dieser Wert größer oder gleich 7, wird der erweiterte Modus eingeschaltet.';
$_lang['pdotools_prop_pageNavVar'] = 'Name des Platzhalters für die Ausgabe der Paginierung (Links zu anderen Seiten).';
$_lang['pdotools_prop_pageCountVar'] = 'Name des Platzhalters für die Ausgabe der Anzahl der Seiten.';
$_lang['pdotools_prop_pageLinkScheme'] = 'Schema der Generierung der Links zu den Seiten. Sie können die Platzhalter [[+pageVarKey]] und [[+page]] verwenden.';
$_lang['pdotools_prop_pageVarKey'] = 'Der Name des Parameters, der in der URL die Seitennummer angibt.';
$_lang['pdotools_prop_plPrefix'] = 'Präfix für Platzhalter; Standard ist "wf.".';

$_lang['pdotools_prop_tplPage'] = 'Chunk für einen normalen Link zu einer Seite. Die Legacy-Klassen page-item/page-link sind veraltet (deprecated) und werden im nächsten Major-Release entfernt.';
$_lang['pdotools_prop_tplPageActive'] = 'Chunk für den Link zur aktuellen Seite. Die Legacy-Klassen page-item/page-link sind veraltet (deprecated) und werden im nächsten Major-Release entfernt.';
$_lang['pdotools_prop_tplPageFirst'] = 'Chunk für den Link zur ersten Seite. Die Legacy-Klassen page-item/page-link sind veraltet (deprecated) und werden im nächsten Major-Release entfernt.';
$_lang['pdotools_prop_tplPagePrev'] = 'Chunk für den Link zur vorhergehenden Seite. Die Legacy-Klassen page-item/page-link sind veraltet (deprecated) und werden im nächsten Major-Release entfernt.';
$_lang['pdotools_prop_tplPageLast'] = 'Chunk für den Link zur letzten Seite. Die Legacy-Klassen page-item/page-link sind veraltet (deprecated) und werden im nächsten Major-Release entfernt.';
$_lang['pdotools_prop_tplPageNext'] = 'Chunk für den Link zur nächsten Seite. Die Legacy-Klassen page-item/page-link sind veraltet (deprecated) und werden im nächsten Major-Release entfernt.';
$_lang['pdotools_prop_tplPageFirstEmpty'] = 'Chunk, der ausgegeben wird, wenn es keinen Link zur ersten Seite gibt (z.B. weil die aktuelle Seite die erste Seite ist). Die Legacy-Klassen page-item/page-link sind veraltet (deprecated) und werden im nächsten Major-Release entfernt.';
$_lang['pdotools_prop_tplPagePrevEmpty'] = 'Chunk, der ausgegeben wird, wenn es keinen Link zur vorhergehenden Seite gibt (z.B. weil die aktuelle Seite die erste Seite ist). Die Legacy-Klassen page-item/page-link sind veraltet (deprecated) und werden im nächsten Major-Release entfernt.';
$_lang['pdotools_prop_tplPageLastEmpty'] = 'Chunk, der ausgegeben wird, wenn es keinen Link zur letzten Seite gibt (z.B. weil die aktuelle Seite die letzte Seite ist). Die Legacy-Klassen page-item/page-link sind veraltet (deprecated) und werden im nächsten Major-Release entfernt.';
$_lang['pdotools_prop_tplPageNextEmpty'] = 'Chunk, der ausgegeben wird, wenn es keinen Link zur nächsten Seite gibt (z.B. weil die aktuelle Seite die letzte Seite ist). Die Legacy-Klassen page-item/page-link sind veraltet (deprecated) und werden im nächsten Major-Release entfernt.';
$_lang['pdotools_prop_tplPageSkip'] = 'Chunk, der fehlende Paginierungs-Links repräsentiert (z.B. durch Auslassungspunkte). Wird im erweiterten Modus (wenn die Eigenschaft "&pageLimit" auf einen Wert >= 7 gesetzt wurde) verwendet. Die Legacy-Klassen page-item/page-link sind veraltet (deprecated) und werden im nächsten Major-Release entfernt.';
$_lang['pdotools_prop_tplPageWrapper'] = 'Chunk, der den gesamten Paginierungs-Block definiert. Es können die Platzhalter [[+first]], [[+prev]], [[+pages]], [[+next]] und [[+last]] verwendet werden.';

$_lang['pdotools_prop_previewUnpublished'] = 'Optional. Wenn diese Einstellung auf "Ja" gesetzt wird, Sie in den Manager eingeloggt sind und die Berechtigung "view_unpublished" besitzen, so können Sie in der Vorschau Ihrer Site auch unveröffentlichte Ressourcen im Menü sehen.';
$_lang['pdotools_prop_checkPermissions'] = 'Kommaseparierte Liste von beim Erstellen des Menüs zu prüfenden Berechtigungen.';
$_lang['pdotools_prop_displayStart'] = 'Dokument wie von der startId im Menu angegeben anzeigen.';  // What is startId?
$_lang['pdotools_prop_hideSubMenus'] = 'Wenn diese Eigenschaft auf "Ja" gesetzt wird, werden alle nicht-aktiven Untermenüs aus der Snippet-Ausgabe entfernt. Dieser Parameter wirkt sich nur aus, wenn mehrere Ebenen angezeigt werden.';
$_lang['pdotools_prop_useWeblinkUrl'] = 'Wenn WebLinks in der Ausgabe verwendet werden und diese Einstellung auf "Ja" gesetzt wird, gibt das Snippet den Link aus, der im Weblink definiert ist, anstatt des normalen MODX-Links. Um die Standard-Anzeige von Weblinks zu nutzen (wie bei jeder anderen Ressource), setzen Sie diese Einstellung auf "Nein".';
$_lang['pdotools_prop_rowIdPrefix'] = 'Wenn hier etwas eingegeben wird, ersetzt das Skript den Platzhalter "id" durch eine eindeutige ID, die aus dem hier angegebenen Präfix, gefolgt von der Ressourcen-ID, besteht.';
$_lang['pdotools_prop_level'] = 'Anzahl der Ebenen, die im Menü angezeigt werden. Wenn Sie hier "0" eingeben, werden alle Ebenen angezeigt.';
$_lang['pdotools_prop_hereId'] = 'Optional. Wenn hier eine Ressourcen-ID eingegeben wird, wird die zugehörige Ressource im Menü als die aktuelle Ressource angezeigt. Standardmäßig wird die jeweils aktive Ressource im Menü als die aktuelle angezeigt.';

$_lang['pdotools_prop_webLinkClass'] = 'CSS-Klasse für Weblink-Elemente.';
$_lang['pdotools_prop_firstClass'] = 'CSS-Klasse für das erste Element einer Menü-Ebene.';
$_lang['pdotools_prop_hereClass'] = 'CSS-Klasse für alle Elemente entlang des Pfades bis zum aktuellen Element.';
$_lang['pdotools_prop_innerClass'] = 'CSS-Klasse für das innere Template.';
$_lang['pdotools_prop_lastClass'] = 'CSS-Klasse für das letzte Element einer Menü-Ebene.';
$_lang['pdotools_prop_levelClass'] = 'CSS-Klasse für die Angabe der jeweiligen Menü-Ebene. Die Nummer der jeweiligen Ebene wird an den hier eingegebenen Klassen-Namen angehängt (z.B. level1, level2, level3 etc., wenn Sie hier "level" eingeben).';
$_lang['pdotools_prop_outerClass'] = 'CSS-Klasse für das äußere Template.';
$_lang['pdotools_prop_parentClass'] = 'CSS-Klasse für Menüpunkte, die Container sind und Kindelemente besitzen.';
$_lang['pdotools_prop_rowClass'] = 'CSS-Klasse für jede Ausgabezeile (jeden Menüpunkt).';
$_lang['pdotools_prop_selfClass'] = 'CSS-Klasse für das aktuelle Element.';

$_lang['pdotools_prop_tplCategoryFolder'] = 'Name des Chunks, der das Template für den äußersten Container enthält; wenn hier nichts eingegeben wird, wird automatisch "&lt;ul&gt;[[+wf.wrapper]]&lt;/ul&gt;" verwendet. Die falsch geschriebene Variante tplCategoryFolders und der Wayfinder-Name categoryFoldersTpl werden ebenfalls als Aliase akzeptiert (tplCategoryFolders ist veraltet).';
$_lang['pdotools_prop_tplHere'] = 'Name des Chunks, der das Template für die aktuelle Ressource enthält, wenn diese ein Container ist und Kindelemente besitzt. Denken Sie an den Platzhalter [[+wf.wrapper]], um die untergeordneten Dokumente (Kindelemente) auszugeben.';
$_lang['pdotools_prop_tplInner'] = 'Name des Chunks, der das Template für alle Untermenüs enthält. Wenn diese Eigenschaft nicht definiert ist, wird stattdessen "outerTpl" verwendet.';
$_lang['pdotools_prop_tplInnerHere'] = 'Name des Chunks, der das Template für die aktuelle Ressource enthält, wenn sie sich in einem Unterordner befindet.';
$_lang['pdotools_prop_tplInnerRow'] = 'Name des Chunks, der das Template für die Ressourcen enthält, die sich in einem Unterordner befinden.';  // Really the current one??? See above!
$_lang['pdotools_prop_tplOuter'] = 'Name des Chunks, der das Template für den äußersten Container enthält; wenn hier nichts eingegeben wird, wird automatisch "&lt;ul&gt;[[+wrapper]]&lt;/ul&gt;" verwendet.';  // Same as pdotools_prop_tplCategoryFolder apart from the default HTML
$_lang['pdotools_prop_tplParentRow'] = 'Name des Chunks, der das Template für Ressourcen enthält, die Container sind und Kindelemente besitzen. Denken Sie an den Platzhalter [[+wrapper]], um die untergeordneten Dokumente (Kindelemente) auszugeben.';
$_lang['pdotools_prop_tplParentRowActive'] = 'Name des Chunks, der das Template enthält für Elemente, die Container sind, Kindelemente besitzen und gerade im Ressourcenbaum aktiv sind.';
$_lang['pdotools_prop_tplParentRowHere'] = 'Name des Chunks, der das Template für die aktuelle Ressource enthält, wenn diese ein Container ist und Kindelemente besitzt. Denken Sie an den Platzhalter [[+wf.wrapper]], um die untergeordneten Dokumente (Kindelemente) auszugeben.';
$_lang['pdotools_prop_tplStart'] = 'Name des Chunks, der das Template für das Startelement enthält, falls dies mittels des &displayStart-Parameters aktiviert wurde. Hinweis: Das Standard-Template zeigt das Startelement an, verlinkt es aber nicht. Wenn Sie keinen Link benötigen, kann dem Standard-Template eine Klasse zugeordnet werden, indem man den Parameter &firstClass=`className` verwendet.';

$_lang['pdotools_prop_ultimate'] = 'Die Parameter &top und &topLevel funktionieren wie im Snippet UltimateParent. Ohne &top, &topLevel und &topId wird der oberste Vorfahre gewählt. "&topId" wählt den Vorfahren per ID.';
$_lang['pdotools_prop_loop'] = 'Links als Schleife: Wenn es keinen Link zur nächsten Seite gibt, den Link zur ersten Seite anzeigen und umgekehrt. Die leere Seite wird mit bis zu &limit Nachbarn vom gegenüberliegenden Ende aufgefüllt; bei &limit=0 wird ein einzelner Schleifen-Nachbar verwendet.';

$_lang['pdotools_prop_countChildren'] = 'Die genaue Anzahl der aktiven Nachkommen des Dokumentes in beliebiger Verschachtelungstiefe im Platzhalter [[+children]] zur Verfügung stellen.';

$_lang['pdotools_prop_ajax'] = 'Unterstützung für Ajax-Requests aktivieren.';
$_lang['pdotools_prop_ajaxMode'] = 'Ajax-Paginierung "out of the box". Verfügbar in 3 Modi: "Default" (Standard), "Scroll" und "Button".';
$_lang['pdotools_prop_ajaxElemWrapper'] = 'CSS-Selektor für das Wrapper-Element, das die Ergebnisse und die Paginierung enthält.';
$_lang['pdotools_prop_ajaxElemRows'] = 'CSS-Selektor für das Element, das die Ergebnisse enthält.';
$_lang['pdotools_prop_ajaxElemPagination'] = 'CSS-Selektor für das Element, das die Paginierung enthält.';
$_lang['pdotools_prop_ajaxElemLink'] = 'CSS-Selektor für die Paginierungs-Links.';
$_lang['pdotools_prop_ajaxElemMore'] = 'CSS-Selektor für den "Mehr laden"-Button, wenn als ajaxMode "Button" gewählt wurde.';
$_lang['pdotools_prop_ajaxTplMore'] = 'Template-Chunk für den "Mehr"-Button, wenn als ajaxMode "Button" gewählt wurde. Muss einen in "ajaxElemMore" angegebenen Selektor enthalten.';
$_lang['pdotools_prop_ajaxHistory'] = 'Seitennummer in der URL speichern, wenn Sie den Ajax-Modus verwenden.';

$_lang['pdotools_prop_frontend_js'] = 'URL des JavaScripts, das durch das Snippet geladen wird.';
$_lang['pdotools_prop_frontend_css'] = 'URL der CSS-Datei, das durch das Snippet geladen wird.';

$_lang['pdotools_prop_setMeta'] = 'Registrierung von Metatags mit Links zur vorherigen und zur nächsten Seite.';

$_lang['pdotools_prop_title_limit'] = 'Das Limit bei der Abfrage der Eltern-Ressourcen.';
$_lang['pdotools_prop_title_cache'] = 'Cache für die Eltern-Ressourcen für den Seiten-Titel aktivieren.';
$_lang['pdotools_prop_title_outputSeparator'] = 'Zeichenkette, mit der die Elemente des Seiten-Titels separiert werden.';
$_lang['pdotools_prop_registerJs'] = 'JavaScript-Variablen in die Seite einfügen, um den &ajaxMode des Snippets pdoPage zu unterstützen.';
$_lang['pdotools_prop_tplPages'] = 'Template für die Paginierung im Seiten-Titel.';
$_lang['pdotools_prop_tplSearch'] = 'Template für die Suchanfrage im Seiten-Titel.';
$_lang['pdotools_prop_minQuery'] = 'Die minimale Länge der Suchanfrage für die Anzeige im Seiten-Titel.';
$_lang['pdotools_prop_queryVarKey'] = 'Der Name des GET-Parameters, der in der URL für den Suchbegriff verwendet werden soll.';
$_lang['pdotools_prop_titleField'] = 'Das Feld der aktuellen Ressource, das im Seitentitel angezeigt werden soll.';
$_lang['pdotools_prop_strictMode'] = 'Strikter Modus. pdoPage leitet beim Laden nicht existierender Seiten weiter.';  // In which case? When this is turned on or off?

$_lang['pdotools_prop_tplYear'] = 'Template für das Jahr';
$_lang['pdotools_prop_tplMonth'] = 'Template für den Monat';
$_lang['pdotools_prop_tplDay'] = 'Template für den Tag';
$_lang['pdotools_prop_dateField'] = 'Das Feld der Ressource, aus dem das Dokument-Datum ausgelesen werden soll: createdon, publishedon oder editedon.';
$_lang['pdotools_prop_dateFormat'] = 'Datumsformat (strftime-Stil %Y-%m-%d %H:%M oder date()-Stil Y-m-d H:i)';
// pdoSeo (#145)
$_lang['pdotools_prop_usePdoTitle'] = 'Den Seitentitel an das Snippet pdoTitle delegieren (mit seinen Paginierungs-/Suchsegmenten). Deaktivieren, um den Titel stattdessen aus titleTpl zu bauen.';
$_lang['pdotools_prop_titleTpl'] = 'Titel-Template bei deaktiviertem usePdoTitle. Platzhalter: Ressourcenfelder, site_name und title (der titleField-Wert).';
$_lang['pdotools_prop_descriptionFields'] = 'Kommagetrennte Kette von Ressourcenfeldern/TVs für die Meta-Beschreibung: der erste nicht-leere Wert gewinnt.';
$_lang['pdotools_prop_descriptionTpl'] = 'Optionales Beschreibungs-Template (Platzhalter: Ressourcenfelder und site_name). Leer bedeutet den Kettenwert unverändert.';
$_lang['pdotools_prop_descriptionMaxLength'] = 'Maximale Beschreibungslänge in Zeichen, Kürzung an Wortgrenzen. 0 deaktiviert die Kürzung.';
$_lang['pdotools_prop_stripTags'] = 'Tags entfernen und Leerzeichen in der Beschreibung zusammenfassen (und im Titel bei deaktiviertem usePdoTitle).';
$_lang['pdotools_prop_imageField'] = 'Ressourcenfeld/TV mit dem Bild für OpenGraph/Twitter.';
$_lang['pdotools_prop_imageDefault'] = 'Fallback-Bild-URL, wenn imageField leer ist.';
$_lang['pdotools_prop_canonical'] = 'Canonical-URL-Platzhalter setzen; die Seitenzahl der Paginierung aus der URL wird berücksichtigt.';
$_lang['pdotools_prop_noindexPagination'] = 'Seiten über die erste hinaus (nach pageVarKey) erhalten die robots-Anweisung noindex,follow.';
$_lang['pdotools_prop_noindexSearch'] = 'Aufrufe mit einem nicht-leeren queryKey-Parameter erhalten die robots-Anweisung noindex,follow.';
$_lang['pdotools_prop_queryKey'] = 'Name des Suchabfrage-Parameters in der URL (für die robots-Anweisung und das delegierte pdoTitle).';
$_lang['pdotools_prop_robotsIndex'] = 'Basis-robots-Anweisung für normale Seiten: index,follow wenn aktiviert, noindex,follow wenn deaktiviert.';
$_lang['pdotools_prop_ogType'] = 'og:type-Wert (website, article, ...).';
$_lang['pdotools_prop_twitterCard'] = 'twitter:card-Wert.';
$_lang['pdotools_prop_twitterSite'] = 'twitter:site-Wert (Platzhalter seoTwitterSite), wird verwendet, wenn gesetzt.';
$_lang['pdotools_prop_jsonLd'] = 'JSON-LD-Platzhalter aufbauen (WebPage + BreadcrumbList über die Elternkette).';
$_lang['pdotools_prop_tplJsonLd'] = 'Optionales eigenes JSON-LD-Template. Die Snippet-Platzhalter sind darin verfuegbar (seoTitle/seoDescription dort ohne HTML-Escaping).';
$_lang['pdotools_prop_tplHead'] = 'Optionales Template für einen fertigen <head>-Block: wenn gesetzt, gibt das Snippet den gerenderten Block statt eines leeren Strings zurück. Funktioniert sowohl mit MODX [[+...]] als auch mit Fenom {$...} Platzhaltern.';
// pdoRelated (#146)
$_lang['pdotools_prop_tvs'] = 'Kommagetrennte TV-Namen zum Vergleich. Werte werden als Ganzes verglichen (Multiselect-Elemente einzeln): getrimmt, für Zeichenketten ohne Groß-/Kleinschreibung, für Zahlen numerisch. Leer bei deaktiviertem byParent ergibt ein leeres Ergebnis.';
$_lang['pdotools_prop_byParent'] = 'Einen gemeinsamen Elternteil ebenfalls als einen Treffer zählen.';
$_lang['pdotools_prop_minMatches'] = 'Mindestanzahl an Treffern für einen Kandidaten.';
$_lang['pdotools_prop_poolLimit'] = 'Maximale Anzahl der vor dem Zählen/Sortieren geladenen Kandidaten (je Pool: nach TVs und nach Elternteil). 0 bedeutet unbegrenzt.';
$_lang['pdotools_prop_sameClass'] = 'Kandidaten auf die Klasse der Quellressource beschränken.';
$_lang['pdotools_prop_textMode'] = 'off: TV-Werte als Ganzes vergleichen (Standard). words: Text-TVs (textfield/textarea/richtext) wortweise vergleichen. stem: wie words, aber Wörter werden leicht gestemmt (eigene RU/EN-Regeln, Sprache nach Token-Skript). Pool-LIKE-Muster pro Text-TV sind auf die 100 längsten Token begrenzt.';
$_lang['pdotools_prop_textMinLength'] = 'Mindestwortlänge beim Aufteilen von Text-TV-Werten in den Modi words/stem. Kürzere Wörter werden ignoriert.';
$_lang['pdotools_prop_textStopWords'] = 'Zusätzliche Stoppwörter (kommagetrennt) für die Modi words/stem (zusätzlich zu den eingebauten RU/EN-Listen).';

// pdoCalendar (#147)
$_lang['pdotools_prop_dateTv'] = 'TV mit dem Event-Datum (Zeitstempel oder lesbares Datum/Uhrzeit). Leer oder unbekannt schaltet alle Zeilen auf dateField zurück.';
$_lang['pdotools_prop_endDateTv'] = 'Optionales TV mit dem Enddatum; das Event wird an jedem Tag seines Bereichs gezeigt. Leere/ungültige Werte bedeuten ein eintägiges Event.';
$_lang['pdotools_prop_mode'] = 'month: ein Monat mit Vor-/Zurück-Navigation; upcoming: nächste Events; range: expliziter Bereich dateFrom/dateTo.';
$_lang['pdotools_prop_year'] = 'Jahr für Modus month. 0/leer wird aus der URL (yearKey) oder der laufenden Periode genommen.';
$_lang['pdotools_prop_month'] = 'Monat (1–12) für Modus month. 0/leer wird aus der URL (monthKey) oder der laufenden Periode genommen.';
$_lang['pdotools_prop_yearKey'] = 'Name des URL-Parameters mit dem Jahr für die Monatsnavigation.';
$_lang['pdotools_prop_monthKey'] = 'Name des URL-Parameters mit dem Monat für die Monatsnavigation.';
$_lang['pdotools_prop_dateFrom'] = 'Expliziter Periodenstart für Modus range (und untere Grenze für upcoming).';
$_lang['pdotools_prop_dateTo'] = 'Explizites Periodenende für Modus range (und obere Grenze für upcoming).';
$_lang['pdotools_prop_daysAhead'] = 'Für Modus upcoming: Events ab heute um so viele Tage voraus (überschrieben durch explizite dateFrom/dateTo).';
$_lang['pdotools_prop_includePast'] = 'Für Modus upcoming: vergangene Events nicht verwerfen.';
$_lang['pdotools_prop_showEmptyDays'] = 'Tage ohne Events über tplEmptyDay rendern (Kalenderraster).';
$_lang['pdotools_prop_tplEvent'] = 'Event-Template innerhalb eines Tages. Platzhalter: Ressourcenfelder plus eventDate, eventTime, day, month, year, weekday, isWeekend, idx.';
$_lang['pdotools_prop_tplEmptyDay'] = 'Template für einen Tag ohne Events (bei aktiviertem showEmptyDays).';
$_lang['pdotools_prop_calendar_tplDay'] = 'Tages-Template. Platzhalter: day, month, year, weekday, date, isWeekend, events (Events mit outputSeparator verbunden), count.';
$_lang['pdotools_prop_calendar_tplOuter'] = 'Optionales Template für die gesamte Periode. Platzhalter: output, title, year, month, prev, next. Funktioniert sowohl mit MODX [[+...]] als auch mit Fenom {$...} Platzhaltern.';
