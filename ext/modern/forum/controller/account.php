<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\controller;

use modern\forum\core\access;
use modern\forum\core\security;

/** „Mein Konto“: Sicherheit, E-Mail, Merkliste, Geplantes, eigene Daten, Schlüssel */
class account extends base
{
	protected $actor;
	protected $devices;
	protected $mailer;
	protected $passwords;
	protected $privacy;
	protected $security;
	protected $worker;

	public function set_tools($actor, $devices, $mailer, $passwords, $privacy, $security, $worker)
	{
		$this->actor = $actor;
		$this->devices = $devices;
		$this->mailer = $mailer;
		$this->passwords = $passwords;
		$this->privacy = $privacy;
		$this->security = $security;
		$this->worker = $worker;
	}

	protected function tabs()
	{
		return array_filter([
			'security'	=> true,
			'mail'		=> $this->config['mf_digest'] && $this->config['email_enable'],
			'saved'		=> $this->access->on('saved'),
			'scheduled'	=> $this->access->on('schedule'),
			'data'		=> $this->access->on('export') || $this->access->on('selfdelete'),
			'keys'		=> $this->access->on('api') && ($this->access->on('api_all') || $this->auth->acl_get('a_')),
		]);
	}

	public function main($tab)
	{
		$this->language->add_lang('pages', 'modern/forum');
		$this->need_login();
		$tabs = $this->tabs();
		if (!isset($tabs[$tab]))
		{
			throw new \phpbb\exception\http_exception(404, 'MF_OFF');
		}
		$action = $this->sent();
		$this->$tab($action);
		foreach (array_keys($tabs) as $name)
		{
			$this->template->assign_block_vars('mf_tabs', ['TITLE' => $this->language->lang('MF_TAB_' . strtoupper($name)), 'URL' => $this->helper->route('modern_forum_account', ['tab' => $name]), 'ON' => $name === $tab]);
		}
		$this->template->assign_var('MF_TAB', $tab);
		return $this->page('account', 'MF_ACCOUNT');
	}

	protected function done($tab, $message = '')
	{
		$this->back('modern_forum_account', ['tab' => $tab] + ($message ? ['ok' => $message] : []));
	}

	/** Bestätigt das Kennwort für 15 Minuten */
	protected function confirm()
	{
		if ($this->security->paused($this->me()) || !$this->passwords->check($this->request->untrimmed_variable('password', '', true), $this->user->data['user_password'], $this->user->data))
		{
			$this->security->wrong_password($this->me());
			$this->template->assign_var('MF_ERROR', $this->language->lang($this->security->paused($this->me()) ? 'MF_VERIFY_PAUSED' : 'MF_WRONG_PASSWORD'));
			return false;
		}
		$this->user->set_cookie('mf_sudo', $this->security->issue('sudo', $this->me(), [], 900), time() + 900);
		return true;
	}

