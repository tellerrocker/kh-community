<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\core;

/** Web Push ohne fremde Bibliothek: Verschlüsselung nach RFC 8291, Absendernachweis (VAPID) nach RFC 8292 */
class push
{
	/** Nur die Dienste der Browserhersteller. Sonst könnte ein Mitglied den Server beliebige Adressen aufrufen lassen. */
	const SERVICES = '#^(fcm\.googleapis\.com|android\.googleapis\.com|([a-z0-9-]+\.)*push\.services\.mozilla\.com|([a-z0-9-]+\.)*push\.apple\.com|([a-z0-9-]+\.)*notify\.windows\.com)$#';
	const MAX_DEVICES = 10;

	protected $config;
	protected $config_text;
	protected $db;
	protected $table;
	protected $queue = [];

	public function __construct(\phpbb\config\config $config, \phpbb\config\db_text $config_text, \phpbb\db\driver\driver_interface $db, $table)
	{
		$this->config = $config;
		$this->config_text = $config_text;
		$this->db = $db;
		$this->table = $table;
	}

	public static function encode($data)
	{
		return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
	}

	public static function decode($data)
	{
		return (string) base64_decode(strtr($data, '-_', '+/'));
	}

	public function create_keys()
	{
		if ($this->config['mf_push_public'])
		{
			return;
		}
		$key = $this->new_key();
		openssl_pkey_export($key, $pem);
		$this->config_text->set('mf_push_private', $pem);
		$this->config->set('mf_push_public', self::encode($this->raw_public($key)));
	}

	public function public_key()
	{
		$this->create_keys();
		return $this->config['mf_push_public'];
	}

	public function allowed($endpoint)
	{
		$url = parse_url($endpoint);
		return strlen($endpoint) < 2000 && isset($url['scheme'], $url['host']) && $url['scheme'] === 'https' && !isset($url['port']) && !isset($url['user']) && preg_match(self::SERVICES, $url['host']);
	}

	public function subscribe($user_id, $endpoint, $p256dh, $auth)
	{
		if (!$this->allowed($endpoint) || strlen(self::decode($p256dh)) !== 65 || strlen(self::decode($auth)) !== 16)
		{
			return false;
		}
		// Ein Gerät gehört immer dem, der sich dort zuletzt angemeldet hat
		$this->forget($endpoint);
		$this->db->sql_query('INSERT INTO ' . $this->table . ' ' . $this->db->sql_build_array('INSERT', [
			'endpoint_hash'	=> sha1($endpoint),
			'user_id'		=> (int) $user_id,
			'endpoint'		=> $endpoint,
			'p256dh'		=> $p256dh,
			'auth'			=> $auth,
			'push_time'		=> time(),
		]));

		$old = [];
		$result = $this->db->sql_query_limit('SELECT endpoint_hash FROM ' . $this->table . ' WHERE user_id = ' . (int) $user_id . ' ORDER BY push_time DESC', 50, self::MAX_DEVICES);
		while ($row = $this->db->sql_fetchrow($result))
		{
			$old[] = $row['endpoint_hash'];
		}
		$this->db->sql_freeresult($result);
		if ($old)
		{
			$this->db->sql_query('DELETE FROM ' . $this->table . ' WHERE ' . $this->db->sql_in_set('endpoint_hash', $old));
		}
		return true;
	}

	public function forget($endpoint, $user_id = 0)
	{
		$this->db->sql_query('DELETE FROM ' . $this->table . " WHERE endpoint_hash = '" . $this->db->sql_escape(sha1($endpoint)) . "'" . ($user_id ? ' AND user_id = ' . (int) $user_id : ''));
	}

	/** @param array $messages user_id => Liste von Nachrichten */
	public function send(array $messages)
	{
		if (!$messages)
		{
			return;
		}
		$result = $this->db->sql_query('SELECT * FROM ' . $this->table . ' WHERE ' . $this->db->sql_in_set('user_id', array_map('intval', array_keys($messages))));
		while ($row = $this->db->sql_fetchrow($result))
		{
			foreach ($messages[$row['user_id']] as $message)
			{
				$this->queue[] = [$row, $message];
			}
		}
		$this->db->sql_freeresult($result);

		if ($this->queue)
		{
			// Erst nach der Antwort an den Browser, damit das Absenden eines Beitrags nicht auf Push-Dienste wartet
			$private = $this->config_text->get('mf_push_private');
			$queue = $this->queue;
			$this->queue = [];
			register_shutdown_function(function () use ($queue, $private) {
				if (function_exists('fastcgi_finish_request'))
				{
					fastcgi_finish_request();
				}
				$gone = $this->deliver($queue, $private);
				if ($gone)
				{
					$db = $this->db;
					$db->sql_return_on_error(true);
					$db->sql_query('DELETE FROM ' . $this->table . ' WHERE ' . $db->sql_in_set('endpoint_hash', $gone));
				}
			});
		}
	}

