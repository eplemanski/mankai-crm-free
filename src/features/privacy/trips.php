<?php
/**
 * Drives the studio logged for a person's sessions.
 *
 * The mileage log (src/features/mileage/) is free code, so it keeps working, and keeps its trips,
 * whatever add-ons are active. A trip is a private post: the day, where it started, where it went, why,
 * how far and the rate, plus the session it was for and that session's client. The destination is
 * usually the client's address or their session's place, and the purpose or the notes may name them.
 * A trip is the studio's tax record too: the deduction is worked out from the date, the distance, the
 * unit and the rate, so those are never touched.
 *
 * Export lists each trip the way it is stored. Erase keeps every trip with the person taken out: the
 * destination reads "Deleted client", the notes are emptied, the person's name is taken out of the
 * purpose and the title, and the trip keeps pointing at the account number, which now reads
 * "Deleted client", as an invoice does.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

mankai_privacy_load( 'subject.php' );
mankai_privacy_load( 'post-query.php' );
mankai_privacy_load( 'post-specs.php' );
mankai_privacy_load( 'post-units.php' );
mankai_privacy_load( 'export-format.php' );

/**
 * The trip post type.
 *
 * @return string
 */
function mankai_privacy_trip_type() {
	return mankai_privacy_cpt( 'MANKAI_PORTAL_TRIP_CPT', 'mankai_crm_trip' );
}

/**
 * The meta keys that tie a trip to the person: the client stored on the trip. It is the client the
 * session had on the day the trip was saved, so a trip is the person's only while it still says so.
 *
 * @return array<string,string>
 */
function mankai_privacy_trip_keys() {
	return array( 'user' => 'client_user_id' );
}

/**
 * The trips export.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page, from 1.
 * @return array{data:array<int,array<string,mixed>>,done:bool}
 */
function mankai_privacy_export_trips( $email, $page ) {
	$subject = mankai_privacy_subject( $email );
	$size    = mankai_privacy_page_size();
	$ids     = mankai_privacy_post_ids(
		array( mankai_privacy_trip_type() ),
		$subject,
		mankai_privacy_trip_keys(),
		array(
			'limit'  => $size,
			'offset' => ( $page - 1 ) * $size,
		)
	);
	$items   = array();
	foreach ( $ids as $id ) {
		$item = mankai_privacy_post_export_item( $id, 'mankai-trips', __( 'Mankai drives', 'mankai-crm' ) );
		if ( $item ) {
			$items[] = $item;
		}
	}
	return array(
		'data' => $items,
		'done' => count( $ids ) < $size,
	);
}

/**
 * Writes a trip's text field, slashed the way the mileage log writes it.
 *
 * @param int    $trip_id Trip post id.
 * @param string $key     Meta key.
 * @param string $value   New text.
 * @return void
 */
function mankai_privacy_set_trip_text( $trip_id, $key, $value ) {
	update_post_meta( $trip_id, mankai_portal_meta_key( $key ), wp_slash( $value ) );
}

/**
 * Takes the person out of one trip and keeps the drive.
 *
 * @param int                 $trip_id Trip post id.
 * @param array<string,mixed> $subject From mankai_privacy_subject().
 * @return void
 */
function mankai_privacy_erase_trip( $trip_id, array $subject ) {
	$text = array();
	foreach ( array( 'from_label', 'to_label', 'purpose' ) as $key ) {
		$text[ $key ] = (string) get_post_meta( $trip_id, mankai_portal_meta_key( $key ), true );
	}
	$went_to            = $text['to_label'];
	$text['from_label'] = mankai_privacy_scrub_names( $text['from_label'], $subject['names'] );
	$text['purpose']    = mankai_privacy_scrub_names( $text['purpose'], $subject['names'] );
	// Where the drive went is where the client is: it reads as the person it was for.
	$text['to_label'] = '' !== $went_to ? mankai_privacy_placeholder_name() : '';
	foreach ( $text as $key => $value ) {
		mankai_privacy_set_trip_text( $trip_id, $key, $value );
	}
	if ( '' !== (string) get_post_meta( $trip_id, 'mankai_notes', true ) ) {
		mankai_privacy_set_trip_text( $trip_id, 'notes', '' );
	}
	// The log makes the title from the purpose, or from where the drive started and went: take the same two things out of it.
	$title = (string) get_post( $trip_id )->post_title;
	if ( '' !== $went_to ) {
		$title = str_ireplace( $went_to, mankai_privacy_placeholder_name(), $title );
	}
	$title = mankai_privacy_scrub_names( $title, $subject['names'] );
	mankai_privacy_set_post_fields(
		$trip_id,
		array(
			'post_title' => $title,
			'post_name'  => sanitize_title( $title ) . '-' . (int) $trip_id,
		)
	);
	update_post_meta( $trip_id, mankai_privacy_erased_key(), gmdate( 'Y-m-d H:i:s' ) );
}

/**
 * The trips erase: one batch of the trips not yet made anonymous.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page, from 1 (only the first carries the message).
 * @return array<string,mixed>
 */
function mankai_privacy_erase_trips( $email, $page ) {
	$subject = mankai_privacy_subject( $email );
	if ( $subject['staff'] ) {
		return mankai_privacy_refuse_staff();
	}
	$size = mankai_privacy_page_size();
	$ids  = mankai_privacy_post_ids(
		array( mankai_privacy_trip_type() ),
		$subject,
		mankai_privacy_trip_keys(),
		array(
			'limit'    => $size,
			'unerased' => true,
		)
	);
	foreach ( $ids as $id ) {
		mankai_privacy_erase_trip( $id, $subject );
	}
	$message = $ids && 1 === $page ? __( 'Drives logged for the person\'s sessions were kept for the studio\'s mileage deduction. Their dates, distances and rates are unchanged; the destination, the notes and the name were removed.', 'mankai-crm' ) : '';
	return mankai_privacy_erase_result( (bool) $ids, (bool) $ids, array( $message ), count( $ids ) < $size || $page > 400 );
}
