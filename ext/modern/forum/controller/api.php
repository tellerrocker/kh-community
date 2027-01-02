<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\controller;

use modern\forum\core\access;

/** Schnittstelle für Programme. Jeder Schlüssel darf genau das, was sein Mitglied darf. */
class api extends base
{
	protected $actor;
	protected $tags;
	protected $utils;
	protected $visibility;

	public function set_tools($actor, $tags, $utils, $visibility)
	{
		$this->actor = $actor;
		$this->tags = $tags;
		$this->utils = $utils;
		$this->visibility = $visibility;
	}

	protected function problem($status, $code, $detail = '')
	{
		return $this->json(['error' => ['code' => $code] + ($detail !== '' ? ['detail' => $detail] : [])], $status);
	}

	protected function key()
	{
		$header = '';
		foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION', 'HTTP_X_API_KEY'] as $name)
		{
			$header = $header ?: $this->request->server($name);
		}
		if ($header === '' && function_exists('apache_request_headers'))
		{
			// Apache reicht diese Kopfzeile nicht als Umgebungswert weiter
			$all = array_change_key_case((array) apache_request_headers());
			$header = (string) ($all['authorization'] ?? '');
		}
		if (!preg_match('/^(?:Bearer\s+)?(mf_[0-9a-f]{48})$/i', trim($header), $match))
		{
			return null;
		}
		$rows = $this->rows('SELECT * FROM ' . $this->tables['api_keys'] . " WHERE key_hash = '" . hash('sha256', strtolower($match[1])) . "'", 1);
		return $rows[0] ?? null;
	}

	/** Ein Zeitfenster je Minute und Schlüssel */
	protected function count_request(array $key)
	{
		$now = time();
		$fresh = $key['window_start'] <= $now - 60;
		$this->db->sql_query('UPDATE ' . $this->tables['api_keys'] . ' SET used = ' . $now . ', ' . ($fresh ? 'window_start = ' . $now . ', window_count = 1' : 'window_count = window_count + 1') . ' WHERE key_id = ' . (int) $key['key_id']);
		return ['left' => (int) $this->config['mf_api_limit'] - ($fresh ? 1 : $key['window_count'] + 1), 'reset' => $fresh ? 60 : $key['window_start'] + 60 - $now];
	}

	public function handle($path)
	{
		if (!$this->access->on('api'))
		{
			return $this->problem(404, 'disabled');
		}
		if ($path === 'openapi.json')
		{
			return $this->json(json_decode(str_replace('%SERVER%', $this->helper->route('modern_forum_api', ['path' => ''], false, '', 0), file_get_contents($this->root_path . 'ext/modern/forum/assets/openapi.json')), true));
		}
		$key = $this->key();
		if (!$key)
		{
			$response = $this->problem(401, 'unauthorized');
			$response->headers->set('WWW-Authenticate', 'Bearer');
			return $response;
		}
		$limit = $this->count_request($key);
		if ($limit['left'] < 0)
		{
			$response = $this->problem(429, 'too_many_requests');
			$response->headers->set('Retry-After', $limit['reset']);
			return $response;
		}
		$write = $this->request->server('REQUEST_METHOD') === 'POST';
		if ($write && !$key['can_write'])
		{
			return $this->problem(403, 'read_only_key');
		}
		$response = $this->actor->run($key['user_id'], function () use ($path, $write) {
			// Wer seine Rechte verliert, verliert auch den Zugang
			if (!$this->access->on('api_all') && !$this->auth->acl_get('a_'))
			{
				return $this->problem(403, 'not_allowed');
			}
			return $this->route($path, $write);
		}) ?: $this->problem(403, 'not_allowed');
		$response->headers->set('X-RateLimit-Limit', $this->config['mf_api_limit']);
		$response->headers->set('X-RateLimit-Remaining', $limit['left']);
		return $response;
	}

