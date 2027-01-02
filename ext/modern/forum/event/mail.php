<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\event;

use modern\forum\core\access;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/** Macht aus jeder Textmail von phpBB eine gestaltete, mit Abbestellen und Antworten */
class mail implements EventSubscriberInterface
{
	protected $access;
	protected $config;
	protected $mailer;

	protected $method;
	protected $notification = false;
	protected $topic_id = 0;
	protected $headers = [];

	public function __construct(access $access, \phpbb\config\config $config, \modern\forum\core\mailer $mailer)
	{
		$this->access = $access;
		$this->config = $config;
		$this->mailer = $mailer;
	}

	public static function getSubscribedEvents()
	{
		return [
			'core.modify_notification_template'	=> 'look',
			'core.modify_notification_message'	=> 'message',
			'core.notification_message_email'	=> ['build', -50],
			'core.modify_email_headers'			=> 'headers',
		];
	}

	public function look($event)
	{
		$this->method = $event['method'];
		$vars = $event['template']->retrieve_vars(['U_NOTIFICATION_SETTINGS', 'U_VIEW_REPORT', 'U_VIEW_POST', 'U_VIEW_TOPIC', 'U_TOPIC', 'MF_DIGEST']);
		$this->notification = $vars['MF_DIGEST'] ? 'digest' : ($vars['U_NOTIFICATION_SETTINGS'] ? 'mail' : false);
		$this->topic_id = 0;
		// Auf Meldungen an Moderatoren soll niemand versehentlich öffentlich antworten
		if ($this->notification === 'mail' && !$vars['U_VIEW_REPORT'] && $vars['U_VIEW_POST'] && preg_match('/[?&]t=(\d+)/', (string) ($vars['U_VIEW_TOPIC'] ?: $vars['U_TOPIC']), $match))
		{
			$this->topic_id = (int) $match[1];
		}
	}

	/** phpBBs eigene Abbestellzeile weicht unserer, in einer E-Mail darf es nur eine geben */
	public function message($event)
	{
		if ($this->method === NOTIFY_EMAIL && $this->notification && $this->access->on('unsubscribe'))
		{
			$event['message'] = preg_replace('/^List-Unsubscribe:.*\R?/m', '', $event['message']);
		}
	}

	public function build($event)
	{
		$this->headers = [];
		$to = $event['addresses']['to'] ?? [];
		// Bei „E-Mail und Jabber“ bekäme Jabber sonst denselben umgebauten Inhalt
		if ($event['break'] || $this->method !== NOTIFY_EMAIL)
		{
			return;
		}
		$single = count($to) === 1 && empty($event['addresses']['cc']) && empty($event['addresses']['bcc']);
		$user = $single ? $this->mailer->user_by_email(reset($to)['email']) : null;
		$iso = $user ? $user['user_lang'] : $this->config['default_lang'];
		$text = $event['msg'];
		$unsubscribe = '';

		if ($user && $this->notification && $this->access->on('unsubscribe'))
		{
			$unsubscribe = $this->mailer->unsubscribe_url($user['user_id'], $this->notification);
			$this->headers[] = 'List-Unsubscribe: <' . $unsubscribe . '>';
			$this->headers[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
		}
		if ($user && $this->topic_id && $this->access->on('inbox'))
		{
			$address = $this->mailer->reply_address($user['user_id'], $this->topic_id);
			if ($address)
			{
				$this->headers[] = 'Reply-To: ' . $address;
				$text = $this->mailer->lang($iso, 'REPLY_LINE') . "\n\n" . $text;
			}
		}
		if ($this->access->on('htmlmail'))
		{
			list($header, $body) = $this->mailer->multipart($text, $this->mailer->html($text, $iso, $unsubscribe));
			$this->headers[] = $header;
			$event['msg'] = $body;
		}
		else
		{
			$event['msg'] = $text;
		}
	}

	public function headers($event)
	{
		if (!$this->headers)
		{
			return;
		}
		$replace = [];
		foreach ($this->headers as $line)
		{
			$replace[] = strtolower(strtok($line, ':'));
		}
		if (in_array('content-type', $replace, true))
		{
			$replace[] = 'content-transfer-encoding';
		}
		$event['headers'] = array_merge(array_values(array_filter($event['headers'], function ($line) use ($replace) {
			return !in_array(strtolower(strtok($line, ':')), $replace, true);
		})), $this->headers);
		$this->headers = [];
	}
}
