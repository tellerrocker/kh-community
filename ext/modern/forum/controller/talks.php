<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\controller;

use modern\forum\core\access;

class talks extends base
{
	const LIST_SIZE = 30;

	protected $talks;
	protected $upload;
	protected $groups;

	public function set_tools($talks, $upload, $groups)
	{
		$this->talks = $talks;
		$this->upload = $upload;
		$this->groups = $groups;
	}

	protected function enter()
	{
		$this->language->add_lang('talks', 'modern/forum');
		$this->need('talks');
		$this->need_login();
		if (!$this->talks->available())
		{
			throw new \phpbb\exception\http_exception(403, 'MF_TALK_DENIED');
		}
		$this->talks->adopt();
	}

	/* ---- Seiten ---- */

	public function main($id)
	{
		$this->enter();
		$id = (int) $id;
		$talk = $id ? $this->talks->get($id) : null;
		if ($id && !$talk)
		{
			throw new \phpbb\exception\http_exception(404, 'MF_TALK_MISSING');
		}
		$title = $this->language->lang('MF_TALKS');
		if ($talk)
		{
			$title = $this->show($talk);
		}
		$this->show_list($id, $this->request->variable('q', '', true), $this->request->variable('start', 0));
		$this->frame($talk ? $id : 0);
		return $this->finish($title);
	}

	public function create()
	{
		$this->enter();
		if (!$this->talks->may_send())
		{
			throw new \phpbb\exception\http_exception(403, 'MF_TALK_NOT_ALLOWED');
		}
		$to = array_values(array_unique(array_filter(array_map('intval', explode(',', $this->request->variable('to', ''))))));
		$post = $this->request->variable('post', 0);
		$row = $post ? $this->access->post($post) : null;
		if ($row && !$to && $row['poster_id'] != ANONYMOUS)
		{
			$to = [(int) $row['poster_id']];
		}
		$to = array_values(array_diff($to, [$this->me()]));
		$old = count($to) === 1 ? $this->talks->pair($to[0]) : 0;
		if ($old && $this->rows('SELECT msg_id FROM ' . $this->tables['privmsgs_to'] . ' WHERE user_id = ' . $this->me() . ' AND mf_talk = ' . $old, 1))
		{
			$this->back('modern_forum_talks', ['id' => $old] + ($row ? ['post' => $post] : []));
		}
		$group = $this->talks->group($this->request->variable('group', 0));
		if ($to)
		{
			foreach ($this->rows('SELECT user_id, username FROM ' . $this->tables['users'] . ' WHERE ' . $this->db->sql_in_set('user_id', array_slice($to, 0, 50)) . ' AND user_id <> ' . ANONYMOUS . ' AND user_type <> ' . USER_IGNORE) as $user)
			{
				$this->template->assign_block_vars('mf_to', ['ID' => $user['user_id'], 'NAME' => $user['username']]);
			}
		}
		$this->template->assign_vars([
			'MF_NEW'		=> true,
			'MF_GROUP_ID'	=> $group ? (int) $group['group_id'] : 0,
			'MF_GROUP_NAME'	=> $group ? $this->groups->get_name($group['group_name']) : '',
			'MF_MAY_GROUP'	=> $this->talks->may_group(),
			'MF_SENDABLE'	=> true,
		]);
		$this->prefill();
		$this->show_list(0, '', 0);
		$this->frame(0);
		return $this->finish($this->language->lang('MF_TALK_NEW'));
	}

	protected function finish($title)
	{
		$response = $this->helper->render('@modern_forum/talks.html', $title);
		$response->headers->set('Cache-Control', 'private, no-store');
		return $response;
	}

