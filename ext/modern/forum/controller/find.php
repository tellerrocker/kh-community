<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\controller;

use modern\forum\core\index;

class find extends base
{
	const PER_PAGE = 15;
	const LIMIT = 500;
	const TIMES = [7, 30, 365];

	protected $index;
	protected $pagination;
	protected $urls;

	public function set_tools($index, $pagination, $urls)
	{
		$this->index = $index;
		$this->pagination = $pagination;
		$this->urls = $urls;
	}

	public function main()
	{
		$this->language->add_lang('talks', 'modern/forum');
		$this->need('fulltext');
		if (!$this->config['load_search'] || !$this->auth->acl_get('u_search') || !$this->auth->acl_getf_global('f_search'))
		{
			throw new \phpbb\exception\http_exception(403, 'NO_SEARCH');
		}
		if ($this->config['limit_search_load'] && $this->user->load > (float) $this->config['limit_search_load'])
		{
			throw new \phpbb\exception\http_exception(503, 'NO_SEARCH_LOAD');
		}
		$text = trim($this->request->variable('q', '', true));
		$days = $this->request->variable('days', 0);
		$days = in_array($days, self::TIMES, true) ? $days : 0;
		$solved = $this->access->on('solved') ? $this->request->variable('solved', '') : '';
		$solved = in_array($solved, ['yes', 'no'], true) ? $solved : '';
		$order = $this->request->variable('order', '') === 'new' ? 'new' : '';
		$forum_id = $this->request->variable('forum', 0);
		$topic_id = $this->request->variable('topic', 0);
		$topic = $topic_id ? $this->access->topic($topic_id) : null;
		$filter = array_filter(['since' => $days ? time() - 86400 * $days : 0, 'solved' => $solved, 'topic' => $topic ? (int) $topic['topic_id'] : 0]);

		$inside = $this->forum_options($forum_id);
		if ($inside)
		{
			$filter['forums'] = $inside;
		}
		$tag = $this->access->on('tags') ? $this->tag_options($this->request->variable('tag', '', true)) : null;
		if ($tag)
		{
			$filter['tag'] = (int) $tag['tag_id'];
		}

		$params = array_filter(['q' => html_entity_decode($text, ENT_COMPAT, 'UTF-8'), 'forum' => $inside ? $forum_id : 0, 'tag' => $tag ? html_entity_decode($tag['tag_name'], ENT_QUOTES, 'UTF-8') : '', 'days' => $days, 'solved' => $solved, 'order' => $order, 'topic' => $filter['topic'] ?? 0]);
		if ($text !== '')
		{
			$this->results($text, $filter, $order, $params);
		}
		$state = $this->index->progress();
		$this->template->assign_vars([
			'MF_Q'			=> $text,
			'MF_DAYS'		=> $days,
			'MF_SOLVED'		=> $solved,
			'MF_SOLVED_ON'	=> $this->access->on('solved'),
			'MF_ORDER'		=> $order,
			'MF_TOPIC'		=> $topic ? censor_text($topic['topic_title']) : '',
			'MF_TOPIC_ID'	=> $filter['topic'] ?? 0,
			'MF_FILTERED'	=> (bool) $filter,
			'U_MF_PLAIN'	=> $this->helper->route('modern_forum_find', array_intersect_key($params, ['q' => 1, 'order' => 1])),
			'U_MF_BEST'		=> $this->helper->route('modern_forum_find', array_diff_key($params, ['order' => 1])),
			'U_MF_NEW'		=> $this->helper->route('modern_forum_find', ['order' => 'new'] + $params),
			'U_MF_FIND'		=> $this->helper->route('modern_forum_find'),
			'U_MF_CLASSIC'	=> append_sid($this->root_path . 'search.' . $this->php_ext, 'classic=1'),
			'MF_INDEXED'	=> $state,
		]);
		return $this->page('find', 'SEARCH');
	}

