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
	'OPEN'	=> 'Im Forum öffnen',
	'UNSUBSCRIBE'	=> 'Diese E-Mails abbestellen',
	'REPLY_MARK'	=> 'Zum Antworten oberhalb dieser Zeile schreiben',
	'REPLY_LINE'	=> '--- Zum Antworten oberhalb dieser Zeile schreiben ---',
	'DAY'	=> 'heute',
	'WEEK'	=> 'diese Woche',
	'REPLY'	=> 'eine Antwort',
	'REPLIES'	=> '%d Antworten',
	'SOLVED'	=> 'gelöst',
	'MF_ERR_EMPTY'	=> 'Die Mail enthielt keinen neuen Text.',
	'MF_ERR_NOT_FOUND'	=> 'Das Thema gibt es nicht mehr oder es ist nicht mehr zugänglich.',
	'MF_ERR_NOT_ALLOWED'	=> 'In diesem Thema darf nicht mehr geantwortet werden.',
	'MF_ERR_FLOOD'	=> 'Der letzte Beitrag ist noch zu frisch. Bitte kurz warten und noch einmal senden.',
	'MF_ERR_NO_SUBJECT'	=> 'Der Betreff fehlt.',
	'MF_ERR_TEXT'	=> 'Der Text wurde nicht angenommen.',
	'MF_ERR_LIMIT'	=> 'Die Höchstzahl an Beiträgen für heute ist erreicht.',
]);
