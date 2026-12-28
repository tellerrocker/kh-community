<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace khcommunity\editor\event;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class listener implements EventSubscriberInterface
{
	/** @var \phpbb\auth\auth */
	protected $auth;

	/** @var \phpbb\config\config */
	protected $config;

	/** @var \phpbb\db\driver\driver_interface */
	protected $db;

	/** @var \phpbb\language\language */
	protected $language;

	/** @var \phpbb\template\template */
	protected $template;

	/** @var \phpbb\path_helper */
	protected $path_helper;

	/** @var string */
	protected $bbcodes_table;

	/** @var string */
	protected $smilies_table;

	public function __construct(\phpbb\auth\auth $auth, \phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, \phpbb\language\language $language, \phpbb\template\template $template, \phpbb\path_helper $path_helper, $bbcodes_table, $smilies_table)
	{
		$this->auth = $auth;
		$this->config = $config;
		$this->db = $db;
		$this->language = $language;
		$this->template = $template;
		$this->path_helper = $path_helper;
		$this->bbcodes_table = $bbcodes_table;
		$this->smilies_table = $smilies_table;
	}

	public static function getSubscribedEvents()
	{
		return [
			'core.user_setup'									=> 'load_language',
			'core.display_custom_bbcodes'						=> 'posting_editor',
			'core.viewtopic_modify_quick_reply_template_vars'	=> 'quick_reply',
			'core.text_formatter_s9e_configure_after'			=> 'code_language',
		];
	}

	/** Beschriftungen, die in Beiträgen und im BBCode-Editor vorkommen */
	public function load_language($event)
	{
		$lang_set_ext = $event['lang_set_ext'];
		$lang_set_ext[] = [
			'ext_name'	=> 'khcommunity/editor',
			'lang_set'	=> 'common',
		];
		$event['lang_set_ext'] = $lang_set_ext;
	}

	/** Voller Editor: Beiträge, private Nachrichten, Signatur, Entwürfe */
	public function posting_editor()
	{
		if (defined('ADMIN_START'))
		{
			return;
		}

		$this->template->assign_var('KHE_DATA', $this->data());
	}

	/** Schnellantwort: Rechte des Forums kennt dort nur der Listener */
	public function quick_reply($event)
	{
		$forum_id = (int) $event['topic_data']['forum_id'];
		if (!$this->config['allow_bbcode'] || !$this->auth->acl_get('f_bbcode', $forum_id))
		{
			return;
		}

		$tpl_ary = $event['tpl_ary'];
		$tpl_ary['KHE_DATA'] = $this->data();
		$tpl_ary['KHE_FLAGS'] = json_encode([
			'img'		=> (bool) $this->auth->acl_get('f_img', $forum_id),
			'url'		=> (bool) $this->config['allow_post_links'],
			'quote'		=> true,
			'smilies_on'	=> $this->config['allow_smilies'] && $this->auth->acl_get('f_smilies', $forum_id),
			'maxSize'	=> (int) $this->config['max_post_font_size'],
		]);
		$event['tpl_ary'] = $tpl_ary;
	}

	/** [code=php] kennt phpBB schon, gibt die Sprache aber nicht aus */
	public function code_language($event)
	{
		$tags = $event['configurator']->tags;
		if (!isset($tags['CODE']))
		{
			return;
		}

		$template = (string) $tags['CODE']->template;
		if (strpos($template, 'language-') === false)
		{
			$tags['CODE']->template = preg_replace(
				'#<code>#',
				'<code><xsl:if test="@lang"><xsl:attribute name="class">language-<xsl:value-of select="@lang"/></xsl:attribute></xsl:if>',
				$template,
				1
			);
		}
	}

	/** Daten für das Skript als JSON, sicher in ein <script>-Element einsetzbar */
	protected function data()
	{
		$this->language->add_lang('editor', 'khcommunity/editor');
		$this->language->add_lang('posting');

		$tags = $custom = [];
		$sql = 'SELECT bbcode_tag, bbcode_helpline, bbcode_match, display_on_posting
			FROM ' . $this->bbcodes_table . '
			ORDER BY bbcode_tag';
		$result = $this->db->sql_query($sql);
		while ($row = $this->db->sql_fetchrow($result))
		{
			$tag = strtolower(rtrim($row['bbcode_tag'], '='));
			$tags[$tag] = $tag;

			if ($row['display_on_posting'] && strpos($row['bbcode_helpline'], 'KHE_BBCODE_') !== 0)
			{
				$help = $row['bbcode_helpline'];
				$custom[] = [
					'tag'	=> $row['bbcode_tag'],
					'close'	=> stripos($row['bbcode_match'], '[/' . $tag . ']') !== false,
					'help'	=> html_entity_decode($this->language->is_set(strtoupper($help)) ? $this->language->lang(strtoupper($help)) : $help, ENT_QUOTES, 'UTF-8'),
				];
			}
		}
		$this->db->sql_freeresult($result);

		$smilies = [];
		$path = $this->path_helper->get_web_root_path() . $this->config['smilies_path'] . '/';
		$sql = 'SELECT code, emotion, smiley_url, smiley_width, smiley_height, display_on_posting
			FROM ' . $this->smilies_table . '
			ORDER BY display_on_posting DESC, smiley_order';
		$result = $this->db->sql_query($sql, 3600);
		while ($row = $this->db->sql_fetchrow($result))
		{
			$smilies[] = [
				'code'	=> html_entity_decode($row['code'], ENT_QUOTES, 'UTF-8'),
				'title'	=> html_entity_decode($row['emotion'], ENT_QUOTES, 'UTF-8'),
				'src'	=> $path . $row['smiley_url'],
				'w'		=> (int) $row['smiley_width'],
				'h'		=> (int) $row['smiley_height'],
			];
		}
		$this->db->sql_freeresult($result);

		return json_encode([
			'tags'		=> array_values($tags),
			'custom'	=> $custom,
			'smilies'	=> $smilies,
			'schemes'	=> array_values(array_filter(array_map('trim', explode(',', strtolower($this->config['allowed_schemes_links']))))),
			'lang'		=> $this->language->get_lang_array()['KHE_UI'],
		], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
	}
}
