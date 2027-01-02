<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\cron;

use modern\forum\core\access;
use modern\forum\core\inbox;

/** Alle Hintergrundarbeiten. phpBB ruft sie bei Seitenaufrufen an oder per Cronjob über „phpbbcli.php cron:run“. */
class worker extends \phpbb\cron\task\base
{
	protected $access;
	protected $actor;
	protected $config;
	protected $db;
	protected $log;
	protected $mailer;
	protected $notifications;
	protected $privacy;
	protected $trust;
	protected $visibility;
	protected $webhooks;
	protected $tables;
	protected $talks;
	protected $index;
	protected $root_path;
	protected $php_ext;

	public function __construct(access $access, \modern\forum\core\actor $actor, \phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, \phpbb\log\log_interface $log, \modern\forum\core\mailer $mailer, \phpbb\notification\manager $notifications, \modern\forum\core\privacy $privacy, \modern\forum\core\trust $trust, \phpbb\content_visibility $visibility, \modern\forum\core\webhooks $webhooks, array $tables, $root_path, $php_ext)
	{
		$this->access = $access;
		$this->actor = $actor;
		$this->config = $config;
		$this->db = $db;
		$this->log = $log;
		$this->mailer = $mailer;
		$this->notifications = $notifications;
		$this->privacy = $privacy;
		$this->trust = $trust;
		$this->visibility = $visibility;
		$this->webhooks = $webhooks;
		$this->tables = $tables;
		$this->root_path = $root_path;
		$this->php_ext = $php_ext;
	}

	public function is_runnable()
	{
		return true;
	}

	public function set_tools($talks, $index)
	{
		$this->talks = $talks;
		$this->index = $index;
	}

	public function should_run()
	{
		return (int) $this->config['mf_next'] <= time();
	}

	public function run()
	{
		// Erst weit nach vorn stellen: Was während des Laufs dazukommt, zieht den Zeitpunkt selbst wieder vor
		$this->config->set('mf_next', time() + 3600, false);
		foreach (['publish', 'remind', 'read_inbox', 'deliver', 'digest', 'daily', 'index'] as $job)
		{
			try
			{
				$this->$job();
			}
			catch (\Throwable $e)
			{
				// Ein Fehler in einer Arbeit darf die anderen nicht aufhalten
				$this->log->add('critical', ANONYMOUS, '', 'LOG_MODERN_FORUM_JOB', false, [$job, htmlspecialchars($e->getMessage(), ENT_COMPAT, 'UTF-8')]);
			}
		}
		$this->plan();
	}

	protected function rows($sql, $limit)
	{
		$result = $this->db->sql_query_limit($sql, $limit);
		$rows = $this->db->sql_fetchrowset($result) ?: [];
		$this->db->sql_freeresult($result);
		return $rows;
	}

	protected function plan()
	{
		$next = [(int) $this->config['mf_daily'] + 86400];
		if ($this->config['mf_inbox'])
		{
			$next[] = (int) $this->config['mf_inbox_time'] + 120;
		}
		foreach (['SELECT MIN(publish_time) AS t FROM ' . $this->tables['scheduled'] . " WHERE problem = ''", 'SELECT MIN(remind_time) AS t FROM ' . $this->tables['saved'] . ' WHERE remind_time > 0', 'SELECT MIN(next_time) AS t FROM ' . $this->tables['jobs']] as $sql)
		{
			$row = $this->rows($sql, 1);
			if ($row && $row[0]['t'])
			{
				$next[] = (int) $row[0]['t'];
			}
		}
		if ($this->config['mf_fulltext'] && $this->config['mf_index_at'] != 0)
		{
			$next[] = time() + 15;
		}
		if ($this->digest_due(1))
		{
			$next[] = time() + 60;
		}
		\modern\forum\core\webhooks::wake($this->config, max(time() + 15, min($next)));
	}

	/* ---- Geplante Themen ---- */

	protected function publish()
	{
		foreach ($this->rows('SELECT * FROM ' . $this->tables['scheduled'] . ' WHERE publish_time <= ' . time() . " AND problem = '' ORDER BY publish_time", 10) as $row)
		{
			$this->publish_one($row);
		}
	}

	/** @return array|null Ergebnis von actor::submit() */
	public function publish_one(array $row)
	{
		// Vor dem Abschicken austragen, sonst erschiene das Thema nach einem Abbruch doppelt
		$this->db->sql_query('DELETE FROM ' . $this->tables['scheduled'] . ' WHERE scheduled_id = ' . (int) $row['scheduled_id']);
		if (!$this->db->sql_affectedrows())
		{
			return null;
		}
		$done = $this->actor->run($row['user_id'], function () use ($row) {
			if (!$this->actor->may_publish($row['forum_id']))
			{
				return null;
			}
			$stored = json_decode($row['post_data'], true);
			$data = $stored['data'];
			$data['post_time'] = 0;
			return $this->actor->submit('post', $row['title'], $stored['type'], (array) $stored['poll'], $data, $stored['tags']);
		});
		if (!$done)
		{
			unset($row['scheduled_id']);
			$this->db->sql_query('INSERT INTO ' . $this->tables['scheduled'] . ' ' . $this->db->sql_build_array('INSERT', array_merge($row, ['problem' => 'MF_ERR_NOT_ALLOWED'])));
		}
		return $done;
	}

