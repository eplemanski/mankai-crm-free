<?php
/**
 * One-shot copy of dated lead appointments into mankai_crm_session posts.
 *
 * Idempotent via meta migrated_from_lead_id. Never updates sessions that
 * lack that pointer. Never deletes leads.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_OPT_LEAD_APPTS_MIGRATED' ) ) {
	define( 'MANKAI_PORTAL_OPT_LEAD_APPTS_MIGRATED', 'mankai_portal_lead_appts_migrated' );
}

if ( ! defined( 'MANKAI_PORTAL_SESSION_MIGRATED_FROM_LEAD_META' ) ) {
	define( 'MANKAI_PORTAL_SESSION_MIGRATED_FROM_LEAD_META', 'mankai_migrated_from_lead_id' );
}

/**
 * Returns a Y-m-d date taken from a stored appointment date, or an empty string.
 *
 * @param mixed $raw Stored appointment_date.
 * @return string Y-m-d or empty.
 */
function mankai_portal_lead_appt_migrate_normalize_date( $raw ) {
	$raw = trim( (string) $raw );
	if ( preg_match( '/^(\d{4}-\d{2}-\d{2})/', $raw, $m ) ) {
		return $m[1];
	}
	return '';
}

/**
 * Returns a stored appointment time as HH:MM, or 09:00 when it does not match.
 *
 * @param mixed $raw Stored appointment_time.
 * @return string HH:MM
 */
function mankai_portal_lead_appt_migrate_normalize_time( $raw ) {
	$raw = trim( (string) $raw );
	if ( preg_match( '/^(\d{1,2}):(\d{2})/', $raw, $m ) ) {
		$h = min( 23, max( 0, (int) $m[1] ) );
		$i = min( 59, max( 0, (int) $m[2] ) );
		return sprintf( '%02d:%02d', $h, $i );
	}
	return '09:00';
}

/**
 * Returns confirmed when the lead appointment status is confirmed, otherwise booked.
 *
 * @param mixed $appointment_status Lead appointment_status.
 * @return string booked|confirmed
 */
function mankai_portal_lead_appt_migrate_session_status( $appointment_status ) {
	return 'confirmed' === sanitize_key( (string) $appointment_status ) ? 'confirmed' : 'booked';
}

/**
 * Session type key/label copied from Prompt 13 (migrated_from_appointment_type_id).
 *
 * @param string            $appointment_type_id Appointment type id.
 * @param array<int, mixed> $session_types       Foundation session_types.
 * @return array{key:string,label:string}
 */
function mankai_portal_lead_appt_migrate_type_from_appointment( $appointment_type_id, array $session_types ) {
	$want = sanitize_key( (string) $appointment_type_id );
	if ( '' === $want ) {
		return array(
			'key'   => '',
			'label' => '',
		);
	}
	foreach ( $session_types as $st ) {
		if ( ! is_array( $st ) ) {
			continue;
		}
		$mid = sanitize_key( (string) ( $st['migrated_from_appointment_type_id'] ?? '' ) );
		if ( $mid !== $want ) {
			continue;
		}
		return array(
			'key'   => sanitize_key( (string) ( $st['key'] ?? '' ) ),
			'label' => sanitize_text_field( (string) ( $st['label'] ?? '' ) ),
		);
	}
	return array(
		'key'   => '',
		'label' => '',
	);
}

/**
 * Build a new-session payload from a lead row. Null when date is invalid.
 *
 * Does not inspect existing sessions — caller skips already-pointed leads.
 *
 * @param array<string, mixed> $lead          Lead row (id, title, appointment_* , client_user_id).
 * @param array<int, mixed>    $session_types Foundation session_types.
 * @return array{post: array<string, mixed>, meta: array<string, mixed>}|null
 */
