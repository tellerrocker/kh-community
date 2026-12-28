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

// Beschriftungen des Editors, gehen als Ganzes an das Skript
$lang = array_merge($lang, [
	'KHE_UI'	=> [
		'editor'	=> 'Nachricht',
		'toolbar'	=> 'Formatierung',
		'undo'	=> 'Rückgängig',
		'redo'	=> 'Wiederholen',
		'paragraph'	=> 'Text',
		'h2'	=> 'Überschrift',
		'h3'	=> 'Unterüberschrift',
		'style'	=> 'Absatzformat',
		'bold'	=> 'Fett',
		'italic'	=> 'Kursiv',
		'underline'	=> 'Unterstrichen',
		'strike'	=> 'Durchgestrichen',
		'color'	=> 'Schriftfarbe',
		'noColor'	=> 'Standardfarbe',
		'ownColor'	=> 'Eigene Farbe',
		'size'	=> 'Schriftgröße',
		'size50'	=> 'Winzig',
		'size85'	=> 'Klein',
		'size100'	=> 'Normal',
		'size150'	=> 'Groß',
		'size200'	=> 'Riesig',
		'clear'	=> 'Formatierung entfernen',
		'bullet'	=> 'Aufzählung',
		'ordered'	=> 'Nummerierte Liste',
		'quote'	=> 'Zitat',
		'wrote'	=> '{name} hat geschrieben',
		'code'	=> 'Codeblock',
		'codeLang'	=> 'Sprache',
		'plain'	=> 'Ohne Hervorhebung',
		'spoiler'	=> 'Spoiler',
		'spoilerTitle'	=> 'Titel des Spoilers',
		'table'	=> 'Tabelle',
		'rowAfter'	=> 'Zeile darunter',
		'rowBefore'	=> 'Zeile darüber',
		'colAfter'	=> 'Spalte rechts',
		'colBefore'	=> 'Spalte links',
		'rowDelete'	=> 'Zeile löschen',
		'colDelete'	=> 'Spalte löschen',
		'headerRow'	=> 'Kopfzeile',
		'tableDelete'	=> 'Tabelle löschen',
		'link'	=> 'Link',
		'linkUrl'	=> 'Adresse',
		'linkText'	=> 'Angezeigter Text',
		'linkRemove'	=> 'Link entfernen',
		'linkInvalid'	=> 'Bitte eine vollständige Adresse eingeben, zum Beispiel https://keyhelp.de',
		'image'	=> 'Bild',
		'imageUrl'	=> 'Adresse des Bildes',
		'imageInvalid'	=> 'Bitte eine Adresse eingeben, die mit http:// oder https:// beginnt.',
		'imageHint'	=> 'Eigene Bilder kannst du in den Text ziehen oder einfügen.',
		'insert'	=> 'Einfügen',
		'apply'	=> 'Übernehmen',
		'smiley'	=> 'Smiley',
		'more'	=> 'Weitere BBCodes',
		'attachment'	=> 'Anhang',
		'source'	=> 'BBCode',
		'sourceTip'	=> 'BBCode-Quelltext bearbeiten',
		'visual'	=> 'Editor',
		'visualTip'	=> 'Zum Editor wechseln',
		'lossy'	=> 'Dieser Text enthält BBCode, den der Editor nicht sicher darstellen kann, zum Beispiel ein nicht geschlossenes Tag. Er bleibt deshalb im Quelltext.',
	],
]);
