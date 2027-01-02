<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\core;

/** Datenauskunft, Kontolöschung und Aufbewahrungsfristen */
class privacy
{
	protected $config;
	protected $db;
	protected $utils;
	protected $tables;
	protected $root_path;
	protected $php_ext;

	public function __construct(\phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, \phpbb\textformatter\utils_interface $utils, array $tables, $root_path, $php_ext)
	{
		$this->config = $config;
		$this->db = $db;
		$this->utils = $utils;
		$this->tables = $tables;
		$this->root_path = $root_path;
		$this->php_ext = $php_ext;
	}

	protected static function plain($text)
	{
		return html_entity_decode((string) $text, ENT_QUOTES, 'UTF-8');
	}

	protected static function date($time)
	{
		return $time ? gmdate('c', (int) $time) : null;
	}

	/** Schreibt die Auskunft Stück für Stück, damit auch zehntausend Beiträge in den Speicher passen */
	public function export($user_id, callable $write)
	{
		$user_id = (int) $user_id;
		$flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
		$result = $this->db->sql_query('SELECT * FROM ' . $this->tables['users'] . ' WHERE user_id = ' . $user_id);
		$user = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		$write("{\n\"forum\": " . json_encode(['name' => self::plain($this->config['sitename']), 'url' => generate_board_url(), 'exported' => gmdate('c')], $flags));
		$profile = [
			'id'			=> $user_id,
			'username'		=> self::plain($user['username']),
			'email'			=> $user['user_email'],
			'registered'	=> self::date($user['user_regdate']),
			'registration_ip'	=> $user['user_ip'],
			'last_visit'	=> self::date($user['user_lastvisit']),
			'posts'			=> (int) $user['user_posts'],
			'birthday'		=> trim($user['user_birthday']),
			'language'		=> $user['user_lang'],
			'timezone'		=> $user['user_timezone'],
			'jabber'		=> $user['user_jabber'] ?? '',
			'signature'		=> $user['user_sig'] !== '' ? self::plain($this->utils->unparse($user['user_sig'])) : '',
			'warnings'		=> (int) $user['user_warnings'],
			'weekly_mail_days'	=> (int) $user['mf_digest'],
		];
		$result = $this->db->sql_query('SELECT * FROM ' . $this->tables['profile_fields_data'] . ' WHERE user_id = ' . $user_id);
		foreach ($this->db->sql_fetchrow($result) ?: [] as $name => $value)
		{
			if (strpos($name, 'pf_') === 0 && (string) $value !== '')
			{
				$profile['fields'][substr($name, 3)] = self::plain($value);
			}
		}
		$this->db->sql_freeresult($result);
		$write(",\n\"profile\": " . json_encode($profile, $flags));

		$t = $this->tables;
		$lists = [
			'posts'			=> ["SELECT p.post_id AS id, p.topic_id, t.topic_title, p.post_subject, p.post_time AS at_time, p.poster_ip AS ip, p.post_text AS body FROM {$t['posts']} p LEFT JOIN {$t['topics']} t ON (t.topic_id = p.topic_id) WHERE p.poster_id = $user_id ORDER BY p.post_id"],
			'sent_messages'	=> ["SELECT msg_id AS id, message_subject, message_time AS at_time, author_ip AS ip, message_text AS body FROM {$t['privmsgs']} WHERE author_id = $user_id ORDER BY msg_id"],
			'conversations'	=> ["SELECT k.talk_title, m.left_time, m.talk_muted FROM {$t['talk_members']} m, {$t['talks']} k WHERE m.user_id = $user_id AND k.talk_id = m.talk_id ORDER BY k.talk_id"],
			'attachments'	=> ["SELECT attach_id AS id, post_msg_id AS post_id, real_filename, attach_comment, filesize, filetime AS at_time FROM {$t['attachments']} WHERE poster_id = $user_id ORDER BY attach_id"],
			'reactions'		=> ["SELECT post_id, reaction, reaction_time AS at_time FROM {$t['reactions']} WHERE user_id = $user_id"],
			'saved_posts'	=> ["SELECT post_id, note, remind_time, saved_time AS at_time FROM {$t['saved']} WHERE user_id = $user_id"],
			'muted_topics'	=> ["SELECT topic_id FROM {$t['muted']} WHERE user_id = $user_id"],
			'watched_topics'	=> ["SELECT topic_id FROM {$t['topics_watch']} WHERE user_id = $user_id"],
			'watched_forums'	=> ["SELECT forum_id FROM {$t['forums_watch']} WHERE user_id = $user_id"],
			'bookmarks'		=> ["SELECT topic_id FROM {$t['bookmarks']} WHERE user_id = $user_id"],
			'drafts'		=> ["SELECT draft_key, draft_time AS at_time, draft_data AS json_data FROM {$t['drafts']} WHERE user_id = $user_id"],
			'classic_drafts'	=> ["SELECT draft_subject, save_time AS at_time, draft_message FROM {$t['core_drafts']} WHERE user_id = $user_id"],
			'scheduled_topics'	=> ["SELECT title, forum_id, publish_time AS at_time FROM {$t['scheduled']} WHERE user_id = $user_id"],
			'devices'		=> ["SELECT browser, ip, first_seen, last_seen FROM {$t['devices']} WHERE user_id = $user_id"],
			'sessions'		=> ["SELECT session_start AS at_time, session_ip AS ip, session_browser AS browser FROM {$t['sessions']} WHERE session_user_id = $user_id"],
			'passkeys'		=> ["SELECT passkey_name, created, used FROM {$t['passkeys']} WHERE user_id = $user_id"],
			'push_devices'	=> ["SELECT endpoint, push_time AS at_time FROM {$t['push']} WHERE user_id = $user_id"],
			'api_keys'		=> ["SELECT key_name, can_write, created, used FROM {$t['api_keys']} WHERE user_id = $user_id"],
			'poll_votes'	=> ["SELECT topic_id, poll_option_id, vote_user_ip AS ip FROM {$t['poll_votes']} WHERE vote_user_id = $user_id"],
			'warnings'		=> ["SELECT post_id, warning_time AS at_time FROM {$t['warnings']} WHERE user_id = $user_id"],
			'groups'		=> ["SELECT g.group_name FROM {$t['user_group']} m, {$t['groups']} g WHERE m.user_id = $user_id AND m.user_pending = 0 AND g.group_id = m.group_id"],
		];
		foreach ($lists as $name => list($sql))
		{
			$write(",\n\"" . $name . '": [');
			$first = true;
			$result = $this->db->sql_query($sql);
			while ($row = $this->db->sql_fetchrow($result))
			{
				$out = [];
				foreach ($row as $key => $value)
				{
					if ($key === 'at_time')
					{
						$out['time'] = self::date($value);
					}
					else if (in_array($key, ['remind_time', 'left_time', 'first_seen', 'last_seen', 'created', 'used'], true))
					{
						$out[$key] = self::date($value);
					}
					else if ($key === 'body')
					{
						$out['text'] = self::plain($this->utils->unparse($value));
					}
					else if ($key === 'json_data')
					{
						$out['content'] = json_decode($value, true);
					}
					else
					{
						$out[$key] = is_numeric($value) && strlen($value) < 15 && $key !== 'note' ? $value + 0 : self::plain($value);
					}
				}
				$write(($first ? "\n" : ",\n") . json_encode($out, $flags & ~JSON_PRETTY_PRINT));
				$first = false;
			}
			$this->db->sql_freeresult($result);
			$write(($first ? '' : "\n") . ']');
		}
		$write("\n}\n");
	}

