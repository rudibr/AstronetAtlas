<?php
/**
 * Astronet Atlas
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace astronet\atlas;

class ext extends \phpbb\extension\base
{
	/**
	 * Kræver cURL (til nova.astrometry.net) og MySQL/MariaDB (tabellerne bruger DOUBLE).
	 */
	public function is_enableable()
	{
		$db = $this->container->get('dbal.conn');
		return function_exists('curl_init')
			&& class_exists('CURLFile')
			&& strpos($db->get_sql_layer(), 'mysql') === 0;
	}
}
