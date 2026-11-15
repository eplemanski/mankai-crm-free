<?php
/**
 * When the deploy file scan is due.
 *
 * The scan stats every runtime plugin file (about 2,600), so it is kept off most requests:
 * only a Mankai staff screen can start it, and it runs at most once an hour. The cheap
 * main-file build stamp (init:2) still catches a full upload on the very next request.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the deep deploy scan may run now, and if so, books the next window.
 *
 * @param int $now Current Unix time.
 * @return bool True when this request should run the scan.
 */
function mankai_portal_deep_detect_is_due( $now ) {
	$page = mankai_request_get_key( 'page' );
	if ( 'mankai' !== $page ) {
		return false;
	}

	$next = (int) get_option( 'mankai_portal_deep_scan_next', 0 );
	if ( $now < $next ) {
		return false;
	}

	update_option( 'mankai_portal_deep_scan_next', $now + HOUR_IN_SECONDS, false );
	return true;
}
