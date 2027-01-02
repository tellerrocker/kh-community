<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\core;

/** Baut aus phpBBs Textmails gestaltete Mails und die Adressen zum Abbestellen und Antworten */
class mailer
{
	protected $config;
	protected $db;
	protected $root_path;
	protected $php_ext;
	protected $tables;
	protected $secret;
	protected $languages = [];

	/** Themenliste für die Zusammenfassung: [['title', 'url', 'note'], …] */
	public $items = [];

	/** Dieselbe Liste als Text, damit sie im gestalteten Teil nicht doppelt steht */
	public $item_text = '';

	public function __construct(\phpbb\config\config $config, \phpbb\config\db_text $config_text, \phpbb\db\driver\driver_interface $db, array $tables, $root_path, $php_ext)
	{
		$this->config = $config;
		$this->db = $db;
		$this->tables = $tables;
		$this->root_path = $root_path;
		$this->php_ext = $php_ext;
		$this->secret = function () use ($config_text) { return (string) $config_text->get('mf_secret'); };
	}

	public function sign($text)
	{
		if ($this->secret instanceof \Closure)
		{
			$this->secret = ($this->secret)();
		}
		if ($this->secret === '')
		{
			throw new \RuntimeException('mf_secret fehlt');
		}
		return substr(hash_hmac('sha256', $text, $this->secret), 0, 32);
	}