function mankai_portal_lead_appt_migrate_build_session( array $lead, array $session_types = array() ) {
	$lead_id = absint( $lead['id'] ?? 0 );
	$date    = mankai_portal_lead_appt_migrate_normalize_date( $lead['appointment_date'] ?? '' );
	if ( $lead_id < 1 || '' === $date ) {
		return null;
	}

	$duration = absint( $lead['appointment_duration'] ?? 0 );
	if ( $duration < 15 ) {
		$duration = 60;
	}
	$duration = min( 24 * 60, $duration );

	$type  = mankai_portal_lead_appt_migrate_type_from_appointment( (string) ( $lead['appointment_type_id'] ?? '' ), $session_types );
	$title = sanitize_text_field( (string) ( $type['label'] ?? '' ) );
	if ( '' === $title ) {
		$title = sanitize_text_field( (string) ( $lead['title'] ?? '' ) );
	}
	if ( '' === $title ) {
		$title = 'Appointment';
	}

	$cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	$uid = absint( $lead['client_user_id'] ?? 0 );

	$meta = array(
		'session_date'          => $date,
		'session_time'          => mankai_portal_lead_appt_migrate_normalize_time( $lead['appointment_time'] ?? '' ),
		'session_duration'      => $duration,
		'session_status'        => mankai_portal_lead_appt_migrate_session_status( $lead['appointment_status'] ?? '' ),
		'migrated_from_lead_id' => $lead_id,
	);
	if ( '' !== $type['key'] ) {
		$meta['session_type'] = $type['key'];
	}
	if ( $uid > 0 ) {
		$meta['client_user_id'] = $uid;
	}

	return array(
		'post' => array(
			'post_type'   => $cpt,
			'post_status' => 'publish',
			'post_title'  => $title,
		),
		'meta' => $meta,
	);
}

/**
 * Payloads to insert. Already-pointed lead IDs are skipped. Invalid dates skipped.
 *
 * @param array<int, mixed> $leads                   Lead rows.
 * @param array<int, int>   $already_migrated_lead_ids Lead IDs that already have a session pointer.
 * @param array<int, mixed> $session_types           Foundation session_types.
 * @return array<int, array{post: array<string, mixed>, meta: array<string, mixed>}>
 */
function mankai_portal_lead_appt_migrate_plan( array $leads, array $already_migrated_lead_ids = array(), array $session_types = array() ) {
	$skip = array();
	foreach ( $already_migrated_lead_ids as $lid ) {
		$lid = absint( $lid );
		if ( $lid > 0 ) {
			$skip[ $lid ] = true;
		}
	}

	$out = array();
	foreach ( $leads as $lead ) {
		if ( ! is_array( $lead ) ) {
			continue;
		}
		$lid = absint( $lead['id'] ?? 0 );
		if ( $lid < 1 || isset( $skip[ $lid ] ) ) {
			continue;
		}
		$payload = mankai_portal_lead_appt_migrate_build_session( $lead, $session_types );
		if ( ! is_array( $payload ) ) {
			continue;
		}
		$out[] = $payload;
	}
	return $out;
}

/**
 * Lead IDs already copied onto a session (only sessions that have the pointer).
 *
 * @return array<int, int>
 */
function mankai_portal_lead_appt_migrate_pointed_lead_ids() {
	if ( ! function_exists( 'get_posts' ) ) {
		return array();
	}
	$cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	$key = defined( 'MANKAI_PORTAL_SESSION_MIGRATED_FROM_LEAD_META' ) ? MANKAI_PORTAL_SESSION_MIGRATED_FROM_LEAD_META : 'mankai_migrated_from_lead_id';
	$ids = get_posts(
		array(
			'post_type'              => $cpt,
			'post_status'            => array( 'publish', 'private' ),
			'posts_per_page'         => 500,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_query'             => array(
				array(
					'key'     => $key,
					'compare' => 'EXISTS',
				),
			),
		)
	);
	$out = array();
	foreach ( (array) $ids as $sid ) {
		$lid = absint( get_post_meta( (int) $sid, $key, true ) );
		if ( $lid > 0 ) {
			$out[] = $lid;
		}
	}
	return array_values( array_unique( $out ) );
}

/**
 * Dated lead rows (appointment_date meta exists; date still validated later).
 *
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_lead_appt_migrate_collect_lead_rows() {
	if ( ! function_exists( 'get_posts' ) ) {
		return array();
	}
	$lead_cpt = defined( 'MANKAI_PORTAL_LEAD_CPT' ) ? MANKAI_PORTAL_LEAD_CPT : 'mankai_crm_lead';
	$type_key = defined( 'MANKAI_PORTAL_APPOINTMENT_TYPE_META_KEY' ) ? MANKAI_PORTAL_APPOINTMENT_TYPE_META_KEY : 'mankai_appointment_type_id';
	$ids      = get_posts(
		array(
			'post_type'              => $lead_cpt,
			'post_status'            => array( 'publish', 'private' ),
			'posts_per_page'         => 500,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_query'             => array(
				array(
					'key'     => 'mankai_appointment_date',
					'compare' => 'EXISTS',
				),
			),
		)
	);

	$rows = array();
	foreach ( (array) $ids as $lid ) {
		$lid    = absint( $lid );
		$post   = function_exists( 'get_post' ) ? get_post( $lid ) : null;
		$rows[] = array(
			'id'                   => $lid,
			'title'                => ( $post && isset( $post->post_title ) ) ? (string) $post->post_title : '',
			'appointment_date'     => get_post_meta( $lid, 'mankai_appointment_date', true ),
			'appointment_time'     => get_post_meta( $lid, 'mankai_appointment_time', true ),
			'appointment_duration' => get_post_meta( $lid, 'mankai_appointment_duration', true ),
			'appointment_type_id'  => get_post_meta( $lid, $type_key, true ),
			'appointment_status'   => get_post_meta( $lid, 'mankai_appointment_status', true ),
			'client_user_id'       => get_post_meta( $lid, 'mankai_client_user_id', true ),
		);
	}
	return $rows;
}

/**
 * Foundation session_types (Prompt 13 pointers live here).
 *
 * @return array<int, mixed>
 */
