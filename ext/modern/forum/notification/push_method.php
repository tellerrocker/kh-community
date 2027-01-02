<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\notification;

use modern\forum\core\access;

class push_method extends \phpbb\notification\method\base
{
	protected $config;
	protected $db;
	protected $language;
	protected $push;
	protected $user_loader;
	protected $users_table;

	public function __construct(\phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, \phpbb\language\language $language, \modern\forum\core\push $push, \phpbb\user_loader $user_loader, $users_table)
	{
		$this->config = $config;
		$this->db = $db;
		$this->language = $language;
		$this->push = $push;
		$this->user_loader = $user_loader;
		$this->users_table = $users_table;
	}

	public function get_type()
	{
		return 'notification.method.modern_push';
	}

	public function is_available()
	{
		return !empty($this->config['mf_app']);
	}

	public function notify()
	{
		$queue = $this->queue;
		$this->empty_queue();
		if (!$queue)
		{
			return;
		}

		$by_user = $load = [];
		foreach ($queue as $notification)
		{
			$by_user[(int) $notification->user_id][] = $notification;
			$load = array_merge($load, $notification->users_to_query());
		}
		$this->user_loader->load_users($load);

		// Jeder bekommt den Text in seiner eigenen Sprache, nicht in der des Absenders
		$languages = [];
		$result = $this->db->sql_query('SELECT user_id, user_lang FROM ' . $this->users_table . ' WHERE ' . $this->db->sql_in_set('user_id', array_keys($by_user)));
		while ($row = $this->db->sql_fetchrow($result))
		{
			$languages[$row['user_lang']][] = (int) $row['user_id'];
		}
		$this->db->sql_freeresult($result);

		$before = $this->language->get_used_language();
		$messages = [];
		foreach ($languages as $iso => $users)
		{
			$this->language->set_user_language($iso, true);
			foreach ($users as $user_id)
			{
				foreach ($by_user[$user_id] as $notification)
				{
					$messages[$user_id][] = [
						'title'	=> utf8_substr(rtrim(access::plain($notification->get_title()), ': '), 0, 150),
						'body'	=> utf8_substr(access::plain($notification->get_reference()), 0, 250),
						'url'	=> $this->absolute($notification->get_url()),
						'tag'	=> $notification->get_type() . $notification->item_id,
					];
				}
			}
		}
		$this->language->set_user_language($before, true);
		$this->push->send($messages);
	}

	/** Ohne die Sitzungskennung dessen, der die Nachricht ausgelöst hat */
	protected function absolute($url)
	{
		$url = preg_replace('/([?&])sid=[0-9a-f]*&?/', '$1', html_entity_decode($url, ENT_QUOTES, 'UTF-8'));
		$url = preg_replace('/[?&](?=#|$)/', '', $url);
		return preg_match('#^https?://#', $url) ? $url : generate_board_url() . '/' . preg_replace('#^(\.{0,2}/)+#', '', $url);
	}
}
