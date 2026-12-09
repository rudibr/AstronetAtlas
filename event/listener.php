<?php
/**
 * Astronet Atlas
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace astronet\atlas\event;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class listener implements EventSubscriberInterface
{
	/** @var \phpbb\config\config */
	protected $config;
	/** @var \phpbb\controller\helper */
	protected $helper;
	/** @var \phpbb\template\template */
	protected $template;
	/** @var \phpbb\auth\auth */
	protected $auth;

	public function __construct(\phpbb\config\config $config, \phpbb\controller\helper $helper,
		\phpbb\template\template $template, \phpbb\auth\auth $auth)
	{
		$this->config = $config;
		$this->helper = $helper;
		$this->template = $template;
		$this->auth = $auth;
	}

	public static function getSubscribedEvents()
	{
		return [
			'core.user_setup'  => 'load_language',
			'core.page_header' => 'add_nav_link',
		];
	}

	public function load_language($event)
	{
		$lang_set_ext = $event['lang_set_ext'];
		$lang_set_ext[] = ['ext_name' => 'astronet/atlas', 'lang_set' => 'common'];
		$event['lang_set_ext'] = $lang_set_ext;
	}

	/**
	 * "Atlas"-link i menulinjen for dem, der kan læse Deepsky-forummet.
	 */
	public function add_nav_link()
	{
		if ($this->auth->acl_get('f_read', (int) $this->config['astronet_atlas_forum_id']))
		{
			$this->template->assign_var('U_ASTRONET_ATLAS', $this->helper->route('astronet_atlas_map'));
		}
	}
}
