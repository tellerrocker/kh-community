<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\event;

use modern\forum\core\access;
use modern\forum\core\urls;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/** Alles, was die ganze Seite betrifft: Skriptdaten, lesbare Adressen, Angaben für Suchmaschinen und Linkvorschau */
class page implements EventSubscriberInterface
{
	protected $access;
	protected $auth;
	protected $config;
	protected $db;
	protected $helper;
	protected $language;
	protected $push;
	protected $reactions;
	protected $symfony_request;
	protected $template;
	protected $urls;
	protected $user;
	protected $tables;
	protected $php_ext;

	protected $seo = [];

	public function __construct(access $access, \phpbb\auth\auth $auth, \phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, \phpbb\controller\helper $helper, \phpbb\language\language $language, \modern\forum\core\push $push, \modern\forum\core\reactions $reactions, \phpbb\symfony_request $symfony_request, \phpbb\template\template $template, urls $urls, \phpbb\user $user, array $tables, $php_ext)
	{
		$this->access = $access;
		$this->auth = $auth;
		$this->config = $config;
		$this->db = $db;
		$this->helper = $helper;
		$this->language = $language;
		$this->push = $push;
		$this->reactions = $reactions;
		$this->symfony_request = $symfony_request;
		$this->template = $template;
		$this->urls = $urls;
		$this->user = $user;
		$this->tables = $tables;
		$this->php_ext = $php_ext;
	}

	public static function getSubscribedEvents()
	{
		return [
			'core.common'										=> 'normalise_request',
			'core.user_setup'									=> 'load_language',
			'core.page_header_after'							=> 'page_header',
			'core.viewtopic_modify_forum_id'					=> 'know_topic',
			'core.viewtopic_assign_template_vars_before'		=> ['topic_urls', -10],
			'core.viewtopic_modify_page_title'					=> 'topic_seo',
			'core.viewforum_modify_page_title'					=> 'forum_seo',
			'core.viewforum_get_topic_data'						=> ['know_forum', 10],
			'core.viewforum_modify_topicrow'					=> ['topic_row', -10],
			'core.display_forums_modify_template_vars'			=> 'forum_row',
			'core.generate_forum_nav'							=> 'forum_nav',
			'core.search_modify_tpl_ary'						=> ['search_row', -10],
			'core.pagination_generate_page_link'				=> 'page_link',
		];
	}

	/* ---- Lesbare Adressen ---- */

	/**
	 * Nach dem Umschreiben durch den Webserver lautet die Adresse „titel-t12“, ausgeführt wird viewtopic.php.
	 * phpBB würde den Titel für einen Unterpfad halten. Darum sieht es ab hier die gewohnte Adresse.
	 */
	public function normalise_request()
	{
		$server = $this->symfony_request->server;
		$script = (string) $server->get('SCRIPT_NAME');
		$path = (string) parse_url((string) $server->get('REQUEST_URI'), PHP_URL_PATH);
		if (preg_match('#/view(topic|forum)\.' . $this->php_ext . '$#', $script) && preg_match('#/[^/]+-[tf]\d+$#', $path))
		{
			if (!headers_sent())
			{
				header('X-Modern-Forum: rewrite');
			}
			$values = $server->all();
			$query = (string) $server->get('QUERY_STRING');
			$values['REQUEST_URI'] = $script . ($query === '' ? '' : '?' . $query);
			$request = $this->symfony_request;
			$request->initialize($request->query->all(), $request->request->all(), $request->attributes->all(), $request->cookies->all(), $request->files->all(), $values);
		}
	}

	public function know_topic($event)
	{
		$topic = $event['topic_data'];
		$this->urls->know('t', $topic['topic_id'], $topic['topic_title']);
		$this->urls->know('f', $topic['forum_id'], $topic['forum_name']);
	}

	public function topic_urls($event)
	{
		$event['base_url'] = $this->urls->nice($event['base_url']);
		$event['viewtopic_url'] = $this->urls->nice($event['viewtopic_url']);
	}

	public function know_forum($event)
	{
		$this->urls->know('f', $event['forum_data']['forum_id'], $event['forum_data']['forum_name']);
	}

	public function topic_row($event)
	{
		$row = $event['topic_row'];
		if (!empty($row['U_VIEW_TOPIC']))
		{
			$id = $event['row']['topic_moved_id'] ?: $event['row']['topic_id'];
			$this->urls->know('t', $id, $event['row']['topic_title']);
			$row['U_VIEW_TOPIC'] = $this->urls->nice($row['U_VIEW_TOPIC']);
			$event['topic_row'] = $row;
		}
	}

