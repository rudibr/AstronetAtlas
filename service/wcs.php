<?php
/**
 * Astronet Atlas
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace astronet\atlas\service;

/**
 * Lille WCS-hjælper: læser FITS-headeren fra nova og omregner pixel til RA/Dec
 * med TAN-projektionen (gnomonisk). SIP-forvrængning ignoreres, hvilket er rigeligt
 * præcist til rammer på kortet og objektpositioner.
 */
class wcs
{
	/** @var array */
	protected $h;

	public function __construct(array $header)
	{
		foreach (['CRVAL1', 'CRVAL2', 'CRPIX1', 'CRPIX2'] as $key)
		{
			if (!isset($header[$key]))
			{
				throw new \RuntimeException("WCS mangler $key");
			}
		}
		if (!isset($header['CD1_1']))
		{
			// Ældre form: CDELT + evt. CROTA2
			$rot = deg2rad(isset($header['CROTA2']) ? $header['CROTA2'] : 0.0);
			$c1 = isset($header['CDELT1']) ? $header['CDELT1'] : 0.0;
			$c2 = isset($header['CDELT2']) ? $header['CDELT2'] : 0.0;
			$header['CD1_1'] = $c1 * cos($rot);
			$header['CD1_2'] = -$c2 * sin($rot);
			$header['CD2_1'] = $c1 * sin($rot);
			$header['CD2_2'] = $c2 * cos($rot);
		}
		$this->h = $header;
	}

	/**
	 * Parser en binær FITS-fil (kun primær header) til key => value.
	 */
	public static function parse_fits_header($raw)
	{
		$header = [];
		$len = strlen($raw);
		for ($i = 0; $i + 80 <= $len; $i += 80)
		{
			$card = substr($raw, $i, 80);
			$key = rtrim(substr($card, 0, 8));
			if ($key === 'END')
			{
				return $header;
			}
			if ($key === '' || substr($card, 8, 2) !== '= ')
			{
				continue;
			}
			$val = trim(substr($card, 10));
			if (isset($val[0]) && $val[0] === "'")
			{
				// Tekstværdi: '...' ('' er et escaped citationstegn)
				if (preg_match("/^'((?:[^']|'')*)'/", $val, $m))
				{
					$header[$key] = rtrim(str_replace("''", "'", $m[1]));
				}
				continue;
			}
			$slash = strpos($val, '/');
			if ($slash !== false)
			{
				$val = trim(substr($val, 0, $slash));
			}
			if ($val === 'T' || $val === 'F')
			{
				$header[$key] = ($val === 'T');
			}
			else if (is_numeric($val))
			{
				$header[$key] = (strpbrk($val, '.eEdD') !== false) ? (float) str_replace(['d', 'D'], 'e', $val) : (int) $val;
			}
			else
			{
				$header[$key] = $val;
			}
		}
		throw new \RuntimeException('FITS-header uden END');
	}

	/**
	 * FITS-pixel (1-baseret) til [ra, dec] i grader.
	 */
	public function pix2world($x, $y)
	{
		$h = $this->h;
		$dx = $x - $h['CRPIX1'];
		$dy = $y - $h['CRPIX2'];
		$xi = deg2rad($h['CD1_1'] * $dx + $h['CD1_2'] * $dy);
		$eta = deg2rad($h['CD2_1'] * $dx + $h['CD2_2'] * $dy);
		$ra0 = deg2rad($h['CRVAL1']);
		$dec0 = deg2rad($h['CRVAL2']);

		$rho = sqrt($xi * $xi + $eta * $eta);
		if ($rho == 0.0)
		{
			return [fmod($h['CRVAL1'] + 360.0, 360.0), (float) $h['CRVAL2']];
		}
		$c = atan($rho);
		$dec = asin(cos($c) * sin($dec0) + $eta * sin($c) * cos($dec0) / $rho);
		$ra = $ra0 + atan2($xi * sin($c), $rho * cos($dec0) * cos($c) - $eta * sin($dec0) * sin($c));
		return [fmod(rad2deg($ra) + 720.0, 360.0), rad2deg($dec)];
	}

	/**
	 * Billedets fire hjørner som [[ra, dec], ...] til at tegne rammen på kortet.
	 */
	public function corners($w, $h)
	{
		return [
			$this->pix2world(0.5, 0.5),
			$this->pix2world($w + 0.5, 0.5),
			$this->pix2world($w + 0.5, $h + 0.5),
			$this->pix2world(0.5, $h + 0.5),
		];
	}

	/**
	 * De WCS-nøgler, browseren skal bruge for at lægge billedet på himlen.
	 */
	public function compact($w, $h)
	{
		$out = ['NAXIS' => 2, 'NAXIS1' => (int) $w, 'NAXIS2' => (int) $h,
			'CTYPE1' => 'RA---TAN', 'CTYPE2' => 'DEC--TAN'];
		foreach (['CRVAL1', 'CRVAL2', 'CRPIX1', 'CRPIX2', 'CD1_1', 'CD1_2', 'CD2_1', 'CD2_2'] as $key)
		{
			$out[$key] = (float) $this->h[$key];
		}
		return $out;
	}

	/**
	 * Vinkelafstand i grader.
	 */
	public static function separation($ra1, $dec1, $ra2, $dec2)
	{
		$ra1 = deg2rad($ra1); $dec1 = deg2rad($dec1);
		$ra2 = deg2rad($ra2); $dec2 = deg2rad($dec2);
		$s = pow(sin(($dec2 - $dec1) / 2), 2) + cos($dec1) * cos($dec2) * pow(sin(($ra2 - $ra1) / 2), 2);
		return rad2deg(2 * asin(min(1.0, sqrt($s))));
	}
}
