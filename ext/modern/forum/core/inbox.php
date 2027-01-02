<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\core;

/** Liest ein IMAP-Postfach, ohne die PHP-Erweiterung imap (seit PHP 8.4 nicht mehr dabei), und zerlegt E-Mails */
class inbox
{
	protected $line;
	protected $number = 0;

	public function open($host, $port, $tls, $user, $password)
	{
		$context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
		$this->line = @stream_socket_client(($tls ? 'tls' : 'tcp') . '://' . $host . ':' . (int) $port, $number, $problem, 10, STREAM_CLIENT_CONNECT, $context);
		if (!$this->line)
		{
			throw new \RuntimeException($problem ?: 'connect');
		}
		stream_set_timeout($this->line, 15);
		if (strpos((string) fgets($this->line, 8192), '* OK') !== 0)
		{
			throw new \RuntimeException('greeting');
		}
		$quote = function ($text) { return '"' . addcslashes(str_replace(["\r", "\n"], '', $text), '"\\') . '"'; };
		$this->command('LOGIN ' . $quote($user) . ' ' . $quote($password));
		$this->command('SELECT INBOX');
	}

	/** @return array [Zeilen, Datenblöcke] */
	protected function command($text)
	{
		$tag = 'm' . ++$this->number;
		fwrite($this->line, $tag . ' ' . $text . "\r\n");
		$lines = $blocks = [];
		while (true)
		{
			$line = fgets($this->line, 65536);
			if ($line === false)
			{
				throw new \RuntimeException('timeout');
			}
			if (preg_match('/\{(\d+)\}\r\n$/', $line, $match))
			{
				$left = (int) $match[1];
				$data = '';
				while ($left > 0 && ($chunk = fread($this->line, min(8192, $left))) !== false && $chunk !== '')
				{
					$data .= $chunk;
					$left -= strlen($chunk);
				}
				if ($left)
				{
					throw new \RuntimeException('timeout');
				}
				$blocks[] = $data;
			}
			if (strpos($line, $tag . ' ') === 0)
			{
				if (stripos($line, $tag . ' OK') !== 0)
				{
					throw new \RuntimeException(trim(substr($line, strlen($tag))));
				}
				return [$lines, $blocks];
			}
			$lines[] = $line;
		}
	}

	public function unread($limit)
	{
		list($lines) = $this->command('UID SEARCH UNSEEN');
		$ids = [];
		foreach ($lines as $line)
		{
			if (stripos($line, '* SEARCH') === 0)
			{
				preg_match_all('/\d+/', $line, $match);
				$ids = array_merge($ids, $match[0]);
			}
		}
		return array_slice($ids, 0, $limit);
	}

	/** Zuerst als gelesen markieren: Lieber geht eine Antwort verloren, als dass sie doppelt erscheint */
	public function take($id)
	{
		$this->command('UID STORE ' . (int) $id . ' +FLAGS (\Seen)');
		// Anhänge interessieren nicht, der Text steht in den ersten 300 KB
		list(, $blocks) = $this->command('UID FETCH ' . (int) $id . ' (BODY.PEEK[]<0.300000>)');
		return $blocks[0] ?? '';
	}

	public function close()
	{
		if ($this->line)
		{
			@fwrite($this->line, "bye LOGOUT\r\n");
			fclose($this->line);
			$this->line = null;
		}
	}

	/* ---- E-Mails zerlegen ---- */

	public static function split($raw)
	{
		$parts = preg_split('/\r?\n\r?\n/', $raw, 2);
		$headers = [];
		foreach (explode("\n", str_replace("\r", '', preg_replace('/\r?\n[ \t]+/', ' ', $parts[0]))) as $line)
		{
			if (strpos($line, ':'))
			{
				list($name, $value) = explode(':', $line, 2);
				$name = strtolower(trim($name));
				$headers[$name] = isset($headers[$name]) ? $headers[$name] . ', ' . trim($value) : trim($value);
			}
		}
		return [$headers, $parts[1] ?? ''];
	}

