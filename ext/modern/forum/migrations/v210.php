<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\migrations;

class v210 extends \phpbb\db\migration\migration
{
	public static function depends_on()
	{
		return ['\modern\forum\migrations\v200'];
	}

	public function effectively_installed()
	{
		return $this->db_tools->sql_table_exists($this->table_prefix . 'mf_talks');
	}

	protected function tables()
	{
		return [
			// Unterhaltungen. Die Nachrichten selbst bleiben in phpBBs Tabellen.
			'talks'		=> [
				'COLUMNS'		=> [
					'talk_id'		=> ['UINT', null, 'auto_increment'],
					'talk_key'		=> ['VCHAR:60', ''],
					'talk_title'	=> ['STEXT_UNI', ''],
					'starter_id'	=> ['UINT', 0],
					'talk_time'		=> ['TIMESTAMP', 0],
				],
				'PRIMARY_KEY'	=> 'talk_id',
				'KEYS'			=> ['tkey' => ['UNIQUE', 'talk_key']],
			],
			'talk_members'	=> [
				'COLUMNS'		=> [
					'talk_id'		=> ['UINT', 0],
					'user_id'		=> ['UINT', 0],
					'left_time'		=> ['TIMESTAMP', 0],
					'talk_muted'	=> ['BOOL', 0],
					'seen_time'		=> ['TIMESTAMP', 0],
				],
				'PRIMARY_KEY'	=> ['talk_id', 'user_id'],
				'KEYS'			=> ['user_id' => ['INDEX', 'user_id']],
			],
			// Suche: Wörter, ihre Dreiergruppen für Tippfehler, und in welchem Beitrag sie stehen
			'words'		=> [
				'COLUMNS'		=> [
					'word_id'		=> ['UINT', null, 'auto_increment'],
					'word'			=> ['VCHAR:40', ''],
				],
				'PRIMARY_KEY'	=> 'word_id',
				'KEYS'			=> ['word' => ['UNIQUE', 'word']],
			],
			'word_grams'	=> [
				'COLUMNS'		=> [
					'gram'			=> ['VCHAR:3', ''],
					'word_id'		=> ['UINT', 0],
				],
				'PRIMARY_KEY'	=> ['gram', 'word_id'],
			],
			'word_posts'	=> [
				'COLUMNS'		=> [
					'word_id'		=> ['UINT', 0],
					'post_id'		=> ['UINT', 0],
					'in_title'		=> ['BOOL', 0],
				],
				'PRIMARY_KEY'	=> ['word_id', 'post_id'],
				'KEYS'			=> ['post_id' => ['INDEX', 'post_id']],
			],
		];
	}

	public function update_schema()
	{
		$tables = [];
		foreach ($this->tables() as $name => $table)
		{
			$tables[$this->table_prefix . 'mf_' . $name] = $table;
		}
		return [
			'add_tables'	=> $tables,
			'add_columns'	=> [$this->table_prefix . 'privmsgs_to' => ['mf_talk' => ['UINT', 0]]],
			'add_index'		=> [$this->table_prefix . 'privmsgs_to' => ['mf_talk' => ['user_id', 'mf_talk']]],
		];
	}

	public function revert_schema()
	{
		return [
			'drop_keys'		=> [$this->table_prefix . 'privmsgs_to' => ['mf_talk']],
			'drop_columns'	=> [$this->table_prefix . 'privmsgs_to' => ['mf_talk']],
			'drop_tables'	=> array_map(function ($name) { return $this->table_prefix . 'mf_' . $name; }, array_keys($this->tables())),
		];
	}

	public function update_data()
	{
		$data = [];
		foreach (\modern\forum\core\settings::DEFAULTS_3 as $name => $value)
		{
			$data[] = ['config.add', [$name, $value]];
		}
		return array_merge($data, [
			// Was vor dem Erlauben von Bildern in Nachrichten eingestellt war
			['config.add', ['mf_pm_before', '']],
			// Bis zu welcher Beitragsnummer die Suche schon zurückreicht: -1 noch nicht begonnen, 0 fertig
			['config.add', ['mf_index_at', -1, true]],
			['custom', [[$this, 'start']]],
			['module.add', ['acp', 'ACP_MODERN_FORUM', [
				'module_basename'	=> '\modern\forum\acp\main_module',
				'modes'				=> ['talks'],
			]]],
		]);
	}

	public function start()
	{
		$this->config->set('mf_next', 1, false);
		if ($this->config['mf_talks_images'])
		{
			\modern\forum\core\settings::message_images($this->config, $this->db, $this->table_prefix . 'extension_groups', true);
		}
	}
}