	/** Zitat aus einem Beitrag oder einer weitergeleiteten Nachricht */
	protected function prefill()
	{
		$text = '';
		$post = $this->request->variable('post', 0);
		$row = $post ? $this->access->post($post) : null;
		if ($row)
		{
			$name = $this->rows('SELECT username FROM ' . $this->tables['users'] . ' WHERE user_id = ' . (int) $row['poster_id'], 1);
			$text = $this->talks->quote($row['post_text'], $row['post_username'] ?: $name[0]['username'] ?? '', $row['post_time'], $row['poster_id'], ['post_id' => (int) $row['post_id']]);
		}
		$forward = $this->request->variable('forward', 0);
		$row = $forward && $this->config['forward_pm'] && $this->auth->acl_get('u_pm_forward') ? $this->talks->message($forward) : null;
		if ($row && !$row['pm_deleted'])
		{
			$text = $this->talks->quote($row['message_text'], $row['username'] ?? '', $row['message_time'], $row['author_id']);
		}
		$this->template->assign_var('MF_PREFILL', htmlspecialchars($text, ENT_COMPAT, 'UTF-8'));
	}

	/** Alles, was die Seite unabhängig von der Unterhaltung braucht */
	protected function frame($id)
	{
		$keys = ['TALK_FAILED', 'TALK_DELETE_ALL', 'TALK_DELETE_MINE', 'TALK_WIPE_ASK', 'TALK_LEAVE_ASK', 'TALK_REMOVE_ASK', 'TALK_EDITING', 'TALK_UPLOADING', 'TALK_TOO_BIG', 'TALK_REMOVE_IMAGE', 'TALK_NEW_MESSAGES', 'TALK_MUTE', 'TALK_UNMUTE', 'TALK_REMOVE_PERSON', 'TALK_NO_PERSON', 'TALK_RENAME_ASK', 'TALK_SEND', 'TALK_STORE', 'TALK_SEEN', 'TALK_DELETE'];
		$lang = [];
		foreach ($keys as $key)
		{
			$lang[substr($key, 5)] = access::plain($this->language->lang('MF_' . $key));
		}
		list($newest) = $this->talks->pulse();
		$this->template->assign_vars([
			'MF_TALK_JSON'	=> access::json([
				'id'		=> $id,
				'do'		=> $this->helper->route('modern_forum_talk_do', ['what' => 'aktion'], false),
				'url'		=> $this->helper->route('modern_forum_talks', ['id' => 999999999], false),
				'list'		=> $this->helper->route('modern_forum_talks', [], false),
				'newest'	=> $newest,
				'live'		=> $this->access->on('talks_live'),
				'max'		=> (int) $this->config['max_filesize_pm'],
				'width'		=> (int) $this->config['img_max_width'],
				'height'	=> (int) $this->config['img_max_height'],
				'draft'		=> $this->draft($id),
				'many'		=> $this->talks->may_group(),
				'lang'		=> $lang,
			]),
			'MF_MAY_START'	=> $this->talks->may_send(),
			'MF_ATTACH'		=> $this->talks->may_attach(),
			'U_MF_TALKS'	=> $this->helper->route('modern_forum_talks'),
			'U_MF_TALK_NEW'	=> $this->helper->route('modern_forum_talk_new'),
			'S_IN_UCP'		=> false,
		]);
	}

	protected function draft($id)
	{
		$row = $id && $this->access->on('drafts') ? $this->rows('SELECT draft_data FROM ' . $this->tables['drafts'] . ' WHERE user_id = ' . $this->me() . " AND draft_key = 'm" . (int) $id . "'", 1) : [];
		return $row ? (string) (json_decode($row[0]['draft_data'], true)['message'] ?? '') : '';
	}

	/* ---- Darstellung ---- */

	protected function avatar($row)
	{
		return !empty($row['user_avatar']) ? phpbb_get_user_avatar($row, 'USER_AVATAR', false, false) : '';
	}

	protected static function initial($name)
	{
		return htmlspecialchars(utf8_strtoupper(utf8_substr(access::plain($name), 0, 1)) ?: '?', ENT_COMPAT, 'UTF-8');
	}

