<?php
/**
 * Astronet Atlas
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace astronet\atlas\service;

/**
 * Minimal klient til nova.astrometry.net's API.
 * https://astrometrynet.readthedocs.io/en/latest/net/api.html
 */
class nova_client
{
	const DEFAULT_URL = 'https://nova.astrometry.net';

	/** @var string */
	protected $base = self::DEFAULT_URL;

	/** @var string|null */
	protected $session;

	/**
	 * Adressen på solver-serveren: nova.astrometry.net eller en egen installation.
	 */
	public function set_base_url($url)
	{
		$url = rtrim(trim((string) $url), '/');
		$this->base = ($url !== '') ? $url : self::DEFAULT_URL;
	}

	public function login($api_key)
	{
		$r = $this->post_json('/api/login', ['apikey' => $api_key]);
		$this->session = $r['session'];
	}

	/**
	 * Uploader et billede privat. Returnerer submission-id.
	 */
	public function upload($path, $filename, $mime)
	{
		$json = [
			'session'              => $this->require_session(),
			'publicly_visible'     => 'n',
			'allow_modifications'  => 'n',
			'allow_commercial_use' => 'n',
			'downsample_factor'    => 2,
		];
		$fields = [
			'request-json' => json_encode($json),
			'file'         => new \CURLFile($path, $mime, $filename),
		];
		$r = $this->request('/api/upload', $fields, 90);
		if (empty($r['subid']))
		{
			throw new \RuntimeException('upload: intet subid i svaret');
		}
		return (int) $r['subid'];
	}

	public function submission($subid)
	{
		return $this->request('/api/submissions/' . (int) $subid);
	}

	public function job_status($jobid)
	{
		$r = $this->request('/api/jobs/' . (int) $jobid);
		return isset($r['status']) ? $r['status'] : 'unknown';
	}

	public function calibration($jobid)
	{
		return $this->request('/api/jobs/' . (int) $jobid . '/calibration/');
	}

	public function annotations($jobid)
	{
		$r = $this->request('/api/jobs/' . (int) $jobid . '/annotations/');
		return isset($r['annotations']) ? $r['annotations'] : [];
	}

	/**
	 * Henter WCS-filen (FITS) og returnerer headeren som key => value.
	 */
	public function wcs_header($jobid)
	{
		$raw = $this->request('/wcs_file/' . (int) $jobid, null, 30, true);
		return wcs::parse_fits_header($raw);
	}

	protected function require_session()
	{
		if ($this->session === null)
		{
			throw new \RuntimeException('ikke logget ind hos nova');
		}
		return $this->session;
	}

	protected function post_json($path, array $data)
	{
		return $this->request($path, http_build_query(['request-json' => json_encode($data)]));
	}

	/**
	 * @param string            $path
	 * @param array|string|null $post    null = GET
	 * @param int               $timeout sekunder
	 * @param bool              $raw     returnér rå body i stedet for JSON
	 */
	protected function request($path, $post = null, $timeout = 20, $raw = false)
	{
		$ch = curl_init($this->base . $path);
		curl_setopt_array($ch, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT        => $timeout,
			CURLOPT_USERAGENT      => 'Astronet Atlas (phpBB extension; astronet.dk)',
		]);
		if ($post !== null)
		{
			curl_setopt($ch, CURLOPT_POST, true);
			curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
		}
		$body = curl_exec($ch);
		$err = curl_error($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		if ($body === false)
		{
			throw new \RuntimeException("{$this->base}$path: $err");
		}
		if ($code >= 400)
		{
			throw new \RuntimeException("{$this->base}$path: HTTP $code");
		}
		if ($raw)
		{
			return $body;
		}
		$data = json_decode($body, true);
		if (!is_array($data))
		{
			throw new \RuntimeException("{$this->base}$path: ugyldigt svar");
		}
		if (isset($data['status']) && $data['status'] === 'error')
		{
			$msg = isset($data['errormessage']) ? $data['errormessage'] : 'ukendt fejl';
			throw new \RuntimeException("{$this->base}$path: $msg");
		}
		return $data;
	}
}
