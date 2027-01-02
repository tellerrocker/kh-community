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

	public function save(array $values, array $qa_forums)
	{
		$changed = [];
		foreach ($values as $name => $value)
		{
			if (isset(self::DEFAULTS[$name]) && (string) $this->config[$name] !== (string) $value)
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

		$this->db->sql_query('UPDATE ' . $this->forums_table . ' SET mf_qa = 0 WHERE mf_qa = 1');
		if ($qa_forums)
		{
			$this->db->sql_query('UPDATE ' . $this->forums_table . ' SET mf_qa = 1 WHERE ' . $this->db->sql_in_set('forum_id', array_map('intval', $qa_forums)));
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