	public function user_by_email($email)
	{
		$result = $this->db->sql_query_limit('SELECT user_id, user_lang, username FROM ' . $this->tables['users'] . " WHERE user_email = '" . $this->db->sql_escape($email) . "' AND " . $this->db->sql_in_set('user_type', [USER_NORMAL, USER_FOUNDER]), 2);
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);
		// Teilen sich zwei Konten eine Adresse, ist nicht klar, wer gemeint ist
		return count($rows) === 1 ? $rows[0] : null;
	}

	/** Texte in der Sprache des Empfängers, auch wenn jemand anderes die Mail auslöst */
	public function lang($iso, $key)
	{
		$iso = preg_replace('/[^a-z0-9_-]/i', '', (string) $iso);
		if (!isset($this->languages[$iso]))
		{
			$lang = [];
			foreach ([$iso, $this->config['default_lang'], 'en'] as $try)
			{
				$file = $this->root_path . 'ext/modern/forum/language/' . $try . '/mail.' . $this->php_ext;
				if ($try !== '' && is_file($file))
				{
					include $file;
					break;
				}
			}
			$this->languages[$iso] = $lang;
		}
		return $this->languages[$iso][$key] ?? $key;
	}

	/* ---- Abbestellen ---- */

	public function unsubscribe_url($user_id, $what)
	{
		return generate_board_url() . '/app.' . $this->php_ext . '/mf/unsubscribe?u=' . (int) $user_id . '&w=' . $what . '&s=' . $this->sign('unsubscribe:' . (int) $user_id . ':' . $what);
	}

	public function unsubscribe_ok($user_id, $what, $sign)
	{
		return hash_equals($this->sign('unsubscribe:' . (int) $user_id . ':' . $what), (string) $sign);
	}

	/* ---- Antworten ---- */

	public function reply_address($user_id, $topic_id)
	{
		$address = (string) $this->config['mf_inbox_address'];
		$at = strrpos($address, '@');
		if (!$at)
		{
			return '';
		}
		$id = base_convert((string) (int) $user_id, 10, 36) . '-' . base_convert((string) (int) $topic_id, 10, 36);
		return substr($address, 0, $at) . '+' . $id . '-' . substr($this->sign('reply:' . $id), 0, 20) . substr($address, $at);
	}

	/** @return int[]|null [Mitglied, Thema] */
	public function read_reply_address($text)
	{
		$address = (string) $this->config['mf_inbox_address'];
		$at = strrpos($address, '@');
		$pattern = '/' . preg_quote(substr($address, 0, (int) $at), '/') . '\+([0-9a-z]{1,7}-[0-9a-z]{1,7})-([0-9a-f]{20})' . preg_quote(substr($address, (int) $at), '/') . '/i';
		if (!$at || !preg_match($pattern, $text, $match) || !hash_equals(substr($this->sign('reply:' . strtolower($match[1])), 0, 20), strtolower($match[2])))
		{
			return null;
		}
		return array_map(function ($part) { return (int) base_convert($part, 36, 10); }, explode('-', strtolower($match[1])));
	}

	/* ---- Gestaltung ---- */

	protected static function esc($text)
	{
		return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
	}

	protected static function link($text)
	{
		return preg_replace_callback('#(https?://[^\s<>"]+[^\s<>".,;:!?)])|([^<&]+|[<&])#u', function ($m) {
			return $m[1] !== '' ? '<a href="' . self::esc($m[1]) . '" style="color:inherit">' . self::esc(preg_replace('#^https?://#', '', $m[1])) . '</a>' : self::esc($m[2]);
		}, str_replace("\r", '', $text)) ?? self::esc($text);
	}

	public function html($text, $iso, $unsubscribe = '')
	{
		$color = preg_match('/^#[0-9a-f]{6}$/i', $this->config['mf_app_color']) ? $this->config['mf_app_color'] : '#1f2933';
		list($r, $g, $b) = sscanf($color, '#%2x%2x%2x');
		$on = $r * 0.3 + $g * 0.59 + $b * 0.11 > 150 ? '#14181c' : '#ffffff';
		$site = self::esc(html_entity_decode($this->config['sitename'], ENT_QUOTES, 'UTF-8'));
		$font = "font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";

		if ($this->items && $this->item_text !== '')
		{
			$text = str_replace($this->item_text, '%ITEMS%', $text);
		}
		$parts = preg_split('/^-- ?$/m', $text, 2);
		$body = '';
		$button = false;
		foreach (preg_split('/\n\s*\n/', trim($parts[0])) as $paragraph)
		{
			if (trim($paragraph) === '%ITEMS%')
			{
				$body .= $this->item_list($color);
				continue;
			}
			$lines = [];
			foreach (explode("\n", trim($paragraph)) as $line)
			{
				$line = trim($line);
				if (preg_match('#^https?://\S+$#', $line))
				{
					if (!$button && !$this->items)
					{
						// Der erste Verweis ist immer das Ziel der Nachricht
						$button = true;
						$lines[] = '<a class="k" href="' . self::esc($line) . '" style="display:inline-block;margin:10px 0 4px;padding:12px 22px;border-radius:6px;background:' . $color . ';color:' . $on . ';font-weight:600;text-decoration:none">' . self::esc($this->lang($iso, 'OPEN')) . '</a>';
						continue;
					}
					$lines[] = '<a href="' . self::esc($line) . '" style="color:inherit;font-size:13px;word-break:break-all">' . self::esc(preg_replace('#^https?://#', '', $line)) . '</a>';
					continue;
				}
				$lines[] = preg_match('/^[-=_*#]{4,}$/', $line) ? '' : self::link($line);
			}
			$body .= '<p style="margin:0 0 18px">' . implode('<br>', $lines) . '</p>';
		}
		$foot = isset($parts[1]) ? '<p style="margin:0 0 10px">' . nl2br(self::link(trim($parts[1]))) . '</p>' : '';
		if ($unsubscribe)
		{
			$foot .= '<p style="margin:0"><a href="' . self::esc($unsubscribe) . '" style="color:inherit">' . self::esc($this->lang($iso, 'UNSUBSCRIBE')) . '</a></p>';
		}

		return '<!DOCTYPE html><html lang="' . self::esc(substr($iso, 0, 2)) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta name="color-scheme" content="light dark"><style>@media (prefers-color-scheme:dark){.b{background:#14181c!important}.c{background:#1e2429!important;color:#e8ecef!important}.f{color:#9aa5ae!important}.k{background:#e8ecef!important;color:#14181c!important}}</style></head>'
			. '<body class="b" style="margin:0;padding:0;background:#f1f3f4"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:28px 12px">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;' . $font . '">'
			. '<tr><td style="padding:18px 30px;border-radius:8px 8px 0 0;background:' . $color . '"><a href="' . self::esc(generate_board_url()) . '" style="color:' . $on . ';font-size:18px;font-weight:700;text-decoration:none">' . $site . '</a></td></tr>'
			. '<tr><td class="c" style="padding:28px 30px 12px;border-radius:0 0 8px 8px;background:#ffffff;color:#1a1f24;font-size:16px;line-height:1.6">' . $body . '</td></tr>'
			. '<tr><td class="f" style="padding:20px 30px;color:#5b666f;font-size:13px;line-height:1.5">' . $foot . '</td></tr>'
			. '</table></td></tr></table></body></html>';
	}

	protected function item_list($color)
	{
		$html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 20px">';
		foreach ($this->items as $item)
		{
			$html .= '<tr><td style="padding:12px 0 12px 14px;border-left:3px solid ' . $color . '"><a href="' . self::esc($item['url']) . '" style="color:inherit;font-size:17px;font-weight:600;text-decoration:none">' . self::esc($item['title']) . '</a><br><span style="font-size:14px">' . self::esc($item['note']) . '</span></td></tr><tr><td style="height:8px"></td></tr>';
		}
		return $html . '</table>';
	}

	/**
	 * 72 Zeichen je Zeile: phpBB bricht ab 75 um und setzt dabei Leerzeilen zwischen längere Zeilen
	 * @return array [Kopfzeile, Inhalt]
	 */
	public function multipart($text, $html)
	{
		$mark = 'mf-' . bin2hex(random_bytes(12));
		$part = function ($type, $data) use ($mark) {
			return '--' . $mark . "\nContent-Type: " . $type . "; charset=UTF-8\nContent-Transfer-Encoding: base64\n\n" . rtrim(chunk_split(base64_encode($data), 72, "\n")) . "\n\n";
		};
		return ['Content-Type: multipart/alternative; boundary="' . $mark . '"', $part('text/plain', $text) . $part('text/html', $html) . '--' . $mark . '--'];
	}
}
