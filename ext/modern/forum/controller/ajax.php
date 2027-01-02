<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\controller;

use modern\forum\core\access;
use modern\forum\core\reactions;
use Symfony\Component\HttpFoundation\JsonResponse;

/** Anfragen der Skripte. Schreibende verlangen POST, Anmeldung und das Formularzeichen. */
class ajax
{
	const STOP_WORDS = ['aber', 'alle', 'auch', 'beim', 'bitte', 'dann', 'dass', 'dein', 'denn', 'dies', 'diese', 'doch', 'durch', 'eine', 'einem', 'einen', 'einer', 'funktioniert', 'frage', 'geht', 'gibt', 'haben', 'hallo', 'hilfe', 'ich', 'kann', 'kein', 'keine', 'mehr', 'mein', 'meine', 'nach', 'nicht', 'noch', 'oder', 'problem', 'probleme', 'sein', 'sich', 'sind', 'über', 'und', 'unter', 'vom', 'wann', 'warum', 'wenn', 'werden', 'wie', 'wird', 'about', 'after', 'does', 'from', 'have', 'help', 'into', 'issue', 'need', 'please', 'question', 'that', 'this', 'what', 'when', 'where', 'with', 'work', 'working'];

	protected $access;
	protected $auth;
	protected $config;
	protected $db;
	protected $language;
	protected $notifications;
	protected $push;
	protected $reactions;
	protected $request;
	protected $urls;
	protected $user;
	protected $visibility;
	protected $webhooks;
	protected $tables;
	protected $index;
	protected $php_ext;

	public function __construct(access $access, \phpbb\auth\auth $auth, \phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, \phpbb\language\language $language, \phpbb\notification\manager $notifications, \modern\forum\core\push $push, reactions $reactions, \phpbb\request\request $request, \modern\forum\core\urls $urls, \phpbb\user $user, \phpbb\content_visibility $visibility, \modern\forum\core\webhooks $webhooks, array $tables, $php_ext)
	{
		$this->access = $access;
		$this->auth = $auth;
		$this->config = $config;
		$this->db = $db;
		$this->language = $language;
		$this->notifications = $notifications;
		$this->push = $push;
		$this->reactions = $reactions;
		$this->request = $request;
		$this->urls = $urls;
		$this->user = $user;
		$this->visibility = $visibility;
		$this->webhooks = $webhooks;
		$this->tables = $tables;
		$this->php_ext = $php_ext;
	}

	public function set_index($index)
	{
		$this->index = $index;
	}

