<?php
/**
 * Astronet Atlas
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace astronet\atlas\cron\task;

/**
 * phpBB-cron: køres af phpBB, når der er besøgende på forummet.
 * Hver kørsel er kort (nogle få HTTP-kald), så den passer til et webhotel uden egne cronjobs.
 */
class solve extends \phpbb\cron\task\base
{
	/** @var \phpbb\config\config */
	protected $config;

	/** @var \astronet\atlas\service\solver */
	protected $solver;

	public function __construct(\phpbb\config\config $config, \astronet\atlas\service\solver $solver)
	{
		$this->config = $config;
		$this->solver = $solver;
	}

	public function run()
	{
		// Atomisk "lås": kun én besøgende kan starte en kørsel ad gangen
		$last = $this->config['astronet_atlas_last_run'];
		if (!$this->config->set_atomic('astronet_atlas_last_run', $last, time(), false))
		{
			return;
		}
		$this->solver->run_batch();
	}

	public function is_runnable()
	{
		return !empty($this->config['astronet_atlas_enabled']) && (string) $this->config['astronet_atlas_api_key'] !== '';
	}

	public function should_run()
	{
		return (int) $this->config['astronet_atlas_last_run'] < time() - (int) $this->config['astronet_atlas_interval'];
	}
}
