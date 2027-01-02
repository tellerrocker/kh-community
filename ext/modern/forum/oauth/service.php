<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\oauth;

/** Gemeinsamer Ablauf: Marke holen, Kennung des fremden Kontos lesen. Mehr als diese Kennung wird nicht gespeichert. */
abstract class service extends \phpbb\auth\provider\oauth\service\base
{
	const NAME = '';

	protected $config;
	protected $request;

	public function __construct(\phpbb\config\config $config, \phpbb\request\request_interface $request)
	{
		$this->config = $config;
		$this->request = $request;
	}

	public function get_service_credentials()
	{
		return [
			'key'		=> (string) $this->config['auth_oauth_' . static::NAME . '_key'],
			'secret'	=> (string) $this->config['auth_oauth_' . static::NAME . '_secret'],
		];
	}

	public function get_auth_scope()
	{
		return [];
	}

	/** @return string Unveränderliche Kennung des Kontos */
	abstract protected function identity();

	protected function read()
	{
		if (!is_a($this->service_provider, $this->get_external_service_class()))
		{
			throw new \phpbb\auth\provider\oauth\service\exception('AUTH_PROVIDER_OAUTH_ERROR_INVALID_SERVICE_TYPE');
		}
		try
		{
			$id = $this->identity();
		}
		catch (\Exception $e)
		{
			throw new \phpbb\auth\provider\oauth\service\exception('AUTH_PROVIDER_OAUTH_ERROR_REQUEST');
		}
		if ($id === '')
		{
			throw new \phpbb\auth\provider\oauth\service\exception('AUTH_PROVIDER_OAUTH_RETURN_ERROR');
		}
		return $id;
	}

	public function perform_auth_login()
	{
		try
		{
			$this->service_provider->requestAccessToken($this->request->variable('code', ''), $this->request->variable('state', ''));
		}
		catch (\Exception $e)
		{
			throw new \phpbb\auth\provider\oauth\service\exception('AUTH_PROVIDER_OAUTH_ERROR_REQUEST');
		}
		return $this->read();
	}

	public function perform_token_auth()
	{
		return $this->read();
	}
}
