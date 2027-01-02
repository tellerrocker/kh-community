<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\acp;

class main_module
{
	public $u_action;
	public $tpl_name = 'modern_forum';
	public $page_title = 'ACP_MODERN_FORUM_SETTINGS';

	public function main($id, $mode)
	{
		global $phpbb_container;

		$this->page_title = 'ACP_MODERN_FORUM_' . strtoupper($mode);
		$phpbb_container->get('modern.forum.controller.admin')->settings($mode, $this->u_action);
	}
}
