<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\event;

use modern\forum\core\access;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/** Die Seite „Das Team“. Gruppen und Reihenfolge verwaltet weiterhin phpBB. */
class portraits implements EventSubscriberInterface
{
	protected $access;
	protected $db;
	protected $language;
	protected $template;
	protected $user;
	protected $tables;
	protected $seen;

	public function __construct(access $access, \phpbb\db\driver\driver_interface $db, \phpbb\language\language $language, \phpbb\template\template $template, \phpbb\user $user, array $tables)
	{
		$this->access = $access;
		$this->db = $db;
		$this->language = $language;
		$this->template = $template;
		$this->user = $user;
		$this->tables = $tables;
	}

	public static function getSubscribedEvents()
	{
		return [
			'core.memberlist_team_modify_query'				=> 'query',
			'core.memberlist_team_modify_template_vars'		=> 'person',
			'core.twig_environment_render_template_before'	=> 'template',
		];
	}

	public function query($event)
	{
		if ($this->access->on('teampage'))
		{
			$this->language->add_lang('talks', 'modern/forum');
			$sql = $event['sql_ary'];
			$sql['SELECT'] .= ', u.user_lastvisit, u.user_allow_viewonline, u.user_avatar, u.user_avatar_type, u.user_avatar_width, u.user_avatar_height';
			$event['sql_ary'] = $sql;
		}
	}

	public function person($event)
	{
		if (!$this->access->on('teampage'))
		{
			return;
		}
		$row = $event['row'];
		$vars = $event['template_vars'];
		$wide = (int) $row['user_avatar_width'];
		if (strpos((string) $row['user_avatar_type'], 'gravatar') !== false)
		{
			// Gravatar liefert jede gewünschte Größe
			$row['user_avatar_width'] = $row['user_avatar_height'] = $wide = 480;
		}
		$name = access::plain($row['username']);
		$event['template_vars'] = array_merge($vars, [
			'MF_AVATAR'		=> $row['user_avatar'] !== '' ? phpbb_get_user_avatar($row, 'USER_AVATAR', false, false) : '',
			'MF_FILLS'		=> $wide >= 200,
			'MF_INITIAL'	=> htmlspecialchars(utf8_strtoupper(utf8_substr($name, 0, 1)), ENT_COMPAT, 'UTF-8'),
			'MF_ROLE'		=> $vars['RANK_TITLE'] ?: '',
			'MF_ACTIVE'		=> $row['user_type'] == USER_INACTIVE ? '' : $this->active($row),
			'MF_WRITE'		=> !empty($vars['U_PM']) && $row['user_id'] != $this->user->data['user_id'] && $this->access->member() ? $vars['U_PM'] : '',
		]);
	}

	/** Bewusst grob. Wer seinen Onlinestatus verbirgt, bleibt ohne Angabe. */
	protected function active(array $row)
	{
		if (!$row['user_allow_viewonline'])
		{
			return '';
		}
		if ($this->seen === null)
		{
			$this->seen = [];
			$result = $this->db->sql_query('SELECT session_user_id, MAX(session_time) AS t FROM ' . $this->tables['sessions'] . ' WHERE session_user_id <> ' . ANONYMOUS . ' AND session_viewonline = 1 GROUP BY session_user_id');
			while ($session = $this->db->sql_fetchrow($result))
			{
				$this->seen[(int) $session['session_user_id']] = (int) $session['t'];
			}
			$this->db->sql_freeresult($result);
		}
		$time = max((int) $row['user_lastvisit'], $this->seen[(int) $row['user_id']] ?? 0);
		if (!$time)
		{
			return '';
		}
		$day = $this->user->format_date($time, 'Y-m-d', true);
		$key = $day === $this->user->format_date(time(), 'Y-m-d', true) ? 'TODAY' : ($time > time() - 604800 ? 'WEEK' : ($time > time() - 2592000 ? 'MONTH' : 'LONG'));
		return $this->language->lang('MF_TEAM_' . $key);
	}

	/** Nur die Darstellung wird ausgetauscht, so passt sie in jeden Style */
	public function template($event)
	{
		if ($event['name'] === 'memberlist_team.html' && $this->access->on('teampage'))
		{
			$event['name'] = '@modern_forum/portraits.html';
		}
	}
}
