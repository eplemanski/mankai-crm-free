<?php
/**
 * The hourly slot: `mankai_api_hourly`, the one timer an add-on puts its hourly work on. It runs on Mankai's own hourly
 * tick (`mankai_portal_automation_cron`, scheduled in src/features/workflows/engine.php), after Mankai's own work there,
 * so an add-on adds no timer of its own and stops when Mankai is switched off. With nobody listening it costs one
 * has_action() and reads nothing.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The priority the slot runs at on Mankai's tick: after Mankai's own work there (10 to 47).
 *
 * @return int
 */
function mankai_api_hourly_priority() {
	return 50;
}

/**
 * Mankai's hourly tick ran its own work: let add-ons run theirs (the `mankai_api_hourly` action, no arguments). Nothing
 * is read or fired when no add-on listens.
 *
 * @return void
 */
function mankai_api_hourly_tick() {
	if ( ! has_action( 'mankai_api_hourly' ) ) {
		return;
	}
	/**
	 * Mankai's hourly tick, after Mankai's own work: an add-on's hourly work goes here (src/api/slots.php).
	 */
	do_action( 'mankai_api_hourly' );
}
