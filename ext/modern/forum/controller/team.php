<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\controller;

use modern\forum\core\access;

/** Arbeitsliste, Bearbeitungsverlauf und Textbausteine */
class team extends base
{
	protected $actor;
	protected $desk;
	protected $trust;
	protected $utils;

	public function set_tools($actor, $desk, $trust, $utils)
	{
		$this->actor = $actor;
		$this->desk = $desk;
		$this->trust = $trust;
		$this->utils = $utils;
	}

	protected function need_team()
	{
		$this->language->add_lang('pages', 'modern/forum');
		$this->need_login();
		if (!$this->access->moderator())
		{
			throw new \phpbb\exception\http_exception(403, 'NOT_AUTHORISED');
		}
	}

	public function desk()
	{
		$this->need('desk');
		$this->need_team();
		$this->language->add_lang('mcp');
		$shown = [];
		foreach ($this->desk->listing() as $row)
		{
			if (isset($shown[$row['post_id']]))
			{
				continue;
			}
			$shown[$row['post_id']] = true;
			$report = isset($row['report_id']);
			$waiting = $row['post_visibility'] != ITEM_APPROVED;
			$reason = $report ? ($this->language->lang_raw('report_reasons')['DESCRIPTION'][strtoupper($row['reason_title'])] ?? $row['reason_description']) : '';
			$this->template->assign_block_vars('items', [
				'POST_ID'	=> $row['post_id'],
				'REPORT'	=> $report,
				'WAITING'	=> $waiting,
				'FIRST'		=> $row['post_id'] == $row['topic_first_post_id'],
				'TITLE'		=> $row['topic_title'],
				'FORUM'		=> $row['forum_name'],
				'URL'		=> append_sid($this->root_path . 'viewtopic.' . $this->php_ext, 'p=' . $row['post_id']) . '#p' . $row['post_id'],
				'AUTHOR'	=> get_username_string('full', $row['poster_id'], $row['username'], $row['user_colour'], $row['post_username']),
				'GUEST'		=> $row['poster_id'] == ANONYMOUS,
				'FACTS'		=> $row['poster_id'] == ANONYMOUS ? $this->language->lang('GUEST') : $this->language->lang('MF_DESK_FACTS', (int) $row['user_posts'], $this->user->format_date($row['user_regdate'], 'd.m.Y', true)),
				'WARNINGS'	=> (int) $row['user_warnings'],
				'TEXT'		=> nl2br(htmlspecialchars($this->access->excerpt($row['post_text'], 700), ENT_COMPAT, 'UTF-8')),
				'TIME'		=> $this->user->format_date($row['since']),
				'REASON'	=> $reason,
				'NOTE'		=> $report ? nl2br($row['report_text']) : '',
				'REPORTER'	=> $report ? get_username_string('full', $row['reporter_id'], $row['reporter'], $row['reporter_colour']) : '',
				'CAN_HIDE'	=> $report && !$waiting && $this->auth->acl_get('m_softdelete', $row['forum_id']),
				'CAN_APPROVE'	=> $waiting && $this->auth->acl_get('m_approve', $row['forum_id']),
			]);
		}
		$this->template->assign_vars([
			'MF_DESK'	=> access::json(['act' => $this->helper->route('modern_forum_act', [], false)]),
			'U_MF_MCP'	=> append_sid($this->root_path . 'mcp.' . $this->php_ext, false, true, $this->user->session_id),
			'U_MF_SNIPPETS'	=> $this->access->on('snippets') ? $this->helper->route('modern_forum_snippets') : '',
		]);
		return $this->page('desk', 'MF_DESK_TITLE');
	}

