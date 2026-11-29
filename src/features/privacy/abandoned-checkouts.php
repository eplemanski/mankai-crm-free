<?php
/**
 * Bookings left unpaid in WordPress's privacy tools: the slim copy Mankai keeps of an online booking that reached Pay
 * and was never paid, while a connected app listens for booking.abandoned (option mankai_abandoned_checkouts,
 * src/features/payment-integrity/abandoned-checkouts.php).
 *
 * A copy holds the address, the name and the account the person booked with, the service, and the day and time they
 * chose. Export lists every copy with the address or made for its account. Erase deletes them: a copy is kept only so
 * an app can remind the person, and nothing else points at it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

mankai_privacy_load( 'subject.php' );
mankai_privacy_load( 'export-format.php' );

/**
 * One copy as export rows: the values it holds, each named.
 *
 * @param array<string,mixed> $copy A slim copy.
 * @return array<int,array{name:string,value:string}>
 */
function mankai_privacy_abandoned_checkout_data( array $copy ) {
	$type    = sanitize_key( (string) ( $copy['session_type'] ?? '' ) );
	$label   = '' !== $type && function_exists( 'mankai_get_session_type_label' ) ? (string) mankai_get_session_type_label( $type ) : '';
	$started = str_replace( array( 'T', 'Z' ), array( ' ', '' ), (string) ( $copy['started_at'] ?? '' ) );
	$named   = array(
		array( __( 'Email', 'mankai-crm' ), (string) ( $copy['email'] ?? '' ) ),
		array( __( 'Name', 'mankai-crm' ), trim( (string) ( $copy['first_name'] ?? '' ) . ' ' . (string) ( $copy['last_name'] ?? '' ) ) ),
		array( __( 'Service', 'mankai-crm' ), '' !== $label ? $label : $type ),
		array( __( 'Date', 'mankai-crm' ), (string) ( $copy['date'] ?? '' ) ),
		array( __( 'Time', 'mankai-crm' ), (string) ( $copy['time'] ?? '' ) ),
		array( __( 'Reached Pay', 'mankai-crm' ), '' !== $started ? mankai_privacy_export_time( $started, true ) : '' ),
	);
	$data    = array();
	foreach ( $named as $pair ) {
		if ( '' !== $pair[1] ) {
			$data[] = array(
				'name'  => $pair[0],
				'value' => $pair[1],
			);
		}
	}
	return $data;
}

/**
 * The export: every copy about the address or its account.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page, from 1 (there is only one: at most 200 copies are kept).
 * @return array{data:array<int,array<string,mixed>>,done:bool}
 */
function mankai_privacy_export_abandoned_checkouts( $email, $page ) {
	$subject = mankai_privacy_subject( $email );
	$copies  = 1 === (int) $page && function_exists( 'mankai_abandoned_checkouts_of' ) ? mankai_abandoned_checkouts_of( $subject['email'], $subject['user_id'] ) : array();
	$items   = array();
	foreach ( $copies as $id => $copy ) {
		$items[] = array(
			'group_id'    => 'mankai-abandoned-checkouts',
			'group_label' => __( 'Mankai bookings left unpaid', 'mankai-crm' ),
			'item_id'     => 'mankai-abandoned-checkout-' . sanitize_key( (string) $id ),
			'data'        => mankai_privacy_abandoned_checkout_data( $copy ),
		);
	}
	return array(
		'data' => $items,
		'done' => true,
	);
}

/**
 * The erase: the copies about the address or its account are deleted.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page, from 1 (the first does it all: at most 200 copies are kept).
 * @return array<string,mixed>
 */
function mankai_privacy_erase_abandoned_checkouts( $email, $page ) {
	$subject = mankai_privacy_subject( $email );
	if ( $subject['staff'] ) {
		return mankai_privacy_refuse_staff();
	}
	$removed = 1 === (int) $page && function_exists( 'mankai_abandoned_checkouts_forget' ) ? mankai_abandoned_checkouts_forget( $subject['email'], $subject['user_id'] ) : 0;
	return mankai_privacy_erase_result( $removed > 0, false, array(), true );
}
