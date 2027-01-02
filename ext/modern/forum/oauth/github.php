<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\oauth;

class github extends service
{
	const NAME = 'github';

	public function get_external_service_class()
	{
		return github_client::class;
	}

	protected function identity()
	{
		$user = (array) json_decode($this->service_provider->request('user'), true);
		return (string) ($user['id'] ?? '');
	}
}
