<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\core;

class reactions
{
	const ALL = [
		'like'		=> '👍',
		'love'		=> '❤️',
		'laugh'		=> '😄',
		'wow'		=> '😮',
		'thanks'	=> '🙏',
		'party'		=> '🎉',
	];

	protected $config;
	protected $db;
	protected $language;
	protected $notifications;
	protected $user;
	protected $tables;

	public function __construct(\phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, \phpbb\language\language $language, \phpbb\notification\manager $notifications, \phpbb\user $user, array $tables)
	{
		$this->config = $config;
		$this->db = $db;
		$this->language = $language;
		$this->notifications = $notifications;
		$this->user = $user;
		$this->tables = $tables;
	}

	/** Auswahl, die der Administrator anbietet */
	public function offered()
	{
		return array_intersect_key(self::ALL, array_flip(explode(',', $this->config['mf_reaction_set'])));
	}

	public function load(array $post_ids)
	{
		$rows = [];
		if (!$post_ids)
		{
			return $rows;
		}
		$sql = 'SELECT r.post_id, r.user_id, r.reaction, u.username
			FROM ' . $this->tables['reactions'] . ' r, ' . $this->tables['users'] . ' u
			WHERE ' . $this->db->sql_in_set('r.post_id', array_map('intval', $post_ids)) . '
				AND u.user_id = r.user_id
			ORDER BY r.reaction_time';
		$result = $this->db->sql_query($sql);
		while ($row = $this->db->sql_fetchrow($result))
		{
			if (isset(self::ALL[$row['reaction']]))
			{
				$rows[$row['post_id']][$row['reaction']][$row['user_id']] = $row['username'];
			}
		}
		$this->db->sql_freeresult($result);
		return $rows;
	}

	public function html($post_id, array $reactions, $can)
	{
		$me = (int) $this->user->data['user_id'];
		$html = '';
		foreach (self::ALL as $name => $sign)
		{
			if (empty($reactions[$name]))
			{
				continue;
			}
			$users = $reactions[$name];
			$count = count($users);
			$shown = array_slice($users, 0, 12);
			$title = implode(', ', $shown) . ($count > 12 ? ' ' . $this->language->lang('MF_AND_MORE', $count - 12) : '');
			$label = $this->language->lang('MF_REACTION_' . strtoupper($name));
			$on = isset($users[$me]);
			$inner = '<span aria-hidden="true">' . $sign . '</span> ' . $count . '<span class="sr-only"> ' . $label . '</span>';
			$html .= $can
				? '<button type="button" class="mf-r" data-r="' . $name . '" aria-pressed="' . ($on ? 'true' : 'false') . '" title="' . $title . '">' . $inner . '</button>'
				: '<span class="mf-r" title="' . $title . '">' . $inner . '</span>';
		}
		if ($can && $this->offered())
		{
			$html .= '<button type="button" class="mf-r mf-r-add" aria-haspopup="true" aria-expanded="false"><i class="icon fa-smile-o fa-fw" aria-hidden="true"></i><span>' . $this->language->lang('MF_REACT') . '</span></button>';
		}
		return $html === '' ? '' : '<div class="mf-react" data-post="' . (int) $post_id . '">' . $html . '</div>';
	}

	/** Setzt, wechselt oder nimmt zurück */
	public function toggle(array $post, array $topic, $name)
	{
		$post_id = (int) $post['post_id'];
		$me = (int) $this->user->data['user_id'];
		$where = ' WHERE post_id = ' . $post_id . ' AND user_id = ' . $me;

		$result = $this->db->sql_query('SELECT reaction FROM ' . $this->tables['reactions'] . $where);
		$old = $this->db->sql_fetchfield('reaction');
		$this->db->sql_freeresult($result);

		$this->db->sql_query('DELETE FROM ' . $this->tables['reactions'] . $where);
		if ($old !== $name)
		{
			// Doppelklick: der zweite Eintrag scheitert am Primärschlüssel, das ist in Ordnung
			$this->db->sql_return_on_error(true);
			$this->db->sql_query('INSERT INTO ' . $this->tables['reactions'] . ' ' . $this->db->sql_build_array('INSERT', [
				'post_id'		=> $post_id,
				'user_id'		=> $me,
				'reaction'		=> $name,
				'reaction_time'	=> time(),
			]));
			$this->db->sql_return_on_error(false);
		}

		$reactions = $this->load([$post_id])[$post_id] ?? [];
		$this->notify($post, $topic, $reactions, $old !== $name);
		return $reactions;
	}

	/** Je Beitrag gibt es nur eine Benachrichtigung: „A, B und 3 weitere“ */
	protected function notify(array $post, array $topic, array $reactions, $added)
	{
		$type = 'modern.forum.notification.type.reaction';
		if ($post['poster_id'] == ANONYMOUS)
		{
			return;
		}
		$users = [];
		foreach ($reactions as $by)
		{
			$users += $by;
		}
		if (!$added && $users)
		{
			return;
		}
		$this->notifications->delete_notifications($type, (int) $post['post_id'], false, (int) $post['poster_id']);
		if ($users)
		{
			$me = (int) $this->user->data['user_id'];
			$this->notifications->add_notifications($type, [
				'post_id'		=> (int) $post['post_id'],
				'topic_id'		=> (int) $post['topic_id'],
				'forum_id'		=> (int) $post['forum_id'],
				'receiver'		=> (int) $post['poster_id'],
				'actor'			=> $me,
				'others'		=> count($users) - 1,
				'topic_title'	=> $topic['topic_title'],
			]);
		}
	}

	public function delete_where($column, array $ids)
	{
		if ($ids)
		{
			$this->db->sql_query('DELETE FROM ' . $this->tables['reactions'] . ' WHERE ' . $this->db->sql_in_set($column, array_map('intval', $ids)));
		}
	}
}
