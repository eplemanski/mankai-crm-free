<?php
/**
 * Resource `website-analytics`: Website analytics (route `website-analytics`, src/features/website-analytics/) as
 * data.
 *
 * `deck` answers the page's whole walk-through for a range, built by the function the PHP page prints from
 * (mankai_portal_analytics_deck(): Koko Analytics' numbers, read in this request through Koko's own REST routes,
 * with the CRM's leads, quotes and bookings; or the slide that offers Koko when it is not running). `strings` has
 * the screen's own words. Reads only: the PDF report and the CSV stay links to their handler (report.php).
 *
 * Every operation is for staff (mankai_app_is_staff(), the `manage_options` the page and its handlers ask).
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/deck.php';

/**
 * Permission for every operation here: staff.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_analytics_may_view( array $args ) {
	unset( $args );
	return mankai_app_is_staff();
}

/**
 * `deck`: the walk-through for a range (`range`: 7, 30 or 365; anything else is the page's 30 days).
 *
 * @param array<string,mixed> $args `range`.
 * @return array<string,mixed>
 */
function mankai_app_analytics_op_deck( array $args ) {
	$days = mankai_portal_analytics_requested_days( (int) ( $args['range'] ?? 30 ) );
	return mankai_app_ok( mankai_app_shape_deck( mankai_portal_analytics_deck( $days ) ) );
}

/**
 * `strings`: the screen's words.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_analytics_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok( mankai_app_deck_strings(), array( 'writes' => mankai_app_resource_writes( 'website-analytics' ) ) );
}
