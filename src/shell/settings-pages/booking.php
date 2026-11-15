<?php
/**
 * Settings > Booking: Availability and Golden hour (the Booking page is booking-page.php).
 *
 * The group's slug is still `calendar` (old links land on its first page).
 * Availability is a second window onto the calendar's one weekly schedule and
 * saves through the calendar's own endpoint; Golden hour posts its own form
 * to the calendar's settings handler.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings > Booking > Availability: the calendar's weekly hours (booking-nodes.php builds the page).
 *
 * A second window onto the ONE weekly-availability record, never a copy:
 * it reads mankai_cal_get_availability( false ) (the seven rows, not the cached
 * copy) and saves through admin-ajax action `mankai_cal_save_availability`, the
 * same endpoint the Calendar page and the phone sheet use, so the two pages
 * cannot disagree. Blocked dates and one-off changes stay on the calendar.
 *
 * @return void
 */
function mankai_admin_portal_render_settings_cal_availability() {
	mankai_settings_print( mankai_admin_portal_settings_cal_availability_nodes() );
	if ( function_exists( 'mankai_cal_get_availability' ) ) {
		mankai_admin_portal_settings_print_availability_script();
	}
}

/**
 * Settings > Booking > Golden hour: the home location sun times fall back to (booking-nodes.php builds the page).
 *
 * Posts to admin-post action mankai_cal_save_calendar_settings (the calendar's own handler).
 *
 * @return void
 */
function mankai_admin_portal_settings_render_golden_hour() {
	mankai_settings_print(
		mankai_admin_portal_settings_golden_hour_nodes(
			array(
				'nonce'   => wp_create_nonce( 'mankai_cal_save_calendar_settings' ),
				'referer' => wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- printed escaped as an attribute value, as wp_referer_field() does.
			)
		)
	);
}