	/* ---- Konto löschen ---- */

	public function plan_deletion($user_id)
	{
		$time = time() + 86400 * max(1, (int) $this->config['mf_selfdelete_days']);
		$this->db->sql_query('UPDATE ' . $this->tables['users'] . ' SET mf_delete_time = ' . $time . ' WHERE user_id = ' . (int) $user_id);
		return $time;
	}

	public function cancel_deletion($user_id)
	{
		$this->db->sql_query('UPDATE ' . $this->tables['users'] . ' SET mf_delete_time = 0 WHERE user_id = ' . (int) $user_id);
	}

	/** Fällige Konten löschen. Beiträge bleiben lesbar, aber ohne Namen und ohne IP-Adresse. */
	public function delete_due()
	{
		if (!$this->config['mf_selfdelete'])
		{
			return;
		}
		$result = $this->db->sql_query_limit('SELECT * FROM ' . $this->tables['users'] . ' WHERE mf_delete_time > 0 AND mf_delete_time <= ' . time() . ' AND user_type <> ' . USER_FOUNDER, 5);
		$rows = $this->db->sql_fetchrowset($result) ?: [];
		$this->db->sql_freeresult($result);
		foreach ($rows as $row)
		{
			$user_id = (int) $row['user_id'];
			// Wurde das Mitglied inzwischen ins Team geholt, entscheidet wieder ein Mensch
			$auth = new \phpbb\auth\auth();
			$auth->acl($row);
			if ($auth->acl_get('a_'))
			{
				$this->cancel_deletion($user_id);
				continue;
			}
			if (!function_exists('user_delete'))
			{
				include $this->root_path . 'includes/functions_user.' . $this->php_ext;
			}
			$this->db->sql_query('UPDATE ' . $this->tables['posts'] . " SET poster_ip = '' WHERE poster_id = " . $user_id);
			$this->db->sql_query('UPDATE ' . $this->tables['privmsgs'] . " SET author_ip = '' WHERE author_id = " . $user_id);
			user_delete('retain', [$user_id], false);
			$this->db->sql_query('DELETE FROM ' . $this->tables['log'] . ' WHERE user_id = ' . $user_id . ' AND log_type = ' . LOG_USERS);
		}
	}

