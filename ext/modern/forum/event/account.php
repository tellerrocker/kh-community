<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\event;

use modern\forum\core\access;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/** Anmeldung: zweiter Faktor, Passkey-Knopf, Geräte, Pflicht fürs Team */
class account implements EventSubscriberInterface
{
	protected $access;
	protected $auth;
	protected $config;
	protected $db;
	protected $devices;
	protected $helper;
	protected $language;
	protected $request;
	protected $security;
	protected $template;
	protected $user;
	protected $tables;
	protected $php_ext;

	protected $known_browser = false;
	protected $new_key = '';
	protected $forced = false;

	public function __construct(access $access, \phpbb\auth\auth $auth, \phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, \modern\forum\core\devices $devices, \phpbb\controller\helper $helper, \phpbb\language\language $language, \phpbb\request\request_interface $request, \modern\forum\core\security $security, \phpbb\template\template $template, \phpbb\user $user, array $tables, $php_ext)
	{
		$this->access = $access;
		$this->auth = $auth;
		$this->config = $config;
		$this->db = $db;
		$this->devices = $devices;
		$this->helper = $helper;
		$this->language = $language;
		$this->request = $request;
		$this->security = $security;
		$this->template = $template;
		$this->user = $user;
		$this->tables = $tables;
		$this->php_ext = $php_ext;
	}

	public static function getSubscribedEvents()
	{
		return [
			'core.auth_login_session_create_before'	=> ['password_ok', -50],
			'core.set_login_key'					=> 'login_key',
			'core.session_create_after'				=> 'session_created',
			'core.login_box_modify_template_data'	=> 'login_page',
			'core.user_setup_after'					=> 'require_factor',
			'core.page_header_after'				=> ['page_header', 5],
		];
	}

	protected function guarded($user_id)
	{
		return !$this->security->passed && $user_id != ANONYMOUS && $this->security->enabled() && $this->security->has_factor($user_id);
	}

	protected function ask($user_id, array $data)
	{
		$data['redirect'] = $this->request->variable('redirect', '', true);
		redirect($this->helper->route('modern_forum_verify', ['token' => $this->security->issue('login', $user_id, $data, 600)], false));
	}

	/** Kennwort stimmt, es gibt noch keine Sitzung: jetzt nach dem zweiten Faktor fragen */
	public function password_ok($event)
	{
		$login = $event['login'];
		if ($login['status'] != LOGIN_SUCCESS || !$this->guarded($login['user_row']['user_id']))
		{
			return;
		}
		$user_id = (int) $login['user_row']['user_id'];
		if (PHP_SAPI !== 'cli' && ($this->request->is_set_post('login') || strpos($this->user->page['page_name'], 'user/oauth') !== false || $this->request->is_set('oauth_service')))
		{
			$this->ask($user_id, [
				'admin'			=> (int) $event['admin'],
				'autologin'		=> (int) $event['autologin'],
				'viewonline'	=> $event['admin'] ? (int) $this->user->data['session_viewonline'] : (int) !$this->request->is_set_post('viewonline'),
				'old'			=> $event['admin'] ? $this->user->session_id : '',
			]);
		}
		// Feeds und fremde Programme melden sich nur mit Kennwort an und können nicht nachfragen
		$event['login'] = ['status' => LOGIN_ERROR_EXTERNAL_AUTH, 'error_msg' => 'MF_2FA_NEEDED', 'user_row' => ['user_id' => ANONYMOUS]];
	}

	public function login_key($event)
	{
		// Ein gültiger alter Schlüssel heißt: Dieser Browser hat sich früher schon vollständig ausgewiesen
		$this->known_browser = (bool) $event['key'];
		$this->new_key = (string) $event['sql_ary']['key_id'];
	}

	/** Hier entsteht jede Sitzung, auch die aus dem Verknüpfen fremder Konten und aus anderen Erweiterungen */
	public function session_created()
	{
		// Nicht $event['session_data']: Bei der ersten Anmeldung eines Kontos steht dort etwas anderes als die Sitzung
		$session = $this->user->data;
		$user_id = (int) $session['session_user_id'];
		if ($user_id == ANONYMOUS || !empty($this->user->data['is_bot']) || empty($session['session_id']) || PHP_SAPI === 'cli')
		{
			return;
		}
		if (!$this->known_browser && $this->guarded($user_id))
		{
			$this->db->sql_query('DELETE FROM ' . $this->tables['sessions'] . " WHERE session_id = '" . $this->db->sql_escape($session['session_id']) . "'");
			if ($this->new_key)
			{
				$this->db->sql_query('DELETE FROM ' . $this->tables['sessions_keys'] . ' WHERE user_id = ' . $user_id . " AND key_id = '" . $this->db->sql_escape($this->new_key) . "'");
			}
			foreach (['u', 'k', 'sid'] as $name)
			{
				$this->user->set_cookie($name, '', time() - 31536000);
			}
			$GLOBALS['SID'] = '?sid=';
			$GLOBALS['_SID'] = $this->user->session_id = '';
			$this->ask($user_id, ['admin' => 0, 'autologin' => (int) $session['session_autologin'], 'viewonline' => (int) $session['session_viewonline'], 'old' => '']);
		}
		if ($this->access->on('devices'))
		{
			$this->devices->seen($session, $this->new_key);
		}
	}

	public function login_page($event)
	{
		if ($this->access->on('passkeys') && !$event['admin'])
		{
			$this->template->assign_vars([
				'MF_PASSKEY_LOGIN'	=> access::json(['options' => $this->helper->route('modern_forum_passkey', ['step' => 'login-options'], false), 'login' => $this->helper->route('modern_forum_passkey', ['step' => 'login'], false), 'redirect' => html_entity_decode((string) $event['redirect'], ENT_COMPAT, 'UTF-8')]),
			]);
		}
	}

	/** Team ohne zweiten Faktor kommt nur noch auf die Seite, auf der man ihn einrichtet */
	public function require_factor()
	{
		$force = (int) $this->config['mf_2fa_force'];
		if (!$force || !$this->access->member() || !$this->security->enabled() || defined('IN_CRON') || PHP_SAPI === 'cli')
		{
			return;
		}
		if (!$this->auth->acl_get('a_') && !($force > 1 && $this->auth->acl_getf_global('m_')))
		{
			return;
		}
		if ($this->security->has_factor($this->user->data['user_id']))
		{
			return;
		}
		$this->forced = true;
		$page = $this->user->page['page_dir'] . '/' . $this->user->page['page_name'];
		if (preg_match('#/mf/|/api/|cron\.#', $page) || ($this->user->page['page_name'] === 'ucp.' . $this->php_ext && in_array($this->request->variable('mode', ''), ['logout', 'terms', 'privacy'], true)))
		{
			return;
		}
		redirect($this->helper->route('modern_forum_account', ['tab' => 'security'], false));
	}

	public function page_header()
	{
		$delete = (int) ($this->user->data['mf_delete_time'] ?? 0);
		$this->template->assign_vars([
			'U_MF_ACCOUNT'		=> $this->access->member() ? $this->helper->route('modern_forum_account', ['tab' => 'security']) : '',
			'MF_FORCED'			=> $this->forced,
			'MF_DELETE_DATE'	=> $delete && $this->access->member() ? $this->user->format_date($delete, 'd.m.Y', true) : '',
			'U_MF_DATA'			=> $this->helper->route('modern_forum_account', ['tab' => 'data']),
		]);
	}
}
