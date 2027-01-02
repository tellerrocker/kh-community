<?php
namespace modern\acp\event;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class listener implements EventSubscriberInterface
{
	const ACCENT = '#0b6e4f';

	protected $auth;
	protected $cache;
	protected $config;
	protected $db;
	protected $loader;
	protected $template;
	protected $template_loader;
	protected $user;
	protected $root_path;
	protected $php_ext;
	protected $posts_table;
	protected $reports_table;
	protected $users_table;

	public function __construct(\phpbb\auth\auth $auth, \phpbb\cache\driver\driver_interface $cache, \phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, \phpbb\language\language_file_loader $loader, \phpbb\template\template $template, \phpbb\template\twig\loader $template_loader, \phpbb\user $user, $root_path, $php_ext, $posts_table, $reports_table, $users_table)
	{
		$this->auth = $auth;
		$this->cache = $cache;
		$this->config = $config;
		$this->db = $db;
		$this->loader = $loader;
		$this->template = $template;
		$this->template_loader = $template_loader;
		$this->user = $user;
		$this->root_path = $root_path;
		$this->php_ext = $php_ext;
		$this->posts_table = $posts_table;
		$this->reports_table = $reports_table;
		$this->users_table = $users_table;
	}

	public static function getSubscribedEvents()
	{
		return [
			'core.adm_page_header'				=> 'page_header',
			'core.acp_main_notice'				=> 'dashboard',
			'core.acp_board_config_edit_add'	=> 'add_accent_setting',
			'core.validate_config_variable'		=> 'validate_accent',
		];
	}

