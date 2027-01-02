<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\controller;

use modern\forum\core\reactions;
use modern\forum\core\settings;

class admin
{
	/** Aufbau der Seite: Überschrift => Felder (Name => Art) */
	const FIELDS = [
		'WRITE'		=> ['mf_reactions' => 'switch', 'mf_reaction_set' => 'set', 'mf_mentions' => 'switch', 'mf_drafts' => 'switch'],
		'SOLVED'	=> ['mf_solved' => 'switch', 'mf_qa' => 'forums'],
		'READ'		=> ['mf_live' => 'switch', 'mf_preview' => 'switch', 'mf_search' => 'switch', 'mf_similar' => 'switch'],
		'APP'		=> ['mf_app' => 'switch', 'mf_app_color' => 'color', 'mf_app_icon' => 'text'],
		'SEO'		=> ['mf_seo' => 'switch', 'mf_urls' => 'switch'],
		'SPAM'		=> ['mf_spam' => 'switch', 'mf_spam_bits' => [10, 22]],
		'IMAGES'	=> ['mf_images' => 'switch', 'mf_image_size' => [200, 8000], 'mf_image_quality' => [30, 100]],
	];

	protected $config;
	protected $db;
	protected $helper;
	protected $language;
	protected $log;
	protected $request;
	protected $settings;
	protected $template;
	protected $user;
	protected $forums_table;
	protected $root_path;
	protected $php_ext;

	public function __construct(\phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, \phpbb\controller\helper $helper, \phpbb\language\language $language, \phpbb\log\log_interface $log, \phpbb\request\request $request, settings $settings, \phpbb\template\template $template, \phpbb\user $user, $forums_table, $root_path, $php_ext)
	{
		$this->config = $config;
		$this->db = $db;
		$this->helper = $helper;
		$this->language = $language;
		$this->log = $log;
		$this->request = $request;
		$this->settings = $settings;
		$this->template = $template;
		$this->user = $user;
		$this->forums_table = $forums_table;
		$this->root_path = $root_path;
		$this->php_ext = $php_ext;
	}

	public function settings($action)
	{
		$this->language->add_lang('acp', 'modern/forum');
		add_form_key('modern_forum');
		$errors = [];

		if ($this->request->is_set_post('submit'))
		{
			if (!check_form_key('modern_forum'))
			{
				trigger_error($this->language->lang('FORM_INVALID') . adm_back_link($action), E_USER_WARNING);
			}
			$values = $this->read($errors);
			if (!$errors)
			{
				$this->settings->save($values, $this->request->variable('mf_qa', [0]));
				$this->log->add('admin', $this->user->data['user_id'], $this->user->ip, 'LOG_MODERN_FORUM');
				trigger_error($this->language->lang('CONFIG_UPDATED') . adm_back_link($action));
			}
		}

		foreach (self::FIELDS as $group => $fields)
		{
			$this->template->assign_block_vars('groups', ['TITLE' => $this->language->lang('MF_ACP_' . $group)]);
			foreach ($fields as $name => $kind)
			{
				$key = 'MF_ACP_' . strtoupper(substr($name, 3));
				// Heißt der Schalter wie der Abschnitt, hat er einen eigenen Text
				$key = $this->language->is_set($key . '_ON') ? $key . '_ON' : $key;
				$this->template->assign_block_vars('groups.fields', [
					'NAME'		=> $name,
					'KIND'		=> is_array($kind) ? 'number' : $kind,
					'MIN'		=> is_array($kind) ? $kind[0] : '',
					'MAX'		=> is_array($kind) ? $kind[1] : '',
					'TITLE'		=> $this->language->lang($key),
					'EXPLAIN'	=> $this->language->is_set($key . '_EXPLAIN') ? $this->language->lang($key . '_EXPLAIN') : '',
					'VALUE'		=> $name === 'mf_qa' ? '' : $this->config[$name],
				]);
			}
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
		$result = $this->db->sql_query('SELECT forum_id FROM ' . $this->forums_table . ' WHERE mf_qa = 1');
		while ($row = $this->db->sql_fetchrow($result))
		{
			$qa[] = (int) $row['forum_id'];
		}
		$this->db->sql_freeresult($result);

		$this->template->assign_vars([
			'U_ACTION'			=> $action,
			'S_ERROR'			=> (bool) $errors,
			'ERROR_MSG'			=> implode('<br>', $errors),
			'MF_FORUM_OPTIONS'	=> make_forum_select($qa, false, true, true),
			'U_MF_CHECK'		=> generate_board_url() . '/pruefung-t0',
			'U_MF_SITEMAP'		=> $this->helper->route('modern_forum_sitemap', [], false, '', 0),
			'MF_BASE'			=> rtrim((string) parse_url(generate_board_url(), PHP_URL_PATH), '/') . '/',
			'MF_HTTPS'			=> $this->request->is_secure() || strpos(generate_board_url(), 'https://') === 0,
		]);
	}

	protected function read(array &$errors)
	{
		$values = [];
		foreach (self::FIELDS as $fields)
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
				else if (is_array($kind))
				{
					$values[$name] = min($kind[1], max($kind[0], $this->request->variable($name, (int) settings::DEFAULTS[$name])));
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
					$values[$name] = trim(str_replace('\\', '/', $this->request->variable($name, '', true)), '/ ');
					if ($values[$name] !== '' && (strpos($values[$name], '..') !== false || !preg_match('/\.(png|jpe?g|webp)$/i', $values[$name]) || !is_file($this->root_path . $values[$name])))
					{
						$errors[] = $this->language->lang('MF_ACP_BAD_ICON');
					}
				}
			}
		}
		return $values;
	}
}
