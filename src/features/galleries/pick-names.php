<?php
/**
 * The client's picks as file-name lists that photo editors can search.
 *
 * The staff Selections tab offers one list per editor: Lightroom Classic, Capture One,
 * Photo Mechanic, darktable, ACDSee, Finder, File Explorer, or one name per line. Every
 * list is built here when the page renders; the page script only shows one and copies it.
 * Each format and the research behind it: docs/implementation/pick-filenames/PLAN.md.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A stored gallery file name as the base name an editor knows.
 *
 * Drops the extension (the proof is a JPEG, the original a raw file) and the "-scaled" /
 * "-rotated" suffix WordPress gives large or turned media-library uploads.
 *
 * @param string $filename Stored file name, e.g. "IMG_0001-scaled.jpg".
 * @return string Base name, e.g. "IMG_0001"; empty when there is none.
 */
function mankai_gallery_pick_base_name( $filename ) {
	$name = trim( (string) $filename );
	$name = (string) preg_replace( '/\.[A-Za-z0-9]{1,5}$/', '', $name );
	$name = (string) preg_replace( '/-(?:scaled|rotated)$/', '', $name );
	return trim( $name );
}

/**
 * The picked photos' base names, in gallery order, each name once.
 *
 * @param array<int,array<string,mixed>> $images Picked gallery images (the "filename" key).
 * @return array{names:string[],skipped:int} Names, and how many photos had no stored name.
 */
function mankai_gallery_pick_names( array $images ) {
	$names   = array();
	$seen    = array();
	$skipped = 0;
	foreach ( $images as $img ) {
		$base = mankai_gallery_pick_base_name( is_array( $img ) ? (string) ( $img['filename'] ?? '' ) : '' );
		if ( '' === $base ) {
			++$skipped;
			continue;
		}
		$key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $base, 'UTF-8' ) : strtolower( $base );
		if ( isset( $seen[ $key ] ) ) {
			continue;
		}
		$seen[ $key ] = true;
		$names[]      = $base;
	}
	return array(
		'names'   => $names,
		'skipped' => $skipped,
	);
}

/**
 * Puts back the leading underscore that uploading removed from Adobe RGB camera names.
 *
 * WordPress's sanitize_file_name() trims leading underscores, so Canon's "_MG_1234",
 * Nikon's and Sony's "_DSC1234", Fujifilm's "_DSF1234" and Pentax's "_IGP1234" are stored
 * without them. No camera writes these names without the underscore. Only for editors that
 * match from the start of a name; the ones that match anywhere in a name find either form.
 *
 * @param string $base Base name.
 * @return string
 */
function mankai_gallery_pick_camera_name( $base ) {
	$base = (string) $base;
	return preg_match( '/^(?:MG_|DSC|DSF|IGP)\d{4}(?!\d)/', $base ) ? '_' . $base : $base;
}

/**
 * A Lightroom Classic search term. Lightroom matches part of a file name, extension
 * included, so "Smith-7" would also find "Smith-70"; a trailing dot ("Smith-7.") stops
 * at the extension. Camera names end in four or more digits and don't need it.
 *
 * @param string $base Base name.
 * @return string
 */
function mankai_gallery_pick_lightroom_term( $base ) {
	$base = (string) $base;
	return preg_match( '/(?:^|\D)\d{1,3}$/', $base ) ? $base . '.' : $base;
}

/**
 * Joins terms into searches no longer than a search box allows.
 *
 * @param string[] $terms     Search terms.
 * @param string   $glue      Separator, e.g. " OR ".
 * @param int      $max_chars Longest search (bytes, which is never less than characters).
 * @param int      $max_terms Most terms in one search; 0 for no limit.
 * @return string[] One or more searches.
 */
function mankai_gallery_pick_name_chunks( array $terms, $glue, $max_chars, $max_terms = 0 ) {
	$parts = array();
	$cur   = array();
	$len   = 0;
	foreach ( $terms as $term ) {
		$term = (string) $term;
		$add  = ( $cur ? strlen( $glue ) : 0 ) + strlen( $term );
		if ( $cur && ( $len + $add > $max_chars || ( $max_terms > 0 && count( $cur ) >= $max_terms ) ) ) {
			$parts[] = implode( $glue, $cur );
			$cur     = array();
			$add     = strlen( $term );
			$len     = 0;
		}
		$cur[] = $term;
		$len  += $add;
	}
	if ( $cur ) {
		$parts[] = implode( $glue, $cur );
	}
	return $parts;
}

/**
 * Every editor's list for the given base names.
 *
 * Finder takes about 2,048 characters and File Explorer about 259 in one search, so their
 * lists split into parts. The others take the whole list at once.
 *
 * @param string[] $names Base names from mankai_gallery_pick_names().
 * @return array<string,string[]> Editor key => one or more lists to paste.
 */
