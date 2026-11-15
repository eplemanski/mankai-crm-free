<?php
/**
 * An accepted quote becomes a session: exactly once, billing what the quote
 * showed.
 *
 * The session's `total_amount` is the quote's subtotal after its discount,
 * before tax; the ledger adds the session's tax on top
 * (mankai_portal_calc_entity_base_package_sales_tax()), which is the same tax the
 * quote showed (totals.php). The deposit becomes the session's retainer, and
 * the chosen lines its `mankai_session_pricing_lines`.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Atomic conversion claim (PAY-007, invariant I9): at most one request can be
 * converting a quote at any time, cross-request safe with or without a
 * persistent object cache. TTL'd so an abandoned claim (process death) never
 * blocks a quote permanently.
 *
 * @param int $quote_id Quote post ID.
 * @return bool True when this request holds the claim.
 */
function mankai_quote_acquire_convert_claim( $quote_id ) {
	$quote_id = absint( $quote_id );
	if ( ! $quote_id ) {
		return false;
	}
	if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() && function_exists( 'wp_cache_add' ) ) {
		return (bool) wp_cache_add( (string) $quote_id, 1, 'mankai_quote_convert', 60 );
	}
	$opt = 'mankai_quote_convert_claim_' . $quote_id;
	if ( add_option( $opt, time(), '', false ) ) {
		return true;
	}
	$ts = (int) get_option( $opt, 0 );
	if ( $ts && ( time() - $ts ) > 120 ) {
		delete_option( $opt );
		return (bool) add_option( $opt, time(), '', false );
	}
	return false;
}

/**
 * Release the conversion claim.
 *
 * @param int $quote_id Quote post ID (same as acquire).
 * @return void
 */
function mankai_quote_release_convert_claim( $quote_id ) {
	$quote_id = absint( $quote_id );
	if ( ! $quote_id ) {
		return;
	}
	if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() && function_exists( 'wp_cache_delete' ) ) {
		wp_cache_delete( (string) $quote_id, 'mankai_quote_convert' );
		return;
	}
	delete_option( 'mankai_quote_convert_claim_' . $quote_id );
}

/**
 * The session for a quote: the one it already became, or a new one.
 *
 * @param int $quote_id Quote post ID.
 * @return int Session post ID (0 on failure).
 */
function mankai_quote_convert_to_entity( $quote_id ) {
	$quote_id = absint( $quote_id );
	$quote    = mankai_quote_get( $quote_id );
	if ( ! $quote ) {
		return 0;
	}

	// Fast path: conversion already ran (idempotent replay).
	$existing_entity = absint( get_post_meta( $quote_id, 'mankai_converted_to', true ) );
	if ( $existing_entity && get_post( $existing_entity ) ) {
		return $existing_entity;
	}

	// Exactly-once (invariant I9): claim atomically, then RE-READ converted_to
	// under the claim. Two parallel conversions (double-click, concurrent
	// staff + client approval, replayed request) can never both create.
	if ( ! mankai_quote_acquire_convert_claim( $quote_id ) ) {
		// A parallel request is converting right now; report its result if it
		// finished, otherwise fail closed (caller surfaces a retry message).
		usleep( 250000 );
		$parallel_entity = absint( get_post_meta( $quote_id, 'mankai_converted_to', true ) );
		return ( $parallel_entity && get_post( $parallel_entity ) ) ? $parallel_entity : 0;
	}

	try {
		$existing_entity = absint( get_post_meta( $quote_id, 'mankai_converted_to', true ) );
		if ( $existing_entity && get_post( $existing_entity ) ) {
			return $existing_entity;
		}
		return mankai_quote_convert_to_entity_unlocked( $quote_id, $quote );
	} finally {
		mankai_quote_release_convert_claim( $quote_id );
	}
}

/**
 * Inner conversion body. Must only run while holding the conversion claim.
 *
 * @param int                 $quote_id Quote post ID.
 * @param array<string,mixed> $quote    Quote row from mankai_quote_get().
 * @return int Session post ID (0 on failure).
 */
function mankai_quote_convert_to_entity_unlocked( $quote_id, array $quote ) {
	$totals    = mankai_quote_totals( $quote );
	$entity_id = mankai_quote_create_session(
		(string) ( $quote['title'] ?? '' ),
		absint( $quote['client_user_id'] ?? 0 ),
		$totals['base'],
		mankai_quote_currency( $quote ),
		(string) ( $quote['notes'] ?? '' ),
		array(
			'session_type'     => $quote['session_type'] ?? '',
			'session_date'     => $quote['session_date'] ?? '',
			'session_time'     => $quote['session_time'] ?? '',
			'session_duration' => absint( $quote['session_duration'] ?? 0 ),
			'session_location' => $quote['session_location'] ?? '',
			'retainer_amount'  => $totals['deposit'],
			'pricing_lines'    => mankai_quote_lines_to_session_pricing_rows( $totals['lines'] ),
			'taxed'            => (float) $totals['tax_rate'] > 0,
		)
	);

	if ( $entity_id ) {
		update_post_meta( $quote_id, 'mankai_converted_to', $entity_id );
		update_post_meta( $entity_id, '_mankai_source_quote_id', $quote_id );
	}

	return $entity_id;
}

