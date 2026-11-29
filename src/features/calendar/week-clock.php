<?php
/**
 * The staff calendar's week and clock: the day a week starts on and whether times print on a 24-hour clock.
 *
 * In the site's own language both stay exactly as the calendar has always had them (weeks start on Sunday, times on a
 * 12-hour clock with AM and PM, whatever WordPress's "Week starts on" says). In any other staff language the week starts on
 * that language's day and times use that language's clock (src/shared/date-locale.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The day the staff calendar's week starts on.
 *
 * @return int 0 (Sunday) to 6 (Saturday): Sunday in the site's language, the language's own day otherwise.
 */
function mankai_cal_week_start() {
	if ( ! function_exists( 'mankai_portal_client_language_is_site_language' ) || mankai_portal_client_language_is_site_language() || ! function_exists( 'mankai_portal_week_start' ) ) {
		return 0;
	}
	return mankai_portal_week_start();
}

/**
 * Whether the staff calendar's times are written on a 24-hour clock: only in a language other than the site's whose
 * clock has no AM and PM.
 *
 * @return bool
 */
function mankai_cal_clock_is_24_hour() {
	if ( ! function_exists( 'mankai_portal_client_language_is_site_language' ) || mankai_portal_client_language_is_site_language() || ! function_exists( 'mankai_portal_script_time_format' ) ) {
		return false;
	}
	return false === strpos( (string) mankai_portal_script_time_format(), 'A' ) && false === strpos( (string) mankai_portal_script_time_format(), 'a' );
}
