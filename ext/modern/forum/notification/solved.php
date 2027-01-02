<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\notification;

class solved extends reaction
{
	const FEATURE = 'mf_solved';
	const LANG = 'MF_NOTIFY_SOLVED';

	public static $notification_option = [
		'lang'	=> 'MF_NOTIFICATION_TYPE_SOLVED',
		'group'	=> 'NOTIFICATION_GROUP_POSTING',
	];

	public function get_type()
	{
		return 'modern.forum.notification.type.solved';
	}
}
