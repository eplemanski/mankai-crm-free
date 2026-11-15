<?php
/**
 * Appointment fee target after the appointments fold.
 *
 * Fees stay the existing object: meta `mankai_appointment_fee_amount` and line
 * id `appointment_session`. Policy key
 * `invoicing.appointment_fee_line_mode` is unchanged (both|session_only|none).
 * Migrated consults resolve to the session with `migrated_from_lead_id`.
 * Does not use portal_mode. Does not invent a new fee object.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalize CRM Settings `appointment_fee_line_mode`.
 *
 * @param mixed $mode Raw mode.
 * @return string both|session_only|none
 */
function mankai_portal_appointment_fee_line_mode_normalize( $mode ) {
	$mode = sanitize_key( (string) $mode );
	if ( ! in_array( $mode, array( 'both', 'session_only', 'none' ), true ) ) {
		return 'both';
	}
	return $mode;
}

/**
 * Existing fee meta key (do not invent a new object).
 *
 * @return string
 */
function mankai_portal_appointment_fee_meta_key() {
	return defined( 'MANKAI_PORTAL_APPOINTMENT_FEE_META_KEY' ) ? MANKAI_PORTAL_APPOINTMENT_FEE_META_KEY : 'mankai_appointment_fee_amount';
}

/**
 * Session copied from a dated lead (Prompt 14 `migrated_from_lead_id`).
 *
 * @param int                 $lead_id            Lead post ID.
 * @param array<int,int>|null $session_id_by_lead Optional map for tests: lead ID → session ID.
 * @return int Session post ID or 0.
 */
function mankai_portal_session_id_for_migrated_lead( $lead_id, $session_id_by_lead = null ) {
	$lead_id = absint( $lead_id );
	if ( $lead_id < 1 ) {
		return 0;
	}
	if ( is_array( $session_id_by_lead ) ) {
		return absint( $session_id_by_lead[ $lead_id ] ?? 0 );
	}
	if ( ! function_exists( 'get_posts' ) ) {
		return 0;
	}

	$cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	$key = defined( 'MANKAI_PORTAL_SESSION_MIGRATED_FROM_LEAD_META' ) ? MANKAI_PORTAL_SESSION_MIGRATED_FROM_LEAD_META : 'mankai_migrated_from_lead_id';
	$ids = get_posts(
		array(
			'post_type'              => $cpt,
			'post_status'            => array( 'publish', 'private' ),
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_query'             => array(
				array(
					'key'   => mankai_portal_meta_key( $key ),
					'value' => $lead_id,
				),
			),
		)
	);
	if ( ! is_array( $ids ) || empty( $ids[0] ) ) {
		return 0;
	}
	return absint( $ids[0] );
}

/**
 * Session type row folded from an appointment type (Prompt 13 pointer).
 *
 * @param string            $appointment_type_id Appointment type id.
 * @param array<int, mixed> $session_types       Foundation session_types.
 * @return array<string, mixed>|null
 */
function mankai_portal_session_type_row_for_appointment_type_id( $appointment_type_id, array $session_types ) {
	$want = sanitize_key( (string) $appointment_type_id );
	if ( '' === $want ) {
		return null;
	}
	foreach ( $session_types as $st ) {
		if ( ! is_array( $st ) ) {
			continue;
		}
		$mid = sanitize_key( (string) ( $st['migrated_from_appointment_type_id'] ?? '' ) );
		if ( $mid === $want ) {
			return $st;
		}
	}
	return null;
}

/**
 * Tax toggle for an appointment fee: prefer folded session type, leftover appointment type row.
 *
 * Does not call `mankai_portal_session_type_taxes_enabled()` (photographer sessions
 * keep that helper’s global-rate behavior).
 *
 * @param string                   $appointment_type_id Appointment type id.
 * @param array<int, mixed>        $session_types       Foundation session_types.
 * @param array<string,mixed>|null $appointment_row    Leftover appointment type row.
 * @return bool
 */
function mankai_portal_appointment_fee_taxes_enabled_for_type( $appointment_type_id, array $session_types = array(), $appointment_row = null ) {
	$st = mankai_portal_session_type_row_for_appointment_type_id( $appointment_type_id, $session_types );
	if ( is_array( $st ) ) {
		return ! empty( $st['taxes_enabled'] );
	}
	if ( is_array( $appointment_row ) ) {
		return ! empty( $appointment_row['taxes_enabled'] );
	}
	return false;
}
