<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\core;

/** Meldet Ereignisse an andere Dienste. Erst vormerken, später zustellen: Ein langsamer Empfänger bremst niemanden. */
class webhooks
{
	const EVENTS = ['topic.created', 'post.created', 'topic.solved', 'user.registered', 'report.created'];
	const FORMATS = ['json', 'discord', 'slack'];

	protected $config;
	protected $db;
	protected $tables;
	protected $root_path;
	protected $php_ext;
	protected $guest_forums;

	public function __construct(\phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, array $tables, $root_path, $php_ext)
	{
		$this->config = $config;
		$this->db = $db;
		$this->tables = $tables;
		$this->root_path = $root_path;
		$this->php_ext = $php_ext;
	}

	public function listing()
	{
		$result = $this->db->sql_query('SELECT * FROM ' . $this->tables['webhooks'] . ' ORDER BY webhook_id');
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);
		return $rows ?: [];
	}

	public static function valid_url($url)
	{
		$parts = parse_url($url);
		return $parts && in_array($parts['scheme'] ?? '', ['http', 'https'], true) && !empty($parts['host']) && strlen($url) <= 2000 && !preg_match('/\s/', $url);
	}

	public function add($url, $format, array $events, $internal)
	{
		$secret = bin2hex(random_bytes(24));
		$this->db->sql_query('INSERT INTO ' . $this->tables['webhooks'] . ' ' . $this->db->sql_build_array('INSERT', [
			'url'		=> $url,
			'format'	=> in_array($format, self::FORMATS, true) ? $format : 'json',
			'events'	=> implode(',', array_intersect(self::EVENTS, $events)),
			'secret'	=> $secret,
			'internal'	=> $internal ? 1 : 0,
		]));
		return $secret;
	}

	public function remove($id)
	{
		$this->db->sql_query('DELETE FROM ' . $this->tables['webhooks'] . ' WHERE webhook_id = ' . (int) $id);
		$this->db->sql_query('DELETE FROM ' . $this->tables['jobs'] . ' WHERE webhook_id = ' . (int) $id);
	}

	/** Foren, die jeder Gast lesen darf */
	protected function public_forum($forum_id)
	{
		if ($this->guest_forums === null)
		{
			$result = $this->db->sql_query('SELECT * FROM ' . $this->tables['users'] . ' WHERE user_id = ' . ANONYMOUS);
			$guest = $this->db->sql_fetchrow($result);
			$this->db->sql_freeresult($result);
			$auth = new \phpbb\auth\auth();
			$auth->acl($guest);
			$this->guest_forums = array_keys($auth->acl_getf('f_read', true));
			$result = $this->db->sql_query('SELECT forum_id FROM ' . $this->tables['forums'] . " WHERE forum_password <> ''");
			while ($row = $this->db->sql_fetchrow($result))
			{
				$this->guest_forums = array_diff($this->guest_forums, [$row['forum_id']]);
			}
			$this->db->sql_freeresult($result);
		}
		return in_array((int) $forum_id, array_map('intval', $this->guest_forums), true);
	}

	/** @param int $forum_id 0 steht für ein Ereignis ohne Forum; das sehen nur interne Empfänger */
	public function emit($event, $forum_id, array $data)
	{
		if (empty($this->config['mf_webhooks']))
		{
			return;
		}
		foreach ($this->listing() as $hook)
		{
			if (!in_array($event, explode(',', $hook['events']), true) || (!$hook['internal'] && (!$forum_id || $event === 'report.created' || !$this->public_forum($forum_id))))
			{
				continue;
			}
			$this->queue($hook, $event, $data);
		}
	}

	public function queue(array $hook, $event, array $data)
	{
		$this->db->sql_query('INSERT INTO ' . $this->tables['jobs'] . ' ' . $this->db->sql_build_array('INSERT', [
			'webhook_id'	=> (int) $hook['webhook_id'],
			'payload'		=> json_encode(['id' => bin2hex(random_bytes(8)), 'event' => $event, 'time' => gmdate('c'), 'data' => $data], JSON_INVALID_UTF8_SUBSTITUTE),
			'next_time'		=> time(),
		]));
		self::wake($this->config, time());
	}

	/** Hintergrundarbeit spätestens zu diesem Zeitpunkt anstoßen */
	public static function wake($config, $time)
	{
		if ((int) $config['mf_next'] > $time)
		{
			$config->set('mf_next', max(1, (int) $time), false);
		}
	}

	protected function body(array $hook, array $payload)
	{
		if ($hook['format'] === 'json')
		{
			return json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
		}
		$data = $payload['data'];
		$names = ['topic.created' => '🆕', 'post.created' => '💬', 'topic.solved' => '✅', 'user.registered' => '👋', 'report.created' => '🚩', 'ping' => '🔔'];
		$title = ($names[$payload['event']] ?? '') . ' ' . ($data['title'] ?? $payload['event']);
		$by = trim(($data['author'] ?? '') . (isset($data['forum']) ? ' in ' . $data['forum'] : ''));
		if ($hook['format'] === 'discord')
		{
			$embed = array_filter(['title' => utf8_substr($title, 0, 250), 'url' => $data['url'] ?? '', 'description' => utf8_substr($data['excerpt'] ?? '', 0, 400), 'footer' => $by !== '' ? ['text' => $by] : null]);
			// Ein @everyone im Forum darf drüben niemanden rufen
			return json_encode(['embeds' => [$embed], 'allowed_mentions' => ['parse' => []]], JSON_INVALID_UTF8_SUBSTITUTE);
		}
		$safe = function ($text) { return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text); };
		return json_encode(['text' => (isset($data['url']) ? '<' . $data['url'] . '|' . str_replace('|', '/', $safe($title)) . '>' : $safe($title)) . ($by !== '' ? "\n" . $safe($by) : '') . (isset($data['excerpt']) ? "\n>" . $safe(utf8_substr($data['excerpt'], 0, 400)) : '')], JSON_INVALID_UTF8_SUBSTITUTE);
	}

	/** @return bool Zugestellt? */
	protected function send(array $hook, array $payload)
	{
		$body = $this->body($hook, $payload);
		$line = curl_init($hook['url']);
		curl_setopt_array($line, [
			CURLOPT_POST			=> true,
			CURLOPT_POSTFIELDS		=> $body,
			CURLOPT_HTTPHEADER		=> ['Content-Type: application/json', 'User-Agent: ModernForum', 'X-Forum-Event: ' . $payload['event'], 'X-Forum-Delivery: ' . $payload['id'], 'X-Forum-Signature: sha256=' . hash_hmac('sha256', $body, $hook['secret'])],
			CURLOPT_RETURNTRANSFER	=> true,
			CURLOPT_FOLLOWLOCATION	=> false,
			CURLOPT_PROTOCOLS		=> CURLPROTO_HTTP | CURLPROTO_HTTPS,
			CURLOPT_CONNECTTIMEOUT	=> 4,
			CURLOPT_TIMEOUT			=> 8,
			CURLOPT_MAXFILESIZE		=> 1048576,
		]);
		curl_exec($line);
		$status = (int) curl_getinfo($line, CURLINFO_RESPONSE_CODE);
		$this->db->sql_query('UPDATE ' . $this->tables['webhooks'] . ' SET ' . $this->db->sql_build_array('UPDATE', ['last_status' => $status ? (string) $status : substr(preg_replace('/[^\x20-\x7e]/', '', curl_error($line)), 0, 90), 'last_time' => time()]) . ' WHERE webhook_id = ' . (int) $hook['webhook_id']);
		return $status >= 200 && $status < 300;
	}

	/** Fällige zustellen, höchstens zehn je Lauf. Nach fünf Versuchen über etwa einen Tag wird aufgegeben. */
	public function deliver()
	{
		$hooks = array_column($this->listing(), null, 'webhook_id');
		$result = $this->db->sql_query_limit('SELECT * FROM ' . $this->tables['jobs'] . ' WHERE next_time <= ' . time() . ' ORDER BY job_id', 10);
		$jobs = $this->db->sql_fetchrowset($result) ?: [];
		$this->db->sql_freeresult($result);
		foreach ($jobs as $job)
		{
			$hook = $hooks[$job['webhook_id']] ?? null;
			if (!$hook || $this->send($hook, json_decode($job['payload'], true)) || $job['tries'] >= 4)
			{
				$this->db->sql_query('DELETE FROM ' . $this->tables['jobs'] . ' WHERE job_id = ' . (int) $job['job_id']);
				continue;
			}
			$this->db->sql_query('UPDATE ' . $this->tables['jobs'] . ' SET tries = tries + 1, next_time = ' . (time() + [60, 600, 7200, 86400][$job['tries']]) . ' WHERE job_id = ' . (int) $job['job_id']);
		}
	}
}