	/** Heute die Uhrzeit, diese Woche der Tag, sonst das Datum */
	protected function short_time($time)
	{
		$day = function ($t) { return $this->user->format_date($t, 'Y-m-d', true); };
		return $this->user->format_date($time, $day($time) === $day(time()) ? 'H:i' : ($time > time() - 518400 ? 'D' : 'd.m.Y'), true);
	}

	protected function show_list($current, $search, $start)
	{
		$search = trim($search);
		$list = $this->talks->listing($start, self::LIST_SIZE + 1, $search);
		foreach (array_slice($list, 0, self::LIST_SIZE) as $item)
		{
			$last = $item['last'];
			$mine = (int) $last['author_id'] === $this->me();
			$others = $item['others'];
			$title = $this->talks->title($item['talk'], $others);
			$text = $last['pm_deleted'] ? access::plain($this->language->lang('MF_TALK_RETRACTED')) : ($last['message_text'] === '' ? '' : $this->access->excerpt($last['message_text'], 90));
			$text = $text === '' ? access::plain($this->language->lang($last['message_attachment'] ? 'MF_TALK_IMAGE' : 'MF_TALK_QUOTE')) : $text;
			$who = $mine ? $this->language->lang('MF_TALK_YOU') : (count($others) > 1 && isset($others[(int) $last['author_id']]) ? $others[(int) $last['author_id']]['username'] : '');
			$this->template->assign_block_vars('mf_list', [
				'URL'		=> $this->helper->route('modern_forum_talks', ['id' => (int) $item['talk']['talk_id']]),
				'ID'		=> (int) $item['talk']['talk_id'],
				'ON'		=> (int) $item['talk']['talk_id'] === (int) $current,
				'TITLE'		=> $title,
				'AVATAR'	=> count($others) === 1 ? $this->avatar(reset($others)) : '',
				'INITIAL'	=> self::initial($title),
				'GROUP'		=> count($others) > 1 ? count($others) + 1 : 0,
				'UNREAD'	=> $item['unread'],
				'MUTED'		=> (bool) $item['talk']['talk_muted'],
				'WHO'		=> $who,
				'TEXT'		=> htmlspecialchars($text, ENT_COMPAT, 'UTF-8'),
				'TIME'		=> $this->short_time($last['message_time']),
			]);
		}
		$url = function ($from) use ($search) { return $this->helper->route('modern_forum_talks', array_filter(['q' => html_entity_decode($search, ENT_COMPAT, 'UTF-8'), 'start' => $from])); };
		$this->template->assign_vars([
			'MF_LIST_QUERY'	=> $search,
			'U_MF_OLDER'	=> count($list) > self::LIST_SIZE ? $url($start + self::LIST_SIZE) : '',
			'U_MF_NEWER'	=> $start > 0 ? $url(max(0, $start - self::LIST_SIZE)) : '',
		]);
	}