	public function act()
	{
		if (!$this->may_write('desk') || !$this->access->moderator())
		{
			return $this->refuse();
		}
		$id = $this->request->variable('post', 0);
		switch ($this->request->variable('do', ''))
		{
			case 'approve':
				$ok = $this->desk->approve($id);
				$ok && $this->desk->close_report($id);
			break;
			case 'reject':
				$ok = $this->desk->reject($id);
			break;
			case 'close':
				$ok = $this->desk->close_report($id);
			break;
			case 'hide':
				$ok = $this->desk->hide($id);
			break;
			default:
				$ok = false;
		}
		// Nicht gelungen heißt meist: Jemand anderes im Team war schneller
		return $ok ? $this->json(['left' => $this->desk->count()]) : $this->refuse(409, 'MF_DESK_GONE');
	}

	/* ---- Verlauf ---- */

	protected function source($xml)
	{
		return html_entity_decode($this->utils->unparse($xml), ENT_QUOTES, 'UTF-8');
	}

	public function history($post_id)
	{
		$this->language->add_lang('pages', 'modern/forum');
		$this->need('history');
		$post = $this->access->post($post_id);
		if (!$post || !\modern\forum\event\team::may_see_history($this->access, $this->auth, $this->config, $this->user, $post))
		{
			throw new \phpbb\exception\http_exception(403, 'NOT_AUTHORISED');
		}
		$restore = $this->access->member() && $this->auth->acl_get('m_edit', $post['forum_id']);
		$delete = $this->access->member() && $this->auth->acl_get('m_delete', $post['forum_id']);
		$action = $this->sent();
		$id = $this->request->variable('id', 0);
		if ($action === 'drop' && $delete)
		{
			$this->db->sql_query('DELETE FROM ' . $this->tables['revisions'] . ' WHERE revision_id = ' . $id . ' AND post_id = ' . (int) $post_id);
			$this->back('modern_forum_history', ['post_id' => $post_id]);
		}
		if ($action === 'restore' && $restore)
		{
			$this->restore($post, $id);
			redirect(append_sid($this->root_path . 'viewtopic.' . $this->php_ext, 'p=' . (int) $post_id, false) . '#p' . (int) $post_id);
		}

		$rows = $this->rows('SELECT r.*, u.username, u.user_colour FROM ' . $this->tables['revisions'] . ' r LEFT JOIN ' . $this->tables['users'] . ' u ON (u.user_id = r.user_id) WHERE r.post_id = ' . (int) $post_id . ' ORDER BY r.revision_id');
		$author = $this->rows('SELECT username, user_colour FROM ' . $this->tables['users'] . ' WHERE user_id = ' . (int) $post['poster_id']);
		// Eine Zeile enthält den alten Text und wer ihn wann ersetzt hat. Der Verfasser einer Fassung steht also eine Zeile davor.
		$by = get_username_string('full', $post['poster_id'], $author[0]['username'], $author[0]['user_colour'], $post['post_username']);
		$time = (int) $post['post_time'];
		$versions = [];
		foreach ($rows as $row)
		{
			$versions[] = ['id' => (int) $row['revision_id'], 'by' => $by, 'time' => $time, 'subject' => $row['post_subject'], 'text' => $this->source($row['post_text'])];
			$by = $row['user_id'] == ANONYMOUS ? $this->language->lang('GUEST') : get_username_string('full', $row['user_id'], $row['username'], $row['user_colour']);
			$time = (int) $row['revision_time'];
		}
		$versions[] = ['id' => 0, 'by' => $by, 'time' => $time, 'subject' => $post['post_subject'], 'text' => $this->source($post['post_text'])];
		foreach (array_reverse($versions, true) as $number => $version)
		{
			$this->template->assign_block_vars('versions', [
				'ID'		=> $version['id'],
				'NUMBER'	=> $number + 1,
				'BY'		=> $version['by'],
				'TIME'		=> $this->user->format_date($version['time'], false, true),
				'SUBJECT'	=> $version['subject'],
				'TEXT'		=> htmlspecialchars($version['text'], ENT_COMPAT, 'UTF-8'),
				'BEFORE'	=> $number ? htmlspecialchars($versions[$number - 1]['text'], ENT_COMPAT, 'UTF-8') : '',
				'CURRENT'	=> !$version['id'],
				'FIRST'		=> !$number,
			]);
		}
		$this->template->assign_vars(['MF_CAN_RESTORE' => $restore, 'MF_CAN_DROP' => $delete, 'U_MF_POST' => append_sid($this->root_path . 'viewtopic.' . $this->php_ext, 'p=' . (int) $post_id) . '#p' . (int) $post_id]);
		return $this->page('history', 'MF_HISTORY_TITLE');
	}

