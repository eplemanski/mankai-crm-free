<?php
/**
 * Mileage log: a trip from what the forms send, and saving or deleting one.
 * Free, like the rest of the log (storage.php), so the rules for what a trip
 * may hold live beside the data; the forms and their handlers are Pro
 * (src/pro/mileage/handlers.php), and check who is asking before they call in.
 *
 * Loaded from storage.php.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plain text for a trip field, at most $max characters.
 *
 * @param mixed $raw Posted value, unslashed.
 * @param int   $max Longest it may be.
 * @return string
 */
function mankai_portal_mileage_text( $raw, $max ) {
	$text = sanitize_text_field( is_scalar( $raw ) ? (string) $raw : '' );
	return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, (int) $max ) : substr( $text, 0, (int) $max );
}

/**
 * A trip from the Log a trip form (desktop or phone), cleaned, and what's
 * wrong with it: '' when it can be saved, else date (no real day), to (no
 * destination), distance (none, or over 5,000 one way) or rate (over 100).
 * The unit is the studio's, never the form's.
 *
 * @param array<string,mixed> $raw  Posted fields, unslashed: trip_date, from_label, to_label, purpose,
 *                                  distance, round_trip, rate_override, session_id, notes, source.
 * @param string              $unit mi|km: the unit the trip is logged in.
 * @return array{trip:array<string,string>,error:string}
 */
function mankai_portal_mileage_sanitize_trip( array $raw, $unit ) {
	$distance = mankai_portal_mileage_number( $raw['distance'] ?? '' );
	$override = mankai_portal_mileage_number( $raw['rate_override'] ?? '' );
	$notes    = sanitize_textarea_field( is_scalar( $raw['notes'] ?? null ) ? (string) $raw['notes'] : '' );
	$trip     = array(
		'trip_date'     => mankai_portal_mileage_date( is_scalar( $raw['trip_date'] ?? null ) ? (string) $raw['trip_date'] : '' ),
		'from_label'    => mankai_portal_mileage_text( $raw['from_label'] ?? '', 160 ),
		'to_label'      => mankai_portal_mileage_text( $raw['to_label'] ?? '', 160 ),
		'purpose'       => mankai_portal_mileage_text( $raw['purpose'] ?? '', 200 ),
		'distance'      => null === $distance ? '' : (string) round( $distance, 2 ),
		'unit'          => in_array( (string) $unit, array( 'mi', 'km' ), true ) ? (string) $unit : 'mi',
		'round_trip'    => empty( $raw['round_trip'] ) ? '0' : '1',
		'rate_override' => null === $override ? '' : (string) round( $override, 4 ),
		'session_id'    => (string) absint( is_scalar( $raw['session_id'] ?? null ) ? $raw['session_id'] : 0 ),
		'notes'         => function_exists( 'mb_substr' ) ? mb_substr( $notes, 0, 2000 ) : substr( $notes, 0, 2000 ),
		'source'        => 'suggested' === ( $raw['source'] ?? '' ) ? 'suggested' : 'manual',
	);
	$error    = '';
	if ( '' === $trip['trip_date'] ) {
		$error = 'date';
	} elseif ( '' === $trip['to_label'] ) {
		$error = 'to';
	} elseif ( null === $distance || $distance <= 0 || $distance > 5000 ) {
		$error = 'distance';
	} elseif ( ( null !== $override && $override > 100 ) || ( null === $override && '' !== trim( is_scalar( $raw['rate_override'] ?? null ) ? (string) $raw['rate_override'] : '' ) ) ) {
		// Too high, or typed but not a number: refused, never dropped.
		$error = 'rate';
	}
	return array(
		'trip'  => $trip,
		'error' => $error,
	);
}

/**
 * What a trip's error code means, for the page that sent it.
 *
 * @param string $error From mankai_portal_mileage_sanitize_trip(), or another handler code.
 * @return string '' for an unknown code.
 */
