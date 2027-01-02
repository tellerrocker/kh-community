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
	'MF_ACP_INTRO'	=> 'Every feature can be turned on and off on its own. Stored data such as reactions and solutions is kept when you turn a feature off.',
	'MF_ACP_WRITE'	=> 'Writing and reacting',
	'MF_ACP_SOLVED'	=> 'Questions and solutions',
	'MF_ACP_READ'	=> 'Reading and finding',
	'MF_ACP_APP'	=> 'App and push',
	'MF_ACP_SEO'	=> 'Search engines and shared links',
	'MF_ACP_SPAM'	=> 'Spam protection',
	'MF_ACP_IMAGES'	=> 'Images',
	'MF_ACP_REACTIONS'	=> 'Reactions to posts',
	'MF_ACP_REACTION_SET'	=> 'Reactions offered',
	'MF_ACP_REACTION_SET_EXPLAIN'	=> 'Reactions already given stay visible even if unticked here.',
	'MF_ACP_MENTIONS'	=> 'Mention members with @name',
	'MF_ACP_MENTIONS_EXPLAIN'	=> 'Mentioned members are notified if they may read the post. Applies to new and edited posts.',
	'MF_ACP_DRAFTS'	=> 'Save drafts automatically',
	'MF_ACP_DRAFTS_EXPLAIN'	=> 'Members only. Unsent text is deleted after 60 days.',
	'MF_ACP_SOLVED_ON'	=> 'Mark answers as the solution',
	'MF_ACP_QA'	=> 'Question forums',
	'MF_ACP_QA_EXPLAIN'	=> 'Answers can be marked as the solution only in the forums selected. Topic authors and moderators may do so. Hold Ctrl to select several.',
	'MF_ACP_LIVE'	=> 'Show new replies without reloading',
	'MF_ACP_LIVE_EXPLAIN'	=> 'Open topics ask every 20 seconds, for guests every minute. Background tabs do not ask.',
	'MF_ACP_PREVIEW'	=> 'Preview when hovering a topic',
	'MF_ACP_SEARCH'	=> 'Instant search',
	'MF_ACP_SEARCH_EXPLAIN'	=> 'Opens with Ctrl and K or from the search field in the header.',
	'MF_ACP_SIMILAR'	=> 'Suggest similar topics when starting one',
	'MF_ACP_APP_ON'	=> 'Installable as an app, with push messages',
	'MF_ACP_APP_ON_EXPLAIN'	=> 'Messages travel encrypted through the service of each browser maker.',
	'MF_ACP_APP_COLOR'	=> 'App colour',
	'MF_ACP_APP_COLOR_EXPLAIN'	=> 'Background of the icon and of the picture shown when a topic is shared.',
	'MF_ACP_APP_ICON'	=> 'Own icon',
	'MF_ACP_APP_ICON_EXPLAIN'	=> 'Path from the board folder to a square PNG, JPG or WebP of at least 512 pixels. Empty: first letter of the board name.',
	'MF_ACP_HTTPS'	=> 'App and push only work over HTTPS.',
	'MF_ACP_SEO_ON'	=> 'Link preview, sitemap and data for Google',
	'MF_ACP_SITEMAP'	=> 'Submit this sitemap in Google Search Console. It contains only what guests may read.',
	'MF_ACP_URLS'	=> 'Readable addresses',
	'MF_ACP_URLS_EXPLAIN'	=> 'viewtopic.php?t=12 becomes title-of-the-topic-t12. This needs the rule shown here in the .htaccess file, directly below "RewriteEngine on". A phpBB update overwrites that file, so add the rule again afterwards.',
	'MF_ACP_REWRITE_OK'	=> 'The rule is active.',
	'MF_ACP_REWRITE_BAD'	=> 'The rule is not active yet. Turn on readable addresses only after that.',
	'MF_ACP_SPAM_ON'	=> 'Use the invisible spam protection',
	'MF_ACP_SPAM_ON_EXPLAIN'	=> 'Replaces the challenge chosen so far for registration and guest posts. Turning it off restores the previous one.',
	'MF_ACP_SPAM_BITS'	=> 'Strength of the puzzle',
	'MF_ACP_SPAM_BITS_EXPLAIN'	=> 'Every step doubles the effort. 18 takes about a second on ordinary devices and runs while the form is being filled in.',
	'MF_ACP_IMAGES_ON'	=> 'Shrink uploaded images and save them as WebP',
	'MF_ACP_IMAGES_ON_EXPLAIN'	=> 'Turns photos the right way up and removes location and camera data. Animated images stay as they are.',
	'MF_ACP_IMAGE_SIZE'	=> 'Longest side in pixels',
	'MF_ACP_IMAGE_QUALITY'	=> 'Image quality',
	'MF_ACP_IMAGE_QUALITY_EXPLAIN'	=> '30 to 100. 80 to 85 is recommended.',
	'MF_ACP_BAD_COLOR'	=> 'The colour must look like #1f2933.',
	'MF_ACP_BAD_ICON'	=> 'The icon was not found or is not a PNG, JPG or WebP.',
]);