function mankai_gallery_pick_name_lists( array $names ) {
	$names  = array_values( array_map( 'strval', $names ) );
	$camera = array_map( 'mankai_gallery_pick_camera_name', $names );
	return array(
		'lightroom'     => array( implode( ', ', array_map( 'mankai_gallery_pick_lightroom_term', $names ) ) ),
		'captureone'    => array( implode( ' ', $camera ) ),
		'photomechanic' => array( implode( ' ', $camera ) ),
		'darktable'     => array( implode( ',', $names ) ),
		'acdsee'        => array( implode( ', ', $names ) ),
		'finder'        => mankai_gallery_pick_name_chunks( $camera, ' OR ', 2000, 90 ),
		'explorer'      => mankai_gallery_pick_name_chunks( $camera, ' OR ', 250 ),
		'plain'         => array( implode( "\n", $camera ) ),
	);
}

/**
 * The editors on offer: what they're called and how to find the photos in each.
 *
 * @return array<string,array{label:string,steps:string[],note:string}>
 */
function mankai_gallery_pick_name_editors() {
	return array(
		'lightroom'     => array(
			'label' => __( 'Lightroom Classic', 'mankai-crm' ),
			'steps' => array(
				__( 'In the Library, select the folder with this shoot.', 'mankai-crm' ),
				__( 'Press \\ to show the Filter bar, then click Text.', 'mankai-crm' ),
				__( 'Choose Filename and Contains (not Contains All), then paste.', 'mankai-crm' ),
				__( 'Select the photos it finds and add them to a collection.', 'mankai-crm' ),
			),
			'note'  => __( 'The cloud version of Lightroom can’t search a list of names. Use Lightroom Classic, Finder or File Explorer.', 'mankai-crm' ),
		),
		'captureone'    => array(
			'label' => __( 'Capture One', 'mankai-crm' ),
			'steps' => array(
				__( 'Open the folder with this shoot, or All Images.', 'mankai-crm' ),
				__( 'Choose Select › Select By › Filename List.', 'mankai-crm' ),
				__( 'Paste, set the delimiter to Space, tick Ignore file extension, and confirm.', 'mankai-crm' ),
			),
			'note'  => '',
		),
		'photomechanic' => array(
			'label' => __( 'Photo Mechanic', 'mankai-crm' ),
			'steps' => array(
				__( 'Open the contact sheet with this shoot.', 'mankai-crm' ),
				__( 'Choose Edit › Find and paste.', 'mankai-crm' ),
				__( 'Choose Any of the words, search Filenames, and run the search.', 'mankai-crm' ),
			),
			'note'  => '',
		),
		'darktable'     => array(
			'label' => __( 'darktable', 'mankai-crm' ),
			'steps' => array(
				__( 'In the lighttable, open the collections module.', 'mankai-crm' ),
				__( 'Set a rule to filename and paste.', 'mankai-crm' ),
			),
			'note'  => '',
		),
		'acdsee'        => array(
			'label' => __( 'ACDSee Photo Studio', 'mankai-crm' ),
			'steps' => array(
				__( 'Open the folder with this shoot in Manage mode.', 'mankai-crm' ),
				__( 'Set Quick Search to Contains Any and paste.', 'mankai-crm' ),
			),
			'note'  => '',
		),
		'finder'        => array(
			'label' => __( 'Finder (Mac)', 'mankai-crm' ),
			'steps' => array(
				__( 'Open the folder with your original files.', 'mankai-crm' ),
				__( 'Click the search field, paste and press Return.', 'mankai-crm' ),
				__( 'Click the folder’s name above the results, not This Mac.', 'mankai-crm' ),
				__( 'Select the photos it finds and drag them into a new folder for your editor.', 'mankai-crm' ),
			),
			'note'  => __( 'A long list is split into parts. Search one part at a time.', 'mankai-crm' ),
		),
		'explorer'      => array(
			'label' => __( 'File Explorer (Windows)', 'mankai-crm' ),
			'steps' => array(
				__( 'Open the folder with your original files.', 'mankai-crm' ),
				__( 'Click the search box, paste and press Enter.', 'mankai-crm' ),
				__( 'Select the photos it finds (Ctrl+A) and copy them into a new folder for your editor.', 'mankai-crm' ),
			),
			'note'  => __( 'The search box holds about 250 characters, so a long list is split into parts. Search one part at a time.', 'mankai-crm' ),
		),
		'plain'         => array(
			'label' => __( 'Plain list, one per line', 'mankai-crm' ),
			'steps' => array(),
			'note'  => __( 'For any other app, or to send with an editing request.', 'mankai-crm' ),
		),
	);
}
