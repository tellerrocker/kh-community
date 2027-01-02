<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\controller;

use modern\forum\core\access;

/** Startseite, Schlagwörter, Merken und Stummschalten */
class topics extends base
{
	const PER_PAGE = 25;

	protected $pagination;
	protected $tags;
	protected $visibility;

	public function set_tools($pagination, $tags, $visibility)
	{
		$this->pagination = $pagination;
		$this->tags = $tags;
		$this->visibility = $visibility;
	}

	protected function topic_list($block, $where, $order, $limit, $start = 0, $from = '')
	{
		$forums = $this->access->forums();
		if (!$forums)
		{
			return 0;
		}
		$rows = $this->rows('SELECT t.topic_id, t.topic_title, t.topic_posts_approved, t.topic_last_post_time, t.topic_last_post_id, t.topic_last_poster_id, t.topic_last_poster_name, t.topic_last_poster_colour, t.mf_solved, f.forum_id, f.forum_name
			FROM ' . $this->tables['topics'] . ' t, ' . $this->tables['forums'] . ' f' . $from . '
			WHERE ' . $this->db->sql_in_set('t.forum_id', $forums) . ' AND f.forum_id = t.forum_id AND t.topic_moved_id = 0
				AND ' . $this->visibility->get_global_visibility_sql('topic', [], 't.') . ' AND ' . $where . '
			ORDER BY ' . $order, $limit, $start);
		$tags = $this->access->on('tags') ? $this->tags->load(array_column($rows, 'topic_id')) : [];
		foreach ($rows as $row)
		{
			$this->template->assign_block_vars($block, [
				'TITLE'		=> censor_text($row['topic_title']),
				'URL'		=> append_sid($this->root_path . 'viewtopic.' . $this->php_ext, 't=' . $row['topic_id'] . ($block === 'unread' ? '&amp;view=unread#unread' : '')),
				'FORUM'		=> $row['forum_name'],
				'U_FORUM'	=> append_sid($this->root_path . 'viewforum.' . $this->php_ext, 'f=' . $row['forum_id']),
				'REPLIES'	=> $this->language->lang('MF_REPLIES', max(0, $row['topic_posts_approved'] - 1)),
				'LAST'		=> get_username_string('full', $row['topic_last_poster_id'], $row['topic_last_poster_name'], $row['topic_last_poster_colour']),
				'TIME'		=> $this->user->format_date($row['topic_last_post_time']),
				'SOLVED'	=> $this->access->on('solved') && $row['mf_solved'],
			]);
			foreach ($tags[(int) $row['topic_id']] ?? [] as $name)
			{
				$this->template->assign_block_vars($block . '.tags', ['NAME' => $name, 'URL' => $this->tag_url($name)]);
			}
		}
		return count($rows);
	}

	protected function tag_url($name)
	{
		return $this->helper->route('modern_forum_tag', ['name' => html_entity_decode($name, ENT_QUOTES, 'UTF-8')]);
	}

	public function home()
	{
		$this->language->add_lang('pages', 'modern/forum');
		$this->need('home');
		$this->need_login();
		$me = $this->me();
		$muted = $this->access->on('mute') ? 't.topic_id NOT IN (SELECT topic_id FROM ' . $this->tables['muted'] . ' WHERE user_id = ' . $me . ')' : '1 = 1';

		$mine = ' AND (t.topic_id IN (SELECT topic_id FROM ' . $this->tables['topics_posted'] . ' WHERE user_id = ' . $me . ' AND topic_posted = 1)
			OR t.topic_id IN (SELECT topic_id FROM ' . $this->tables['topics_watch'] . ' WHERE user_id = ' . $me . ')
			OR t.topic_id IN (SELECT topic_id FROM ' . $this->tables['bookmarks'] . ' WHERE user_id = ' . $me . ')) AND ' . $muted;
		$unread = array_keys(get_unread_topics($me, $mine, 'ORDER BY t.topic_last_post_time DESC', 10));
		if ($unread)
		{
			$this->topic_list('unread', $this->db->sql_in_set('t.topic_id', array_map('intval', $unread)), 't.topic_last_post_time DESC', 10);
		}
		if ($this->access->on('solved'))
		{
			$this->topic_list('open', 'f.mf_qa = 1 AND t.mf_solved = 0 AND t.topic_type = ' . POST_NORMAL . ' AND t.topic_status = ' . ITEM_UNLOCKED . ' AND t.topic_poster <> ' . $me . ' AND t.topic_time > ' . (time() - 5184000) . ' AND ' . $muted, 't.topic_posts_approved, t.topic_time DESC', 6);
		}
		$this->topic_list('fresh', $muted, 't.topic_time DESC', 10);
		$this->template->assign_vars(['MF_SAVED_COUNT' => $this->access->on('saved') ? $this->number('SELECT COUNT(post_id) AS n FROM ' . $this->tables['saved'] . ' WHERE user_id = ' . $me) : 0, 'U_MF_SAVED' => $this->helper->route('modern_forum_account', ['tab' => 'saved'])]);
		return $this->page('home', 'MF_HOME');
	}

	/* ---- Schlagwörter ---- */

