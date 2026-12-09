<?php
/**
 * Astronet Atlas
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace astronet\atlas\migrations;

class install extends \phpbb\db\migration\migration
{
	public function effectively_installed()
	{
		return isset($this->config['astronet_atlas_forum_id']);
	}

	public static function depends_on()
	{
		return ['\phpbb\db\migration\data\v330\v330'];
	}

	public function update_data()
	{
		return [
			['config.add', ['astronet_atlas_enabled', 0]],
			['config.add', ['astronet_atlas_api_key', '']],
			['config.add', ['astronet_atlas_forum_id', 80]],
			['config.add', ['astronet_atlas_interval', 300]],
			['config.add', ['astronet_atlas_lat', '56.0']],
			['config.add', ['astronet_atlas_lon', '10.5']],
			['config.add', ['astronet_atlas_last_run', 0, true]],

			['custom', [[$this, 'create_tables']]],

			['module.add', ['acp', 'ACP_CAT_DOT_MODS', 'ACP_ASTRONET_ATLAS']],
			['module.add', ['acp', 'ACP_ASTRONET_ATLAS', [
				'module_basename' => '\astronet\atlas\acp\main_module',
				'modes'           => ['settings'],
			]]],
		];
	}

	public function revert_data()
	{
		return [
			['custom', [[$this, 'drop_tables']]],
		];
	}

	/**
	 * Rå MySQL, fordi phpBB's skemaværktøj ikke har en DOUBLE-type til RA/Dec.
	 */
	public function create_tables()
	{
		$images = $this->table_prefix . 'astronet_atlas_images';
		$objects = $this->table_prefix . 'astronet_atlas_objects';

		$this->db->sql_query("CREATE TABLE IF NOT EXISTS $images (
			attach_id     INT UNSIGNED NOT NULL PRIMARY KEY,
			post_id       INT UNSIGNED NOT NULL DEFAULT 0,
			topic_id      INT UNSIGNED NOT NULL DEFAULT 0,
			poster_id     INT UNSIGNED NOT NULL DEFAULT 0,
			status        VARCHAR(10)  NOT NULL DEFAULT 'submitted',
			attempts      TINYINT UNSIGNED NOT NULL DEFAULT 0,
			nova_subid    INT UNSIGNED NOT NULL DEFAULT 0,
			nova_jobid    INT UNSIGNED NOT NULL DEFAULT 0,
			submitted_at  INT UNSIGNED NOT NULL DEFAULT 0,
			checked_at    INT UNSIGNED NOT NULL DEFAULT 0,
			solved_at     INT UNSIGNED NOT NULL DEFAULT 0,
			ra_deg        DOUBLE NULL,
			dec_deg       DOUBLE NULL,
			radius_deg    DOUBLE NULL,
			pixscale      DOUBLE NULL,
			orientation   DOUBLE NULL,
			parity        TINYINT NOT NULL DEFAULT 0,
			image_w       INT UNSIGNED NOT NULL DEFAULT 0,
			image_h       INT UNSIGNED NOT NULL DEFAULT 0,
			corners       VARCHAR(255) NOT NULL DEFAULT '',
			wcs           TEXT NULL,
			hidden        TINYINT(1)   NOT NULL DEFAULT 0,
			error_msg     VARCHAR(255) NOT NULL DEFAULT '',
			KEY status_checked (status, checked_at),
			KEY topic_id (topic_id),
			KEY poster_id (poster_id)
		) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin");

		$this->db->sql_query("CREATE TABLE IF NOT EXISTS $objects (
			attach_id     INT UNSIGNED NOT NULL,
			slug          VARCHAR(32)  NOT NULL,
			name          VARCHAR(48)  NOT NULL DEFAULT '',
			other_names   VARCHAR(255) NOT NULL DEFAULT '',
			obj_type      VARCHAR(16)  NOT NULL DEFAULT '',
			ra_deg        DOUBLE NOT NULL DEFAULT 0,
			dec_deg       DOUBLE NOT NULL DEFAULT 0,
			x_frac        FLOAT NOT NULL DEFAULT 0,
			y_frac        FLOAT NOT NULL DEFAULT 0,
			radius_px     FLOAT NOT NULL DEFAULT 0,
			is_main       TINYINT(1) NOT NULL DEFAULT 0,
			PRIMARY KEY (attach_id, slug),
			KEY slug (slug, is_main)
		) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin");
	}

	public function drop_tables()
	{
		$this->db->sql_query('DROP TABLE IF EXISTS ' . $this->table_prefix . 'astronet_atlas_objects');
		$this->db->sql_query('DROP TABLE IF EXISTS ' . $this->table_prefix . 'astronet_atlas_images');
	}
}
