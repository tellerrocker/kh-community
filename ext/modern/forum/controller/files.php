<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\controller;

use modern\forum\core\access;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/** Erzeugte Dateien: App-Angaben, Symbol, Service Worker, Vorschaubild, Sitemap */
class files
{
	const PER_SITEMAP = 5000;

	protected $access;
	protected $cache;
	protected $config;
	protected $db;
	protected $helper;
	protected $language;
	protected $urls;
	protected $tables;
	protected $root_path;
	protected $php_ext;
	protected $assets;

	public function __construct(access $access, \phpbb\cache\driver\driver_interface $cache, \phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, \phpbb\controller\helper $helper, \phpbb\language\language $language, \modern\forum\core\urls $urls, array $tables, $root_path, $php_ext)
	{
		$this->access = $access;
		$this->cache = $cache;
		$this->config = $config;
		$this->db = $db;
		$this->helper = $helper;
		$this->language = $language;
		$this->urls = $urls;
		$this->tables = $tables;
		$this->root_path = $root_path;
		$this->php_ext = $php_ext;
		$this->assets = __DIR__ . '/../assets/';
	}

	protected function file($body, $type, $seconds, array $headers = [])
	{
		return new Response($body, 200, ['Content-Type' => $type, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'public, max-age=' . $seconds] + $headers);
	}

	protected function missing()
	{
		throw new \phpbb\exception\http_exception(404, 'PAGE_NOT_FOUND');
	}

	protected function scope()
	{
		return rtrim((string) parse_url(generate_board_url(), PHP_URL_PATH), '/') . '/';
	}

	protected function color()
	{
		return preg_match('/^#[0-9a-f]{6}$/i', $this->config['mf_app_color']) ? $this->config['mf_app_color'] : '#1f2933';
	}

	/** Alte Verweise funktionieren auch dann, wenn die Regel in der .htaccess fehlt */
	public function redirect($id, $type)
	{
		return new RedirectResponse(generate_board_url() . '/view' . ($type === 't' ? 'topic.' : 'forum.') . $this->php_ext . '?' . $type . '=' . (int) $id, 302);
	}

	/* ---- App ---- */

