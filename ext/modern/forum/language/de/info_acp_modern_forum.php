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
	// Seit 2.0.0
	'ACP_MODERN_FORUM_ACCOUNT'	=> 'Anmeldung',
	'ACP_MODERN_FORUM_MAIL'	=> 'E-Mail',
	'ACP_MODERN_FORUM_TEAM'	=> 'Moderation',
	'ACP_MODERN_FORUM_TOPICS'	=> 'Themen',
	'ACP_MODERN_FORUM_PRIVACY'	=> 'Datenschutz',
	'ACP_MODERN_FORUM_API'	=> 'Schnittstelle',
	'LOG_MODERN_FORUM_RESET'	=> '<strong>Zweiten Schritt der Anmeldung zurückgesetzt</strong><br>» %s',
	'LOG_MODERN_FORUM_RESTORED'	=> '<strong>Frühere Fassung wiederhergestellt</strong><br>» %s',
	'LOG_MODERN_FORUM_JOB'	=> '<strong>Modern Forum: Hintergrundarbeit fehlgeschlagen</strong><br>» %1$s: %2$s',
	// Seit 2.1.0
	'ACP_MODERN_FORUM_TALKS'	=> 'Nachrichten, Suche, Team',
]);
