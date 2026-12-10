<?php
/**
 * Astronet Atlas
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace astronet\atlas\service;

/**
 * Finder og henter billeder, der er linket med [img] i indlæg.
 *
 * Sikkerhed: Indlæg er brugerindhold, så serveren må ikke kunne lokkes til at hente
 * fra interne adresser (SSRF). Hver adresse og hver redirect slås op, og kun offentlige
 * IP-adresser på port 80/443 tillades. cURL låses til den kontrollerede IP-adresse.
 */
class link_fetcher
{
	const MAX_REDIRECTS = 4;
	const MAX_PIXELS = 40000000;   // 40 megapixel: større billeder springes over (hukommelse)
	const FULL_SIZE = 1600;        // lokal kopi til "Læg billedet på himlen"
	const THUMB_SIZE = 400;        // miniature til kort og galleri

	/**
	 * Billed-URL'er i et indlæg (phpBB 3.2+ XML eller gammelt BBCode-format).
	 *
	 * @return string[]
	 */
	public static function extract_urls($post_text)
	{
		$urls = [];
		if (preg_match('#^\s*<[rt][ >]#', $post_text))
		{
			// phpBB 3.2+ (XML): <IMG src="https://..."><s>[img]</s>...<e>[/img]</e></IMG>
			// Kun src-attributten: teksten mellem tags kan være en forkortet visning af linket.
			if (preg_match_all('/<IMG\s+src="([^"]+)"/i', $post_text, $m))
			{
				$urls = $m[1];
			}
		}
		else if (preg_match_all('#\[img(?::[a-z0-9]+)?\](.*?)\[/img(?::[a-z0-9]+)?\]#is', $post_text, $m))
		{
			// Gammelt format: [img:uid]https://...[/img:uid]
			$urls = $m[1];
		}
		$out = [];
		foreach ($urls as $url)
		{
			$url = trim(html_entity_decode(strip_tags($url), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
			if (preg_match('#^https?://#i', $url) && strlen($url) <= 2000)
			{
				$out[] = $url;
			}
		}
		return array_values(array_unique($out));
	}

	/**
	 * Delingslinks omskrives til direkte billedlinks.
	 */
	public static function normalize($url)
	{
		$parts = parse_url($url);
		$host = isset($parts['host']) ? strtolower($parts['host']) : '';

		// Dropbox: ?dl=0 viser en webside, ?raw=1 giver selve filen
		if ($host === 'dropbox.com' || $host === 'www.dropbox.com')
		{
			parse_str(isset($parts['query']) ? $parts['query'] : '', $q);
			unset($q['dl']);
			$q['raw'] = '1';
			return 'https://www.dropbox.com' . (isset($parts['path']) ? $parts['path'] : '/') . '?' . http_build_query($q);
		}
		// Google Drive: /file/d/<id>/view -> direkte download
		if ($host === 'drive.google.com' && preg_match('#/file/d/([A-Za-z0-9_-]+)#', isset($parts['path']) ? $parts['path'] : '', $m))
		{
			return 'https://drive.google.com/uc?export=download&id=' . $m[1];
		}
		return $url;
	}

	/**
	 * Er adressen forummets egen (vedhæftninger vises også som links)?
	 */
	public static function is_own_board($url, $board_url)
	{
		$host = strtolower((string) parse_url($url, PHP_URL_HOST));
		$board = strtolower((string) parse_url($board_url, PHP_URL_HOST));
		$strip = function ($h) { return preg_replace('/^www\./', '', $h); };
		return $host !== '' && $strip($host) === $strip($board);
	}

	/**
	 * Henter en URL sikkert til en midlertidig fil.
	 *
	 * @return string sti til den midlertidige fil (kalderen sletter den)
	 */
	public function download($url, $max_bytes, $timeout = 15)
	{
		for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++)
		{
			list($host, $port, $ip) = $this->check_url($url);

			$tmp = tempnam(sys_get_temp_dir(), 'atlas_');
			$fh = fopen($tmp, 'wb');
			$bytes = 0;
			$ch = curl_init($url);
			curl_setopt_array($ch, [
				CURLOPT_FOLLOWLOCATION => false,
				CURLOPT_CONNECTTIMEOUT => 8,
				CURLOPT_TIMEOUT        => $timeout,
				CURLOPT_RESOLVE        => [$host . ':' . $port . ':' . $ip],
				CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
				CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; AstronetAtlas/0.2; +https://www.astronet.dk)',
				CURLOPT_HEADER         => false,
				CURLOPT_WRITEFUNCTION  => function ($ch, $data) use ($fh, &$bytes, $max_bytes) {
					$bytes += strlen($data);
					if ($bytes > $max_bytes)
					{
						return 0; // afbryd: for stor
					}
					return fwrite($fh, $data);
				},
			]);
			$ok = curl_exec($ch);
			$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
			$location = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
			$err = curl_error($ch);
			curl_close($ch);
			fclose($fh);

			if ($code >= 300 && $code < 400 && $location !== '')
			{
				unlink($tmp);
				$url = $location;
				continue;
			}
			if ($bytes > $max_bytes)
			{
				unlink($tmp);
				throw new link_exception('billedet er større end ' . round($max_bytes / 1048576) . ' MB', true);
			}
			if ($ok === false)
			{
				unlink($tmp);
				throw new link_exception('kunne ikke hentes: ' . $err, false);
			}
			if ($code !== 200)
			{
				unlink($tmp);
				// 404/410/403 er permanente, 5xx kan gå over
				throw new link_exception("HTTP $code", $code < 500);
			}
			return $tmp;
		}
		throw new link_exception('for mange redirects', true);
	}

	/**
	 * Laver miniature og en lokal kopi til himmelkortet.
	 *
	 * @return array [orig_w, orig_h, copy_scale, ext]
	 */
	public function make_copies($src, $dest_base)
	{
		$info = @getimagesize($src);
		if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true))
		{
			throw new link_exception('ikke et JPG- eller PNG-billede', true);
		}
		list($w, $h) = $info;
		if ($w * $h > self::MAX_PIXELS)
		{
			throw new link_exception("for stort billede ({$w}×{$h})", true);
		}