	/* ---- Erinnerungen ---- */

	protected function remind()
	{
		$type = 'modern.forum.notification.type.reminder';
		$rows = $this->rows('SELECT s.*, t.topic_title, t.forum_id FROM ' . $this->tables['saved'] . ' s, ' . $this->tables['topics'] . ' t WHERE s.remind_time > 0 AND s.remind_time <= ' . time() . ' AND t.topic_id = s.topic_id', 50);
		foreach ($rows as $row)
		{
			$this->db->sql_query('UPDATE ' . $this->tables['saved'] . ' SET remind_time = 0 WHERE user_id = ' . (int) $row['user_id'] . ' AND post_id = ' . (int) $row['post_id']);
			if ($this->config['mf_saved'])
			{
				$this->notifications->delete_notifications($type, (int) $row['post_id'], false, (int) $row['user_id']);
				$this->notifications->add_notifications($type, ['post_id' => (int) $row['post_id'], 'topic_id' => (int) $row['topic_id'], 'forum_id' => (int) $row['forum_id'], 'receiver' => (int) $row['user_id'], 'actor' => (int) $row['user_id'], 'others' => 0, 'topic_title' => $row['topic_title'], 'note' => $row['note']]);
			}
		}
		// Merkzettel, deren Thema es nicht mehr gibt
		$this->db->sql_query('UPDATE ' . $this->tables['saved'] . ' SET remind_time = 0 WHERE remind_time > 0 AND remind_time <= ' . time());
	}

	/* ---- Antworten per E-Mail ---- */

	protected function read_inbox()
	{
		if (!$this->config['mf_inbox'] || $this->config['mf_inbox_time'] > time() - 110)
		{
			return;
		}
		$this->config->set('mf_inbox_time', time(), false);
		$inbox = new inbox();
		$inbox->open($this->config['mf_inbox_host'], $this->config['mf_inbox_port'], $this->config['mf_inbox_tls'], $this->config['mf_inbox_user'], html_entity_decode($this->config['mf_inbox_pass'], ENT_COMPAT, 'UTF-8'));
		try
		{
			foreach ($inbox->unread(20) as $id)
			{
				$this->receive($inbox->take($id));
			}
		}
		finally
		{
			$inbox->close();
		}
	}

	/** @return string Was mit der Mail geschah */
	public function receive($raw)
	{
		list($headers) = inbox::split($raw);
		$auto = strtolower($headers['auto-submitted'] ?? 'no');
		if ($auto !== 'no' || isset($headers['x-phpbb-origin']) || isset($headers['x-autoreply']) || in_array(strtolower($headers['precedence'] ?? ''), ['bulk', 'junk', 'auto_reply'], true))
		{
			return 'automatic';
		}
		$target = null;
		foreach (['to', 'cc', 'delivered-to', 'x-original-to', 'envelope-to'] as $name)
		{
			$target = $target ?: $this->mailer->read_reply_address($headers[$name] ?? '');
		}
		if (!$target)
		{
			return 'no address';
		}
		$user = $this->actor->load($target[0]);
		// Die geheime Adresse allein reicht nicht, der Absender muss auch stimmen
		if (!$user || strtolower($user['user_email']) !== inbox::address($headers['from'] ?? ''))
		{
			return 'wrong sender';
		}
		$text = inbox::new_text(inbox::text($raw), $this->mailer->lang($user['user_lang'], 'REPLY_MARK'));
		$done = $text === '' ? ['error' => 'MF_ERR_EMPTY'] : $this->actor->run($target[0], function () use ($target, $text) {
			return $this->actor->write(0, $target[1], '', $text);
		});
		if (isset($done['error']))
		{
			$this->mail($user, 'reply_failed', ['REASON' => $this->mailer->lang($user['user_lang'], $done['error']) . (isset($done['detail']) ? ' ' . $done['detail'] : ''), 'TEXT' => $text, 'U_TARGET' => generate_board_url() . '/viewtopic.' . $this->php_ext . '?t=' . (int) $target[1]]);
			return $done['error'];
		}
		return $done ? 'posted' : 'wrong sender';
	}

