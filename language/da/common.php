<?php
/**
 * Astronet Atlas – dansk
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
	'ASTRONET_ATLAS'                  => 'Astronet Atlas',
	'ASTRONET_ATLAS_INTRO'            => 'Medlemmernes egne deepsky-billeder, platesolvet og lagt på himlen præcis dér, hvor de er taget. Zoom ind, klik på et billede, eller vælg et objekt.',
	'ASTRONET_ATLAS_TONIGHT'          => 'Oppe i aften',
	'ASTRONET_ATLAS_TONIGHT_EXPLAIN'  => 'Fotograferede objekter, der står mindst 25° over horisonten kl. 23.',
	'ASTRONET_ATLAS_TOP'              => 'Mest fotograferet',
	'ASTRONET_ATLAS_CREDIT'           => 'Platesolving: astrometry.net · Himmelkort: Aladin Lite (CDS, Strasbourg) · Baggrund: DSS2',
	'ASTRONET_ATLAS_BACK'             => 'Tilbage til kortet',
	'ASTRONET_ATLAS_AKA'              => 'Også kendt som',
	'ASTRONET_ATLAS_POSITION'         => 'Position (J2000)',
	'ASTRONET_ATLAS_TONIGHT_ALT_LABEL' => 'Højde i aften',
	'ASTRONET_ATLAS_IMAGES'           => 'Medlemmernes billeder',
	'ASTRONET_ATLAS_TOGGLE_LABELS'    => 'Vis objektnavne',
	'ASTRONET_ATLAS_MAIN'             => 'Hovedobjekt',
	'ASTRONET_ATLAS_IN_FIELD'         => 'I feltet',
	'ASTRONET_ATLAS_HIDDEN_BADGE'     => 'Skjult i atlasset',
	'ASTRONET_ATLAS_HIDE'             => 'Skjul mit billede i atlasset',
	'ASTRONET_ATLAS_SHOW'             => 'Vis mit billede i atlasset igen',
	'ASTRONET_ATLAS_NO_OBJECT'        => 'Der er endnu ingen billeder af dette objekt i atlasset.',
	'ASTRONET_ATLAS_OBJECT_STATS'     => '%1$s af %2$s',
	'ASTRONET_ATLAS_N_IMAGES'         => [
		1 => '%d billede',
		2 => '%d billeder',
	],
	'ASTRONET_ATLAS_N_PHOTOGRAPHERS'  => [
		1 => '%d fotograf',
		2 => '%d fotografer',
	],
	'ASTRONET_ATLAS_PIXSCALE'         => '%s″/pixel',
	'ASTRONET_ATLAS_FOV_ARCMIN'       => '%d′ × %d′',
	'ASTRONET_ATLAS_FOV_DEG'          => '%s° × %s°',
	'ASTRONET_ATLAS_DECIMAL'          => ',',

	// Tekster til JavaScript
	'ASTRONET_ATLAS_JS_BY'              => 'af',
	'ASTRONET_ATLAS_JS_THREAD'          => 'Se tråden',
	'ASTRONET_ATLAS_JS_SHOW_ON_SKY'     => 'Læg billedet på himlen',
	'ASTRONET_ATLAS_JS_LAYER_IMAGES'    => 'Astronet-billeder',
	'ASTRONET_ATLAS_JS_LAYER_OBJECTS'   => 'Objekter',
	'ASTRONET_ATLAS_JS_LAYER_FOOTPRINTS' => 'Billedrammer',
	'ASTRONET_ATLAS_JS_STATS_JS'        => 'Billeder: %s · Objekter: %s · Fotografer: %s',
	'ASTRONET_ATLAS_JS_NONE_TONIGHT'    => 'Ingen fotograferede objekter står højt i aften.',
	'ASTRONET_ATLAS_JS_IMAGES_SHORT'    => '(%s)',
	'ASTRONET_ATLAS_JS_ALTITUDE'        => '%s° over horisonten kl. 23',
	'ASTRONET_ATLAS_JS_TONIGHT_ALT'     => '(%s°, %s stk.)',
	'ASTRONET_ATLAS_JS_LOAD_ERROR'      => 'Himmelkortet kunne ikke indlæses. Prøv at genindlæse siden.',
]);
