<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\core;

/** Vertrauensstufen: Neue werden gebremst, Bewährte kommen von selbst in eine Gruppe mit mehr Rechten */
class trust
{
	protected $auth;
	protected $config;
	protected $db;
	protected $tables;
	protected $root_path;
	protected $php_ext;

	public function __construct(\phpbb\auth\auth $auth, \phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, array $tables, $root_path, $php_ext)
	{
		$this->auth = $auth;
		$this->config = $config;
		$this->db = $db;
		$this->tables = $tables;
		$this->root_path = $root_path;
		$this->php_ext = $php_ext;
	}

	public function is_new(array $user)
	{
		return $user['user_id'] == ANONYMOUS || $user['user_posts'] < $this->config['mf_trust_posts'] || $user['user_regdate'] > time() - 86400 * $this->config['mf_trust_days'];
	}

	/** Gilt die Bremse für dieses Mitglied in diesem Forum? */
	public function limited(array $user, $forum_id)
	{
		return $this->config['mf_trust'] && !$this->auth->acl_get('m_approve', $forum_id) && $this->is_new($user);
	}

	public function too_many_today(array $user, $forum_id)
	{
		if (!$this->limited($user, $forum_id) || $user['user_id'] == ANONYMOUS || !$this->config['mf_trust_daily'])
		{
			return false;
		}
		$result = $this->db->sql_query('SELECT COUNT(post_id) AS number FROM ' . $this->tables['posts'] . ' WHERE poster_id = ' . (int) $user['user_id'] . ' AND post_time > ' . (time() - 86400));
		$number = (int) $this->db->sql_fetchfield('number');
		$this->db->sql_freeresult($result);
		return $number >= $this->config['mf_trust_daily'];
	}

	/** Verweise und Bilder, die aus dem Forum hinausführen */
	public function links($xml)
	{
		$number = 0;
		$home = parse_url(generate_board_url(), PHP_URL_HOST);
		if (preg_match_all('/<(?:URL|IMG)\b[^>]*?\s(?:url|src)="([^"]+)"/', $xml, $match))
		{
			foreach ($match[1] as $url)
			{
				$number += strcasecmp((string) parse_url(html_entity_decode($url, ENT_QUOTES, 'UTF-8'), PHP_URL_HOST), $home) ? 1 : 0;
			}
		}
		return $number;
	}

	/** Wer Beiträge, Zeit und mindestens eine positive Reaktion gesammelt hat, kommt in die gewählte Gruppe */
	public function promote()
	{
		$group = (int) $this->config['mf_trust_group'];
		if (!$this->config['mf_trust'] || !$group)
		{
			return;
		}
		$sql = 'SELECT u.user_id FROM ' . $this->tables['users'] . ' u
			WHERE u.user_type = ' . USER_NORMAL . '
				AND u.user_posts >= ' . (int) $this->config['mf_trust_up_posts'] . '
				AND u.user_regdate < ' . (time() - 86400 * (int) $this->config['mf_trust_up_days']) . '
				AND u.user_warnings = 0
				AND u.user_id NOT IN (SELECT m.user_id FROM ' . $this->tables['user_group'] . ' m WHERE m.group_id = ' . $group . ')'
				. ($this->config['mf_reactions'] ? ' AND u.user_id IN (SELECT p.poster_id FROM ' . $this->tables['reactions'] . ' r, ' . $this->tables['posts'] . ' p WHERE p.post_id = r.post_id)' : '');
		$result = $this->db->sql_query_limit($sql, 100);
		$users = array_map('intval', array_column($this->db->sql_fetchrowset($result) ?: [], 'user_id'));
		$this->db->sql_freeresult($result);
		if ($users)
		{
			if (!function_exists('group_user_add'))
			{
				include $this->root_path . 'includes/functions_user.' . $this->php_ext;
			}
			group_user_add($group, $users);
		}
	}
}
