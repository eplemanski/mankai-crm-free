<?php
/**
 * Resource `money-review`: Money review (route `money-review`, src/features/money-review/) as data.
 *
 * `deck` answers the page's whole walk-through for a range, built by the function the PHP page prints from
 * (mankai_portal_money_review_deck(), which reads the ledger through mankai_portal_money_review_summary(): the
 * income rule is that summary's, not this file's). `strings` has the screen's own words. Reads only: the three
 * PDFs and the CSV stay links to their handler (reports.php), sent with their nonces in the deck.
 *
 * Every operation is for someone who may see the studio's money (staff who pass mankai_portal_money_review_can_view(),
 * the finance check the page and its handlers ask); anyone else is refused with `forbidden`.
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
 * Permission for every operation here: staff who may see the studio's money.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_money_review_may_view( array $args ) {
	unset( $args );
	return mankai_app_is_staff() && mankai_portal_money_review_can_view();
}

/**
 * `deck`: the walk-through for a range (`range`: 30, 90 or 365; anything else is the page's 12 months).
 *
 * @param array<string,mixed> $args `range`.
 * @return array<string,mixed>
 */
function mankai_app_money_review_op_deck( array $args ) {
	$days = mankai_portal_money_review_requested_days( (int) ( $args['range'] ?? 0 ) );
	return mankai_app_ok( mankai_app_shape_deck( mankai_portal_money_review_deck( $days ) ) );
}

/**
 * `strings`: the screen's words.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_money_review_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok( mankai_app_deck_strings(), array( 'writes' => mankai_app_resource_writes( 'money-review' ) ) );
}
