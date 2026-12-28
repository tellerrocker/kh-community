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
		'editor'	=> 'Message',
		'toolbar'	=> 'Formatting',
		'undo'	=> 'Undo',
		'redo'	=> 'Redo',
		'paragraph'	=> 'Text',
		'h2'	=> 'Heading',
		'h3'	=> 'Subheading',
		'style'	=> 'Paragraph style',
		'bold'	=> 'Bold',
		'italic'	=> 'Italic',
		'underline'	=> 'Underline',
		'strike'	=> 'Strikethrough',
		'color'	=> 'Text colour',
		'noColor'	=> 'Default colour',
		'ownColor'	=> 'Custom colour',
		'size'	=> 'Text size',
		'size50'	=> 'Tiny',
		'size85'	=> 'Small',
		'size100'	=> 'Normal',
		'size150'	=> 'Large',
		'size200'	=> 'Huge',
		'clear'	=> 'Clear formatting',
		'bullet'	=> 'Bulleted list',
		'ordered'	=> 'Numbered list',
		'quote'	=> 'Quote',
		'wrote'	=> '{name} wrote',
		'code'	=> 'Code block',
		'codeLang'	=> 'Language',
		'plain'	=> 'No highlighting',
		'spoiler'	=> 'Spoiler',
		'spoilerTitle'	=> 'Spoiler title',
		'table'	=> 'Table',
		'rowAfter'	=> 'Row below',
		'rowBefore'	=> 'Row above',
		'colAfter'	=> 'Column right',
		'colBefore'	=> 'Column left',
		'rowDelete'	=> 'Delete row',
		'colDelete'	=> 'Delete column',
		'headerRow'	=> 'Header row',
		'tableDelete'	=> 'Delete table',
		'link'	=> 'Link',
		'linkUrl'	=> 'Address',
		'linkText'	=> 'Displayed text',
		'linkRemove'	=> 'Remove link',
		'linkInvalid'	=> 'Enter a full address, for example https://keyhelp.de',
		'image'	=> 'Image',
		'imageUrl'	=> 'Image address',
		'imageInvalid'	=> 'Enter an address that starts with http:// or https://.',
		'imageHint'	=> 'You can drag or paste your own images into the text.',
		'insert'	=> 'Insert',
		'apply'	=> 'Apply',
		'smiley'	=> 'Smiley',
		'more'	=> 'More BBCodes',
		'attachment'	=> 'Attachment',
		'source'	=> 'BBCode',
		'sourceTip'	=> 'Edit BBCode source',
		'visual'	=> 'Editor',
		'visualTip'	=> 'Switch to the editor',
		'lossy'	=> 'This text contains BBCode the editor cannot show safely, such as an unclosed tag. It stays in source view.',
	],
]);
