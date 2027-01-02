<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\acp;

class main_info
{
	public function module()
	{
		return [
			'filename'	=> '\modern\forum\acp\main_module',
			'title'		=> 'ACP_MODERN_FORUM',
			'modes'		=> [
				'settings'	=> ['title' => 'ACP_MODERN_FORUM_SETTINGS', 'auth' => 'ext_modern/forum && acl_a_board', 'cat' => ['ACP_MODERN_FORUM']],
			],
		];
	}
}
