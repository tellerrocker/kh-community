<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\oauth;

class microsoft extends service
{
	const NAME = 'microsoft';

	public function get_external_service_class()
	{
		return microsoft_client::class;
	}

	public function get_auth_scope()
	{
		return ['user'];
	}

	protected function identity()
	{
		$user = (array) json_decode($this->service_provider->request('me?$select=id'), true);
		return (string) ($user['id'] ?? '');
	}
}