	protected function json($data, $status = 200)
	{
		$response = new JsonResponse(null, $status, ['Cache-Control' => 'private, no-store']);
		$response->setEncodingOptions(JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
		return $response->setData($data);
	}

	protected function denied($status = 403)
	{
		return $this->json(['error' => html_entity_decode($this->language->lang('MF_FAILED'), ENT_QUOTES, 'UTF-8')], $status);
	}

	protected function may_write($feature)
	{
		return $this->access->on($feature) && $this->access->member() && $this->access->check_token($this->request->variable('token', ''));
	}

	protected function url($url)
	{
		return append_sid(generate_board_url() . '/' . $url, false, false);
	}

	protected function topic_url($id, $title)
	{
		$this->urls->know('t', $id, $title);
		return append_sid(generate_board_url() . '/' . $this->urls->nice('viewtopic.' . $this->php_ext . '?t=' . (int) $id), false, false);
	}

	/* ---- Reaktionen und Lösungen ---- */

	public function react()
	{
		$name = $this->request->variable('reaction', '');
		$post = $this->may_write('reactions') ? $this->access->post($this->request->variable('post', 0)) : null;
		$topic = $post ? $this->access->topic($post['topic_id']) : null;
		if (!$topic || !isset($this->reactions->offered()[$name]) && !isset(reactions::ALL[$name]) || $post['post_visibility'] != ITEM_APPROVED || $post['poster_id'] == $this->user->data['user_id'])
		{
			return $this->denied();
		}
		$list = $this->reactions->toggle($post, $topic, $name);
		return $this->json(['html' => $this->reactions->html($post['post_id'], $list, true)]);
	}

	public function solve()
	{
		$post = $this->may_write('solved') ? $this->access->post($this->request->variable('post', 0)) : null;
		$topic = $post ? $this->access->topic($post['topic_id']) : null;
		if (!$topic || $post['post_visibility'] != ITEM_APPROVED || $post['post_id'] == $topic['topic_first_post_id'] || !\modern\forum\event\posts::may_solve($this->auth, $this->user, $topic))
		{
			return $this->denied();
		}
		$type = 'modern.forum.notification.type.solved';
		$undo = $topic['mf_solved'] == $post['post_id'];
		$this->db->sql_query('UPDATE ' . $this->tables['topics'] . ' SET mf_solved = ' . ($undo ? 0 : (int) $post['post_id']) . ' WHERE topic_id = ' . (int) $topic['topic_id']);
		if ($topic['mf_solved'])
		{
			$this->notifications->delete_notifications($type, (int) $topic['mf_solved']);
		}
		if (!$undo && $post['poster_id'] != ANONYMOUS && $post['poster_id'] != $this->user->data['user_id'])
		{
			$this->notifications->add_notifications($type, [
				'post_id'		=> (int) $post['post_id'],
				'topic_id'		=> (int) $post['topic_id'],
				'forum_id'		=> (int) $post['forum_id'],
				'receiver'		=> (int) $post['poster_id'],
				'actor'			=> (int) $this->user->data['user_id'],
				'others'		=> 0,
				'topic_title'	=> $topic['topic_title'],
			]);
		}
		if (!$undo)
		{
			$this->webhooks->emit('topic.solved', (int) $topic['forum_id'], [
				'topic_id'	=> (int) $topic['topic_id'],
				'post_id'	=> (int) $post['post_id'],
				'title'		=> access::plain($topic['topic_title']),
				'forum'		=> access::plain($topic['forum_name']),
				'author'	=> access::plain($this->user->data['username']),
				'excerpt'	=> $this->access->excerpt($post['post_text'], 300),
				'url'		=> generate_board_url() . '/viewtopic.' . $this->php_ext . '?p=' . (int) $post['post_id'] . '#p' . (int) $post['post_id'],
			]);
		}
		return $this->json(['solved' => !$undo]);
	}

	/* ---- Lesen ---- */

	public function news()
	{
		$topic = $this->access->on('live') ? $this->access->topic($this->request->variable('topic', 0)) : null;
		if (!$topic)
		{
			return $this->denied();
		}
		$sql = 'SELECT COUNT(post_id) AS number, MAX(post_id) AS last
			FROM ' . $this->tables['posts'] . '
			WHERE topic_id = ' . (int) $topic['topic_id'] . '
				AND post_id > ' . max(0, $this->request->variable('after', 0)) . '
				AND ' . $this->visibility->get_visibility_sql('post', $topic['forum_id']);
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		$last = (int) $row['last'];
		return $this->json(['count' => (int) $row['number'], 'last' => $last, 'url' => $last ? $this->url('viewtopic.' . $this->php_ext . '?p=' . $last) . '#p' . $last : '']);
	}

	public function preview()
	{
		$topic = $this->access->on('preview') ? $this->access->topic($this->request->variable('topic', 0)) : null;
		if (!$topic)
		{
			return $this->denied();
		}
		$ids = array_unique(array_filter([(int) $topic['topic_first_post_id'], (int) $topic['topic_last_post_id'], $this->access->on('solved') ? (int) $topic['mf_solved'] : 0]));
		$sql = 'SELECT p.post_id, p.post_text, p.post_time, p.post_username, p.poster_id, u.username
			FROM ' . $this->tables['posts'] . ' p, ' . $this->tables['users'] . ' u
			WHERE ' . $this->db->sql_in_set('p.post_id', $ids) . '
				AND p.topic_id = ' . (int) $topic['topic_id'] . '
				AND p.post_visibility = ' . ITEM_APPROVED . '
				AND u.user_id = p.poster_id';
		$result = $this->db->sql_query($sql);
		$posts = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$posts[(int) $row['post_id']] = [
				'author'	=> access::plain($row['poster_id'] == ANONYMOUS && $row['post_username'] ? $row['post_username'] : $row['username']),
				'time'		=> access::plain($this->user->format_date($row['post_time'])),
				'text'		=> $this->access->excerpt($row['post_text'], $row['post_id'] == $topic['topic_first_post_id'] ? 280 : 160),
			];
		}
		$this->db->sql_freeresult($result);

		$solved = $this->access->on('solved') ? $posts[(int) $topic['mf_solved']] ?? null : null;
		return $this->json([
			'first'	=> $posts[(int) $topic['topic_first_post_id']] ?? null,
			'last'	=> !$solved && $topic['topic_last_post_id'] != $topic['topic_first_post_id'] ? $posts[(int) $topic['topic_last_post_id']] ?? null : null,
			'solved'	=> $solved,
		]);
	}

