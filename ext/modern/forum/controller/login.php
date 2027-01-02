<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\controller;

/** Zweiter Schritt der Anmeldung und alles rund um Passkeys */
class login extends base
{
	/** @var \modern\forum\core\security */
	protected $security;

	protected $adm_path;

	public function set_security($security, $adm_path)
	{
		$this->security = $security;
		$this->adm_path = trim($adm_path, './');
	}

	protected function in()
	{
		$in = [];
		foreach (['id', 'client', 'data', 'signature', 'key'] as $name)
		{
			$in[$name] = $this->request->variable($name, '');
		}
		return $in;
	}

	protected function credentials($user_id)
	{
		return (bool) $this->security->passkeys($user_id);
	}

	/** Seite nach richtigem Kennwort */
	public function verify()
	{
		$this->language->add_lang('pages', 'modern/forum');
		$token = $this->request->variable('token', '');
		$pending = $this->security->look('login', $token);
		if (!$pending)
		{
			$this->template->assign_var('MF_ERROR', $this->language->lang('MF_VERIFY_EXPIRED'));
			return $this->page('verify', 'MF_VERIFY', 410);
		}
		$user_id = (int) $pending['user_id'];

		if ($this->sent() === 'verify')
		{
			if ($this->security->check($user_id, $this->request->variable('code', '')))
			{
				return $this->finish($token);
			}
			$this->security->missed($token);
			$this->template->assign_var('MF_ERROR', $this->language->lang($this->security->paused($user_id) ? 'MF_VERIFY_PAUSED' : 'MF_VERIFY_WRONG'));
		}

		$this->template->assign_vars([
			'MF_TOKEN'		=> $token,
			'MF_HAS_CODE'	=> $this->security->has_code($user_id),
			'MF_HAS_PASSKEY'	=> $this->credentials($user_id),
			'MF_PASSKEY'	=> \modern\forum\core\access::json([
				'options'	=> $this->helper->route('modern_forum_passkey', ['step' => 'login-options'], false),
				'login'		=> $this->helper->route('modern_forum_passkey', ['step' => 'login'], false),
				'pending'	=> $token,
			]),
		]);
		return $this->page('verify', 'MF_VERIFY');
	}

	/** @return string Ziel nach erfolgreicher Anmeldung */
	protected function start_session($user_id, array $data)
	{
		$admin = !empty($data['admin']);
		$this->security->passed = true;
		if ($admin)
		{
			// Wie phpBB selbst: neue Sitzung mit Administrationsrecht, die alte verschwindet
			$GLOBALS['SID'] = '?sid=';
			$GLOBALS['_SID'] = $this->user->session_id = '';
		}
		$this->user->session_create($user_id, $admin, !empty($data['autologin']), !empty($data['viewonline']));
		if ($admin)
		{
			$this->db->sql_query('DELETE FROM ' . $this->tables['sessions'] . " WHERE session_id = '" . $this->db->sql_escape($data['old']) . "' AND session_user_id = " . (int) $user_id);
			$GLOBALS['phpbb_log']->add('admin', $user_id, $this->user->ip, 'LOG_ADMIN_AUTH_SUCCESS');
		}

		// Nur Ziele im eigenen Forum: Ordner und Rechnername kommen nie aus der Anfrage
		$wish = parse_url(html_entity_decode((string) ($data['redirect'] ?? ''), ENT_COMPAT, 'UTF-8'));
		$path = $wish ? preg_replace('#^(?:\.{0,2}/)+#', '', (string) ($wish['path'] ?? '')) : '';
		if (isset($wish['host']))
		{
			$base = trim((string) parse_url(generate_board_url(), PHP_URL_PATH), '/');
			$path = $base !== '' && strpos($path, $base . '/') === 0 ? substr($path, strlen($base) + 1) : $path;
		}
		if ($admin)
		{
			$path = $this->adm_path . '/index.' . $this->php_ext;
		}
		else if (!preg_match('#^[\w./%-]+$#', $path) || strpos($path, '..') !== false || strpos($path, '//') !== false)
		{
			$path = 'index.' . $this->php_ext;
		}
		$query = preg_replace('/(^|&)(sid|mode=log(?:in|out))(=[^&]*)?(?=&|$)/', '', (string) ($wish['query'] ?? ''));
		return append_sid(generate_board_url() . '/' . $path, ltrim($query, '&') ?: false, false, $this->user->session_id);
	}

