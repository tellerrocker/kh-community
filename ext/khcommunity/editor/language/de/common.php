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
	'KHE_SPOILER'	=> 'Spoiler',
	'KHE_BBCODE_S'	=> 'Durchgestrichen: [s]Text[/s]',
	'KHE_BBCODE_H2'	=> 'Überschrift: [h2]Text[/h2]',
	'KHE_BBCODE_H3'	=> 'Unterüberschrift: [h3]Text[/h3]',
	'KHE_BBCODE_SPOILER'	=> 'Spoiler: [spoiler]Text[/spoiler] oder [spoiler=Titel]Text[/spoiler]',
	'KHE_BBCODE_TABLE'	=> 'Tabelle: [table][tr][td]Zelle[/td][/tr][/table]',
	'KHE_BBCODE_TR'	=> 'Tabellenzeile',
	'KHE_BBCODE_TH'	=> 'Kopfzelle',
	'KHE_BBCODE_TD'	=> 'Tabellenzelle',
]);