	protected function route($path, $write)
	{
		$parts = explode('/', trim($path, '/'));
		$id = (int) ($parts[1] ?? 0);
		$sub = $parts[2] ?? '';
		if (count($parts) > 3 || (isset($parts[1]) && !preg_match('/^[1-9]\d{0,9}$/', $parts[1])))
		{
			return $this->problem(404, 'not_found');
		}
		if ($write)
		{
			if ($parts[0] === 'topics' && $id && $sub === 'posts')
			{
				return $this->create(0, $id);
			}
			return $parts[0] === 'topics' && !$id ? $this->create(-1, 0) : $this->problem(404, 'not_found');
		}
		switch ($parts[0] . ($id ? '/x' : '') . ($sub ? '/' . $sub : ''))
		{
			case 'me':
				return $this->json(['id' => $this->me(), 'username' => access::plain($this->user->data['username']), 'posts' => (int) $this->user->data['user_posts'], 'registered' => gmdate('c', $this->user->data['user_regdate'])]);
			case 'forums':
				return $this->forums();
			case 'topics':
				return $this->topic_list($this->request->variable('forum', 0));
			case 'forums/x/topics':
				return $this->topic_list($id);
			case 'topics/x':
				$topic = $this->access->topic($id);
				return $topic ? $this->json($this->topic($topic)) : $this->problem(404, 'not_found');
			case 'topics/x/posts':
				return $this->posts($id);
			case 'posts/x':
				$post = $this->access->post($id);
				return $post ? $this->json($this->post($post + ['username' => $this->username($post['poster_id'])])) : $this->problem(404, 'not_found');
		}
		return $this->problem(404, 'not_found');
	}

	protected function paging()
	{
		$per = min(100, max(1, $this->request->variable('per_page', 25)));
		$page = min(100000, max(1, $this->request->variable('page', 1)));
		return [$per, ($page - 1) * $per, $page];
	}

	protected function username($id)
	{
		$rows = $this->rows('SELECT username FROM ' . $this->tables['users'] . ' WHERE user_id = ' . (int) $id);
		return $rows[0]['username'] ?? '';
	}

	protected function forums()
	{
		$ids = $this->access->forums();
		$rows = $ids ? $this->rows('SELECT forum_id, parent_id, forum_name, forum_topics_approved, forum_posts_approved, mf_qa FROM ' . $this->tables['forums'] . ' WHERE ' . $this->db->sql_in_set('forum_id', $ids) . ' ORDER BY left_id') : [];
		return $this->json(['data' => array_map(function ($row) {
			return ['id' => (int) $row['forum_id'], 'parent_id' => (int) $row['parent_id'] ?: null, 'name' => access::plain($row['forum_name']), 'topics' => (int) $row['forum_topics_approved'], 'posts' => (int) $row['forum_posts_approved'], 'questions' => (bool) $row['mf_qa']];
		}, $rows)]);
	}

	protected function topic(array $row, ?array $tags = null)
	{
		$tags = $tags ?? ($this->tags->load([$row['topic_id']])[(int) $row['topic_id']] ?? []);
		return [
			'id'		=> (int) $row['topic_id'],
			'forum_id'	=> (int) $row['forum_id'],
			'title'		=> access::plain($row['topic_title']),
			'author'	=> ['id' => (int) $row['topic_poster'], 'username' => access::plain($row['topic_first_poster_name'])],
			'created'	=> gmdate('c', $row['topic_time']),
			'last_post'	=> gmdate('c', $row['topic_last_post_time']),
			'replies'	=> max(0, (int) $row['topic_posts_approved'] - 1),
			'locked'	=> $row['topic_status'] == ITEM_LOCKED,
			'solution_post_id'	=> (int) $row['mf_solved'] ?: null,
			'tags'		=> array_map([access::class, 'plain'], array_values($tags)),
			'url'		=> generate_board_url() . '/viewtopic.' . $this->php_ext . '?t=' . (int) $row['topic_id'],
		];
	}

	protected function topic_list($forum_id)
	{
		$forums = $this->access->forums();
		if ($forum_id)
		{
			$forums = array_intersect($forums, [$forum_id]);
		}
		if (!$forums)
		{
			return $forum_id ? $this->problem(404, 'not_found') : $this->json(['data' => [], 'page' => 1, 'more' => false]);
		}
		list($per, $start, $page) = $this->paging();
		$where = '';
		$words = preg_split('/\s+/u', utf8_strtolower($this->request->variable('q', '', true)), 6, PREG_SPLIT_NO_EMPTY);
		foreach (array_slice($words, 0, 5) as $word)
		{
			$where .= ' AND ' . $this->db->sql_lower_text('t.topic_title') . ' ' . $this->db->sql_like_expression($this->db->get_any_char() . $word . $this->db->get_any_char());
		}
		if ($name = $this->request->variable('tag', '', true))
		{
			$tag = $this->tags->find(utf8_clean_string($name));
			$where .= ' AND t.topic_id IN (SELECT topic_id FROM ' . $this->tables['topic_tags'] . ' WHERE tag_id = ' . ($tag ? (int) $tag['tag_id'] : 0) . ')';
		}
		$rows = $this->rows('SELECT t.* FROM ' . $this->tables['topics'] . ' t WHERE ' . $this->db->sql_in_set('t.forum_id', $forums) . ' AND t.topic_moved_id = 0 AND ' . $this->visibility->get_global_visibility_sql('topic', [], 't.') . $where . ' ORDER BY t.topic_last_post_time DESC, t.topic_id DESC', $per + 1, $start);
		$more = count($rows) > $per;
		$rows = array_slice($rows, 0, $per);
		$tags = $this->tags->load(array_column($rows, 'topic_id'));
		return $this->json(['data' => array_map(function ($row) use ($tags) { return $this->topic($row, $tags[(int) $row['topic_id']] ?? []); }, $rows), 'page' => $page, 'more' => $more]);
	}

