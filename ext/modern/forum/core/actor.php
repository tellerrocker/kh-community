<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\core;

/**
 * Handelt im Namen eines Mitglieds, mit genau dessen Rechten: für geplante Themen, Antworten per E-Mail,
 * die Schnittstelle und Zusammenfassungen.
 */
class actor
{
	protected $access;
	protected $auth;
	protected $config;
	protected $db;
	protected $trust;
	protected $user;
	protected $tables;
	protected $root_path;
	protected $php_ext;

	/** Schlagwörter des Beitrags, der gerade entsteht. Ohne Formular kommen sie nicht aus der Anfrage. */
	public $tags;
	public $active = false;

	public function __construct(access $access, \phpbb\auth\auth $auth, \phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, trust $trust, \phpbb\user $user, array $tables, $root_path, $php_ext)
	{
		$this->access = $access;
		$this->auth = $auth;
		$this->config = $config;
		$this->db = $db;
		$this->trust = $trust;
		$this->user = $user;
		$this->tables = $tables;
		$this->root_path = $root_path;
		$this->php_ext = $php_ext;
	}

	public function load($user_id)
	{
		$result = $this->db->sql_query('SELECT * FROM ' . $this->tables['users'] . ' WHERE user_id = ' . (int) $user_id . ' AND ' . $this->db->sql_in_set('user_type', [USER_NORMAL, USER_FOUNDER]));
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);
		if (!$row)
		{
			return null;
		}
		if (!function_exists('phpbb_get_banned_user_ids'))
		{
			include $this->root_path . 'includes/functions_user.' . $this->php_ext;
		}
		return phpbb_get_banned_user_ids([(int) $user_id]) ? null : $row;
	}

	/** @return mixed Ergebnis von $work oder null, wenn es das Mitglied nicht gibt oder es gesperrt ist */
	public function run($user_id, callable $work)
	{
		$row = $this->load($user_id);
		if (!$row)
		{
			return null;
		}
		$before = [$this->user->data, $this->user->session_id, $this->active, $this->user->timezone];
		try
		{
			$this->active = true;
			$this->user->data = array_merge($this->user->data, $row, ['is_registered' => true, 'is_bot' => false]);
			$this->user->session_id = '';
			$this->user->timezone = null;
			$this->access->forget();
			$this->auth->acl($this->user->data);
			return $work($row);
		}
		finally
		{
			list($this->user->data, $this->user->session_id, $this->active, $this->user->timezone) = $before;
			$this->tags = null;
			$this->access->forget();
			$this->auth->acl($this->user->data);
		}
	}

	protected function includes()
	{
		foreach (['submit_post' => 'functions_posting', 'generate_text_for_storage' => 'functions_content', 'group_memberships' => 'functions_user'] as $function => $file)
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

	protected function forum($forum_id)
	{
		$result = $this->db->sql_query('SELECT * FROM ' . $this->tables['forums'] . ' WHERE forum_id = ' . (int) $forum_id);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);
		return $row && $row['forum_type'] == FORUM_POST && $this->access->can_read($forum_id) ? $row : null;
	}

	/**
	 * Schreibt als das aktuelle Mitglied. Nur innerhalb von run() oder für den Besucher selbst aufrufen.
	 *
	 * @return array ['error' => Sprachschlüssel] oder ['post_id', 'topic_id', 'approved']
	 */
	public function write($forum_id, $topic_id, $subject, $text, $tags = '')
	{
		$this->includes();
		$this->user->add_lang('posting');
		$topic = $topic_id ? $this->access->topic($topic_id) : null;
		if ($topic_id && !$topic)
		{
			return ['error' => 'MF_ERR_NOT_FOUND'];
		}
		$forum_id = $topic ? (int) $topic['forum_id'] : (int) $forum_id;
		$forum = $this->forum($forum_id);
		if (!$forum)
		{
			return ['error' => 'MF_ERR_NOT_FOUND'];
		}
		$edit = $this->auth->acl_get('m_edit', $forum_id);
		if (!$this->auth->acl_get($topic ? 'f_reply' : 'f_post', $forum_id) || (($forum['forum_status'] == ITEM_LOCKED || ($topic && $topic['topic_status'] == ITEM_LOCKED)) && !$edit))
		{
			return ['error' => 'MF_ERR_NOT_ALLOWED'];
		}
		if ($this->config['flood_interval'] && !$this->auth->acl_get('f_ignoreflood', $forum_id) && $this->user->data['user_lastpost_time'] > time() - $this->config['flood_interval'])
		{
			return ['error' => 'MF_ERR_FLOOD'];
		}

		if ($this->trust->too_many_today($this->user->data, $forum_id))
		{
			return ['error' => 'MF_ERR_LIMIT'];
		}

		$safe = function ($value) {
			return htmlspecialchars(utf8_normalize_nfc(str_replace(["\r\n", "\r"], "\n", (string) $value)), ENT_COMPAT, 'UTF-8');
		};
		$subject = utf8_encode_ucr(truncate_string(trim(preg_replace('/\s+/u', ' ', $safe($subject))), 120));
		if ($topic)
		{
			$subject = 'Re: ' . $topic['topic_title'];
		}
		else if (utf8_clean_string($subject) === '')
		{
			return ['error' => 'MF_ERR_NO_SUBJECT'];
		}

		$bbcode = $this->config['allow_bbcode'] && $this->auth->acl_get('f_bbcode', $forum_id);
		$smilies = $this->config['allow_smilies'] && $this->auth->acl_get('f_smilies', $forum_id);
		$urls = (bool) $this->config['allow_post_links'];
		$parser = new \parse_message($safe(trim($text)));
		$parser->parse($bbcode, $urls, $smilies, $bbcode && $this->auth->acl_get('f_img', $forum_id), $bbcode && $this->auth->acl_get('f_flash', $forum_id), true, $urls);
		if ($parser->warn_msg)
		{
			return ['error' => 'MF_ERR_TEXT', 'detail' => access::plain(implode(' ', $parser->warn_msg))];
		}

		$poll = [];
		$data = [
			'forum_id'			=> $forum_id,
			'topic_id'			=> $topic ? (int) $topic['topic_id'] : 0,
			'icon_id'			=> 0,
			'enable_bbcode'		=> $bbcode,
			'enable_smilies'	=> $smilies,
			'enable_urls'		=> $urls,
			'enable_sig'		=> $this->config['allow_sig'] && $this->auth->acl_get('f_sigs', $forum_id) && $this->user->optionget('attachsig'),
			'enable_indexing'	=> $forum['enable_indexing'],
			'message'			=> $parser->message,
			'message_md5'		=> md5($parser->message),
			'bbcode_bitfield'	=> $parser->bbcode_bitfield,
			'bbcode_uid'		=> $parser->bbcode_uid,
			'post_edit_locked'	=> 0,
			'topic_title'		=> $topic ? $topic['topic_title'] : $subject,
			'topic_status'		=> $topic ? $topic['topic_status'] : ITEM_UNLOCKED,
			'notify_set'		=> false,
			'notify'			=> !$topic && $this->user->data['user_notify'],
			'post_time'			=> 0,
			'forum_name'		=> $forum['forum_name'],
			'topic_first_post_id'	=> $topic ? (int) $topic['topic_first_post_id'] : 0,
		];
		return $this->submit($topic ? 'reply' : 'post', $subject, POST_NORMAL, $poll, $data, $tags);
	}

	/** Ein vollständig vorbereitetes Thema abschicken, etwa ein geplantes */
	public function submit($mode, $subject, $type, array $poll, array $data, $tags = '')
	{
		$this->includes();
		$this->tags = $tags;
		$was = $this->active;
		$this->active = true;
		submit_post($mode, $subject, '', $type, $poll, $data);
		$this->active = $was;

		// Für den Sperrabstand beim nächsten Aufruf im selben Lauf
		$this->user->data['user_lastpost_time'] = time();
		$result = $this->db->sql_query('SELECT post_visibility FROM ' . $this->tables['posts'] . ' WHERE post_id = ' . (int) $data['post_id']);
		$visible = (int) $this->db->sql_fetchfield('post_visibility');
		$this->db->sql_freeresult($result);
		return ['post_id' => (int) $data['post_id'], 'topic_id' => (int) $data['topic_id'], 'approved' => $visible === ITEM_APPROVED];
	}

	public function may_publish($forum_id)
	{
		$forum = $this->forum($forum_id);
		return $forum && $this->auth->acl_get('f_post', $forum_id) && ($forum['forum_status'] != ITEM_LOCKED || $this->auth->acl_get('m_edit', $forum_id));
	}
}
