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

	'ASTRONET_ATLAS_HEATMAP'          => 'Heatmap',
	'ASTRONET_ATLAS_HEATMAP_INTRO'    => 'Hele himlen som ét fladt kort. Hvert billedes felt er malet i gennemsigtig rød: ét billede giver en svag rød, og jo flere billeder der overlapper, jo rødere bliver det. Klik et sted for at se det på himmelkortet.',
	'ASTRONET_ATLAS_HEATMAP_CREDIT'   => 'Rektaskension (RA) vandret med 0h til højre, deklination (Dec) lodret. Området under den stiplede linje kommer aldrig over horisonten fra Danmark.',
	'ASTRONET_ATLAS_HEAT_FEW'         => '1 billede',
	'ASTRONET_ATLAS_HEAT_MANY'        => 'Mange billeder',
	'ASTRONET_ATLAS_HEAT_ZOOM_IN'     => 'Zoom ind',
	'ASTRONET_ATLAS_HEAT_ZOOM_OUT'    => 'Zoom ud',
	'ASTRONET_ATLAS_HEAT_RESET'       => 'Vis hele himlen',
	'ASTRONET_ATLAS_HEAT_HINT'        => 'Rul med musehjulet for at zoome, træk for at flytte, og klik for at åbne stedet på himmelkortet.',
	'ASTRONET_ATLAS_HEAT_LAYER'       => 'Heat-lag',
	'ASTRONET_ATLAS_HEAT_LAYER_EXPLAIN' => 'Vis eller skjul det røde heat-lag: jo flere billeder et sted, jo rødere',
	'ASTRONET_ATLAS_CONST'            => 'Stjernebilleder',
	'ASTRONET_ATLAS_CONST_EXPLAIN'    => 'Vis eller skjul stjernebillederne (linjer og navne)',
	'ASTRONET_ATLAS_CONST_LANG'       => 'Sprog for stjernebilledernes navne',
	'ASTRONET_ATLAS_SEARCH'           => 'Søg objekt:',
	'ASTRONET_ATLAS_FILTER'           => 'Fotografer:',
	'ASTRONET_ATLAS_FILTER_PLACEHOLDER' => 'Alle – eller fx Rudi, Anders',
	'ASTRONET_ATLAS_FULLSCREEN'       => 'Fuld skærm',
	'ASTRONET_ATLAS_FULLSCREEN_EXIT'  => 'Luk fuld skærm',
	'ASTRONET_ATLAS_RESET'            => 'Nulstil kort',
	'ASTRONET_ATLAS_RESET_EXPLAIN'    => 'Tilbage til startvisningen og fjern billeder, der er lagt på himlen',
	'ASTRONET_ATLAS_NO_IMAGE'         => 'Billedet findes ikke.',

	'ASTRONET_ATLAS_ABOUT'            => 'Om & credits',
	'ASTRONET_ATLAS_COPYRIGHT'        => '© 2026 Rudi Bjørn Rasmussen',
	'ASTRONET_ATLAS_ABOUT_TITLE'      => 'Om Astronet Atlas',
	'ASTRONET_ATLAS_ABOUT_WHAT'       => 'Hvad er Astronet Atlas?',
	'ASTRONET_ATLAS_ABOUT_WHAT_TEXT'  => 'Astronet Atlas samler medlemmernes egne deepsky-billeder fra forummet <em>Astrofoto › Billeder › Deepsky</em> på ét fælles, interaktivt himmelkort. Hvert billede ligger præcis dér på himlen, hvor det er taget, og hvert objekt får sin egen side med alle medlemmernes billeder af det.',
	'ASTRONET_ATLAS_ABOUT_HOW'        => 'Sådan virker det',
	'ASTRONET_ATLAS_ABOUT_HOW_TEXT'   => 'Når trådstarteren lægger et billede op, enten som vedhæftet fil eller med [img], bliver det automatisk <strong>platesolvet</strong>: Ud fra stjernemønstret regner computeren ud, hvilket stykke himmel billedet viser, hvor stort feltet er, og hvordan det er drejet. Derefter findes galakser, tåger og hobe i feltet. Det hele kører i baggrunden på Astronets egen server. Fotografen kan altid skjule sine billeder i atlasset via objektsiden.',
	'ASTRONET_ATLAS_ABOUT_CREDITS'    => 'Credits og tak',
	'ASTRONET_ATLAS_CREDIT_ASTROMETRY' => '<a href="https://astrometry.net" rel="noopener">astrometry.net</a> af Dustin Lang, David W. Hogg, Keir Mierle, Michael Blanton og Sam Roweis (Lang m.fl. 2010, AJ 139, 1782) – platesolving',
	'ASTRONET_ATLAS_CREDIT_OPENNGC'   => '<a href="https://github.com/mattiaverga/OpenNGC" rel="noopener">OpenNGC</a> af Mattia Verga (CC BY-SA 4.0) – katalog over NGC-, IC- og Messier-objekter',
	'ASTRONET_ATLAS_CREDIT_ALADIN'    => '<a href="https://aladin.cds.unistra.fr/AladinLite/" rel="noopener">Aladin Lite</a> fra CDS, Strasbourg (Boch & Fernique 2014) – det interaktive himmelkort',
	'ASTRONET_ATLAS_CREDIT_DSS'       => 'DSS2 (Digitized Sky Survey, STScI), leveret af CDS – baggrundshimlen',
	'ASTRONET_ATLAS_CREDIT_CONST'     => 'Stjernebilledernes linjer og placering: <a href="https://github.com/ofrohn/d3-celestial" rel="noopener">d3-celestial</a> af Olaf Frohn (BSD-licens). Danske navne: <a href="https://lex.dk/stjernebilleder" rel="noopener">lex.dk</a> (Den Store Danske)',
	'ASTRONET_ATLAS_CREDIT_PHPBB'     => '<a href="https://www.phpbb.com" rel="noopener">phpBB</a> – forumsoftwaren, som Astronet Atlas er en udvidelse til',
	'ASTRONET_ATLAS_CREDIT_MEMBERS'   => 'Astronets medlemmer – alle billederne. Ophavsretten til hvert billede tilhører fotografen.',
	'ASTRONET_ATLAS_ABOUT_VERSION'    => 'Version og licens',
	'ASTRONET_ATLAS_ABOUT_LICENSE'    => 'Udgivet under GNU General Public License v2.',
	'ASTRONET_ATLAS_ABOUT_SOURCE'     => 'Kildekode:',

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
	'ASTRONET_ATLAS_JS_LAYER_HEAT'      => 'Heat-lag',
	'ASTRONET_ATLAS_JS_LAYER_CONST'     => 'Stjernebilleder',
	'ASTRONET_ATLAS_JS_FILTER_SHOWING'  => 'Viser %s af %s billeder',
	'ASTRONET_ATLAS_JS_SEARCH_FOUND'    => '%s – billeder i atlasset: %s',
	'ASTRONET_ATLAS_JS_SEARCH_NOT_IN_ATLAS' => '%s: der er endnu ingen billeder af objektet i atlasset, men kortet viser, hvor det er.',
	'ASTRONET_ATLAS_JS_SEARCH_UNKNOWN'  => 'Kunne ikke finde »%s«. Prøv fx M42, NGC 7000 eller IC 1396.',
	'ASTRONET_ATLAS_JS_SEARCH_EMPTY'    => 'Skriv et objektnavn, fx M42.',
	'ASTRONET_ATLAS_JS_HEAT_ONE'        => '1 billede',
	'ASTRONET_ATLAS_JS_CLOSE'           => 'Luk',
	'ASTRONET_ATLAS_JS_MORE_HERE'       => 'Flere billeder her (%s):',
	'ASTRONET_ATLAS_JS_OBJECT'          => 'Objekt',
	'ASTRONET_ATLAS_JS_HEAT_COUNT'      => 'billeder: %s',
	'ASTRONET_ATLAS_JS_HEAT_HORIZON'    => 'Under denne linje: kommer aldrig over horisonten fra Danmark',
	'ASTRONET_ATLAS_JS_HEAT_CLICK'      => 'klik for at se på kortet',
	'ASTRONET_ATLAS_JS_HEAT_LEGEND'     => '%s billeder oven på hinanden',
]);
