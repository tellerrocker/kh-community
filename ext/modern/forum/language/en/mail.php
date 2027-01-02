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
	'OPEN'	=> 'Open in the forum',
	'UNSUBSCRIBE'	=> 'Unsubscribe from these emails',
	'REPLY_MARK'	=> 'Write your reply above this line',
	'REPLY_LINE'	=> '--- Write your reply above this line ---',
	'DAY'	=> 'today',
	'WEEK'	=> 'this week',
	'REPLY'	=> 'one reply',
	'REPLIES'	=> '%d replies',
	'SOLVED'	=> 'solved',
	'MF_ERR_EMPTY'	=> 'The email contained no new text.',
	'MF_ERR_NOT_FOUND'	=> 'The topic no longer exists or is no longer accessible.',
	'MF_ERR_NOT_ALLOWED'	=> 'Replies to this topic are no longer allowed.',
	'MF_ERR_FLOOD'	=> 'The last post was too recent. Please wait a moment and send it again.',
	'MF_ERR_NO_SUBJECT'	=> 'The subject is missing.',
	'MF_ERR_TEXT'	=> 'The text was not accepted.',
	'MF_ERR_LIMIT'	=> 'The maximum number of posts for today has been reached.',
]);
