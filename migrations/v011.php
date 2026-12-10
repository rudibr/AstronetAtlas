<?php
/**
 * Astronet Atlas
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace astronet\atlas\migrations;

/**
 * 0.1.1: solver-serverens adresse kan indstilles (nova.astrometry.net eller egen installation).
 */
class v011 extends \phpbb\db\migration\migration
{
	public function effectively_installed()
	{
		return isset($this->config['astronet_atlas_api_url']);
	}

	public static function depends_on()
	{
		return ['\astronet\atlas\migrations\install'];
	}

	public function update_data()
	{
		return [
			['config.add', ['astronet_atlas_api_url', 'https://nova.astrometry.net']],
		];
	}
}
