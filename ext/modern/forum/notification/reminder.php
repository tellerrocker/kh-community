<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\notification;

/** Erinnerung an einen gemerkten Beitrag */
class reminder extends reaction
{
	const FEATURE = 'mf_saved';
	const LANG = 'MF_NOTIFY_REMINDER';

	public static $notification_option = [
		'lang'	=> 'MF_NOTIFICATION_TYPE_REMINDER',
		'group'	=> 'NOTIFICATION_GROUP_MISCELLANEOUS',
	];

	public function get_type()
	{
		return 'modern.forum.notification.type.reminder';
	}

	public function get_title()
	{
		return $this->language->lang(self::LANG);
	}

	public function get_reference()
	{
		$note = $this->get_data('note');
		return parent::get_reference() . ($note ? ' ' . $note : '');
	}

	public function create_insert_array($data, $pre_create_data = [])
	{
		$this->set_data('note', $data['note']);
		parent::create_insert_array($data, $pre_create_data);
	}
}
