<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\core;

/**
 * Unterhaltungen auf phpBBs privaten Nachrichten.
 *
 * Jede Zeile in privmsgs_to (eine Nachricht bei einem Mitglied) bekommt die Nummer ihrer Unterhaltung. Zugeordnet wird
 * erst, wenn das Mitglied seine Nachrichten öffnet. So muss keine Umstellung über alle alten Nachrichten laufen, und
 * auch was andere Erweiterungen verschicken, landet am richtigen Platz. Ohne diese Erweiterung fehlt nur die Nummer.
 */
class talks
{
	/** Ab so vielen Empfängern ist es ein Rundschreiben, jeder antwortet für sich */
	const MAX_MEMBERS = 50;
	const PER_PAGE = 40;

	/** @var int Unterhaltung, in die gerade geschrieben wird */
	public $sending = 0;

	protected $access;
	protected $auth;
	protected $config;
	protected $db;
	protected $language;
	protected $notifications;
	protected $user;
	protected $utils;
	protected $tables;
	protected $root_path;
	protected $php_ext;
	protected $ids = [];

	public function __construct(access $access, \phpbb\auth\auth $auth, \phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, \phpbb\language\language $language, \phpbb\notification\manager $notifications, \phpbb\user $user, $utils, array $tables, $root_path, $php_ext)
	{
		$this->access = $access;
		$this->auth = $auth;
		$this->config = $config;
		$this->db = $db;
		$this->language = $language;
		$this->notifications = $notifications;
		$this->user = $user;
		$this->utils = $utils;
		$this->tables = $tables;
		$this->root_path = $root_path;
		$this->php_ext = $php_ext;
	}

	public function available()
	{
		return $this->access->on('talks') && $this->config['allow_privmsg'] && $this->access->member() && $this->auth->acl_get('u_readpm');
	}

	public function may_send()
	{
		return $this->available() && $this->auth->acl_get('u_sendpm');
	}

	public function may_group()
	{
		return $this->config['allow_mass_pm'] && $this->auth->acl_get('u_masspm');
	}

	public function may_attach()
	{
		return $this->config['allow_pm_attach'] && $this->auth->acl_get('u_pm_attach');
	}

	protected function me()
	{
		return (int) $this->user->data['user_id'];
	}

	protected function rows($sql, $limit = 0, $start = 0)
	{
		$result = $limit ? $this->db->sql_query_limit($sql, $limit, $start) : $this->db->sql_query($sql);
		$rows = $this->db->sql_fetchrowset($result) ?: [];
		$this->db->sql_freeresult($result);
		return $rows;
	}

	protected function includes()
	{
		foreach (['submit_pm' => 'functions_privmsgs', 'generate_text_for_storage' => 'functions_content', 'phpbb_get_banned_user_ids' => 'functions_user'] as $function => $file)
		{
			if (!function_exists($function))
			{
				include $this->root_path . 'includes/' . $file . '.' . $this->php_ext;
			}
		}
		if (!class_exists('parse_message'))
		{
			include $this->root_path . 'includes/message_parser.' . $this->php_ext;
		}
	}

	/* ---- Zuordnen ---- */

	/** Nummer zu einem Schlüssel, bei Bedarf neu angelegt */
	protected function id_for($key, array $members, $title = '', $starter = 0, $time = 0)
	{
		if (isset($this->ids[$key]))
		{
			return $this->ids[$key];
		}
		$find = 'SELECT talk_id FROM ' . $this->tables['talks'] . " WHERE talk_key = '" . $this->db->sql_escape($key) . "'";
		$row = $this->rows($find, 1);
		if (!$row)
		{
			// Zwei Seitenaufrufe zugleich: Der eindeutige Schlüssel lässt nur einen gewinnen
			$this->db->sql_return_on_error(true);
			$done = $this->db->sql_query('INSERT INTO ' . $this->tables['talks'] . ' ' . $this->db->sql_build_array('INSERT', ['talk_key' => $key, 'talk_title' => $title, 'starter_id' => (int) $starter, 'talk_time' => (int) $time ?: time()]));
			$this->db->sql_return_on_error(false);
			$row = $done ? [['talk_id' => $this->db->sql_nextid()]] : $this->rows($find, 1);
			if ($done)
			{
				$this->db->sql_multi_insert($this->tables['talk_members'], array_map(function ($user_id) use ($row) {
					return ['talk_id' => (int) $row[0]['talk_id'], 'user_id' => (int) $user_id];
				}, array_values(array_unique($members))));
			}
		}
		return $this->ids[$key] = (int) $row[0]['talk_id'];
	}

	protected static function pair_key($a, $b)
	{
		return 'p' . min($a, $b) . '-' . max($a, $b);
	}

	/** Nummer der Unterhaltung zu zweit oder 0, wenn es noch keine gibt */
	public function pair($user_id)
	{
		$row = $this->rows('SELECT talk_id FROM ' . $this->tables['talks'] . " WHERE talk_key = '" . self::pair_key($this->me(), (int) $user_id) . "'", 1);
		return $row ? (int) $row[0]['talk_id'] : 0;
	}

