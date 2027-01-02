<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\migrations;

class v200 extends \phpbb\db\migration\migration
{
	public static function depends_on()
	{
		return ['\modern\forum\migrations\install'];
	}

	public function effectively_installed()
	{
		return $this->db_tools->sql_table_exists($this->table_prefix . 'mf_security');
	}

	protected function tables()
	{
		return [
			// Anmeldung
			'security'	=> [
				'COLUMNS'		=> [
					'user_id'		=> ['UINT', 0],
					'totp_secret'	=> ['VCHAR:64', ''],
					'totp_step'		=> ['BINT', 0],
					'recovery'		=> ['TEXT', ''],
					'fails'			=> ['UINT', 0],
					'fail_time'		=> ['TIMESTAMP', 0],
				],
				'PRIMARY_KEY'	=> 'user_id',
			],
			'passkeys'	=> [
				'COLUMNS'		=> [
					'passkey_id'	=> ['UINT', null, 'auto_increment'],
					'user_id'		=> ['UINT', 0],
					'credential_hash'	=> ['VCHAR:64', ''],
					'public_key'	=> ['TEXT', ''],
					'sign_count'	=> ['BINT', 0],
					'passkey_name'	=> ['VCHAR_UNI:60', ''],
					'created'		=> ['TIMESTAMP', 0],
					'used'			=> ['TIMESTAMP', 0],
				],
				'PRIMARY_KEY'	=> 'passkey_id',
				'KEYS'			=> ['user_id' => ['INDEX', 'user_id'], 'cred' => ['UNIQUE', 'credential_hash']],
			],
			'tokens'	=> [
				'COLUMNS'		=> [
					'token_hash'	=> ['VCHAR:64', ''],
					'kind'			=> ['VCHAR:20', ''],
					'user_id'		=> ['UINT', 0],
					'token_data'	=> ['TEXT', ''],
					'tries'			=> ['UINT', 0],
					'expires'		=> ['TIMESTAMP', 0],
				],
				'PRIMARY_KEY'	=> 'token_hash',
				'KEYS'			=> ['expires' => ['INDEX', 'expires']],
			],
			'devices'	=> [
				'COLUMNS'		=> [
					'device_id'		=> ['UINT', null, 'auto_increment'],
					'user_id'		=> ['UINT', 0],
					'device_hash'	=> ['VCHAR:64', ''],
					'session_id'	=> ['CHAR:32', ''],
					'key_id'		=> ['CHAR:32', ''],
					'browser'		=> ['VCHAR:150', ''],
					'ip'			=> ['VCHAR:40', ''],
					'first_seen'	=> ['TIMESTAMP', 0],
					'last_seen'		=> ['TIMESTAMP', 0],
				],
				'PRIMARY_KEY'	=> 'device_id',
				'KEYS'			=> ['dev' => ['INDEX', ['user_id', 'device_hash']]],
			],
			// Moderation
			'revisions'	=> [
				'COLUMNS'		=> [
					'revision_id'	=> ['UINT', null, 'auto_increment'],
					'post_id'		=> ['UINT', 0],
					'user_id'		=> ['UINT', 0],
					'revision_time'	=> ['TIMESTAMP', 0],
					'post_subject'	=> ['STEXT_UNI', ''],
					'post_text'		=> ['MTEXT_UNI', ''],
				],
				'PRIMARY_KEY'	=> 'revision_id',
				'KEYS'			=> ['post_id' => ['INDEX', 'post_id']],
			],
			'snippets'	=> [
				'COLUMNS'		=> [
					'snippet_id'	=> ['UINT', null, 'auto_increment'],
					'snippet_title'	=> ['VCHAR_UNI:100', ''],
					'snippet_text'	=> ['MTEXT_UNI', ''],
				],
				'PRIMARY_KEY'	=> 'snippet_id',
			],
			// Themen
			'tags'		=> [
				'COLUMNS'		=> [
					'tag_id'		=> ['UINT', null, 'auto_increment'],
					'tag_name'		=> ['VCHAR_UNI:40', ''],
					'tag_clean'		=> ['VCHAR:160', ''],
				],
				'PRIMARY_KEY'	=> 'tag_id',
				'KEYS'			=> ['clean' => ['UNIQUE', 'tag_clean']],
			],
			'topic_tags'	=> [
				'COLUMNS'		=> [
					'topic_id'		=> ['UINT', 0],
					'tag_id'		=> ['UINT', 0],
				],
				'PRIMARY_KEY'	=> ['topic_id', 'tag_id'],
				'KEYS'			=> ['tag_id' => ['INDEX', 'tag_id']],
			],
			'muted'		=> [
				'COLUMNS'		=> [
					'user_id'		=> ['UINT', 0],
					'topic_id'		=> ['UINT', 0],
				],
				'PRIMARY_KEY'	=> ['user_id', 'topic_id'],
				'KEYS'			=> ['topic_id' => ['INDEX', 'topic_id']],
			],
			'saved'		=> [
				'COLUMNS'		=> [
					'user_id'		=> ['UINT', 0],
					'post_id'		=> ['UINT', 0],
					'topic_id'		=> ['UINT', 0],
					'note'			=> ['VCHAR_UNI:255', ''],
					'remind_time'	=> ['TIMESTAMP', 0],
					'saved_time'	=> ['TIMESTAMP', 0],
				],
				'PRIMARY_KEY'	=> ['user_id', 'post_id'],
				'KEYS'			=> ['post_id' => ['INDEX', 'post_id'], 'remind' => ['INDEX', 'remind_time']],
			],
			'scheduled'	=> [
				'COLUMNS'		=> [
					'scheduled_id'	=> ['UINT', null, 'auto_increment'],
					'user_id'		=> ['UINT', 0],
					'forum_id'		=> ['UINT', 0],
					'title'			=> ['STEXT_UNI', ''],
					'post_data'		=> ['MTEXT', ''],
					'publish_time'	=> ['TIMESTAMP', 0],
					'problem'		=> ['VCHAR:50', ''],
				],
				'PRIMARY_KEY'	=> 'scheduled_id',
				'KEYS'			=> ['publish' => ['INDEX', 'publish_time'], 'user_id' => ['INDEX', 'user_id']],
			],
			// Schnittstelle
			'api_keys'	=> [
				'COLUMNS'		=> [
					'key_id'		=> ['UINT', null, 'auto_increment'],
					'user_id'		=> ['UINT', 0],
					'key_name'		=> ['VCHAR_UNI:60', ''],
					'key_hash'		=> ['VCHAR:64', ''],
					'can_write'		=> ['BOOL', 0],
					'created'		=> ['TIMESTAMP', 0],
					'used'			=> ['TIMESTAMP', 0],
					'window_start'	=> ['TIMESTAMP', 0],
					'window_count'	=> ['UINT', 0],
				],
				'PRIMARY_KEY'	=> 'key_id',
				'KEYS'			=> ['hash' => ['UNIQUE', 'key_hash'], 'user_id' => ['INDEX', 'user_id']],
			],
			'webhooks'	=> [
				'COLUMNS'		=> [
					'webhook_id'	=> ['UINT', null, 'auto_increment'],
					'url'			=> ['TEXT', ''],
					'format'		=> ['VCHAR:10', ''],
					'events'		=> ['VCHAR:255', ''],
					'secret'		=> ['VCHAR:64', ''],
					'internal'		=> ['BOOL', 0],
					'last_status'	=> ['VCHAR:100', ''],
					'last_time'		=> ['TIMESTAMP', 0],
				],
				'PRIMARY_KEY'	=> 'webhook_id',
			],
			'jobs'		=> [
				'COLUMNS'		=> [
					'job_id'		=> ['UINT', null, 'auto_increment'],
					'webhook_id'	=> ['UINT', 0],
					'payload'		=> ['MTEXT', ''],
					'tries'			=> ['UINT', 0],
					'next_time'		=> ['TIMESTAMP', 0],
				],
				'PRIMARY_KEY'	=> 'job_id',
				'KEYS'			=> ['next' => ['INDEX', 'next_time']],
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
			'add_columns'	=> [
				$this->table_prefix . 'users'	=> [
					'mf_digest'			=> ['TINT:3', 0],
					'mf_digest_time'	=> ['TIMESTAMP', 0],
					'mf_delete_time'	=> ['TIMESTAMP', 0],
				],
			],
		];
	}

	public function revert_schema()
	{
		return [
			'drop_columns'	=> [$this->table_prefix . 'users' => ['mf_digest', 'mf_digest_time', 'mf_delete_time']],
			'drop_tables'	=> array_map(function ($name) { return $this->table_prefix . 'mf_' . $name; }, array_keys($this->tables())),
		];
	}

	public function update_data()
	{
		$data = [];
		foreach (\modern\forum\core\settings::DEFAULTS_2 as $name => $value)
		{
			$data[] = ['config.add', [$name, $value]];
		}
		foreach (['github', 'microsoft', 'apple'] as $service)
		{
			$data[] = ['config.add', ['auth_oauth_' . $service . '_key', '']];
			$data[] = ['config.add', ['auth_oauth_' . $service . '_secret', '']];
		}
		return array_merge($data, [
			// Nächste fällige Hintergrundarbeit, letzter Tageslauf, letzter Blick ins Postfach
			['config.add', ['mf_next', 1, true]],
			['config.add', ['mf_daily', 0, true]],
			['config.add', ['mf_inbox_time', 0, true]],
			['config_text.add', ['mf_secret', bin2hex(random_bytes(32))]],
			['module.add', ['acp', 'ACP_MODERN_FORUM', [
				'module_basename'	=> '\modern\forum\acp\main_module',
				'modes'				=> ['account', 'mail', 'team', 'topics', 'privacy', 'api'],
			]]],
		]);
	}
}
