<?php
/**
 * System Health: the row for the browser-drawn screens, with the link that switches them off or on for the site
 * (src/app/site-switch.php holds the switch and its admin-post handler).
 *
 * @package Mankai\SystemHealth
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The row: "on" or "off", and what that means in plain words. Nothing here is a problem, so the status is always OK.
 *
 * @return array{id:string,label:string,status:string,value:string,detail:string,group:string}|null Null when the app code is not loaded.
 */
function mankai_portal_health_check_app_screens() {
	if ( ! function_exists( 'mankai_app_site_switch_row' ) ) {
		return null;
	}
	return mankai_portal_health_check(
		'app_screens',
		__( 'Browser-drawn screens', 'mankai-crm' ),
		'assets',
		static function () {
			$row = mankai_app_site_switch_row();
			return array( MANKAI_HEALTH_OK, $row['value'], $row['detail'] );
		}
	);
}

/**
 * The link under a row that has one (the Turn off / Turn on of the browser-drawn screens), as the page and the screen
 * print it.
 *
 * @param string $check_id Check id.
 * @return array{label:string,url:string}|null
 */
function mankai_portal_health_row_link( $check_id ) {
	if ( 'app_screens' !== $check_id || ! function_exists( 'mankai_app_site_switch_row' ) ) {
		return null;
	}
	return mankai_app_site_switch_row()['link'];
}
