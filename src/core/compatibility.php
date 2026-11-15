<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One-time: session retainer payments were stored with applies_to_project_balance = 0, so the ledger
 * (mankai_portal_calc_paid_to_date) ignored them and invoices showed $0 paid. New bookings use 1.
 * This upgrades historical payment rows linked to session CPTs and resyncs paid_amount meta.
 */
function mankai_portal_migrate_session_retainer_ledger_flags_v26() {
	if ( get_option( 'mankai_portal_retainer_ledger_v26' ) ) {
		return;
	}
	// admin_init also runs during admin-ajax.php (booking, payments, etc.). Never run heavy migration there.
	if ( wp_doing_ajax() ) {
		return;
	}
	if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
		return;
	}

	$ids = get_posts(
		array(
			'post_type'      => MANKAI_PORTAL_PAYMENT_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'   => 'mankai_payment_type',
					'value' => 'retainer',
				),
				array(
					'key'   => 'mankai_applies_to_project_balance',
					'value' => '0',
				),
			),
		)
	);

	$affected_sessions = array();
	foreach ( $ids as $pid ) {
		$pid = absint( $pid );
		$eid = absint( get_post_meta( $pid, 'mankai_project_id', true ) );
		if ( ! $eid || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $eid ) ) {
			continue;
		}
		update_post_meta( $pid, 'mankai_applies_to_project_balance', 1 );
		$affected_sessions[] = $eid;
	}

	foreach ( array_unique( array_map( 'absint', $affected_sessions ) ) as $sid ) {
		if ( function_exists( 'mankai_portal_invalidate_ledger_cache' ) ) {
			mankai_portal_invalidate_ledger_cache( $sid );
		}
		if ( function_exists( 'mankai_portal_sync_paid_amount_meta_for_entity' ) ) {
			mankai_portal_sync_paid_amount_meta_for_entity( $sid );
		}
	}

	update_option( 'mankai_portal_retainer_ledger_v26', 1, false );
}

add_action( 'admin_init', 'mankai_portal_migrate_session_retainer_ledger_flags_v26', 30 );
