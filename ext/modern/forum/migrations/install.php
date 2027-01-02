<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\migrations;

class install extends \phpbb\db\migration\migration
{
	public static function depends_on()
	{
		return ['\phpbb\db\migration\data\v330\v330'];
	}

	public function effectively_installed()
	{
		return $this->db_tools->sql_table_exists($this->table_prefix . 'mf_reactions');
	}

	public function update_schema()
	{
		return [
			'add_tables'	=> [
				$this->table_prefix . 'mf_reactions'	=> [
					'COLUMNS'		=> [
						'post_id'		=> ['UINT', 0],
						'user_id'		=> ['UINT', 0],
						'reaction'		=> ['VCHAR:20', ''],
						'reaction_time'	=> ['TIMESTAMP', 0],
					],
					'PRIMARY_KEY'	=> ['post_id', 'user_id'],
					'KEYS'			=> ['user_id' => ['INDEX', 'user_id']],
				],
				$this->table_prefix . 'mf_drafts'		=> [
					'COLUMNS'		=> [
						'user_id'		=> ['UINT', 0],
						'draft_key'		=> ['VCHAR:20', ''],
						'draft_data'	=> ['MTEXT', ''],
						'draft_time'	=> ['TIMESTAMP', 0],
					],
					'PRIMARY_KEY'	=> ['user_id', 'draft_key'],
				],
				$this->table_prefix . 'mf_push'			=> [
					'COLUMNS'		=> [
						'endpoint_hash'	=> ['VCHAR:40', ''],
						'user_id'		=> ['UINT', 0],
						'endpoint'		=> ['TEXT', ''],
						'p256dh'		=> ['VCHAR:100', ''],
						'auth'			=> ['VCHAR:40', ''],
						'push_time'		=> ['TIMESTAMP', 0],
					],
					'PRIMARY_KEY'	=> 'endpoint_hash',
					'KEYS'			=> ['user_id' => ['INDEX', 'user_id']],
				],
			],
			'add_columns'	=> [
				$this->table_prefix . 'topics'	=> ['mf_solved' => ['UINT', 0]],
				$this->table_prefix . 'forums'	=> ['mf_qa' => ['BOOL', 0]],
			],
		];
	}

	public function revert_schema()
	{
		return [
			'drop_columns'	=> [
				$this->table_prefix . 'topics'	=> ['mf_solved'],
				$this->table_prefix . 'forums'	=> ['mf_qa'],
			],
			'drop_tables'	=> [
				$this->table_prefix . 'mf_reactions',
				$this->table_prefix . 'mf_drafts',
				$this->table_prefix . 'mf_push',
			],
		];
	}

	public function update_data()
	{
		$data = [];
		foreach (\modern\forum\core\settings::DEFAULTS as $name => $value)
		{
			$data[] = ['config.add', [$name, $value]];
		}

		return array_merge($data, [
			['config.add', ['mf_captcha_before', '']],
			['config.add', ['mf_push_public', '']],
			['config_text.add', ['mf_push_private', '']],
			['custom', [[$this, 'create_keys']]],
			['module.add', ['acp', 'ACP_CAT_DOT_MODS', 'ACP_MODERN_FORUM']],
			['module.add', ['acp', 'ACP_MODERN_FORUM', [
				'module_basename'	=> '\modern\forum\acp\main_module',
				'modes'				=> ['settings'],
			]]],
		]);
	}

	/** Schlüsselpaar für Push gleich beim Installieren, damit nicht zwei Besucher gleichzeitig je ein eigenes anlegen */
	public function create_keys()
	{
		$text = new \phpbb\config\db_text($this->db, $this->table_prefix . 'config_text');
		(new \modern\forum\core\push($this->config, $text, $this->db, $this->table_prefix . 'mf_push'))->create_keys();
	}
}
