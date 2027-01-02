<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\event;

use modern\forum\core\access;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/** Führt alle alten Wege zu den privaten Nachrichten in die Unterhaltungen */
class talks implements EventSubscriberInterface
{
	protected $access;
	protected $auth;
	protected $config;
	protected $db;
	protected $helper;
	protected $request;
	protected $talks;
	protected $template;
	protected $user;
	protected $tables;
	protected $php_ext;

	public function __construct(access $access, \phpbb\auth\auth $auth, \phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, \phpbb\controller\helper $helper, \phpbb\request\request_interface $request, \modern\forum\core\talks $talks, \phpbb\template\template $template, \phpbb\user $user, array $tables, $php_ext)
	{
		$this->access = $access;
		$this->auth = $auth;
		$this->config = $config;
		$this->db = $db;
		$this->helper = $helper;
		$this->request = $request;
		$this->talks = $talks;
		$this->template = $template;
		$this->user = $user;
		$this->tables = $tables;
		$this->php_ext = $php_ext;
	}

	public static function getSubscribedEvents()
	{
		return [
			// Nach der Pflicht zum zweiten Faktor, die Vorrang hat
			'core.user_setup_after'		=> ['redirect', -10],
			'core.page_header_after'	=> ['page_header', -5],
			'core.delete_user_after'	=> 'users_deleted',
			'core.notification_manager_add_notifications_for_users_modify_data'	=> 'notify',
		];
	}

	protected function is_old_area()
	{
		if ($this->user->page['page_name'] !== 'ucp.' . $this->php_ext)
		{
			return false;
		}
		$i = $this->request->variable('i', '');
		if (is_numeric($i) && $i > 0)
		{
			$result = $this->db->sql_query('SELECT module_basename FROM ' . $this->tables['modules'] . ' WHERE module_id = ' . (int) $i, 3600);
			$i = (string) $this->db->sql_fetchfield('module_basename');
			$this->db->sql_freeresult($result);
		}
		return in_array($i, ['pm', 'ucp_pm'], true);
	}

	public function redirect()
	{
		// Ein abgeschicktes altes Formular darf noch durch, sonst wäre der Text verloren
		if (!$this->access->on('talks') || $this->request->server('REQUEST_METHOD') === 'POST' || !$this->is_old_area() || !$this->talks->available())
		{
			return;
		}
		redirect($this->target());
	}

	protected function target()
	{
		$msg_id = $this->request->variable('p', 0);
		$action = $this->request->variable('action', '');
		$new = function (array $params) { return $this->helper->route('modern_forum_talk_new', $params, false); };
		if ($this->request->variable('mode', '') === 'compose')
		{
			$user_id = $this->request->variable('u', 0);
			$group_id = $this->request->variable('g', 0);
			if ($action === 'quotepost' && $msg_id)
			{
				return $new(['post' => $msg_id]);
			}
			if ($action === 'forward' && $msg_id)
			{
				return $new(['forward' => $msg_id]);
			}
			if (!$msg_id)
			{
				return $new($group_id ? ['group' => $group_id] : ($user_id ? ['to' => $user_id] : []));
			}
		}
		$talk_id = $msg_id ? $this->talks->of_message($msg_id) : 0;
		return $this->helper->route('modern_forum_talks', $talk_id ? ['id' => $talk_id, 'msg' => $msg_id] : [], false) . ($talk_id ? '#m' . $msg_id : '');
	}

	public function page_header()
	{
		if ($this->talks->available() && !defined('ADMIN_START'))
		{
			$url = $this->helper->route('modern_forum_talks');
			$this->template->assign_vars(['U_PRIVATEMSGS' => $url, 'U_RETURN_INBOX' => $url]);
		}
	}

	public function notify($event)
	{
		if ($event['notification_type_name'] === 'notification.type.pm' && $event['notify_users'])
		{
			$event['notify_users'] = $this->talks->filter_notified($event['notify_users'], (int) ($event['data']['msg_id'] ?? 0));
		}
	}

	public function users_deleted($event)
	{
		$this->talks->forget_users($event['user_ids']);
	}
}