	protected function results($text, array $filter, $order, array $params)
	{
		$found = $this->index->search($text, $filter, $order, self::LIMIT);
		$list = isset($filter['topic']) ? array_map(function ($row) { return $row + ['others' => 0]; }, $found['rows']) : $this->index->by_topic($found['rows']);
		$total = count($list);
		$start = $this->pagination->validate_start($this->request->variable('start', 0), self::PER_PAGE, $total);
		foreach (array_slice($list, $start, self::PER_PAGE) as $row)
		{
			$this->urls->know('f', $row['forum_id'], $row['forum_name']);
			$first = $row['topic_first_post_id'] == $row['post_id'];
			$title = censor_text($row['topic_title']);
			$this->template->assign_block_vars('mf_hits', [
				'TITLE'		=> index::html($this->index->marked(html_entity_decode($title, ENT_QUOTES, 'UTF-8'), $found['words'])),
				'URL'		=> append_sid($this->root_path . 'viewtopic.' . $this->php_ext, 'p=' . (int) $row['post_id']) . '#p' . (int) $row['post_id'],
				'TEXT'		=> index::html($this->index->snippet($row['post_text'], $found['words'], 260)),
				'FORUM'		=> $row['forum_name'],
				'U_FORUM'	=> append_sid($this->root_path . 'viewforum.' . $this->php_ext, 'f=' . (int) $row['forum_id']),
				'AUTHOR'	=> get_username_string('full', $row['poster_id'], $row['username'], $row['user_colour'], $row['post_username']),
				'TIME'		=> $this->user->format_date($row['post_time'], false, false),
				'REPLY'		=> !$first,
				'IS_SOLUTION'	=> $this->access->on('solved') && $row['mf_solved'] == $row['post_id'],
				'IS_SOLVED'	=> $this->access->on('solved') && $row['mf_solved'] > 0,
				'OTHERS'	=> $row['others'],
				'U_OTHERS'	=> $row['others'] ? $this->helper->route('modern_forum_find', ['topic' => (int) $row['topic_id']] + array_diff_key($params, ['start' => 1])) : '',
			]);
		}
		$this->pagination->generate_template_pagination($this->helper->route('modern_forum_find', $params), 'pagination', 'start', $total, self::PER_PAGE, $start);
		$quote = function ($words) { return implode(', ', array_map(function ($word) { return $this->language->lang('MF_FIND_WORD', htmlspecialchars($word, ENT_COMPAT, 'UTF-8')); }, $words)); };
		$close = [];
		foreach ($found['close'] as $words)
		{
			$close = array_merge($close, $words);
		}
		$this->template->assign_vars([
			'MF_ASKED'		=> true,
			'MF_TOTAL'		=> $total,
			'MF_TOTAL_TEXT'	=> $this->language->lang($found['full'] ? 'MF_FIND_MANY' : (isset($filter['topic']) ? 'MF_FIND_POSTS' : 'MF_FIND_TOPICS'), $total),
			'MF_CLOSE'		=> $close ? $quote($close) : '',
			'MF_MISSING'	=> $found['missing'] && $total ? $quote($found['missing']) : '',
		]);
	}

	/** Füllt die Auswahl. @return int[] gewähltes Forum samt Unterforen */
	protected function forum_options($chosen)
	{
		$readable = $this->access->forums('f_search');
		$inside = $parents = [];
		$right = 0;
		foreach ($this->rows('SELECT forum_id, forum_name, forum_type, left_id, right_id FROM ' . $this->tables['forums'] . ' ORDER BY left_id') as $row)
		{
			$id = (int) $row['forum_id'];
			while ($parents && end($parents) < $row['left_id'])
			{
				array_pop($parents);
			}
			$depth = count($parents);
			$parents[] = (int) $row['right_id'];
			$listed = in_array($id, $readable, true) || ($row['forum_type'] == FORUM_CAT && $this->auth->acl_get('f_list', $id));
			if ($listed && $row['forum_type'] != FORUM_LINK)
			{
				if ($id === $chosen)
				{
					$right = (int) $row['right_id'];
				}
				$this->template->assign_block_vars('mf_forums', ['ID' => $id, 'NAME' => str_repeat('&nbsp;&nbsp;&nbsp;', $depth) . $row['forum_name'], 'ON' => $id === $chosen]);
			}
			if ($right && $row['left_id'] < $right && in_array($id, $readable, true))
			{
				$inside[] = $id;
			}
		}
		// Ein Bereich ohne lesbares Forum darin soll nichts finden, nicht alles
		return $right ? $inside ?: [0] : [];
	}

	/** Nur Schlagwörter aus lesbaren Themen. @return array|null das gewählte */
	protected function tag_options($name)
	{
		$chosen = null;
		$forums = $this->access->forums('f_search');
		if ($forums)
		{
			$rows = $this->rows('SELECT g.tag_id, g.tag_name, COUNT(t.topic_id) AS number FROM ' . $this->tables['tags'] . ' g, ' . $this->tables['topic_tags'] . ' r, ' . $this->tables['topics'] . ' t WHERE r.tag_id = g.tag_id AND t.topic_id = r.topic_id AND t.topic_visibility = ' . ITEM_APPROVED . ' AND ' . $this->db->sql_in_set('t.forum_id', $forums) . ' GROUP BY g.tag_id, g.tag_name ORDER BY number DESC', 200);
			usort($rows, function ($a, $b) { return strcoll(utf8_strtolower($a['tag_name']), utf8_strtolower($b['tag_name'])); });
			foreach ($rows as $row)
			{
				$on = $name !== '' && utf8_strtolower($row['tag_name']) === utf8_strtolower($name);
				$chosen = $on ? $row : $chosen;
				$this->template->assign_block_vars('mf_tag_list', ['NAME' => $row['tag_name'], 'ON' => $on]);
			}
		}
		return $chosen;
	}
}