	/** @return string Titel */
	protected function show(array $talk)
	{
		$id = (int) $talk['talk_id'];
		$others = $this->talks->members([$id])[$id];
		$title = $this->talks->title($talk, $others);
		$jump = $this->request->variable('msg', 0);
		$found = $this->talks->messages($id);
		// Eine bestimmte ältere Nachricht: von dort bis heute alles zeigen wäre zu viel, also ab ihr rückwärts
		$away = $jump && $found['more'] && $jump < (int) $found['rows'][0]['msg_id'];
		$found = $away ? $this->talks->messages($id, $jump + 1) : $found;
		$this->show_messages($found['rows'], count($others) > 1);
		$last = $found['rows'] ? (int) end($found['rows'])['msg_id'] : 0;
		if (!$away)
		{
			$this->talks->read($id, PHP_INT_MAX);
			$this->talks->here($talk);
		}
		$can = $this->talks->receivers($talk);
		$change = $this->talks->may_change($talk);
		$sendable = $can && $this->talks->may_send() && (count($can) < 2 || $this->talks->may_group());
		foreach ($others as $row)
		{
			if (!$row['left_time'])
			{
				$this->template->assign_block_vars('mf_people', [
					'ID'	=> $row['member_id'],
					'NAME'	=> $row['user_id'] ? get_username_string('full', $row['user_id'], $row['username'], $row['user_colour']) : $row['username'],
					'PLAIN'	=> $row['username'],
					'OUT'	=> $change && (int) $talk['starter_id'] === $this->me(),
				]);
			}
		}
		$one = count($others) === 1 ? reset($others) : null;
		$this->template->assign_vars([
			'MF_TALK'		=> $id,
			'MF_TITLE'		=> $title,
			'MF_NAMED'		=> $talk['talk_title'],
			'MF_PAIR'		=> $talk['pair'],
			'MF_AVATAR'		=> $one ? $this->avatar($one) : '',
			'MF_INITIAL'	=> self::initial($title),
			'U_MF_PROFILE'	=> $one && $one['user_id'] ? get_username_string('profile', $one['user_id'], $one['username'], $one['user_colour']) : '',
			'MF_COUNT'		=> count(array_filter($others, function ($row) { return !$row['left_time']; })) + 1,
			'MF_MORE'		=> $found['more'],
			'MF_AWAY'		=> $away,
			'U_MF_TALK'		=> $this->helper->route('modern_forum_talks', ['id' => $id]),
			'MF_LAST'		=> $last,
			'MF_SEEN'		=> $this->talks->seen_until($talk, $others),
			'MF_MUTED'		=> (bool) $talk['talk_muted'],
			'MF_SENDABLE'	=> $sendable,
			'MF_WHY'		=> $sendable ? '' : $this->language->lang($talk['left_time'] ? 'MF_TALK_WHY_LEFT' : ($talk['talk_key'][0] === 'm' ? 'MF_TALK_WHY_WIDE' : ($can && $this->talks->may_send() ? 'MF_TALK_ONLY_ONE' : ($this->talks->may_send() ? 'MF_TALK_END' : 'MF_TALK_NOT_ALLOWED')))),
			'MF_MAY_CHANGE'	=> $change,
			'MF_MAY_LEAVE'	=> in_array($talk['talk_key'][0], ['n', 's'], true) && !$talk['left_time'],
			'MF_MAY_WIPE'	=> $this->auth->acl_get('u_pm_delete'),
		]);
		$this->prefill();
		return $title;
	}

