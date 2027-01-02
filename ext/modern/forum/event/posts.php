<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\event;

use modern\forum\core\access;
use modern\forum\core\mentions as mention_core;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/** Reaktionen, Erwähnungen, Lösungen, Live-Ansicht und Entwürfe im Thema */
class posts implements EventSubscriberInterface
{
	protected $access;
	protected $auth;
	protected $config;
	protected $db;
	protected $language;
	protected $mentions;
	protected $notifications;
	protected $reactions;
	protected $template;
	protected $user;
	protected $tables;
	protected $root_path;
	protected $php_ext;

	protected $loaded = [];
	protected $answer;
	protected $can_solve = false;
	protected $qa_forum = false;

	public function __construct(access $access, \phpbb\auth\auth $auth, \phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, \phpbb\language\language $language, mention_core $mentions, \phpbb\notification\manager $notifications, \modern\forum\core\reactions $reactions, \phpbb\template\template $template, \phpbb\user $user, array $tables, $root_path, $php_ext)
	{
		$this->access = $access;
		$this->auth = $auth;
		$this->config = $config;
		$this->db = $db;
		$this->language = $language;
		$this->mentions = $mentions;
		$this->notifications = $notifications;
		$this->reactions = $reactions;
		$this->template = $template;
		$this->user = $user;
		$this->tables = $tables;
		$this->root_path = $root_path;
		$this->php_ext = $php_ext;
	}

	public static function getSubscribedEvents()
	{
		return [
			'core.text_formatter_s9e_configure_after'			=> 'configure_text',
			'core.text_formatter_s9e_parser_setup'				=> 'setup_parser',
			'core.text_formatter_s9e_renderer_setup'			=> 'setup_renderer',
			'core.notification_manager_add_notifications_before'	=> 'notify_mentions',
			'core.submit_post_end'								=> 'post_saved',
			'core.viewtopic_modify_post_data'					=> 'topic_loaded',
			'core.viewtopic_modify_post_row'					=> 'post_row',
			'core.viewtopic_modify_quick_reply_template_vars'	=> 'quick_reply',
			'core.viewforum_get_topic_data'						=> 'forum_loaded',
			'core.viewforum_modify_topicrow'					=> 'topic_row',
			'core.search_modify_tpl_ary'						=> 'search_row',
			'core.posting_modify_template_vars'					=> 'posting',
			'core.delete_posts_in_transaction'					=> 'posts_deleted',
			'core.delete_user_after'							=> 'users_deleted',
		];
	}

	/* ---- Erwähnungen ---- */

	public function configure_text($event)
	{
		if ($this->access->on('mentions'))
		{
			mention_core::configure($event['configurator']);
		}
		if ($this->access->on('images') && isset($event['configurator']->tags['IMG']))
		{
			$tag = $event['configurator']->tags['IMG'];
			$template = (string) $tag->template;
			if (strpos($template, 'loading=') === false)
			{
				$tag->template = str_replace('<img ', '<img loading="lazy" decoding="async" ', $template);
			}
		}
	}

	public function setup_parser($event)
	{
		if ($this->access->on('mentions'))
		{
			$event['parser']->get_parser()->registeredVars['mf_mentions'] = $this->mentions;
		}
	}

	public function setup_renderer($event)
	{
		if ($this->access->on('mentions'))
		{
			$event['renderer']->get_renderer()->setParameter('MF_PROFILE', generate_board_url() . '/memberlist.' . $this->php_ext . '?mode=viewprofile&u=');
		}
	}

	/** An phpBBs Zitat-Benachrichtigung anhängen: So gibt es je Beitrag nur eine Nachricht, auch bei Freischaltung */
	public function notify_mentions($event)
	{
		$types = $event['notification_type_name'];
		if ($this->access->on('mentions') && is_array($types) && in_array('notification.type.quote', $types, true))
		{
			array_unshift($types, 'modern.forum.notification.type.mention');
			$event['notification_type_name'] = $types;
		}
	}

