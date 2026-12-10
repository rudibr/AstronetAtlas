<?php
/**
 * Astronet Atlas
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace astronet\atlas\acp;

class main_module
{
	public $u_action;
	public $tpl_name;
	public $page_title;

	public function main($id, $mode)
	{
		global $phpbb_container;

		/** @var \phpbb\config\config $config */
		$config = $phpbb_container->get('config');
		/** @var \phpbb\request\request $request */
		$request = $phpbb_container->get('request');
		/** @var \phpbb\template\template $template */
		$template = $phpbb_container->get('template');
		/** @var \phpbb\language\language $language */
		$language = $phpbb_container->get('language');
		/** @var \astronet\atlas\service\solver $solver */
		$solver = $phpbb_container->get('astronet.atlas.solver');

		$this->tpl_name = 'acp_astronet_atlas';
		$this->page_title = $language->lang('ACP_ASTRONET_ATLAS');
		add_form_key('astronet_atlas');

		$errors = [];
		$run_log = [];

		if ($request->is_set_post('submit') || $request->is_set_post('run_now'))
		{
			if (!check_form_key('astronet_atlas'))
			{
				trigger_error($language->lang('FORM_INVALID') . adm_back_link($this->u_action), E_USER_WARNING);
			}

			if ($request->is_set_post('submit'))
			{
				$api_url = rtrim(trim($request->variable('astronet_atlas_api_url', '')), '/');
				if ($api_url === '')
				{
					$api_url = \astronet\atlas\service\nova_client::DEFAULT_URL;
				}
				if (!preg_match('~^https?://[a-z0-9.\-]+(:\d+)?(/[\w\-./%]*)?$~i', $api_url))
				{
					$errors[] = $language->lang('ACP_ASTRONET_ATLAS_URL_INVALID');
				}
				else
				{
					$config->set('astronet_atlas_api_url', $api_url);
				}

				$api_key = trim($request->variable('astronet_atlas_api_key', ''));
				if ($api_key !== '')
				{
					$config->set('astronet_atlas_api_key', $api_key);
				}
				$enabled = $request->variable('astronet_atlas_enabled', 0);
				if ($enabled && (string) $config['astronet_atlas_api_key'] === '')
				{
					$errors[] = $language->lang('ACP_ASTRONET_ATLAS_NEED_KEY');
					$enabled = 0;
				}
				$config->set('astronet_atlas_enabled', $enabled);
				$config->set('astronet_atlas_links_enabled', $request->variable('astronet_atlas_links_enabled', 0));
				$config->set('astronet_atlas_forum_id', max(1, $request->variable('astronet_atlas_forum_id', 80)));
				$config->set('astronet_atlas_interval', max(60, $request->variable('astronet_atlas_interval', 300)));
				$config->set('astronet_atlas_lat', (string) max(-90.0, min(90.0, $request->variable('astronet_atlas_lat', 56.0))));
				$config->set('astronet_atlas_lon', (string) max(-180.0, min(180.0, $request->variable('astronet_atlas_lon', 10.5))));

				if (!$errors)
				{
					trigger_error($language->lang('CONFIG_UPDATED') . adm_back_link($this->u_action));
				}
			}
			else
			{
				if ((string) $config['astronet_atlas_api_key'] === '')
				{
					$errors[] = $language->lang('ACP_ASTRONET_ATLAS_NEED_KEY');
				}
				else
				{
					$config->set('astronet_atlas_last_run', time(), false);
					$run_log = $solver->run_batch();
				}
			}
		}

		foreach ($run_log as $line)
		{
			$template->assign_block_vars('run_log', ['LINE' => $line]);
		}

		$stats = $solver->stats();
		foreach (['waiting', 'submitted', 'solved', 'failed', 'error', 'hidden', 'links_waiting', 'links_failed'] as $status)
		{
			$template->assign_block_vars('stats', [
				'LABEL' => $language->lang('ACP_ASTRONET_ATLAS_STATUS_' . strtoupper($status)),
				'COUNT' => $stats[$status],
			]);
		}

		$template->assign_vars([
			'U_ACTION'        => $this->u_action,
			'S_ERROR'         => (bool) $errors,
			'ERROR_MSG'       => implode('<br>', $errors),
			'S_RAN'           => (bool) $run_log,
			'ENABLED'         => (bool) $config['astronet_atlas_enabled'],
			'LINKS_ENABLED'   => (bool) $config['astronet_atlas_links_enabled'],
			'S_HAS_KEY'       => (string) $config['astronet_atlas_api_key'] !== '',
			'API_URL'         => (string) $config['astronet_atlas_api_url'],
			'S_IS_NOVA'       => stripos((string) $config['astronet_atlas_api_url'], 'nova.astrometry.net') !== false,
			'FORUM_ID'        => (int) $config['astronet_atlas_forum_id'],
			'INTERVAL'        => (int) $config['astronet_atlas_interval'],
			'LAT'             => $config['astronet_atlas_lat'],
			'LON'             => $config['astronet_atlas_lon'],
			'LAST_RUN'        => $config['astronet_atlas_last_run']
				? $phpbb_container->get('user')->format_date((int) $config['astronet_atlas_last_run'])
				: $language->lang('NEVER'),
		]);
	}
}