	/** @return string[] Geräte, die es nicht mehr gibt */
	public function deliver(array $queue, $private)
	{
		$gone = $tokens = [];
		foreach (array_chunk($queue, 50) as $chunk)
		{
			$multi = curl_multi_init();
			$handles = [];
			foreach ($chunk as $item)
			{
				list($row, $message) = $item;
				if (!$this->allowed($row['endpoint']))
				{
					continue;
				}
				$origin = 'https://' . parse_url($row['endpoint'], PHP_URL_HOST);
				$tokens[$origin] = $tokens[$origin] ?? $this->token($origin, $private);
				$handle = curl_init($row['endpoint']);
				curl_setopt_array($handle, [
					CURLOPT_POST			=> true,
					CURLOPT_POSTFIELDS		=> $this->encrypt(json_encode($message), $row['p256dh'], $row['auth']),
					CURLOPT_HTTPHEADER		=> ['Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'TTL: 86400', 'Urgency: normal', 'Authorization: vapid t=' . $tokens[$origin] . ', k=' . $this->config['mf_push_public'], 'Expect:'],
					CURLOPT_RETURNTRANSFER	=> true,
					CURLOPT_FOLLOWLOCATION	=> false,
					CURLOPT_PROTOCOLS		=> CURLPROTO_HTTPS,
					CURLOPT_CONNECTTIMEOUT	=> 3,
					CURLOPT_TIMEOUT			=> 6,
				]);
				curl_multi_add_handle($multi, $handle);
				$handles[] = [$handle, $row['endpoint_hash']];
			}
			do
			{
				$status = curl_multi_exec($multi, $active);
				if ($active)
				{
					curl_multi_select($multi, 1);
				}
			}
			while ($active && $status === CURLM_OK);

			foreach ($handles as $pair)
			{
				if (in_array(curl_getinfo($pair[0], CURLINFO_RESPONSE_CODE), [404, 410], true))
				{
					$gone[] = $pair[1];
				}
				curl_multi_remove_handle($multi, $pair[0]);
			}
			curl_multi_close($multi);
		}
		return array_values(array_unique($gone));
	}

	public function encrypt($payload, $p256dh, $auth, $salt = null, $local = null)
	{
		$receiver = self::decode($p256dh);
		$local = $local ?: $this->new_key();
		$salt = $salt ?: random_bytes(16);
		$sender = $this->raw_public($local);
		$shared = str_pad(openssl_pkey_derive($this->pem($receiver), $local), 32, "\0", STR_PAD_LEFT);

		$ikm = hash_hmac('sha256', "WebPush: info\0" . $receiver . $sender . "\x01", hash_hmac('sha256', $shared, self::decode($auth), true), true);
		$prk = hash_hmac('sha256', $ikm, $salt, true);
		$key = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true), 0, 16);
		$nonce = substr(hash_hmac('sha256', "Content-Encoding: nonce\0\x01", $prk, true), 0, 12);
		$cipher = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);

		return $salt . pack('N', 4096) . chr(65) . $sender . $cipher . $tag;
	}

	protected function token($origin, $private)
	{
		$data = self::encode('{"typ":"JWT","alg":"ES256"}') . '.' . self::encode(json_encode(['aud' => $origin, 'exp' => time() + 43200, 'sub' => generate_board_url()], JSON_UNESCAPED_SLASHES));
		openssl_sign($data, $der, $private, OPENSSL_ALGO_SHA256);

		// OpenSSL liefert DER, gebraucht werden zwei Zahlen zu je 32 Byte
		$raw = '';
		$at = 2;
		for ($i = 0; $i < 2; $i++)
		{
			$length = ord($der[$at + 1]);
			$raw .= str_pad(ltrim(substr($der, $at + 2, $length), "\0"), 32, "\0", STR_PAD_LEFT);
			$at += 2 + $length;
		}
		return $data . '.' . self::encode($raw);
	}

	protected function new_key()
	{
		return openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
	}

	protected function raw_public($key)
	{
		$ec = openssl_pkey_get_details($key)['ec'];
		return "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
	}

	protected function pem($raw)
	{
		return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw), 64, "\n") . "-----END PUBLIC KEY-----\n";
	}
}
