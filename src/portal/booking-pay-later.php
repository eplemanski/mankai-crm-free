<?php
/**
 * A booking on a site with no payment processor connected.
 *
 * A session type with a retainer (or one paid in full at booking) sends the visitor to a Payment step, and with no
 * processor that step could only say "is not configured": the client could not book at all. Now the booking goes
 * through without that step and nothing is charged. What it would have charged stays owed, exactly as before:
 * the session keeps its retainer, unpaid, from the session type (booking-submit-session.php), so the session page
 * shows it due and the Money pages count it. The client's confirmation says no payment was taken and that the
 * studio will be in touch about it; the studio's New booking email names the amount to collect. With a processor
 * connected nothing here changes anything.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether checkout can take a payment on this site: the active payment gateway has its credentials.
 *
 * @return bool True when it can (or the gateway code is not loaded, which leaves booking as it was).
 */
function mankai_bf_pay_later_processor_ready() {
	return mankai_portal_gateway_is_ready();
}

/**
 * A session type's booking payment settings with the charge left for later when no processor is connected.
 *
 * With a processor, or when the booking charges nothing, the settings come back as they are. Otherwise the Payment
 * step is turned off (payment_enabled false, payment_amount 0, the path a type with no deposit has always taken) and
 * what it would have charged is kept as pay_later_amount, with pay_later_mode (retainer or pay_in_full) and
 * pay_later_currency, for the confirmation and the studio's email.
 *
 * @param array<string,mixed> $settings Form settings after the session type's payment settings were filled in.
 * @return array<string,mixed>
 */
function mankai_bf_pay_later_settings( array $settings ) {
	unset( $settings['pay_later_amount'], $settings['pay_later_mode'], $settings['pay_later_currency'] );
	if ( empty( $settings['payment_enabled'] ) || mankai_bf_pay_later_processor_ready() ) {
		return $settings;
	}
	$settings['pay_later_amount']   = round( max( 0.0, (float) ( $settings['payment_amount'] ?? 0 ) ), 2 );
	$settings['pay_later_mode']     = 'pay_in_full' === ( $settings['booking_payment_mode'] ?? '' ) ? 'pay_in_full' : 'retainer';
	$settings['pay_later_currency'] = (string) ( $settings['payment_currency'] ?? '' );
	$settings['payment_enabled']    = false;
	$settings['payment_amount']     = 0.0;
	return $settings;
}

/**
 * An amount as the client and the studio read it ($1,250.00), or '' for none.
 *
 * @param float  $amount   Amount.
 * @param string $currency Currency code ('' for the site's).
 * @return string
 */
function mankai_bf_pay_later_money( $amount, $currency ) {
	$amount = (float) $amount;
	if ( $amount <= 0 ) {
		return '';
	}
	return (string) mankai_portal_format_money_plain( $amount, (string) $currency );
}

/**
 * What the client is told when the booking took no payment: nothing was charged, and the studio will be in touch.
 *
 * @param array<string,mixed> $later  pay_later_amount, pay_later_mode, pay_later_currency (from the settings or the session).
 * @param string              $studio Studio name ('' for "The studio").
 * @return string Plain text, translated; '' when the booking was not left for later.
 */
function mankai_bf_pay_later_client_note( array $later, $studio = '' ) {
	if ( ! isset( $later['pay_later_amount'] ) ) {
		return '';
	}
	$studio = trim( (string) $studio );
	$who    = '' !== $studio ? $studio : __( 'The studio', 'mankai-crm' );
	$money  = mankai_bf_pay_later_money( $later['pay_later_amount'], (string) ( $later['pay_later_currency'] ?? '' ) );
	if ( 'pay_in_full' === ( $later['pay_later_mode'] ?? '' ) ) {
		return '' !== $money
			/* translators: 1: studio name, 2: session total such as $250.00. */
			? sprintf( __( 'No payment was taken today. %1$s will be in touch about paying for your session (%2$s).', 'mankai-crm' ), $who, $money )
			/* translators: %s: studio name. */
			: sprintf( __( 'No payment was taken today. %s will be in touch about paying for your session.', 'mankai-crm' ), $who );
	}
	return '' !== $money
		/* translators: 1: studio name, 2: retainer amount such as $50.00. */
		? sprintf( __( 'No payment was taken today. %1$s will be in touch about your %2$s retainer.', 'mankai-crm' ), $who, $money )
		/* translators: %s: studio name. */
		: sprintf( __( 'No payment was taken today. %s will be in touch about your retainer.', 'mankai-crm' ), $who );
}