	protected function security($action)
	{
		$me = $this->me();
		if ($action === 'confirm' && $this->confirm())
		{
			$this->done('security');
		}
		if ($action === 'device-out')
		{
			$this->devices->sign_out($me, $this->request->variable('id', 0));
			$this->done('security', 'device');
		}
		$open = $this->confirmed($this->security);
		if ($open && $action)
		{
			switch ($action)
			{
				case 'devices-out':
					$this->devices->sign_out_others($me, $this->user->session_id);
					$this->done('security', 'devices');
				break;

				case 'code-on':
					$setup = $this->security->look('totp', $this->request->variable('setup', ''));
					$first = !$this->security->has_factor($me);
					if ($this->access->on('2fa') && $setup && (int) $setup['user_id'] === $me && $this->security->enable_code($me, $setup['data']['secret'], $this->request->variable('code', '')))
					{
						$this->security->redeem('totp', $this->request->variable('setup', ''));
						$this->show_codes($first || !$this->security->recovery_left($me) ? $this->security->new_recovery($me) : []);
					}
					else
					{
						$this->template->assign_var('MF_ERROR', $this->language->lang('MF_VERIFY_WRONG'));
					}
				break;

				case 'code-off':
					$this->security->disable_code($me);
					$this->done('security', 'off');
				break;

				case 'passkey-off':
					$this->security->remove_passkey($me, $this->request->variable('id', 0));
					$this->done('security', 'off');
				break;

				case 'recovery':
					if ($this->security->has_factor($me))
					{
						$this->show_codes($this->security->new_recovery($me));
					}
				break;
			}
		}

		$code = $this->security->has_code($me);
		if ($open && !$code && $this->access->on('2fa') && ($this->request->variable('setup', '') !== '' || $action === 'code-start'))
		{
			$old = $this->security->look('totp', $this->request->variable('setup', ''));
			$secret = $old && (int) $old['user_id'] === $me ? $old['data']['secret'] : security::new_secret();
			$name = access::plain($this->config['sitename']);
			$this->template->assign_vars([
				'MF_SETUP'	=> $old ? $this->request->variable('setup', '') : $this->security->issue('totp', $me, ['secret' => $secret], 900),
				'MF_SECRET'	=> trim(chunk_split($secret, 4, ' ')),
				'MF_OTPAUTH'	=> 'otpauth://totp/' . rawurlencode(str_replace(':', ' ', $name) . ':' . access::plain($this->user->data['username'])) . '?secret=' . $secret . '&amp;issuer=' . rawurlencode(str_replace(':', ' ', $name)),
			]);
		}

		$passkeys = $this->security->passkeys($me);
		foreach ($passkeys as $row)
		{
			$this->template->assign_block_vars('passkeys', ['ID' => $row['passkey_id'], 'NAME' => $row['passkey_name'], 'CREATED' => $this->user->format_date($row['created'], 'd.m.Y', true), 'USED' => $row['used'] ? $this->user->format_date($row['used']) : '']);
		}
		if ($this->access->on('devices'))
		{
			foreach ($this->devices->listing($me) as $row)
			{
				$here = $row['session_id'] === $this->user->session_id;
				if ($row['session_time'] || $row['key_id'] !== '')
				{
					$this->template->assign_block_vars('devices', ['ID' => $row['device_id'], 'NAME' => htmlspecialchars(\modern\forum\core\devices::describe(html_entity_decode($row['browser'], ENT_QUOTES, 'UTF-8')), ENT_COMPAT, 'UTF-8'), 'IP' => $row['ip'], 'SEEN' => $this->user->format_date($row['last_seen']), 'HERE' => $here]);
				}
			}
		}
		$ok = $this->request->variable('ok', '');
		$this->template->assign_vars([
			'MF_CONFIRMED'		=> $open,
			'MF_2FA'			=> $this->access->on('2fa') || $code,
			'MF_HAS_CODE'		=> $code,
			'MF_PASSKEYS_ON'	=> $this->access->on('passkeys'),
			'MF_PROTECTED'		=> $code || $passkeys,
			'MF_RECOVERY_LEFT'	=> $this->security->recovery_left($me),
			'MF_NOTICE'			=> in_array($ok, ['device', 'devices', 'off'], true) ? $this->language->lang('MF_DONE_' . strtoupper($ok)) : '',
			'MF_CODES_TEXT'		=> access::json(array_map(function ($key) { return html_entity_decode($this->language->lang($key), ENT_QUOTES, 'UTF-8'); }, ['title' => 'MF_RECOVERY', 'text' => 'MF_RECOVERY_SHOW', 'copy' => 'MF_COPY', 'copied' => 'MF_COPIED', 'save' => 'MF_RECOVERY_SAVE'])),
			'MF_REGISTER'		=> access::json([
				'options'	=> $this->helper->route('modern_forum_passkey', ['step' => 'register-options'], false),
				'register'	=> $this->helper->route('modern_forum_passkey', ['step' => 'register'], false),
			]),
		]);
	}

	protected function show_codes(array $codes)
	{
		foreach ($codes as $code)
		{
			$this->template->assign_block_vars('codes', ['CODE' => $code]);
		}
		$this->template->assign_var('MF_NOTICE', $this->language->lang('MF_PROTECTED_NOW'));
	}

	protected function mail($action)
	{
		if ($action === 'digest')
		{
			$days = $this->request->variable('digest', 0);
			$days = in_array($days, [0, 1, 7], true) ? $days : 0;
			$this->db->sql_query('UPDATE ' . $this->tables['users'] . ' SET mf_digest = ' . $days . ', mf_digest_time = ' . time() . ' WHERE user_id = ' . $this->me());
			if ($days)
			{
				\modern\forum\core\webhooks::wake($this->config, time() + 86400 * $days);
			}
			$this->done('mail', 'saved');
		}
		$this->template->assign_vars([
			'MF_DIGEST_DAYS'	=> (int) $this->user->data['mf_digest'],
			'MF_NOTICE'			=> $this->request->variable('ok', '') === 'saved' ? $this->language->lang('MF_DONE_SAVED') : '',
			'U_MF_NOTIFY'		=> append_sid($this->root_path . 'ucp.' . $this->php_ext, 'i=ucp_notifications&amp;mode=notification_options'),
		]);
	}