	public function forum_row($event)
	{
		$row = $event['forum_row'];
		$this->urls->know('f', $event['row']['forum_id'], $event['row']['forum_name']);
		$row['U_VIEWFORUM'] = $this->urls->nice($row['U_VIEWFORUM']);
		$event['forum_row'] = $row;

		$subforums = $event['subforums_row'];
		foreach ($subforums as $key => $subforum)
		{
			if (preg_match('/[?&;]f=(\d+)/', $subforum['U_SUBFORUM'], $match))
			{
				$this->urls->know('f', $match[1], $subforum['SUBFORUM_NAME']);
				$subforums[$key]['U_SUBFORUM'] = $this->urls->nice($subforum['U_SUBFORUM']);
			}
		}
		$event['subforums_row'] = $subforums;
	}

	public function forum_nav($event)
	{
		$all = $event['navlinks_parents'];
		$all[] = $event['navlinks'];
		foreach ($all as $key => $link)
		{
			if (isset($link['U_BREADCRUMB'], $link['BREADCRUMB_NAME']) && preg_match('/[?&;]f=(\d+)/', $link['U_BREADCRUMB'], $match))
			{
				$this->urls->know('f', $match[1], $link['BREADCRUMB_NAME']);
				$all[$key]['U_BREADCRUMB'] = $this->urls->nice($link['U_BREADCRUMB']);
			}
		}
		$event['navlinks'] = array_pop($all);
		$event['navlinks_parents'] = $all;
	}

	public function search_row($event)
	{
		$row = $event['tpl_ary'];
		$this->urls->know('t', $event['row']['topic_id'], $event['row']['topic_title']);
		$this->urls->know('f', $event['row']['forum_id'], $event['row']['forum_name'] ?? '');
		foreach (['U_VIEW_TOPIC', 'U_VIEW_FORUM'] as $name)
		{
			if (!empty($row[$name]))
			{
				$row[$name] = $this->urls->nice($row[$name]);
			}
		}
		$event['tpl_ary'] = $row;
	}

	public function page_link($event)
	{
		if (!$event['generate_page_link_override'] && is_string($event['base_url']))
		{
			$nice = $this->urls->nice($event['base_url']);
			if ($nice !== $event['base_url'])
			{
				$start = ($event['on_page'] - 1) * $event['per_page'];
				$event['generate_page_link_override'] = $nice . ($start > 0 ? (strpos($nice, '?') === false ? '?' : '&amp;') . $event['start_name'] . '=' . $start : '');
			}
		}
	}

	/* ---- Suchmaschinen und Linkvorschau ---- */

	public function topic_seo($event)
	{
		$this->seo = ['topic' => $event['topic_data'], 'start' => (int) $event['start'], 'posts' => $event['post_list']];
	}

	public function forum_seo($event)
	{
		$this->seo = ['forum' => $event['forum_data'], 'start' => (int) $event['start']];
	}

	protected function absolute($url)
	{
		return generate_board_url() . '/' . preg_replace('#^(\.{0,2}/)+#', '', $url);
	}

	protected function topic_url($id, $start = 0)
	{
		return $this->absolute($this->urls->nice('viewtopic.' . $this->php_ext . '?t=' . (int) $id . ($start ? '&start=' . $start : '')));
	}