	/* ---- Entwürfe ---- */

	public function draft()
	{
		$key = $this->request->variable('key', '');
		if (!$this->may_write('drafts') || !preg_match('/^[nrem][1-9]\d{0,9}$/', $key))
		{
			return $this->denied();
		}
		$subject = html_entity_decode($this->request->variable('subject', '', true), ENT_COMPAT, 'UTF-8');
		$message = html_entity_decode($this->request->variable('message', '', true), ENT_COMPAT, 'UTF-8');
		$user_id = (int) $this->user->data['user_id'];
		$where = ' WHERE user_id = ' . $user_id . " AND draft_key = '" . $this->db->sql_escape($key) . "'";

		if (trim($message) === '' || strlen($message) > 500000)
		{
			$this->db->sql_query('DELETE FROM ' . $this->tables['drafts'] . $where);
			return $this->json(['time' => '']);
		}
		// JSON ohne Umlaute und Emoji im Klartext: passt in jede Datenbank, auch ohne utf8mb4
		$row = ['draft_data' => json_encode(['subject' => $subject, 'message' => $message], JSON_INVALID_UTF8_SUBSTITUTE), 'draft_time' => time()];
		$this->db->sql_transaction('begin');
		$this->db->sql_query('DELETE FROM ' . $this->tables['drafts'] . $where . ' OR (user_id = ' . $user_id . ' AND draft_time < ' . (time() - 5184000) . ')');
		$this->db->sql_query('INSERT INTO ' . $this->tables['drafts'] . ' ' . $this->db->sql_build_array('INSERT', $row + ['user_id' => $user_id, 'draft_key' => $key]));
		$this->db->sql_transaction('commit');
		return $this->json(['time' => $this->user->format_date(time(), 'H:i', true)]);
	}

	/* ---- Suchen ---- */

	protected function words($text, $min, $max)
	{
		$words = preg_split('/[^\pL\pN_.#-]+/u', utf8_strtolower(html_entity_decode($text, ENT_QUOTES, 'UTF-8')), -1, PREG_SPLIT_NO_EMPTY);
		$words = array_values(array_unique(array_filter(array_map(function ($word) { return trim($word, '.-'); }, (array) $words), function ($word) use ($min) { return utf8_strlen($word) >= $min; })));
		return array_slice($words, 0, $max);
	}

	protected function like($column, $word)
	{
		$any = $this->db->get_any_char();
		return $this->db->sql_lower_text($column) . ' ' . $this->db->sql_like_expression($any . htmlspecialchars($word, ENT_COMPAT, 'UTF-8') . $any);
	}