	protected function saved($action)
	{
		if ($action === 'forget')
		{
			$this->db->sql_query('DELETE FROM ' . $this->tables['saved'] . ' WHERE user_id = ' . $this->me() . ' AND post_id = ' . $this->request->variable('id', 0));
			$this->done('saved');
		}
		$rows = $this->rows('SELECT s.*, p.forum_id, p.post_visibility, p.poster_id, p.post_text, p.post_username, t.topic_title, u.username, u.user_colour
			FROM ' . $this->tables['saved'] . ' s, ' . $this->tables['posts'] . ' p, ' . $this->tables['topics'] . ' t, ' . $this->tables['users'] . ' u
			WHERE s.user_id = ' . $this->me() . ' AND p.post_id = s.post_id AND t.topic_id = p.topic_id AND u.user_id = p.poster_id
			ORDER BY s.saved_time DESC', 200);
		foreach ($rows as $row)
		{
			$readable = $row['post_visibility'] == ITEM_APPROVED && $this->access->can_read($row['forum_id']);
			$this->template->assign_block_vars('items', [
				'ID'		=> $row['post_id'],
				'TITLE'		=> $readable ? censor_text($row['topic_title']) : $this->language->lang('MF_GONE'),
				'URL'		=> $readable ? append_sid($this->root_path . 'viewtopic.' . $this->php_ext, 'p=' . $row['post_id']) . '#p' . $row['post_id'] : '',
				'TEXT'		=> $readable ? htmlspecialchars($this->access->excerpt($row['post_text'], 200), ENT_COMPAT, 'UTF-8') : '',
				'AUTHOR'	=> $readable ? get_username_string('full', $row['poster_id'], $row['username'], $row['user_colour'], $row['post_username']) : '',
				'NOTE'		=> $row['note'],
				'REMIND'	=> $row['remind_time'] ? $this->user->format_date($row['remind_time'], false, true) : '',
			]);
		}
	}

	protected function scheduled($action)
	{
		$id = $this->request->variable('id', 0);
		$own = $id ? $this->rows('SELECT * FROM ' . $this->tables['scheduled'] . ' WHERE scheduled_id = ' . $id . ' AND user_id = ' . $this->me(), 1) : [];
		if ($own && $action === 'discard')
		{
			$this->db->sql_query('DELETE FROM ' . $this->tables['scheduled'] . ' WHERE scheduled_id = ' . $id);
			$this->done('scheduled');
		}
		if ($own && $action === 'now')
		{
			$done = $this->worker->publish_one($own[0]);
			if ($done)
			{
				redirect(append_sid($this->root_path . 'viewtopic.' . $this->php_ext, 't=' . $done['topic_id'], false));
			}
			$this->done('scheduled');
		}
		foreach ($this->rows('SELECT s.*, f.forum_name FROM ' . $this->tables['scheduled'] . ' s, ' . $this->tables['forums'] . ' f WHERE s.user_id = ' . $this->me() . ' AND f.forum_id = s.forum_id ORDER BY s.publish_time') as $row)
		{
			$data = json_decode($row['post_data'], true);
			$this->template->assign_block_vars('items', [
				'ID'		=> $row['scheduled_id'],
				'TITLE'		=> $row['title'],
				'FORUM'		=> $row['forum_name'],
				'TIME'		=> $this->user->format_date($row['publish_time'], false, true),
				'TEXT'		=> htmlspecialchars($this->access->excerpt($data['data']['message'], 240), ENT_COMPAT, 'UTF-8'),
				'PROBLEM'	=> $row['problem'] ? $this->language->lang($row['problem']) : '',
			]);
		}
	}

	protected function data($action)
	{
		$me = $this->me();
		if ($action === 'keep')
		{
			$this->privacy->cancel_deletion($me);
			$this->done('data', 'kept');
		}
		$team = $this->auth->acl_get('a_') || $this->user->data['user_type'] == USER_FOUNDER;
		if (in_array($action, ['export', 'delete'], true) && ($this->user->data['user_password'] === '' || $this->confirm()))
		{
			if ($action === 'export' && $this->access->on('export'))
			{
				$this->send_export($me);
			}
			if ($action === 'delete' && $this->access->on('selfdelete') && !$team && $this->request->variable('sure', 0))
			{
				$time = $this->privacy->plan_deletion($me);
				$this->tell_deletion($time);
				$this->done('data', 'planned');
			}
			if ($action === 'delete' && !$this->request->variable('sure', 0))
			{
				$this->template->assign_var('MF_ERROR', $this->language->lang('MF_DELETE_SURE_MISSING'));
			}
		}
		$ok = $this->request->variable('ok', '');
		$this->template->assign_vars([
			'MF_CAN_EXPORT'	=> $this->access->on('export'),
			'MF_CAN_DELETE'	=> $this->access->on('selfdelete'),
			'MF_IS_TEAM'	=> $team,
			'MF_HAS_PASSWORD'	=> $this->user->data['user_password'] !== '',
			'MF_DELETE_DAYS'	=> (int) $this->config['mf_selfdelete_days'],
			'MF_NOTICE'		=> in_array($ok, ['kept', 'planned'], true) ? $this->language->lang('MF_DONE_' . strtoupper($ok)) : '',
		]);
	}

	protected function send_export($user_id)
	{
		while (ob_get_level())
		{
			ob_end_clean();
		}
		header('Content-Type: application/json; charset=UTF-8');
		header('Content-Disposition: attachment; filename="' . date('Y-m-d') . '-forum-' . $user_id . '.json"');
		header('Cache-Control: private, no-store');
		header('X-Content-Type-Options: nosniff');
		$this->privacy->export($user_id, function ($text) { echo $text; });
		garbage_collection();
		exit_handler();
	}

	protected function tell_deletion($time)
	{
		if (!$this->config['email_enable'])
		{
			return;
		}
		if (!class_exists('messenger'))
		{
			include $this->root_path . 'includes/functions_messenger.' . $this->php_ext;
		}
		$messenger = new \messenger(false);
		$messenger->template('@modern_forum/deletion', $this->user->data['user_lang']);
		$messenger->to($this->user->data['user_email'], access::plain($this->user->data['username']));
		$messenger->assign_vars(['USERNAME' => access::plain($this->user->data['username']), 'DATE' => $this->user->format_date($time, 'd.m.Y', true), 'U_KEEP' => generate_board_url() . '/app.' . $this->php_ext . '/mf/account/data']);
		$messenger->send(NOTIFY_EMAIL);
	}

	protected function keys($action)
	{
		$me = $this->me();
		if ($action === 'key-add')
		{
			$count = $this->number('SELECT COUNT(key_id) AS n FROM ' . $this->tables['api_keys'] . ' WHERE user_id = ' . $me);
			$name = truncate_string(trim($this->request->variable('name', '', true)), 50);
			if ($this->user->data['user_password'] !== '' && !$this->confirm())
			{
				$action = '';
			}
			else if ($name !== '' && $count < 20)
			{
				$key = 'mf_' . bin2hex(random_bytes(24));
				$this->db->sql_query('INSERT INTO ' . $this->tables['api_keys'] . ' ' . $this->db->sql_build_array('INSERT', ['user_id' => $me, 'key_name' => $name, 'key_hash' => hash('sha256', $key), 'can_write' => $this->request->variable('write', 0) ? 1 : 0, 'created' => time()]));
				$this->template->assign_var('MF_NEW_KEY', $key);
			}
		}
		if ($action === 'key-off')
		{
			$this->db->sql_query('DELETE FROM ' . $this->tables['api_keys'] . ' WHERE key_id = ' . $this->request->variable('id', 0) . ' AND user_id = ' . $me);
			$this->done('keys');
		}
		foreach ($this->rows('SELECT * FROM ' . $this->tables['api_keys'] . ' WHERE user_id = ' . $me . ' ORDER BY key_id') as $row)
		{
			$this->template->assign_block_vars('items', ['ID' => $row['key_id'], 'NAME' => $row['key_name'], 'WRITE' => $row['can_write'], 'CREATED' => $this->user->format_date($row['created'], 'd.m.Y', true), 'USED' => $row['used'] ? $this->user->format_date($row['used']) : '']);
		}
		$this->template->assign_vars([
			'MF_API_URL'		=> $this->helper->route('modern_forum_api', ['path' => 'forums'], false, '', 0),
			'MF_API_DOC'		=> $this->helper->route('modern_forum_api', ['path' => 'openapi.json'], false, '', 0),
			'MF_HAS_PASSWORD'	=> $this->user->data['user_password'] !== '',
		]);
	}

	/* ---- E-Mails abbestellen, ohne Anmeldung ---- */

	public function unsubscribe()
	{
		$this->language->add_lang('pages', 'modern/forum');
		$user_id = $this->request->variable('u', 0);
		$what = $this->request->variable('w', '');
		if (!in_array($what, ['mail', 'digest'], true) || !$this->mailer->unsubscribe_ok($user_id, $what, $this->request->variable('s', '')))
		{
			throw new \phpbb\exception\http_exception(404, 'MF_UNSUBSCRIBE_BAD');
		}
		// Abbestellt wird erst per POST, denn manche Mailprogramme rufen Verweise zur Prüfung selbst auf
		$done = $this->request->server('REQUEST_METHOD') === 'POST';
		if ($done && $what === 'digest')
		{
			$this->db->sql_query('UPDATE ' . $this->tables['users'] . ' SET mf_digest = 0 WHERE user_id = ' . $user_id);
		}
		else if ($done)
		{
			$this->db->sql_query('UPDATE ' . $this->tables['user_notifications'] . ' SET notify = 0 WHERE user_id = ' . $user_id . " AND method = 'notification.method.email'");
		}
		$this->template->assign_vars(['MF_DONE' => $done, 'MF_WHAT' => $what]);
		return $this->page('unsubscribe', 'MF_UNSUBSCRIBE');
	}
}
