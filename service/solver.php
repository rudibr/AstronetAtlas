<?php
/**
 * Astronet Atlas
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace astronet\atlas\service;

/**
 * Finder nye billeder i Deepsky-forummet, sender dem til nova.astrometry.net
 * og gemmer løsningen. Arbejdet er delt op, så hver cron-kørsel er kort:
 *   1. tjek status på allerede indsendte billeder
 *   2. upload et par nye billeder
 *
 * Kun brugernes egne billeder kommer med:
 *   - vedhæftede billedfiler i phpBB (ikke eksterne links)
 *   - kun fra den bruger, der startede tråden (andres genbehandlinger i svar springes over)
 *   - kun synlige indlæg og tråde
 */
class solver
{
	const POLL_PER_RUN = 5;
	const UPLOAD_PER_RUN = 2;
	const MAX_ATTEMPTS = 3;
	const MAX_FILESIZE = 15728640;  // 15 MB
	const MIN_FILESIZE = 30000;     // spring små ikoner/screenshots over
	const GIVE_UP_AFTER = 172800;   // 2 døgn i køen hos nova
	const LINKS_PER_RUN = 2;        // [img]-billeder hentet pr. kørsel
	const SCAN_PER_RUN = 300;       // indlæg gennemsøgt for [img] pr. kørsel
	const TIME_BUDGET = 20;         // sekunder pr. kørsel (webhoteller stopper lange forespørgsler)

	/** Linkede billeder får et "virtuelt" attach_id over denne grænse */
	const LINK_ID_OFFSET = 3000000000;

	/** Annotationstyper fra nova, der er stjerner og ikke skal i atlasset */
	protected static $skip_types = ['hd', 'bright', 'tycho2'];

	/** @var \phpbb\config\config */
	protected $config;
	/** @var \phpbb\db\driver\driver_interface */
	protected $db;
	/** @var nova_client */
	protected $nova;
	/** @var string */
	protected $root_path;
	/** @var string */
	protected $images_table;
	/** @var string */
	protected $objects_table;
	/** @var string */
	protected $links_table;
	/** @var string */
	protected $table_prefix;
	/** @var link_fetcher */
	protected $fetcher;
	/** @var string[] */
	protected $log = [];
	/** @var int */
	protected $deadline = 0;

	public function __construct(\phpbb\config\config $config, \phpbb\db\driver\driver_interface $db,
		nova_client $nova, link_fetcher $fetcher, $root_path, $table_prefix)
	{
		$this->config = $config;
		$this->db = $db;
		$this->nova = $nova;
		$this->fetcher = $fetcher;
		$this->root_path = $root_path;
		$this->table_prefix = $table_prefix;
		$this->images_table = $table_prefix . 'astronet_atlas_images';
		$this->objects_table = $table_prefix . 'astronet_atlas_objects';
		$this->links_table = $table_prefix . 'astronet_atlas_links';
	}

	/**
	 * Mappe til miniaturer og kopier af linkede billeder (phpBB's store/ er beskyttet mod direkte adgang).
	 */
	public function store_dir()
	{
		return $this->root_path . 'store/astronet_atlas/';
	}

	/**
	 * Én kørsel. Returnerer en log til ACP'ens "Kør nu".
	 *
	 * @return string[]
	 */
	public function run_batch()
	{
		$this->log = [];
		$this->deadline = time() + self::TIME_BUDGET;
		try
		{
			$this->nova->set_base_url((string) $this->config['astronet_atlas_api_url']);
			$this->nova->login((string) $this->config['astronet_atlas_api_key']);
		}
		catch (\Exception $e)
		{
			$this->log('Login fejlede: ' . $e->getMessage());
			return $this->log;
		}
		$this->poll_submitted();
		$this->upload_new();
		if (!empty($this->config['astronet_atlas_links_enabled']))
		{
			$this->scan_links();
			$this->fetch_links();
		}
		if (!$this->log)
		{
			$this->log('Intet at lave.');
		}
		return $this->log;
	}