	protected function show_messages(array $rows, $group, ?array $before = null)
	{
		$files = [];
		$with = array_map('intval', array_column(array_filter($rows, function ($row) { return $row['message_attachment']; }), 'msg_id'));
		if ($with && $this->config['allow_pm_attach'] && $this->auth->acl_get('u_pm_download'))
		{
			foreach ($this->rows('SELECT * FROM ' . $this->tables['attachments'] . ' WHERE in_message = 1 AND is_orphan = 0 AND ' . $this->db->sql_in_set('post_msg_id', $with) . ' ORDER BY attach_id') as $file)
			{
				$files[(int) $file['post_msg_id']][] = $file;
			}
			if (!function_exists('parse_attachments'))
			{
				include $this->root_path . 'includes/functions_content.' . $this->php_ext;
			}
		}
		$this->language->add_lang('viewtopic');
		$last = $before;
		$subject = $before ? $this->bare($before['message_subject']) : null;
		foreach ($rows as $row)
		{
			$id = (int) $row['msg_id'];
			$mine = (int) $row['author_id'] === $this->me();
			$flags = ($row['enable_bbcode'] ? OPTION_FLAG_BBCODE : 0) | ($row['enable_smilies'] ? OPTION_FLAG_SMILIES : 0) | ($row['enable_magic_url'] ? OPTION_FLAG_LINKS : 0);
			$html = $row['pm_deleted'] || $row['message_text'] === '' ? '' : generate_text_for_display($row['message_text'], $row['bbcode_uid'], $row['bbcode_bitfield'], $flags);
			$attached = $files[$id] ?? [];
			if ($attached)
			{
				$count = [];
				parse_attachments(false, $html, $attached, $count);
			}
			$day = $this->user->format_date($row['message_time'], 'Y-m-d', true);
			$new_day = !$last || $this->user->format_date($last['message_time'], 'Y-m-d', true) !== $day;
			$own_subject = $this->bare($row['message_subject']);
			$this->template->assign_block_vars('mf_messages', [
				'ID'		=> $id,
				'DAY'		=> $new_day ? $this->day($row['message_time']) : '',
				'FOLLOWS'	=> !$new_day && $last && $last['author_id'] === $row['author_id'] && $row['message_time'] - $last['message_time'] < 300,
				'MINE'		=> $mine,
				'AUTHOR'	=> $mine ? '' : ($row['author_id'] == ANONYMOUS || $row['username'] === null ? $this->language->lang('MF_TALK_GONE') : get_username_string('full', $row['author_id'], $row['username'], $row['user_colour'])),
				'GROUP'		=> $group,
				// Ältere Nachrichten haben einen echten Betreff, neue nur den Anfang ihres Textes
				'SUBJECT'	=> !$row['pm_deleted'] && $own_subject !== $subject && !$this->echoes($own_subject, $row['message_text']) ? censor_text($own_subject) : '',
				'TEXT'		=> $html,
				'FILES'		=> array_values($attached),
				'GONE'		=> (bool) $row['pm_deleted'],
				'TIME'		=> $this->user->format_date($row['message_time'], 'H:i', true),
				'FULL_TIME'	=> $this->user->format_date($row['message_time'], false, true),
				'EDITED'	=> $row['message_edit_count'] > 0,
				'CHANGE'	=> $this->talks->may_edit($row),
				'RETRACT'	=> $this->talks->open_to_change($row),
				'DELETE'	=> $this->auth->acl_get('u_pm_delete'),
				'QUOTE'		=> !$row['pm_deleted'] && $row['message_text'] !== '',
				'U_FORWARD'	=> !$row['pm_deleted'] && $row['message_text'] !== '' && $this->config['forward_pm'] && $this->auth->acl_get('u_pm_forward') && $this->talks->may_send() ? $this->helper->route('modern_forum_talk_new', ['forward' => $id]) : '',
				'U_REPORT'	=> !$mine && !$row['pm_deleted'] && $this->config['allow_pm_report'] ? $this->helper->route('phpbb_report_pm_controller', ['id' => $id]) : '',
			]);
			$subject = $own_subject;
			$last = $row;
		}
	}

	protected function bare($subject)
	{
		return preg_replace('/^(?:(?:Re|Fwd?|WG|AW): *)+/i', '', $subject);
	}

	protected function echoes($subject, $xml)
	{
		$plain = access::plain($subject);
		if (in_array($plain, [access::plain($this->language->lang('MF_TALK_IMAGE')), 'Bild', 'Image'], true))
		{
			return true;
		}
		$begin = rtrim($plain, ' …');
		return $begin === '' || strpos($this->access->excerpt($xml, 200), $begin) === 0;
	}

	protected function day($time)
	{
		$day = function ($t) { return $this->user->format_date($t, 'Y-m-d', true); };
		foreach (['TODAY' => 0, 'YESTERDAY' => 86400] as $name => $back)
		{
			if ($day($time) === $day(time() - $back))
			{
				return $this->language->lang(['datetime', $name]);
			}
		}
		return $this->user->format_date($time, $this->language->lang('MF_TALK_DAY'), true);
	}

	/* ---- Aktionen ---- */

	protected function part($file)
	{
		$this->template->set_filenames(['mf_' . $file => '@modern_forum/' . $file . '.html']);
		return $this->template->assign_display('mf_' . $file);
	}

	protected function outcome(array $done)
	{
		if (isset($done['error']))
		{
			$text = $this->language->lang($done['error'], $done['detail'] ?? '');
			$text = $done['error'] === 'MF_TALK_TEXT' ? $done['detail'] : access::plain($text);
			return $this->json(['error' => $text], 400);
		}
		return $this->json(['talk' => $done['talk'] ?? 0, 'msg' => $done['msg'] ?? 0]);
	}

