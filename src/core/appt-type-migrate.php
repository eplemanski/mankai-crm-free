<?php
/**
 * One-shot copy of appointment types into foundation session_types.
 *
 * Does not delete mankai_portal_appointment_types (Prompt 36). Does not create
 * session posts (Prompt 14). Idempotent: same label or
 * migrated_from_appointment_type_id skips append.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_OPT_APPT_TYPES_MIGRATED' ) ) {
	define( 'MANKAI_PORTAL_OPT_APPT_TYPES_MIGRATED', 'mankai_portal_appt_types_migrated' );
}

/**
 * Returns the label lowercased and trimmed.
 *
 * @param mixed $label Raw label.
 * @return string
 */
function mankai_portal_appt_type_migrate_norm_label( $label ) {
	return strtolower( trim( (string) $label ) );
}

/**
 * Unique session-type key from a label / appointment type id.
 *
 * @param string             $label     Display label.
 * @param string             $appt_id   Appointment type id.
 * @param array<string, int> $used_keys Existing keys (key => index).
 * @return string
 */
function mankai_portal_appt_type_migrate_unique_key( $label, $appt_id, array $used_keys ) {
	$slug = strtolower( trim( (string) $label ) );
	$slug = (string) preg_replace( '/[^a-z0-9]+/', '-', $slug );
	$slug = trim( $slug, '-' );
	$base = sanitize_key( $slug );
	if ( '' === $base ) {
		$base = sanitize_key( (string) $appt_id );
	}
	if ( '' === $base ) {
		$base = 'appt-type';
	}
	$key = $base;
	$n   = 2;
	while ( isset( $used_keys[ $key ] ) ) {
		$key = $base . '-' . $n;
		++$n;
	}
	return $key;
}

/**
 * Map one appointment type row onto a new session type row.
 *
 * @param array<string, mixed> $at        Appointment type.
 * @param array<string, int>   $used_keys Existing session type keys.
 * @return array<string, mixed>|null
 */
function mankai_portal_session_type_row_from_appointment_type( array $at, array $used_keys ) {
	$id    = sanitize_key( (string) ( $at['id'] ?? '' ) );
	$label = isset( $at['label'] ) ? sanitize_text_field( (string) $at['label'] ) : '';
	if ( '' === $label && isset( $at['subject'] ) ) {
		$label = sanitize_text_field( (string) $at['subject'] );
	}
	if ( '' === $id && '' === $label ) {
		return null;
	}

	$duration = isset( $at['duration_minutes'] ) ? absint( $at['duration_minutes'] ) : 60;
	$duration = max( 15, min( 24 * 60, $duration ) );
	$bb       = max( 0, min( 24 * 60, absint( $at['buffer_before_minutes'] ?? 0 ) ) );
	$ba       = max( 0, min( 24 * 60, absint( $at['buffer_after_minutes'] ?? 0 ) ) );
	$charge   = ! empty( $at['charge'] );
	$price    = 0.0;
	if ( $charge && isset( $at['price'] ) && is_numeric( $at['price'] ) ) {
		$price = max( 0.0, (float) $at['price'] );
	}

	$key = mankai_portal_appt_type_migrate_unique_key( $label, $id, $used_keys );

	$row = array(
		'key'                               => $key,
		'label'                             => '' !== $label ? $label : $key,
		'default_duration'                  => $duration,
		'buffer_before'                     => $bb,
		'buffer_after'                      => $ba,
		'base_price'                        => $charge ? sprintf( '%.2f', $price ) : '0.00',
		'taxes_enabled'                     => ! empty( $at['taxes_enabled'] ) ? 1 : 0,
		'active'                            => 1,
		'migrated_from_appointment_type_id' => $id,
	);

	return $row;
}

/**
 * Union appointment types into session_types without duplicates.
 *
 * Label match reuses the existing session type (does not overwrite duration
 * or price). Missing migrated_from_appointment_type_id is stamped on reuse.
 *
 * @param array<int, mixed> $session_types     Existing foundation session types.
 * @param array<int, mixed> $appointment_types Appointment type rows.
 * @return array{session_types: array<int, array<string, mixed>>, changed: bool}
 */
