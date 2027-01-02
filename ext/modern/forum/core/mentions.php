<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\core;

/** @Name und @"Name mit Leerzeichen" */
class mentions
{
	const PATTERN = '/(?<![\pL\pN_.@\/-])@(?:"(?<quoted>[^"\r\n]{2,60})"|(?<name>[\pL\pN_](?:[\pL\pN_.+-]{0,58}[\pL\pN_+-])?))/u';
	const LIMIT = 20;

	protected $db;
	protected $users_table;
	protected $found = [];

	public function __construct(\phpbb\db\driver\driver_interface $db, $users_table)
	{
		$this->db = $db;
		$this->users_table = $users_table;
	}

	public static function configure($configurator)
	{
		$configurator->Preg->match(self::PATTERN, 'MFMENTION');
		$tag = $configurator->tags->add('MFMENTION');
		foreach (['quoted', 'name', 'user'] as $name)
		{
			$tag->attributes->add($name)->required = false;
		}
		$tag->attributes['user']->filterChain->append('#uint');
		$tag->tagLimit = self::LIMIT;
		$tag->filterChain->append([self::class, 'filter'])->resetParameters()->addParameterByName('tag')->addParameterByName('mf_mentions');
		$tag->template = '<xsl:choose><xsl:when test="@user"><a class="mf-mention" href="{$MF_PROFILE}{@user}">@<xsl:value-of select="@name"/></a></xsl:when><xsl:otherwise><xsl:apply-templates/></xsl:otherwise></xsl:choose>';
		$configurator->registeredVars['mf_mentions'] = null;
		$configurator->rendering->parameters['MF_PROFILE'] = '';
	}

	/** Wird vom Textformatierer für jeden Treffer aufgerufen. Unbekannte Namen bleiben normaler Text. */
	public static function filter($tag, $mentions)
	{
		$name = $tag->hasAttribute('quoted') ? $tag->getAttribute('quoted') : ($tag->hasAttribute('name') ? $tag->getAttribute('name') : '');
		$user = $mentions ? $mentions->find($name) : null;
		if (!$user)
		{
			$tag->invalidate();
			return;
		}
		if ($tag->hasAttribute('quoted'))
		{
			$tag->removeAttribute('quoted');
		}
		$tag->setAttribute('name', html_entity_decode($user['username'], ENT_QUOTES, 'UTF-8'));
		$tag->setAttribute('user', (string) $user['user_id']);
	}

	public function find($name)
	{
		$clean = utf8_clean_string(htmlspecialchars($name, ENT_COMPAT, 'UTF-8'));
		if (!array_key_exists($clean, $this->found))
		{
			$sql = 'SELECT user_id, username
				FROM ' . $this->users_table . "
				WHERE username_clean = '" . $this->db->sql_escape($clean) . "'
					AND " . $this->db->sql_in_set('user_type', [USER_NORMAL, USER_FOUNDER]);
			$result = $this->db->sql_query($sql);
			$this->found[$clean] = count($this->found) < 100 ? $this->db->sql_fetchrow($result) : null;
			$this->db->sql_freeresult($result);
		}
		return $this->found[$clean];
	}

	/** Erwähnte Mitglieder, ohne die in Zitaten */
	public static function ids($xml)
	{
		if (strpos($xml, '<MFMENTION') === false)
		{
			return [];
		}
		$xml = \s9e\TextFormatter\Utils::removeTag($xml, 'QUOTE');
		return array_values(array_unique(array_filter(array_map('intval', \s9e\TextFormatter\Utils::getAttributeValues($xml, 'MFMENTION', 'user')))));
	}
}