	/** Alles per POST mit Zeichen, auch das Nachfragen: Es vermerkt Gelesenes */
	public function act($what)
	{
		$this->language->add_lang('talks', 'modern/forum');
		if (!$this->may_write('talks') || !$this->talks->available())
		{
			return $this->refuse(403, $this->access->member() ? 'MF_TALK_FAILED' : 'MF_LOGIN_NEEDED');
		}
		$id = $this->request->variable('talk', 0);
		$text = html_entity_decode($this->request->variable('message', '', true), ENT_COMPAT, 'UTF-8');
		$files = $this->request->variable('files', [0]);
		switch ($what)
		{
			case 'people':
				return $this->people($this->request->variable('q', '', true));
			case 'start':
				$group = $this->request->variable('group', 0);
				return $this->outcome($group ? $this->talks->to_group($group, $text, $files) : $this->talks->start($this->request->variable('to', [0]), $this->request->variable('title', '', true), $text, $files));
			case 'upload':
				return $this->take_file();
			case 'edit':
			case 'delete':
			case 'source':
			case 'quote':
				$row = $this->talks->message($this->request->variable('msg', 0));
				if (!$row || ($what !== 'delete' && $row['pm_deleted']))
				{
					return $this->refuse(404, 'MF_TALK_FAILED');
				}
				if ($what === 'edit')
				{
					return $this->outcome($this->talks->edit($row, $text));
				}
				if ($what === 'source')
				{
					return $this->json(['text' => $this->talks->source($row)]);
				}
				if ($what === 'quote')
				{
					return $this->json(['text' => $this->talks->quote($row['message_text'], $row['username'] ?? '', $row['message_time'], $row['author_id'])]);
				}
				if (!$this->auth->acl_get('u_pm_delete'))
				{
					return $this->refuse(403, 'MF_TALK_NOT_ALLOWED');
				}
				$this->talks->delete($row);
				return $this->json(['ok' => true]);
		}

		$talk = $this->talks->get($id);
		if (!$talk)
		{
			return $what === 'news' ? $this->news(null) : $this->refuse(404, 'MF_TALK_FAILED');
		}
		switch ($what)
		{
			case 'news':
				return $this->news($talk);
			case 'older':
				$found = $this->talks->messages($id, max(1, $this->request->variable('before', 0)));
				$this->show_messages($found['rows'], count($this->talks->members([$id])[$id]) > 1);
				return $this->json(['html' => $this->part('talk_messages'), 'more' => $found['more']]);
			case 'send':
				return $this->outcome($this->talks->reply($talk, $text, $files));
			case 'mute':
				$this->talks->mute($id, $this->request->variable('on', 0));
				return $this->json(['ok' => true]);
			case 'wipe':
				if (!$this->auth->acl_get('u_pm_delete'))
				{
					return $this->refuse(403, 'MF_TALK_NOT_ALLOWED');
				}
				$this->talks->wipe($id);
				return $this->json(['ok' => true]);
			case 'leave':
				if (!in_array($talk['talk_key'][0], ['n', 's'], true) || $talk['left_time'])
				{
					return $this->refuse(403, 'MF_TALK_FAILED');
				}
				$this->talks->leave($talk);
				return $this->json(['ok' => true]);
			case 'rename':
			case 'add':
			case 'remove':
				if (!$this->talks->may_change($talk) || ($what === 'remove' && (int) $talk['starter_id'] !== $this->me()))
				{
					return $this->refuse(403, 'MF_TALK_NOT_ALLOWED');
				}
				if ($what === 'rename')
				{
					$this->talks->rename($talk, $this->request->variable('title', '', true));
					return $this->json(['ok' => true]);
				}
				return $this->outcome($this->talks->$what($talk, $this->request->variable('user', 0)));
		}
		return $this->refuse(404, 'MF_TALK_FAILED');
	}

