<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\core;

/**
 * Volltextsuche mit eigenem Verzeichnis. Unabhängig davon, welche Suche in phpBB eingestellt ist, und für jede
 * Datenbank gleich: Wörter, ihre Dreiergruppen (damit Tippfehler ihr Wort finden) und die Beiträge dazu.
 */
class index
{
	const EXACT = 4;
	const BEGINS = 3;
	const INSIDE = 2;
	const CLOSE = 1;
	const TITLE = 4;
	const MANY = 10000;

	/** Kommen fast überall vor und sagen nichts aus */
	const SKIP = ['aber', 'als', 'am', 'an', 'auch', 'auf', 'aus', 'bei', 'bin', 'bis', 'da', 'das', 'dass', 'dem', 'den', 'der', 'des', 'die', 'dies', 'diese', 'dieser', 'doch', 'du', 'ein', 'eine', 'einem', 'einen', 'einer', 'er', 'es', 'fuer', 'hab', 'habe', 'haben', 'hat', 'ich', 'ihr', 'im', 'in', 'ist', 'ja', 'kann', 'man', 'mein', 'meine', 'mir', 'mit', 'nach', 'noch', 'nur', 'ob', 'oder', 'schon', 'sein', 'sich', 'sie', 'sind', 'so', 'ueber', 'um', 'und', 'uns', 'vom', 'von', 'vor', 'war', 'was', 'wenn', 'werden', 'wie', 'wir', 'wird', 'wo', 'zu', 'zum', 'zur', 'and', 'are', 'be', 'by', 'for', 'from', 'have', 'if', 'is', 'it', 'my', 'of', 'on', 'or', 'that', 'the', 'this', 'to', 'was', 'with', 'you'];

	protected $access;
	protected $config;
	protected $db;
	protected $utils;
	protected $visibility;
	protected $tables;
	protected $known = [];

	public function __construct(access $access, \phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, $utils, \phpbb\content_visibility $visibility, array $tables)
	{
		$this->access = $access;
		$this->config = $config;
		$this->db = $db;
		$this->utils = $utils;
		$this->visibility = $visibility;
		$this->tables = $tables;
	}

	protected function rows($sql, $limit = 0)
	{
		$result = $limit ? $this->db->sql_query_limit($sql, $limit) : $this->db->sql_query($sql);
		$rows = $this->db->sql_fetchrowset($result) ?: [];
		$this->db->sql_freeresult($result);
		return $rows;
	}

	/** Darf sie Anfragen beantworten? Erst, wenn alles aufgenommen ist, sonst fehlten ältere Beiträge. */
	public function available()
	{
		return $this->access->on('fulltext') && $this->config['mf_index_at'] == 0;
	}

	/* ---- Wörter ---- */

