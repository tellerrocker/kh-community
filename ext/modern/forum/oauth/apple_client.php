<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\oauth;

class apple_client extends client
{
	const AUTHORIZE = 'https://appleid.apple.com/auth/authorize';
	const TOKEN = 'https://appleid.apple.com/auth/token';
	const API = 'https://appleid.apple.com/';

	/** Apple nennt das Konto nur in der Antwort selbst. Sie kommt direkt von Apple über HTTPS. */
	public function subject()
	{
		$extra = $this->storage->retrieveAccessToken($this->service())->getExtraParams();
		$parts = explode('.', (string) ($extra['id_token'] ?? ''));
		$claims = json_decode((string) base64_decode(strtr($parts[1] ?? '', '-_', '+/')), true);
		$audience = $claims['aud'] ?? '';
		return ($claims['iss'] ?? '') === 'https://appleid.apple.com' && $audience === $this->credentials->getConsumerId() ? (string) ($claims['sub'] ?? '') : '';
	}
}
