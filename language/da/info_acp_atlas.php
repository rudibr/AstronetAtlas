<?php
/**
 * Astronet Atlas – dansk (administrationskontrolpanel)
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
	'ACP_ASTRONET_ATLAS_SETTINGS'         => 'Indstillinger',
	'ACP_ASTRONET_ATLAS_EXPLAIN'          => 'Astronet Atlas sender trådstarterens egne billeder fra Deepsky-forummet til astrometry.net til platesolving (nova.astrometry.net eller jeres egen server) og samler dem på et fælles himmelkort. Arbejdet køres af phpBB’s indbyggede cron i små bidder, når der er besøgende på forummet, så der skal ikke sættes cronjobs op på serveren.',
	'ACP_ASTRONET_ATLAS_PRIVACY'          => 'Billederne uploades til nova.astrometry.net som private (ikke offentligt synlige, ingen kommerciel brug). Nogle oplysninger om et solve, fx jobloggen, kan dog ses af alle, der kender job-id’et. Fortæl gerne medlemmerne om atlasset. Hver fotograf kan selv skjule sine billeder på objektsiden.',
	'ACP_ASTRONET_ATLAS_ENABLED'          => 'Aktivér platesolving',
	'ACP_ASTRONET_ATLAS_ENABLED_EXPLAIN'  => 'Når den er slået fra, vises kortet stadig med de billeder, der allerede er solvet, men der sendes ikke nye billeder afsted.',
	'ACP_ASTRONET_ATLAS_LINKS_ENABLED'    => 'Hent også linkede billeder ([img])',
	'ACP_ASTRONET_ATLAS_LINKS_ENABLED_EXPLAIN' => 'Billeder, som trådstarteren har linket med [img] (fx fra Dropbox), bliver hentet, får en miniature og bliver solvet. Dropbox- og Google Drive-delingslinks omskrives automatisk til direkte links.',
	'ACP_ASTRONET_ATLAS_API_URL'          => 'Solver-server',
	'ACP_ASTRONET_ATLAS_API_URL_EXPLAIN'  => 'Adressen på astrometry.net-serveren. Standard er https://nova.astrometry.net. Har I jeres egen installation, så skriv dens adresse, fx http://203.0.113.10 eller https://solver.astronet.dk.',
	'ACP_ASTRONET_ATLAS_URL_INVALID'      => 'Solver-serverens adresse skal starte med http:// eller https:// og må kun indeholde et værtsnavn, evt. port og sti.',
	'ACP_ASTRONET_ATLAS_PRIVACY_OWN'      => 'Billederne sendes til jeres egen solver-server på %s. Bruger adressen http:// i stedet for https://, sendes billeder og API-nøgle ukrypteret.',
	'ACP_ASTRONET_ATLAS_API_KEY'          => 'API-nøgle',
	'ACP_ASTRONET_ATLAS_API_KEY_EXPLAIN'  => 'Find nøglen under “API”, når du er logget ind på solver-serveren (nova.astrometry.net eller jeres egen). Lad feltet stå tomt for at beholde den gemte nøgle.',
	'ACP_ASTRONET_ATLAS_KEY_SAVED'        => 'Nøgle gemt',
	'ACP_ASTRONET_ATLAS_NEED_KEY'         => 'Indtast en API-nøgle, før platesolving kan aktiveres.',
	'ACP_ASTRONET_ATLAS_FORUM_ID'         => 'Forum-id for Deepsky',
	'ACP_ASTRONET_ATLAS_FORUM_ID_EXPLAIN' => 'Kun billeder fra dette forum kommer med i atlasset (Astrofoto › Billeder › Deepsky er 80).',
	'ACP_ASTRONET_ATLAS_INTERVAL'         => 'Interval mellem kørsler',
	'ACP_ASTRONET_ATLAS_INTERVAL_EXPLAIN' => 'Hver kørsel tjekker op til 5 indsendte billeder og sender op til 2 nye afsted.',
	'ACP_ASTRONET_ATLAS_SECONDS'          => 'sekunder',
	'ACP_ASTRONET_ATLAS_LOCATION'         => 'Observationssted for “Oppe i aften”',
	'ACP_ASTRONET_ATLAS_LOCATION_EXPLAIN' => 'Bredde- og længdegrad i decimalgrader med punktum. Standard er midt i Danmark.',
	'ACP_ASTRONET_ATLAS_LAT_UNIT'         => '°N',
	'ACP_ASTRONET_ATLAS_LON_UNIT'         => '°Ø',
	'ACP_ASTRONET_ATLAS_STATUS'           => 'Status',
	'ACP_ASTRONET_ATLAS_STATUS_WAITING'   => 'Venter på at blive sendt',
	'ACP_ASTRONET_ATLAS_STATUS_SUBMITTED' => 'Sendt, venter på svar fra solveren',
	'ACP_ASTRONET_ATLAS_STATUS_SOLVED'    => 'Solvet',
	'ACP_ASTRONET_ATLAS_STATUS_FAILED'    => 'Kunne ikke solves',
	'ACP_ASTRONET_ATLAS_STATUS_ERROR'     => 'Tekniske fejl',
	'ACP_ASTRONET_ATLAS_STATUS_HIDDEN'    => 'Skjult af fotografen',
	'ACP_ASTRONET_ATLAS_STATUS_LINKS_WAITING' => 'Linkede billeder, der venter på at blive hentet',
	'ACP_ASTRONET_ATLAS_STATUS_LINKS_FAILED'  => 'Linkede billeder, der ikke kunne hentes',
	'ACP_ASTRONET_ATLAS_LAST_RUN'         => 'Sidste kørsel',
	'ACP_ASTRONET_ATLAS_RUN_NOW'          => 'Kør nu',
	'ACP_ASTRONET_ATLAS_RUN_LOG'          => 'Log fra kørslen',
]);
