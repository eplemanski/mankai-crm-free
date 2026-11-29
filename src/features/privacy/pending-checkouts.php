<?php
/**
 * Checkouts waiting for payment in WordPress's privacy tools: what Mankai keeps between a person reaching Pay and the
 * payment being recorded (options mankai_stp_<kind>_*, src/features/payment-integrity/stripe-pending.php). A booking's
 * row holds the whole booking form (name, address, phone, answers, a signature), a gift card's the buyer's name, the
 * recipient's address and the message, a print order's the shipping address. Unpaid rows are deleted after 14 days.
 *
 * Export lists every row started by the person's account or carrying their address. Erase deletes the unpaid ones
 * (waiting, cancelled or refunded), and keeps a paid one Mankai has still to record: recording it deletes the row.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

mankai_privacy_load( 'subject.php' );
mankai_privacy_load( 'export-format.php' );

/**
 * What each kind of checkout is, in plain words.
 *
 * @return array<string,string>
 */
function mankai_privacy_pending_checkout_kinds() {
	return array(
		'booking'    => __( 'Booking', 'mankai-crm' ),
		'gift_card'  => __( 'Gift card', 'mankai-crm' ),
		'sel_extras' => __( 'Extra photos', 'mankai-crm' ),
		'ucart'      => __( 'Print order', 'mankai-crm' ),
	);
}

/**
 * A checkout's status in plain words.
 *
 * @param string $status The row's status.
 * @return string
 */
function mankai_privacy_pending_checkout_status( $status ) {
	$words  = array(
		'pending_payment' => __( 'Waiting for payment', 'mankai-crm' ),
		'paid'            => __( 'Paid, being recorded', 'mankai-crm' ),
		'completed'       => __( 'Paid, being recorded', 'mankai-crm' ),
		'cancelled'       => __( 'Cancelled', 'mankai-crm' ),
		'refunded'        => __( 'Refunded', 'mankai-crm' ),
	);
	$status = sanitize_key( (string) $status );
	return $words[ $status ] ?? $status;
}

/**
 * One row as export rows: what it is, then the values it holds about the person, each named.
 *
 * @param array<string,mixed> $row A pending checkout row.
 * @return array<int,array{name:string,value:string}>
 */
function mankai_privacy_pending_checkout_data( array $row ) {
	$kinds    = mankai_privacy_pending_checkout_kinds();
	$kind     = sanitize_key( (string) ( $row['_kind'] ?? '' ) );
	$created  = (int) ( $row['_created'] ?? 0 );
	$amount   = is_numeric( $row['amount'] ?? $row['extras_cost'] ?? null ) ? (string) ( $row['amount'] ?? $row['extras_cost'] ) : '';
	$shipping = is_array( $row['shipping'] ?? null ) ? array_filter( array_map( 'mankai_privacy_flatten_value', $row['shipping'] ) ) : array();
	$hold     = is_array( $row['hold'] ?? null ) ? $row['hold'] : array();
	$named    = array(
		array( __( 'Checkout', 'mankai-crm' ), $kinds[ $kind ] ?? $kind ),
		array( __( 'Status', 'mankai-crm' ), mankai_privacy_pending_checkout_status( (string) ( $row['status'] ?? 'pending_payment' ) ) ),
		array( __( 'Started', 'mankai-crm' ), $created > 0 ? mankai_privacy_export_time( gmdate( 'Y-m-d H:i:s', $created ), true ) : '' ),
		array( __( 'Amount', 'mankai-crm' ), trim( $amount . ' ' . strtoupper( (string) ( $row['currency'] ?? '' ) ) ) ),
		array( __( 'Buyer name', 'mankai-crm' ), (string) ( $row['buyer'] ?? '' ) ),
		array( __( 'Recipient email', 'mankai-crm' ), (string) ( $row['recipient'] ?? '' ) ),
		array( __( 'Gift message', 'mankai-crm' ), (string) ( $row['message'] ?? '' ) ),
		array( __( 'Shipping address', 'mankai-crm' ), implode( ', ', $shipping ) ),
		array( __( 'Date', 'mankai-crm' ), (string) ( $hold['date'] ?? '' ) ),
		array( __( 'Time', 'mankai-crm' ), (string) ( $hold['time'] ?? '' ) ),
	);
	$data     = array();
	foreach ( $named as $pair ) {
		if ( '' !== trim( (string) $pair[1] ) ) {
			$data[] = array(
				'name'  => $pair[0],
				'value' => (string) $pair[1],
			);
		}
	}
	return array_merge( $data, mankai_privacy_pending_checkout_answers( is_array( $row['post_data'] ?? null ) ? $row['post_data'] : array() ) );
}

