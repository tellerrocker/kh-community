<?php
if (!defined('IN_PHPBB'))
{
	exit;
}

if (empty($lang) || !is_array($lang))
{
	$lang = [];
}

$lang = array_merge($lang, [
	'MA_MENU' => 'Menü',
	'MA_CLOSE' => 'Schließen',
	'MA_SEARCH' => 'Seiten und Einstellungen suchen',
	'MA_SEARCH_SHORT' => 'Suchen',
	'MA_SEARCH_EMPTY' => 'Nichts gefunden. Versuchen Sie einen anderen Begriff.',
	'MA_SEARCH_USER' => 'Benutzer „%s“ öffnen',
	'MA_SEARCH_COUNT' => '%d Treffer',
	'MA_THEME' => 'Darstellung',
	'MA_THEME_AUTO' => 'Wie das Gerät',
	'MA_THEME_LIGHT' => 'Hell',
	'MA_THEME_DARK' => 'Dunkel',
	'MA_TO_FORUM' => 'Zum Forum',
	'MA_ADM_LOGOUT' => 'Admin-Bereich verlassen',
	'MA_LOGOUT' => 'Vom Forum abmelden',
	'MA_OVERVIEW' => 'Übersicht',
	'MA_TODO' => 'Zu erledigen',
	'MA_TODO_NONE' => 'Alles erledigt. Keine Freigaben, Meldungen oder inaktiven Benutzer.',
	'MA_POSTS' => 'Beiträge',
	'MA_TOPICS' => 'Themen',
	'MA_USERS' => 'Benutzer',
	'MA_FILES' => 'Dateianhänge',
	'MA_PER_DAY' => '%s pro Tag',
	'MA_SYSTEM' => 'System',
	'MA_MAINTENANCE' => 'Wartung',
	'MA_LOG' => 'Letzte Aktionen',
	'MA_LOG_ALL' => 'Ganzes Protokoll',
	'MA_INACTIVE_ALL' => 'Alle inaktiven Benutzer',
	'MA_UNSAVED' => 'Ungespeicherte Änderungen',
	'MA_SAVE' => 'Speichern',
	'MA_DISCARD' => 'Verwerfen',
	'MA_MORE' => 'Weitere Aktionen',
	'MA_DRAG' => 'Verschieben: ziehen oder Pfeiltasten',
	'MA_MOVE_SAVED' => 'Reihenfolge gespeichert',
	'MA_MOVE_FAILED' => 'Die Reihenfolge konnte nicht gespeichert werden. Die Seite wird neu geladen.',
	'MA_ACCENT' => 'Akzentfarbe des Admin-Bereichs',
	'MA_ACCENT_EXPLAIN' => 'Farbe für Schaltflächen, Links und Markierungen. Ist sie zu hell oder zu dunkel, wird sie automatisch lesbar gemacht.',
	'MA_ACCENT_INVALID' => 'Die Akzentfarbe muss die Form #0b6e4f haben.',
	'MA_TODO_BOARD_DISABLED' => 'Das Forum ist abgeschaltet',
	'MA_TODO_POSTS' => [1 => 'Beitrag wartet auf Freigabe', 2 => 'Beiträge warten auf Freigabe'],
	'MA_TODO_REPORTS' => [1 => 'gemeldeter Beitrag', 2 => 'gemeldete Beiträge'],
	'MA_TODO_PM_REPORTS' => [1 => 'gemeldete private Nachricht', 2 => 'gemeldete private Nachrichten'],
	'MA_TODO_INACTIVE' => [1 => 'inaktiver Benutzer', 2 => 'inaktive Benutzer'],
]);
