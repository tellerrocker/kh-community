<?php
/**
 * Prüft die Anmeldung über GitHub, Microsoft und Apple mit nachgestellten Antworten, ohne echte Konten und ohne Netz:
 * php tests/anbieter.php /pfad/zum/testforum/
 */
define('IN_PHPBB', true);
$phpbb_root_path = rtrim($argv[1], '/') . '/';
$phpEx = 'php';
$_SERVER += ['REQUEST_URI' => '/x', 'SERVER_NAME' => 'localhost'];
require $phpbb_root_path . 'common.php';
$user->session_begin();

use OAuth\Common\Http\Uri\UriInterface;

class http implements \OAuth\Common\Http\Client\ClientInterface
{
	public $answers = [];
	public $asked = [];
	public function retrieveResponse(UriInterface $endpoint, $body, array $headers = [], $method = 'POST')
	{
		$this->asked[] = [$method, (string) $endpoint, $body, $headers];
		foreach ($this->answers as $part => $answer)
		{
			if (strpos((string) $endpoint, $part) !== false)
			{
				return $answer;
			}
		}
		throw new \OAuth\Common\Http\Exception\TokenResponseException('unerwartet: ' . $endpoint);
	}
}
$bad = 0;
$check = function ($name, $good, $seen = '') use (&$bad) { $bad += !$good; echo ($good ? 'ok   ' : 'FEHLER ') . $name . ($good ? '' : ': ' . print_r($seen, true)) . "\n"; };

openssl_pkey_export($pair = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']), $pem);
$public = openssl_pkey_get_details($pair)['key'];
$encode = ['\modern\forum\core\security', 'encode'];
$claims = ['iss' => 'https://appleid.apple.com', 'aud' => 'org.example.forum', 'sub' => '0012.apfel'];
$apple = function (array $claims) use ($encode) { return json_encode(['access_token' => 'a', 'expires_in' => 3600, 'id_token' => 'x.' . $encode(json_encode($claims)) . '.y']); };
$cases = [
	'github'	=> [['login/oauth/access_token' => '{"access_token":"g","scope":""}', 'api.github.com/user' => '{"id":4711,"login":"x"}'], '4711', 'https://github.com/login/oauth/authorize'],
	'microsoft'	=> [['/oauth2/v2.0/token' => '{"access_token":"m","expires_in":3600}', 'graph.microsoft.com/v1.0/me' => '{"id":"abc-1"}'], 'abc-1', 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize'],
	'apple'		=> [['auth/token' => $apple($claims)], '0012.apfel', 'https://appleid.apple.com/auth/authorize'],
];
foreach ($cases as $name => list($answers, $id, $url))
{
	$config['auth_oauth_' . $name . '_key'] = 'org.example.forum';
	$config['auth_oauth_' . $name . '_secret'] = $name === 'apple' ? 'TEAM123456:KEY1234567:' . $pem : 'geheim';
	$service = $phpbb_container->get('auth.provider.oauth.service.' . $name);
	$given = $service->get_service_credentials();
	$http = new http;
	$http->answers = $answers;
	$store = new \OAuth\Common\Storage\Memory();
	$class = $service->get_external_service_class();
	$scopes = array_map(function ($scope) { return $scope; }, $service->get_auth_scope());
	$factory = new \OAuth\ServiceFactory();
	$factory->setHttpClient($http);
	$factory->registerService($name, $class);
	$client = $factory->createService($name, new \OAuth\Common\Consumer\Credentials($given['key'], $given['secret'], 'https://forum.example/ucp.php'), $store, $scopes);
	$service->set_external_service_provider($client);

	$to = (string) $client->getAuthorizationUri();
	parse_str(parse_url($to, PHP_URL_QUERY), $query);
	$check("$name: Weiterleitung", strpos($to, $url) === 0 && $query['client_id'] === 'org.example.forum' && !empty($query['state']) && $query['response_type'] === 'code', $to);
	$turn = function ($code, $state) use ($request, $service) {
		$request->overwrite('code', $code);
		$request->overwrite('state', $state);
		try { return $service->perform_auth_login(); } catch (\phpbb\auth\provider\oauth\service\exception $e) { return 'abgelehnt'; }
	};
	$check("$name: falscher state wird abgelehnt", $turn('c', 'falsch') === 'abgelehnt' && !$http->asked, $http->asked);
	$client->getAuthorizationUri();
	parse_str(parse_url((string) $client->getAuthorizationUri(), PHP_URL_QUERY), $query);
	$got = $turn('c', $query['state']);
	$check("$name: Kennung des Kontos", $got === $id, [$got, $http->asked]);
	if ($name === 'apple')
	{
		list($a, $b, $c) = explode('.', $given['secret']);
		$sig = \modern\forum\core\security::decode($c);
		$int = function ($x) { $x = ltrim($x, "\0"); $x = ord($x[0]) > 127 ? "\0" . $x : $x; return "\x02" . chr(strlen($x)) . $x; };
		$der = $int(substr($sig, 0, 32)) . $int(substr($sig, 32));
		$check('apple: Unterschrift gültig', strlen($sig) === 64 && openssl_verify("$a.$b", "\x30" . chr(strlen($der)) . $der, $public, OPENSSL_ALGO_SHA256) === 1, $given);
		foreach (['aud' => 'andere.app', 'iss' => 'https://boese.example'] as $key => $value)
		{
			$http->answers = ['auth/token' => $apple([$key => $value] + $claims)];
			parse_str(parse_url((string) $client->getAuthorizationUri(), PHP_URL_QUERY), $query);
			$check("apple: fremdes $key wird abgelehnt", $turn('c', $query['state']) === 'abgelehnt');
		}
	}
	$http->answers = [key($answers) => '{"error":"bad_verification_code"}'];
	parse_str(parse_url((string) $client->getAuthorizationUri(), PHP_URL_QUERY), $query);
	$check("$name: Fehlerantwort wird abgelehnt", $turn('c', $query['state']) === 'abgelehnt');
}
exit($bad ? 1 : 0);
