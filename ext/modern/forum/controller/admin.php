<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\controller;

use modern\forum\core\reactions;
use modern\forum\core\settings;

class admin
{
	/** Aufbau der Seiten: Seite => Überschrift => Felder (Name => Art) */
	const FIELDS = [
		'settings'	=> [
			'WRITE'		=> ['mf_reactions' => 'switch', 'mf_reaction_set' => 'set', 'mf_mentions' => 'switch', 'mf_drafts' => 'switch'],
			'SOLVED'	=> ['mf_solved' => 'switch', 'mf_qa' => 'forums'],
			'READ'		=> ['mf_live' => 'switch', 'mf_preview' => 'switch', 'mf_search' => 'switch', 'mf_similar' => 'switch'],
			'APP'		=> ['mf_app' => 'switch', 'mf_app_color' => 'color', 'mf_app_icon' => 'icon'],
			'SEO'		=> ['mf_seo' => 'switch', 'mf_urls' => 'switch'],
			'SPAM'		=> ['mf_spam' => 'switch', 'mf_spam_bits' => [10, 22]],
			'IMAGES'	=> ['mf_images' => 'switch', 'mf_image_size' => [200, 8000], 'mf_image_quality' => [30, 100]],
		],
		'account'	=> [
			'LOGIN'		=> ['mf_2fa' => 'switch', 'mf_passkeys' => 'switch', 'mf_2fa_force' => ['NONE', 'ADMINS', 'TEAM'], 'mf_devices' => 'switch'],
		],
		'mail'		=> [
			'OUTGOING'	=> ['mf_htmlmail' => 'switch', 'mf_unsubscribe' => 'switch', 'mf_digest' => 'switch'],
			'INBOX'		=> ['mf_inbox' => 'switch', 'mf_inbox_address' => 'text', 'mf_inbox_host' => 'text', 'mf_inbox_port' => [1, 65535], 'mf_inbox_tls' => 'switch', 'mf_inbox_user' => 'text', 'mf_inbox_pass' => 'password'],
		],
		'team'		=> [
			'DESK'		=> ['mf_desk' => 'switch', 'mf_snippets' => 'switch', 'mf_history' => 'switch', 'mf_history_public' => 'switch'],
			'TRUST'		=> ['mf_trust' => 'switch', 'mf_trust_posts' => [1, 1000], 'mf_trust_days' => [0, 365], 'mf_trust_links' => [0, 50], 'mf_trust_daily' => [0, 1000]],
			'PROMOTE'	=> ['mf_trust_group' => 'group', 'mf_trust_up_posts' => [1, 100000], 'mf_trust_up_days' => [1, 3650]],
		],
		'topics'	=> [
			'TOPICS'	=> ['mf_tags' => 'switch', 'mf_tags_max' => [1, 10], 'mf_schedule' => 'switch'],
			'PERSONAL'	=> ['mf_home' => 'switch', 'mf_saved' => 'switch', 'mf_mute' => 'switch'],
		],
		'talks'		=> [
			'TALKS'		=> ['mf_talks' => 'switch', 'mf_talks_live' => 'switch', 'mf_talks_images' => 'switch'],
			'FULLTEXT'	=> ['mf_fulltext' => 'switch'],
			'TEAMPAGE'	=> ['mf_teampage' => 'switch'],
		],
		'privacy'	=> [
			'RIGHTS'	=> ['mf_export' => 'switch', 'mf_selfdelete' => 'switch', 'mf_selfdelete_days' => [1, 90]],
			'KEEP'		=> ['mf_keep_ips' => [0, 3650], 'mf_keep_logs' => [0, 3650], 'mf_keep_history' => [0, 3650]],
		],
		'api'		=> [
			'API'		=> ['mf_api' => 'switch', 'mf_api_all' => 'switch', 'mf_api_limit' => [1, 6000]],
			'WEBHOOKS'	=> ['mf_webhooks' => 'switch'],
		],
	];

