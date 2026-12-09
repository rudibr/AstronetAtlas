<?php
/**
 * Astronet Atlas – English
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
	'ASTRONET_ATLAS_INTRO'            => 'Our members’ own deep-sky images, plate-solved and placed on the sky exactly where they were taken. Zoom in, click an image, or pick an object.',
	'ASTRONET_ATLAS_TONIGHT'          => 'Up tonight',
	'ASTRONET_ATLAS_TONIGHT_EXPLAIN'  => 'Photographed objects at least 25° above the horizon at 23:00.',
	'ASTRONET_ATLAS_TOP'              => 'Most photographed',
	'ASTRONET_ATLAS_CREDIT'           => 'Plate solving: astrometry.net · Sky map: Aladin Lite (CDS, Strasbourg) · Background: DSS2',
	'ASTRONET_ATLAS_BACK'             => 'Back to the map',
	'ASTRONET_ATLAS_AKA'              => 'Also known as',
	'ASTRONET_ATLAS_POSITION'         => 'Position (J2000)',
	'ASTRONET_ATLAS_TONIGHT_ALT_LABEL' => 'Altitude tonight',
	'ASTRONET_ATLAS_IMAGES'           => 'Members’ images',
	'ASTRONET_ATLAS_TOGGLE_LABELS'    => 'Show object names',
	'ASTRONET_ATLAS_MAIN'             => 'Main object',
	'ASTRONET_ATLAS_IN_FIELD'         => 'In the field',
	'ASTRONET_ATLAS_HIDDEN_BADGE'     => 'Hidden from the atlas',
	'ASTRONET_ATLAS_HIDE'             => 'Hide my image from the atlas',
	'ASTRONET_ATLAS_SHOW'             => 'Show my image in the atlas again',
	'ASTRONET_ATLAS_NO_OBJECT'        => 'There are no images of this object in the atlas yet.',
	'ASTRONET_ATLAS_OBJECT_STATS'     => '%1$s by %2$s',
	'ASTRONET_ATLAS_N_IMAGES'         => [
		1 => '%d image',
		2 => '%d images',
	],
	'ASTRONET_ATLAS_N_PHOTOGRAPHERS'  => [
		1 => '%d photographer',
		2 => '%d photographers',
	],
	'ASTRONET_ATLAS_PIXSCALE'         => '%s″/pixel',
	'ASTRONET_ATLAS_FOV_ARCMIN'       => '%d′ × %d′',
	'ASTRONET_ATLAS_FOV_DEG'          => '%s° × %s°',
	'ASTRONET_ATLAS_DECIMAL'          => '.',

	// Strings for JavaScript
	'ASTRONET_ATLAS_JS_BY'              => 'by',
	'ASTRONET_ATLAS_JS_THREAD'          => 'View thread',
	'ASTRONET_ATLAS_JS_SHOW_ON_SKY'     => 'Place image on the sky',
	'ASTRONET_ATLAS_JS_LAYER_IMAGES'    => 'Astronet images',
	'ASTRONET_ATLAS_JS_LAYER_OBJECTS'   => 'Objects',
	'ASTRONET_ATLAS_JS_LAYER_FOOTPRINTS' => 'Image frames',
	'ASTRONET_ATLAS_JS_STATS_JS'        => 'Images: %s · Objects: %s · Photographers: %s',
	'ASTRONET_ATLAS_JS_NONE_TONIGHT'    => 'No photographed objects are high in the sky tonight.',
	'ASTRONET_ATLAS_JS_IMAGES_SHORT'    => '(%s)',
	'ASTRONET_ATLAS_JS_ALTITUDE'        => '%s° above the horizon at 23:00',
	'ASTRONET_ATLAS_JS_TONIGHT_ALT'     => '(%s°, %s images)',
	'ASTRONET_ATLAS_JS_LOAD_ERROR'      => 'The sky map could not be loaded. Please try reloading the page.',
]);
