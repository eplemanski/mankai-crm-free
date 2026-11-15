<?php
/**
 * Files: the addresses of the page Files replaced (a two-pane page of folders) go to the screens that draw them.
 *
 * `folder=g-3785` on the bare route, on `studio-storage/browse` or on any other address under the route that no screen
 * takes is that folder's files: the Folders screen's own address, `studio-storage/folders&folder=g-3785`. `browse`
 * without a folder is the Folders screen; any other unknown address under the route is the home, as the page showed.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_init', 'mankai_app_old_link_files', 6 );

/**
 * Where an old Files address goes.
 *
 * @param string $route The route asked for (`studio-storage`, `studio-storage/browse`, ...).
 * @return array{0:string,1:array<string,string>}|null The route and query to go to; null when the route's own screen takes the address.
 */
function mankai_app_old_link_files_target( $route ) {
	$parts = explode( '/', $route );
	if ( 'studio-storage' !== $parts[0] || count( $parts ) > 2 ) {
		return null;
	}
	$view = $parts[1] ?? '';
	if ( in_array( $view, array( 'folders', 'all', 'clean' ), true ) ) {
		return null; // The screens of their own.
	}
	$has_folder = mankai_request_has_get( 'folder' );
	if ( $has_folder || 'browse' === $view ) {
		return array( 'studio-storage/folders', mankai_app_old_link_carry( array( 'in', 'folder', 'order', 'dir', 'cp_files_page', 'view', 'q' ) ) );
	}
	return '' === $view ? null : array( 'studio-storage', array() );
}

/**
 * Early action: the old Files addresses go to the screen that draws them.
 *
 * @return void
 */
function mankai_app_old_link_files() {
	$route = mankai_app_old_link_route();
	if ( 'studio-storage' !== explode( '/', $route )[0] ) {
		return;
	}
	$target = mankai_app_old_link_files_target( $route );
	if ( null !== $target && mankai_app_old_link_goes_to( $target[0] ) ) {
		mankai_app_old_link_go( $target[0], $target[1] );
	}
}