	protected function head()
	{
		$site = access::plain($this->config['sitename']);
		$meta = [
			'og:site_name'	=> $site,
			'og:type'		=> 'website',
			'og:title'		=> $site,
			'og:description'	=> access::plain($this->config['site_desc']),
			'og:url'		=> generate_board_url() . '/',
			'og:image'		=> $this->helper->route('modern_forum_icon', ['size' => 512], false, '', 0),
		];
		$data = null;
		$large = false;

		if (isset($this->seo['topic']))
		{
			$topic = $this->seo['topic'];
			$url = $this->topic_url($topic['topic_id'], $this->seo['start']);
			$posts = $this->seo_posts($topic);
			$first = $posts[(int) $topic['topic_first_post_id']] ?? null;
			$title = access::plain(censor_text($topic['topic_title']));
			$meta['og:type'] = 'article';
			$meta['og:title'] = $title;
			$meta['og:description'] = $first ? $this->access->excerpt($first['post_text'], 200) : '';
			$meta['og:url'] = $url;
			$meta['og:image'] = $this->helper->route('modern_forum_card', ['topic_id' => (int) $topic['topic_id'], 'v' => substr(md5($topic['topic_title'] . $this->config['mf_app_color']), 0, 8)], false, '', 0);
			$large = true;
			$data = $first && !$this->seo['start'] ? $this->structured($topic, $posts, $first, $title, $url) : null;
			$this->template->assign_var('U_CANONICAL', htmlspecialchars($url, ENT_COMPAT, 'UTF-8'));
		}
		else if (isset($this->seo['forum']))
		{
			$forum = $this->seo['forum'];
			$url = $this->absolute($this->urls->nice('viewforum.' . $this->php_ext . '?f=' . (int) $forum['forum_id'] . ($this->seo['start'] ? '&start=' . $this->seo['start'] : '')));
			$meta['og:title'] = access::plain($forum['forum_name']);
			$meta['og:description'] = access::plain(generate_text_for_display($forum['forum_desc'], $forum['forum_desc_uid'], $forum['forum_desc_bitfield'], $forum['forum_desc_options'])) ?: $meta['og:description'];
			$meta['og:url'] = $url;
			$this->template->assign_var('U_CANONICAL', htmlspecialchars($url, ENT_COMPAT, 'UTF-8'));
		}

		$html = '';
		if ($meta['og:description'] !== '')
		{
			$html .= '<meta name="description" content="' . htmlspecialchars($meta['og:description'], ENT_COMPAT, 'UTF-8') . "\">\n";
		}
		foreach ($meta as $name => $value)
		{
			$html .= $value === '' ? '' : '<meta property="' . $name . '" content="' . htmlspecialchars($value, ENT_COMPAT, 'UTF-8') . "\">\n";
		}
		$html .= ($large ? '<meta property="og:image:width" content="1200">' . "\n" . '<meta property="og:image:height" content="630">' . "\n" : '') . '<meta name="twitter:card" content="' . ($large ? 'summary_large_image' : 'summary') . "\">\n";
		if ($data)
		{
			$html .= '<script type="application/ld+json">' . access::json($data) . "</script>\n";
		}
		return $html;
	}

