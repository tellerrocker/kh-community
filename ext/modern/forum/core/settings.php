<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\core;

/** Vorgaben und alles, was beim Umschalten einer Funktion mit erledigt werden muss */
class settings
{
	const DEFAULTS = [
		'mf_reactions'		=> 1,
		'mf_reaction_set'	=> 'like,love,laugh,wow,thanks,party',
		'mf_mentions'		=> 1,
		'mf_solved'			=> 1,
		'mf_live'			=> 1,
		'mf_drafts'			=> 1,
		'mf_preview'		=> 1,
		'mf_search'			=> 1,
		'mf_similar'		=> 1,
		'mf_app'			=> 1,
		'mf_app_color'		=> '#1f2933',
		'mf_app_icon'		=> '',
		'mf_seo'			=> 1,
		'mf_urls'			=> 0,
		'mf_spam'			=> 0,
		'mf_spam_bits'		=> 18,
		'mf_images'			=> 1,
		'mf_image_size'		=> 2000,
		'mf_image_quality'	=> 82,
	];

	/** Seit 2.0.0. Was Zugangsdaten braucht oder spürbar eingreift, ist ab Werk aus. */
	const DEFAULTS_2 = [
		'mf_2fa'			=> 1,
		'mf_2fa_force'		=> 0,
		'mf_passkeys'		=> 1,
		'mf_devices'		=> 1,
		'mf_htmlmail'		=> 1,
		'mf_unsubscribe'	=> 1,
		'mf_digest'			=> 1,
		'mf_inbox'			=> 0,
		'mf_inbox_address'	=> '',
		'mf_inbox_host'		=> '',
		'mf_inbox_port'		=> 993,
		'mf_inbox_tls'		=> 1,
		'mf_inbox_user'		=> '',
		'mf_inbox_pass'		=> '',
		'mf_history'		=> 1,
		'mf_history_public'	=> 0,
		'mf_desk'			=> 1,
		'mf_snippets'		=> 1,
		'mf_trust'			=> 0,
		'mf_trust_posts'	=> 5,
		'mf_trust_days'		=> 3,
		'mf_trust_links'	=> 1,
		'mf_trust_daily'	=> 10,
		'mf_trust_group'	=> 0,
		'mf_trust_up_posts'	=> 50,
		'mf_trust_up_days'	=> 60,
		'mf_tags'			=> 1,
		'mf_tags_max'		=> 5,
		'mf_mute'			=> 1,
		'mf_saved'			=> 1,
		'mf_schedule'		=> 1,
		'mf_home'			=> 1,
		'mf_export'			=> 1,
		'mf_selfdelete'		=> 0,
		'mf_selfdelete_days'	=> 14,
		'mf_keep_ips'		=> 0,
		'mf_keep_logs'		=> 0,
		'mf_keep_history'	=> 0,
		'mf_api'			=> 0,
		'mf_api_all'		=> 0,
		'mf_api_limit'		=> 60,
		'mf_webhooks'		=> 1,
	];

	/** Seit 2.1.0 */
	const DEFAULTS_3 = [
		'mf_talks'			=> 1,
		'mf_talks_live'		=> 1,
		'mf_talks_images'	=> 1,
		'mf_fulltext'		=> 1,
		'mf_teampage'		=> 1,
	];

	const ALL = self::DEFAULTS + self::DEFAULTS_2 + self::DEFAULTS_3;

	/** @var \phpbb\cache\driver\driver_interface */
	protected $cache;

	/** @var \phpbb\config\config */
	protected $config;

	/** @var \phpbb\db\driver\driver_interface */
	protected $db;

	/** @var \phpbb\textformatter\cache_interface */
	protected $formatter_cache;

	/** @var push */
	protected $push;

	protected $extensions_table;
	protected $extension_groups_table;
	protected $forums_table;

	public function __construct($cache, $config, $db, $formatter_cache, push $push, $extensions_table, $extension_groups_table, $forums_table)
	{
		$this->cache = $cache;
		$this->config = $config;
		$this->db = $db;
		$this->formatter_cache = $formatter_cache;
		$this->push = $push;
		$this->extensions_table = $extensions_table;
		$this->extension_groups_table = $extension_groups_table;
		$this->forums_table = $forums_table;
	}

