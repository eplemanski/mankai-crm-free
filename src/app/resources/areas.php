<?php
/**
 * The `areas` resource: `remember`, which keeps the page the browser just drew in place as the person's last page
 * in its area (src/shell/area-memory.php registers the resource and does the keeping; a page load keeps its page
 * there too).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Permission: staff (mankai_app_is_staff(), who may manage the site). The app door checks the same before any
 * operation; this one checks it itself, so no other door can reach it with less.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_areas_may_remember( array $args ) {
	unset( $args );
	return mankai_app_is_staff();
}

/**
 * Remember a page: `route` and its query `args`. A page that may not be kept (outside the route map, an address, a
 * nonce, too many or too long arguments) answers `invalid` and nothing is written.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return array<string,mixed> mankai_app_ok( { area, saved } ) or the refusal.
 */
function mankai_app_areas_op_remember( array $args ) {
	$kept = mankai_admin_portal_area_remember( get_current_user_id(), (string) ( $args['route'] ?? '' ), $args['args'] ?? array() );
	if ( null === $kept ) {
		return mankai_app_fail( 'invalid', __( 'This page is not one to remember.', 'mankai-crm' ) );
	}
	return mankai_app_ok( $kept );
}
