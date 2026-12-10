<?php
/**
 * Astronet Atlas
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace astronet\atlas\controller;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class main
{
	/** @var \phpbb\config\config */
	protected $config;
	/** @var \phpbb\controller\helper */
	protected $helper;
	/** @var \phpbb\template\template */
	protected $template;
	/** @var \phpbb\language\language */
	protected $language;
	/** @var \phpbb\user */
	protected $user;
	/** @var \phpbb\auth\auth */
	protected $auth;
	/** @var \phpbb\request\request */
	protected $request;
	/** @var \phpbb\db\driver\driver_interface */
	protected $db;
	/** @var string */
	protected $table_prefix;
	/** @var string */
	protected $images_table;
	/** @var string */
	protected $objects_table;

	public function __construct(\phpbb\config\config $config, \phpbb\controller\helper $helper,
		\phpbb\template\template $template, \phpbb\language\language $language, \phpbb\user $user,
		\phpbb\auth\auth $auth, \phpbb\request\request $request, \phpbb\db\driver\driver_interface $db, $table_prefix)
	{
		$this->config = $config;
		$this->helper = $helper;
		$this->template = $template;
		$this->language = $language;
		$this->user = $user;
		$this->auth = $auth;
		$this->request = $request;
		$this->db = $db;
		$this->table_prefix = $table_prefix;
		$this->images_table = $table_prefix . 'astronet_atlas_images';
		$this->objects_table = $table_prefix . 'astronet_atlas_objects';
	}

	// ------------------------------------------------------------ sider

	/**
	 * Hovedkortet: hele himlen med medlemmernes billeder.
	 */
	public function map()
	{
		$this->check_access();
		$this->assign_common();
		return $this->helper->render('@astronet_atlas/atlas_map.html', $this->language->lang('ASTRONET_ATLAS'));
	}

	/**
	 * Objektsiden, fx /atlas/objekt/m42
	 */
	public function object($slug)
	{
		$this->check_access();
		$p = $this->table_prefix;
		$user_id = (int) $this->user->data['user_id'];

		$sql = 'SELECT o.name, o.other_names, o.ra_deg AS obj_ra, o.dec_deg AS obj_dec, o.is_main,
				i.attach_id, i.post_id, i.poster_id, i.radius_deg, i.pixscale, i.image_w, i.image_h, i.hidden,
				a.thumbnail, a.filetime, t.topic_title, u.username, u.user_colour
			FROM ' . $this->objects_table . ' o
			JOIN ' . $this->images_table . ' i ON i.attach_id = o.attach_id
			JOIN ' . $p . 'attachments a ON a.attach_id = i.attach_id
			JOIN ' . $p . 'topics t ON t.topic_id = i.topic_id
			JOIN ' . $p . 'users u ON u.user_id = i.poster_id
			WHERE o.slug = \'' . $this->db->sql_escape($slug) . '\'
				AND i.status = \'solved\'
				AND (i.hidden = 0' . ($user_id != ANONYMOUS ? ' OR i.poster_id = ' . $user_id : '') . ')
				AND ' . $this->visible_topic_sql() . '
			ORDER BY o.is_main DESC, a.filetime DESC';
		$result = $this->db->sql_query($sql);
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);

		if (!$rows)
		{
			return $this->helper->message('ASTRONET_ATLAS_NO_OBJECT', [], 'ASTRONET_ATLAS', 404);
		}

		// Alle objekter i de viste billeder, til navne-overlayet
		$ids = array_map('intval', array_column($rows, 'attach_id'));
		$labels = [];
		$result = $this->db->sql_query('SELECT attach_id, slug, name, x_frac, y_frac, is_main, radius_px
			FROM ' . $this->objects_table . ' WHERE ' . $this->db->sql_in_set('attach_id', $ids) . '
			ORDER BY radius_px DESC');
		while ($row = $this->db->sql_fetchrow($result))
		{
			$id = (int) $row['attach_id'];
			// Højst 12 navne pr. billede (de største), men altid sidens eget objekt og hovedobjektet
			if (!isset($labels[$id]) || count($labels[$id]) < 12 || $row['slug'] === $slug || $row['is_main'])
			{
				$labels[$id][] = $row;
			}
		}
		$this->db->sql_freeresult($result);

		$first = $rows[0];
		$photographers = [];
		$max_radius = 0.0;
		$hash = generate_link_hash('astronet_atlas_toggle');

		foreach ($rows as $row)
		{
			$id = (int) $row['attach_id'];
			if (!$row['hidden'])
			{
				$photographers[(int) $row['poster_id']] = true;
			}
			$max_radius = max($max_radius, (float) $row['radius_deg']);
			$own = ($user_id != ANONYMOUS && (int) $row['poster_id'] === $user_id) || $this->auth->acl_get('a_');

			$this->template->assign_block_vars('images', [
				'IMG'         => $this->file_url($id, (bool) $row['thumbnail']),
				'U_FULL'      => $this->file_url($id, false),
				'U_TOPIC'     => $this->topic_url((int) $row['post_id']),
				'TOPIC_TITLE' => censor_text($row['topic_title']),
				'USER'        => get_username_string('full', $row['poster_id'], $row['username'], $row['user_colour']),
				'DATE'        => $this->user->format_date($row['filetime'], 'j. M Y'),
				'FOV'         => $this->fov_text($row),
				'PIXSCALE'    => $this->language->lang('ASTRONET_ATLAS_PIXSCALE', $this->disp($row['pixscale'], 2)),
				'S_MAIN'      => (bool) $row['is_main'],
				'S_HIDDEN'    => (bool) $row['hidden'],
				'U_TOGGLE'    => $own ? $this->helper->route('astronet_atlas_toggle', ['attach_id' => $id, 'hash' => $hash, 'slug' => $slug]) : '',
			]);
			foreach (isset($labels[$id]) ? $labels[$id] : [] as $label)
			{
				$this->template->assign_block_vars('images.labels', [
					'NAME'   => $label['name'],
					'X'      => $this->num($label['x_frac'] * 100, 2),
					'Y'      => $this->num($label['y_frac'] * 100, 2),
					'S_THIS' => $label['slug'] === $slug,
				]);
			}
		}

		$visible_count = count(array_filter($rows, function ($r) { return !$r['hidden']; }));
		$this->assign_common();
		$this->template->assign_vars([
			'OBJECT_NAME'  => $first['name'],
			'OBJECT_OTHER' => $first['other_names'],
			'OBJECT_STATS' => $this->language->lang('ASTRONET_ATLAS_OBJECT_STATS',
				$this->language->lang('ASTRONET_ATLAS_N_IMAGES', $visible_count),
				$this->language->lang('ASTRONET_ATLAS_N_PHOTOGRAPHERS', count($photographers))),
			'OBJECT_COORDS' => $this->coords_text((float) $first['obj_ra'], (float) $first['obj_dec']),
			'FOCUS_RA'     => $this->num($first['obj_ra'], 5),
			'FOCUS_DEC'    => $this->num($first['obj_dec'], 5),
			'FOCUS_FOV'    => $this->num(min(30.0, max(0.5, $max_radius * 2.4)), 3),
			'FOCUS_IDS'    => implode(',', $ids),
		]);
		$this->template->assign_block_vars('navlinks', [
			'FORUM_NAME'   => $first['name'],
			'U_VIEW_FORUM' => $this->helper->route('astronet_atlas_object', ['slug' => $slug]),
		]);

		return $this->helper->render('@astronet_atlas/atlas_object.html', $first['name'] . ' - ' . $this->language->lang('ASTRONET_ATLAS'));
	}

	/**
	 * Data til kortet (JSON).
	 */
	public function data()
	{
		$this->check_access();
		$p = $this->table_prefix;

		$sql = 'SELECT i.attach_id, i.post_id, i.poster_id, i.ra_deg, i.dec_deg, i.radius_deg, i.pixscale,
				i.image_w, i.image_h, i.corners, i.wcs, a.thumbnail, a.extension, a.filetime,
				t.topic_title, u.username
			FROM ' . $this->images_table . ' i
			JOIN ' . $p . 'attachments a ON a.attach_id = i.attach_id
			JOIN ' . $p . 'topics t ON t.topic_id = i.topic_id
			JOIN ' . $p . 'users u ON u.user_id = i.poster_id
			WHERE i.status = \'solved\' AND i.hidden = 0 AND ' . $this->visible_topic_sql() . '
			ORDER BY a.filetime DESC';
		$result = $this->db->sql_query($sql);
		$images = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$id = (int) $row['attach_id'];
			$images[$id] = [
				'id'    => $id,
				'ra'    => round((float) $row['ra_deg'], 5),
				'dec'   => round((float) $row['dec_deg'], 5),
				'r'     => round((float) $row['radius_deg'], 4),
				'c'     => json_decode($row['corners'], true),
				'w'     => json_decode($row['wcs'], true),
				'fov'   => $this->fov_text($row),
				'user'  => htmlspecialchars_decode($row['username'], ENT_COMPAT),
				'uid'   => (int) $row['poster_id'],
				'title' => htmlspecialchars_decode(censor_text($row['topic_title']), ENT_COMPAT),
				'date'  => $this->user->format_date($row['filetime'], 'j. M Y'),
				'topic' => $this->topic_url((int) $row['post_id']),
				'thumb' => $this->file_url($id, (bool) $row['thumbnail']),
				'full'  => $this->file_url($id, false),
				'fmt'   => strtolower($row['extension']) === 'png' ? 'png' : 'jpeg',
				'main'  => null,
				'mainSlug' => null,
			];
		}
		$this->db->sql_freeresult($result);

		$objects = [];
		if ($images)
		{
			$result = $this->db->sql_query('SELECT attach_id, slug, name, ra_deg, dec_deg, is_main
				FROM ' . $this->objects_table . '
				WHERE ' . $this->db->sql_in_set('attach_id', array_keys($images)));
			while ($row = $this->db->sql_fetchrow($result))
			{
				$id = (int) $row['attach_id'];
				$slug = $row['slug'];
				if (!isset($objects[$slug]))
				{
					$objects[$slug] = ['slug' => $slug, 'name' => $row['name'],
						'ra' => round((float) $row['ra_deg'], 4), 'dec' => round((float) $row['dec_deg'], 4),
						'n' => 0, 'main' => 0];
				}
				$objects[$slug]['n']++;
				if ($row['is_main'])
				{
					$objects[$slug]['main']++;
					$images[$id]['main'] = $row['name'];
					$images[$id]['mainSlug'] = $slug;
				}
			}
			$this->db->sql_freeresult($result);
		}

		$response = new JsonResponse(['images' => array_values($images), 'objects' => array_values($objects)]);
		$response->setPrivate();
		$response->setMaxAge(300);
		return $response;
	}

	/**
	 * Fotografen (eller en admin) kan skjule/vise sit billede i atlasset.
	 */
	public function toggle_hidden($attach_id)
	{
		$this->check_access();
		if (!check_link_hash($this->request->variable('hash', ''), 'astronet_atlas_toggle'))
		{
			throw new \phpbb\exception\http_exception(400, 'FORM_INVALID');
		}

		$sql = 'SELECT poster_id, hidden FROM ' . $this->images_table . ' WHERE attach_id = ' . (int) $attach_id;
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		$user_id = (int) $this->user->data['user_id'];
		$allowed = $row && $user_id != ANONYMOUS && ((int) $row['poster_id'] === $user_id || $this->auth->acl_get('a_'));
		if (!$allowed)
		{
			throw new \phpbb\exception\http_exception(403, 'NOT_AUTHORISED');
		}

		$this->db->sql_query('UPDATE ' . $this->images_table . ' SET hidden = ' . ($row['hidden'] ? 0 : 1)
			. ' WHERE attach_id = ' . (int) $attach_id);

		$slug = preg_replace('/[^a-z0-9]/', '', $this->request->variable('slug', ''));
		$url = $slug !== ''
			? $this->helper->route('astronet_atlas_object', ['slug' => $slug], false, false, UrlGeneratorInterface::ABSOLUTE_URL)
			: $this->helper->route('astronet_atlas_map', [], false, false, UrlGeneratorInterface::ABSOLUTE_URL);
		return new RedirectResponse($url);
	}

	// ------------------------------------------------------------ hjælpere

	protected function check_access()
	{
		if (!$this->auth->acl_get('f_read', (int) $this->config['astronet_atlas_forum_id']))
		{
			throw new \phpbb\exception\http_exception(403, 'NOT_AUTHORISED');
		}
	}

	protected function visible_topic_sql()
	{
		return 't.forum_id = ' . (int) $this->config['astronet_atlas_forum_id'] . ' AND t.topic_visibility = 1';
	}

	protected function assign_common()
	{
		$this->template->assign_vars([
			'U_ATLAS_MAP'    => $this->helper->route('astronet_atlas_map'),
			'U_ATLAS_DATA'   => $this->helper->route('astronet_atlas_data'),
			'U_ATLAS_OBJECT' => $this->helper->route('astronet_atlas_object', ['slug' => 'slugx']),
			'ATLAS_LAT'      => (float) $this->config['astronet_atlas_lat'],
			'ATLAS_LON'      => (float) $this->config['astronet_atlas_lon'],
			'ATLAS_I18N'     => json_encode($this->js_strings(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE),
		]);
		$this->template->assign_block_vars('navlinks', [
			'FORUM_NAME'   => $this->language->lang('ASTRONET_ATLAS'),
			'U_VIEW_FORUM' => $this->helper->route('astronet_atlas_map'),
		]);
	}

	protected function js_strings()
	{
		$keys = ['BY', 'THREAD', 'SHOW_ON_SKY', 'LAYER_IMAGES', 'LAYER_OBJECTS', 'LAYER_FOOTPRINTS',
			'STATS_JS', 'NONE_TONIGHT', 'IMAGES_SHORT', 'ALTITUDE', 'LOAD_ERROR', 'TONIGHT_ALT'];
		$out = [];
		foreach ($keys as $key)
		{
			$out[$key] = $this->language->lang('ASTRONET_ATLAS_JS_' . $key);
		}
		return $out;
	}

	protected function file_url($attach_id, $thumb)
	{
		return generate_board_url() . '/download/file.php?id=' . (int) $attach_id . ($thumb ? '&t=1' : '');
	}

	protected function topic_url($post_id)
	{
		return generate_board_url() . '/viewtopic.php?p=' . (int) $post_id . '#p' . (int) $post_id;
	}

	protected function fov_text(array $row)
	{
		$w = $row['image_w'] * $row['pixscale'] / 60.0;
		$h = $row['image_h'] * $row['pixscale'] / 60.0;
		if ($w >= 120)
		{
			return $this->language->lang('ASTRONET_ATLAS_FOV_DEG', $this->disp($w / 60, 1), $this->disp($h / 60, 1));
		}
		return $this->language->lang('ASTRONET_ATLAS_FOV_ARCMIN', round($w), round($h));
	}

	protected function coords_text($ra, $dec)
	{
		$h = $ra / 15.0;
		$hh = (int) floor($h);
		$mm = round(($h - $hh) * 60, 1);
		if ($mm >= 60.0)
		{
			$hh = ($hh + 1) % 24;
			$mm = 0.0;
		}
		$sign = $dec < 0 ? '−' : '+';
		$d = abs($dec);
		$dd = (int) floor($d);
		$dm = (int) round(($d - $dd) * 60);
		if ($dm === 60)
		{
			$dd++;
			$dm = 0;
		}
		$ra_min = str_replace('.', $this->language->lang('ASTRONET_ATLAS_DECIMAL'), sprintf('%04.1f', $mm));
		return sprintf('RA %02dh %sm · Dec %s%02d° %02d′', $hh, $ra_min, $sign, $dd, $dm);
	}

	/**
	 * Tal til visning med sprogets decimaltegn (komma på dansk).
	 */
	protected function disp($v, $decimals)
	{
		return number_format((float) $v, $decimals, $this->language->lang('ASTRONET_ATLAS_DECIMAL'), '');
	}

	/**
	 * Tal med punktum uanset locale (til CSS og data-attributter).
	 */
	protected function num($v, $decimals)
	{
		return number_format((float) $v, $decimals, '.', '');
	}
}