		if (!function_exists('imagecreatefromjpeg') || !function_exists('imagecopyresampled'))
		{
			// Uden GD: gem originalen som både kopi og miniature
			$ext = ($info[2] === IMAGETYPE_PNG) ? 'png' : 'jpg';
			copy($src, $dest_base . '_full.' . $ext);
			copy($src, $dest_base . '_thumb.' . $ext);
			return [$w, $h, 1.0, $ext];
		}

		$img = ($info[2] === IMAGETYPE_PNG) ? @imagecreatefrompng($src) : @imagecreatefromjpeg($src);
		if (!$img)
		{
			throw new link_exception('billedet kunne ikke læses', true);
		}
		$scale = min(1.0, self::FULL_SIZE / max($w, $h));
		$this->save_resized($img, $w, $h, $scale, $dest_base . '_full.jpg', 85);
		$this->save_resized($img, $w, $h, min(1.0, self::THUMB_SIZE / max($w, $h)), $dest_base . '_thumb.jpg', 80);
		imagedestroy($img);
		return [$w, $h, $scale, 'jpg'];
	}

	protected function save_resized($img, $w, $h, $scale, $path, $quality)
	{
		$nw = max(1, (int) round($w * $scale));
		$nh = max(1, (int) round($h * $scale));
		$out = imagecreatetruecolor($nw, $nh);
		imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
		imagejpeg($out, $path, $quality);
		imagedestroy($out);
	}

	/**
	 * Tjekker skema, port og IP. Returnerer [host, port, ip].
	 */
	protected function check_url($url)
	{
		$p = parse_url($url);
		$scheme = isset($p['scheme']) ? strtolower($p['scheme']) : '';
		$host = isset($p['host']) ? strtolower(trim($p['host'], '[]')) : '';
		if (!in_array($scheme, ['http', 'https'], true) || $host === '')
		{
			throw new link_exception('ugyldig adresse', true);
		}
		$port = isset($p['port']) ? (int) $p['port'] : ($scheme === 'https' ? 443 : 80);
		if (!in_array($port, [80, 443], true))
		{
			throw new link_exception("port $port er ikke tilladt", true);
		}
		$ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : gethostbynamel($host);
		if (!$ips)
		{
			throw new link_exception("ukendt server $host", false);
		}
		foreach ($ips as $ip)
		{
			if (!$this->ip_allowed($ip))
			{
				throw new link_exception("adressen $host peger på et internt netværk", true);
			}
		}
		return [$host, $port, $ips[0]];
	}

	/**
	 * Kun offentlige IPv4-adresser. (Overskrives i test.)
	 */
	protected function ip_allowed($ip)
	{
		if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))
		{
			return false;
		}
		// 100.64.0.0/10 (carrier-grade NAT) er heller ikke offentlig
		$n = ip2long($ip);
		return !($n >= ip2long('100.64.0.0') && $n <= ip2long('100.127.255.255'));
	}
}
