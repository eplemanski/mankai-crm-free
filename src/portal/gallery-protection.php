<?php
/**
 * Photo protection on client pages that show gallery photos: the two switches under
 * Settings > Galleries > Image protection, and the protect script and stylesheet
 * (assets/js/portal-gallery-protect.js, assets/css/portal-gallery-protect.css) for the gallery,
 * its password screen, the session page's photo strip and the old gallery list.
 *
 * Nothing in a browser can stop a determined person: screenshots, a phone camera, the browser's
 * own menus and its network tools all still work. This raises the bar for casual copying. It
 * never blocks staff (they get a short note instead) or anything the photographer allows:
 * downloads, print orders, favourites, picks and sharing. Loaded by unified-gallery.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether gallery image protection is on site-wide ("Right-click protection"; on unless turned off).
 *
 * @return bool
 */
function mankai_portal_gallery_global_protection_enabled() {
	$foundation = get_option( 'mankai_portal_foundation', array() );
	return ! ( is_array( $foundation ) && isset( $foundation['gallery_global_protection'] ) && '0' === (string) $foundation['gallery_global_protection'] );
}

/**
 * Whether "Inspect protection" is on too: the save, view-source and developer-tools shortcuts and
 * the screenshot key. On unless turned off, and only with the main switch.
 *
 * @return bool
 */
function mankai_portal_gallery_inspect_protection_enabled() {
	if ( ! mankai_portal_gallery_global_protection_enabled() ) {
		return false;
	}
	$foundation = get_option( 'mankai_portal_foundation', array() );
	return ! ( is_array( $foundation ) && isset( $foundation['gallery_devtools_protection'] ) && '0' === (string) $foundation['gallery_devtools_protection'] );
}

/**
 * How a gallery's photos are protected for whoever is looking: 'on' blocks casual saving, 'staff'
 * means protection is on but the viewer is staff (nothing blocked, a note says what clients get),
 * '' means it is off (the gallery's own switch or the site switch).
 *
 * @param array<string,mixed> $gallery Gallery record (mankai_portal_get_gallery()).
 * @return string on|staff|''
 */
function mankai_portal_gallery_protection_for_viewer( $gallery ) {
	if ( ! is_array( $gallery ) || empty( $gallery['protection_enabled'] ?? true ) || ! mankai_portal_gallery_global_protection_enabled() ) {
		return '';
	}
	$user_id = (int) get_current_user_id();
	return $user_id && function_exists( 'mankai_portal_gallery_user_is_staff' ) && mankai_portal_gallery_user_is_staff( $user_id ) ? 'staff' : 'on';
}

/**
 * Protection for a gallery's photos shown on another client page (a cover, the session page's
 * strip): the mode for the markup, with the protect script loaded when there are photos to
 * protect. The page itself isn't the gallery, so its keys and printing stay as they are; only
 * the photos are guarded (and left out of a printout).
 *
 * @param array<string,mixed> $gallery    Gallery record.
 * @param bool                $has_photos Whether the page shows any of its photos.
 * @return string on|staff|''
 */
function mankai_portal_gallery_protect_photos( $gallery, $has_photos ) {
	$mode = mankai_portal_gallery_protection_for_viewer( $gallery );
	if ( $has_photos ) {
		mankai_portal_gallery_protect_enqueue( $mode, false, false );
	}
	return $mode;
}

/**
 * The attribute that marks a protected photo area for the protect script and stylesheet.
 *
 * @param string $mode From mankai_portal_gallery_protection_for_viewer().
 * @return string ' data-cp-protect="on|staff"', or '' when off.
 */
function mankai_portal_gallery_protect_attr( $mode ) {
	return in_array( $mode, array( 'on', 'staff' ), true ) ? ' data-cp-protect="' . esc_attr( $mode ) . '"' : '';
}

/**
 * The line a printout shows instead of the photos.
 *
 * @return string HTML.
 */
function mankai_portal_gallery_protect_print_note() {
	return '<div class="cp-gv-no-print">' . esc_html__( 'These photos belong to your photographer, so this page doesn’t print them.', 'mankai-crm' ) . '</div>';
}

/**
 * Loads the protect script and stylesheet on this page (once), with their settings and words.
 *
 * @param string $mode     From mankai_portal_gallery_protection_for_viewer(); nothing loads when off.
 * @param bool   $download Whether this viewer may download the photos (the notice points there).
 * @param bool   $keys     Whether the page is the gallery itself: then printing and, with Inspect
 *                         protection, the save/source/developer-tools and screenshot keys are
 *                         guarded too. False on pages that only show a few of its photos.
 * @return void
 */
function mankai_portal_gallery_protect_enqueue( $mode, $download = false, $keys = true ) {
	static $loaded = false;
	if ( $loaded || ! in_array( $mode, array( 'on', 'staff' ), true ) || ! defined( 'MANKAI_PORTAL_URL' ) ) {
		return;
	}
	$loaded = true;
	$base   = trailingslashit( MANKAI_PORTAL_URL );
	$ver    = static function ( $rel ) {
		return function_exists( 'mankai_portal_get_asset_version' ) ? mankai_portal_get_asset_version( $rel, MANKAI_PORTAL_VERSION ) : MANKAI_PORTAL_VERSION;
	};
	wp_enqueue_style( 'mankai-portal-gallery-protect', $base . 'assets/css/portal-gallery-protect.css', array(), $ver( 'assets/css/portal-gallery-protect.css' ) );
	wp_enqueue_script( 'mankai-portal-gallery-protect', $base . 'assets/js/portal-gallery-protect.js', array(), $ver( 'assets/js/portal-gallery-protect.js' ), true );
	$config = array(
		'mode'     => $mode,
		'keys'     => 'on' === $mode && $keys,
		'inspect'  => 'on' === $mode && $keys && mankai_portal_gallery_inspect_protection_enabled(),
		'download' => (bool) $download,
		'i18n'     => mankai_portal_gallery_protect_i18n(),
	);
	wp_add_inline_script( 'mankai-portal-gallery-protect', 'window.mankaiGalleryProtect = ' . wp_json_encode( $config ) . ';', 'before' );
}

/**
 * The protect script's words: why something was stopped, in plain words.
 *
 * @return array<string,string>
 */
function mankai_portal_gallery_protect_i18n() {
	return array(
		'saveTitle'    => __( 'These photos are protected', 'mankai-crm' ),
		'saveText'     => __( 'They belong to your photographer, so saving and copying them is turned off here.', 'mankai-crm' ),
		'downloadText' => __( 'Use the Download button to save your full-size photos.', 'mankai-crm' ),
		'shotTitle'    => __( 'Screenshots aren’t allowed', 'mankai-crm' ),
		'shotText'     => __( 'These photos belong to your photographer. Please ask them if you’d like copies.', 'mankai-crm' ),
		'inspectTitle' => __( 'This gallery is protected', 'mankai-crm' ),
		'inspectText'  => __( 'Saving the page and the browser’s developer tools are turned off here to keep your photographer’s photos safe.', 'mankai-crm' ),
		'printTitle'   => __( 'Printing is turned off', 'mankai-crm' ),
		'printText'    => __( 'These photos belong to your photographer, so this page doesn’t print them.', 'mankai-crm' ),
		'staffTitle'   => __( 'Photo protection is on', 'mankai-crm' ),
		'staffText'    => __( 'Your clients can’t right-click, drag or save these photos. You’re staff, so nothing is blocked for you.', 'mankai-crm' ),
		'close'        => __( 'Close', 'mankai-crm' ),
	);
}
