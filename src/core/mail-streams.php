<?php
/**
 * The two streams of mankai_mail(): `service` (the default: every email the studio's work sends, invoices, booking
 * confirmations, replies) and `marketing` (an email that sells).
 *
 * Before a send, mankai_mail() asks the suppression list (src/features/consent/suppression.php) whether the address
 * may get mail on the send's stream. A blocked send returns false, is not retried, writes no delivery-log row, and
 * fires `mankai_mail_suppressed`. A `marketing` opt-out never stops service mail; a hard bounce or an address that
 * does not work (stream `all`) stops both.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The stream a send belongs to.
 *
 * @param array<string,mixed> $args mankai_mail() arguments (`stream`), or a retry's payload.
 * @return string `marketing` or `service`.
 */
function mankai_mail_stream( array $args ) {
	return 'marketing' === ( $args['stream'] ?? '' ) ? 'marketing' : 'service';
}

/**
 * Whether the suppression list stops this send. When it does, says so on `mankai_mail_suppressed`.
 *
 * @param string              $to   Recipient address.
 * @param array<string,mixed> $args mankai_mail() arguments.
 * @return bool True when the send must not go.
 */
function mankai_mail_stream_refused( $to, array $args ) {
	if ( ! function_exists( 'mankai_suppression_blocks' ) ) {
		return false;
	}
	$stream  = mankai_mail_stream( $args );
	$reasons = mankai_suppression_blocks( (string) $to, $stream );
	if ( array() === $reasons ) {
		return false;
	}
	/**
	 * A send the suppression list stopped. Nothing went out, nothing was logged, nothing will be retried.
	 *
	 * @param string              $to_hash sha256 of the lower-cased address (the delivery log's to_hash).
	 * @param string              $stream  `service` or `marketing`.
	 * @param string[]            $reasons Why (unsubscribed, complained, bounced, invalid, manual).
	 * @param array<string,mixed> $args    The send's mankai_mail() arguments.
	 */
	do_action( 'mankai_mail_suppressed', mankai_mail_to_hash( (string) $to ), $stream, $reasons, $args );
	return true;
}