/**
 * Create the booked session a quote became.
 *
 * @param string              $title    Session title (the quote's).
 * @param int                 $user_id  Client user ID.
 * @param float               $total    Pre-tax package total (`total_amount`).
 * @param string              $currency ISO currency code.
 * @param string              $notes    Notes to the client.
 * @param array<string,mixed> $extra    session_type, session_date, session_time, session_duration,
 *                                      session_location, retainer_amount (pre-tax), pricing_lines, taxed
 *                                      (whether the quote added sales tax).
 * @return int Session post ID (0 on failure).
 */
function mankai_quote_create_session( $title, $user_id, $total, $currency, $notes, $extra = array() ) {
	$title   = sanitize_text_field( (string) $title );
	$post_id = wp_insert_post(
		array(
			'post_type'   => MANKAI_PORTAL_SESSION_CPT,
			'post_title'  => wp_slash( '' !== $title ? $title : __( 'Untitled', 'mankai-crm' ) ),
			'post_status' => 'publish',
		)
	);

	if ( is_wp_error( $post_id ) || ! $post_id ) {
		return 0;
	}

	// The client accepted the quote's price and deposit, so the session bills exactly that as one balance. A type
	// with phase billing must not lay its own phase amounts over it (type-addons.php applies a type's phases only
	// to a session that has no billing mode yet); staff can still split the quoted total into phases afterwards.
	$meta = array(
		'client_user_id'          => absint( $user_id ),
		'session_status'          => 'booked',
		'total_amount'            => mankai_quote_round_money( (float) $total ),
		'currency'                => (string) $currency,
		'session_notes'           => sanitize_textarea_field( (string) $notes ),
		'mankai_project_billing_mode' => 'pay_in_full',
	);

	$optional = array(
		'session_type'     => sanitize_key( (string) ( $extra['session_type'] ?? '' ) ),
		'session_date'     => sanitize_text_field( (string) ( $extra['session_date'] ?? '' ) ),
		'session_time'     => sanitize_text_field( (string) ( $extra['session_time'] ?? '' ) ),
		'session_duration' => absint( $extra['session_duration'] ?? 0 ),
		'session_location' => sanitize_text_field( (string) ( $extra['session_location'] ?? '' ) ),
		'retainer_amount'  => mankai_quote_round_money( (float) ( $extra['retainer_amount'] ?? 0 ) ),
	);
	foreach ( $optional as $key => $value ) {
		if ( ! empty( $value ) ) {
			$meta[ $key ] = $value;
		}
	}
	if ( ! empty( $extra['pricing_lines'] ) && is_array( $extra['pricing_lines'] ) ) {
		$meta['mankai_session_pricing_lines'] = $extra['pricing_lines'];
	}
	// Taxed exactly as the quote was, with or without a session type (sales-tax.php reads this switch on a session before
	// its type's rule), so the invoice it becomes totals what the client accepted.
	$meta[ defined( 'MANKAI_PORTAL_INVOICE_TAXES_ENABLED_META_KEY' ) ? MANKAI_PORTAL_INVOICE_TAXES_ENABLED_META_KEY : 'mankai_invoice_taxes_enabled' ] = empty( $extra['taxed'] ) ? 0 : 1;
	$meta['session_code'] = 'SES-' . wp_date( 'Y' ) . '-' . str_pad( (string) $post_id, 3, '0', STR_PAD_LEFT );

	// Two sessions never share a time: when the quote's time was taken while it waited, the session is made with no
	// date and time, and its page tells staff why it needs one (sessions/schedule-guard-saves.php).
	$slot_held = mankai_portal_session_slot_begin_or_unschedule( $meta );
	foreach ( $meta as $key => $value ) {
		update_post_meta( $post_id, mankai_portal_meta_key( $key ), wp_slash( $value ) );
	}
	mankai_portal_session_slot_end( $slot_held );
	if ( ! empty( $extra['taxed'] ) ) {
		mankai_portal_snapshot_tax_rate_on_save( $post_id ); // The rate the client accepted, kept as a booking keeps its rate.
	}

	// Same copy a staff-added session gets. No-ops when a questionnaire or answers are already stored.
	if ( function_exists( 'mankai_portal_session_sync_questionnaire_form_from_type' ) ) {
		mankai_portal_session_sync_questionnaire_form_from_type( $post_id );
	}

	do_action( 'mankai_portal_session_created', $post_id, 'quote' );

	return $post_id;
}
