<?php
/**
 * Resource `calendar`: the Calendar (route `calendar`, src/features/calendar/calendar-page.php) hosted as it is.
 *
 * `page` answers what the PHP page prints for the calendar, from the same functions: the command bar as the shell
 * puts it in the content area (mankai_admin_portal_ensure_unified_chrome_html()), without the script the PHP page
 * prints inside it (the screen binds the bar with that script itself); the markup of `#cp-cal-app`; and the data the
 * PHP page gives its script as window.mankaiCalPage (mankai_cal_page_script_data()). The two pieces of markup are
 * refused like any server-made pane that would hold code (mankai_app_pane_html()). `view` remembers the view a person
 * picks, in the cookie list-memory.js writes on a page loaded on the Calendar.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The page's own functions are loaded on a Calendar page load; a visit in place asks through admin-ajax.php.
if ( function_exists( 'mankai_portal_lazy_require' ) ) {
	mankai_portal_lazy_require( 'features/calendar/calendar-page.php' );
}

/**
 * Permission for every operation here: the Calendar page's and its handlers' (manage_options).
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_calendar_may_use( array $args ) {
	unset( $args );
	return mankai_app_is_staff();
}

/**
 * The page: its command bar, its markup and its script's data, for the address the visit is for.
 *
 * @param array<string,mixed> $args `cp_cal_day` (the day decides the view the page opens on; the script reads the rest
 *                                  of the address itself).
 * @return array<string,mixed> mankai_app_ok( { bar, body, script } ) or `server` when the markup cannot be hosted
 *                              (mankai_app_pane_html() answers { html, scripts }, or null when it refuses).
 */
function mankai_app_calendar_op_page( array $args ) {
	$get = array();
	if ( '' !== (string) ( $args['cp_cal_day'] ?? '' ) ) {
		$get['cp_cal_day'] = (string) $args['cp_cal_day'];
	}
	$ctx = mankai_cal_page_context( mankai_cal_page_view( $get ) );
	// The page is its own document: its New session dialog prints even when the shell printed its copy in this request.
	$ctx['own_document'] = true;
	$bar                 = mankai_app_pane_html(
		static function () {
			ob_start();
			mankai_cal_echo_command_bar( false );
			echo mankai_admin_portal_ensure_unified_chrome_html( (string) ob_get_clean(), 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the bar's markup, escaped where it is printed.
		}
	);
	$body                = mankai_app_pane_html(
		static function () use ( $ctx ) {
			mankai_cal_echo_page_markup( $ctx );
		}
	);
	if ( null === $bar || null === $body ) {
		return mankai_app_fail( 'server' );
	}
	return mankai_app_ok(
		array(
			// The markup only: the scripts it queues are the calendar's own, loaded where the screen is drawn (screen-scripts.php).
			'bar'    => $bar['html'],
			'body'   => $body['html'],
			'script' => mankai_cal_page_script_data( $ctx ),
		)
	);
}

/**
 * Remember the view a person picked (Month, Day or List), as list-memory.js does on a page loaded on the Calendar.
 *
 * @param array<string,mixed> $args `view`: month, day or list.
 * @return array<string,mixed> mankai_app_ok( { view } ) or `invalid`.
 */
function mankai_app_calendar_op_view( array $args ) {
	$view = (string) ( $args['view'] ?? '' );
	if ( ! in_array( $view, array( 'month', 'day', 'list' ), true ) ) {
		return mankai_app_fail( 'invalid', '', array( 'view' => __( 'Choose Month, Day or List.', 'mankai-crm' ) ) );
	}
	if ( function_exists( 'mankai_admin_portal_list_memory_saved' ) ) {
		$saved             = mankai_admin_portal_list_memory_saved();
		$saved['calendar'] = $view;
		mankai_admin_portal_list_memory_set_cookie( MANKAI_ADMIN_PORTAL_LIST_MEMORY_COOKIE, (string) wp_json_encode( $saved ), time() + YEAR_IN_SECONDS );
	}
	return mankai_app_ok( array( 'view' => $view ) );
}
