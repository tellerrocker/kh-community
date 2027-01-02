<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\oauth;

use OAuth\Common\Consumer\CredentialsInterface;
use OAuth\Common\Http\Client\ClientInterface;
use OAuth\Common\Http\Uri\UriInterface;
use OAuth\Common\Storage\TokenStorageInterface;

/** Wie in der Bibliothek, zusätzlich mit state gegen untergeschobene Anmeldungen */
class github_client extends \OAuth\OAuth2\Service\GitHub
{
	public function __construct(CredentialsInterface $credentials, ClientInterface $http, TokenStorageInterface $storage, $scopes = [], ?UriInterface $base = null)
	{
		parent::__construct($credentials, $http, $storage, $scopes, $base);
		$this->stateParameterInAuthUrl = true;
	}
}