	protected $config;
	protected $db;
	protected $helper;
	protected $language;
	protected $log;
	protected $request;
	protected $security;
	protected $settings;
	protected $template;
	protected $user;
	protected $webhooks;
	protected $tables;
	protected $index;
	protected $root_path;
	protected $php_ext;

	public function __construct(\phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, \phpbb\controller\helper $helper, \phpbb\language\language $language, \phpbb\log\log_interface $log, \phpbb\request\request $request, \modern\forum\core\security $security, settings $settings, \phpbb\template\template $template, \phpbb\user $user, \modern\forum\core\webhooks $webhooks, array $tables, $root_path, $php_ext)
	{
		$this->config = $config;
		$this->db = $db;
		$this->helper = $helper;
		$this->language = $language;
		$this->log = $log;
		$this->request = $request;
		$this->security = $security;
		$this->settings = $settings;
		$this->template = $template;
		$this->user = $user;
		$this->webhooks = $webhooks;
		$this->tables = $tables;
		$this->root_path = $root_path;
		$this->php_ext = $php_ext;
	}

	public function set_index($index)
	{
		$this->index = $index;
	}

	public function settings($mode, $action)
	{
		$this->language->add_lang('acp', 'modern/forum');
		add_form_key('modern_forum');
		$errors = [];

		if ($this->request->is_set_post('mf_do'))
		{
			if (!check_form_key('modern_forum'))
			{
				trigger_error($this->language->lang('FORM_INVALID') . adm_back_link($action), E_USER_WARNING);
			}
			$this->extra($mode, key($this->request->variable('mf_do', ['' => ''])), $action);
		}

		if ($this->request->is_set_post('submit'))
		{
			if (!check_form_key('modern_forum'))
			{
				trigger_error($this->language->lang('FORM_INVALID') . adm_back_link($action), E_USER_WARNING);
			}
			$values = $this->read(self::FIELDS[$mode], $errors);
			if (!$errors)
			{
				$this->settings->save($values, $mode === 'settings' ? $this->request->variable('mf_qa', [0]) : null);
				$this->log->add('admin', $this->user->data['user_id'], $this->user->ip, 'LOG_MODERN_FORUM');
				trigger_error($this->language->lang('CONFIG_UPDATED') . adm_back_link($action));
			}
		}

		foreach (self::FIELDS[$mode] as $group => $fields)
		{
			$this->template->assign_block_vars('groups', ['TITLE' => $this->language->lang('MF_ACP_' . $group), 'NOTE' => $this->language->is_set('MF_ACP_' . $group . '_NOTE') ? $this->language->lang('MF_ACP_' . $group . '_NOTE') : '']);
			foreach ($fields as $name => $kind)
			{
				$key = 'MF_ACP_' . strtoupper(substr($name, 3));
				// Heißt der Schalter wie der Abschnitt, hat er einen eigenen Text
				$key = $this->language->is_set($key . '_ON') ? $key . '_ON' : $key;
				$this->template->assign_block_vars('groups.fields', [
					'NAME'		=> $name,
					'KIND'		=> is_array($kind) ? (is_int($kind[0]) ? 'number' : 'select') : $kind,
					'MIN'		=> is_array($kind) ? $kind[0] : '',
					'MAX'		=> is_array($kind) ? $kind[1] : '',
					'LENGTH'	=> $name === 'mf_app_icon' ? 200 : 250,
					'TITLE'		=> $this->language->lang($key),
					'EXPLAIN'	=> $this->language->is_set($key . '_EXPLAIN') ? $this->language->lang($key . '_EXPLAIN') : '',
					'VALUE'		=> $name === 'mf_qa' || $kind === 'password' ? '' : $this->config[$name],
					'STORED'	=> $kind === 'password' && $this->config[$name] !== '',
				]);
				if (is_array($kind) && is_string($kind[0]))
				{
					foreach ($kind as $value => $title)
					{
						$this->template->assign_block_vars('groups.fields.options', ['VALUE' => $value, 'TITLE' => $this->language->lang($key . '_' . $title)]);
					}
				}
				if ($kind === 'group')
				{
					$this->group_options();
				}
			}
		}

		$this->template->assign_vars([
			'U_ACTION'	=> $action,
			'S_ERROR'	=> (bool) $errors,
			'ERROR_MSG'	=> implode('<br>', $errors),
			'MF_MODE'	=> $mode,
			'U_MF_AUTH'	=> append_sid('index.' . $this->php_ext, 'i=acp_board&amp;mode=auth'),
			'MF_TITLE'	=> $this->language->lang('ACP_MODERN_FORUM_' . strtoupper($mode)),
			'MF_INTRO'	=> $this->language->lang($mode === 'settings' ? 'MF_ACP_INTRO' : 'MF_ACP_INTRO_' . strtoupper($mode)),
		]);
		if ($mode === 'api')
		{
			$this->webhook_list();
		}
		if ($mode === 'talks')
		{
			$this->template->assign_vars(['MF_INDEX_ON' => (bool) $this->config['mf_fulltext'], 'MF_INDEX' => $this->index->progress()]);
		}
		if ($mode !== 'settings')
		{
			return;
		}

		$chosen = explode(',', $this->config['mf_reaction_set']);
		foreach (reactions::ALL as $name => $sign)
		{
			$this->template->assign_block_vars('reactions', ['NAME' => $name, 'SIGN' => $sign, 'TITLE' => $this->language->lang('MF_REACTION_' . strtoupper($name)), 'ON' => in_array($name, $chosen, true)]);
		}

		if (!function_exists('make_forum_select'))
		{
			include $this->root_path . 'includes/functions_admin.' . $this->php_ext;
		}
		$qa = [];
		$result = $this->db->sql_query('SELECT forum_id FROM ' . $this->tables['forums'] . ' WHERE mf_qa = 1');
		while ($row = $this->db->sql_fetchrow($result))
		{
			$qa[] = (int) $row['forum_id'];
		}
		$this->db->sql_freeresult($result);

		$this->template->assign_vars([
			'MF_FORUM_OPTIONS'	=> make_forum_select($qa, false, true, true),
			'U_MF_CHECK'		=> generate_board_url() . '/pruefung-t0',
			'U_MF_SITEMAP'		=> $this->helper->route('modern_forum_sitemap', [], false, '', 0),
			'MF_BASE'			=> rtrim((string) parse_url(generate_board_url(), PHP_URL_PATH), '/') . '/',
			'MF_HTTPS'			=> $this->request->is_secure() || strpos(generate_board_url(), 'https://') === 0,
		]);
	}

