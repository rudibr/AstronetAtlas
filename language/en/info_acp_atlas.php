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
	'ACP_ASTRONET_ATLAS_EXPLAIN'          => 'Astronet Atlas sends the topic starter’s own images from the Deep Sky forum to astrometry.net for plate solving (nova.astrometry.net or your own server) and gathers them on a shared sky map. The work is done by phpBB’s built-in cron in small steps while the board has visitors, so no server cron jobs are needed.',
	'ACP_ASTRONET_ATLAS_PRIVACY'          => 'Images are uploaded to nova.astrometry.net as private (not publicly visible, no commercial use). Some details of a solve, such as the job log, can still be seen by anyone who knows the job id. Consider telling members about the atlas. Each photographer can hide their own images on the object page.',
	'ACP_ASTRONET_ATLAS_ENABLED'          => 'Enable plate solving',
	'ACP_ASTRONET_ATLAS_ENABLED_EXPLAIN'  => 'When disabled, the map still shows images that have already been solved, but no new images are sent.',
	'ACP_ASTRONET_ATLAS_LINKS_ENABLED'    => 'Also fetch linked images ([img])',
	'ACP_ASTRONET_ATLAS_LINKS_ENABLED_EXPLAIN' => 'Images the topic starter has linked with [img] (e.g. from Dropbox) are downloaded, given a thumbnail and solved. Dropbox and Google Drive share links are rewritten to direct links automatically.',
	'ACP_ASTRONET_ATLAS_API_URL'          => 'Solver server',
	'ACP_ASTRONET_ATLAS_API_URL_EXPLAIN'  => 'Address of the astrometry.net server. The default is https://nova.astrometry.net. If you run your own installation, enter its address, e.g. http://203.0.113.10 or https://solver.astronet.dk.',
	'ACP_ASTRONET_ATLAS_URL_INVALID'      => 'The solver server address must start with http:// or https:// and may only contain a host name, optionally a port and a path.',
	'ACP_ASTRONET_ATLAS_PRIVACY_OWN'      => 'Images are sent to your own solver server at %s. If the address uses http:// instead of https://, images and the API key are sent unencrypted.',
	'ACP_ASTRONET_ATLAS_API_KEY'          => 'API key',
	'ACP_ASTRONET_ATLAS_API_KEY_EXPLAIN'  => 'Find the key under “API” when logged in to the solver server (nova.astrometry.net or your own). Leave empty to keep the saved key.',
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
	'ACP_ASTRONET_ATLAS_STATUS_SUBMITTED' => 'Sent, waiting for the solver',
	'ACP_ASTRONET_ATLAS_STATUS_SOLVED'    => 'Solved',
	'ACP_ASTRONET_ATLAS_STATUS_FAILED'    => 'Could not be solved',
	'ACP_ASTRONET_ATLAS_STATUS_ERROR'     => 'Technical errors',
	'ACP_ASTRONET_ATLAS_STATUS_HIDDEN'    => 'Hidden by the photographer',
	'ACP_ASTRONET_ATLAS_STATUS_LINKS_WAITING' => 'Linked images waiting to be downloaded',
	'ACP_ASTRONET_ATLAS_STATUS_LINKS_FAILED'  => 'Linked images that could not be downloaded',
	'ACP_ASTRONET_ATLAS_LAST_RUN'         => 'Last run',
	'ACP_ASTRONET_ATLAS_RUN_NOW'          => 'Run now',
	'ACP_ASTRONET_ATLAS_RUN_LOG'          => 'Run log',
]);
