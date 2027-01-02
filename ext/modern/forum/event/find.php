<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\event;

use modern\forum\core\access;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/** Hält das Verzeichnis der Suche aktuell und schickt einfache Suchen dorthin */
class find implements EventSubscriberInterface
{
	protected $access;
	protected $auth;
	protected $config;
	protected $helper;
	protected $index;
	protected $request;
	protected $user;
	protected $tables;
	protected $php_ext;

	public function __construct(access $access, \phpbb\auth\auth $auth, \phpbb\config\config $config, \phpbb\controller\helper $helper, \modern\forum\core\index $index, \phpbb\request\request_interface $request, \phpbb\user $user, array $tables, $php_ext)
	{
		$this->access = $access;
		$this->auth = $auth;
		$this->config = $config;
		$this->helper = $helper;
		$this->index = $index;
		$this->request = $request;
		$this->user = $user;
		$this->tables = $tables;
		$this->php_ext = $php_ext;
	}

	public static function getSubscribedEvents()
	{
		return [
			'core.submit_post_end'						=> 'saved',
			'core.delete_posts_in_transaction_before'	=> 'deleted',
			'core.user_setup_after'						=> ['redirect', -10],
		];
	}

	public function saved($event)
	{
		if ($this->access->on('fulltext') && !empty($event['data']['post_id']))
		{
			$this->index->add([(int) $event['data']['post_id']]);
		}
	}

	public function deleted($event)
	{
		$event['table_ary'] = array_merge($event['table_ary'], [$this->tables['word_posts']]);
	}

	public function redirect()
	{
		if ($this->user->page['page_name'] !== 'search.' . $this->php_ext || $this->request->server('REQUEST_METHOD') === 'POST' || !$this->index->available() || !$this->config['load_search'] || !$this->auth->acl_get('u_search'))
		{
			return;
		}
		// Alles, was nur die alte Suche kann, bleibt dort: nach Verfasser, neue und ungelesene Beiträge, ihre Zusatzfelder
		$own = array_diff($this->request->variable_names(\phpbb\request\request_interface::GET), ['keywords', 'fid', 't', 'sid', 'style', 'sf']);
		$field = $this->request->variable('sf', '');
		if ($own || !in_array($field, ['', 'msgonly'], true) || ($field && !$this->request->variable('t', 0)))
		{
			return;
		}
		$fid = $this->request->variable('fid', [0]);
		redirect($this->helper->route('modern_forum_find', array_filter([
			'q'		=> html_entity_decode($this->request->variable('keywords', '', true), ENT_COMPAT, 'UTF-8'),
			'forum'	=> count($fid) === 1 ? (int) reset($fid) : 0,
			'topic'	=> $this->request->variable('t', 0),
		]), false));
	}
}
