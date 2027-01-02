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
	'ACP_MODERN_FORUM_SETTINGS'	=> 'Settings',
	'LOG_MODERN_FORUM'	=> '<strong>Changed Modern Forum settings</strong>',
	// Seit 2.0.0
	'ACP_MODERN_FORUM_ACCOUNT'	=> 'Sign-in',
	'ACP_MODERN_FORUM_MAIL'	=> 'Email',
	'ACP_MODERN_FORUM_TEAM'	=> 'Moderation',
	'ACP_MODERN_FORUM_TOPICS'	=> 'Topics',
	'ACP_MODERN_FORUM_PRIVACY'	=> 'Privacy',
	'ACP_MODERN_FORUM_API'	=> 'API',
	'LOG_MODERN_FORUM_RESET'	=> '<strong>Reset second sign-in step</strong><br>» %s',
	'LOG_MODERN_FORUM_RESTORED'	=> '<strong>Restored earlier version</strong><br>» %s',
	'LOG_MODERN_FORUM_JOB'	=> '<strong>Modern Forum: background job failed</strong><br>» %1$s: %2$s',
	// Seit 2.1.0
	'ACP_MODERN_FORUM_TALKS'	=> 'Messages, search, team',
]);
