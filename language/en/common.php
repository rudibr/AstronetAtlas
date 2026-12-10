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

	'ASTRONET_ATLAS_HEATMAP'          => 'Heatmap',
	'ASTRONET_ATLAS_HEATMAP_INTRO'    => 'The whole sky as one flat map. Each image’s field is painted in transparent red: one image gives a faint red, and the more images overlap, the redder it gets. Click anywhere to see it on the sky map.',
	'ASTRONET_ATLAS_HEATMAP_CREDIT'   => 'Right ascension (RA) horizontally with 0h on the right, declination (Dec) vertically. The area below the dashed line never rises above the horizon from Denmark.',
	'ASTRONET_ATLAS_HEAT_FEW'         => '1 image',
	'ASTRONET_ATLAS_HEAT_MANY'        => 'Many images',
	'ASTRONET_ATLAS_HEAT_ZOOM_IN'     => 'Zoom in',
	'ASTRONET_ATLAS_HEAT_ZOOM_OUT'    => 'Zoom out',
	'ASTRONET_ATLAS_HEAT_RESET'       => 'Show the whole sky',
	'ASTRONET_ATLAS_HEAT_HINT'        => 'Scroll to zoom, drag to move, and click to open the spot on the sky map.',
	'ASTRONET_ATLAS_HEAT_LAYER'       => 'Heat layer',
	'ASTRONET_ATLAS_HEAT_LAYER_EXPLAIN' => 'Show or hide the red heat layer: the more images in a spot, the redder',
	'ASTRONET_ATLAS_CONST'            => 'Constellations',
	'ASTRONET_ATLAS_CONST_EXPLAIN'    => 'Show or hide the constellations (lines and names)',
	'ASTRONET_ATLAS_CONST_LANG'       => 'Language for the constellation names',
	'ASTRONET_ATLAS_SEARCH'           => 'Find object:',
	'ASTRONET_ATLAS_FILTER'           => 'Photographers:',
	'ASTRONET_ATLAS_FILTER_PLACEHOLDER' => 'All – or e.g. Rudi, Anders',
	'ASTRONET_ATLAS_FULLSCREEN'       => 'Full screen',
	'ASTRONET_ATLAS_FULLSCREEN_EXIT'  => 'Exit full screen',
	'ASTRONET_ATLAS_RESET'            => 'Reset map',
	'ASTRONET_ATLAS_RESET_EXPLAIN'    => 'Back to the start view and remove images placed on the sky',
	'ASTRONET_ATLAS_NO_IMAGE'         => 'The image does not exist.',

	'ASTRONET_ATLAS_ABOUT'            => 'About & credits',
	'ASTRONET_ATLAS_COPYRIGHT'        => '© 2026 Rudi Bjørn Rasmussen',
	'ASTRONET_ATLAS_ABOUT_TITLE'      => 'About Astronet Atlas',
	'ASTRONET_ATLAS_ABOUT_WHAT'       => 'What is Astronet Atlas?',
	'ASTRONET_ATLAS_ABOUT_WHAT_TEXT'  => 'Astronet Atlas gathers our members’ own deep-sky images from the forum <em>Astrofoto › Billeder › Deepsky</em> on one shared, interactive sky map. Each image sits exactly where on the sky it was taken, and each object gets its own page with all members’ images of it.',
	'ASTRONET_ATLAS_ABOUT_HOW'        => 'How it works',
	'ASTRONET_ATLAS_ABOUT_HOW_TEXT'   => 'When the topic starter posts an image, either as an attachment or with [img], it is automatically <strong>plate-solved</strong>: from the star pattern the computer works out which part of the sky the image shows, how large the field is and how it is rotated. The galaxies, nebulae and clusters in the field are then identified. Everything runs in the background on Astronet’s own server. Photographers can always hide their images from the atlas on the object page.',
	'ASTRONET_ATLAS_ABOUT_CREDITS'    => 'Credits and thanks',
	'ASTRONET_ATLAS_CREDIT_ASTROMETRY' => '<a href="https://astrometry.net" rel="noopener">astrometry.net</a> by Dustin Lang, David W. Hogg, Keir Mierle, Michael Blanton and Sam Roweis (Lang et al. 2010, AJ 139, 1782) – plate solving',
	'ASTRONET_ATLAS_CREDIT_OPENNGC'   => '<a href="https://github.com/mattiaverga/OpenNGC" rel="noopener">OpenNGC</a> by Mattia Verga (CC BY-SA 4.0) – catalogue of NGC, IC and Messier objects',
	'ASTRONET_ATLAS_CREDIT_ALADIN'    => '<a href="https://aladin.cds.unistra.fr/AladinLite/" rel="noopener">Aladin Lite</a> by CDS, Strasbourg (Boch & Fernique 2014) – the interactive sky map',
	'ASTRONET_ATLAS_CREDIT_DSS'       => 'DSS2 (Digitized Sky Survey, STScI), served by CDS – the background sky',
	'ASTRONET_ATLAS_CREDIT_CONST'     => 'Constellation lines and positions: <a href="https://github.com/ofrohn/d3-celestial" rel="noopener">d3-celestial</a> by Olaf Frohn (BSD licence). Danish names: <a href="https://lex.dk/stjernebilleder" rel="noopener">lex.dk</a> (Den Store Danske)',
	'ASTRONET_ATLAS_CREDIT_PHPBB'     => '<a href="https://www.phpbb.com" rel="noopener">phpBB</a> – the forum software Astronet Atlas extends',
	'ASTRONET_ATLAS_CREDIT_MEMBERS'   => 'Astronet’s members – all the images. Copyright of each image belongs to its photographer.',
	'ASTRONET_ATLAS_ABOUT_VERSION'    => 'Version and licence',
	'ASTRONET_ATLAS_ABOUT_LICENSE'    => 'Released under the GNU General Public License v2.',
	'ASTRONET_ATLAS_ABOUT_SOURCE'     => 'Source code:',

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
	'ASTRONET_ATLAS_JS_LAYER_HEAT'      => 'Heat layer',
	'ASTRONET_ATLAS_JS_LAYER_CONST'     => 'Constellations',
	'ASTRONET_ATLAS_JS_FILTER_SHOWING'  => 'Showing %s of %s images',
	'ASTRONET_ATLAS_JS_SEARCH_FOUND'    => '%s – images in the atlas: %s',
	'ASTRONET_ATLAS_JS_SEARCH_NOT_IN_ATLAS' => '%s: there are no images of this object in the atlas yet, but the map shows where it is.',
	'ASTRONET_ATLAS_JS_SEARCH_UNKNOWN'  => 'Could not find “%s”. Try e.g. M42, NGC 7000 or IC 1396.',
	'ASTRONET_ATLAS_JS_SEARCH_EMPTY'    => 'Type an object name, e.g. M42.',
	'ASTRONET_ATLAS_JS_HEAT_ONE'        => '1 image',
	'ASTRONET_ATLAS_JS_CLOSE'           => 'Close',
	'ASTRONET_ATLAS_JS_MORE_HERE'       => 'More images here (%s):',
	'ASTRONET_ATLAS_JS_OBJECT'          => 'Object',
	'ASTRONET_ATLAS_JS_HEAT_COUNT'      => 'images: %s',
	'ASTRONET_ATLAS_JS_HEAT_HORIZON'    => 'Below this line: never rises above the horizon from Denmark',
	'ASTRONET_ATLAS_JS_HEAT_CLICK'      => 'click to see it on the map',
	'ASTRONET_ATLAS_JS_HEAT_LEGEND'     => '%s overlapping images',
]);
