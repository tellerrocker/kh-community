<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\notification;

class reaction extends \phpbb\notification\type\base
{
	const FEATURE = 'mf_reactions';
	const LANG = 'MF_NOTIFY_REACTION';

	public static $notification_option = [
		'lang'	=> 'MF_NOTIFICATION_TYPE_REACTION',
		'group'	=> 'NOTIFICATION_GROUP_POSTING',
	];

	/** @var \phpbb\user_loader */
	protected $user_loader;

	/** @var \phpbb\config\config */
	protected $config;

	public function set_user_loader(\phpbb\user_loader $user_loader)
	{
		$this->user_loader = $user_loader;
	}

	public function set_config(\phpbb\config\config $config)
	{
		$this->config = $config;
	}

	public function get_type()
	{
		return 'modern.forum.notification.type.reaction';
	}

	public function is_available()
	{
		return !empty($this->config[static::FEATURE]);
	}

	public static function get_item_id($data)
	{
		return (int) $data['post_id'];
	}

	public static function get_item_parent_id($data)
	{
		return (int) $data['topic_id'];
	}

	public function find_users_for_notification($data, $options = [])
	{
		return $this->get_authorised_recipients([(int) $data['receiver']], $data['forum_id'], array_merge(['ignore_users' => []], $options));
	}

	public function users_to_query()
	{
		return [$this->get_data('actor')];
	}

	public function get_avatar()
	{
		return $this->user_loader->get_avatar($this->get_data('actor'), false, true);
	}

	public function get_title()
	{
		$name = $this->user_loader->get_username($this->get_data('actor'), 'no_profile');
		$others = (int) $this->get_data('others');
		if ($others > 0)
		{
			$name = $this->language->lang('MF_NAME_AND_OTHERS', $others, $name);
		}
		return $this->language->lang(static::LANG, $name);
	}

	public function get_reference()
	{
		return $this->language->lang('NOTIFICATION_REFERENCE', censor_text($this->get_data('topic_title')));
	}

	public function get_url()
	{
		return append_sid($this->phpbb_root_path . 'viewtopic.' . $this->php_ext, "p={$this->item_id}#p{$this->item_id}");
	}

	public function get_email_template()
	{
		return false;
	}

	public function get_email_template_variables()
	{
		return [];
	}

	public function create_insert_array($data, $pre_create_data = [])
	{
		foreach (['actor', 'others', 'topic_title'] as $name)
		{
			$this->set_data($name, $data[$name]);
		}
		parent::create_insert_array($data, $pre_create_data);
	}
}
