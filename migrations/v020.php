<?php
/**
 * Astronet Atlas
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace astronet\atlas\migrations;

/**
 * 0.2.0: billeder, der er linket med [img], kommer også med i atlasset.
 */
class v020 extends \phpbb\db\migration\migration
{
	public function effectively_installed()
	{
		return isset($this->config['astronet_atlas_links_enabled']);
	}

	public static function depends_on()
	{
		return ['\astronet\atlas\migrations\v014'];
	}

	public function update_data()
	{
		return [
			['config.add', ['astronet_atlas_links_enabled', 1]],
			['config.add', ['astronet_atlas_link_scan_post', 0, true]],
			['custom', [[$this, 'create_links']]],
		];
	}

	public function revert_data()
	{
		return [
			['custom', [[$this, 'drop_links']]],
		];
	}

	public function create_links()
	{
		$links = $this->table_prefix . 'astronet_atlas_links';
		$images = $this->table_prefix . 'astronet_atlas_images';

		$this->db->sql_query("CREATE TABLE IF NOT EXISTS $links (
			link_id      INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			post_id      INT UNSIGNED NOT NULL DEFAULT 0,
			topic_id     INT UNSIGNED NOT NULL DEFAULT 0,
			poster_id    INT UNSIGNED NOT NULL DEFAULT 0,
			url          TEXT NOT NULL,
			url_hash     CHAR(40) NOT NULL,
			status       VARCHAR(10) NOT NULL DEFAULT 'new',
			attempts     TINYINT UNSIGNED NOT NULL DEFAULT 0,
			error_msg    VARCHAR(255) NOT NULL DEFAULT '',
			found_at     INT UNSIGNED NOT NULL DEFAULT 0,
			fetched_at   INT UNSIGNED NOT NULL DEFAULT 0,
			orig_w       INT UNSIGNED NOT NULL DEFAULT 0,
			orig_h       INT UNSIGNED NOT NULL DEFAULT 0,
			copy_scale   DOUBLE NOT NULL DEFAULT 1,
			stored_ext   VARCHAR(4) NOT NULL DEFAULT 'jpg',
			UNIQUE KEY post_url (post_id, url_hash),
			KEY status_post (status, post_id)
		) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin");

		// Kolonnen findes måske allerede, hvis migrationen er kørt halvt før
		$result = $this->db->sql_query("SHOW COLUMNS FROM $images LIKE 'link_id'");
		$has = (bool) $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);
		if (!$has)
		{
			$this->db->sql_query("ALTER TABLE $images
				ADD link_id INT UNSIGNED NOT NULL DEFAULT 0,
				ADD KEY link_id (link_id)");
		}
	}

	public function drop_links()
	{
		$this->db->sql_query('DROP TABLE IF EXISTS ' . $this->table_prefix . 'astronet_atlas_links');
	}
}
