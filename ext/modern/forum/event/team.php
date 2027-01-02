<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\event;

use modern\forum\core\access;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/** Bearbeitungsverlauf, Vertrauensstufen, Textbausteine, Zähler der Arbeitsliste */
class team implements EventSubscriberInterface
{
	protected $access;
	protected $actor;
	protected $auth;
	protected $config;
	protected $db;
	protected $desk;
	protected $helper;
	protected $language;
	protected $template;
	protected $trust;
	protected $user;
	protected $tables;

	protected $revisions = [];

	public function __construct(access $access, \modern\forum\core\actor $actor, \phpbb\auth\auth $auth, \phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, \modern\forum\core\desk $desk, \phpbb\controller\helper $helper, \phpbb\language\language $language, \phpbb\template\template $template, \modern\forum\core\trust $trust, \phpbb\user $user, array $tables)
	{
		$this->access = $access;
		$this->actor = $actor;
		$this->auth = $auth;
		$this->config = $config;
		$this->db = $db;
		$this->desk = $desk;
		$this->helper = $helper;
		$this->language = $language;
		$this->template = $template;
		$this->trust = $trust;
		$this->user = $user;
		$this->tables = $tables;
	}

	public static function getSubscribedEvents()
	{
		return [
			'core.modify_submit_post_data'			=> 'before_saving',
			'core.posting_modify_submission_errors'	=> 'check_limit',
			'core.posting_modify_template_vars'		=> 'posting',
			'core.viewtopic_modify_post_data'		=> 'topic_loaded',
			'core.viewtopic_modify_post_row'		=> 'post_row',
			'core.notification_manager_add_notifications_before'	=> ['reported', 10],
			'core.page_header_after'				=> 'page_header',
		];
	}

	public function before_saving($event)
	{
		$data = $event['data'];
		if (strpos($event['mode'], 'edit') === 0)
		{
			if ($this->access->on('history') && $event['update_message'])
			{
				$this->keep_version((int) $data['post_id'], $event['subject'], $data['message']);
			}
			// Nachträglich eingebaute Werbung ist der übliche Weg an der Prüfung vorbei
			if ($data['poster_id'] != $this->user->data['user_id'])
			{
				return;
			}
		}
		if ($this->trust->limited($this->user->data, $data['forum_id']) && $this->trust->links($data['message']) > $this->config['mf_trust_links'])
		{
			$data['force_approved_state'] = strpos($event['mode'], 'edit') === 0 ? ITEM_REAPPROVE : ITEM_UNAPPROVED;
			$event['data'] = $data;
		}
	}

	protected function keep_version($post_id, $subject, $text)
	{
		$result = $this->db->sql_query('SELECT post_subject, post_text, post_time, post_edit_time, post_edit_user, poster_id FROM ' . $this->tables['posts'] . ' WHERE post_id = ' . $post_id);
		$old = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);
		if (!$old || ($old['post_text'] === $text && $old['post_subject'] === $subject))
		{
			return;
		}
		// phpBB merkt sich Zeit und Bearbeiter nicht immer, die letzte eigene Aufzeichnung ist genauer
		$this->db->sql_query('INSERT INTO ' . $this->tables['revisions'] . ' ' . $this->db->sql_build_array('INSERT', [
			'post_id'		=> $post_id,
			'user_id'		=> (int) $this->user->data['user_id'],
			'revision_time'	=> time(),
			'post_subject'	=> $old['post_subject'],
			'post_text'		=> $old['post_text'],
		]));
	}

	public function check_limit($event)
	{
		if ($event['submit'] && in_array($event['mode'], ['post', 'reply', 'quote'], true) && $this->trust->too_many_today($this->user->data, $event['forum_id']))
		{
			$error = $event['error'];
			$error[] = $this->language->lang('MF_TRUST_DAILY', (int) $this->config['mf_trust_daily']);
			$event['error'] = $error;
		}
	}

	public function posting($event)
	{
		if ($this->access->on('snippets') && $this->access->moderator())
		{
			$result = $this->db->sql_query('SELECT snippet_id, snippet_title, snippet_text FROM ' . $this->tables['snippets'] . ' ORDER BY snippet_title');
			while ($row = $this->db->sql_fetchrow($result))
			{
				$this->template->assign_block_vars('mf_snippets', ['TITLE' => $row['snippet_title'], 'TEXT' => $row['snippet_text']]);
			}
			$this->db->sql_freeresult($result);
			$this->template->assign_var('U_MF_SNIPPETS', $this->helper->route('modern_forum_snippets'));
		}
	}

	/* ---- Verlauf ---- */

	public static function may_see_history($access, $auth, $config, $user, array $post)
	{
		return $config['mf_history_public'] || ($access->member() && ($post['poster_id'] == $user->data['user_id'] || $auth->acl_get('m_edit', $post['forum_id'])));
	}

	public function topic_loaded($event)
	{
		$this->revisions = [];
		if ($this->access->on('history') && $event['post_list'])
		{
			$result = $this->db->sql_query('SELECT post_id, COUNT(revision_id) AS number FROM ' . $this->tables['revisions'] . ' WHERE ' . $this->db->sql_in_set('post_id', array_map('intval', $event['post_list'])) . ' GROUP BY post_id');
			while ($row = $this->db->sql_fetchrow($result))
			{
				$this->revisions[(int) $row['post_id']] = (int) $row['number'];
			}
			$this->db->sql_freeresult($result);
		}
	}

	public function post_row($event)
	{
		$id = (int) $event['row']['post_id'];
		if (isset($this->revisions[$id]) && self::may_see_history($this->access, $this->auth, $this->config, $this->user, ['poster_id' => $event['row']['user_id'], 'forum_id' => $event['row']['forum_id']]))
		{
			$row = $event['post_row'];
			$row['U_MF_HISTORY'] = $this->helper->route('modern_forum_history', ['post_id' => $id]);
			$row['MF_HISTORY'] = $this->language->lang('MF_HISTORY_LINK', $this->revisions[$id]);
			$event['post_row'] = $row;
		}
	}

	/* ---- Meldungen ---- */

	public function reported($event)
	{
		$group = (int) $this->config['mf_trust_group'];
		if ($event['notification_type_name'] !== 'notification.type.report_post' || !$this->config['mf_trust'] || !$group || empty($event['data']['poster_id']))
		{
			return;
		}
		$data = $event['data'];
		$result = $this->db->sql_query('SELECT user_id, user_posts, user_regdate FROM ' . $this->tables['users'] . ' WHERE user_id = ' . (int) $data['poster_id']);
		$poster = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);
		$result = $this->db->sql_query('SELECT user_id FROM ' . $this->tables['user_group'] . ' WHERE user_pending = 0 AND group_id = ' . $group . ' AND user_id = ' . (int) $this->user->data['user_id']);
		$trusted = $this->db->sql_fetchfield('user_id');
		$this->db->sql_freeresult($result);
		if ($poster && $trusted && $this->trust->is_new($poster))
		{
			$this->desk->hold($data);
		}
	}

	public function page_header()
	{
		if ($this->access->on('desk') && $this->access->moderator())
		{
			$this->template->assign_vars([
				'U_MF_DESK'		=> $this->helper->route('modern_forum_desk'),
				'MF_DESK_COUNT'	=> $this->desk->count(),
			]);
		}
	}
}