	/** @param int[]|null $qa_forums Foren mit Fragen; null lässt sie, wie sie sind */
	public function save(array $values, ?array $qa_forums = null)
	{
		$changed = [];
		foreach ($values as $name => $value)
		{
			if (isset(self::ALL[$name]) && (string) $this->config[$name] !== (string) $value)
			{
				$this->config->set($name, $value);
				$changed[$name] = true;
			}
		}

		if (isset($changed['mf_spam']))
		{
			$own = \modern\forum\ext::CAPTCHA;
			if ($this->config['mf_spam'] && $this->config['captcha_plugin'] !== $own)
			{
				$this->config->set('mf_captcha_before', $this->config['captcha_plugin']);
				$this->config->set('captcha_plugin', $own);
			}
			else if (!$this->config['mf_spam'] && $this->config['captcha_plugin'] === $own)
			{
				$this->config->set('captcha_plugin', $this->config['mf_captcha_before'] ?: 'core.captcha.plugins.gd');
			}
		}

		if ($qa_forums !== null)
		{
			$this->db->sql_query('UPDATE ' . $this->forums_table . ' SET mf_qa = 0 WHERE mf_qa = 1');
		}
		if ($qa_forums)
		{
			$this->db->sql_query('UPDATE ' . $this->forums_table . ' SET mf_qa = 1 WHERE ' . $this->db->sql_in_set('forum_id', array_map('intval', $qa_forums)));
		}

		if (isset($changed['mf_talks_images']))
		{
			self::message_images($this->config, $this->db, $this->extension_groups_table, (bool) $this->config['mf_talks_images']);
			$this->cache->destroy('_extensions');
		}
		if (isset($changed['mf_fulltext']) && $this->config['mf_fulltext'])
		{
			// Was in der Zwischenzeit geschrieben wurde, fehlt im Verzeichnis
			$this->config->set('mf_index_at', -1, false);
			$this->config->set('mf_next', 1, false);
		}

		$this->prepare();

		if (isset($changed['mf_mentions']) || isset($changed['mf_images']))
		{
			$this->formatter_cache->invalidate();
		}
	}

	/** Legt an, was einzelne Funktionen brauchen. Darf beliebig oft laufen. */
	public function prepare()
	{
		if ($this->config['mf_app'])
		{
			$this->push->create_keys();
		}
		if ($this->config['mf_images'])
		{
			$this->allow_webp();
		}
	}

	/** Ab Werk erlaubt phpBB in Nachrichten keine Bilder. Beim Zurücknehmen gilt wieder, was vorher eingestellt war. */
	public static function message_images($config, $db, $groups_table, $allow)
	{
		if ($allow && $config['mf_pm_before'] === '')
		{
			$result = $db->sql_query('SELECT group_id FROM ' . $groups_table . ' WHERE cat_id = ' . ATTACHMENT_CATEGORY_IMAGE . ' AND allow_group = 1 AND allow_in_pm = 0');
			$groups = array_map('intval', array_column($db->sql_fetchrowset($result) ?: [], 'group_id'));
			$db->sql_freeresult($result);
			$config->set('mf_pm_before', (int) $config['allow_pm_attach'] . ':' . implode(',', $groups));
			$config->set('allow_pm_attach', 1);
			if ($groups)
			{
				$db->sql_query('UPDATE ' . $groups_table . ' SET allow_in_pm = 1 WHERE ' . $db->sql_in_set('group_id', $groups));
			}
		}
		else if (!$allow && strpos((string) $config['mf_pm_before'], ':') !== false)
		{
			list($attach, $groups) = explode(':', $config['mf_pm_before']);
			$groups = array_filter(array_map('intval', explode(',', $groups)));
			$config->set('allow_pm_attach', (int) $attach);
			if ($groups)
			{
				$db->sql_query('UPDATE ' . $groups_table . ' SET allow_in_pm = 0 WHERE ' . $db->sql_in_set('group_id', $groups));
			}
			$config->set('mf_pm_before', '');
		}
	}

	/** phpBB liefert Dateien nur aus, wenn ihre Endung erlaubt ist. WebP fehlt dort ab Werk. */
	public function allow_webp()
	{
		$result = $this->db->sql_query('SELECT extension_id FROM ' . $this->extensions_table . " WHERE extension = 'webp'");
		$known = $this->db->sql_fetchfield('extension_id');
		$this->db->sql_freeresult($result);
		if ($known)
		{
			return;
		}

		// Dieselbe Gruppe wie JPG, damit dieselben Rechte und Größen gelten
		$result = $this->db->sql_query('SELECT e.group_id FROM ' . $this->extensions_table . ' e, ' . $this->extension_groups_table . " g
			WHERE e.extension = 'jpg' AND g.group_id = e.group_id");
		$group_id = (int) $this->db->sql_fetchfield('group_id');
		$this->db->sql_freeresult($result);
		if ($group_id)
		{
			$this->db->sql_query('INSERT INTO ' . $this->extensions_table . ' ' . $this->db->sql_build_array('INSERT', ['group_id' => $group_id, 'extension' => 'webp']));
			$this->cache->destroy('_extensions');
		}
	}
}