	/**
	 * Antal billeder pr. status + antal der venter på upload (til ACP).
	 */
	public function stats()
	{
		$stats = ['waiting' => 0, 'submitted' => 0, 'solved' => 0, 'failed' => 0, 'error' => 0, 'hidden' => 0,
			'links_waiting' => 0, 'links_failed' => 0];
		$result = $this->db->sql_query('SELECT status, hidden, COUNT(*) AS n FROM ' . $this->images_table . ' GROUP BY status, hidden');
		while ($row = $this->db->sql_fetchrow($result))
		{
			$stats[$row['status']] += (int) $row['n'];
			if ($row['hidden'])
			{
				$stats['hidden'] += (int) $row['n'];
			}
		}
		$this->db->sql_freeresult($result);

		$result = $this->db->sql_query($this->new_images_sql(true));
		$stats['waiting'] = (int) $this->db->sql_fetchfield('n');
		$this->db->sql_freeresult($result);

		$result = $this->db->sql_query('SELECT status, COUNT(*) AS n FROM ' . $this->links_table . ' GROUP BY status');
		while ($row = $this->db->sql_fetchrow($result))
		{
			if ($row['status'] === 'new')
			{
				$stats['links_waiting'] = (int) $row['n'];
			}
			else if ($row['status'] === 'failed')
			{
				$stats['links_failed'] = (int) $row['n'];
			}
		}
		$this->db->sql_freeresult($result);
		return $stats;
	}

	// ------------------------------------------------------------ trin 1: status

	protected function poll_submitted()
	{
		$sql = 'SELECT * FROM ' . $this->images_table . "
			WHERE status = 'submitted'
			ORDER BY checked_at ASC";
		$result = $this->db->sql_query_limit($sql, self::POLL_PER_RUN);
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);

