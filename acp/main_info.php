<?php
/**
 * Astronet Atlas
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace astronet\atlas\acp;

class main_info
{
	public function module()
	{
		return [
			'filename' => '\astronet\atlas\acp\main_module',
			'title'    => 'ACP_ASTRONET_ATLAS',
			'modes'    => [
				'settings' => [
					'title' => 'ACP_ASTRONET_ATLAS_SETTINGS',
					'auth'  => 'ext_astronet/atlas && acl_a_board',
					'cat'   => ['ACP_ASTRONET_ATLAS'],
				],
			],
		];
	}
}
