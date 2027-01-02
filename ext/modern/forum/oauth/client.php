<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\oauth;

use OAuth\Common\Consumer\CredentialsInterface;
use OAuth\Common\Http\Client\ClientInterface;
use OAuth\Common\Http\Exception\TokenResponseException;
use OAuth\Common\Http\Uri\Uri;
use OAuth\Common\Http\Uri\UriInterface;
use OAuth\Common\Storage\TokenStorageInterface;
use OAuth\OAuth2\Token\StdOAuth2Token;

/** Grundlage für Dienste, die sich an den Standard halten */
abstract class client extends \OAuth\OAuth2\Service\AbstractService
{
	const AUTHORIZE = '';
	const TOKEN = '';
	const API = '';

	public function __construct(CredentialsInterface $credentials, ClientInterface $http, TokenStorageInterface $storage, $scopes = [], ?UriInterface $base = null)
	{
		parent::__construct($credentials, $http, $storage, $scopes, $base ?: new Uri(static::API), true);
	}

	public function getAuthorizationEndpoint()
	{
		return new Uri(static::AUTHORIZE);
	}

	public function getAccessTokenEndpoint()
	{
		return new Uri(static::TOKEN);
	}

	protected function getAuthorizationMethod()
	{
		return static::AUTHORIZATION_METHOD_HEADER_BEARER;
	}

	protected function parseAccessTokenResponse($body)
	{
		$data = json_decode($body, true);
		if (!is_array($data) || isset($data['error']) || empty($data['access_token']))
		{
			throw new TokenResponseException('Keine gültige Antwort');
		}
		$token = new StdOAuth2Token();
		$token->setAccessToken($data['access_token']);
		$token->setLifetime((int) ($data['expires_in'] ?? 3600));
		$token->setExtraParams(isset($data['id_token']) ? ['id_token' => $data['id_token']] : []);
		return $token;
	}
}
