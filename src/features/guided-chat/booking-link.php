<?php
/**
 * Guided chat: what the booking page does with a link from the chat.
 *
 * A link carries `date`, `time` and, when the chat is holding that time, a signed `hold` token. The booking page
 * moves to that day and picks the time (assets/js/booking-chat-link.js, as the visitor would). The hold token is only
 * believed when it is signed by this site, unexpired, and the time is still held in the booking calendar; then the
 * page's checkout re-enters that hold instead of competing with it. Anything else about the link is ignored.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the booking page may trust from the link it was opened with.
 *
 * @return array{date:string,time:string,holdOwner:string} Empty strings for whatever is missing or not valid.
 */
function mankai_gchat_booking_link_args() {
	$out = array(
		'date'      => '',
		'time'      => '',
		'holdOwner' => '',
	);
	// A link from the chat carries no nonce: the date and time are checked against the booking window, the hold token is signed.
	$date = mankai_request_get_text( 'date' );
	$time = mankai_request_get_text( 'time' );
	$hold = mankai_request_get_text( 'hold' );
	if ( ! mankai_gchat_date_in_window( $date ) ) {
		return $out;
	}
	$out['date'] = $date;
	if ( preg_match( '/^\d{1,2}:\d{2}$/', $time ) ) {
		$out['time'] = str_pad( $time, 5, '0', STR_PAD_LEFT );
	}
	$held = '' !== $hold ? mankai_gchat_hold_from_link( $hold ) : null;
	if ( $held && $held['date'] === $out['date'] && $held['time'] === $out['time'] ) {
		$out['holdOwner'] = $held['secret'];
	}
	return $out;
}

/**
 * Loads the small script that lands a chat link on the booking page, when the link names a day.
 *
 * @return void
 */
function mankai_gchat_booking_link_enqueue() {
	$args = mankai_gchat_booking_link_args();
	if ( '' === $args['date'] || ! defined( 'MANKAI_PORTAL_FILE' ) ) {
		return;
	}
	wp_enqueue_script( 'mankai-booking-chat-link', mankai_gchat_asset_url( 'assets/js/booking-chat-link.js' ), array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the file version is in the URL.
	wp_localize_script( 'mankai-booking-chat-link', 'mankaiBookingChatLink', $args );
}