function mankai_portal_mileage_error_text( $error ) {
	$texts = array(
		'date'     => __( 'Pick the day of the trip.', 'mankai-crm' ),
		'to'       => __( 'Say where you drove to.', 'mankai-crm' ),
		'distance' => __( 'Enter the distance one way as a number above 0, e.g. 12.5.', 'mankai-crm' ),
		'rate'     => __( 'Enter the trip\'s own rate as a number from 0 to 100, e.g. 0.725, or leave it empty.', 'mankai-crm' ),
		'session'  => __( 'That session could not be linked to the trip.', 'mankai-crm' ),
		'missing'  => __( 'That trip could not be found. It may have been deleted.', 'mankai-crm' ),
		'save'     => __( 'The trip could not be saved. Try again.', 'mankai-crm' ),
	);
	return $texts[ (string) $error ] ?? '';
}

/**
 * The name a trip is stored under: its purpose, or where it went.
 *
 * @param array<string,string> $trip Cleaned trip.
 * @return string
 */
function mankai_portal_mileage_trip_title( array $trip ) {
	if ( '' !== (string) $trip['purpose'] ) {
		return (string) $trip['purpose'];
	}
	/* translators: 1: where the drive started, 2: where it went */
	return '' !== (string) $trip['from_label'] ? sprintf( __( '%1$s to %2$s', 'mankai-crm' ), $trip['from_label'], $trip['to_label'] ) : (string) $trip['to_label'];
}

/**
 * Save a cleaned trip, new or changed. A session link only stays when it names
 * a session, and the client comes from that session, never from the form.
 *
 * @param array<string,string> $trip    From mankai_portal_mileage_sanitize_trip() (with no error).
 * @param int                  $trip_id The trip to change, or 0 for a new one.
 * @return int The trip's ID, or 0 when it couldn't be saved (or $trip_id isn't a trip in the log).
 */
function mankai_portal_mileage_save_trip( array $trip, $trip_id = 0 ) {
	$trip_id = absint( $trip_id );
	// Only a trip still in the log: saving a deleted (trashed) one must not bring it back.
	if ( $trip_id && ( MANKAI_PORTAL_TRIP_CPT !== get_post_type( $trip_id ) || 'publish' !== get_post_status( $trip_id ) ) ) {
		return 0;
	}
	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	$session     = absint( $trip['session_id'] ?? 0 );
	if ( $session && get_post_type( $session ) !== $session_cpt ) {
		$session = 0;
	}
	$trip['session_id']     = (string) $session;
	$trip['client_user_id'] = (string) ( $session ? absint( get_post_meta( $session, 'mankai_client_user_id', true ) ) : 0 );

	$post = array(
		'post_type'   => MANKAI_PORTAL_TRIP_CPT,
		'post_status' => 'publish',
		'post_title'  => mankai_portal_mileage_trip_title( $trip ),
	);
	if ( $trip_id ) {
		$post['ID'] = $trip_id;
		$id         = wp_update_post( wp_slash( $post ), true );
	} else {
		$post['post_author'] = get_current_user_id();
		$id                  = wp_insert_post( wp_slash( $post ), true );
	}
	if ( is_wp_error( $id ) || ! $id ) {
		return 0;
	}
	foreach ( mankai_portal_mileage_meta_keys() as $key ) {
		update_post_meta( (int) $id, mankai_portal_meta_key( $key ), wp_slash( (string) ( $trip[ $key ] ?? '' ) ) );
	}
	mankai_portal_mileage_all_trips( true );
	mankai_portal_mileage_keep_unit();
	return (int) $id;
}

/**
 * Delete a trip: it moves to the trash and leaves the log and every report.
 *
 * @param int $trip_id Trip post ID.
 * @return bool False when it isn't a trip or the delete failed.
 */
function mankai_portal_mileage_delete_trip( $trip_id ) {
	$trip_id = absint( $trip_id );
	if ( ! $trip_id || MANKAI_PORTAL_TRIP_CPT !== get_post_type( $trip_id ) ) {
		return false;
	}
	$done = wp_trash_post( $trip_id );
	mankai_portal_mileage_all_trips( true );
	return (bool) $done;
}
