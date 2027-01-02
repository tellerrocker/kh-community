<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum;

class ext extends \phpbb\extension\base
{
	const TYPES = ['mention', 'reaction', 'solved', 'reminder'];
	const CAPTCHA = 'modern.forum.captcha';

	public function is_enableable()
	{
		return PHP_VERSION_ID >= 70400 && extension_loaded('gd') && extension_loaded('openssl') && extension_loaded('curl')
			&& phpbb_version_compare(PHPBB_VERSION, '3.3.6', '>=') && phpbb_version_compare(PHPBB_VERSION, '3.4.0-dev', '<');
	}

	public function enable_step($old_state)
	{
		if ($old_state === false)
		{
			$this->notifications('enable_notifications');
			$config = $this->container->get('config');
			if (!empty($config['mf_spam']))
			{
				$config->set('mf_captcha_before', $config['captcha_plugin']);
				$config->set('captcha_plugin', self::CAPTCHA);
			}
			if (isset($config['mf_index_at']))
			{
				// Was geschrieben wurde, während die Erweiterung aus war, fehlt der Suche
				$config->set('mf_index_at', -1, false);
				$config->set('mf_next', 1, false);
			}
			return 'prepared';
		}
		if ($old_state === 'prepared')
		{
			// Nach einem Austausch der Dateien über die Konsole kennt phpBB sonst nur die alten
			$this->container->get('cache.driver')->purge();
		}
		$this->extension_finder = new \phpbb\finder($this->container->get('filesystem'), $this->container->getParameter('core.root_path'), null, $this->container->getParameter('core.php_ext'));
		return parent::enable_step($old_state === 'prepared' ? false : $old_state);
	}

	public function disable_step($old_state)
	{
		if ($old_state === false)
		{
			$this->notifications('disable_notifications');
			// Ohne diese Erweiterung gäbe es den eingestellten Spamschutz nicht mehr und die Registrierung bräche ab
			$config = $this->container->get('config');
			if ($config['captcha_plugin'] === self::CAPTCHA)
			{
				$config->set('captcha_plugin', $config['mf_captcha_before'] ?: 'core.captcha.plugins.gd');
			}
			return 'prepared';
		}
		return parent::disable_step($old_state === 'prepared' ? false : $old_state);
	}

	public function purge_step($old_state)
	{
		if ($old_state === false)
		{
			$this->notifications('purge_notifications');
			\modern\forum\core\settings::message_images($this->container->get('config'), $this->container->get('dbal.conn'), $this->container->getParameter('tables.extension_groups'), false);
			$this->container->get('dbal.conn')->sql_query('DELETE FROM ' . $this->container->getParameter('tables.user_notifications') . "
				WHERE method = 'notification.method.modern_push' OR " . $this->container->get('dbal.conn')->sql_in_set('item_type', array_map(function ($type) {
					return 'modern.forum.notification.type.' . $type;
				}, self::TYPES)));
			return 'prepared';
		}
		return parent::purge_step($old_state === 'prepared' ? false : $old_state);
	}

	protected function notifications($method)
	{
		$manager = $this->container->get('notification_manager');
		foreach (self::TYPES as $type)
		{
			$manager->$method('modern.forum.notification.type.' . $type);
		}
	}
}