	protected function topics($where, $order, $limit)
	{
		$forums = $this->access->forums('f_search');
		if (!$forums)
		{
			return [];
		}
		$sql = 'SELECT t.topic_id, t.topic_title, t.topic_last_post_time, t.topic_posts_approved, t.mf_solved, f.forum_name
			FROM ' . $this->tables['topics'] . ' t, ' . $this->tables['forums'] . ' f
			WHERE ' . $this->db->sql_in_set('t.forum_id', $forums) . '
				AND f.forum_id = t.forum_id
				AND t.topic_moved_id = 0
				AND ' . $this->visibility->get_global_visibility_sql('topic', [], 't.') . '
				AND ' . $where . '
			ORDER BY ' . $order . ' t.topic_last_post_time DESC';
		$result = $this->db->sql_query_limit($sql, $limit);
		$topics = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$topics[] = [
				'id'		=> (int) $row['topic_id'],
				'title'		=> access::plain(censor_text($row['topic_title'])),
				'note'		=> access::plain($row['forum_name']) . ', ' . access::plain($this->language->lang('MF_REPLIES', max(0, $row['topic_posts_approved'] - 1))),
				'url'		=> $this->topic_url($row['topic_id'], $row['topic_title']),
				'solved'	=> $this->access->on('solved') && $row['mf_solved'],
			];
		}
		$this->db->sql_freeresult($result);
		return $topics;
	}

	public function search()
	{
		if (!$this->access->on('search') || !$this->config['load_search'] || !$this->auth->acl_get('u_search'))
		{
			return $this->denied();
		}
		$words = $this->words($this->request->variable('q', '', true), 1, 6);
		if (!$words || utf8_strlen(implode('', $words)) < 2)
		{
			return $this->json(['topics' => [], 'forums' => [], 'users' => [], 'posts' => []]);
		}

		$title = $forum = [];
		foreach ($words as $word)
		{
			$title[] = $this->like('t.topic_title', $word);
			$forum[] = $this->like('forum_name', $word);
		}
		$any = $this->db->get_any_char();
		$begins = $this->db->sql_lower_text('t.topic_title') . ' ' . $this->db->sql_like_expression(htmlspecialchars($words[0], ENT_COMPAT, 'UTF-8') . $any);
		$topics = $this->topics(implode(' AND ', $title), 'CASE WHEN ' . $begins . ' THEN 0 ELSE 1 END,', 8);

		$forums = $users = [];
		$listed = array_intersect($this->access->forums(), array_map('intval', array_keys($this->auth->acl_getf('f_list', true))));
		if ($listed)
		{
			$sql = 'SELECT forum_id, forum_name
				FROM ' . $this->tables['forums'] . '
				WHERE ' . $this->db->sql_in_set('forum_id', $listed) . ' AND ' . implode(' AND ', $forum) . '
				ORDER BY left_id';
			$result = $this->db->sql_query_limit($sql, 4);
			while ($row = $this->db->sql_fetchrow($result))
			{
				$this->urls->know('f', $row['forum_id'], $row['forum_name']);
				$forums[] = ['title' => access::plain($row['forum_name']), 'url' => $this->url($this->urls->nice('viewforum.' . $this->php_ext . '?f=' . (int) $row['forum_id']))];
			}
			$this->db->sql_freeresult($result);
		}
		if ($this->auth->acl_get('u_viewprofile'))
		{
			foreach ($this->members(implode(' ', $words), 4) as $row)
			{
				$users[] = ['title' => access::plain($row['username']), 'url' => $this->url('memberlist.' . $this->php_ext . '?mode=viewprofile&u=' . (int) $row['user_id'])];
			}
		}
		return $this->json(['topics' => $topics, 'forums' => $forums, 'users' => $users, 'posts' => $this->posts(array_column($topics, 'id'))]);
	}

	/** Treffer im Text, die nicht schon über den Titel gefunden sind */
	protected function posts(array $known)
	{
		if (!$this->index->available())
		{
			return [];
		}
		$found = $this->index->search($this->request->variable('q', '', true), [], 'best', 60);
		$posts = [];
		foreach ($this->index->by_topic($found['rows']) as $row)
		{
			if (!in_array((int) $row['topic_id'], $known, true) && count($posts) < 5)
			{
				$posts[] = [
					'title'		=> access::plain(censor_text($row['topic_title'])),
					'parts'		=> $this->index->snippet($row['post_text'], $found['words'], 90),
					'url'		=> $this->url('viewtopic.' . $this->php_ext . '?p=' . (int) $row['post_id']) . '#p' . (int) $row['post_id'],
					'solved'	=> $this->access->on('solved') && $row['mf_solved'],
				];
			}
		}
		return $posts;
	}

	public function similar()
	{
		if (!$this->access->on('similar') || !$this->config['load_search'] || !$this->auth->acl_get('u_search'))
		{
			return $this->denied();
		}
		$words = array_values(array_diff($this->words($this->request->variable('q', '', true), 3, 12), self::STOP_WORDS));
		$words = array_slice($words, 0, 6);
		if (!$words)
		{
			return $this->json(['topics' => []]);
		}
		// Ähnlich heißt: mindestens die Hälfte der tragenden Wörter kommt im Titel vor
		$score = [];
		foreach ($words as $word)
		{
			$score[] = 'CASE WHEN ' . $this->like('t.topic_title', $word) . ' THEN 1 ELSE 0 END';
		}
		$score = '(' . implode(' + ', $score) . ')';
		return $this->json(['topics' => $this->topics($score . ' >= ' . (int) ceil(count($words) / 2), $score . ' DESC,', 4)]);
	}

	protected function members($text, $limit)
	{
		$clean = utf8_clean_string($text);
		if ($clean === '')
		{
			return [];
		}
		$any = $this->db->get_any_char();
		$begins = 'username_clean ' . $this->db->sql_like_expression($clean . $any);
		$sql = 'SELECT user_id, username
			FROM ' . $this->tables['users'] . '
			WHERE (' . $begins . ' OR username_clean ' . $this->db->sql_like_expression($any . ' ' . $clean . $any) . ')
				AND ' . $this->db->sql_in_set('user_type', [USER_NORMAL, USER_FOUNDER]) . '
			ORDER BY CASE WHEN ' . $begins . ' THEN 0 ELSE 1 END, user_lastvisit DESC';
		$result = $this->db->sql_query_limit($sql, $limit);
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);
		return $rows;
	}

	public function users()
	{
		if (!$this->access->on('mentions') || !$this->access->member())
		{
			return $this->denied();
		}
		$names = [];
		foreach ($this->members($this->request->variable('q', '', true), 6) as $row)
		{
			$names[] = access::plain($row['username']);
		}
		return $this->json(['users' => $names]);
	}

	/* ---- Push ---- */

	public function push()
	{
		if (!$this->may_write('app'))
		{
			return $this->denied();
		}
		$endpoint = html_entity_decode($this->request->variable('endpoint', ''), ENT_QUOTES, 'UTF-8');
		$user_id = (int) $this->user->data['user_id'];
		if ($this->request->variable('off', false))
		{
			$this->push->forget($endpoint, $user_id);
			return $this->json(['on' => false]);
		}
		if (!$this->push->subscribe($user_id, $endpoint, $this->request->variable('p256dh', ''), $this->request->variable('auth', '')))
		{
			return $this->denied(400);
		}

		// Beim ersten Gerät alle Arten einschalten, danach gilt, was das Mitglied in den Einstellungen gewählt hat
		$method = 'notification.method.modern_push';
		$result = $this->db->sql_query_limit('SELECT item_type FROM ' . $this->tables['user_notifications'] . ' WHERE user_id = ' . $user_id . " AND method = '" . $method . "'", 1);
		$known = $this->db->sql_fetchfield('item_type');
		$this->db->sql_freeresult($result);
		if (!$known)
		{
			foreach ($this->notifications->get_subscription_types() as $group)
			{
				foreach ($group as $type => $unused)
				{
					$this->notifications->add_subscription($type, 0, $method, $user_id);
				}
			}
		}
		return $this->json(['on' => true]);
	}
}
