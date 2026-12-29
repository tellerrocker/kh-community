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
	'MA_MENU' => 'Menu',
	'MA_CLOSE' => 'Close',
	'MA_SEARCH' => 'Search pages and settings',
	'MA_SEARCH_SHORT' => 'Search',
	'MA_SEARCH_EMPTY' => 'Nothing found. Try another term.',
	'MA_SEARCH_USER' => 'Open user “%s”',
	'MA_SEARCH_COUNT' => '%d results',
	'MA_THEME' => 'Appearance',
	'MA_THEME_AUTO' => 'Match device',
	'MA_THEME_LIGHT' => 'Light',
	'MA_THEME_DARK' => 'Dark',
	'MA_TO_FORUM' => 'Go to board',
	'MA_ADM_LOGOUT' => 'Leave administration',
	'MA_LOGOUT' => 'Log out of the board',
	'MA_OVERVIEW' => 'Overview',
	'MA_TODO' => 'To do',
	'MA_TODO_NONE' => 'All done. No approvals, reports or inactive users.',
	'MA_POSTS' => 'Posts',
	'MA_TOPICS' => 'Topics',
	'MA_USERS' => 'Users',
	'MA_FILES' => 'Attachments',
	'MA_PER_DAY' => '%s per day',
	'MA_SYSTEM' => 'System',
	'MA_MAINTENANCE' => 'Maintenance',
	'MA_LOG' => 'Latest actions',
	'MA_LOG_ALL' => 'Full log',
	'MA_INACTIVE_ALL' => 'All inactive users',
	'MA_UNSAVED' => 'Unsaved changes',
	'MA_SAVE' => 'Save',
	'MA_DISCARD' => 'Discard',
	'MA_MORE' => 'More actions',
	'MA_DRAG' => 'Move: drag or use the arrow keys',
	'MA_MOVE_SAVED' => 'Order saved',
	'MA_MOVE_FAILED' => 'The order could not be saved. The page will reload.',
	'MA_ACCENT' => 'Administration accent colour',
	'MA_ACCENT_EXPLAIN' => 'Colour of buttons, links and highlights. If it is too light or too dark, it is adjusted to stay readable.',
	'MA_ACCENT_INVALID' => 'The accent colour must look like #0b6e4f.',
	'MA_TODO_BOARD_DISABLED' => 'The board is disabled',
	'MA_TODO_POSTS' => [1 => 'post awaiting approval', 2 => 'posts awaiting approval'],
	'MA_TODO_REPORTS' => [1 => 'reported post', 2 => 'reported posts'],
	'MA_TODO_PM_REPORTS' => [1 => 'reported private message', 2 => 'reported private messages'],
	'MA_TODO_INACTIVE' => [1 => 'inactive user', 2 => 'inactive users'],
]);
