<?php
/**
 * Astronet Atlas – English (administration control panel)
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

if (!defined('IN_PHPBB'))
{
	exit;
}

if (empty($lang) || !is_array($lang))
{
	$lang = [];
}

$lang = array_merge($lang, [
	'ACP_ASTRONET_ATLAS'                  => 'Astronet Atlas',
	'ACP_ASTRONET_ATLAS_SETTINGS'         => 'Settings',
	'ACP_ASTRONET_ATLAS_EXPLAIN'          => 'Astronet Atlas sends the topic starter’s own images from the Deep Sky forum to nova.astrometry.net for plate solving and gathers them on a shared sky map. The work is done by phpBB’s built-in cron in small steps while the board has visitors, so no server cron jobs are needed.',
	'ACP_ASTRONET_ATLAS_PRIVACY'          => 'Images are uploaded to nova.astrometry.net as private (not publicly visible, no commercial use). Some details of a solve, such as the job log, can still be seen by anyone who knows the job id. Consider telling members about the atlas. Each photographer can hide their own images on the object page.',
	'ACP_ASTRONET_ATLAS_ENABLED'          => 'Enable plate solving',
	'ACP_ASTRONET_ATLAS_ENABLED_EXPLAIN'  => 'When disabled, the map still shows images that have already been solved, but no new images are sent.',
	'ACP_ASTRONET_ATLAS_API_KEY'          => 'nova.astrometry.net API key',
	'ACP_ASTRONET_ATLAS_API_KEY_EXPLAIN'  => 'Create a free account at nova.astrometry.net and find the key under “API”. Leave empty to keep the saved key.',
	'ACP_ASTRONET_ATLAS_KEY_SAVED'        => 'Key saved',
	'ACP_ASTRONET_ATLAS_NEED_KEY'         => 'Enter an API key before enabling plate solving.',
	'ACP_ASTRONET_ATLAS_FORUM_ID'         => 'Deep Sky forum id',
	'ACP_ASTRONET_ATLAS_FORUM_ID_EXPLAIN' => 'Only images from this forum are included in the atlas (Astrofoto › Billeder › Deepsky is 80).',
	'ACP_ASTRONET_ATLAS_INTERVAL'         => 'Interval between runs',
	'ACP_ASTRONET_ATLAS_INTERVAL_EXPLAIN' => 'Each run checks up to 5 submitted images and sends up to 2 new ones.',
	'ACP_ASTRONET_ATLAS_SECONDS'          => 'seconds',
	'ACP_ASTRONET_ATLAS_LOCATION'         => 'Observing location for “Up tonight”',
	'ACP_ASTRONET_ATLAS_LOCATION_EXPLAIN' => 'Latitude and longitude in decimal degrees using a dot. The default is central Denmark.',
	'ACP_ASTRONET_ATLAS_LAT_UNIT'         => '°N',
	'ACP_ASTRONET_ATLAS_LON_UNIT'         => '°E',
	'ACP_ASTRONET_ATLAS_STATUS'           => 'Status',
	'ACP_ASTRONET_ATLAS_STATUS_WAITING'   => 'Waiting to be sent',
	'ACP_ASTRONET_ATLAS_STATUS_SUBMITTED' => 'Sent, waiting for nova',
	'ACP_ASTRONET_ATLAS_STATUS_SOLVED'    => 'Solved',
	'ACP_ASTRONET_ATLAS_STATUS_FAILED'    => 'Could not be solved',
	'ACP_ASTRONET_ATLAS_STATUS_ERROR'     => 'Technical errors',
	'ACP_ASTRONET_ATLAS_STATUS_HIDDEN'    => 'Hidden by the photographer',
	'ACP_ASTRONET_ATLAS_LAST_RUN'         => 'Last run',
	'ACP_ASTRONET_ATLAS_RUN_NOW'          => 'Run now',
	'ACP_ASTRONET_ATLAS_RUN_LOG'          => 'Run log',
]);
