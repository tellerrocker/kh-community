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
	'MF_REACT'	=> 'React',
	'MF_REACTION_LIKE'	=> 'Like',
	'MF_REACTION_LOVE'	=> 'Love',
	'MF_REACTION_LAUGH'	=> 'Funny',
	'MF_REACTION_WOW'	=> 'Wow',
	'MF_REACTION_THANKS'	=> 'Thanks',
	'MF_REACTION_PARTY'	=> 'Congratulations',
	'MF_AND_MORE'	=> 'and %d more',
	'MF_NAME_AND_OTHERS'	=> [
		1	=> '%2$s and one other',
		2	=> '%2$s and %1$d others',
	],
	'MF_NOTIFY_REACTION'	=> '<strong>Reaction</strong> from %1$s to your post:',
	'MF_NOTIFY_SOLVED'	=> '<strong>Solution:</strong> %1$s marked your answer as the solution:',
	'MF_NOTIFY_MENTION'	=> [
		1	=> '<strong>Mentioned</strong> by %1$s in:',
	],
	'MF_NOTIFICATION_TYPE_REACTION'	=> 'Someone reacts to one of my posts',
	'MF_NOTIFICATION_TYPE_SOLVED'	=> 'My answer is marked as the solution',
	'MF_NOTIFICATION_TYPE_MENTION'	=> 'Someone mentions me with @name',
	'NOTIFICATION_METHOD_MODERN_PUSH'	=> 'Push',
	'MF_SOLVED'	=> 'Solved',
	'MF_OPEN'	=> 'Open',
	'MF_SOLVE'	=> 'Mark as solution',
	'MF_UNSOLVE'	=> 'Unmark solution',
	'MF_IS_ANSWER'	=> 'This answer is the solution',
	'MF_ANSWER'	=> 'Solution',
	'MF_ANSWER_BY'	=> 'by %1$s, %2$s',
	'MF_ANSWER_GO'	=> 'Go to the answer',
	'MF_NEW_REPLY'	=> 'One new reply',
	'MF_NEW_REPLIES'	=> '%d new replies',
	'MF_DRAFT_SAVED'	=> 'Draft saved at %s',
	'MF_DRAFT_RESTORED'	=> 'Draft from %s restored.',
	'MF_DRAFT_FOUND'	=> 'There is a draft from %s.',
	'MF_DRAFT_USE'	=> 'Use it',
	'MF_DRAFT_DISCARD'	=> 'Discard',
	'MF_DRAFT_FAILED'	=> 'The draft could not be saved.',
	'MF_LAST_REPLY'	=> 'Latest reply',
	'MF_SOLUTION'	=> 'Solution',
	'MF_REPLIES'	=> [
		1	=> 'one reply',
		2	=> '%d replies',
	],
	'MF_SEARCH'	=> 'Search topics, forums and members',
	'MF_SEARCH_HINT'	=> 'Type at least two characters.',
	'MF_SEARCH_EMPTY'	=> 'No title matches. The full search also looks inside posts.',
	'MF_SEARCH_FULL'	=> 'Search all posts for "%s"',
	'MF_SEARCH_TOPICS'	=> 'Topics',
	'MF_SEARCH_FORUMS'	=> 'Forums',
	'MF_SEARCH_USERS'	=> 'Members',
	'MF_CLOSE'	=> 'Close',
	'MF_SIMILAR'	=> 'Perhaps already answered:',
	'MF_PUSH_TITLE'	=> 'Messages on this device',
	'MF_PUSH_TEXT'	=> 'New replies, mentions and private messages appear on this device right away, even when the board is closed. Choose which ones in the "Push" column below.',
	'MF_PUSH_ACTIVE'	=> 'This device receives messages. Choose which ones in the "Push" column below.',
	'MF_PUSH_ON'	=> 'Turn on for this device',
	'MF_PUSH_OFF'	=> 'Turn off for this device',
	'MF_PUSH_BLOCKED'	=> 'Messages from this site are blocked in the browser. You can change that with the icon to the left of the address.',
	'MF_PUSH_UNSUPPORTED'	=> 'This browser does not support push messages.',
	'MF_PUSH_IOS'	=> 'On iPhone and iPad, first choose "Share" and "Add to Home Screen". Then open the board from the new icon and turn messages on here.',
	'MF_PUSH_FAILED'	=> 'The browser’s push service could not be reached.',
	'MF_INSTALL'	=> 'Install as app',
	'MF_OFFLINE'	=> 'No connection',
	'MF_OFFLINE_TEXT'	=> 'The board cannot be reached right now. You can continue as soon as the connection is back.',
	'MF_RETRY'	=> 'Try again',
	'MF_FAILED'	=> 'That did not work. Please reload the page and try again.',
	'MF_CAPTCHA_NAME'	=> 'Invisible protection (Modern Forum)',
	'MF_CAPTCHA_BUSY'	=> 'Your request is being checked and will be sent in a moment.',
	'MF_CAPTCHA_FAILED'	=> 'The spam check failed. Please submit the form again.',
	'MF_CAPTCHA_TRAP'	=> 'Leave this field empty',
	'MF_CAPTCHA_NOSCRIPT'	=> 'The spam check needs JavaScript to be turned on in the browser.',
	'MF_CAPTCHA_DEMO'	=> 'Visitors do not see this protection. Set its strength under Extensions, Modern Forum.',
]);