	protected function mail(array $user, $template, array $vars)
	{
		if (!class_exists('messenger'))
		{
			include $this->root_path . 'includes/functions_messenger.' . $this->php_ext;
		}
		$messenger = new \messenger(false);
		$messenger->template('@modern_forum/' . $template, $user['user_lang']);
		$messenger->to($user['user_email'], html_entity_decode($user['username'], ENT_COMPAT, 'UTF-8'));
		$messenger->assign_vars($vars + ['USERNAME' => html_entity_decode($user['username'], ENT_COMPAT, 'UTF-8')]);
		$messenger->headers('Auto-Submitted: auto-generated');
		return $messenger->send(NOTIFY_EMAIL);
	}

	/* ---- Andere Dienste ---- */

	protected function deliver()
	{
		$this->webhooks->deliver();
	}

	/* ---- Zusammenfassung ---- */

	protected function digest_due($limit)
	{
		if (!$this->config['mf_digest'] || !$this->config['email_enable'])
		{
			return [];
		}
		return $this->rows('SELECT user_id, username, user_email, user_lang, mf_digest, mf_digest_time FROM ' . $this->tables['users'] . '
			WHERE mf_digest > 0 AND mf_digest_time <= ' . time() . ' - mf_digest * 86400 AND ' . $this->db->sql_in_set('user_type', [USER_NORMAL, USER_FOUNDER]) . " AND user_email <> '' ORDER BY mf_digest_time", $limit);
	}

	protected function digest()
	{
		foreach ($this->digest_due(15) as $user)
		{
			$since = max((int) $user['mf_digest_time'], time() - 86400 * (int) $user['mf_digest']);
			$this->db->sql_query('UPDATE ' . $this->tables['users'] . ' SET mf_digest_time = ' . time() . ' WHERE user_id = ' . (int) $user['user_id']);
			$items = $this->actor->run($user['user_id'], function () use ($user, $since) {
				return $this->digest_items($user, $since);
			});
			if ($items)
			{
				$this->mailer->items = $items;
				$this->mailer->item_text = implode("\n\n", array_map(function ($item) { return $item['title'] . "\n" . $item['note'] . "\n" . $item['url']; }, $items));
				$this->mail($user, 'digest', ['LIST' => $this->mailer->item_text, 'MF_DIGEST' => '1', 'PERIOD' => $this->mailer->lang($user['user_lang'], $user['mf_digest'] == 1 ? 'DAY' : 'WEEK')]);
				$this->mailer->items = [];
				$this->mailer->item_text = '';
			}
		}
	}

	protected function digest_items(array $user, $since)
	{
		$forums = $this->access->forums();
		if (!$forums)
		{
			return [];
		}
		$rows = $this->rows('SELECT t.topic_id, t.topic_title, t.topic_posts_approved, t.topic_first_poster_name, t.mf_solved, f.forum_name
			FROM ' . $this->tables['topics'] . ' t, ' . $this->tables['forums'] . ' f
			WHERE t.topic_time > ' . (int) $since . ' AND t.topic_moved_id = 0 AND t.topic_poster <> ' . (int) $user['user_id'] . '
				AND t.topic_visibility = ' . ITEM_APPROVED . '
				AND ' . $this->db->sql_in_set('t.forum_id', $forums) . '
				AND f.forum_id = t.forum_id
				AND t.topic_id NOT IN (SELECT topic_id FROM ' . $this->tables['muted'] . ' WHERE user_id = ' . (int) $user['user_id'] . ')
			ORDER BY t.topic_posts_approved DESC, t.topic_time DESC', 8);
		return array_map(function ($row) use ($user) {
			$replies = max(0, $row['topic_posts_approved'] - 1);
			return [
				'title'	=> access::plain(censor_text($row['topic_title'])),
				'url'	=> generate_board_url() . '/viewtopic.' . $this->php_ext . '?t=' . (int) $row['topic_id'],
				'note'	=> access::plain($row['forum_name']) . ', ' . sprintf($this->mailer->lang($user['user_lang'], $replies === 1 ? 'REPLY' : 'REPLIES'), $replies) . ($row['mf_solved'] && $this->config['mf_solved'] ? ', ' . $this->mailer->lang($user['user_lang'], 'SOLVED') : ''),
			];
		}, $rows);
	}

	/* ---- Suche ---- */

	protected function index()
	{
		if ($this->config['mf_fulltext'] && $this->config['mf_index_at'] != 0)
		{
			$this->index->build(5);
		}
	}

	/* ---- Einmal am Tag ---- */

	protected function daily()
	{
		if ($this->config['mf_daily'] > time() - 86400 + 60)
		{
			return;
		}
		$this->config->set('mf_daily', time(), false);
		$this->privacy->delete_due();
		$this->privacy->tidy();
		$this->trust->promote();
		$this->talks->tidy();
	}
}