		foreach ($rows as $row)
		{
			if ($this->out_of_time())
			{
				break;
			}
			$id = (int) $row['attach_id'];
			try
			{
				$jobid = (int) $row['nova_jobid'];
				if (!$jobid)
				{
					$sub = $this->nova->submission($row['nova_subid']);
					$jobs = array_values(array_filter(isset($sub['jobs']) ? $sub['jobs'] : []));
					if (!$jobs)
					{
						if (!empty($sub['processing_finished']))
						{
							$this->update($id, ['status' => 'failed', 'error_msg' => 'solveren kunne ikke læse billedet']);
							$this->log("#$id: kunne ikke læses af solveren");
						}
						else
						{
							$this->wait_or_give_up($row);
						}
						continue;
					}
					$jobid = (int) $jobs[0];
					$this->update($id, ['nova_jobid' => $jobid]);
				}

				$status = $this->nova->job_status($jobid);
				if ($status === 'success')
				{
					$this->finish($row, $jobid);
				}
				else if ($status === 'failure')
				{
					$this->update($id, ['status' => 'failed', 'error_msg' => 'kunne ikke solves', 'checked_at' => time()]);
					$this->log("#$id: kunne ikke solves");
				}
				else
				{
					$this->wait_or_give_up($row);
				}
			}
			catch (\Exception $e)
			{
				// Netværksfejl o.l.: prøv igen ved næste kørsel
				$this->update($id, ['checked_at' => time(), 'error_msg' => $this->short($e->getMessage())]);
				$this->log("#$id: " . $e->getMessage());
			}
		}
	}

	protected function wait_or_give_up(array $row)
	{
		$id = (int) $row['attach_id'];
		if ((int) $row['submitted_at'] < time() - self::GIVE_UP_AFTER)
		{
			$this->update($id, ['status' => 'error', 'error_msg' => 'timeout hos solveren']);
			$this->log("#$id: opgivet efter 2 døgn i kø");
		}
		else
		{
			$this->update($id, ['checked_at' => time()]);
		}
	}

	protected function finish(array $row, $jobid)
	{
		$id = (int) $row['attach_id'];
		$cal = $this->nova->calibration($jobid);
		$header = $this->nova->wcs_header($jobid);
		$annotations = $this->nova->annotations($jobid);

		if (empty($header['IMAGEW']) || empty($header['IMAGEH']))
		{
			throw new \RuntimeException('WCS uden billedstørrelse');
		}
		$w = (int) $header['IMAGEW'];
		$h = (int) $header['IMAGEH'];
		$wcs = new wcs($header);
		$objects = self::build_objects($annotations, $wcs, $w, $h);

		$this->db->sql_transaction('begin');
		$this->db->sql_query('DELETE FROM ' . $this->objects_table . ' WHERE attach_id = ' . $id);
		foreach ($objects as $o)
		{
			$o['attach_id'] = $id;
			$this->db->sql_query('INSERT INTO ' . $this->objects_table . ' ' . $this->db->sql_build_array('INSERT', $this->num($o)));
		}
		$this->update($id, $this->num([
			'status'       => 'solved',
			'nova_jobid'   => (int) $jobid,
			'ra_deg'       => (float) $cal['ra'],
			'dec_deg'      => (float) $cal['dec'],
			'radius_deg'   => (float) $cal['radius'],
			'pixscale'     => (float) $cal['pixscale'],
			'orientation'  => isset($cal['orientation']) ? (float) $cal['orientation'] : 0.0,
			'parity'       => isset($cal['parity']) ? (int) $cal['parity'] : 0,
			'image_w'      => $w,
			'image_h'      => $h,
			'corners'      => $this->corners_json($wcs->corners($w, $h)),
			'wcs'          => $this->json($wcs->compact($w, $h)),
			'error_msg'    => '',
			'checked_at'   => time(),
			'solved_at'    => time(),
		]));
		$this->db->sql_transaction('commit');

		$main = '-';
		foreach ($objects as $o)
		{
			if ($o['is_main'])
			{
				$main = $o['name'];
			}
		}
		$this->log(sprintf('#%d: solvet (RA %.2f, Dec %+.2f), %d objekter, hovedobjekt %s',
			$id, $cal['ra'], $cal['dec'], count($objects), $main));
	}

	/**
	 * Omsætter nova's annotationer til atlas-objekter. Public static, så den kan testes.
	 */
	public static function build_objects(array $annotations, wcs $wcs, $w, $h)
	{
		$objects = [];
		$aliases = [];
		$half_diag = sqrt($w * $w + $h * $h) / 2;
		foreach ($annotations as $a)
		{
			$type = isset($a['type']) ? strtolower($a['type']) : '';
			if (in_array($type, self::$skip_types, true) || empty($a['names']))
			{
				continue;
			}
			list($name, $others) = self::pick_name($a['names']);
			$slug = self::slug($name);
			$x = (float) $a['pixelx'];
			$y = (float) $a['pixely'];
			if ($slug === '' || $x < 0 || $y < 0 || $x > $w || $y > $h)
			{
				continue;
			}
			list($ra, $dec) = $wcs->pix2world($x + 1, $y + 1);
			$radius = isset($a['radius']) ? (float) $a['radius'] : 0.0;
			$o = [
				'slug'        => $slug,
				'name'        => substr($name, 0, 48),
				'other_names' => substr(implode(', ', $others), 0, 255),
				'obj_type'    => substr($type, 0, 16),
				'ra_deg'      => $ra,
				'dec_deg'     => $dec,
				'x_frac'      => $x / $w,
				'y_frac'      => $y / $h,
				'radius_px'   => $radius,
				'is_main'     => 0,
				'_dist'       => sqrt(pow($x - $w / 2, 2) + pow($y - $h / 2, 2)) / $half_diag,
			];
			// Samme objekt kan optræde flere gange under forskellige navne (M 42 / NGC 1976).
			// Find et eksisterende objekt, der deler et hvilket som helst navn.
			$alias_slugs = array_map([__CLASS__, 'slug'], array_merge([$name], $others));
			$existing = null;
			foreach ($alias_slugs as $s)
			{
				if (isset($aliases[$s]))
				{
					$existing = $aliases[$s];
					break;
				}
			}
			if ($existing === null)
			{
				$objects[$slug] = $o;
				$existing = $slug;
			}
			else
			{
				// Flet: alle navne samles, og det bedste vælges igen (M 42 slår NGC 1976)
				$prev = $objects[$existing];
				$all = array_merge([$prev['name']], $prev['other_names'] === '' ? [] : explode(', ', $prev['other_names']),
					[$name], $others);
				list($best, $rest) = self::pick_name($all);
				$keep = ($prev['radius_px'] < $radius) ? $o : $prev;
				$keep['name'] = substr($best, 0, 48);
				$keep['slug'] = self::slug($best);
				$keep['other_names'] = substr(implode(', ', $rest), 0, 255);
				$objects[$existing] = $keep;
				$alias_slugs[] = $keep['slug'];
			}
			foreach ($alias_slugs as $s)
			{
				if ($s !== '')
				{
					$aliases[$s] = $existing;
				}
			}
		}

		// Hovedobjekt: det største tæt på midten, ellers det mest centrale
		$main = null;
		foreach ($objects as $slug => $o)
		{
			if ($o['_dist'] < 0.35 && ($main === null || $o['radius_px'] > $objects[$main]['radius_px']))
			{
				$main = $slug;
			}
		}
		if ($main === null)
		{
			foreach ($objects as $slug => $o)
			{
				if ($main === null || $o['_dist'] < $objects[$main]['_dist'])
				{
					$main = $slug;
				}
			}
		}
		foreach ($objects as $slug => &$o)
		{
			$o['is_main'] = ($slug === $main) ? 1 : 0;
			unset($o['_dist']);
		}
		unset($o);
		return array_values($objects);
	}

	/**
	 * Vælger det bedste navn: Messier > NGC > IC > Sh2 > første navn.
	 */
	public static function pick_name(array $names)
	{
		$clean = [];
		foreach ($names as $n)
		{
			$n = trim(preg_replace('/\s+/', ' ', (string) $n));
			$n = preg_replace_callback('/^(M|NGC|IC|UGC|PGC)\s*(\d+)/i', function ($m) {
				return strtoupper($m[1]) . ' ' . $m[2];
			}, $n);
			if ($n !== '' && !in_array($n, $clean, true))
			{
				$clean[] = $n;
			}
		}
		foreach (['/^M \d+$/', '/^NGC \d+/', '/^IC \d+/', '/^Sh2/i'] as $pattern)
		{
			foreach ($clean as $i => $n)
			{
				if (preg_match($pattern, $n))
				{
					$others = $clean;
					unset($others[$i]);
					return [$n, array_values($others)];
				}
			}
		}
		$first = array_shift($clean);
		return [(string) $first, $clean];
	}

	public static function slug($name)
	{
		return substr(preg_replace('/[^a-z0-9]/', '', strtolower($name)), 0, 32);
	}

	// ------------------------------------------------------------ trin 2: upload

	protected function new_images_sql($count = false)
	{
		$forum_id = (int) $this->config['astronet_atlas_forum_id'];
		$p = $this->table_prefix;
		return 'SELECT ' . ($count ? 'COUNT(*) AS n' : 'a.attach_id, a.post_msg_id, a.topic_id, a.poster_id,
					a.physical_filename, a.real_filename, a.mimetype, a.filesize, ai.attach_id AS existing') . '
			FROM ' . $p . 'attachments a
			JOIN ' . $p . 'topics t ON t.topic_id = a.topic_id
			JOIN ' . $p . 'posts po ON po.post_id = a.post_msg_id
			LEFT JOIN ' . $this->images_table . ' ai ON ai.attach_id = a.attach_id
			WHERE t.forum_id = ' . $forum_id . "
				AND a.in_message = 0 AND a.is_orphan = 0
				AND a.mimetype IN ('image/jpeg', 'image/png')
				AND a.filesize BETWEEN " . self::MIN_FILESIZE . ' AND ' . self::MAX_FILESIZE . '
				AND a.poster_id = t.topic_poster
				AND po.post_visibility = 1 AND t.topic_visibility = 1
				AND (ai.attach_id IS NULL
					OR (ai.status = \'error\' AND ai.nova_subid = 0 AND ai.attempts < ' . self::MAX_ATTEMPTS . '))'
			. ($count ? '' : ' ORDER BY a.filetime DESC');
	}

	protected function upload_new()
	{
		$result = $this->db->sql_query_limit($this->new_images_sql(), self::UPLOAD_PER_RUN);
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);

		foreach ($rows as $row)
		{
			if ($this->out_of_time())
			{
				break;
			}
			$id = (int) $row['attach_id'];
			$path = $this->root_path . $this->config['upload_path'] . '/' . utf8_basename($row['physical_filename']);
			$data = [
				'attach_id' => $id,
				'post_id'   => (int) $row['post_msg_id'],
				'topic_id'  => (int) $row['topic_id'],
				'poster_id' => (int) $row['poster_id'],
			];
			try
			{
				if (!is_readable($path))
				{
					throw new \RuntimeException('filen findes ikke på serveren');
				}
				$subid = $this->nova->upload($path, $row['real_filename'], $row['mimetype']);
				$data += ['status' => 'submitted', 'nova_subid' => $subid, 'nova_jobid' => 0,
					'submitted_at' => time(), 'checked_at' => time(), 'error_msg' => ''];
				$this->log("#$id: sendt til solveren (submission $subid)");
			}
			catch (\Exception $e)
			{
				$data += ['status' => 'error', 'nova_subid' => 0, 'error_msg' => $this->short($e->getMessage())];
				$this->log("#$id: upload fejlede: " . $e->getMessage());
			}

			if ($row['existing'])
			{
				unset($data['attach_id']);
				$this->update($id, $data);
				$this->db->sql_query('UPDATE ' . $this->images_table . ' SET attempts = attempts + 1 WHERE attach_id = ' . $id);
			}
			else
			{
				$data['attempts'] = 1;
				$this->db->sql_query('INSERT INTO ' . $this->images_table . ' ' . $this->db->sql_build_array('INSERT', $data));
			}
		}
	}

	// ------------------------------------------------------------ trin 3: [img]-billeder

	/**
	 * Gennemsøger nye indlæg fra trådstartere i forummet for [img]-links.
	 */
	protected function scan_links()
	{
		if ($this->out_of_time())
		{
			return;
		}
		$last = (int) $this->config['astronet_atlas_link_scan_post'];
		$p = $this->table_prefix;
		$sql = 'SELECT po.post_id, po.topic_id, po.poster_id, po.post_text
			FROM ' . $p . 'posts po
			JOIN ' . $p . 'topics t ON t.topic_id = po.topic_id
			WHERE t.forum_id = ' . (int) $this->config['astronet_atlas_forum_id'] . '
				AND po.post_id > ' . $last . '
				AND po.poster_id = t.topic_poster
				AND po.post_visibility = 1 AND t.topic_visibility = 1
			ORDER BY po.post_id ASC';
		$result = $this->db->sql_query_limit($sql, self::SCAN_PER_RUN);
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);
		if (!$rows)
		{
			return;
		}

		$board = generate_board_url();
		$found = 0;
		foreach ($rows as $row)
		{
			foreach (link_fetcher::extract_urls($row['post_text']) as $url)
			{
				if (link_fetcher::is_own_board($url, $board))
				{
					continue;
				}
				$url = link_fetcher::normalize($url);
				$this->db->sql_query('INSERT IGNORE INTO ' . $this->links_table . ' ' . $this->db->sql_build_array('INSERT', [
					'post_id'   => (int) $row['post_id'],
					'topic_id'  => (int) $row['topic_id'],
					'poster_id' => (int) $row['poster_id'],
					'url'       => $url,
					'url_hash'  => sha1($url),
					'status'    => 'new',
					'found_at'  => time(),
				]));
				$found += $this->db->sql_affectedrows();
			}
			$last = max($last, (int) $row['post_id']);
		}
		$this->config->set('astronet_atlas_link_scan_post', $last, false);
		if ($found)
		{
			$this->log(sprintf('Fandt %d nye billedlinks i %d indlæg', $found, count($rows)));
		}
	}

	/**
	 * Henter linkede billeder, laver miniaturer og sender dem til solveren.
	 */
	protected function fetch_links()
	{
		// Linkede billeder, der fejlede teknisk (fx efter en nulstilling), prøves igen
		$this->db->sql_query('UPDATE ' . $this->links_table . ' l
			JOIN ' . $this->images_table . " i ON i.link_id = l.link_id
			SET l.status = 'new'
			WHERE l.status = 'done' AND i.status = 'error' AND i.nova_subid = 0");
		$this->db->sql_query('DELETE FROM ' . $this->images_table . "
			WHERE link_id > 0 AND status = 'error' AND nova_subid = 0");

		if ($this->out_of_time())
		{
			return;
		}
		$sql = 'SELECT * FROM ' . $this->links_table . "
			WHERE status = 'new'
			ORDER BY attempts ASC, post_id DESC";
		$result = $this->db->sql_query_limit($sql, self::LINKS_PER_RUN);
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);
		if (!$rows)
		{
			return;
		}

		$dir = $this->store_dir();
		if (!is_dir($dir))
		{
			@mkdir($dir, 0755, true);
			@file_put_contents($dir . 'index.htm', '');
		}

		foreach ($rows as $row)
		{
			if ($this->out_of_time())
			{
				break;
			}
			$link_id = (int) $row['link_id'];
			$tmp = null;
			try
			{
				$tmp = $this->fetcher->download($row['url'], self::MAX_FILESIZE);
				if (filesize($tmp) < self::MIN_FILESIZE)
				{
					throw new link_exception('billedet er for lille (ikon eller banner?)', true);
				}
				list($w, $h, $scale, $ext) = $this->fetcher->make_copies($tmp, $dir . $link_id);
				$info = getimagesize($tmp);
				$name = basename((string) parse_url($row['url'], PHP_URL_PATH)) ?: 'linked';
				$subid = $this->nova->upload($tmp, substr($name, 0, 100), $info['mime']);

				$attach_id = self::LINK_ID_OFFSET + $link_id;
				$this->db->sql_query('DELETE FROM ' . $this->images_table . ' WHERE attach_id = ' . $attach_id);
				$this->db->sql_query('INSERT INTO ' . $this->images_table . ' ' . $this->db->sql_build_array('INSERT', [
					'attach_id'    => $attach_id,
					'link_id'      => $link_id,
					'post_id'      => (int) $row['post_id'],
					'topic_id'     => (int) $row['topic_id'],
					'poster_id'    => (int) $row['poster_id'],
					'status'       => 'submitted',
					'attempts'     => 1,
					'nova_subid'   => $subid,
					'nova_jobid'   => 0,
					'submitted_at' => time(),
					'checked_at'   => time(),
					'error_msg'    => '',
				]));
				$this->db->sql_query('UPDATE ' . $this->links_table . ' SET ' . $this->db->sql_build_array('UPDATE', [
					'status'     => 'done',
					'error_msg'  => '',
					'fetched_at' => time(),
					'orig_w'     => (int) $w,
					'orig_h'     => (int) $h,
					'copy_scale' => sprintf('%.8F', $scale),
					'stored_ext' => $ext,
				]) . ' WHERE link_id = ' . $link_id);
				$this->log("Link #$link_id: hentet ({$w}×{$h}) og sendt til solveren (submission $subid)");
			}
			catch (\Exception $e)
			{
				$attempts = (int) $row['attempts'] + 1;
				$permanent = ($e instanceof link_exception) && $e->permanent;
				$this->db->sql_query('UPDATE ' . $this->links_table . ' SET ' . $this->db->sql_build_array('UPDATE', [
					'status'    => ($permanent || $attempts >= self::MAX_ATTEMPTS) ? 'failed' : 'new',
					'attempts'  => $attempts,
					'error_msg' => $this->short($e->getMessage()),
				]) . ' WHERE link_id = ' . $link_id);
				$this->log("Link #$link_id: " . $e->getMessage());
			}
			if ($tmp !== null && is_file($tmp))
			{
				@unlink($tmp);
			}
		}
	}

	// ------------------------------------------------------------ hjælpere

	protected function out_of_time()
	{
		return $this->deadline && time() >= $this->deadline;
	}

	protected function update($attach_id, array $data)
	{
		$this->db->sql_query('UPDATE ' . $this->images_table . ' SET ' . $this->db->sql_build_array('UPDATE', $data)
			. ' WHERE attach_id = ' . (int) $attach_id);
	}

	/**
	 * Floats som tekst med punktum, uafhængigt af PHP's locale.
	 */
	protected function num(array $data)
	{
		foreach ($data as $k => $v)
		{
			if (is_float($v))
			{
				$data[$k] = sprintf('%.8F', $v);
			}
		}
		return $data;
	}

	/**
	 * Hjørnerne som kort JSON, fx [[83.12345,-5.12345],...]. Bygges med sprintf, så resultatet
	 * ikke afhænger af PHP's serialize_precision (nogle webhoteller bruger 17 cifre).
	 */
	protected function corners_json(array $corners)
	{
		$parts = [];
		foreach ($corners as $c)
		{
			$parts[] = sprintf('[%.5F,%.5F]', $c[0], $c[1]);
		}
		return '[' . implode(',', $parts) . ']';
	}

	/**
	 * json_encode med korteste talrepræsentation, uanset webhotellets serialize_precision.
	 */
	protected function json(array $data)
	{
		$old = ini_get('serialize_precision');
		@ini_set('serialize_precision', '-1');
		$json = json_encode($data);
		if ($old !== false)
		{
			@ini_set('serialize_precision', $old);
		}
		return $json;
	}

	protected function short($msg)
	{
		return function_exists('utf8_substr') ? utf8_substr($msg, 0, 250) : substr($msg, 0, 250);
	}

	protected function log($line)
	{
		$this->log[] = $line;
	}
}
