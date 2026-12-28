<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace khcommunity\editor\migrations;

/**
 * Legt die zusätzlichen BBCodes an. Gibt es ein Tag im Forum schon, bleibt es unangetastet.
 * Eigene Einträge sind am Hilfetext-Schlüssel KHE_BBCODE_… erkennbar.
 */
class install_bbcodes extends \phpbb\db\migration\migration
{
	public static function depends_on()
	{
		return ['\phpbb\db\migration\data\v330\v330'];
	}

	public function update_data()
	{
		return [
			['custom', [[$this, 'add_bbcodes']]],
		];
	}

	public function revert_data()
	{
		return [
			['custom', [[$this, 'remove_bbcodes']]],
		];
	}

	public static function bbcodes()
	{
		$title = '<xsl:choose><xsl:when test="@spoiler">{TEXT1}</xsl:when><xsl:otherwise>{L_KHE_SPOILER}</xsl:otherwise></xsl:choose>';

		return [
			// Tag => [Verwendung, HTML, Knopf im Quelltext-Modus]
			's'			=> ['[s]{TEXT}[/s]', '<s>{TEXT}</s>', 1],
			'h2'		=> ['[h2]{TEXT}[/h2]', '<h4 class="khe-h2">{TEXT}</h4>', 1],
			'h3'		=> ['[h3]{TEXT}[/h3]', '<h5 class="khe-h3">{TEXT}</h5>', 1],
			'spoiler'	=> ['[spoiler={TEXT1;optional}]{TEXT2}[/spoiler]', '<details class="khe-spoiler"><summary>' . $title . '</summary><div>{TEXT2}</div></details>', 1],
			'table'		=> ['[table]{TEXT}[/table]', '<div class="khe-table"><table>{TEXT}</table></div>', 0],
			'tr'		=> ['[tr]{TEXT}[/tr]', '<tr>{TEXT}</tr>', 0],
			'th'		=> ['[th]{TEXT}[/th]', '<th>{TEXT}</th>', 0],
			'td'		=> ['[td]{TEXT}[/td]', '<td>{TEXT}</td>', 0],
		];
	}

	public function add_bbcodes()
	{
		$existing = [];
		$max_id = NUM_CORE_BBCODES;

		$sql = 'SELECT bbcode_id, bbcode_tag
			FROM ' . BBCODES_TABLE;
		$result = $this->db->sql_query($sql);
		while ($row = $this->db->sql_fetchrow($result))
		{
			$existing[strtolower(rtrim($row['bbcode_tag'], '='))] = true;
			$max_id = max($max_id, (int) $row['bbcode_id']);
		}
		$this->db->sql_freeresult($result);

		foreach (self::bbcodes() as $tag => $data)
		{
			if (isset($existing[$tag]) || $max_id >= BBCODE_LIMIT)
			{
				continue;
			}

			$sql_ary = [
				'bbcode_id'				=> ++$max_id,
				'bbcode_tag'			=> $tag,
				'bbcode_helpline'		=> 'KHE_BBCODE_' . strtoupper($tag),
				'display_on_posting'	=> $data[2],
				'bbcode_match'			=> $data[0],
				'bbcode_tpl'			=> $data[1],
				// phpBB 3.3 wertet bbcode_match aus, diese Spalten sind nur noch Pflichtfelder
				'first_pass_match'		=> '/(?!)/',
				'first_pass_replace'	=> '',
				'second_pass_match'		=> '/(?!)/',
				'second_pass_replace'	=> '',
			];
			$this->db->sql_query('INSERT INTO ' . BBCODES_TABLE . ' ' . $this->db->sql_build_array('INSERT', $sql_ary));
		}
	}

	public function remove_bbcodes()
	{
		$helplines = [];
		foreach (array_keys(self::bbcodes()) as $tag)
		{
			$helplines[] = 'KHE_BBCODE_' . strtoupper($tag);
		}

		$this->db->sql_query('DELETE FROM ' . BBCODES_TABLE . '
			WHERE ' . $this->db->sql_in_set('bbcode_helpline', $helplines));
	}
}
