<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\event;

use modern\forum\core\access;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/** Schlagwörter, Stummschalten, Merken, spätere Veröffentlichung, Startseite, Ereignisse für andere Dienste */
class topics implements EventSubscriberInterface
{
	protected $access;
	protected $actor;
	protected $auth;
	protected $config;
	protected $db;
	protected $helper;
	protected $language;
	protected $request;
	protected $tags;
	protected $template;
	protected $user;
	protected $webhooks;
	protected $tables;
	protected $php_ext;

	protected $topic_tags = [];
	protected $muted = [];
	protected $saved = [];

	public function __construct(access $access, \modern\forum\core\actor $actor, \phpbb\auth\auth $auth, \phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, \phpbb\controller\helper $helper, \phpbb\language\language $language, \phpbb\request\request_interface $request, \modern\forum\core\tags $tags, \phpbb\template\template $template, \phpbb\user $user, \modern\forum\core\webhooks $webhooks, array $tables, $php_ext)
	{
		$this->access = $access;
		$this->actor = $actor;
		$this->auth = $auth;
		$this->config = $config;
		$this->db = $db;
		$this->helper = $helper;
		$this->language = $language;
		$this->request = $request;
		$this->tags = $tags;
		$this->template = $template;
		$this->user = $user;
		$this->webhooks = $webhooks;
		$this->tables = $tables;
		$this->php_ext = $php_ext;
	}

	public static function getSubscribedEvents()
	{
		return [
			'core.posting_modify_template_vars'			=> 'posting',
			'core.posting_modify_submission_errors'		=> 'check_schedule',
			'core.posting_modify_submit_post_before'	=> ['schedule', -100],
			'core.submit_post_end'						=> 'post_saved',
			'core.viewtopic_modify_post_data'			=> 'topic_loaded',
			'core.viewtopic_modify_post_row'			=> 'post_row',
			'core.viewforum_modify_topics_data'			=> 'list_loaded',
			'core.viewforum_modify_topicrow'			=> 'topic_row',
			'core.search_modify_rowset'					=> 'search_loaded',
			'core.search_modify_tpl_ary'				=> 'search_row',
			'core.notification_manager_add_notifications_for_users_modify_data'	=> 'skip_muted',
			'core.notification_manager_add_notifications_before'	=> ['reported', -10],
			'core.user_add_after'						=> 'registered',
			'core.delete_topics_before_query'			=> 'topics_deleted',
			'core.delete_posts_in_transaction_before'	=> 'posts_deleted',
			'core.delete_user_after'					=> 'users_deleted',
			'core.page_header_after'					=> ['page_header', 4],
		];
	}

	protected function ids($sql)
	{
		$result = $this->db->sql_query($sql);
		$rows = $this->db->sql_fetchrowset($result) ?: [];
		$this->db->sql_freeresult($result);
		return array_map(function ($row) { return (int) reset($row); }, $rows);
	}

	protected function mine($table, $column, array $ids)
	{
		return $ids && $this->access->member() ? $this->ids('SELECT ' . $column . ' FROM ' . $this->tables[$table] . ' WHERE user_id = ' . (int) $this->user->data['user_id'] . ' AND ' . $this->db->sql_in_set($column, array_map('intval', $ids))) : [];
	}

	/* ---- Schreiben ---- */

	protected function first_post($event)
	{
		return $event['mode'] === 'post' || ($event['mode'] === 'edit' && $event['post_data']['topic_first_post_id'] == $event['post_id']);
	}

	public function posting($event)
	{
		if ($this->access->on('tags') && $this->first_post($event))
		{
			$known = $event['mode'] === 'edit' ? implode(', ', $this->tags->load([(int) $event['topic_id']])[(int) $event['topic_id']] ?? []) : '';
			$this->template->assign_vars([
				'MF_TAG_INPUT'	=> true,
				'MF_TAGS'		=> $this->request->is_set_post('mf_tags') ? $this->request->variable('mf_tags', '', true) : $known,
				'MF_TAGS_MAX'	=> (int) $this->config['mf_tags_max'],
				'U_MF_SUGGEST'	=> $this->helper->route('modern_forum_suggest'),
			]);
		}
		if ($this->access->on('schedule') && $event['mode'] === 'post' && $this->access->member())
		{
			$this->template->assign_vars([
				'MF_SCHEDULE'		=> true,
				'MF_PUBLISH'		=> $this->request->variable('mf_publish', ''),
				'MF_PUBLISH_MIN'	=> $this->user->format_date(time() + 300, 'Y-m-d\TH:i', true),
				'MF_PUBLISH_ZONE'	=> $this->user->create_datetime()->getTimezone()->getName(),
			]);
		}
	}

	protected function publish_time($mode)
	{
		$text = $mode === 'post' && $this->access->on('schedule') && $this->access->member() && !$this->actor->active ? trim($this->request->variable('mf_publish', '')) : '';
		return $text === '' ? 0 : (int) ($this->user->get_timestamp_from_format('Y-m-d\TH:i', substr($text, 0, 16)) ?: -1);
	}