	/** Lesbarer Text der Mail: text/plain, sonst aus dem HTML */
	public static function text($raw, $want = 'text/plain', $depth = 0)
	{
		list($headers, $body) = self::split($raw);
		$type = $headers['content-type'] ?? 'text/plain';
		if ($depth < 6 && preg_match('#^multipart/#i', $type) && preg_match('/boundary="?([^";]+)"?/i', $type, $match))
		{
			$found = '';
			foreach (array_slice(explode('--' . $match[1], $body), 1) as $part)
			{
				if (strpos($part, '--') === 0)
				{
					break;
				}
				$found = self::text(ltrim($part, "\r\n"), $want, $depth + 1);
				if ($found !== '')
				{
					return $found;
				}
			}
			return $depth === 0 && $want === 'text/plain' ? self::text($raw, 'text/html') : '';
		}
		if (stripos($type, $want) !== 0)
		{
			return $depth === 0 && $want === 'text/plain' && stripos($type, 'text/html') === 0 ? self::text($raw, 'text/html') : '';
		}
		if (stripos($headers['content-disposition'] ?? '', 'attachment') === 0)
		{
			return '';
		}
		$encoding = strtolower($headers['content-transfer-encoding'] ?? '');
		$body = $encoding === 'base64' ? (string) base64_decode(preg_replace('/\s+/', '', $body)) : ($encoding === 'quoted-printable' ? quoted_printable_decode($body) : $body);
		$charset = preg_match('/charset="?([\w.:-]+)"?/i', $type, $match) ? $match[1] : 'UTF-8';
		if (strcasecmp($charset, 'UTF-8'))
		{
			$body = function_exists('iconv') ? (string) @iconv($charset, 'UTF-8//IGNORE', $body) : utf8_recode($body, strtolower($charset));
		}
		$body = preg_match('//u', $body) ? $body : (string) utf8_recode($body, 'iso-8859-1');
		if ($want === 'text/html')
		{
			$body = preg_replace(['#<(style|script|head)\b.*?</\1>#is', '#<(blockquote|div[^>]*(?:gmail_quote|moz-cite))\b.*#is', '#<(br|/p|/div|/li|/tr)\b[^>]*>#i'], ['', '', "\n"], $body);
			$body = html_entity_decode(strip_tags($body), ENT_QUOTES, 'UTF-8');
		}
		return trim(str_replace("\r", '', $body));
	}

	/** Nur was neu geschrieben wurde: ohne die zitierte Mail und ohne Unterschrift */
	public static function new_text($text, $mark)
	{
		$lines = [];
		$all = explode("\n", $text);
		foreach ($all as $i => $line)
		{
			$clean = trim($line, " \t>");
			if (strpos($clean, $mark) !== false
				|| preg_match('/^-- ?$/', $line)
				|| preg_match('/^-{3,}\s*(Ursprüngliche Nachricht|Original Message|Weitergeleitete Nachricht|Forwarded message)/iu', $clean)
				|| preg_match('/^_{20,}$/', $clean)
				|| (preg_match('/^(Von|From):\s.+/u', $clean) && preg_match('/^(Gesendet|Sent|Datum|Date):/u', trim($all[$i + 1] ?? '', " \t>*")))
				|| preg_match('/^(Am|On)\b.{5,200}\b(schrieb|wrote)\b.*:?$/u', trim($clean . ' ' . trim($all[$i + 1] ?? ''))) && preg_match('/^(Am|On)\b/u', $clean))
			{
				break;
			}
			$lines[] = $line;
		}
		// Zitatblock am Ende
		while ($lines && (trim(end($lines)) === '' || strpos(ltrim(end($lines)), '>') === 0))
		{
			array_pop($lines);
		}
		return trim(implode("\n", $lines));
	}

	public static function address($header)
	{
		return preg_match('/<([^<>\s]+@[^<>\s]+)>\s*$/', trim($header), $match) || preg_match('/^([^<>\s,]+@[^<>\s,]+)$/', trim($header), $match) ? strtolower($match[1]) : '';
	}
}
