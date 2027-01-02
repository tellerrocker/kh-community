<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\core;

/**
 * Lesbare Adressen: viewtopic.php?t=12 wird zu backup-einrichten-t12, viewforum.php?f=3 zu hilfe-f3.
 * Sie liegen bewusst auf derselben Ebene wie viewtopic.php, damit alle relativen Verweise der Seite weiter stimmen.
 */
class urls
{
	protected $config;
	protected $titles = ['t' => [], 'f' => []];

	public function __construct(\phpbb\config\config $config)
	{
		$this->config = $config;
	}

	/** Titel HTML-maskiert, wie phpBB ihn speichert */
	public function know($type, $id, $title)
	{
		$this->titles[$type][(int) $id] = $title;
	}

	public static function slug($title, $type = 't')
	{
		$text = utf8_strtolower(html_entity_decode($title, ENT_QUOTES, 'UTF-8'));
		$text = strtr($text, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'æ' => 'ae', 'ø' => 'oe', 'å' => 'a', 'ł' => 'l', '&' => ' und ', '+' => ' plus ']);
		if (class_exists('\Normalizer'))
		{
			$text = preg_replace('/\p{Mn}+/u', '', \Normalizer::normalize($text, \Normalizer::FORM_D) ?: $text);
		}
		$text = trim(preg_replace('/[^a-z0-9]+/', '-', $text), '-');
		if (strlen($text) > 70)
		{
			$text = substr($text, 0, 70);
			$text = rtrim(strrpos($text, '-') > 30 ? substr($text, 0, strrpos($text, '-')) : $text, '-');
		}
		return $text === '' ? ($type === 't' ? 'thema' : 'forum') : $text;
	}

	/** Wandelt eine fertige phpBB-Adresse um. Unbekannte Titel und Verweise auf einzelne Beiträge bleiben, wie sie sind. */
	public function nice($url)
	{
		if (!$this->config['mf_urls'] || !is_string($url) || !preg_match('/^([^?#]*?)view(topic|forum)\.php\?([^#]*)(#.*)?$/', $url, $match))
		{
			return $url;
		}
		$type = $match[2] === 'topic' ? 't' : 'f';
		$glue = strpos($match[3], '&amp;') !== false ? '&amp;' : '&';
		$id = 0;
		$rest = [];
		foreach (explode($glue, $match[3]) as $part)
		{
			if (preg_match('/^(t|f|p)=(\d+)$/', $part, $pair))
			{
				if ($pair[1] === 'p')
				{
					return $url;
				}
				$id = $pair[1] === $type ? (int) $pair[2] : $id;
			}
			else if ($part !== '')
			{
				$rest[] = $part;
			}
		}
		if (!$id || !isset($this->titles[$type][$id]))
		{
			return $url;
		}
		return $match[1] . self::slug($this->titles[$type][$id], $type) . '-' . $type . $id . ($rest ? '?' . implode($glue, $rest) : '') . ($match[4] ?? '');
	}
}
