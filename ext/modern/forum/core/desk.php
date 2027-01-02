<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\core;

/** Arbeitsliste der Moderation: offene Meldungen und Beiträge, die auf Freischaltung warten */
class desk
{
	protected $auth;
	protected $db;
	protected $log;
	protected $notifications;
	protected $user;
	protected $visibility;
	protected $tables;
	protected $root_path;
	protected $php_ext;

	public function __construct(\phpbb\auth\auth $auth, \phpbb\db\driver\driver_interface $db, \phpbb\log\log_interface $log, \phpbb\notification\manager $notifications, \phpbb\user $user, \phpbb\content_visibility $visibility, array $tables, $root_path, $php_ext)
	{
		$this->auth = $auth;
		$this->db = $db;
		$this->log = $log;
		$this->notifications = $notifications;
		$this->user = $user;
		$this->visibility = $visibility;
		$this->tables = $tables;
		$this->root_path = $root_path;
		$this->php_ext = $php_ext;
	}

	public function forums($permission)
	{
		return array_map('intval', array_keys($this->auth->acl_getf($permission, true)));
	}

	protected function queue_where()
	{
		$forums = $this->forums('m_approve');
		return $forums ? $this->db->sql_in_set('p.forum_id', $forums) . ' AND ' . $this->db->sql_in_set('p.post_visibility', [ITEM_UNAPPROVED, ITEM_REAPPROVE]) : '';
	}

	protected function report_where()
	{
		$forums = $this->forums('m_report');
		return $forums ? 'r.report_closed = 0 AND r.pm_id = 0 AND p.post_id = r.post_id AND ' . $this->db->sql_in_set('p.forum_id', $forums) : '';
	}

	public function count()
	{
		$number = 0;
		if ($where = $this->queue_where())
		{
			$result = $this->db->sql_query('SELECT COUNT(p.post_id) AS n FROM ' . $this->tables['posts'] . ' p WHERE ' . $where);
			$number += (int) $this->db->sql_fetchfield('n');
			$this->db->sql_freeresult($result);
		}
		if ($where = $this->report_where())
		{
			$result = $this->db->sql_query('SELECT COUNT(r.report_id) AS n FROM ' . $this->tables['reports'] . ' r, ' . $this->tables['posts'] . ' p WHERE ' . $where);
			$number += (int) $this->db->sql_fetchfield('n');
			$this->db->sql_freeresult($result);
		}
		return $number;
	}

