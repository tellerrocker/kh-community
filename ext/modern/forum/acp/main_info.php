<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\acp;

class main_info
{
	public function module()
	{
		$modes = [];
		foreach (['settings', 'account', 'mail', 'team', 'topics', 'talks', 'privacy', 'api'] as $mode)
		{
			$modes[$mode] = ['title' => 'ACP_MODERN_FORUM_' . strtoupper($mode), 'auth' => 'ext_modern/forum && acl_a_board', 'cat' => ['ACP_MODERN_FORUM']];
		}
		return [
			'filename'	=> '\modern\forum\acp\main_module',
			'title'		=> 'ACP_MODERN_FORUM',
			'modes'		=> $modes,
		];
	}
}