	public function post_saved($event)
	{
		$data = $event['data'];
		if ($this->access->on('mentions') && strpos($event['mode'], 'edit') === 0 && $event['post_visibility'] == ITEM_APPROVED && $event['update_message'])
		{
			$this->notifications->update_notifications('modern.forum.notification.type.mention', array_merge($data, [
				'topic_title'	=> $data['topic_title'] ?? $event['subject'],
				'post_username'	=> $event['username'],
				'post_text'		=> $data['message'],
				'post_time'		=> time(),
				'post_subject'	=> $event['subject'],
			]));
		}

		if ($this->access->member())
		{
			$key = $event['mode'] === 'post' ? 'n' . (int) $data['forum_id'] : (strpos($event['mode'], 'edit') === 0 ? 'e' . (int) $data['post_id'] : 'r' . (int) $data['topic_id']);
			$this->db->sql_query('DELETE FROM ' . $this->tables['drafts'] . ' WHERE user_id = ' . (int) $this->user->data['user_id'] . " AND draft_key = '" . $key . "'");
		}
	}

	/* ---- Thema ---- */

	public function topic_loaded($event)
	{
		$topic = $event['topic_data'];
		$posts = array_map('intval', $event['post_list']);

		if ($this->access->member() && $posts)
		{
			$types = [];
			foreach (['mention' => 'mentions', 'reaction' => 'reactions', 'solved' => 'solved', 'reminder' => 'saved'] as $type => $feature)
			{
				if ($this->access->on($feature))
				{
					$types[] = 'modern.forum.notification.type.' . $type;
				}
			}
			if ($types)
			{
				$this->notifications->mark_notifications($types, $posts, (int) $this->user->data['user_id']);
			}
		}

		if ($this->access->on('reactions'))
		{
			$this->loaded = $this->reactions->load($posts);
		}

		if ($this->access->on('solved'))
		{
			$this->can_solve = self::may_solve($this->auth, $this->user, $topic);
			$this->load_answer($topic, $posts);
		}

		if ($this->access->on('live') && $event['sort_key'] === 't' && $event['sort_dir'] === 'a' && !$event['sort_days'] && $posts)
		{
			$this->template->assign_var('MF_LIVE', access::json([
				'topic'	=> (int) $topic['topic_id'],
				'last'	=> (int) $topic['topic_last_post_id'],
				'end'	=> in_array((int) $topic['topic_last_post_id'], $posts, true),
				'every'	=> $this->access->member() ? 20 : 60,
			]));
		}
	}

	public static function may_solve($auth, $user, array $topic)
	{
		return !empty($topic['mf_qa']) && $user->data['is_registered']
			&& ($auth->acl_get('m_edit', $topic['forum_id']) || ($topic['topic_poster'] == $user->data['user_id'] && $topic['topic_status'] != ITEM_LOCKED));
	}