	/** Ordnet Nachrichten zu, die noch zu keiner Unterhaltung gehören: alte und solche aus anderen Quellen */
	public function adopt()
	{
		$me = $this->me();
		for ($i = 0; $i < 40; $i++)
		{
			$rows = $this->rows('SELECT t.msg_id, t.author_id, m.root_level, m.to_address, m.message_subject, m.message_time
				FROM ' . $this->tables['privmsgs_to'] . ' t, ' . $this->tables['privmsgs'] . ' m
				WHERE t.user_id = ' . $me . ' AND t.mf_talk = 0 AND m.msg_id = t.msg_id
				ORDER BY t.msg_id', 500);
			if (!$rows)
			{
				return;
			}
			$found = [];
			$roots = array_filter(array_map('intval', array_column($rows, 'root_level')));
			$known = $roots ? array_column($this->rows('SELECT t.msg_id, t.mf_talk FROM ' . $this->tables['privmsgs_to'] . ' t, ' . $this->tables['talks'] . " k WHERE t.user_id = $me AND k.talk_id = t.mf_talk AND k.talk_key LIKE 'n%' AND " . $this->db->sql_in_set('t.msg_id', $roots)), 'mf_talk', 'msg_id') : [];
			foreach ($rows as $row)
			{
				$found[$this->place($row, $known)][] = (int) $row['msg_id'];
			}
			foreach ($found as $talk_id => $ids)
			{
				$this->db->sql_query('UPDATE ' . $this->tables['privmsgs_to'] . ' SET mf_talk = ' . (int) $talk_id . ' WHERE user_id = ' . $me . ' AND mf_talk = 0 AND ' . $this->db->sql_in_set('msg_id', $ids));
			}
		}
	}

	protected function place(array $row, array $known)
	{
		$me = $this->me();
		$author = (int) $row['author_id'];
		preg_match_all('/\bu_(\d+)/', $row['to_address'], $match);
		$all = array_unique(array_merge([$author], array_map('intval', $match[1])));
		$wide = strpos($row['to_address'], 'g_') !== false || count($all) > self::MAX_MEMBERS;

		if ($author === ANONYMOUS)
		{
			// Gelöschte Mitglieder sind nicht mehr zu unterscheiden, der Faden schon
			return $this->id_for('d' . $me . '-' . ((int) $row['root_level'] ?: (int) $row['msg_id']), [$me], '', 0, $row['message_time']);
		}
		if ($author === $me && ($wide || count($all) < 2 && $match[1] === []))
		{
			return $this->id_for('m' . (int) $row['msg_id'], [$me], $row['message_subject'], $me, $row['message_time']);
		}
		if ($wide || !in_array($me, $all, true) || count($all) < 3)
		{
			// Wer eine Blindkopie bekam, sieht sie beim Absender. Die offenen Empfänger erfahren davon weiterhin nichts.
			$other = $author === $me ? (int) (array_values(array_diff($all, [$me]))[0] ?? $me) : $author;
			return $this->id_for(self::pair_key($me, $other), [$me, $other], '', $author, $row['message_time']);
		}
		if (isset($known[(int) $row['root_level']]))
		{
			return (int) $known[(int) $row['root_level']];
		}
		sort($all);
		return $this->id_for('s' . sha1(implode(',', $all)), $all, preg_replace('/^(Re|Fwd?|WG|AW): */i', '', $row['message_subject']), $author, $row['message_time']);
	}

	/* ---- Lesen ---- */

	/** @return array|null Unterhaltung, wenn der Besucher dazugehört oder dazugehörte */
	public function get($talk_id)
	{
		$row = $this->rows('SELECT k.*, m.left_time, m.talk_muted, m.seen_time FROM ' . $this->tables['talks'] . ' k, ' . $this->tables['talk_members'] . ' m WHERE k.talk_id = ' . (int) $talk_id . ' AND m.talk_id = k.talk_id AND m.user_id = ' . $this->me(), 1);
		return $row ? $row[0] + ['pair' => $row[0]['talk_key'][0] === 'p'] : null;
	}

	/** @return array talk_id => Mitglieder, ohne den Besucher selbst, es sei denn $all */
	public function members(array $talks, $all = false)
	{
		$list = array_fill_keys($talks, []);
		if ($talks)
		{
			$rows = $this->rows('SELECT m.talk_id, m.user_id AS member_id, m.left_time, m.seen_time, u.user_id, u.username, u.user_colour, u.user_type, u.user_inactive_reason, u.user_allow_pm, u.user_avatar, u.user_avatar_type, u.user_avatar_width, u.user_avatar_height
				FROM ' . $this->tables['talk_members'] . ' m
				LEFT JOIN ' . $this->tables['users'] . ' u ON (u.user_id = m.user_id)
				WHERE ' . $this->db->sql_in_set('m.talk_id', array_map('intval', $talks)) . '
				ORDER BY u.username_clean');
			foreach ($rows as $row)
			{
				if ($all || (int) $row['member_id'] !== $this->me())
				{
					$row['username'] = $row['username'] ?? $this->language->lang('MF_TALK_GONE');
					$list[(int) $row['talk_id']][(int) $row['member_id']] = $row;
				}
			}
		}
		return $list;
	}

	/** HTML-maskiert */
	public function title(array $talk, array $others)
	{
		$here = array_filter($others, function ($row) { return !$row['left_time']; });
		if ($talk['talk_key'][0] === 'd')
		{
			return $this->language->lang('MF_TALK_GONE');
		}
		if ($talk['talk_title'] !== '' && $talk['talk_key'][0] !== 'p')
		{
			return censor_text($talk['talk_title']);
		}
		$names = array_column($here ?: $others, 'username') ?: [$talk['talk_key'][0] === 'p' ? $this->user->data['username'] : $this->language->lang('MF_TALK_ALONE')];
		return count($names) > 3 ? $this->language->lang('MF_TALK_MORE', implode(', ', array_slice($names, 0, 2)), count($names) - 2) : implode(', ', $names);
	}

	/** Liste der eigenen Unterhaltungen, die neueste zuerst */
	public function listing($start, $limit, $search = '')
	{
		$me = $this->me();
		$where = '';
		if ($search !== '')
		{
			$any = $this->db->get_any_char();
			$like = function ($column, $text) use ($any) { return $this->db->sql_lower_text($column) . ' ' . $this->db->sql_like_expression($any . $text . $any); };
			$low = utf8_strtolower($search);
			$where = ' AND (t.mf_talk IN (SELECT m.talk_id FROM ' . $this->tables['talk_members'] . ' m, ' . $this->tables['talk_members'] . ' i, ' . $this->tables['users'] . ' u WHERE i.user_id = ' . $me . ' AND m.talk_id = i.talk_id AND m.user_id <> ' . $me . ' AND u.user_id = m.user_id AND ' . $like('u.username_clean', utf8_clean_string($search)) . ')
				OR t.mf_talk IN (SELECT k.talk_id FROM ' . $this->tables['talks'] . ' k WHERE ' . $like('k.talk_title', $low) . ')
				OR t.msg_id IN (SELECT p.msg_id FROM ' . $this->tables['privmsgs'] . ' p, ' . $this->tables['privmsgs_to'] . ' x WHERE x.user_id = ' . $me . ' AND p.msg_id = x.msg_id AND ' . $like('p.message_text', $low) . '))';
		}
		$rows = $this->rows('SELECT t.mf_talk, MAX(t.msg_id) AS last_id, SUM(t.pm_unread) AS unread
			FROM ' . $this->tables['privmsgs_to'] . ' t
			WHERE t.user_id = ' . $me . ' AND t.mf_talk > 0' . $where . '
			GROUP BY t.mf_talk ORDER BY last_id DESC', $limit, $start);
		$ids = array_map('intval', array_column($rows, 'mf_talk'));
		if (!$ids)
		{
			return [];
		}
		$talks = array_column($this->rows('SELECT k.*, m.left_time, m.talk_muted FROM ' . $this->tables['talks'] . ' k, ' . $this->tables['talk_members'] . ' m WHERE ' . $this->db->sql_in_set('k.talk_id', $ids) . ' AND m.talk_id = k.talk_id AND m.user_id = ' . $me), null, 'talk_id');
		$members = $this->members($ids);
		$last = array_column($this->rows('SELECT m.msg_id, m.author_id, m.message_text, m.message_time, m.message_attachment, t.pm_deleted FROM ' . $this->tables['privmsgs'] . ' m, ' . $this->tables['privmsgs_to'] . ' t WHERE ' . $this->db->sql_in_set('m.msg_id', array_map('intval', array_column($rows, 'last_id'))) . ' AND t.msg_id = m.msg_id AND t.user_id = ' . $me), null, 'msg_id');
		$list = [];
		foreach ($rows as $row)
		{
			$id = (int) $row['mf_talk'];
			if (isset($talks[$id], $last[$row['last_id']]))
			{
				$list[] = ['talk' => $talks[$id], 'others' => $members[$id], 'unread' => (int) $row['unread'], 'last' => $last[$row['last_id']]];
			}
		}
		return $list;
	}

	/** Die neueste Nachricht überhaupt und alles Ungelesene */
	public function pulse()
	{
		$row = $this->rows('SELECT MAX(msg_id) AS newest, SUM(pm_unread) AS unread FROM ' . $this->tables['privmsgs_to'] . ' WHERE user_id = ' . $this->me(), 1);
		return [(int) $row[0]['newest'], (int) $row[0]['unread']];
	}

	/** Nachrichten, die älteste zuerst. Ein Teil rückwärts ab $before, sonst alles nach $after. */
	public function messages($talk_id, $before = 0, $after = 0)
	{
		$rows = $this->rows('SELECT t.pm_deleted, t.pm_unread, t.folder_id, m.*, u.username, u.user_colour, u.user_avatar, u.user_avatar_type, u.user_avatar_width, u.user_avatar_height
			FROM ' . $this->tables['privmsgs_to'] . ' t, ' . $this->tables['privmsgs'] . ' m
			LEFT JOIN ' . $this->tables['users'] . ' u ON (u.user_id = m.author_id)
			WHERE t.user_id = ' . $this->me() . ' AND t.mf_talk = ' . (int) $talk_id . ' AND m.msg_id = t.msg_id'
			. ($before ? ' AND t.msg_id < ' . (int) $before : '') . ($after ? ' AND t.msg_id > ' . (int) $after : '') . '
			ORDER BY t.msg_id ' . ($after ? 'ASC' : 'DESC'), self::PER_PAGE + 1);
		$more = count($rows) > self::PER_PAGE;
		$rows = array_slice($rows, 0, self::PER_PAGE);
		// Eine Nachricht an sich selbst steht zweimal da
		$rows = array_values(array_column($after ? $rows : array_reverse($rows), null, 'msg_id'));
		return ['rows' => $rows, 'more' => $more];
	}

	/** Nummer der Unterhaltung, in der eine Nachricht beim Besucher liegt */
	public function of_message($msg_id)
	{
		$this->adopt();
		$row = $this->rows('SELECT mf_talk FROM ' . $this->tables['privmsgs_to'] . ' WHERE user_id = ' . $this->me() . ' AND msg_id = ' . (int) $msg_id, 1);
		return $row ? (int) $row[0]['mf_talk'] : 0;
	}

	/** @return array|null Eine Nachricht, wenn sie beim Besucher liegt */
	public function message($msg_id)
	{
		$row = $this->rows('SELECT t.pm_deleted, t.folder_id, t.mf_talk, m.*, u.username FROM ' . $this->tables['privmsgs_to'] . ' t, ' . $this->tables['privmsgs'] . ' m LEFT JOIN ' . $this->tables['users'] . ' u ON (u.user_id = m.author_id) WHERE t.user_id = ' . $this->me() . ' AND t.msg_id = ' . (int) $msg_id . ' AND m.msg_id = t.msg_id ORDER BY t.folder_id', 1);
		return $row ? $row[0] : null;
	}

	/** Alles in der Unterhaltung gilt als gelesen, bis hierher */
	public function read($talk_id, $until)
	{
		$this->includes();
		$me = $this->me();
		$where = ' WHERE user_id = ' . $me . ' AND mf_talk = ' . (int) $talk_id . ' AND msg_id <= ' . (int) $until;
		$ids = array_map('intval', array_column($this->rows('SELECT msg_id FROM ' . $this->tables['privmsgs_to'] . $where . ' AND (pm_unread = 1 OR pm_new = 1 OR ' . $this->db->sql_in_set('folder_id', [PRIVMSGS_NO_BOX, PRIVMSGS_HOLD_BOX]) . ')'), 'msg_id'));
		if (!$ids)
		{
			return;
		}
		foreach (array_chunk($ids, 500) as $part)
		{
			$in = $this->db->sql_in_set('msg_id', $part);
			$this->db->sql_query('UPDATE ' . $this->tables['privmsgs_to'] . ' SET pm_unread = 0, pm_new = 0 WHERE user_id = ' . $me . ' AND ' . $in);
			$this->db->sql_query('UPDATE ' . $this->tables['privmsgs_to'] . ' SET folder_id = ' . PRIVMSGS_INBOX . ' WHERE user_id = ' . $me . ' AND ' . $this->db->sql_in_set('folder_id', [PRIVMSGS_NO_BOX, PRIVMSGS_HOLD_BOX]) . ' AND ' . $in);
			// Beim Absender wandert sie vom Ausgang zu den Gesendeten und ist damit endgültig
			$this->db->sql_query('UPDATE ' . $this->tables['privmsgs_to'] . ' SET folder_id = ' . PRIVMSGS_SENTBOX . ' WHERE folder_id = ' . PRIVMSGS_OUTBOX . ' AND user_id <> ' . $me . ' AND ' . $in);
			$this->notifications->mark_notifications('notification.type.pm', $part, $me);
		}
		$this->count();
	}

	protected function count()
	{
		$me = $this->me();
		$row = $this->rows('SELECT SUM(pm_unread) AS unread, SUM(pm_new) AS fresh FROM ' . $this->tables['privmsgs_to'] . ' WHERE user_id = ' . $me, 1);
		$values = ['user_unread_privmsg' => (int) $row[0]['unread'], 'user_new_privmsg' => (int) $row[0]['fresh']];
		$this->db->sql_query('UPDATE ' . $this->tables['users'] . ' SET ' . $this->db->sql_build_array('UPDATE', $values) . ' WHERE user_id = ' . $me);
		$this->user->data = array_merge($this->user->data, $values);
	}

	/** Merkt sich, dass der Besucher die Unterhaltung gerade offen hat. Dann braucht er keine Benachrichtigung. */
	public function here(array $talk)
	{
		if ($talk['seen_time'] < time() - 8)
		{
			$this->db->sql_query('UPDATE ' . $this->tables['talk_members'] . ' SET seen_time = ' . time() . ' WHERE talk_id = ' . (int) $talk['talk_id'] . ' AND user_id = ' . $this->me());
		}
	}

	/** Bis zu welcher eigenen Nachricht hat das Gegenüber gelesen? */
	public function seen_until(array $talk, array $others)
	{
		if (!$talk['pair'] || count($others) !== 1)
		{
			return 0;
		}
		$row = $this->rows('SELECT MAX(msg_id) AS n FROM ' . $this->tables['privmsgs_to'] . ' WHERE author_id = ' . $this->me() . ' AND user_id = ' . (int) key($others) . ' AND mf_talk = ' . (int) $talk['talk_id'] . ' AND pm_unread = 0 AND pm_deleted = 0', 1);
		return (int) $row[0]['n'];
	}

	/* ---- Schreiben ---- */

	/** Wer darf gerade keine Nachricht vom Besucher bekommen? Warum, bleibt ungesagt. */
	public function closed(array $users)
	{
		$users = array_values(array_unique(array_filter(array_map('intval', $users))));
		if (!$users)
		{
			return [];
		}
		$this->includes();
		$team = $this->access->moderator();
		$rows = $this->rows('SELECT user_id FROM ' . $this->tables['users'] . ' WHERE ' . $this->db->sql_in_set('user_id', $users) . ' AND user_id <> ' . ANONYMOUS . ' AND user_type <> ' . USER_IGNORE . ' AND NOT (user_type = ' . USER_INACTIVE . ' AND user_inactive_reason = ' . INACTIVE_MANUAL . ')' . ($team ? '' : ' AND user_allow_pm = 1'));
		$open = array_map('intval', array_column($rows, 'user_id'));
		if ($open)
		{
			$can = $this->auth->acl_get_list($open, 'u_readpm');
			$open = array_diff(array_intersect($open, array_map('intval', $can[0]['u_readpm'] ?? [])), array_map('intval', phpbb_get_banned_user_ids($open, false)));
		}
		if ($open && !$team && count($users) === 1)
		{
			// Ignoriert zu werden sieht für den Absender aus wie geschlossene Nachrichten
			$open = $this->rows('SELECT user_id FROM ' . $this->tables['zebra'] . ' WHERE foe = 1 AND user_id = ' . $users[0] . ' AND zebra_id = ' . $this->me(), 1) ? [] : $open;
		}
		return array_values(array_diff($users, $open));
	}

	protected function max_recipients()
	{
		$this->includes();
		$max = phpbb_get_max_setting_from_group($this->db, $this->me(), 'max_recipients') ?: (int) $this->config['pm_max_recipients'];
		return $max > 0 ? min($max, self::MAX_MEMBERS - 1) : self::MAX_MEMBERS - 1;
	}

	protected function parse($text)
	{
		$this->includes();
		$this->user->add_lang('posting');
		$bbcode = $this->config['allow_bbcode'] && $this->config['auth_bbcode_pm'] && $this->auth->acl_get('u_pm_bbcode');
		$smilies = $this->config['allow_smilies'] && $this->config['auth_smilies_pm'] && $this->auth->acl_get('u_pm_smilies');
		$urls = (bool) $this->config['allow_post_links'];
		$parser = new \parse_message(htmlspecialchars(utf8_normalize_nfc(str_replace(["\r\n", "\r"], "\n", trim((string) $text))), ENT_COMPAT, 'UTF-8'));
		if ($parser->message !== '')
		{
			$parser->parse($bbcode, $urls, $smilies, $bbcode && $this->config['auth_img_pm'] && $this->auth->acl_get('u_pm_img'), $bbcode && $this->config['auth_flash_pm'] && $this->auth->acl_get('u_pm_flash'), true, $urls);
		}
		return [$parser->warn_msg ? access::plain(implode(' ', $parser->warn_msg)) : '', [
			'icon_id'			=> 0,
			'enable_bbcode'		=> $bbcode,
			'enable_smilies'	=> $smilies,
			'enable_urls'		=> $urls,
			'enable_sig'		=> false,
			'message'			=> $parser->message,
			'bbcode_bitfield'	=> $parser->bbcode_bitfield,
			'bbcode_uid'		=> $parser->bbcode_uid,
		]];
	}

	/** Der Anfang des Textes. phpBB braucht einen Betreff, und die Benachrichtigung zeigt ihn. */
	protected function subject($xml)
	{
		$text = $xml === '' ? '' : $this->access->excerpt($xml, 70);
		return utf8_encode_ucr(htmlspecialchars($text === '' ? access::plain($this->language->lang('MF_TALK_IMAGE')) : $text, ENT_COMPAT, 'UTF-8'));
	}

	protected function flooding($talk_id)
	{
		$wait = (int) $this->config['flood_interval'];
		if (!$wait || $this->auth->acl_get('u_ignoreflood'))
		{
			return false;
		}
		// Im laufenden Gespräch darf es schnell gehen. Der Abstand bremst nur, wer ungefragt viele anschreibt.
		if ($talk_id && $this->rows('SELECT msg_id FROM ' . $this->tables['privmsgs_to'] . ' WHERE user_id = ' . $this->me() . ' AND mf_talk = ' . (int) $talk_id . ' AND author_id <> ' . $this->me(), 1))
		{
			return false;
		}
		return (bool) $this->rows('SELECT msg_id FROM ' . $this->tables['privmsgs'] . ' WHERE author_id = ' . $this->me() . ' AND message_time > ' . (time() - $wait), 1);
	}

	/** Eigene, noch lose Anhänge */
	protected function loose(array $ids)
	{
		$ids = array_slice(array_filter(array_map('intval', $ids)), 0, 20);
		return $ids && $this->may_attach() ? $this->rows('SELECT attach_id, is_orphan, attach_comment, real_filename FROM ' . $this->tables['attachments'] . ' WHERE ' . $this->db->sql_in_set('attach_id', $ids) . ' AND in_message = 1 AND is_orphan = 1 AND poster_id = ' . $this->me() . ' ORDER BY attach_id') : [];
	}

	/**
	 * Neue Unterhaltung mit der ersten Nachricht.
	 *
	 * @return array ['error' => …, 'detail' => …] oder ['talk' => Nummer, 'msg' => Nummer]
	 */
	public function start(array $users, $title, $text, array $files = [])
	{
		$users = array_values(array_diff(array_unique(array_filter(array_map('intval', $users))), [$this->me()]));
		if (!$users)
		{
			return ['error' => 'MF_TALK_NOBODY'];
		}
		if (count($users) > 1 && (!$this->may_group() || count($users) > $this->max_recipients()))
		{
			return $this->may_group() ? ['error' => 'MF_TALK_TOO_MANY', 'detail' => $this->max_recipients()] : ['error' => 'MF_TALK_ONLY_ONE'];
		}
		$closed = $this->closed($users);
		if ($closed)
		{
			return ['error' => 'MF_TALK_CLOSED', 'detail' => implode(', ', array_column($this->rows('SELECT username FROM ' . $this->tables['users'] . ' WHERE ' . $this->db->sql_in_set('user_id', $closed)), 'username'))];
		}
		if (count($users) === 1)
		{
			$make = function () use ($users) { return $this->id_for(self::pair_key($this->me(), $users[0]), [$this->me(), $users[0]], '', $this->me()); };
		}
		else
		{
			$make = function () use ($users, $title) { return $this->id_for('n' . bin2hex(random_bytes(12)), array_merge([$this->me()], $users), utf8_encode_ucr(truncate_string(trim($title), 100)), $this->me()); };
		}
		return $this->submit($make, $this->pair($users[0]) && count($users) === 1 ? $this->pair($users[0]) : 0, $users, $text, $files);
	}

	/** Antwort in einer bestehenden Unterhaltung */
	public function reply(array $talk, $text, array $files = [])
	{
		$users = $this->receivers($talk);
		if (!$users)
		{
			return ['error' => 'MF_TALK_END'];
		}
		if (count($users) > 1 && !$this->may_group())
		{
			return ['error' => 'MF_TALK_ONLY_ONE'];
		}
		return $this->submit(function () use ($talk) { return (int) $talk['talk_id']; }, (int) $talk['talk_id'], $users, $text, $files);
	}

	/** Alle, die eine Antwort bekämen */
	public function receivers(array $talk)
	{
		if ($talk['left_time'] || in_array($talk['talk_key'][0], ['m', 'd'], true))
		{
			return [];
		}
		$others = array_keys(array_filter($this->members([(int) $talk['talk_id']])[(int) $talk['talk_id']], function ($row) { return !$row['left_time'] && $row['user_id']; }));
		return array_values(array_diff($others, $this->closed($others)));
	}

	protected function submit(callable $make, $old, array $users, $text, array $files)
	{
		if (!$this->may_send())
		{
			return ['error' => 'MF_TALK_NOT_ALLOWED'];
		}
		if ($this->flooding($old))
		{
			return ['error' => 'MF_TALK_FLOOD'];
		}
		$attachments = $this->loose($files);
		if (trim($text) === '' && !$attachments)
		{
			return ['error' => 'MF_TALK_EMPTY'];
		}
		list($problem, $data) = $this->parse($text);
		if ($problem !== '')
		{
			return ['error' => 'MF_TALK_TEXT', 'detail' => $problem];
		}
		$talk_id = $make();
		$last = $this->rows('SELECT m.msg_id, m.root_level FROM ' . $this->tables['privmsgs_to'] . ' t, ' . $this->tables['privmsgs'] . ' m WHERE t.user_id = ' . $this->me() . ' AND t.mf_talk = ' . $talk_id . ' AND m.msg_id = t.msg_id ORDER BY t.msg_id DESC', 1);
		$data += [
			'from_user_id'		=> $this->me(),
			'from_user_ip'		=> $this->user->ip,
			'from_username'		=> $this->user->data['username'],
			'address_list'		=> ['u' => array_fill_keys($users, 'to')],
			'attachment_data'	=> $attachments,
			'filename_data'		=> ['filecomment' => ''],
			'reply_from_root_level'	=> $last ? (int) $last[0]['root_level'] : 0,
			'reply_from_msg_id'	=> $last ? (int) $last[0]['msg_id'] : 0,
		];
		$this->sending = $talk_id;
		try
		{
			$msg_id = (int) submit_pm($last ? 'reply' : 'post', $this->subject($data['message']), $data);
		}
		finally
		{
			$this->sending = 0;
		}
		$this->db->sql_query('UPDATE ' . $this->tables['privmsgs_to'] . ' SET mf_talk = ' . $talk_id . ' WHERE msg_id = ' . $msg_id);
		$this->db->sql_query('DELETE FROM ' . $this->tables['drafts'] . ' WHERE user_id = ' . $this->me() . " AND draft_key = 'm" . $talk_id . "'");
		return ['talk' => $talk_id, 'msg' => $msg_id];
	}

	/** Rundschreiben an eine Gruppe: jeder bekommt es einzeln und antwortet für sich */
	public function to_group($group_id, $text, array $files = [])
	{
		if (!$this->may_send() || !$this->group($group_id))
		{
			return ['error' => 'MF_TALK_NOT_ALLOWED'];
		}
		if ($this->flooding(0))
		{
			return ['error' => 'MF_TALK_FLOOD'];
		}
		$attachments = $this->loose($files);
		list($problem, $data) = $this->parse($text);
		if ($problem !== '' || trim($text) === '' && !$attachments)
		{
			return $problem !== '' ? ['error' => 'MF_TALK_TEXT', 'detail' => $problem] : ['error' => 'MF_TALK_EMPTY'];
		}
		if (!$this->rows('SELECT g.user_id FROM ' . $this->tables['user_group'] . ' g, ' . $this->tables['users'] . ' u WHERE g.group_id = ' . (int) $group_id . ' AND g.user_pending = 0 AND u.user_id = g.user_id AND u.user_id <> ' . $this->me() . ' AND ' . $this->db->sql_in_set('u.user_type', [USER_NORMAL, USER_FOUNDER]) . ($this->access->moderator() ? '' : ' AND u.user_allow_pm = 1'), 1))
		{
			return ['error' => 'MF_TALK_NOBODY'];
		}
		$data += ['from_user_id' => $this->me(), 'from_user_ip' => $this->user->ip, 'from_username' => $this->user->data['username'], 'address_list' => ['g' => [(int) $group_id => 'to']], 'attachment_data' => $attachments, 'filename_data' => ['filecomment' => '']];
		$msg_id = (int) submit_pm('post', $this->subject($data['message']), $data);
		return ['talk' => $this->of_message($msg_id), 'msg' => $msg_id];
	}

	/** @return array|null Gruppe, an die der Besucher schreiben darf */
	public function group($group_id)
	{
		if (!$group_id || !$this->config['allow_mass_pm'] || !$this->auth->acl_get('u_masspm_group'))
		{
			return null;
		}
		$see = $this->auth->acl_gets('a_group', 'a_groupadd', 'a_groupdel') ? '' : ' AND (g.group_type <> ' . GROUP_HIDDEN . ' OR g.group_id IN (SELECT group_id FROM ' . $this->tables['user_group'] . ' WHERE user_pending = 0 AND user_id = ' . $this->me() . '))';
		$row = $this->rows('SELECT g.group_id, g.group_name FROM ' . $this->tables['groups'] . ' g WHERE g.group_receive_pm = 1 AND g.group_id = ' . (int) $group_id . $see, 1);
		return $row ? $row[0] : null;
	}

	/** Solange niemand gelesen hat, lässt sich eine eigene Nachricht noch ändern oder ganz zurückziehen */
	public function open_to_change(array $row)
	{
		return (int) $row['author_id'] === $this->me() && $row['folder_id'] == PRIVMSGS_OUTBOX && !$row['pm_deleted'];
	}

	public function may_edit(array $row)
	{
		return $this->open_to_change($row) && $this->auth->acl_get('u_pm_edit') && (!$this->config['pm_edit_time'] || $row['message_time'] > time() - 60 * $this->config['pm_edit_time']);
	}

	public function edit(array $row, $text)
	{
		if (!$this->may_edit($row) || !$this->may_send())
		{
			return ['error' => 'MF_TALK_READ_ALREADY'];
		}
		$attachments = $this->rows('SELECT attach_id, is_orphan, attach_comment, real_filename FROM ' . $this->tables['attachments'] . ' WHERE in_message = 1 AND is_orphan = 0 AND post_msg_id = ' . (int) $row['msg_id']);
		if (trim($text) === '' && !$attachments)
		{
			return ['error' => 'MF_TALK_EMPTY'];
		}
		list($problem, $data) = $this->parse($text);
		if ($problem !== '')
		{
			return ['error' => 'MF_TALK_TEXT', 'detail' => $problem];
		}
		$data += ['msg_id' => (int) $row['msg_id'], 'from_user_id' => $this->me(), 'from_user_ip' => $this->user->ip, 'from_username' => $this->user->data['username'], 'address_list' => [], 'attachment_data' => $attachments, 'filename_data' => ['filecomment' => ''], 'recipients' => []];
		submit_pm('edit', $this->subject($data['message']), $data);
		return ['talk' => (int) $row['mf_talk'], 'msg' => (int) $row['msg_id']];
	}

	/** Ungelesene eigene Nachricht: bei allen zurückziehen. Sonst nur aus der eigenen Ansicht nehmen. */
	public function delete(array $row)
	{
		$this->includes();
		delete_pm($this->me(), [(int) $row['msg_id']], (int) $row['folder_id']);
		$this->count();
	}

	/** Die ganze Unterhaltung aus der eigenen Ansicht nehmen, für die anderen bleibt sie */
	public function wipe($talk_id)
	{
		$this->includes();
		$me = $this->me();
		$where = ' WHERE user_id = ' . $me . ' AND mf_talk = ' . (int) $talk_id;
		// Aus dem Ausgang gelöscht verschwände die Nachricht auch beim Empfänger
		$this->db->sql_query('UPDATE ' . $this->tables['privmsgs_to'] . ' SET folder_id = ' . PRIVMSGS_SENTBOX . $where . ' AND folder_id = ' . PRIVMSGS_OUTBOX);
		// Ungelesenes beim Empfänger: nur die eigene Zeile entfernen, damit dessen Hinweis stehen bleibt
		$waiting = array_map('intval', array_column($this->rows('SELECT DISTINCT o.msg_id FROM ' . $this->tables['privmsgs_to'] . ' o, ' . $this->tables['privmsgs_to'] . ' t WHERE t.user_id = ' . $me . ' AND t.mf_talk = ' . (int) $talk_id . ' AND o.msg_id = t.msg_id AND o.user_id <> ' . $me . ' AND o.pm_unread = 1 AND t.author_id = ' . $me), 'msg_id'));
		foreach (array_chunk($waiting, 500) as $part)
		{
			$this->db->sql_query('DELETE FROM ' . $this->tables['privmsgs_to'] . $where . ' AND ' . $this->db->sql_in_set('msg_id', $part));
		}
		$folders = [];
		foreach ($this->rows('SELECT msg_id, folder_id FROM ' . $this->tables['privmsgs_to'] . $where) as $row)
		{
			$folders[(int) $row['folder_id']][] = (int) $row['msg_id'];
		}
		foreach ($folders as $folder => $ids)
		{
			foreach (array_chunk($ids, 500) as $part)
			{
				delete_pm($me, $part, $folder);
			}
		}
		$this->count();
	}

	/* ---- Teilnehmer ---- */

	/** Gruppen, die hier entstanden sind, lassen sich ändern. Alte Nachrichten an mehrere haben eine feste Runde. */
	public function may_change(array $talk)
	{
		return $talk['talk_key'][0] === 'n' && !$talk['left_time'] && $this->may_send() && $this->may_group();
	}

	public function rename(array $talk, $title)
	{
		$this->db->sql_query('UPDATE ' . $this->tables['talks'] . ' SET ' . $this->db->sql_build_array('UPDATE', ['talk_title' => utf8_encode_ucr(truncate_string(trim($title), 100))]) . ' WHERE talk_id = ' . (int) $talk['talk_id']);
	}

	/** Wer dazukommt, sieht nur, was ab jetzt geschrieben wird. Alle erfahren davon durch eine Nachricht. */
	public function add(array $talk, $user_id)
	{
		$talk_id = (int) $talk['talk_id'];
		$all = $this->members([$talk_id], true)[$talk_id];
		$here = array_filter($all, function ($row) { return !$row['left_time']; });
		if (isset($here[$user_id]))
		{
			return ['error' => 'MF_TALK_THERE'];
		}
		if (count($here) > $this->max_recipients())
		{
			return ['error' => 'MF_TALK_TOO_MANY', 'detail' => $this->max_recipients()];
		}
		$row = $this->rows('SELECT username FROM ' . $this->tables['users'] . ' WHERE user_id = ' . (int) $user_id, 1);
		if (!$row || $this->closed([$user_id]))
		{
			return ['error' => 'MF_TALK_CLOSED', 'detail' => $row ? $row[0]['username'] : '?'];
		}
		if (isset($all[$user_id]))
		{
			$this->db->sql_query('UPDATE ' . $this->tables['talk_members'] . ' SET left_time = 0 WHERE talk_id = ' . $talk_id . ' AND user_id = ' . (int) $user_id);
		}
		else
		{
			$this->db->sql_query('INSERT INTO ' . $this->tables['talk_members'] . ' ' . $this->db->sql_build_array('INSERT', ['talk_id' => $talk_id, 'user_id' => (int) $user_id]));
		}
		return $this->reply($talk, access::plain($this->language->lang('MF_TALK_SAY_ADDED', $row[0]['username'])));
	}

	public function remove(array $talk, $user_id)
	{
		$talk_id = (int) $talk['talk_id'];
		$others = $this->members([$talk_id])[$talk_id];
		if (!isset($others[$user_id]) || $others[$user_id]['left_time'])
		{
			return ['error' => 'MF_TALK_FAILED'];
		}
		$done = $this->reply($talk, access::plain($this->language->lang('MF_TALK_SAY_REMOVED', $others[$user_id]['username'])));
		$this->db->sql_query('UPDATE ' . $this->tables['talk_members'] . ' SET left_time = ' . time() . ' WHERE talk_id = ' . $talk_id . ' AND user_id = ' . (int) $user_id);
		return isset($done['error']) ? ['talk' => $talk_id] : $done;
	}

	public function leave(array $talk)
	{
		$this->reply($talk, access::plain($this->language->lang('MF_TALK_SAY_LEFT')));
		$this->db->sql_query('UPDATE ' . $this->tables['talk_members'] . ' SET left_time = ' . time() . ' WHERE talk_id = ' . (int) $talk['talk_id'] . ' AND user_id = ' . $this->me());
	}

	public function mute($talk_id, $on)
	{
		$this->db->sql_query('UPDATE ' . $this->tables['talk_members'] . ' SET talk_muted = ' . ($on ? 1 : 0) . ' WHERE talk_id = ' . (int) $talk_id . ' AND user_id = ' . $this->me());
	}

	/* ---- Benachrichtigen ---- */

	/** @param array $users user_id => Wege. Wer gerade mitliest oder stummgeschaltet hat, bekommt nichts. */
	public function filter_notified(array $users, $msg_id)
	{
		if (!$this->sending || !$users)
		{
			return $users;
		}
		$in = $this->db->sql_in_set('user_id', array_map('intval', array_keys($users)));
		foreach ($this->rows('SELECT user_id, talk_muted, seen_time FROM ' . $this->tables['talk_members'] . ' WHERE talk_id = ' . $this->sending . ' AND ' . $in) as $row)
		{
			if ($row['talk_muted'] || $row['seen_time'] > time() - 25)
			{
				unset($users[(int) $row['user_id']]);
			}
		}
		// Je Unterhaltung steht höchstens ein Hinweis in der Glocke, und nur die erste ungelesene Nachricht kommt als Mail
		$older = [];
		foreach ($this->rows('SELECT user_id, msg_id FROM ' . $this->tables['privmsgs_to'] . ' WHERE mf_talk = ' . $this->sending . ' AND pm_unread = 1 AND msg_id < ' . (int) $msg_id . ' AND ' . $in) as $row)
		{
			$older[(int) $row['user_id']][] = (int) $row['msg_id'];
		}
		foreach ($older as $user_id => $ids)
		{
			if (isset($users[$user_id]))
			{
				$this->notifications->delete_notifications('notification.type.pm', $ids, false, $user_id);
				$users[$user_id] = array_values(array_diff($users[$user_id], ['notification.method.email', 'notification.method.jabber']));
			}
		}
		return $users;
	}

	/* ---- Zitieren und Aufräumen ---- */

	public function quote($xml, $author, $time, $user_id, array $more = [])
	{
		return $this->utils->generate_quote($this->utils->unparse($this->utils->remove_bbcode($xml, 'quote')), ['author' => access::plain($author), 'time' => (int) $time, 'user_id' => (int) $user_id] + $more) . "\n\n";
	}

	public function source(array $row)
	{
		return $row['message_text'] === '' ? '' : $this->utils->unparse($row['message_text']);
	}

	public function tidy()
	{
		$this->db->sql_query('DELETE FROM ' . $this->tables['talks'] . ' WHERE talk_time < ' . (time() - 86400) . ' AND talk_id NOT IN (SELECT mf_talk FROM ' . $this->tables['privmsgs_to'] . ')');
		$this->db->sql_query('DELETE FROM ' . $this->tables['talk_members'] . ' WHERE talk_id NOT IN (SELECT talk_id FROM ' . $this->tables['talks'] . ')');
	}

	public function forget_users(array $users)
	{
		$this->db->sql_query('DELETE FROM ' . $this->tables['talk_members'] . ' WHERE ' . $this->db->sql_in_set('user_id', array_map('intval', $users)));
	}
}
