<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\notification;

/** Verhält sich wie phpBBs Benachrichtigung über Zitate, nur mit anderen Empfängern */
class mention extends \phpbb\notification\type\quote
{
	protected $language_key = 'MF_NOTIFY_MENTION';

	public static $notification_option = [
		'lang'	=> 'MF_NOTIFICATION_TYPE_MENTION',
		'group'	=> 'NOTIFICATION_GROUP_POSTING',
	];

	public function get_type()
	{
		return 'modern.forum.notification.type.mention';
	}

	public function is_available()
	{
		return !empty($this->config['mf_mentions']);
	}

	public function find_users_for_notification($post, $options = [])
	{
		$users = array_diff(\modern\forum\core\mentions::ids($post['post_text']), [(int) $post['poster_id']]);
		return $users ? $this->get_authorised_recipients($users, $post['forum_id'], array_merge(['ignore_users' => []], $options), true) : [];
	}

	public function get_email_template()
	{
		return '@modern_forum/mention';
	}
}