	/* ---- Fristen ---- */

	public function tidy()
	{
		$before = function ($name) { return time() - 86400 * (int) $this->config[$name]; };
		if ($this->config['mf_keep_ips'])
		{
			$this->db->sql_query('UPDATE ' . $this->tables['posts'] . " SET poster_ip = '' WHERE poster_ip <> '' AND post_time < " . $before('mf_keep_ips'));
			$this->db->sql_query('UPDATE ' . $this->tables['privmsgs'] . " SET author_ip = '' WHERE author_ip <> '' AND message_time < " . $before('mf_keep_ips'));
			$this->db->sql_query('UPDATE ' . $this->tables['devices'] . " SET ip = '' WHERE ip <> '' AND last_seen < " . $before('mf_keep_ips'));
			$this->db->sql_query('UPDATE ' . $this->tables['log'] . " SET log_ip = '' WHERE log_ip <> '' AND log_time < " . $before('mf_keep_ips'));
			$this->db->sql_query('UPDATE ' . $this->tables['users'] . " SET user_ip = '' WHERE user_ip <> '' AND user_regdate < " . $before('mf_keep_ips'));
		}
		if ($this->config['mf_keep_logs'])
		{
			$this->db->sql_query('DELETE FROM ' . $this->tables['log'] . ' WHERE log_time < ' . $before('mf_keep_logs'));
		}
		if ($this->config['mf_keep_history'])
		{
			$this->db->sql_query('DELETE FROM ' . $this->tables['revisions'] . ' WHERE revision_time < ' . $before('mf_keep_history'));
		}
		$this->db->sql_query('DELETE FROM ' . $this->tables['tokens'] . ' WHERE expires < ' . time());
		// Ein Jahr nicht benutzt: Die zugehörige Anmeldung ist längst abgelaufen
		$this->db->sql_query('DELETE FROM ' . $this->tables['devices'] . ' WHERE last_seen < ' . (time() - 31536000));
	}
}
