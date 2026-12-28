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
	'KHE_BBCODE_S'	=> 'Strikethrough: [s]text[/s]',
	'KHE_BBCODE_H2'	=> 'Heading: [h2]text[/h2]',
	'KHE_BBCODE_H3'	=> 'Subheading: [h3]text[/h3]',
	'KHE_BBCODE_SPOILER'	=> 'Spoiler: [spoiler]text[/spoiler] or [spoiler=title]text[/spoiler]',
	'KHE_BBCODE_TABLE'	=> 'Table: [table][tr][td]cell[/td][/tr][/table]',
	'KHE_BBCODE_TR'	=> 'Table row',
	'KHE_BBCODE_TH'	=> 'Table header cell',
	'KHE_BBCODE_TD'	=> 'Table cell',
]);