function mankai_portal_lead_appt_migrate_session_types() {
	if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		$settings = mankai_portal_get_portal_foundation_settings();
		if ( is_array( $settings ) && isset( $settings['session_types'] ) && is_array( $settings['session_types'] ) ) {
			return $settings['session_types'];
		}
	}
	$opt = defined( 'MANKAI_PORTAL_OPT_PORTAL_FOUNDATION' ) ? MANKAI_PORTAL_OPT_PORTAL_FOUNDATION : 'mankai_portal_portal_foundation_settings';
	$raw = get_option( $opt, array() );
	if ( ! is_array( $raw ) ) {
		return array();
	}
	return is_array( $raw['session_types'] ?? null ) ? $raw['session_types'] : array();
}

/**
 * Insert one planned session. Never writes meta onto an existing session id.
 *
 * @param array{post: array<string, mixed>, meta: array<string, mixed>} $payload Planned session.
 * @return int New session ID or 0.
 */
function mankai_portal_lead_appt_migrate_insert_session( array $payload ) {
	if ( ! function_exists( 'wp_insert_post' ) || empty( $payload['post'] ) || ! is_array( $payload['post'] ) ) {
		return 0;
	}
	$post_id = wp_insert_post( $payload['post'], true );
	if ( function_exists( 'is_wp_error' ) && is_wp_error( $post_id ) ) {
		return 0;
	}
	$post_id = absint( $post_id );
	if ( $post_id < 1 ) {
		return 0;
	}
	$meta = is_array( $payload['meta'] ?? null ) ? $payload['meta'] : array();
	foreach ( $meta as $key => $value ) {
		update_post_meta( $post_id, mankai_portal_meta_key( (string) $key ), $value );
	}
	return $post_id;
}

/**
 * One-shot: copy dated leads into mankai_crm_session.
 *
 * Never deletes leads. Never updates sessions that lack migrated_from_lead_id.
 * Stamps mankai_portal_lead_appts_migrated when the loop finishes without insert errors.
 *
 * @return bool True when this request ran the migrate (including empty no-op).
 */
function mankai_portal_maybe_migrate_lead_appointments_to_sessions() {
	$stamp = defined( 'MANKAI_PORTAL_OPT_LEAD_APPTS_MIGRATED' ) ? MANKAI_PORTAL_OPT_LEAD_APPTS_MIGRATED : 'mankai_portal_lead_appts_migrated';
	if ( ! empty( get_option( $stamp ) ) ) {
		return false;
	}
	if ( function_exists( 'mankai_portal_modules_migration_context_allowed' ) && ! mankai_portal_modules_migration_context_allowed() ) {
		return false;
	}
	if ( ! function_exists( 'get_posts' ) || ! function_exists( 'wp_insert_post' ) ) {
		return false;
	}

	$pointed = mankai_portal_lead_appt_migrate_pointed_lead_ids();
	$leads   = mankai_portal_lead_appt_migrate_collect_lead_rows();
	$types   = mankai_portal_lead_appt_migrate_session_types();
	$plan    = mankai_portal_lead_appt_migrate_plan( $leads, $pointed, $types );

	$failed = false;
	foreach ( $plan as $payload ) {
		$new_id = mankai_portal_lead_appt_migrate_insert_session( $payload );
		if ( $new_id < 1 ) {
			$failed = true;
		}
	}

	if ( ! $failed ) {
		update_option( $stamp, '1' );
	}
	return true;
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'admin_init', 'mankai_portal_maybe_migrate_lead_appointments_to_sessions', 13 );
}