	protected function restore(array $post, $revision_id)
	{
		$rows = $this->rows('SELECT * FROM ' . $this->tables['revisions'] . ' WHERE revision_id = ' . (int) $revision_id . ' AND post_id = ' . (int) $post['post_id'], 1);
		if (!$rows)
		{
			return;
		}
		// Die heutige Fassung kommt in den Verlauf, damit sich auch das Zurückholen zurücknehmen lässt
		$this->db->sql_transaction('begin');
		$this->db->sql_query('INSERT INTO ' . $this->tables['revisions'] . ' ' . $this->db->sql_build_array('INSERT', ['post_id' => (int) $post['post_id'], 'user_id' => $this->me(), 'revision_time' => time(), 'post_subject' => $post['post_subject'], 'post_text' => $post['post_text']]));
		$this->db->sql_query('UPDATE ' . $this->tables['posts'] . ' SET ' . $this->db->sql_build_array('UPDATE', ['post_text' => $rows[0]['post_text'], 'post_subject' => $rows[0]['post_subject'], 'post_checksum' => md5($rows[0]['post_text']), 'post_edit_time' => time(), 'post_edit_user' => $this->me(), 'post_edit_reason' => '']) . ', post_edit_count = post_edit_count + 1 WHERE post_id = ' . (int) $post['post_id']);
		if ($this->number('SELECT topic_first_post_id FROM ' . $this->tables['topics'] . ' WHERE topic_id = ' . (int) $post['topic_id']) === (int) $post['post_id'])
		{
			$this->db->sql_query('UPDATE ' . $this->tables['topics'] . ' SET ' . $this->db->sql_build_array('UPDATE', ['topic_title' => $rows[0]['post_subject']]) . ' WHERE topic_id = ' . (int) $post['topic_id']);
		}
		$this->db->sql_transaction('commit');
		$GLOBALS['phpbb_log']->add('mod', $this->me(), $this->user->ip, 'LOG_MODERN_FORUM_RESTORED', false, ['forum_id' => $post['forum_id'], 'topic_id' => $post['topic_id'], 'post_id' => $post['post_id'], $post['post_subject']]);
	}

	/* ---- Textbausteine ---- */

	public function snippets()
	{
		$this->need('snippets');
		$this->need_team();
		$action = $this->sent();
		$id = $this->request->variable('id', 0);
		if ($action === 'remove')
		{
			$this->db->sql_query('DELETE FROM ' . $this->tables['snippets'] . ' WHERE snippet_id = ' . $id);
			$this->back('modern_forum_snippets');
		}
		if ($action === 'save')
		{
			$values = ['snippet_title' => truncate_string(trim($this->request->variable('title', '', true)), 90), 'snippet_text' => trim($this->request->variable('text', '', true))];
			if ($values['snippet_title'] !== '' && $values['snippet_text'] !== '')
			{
				$this->db->sql_query($id ? 'UPDATE ' . $this->tables['snippets'] . ' SET ' . $this->db->sql_build_array('UPDATE', $values) . ' WHERE snippet_id = ' . $id : 'INSERT INTO ' . $this->tables['snippets'] . ' ' . $this->db->sql_build_array('INSERT', $values));
			}
			$this->back('modern_forum_snippets');
		}
		foreach ($this->rows('SELECT * FROM ' . $this->tables['snippets'] . ' ORDER BY snippet_title') as $row)
		{
			$this->template->assign_block_vars('items', ['ID' => $row['snippet_id'], 'TITLE' => $row['snippet_title'], 'TEXT' => $row['snippet_text']]);
		}
		return $this->page('snippets', 'MF_SNIPPETS_TITLE');
	}
}