	/** Antwort direkt unter der Frage, außer sie steht dort ohnehin schon */
	protected function load_answer(array $topic, array $posts)
	{
		if (!$topic['mf_solved'])
		{
			return;
		}
		$post = $this->access->post($topic['mf_solved']);
		if (!$post || $post['topic_id'] != $topic['topic_id'] || $post['post_visibility'] != ITEM_APPROVED)
		{
			return;
		}
		$this->answer = (int) $post['post_id'];
		$this->template->assign_var('MF_SOLVED_TOPIC', true);

		if (!in_array((int) $topic['topic_first_post_id'], $posts, true) || (isset($posts[1]) && $posts[1] === $this->answer))
		{
			return;
		}
		$result = $this->db->sql_query('SELECT username, user_colour FROM ' . $this->tables['users'] . ' WHERE user_id = ' . (int) $post['poster_id']);
		$author = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);
		$flags = ($post['enable_bbcode'] ? OPTION_FLAG_BBCODE : 0) + ($post['enable_smilies'] ? OPTION_FLAG_SMILIES : 0) + ($post['enable_magic_url'] ? OPTION_FLAG_LINKS : 0);
		$text = preg_replace('#<!-- ia\d+ -->.*?<!-- ia\d+ -->#s', '', generate_text_for_display($post['post_text'], $post['bbcode_uid'], $post['bbcode_bitfield'], $flags));
		$this->template->assign_vars([
			'MF_ANSWER_TEXT'	=> $text,
			'MF_ANSWER_AUTHOR'	=> get_username_string('full', $post['poster_id'], $author['username'], $author['user_colour'], $post['post_username']),
			'MF_ANSWER_TIME'	=> $this->user->format_date($post['post_time']),
			'U_MF_ANSWER'		=> append_sid($this->root_path . 'viewtopic.' . $this->php_ext, 'p=' . $this->answer) . '#p' . $this->answer,
		]);
	}

	public function post_row($event)
	{
		$row = $event['row'];
		$topic = $event['topic_data'];
		$post_row = $event['post_row'];
		$post_id = (int) $row['post_id'];
		$approved = $row['post_visibility'] == ITEM_APPROVED;

		if ($this->access->on('reactions') && $approved)
		{
			$post_row['MF_REACTIONS'] = $this->reactions->html($post_id, $this->loaded[$post_id] ?? [], $this->access->member() && $row['user_id'] != $this->user->data['user_id']);
		}
		if ($this->access->on('solved'))
		{
			$first = $post_id === (int) $topic['topic_first_post_id'];
			$post_row['MF_IS_ANSWER'] = $post_id === $this->answer;
			$post_row['MF_CAN_SOLVE'] = $this->can_solve && $approved && !$first;
			$post_row['MF_SHOW_ANSWER'] = $first;
		}
		$event['post_row'] = $post_row;
	}

	/* ---- Themenlisten ---- */

	public function forum_loaded($event)
	{
		$this->qa_forum = !empty($event['forum_data']['mf_qa']);
	}

	public function topic_row($event)
	{
		if ($this->access->on('solved'))
		{
			$row = $event['topic_row'];
			$row['MF_SOLVED'] = (bool) $event['row']['mf_solved'];
			$row['MF_OPEN'] = $this->qa_forum && !$event['row']['mf_solved'] && $event['row']['topic_type'] == POST_NORMAL && !$event['row']['topic_moved_id'];
			$event['topic_row'] = $row;
		}
	}

	public function search_row($event)
	{
		if ($this->access->on('solved') && $event['show_results'] === 'topics')
		{
			$row = $event['tpl_ary'];
			$row['MF_SOLVED'] = !empty($event['row']['mf_solved']);
			$event['tpl_ary'] = $row;
		}
	}

	/* ---- Entwürfe ---- */

	public function quick_reply($event)
	{
		$this->offer_draft('r' . (int) $event['topic_data']['topic_id']);
	}

	public function posting($event)
	{
		$modes = ['post' => 'n' . (int) $event['forum_id'], 'reply' => 'r' . (int) $event['topic_id'], 'quote' => 'r' . (int) $event['topic_id'], 'edit' => 'e' . (int) $event['post_id']];
		if (isset($modes[$event['mode']]))
		{
			$edited = $event['mode'] === 'edit' ? max((int) $event['post_data']['post_time'], (int) ($event['post_data']['post_edit_time'] ?? 0)) : 0;
			$this->offer_draft($modes[$event['mode']], $event['submit'] || $event['preview'] || $event['refresh'] || $event['load'], $edited);
			$this->template->assign_var('MF_NEW_TOPIC', $event['mode'] === 'post' && $this->access->on('similar'));
		}
	}

	protected function offer_draft($key, $only_save = false, $newer_than = 0)
	{
		if (!$this->access->on('drafts') || !$this->access->member())
		{
			return;
		}
		$data = ['key' => $key];
		if (!$only_save)
		{
			$result = $this->db->sql_query('SELECT draft_data, draft_time FROM ' . $this->tables['drafts'] . ' WHERE user_id = ' . (int) $this->user->data['user_id'] . " AND draft_key = '" . $this->db->sql_escape($key) . "'");
			$row = $this->db->sql_fetchrow($result);
			$this->db->sql_freeresult($result);
			if ($row && $row['draft_time'] > $newer_than)
			{
				$data['saved'] = json_decode($row['draft_data'], true);
				$data['time'] = $this->user->format_date($row['draft_time']);
			}
		}
		$this->template->assign_var('MF_DRAFT', access::json($data));
	}

	/* ---- Aufräumen ---- */

	public function posts_deleted($event)
	{
		$ids = array_map('intval', $event['post_ids']);
		if ($ids)
		{
			$this->reactions->delete_where('post_id', $ids);
			$this->db->sql_query('UPDATE ' . $this->tables['topics'] . ' SET mf_solved = 0 WHERE ' . $this->db->sql_in_set('mf_solved', $ids));
			$types = $event['delete_notifications_types'];
			foreach (\modern\forum\ext::TYPES as $type)
			{
				$types[] = 'modern.forum.notification.type.' . $type;
			}
			$event['delete_notifications_types'] = $types;
		}
	}

	public function users_deleted($event)
	{
		$ids = array_map('intval', $event['user_ids']);
		$this->reactions->delete_where('user_id', $ids);
		foreach (['drafts', 'push'] as $table)
		{
			$this->db->sql_query('DELETE FROM ' . $this->tables[$table] . ' WHERE ' . $this->db->sql_in_set('user_id', $ids));
		}
	}
}
