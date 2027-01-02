<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\oauth;

/** Die Klasse der Bibliothek spricht noch die abgeschaltete Live-Schnittstelle an */
class microsoft_client extends client
{
	const SCOPE_USER = 'User.Read';
	const AUTHORIZE = 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize';
	const TOKEN = 'https://login.microsoftonline.com/common/oauth2/v2.0/token';
	const API = 'https://graph.microsoft.com/v1.0/';
}