	public function manifest()
	{
		if (!$this->access->on('app'))
		{
			$this->missing();
		}
		$name = access::plain($this->config['sitename']);
		$icon = function ($size, $purpose) {
			return ['src' => $this->helper->route('modern_forum_icon', ['size' => $size], false, ''), 'sizes' => $size . 'x' . $size, 'type' => 'image/png', 'purpose' => $purpose];
		};
		return $this->file(json_encode([
			'name'				=> $name,
			'short_name'		=> utf8_strlen($name) > 14 ? (explode(' ', $name)[0] ?: $name) : $name,
			'description'		=> access::plain($this->config['site_desc']),
			'id'				=> $this->scope(),
			'start_url'			=> $this->scope(),
			'scope'				=> $this->scope(),
			'display'			=> 'standalone',
			'background_color'	=> $this->color(),
			'theme_color'		=> $this->color(),
			'icons'				=> [$icon(192, 'any'), $icon(512, 'any'), $icon(512, 'maskable')],
		], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'application/manifest+json', 3600);
	}

	public function sw()
	{
		$script = $this->access->on('app')
			? 'const T = ' . access::json(['site' => access::plain($this->config['sitename']), 'icon' => $this->helper->route('modern_forum_icon', ['size' => 192], false, ''), 'home' => $this->scope(), 'color' => $this->color(), 'offline' => access::plain($this->language->lang('MF_OFFLINE')), 'offlineText' => access::plain($this->language->lang('MF_OFFLINE_TEXT')), 'retry' => access::plain($this->language->lang('MF_RETRY'))]) . ";\n" . file_get_contents($this->assets . 'sw.js')
			// Abgeschaltet: der installierte Helfer meldet sich selbst ab
			: 'self.addEventListener("install", () => self.skipWaiting()); self.addEventListener("activate", (e) => e.waitUntil(self.registration.unregister()));';
		return new Response($script, 200, ['Content-Type' => 'text/javascript; charset=utf-8', 'Service-Worker-Allowed' => $this->scope(), 'Cache-Control' => 'no-cache']);
	}

	protected function rgb($image, $hex)
	{
		return imagecolorallocate($image, hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2)));
	}

	/** Weiße oder dunkle Schrift, je nachdem, was besser lesbar ist */
	protected function ink($hex)
	{
		$light = 0.299 * hexdec(substr($hex, 1, 2)) + 0.587 * hexdec(substr($hex, 3, 2)) + 0.114 * hexdec(substr($hex, 5, 2));
		return $light > 160 ? '#14181c' : '#ffffff';
	}

	protected function png($image)
	{
		ob_start();
		imagepng($image, null, 9);
		return ob_get_clean();
	}

	public function icon($size)
	{
		$size = (int) $size;
		$image = imagecreatetruecolor($size, $size);
		$color = $this->color();
		imagefill($image, 0, 0, $this->rgb($image, $color));

		$own = $this->own_icon();
		if ($own)
		{
			list($width, $height) = [imagesx($own), imagesy($own)];
			$scale = min($size / $width, $size / $height);
			imagecopyresampled($image, $own, (int) (($size - $width * $scale) / 2), (int) (($size - $height * $scale) / 2), 0, 0, (int) ($width * $scale), (int) ($height * $scale), $width, $height);
		}
		else
		{
			$letter = utf8_strtoupper(utf8_substr(trim(access::plain($this->config['sitename'])), 0, 1)) ?: 'F';
			$points = $size * 0.42;
			$box = imagettfbbox($points, 0, $this->assets . 'card.ttf', $letter);
			imagettftext($image, $points, 0, (int) (($size - $box[2] - $box[0]) / 2), (int) (($size - $box[5] - $box[1]) / 2), $this->rgb($image, $this->ink($color)), $this->assets . 'card.ttf', $letter);
		}
		return $this->file($this->png($image), 'image/png', 86400);
	}

	/** Eigenes Symbol: Pfad aus der Administration, nur Bilder innerhalb des Forums */
	protected function own_icon()
	{
		$path = $this->config['mf_app_icon'];
		$root = realpath($this->root_path);
		$file = $path !== '' ? realpath($this->root_path . $path) : false;
		if (!$file || strpos($file, $root . DIRECTORY_SEPARATOR) !== 0 || !preg_match('/\.(png|jpe?g|webp)$/i', $file))
		{
			return null;
		}
		return @imagecreatefromstring((string) file_get_contents($file)) ?: null;
	}

	/* ---- Vorschaubild beim Teilen ---- */

	public function card($topic_id)
	{
		$topic = $this->access->on('seo') ? $this->access->topic($topic_id) : null;
		if (!$topic)
		{
			$this->missing();
		}
		$title = access::plain(censor_text($topic['topic_title']));
		$forum = access::plain($topic['forum_name']);
		$key = '_mf_card_' . md5($topic_id . $title . $forum . $this->config['sitename'] . $this->color());
		$png = $this->cache->get($key);
		if ($png === false)
		{
			$png = base64_encode($this->draw_card($title, $forum));
			$this->cache->put($key, $png, 604800);
		}
		return new Response(base64_decode($png), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=86400']);
	}

	protected function draw_card($title, $forum)
	{
		$font = $this->assets . 'card.ttf';
		$image = imagecreatetruecolor(1200, 630);
		$color = $this->color();
		imagefill($image, 0, 0, $this->rgb($image, $color));
		$ink = $this->rgb($image, $this->ink($color));
		$rgb = sscanf($this->ink($color), '#%02x%02x%02x');
		$soft = imagecolorallocatealpha($image, $rgb[0], $rgb[1], $rgb[2], 45);

		// Größte Schrift, bei der der Titel in vier Zeilen passt
		foreach ([62, 54, 47, 40] as $points)
		{
			$lines = $this->wrap($title, $font, $points, 1040);
			if (count($lines) * $points <= 190)
			{
				break;
			}
		}
		if (count($lines) > 4)
		{
			$lines = array_slice($lines, 0, 4);
			$lines[3] .= ' …';
		}
		imagettftext($image, 24, 0, 80, 110, $soft, $font, $this->wrap($forum, $font, 24, 1040)[0]);
		$y = 110 + 60 + $points * 1.35;
		foreach ($lines as $line)
		{
			imagettftext($image, $points, 0, 78, (int) $y, $ink, $font, $line);
			$y += $points * 1.62;
		}
		imagettftext($image, 26, 0, 80, 560, $ink, $font, $this->wrap(access::plain($this->config['sitename']), $font, 26, 1040)[0]);
		return $this->png($image);
	}

	protected function wrap($text, $font, $points, $width)
	{
		$lines = [''];
		foreach (preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) as $word)
		{
			$line = ltrim(end($lines) . ' ' . $word);
			if (imagettfbbox($points, 0, $font, $line)[2] <= $width)
			{
				$lines[count($lines) - 1] = $line;
				continue;
			}
			// Sehr lange Wörter hart trennen
			while (imagettfbbox($points, 0, $font, $word)[2] > $width)
			{
				$n = utf8_strlen($word);
				while ($n > 1 && imagettfbbox($points, 0, $font, utf8_substr($word, 0, $n))[2] > $width)
				{
					$n--;
				}
				$lines[] = utf8_substr($word, 0, $n);
				$word = utf8_substr($word, $n);
			}
			$lines[] = $word;
		}
		return array_values(array_filter($lines, 'strlen')) ?: [''];
	}

	/* ---- Sitemap ---- */

	/** Was ein Gast lesen darf, unabhängig davon, wer die Sitemap aufruft */
	protected function public_forums()
	{
		$result = $this->db->sql_query('SELECT * FROM ' . $this->tables['users'] . ' WHERE user_id = ' . ANONYMOUS);
		$guest = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);
		$auth = new \phpbb\auth\auth();
		$auth->acl($guest);

		$ids = array_map('intval', array_keys($auth->acl_getf('f_read', true)));
		if (!$ids)
		{
			return [];
		}
		$forums = [];
		$result = $this->db->sql_query('SELECT forum_id, forum_name, forum_last_post_time FROM ' . $this->tables['forums'] . ' WHERE ' . $this->db->sql_in_set('forum_id', $ids) . " AND forum_password = '' AND forum_type <> " . FORUM_LINK . ' ORDER BY left_id');
		while ($row = $this->db->sql_fetchrow($result))
		{
			$forums[(int) $row['forum_id']] = $row;
		}
		$this->db->sql_freeresult($result);
		return $forums;
	}

	public function sitemap($page)
	{
		if (!$this->access->on('seo'))
		{
			$this->missing();
		}
		$page = (int) $page;
		$forums = $this->public_forums();
		$where = ' WHERE ' . $this->db->sql_in_set('forum_id', array_keys($forums), false, true) . ' AND topic_visibility = ' . ITEM_APPROVED . ' AND topic_moved_id = 0';
		$base = generate_board_url() . '/';
		$url = function ($path) use ($base) {
			return htmlspecialchars($base . $this->urls->nice($path), ENT_XML1, 'UTF-8');
		};
		$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";

		if ($page === 0)
		{
			$result = $this->db->sql_query('SELECT COUNT(topic_id) AS number FROM ' . $this->tables['topics'] . $where);
			$pages = max(1, (int) ceil($this->db->sql_fetchfield('number') / self::PER_SITEMAP));
			$this->db->sql_freeresult($result);
			$xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
			for ($i = 1; $i <= $pages; $i++)
			{
				$xml .= '<sitemap><loc>' . htmlspecialchars($this->helper->route('modern_forum_sitemap_page', ['page' => $i], false, '', 0), ENT_XML1, 'UTF-8') . "</loc></sitemap>\n";
			}
			return $this->file($xml . "</sitemapindex>\n", 'application/xml; charset=utf-8', 3600);
		}

		$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		if ($page === 1)
		{
			$xml .= '<url><loc>' . htmlspecialchars($base, ENT_XML1, 'UTF-8') . "</loc></url>\n";
			foreach ($forums as $id => $row)
			{
				$this->urls->know('f', $id, $row['forum_name']);
				$xml .= '<url><loc>' . $url('viewforum.' . $this->php_ext . '?f=' . $id) . '</loc>' . ($row['forum_last_post_time'] ? '<lastmod>' . gmdate('c', $row['forum_last_post_time']) . '</lastmod>' : '') . "</url>\n";
			}
		}
		$result = $this->db->sql_query_limit('SELECT topic_id, topic_title, topic_last_post_time FROM ' . $this->tables['topics'] . $where . ' ORDER BY topic_id', self::PER_SITEMAP, ($page - 1) * self::PER_SITEMAP);
		while ($row = $this->db->sql_fetchrow($result))
		{
			$this->urls->know('t', $row['topic_id'], $row['topic_title']);
			$xml .= '<url><loc>' . $url('viewtopic.' . $this->php_ext . '?t=' . (int) $row['topic_id']) . '</loc><lastmod>' . gmdate('c', $row['topic_last_post_time']) . "</lastmod></url>\n";
		}
		$this->db->sql_freeresult($result);
		return $this->file($xml . "</urlset>\n", 'application/xml; charset=utf-8', 3600);
	}
}