	protected function group_options()
	{
		// Vorgegebene Gruppen vergibt phpBB selbst, und eine Gruppe mit Leitungsrechten soll niemand von allein erreichen
		$result = $this->db->sql_query('SELECT group_id, group_name FROM ' . $this->tables['groups'] . ' WHERE group_type <> ' . GROUP_SPECIAL . ' ORDER BY group_name');
		$this->template->assign_block_vars('groups.fields.options', ['VALUE' => 0, 'TITLE' => $this->language->lang('MF_ACP_NO_GROUP')]);
		while ($row = $this->db->sql_fetchrow($result))
		{
			$this->template->assign_block_vars('groups.fields.options', ['VALUE' => $row['group_id'], 'TITLE' => $row['group_name']]);
		}
		$this->db->sql_freeresult($result);
	}

	protected function webhook_list()
	{
		foreach ($this->webhooks->listing() as $row)
		{
			$ok = preg_match('/^2\d\d$/', $row['last_status']);
			$this->template->assign_block_vars('hooks', [
				'ID'		=> $row['webhook_id'],
				'URL'		=> $row['url'],
				'FORMAT'	=> $row['format'] === 'json' ? 'JSON' : ucfirst($row['format']),
				'EVENTS'	=> implode(', ', array_map([$this, 'event_name'], explode(',', $row['events']))),
				'INTERNAL'	=> $row['internal'],
				'OK'		=> $ok,
				'STATUS'	=> $row['last_time'] ? $this->language->lang($ok ? 'MF_ACP_HOOK_OK' : 'MF_ACP_HOOK_BAD', $this->user->format_date($row['last_time']), htmlspecialchars($row['last_status'], ENT_COMPAT, 'UTF-8')) : $this->language->lang('MF_ACP_HOOK_NEW'),
			]);
		}
		foreach (\modern\forum\core\webhooks::EVENTS as $name)
		{
			$this->template->assign_block_vars('events', ['NAME' => $name, 'TITLE' => $this->event_name($name)]);
		}
	}

