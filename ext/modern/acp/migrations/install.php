<?php
namespace modern\acp\migrations;

class install extends \phpbb\db\migration\migration
{
	public function effectively_installed()
	{
		return isset($this->config['modern_acp_accent']);
	}

	public static function depends_on()
	{
		return ['\phpbb\db\migration\data\v330\v330'];
	}

	public function update_data()
	{
		return [['config.add', ['modern_acp_accent', '#0b6e4f']]];
	}
}
