<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\oauth;

/**
 * Apple verlangt statt eines festen Geheimnisses eine frisch unterschriebene Bestätigung.
 * Im Feld „Secret“ steht dafür TEAM-ID:SCHLÜSSEL-ID:Inhalt der .p8-Datei ohne Kopf- und Fußzeile.
 */
class apple extends service
{
	const NAME = 'apple';

	public function get_external_service_class()
	{
		return apple_client::class;
	}

	public function get_service_credentials()
	{
		$stored = parent::get_service_credentials();
		return ['key' => $stored['key'], 'secret' => $stored['secret'] === '' ? '' : self::client_secret($stored['key'], $stored['secret'])];
	}

	public static function client_secret($client, $stored)
	{
		$parts = explode(':', $stored, 3);
		if (count($parts) !== 3)
		{
			return '';
		}
		$key = preg_replace('/-----[^-]+-----|\s+/', '', $parts[2]);
		$key = @openssl_pkey_get_private("-----BEGIN PRIVATE KEY-----\n" . chunk_split($key, 64, "\n") . "-----END PRIVATE KEY-----\n");
		if (!$key)
		{
			return '';
		}
		$encode = ['\modern\forum\core\security', 'encode'];
		$text = $encode(json_encode(['alg' => 'ES256', 'kid' => trim($parts[1])])) . '.' . $encode(json_encode(['iss' => trim($parts[0]), 'iat' => time(), 'exp' => time() + 600, 'aud' => 'https://appleid.apple.com', 'sub' => $client]));
		if (!openssl_sign($text, $der, $key, OPENSSL_ALGO_SHA256))
		{
			return '';
		}
		// Aus der DER-Form die beiden Zahlen zu je 32 Byte herauslösen
		$at = 2;
		$raw = '';
		for ($i = 0; $i < 2; $i++)
		{
			$length = ord($der[$at + 1]);
			$raw .= str_pad(ltrim(substr($der, $at + 2, $length), "\0"), 32, "\0", STR_PAD_LEFT);
			$at += 2 + $length;
		}
		return $text . '.' . $encode($raw);
	}

	protected function identity()
	{
		return $this->service_provider->subject();
	}
}
