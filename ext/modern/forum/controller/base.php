<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\controller;

use modern\forum\core\access;
use Symfony\Component\HttpFoundation\JsonResponse;

/** Gemeinsames Werkzeug der Seiten */
abstract class base
{
	protected $access;
	protected $auth;
	protected $config;
	protected $db;
	protected $helper;
	protected $language;
	protected $request;
	protected $template;
	protected $user;
	protected $tables;
	protected $root_path;
	protected $php_ext;

	public function __construct(access $access, \phpbb\auth\auth $auth, \phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, \phpbb\controller\helper $helper, \phpbb\language\language $language, \phpbb\request\request_interface $request, \phpbb\template\template $template, \phpbb\user $user, array $tables, $root_path, $php_ext)
	{
		$this->access = $access;
		$this->auth = $auth;
		$this->config = $config;
		$this->db = $db;
		$this->helper = $helper;
		$this->language = $language;
		$this->request = $request;
		$this->template = $template;
		$this->user = $user;
		$this->tables = $tables;
		$this->root_path = $root_path;
		$this->php_ext = $php_ext;
	}

	protected function rows($sql, $limit = 0, $start = 0)
	{
		$result = $limit ? $this->db->sql_query_limit($sql, $limit, $start) : $this->db->sql_query($sql);
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);
		return $rows ?: [];
	}

	protected function number($sql)
	{
		$rows = $this->rows($sql, 1);
		return $rows ? (int) reset($rows[0]) : 0;
	}

	protected function me()
	{
		return (int) $this->user->data['user_id'];
	}

	protected function json($data, $status = 200)
	{
		$response = new JsonResponse(null, $status, ['Cache-Control' => 'private, no-store']);
		$response->setEncodingOptions(JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
		return $response->setData($data);
	}

	protected function refuse($status = 403, $key = 'MF_FAILED')
	{
		return $this->json(['error' => html_entity_decode($this->language->lang($key), ENT_QUOTES, 'UTF-8')], $status);
	}

	protected function may_write($feature)
	{
		return $this->access->on($feature) && $this->access->member() && $this->access->check_token($this->request->variable('token', ''));
	}

	/** Kennwort in den letzten 15 Minuten noch einmal eingegeben? Konten ohne Kennwort (fremde Anmeldung) haben keines. */
	protected function confirmed($security)
	{
		if ($this->user->data['user_password'] === '')
		{
			return true;
		}
		$row = $security->look('sudo', $this->request->variable($this->config['cookie_name'] . '_mf_sudo', '', false, \phpbb\request\request_interface::COOKIE));
		return $row && (int) $row['user_id'] === $this->me();
	}

	protected function need_login()
	{
		if (!$this->access->member())
		{
			login_box('', $this->language->lang('MF_LOGIN_NEEDED'));
		}
	}

	protected function need($feature)
	{
		if (!$this->access->on($feature))
		{
			throw new \phpbb\exception\http_exception(404, 'MF_OFF');
		}
	}

	/** Abgeschicktes Formular mit gültigem Zeichen? */
	protected function sent()
	{
		if (!$this->request->is_set_post('action'))
		{
			return '';
		}
		if (!check_form_key('modern_forum'))
		{
			throw new \phpbb\exception\http_exception(400, 'FORM_INVALID');
		}
		return $this->request->variable('action', '');
	}

	protected function back($route, array $params = [])
	{
		redirect($this->helper->route($route, $params, false));
	}

	protected function page($file, $title, $status = 200)
	{
		add_form_key('modern_forum');
		$response = $this->helper->render('@modern_forum/' . $file . '.html', $this->language->lang($title), $status);
		$response->headers->set('Cache-Control', 'private, no-store');
		return $response;
	}
}
