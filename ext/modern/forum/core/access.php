<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\core;

/** Einzige Stelle, die entscheidet, was der aktuelle Besucher lesen darf */
class access
{
	protected $auth;
	protected $config;
	protected $db;
	protected $user;
	protected $visibility;
	protected $utils;
	protected $tables;
	protected $locked;

	public function __construct(\phpbb\auth\auth $auth, \phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, \phpbb\user $user, \phpbb\content_visibility $visibility, \phpbb\textformatter\utils_interface $utils, array $tables)
	{
		$this->auth = $auth;
		$this->config = $config;
		$this->db = $db;
		$this->user = $user;
		$this->visibility = $visibility;
		$this->utils = $utils;
		$this->tables = $tables;
	}

	public function on($feature)
	{
		return !empty($this->config['mf_' . $feature]);
	}

	public function member()
	{
		return $this->user->data['user_id'] != ANONYMOUS && empty($this->user->data['is_bot']);
	}

	public function token()
	{
		return generate_link_hash('modern_forum');
	}

	public function check_token($token)
	{
		return check_link_hash($token, 'modern_forum');
	}

	/** Nach einem Wechsel des handelnden Mitglieds gelten andere Freigaben */
	public function forget()
	{
		$this->locked = null;
	}

	/** Darf irgendwo moderieren */
	public function moderator()
	{
		return $this->member() && ($this->auth->acl_getf_global('m_') || $this->auth->acl_get('a_'));
	}

	/** Foren mit Kennwort, das in dieser Sitzung noch nicht eingegeben wurde */
	public function locked_forums()
	{
		if ($this->locked === null)
		{
			$this->locked = [];
			$sql = 'SELECT f.forum_id
				FROM ' . $this->tables['forums'] . ' f
				LEFT JOIN ' . $this->tables['forums_access'] . " a ON (a.forum_id = f.forum_id AND a.session_id = '" . $this->db->sql_escape($this->user->session_id) . "')
				WHERE f.forum_password <> '' AND a.user_id IS NULL";
			$result = $this->db->sql_query($sql);
			while ($row = $this->db->sql_fetchrow($result))
			{
				$this->locked[] = (int) $row['forum_id'];
			}
			$this->db->sql_freeresult($result);
		}
		return $this->locked;
	}

	/** @return int[] */
	public function forums($permission = 'f_read', $auth = null)
	{
		$auth = $auth ?: $this->auth;
		$read = array_keys($auth->acl_getf('f_read', true));
		if ($permission !== 'f_read')
		{
			$read = array_intersect($read, array_keys($auth->acl_getf($permission, true)));
		}
		return array_values(array_map('intval', array_diff($read, $this->locked_forums())));
	}

	public function can_read($forum_id)
	{
		return $this->auth->acl_get('f_read', $forum_id) && !in_array((int) $forum_id, $this->locked_forums(), true);
	}

	public function topic($topic_id)
	{
		$sql = 'SELECT t.*, f.forum_name, f.mf_qa
			FROM ' . $this->tables['topics'] . ' t, ' . $this->tables['forums'] . ' f
			WHERE t.topic_id = ' . (int) $topic_id . ' AND f.forum_id = t.forum_id';
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		return $row && !$row['topic_moved_id'] && $this->can_read($row['forum_id']) && $this->visibility->is_visible('topic', $row['forum_id'], $row) ? $row : null;
	}

	public function post($post_id)
	{
		$sql = 'SELECT post_id, topic_id, forum_id, poster_id, post_visibility, post_username, post_subject, post_time, post_text, bbcode_uid, bbcode_bitfield, enable_bbcode, enable_smilies, enable_magic_url
			FROM ' . $this->tables['posts'] . '
			WHERE post_id = ' . (int) $post_id;
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		return $row && $this->can_read($row['forum_id']) && $this->visibility->is_visible('post', $row['forum_id'], $row) ? $row : null;
	}

	/** Beitragstext ohne Zitate und Formatierung, an einer Wortgrenze gekürzt. Nicht HTML-maskiert. */
	public function excerpt($xml, $length)
	{
		$xml = preg_replace('#<(CODE|ATTACHMENT|IMG)\b[^>]*>.*?</\1>#s', ' ', $this->utils->remove_bbcode($xml, 'quote'));
		$text = censor_text($this->utils->clean_formatting($xml));
		$text = trim(preg_replace('/\s+/u', ' ', $text));
		if (utf8_strlen($text) <= $length)
		{
			return $text;
		}
		$cut = utf8_substr($text, 0, $length);
		$space = utf8_strrpos($cut, ' ');
		return rtrim($space > $length / 2 ? utf8_substr($cut, 0, $space) : $cut, ' ,;:.-') . ' …';
	}

	public static function plain($html)
	{
		return html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
	}

	/** JSON, das gefahrlos in einem <script>-Element stehen kann */
	public static function json($data)
	{
		return json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	}
}