	protected function post(array $row)
	{
		$flags = ($row['enable_bbcode'] ? OPTION_FLAG_BBCODE : 0) + ($row['enable_smilies'] ? OPTION_FLAG_SMILIES : 0) + ($row['enable_magic_url'] ? OPTION_FLAG_LINKS : 0);
		return [
			'id'		=> (int) $row['post_id'],
			'topic_id'	=> (int) $row['topic_id'],
			'author'	=> ['id' => (int) $row['poster_id'], 'username' => access::plain($row['poster_id'] == ANONYMOUS && $row['post_username'] !== '' ? $row['post_username'] : $row['username'])],
			'created'	=> gmdate('c', $row['post_time']),
			'approved'	=> $row['post_visibility'] == ITEM_APPROVED,
			'bbcode'	=> html_entity_decode($this->utils->unparse($row['post_text']), ENT_QUOTES, 'UTF-8'),
			'html'		=> generate_text_for_display($row['post_text'], $row['bbcode_uid'], $row['bbcode_bitfield'], $flags),
			'url'		=> generate_board_url() . '/viewtopic.' . $this->php_ext . '?p=' . (int) $row['post_id'] . '#p' . (int) $row['post_id'],
		];
	}

	protected function posts($topic_id)
	{
		$topic = $this->access->topic($topic_id);
		if (!$topic)
		{
			return $this->problem(404, 'not_found');
		}
		list($per, $start, $page) = $this->paging();
		$rows = $this->rows('SELECT p.*, u.username FROM ' . $this->tables['posts'] . ' p, ' . $this->tables['users'] . ' u WHERE p.topic_id = ' . (int) $topic_id . ' AND ' . $this->visibility->get_visibility_sql('post', $topic['forum_id'], 'p.') . ' AND u.user_id = p.poster_id ORDER BY p.post_time, p.post_id', $per + 1, $start);
		$more = count($rows) > $per;
		return $this->json(['data' => array_map([$this, 'post'], array_slice($rows, 0, $per)), 'page' => $page, 'more' => $more]);
	}

	protected function create($forum_id, $topic_id)
	{
		$in = json_decode((string) file_get_contents('php://input'), true);
		if (!is_array($in))
		{
			return $this->problem(400, 'bad_json');
		}
		$text = is_string($in['text'] ?? null) ? $in['text'] : '';
		$title = is_string($in['title'] ?? null) ? $in['title'] : '';
		$tags = htmlspecialchars(implode(',', array_filter((array) ($in['tags'] ?? []), 'is_string')), ENT_COMPAT, 'UTF-8');
		if (trim($text) === '' || !preg_match('//u', $text . $title . $tags))
		{
			return $this->problem(422, 'text_missing');
		}
		$done = $this->actor->write($forum_id ? (int) ($in['forum_id'] ?? 0) : 0, $topic_id, $title, $text, $tags);
		if (isset($done['error']))
		{
			$known = ['MF_ERR_NOT_FOUND' => [404, 'not_found'], 'MF_ERR_NOT_ALLOWED' => [403, 'not_allowed'], 'MF_ERR_FLOOD' => [429, 'too_fast'], 'MF_ERR_NO_SUBJECT' => [422, 'title_missing'], 'MF_ERR_TEXT' => [422, 'text_invalid'], 'MF_ERR_LIMIT' => [429, 'daily_limit']];
			list($status, $code) = $known[$done['error']];
			return $this->problem($status, $code, $done['detail'] ?? '');
		}
		return $this->json(['topic_id' => $done['topic_id'], 'post_id' => $done['post_id'], 'approved' => $done['approved'], 'url' => generate_board_url() . '/viewtopic.' . $this->php_ext . '?p=' . $done['post_id'] . '#p' . $done['post_id']], 201);
	}
}