	public function check_schedule($event)
	{
		$time = $this->publish_time($event['mode']);
		if ($time && ($time < time() + 30 || $time > time() + 31622400))
		{
			$error = $event['error'];
			$error[] = $this->language->lang('MF_SCHEDULE_BAD');
			$event['error'] = $error;
		}
	}

	/** Alles ist geprüft und fertig aufbereitet: statt abzuschicken aufheben */
	public function schedule($event)
	{
		$time = $this->publish_time($event['mode']);
		if (!$time)
		{
			return;
		}
		$user_id = (int) $this->user->data['user_id'];
		$this->db->sql_query('INSERT INTO ' . $this->tables['scheduled'] . ' ' . $this->db->sql_build_array('INSERT', [
			'user_id'		=> $user_id,
			'forum_id'		=> (int) $event['forum_id'],
			'title'			=> $event['post_data']['post_subject'],
			'post_data'		=> json_encode(['type' => (int) $event['post_data']['topic_type'], 'poll' => $event['poll'], 'data' => $event['data'], 'tags' => $this->request->variable('mf_tags', '', true)], JSON_INVALID_UTF8_SUBSTITUTE),
			'publish_time'	=> $time,
		]));
		$this->db->sql_query('DELETE FROM ' . $this->tables['drafts'] . ' WHERE user_id = ' . $user_id . " AND draft_key = 'n" . (int) $event['forum_id'] . "'");
		\modern\forum\core\webhooks::wake($this->config, $time);
		redirect($this->helper->route('modern_forum_account', ['tab' => 'scheduled'], false));
	}

	public function post_saved($event)
	{
		$data = $event['data'];
		$edit = strpos($event['mode'], 'edit') === 0;
		$first = $event['mode'] === 'post' || ($edit && $data['topic_first_post_id'] == $data['post_id']);
		if ($first && $this->access->on('tags'))
		{
			$text = $this->actor->active ? $this->actor->tags : ($this->request->is_set_post('mf_tags') ? $this->request->variable('mf_tags', '', true) : null);
			if ($text !== null && ($text !== '' || $edit))
			{
				$this->tags->assign($data['topic_id'], $this->tags->parse($text));
			}
		}
		if (!$edit && $event['post_visibility'] == ITEM_APPROVED)
		{
			$new = $event['mode'] === 'post';
			$this->webhooks->emit($new ? 'topic.created' : 'post.created', (int) $data['forum_id'], [
				'topic_id'	=> (int) $data['topic_id'],
				'post_id'	=> (int) $data['post_id'],
				'title'		=> access::plain($new ? $event['subject'] : $data['topic_title']),
				'forum'		=> access::plain($data['forum_name'] ?? ''),
				'author'	=> access::plain($this->user->data['is_registered'] ? $this->user->data['username'] : $event['username']),
				'excerpt'	=> $this->access->excerpt($data['message'], 300),
				'url'		=> generate_board_url() . '/viewtopic.' . $this->php_ext . '?p=' . (int) $data['post_id'] . '#p' . (int) $data['post_id'],
			]);
		}
	}

	/* ---- Lesen ---- */

	protected function tag_html(array $tags)
	{
		$html = '';
		foreach ($tags as $name)
		{
			$html .= '<a class="mf-label" rel="tag" href="' . $this->helper->route('modern_forum_tag', ['name' => html_entity_decode($name, ENT_QUOTES, 'UTF-8')]) . '">' . $name . '</a>';
		}
		return $html;
	}

	public function topic_loaded($event)
	{
		$topic_id = (int) $event['topic_data']['topic_id'];
		if ($this->access->on('tags'))
		{
			$this->template->assign_var('MF_TOPIC_TAGS', $this->tag_html($this->tags->load([$topic_id])[$topic_id] ?? []));
		}
		if ($this->access->member())
		{
			$this->template->assign_vars([
				'MF_CAN_MUTE'	=> $this->access->on('mute'),
				'MF_IS_MUTED'	=> $this->access->on('mute') && $this->mine('muted', 'topic_id', [$topic_id]),
				'MF_TOPIC_ID'	=> $topic_id,
			]);
			if ($this->access->on('saved'))
			{
				$this->saved = $this->mine('saved', 'post_id', $event['post_list']);
			}
		}
	}

	public function post_row($event)
	{
		if ($this->access->on('saved') && $this->access->member())
		{
			$row = $event['post_row'];
			$row['MF_CAN_SAVE'] = true;
			$row['MF_IS_SAVED'] = in_array((int) $event['row']['post_id'], $this->saved, true);
			$event['post_row'] = $row;
		}
	}

	protected function load_list(array $topics)
	{
		$this->topic_tags = $this->access->on('tags') ? $this->tags->load($topics) : [];
		$this->muted = $this->access->on('mute') ? $this->mine('muted', 'topic_id', $topics) : [];
	}

	public function list_loaded($event)
	{
		$this->load_list(array_filter((array) $event['topic_list']));
	}

	public function search_loaded($event)
	{
		if ($event['show_results'] === 'topics')
		{
			$this->load_list(array_filter(array_column((array) $event['rowset'], 'topic_id')));
		}
	}

