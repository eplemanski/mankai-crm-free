<?php
/**
 * A session staff create carries its type's price and deposit, as a booked one does.
 *
 * A client booking writes the session's value from its type (portal/booking-submit-session.php,
 * mankai_bf_submit_session_package_meta()): the type's price as the session total, its deposit at booking and
 * retainer, how it is paid, and the tax rate when the type is taxed. The New session wizard and the add-session
 * form wrote none of it, so a "Family Mini Session" ($180, $50 deposit) made by staff said "No session value yet",
 * the Overview counted it as $0 booked, and Money > Invoices listed it as a $0 invoice already "Paid".
 *
 * This writes the same fields, the way a booking with no add-ons and no coupon does, right after staff create the
 * session (before its confirmation email and the contract it sends, which quote the price). A value the form gave,
 * a session billed in phases (its type's phases are applied by type-addons.php), a type with no price and every
 * other source (a booking, a quote) are left as they are.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The money fields a booking writes for a type, without add-ons or a coupon.
 *
 * @param array<string,mixed> $type  Session type row.
 * @param float               $price The type's price.
 * @return array<string,mixed> Stored meta key => value.
 */
function mankai_portal_session_type_price_meta( array $type, $price ) {
	$deposit = function_exists( 'mankai_portal_session_type_get_deposit_at_booking' ) ? (float) mankai_portal_session_type_get_deposit_at_booking( $type ) : (float) ( $type['retainer_amount'] ?? 0 );
	$mode    = function_exists( 'mankai_portal_session_type_get_booking_payment_mode' ) ? (string) mankai_portal_session_type_get_booking_payment_mode( $type ) : 'retainer';
	return array(
		'mankai_total_amount'         => round( (float) $price, 2 ),
		'mankai_booking_payment_mode' => $mode,
		'mankai_deposit_at_booking'   => $deposit < 0 ? '-1' : (string) round( $deposit, 2 ),
		'mankai_retainer_amount'      => 'pay_in_full' === $mode ? 0 : round( max( 0.0, $deposit ), 2 ),
	);
}

/**
 * Give a session staff just created its type's price and deposit.
 *
 * @param int    $session_id Session post ID.
 * @param string $source     Who created it (mankai_portal_session_created): calendar_quick is the New session wizard, admin the add-session form.
 * @return bool Whether a value was written.
 */
function mankai_portal_session_apply_type_price( $session_id, $source = '' ) {
	$session_id = absint( $session_id );
	if ( ! in_array( sanitize_key( (string) $source ), array( 'calendar_quick', 'admin' ), true ) || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) ) {
		return false;
	}
	if ( '' !== trim( (string) get_post_meta( $session_id, 'mankai_total_amount', true ) ) || 'milestones' === (string) get_post_meta( $session_id, 'mankai_project_billing_mode', true ) ) {
		return false;
	}
	$key  = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_type', true ) );
	$type = ( '' !== $key && function_exists( 'mankai_portal_get_session_type_by_key' ) ) ? mankai_portal_get_session_type_by_key( $key ) : null;
	if ( ! is_array( $type ) || ( function_exists( 'mankai_portal_session_type_uses_phase_billing' ) && mankai_portal_session_type_uses_phase_billing( $type ) ) ) {
		return false;
	}
	$price = function_exists( 'mankai_portal_to_float' ) ? (float) mankai_portal_to_float( $type['base_price'] ?? 0 ) : (float) ( $type['base_price'] ?? 0 );
	if ( $price <= 0 ) {
		return false;
	}
	foreach ( mankai_portal_session_type_price_meta( $type, $price ) as $meta_key => $value ) {
		update_post_meta( $session_id, $meta_key, $value );
	}
	if ( '' === (string) get_post_meta( $session_id, 'mankai_currency', true ) && function_exists( 'mankai_portal_get_default_currency' ) ) {
		update_post_meta( $session_id, 'mankai_currency', mankai_portal_get_default_currency() );
	}
	if ( function_exists( 'mankai_portal_snapshot_tax_rate_on_save' ) && function_exists( 'mankai_portal_session_type_taxes_enabled' ) && mankai_portal_session_type_taxes_enabled( $key ) ) {
		mankai_portal_snapshot_tax_rate_on_save( $session_id );
	}
	if ( function_exists( 'mankai_portal_invalidate_ledger_cache' ) ) {
		mankai_portal_invalidate_ledger_cache( $session_id );
	}
	return true;
}

// Before everything else that runs on a new session: its confirmation email (25) and the contract its type sends (30) quote the price.
add_action( 'mankai_portal_session_created', 'mankai_portal_session_apply_type_price', 5, 2 );
