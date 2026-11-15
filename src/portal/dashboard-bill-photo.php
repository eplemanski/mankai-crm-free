<?php
/**
 * The photo behind the client Overview's quote and invoice slides.
 *
 * Every quote and invoice slide shows one bundled landscape: a real photograph, never people.
 * Until that file is in the plugin, the slides keep their old photo: the session type's, then
 * the sample photo. Split out of dashboard-home.php, which is over the size limit.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_HOME_BILL_PHOTO' ) ) {
	// The landscape, relative to the plugin folder. It must be a real photograph whose license
	// allows bundling it in the plugin (public domain or CC0).
	define( 'MANKAI_PORTAL_HOME_BILL_PHOTO', 'assets/img/portal/slide-landscape.jpg' );
}

/**
 * URL of the bundled landscape, or '' while that file is not in the plugin.
 *
 * @return string
 */
function mankai_portal_home_bill_photo_url() {
	$rel = ltrim( str_replace( '\\', '/', (string) MANKAI_PORTAL_HOME_BILL_PHOTO ), '/' );
	if ( '' === $rel || ! is_file( dirname( __DIR__, 2 ) . '/' . $rel ) ) {
		return '';
	}
	return mankai_portal_home_asset_url( $rel );
}

/**
 * Local photo for a quote or invoice slide (never a remote URL).
 *
 * @return string
 */
function mankai_portal_home_bill_fallback_cover_url() {
	$url = mankai_portal_home_bill_photo_url();
	return '' !== $url ? $url : mankai_portal_home_asset_url( 'assets/img/wm-sample-photo.jpg' );
}

/**
 * Cover for a quote or invoice slide: the bundled landscape. Until it ships: the session's
 * photo, then the session type's, then the sample photo.
 *
 * @param int    $session_id Optional session.
 * @param string $type_key   Optional session type key (quotes).
 * @return string
 */
function mankai_portal_home_bill_cover_url( $session_id = 0, $type_key = '' ) {
	$url = mankai_portal_home_bill_photo_url();
	if ( '' !== $url ) {
		return $url;
	}
	$session_id = absint( $session_id );
	$type       = $type_key ? mankai_portal_home_session_type_row( $type_key ) : array();
	if ( $session_id ) {
		$url = mankai_portal_home_session_cover_url( $session_id, $type );
		if ( '' !== $url ) {
			return $url;
		}
	}
	if ( ! empty( $type['image'] ) ) {
		return (string) $type['image'];
	}
	return mankai_portal_home_bill_fallback_cover_url();
}