	/** Was ist neu, in dieser Unterhaltung und in der Liste? */
	protected function news($talk)
	{
		$this->talks->adopt();
		$data = [];
		$focus = $this->request->variable('focus', 0);
		if ($talk)
		{
			$id = (int) $talk['talk_id'];
			$after = $this->request->variable('after', 0);
			$members = $this->talks->members([$id])[$id];
			$found = $this->talks->messages($id, 0, max(1, $after));
			if ($found['rows'])
			{
				$before = $after ? $this->talks->message($after) : null;
				$this->show_messages($found['rows'], count($members) > 1, $before);
				$data['html'] = $this->part('talk_messages');
				$data['last'] = (int) end($found['rows'])['msg_id'];
				$data['again'] = $found['more'];
			}
			if ($focus)
			{
				$this->talks->read($id, $data['last'] ?? $after);
				$this->talks->here($talk);
			}
			$data['seen'] = $this->talks->seen_until($talk, $members);
		}
		list($data['newest'], $data['unread']) = $this->talks->pulse();
		if ($data['newest'] !== $this->request->variable('newest', 0) || $this->request->variable('count', 0) !== $data['unread'])
		{
			$this->show_list($talk ? (int) $talk['talk_id'] : 0, '', 0);
			$data['list'] = $this->part('talk_list');
		}
		return $this->json($data);
	}

	protected function people($text)
	{
		$clean = utf8_clean_string($text);
		if ($clean === '' || !$this->talks->may_send())
		{
			return $this->json(['people' => []]);
		}
		$rows = $this->rows('SELECT user_id, username FROM ' . $this->tables['users'] . ' WHERE username_clean ' . $this->db->sql_like_expression($clean . $this->db->get_any_char()) . ' AND ' . $this->db->sql_in_set('user_type', [USER_NORMAL, USER_FOUNDER]) . ' AND user_id <> ' . $this->me() . ' ORDER BY username_clean', 8);
		return $this->json(['people' => array_map(function ($row) { return ['id' => (int) $row['user_id'], 'name' => access::plain($row['username'])]; }, $rows)]);
	}

	protected function take_file()
	{
		if (!$this->talks->may_attach() || !$this->talks->may_send())
		{
			return $this->refuse(403, 'MF_TALK_NOT_ALLOWED');
		}
		$this->language->add_lang('posting');
		if (!function_exists('create_thumbnail'))
		{
			include $this->root_path . 'includes/functions_posting.' . $this->php_ext;
		}
		// Wer hochlädt und nie abschickt, soll den Speicher nicht füllen
		if ($this->number('SELECT COUNT(attach_id) AS n FROM ' . $this->tables['attachments'] . ' WHERE poster_id = ' . $this->me() . ' AND is_orphan = 1 AND in_message = 1') > 40)
		{
			return $this->refuse(400, 'MF_TALK_FAILED');
		}
		$file = $this->upload->upload('fileupload', false, false, '', true);
		if (!empty($file['error']) || empty($file['post_attach']))
		{
			return $this->json(['error' => access::plain(implode(' ', $file['error'] ?? [])) ?: access::plain($this->language->lang('MF_TALK_FAILED'))], 400);
		}
		$this->db->sql_query('INSERT INTO ' . $this->tables['attachments'] . ' ' . $this->db->sql_build_array('INSERT', [
			'physical_filename'	=> $file['physical_filename'],
			'attach_comment'	=> '',
			'real_filename'		=> $file['real_filename'],
			'extension'			=> $file['extension'],
			'mimetype'			=> $file['mimetype'],
			'filesize'			=> $file['filesize'],
			'filetime'			=> $file['filetime'],
			'thumbnail'			=> $file['thumbnail'],
			'is_orphan'			=> 1,
			'in_message'		=> 1,
			'poster_id'			=> $this->me(),
		]));
		return $this->json(['id' => (int) $this->db->sql_nextid()]);
	}
}
