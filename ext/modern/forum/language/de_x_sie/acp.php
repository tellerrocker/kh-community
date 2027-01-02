<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

if (!defined('IN_PHPBB'))
{
	exit;
}

if (empty($lang) || !is_array($lang))
{
	$lang = [];
}

$lang = array_merge($lang, [
	'MF_ACP_INTRO'	=> 'Jede Funktion lässt sich einzeln ein- und ausschalten. Gespeicherte Daten wie Reaktionen und Lösungen bleiben beim Ausschalten erhalten.',
	'MF_ACP_WRITE'	=> 'Schreiben und reagieren',
	'MF_ACP_SOLVED'	=> 'Fragen und Lösungen',
	'MF_ACP_READ'	=> 'Lesen und finden',
	'MF_ACP_APP'	=> 'App und Push',
	'MF_ACP_SEO'	=> 'Suchmaschinen und geteilte Links',
	'MF_ACP_SPAM'	=> 'Spamschutz',
	'MF_ACP_IMAGES'	=> 'Bilder',
	'MF_ACP_REACTIONS'	=> 'Reaktionen auf Beiträge',
	'MF_ACP_REACTION_SET'	=> 'Angebotene Reaktionen',
	'MF_ACP_REACTION_SET_EXPLAIN'	=> 'Bereits vergebene Reaktionen bleiben sichtbar, auch wenn sie hier abgewählt sind.',
	'MF_ACP_MENTIONS'	=> 'Mitglieder mit @Name erwähnen',
	'MF_ACP_MENTIONS_EXPLAIN'	=> 'Erwähnte werden benachrichtigt, sofern sie den Beitrag lesen dürfen. Gilt für neue und bearbeitete Beiträge.',
	'MF_ACP_DRAFTS'	=> 'Entwürfe automatisch speichern',
	'MF_ACP_DRAFTS_EXPLAIN'	=> 'Nur für angemeldete Mitglieder. Nicht abgeschickte Texte werden nach 60 Tagen gelöscht.',
	'MF_ACP_SOLVED_ON'	=> 'Antworten als Lösung markieren',
	'MF_ACP_QA'	=> 'Foren mit Fragen',
	'MF_ACP_QA_EXPLAIN'	=> 'Nur in den gewählten Foren kann eine Antwort als Lösung markiert werden. Das dürfen Verfasser des Themas und Moderatoren. Mehrfachauswahl mit gedrückter Strg-Taste.',
	'MF_ACP_LIVE'	=> 'Neue Antworten ohne Neuladen anzeigen',
	'MF_ACP_LIVE_EXPLAIN'	=> 'Offene Themen fragen alle 20 Sekunden nach, bei Gästen jede Minute. Im Hintergrund ruht die Abfrage.',
	'MF_ACP_PREVIEW'	=> 'Vorschau beim Überfahren eines Themas',
	'MF_ACP_SEARCH'	=> 'Sofortsuche',
	'MF_ACP_SEARCH_EXPLAIN'	=> 'Öffnet sich mit Strg und K oder über das Suchfeld im Kopf.',
	'MF_ACP_SIMILAR'	=> 'Ähnliche Themen beim Eröffnen vorschlagen',
	'MF_ACP_APP_ON'	=> 'Als App installierbar, mit Push-Nachrichten',
	'MF_ACP_APP_ON_EXPLAIN'	=> 'Nachrichten laufen verschlüsselt über den Dienst des jeweiligen Browserherstellers.',
	'MF_ACP_APP_COLOR'	=> 'Farbe der App',
	'MF_ACP_APP_COLOR_EXPLAIN'	=> 'Hintergrund des Symbols und des Bildes, das beim Teilen eines Themas erscheint.',
	'MF_ACP_APP_ICON'	=> 'Eigenes Symbol',
	'MF_ACP_APP_ICON_EXPLAIN'	=> 'Pfad ab dem Forenordner zu einem quadratischen PNG, JPG oder WebP ab 512 Pixel. Leer: erster Buchstabe des Forennamens.',
	'MF_ACP_HTTPS'	=> 'App und Push funktionieren nur über HTTPS.',
	'MF_ACP_SEO_ON'	=> 'Linkvorschau, Sitemap und Angaben für Google',
	'MF_ACP_SITEMAP'	=> 'Diese Sitemap in der Google Search Console eintragen. Sie enthält nur, was Gäste lesen dürfen.',
	'MF_ACP_URLS'	=> 'Lesbare Adressen',
	'MF_ACP_URLS_EXPLAIN'	=> 'Aus viewtopic.php?t=12 wird titel-des-themas-t12. Dafür muss die Regel rechts in die Datei .htaccess, direkt unter „RewriteEngine on“. Ein Update von phpBB überschreibt diese Datei, dann die Regel erneut eintragen.',
	'MF_ACP_REWRITE_OK'	=> 'Die Regel ist aktiv.',
	'MF_ACP_REWRITE_BAD'	=> 'Die Regel ist noch nicht aktiv. Lesbare Adressen erst danach einschalten.',
	'MF_ACP_SPAM_ON'	=> 'Unsichtbaren Spamschutz verwenden',
	'MF_ACP_SPAM_ON_EXPLAIN'	=> 'Ersetzt die bisher gewählte Aufgabe bei Registrierung und Gastbeiträgen. Beim Ausschalten gilt wieder die vorherige.',
	'MF_ACP_SPAM_BITS'	=> 'Stärke der Rechenaufgabe',
	'MF_ACP_SPAM_BITS_EXPLAIN'	=> 'Jede Stufe verdoppelt den Aufwand. 18 dauert auf üblichen Geräten etwa eine Sekunde und läuft, während das Formular ausgefüllt wird.',
	'MF_ACP_IMAGES_ON'	=> 'Hochgeladene Bilder verkleinern und als WebP speichern',
	'MF_ACP_IMAGES_ON_EXPLAIN'	=> 'Dreht Fotos richtig herum und entfernt Aufnahmeort und Kameradaten. Bewegte Bilder bleiben unverändert.',
	'MF_ACP_IMAGE_SIZE'	=> 'Längste Seite in Pixel',
	'MF_ACP_IMAGE_QUALITY'	=> 'Qualität der Bilder',
	'MF_ACP_IMAGE_QUALITY_EXPLAIN'	=> '30 bis 100. Empfohlen sind 80 bis 85.',
	'MF_ACP_BAD_COLOR'	=> 'Die Farbe muss die Form #1f2933 haben.',
	'MF_ACP_BAD_ICON'	=> 'Das Symbol wurde nicht gefunden oder ist kein PNG, JPG oder WebP.',
]);