	protected function finish($token)
	{
		$pending = $this->security->redeem('login', $token);
		if (!$pending)
		{
			throw new \phpbb\exception\http_exception(410, 'MF_VERIFY_EXPIRED');
		}
		redirect($this->start_session((int) $pending['user_id'], $pending['data']));
	}

	public function passkey($step)
	{
		$this->language->add_lang('pages', 'modern/forum');
		if ($step === 'register-options' || $step === 'register')
		{
			return $this->register($step);
		}

		$token = $this->request->variable('pending', '');
		$pending = $token !== '' ? $this->security->look('login', $token) : null;
		if (!$this->access->on('passkeys') && !$pending)
		{
			return $this->refuse();
		}
		if ($step === 'login-options')
		{
			return $this->json(['challenge' => $this->security->issue('passkey', $pending ? $pending['user_id'] : 0, [], 300), 'rpId' => \modern\forum\core\security::origin()['host']]);
		}

		$challenge = $this->request->variable('challenge', '');
		$asked = $this->security->redeem('passkey', $challenge);
		if (!$asked || (int) $asked['user_id'] !== ($pending ? (int) $pending['user_id'] : 0))
		{
			return $this->refuse(410, 'MF_VERIFY_EXPIRED');
		}
		$user_id = $this->security->check_passkey($challenge, $this->in(), $pending ? (int) $pending['user_id'] : 0);
		$rows = $user_id ? $this->rows('SELECT user_type FROM ' . $this->tables['users'] . ' WHERE user_id = ' . $user_id) : [];
		if (!$rows || !in_array((int) $rows[0]['user_type'], [USER_NORMAL, USER_FOUNDER], true))
		{
			return $this->refuse(403, 'MF_PASSKEY_UNKNOWN');
		}
		if ($pending && !$this->security->redeem('login', $token))
		{
			return $this->refuse(410, 'MF_VERIFY_EXPIRED');
		}
		$data = $pending ? $pending['data'] : ['autologin' => $this->request->variable('autologin', 0), 'viewonline' => 1, 'redirect' => $this->request->variable('redirect', '', true)];
		return $this->json(['url' => $this->start_session($user_id, $data)]);
	}

	protected function register($step)
	{
		if (!$this->may_write('passkeys') || !$this->confirmed($this->security))
		{
			return $this->refuse();
		}
		if ($step === 'register-options')
		{
			return $this->json([
				'challenge'	=> $this->security->issue('newkey', $this->me(), [], 300),
				'rp'		=> ['id' => \modern\forum\core\security::origin()['host'], 'name' => \modern\forum\core\access::plain($this->config['sitename'])],
				// Keine Klarnamen-Kennung, sondern ein stabiler Zufallswert je Konto
				'user'		=> ['id' => \modern\forum\core\security::encode(substr(hash('sha256', 'passkey' . $this->me() . $this->user->data['user_regdate'], true), 0, 24)), 'name' => \modern\forum\core\access::plain($this->user->data['username'])],
			]);
		}
		$challenge = $this->request->variable('challenge', '');
		$asked = $this->security->redeem('newkey', $challenge);
		$name = truncate_string(trim($this->request->variable('name', '', true)), 50) ?: \modern\forum\core\devices::describe($this->user->browser);
		$first = !$this->security->has_factor($this->me());
		if (!$asked || (int) $asked['user_id'] !== $this->me() || !$this->security->add_passkey($this->me(), $name, $challenge, $this->in()))
		{
			return $this->refuse(400, 'MF_PASSKEY_FAILED');
		}
		return $this->json(['codes' => $first || !$this->security->recovery_left($this->me()) ? $this->security->new_recovery($this->me()) : []]);
	}
}
