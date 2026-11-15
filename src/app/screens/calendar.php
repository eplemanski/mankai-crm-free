<?php
/**
 * The calendar screen: `route=calendar` hosted as it is. The calendar already draws itself in the browser with its
 * own scripts (assets/js/cp-cal-page.js and the files it needs); the browser-drawn app puts the markup PHP prints
 * for it in the page, starts those scripts on it (assets/js/cp-cal-page-host.js) and stops them when the person goes
 * to another screen. Its requests stay its own admin-ajax actions, each with its nonce and permission check
 * (src/features/calendar/domain.php); the nonce is refreshed through Heartbeat (../../features/calendar/nonce-refresh.php).
 *
 * The `calendar` resource (../resources/calendar.php): `page` (read) answers the command bar, the page markup and
 * the script's data, from the functions the PHP page prints them with; `view` (write) remembers the Month, Day or
 * List view a person picks, as list-memory.js does on a page loaded on the Calendar.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The request readers (unslashed and cleaned where they are read).
require_once dirname( __DIR__, 2 ) . '/core/request-input.php';

add_filter( 'mankai_app_screens', 'mankai_app_screen_calendar' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_calendar' );

/**
 * The calendar screen. Its scripts load where it is drawn: on its page load, or fetched on an in-place arrival (src/app/screen-scripts.php).
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_calendar( $screens ) {
	$screens             = is_array( $screens ) ? $screens : array();
	$screens['calendar'] = array(
		'chunk'   => 'calendar',
		'scripts' => array( 'calendar' ),
		'early'   => false,
		'first'   => array(
			array(
				'id'       => 'page',
				'resource' => 'calendar',
				'op'       => 'page',
			),
		),
	);
	return $screens;
}

/**
 * The `calendar` resource.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_calendar( $resources ) {
	$resources             = is_array( $resources ) ? $resources : array();
	$resources['calendar'] = array(
		'file' => dirname( __DIR__ ) . '/resources/calendar.php',
		'ops'  => array(
			'page' => array(
				'callback'   => 'mankai_app_calendar_op_page',
				'permission' => 'mankai_app_calendar_may_use',
				// The day decides the view the page opens on; the page's script reads the rest of the address itself.
				'args'       => array( 'cp_cal_day' => 'text' ),
			),
			'view' => array(
				'callback'   => 'mankai_app_calendar_op_view',
				'permission' => 'mankai_app_calendar_may_use',
				'write'      => true,
				'args'       => array( 'view' => 'key' ),
			),
		),
	);
	return $resources;
}

/**
 * Loads the Calendar's scripts on an app page load (src/app/screen-data.php, the `calendar` reused script): the
 * files the PHP page prints before its script, the script itself without its data, and the command bar's script.
 *
 * @return void
 */
function mankai_app_calendar_enqueue_scripts() {
	require_once dirname( __DIR__, 2 ) . '/features/calendar/calendar-page-script-data.php';
	mankai_cal_enqueue_app_scripts();
}
