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
	'MF_REACT'	=> 'Reagieren',
	'MF_REACTION_LIKE'	=> 'Gefällt mir',
	'MF_REACTION_LOVE'	=> 'Großartig',
	'MF_REACTION_LAUGH'	=> 'Lustig',
	'MF_REACTION_WOW'	=> 'Erstaunlich',
	'MF_REACTION_THANKS'	=> 'Danke',
	'MF_REACTION_PARTY'	=> 'Glückwunsch',
	'MF_AND_MORE'	=> 'und %d weitere',
	'MF_NAME_AND_OTHERS'	=> [
		1	=> '%2$s und eine weitere Person',
		2	=> '%2$s und %1$d weitere',
	],
	'MF_NOTIFY_REACTION'	=> '<strong>Reaktion</strong> von %1$s auf deinen Beitrag:',
	'MF_NOTIFY_SOLVED'	=> '<strong>Lösung:</strong> %1$s hat deine Antwort als Lösung gewählt:',
	'MF_NOTIFY_MENTION'	=> [
		1	=> '<strong>Erwähnung</strong> von %1$s in:',
	],
	'MF_NOTIFICATION_TYPE_REACTION'	=> 'Jemand reagiert auf einen meiner Beiträge',
	'MF_NOTIFICATION_TYPE_SOLVED'	=> 'Meine Antwort wird als Lösung gewählt',
	'MF_NOTIFICATION_TYPE_MENTION'	=> 'Jemand erwähnt mich mit @Name',
	'NOTIFICATION_METHOD_MODERN_PUSH'	=> 'Push',
	'MF_SOLVED'	=> 'Gelöst',
	'MF_OPEN'	=> 'Offen',
	'MF_SOLVE'	=> 'Als Lösung markieren',
	'MF_UNSOLVE'	=> 'Lösung aufheben',
	'MF_IS_ANSWER'	=> 'Diese Antwort ist die Lösung',
	'MF_ANSWER'	=> 'Lösung',
	'MF_ANSWER_BY'	=> 'von %1$s, %2$s',
	'MF_ANSWER_GO'	=> 'Zur Antwort im Thema',
	'MF_NEW_REPLY'	=> 'Eine neue Antwort',
	'MF_NEW_REPLIES'	=> '%d neue Antworten',
	'MF_DRAFT_SAVED'	=> 'Entwurf gespeichert um %s',
	'MF_DRAFT_RESTORED'	=> 'Entwurf vom %s wiederhergestellt.',
	'MF_DRAFT_FOUND'	=> 'Es gibt einen Entwurf vom %s.',
	'MF_DRAFT_USE'	=> 'Übernehmen',
	'MF_DRAFT_DISCARD'	=> 'Verwerfen',
	'MF_DRAFT_FAILED'	=> 'Der Entwurf konnte nicht gespeichert werden.',
	'MF_LAST_REPLY'	=> 'Letzte Antwort',
	'MF_SOLUTION'	=> 'Lösung',
	'MF_REPLIES'	=> [
		1	=> 'eine Antwort',
		2	=> '%d Antworten',
	],
	'MF_SEARCH'	=> 'Themen, Foren und Mitglieder suchen',
	'MF_SEARCH_HINT'	=> 'Mindestens zwei Zeichen eingeben.',
	'MF_SEARCH_EMPTY'	=> 'Kein Titel passt. Die Volltextsuche durchsucht auch die Beiträge.',
	'MF_SEARCH_FULL'	=> 'In allen Beiträgen nach „%s“ suchen',
	'MF_SEARCH_TOPICS'	=> 'Themen',
	'MF_SEARCH_FORUMS'	=> 'Foren',
	'MF_SEARCH_USERS'	=> 'Mitglieder',
	'MF_CLOSE'	=> 'Schließen',
	'MF_SIMILAR'	=> 'Vielleicht schon beantwortet:',
	'MF_PUSH_TITLE'	=> 'Nachrichten auf diesem Gerät',
	'MF_PUSH_TEXT'	=> 'Neue Antworten, Erwähnungen und private Nachrichten erscheinen sofort auf diesem Gerät, auch wenn das Forum geschlossen ist. Welche Arten das sind, lässt sich unten in der Spalte „Push“ wählen.',
	'MF_PUSH_ACTIVE'	=> 'Dieses Gerät bekommt Nachrichten. Welche Arten das sind, lässt sich unten in der Spalte „Push“ wählen.',
	'MF_PUSH_ON'	=> 'Auf diesem Gerät einschalten',
	'MF_PUSH_OFF'	=> 'Auf diesem Gerät ausschalten',
	'MF_PUSH_BLOCKED'	=> 'Nachrichten sind im Browser für diese Seite gesperrt. Das lässt sich über das Symbol links neben der Adresse ändern.',
	'MF_PUSH_UNSUPPORTED'	=> 'Dieser Browser unterstützt keine Push-Nachrichten.',
	'MF_PUSH_IOS'	=> 'Auf iPhone und iPad zuerst „Teilen“ und „Zum Home-Bildschirm“ wählen. Danach das Forum über das neue Symbol öffnen und die Nachrichten hier einschalten.',
	'MF_PUSH_FAILED'	=> 'Die Anmeldung beim Push-Dienst des Browsers ist fehlgeschlagen.',
	'MF_INSTALL'	=> 'Als App installieren',
	'MF_OFFLINE'	=> 'Keine Verbindung',
	'MF_OFFLINE_TEXT'	=> 'Das Forum ist gerade nicht erreichbar. Sobald die Verbindung wieder steht, geht es hier weiter.',
	'MF_RETRY'	=> 'Erneut versuchen',
	'MF_FAILED'	=> 'Das hat nicht geklappt. Bitte die Seite neu laden und noch einmal versuchen.',
	'MF_CAPTCHA_NAME'	=> 'Unsichtbarer Schutz (Modern Forum)',
	'MF_CAPTCHA_BUSY'	=> 'Die Anfrage wird geprüft und gleich abgeschickt.',
	'MF_CAPTCHA_FAILED'	=> 'Die Spamprüfung ist fehlgeschlagen. Bitte das Formular noch einmal abschicken.',
	'MF_CAPTCHA_TRAP'	=> 'Dieses Feld leer lassen',
	'MF_CAPTCHA_NOSCRIPT'	=> 'Für die Spamprüfung muss JavaScript im Browser eingeschaltet sein.',
	'MF_CAPTCHA_DEMO'	=> 'Dieser Schutz ist für Besucher nicht sichtbar. Die Stärke lässt sich unter Erweiterungen, Modern Forum einstellen.',
]);
