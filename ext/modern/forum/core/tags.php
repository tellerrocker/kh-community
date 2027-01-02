<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\core;

/** Schlagwörter der Themen */
class tags
{
	protected $config;
	protected $db;
	protected $tables;

	public function __construct(\phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, array $tables)
	{
		$this->config = $config;
		$this->db = $db;
		$this->tables = $tables;
	}

	/** „ SSL , Apache,ssl“ wird zu ['ssl' => 'SSL', 'apache' => 'Apache']. Werte sind HTML-maskiert wie alles aus phpBBs Anfragen. */
	public function parse($text)
	{
		$tags = [];
		foreach (explode(',', (string) $text) as $name)
		{
			$name = trim(preg_replace('/\s+/u', ' ', str_replace(['#', '/', '\\', '?'], ' ', $name)));
			$clean = utf8_clean_string($name);
			if ($clean !== '' && utf8_strlen(html_entity_decode($name, ENT_COMPAT, 'UTF-8')) <= 30 && utf8_strlen($name) <= 40 && strlen($clean) <= 160)
			{
				$tags += [$clean => $name];
			}
		}
		return array_slice($tags, 0, max(1, (int) $this->config['mf_tags_max']), true);
	}

	/** @return array topic_id => [tag_id => Name] */
	public function load(array $topics)
	{
		$found = [];
		if ($topics)
		{
			$result = $this->db->sql_query('SELECT r.topic_id, t.tag_id, t.tag_name FROM ' . $this->tables['topic_tags'] . ' r, ' . $this->tables['tags'] . ' t
				WHERE ' . $this->db->sql_in_set('r.topic_id', array_map('intval', $topics)) . ' AND t.tag_id = r.tag_id ORDER BY t.tag_clean');
			while ($row = $this->db->sql_fetchrow($result))
			{
				$found[(int) $row['topic_id']][(int) $row['tag_id']] = $row['tag_name'];
			}
			$this->db->sql_freeresult($result);
		}
		return $found;
	}

	public function find($clean)
	{
		$result = $this->db->sql_query('SELECT * FROM ' . $this->tables['tags'] . " WHERE tag_clean = '" . $this->db->sql_escape($clean) . "'");
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);
		return $row ?: null;
	}

	public function assign($topic_id, array $tags)
	{
		$topic_id = (int) $topic_id;
		$rows = [];
		foreach ($tags as $clean => $name)
		{
			$row = $this->find((string) $clean);
			if (!$row)
			{
				// Legt jemand dasselbe Schlagwort im selben Moment an, gewinnt der andere und wir verwenden seines
				$this->db->sql_return_on_error(true);
				$this->db->sql_query('INSERT INTO ' . $this->tables['tags'] . ' ' . $this->db->sql_build_array('INSERT', ['tag_name' => $name, 'tag_clean' => (string) $clean]));
				$this->db->sql_return_on_error(false);
				$row = $this->find((string) $clean);
			}
			if ($row)
			{
				$rows[(int) $row['tag_id']] = ['topic_id' => $topic_id, 'tag_id' => (int) $row['tag_id']];
			}
		}
		$this->db->sql_query('DELETE FROM ' . $this->tables['topic_tags'] . ' WHERE topic_id = ' . $topic_id);
		if ($rows)
		{
			$this->db->sql_multi_insert($this->tables['topic_tags'], array_values($rows));
		}
		$this->tidy();
	}

	/** Ungenutzte Schlagwörter verschwinden von selbst */
	public function tidy()
	{
		$this->db->sql_query('DELETE FROM ' . $this->tables['tags'] . ' WHERE tag_id NOT IN (SELECT tag_id FROM ' . $this->tables['topic_tags'] . ')');
	}

	public function rename($tag_id, $name)
	{
		$tags = $this->parse($name);
		if (!$tags)
		{
			return false;
		}
		$clean = (string) key($tags);
		$tag_id = (int) $tag_id;
		$other = $this->find($clean);
		if ($other && (int) $other['tag_id'] !== $tag_id)
		{
			// Gibt es den neuen Namen schon, werden beide zusammengelegt
			$this->db->sql_query('DELETE FROM ' . $this->tables['topic_tags'] . ' WHERE tag_id = ' . $tag_id . ' AND topic_id IN (SELECT topic_id FROM (SELECT topic_id FROM ' . $this->tables['topic_tags'] . ' WHERE tag_id = ' . (int) $other['tag_id'] . ') x)');
			$this->db->sql_query('UPDATE ' . $this->tables['topic_tags'] . ' SET tag_id = ' . (int) $other['tag_id'] . ' WHERE tag_id = ' . $tag_id);
			$this->tidy();
			return true;
		}
		$this->db->sql_query('UPDATE ' . $this->tables['tags'] . ' SET ' . $this->db->sql_build_array('UPDATE', ['tag_name' => reset($tags), 'tag_clean' => $clean]) . ' WHERE tag_id = ' . $tag_id);
		return true;
	}

	public function remove($tag_id)
	{
		$this->db->sql_query('DELETE FROM ' . $this->tables['topic_tags'] . ' WHERE tag_id = ' . (int) $tag_id);
		$this->tidy();
	}
}
