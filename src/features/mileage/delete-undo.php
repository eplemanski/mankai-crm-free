<?php
/**
 * Deleting a mileage trip, and taking it back (src/shared/undo-delete.php).
 *
 * A trip is moved to the WordPress trash, which keeps its post and every field of it (date, places,
 * distance, rate, notes, session link) exactly as they were; the log, the yearly totals, the CSV and the Money
 * review read live trips only. Undo is WordPress's untrash with the status the trip had, then the trips cache
 * is read again, so the deduction comes back unchanged. It is tax money, so Undo needs what the delete
 * needed: the finances permission.
 *
 * Loaded from storage.php (every request).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_undo_kinds', 'mankai_portal_mileage_undo_kinds' );

/**
 * Add the trip kind to the kinds Undo can restore.
 *
 * @param array<string,array<string,mixed>> $kinds Registered kinds.
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_mileage_undo_kinds( $kinds ) {
	$kinds['trip'] = mankai_undo_post_kind(
		array(
			'post_types' => array( MANKAI_PORTAL_TRIP_CPT ),
			'can'        => static function () {
				return mankai_portal_mileage_can_manage();
			},
			'after'      => 'mankai_portal_mileage_undo_after',
			'message'    => __( 'Trip restored.', 'mankai-crm' ),
		)
	);
	return $kinds;
}

/**
 * After a trip is back: the log, the totals and the Money review read the trips again.
 *
 * @return void
 */
function mankai_portal_mileage_undo_after() {
	mankai_portal_mileage_all_trips( true );
}

/**
 * Offer Undo for trips just deleted.
 *
 * @param int[] $trip_ids Trips moved to the trash by this request.
 * @return array{token:string,label:string,seconds:int}|null
 */
function mankai_portal_mileage_undo_offer( array $trip_ids ) {
	/* translators: toast after a trip is deleted. */
	return mankai_undo_register_trashed_posts( 'trip', $trip_ids, __( 'Trip deleted', 'mankai-crm' ) );
}
