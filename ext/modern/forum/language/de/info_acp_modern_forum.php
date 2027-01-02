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
	'ACP_MODERN_FORUM'	=> 'Modern Forum',
	'ACP_MODERN_FORUM_SETTINGS'	=> 'Einstellungen',
	'LOG_MODERN_FORUM'	=> '<strong>Einstellungen von Modern Forum geändert</strong>',
]);
