<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\core;

/** Merkt sich, auf welchen Geräten ein Mitglied angemeldet ist, und warnt bei einem neuen */
class devices
{
	protected $config;
	protected $db;
	protected $request;
	protected $user;
	protected $tables;
	protected $root_path;
	protected $php_ext;

	public function __construct(\phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, \phpbb\request\request_interface $request, \phpbb\user $user, array $tables, $root_path, $php_ext)
	{
		$this->config = $config;
		$this->db = $db;
		$this->request = $request;
		$this->user = $user;
		$this->tables = $tables;
		$this->root_path = $root_path;
		$this->php_ext = $php_ext;
	}

	public function listing($user_id)
	{
		$result = $this->db->sql_query('SELECT d.*, s.session_time FROM ' . $this->tables['devices'] . ' d
			LEFT JOIN ' . $this->tables['sessions'] . ' s ON (s.session_id = d.session_id AND s.session_user_id = d.user_id)
			WHERE d.user_id = ' . (int) $user_id . ' ORDER BY d.last_seen DESC');
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);
		return $rows;
	}

	/** Nach jeder neuen Sitzung eines Mitglieds */
	public function seen(array $session, $key_id)
	{
		$name = $this->config['cookie_name'] . '_mf_device';
		$value = $this->request->variable($name, '', false, \phpbb\request\request_interface::COOKIE);
		$value = preg_match('/^[0-9a-f]{40}$/', $value) ? $value : bin2hex(random_bytes(20));
		$user_id = (int) $session['session_user_id'];
		$hash = hash('sha256', $value);
		$this->user->set_cookie('mf_device', $value, time() + 31536000);

		$values = [
			'session_id'	=> $session['session_id'],
			'browser'		=> utf8_substr($session['session_browser'], 0, 150),
			'ip'			=> $session['session_ip'],
			'last_seen'		=> time(),
		] + ($key_id ? ['key_id' => $key_id] : []);
		$this->db->sql_query('UPDATE ' . $this->tables['devices'] . ' SET ' . $this->db->sql_build_array('UPDATE', $values) . ' WHERE user_id = ' . $user_id . " AND device_hash = '" . $hash . "'");
		if ($this->db->sql_affectedrows())
		{
			return;
		}

		$others = count($this->listing($user_id));
		$this->db->sql_query('INSERT INTO ' . $this->tables['devices'] . ' ' . $this->db->sql_build_array('INSERT', $values + ['user_id' => $user_id, 'device_hash' => $hash, 'first_seen' => time()]));
		// Das erste bekannte Gerät ist keine Neuigkeit, sondern der Anfang der Aufzeichnung
		if ($others)
		{
			$this->warn($values);
		}
	}

	protected function warn(array $device)
	{
		$row = $this->user->data;
		if (!$this->config['email_enable'] || !$row['user_email'])
		{
			return;
		}
		if (!class_exists('messenger'))
		{
			include $this->root_path . 'includes/functions_messenger.' . $this->php_ext;
		}
		$messenger = new \messenger(false);
		$messenger->template('@modern_forum/new_device', $row['user_lang']);
		$messenger->to($row['user_email'], $row['username']);
		$messenger->assign_vars([
			'USERNAME'	=> html_entity_decode($row['username'], ENT_COMPAT, 'UTF-8'),
			'DEVICE'	=> self::describe($device['browser']),
			'IP'		=> $device['ip'],
			'TIME'		=> (new \DateTime('now', new \DateTimeZone($row['user_timezone'] ?: 'UTC')))->format('d.m.Y H:i'),
			'U_ACCOUNT'	=> generate_board_url() . '/app.' . $this->php_ext . '/mf/account/security',
		]);
		$messenger->send(NOTIFY_EMAIL);
	}

	/** „Firefox, Windows“ statt der langen Kennung. Eigennamen, darum ohne Übersetzung. */
	public static function describe($agent)
	{
		$find = function (array $signs) use ($agent) {
			foreach ($signs as $sign => $name)
			{
				if (stripos($agent, $sign) !== false)
				{
					return $name;
				}
			}
			return '';
		};
		$browser = $find(['Edg' => 'Edge', 'OPR/' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'Firefox' => 'Firefox', 'FxiOS' => 'Firefox', 'CriOS' => 'Chrome', 'Chrome' => 'Chrome', 'Safari' => 'Safari']);
		$system = $find(['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Mac OS' => 'macOS', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux']);
		return trim($browser . ', ' . $system, ', ') ?: utf8_substr($agent, 0, 40);
	}

	protected function end(array $rows, $user_id)
	{
		$sessions = array_filter(array_column($rows, 'session_id'));
		$keys = array_filter(array_column($rows, 'key_id'));
		if ($sessions)
		{
			$this->db->sql_query('DELETE FROM ' . $this->tables['sessions'] . ' WHERE session_user_id = ' . (int) $user_id . ' AND ' . $this->db->sql_in_set('session_id', $sessions));
		}
		if ($keys)
		{
			$this->db->sql_query('DELETE FROM ' . $this->tables['sessions_keys'] . ' WHERE user_id = ' . (int) $user_id . ' AND ' . $this->db->sql_in_set('key_id', $keys));
		}
		if ($rows)
		{
			$this->db->sql_query('DELETE FROM ' . $this->tables['devices'] . ' WHERE user_id = ' . (int) $user_id . ' AND ' . $this->db->sql_in_set('device_id', array_map('intval', array_column($rows, 'device_id'))));
		}
	}

	public function sign_out($user_id, $device_id)
	{
		$this->end(array_filter($this->listing($user_id), function ($row) use ($device_id) { return $row['device_id'] == $device_id; }), $user_id);
	}

	/** Überall abmelden außer hier, auch auf Geräten aus der Zeit vor der Aufzeichnung */
	public function sign_out_others($user_id, $session_id)
	{
		$keep = '';
		$rows = [];
		foreach ($this->listing($user_id) as $row)
		{
			if ($row['session_id'] === $session_id)
			{
				$keep = $row['key_id'];
			}
			else
			{
				$rows[] = $row;
			}
		}
		$this->end($rows, $user_id);
		$this->db->sql_query('DELETE FROM ' . $this->tables['sessions'] . ' WHERE session_user_id = ' . (int) $user_id . " AND session_id <> '" . $this->db->sql_escape($session_id) . "'");
		$this->db->sql_query('DELETE FROM ' . $this->tables['sessions_keys'] . ' WHERE user_id = ' . (int) $user_id . ($keep ? " AND key_id <> '" . $this->db->sql_escape($keep) . "'" : ''));
	}
}
