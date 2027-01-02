<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\core;

/** Zweiter Faktor (Einmalcode, Passkey, Ersatzcode) und kurzlebige, einmalige Marken */
class security
{
	const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
	const MAX_FAILS = 10;
	const PAUSE = 900;

	protected $config;
	protected $db;
	protected $tables;

	/** Diese Anmeldung hat den zweiten Faktor bereits bestanden */
	public $passed = false;

	public function __construct(\phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, array $tables)
	{
		$this->config = $config;
		$this->db = $db;
		$this->tables = $tables;
	}

	/* ---- Zustand ---- */

	/** Notausgang in config.php: define('MODERN_FORUM_NO_2FA', true); */
	public function enabled()
	{
		return ($this->config['mf_2fa'] || $this->config['mf_passkeys']) && !defined('MODERN_FORUM_NO_2FA');
	}

	protected function row($sql)
	{
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);
		return $row ?: null;
	}

	public function settings($user_id)
	{
		return $this->row('SELECT * FROM ' . $this->tables['security'] . ' WHERE user_id = ' . (int) $user_id);
	}

	public function passkeys($user_id)
	{
		$result = $this->db->sql_query('SELECT * FROM ' . $this->tables['passkeys'] . ' WHERE user_id = ' . (int) $user_id . ' ORDER BY passkey_id');
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);
		return $rows;
	}

	public function has_code($user_id)
	{
		$row = $this->settings($user_id);
		return $row && $row['totp_secret'] !== '';
	}

	/** Ausgeschaltete Arten zählen weiter, sonst wäre das Ausschalten eine Hintertür in geschützte Konten */
	public function has_factor($user_id)
	{
		return $this->has_code($user_id) || $this->passkeys($user_id);
	}

	protected function update($user_id, array $values)
	{
		if (!$this->settings($user_id))
		{
			$this->db->sql_query('INSERT INTO ' . $this->tables['security'] . ' ' . $this->db->sql_build_array('INSERT', $values + ['user_id' => (int) $user_id, 'recovery' => '']));
			return;
		}
		$this->db->sql_query('UPDATE ' . $this->tables['security'] . ' SET ' . $this->db->sql_build_array('UPDATE', $values) . ' WHERE user_id = ' . (int) $user_id);
	}

	/** Alles zurücksetzen, etwa nach Verlust des Geräts */
	public function reset($user_id)
	{
		$this->db->sql_query('DELETE FROM ' . $this->tables['security'] . ' WHERE user_id = ' . (int) $user_id);
		$this->db->sql_query('DELETE FROM ' . $this->tables['passkeys'] . ' WHERE user_id = ' . (int) $user_id);
	}

	/* ---- Einmalcodes (RFC 6238) ---- */

	public static function new_secret()
	{
		$secret = '';
		foreach (str_split(random_bytes(32)) as $byte)
		{
			$secret .= self::ALPHABET[ord($byte) & 31];
		}
		return $secret;
	}

	public static function code($secret, $step)
	{
		$bits = '';
		foreach (str_split($secret) as $char)
		{
			$bits .= str_pad(decbin(strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
		}
		$key = '';
		foreach (str_split($bits, 8) as $byte)
		{
			$key .= strlen($byte) === 8 ? chr(bindec($byte)) : '';
		}
		$hash = hash_hmac('sha1', pack('J', $step), $key, true);
		$offset = ord($hash[19]) & 15;
		$number = unpack('N', substr($hash, $offset, 4))[1] & 0x7fffffff;
		return str_pad((string) ($number % 1000000), 6, '0', STR_PAD_LEFT);
	}

	/** @return int Zeitschritt, zu dem der Code gehört, oder 0 */
	public static function match($secret, $code, $after = 0, $time = null)
	{
		$now = intdiv($time ?? time(), 30);
		foreach ([$now, $now - 1, $now + 1] as $step)
		{
			if ($step > $after && hash_equals(self::code($secret, $step), (string) $code))
			{
				return $step;
			}
		}
		return 0;
	}

	public function enable_code($user_id, $secret, $code)
	{
		$step = self::match($secret, preg_replace('/\D/', '', $code));
		if (!$step)
		{
			return false;
		}
		$this->update($user_id, ['totp_secret' => $secret, 'totp_step' => $step]);
		return true;
	}

	public function disable_code($user_id)
	{
		$this->update($user_id, ['totp_secret' => '', 'totp_step' => 0]);
		$this->tidy($user_id);
	}

	/** Ohne Faktor sind auch die Ersatzcodes sinnlos */
	protected function tidy($user_id)
	{
		if (!$this->has_factor($user_id))
		{
			$this->reset($user_id);
		}
	}

	/** @return string[] Nur jetzt im Klartext, gespeichert wird der Hash */
	public function new_recovery($user_id)
	{
		$codes = [];
		for ($i = 0; $i < 10; $i++)
		{
			$codes[] = substr(self::new_secret(), 0, 5) . '-' . substr(self::new_secret(), 0, 5);
		}
		$this->update($user_id, ['recovery' => implode(',', array_map(function ($code) { return hash('sha256', $code); }, $codes))]);
		return $codes;
	}

	public function recovery_left($user_id)
	{
		$row = $this->settings($user_id);
		return $row ? count(array_filter(explode(',', $row['recovery']))) : 0;
	}

	public function paused($user_id)
	{
		$row = $this->settings($user_id);
		return $row && $row['fails'] >= self::MAX_FAILS && $row['fail_time'] > time() - self::PAUSE;
	}

	protected function failed($user_id, array $row)
	{
		$this->update($user_id, ['fails' => $row['fail_time'] > time() - self::PAUSE ? $row['fails'] + 1 : 1, 'fail_time' => time()]);
		return false;
	}

	/** Falsches Kennwort auf der Kontoseite zählt mit, sonst ließe es sich dort unbegrenzt raten */
	public function wrong_password($user_id)
	{
		$this->failed($user_id, $this->settings($user_id) ?: ['fails' => 0, 'fail_time' => 0]);
	}

	/** Einmalcode oder Ersatzcode prüfen. Jeder gilt nur ein Mal. */
	public function check($user_id, $input)
	{
		$row = $this->settings($user_id);
		if (!$row || $this->paused($user_id))
		{
			return false;
		}
		$input = strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $input));

		if (preg_match('/^\d{6}$/', $input) && $row['totp_secret'] !== '')
		{
			$step = self::match($row['totp_secret'], $input, (int) $row['totp_step']);
			if (!$step)
			{
				return $this->failed($user_id, $row);
			}
			// Bedingung im UPDATE: Zwei gleichzeitige Anfragen können denselben Code nicht beide verwenden
			$this->db->sql_query('UPDATE ' . $this->tables['security'] . ' SET totp_step = ' . (int) $step . ', fails = 0 WHERE user_id = ' . (int) $user_id . ' AND totp_step < ' . (int) $step);
			return (bool) $this->db->sql_affectedrows();
		}

		$codes = explode(',', $row['recovery']);
		$at = array_search(hash('sha256', substr($input, 0, 5) . '-' . substr($input, 5)), $codes, true);
		if ($at === false)
		{
			return $this->failed($user_id, $row);
		}
		unset($codes[$at]);
		$this->db->sql_query('UPDATE ' . $this->tables['security'] . " SET recovery = '" . $this->db->sql_escape(implode(',', $codes)) . "', fails = 0
			WHERE user_id = " . (int) $user_id . ' AND recovery ' . $this->db->sql_like_expression($row['recovery']));
		return (bool) $this->db->sql_affectedrows();
	}

	/* ---- Passkeys (WebAuthn) ---- */

	public static function encode($data)
	{
		return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
	}

	public static function decode($text)
	{
		return (string) base64_decode(strtr((string) $text, '-_', '+/'));
	}

	public static function origin()
	{
		$url = parse_url(generate_board_url(true));
		return [
			'host'		=> strtolower($url['host']),
			'origin'	=> strtolower($url['scheme'] . '://' . $url['host'] . (isset($url['port']) && $url['port'] != ($url['scheme'] === 'https' ? 443 : 80) ? ':' . $url['port'] : '')),
		];
	}

	/** Angaben des Browsers prüfen: richtige Aufgabe, richtige Seite, Mitglied hat sich am Gerät ausgewiesen */
	protected static function client_ok($client_json, $auth_data, $type, $challenge, array $site)
	{
		$client = json_decode($client_json, true);
		return is_array($client)
			&& ($client['type'] ?? '') === $type
			&& is_string($client['challenge'] ?? null) && hash_equals($challenge, $client['challenge'])
			&& ($client['origin'] ?? '') === $site['origin']
			&& empty($client['crossOrigin'])
			&& strlen($auth_data) >= 37
			&& hash_equals(hash('sha256', $site['host'], true), substr($auth_data, 0, 32))
			&& (ord($auth_data[32]) & 5) === 5;
	}

	public function add_passkey($user_id, $name, $challenge, array $in)
	{
		$client = self::decode($in['client'] ?? '');
		$data = self::decode($in['data'] ?? '');
		if (!self::client_ok($client, $data, 'webauthn.create', $challenge, self::origin()) || !(ord($data[32]) & 64) || strlen($data) < 55)
		{
			return false;
		}
		$length = unpack('n', substr($data, 53, 2))[1];
		$id = substr($data, 55, $length);
		if ($length < 16 || strlen($id) !== $length || !hash_equals($id, self::decode($in['id'] ?? '')))
		{
			return false;
		}

		$pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(self::decode($in['key'] ?? '')), 64, "\n") . "-----END PUBLIC KEY-----\n";
		$key = @openssl_pkey_get_public($pem);
		$details = $key ? openssl_pkey_get_details($key) : null;
		$good = $details && (($details['type'] === OPENSSL_KEYTYPE_EC && $details['ec']['curve_name'] === 'prime256v1') || ($details['type'] === OPENSSL_KEYTYPE_RSA && $details['bits'] >= 2048));
		$hash = hash('sha256', $id);
		if (!$good || count($this->passkeys($user_id)) >= 10 || $this->row('SELECT passkey_id FROM ' . $this->tables['passkeys'] . " WHERE credential_hash = '" . $hash . "'"))
		{
			return false;
		}
		$this->db->sql_query('INSERT INTO ' . $this->tables['passkeys'] . ' ' . $this->db->sql_build_array('INSERT', [
			'user_id'			=> (int) $user_id,
			'credential_hash'	=> $hash,
			'public_key'		=> $pem,
			'sign_count'		=> unpack('N', substr($data, 33, 4))[1],
			'passkey_name'		=> $name,
			'created'			=> time(),
		]));
		return true;
	}

	/** @return int Mitglied, dem der Passkey gehört, oder 0 */
	public function check_passkey($challenge, array $in, $only_user = 0)
	{
		$client = self::decode($in['client'] ?? '');
		$data = self::decode($in['data'] ?? '');
		$row = $this->row('SELECT * FROM ' . $this->tables['passkeys'] . " WHERE credential_hash = '" . hash('sha256', self::decode($in['id'] ?? '')) . "'" . ($only_user ? ' AND user_id = ' . (int) $only_user : ''));
		if (!$row || !self::client_ok($client, $data, 'webauthn.get', $challenge, self::origin())
			|| openssl_verify($data . hash('sha256', $client, true), self::decode($in['signature'] ?? ''), $row['public_key'], OPENSSL_ALGO_SHA256) !== 1)
		{
			return 0;
		}
		// Ein zurückgesprungener Zähler verrät eine Kopie. Viele Anbieter melden immer 0, das ist erlaubt.
		$count = unpack('N', substr($data, 33, 4))[1];
		if (($count || $row['sign_count']) && $count <= $row['sign_count'])
		{
			return 0;
		}
		$this->db->sql_query('UPDATE ' . $this->tables['passkeys'] . ' SET sign_count = ' . (int) $count . ', used = ' . time() . ' WHERE passkey_id = ' . (int) $row['passkey_id']);
		return (int) $row['user_id'];
	}

	public function remove_passkey($user_id, $passkey_id)
	{
		$this->db->sql_query('DELETE FROM ' . $this->tables['passkeys'] . ' WHERE passkey_id = ' . (int) $passkey_id . ' AND user_id = ' . (int) $user_id);
		$this->tidy($user_id);
	}

	/* ---- Marken: gespeichert wird nur der Hash ---- */

	public function issue($kind, $user_id, array $data, $seconds)
	{
		$this->db->sql_query('DELETE FROM ' . $this->tables['tokens'] . ' WHERE expires < ' . time());
		$token = self::encode(random_bytes(32));
		$this->db->sql_query('INSERT INTO ' . $this->tables['tokens'] . ' ' . $this->db->sql_build_array('INSERT', [
			'token_hash'	=> hash('sha256', $token),
			'kind'			=> $kind,
			'user_id'		=> (int) $user_id,
			'token_data'	=> json_encode($data),
			'expires'		=> time() + $seconds,
		]));
		return $token;
	}

	public function look($kind, $token)
	{
		$row = $this->row('SELECT * FROM ' . $this->tables['tokens'] . " WHERE token_hash = '" . hash('sha256', (string) $token) . "' AND kind = '" . $this->db->sql_escape($kind) . "' AND expires > " . time());
		if ($row)
		{
			$row['data'] = (array) json_decode($row['token_data'], true);
		}
		return $row;
	}

	/** Einlösen: gelingt bei gleichzeitigen Anfragen genau einer */
	public function redeem($kind, $token)
	{
		$row = $this->look($kind, $token);
		if ($row)
		{
			$this->db->sql_query('DELETE FROM ' . $this->tables['tokens'] . " WHERE token_hash = '" . hash('sha256', (string) $token) . "'");
			return $this->db->sql_affectedrows() ? $row : null;
		}
		return null;
	}

	/** Fehlversuch zählen, nach dem fünften verfällt die Marke */
	public function missed($token)
	{
		$hash = hash('sha256', (string) $token);
		$this->db->sql_query('UPDATE ' . $this->tables['tokens'] . " SET tries = tries + 1 WHERE token_hash = '" . $hash . "'");
		$this->db->sql_query('DELETE FROM ' . $this->tables['tokens'] . " WHERE token_hash = '" . $hash . "' AND tries >= 5");
	}
}