	protected function event_name($name)
	{
		return $this->language->lang('MF_ACP_EVENT_' . strtoupper(str_replace('.', '_', $name)));
	}

	/** Knöpfe außerhalb des Speicherns */
	protected function extra($mode, $do, $action)
	{
		$back = adm_back_link($action);
		if ($mode === 'account' && $do === 'reset')
		{
			$result = $this->db->sql_query('SELECT user_id, username FROM ' . $this->tables['users'] . " WHERE username_clean = '" . $this->db->sql_escape(utf8_clean_string($this->request->variable('mf_name', '', true))) . "'");
			$row = $this->db->sql_fetchrow($result);
			$this->db->sql_freeresult($result);
			if (!$row || $row['user_id'] == ANONYMOUS)
			{
				trigger_error($this->language->lang('NO_USER') . $back, E_USER_WARNING);
			}
			$this->security->reset($row['user_id']);
			$this->log->add('admin', $this->user->data['user_id'], $this->user->ip, 'LOG_MODERN_FORUM_RESET', false, [$row['username']]);
			trigger_error($this->language->lang('MF_ACP_RESET_DONE', $row['username']) . $back);
		}
		if ($mode === 'talks' && ($do === 'build' || $do === 'rebuild') && $this->config['mf_fulltext'])
		{
			if ($do === 'rebuild')
			{
				$this->index->clear();
			}
			@set_time_limit(60);
			$this->index->build(15);
			$done = $this->index->progress();
			trigger_error($this->language->lang($done === 100 ? 'MF_ACP_INDEX_DONE' : 'MF_ACP_INDEX_PART', $done) . $back);
		}
		if ($mode === 'mail' && $do === 'test')
		{
			$inbox = new \modern\forum\core\inbox();
			try
			{
				$inbox->open($this->config['mf_inbox_host'], $this->config['mf_inbox_port'], $this->config['mf_inbox_tls'], $this->config['mf_inbox_user'], html_entity_decode($this->config['mf_inbox_pass'], ENT_COMPAT, 'UTF-8'));
				$number = count($inbox->unread(100));
				$inbox->close();
			}
			catch (\Throwable $e)
			{
				trigger_error($this->language->lang('MF_ACP_INBOX_BAD', htmlspecialchars($e->getMessage(), ENT_COMPAT, 'UTF-8')) . $back, E_USER_WARNING);
			}
			trigger_error($this->language->lang('MF_ACP_INBOX_OK', $number) . $back);
		}
		if ($mode === 'api')
		{
			$id = $this->request->variable('mf_hook', 0);
			if ($do === 'hook')
			{
				$url = html_entity_decode(trim($this->request->variable('mf_url', '', true)), ENT_COMPAT, 'UTF-8');
				$events = $this->request->variable('mf_events', ['']);
				if (!\modern\forum\core\webhooks::valid_url($url) || !array_intersect(\modern\forum\core\webhooks::EVENTS, $events))
				{
					trigger_error($this->language->lang('MF_ACP_HOOK_INVALID') . $back, E_USER_WARNING);
				}
				$secret = $this->webhooks->add($url, $this->request->variable('mf_format', 'json'), $events, $this->request->variable('mf_internal', 0));
				$this->log->add('admin', $this->user->data['user_id'], $this->user->ip, 'LOG_MODERN_FORUM');
				trigger_error($this->language->lang('MF_ACP_HOOK_SECRET', $secret) . $back);
			}
			$hooks = array_column($this->webhooks->listing(), null, 'webhook_id');
			if (isset($hooks[$id]) && $do === 'hook-test')
			{
				$this->webhooks->queue($hooks[$id], 'ping', ['title' => html_entity_decode($this->config['sitename'], ENT_QUOTES, 'UTF-8'), 'url' => generate_board_url() . '/']);
				$this->webhooks->deliver();
				$status = array_column($this->webhooks->listing(), 'last_status', 'webhook_id')[$id];
				$ok = preg_match('/^2\d\d$/', $status);
				trigger_error($this->language->lang($ok ? 'MF_ACP_HOOK_SENT' : 'MF_ACP_HOOK_FAILED', htmlspecialchars($status, ENT_COMPAT, 'UTF-8')) . $back, $ok ? E_USER_NOTICE : E_USER_WARNING);
			}
			if (isset($hooks[$id]) && $do === 'hook-off')
			{
				$this->webhooks->remove($id);
				$this->log->add('admin', $this->user->data['user_id'], $this->user->ip, 'LOG_MODERN_FORUM');
				trigger_error($this->language->lang('MF_ACP_HOOK_GONE') . $back);
			}
		}
	}