	/** Gezählt wird nur, was der Besucher lesen darf: Sonst verriete die Zahl geheime Themen */
	protected function tag_counts($where, $order, $limit)
	{
		$forums = $this->access->forums();
		return $forums ? $this->rows('SELECT g.tag_id, g.tag_name, g.tag_clean, COUNT(t.topic_id) AS number
			FROM ' . $this->tables['tags'] . ' g, ' . $this->tables['topic_tags'] . ' r, ' . $this->tables['topics'] . ' t
			WHERE r.tag_id = g.tag_id AND t.topic_id = r.topic_id AND ' . $this->db->sql_in_set('t.forum_id', $forums) . '
				AND ' . $this->visibility->get_global_visibility_sql('topic', [], 't.') . ' AND ' . $where . '
			GROUP BY g.tag_id, g.tag_name, g.tag_clean ORDER BY ' . $order, $limit) : [];
	}

	public function tags()
	{
		$this->language->add_lang('pages', 'modern/forum');
		$this->need('tags');
		$edit = $this->access->member() && ($this->auth->acl_get('a_') || $this->auth->acl_get('m_edit'));
		$action = $this->sent();
		if ($edit && $action)
		{
			$id = $this->request->variable('id', 0);
			$action === 'remove' ? $this->tags->remove($id) : $this->tags->rename($id, $this->request->variable('name', '', true));
			$this->back('modern_forum_tags');
		}
		foreach ($this->tag_counts('1 = 1', 'g.tag_clean', 500) as $row)
		{
			$this->template->assign_block_vars('tags', ['ID' => $row['tag_id'], 'NAME' => $row['tag_name'], 'NUMBER' => $row['number'], 'URL' => $this->tag_url($row['tag_name'])]);
		}
		$this->template->assign_var('MF_CAN_EDIT', $edit);
		return $this->page('tags', 'MF_TAGS_TITLE');
	}

	public function tag($name)
	{
		$this->language->add_lang('pages', 'modern/forum');
		$this->need('tags');
		// phpBB maskiert auch Werte aus der Adresse schon selbst
		$tag = $this->tags->find(utf8_clean_string(htmlspecialchars(html_entity_decode($name, ENT_COMPAT, 'UTF-8'), ENT_COMPAT, 'UTF-8')));
		$count = $tag ? $this->tag_counts('g.tag_id = ' . (int) $tag['tag_id'], 'g.tag_clean', 1) : [];
		if (!$count)
		{
			throw new \phpbb\exception\http_exception(404, 'MF_TAG_UNKNOWN');
		}
		$number = (int) $count[0]['number'];
		$start = $this->pagination->validate_start($this->request->variable('start', 0), self::PER_PAGE, $number);
		$this->topic_list('fresh', 'r.topic_id = t.topic_id AND r.tag_id = ' . (int) $tag['tag_id'], 't.topic_last_post_time DESC', self::PER_PAGE, $start, ', ' . $this->tables['topic_tags'] . ' r');
		$this->pagination->generate_template_pagination($this->tag_url($tag['tag_name']), 'pagination', 'start', $number, self::PER_PAGE, $start);
		$this->template->assign_vars(['MF_TAG' => $tag['tag_name'], 'MF_TAG_NUMBER' => $this->language->lang('MF_TAG_NUMBER', $number)]);
		return $this->page('tag', $tag['tag_name']);
	}

	public function suggest()
	{
		$clean = utf8_clean_string($this->request->variable('q', '', true));
		if (!$this->access->on('tags') || $clean === '')
		{
			return $this->json(['tags' => []]);
		}
		$rows = $this->tag_counts('g.tag_clean ' . $this->db->sql_like_expression($clean . $this->db->get_any_char()), 'number DESC', 6);
		return $this->json(['tags' => array_map(function ($row) { return ['name' => access::plain($row['tag_name']), 'number' => (int) $row['number']]; }, $rows)]);
	}

	/* ---- Merken und Stummschalten ---- */

	public function save()
	{
		$post = $this->may_write('saved') ? $this->access->post($this->request->variable('post', 0)) : null;
		if (!$post)
		{
			return $this->refuse();
		}
		$where = ' WHERE user_id = ' . $this->me() . ' AND post_id = ' . (int) $post['post_id'];
		if ($this->request->variable('off', 0))
		{
			$this->db->sql_query('DELETE FROM ' . $this->tables['saved'] . $where);
			return $this->json(['saved' => false]);
		}
		$days = $this->request->variable('days', 0);
		$time = $days > 0 && $days <= 366 ? time() + 86400 * $days : 0;
		$values = ['note' => utf8_substr(truncate_string(trim($this->request->variable('note', '', true)), 200), 0, 250), 'remind_time' => $time];
		if ($this->rows('SELECT post_id FROM ' . $this->tables['saved'] . $where, 1))
		{
			$this->db->sql_query('UPDATE ' . $this->tables['saved'] . ' SET ' . $this->db->sql_build_array('UPDATE', $values) . $where);
		}
		else if ($this->number('SELECT COUNT(post_id) AS n FROM ' . $this->tables['saved'] . ' WHERE user_id = ' . $this->me()) < 1000)
		{
			$this->db->sql_query('INSERT INTO ' . $this->tables['saved'] . ' ' . $this->db->sql_build_array('INSERT', $values + ['user_id' => $this->me(), 'post_id' => (int) $post['post_id'], 'topic_id' => (int) $post['topic_id'], 'saved_time' => time()]));
		}
		if ($time)
		{
			\modern\forum\core\webhooks::wake($this->config, $time);
		}
		return $this->json(['saved' => true]);
	}

	public function mute()
	{
		$topic = $this->may_write('mute') ? $this->access->topic($this->request->variable('topic', 0)) : null;
		if (!$topic)
		{
			return $this->refuse();
		}
		$values = ['user_id' => $this->me(), 'topic_id' => (int) $topic['topic_id']];
		$this->db->sql_query('DELETE FROM ' . $this->tables['muted'] . ' WHERE ' . $this->db->sql_build_array('SELECT', $values));
		$on = !$this->request->variable('off', 0);
		if ($on)
		{
			$this->db->sql_query('INSERT INTO ' . $this->tables['muted'] . ' ' . $this->db->sql_build_array('INSERT', $values));
		}
		return $this->json(['muted' => $on]);
	}
}