	protected function decorate(array $row, $topic_id)
	{
		$row['MF_TOPIC_TAGS'] = $this->tag_html($this->topic_tags[(int) $topic_id] ?? []);
		$row['MF_MUTED'] = in_array((int) $topic_id, $this->muted, true);
		return $row;
	}

	public function topic_row($event)
	{
		$event['topic_row'] = $this->decorate($event['topic_row'], $event['row']['topic_moved_id'] ?: $event['row']['topic_id']);
	}

	public function search_row($event)
	{
		if ($event['show_results'] === 'topics')
		{
			$event['tpl_ary'] = $this->decorate($event['tpl_ary'], $event['row']['topic_id']);
		}
	}

	/** Stumm heißt: nichts mehr aus diesem Thema, außer jemand spricht das Mitglied direkt an */
	public function skip_muted($event)
	{
		$types = ['notification.type.post', 'notification.type.bookmark', 'notification.type.forum', 'modern.forum.notification.type.reaction'];
		if (!$this->access->on('mute') || !$event['notify_users'] || empty($event['data']['topic_id']) || !in_array($event['notification_type_name'], $types, true))
		{
			return;
		}
		$muted = $this->ids('SELECT user_id FROM ' . $this->tables['muted'] . ' WHERE topic_id = ' . (int) $event['data']['topic_id'] . ' AND ' . $this->db->sql_in_set('user_id', array_map('intval', array_keys($event['notify_users']))));
		$event['notify_users'] = array_diff_key($event['notify_users'], array_flip($muted));
	}

	/* ---- Andere Dienste ---- */

	public function reported($event)
	{
		if ($event['notification_type_name'] === 'notification.type.report_post')
		{
			$data = $event['data'];
			$this->webhooks->emit('report.created', (int) $data['forum_id'], [
				'post_id'	=> (int) $data['post_id'],
				'title'		=> access::plain($data['topic_title'] ?? ''),
				'forum'		=> access::plain($data['forum_name'] ?? ''),
				'author'	=> access::plain($this->user->data['username']),
				'excerpt'	=> access::plain($data['report_text'] ?? ''),
				'url'		=> $this->helper->route('modern_forum_desk', [], false, '', 0),
			]);
		}
	}

	public function registered($event)
	{
		if (($event['user_row']['user_type'] ?? USER_NORMAL) != USER_IGNORE)
		{
			$this->webhooks->emit('user.registered', 0, [
				'user_id'	=> (int) $event['user_id'],
				'title'		=> access::plain($event['user_row']['username']),
				'url'		=> generate_board_url() . '/memberlist.' . $this->php_ext . '?mode=viewprofile&u=' . (int) $event['user_id'],
			]);
		}
	}

	/* ---- Aufräumen ---- */

	public function topics_deleted($event)
	{
		$event['table_ary'] = array_merge($event['table_ary'], [$this->tables['topic_tags'], $this->tables['muted'], $this->tables['saved']]);
	}

	public function posts_deleted($event)
	{
		$event['table_ary'] = array_merge($event['table_ary'], [$this->tables['revisions'], $this->tables['saved']]);
	}

	public function users_deleted($event)
	{
		$in = $this->db->sql_in_set('user_id', array_map('intval', $event['user_ids']));
		foreach (['security', 'passkeys', 'tokens', 'devices', 'muted', 'saved', 'scheduled', 'api_keys'] as $table)
		{
			$this->db->sql_query('DELETE FROM ' . $this->tables[$table] . ' WHERE ' . $in);
		}
		// Die Fassungen gehören zum Beitrag und bleiben, der Name dazu nicht
		$this->db->sql_query('UPDATE ' . $this->tables['revisions'] . ' SET user_id = ' . ANONYMOUS . ' WHERE ' . $in);
	}

	public function page_header()
	{
		$member = $this->access->member();
		$this->template->assign_vars([
			'U_MF_HOME'		=> $member && $this->access->on('home') ? $this->helper->route('modern_forum_home') : '',
			'U_MF_TAGS'		=> $this->access->on('tags') ? $this->helper->route('modern_forum_tags') : '',
		]);
		if ($member)
		{
			$this->template->assign_var('MF_TOOLS', access::json([
				'save'	=> $this->access->on('saved') ? $this->helper->route('modern_forum_save', [], false) : '',
				'mute'	=> $this->access->on('mute') ? $this->helper->route('modern_forum_mute', [], false) : '',
				'list'	=> $this->helper->route('modern_forum_account', ['tab' => 'saved'], false),
				'lang'	=> array_map(function ($key) { return html_entity_decode($this->language->lang('MF_' . $key), ENT_QUOTES, 'UTF-8'); }, array_combine($keys = ['SAVE', 'SAVED', 'SAVE_NOTE', 'SAVE_REMIND', 'SAVE_NEVER', 'SAVE_TOMORROW', 'SAVE_WEEK', 'SAVE_MONTH', 'SAVE_REMOVE', 'SAVE_DONE', 'MUTE', 'UNMUTE', 'MUTED_NOTE'], $keys)),
			]));
		}
	}
}