	protected function read(array $groups, array &$errors)
	{
		$values = [];
		foreach ($groups as $fields)
		{
			foreach ($fields as $name => $kind)
			{
				if ($kind === 'switch')
				{
					$values[$name] = $this->request->variable($name, 0) ? 1 : 0;
				}
				else if ($kind === 'set')
				{
					$values[$name] = implode(',', array_intersect(array_keys(reactions::ALL), $this->request->variable($name, [''])));
				}
				else if ($kind === 'group' || (is_array($kind) && is_string($kind[0])))
				{
					$values[$name] = max(0, $this->request->variable($name, 0));
					if (is_array($kind) && !isset($kind[$values[$name]]))
					{
						$values[$name] = 0;
					}
				}
				else if ($kind === 'password')
				{
					// Leer heißt: unverändert lassen
					$new = $this->request->untrimmed_variable($name, '', true);
					if ($new !== '')
					{
						$values[$name] = $new;
					}
				}
				else if (is_array($kind))
				{
					$values[$name] = min($kind[1], max($kind[0], $this->request->variable($name, (int) settings::ALL[$name])));
				}
				else if ($kind === 'color')
				{
					$values[$name] = strtolower($this->request->variable($name, ''));
					if (!preg_match('/^#[0-9a-f]{6}$/', $values[$name]))
					{
						$errors[] = $this->language->lang('MF_ACP_BAD_COLOR');
					}
				}
				else if ($kind === 'text')
				{
					$values[$name] = trim($this->request->variable($name, '', true));
				}
				else if ($kind === 'icon')
				{
					$values[$name] = trim(str_replace('\\', '/', $this->request->variable($name, '', true)), '/ ');
					if ($values[$name] !== '' && (strpos($values[$name], '..') !== false || !preg_match('/\.(png|jpe?g|webp)$/i', $values[$name]) || !is_file($this->root_path . $values[$name])))
					{
						$errors[] = $this->language->lang('MF_ACP_BAD_ICON');
					}
				}
			}
		}
		if (!empty($values['mf_inbox']))
		{
			if (!preg_match('/^[^@\s+]+@[^@\s]+$/', $values['mf_inbox_address']) || $values['mf_inbox_host'] === '' || $values['mf_inbox_user'] === '')
			{
				$errors[] = $this->language->lang('MF_ACP_INBOX_MISSING');
			}
		}
		return $values;
	}
}