/**
 * A booking form's fields as export rows: the person's name, address, phone and service first, then every other
 * answer, named from its field. The form's own workings (the page it came from, its action) and secrets are left out.
 *
 * @param array<string,mixed> $post The booking form as kept.
 * @return array<int,array{name:string,value:string}>
 */
function mankai_privacy_pending_checkout_answers( array $post ) {
	$type  = sanitize_key( (string) ( $post['session_type_key'] ?? '' ) );
	$label = '' !== $type && function_exists( 'mankai_get_session_type_label' ) ? (string) mankai_get_session_type_label( $type ) : '';
	$first = array(
		__( 'Email', 'mankai-crm' )   => (string) ( $post['client_email'] ?? '' ),
		__( 'Name', 'mankai-crm' )    => trim( (string) ( $post['client_fname'] ?? '' ) . ' ' . (string) ( $post['client_lname'] ?? '' ) ),
		__( 'Phone', 'mankai-crm' )   => (string) ( $post['client_phone'] ?? '' ),
		__( 'Service', 'mankai-crm' ) => '' !== $label ? $label : $type,
	);
	$rows  = array();
	foreach ( $first as $name => $value ) {
		if ( '' !== trim( $value ) ) {
			$rows[] = array(
				'name'  => (string) $name,
				'value' => $value,
			);
		}
	}
	$skip = array( 'client_email', 'client_fname', 'client_lname', 'client_phone', 'session_type_key', 'action', 'form_post_id', 'return_page', 'return_url' );
	foreach ( $post as $key => $value ) {
		$value = mankai_privacy_flatten_value( $value );
		if ( '' === $value || in_array( (string) $key, $skip, true ) || mankai_privacy_key_is_hidden( (string) $key ) ) {
			continue;
		}
		$rows[] = array(
			'name'  => mankai_privacy_key_label( (string) $key ),
			'value' => $value,
		);
	}
	return $rows;
}

/**
 * The export: every checkout waiting for payment that is about the address or its account.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page, from 1 (the first lists them all: unpaid rows go after 14 days).
 * @return array{data:array<int,array<string,mixed>>,done:bool}
 */
function mankai_privacy_export_pending_checkouts( $email, $page ) {
	$subject = mankai_privacy_subject( $email );
	$rows    = 1 === (int) $page && function_exists( 'mankai_pi_stripe_pending_of' ) ? mankai_pi_stripe_pending_of( $subject['email'], $subject['user_id'] ) : array();
	$items   = array();
	foreach ( $rows as $name => $row ) {
		$items[] = array(
			'group_id'    => 'mankai-pending-checkouts',
			'group_label' => __( 'Mankai checkouts waiting for payment', 'mankai-crm' ),
			'item_id'     => 'mankai-pending-checkout-' . substr( md5( (string) $name ), 0, 16 ),
			'data'        => mankai_privacy_pending_checkout_data( $row ),
		);
	}
	return array(
		'data' => $items,
		'done' => true,
	);
}

/**
 * The erase: the unpaid checkouts about the address or its account are deleted; a paid one still being recorded is
 * kept, and so is one started in the last day, which the client may still be paying.
 *
 * @param string $email Address on the request.
 * @param int    $page  Page, from 1 (the first does it all).
 * @return array<string,mixed>
 */
function mankai_privacy_erase_pending_checkouts( $email, $page ) {
	$subject = mankai_privacy_subject( $email );
	if ( $subject['staff'] ) {
		return mankai_privacy_refuse_staff();
	}
	$done     = 1 === (int) $page && function_exists( 'mankai_pi_stripe_pending_forget' ) ? mankai_pi_stripe_pending_forget( $subject['email'], $subject['user_id'] ) : array();
	$kept     = (int) ( $done['kept'] ?? 0 );
	$open     = (int) ( $done['open'] ?? 0 );
	$messages = $kept > 0 ? array( __( 'A paid checkout was kept until Mankai records its payment; recording it removes the details kept for the checkout.', 'mankai-crm' ) ) : array();
	if ( $open > 0 ) {
		$messages[] = __( 'A checkout started in the last day was kept, because it can still be paid. Erase the data again tomorrow to remove it.', 'mankai-crm' );
	}
	return mankai_privacy_erase_result( (int) ( $done['removed'] ?? 0 ) > 0, $kept + $open > 0, $messages, true );
}
