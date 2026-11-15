<?php
/**
 * Developer-mode appointment types (calendar quick-add + project appointment panel).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_APPOINTMENT_TYPE_META_KEY' ) ) {
	define( 'MANKAI_PORTAL_APPOINTMENT_TYPE_META_KEY', 'mankai_appointment_type_id' );
}

if ( ! defined( 'MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_BEFORE_META_KEY' ) ) {
	define( 'MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_BEFORE_META_KEY', 'mankai_appointment_buffer_before' );
}
if ( ! defined( 'MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_AFTER_META_KEY' ) ) {
	define( 'MANKAI_PORTAL_LEAD_APPOINTMENT_BUFFER_AFTER_META_KEY', 'mankai_appointment_buffer_after' );
}

/** Plain-text meeting summary for a lead appointment (calendar + project list). */
if ( ! defined( 'MANKAI_PORTAL_LEAD_APPOINTMENT_OUTCOME_META_KEY' ) ) {
	define( 'MANKAI_PORTAL_LEAD_APPOINTMENT_OUTCOME_META_KEY', 'mankai_appointment_outcome' );
}
/** Optional URL (e.g. notes doc) linked from the appointment. */
if ( ! defined( 'MANKAI_PORTAL_LEAD_APPOINTMENT_REFERENCE_URL_META_KEY' ) ) {
	define( 'MANKAI_PORTAL_LEAD_APPOINTMENT_REFERENCE_URL_META_KEY', 'mankai_appointment_reference_url' );
}

/**
 * Option key storing appointment type definitions.
 *
 * @return string
 */
function mankai_portal_appointment_types_option_key() {
	return 'mankai_portal_appointment_types';
}

/**
 * Returns sanitized appointment type rows sorted by label.
 *
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_get_appointment_types() {
	$raw = get_option( mankai_portal_appointment_types_option_key(), array() );
	if ( is_string( $raw ) ) {
		$decoded = json_decode( $raw, true );
		$raw     = is_array( $decoded ) ? $decoded : array();
	}
	if ( ! is_array( $raw ) ) {
		return array();
	}
	$out = array();
	foreach ( $raw as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$out[] = mankai_portal_sanitize_appointment_type_row( $row );
	}
	usort(
		$out,
		static function ( $a, $b ) {
			return strcasecmp( (string) ( $a['label'] ?? '' ), (string) ( $b['label'] ?? '' ) );
		}
	);
	return array_values( $out );
}

/**
 * Returns one appointment type row for an id, or null when none matches.
 *
 * @param string $id Type id (slug).
 * @return array<string, mixed>|null
 */
function mankai_portal_get_appointment_type_by_id( $id ) {
	$id = sanitize_key( (string) $id );
	if ( '' === $id ) {
		return null;
	}
	foreach ( mankai_portal_get_appointment_types() as $row ) {
		if ( sanitize_key( (string) ( $row['id'] ?? '' ) ) === $id ) {
			return $row;
		}
	}
	return null;
}

/**
 * Sanitizes one appointment type row into the stored fields.
 *
 * @param array<string, mixed> $row Raw row.
 * @return array<string, mixed>
 */
function mankai_portal_sanitize_appointment_type_row( $row ) {
	$label   = isset( $row['label'] ) ? sanitize_text_field( (string) $row['label'] ) : '';
	$subject = isset( $row['subject'] ) ? sanitize_text_field( (string) $row['subject'] ) : '';
	if ( '' === $subject && '' !== $label ) {
		$subject = $label;
	}
	$duration      = isset( $row['duration_minutes'] ) ? absint( $row['duration_minutes'] ) : 60;
	$duration      = max( 15, min( 24 * 60, $duration ) );
	$buf_before    = isset( $row['buffer_before_minutes'] ) ? absint( $row['buffer_before_minutes'] ) : 0;
	$buf_after     = isset( $row['buffer_after_minutes'] ) ? absint( $row['buffer_after_minutes'] ) : 0;
	$buf_before    = max( 0, min( 24 * 60, $buf_before ) );
	$buf_after     = max( 0, min( 24 * 60, $buf_after ) );
	$charge        = ! empty( $row['charge'] );
	$taxes_enabled = ! empty( $row['taxes_enabled'] );
	$price         = 0.0;
	if ( $charge ) {
		$price = isset( $row['price'] ) && is_numeric( $row['price'] )
			? (float) $row['price']
			: 0.0;
		if ( function_exists( 'mankai_portal_to_float' ) ) {
			$price = mankai_portal_to_float( $price );
		}
		$price = max( 0.0, $price );
	}
	$id = isset( $row['id'] ) ? sanitize_key( (string) $row['id'] ) : '';
	return array(
		'id'                    => $id,
		'label'                 => $label,
		'subject'               => $subject,
		'duration_minutes'      => $duration,
		'buffer_before_minutes' => $buf_before,
		'buffer_after_minutes'  => $buf_after,
		'charge'                => $charge ? 1 : 0,
		'taxes_enabled'         => $taxes_enabled ? 1 : 0,
		'price'                 => $price,
	);
}

/**
 * Required appointment fee for a lead from its appointment type (charge + price).
 * This is the configured type price, not project retainer or deposit.
 *
 * @param int $lead_id Lead post ID.
 * @return float
 */
function mankai_portal_lead_appointment_fee_from_type( $lead_id ) {
	$lead_id = absint( $lead_id );
	if ( ! $lead_id || ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) || get_post_type( $lead_id ) !== MANKAI_PORTAL_LEAD_CPT ) {
		return 0.0;
	}
	$type_id = sanitize_key( (string) get_post_meta( $lead_id, MANKAI_PORTAL_APPOINTMENT_TYPE_META_KEY, true ) );
	if ( '' === $type_id ) {
		return 0.0;
	}
	$row = mankai_portal_get_appointment_type_by_id( $type_id );
	if ( ! is_array( $row ) || empty( $row['charge'] ) ) {
		return 0.0;
	}
	$price = isset( $row['price'] ) && is_numeric( $row['price'] ) ? (float) $row['price'] : 0.0;
	if ( function_exists( 'mankai_portal_to_float' ) ) {
		$price = mankai_portal_to_float( $price );
	}
	return max( 0.0, $price );
}