function mankai_portal_merge_appointment_types_into_session_types( array $session_types, array $appointment_types ) {
	$out = array();
	foreach ( $session_types as $st ) {
		if ( is_array( $st ) ) {
			$out[] = $st;
		}
	}

	$used_keys = array();
	$by_mig    = array();
	$by_label  = array();
	foreach ( $out as $i => $st ) {
		$k = sanitize_key( (string) ( $st['key'] ?? '' ) );
		if ( '' !== $k ) {
			$used_keys[ $k ] = $i;
		}
		$mid = sanitize_key( (string) ( $st['migrated_from_appointment_type_id'] ?? '' ) );
		if ( '' !== $mid ) {
			$by_mig[ $mid ] = $i;
		}
		$lab = mankai_portal_appt_type_migrate_norm_label( $st['label'] ?? '' );
		if ( '' !== $lab && ! isset( $by_label[ $lab ] ) ) {
			$by_label[ $lab ] = $i;
		}
	}

	$changed = false;
	foreach ( $appointment_types as $at ) {
		if ( ! is_array( $at ) ) {
			continue;
		}
		$id    = sanitize_key( (string) ( $at['id'] ?? '' ) );
		$label = isset( $at['label'] ) ? sanitize_text_field( (string) $at['label'] ) : '';
		if ( '' === $label && isset( $at['subject'] ) ) {
			$label = sanitize_text_field( (string) $at['subject'] );
		}
		if ( '' === $id && '' === $label ) {
			continue;
		}

		if ( '' !== $id && isset( $by_mig[ $id ] ) ) {
			continue;
		}

		$lab_n = mankai_portal_appt_type_migrate_norm_label( $label );
		if ( '' !== $lab_n && isset( $by_label[ $lab_n ] ) ) {
			$idx = $by_label[ $lab_n ];
			if ( '' !== $id && sanitize_key( (string) ( $out[ $idx ]['migrated_from_appointment_type_id'] ?? '' ) ) === '' ) {
				$out[ $idx ]['migrated_from_appointment_type_id'] = $id;
				$by_mig[ $id ]                                    = $idx;
				$changed = true;
			}
			continue;
		}

		$row = mankai_portal_session_type_row_from_appointment_type( $at, $used_keys );
		if ( ! is_array( $row ) ) {
			continue;
		}
		$out[]                    = $row;
		$ni                       = count( $out ) - 1;
		$used_keys[ $row['key'] ] = $ni;
		if ( '' !== $id ) {
			$by_mig[ $id ] = $ni;
		}
		if ( '' !== $lab_n ) {
			$by_label[ $lab_n ] = $ni;
		}
		$changed = true;
	}

	return array(
		'session_types' => array_values( $out ),
		'changed'       => $changed,
	);
}

/**
 * Appointment types currently stored (does not delete the option).
 *
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_appt_type_migrate_source_rows() {
	if ( function_exists( 'mankai_portal_get_appointment_types' ) ) {
		$rows = mankai_portal_get_appointment_types();
		return is_array( $rows ) ? $rows : array();
	}
	$key = function_exists( 'mankai_portal_appointment_types_option_key' )
		? mankai_portal_appointment_types_option_key()
		: 'mankai_portal_appointment_types';
	$raw = get_option( $key, array() );
	if ( is_string( $raw ) ) {
		$decoded = json_decode( $raw, true );
		$raw     = is_array( $decoded ) ? $decoded : array();
	}
	return is_array( $raw ) ? $raw : array();
}

/**
 * One-shot: copy leftover appointment types into foundation session_types.
 *
 * Never deletes appointment types. Never creates session posts. Never calls
 * apply_defaults. Missing foundation option is left untouched.
 *
 * @return bool True when this request ran the migrate (including empty no-op).
 */
function mankai_portal_maybe_migrate_appointment_types_to_session_types() {
	$stamp = defined( 'MANKAI_PORTAL_OPT_APPT_TYPES_MIGRATED' ) ? MANKAI_PORTAL_OPT_APPT_TYPES_MIGRATED : 'mankai_portal_appt_types_migrated';
	if ( ! empty( get_option( $stamp ) ) ) {
		return false;
	}
	if ( function_exists( 'mankai_portal_modules_migration_context_allowed' ) && ! mankai_portal_modules_migration_context_allowed() ) {
		return false;
	}

	$opt = defined( 'MANKAI_PORTAL_OPT_PORTAL_FOUNDATION' ) ? MANKAI_PORTAL_OPT_PORTAL_FOUNDATION : 'mankai_portal_portal_foundation_settings';
	$raw = get_option( $opt, false );
	if ( ! is_array( $raw ) ) {
		return false;
	}

	$sessions = is_array( $raw['session_types'] ?? null ) ? $raw['session_types'] : array();
	$appts    = mankai_portal_appt_type_migrate_source_rows();
	$merged   = mankai_portal_merge_appointment_types_into_session_types( $sessions, $appts );

	if ( ! empty( $merged['changed'] ) ) {
		$raw['session_types'] = $merged['session_types'];
		if ( ! empty( $raw['session_types'] ) ) {
			unset( $raw['_session_types_user_cleared'] );
		}
		update_option( $opt, $raw );

		if ( function_exists( 'mankai_portal_invalidate_foundation_option_cache' ) ) {
			mankai_portal_invalidate_foundation_option_cache();
		} elseif ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $opt, 'options' );
		}
		if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
			mankai_portal_get_portal_foundation_settings( true );
		}
	}

	update_option( $stamp, '1' );
	return true;
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'admin_init', 'mankai_portal_maybe_migrate_appointment_types_to_session_types', 12 );
}