	/** Älteste zuerst, damit nichts liegen bleibt */
	public function listing($limit = 30)
	{
		$select = 'p.post_id, p.topic_id, p.forum_id, p.poster_id, p.post_username, p.post_subject, p.post_text, p.post_time, p.post_visibility, t.topic_title, t.topic_first_post_id, f.forum_name, u.username, u.user_colour, u.user_posts, u.user_regdate, u.user_warnings';
		$join = ' AND t.topic_id = p.topic_id AND f.forum_id = p.forum_id AND u.user_id = p.poster_id';
		$from = $this->tables['posts'] . ' p, ' . $this->tables['topics'] . ' t, ' . $this->tables['forums'] . ' f, ' . $this->tables['users'] . ' u';
		$rows = [];
		if ($where = $this->report_where())
		{
			$result = $this->db->sql_query_limit('SELECT ' . $select . ', r.report_id, r.report_time AS since, r.report_text, r.user_id AS reporter_id, x.username AS reporter, x.user_colour AS reporter_colour, n.reason_title, n.reason_description
				FROM ' . $this->tables['reports'] . ' r, ' . $this->tables['reports_reasons'] . ' n, ' . $this->tables['users'] . ' x, ' . $from . '
				WHERE ' . $where . $join . ' AND n.reason_id = r.reason_id AND x.user_id = r.user_id ORDER BY r.report_time', $limit);
			$rows = $this->db->sql_fetchrowset($result) ?: [];
			$this->db->sql_freeresult($result);
		}
		if ($where = $this->queue_where())
		{
			$result = $this->db->sql_query_limit('SELECT ' . $select . ', p.post_time AS since FROM ' . $from . ' WHERE ' . $where . $join . ' ORDER BY p.post_time', $limit);
			$rows = array_merge($rows, $this->db->sql_fetchrowset($result) ?: []);
			$this->db->sql_freeresult($result);
		}
		usort($rows, function ($a, $b) { return $a['since'] <=> $b['since']; });
		return $rows;
	}

	protected function post($post_id, $permission)
	{
		if (!function_exists('phpbb_get_post_data'))
		{
			include $this->root_path . 'includes/functions_mcp.' . $this->php_ext;
		}
		$rows = phpbb_get_post_data([(int) $post_id], $permission);
		return $rows ? reset($rows) : null;
	}

	protected function note($row, $action, array $more = [])
	{
		$this->log->add('mod', $this->user->data['user_id'], $this->user->ip, $action, false, array_merge(['forum_id' => $row['forum_id'], 'topic_id' => $row['topic_id'], 'post_id' => $row['post_id']], $more));
	}

	/** Gleicher Ablauf wie in phpBBs Warteschlange, ohne Zwischenseite */
	public function approve($post_id)
	{
		$row = $this->post($post_id, 'm_approve');
		if (!$row || !in_array((int) $row['post_visibility'], [ITEM_UNAPPROVED, ITEM_REAPPROVE], true))
		{
			return false;
		}
		$first = $row['post_id'] <= $row['topic_first_post_id'] || $row['post_time'] <= $row['topic_time'];
		$last = $row['post_id'] >= $row['topic_last_post_id'] || $row['post_time'] >= $row['topic_last_post_time'];
		$this->visibility->set_post_visibility(ITEM_APPROVED, (int) $row['post_id'], (int) $row['topic_id'], (int) $row['forum_id'], $this->user->data['user_id'], time(), '', $first, $last);
		$this->note($row, 'LOG_POST_APPROVED', [$row['post_subject']]);

		$new = $row['post_visibility'] == ITEM_UNAPPROVED;
		$whole = !$row['topic_posts_approved'];
		if ($whole)
		{
			$this->notifications->delete_notifications('notification.type.topic_in_queue', $row['topic_id']);
		}
		if ($new)
		{
			$this->notifications->add_notifications($whole ? ['notification.type.topic'] : ['notification.type.bookmark', 'notification.type.post'], $row);
		}
		$this->notifications->add_notifications(['notification.type.quote'], $row);
		$this->notifications->delete_notifications('notification.type.post_in_queue', $row['post_id']);
		if ($row['poster_id'] != ANONYMOUS)
		{
			$this->notifications->add_notifications($whole ? 'notification.type.approve_topic' : 'notification.type.approve_post', $row);
		}
		return true;
	}

	public function reject($post_id)
	{
		$row = $this->post($post_id, 'm_approve');
		if (!$row || !in_array((int) $row['post_visibility'], [ITEM_UNAPPROVED, ITEM_REAPPROVE], true))
		{
			return false;
		}
		$whole = !$row['topic_posts_approved'] && !$row['topic_posts_softdeleted'] && $row['topic_posts_unapproved'] == 1;
		if (!function_exists('delete_posts'))
		{
			include $this->root_path . 'includes/functions_admin.' . $this->php_ext;
		}
		delete_posts('post_id', [(int) $row['post_id']]);
		$this->log->add('mod', $this->user->data['user_id'], $this->user->ip, $whole ? 'LOG_TOPIC_DISAPPROVED' : 'LOG_POST_DISAPPROVED', false, ['forum_id' => $row['forum_id'], 'topic_id' => $whole ? 0 : $row['topic_id'], $whole ? $row['topic_title'] : $row['post_subject'], '', $row['username']]);
		$this->notifications->delete_notifications('notification.type.post_in_queue', $row['post_id']);
		if ($whole)
		{
			$this->notifications->delete_notifications('notification.type.topic_in_queue', $row['topic_id']);
		}
		if ($row['poster_id'] != ANONYMOUS)
		{
			$row['disapprove_reason'] = '';
			$this->notifications->add_notifications($whole ? 'notification.type.disapprove_topic' : 'notification.type.disapprove_post', $row);
		}
		return true;
	}

	public function close_report($post_id)
	{
		$row = $this->post($post_id, 'm_report');
		if (!$row)
		{
			return false;
		}
		$post_id = (int) $row['post_id'];
		$topic_id = (int) $row['topic_id'];
		$result = $this->db->sql_query('SELECT user_id, user_notify FROM ' . $this->tables['reports'] . ' WHERE report_closed = 0 AND post_id = ' . $post_id);
		$reports = $this->db->sql_fetchrowset($result) ?: [];
		$this->db->sql_freeresult($result);
		if (!$reports)
		{
			return false;
		}
		$this->db->sql_transaction('begin');
		$this->db->sql_query('UPDATE ' . $this->tables['reports'] . ' SET report_closed = 1 WHERE report_closed = 0 AND post_id = ' . $post_id);
		$this->db->sql_query('UPDATE ' . $this->tables['posts'] . ' SET post_reported = 0 WHERE post_id = ' . $post_id);
		$result = $this->db->sql_query_limit('SELECT post_id FROM ' . $this->tables['posts'] . ' WHERE post_reported = 1 AND topic_id = ' . $topic_id, 1);
		$more = $this->db->sql_fetchfield('post_id');
		$this->db->sql_freeresult($result);
		if (!$more)
		{
			$this->db->sql_query('UPDATE ' . $this->tables['topics'] . ' SET topic_reported = 0 WHERE topic_id = ' . $topic_id . ' OR topic_moved_id = ' . $topic_id);
		}
		$this->db->sql_transaction('commit');
		$this->note($row, 'LOG_REPORT_CLOSED', [$row['post_subject']]);
		$this->notifications->delete_notifications('notification.type.report_post', $post_id);
		foreach ($reports as $report)
		{
			if ($report['user_notify'] && $report['user_id'] != ANONYMOUS)
			{
				$this->notifications->add_notifications('notification.type.report_post_closed', array_merge($row, ['reporter' => (int) $report['user_id'], 'closer_id' => (int) $this->user->data['user_id'], 'from_user_id' => (int) $row['poster_id']]));
			}
		}
		return true;
	}

	/** Gemeldeten Beitrag ausblenden. Im Moderationsbereich lässt er sich wiederherstellen. */
	public function hide($post_id)
	{
		$row = $this->post($post_id, 'm_report');
		if (!$row || !$this->auth->acl_get('m_softdelete', $row['forum_id']))
		{
			return false;
		}
		$this->close_report($post_id);
		$this->remove_softly($row, ITEM_DELETED);
		$this->note($row, $row['post_id'] == $row['topic_first_post_id'] ? 'LOG_SOFTDELETE_TOPIC' : 'LOG_SOFTDELETE_POST', [$row['post_id'] == $row['topic_first_post_id'] ? $row['topic_title'] : $row['post_subject'], $row['username'], '']);
		return true;
	}

	protected function remove_softly(array $row, $visibility)
	{
		// Mit dem ersten Beitrag verschwindet das Thema: Antworten ohne Frage ergeben keinen Sinn
		if ($row['post_id'] == $row['topic_first_post_id'])
		{
			$this->visibility->set_topic_visibility($visibility, (int) $row['topic_id'], (int) $row['forum_id'], $this->user->data['user_id'], time(), '');
			return;
		}
		$this->visibility->set_post_visibility($visibility, (int) $row['post_id'], (int) $row['topic_id'], (int) $row['forum_id'], $this->user->data['user_id'], time(), '', false, $row['post_id'] == $row['topic_last_post_id']);
	}

	/** Meldung eines bewährten Mitglieds über ein ganz neues: bis zur Prüfung aus dem Blick nehmen */
	public function hold(array $row)
	{
		if ($row['post_visibility'] == ITEM_APPROVED)
		{
			$this->remove_softly($row, ITEM_UNAPPROVED);
		}
	}
}