	/** Erster Beitrag, Lösung und die nächsten Antworten */
	protected function seo_posts(array $topic)
	{
		$ids = array_filter(array_unique(array_merge([(int) $topic['topic_first_post_id'], (int) $topic['mf_solved']], array_map('intval', array_slice($this->seo['posts'], 0, 11)))));
		$sql = 'SELECT p.post_id, p.topic_id, p.post_text, p.post_time, p.post_username, p.poster_id, u.username
			FROM ' . $this->tables['posts'] . ' p, ' . $this->tables['users'] . ' u
			WHERE ' . $this->db->sql_in_set('p.post_id', $ids) . '
				AND p.topic_id = ' . (int) $topic['topic_id'] . '
				AND p.post_visibility = ' . ITEM_APPROVED . '
				AND u.user_id = p.poster_id
			ORDER BY p.post_time, p.post_id';
		$result = $this->db->sql_query($sql);
		$posts = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$posts[(int) $row['post_id']] = $row;
		}
		$this->db->sql_freeresult($result);
		return $posts;
	}

	protected function structured(array $topic, array $posts, array $first, $title, $url)
	{
		$person = function ($row) {
			$person = ['@type' => 'Person', 'name' => access::plain($row['poster_id'] == ANONYMOUS ? ($row['post_username'] ?: $row['username']) : $row['username'])];
			if ($row['poster_id'] != ANONYMOUS)
			{
				$person['url'] = generate_board_url() . '/memberlist.' . $this->php_ext . '?mode=viewprofile&u=' . (int) $row['poster_id'];
			}
			return $person;
		};
		$item = function ($row, $type) use ($person) {
			return [
				'@type'			=> $type,
				'text'			=> $this->access->excerpt($row['post_text'], 1500),
				'datePublished'	=> gmdate('c', $row['post_time']),
				'author'		=> $person($row),
				'url'			=> generate_board_url() . '/viewtopic.' . $this->php_ext . '?p=' . (int) $row['post_id'] . '#p' . (int) $row['post_id'],
			];
		};
		$replies = array_diff_key($posts, [(int) $first['post_id'] => 1]);
		$count = max(0, (int) $topic['topic_posts_approved'] - 1);

		if ($this->access->on('solved') && !empty($topic['mf_qa']))
		{
			if (!$replies)
			{
				return null;
			}
			$question = ['name' => $title, 'answerCount' => $count] + $item($first, 'Question');
			$question['url'] = $url;
			foreach ($replies as $id => $row)
			{
				$answer = $item($row, 'Answer') + ['upvoteCount' => 0];
				if ($id === (int) $topic['mf_solved'])
				{
					$question['acceptedAnswer'] = $answer;
				}
				else
				{
					$question['suggestedAnswer'][] = $answer;
				}
			}
			return ['@context' => 'https://schema.org', '@type' => 'QAPage', 'mainEntity' => $question];
		}

		$post = ['@context' => 'https://schema.org'] + $item($first, 'DiscussionForumPosting');
		$post['headline'] = $title;
		$post['url'] = $url;
		$post['interactionStatistic'] = ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/CommentAction', 'userInteractionCount' => $count];
		foreach ($replies as $row)
		{
			$post['comment'][] = $item($row, 'Comment');
		}
		return $post;
	}

	/* ---- Jede Seite ---- */

	public function load_language($event)
	{
		$lang_set_ext = $event['lang_set_ext'];
		$lang_set_ext[] = ['ext_name' => 'modern/forum', 'lang_set' => 'common'];
		$event['lang_set_ext'] = $lang_set_ext;
	}

	public function page_header()
	{
		if (defined('ADMIN_START') || defined('IN_INSTALL'))
		{
			return;
		}

		$member = $this->access->member();
		$route = function ($name, $params = []) {
			return $this->helper->route('modern_forum_' . $name, $params, false);
		};
		$data = ['token' => $this->access->token(), 'member' => $member, 'url' => [], 'lang' => []];
		$lang = [];

		if ($this->access->on('reactions') && $member)
		{
			$data['url']['react'] = $route('react');
			foreach ($this->reactions->offered() as $name => $sign)
			{
				$data['reactions'][] = [$name, $sign, $this->language->lang('MF_REACTION_' . strtoupper($name))];
			}
		}
		if ($this->access->on('mentions') && $member)
		{
			$data['url']['users'] = $route('users');
		}
		if ($this->access->on('solved') && $member)
		{
			$data['url']['solve'] = $route('solve');
		}
		if ($this->access->on('live'))
		{
			$data['url']['news'] = $route('news');
			$lang = array_merge($lang, ['NEW_REPLY', 'NEW_REPLIES']);
		}
		if ($this->access->on('drafts') && $member)
		{
			$data['url']['draft'] = $route('draft');
			$lang = array_merge($lang, ['DRAFT_SAVED', 'DRAFT_RESTORED', 'DRAFT_FOUND', 'DRAFT_USE', 'DRAFT_DISCARD', 'DRAFT_FAILED']);
		}
		if ($this->access->on('preview'))
		{
			$data['url']['preview'] = $route('preview');
			$lang = array_merge($lang, ['LAST_REPLY', 'SOLUTION']);
		}
		if ($this->access->on('search') && $this->config['load_search'] && $this->auth->acl_get('u_search'))
		{
			$data['url']['search'] = $route('search');
			$data['url']['full'] = append_sid(generate_board_url() . '/search.' . $this->php_ext, false, false);
			if ($this->access->on('fulltext') && $this->config['mf_index_at'] == 0)
			{
				$data['url']['full'] = $route('find');
				$data['find'] = true;
			}
			$lang = array_merge($lang, ['SEARCH_POSTS', 'SEARCH', 'SEARCH_HINT', 'SEARCH_EMPTY', 'SEARCH_FULL', 'SEARCH_TOPICS', 'SEARCH_FORUMS', 'SEARCH_USERS', 'SOLVED', 'CLOSE']);
		}
		if ($this->access->on('similar'))
		{
			$data['url']['similar'] = $route('similar');
			$lang = array_merge($lang, ['SIMILAR', 'SOLVED']);
		}
		if ($this->access->on('app'))
		{
			// Ohne Sitzungskennung, sonst hielte der Browser es bei jedem Besuch für einen anderen Helfer
			$data['url']['sw'] = $this->helper->route('modern_forum_sw', [], false, '');
			$data['scope'] = rtrim((string) parse_url(generate_board_url(), PHP_URL_PATH), '/') . '/';
			if ($member)
			{
				$data['url']['push'] = $route('push');
				$data['key'] = $this->push->public_key();
				$lang = array_merge($lang, ['PUSH_ON', 'PUSH_OFF', 'PUSH_ACTIVE', 'PUSH_BLOCKED', 'PUSH_UNSUPPORTED', 'PUSH_IOS', 'PUSH_FAILED', 'INSTALL']);
			}
			$this->template->assign_vars([
				'U_MF_MANIFEST'		=> $this->helper->route('modern_forum_manifest', [], true, ''),
				'U_MF_ICON'			=> $this->helper->route('modern_forum_icon', ['size' => 180], true, ''),
				'MF_APP_COLOR'		=> $this->config['mf_app_color'],
				'MF_PUSH_PANEL'		=> $member,
			]);
		}
		$lang[] = 'FAILED';

		foreach (array_unique($lang) as $name)
		{
			$data['lang'][$name] = html_entity_decode($this->language->lang('MF_' . $name), ENT_QUOTES, 'UTF-8');
		}
		$this->template->assign_vars([
			'MF_DATA'	=> access::json($data),
			'MF_HEAD'	=> $this->access->on('seo') ? $this->head() : '',
		]);
	}
}
