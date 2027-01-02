<?php
/**
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace modern\forum\event;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/** Verkleinert neue Bilder, dreht sie richtig herum und speichert sie als WebP, wenn das kleiner ist */
class images implements EventSubscriberInterface
{
	protected $config;
	protected $settings;
	protected $root_path;

	public function __construct(\phpbb\config\config $config, \modern\forum\core\settings $settings, $root_path)
	{
		$this->config = $config;
		$this->settings = $settings;
		$this->root_path = $root_path;
	}

	public static function getSubscribedEvents()
	{
		return ['core.modify_uploaded_file' => 'uploaded'];
	}

	public function uploaded($event)
	{
		$data = $event['filedata'];
		if (!$this->config['mf_images'] || !$event['is_image'] || empty($data['physical_filename']) || !function_exists('imagewebp'))
		{
			return;
		}
		$file = $this->root_path . $this->config['upload_path'] . '/' . utf8_basename($data['physical_filename']);
		if ($this->shrink($file))
		{
			$this->settings->allow_webp();
			clearstatcache(true, $file);
			$data['filesize'] = filesize($file);
			$data['mimetype'] = 'image/webp';
			$data['extension'] = 'webp';
			$data['real_filename'] = preg_replace('/\.[^.]*$/', '', $data['real_filename']) . '.webp';
			$event['filedata'] = $data;
		}
	}

	protected function shrink($file)
	{
		$info = @getimagesize($file);
		if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true))
		{
			// GIF bleibt, es könnte bewegt sein
			return false;
		}
		list($width, $height, $type) = $info;
		if ($type === IMAGETYPE_WEBP && strpos((string) file_get_contents($file, false, null, 0, 64), 'ANIM') !== false)
		{
			return false;
		}
		if (!$this->memory_for($width * $height))
		{
			return false;
		}

		$image = $type === IMAGETYPE_JPEG ? @imagecreatefromjpeg($file) : ($type === IMAGETYPE_PNG ? @imagecreatefrompng($file) : @imagecreatefromwebp($file));
		if (!$image)
		{
			return false;
		}
		imagepalettetotruecolor($image);

		$turned = false;
		if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data'))
		{
			$exif = @exif_read_data($file);
			$angle = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;
			if ($angle)
			{
				$image = imagerotate($image, $angle, 0);
				$turned = true;
			}
		}

		$width = imagesx($image);
		$height = imagesy($image);
		$scale = min(1, max(200, (int) $this->config['mf_image_size']) / max($width, $height));
		if ($scale < 1)
		{
			$new = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
			imagealphablending($new, false);
			imagesavealpha($new, true);
			imagecopyresampled($new, $image, 0, 0, 0, 0, imagesx($new), imagesy($new), $width, $height);
			$image = $new;
		}
		imagealphablending($image, false);
		imagesavealpha($image, true);

		$target = $file . '_webp';
		$ok = imagewebp($image, $target, min(100, max(30, (int) $this->config['mf_image_quality'])));
		clearstatcache();
		if (!$ok || !filesize($target) || ($scale >= 1 && !$turned && filesize($target) >= filesize($file)))
		{
			@unlink($target);
			return false;
		}
		$mode = fileperms($file) & 0777;
		rename($target, $file);
		@chmod($file, $mode);
		return true;
	}

	/** GD braucht je Bildpunkt etwa 5 Byte, beim Verkleinern und Drehen zweimal */
	protected function memory_for($pixels)
	{
		$limit = trim((string) ini_get('memory_limit'));
		if ($limit === '' || $limit === '-1')
		{
			return $pixels < 100e6;
		}
		$bytes = (int) $limit * (['k' => 1024, 'm' => 1048576, 'g' => 1073741824][strtolower(substr($limit, -1))] ?? 1);
		return $pixels * 11 < $bytes - memory_get_usage(true);
	}
}