/**
 * The client note for a session type as booking reads it, worked out the way the booking page's own settings are.
 *
 * @param array<string,mixed> $session_type Session type row (as mankai_bf_session_type_for_booking() returns it).
 * @param string              $studio       Studio name.
 * @return string '' when a processor is connected or the booking charges nothing.
 */
function mankai_bf_pay_later_client_note_for_type( array $session_type, $studio = '' ) {
	if ( mankai_bf_pay_later_processor_ready() || ! $session_type || ! function_exists( 'mankai_fb_resolve_request_payment_settings' ) ) {
		return '';
	}
	$form = mankai_fb_resolve_request_payment_settings( array( 'settings' => array() ), $session_type, (string) ( $session_type['key'] ?? '' ) );
	return mankai_bf_pay_later_client_note( is_array( $form['settings'] ?? null ) ? $form['settings'] : array(), $studio );
}

/**
 * Keep on the session what its booking left for later, so the studio's email and a reload of the confirmation can say it.
 *
 * @param int                 $session_id Session post ID.
 * @param array<string,mixed> $settings   Form settings the booking was submitted with.
 * @return void
 */
function mankai_bf_pay_later_record( $session_id, array $settings ) {
	$session_id = absint( $session_id );
	if ( ! $session_id || ! isset( $settings['pay_later_amount'] ) ) {
		return;
	}
	update_post_meta(
		$session_id,
		'_mankai_booking_pay_later',
		array(
			'pay_later_amount'   => round( (float) $settings['pay_later_amount'], 2 ),
			'pay_later_mode'     => 'pay_in_full' === ( $settings['pay_later_mode'] ?? '' ) ? 'pay_in_full' : 'retainer',
			'pay_later_currency' => sanitize_text_field( (string) ( $settings['pay_later_currency'] ?? '' ) ),
		)
	);
}

/**
 * What a session's booking left for later, while it is still unpaid.
 *
 * @param int $session_id Session post ID.
 * @return array<string,mixed> The stored figures, or an empty array once the retainer (or the session) is paid.
 */
function mankai_bf_pay_later_for_session( $session_id ) {
	$session_id = absint( $session_id );
	$later      = $session_id ? get_post_meta( $session_id, '_mankai_booking_pay_later', true ) : array();
	if ( ! is_array( $later ) || ! isset( $later['pay_later_amount'] ) ) {
		return array();
	}
	$paid = 'pay_in_full' === ( $later['pay_later_mode'] ?? '' ) ? 'mankai_booking_paid_in_full' : 'mankai_retainer_paid';
	return get_post_meta( $session_id, $paid, true ) ? array() : $later;
}

/**
 * What the studio's New booking email says about a booking that took no payment ('' for any other booking).
 *
 * @param int $session_id Session post ID.
 * @return string Plain text, translated.
 */
function mankai_bf_pay_later_studio_note( $session_id ) {
	$later = mankai_bf_pay_later_for_session( $session_id );
	if ( ! $later ) {
		return '';
	}
	$money = mankai_bf_pay_later_money( $later['pay_later_amount'], (string) ( $later['pay_later_currency'] ?? '' ) );
	if ( 'pay_in_full' === ( $later['pay_later_mode'] ?? '' ) ) {
		return '' !== $money
			/* translators: %s: session total such as $250.00. */
			? sprintf( __( 'Not collected: the %s session total. No payment processor is connected, so nothing was charged at booking. Collect it from the client and record the payment on the session.', 'mankai-crm' ), $money )
			: __( 'Not collected: the session total. No payment processor is connected, so nothing was charged at booking. Collect it from the client and record the payment on the session.', 'mankai-crm' );
	}
	return '' !== $money
		/* translators: %s: retainer amount such as $50.00. */
		? sprintf( __( 'Not collected: the %s retainer. No payment processor is connected, so nothing was charged at booking. Collect it from the client and record the payment on the session.', 'mankai-crm' ), $money )
		: __( 'Not collected: the retainer. No payment processor is connected, so nothing was charged at booking. Collect it from the client and record the payment on the session.', 'mankai-crm' );
}