	/** Groß und klein, Umlaute und Akzente spielen beim Suchen keine Rolle */
	public static function normal($text)
	{
		$text = strtr(utf8_strtolower((string) $text), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'æ' => 'ae', 'ø' => 'oe', 'å' => 'a', 'ł' => 'l']);
		if (preg_match('/[^\x00-\x7f]/', $text))
		{
			$text = preg_replace(['/\p{Mn}+/u', '/[\x{10000}-\x{10FFFF}]/u'], ['', ' '], \Normalizer::normalize($text, \Normalizer::FORM_D) ?: $text);
			$text = \Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text;
		}
		return (string) $text;
	}

	/** @return string[] Jedes Wort einmal */
	public static function words($text)
	{
		$text = self::normal($text);
		preg_match_all('/[\p{L}\p{N}_]{2,}/u', $text, $words);
		// Versionsnummern und Adressen auch im Ganzen
		preg_match_all('/\b\d+(?:\.\d+)+\b/', $text, $numbers);
		$list = [];
		foreach (array_merge($words[0], $numbers[0]) as $word)
		{
			$word = trim(utf8_strlen($word) > 40 ? utf8_substr($word, 0, 40) : $word, '_');
			if ($word !== '')
			{
				$list[$word] = true;
			}
		}
		return array_map('strval', array_keys($list));
	}

	protected static function grams($word)
	{
		if (utf8_strlen($word) < 4 || preg_match('/^[\d.]+$/', $word))
		{
			return [];
		}
		$word = '^' . $word . '$';
		$list = [];
		for ($i = 0, $n = utf8_strlen($word) - 2; $i < $n; $i++)
		{
			$list[utf8_substr($word, $i, 3)] = true;
		}
		return array_map('strval', array_keys($list));
	}

	/** Beitragstext ohne Zitate und Formatierung. Code bleibt, darin stehen oft die Fehlermeldungen. */
	public function text($xml)
	{
		return trim(preg_replace('/\s+/u', ' ', $this->utils->clean_formatting($this->utils->remove_bbcode(preg_replace('#<ATTACHMENT\b[^>]*>.*?</ATTACHMENT>#s', ' ', $xml), 'quote'))));
	}

	/* ---- Aufnehmen ---- */

	/** @param int[] $posts */
	public function add(array $posts)
	{
		$posts = array_map('intval', $posts);
		if (!$posts)
		{
			return;
		}
		$rows = $this->rows('SELECT p.post_id, p.post_subject, p.post_text, t.topic_first_post_id, t.topic_title FROM ' . $this->tables['posts'] . ' p, ' . $this->tables['topics'] . ' t WHERE t.topic_id = p.topic_id AND ' . $this->db->sql_in_set('p.post_id', $posts));
		$found = $all = [];
		foreach ($rows as $row)
		{
			$title = $row['topic_first_post_id'] == $row['post_id'] ? array_diff(self::words(access::plain($row['topic_title'])), self::SKIP) : [];
			$body = array_diff(self::words($this->text($row['post_text'])), self::SKIP);
			foreach ($body as $word)
			{
				$found[(int) $row['post_id']]['w' . $word] = 0;
			}
			foreach ($title as $word)
			{
				$found[(int) $row['post_id']]['w' . $word] = 1;
			}
			$all = array_merge($all, $body, $title);
		}
		$ids = $this->ids(array_values(array_unique($all)));
		$insert = [];
		foreach ($found as $post_id => $words)
		{
			foreach ($words as $word => $title)
			{
				$word = substr($word, 1);
				if (isset($ids[$word]))
				{
					$insert[$ids[$word] . '-' . $post_id] = ['word_id' => $ids[$word], 'post_id' => $post_id, 'in_title' => $title];
				}
			}
		}
		// Schreiben zwei zugleich denselben Beitrag, gewinnt einer. Der Inhalt ist derselbe.
		$this->db->sql_transaction('begin');
		$this->db->sql_query('DELETE FROM ' . $this->tables['word_posts'] . ' WHERE ' . $this->db->sql_in_set('post_id', $posts));
		$this->insert($this->tables['word_posts'], array_values($insert));
		$this->db->sql_transaction('commit');
	}

	protected function insert($table, array $rows)
	{
		$this->db->sql_return_on_error(true);
		foreach (array_chunk($rows, 400) as $part)
		{
			$this->db->sql_multi_insert($table, $part);
		}
		$this->db->sql_return_on_error(false);
	}

	/** @return array Wort => Nummer, Unbekanntes wird angelegt */
	protected function ids(array $words)
	{
		$load = function (array $words) {
			foreach (array_chunk($words, 400) as $part)
			{
				foreach ($this->rows('SELECT word_id, word FROM ' . $this->tables['words'] . ' WHERE ' . $this->db->sql_in_set('word', $part)) as $row)
				{
					$this->known[$row['word']] = (int) $row['word_id'];
				}
			}
		};
		if (count($this->known) > 60000)
		{
			$this->known = [];
		}
		$missing = array_values(array_filter($words, function ($word) { return !isset($this->known[$word]); }));
		$load($missing);
		$new = array_values(array_filter($missing, function ($word) { return !isset($this->known[$word]); }));
		if ($new)
		{
			$this->db->sql_transaction('begin');
			$this->insert($this->tables['words'], array_map(function ($word) { return ['word' => $word]; }, $new));
			$load($new);
			$grams = [];
			foreach ($new as $word)
			{
				foreach (isset($this->known[$word]) ? self::grams($word) : [] as $gram)
				{
					$grams[] = ['gram' => $gram, 'word_id' => $this->known[$word]];
				}
			}
			$this->insert($this->tables['word_grams'], $grams);
			$this->db->sql_transaction('commit');
		}
		return $this->known;
	}

	/** Nimmt ältere Beiträge auf, die neuesten zuerst, höchstens so viele Sekunden lang */
	public function build($seconds)
	{
		$end = microtime(true) + $seconds;
		if ($this->config['mf_index_at'] < 0)
		{
			$max = $this->rows('SELECT MAX(post_id) AS n FROM ' . $this->tables['posts']);
			$this->config->set('mf_index_at', (int) $max[0]['n'] + 1, false);
		}
		while ($this->config['mf_index_at'] > 0 && microtime(true) < $end)
		{
			$ids = array_map('intval', array_column($this->rows('SELECT post_id FROM ' . $this->tables['posts'] . ' WHERE post_id < ' . (int) $this->config['mf_index_at'] . ' ORDER BY post_id DESC', 50), 'post_id'));
			$this->add($ids);
			$this->config->set('mf_index_at', $ids ? min($ids) : 0, false);
		}
	}

	public function clear()
	{
		foreach (['words', 'word_grams', 'word_posts'] as $table)
		{
			$this->db->sql_query('DELETE FROM ' . $this->tables[$table]);
		}
		$this->known = [];
		$this->config->set('mf_index_at', -1, false);
	}

	/** Prozent */
	public function progress()
	{
		$at = (int) $this->config['mf_index_at'];
		if ($at <= 0)
		{
			return $at < 0 ? 0 : 100;
		}
		$row = $this->rows('SELECT COUNT(post_id) AS n, SUM(CASE WHEN post_id < ' . $at . ' THEN 1 ELSE 0 END) AS open FROM ' . $this->tables['posts']);
		return min(99, (int) floor(100 * (1 - $row[0]['open'] / max(1, $row[0]['n']))));
	}

	/* ---- Suchen ---- */

	/** Wie viele Tippfehler gelten noch als dasselbe Wort? */
	protected static function tolerance($word)
	{
		$length = utf8_strlen($word);
		return $length < 4 || preg_match('/^[\d.]+$/', $word) ? 0 : ($length < 8 ? 1 : 2);
	}

	protected static function distance($a, $b)
	{
		$distance = levenshtein($a, $b);
		// Zwei vertauschte Buchstaben sind ein Fehler, nicht zwei
		if ($distance === 2 && strlen($a) === strlen($b))
		{
			for ($i = 0; $a[$i] === $b[$i]; $i++);
			return $a[$i] === ($b[$i + 1] ?? '') && ($a[$i + 1] ?? '') === $b[$i] && substr($a, $i + 2) === substr($b, $i + 2) ? 1 : 2;
		}
		return $distance;
	}

	/** @return array Nummer => [Wort, Güte] */
	protected function match($token)
	{
		$found = [];
		$any = $this->db->get_any_char();
		$rows = utf8_strlen($token) < 3
			? $this->rows('SELECT word_id, word FROM ' . $this->tables['words'] . " WHERE word = '" . $this->db->sql_escape($token) . "'")
			: $this->rows('SELECT word_id, word FROM ' . $this->tables['words'] . ' WHERE word ' . $this->db->sql_like_expression(str_replace('_', $this->db->get_one_char(), $token) . $any) . ' ORDER BY word', 150);
		foreach ($rows as $row)
		{
			$found[(int) $row['word_id']] = [$row['word'], $row['word'] === $token ? self::EXACT : self::BEGINS];
		}
		$grams = self::grams($token);
		if (!$grams)
		{
			return $found;
		}
		$few = !$found || count($this->rows('SELECT post_id FROM ' . $this->tables['word_posts'] . ' WHERE ' . $this->db->sql_in_set('word_id', array_keys($found)), 3)) < 3;
		$rows = $this->rows('SELECT w.word_id, w.word, COUNT(g.gram) AS hits FROM ' . $this->tables['word_grams'] . ' g, ' . $this->tables['words'] . ' w WHERE ' . $this->db->sql_in_set('g.gram', $grams) . ' AND w.word_id = g.word_id GROUP BY w.word_id, w.word ORDER BY hits DESC', 250);
		$most = self::tolerance($token) * (strlen($token) > utf8_strlen($token) ? 2 : 1);
		foreach ($rows as $row)
		{
			$id = (int) $row['word_id'];
			if (isset($found[$id]))
			{
				continue;
			}
			if (strpos($row['word'], $token) !== false)
			{
				$found[$id] = [$row['word'], self::INSIDE];
			}
			else if ($few && abs(strlen($row['word']) - strlen($token)) <= $most && self::distance($token, $row['word']) <= $most)
			{
				$found[$id] = [$row['word'], self::CLOSE];
			}
		}
		return $found;
	}

	/**
	 * @param string $text Anfrage, HTML-maskiert wie aus phpBBs request
	 * @param array $filter forums, tag, since, solved, topic
	 * @return array rows, words (gefundene Schreibweisen), missing (Wörter ohne Treffer), close (Wort => ähnliche)
	 */
	public function search($text, array $filter, $order, $limit)
	{
		$result = ['rows' => [], 'words' => [], 'missing' => [], 'close' => [], 'full' => false];
		$text = access::plain($text);
		preg_match_all('/"([^"]{2,})"/u', $text, $phrases);
		preg_match_all('/(?:^|\s)-([\p{L}\p{N}_]{2,})/u', $text, $not);
		$tokens = self::words(preg_replace('/(?:^|\s)-[\p{L}\p{N}_]{2,}/u', ' ', $text));
		$tokens = array_slice(array_values(array_diff($tokens, self::SKIP)) ?: $tokens, 0, 8);
		// „8.3“ steht schon als Ganzes da, die Ziffern dazu brauchen keinen eigenen Treffer
		$whole = array_filter($tokens, function ($token) { return strpos($token, '.') !== false; });
		foreach ($whole as $number)
		{
			$tokens = array_values(array_diff($tokens, explode('.', $number)));
		}
		$forums = $this->access->forums('f_search');
		$forums = isset($filter['forums']) ? array_values(array_intersect($forums, $filter['forums'])) : $forums;
		if (!$tokens || !$forums)
		{
			return $result;
		}

		$join = $score = '';
		$number = 0;
		$rare = [0, PHP_INT_MAX, []];
		foreach ($tokens as $token)
		{
			$words = $this->match($token);
			if (!$words)
			{
				$result['missing'][] = $token;
				continue;
			}
			$levels = [];
			foreach ($words as $id => list($word, $level))
			{
				$levels[$level][] = $id;
				$result['words'][$word] = true;
			}
			if (max(array_keys($levels)) === self::CLOSE)
			{
				$result['close'][$token] = array_slice(array_column($words, 0), 0, 3);
			}
			$case = '';
			foreach ($levels as $level => $ids)
			{
				$case .= ' WHEN ' . $this->db->sql_in_set("w$number.word_id", $ids) . ' THEN ' . $level;
			}
			$row = $this->rows('SELECT COUNT(post_id) AS n FROM ' . $this->tables['word_posts'] . ' WHERE ' . $this->db->sql_in_set('word_id', array_keys($words)));
			if ($row[0]['n'] < $rare[1])
			{
				$rare = [$number, (int) $row[0]['n'], array_keys($words)];
			}
			$join .= ' JOIN ' . $this->tables['word_posts'] . " w$number ON (w$number.post_id = p.post_id AND " . $this->db->sql_in_set("w$number.word_id", array_keys($words)) . ')';
			$score .= ($score ? ' + ' : '') . "MAX(CASE$case ELSE 0 END + w$number.in_title * " . self::TITLE . ')';
			$number++;
		}
		if (!$number)
		{
			return $result;
		}

		$where = '';
		// Steht selbst das seltenste Wort in sehr vielen Beiträgen, genügen die neuesten davon und die Titel
		if ($rare[1] > self::MANY && !$filter)
		{
			$result_set = $this->db->sql_query_limit('SELECT post_id FROM ' . $this->tables['word_posts'] . ' WHERE ' . $this->db->sql_in_set('word_id', $rare[2]) . ' ORDER BY post_id DESC', 1, self::MANY);
			$from = (int) $this->db->sql_fetchfield('post_id');
			$this->db->sql_freeresult($result_set);
			$where = " AND (w{$rare[0]}.post_id >= $from OR w{$rare[0]}.in_title = 1)";
		}
		if ($not[1])
		{
			$out = array_map('intval', array_column($this->rows('SELECT word_id FROM ' . $this->tables['words'] . ' WHERE ' . $this->db->sql_in_set('word', array_map([__CLASS__, 'normal'], $not[1]))), 'word_id'));
			$where .= $out ? ' AND p.post_id NOT IN (SELECT post_id FROM ' . $this->tables['word_posts'] . ' WHERE ' . $this->db->sql_in_set('word_id', $out) . ')' : '';
		}
		$where .= empty($filter['tag']) ? '' : ' AND t.topic_id IN (SELECT topic_id FROM ' . $this->tables['topic_tags'] . ' WHERE tag_id = ' . (int) $filter['tag'] . ')';
		$where .= empty($filter['since']) ? '' : ' AND p.post_time > ' . (int) $filter['since'];
		$where .= empty($filter['solved']) ? '' : ($filter['solved'] === 'yes' ? ' AND t.mf_solved > 0' : ' AND t.mf_solved = 0 AND f.mf_qa = 1');
		$where .= empty($filter['topic']) ? '' : ' AND p.topic_id = ' . (int) $filter['topic'];
		// Lösungen und frische Beiträge rücken etwas vor
		$bonus = ' + CASE WHEN t.mf_solved = p.post_id THEN 2 WHEN t.mf_solved > 0 THEN 1 ELSE 0 END + CASE WHEN p.post_time > ' . (time() - 31536000) . ' THEN 1 ELSE 0 END';
		$rows = $this->rows('SELECT p.post_id, p.post_time, t.mf_solved, ' . $score . $bonus . ' AS score
			FROM ' . $this->tables['posts'] . ' p JOIN ' . $this->tables['topics'] . ' t ON (t.topic_id = p.topic_id) JOIN ' . $this->tables['forums'] . ' f ON (f.forum_id = p.forum_id)' . $join . '
			WHERE f.enable_indexing = 1 AND ' . $this->db->sql_in_set('p.forum_id', $forums) . ' AND ' . $this->visibility->get_global_visibility_sql('post', [], 'p.') . $where . '
			GROUP BY p.post_id, p.post_time, t.mf_solved
			ORDER BY ' . ($order === 'new' ? '' : 'score DESC, ') . 'p.post_time DESC, p.post_id DESC', $limit);
		$result['full'] = count($rows) >= $limit;
		$ids = array_map('intval', array_column($rows, 'post_id'));
		if ($ids)
		{
			$posts = [];
			foreach (array_chunk($ids, 300) as $part)
			{
				foreach ($this->rows('SELECT p.post_id, p.topic_id, p.forum_id, p.post_time, p.post_text, p.poster_id, p.post_username, t.topic_title, t.topic_first_post_id, t.mf_solved, f.forum_name, u.username, u.user_colour
					FROM ' . $this->tables['posts'] . ' p, ' . $this->tables['topics'] . ' t, ' . $this->tables['forums'] . ' f, ' . $this->tables['users'] . ' u
					WHERE t.topic_id = p.topic_id AND f.forum_id = p.forum_id AND u.user_id = p.poster_id AND ' . $this->db->sql_in_set('p.post_id', $part)) as $row)
				{
					$posts[(int) $row['post_id']] = $row;
				}
			}
			foreach ($ids as $id)
			{
				if (isset($posts[$id]) && $this->has_phrases($posts[$id], $phrases[1]))
				{
					$result['rows'][] = $posts[$id];
				}
			}
		}
		return $result;
	}

	/** In Anführungszeichen zählt die genaue Folge */
	protected function has_phrases(array $row, array $phrases)
	{
		if (!$phrases)
		{
			return true;
		}
		$text = preg_replace('/\s+/u', ' ', self::normal($this->text($row['post_text']) . ' | ' . ($row['topic_first_post_id'] == $row['post_id'] ? access::plain($row['topic_title']) : '')));
		foreach ($phrases as $phrase)
		{
			if (strpos($text, trim(preg_replace('/\s+/u', ' ', self::normal($phrase)))) === false)
			{
				return false;
			}
		}
		return true;
	}

	/** Je Thema der beste Treffer, dazu die Zahl der weiteren */
	public function by_topic(array $rows)
	{
		$list = [];
		foreach ($rows as $row)
		{
			$id = (int) $row['topic_id'];
			if (isset($list[$id]))
			{
				$list[$id]['others']++;
			}
			else
			{
				$list[$id] = $row + ['others' => 0];
			}
		}
		return array_values($list);
	}

	/** Textstück um die Treffer. @return array Liste aus [Text, ist Treffer]; nicht HTML-maskiert */
	public function snippet($xml, array $words, $length)
	{
		return $this->marked(censor_text($this->text($xml)), $words, $length);
	}

	public function marked($text, array $words, $length = 0)
	{
		preg_match_all('/\d+(?:\.\d+)+|[\p{L}\p{N}\p{M}_]+/u', $text, $match, PREG_OFFSET_CAPTURE);
		$hits = [];
		foreach ($match[0] as list($word, $at))
		{
			if (isset($words[trim(self::normal($word), '_')]))
			{
				$hits[] = [$at, strlen($word)];
			}
		}
		$from = 0;
		$to = strlen($text);
		if ($length && $to > $length)
		{
			// Der Ausschnitt mit den meisten Treffern
			$best = 0;
			foreach ($hits as $i => $hit)
			{
				$number = 0;
				for ($k = $i; isset($hits[$k]) && $hits[$k][0] < $hit[0] + $length * 0.8; $k++)
				{
					$number++;
				}
				if ($number > $best)
				{
					list($best, $from) = [$number, max(0, (int) ($hit[0] - $length * 0.25))];
				}
			}
			$from = $from > 0 ? min($from, max(0, $to - $length)) : 0;
			// Nur zwischen Wörtern schneiden
			$space = $from > 0 ? strpos($text, ' ', $from) : false;
			$from = $space === false ? 0 : $space + 1;
			$space = $from + $length < $to ? strrpos(substr($text, 0, $from + $length), ' ') : false;
			$to = $space > $from ? $space : $to;
		}
		$parts = $from > 0 ? [['… ', false]] : [];
		$at = $from;
		foreach ($hits as list($start, $size))
		{
			if ($start >= $at && $start + $size <= $to)
			{
				if ($start > $at)
				{
					$parts[] = [substr($text, $at, $start - $at), false];
				}
				$parts[] = [substr($text, $start, $size), true];
				$at = $start + $size;
			}
		}
		if ($at < $to)
		{
			$parts[] = [substr($text, $at, $to - $at), false];
		}
		if ($to < strlen($text))
		{
			$parts[] = [' …', false];
		}
		return $parts;
	}

	public static function html(array $parts)
	{
		return implode('', array_map(function ($part) {
			$text = htmlspecialchars($part[0], ENT_COMPAT, 'UTF-8');
			return $part[1] ? '<mark>' . $text . '</mark>' : $text;
		}, $parts));
	}
}