	/** Eigene Rahmenvorlagen vor die von phpBB stellen; alle übrigen Vorlagen kommen weiter von phpBB */
	public function page_header()
	{
		global $phpbb_admin_path;

		$ext = $this->root_path . 'ext/modern/acp/adm/';

		$this->user->add_lang_ext('modern/acp', 'modern_acp');

		// Seiten anderer Erweiterungen bringen eigene Vorlagen mit, deren Ordner muss erhalten bleiben
		$own = array_diff($this->template_loader->getPaths(), [realpath($phpbb_admin_path . 'style'), realpath($ext . 'modern')]);
		$this->template->set_custom_style([['name' => 'adm', 'ext_path' => 'adm/style/']], array_merge(array_values($own), [$ext . 'modern', $phpbb_admin_path . 'style']));

		$accent = $this->is_colour($this->config['modern_acp_accent']) ? $this->config['modern_acp_accent'] : self::ACCENT;

		$this->template->assign_vars([
			'MA_PATH'			=> $ext . 'style/',
			'MA_VERSION'		=> substr(md5((string) @filemtime($ext . 'style/modern.css') . @filemtime($ext . 'style/modern.js')), 0, 8),
			'MA_SITENAME'		=> $this->config['sitename'],
			'MA_ACCENT_LIGHT'	=> $this->readable($accent, '#f6f7f7', '#000000'),
			'MA_ACCENT_DARK'	=> $this->readable($accent, '#1c1f20', '#ffffff'),
			'MA_SETTINGS'		=> json_encode($this->settings_index(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
		]);
	}

	public function dashboard()
	{
		global $phpbb_admin_path;

		$this->user->add_lang_ext('modern/acp', 'modern_acp');
		$mcp = $this->root_path . 'mcp.' . $this->php_ext;
		$adm = $phpbb_admin_path . 'index.' . $this->php_ext;

		if ($this->config['board_disable'] && $this->auth->acl_get('a_board'))
		{
			$this->todo('BOARD_DISABLED', 0, append_sid($adm, 'i=acp_board&amp;mode=settings') . '#ma-board_disable');
		}
		if ($this->auth->acl_getf_global('m_approve'))
		{
			$this->todo('POSTS', $this->count('SELECT COUNT(post_id) AS n FROM ' . $this->posts_table . ' WHERE ' . $this->db->sql_in_set('post_visibility', [ITEM_UNAPPROVED, ITEM_REAPPROVE])), append_sid($mcp, 'i=queue&amp;mode=unapproved_posts', true, $this->user->session_id));
		}
		if ($this->auth->acl_getf_global('m_report'))
		{
			$this->todo('REPORTS', $this->count('SELECT COUNT(report_id) AS n FROM ' . $this->reports_table . ' WHERE report_closed = 0 AND pm_id = 0'), append_sid($mcp, 'i=reports&amp;mode=reports', true, $this->user->session_id));
		}
		if ($this->auth->acl_get('m_pm_report'))
		{
			$this->todo('PM_REPORTS', $this->count('SELECT COUNT(report_id) AS n FROM ' . $this->reports_table . ' WHERE report_closed = 0 AND pm_id > 0'), append_sid($mcp, 'i=pm_reports&amp;mode=pm_reports', true, $this->user->session_id));
		}
		if ($this->auth->acl_get('a_user'))
		{
			$this->todo('INACTIVE', $this->count('SELECT COUNT(user_id) AS n FROM ' . $this->users_table . ' WHERE user_type = ' . USER_INACTIVE), append_sid($adm, 'i=acp_inactive&amp;mode=list'));
		}
	}

	public function add_accent_setting($event)
	{
		if ($event['mode'] !== 'settings')
		{
			return;
		}
		$this->user->add_lang_ext('modern/acp', 'modern_acp');

		$display_vars = $event['display_vars'];
		$display_vars['vars'] = phpbb_insert_config_array($display_vars['vars'], [
			'modern_acp_accent' => ['lang' => 'MA_ACCENT', 'validate' => 'modern_acp_colour', 'type' => 'color', 'explain' => true],
		], ['after' => 'override_user_style']);
		$event['display_vars'] = $display_vars;
	}

	public function validate_accent($event)
	{
		if ($event['config_definition']['validate'] === 'modern_acp_colour' && !$this->is_colour($event['cfg_array'][$event['config_name']]))
		{
			$error = $event['error'];
			$error[] = $this->user->lang('MA_ACCENT_INVALID');
			$event['error'] = $error;
		}
	}

	protected function todo($key, $count, $url)
	{
		if ($count || $key === 'BOARD_DISABLED')
		{
			$this->template->assign_block_vars('ma_todo', [
				'COUNT'	=> $count,
				'TITLE'	=> $this->user->lang('MA_TODO_' . $key, $count),
				'URL'	=> $url,
			]);
		}
	}

	protected function count($sql)
	{
		$result = $this->db->sql_query($sql);
		$count = (int) $this->db->sql_fetchfield('n');
		$this->db->sql_freeresult($result);

		return $count;
	}

	/**
	 * Einzelne Einstellungen für die Suche: [Feld, Modul, Modus, Titel].
	 * phpBB beschreibt sie nur im Quelltext der Module, deshalb wird dieser gelesen (nicht ausgeführt).
	 */
	protected function settings_index()
	{
		$lang = basename($this->user->lang_name);
		$cache_name = '_modern_acp_' . md5($lang . $this->config['version']);
		$index = $this->cache->get($cache_name);

		if ($index !== false)
		{
			return $index;
		}

		// Eigenes Sprachobjekt, damit keine Texte der laufenden Seite überschrieben werden
		$language = new \phpbb\language\language($this->loader);
		$language->set_user_language($lang);
		$language->set_default_language(basename($this->config['default_lang']));
		$language->add_lang(['common', 'acp/common', 'acp/board', 'acp/attachments']);

		$index = [];
		foreach (['acp_board', 'acp_attachments'] as $module)
		{
			$source = (string) @file_get_contents($this->root_path . 'includes/acp/' . $module . '.' . $this->php_ext);
			$mode = '';
			preg_match_all("/case '(\w+)':|'(\w+)'\s*=>\s*array\(\s*'lang'\s*=>\s*'(\w+)'/", $source, $matches, PREG_SET_ORDER);

			foreach ($matches as $match)
			{
				if ($match[1] !== '')
				{
					$mode = $match[1];
				}
				else if ($mode !== '' && $language->is_set($match[3]))
				{
					$title = trim(html_entity_decode(strip_tags($language->lang($match[3])), ENT_QUOTES, 'UTF-8'), " \u{a0}:");
					// Zwei Felder können sich eine Zeile teilen (Mindest- und Höchstlänge)
					$index += [$module . $mode . $title => [$match[2], $module, $mode, $title]];
				}
			}
		}
		$index = array_values($index);
		$this->cache->put($cache_name, $index, 604800);

		return $index;
	}

	protected function is_colour($value)
	{
		return (bool) preg_match('/^#[0-9a-f]{6}$/i', (string) $value);
	}

	/** Farbe so weit abdunkeln oder aufhellen, bis Text darin gut lesbar ist (Kontrast 4,5) */
	protected function readable($colour, $background, $towards)
	{
		$rgb = $this->rgb($colour);
		$target = $this->rgb($towards);

		for ($i = 0; $i < 40 && $this->contrast($rgb, $this->rgb($background)) < 4.6; $i++)
		{
			foreach ($rgb as $c => $value)
			{
				$rgb[$c] = $value + ($target[$c] - $value) * 0.06;
			}
		}

		return vsprintf('#%02x%02x%02x', array_map('intval', array_map('round', $rgb)));
	}

	protected function rgb($hex)
	{
		return array_map('hexdec', str_split(substr($hex, 1), 2));
	}

	protected function contrast(array $a, array $b)
	{
		$luminance = function ($rgb)
		{
			$l = array_map(function ($v)
			{
				$v /= 255;
				return $v <= 0.03928 ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4);
			}, $rgb);
			return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
		};
		$x = $luminance($a);
		$y = $luminance($b);

		return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
	}
}
