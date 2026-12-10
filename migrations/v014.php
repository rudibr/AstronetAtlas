<?php
/**
 * Astronet Atlas
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace astronet\atlas\migrations;

/**
 * 0.1.4: mere plads til billedhjørnerne (sikkerhedsmargin mod lange taltekster).
 */
class v014 extends \phpbb\db\migration\migration
{
	public static function depends_on()
	{
		return ['\astronet\atlas\migrations\v011'];
	}

	public function update_data()
	{
		return [
			['custom', [[$this, 'widen_corners']]],
		];
	}

	public function widen_corners()
	{
		$this->db->sql_query('ALTER TABLE ' . $this->table_prefix . "astronet_atlas_images
			MODIFY corners VARCHAR(1024) NOT NULL DEFAULT ''");
	}
}
