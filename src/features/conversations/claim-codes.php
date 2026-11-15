<?php
/**
 * Chat email claims are confirmed with a six-digit code the visitor types back into the chat.
 *
 * A confirmation link used to bind whoever had typed an address to the conversation of whoever opened the email (or
 * of a mail scanner that opened it), so a stranger could type a client's address and end up in that client's thread.
 * A code changes who has to act: the person with the inbox reads it, and only the browser that asked for it can use
 * it. The scheme is the client sign-in code's (src/features/login-customizer/login-code.php): six digits, kept only as
 * a keyed hash, one use, 15 minutes, five wrong tries, and per-email and per-IP budgets for sending and for trying.
 * The record also names the conversation and a keyed hash of the visitor id it was sent for, so typing the right code
 * from any other browser does nothing.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_CONV_CLAIM_CODE_TTL' ) ) {
	define( 'MANKAI_CONV_CLAIM_CODE_TTL', 15 * MINUTE_IN_SECONDS );
}

if ( ! defined( 'MANKAI_CONV_CLAIM_CODE_TRIES' ) ) {
	define( 'MANKAI_CONV_CLAIM_CODE_TRIES', 5 );
}

/**
 * Where a claim's code record is kept.
 *
 * @param int $claim_id Claim ID.
 * @return string
 */
function mankai_conv_claim_code_key( $claim_id ) {
	return 'mankai_conv_claim_code_' . absint( $claim_id );
}

/**
 * The keyed hash a code is kept as (the sign-in code's hash).
 *
 * @param string $salt Random salt of this code.
 * @param string $code Six digits.
 * @return string
 */
function mankai_conv_claim_code_hash( $salt, $code ) {
	return hash_hmac( 'sha256', (string) $salt . '|' . (string) $code, wp_salt( 'auth' ) );
}

/**
 * The keyed hash of the visitor id a code was sent for. Empty for no visitor, which no code ever matches.
 *
 * @param string $visitor_uuid Visitor id from the signed chat cookie.
 * @return string
 */
function mankai_conv_claim_code_visitor_hash( $visitor_uuid ) {
	$visitor_uuid = trim( (string) $visitor_uuid );
	return '' === $visitor_uuid ? '' : hash_hmac( 'sha256', 'conv-claim|' . $visitor_uuid, wp_salt( 'auth' ) );
}

/**
 * Spend one unit of a chat code budget for this address and for the visitor's IP: five codes an hour per address
 * (twenty per IP), ten tries an hour and twenty a day per address (thirty an hour per IP), as sign-in codes allow.
 *
 * @param string $what  'send' or 'try'.
 * @param string $email Claimed address.
 * @return bool Whether it is allowed.
 */
function mankai_conv_claim_code_budget( $what, $email ) {
	if ( ! function_exists( 'mankai_pi_rate_limit' ) ) {
		return true;
	}
	$send   = 'send' === $what;
	$email  = strtolower( sanitize_email( (string) $email ) );
	$ip     = function_exists( 'mankai_pi_client_ip' ) ? mankai_pi_client_ip() : '';
	$action = $send ? 'conv_code_send' : 'conv_code_try';
	if ( is_wp_error( mankai_pi_rate_limit( $action . '_email', array( $email ), $send ? 5 : 10, HOUR_IN_SECONDS ) ) ) {
		return false;
	}
	if ( ! $send && is_wp_error( mankai_pi_rate_limit( $action . '_email_day', array( $email ), 20, DAY_IN_SECONDS ) ) ) {
		return false;
	}
	return ! is_wp_error( mankai_pi_rate_limit( $action . '_ip', array( $ip ), $send ? 20 : 30, HOUR_IN_SECONDS ) );
}

/**
 * Make a new code for a claim, replacing any earlier one. The code is returned once, for the email, and never stored.
 *
 * @param int    $claim_id        Claim ID.
 * @param int    $conversation_id The claim's conversation.
 * @param string $visitor_uuid    Visitor id of the browser that asked.
 * @return string Six digits.
 */
function mankai_conv_claim_code_issue( $claim_id, $conversation_id, $visitor_uuid ) {
	$code = str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
	$salt = bin2hex( random_bytes( 16 ) );
	set_transient(
		mankai_conv_claim_code_key( $claim_id ),
		array(
			'hash'            => mankai_conv_claim_code_hash( $salt, $code ),
			'salt'            => $salt,
			'conversation_id' => absint( $conversation_id ),
			'visitor'         => mankai_conv_claim_code_visitor_hash( $visitor_uuid ),
			'expires'         => time() + MANKAI_CONV_CLAIM_CODE_TTL,
			'tries'           => 0,
		),
		MANKAI_CONV_CLAIM_CODE_TTL
	);
	return $code;
}

/**
 * Check a typed code. A right code from the browser it was sent for is used up; anything else counts a try, and the
 * last allowed wrong try, like an expired code, clears it.
 *
 * @param int    $claim_id        Claim ID.
 * @param int    $conversation_id Conversation the visitor's cookie opens.
 * @param string $visitor_uuid    Visitor id from the signed chat cookie.
 * @param string $code            What they typed.
 * @return string 'ok', 'wrong' or 'expired'.
 */
function mankai_conv_claim_code_check( $claim_id, $conversation_id, $visitor_uuid, $code ) {
	$key    = mankai_conv_claim_code_key( $claim_id );
	$record = get_transient( $key );
	if ( ! is_array( $record ) || empty( $record['hash'] ) || (int) ( $record['expires'] ?? 0 ) < time() ) {
		delete_transient( $key );
		return 'expired';
	}
	$code  = (string) preg_replace( '/\D/', '', (string) $code );
	$mine  = mankai_conv_claim_code_visitor_hash( $visitor_uuid );
	$bound = absint( $record['conversation_id'] ?? 0 ) === absint( $conversation_id ) && '' !== $mine && hash_equals( (string) ( $record['visitor'] ?? '' ), $mine );
	if ( $bound && 6 === strlen( $code ) && hash_equals( (string) $record['hash'], mankai_conv_claim_code_hash( (string) ( $record['salt'] ?? '' ), $code ) ) ) {
		delete_transient( $key );
		return 'ok';
	}
	$record['tries'] = (int) ( $record['tries'] ?? 0 ) + 1;
	if ( $record['tries'] >= MANKAI_CONV_CLAIM_CODE_TRIES ) {
		delete_transient( $key );
	} else {
		set_transient( $key, $record, max( 1, (int) $record['expires'] - time() ) );
	}
	return 'wrong';
}

/**
 * The conversation's claim that is waiting for its code, or null.
 *
 * @param int $conversation_id Conversation ID.
 * @return array<string,mixed>|null
 */
function mankai_conv_claim_code_pending_claim( $conversation_id ) {
	$claim = function_exists( 'mankai_conv_claim_latest' ) ? mankai_conv_claim_latest( absint( $conversation_id ) ) : null;
	return is_array( $claim ) && 'pending' === (string) ( $claim['state'] ?? '' ) ? $claim : null;
}

/**
 * Confirm the visitor's own pending claim with the code they typed, then bind the address the way a verified claim
 * always did (promote this chat, or merge it into the contact's own thread) and give this browser, and only this
 * browser, the session for the conversation it now belongs to.
 *
 * @param int    $conversation_id Conversation the visitor's chat cookie opens.
 * @param string $visitor_uuid    Visitor id from the signed chat cookie.
 * @param string $code            What they typed.
 * @return array{ok:bool,reason?:string,identity_state?:string,conversation_id?:int,outcome?:string,participant_id?:int}
 */
function mankai_conv_confirm_email_claim_code( $conversation_id, $visitor_uuid, $code ) {
	$conversation_id = absint( $conversation_id );
	$claim           = $conversation_id ? mankai_conv_claim_code_pending_claim( $conversation_id ) : null;
	if ( ! is_array( $claim ) ) {
		return array(
			'ok'     => false,
			'reason' => 'expired',
		);
	}
	if ( ! mankai_conv_claim_code_budget( 'try', (string) ( $claim['email'] ?? '' ) ) ) {
		return array(
			'ok'     => false,
			'reason' => 'rate',
		);
	}
	$checked = mankai_conv_claim_code_check( absint( $claim['id'] ), $conversation_id, $visitor_uuid, $code );
	if ( 'ok' !== $checked ) {
		return array(
			'ok'     => false,
			'reason' => $checked,
		);
	}
	$verified = function_exists( 'mankai_conv_claim_verify_pending' ) ? mankai_conv_claim_verify_pending( absint( $claim['id'] ), $conversation_id ) : array();
	if ( empty( $verified['ok'] ) ) {
		return array(
			'ok'     => false,
			'reason' => 'expired',
		);
	}
	mankai_conv_claim_code_start_session( $verified );
	return $verified;
}

/**
 * Why a code was refused, in words the visitor can act on.
 *
 * @param string $reason mankai_conv_confirm_email_claim_code() reason.
 * @return array{0:string,1:string,2:int} The reason (wrong, rate or expired), its words and an HTTP status.
 */
function mankai_conv_claim_code_refusal( $reason ) {
	$words  = array(
		'wrong'   => __( 'That code is not right. Check the email and try again.', 'mankai-crm' ),
		'rate'    => __( 'Too many tries. Please wait a while, then send a new code.', 'mankai-crm' ),
		'expired' => __( 'That code has expired. Send a new code and try again.', 'mankai-crm' ),
	);
	$reason = isset( $words[ $reason ] ) ? (string) $reason : 'expired';
	return array( $reason, $words[ $reason ], 'rate' === $reason ? 429 : 400 );
}

/**
 * After a confirmed code: this browser gets a session for the live conversation and its chat cookie points there.
 *
 * @param array<string,mixed> $verified mankai_conv_claim_verify_pending() result.
 * @return void
 */
function mankai_conv_claim_code_start_session( array $verified ) {
	$live = absint( $verified['conversation_id'] ?? 0 );
	$pid  = absint( $verified['participant_id'] ?? 0 );
	if ( ! $live ) {
		return;
	}
	if ( ! $pid && function_exists( 'mankai_conv_claim_client_participant_id' ) ) {
		$pid = absint( mankai_conv_claim_client_participant_id( $live ) );
	}
	if ( $pid && function_exists( 'mankai_conv_start_session_for_participant' ) ) {
		mankai_conv_start_session_for_participant( $live, $pid );
	}
	$payload = function_exists( 'mankai_conv_public_visitor_payload' ) ? mankai_conv_public_visitor_payload() : null;
	if ( is_array( $payload ) && empty( $payload['unsigned'] ) && function_exists( 'mankai_conv_public_write_visitor_cookie' ) ) {
		$payload['conversation_id'] = $live;
		mankai_conv_public_write_visitor_cookie( $payload );
	}
}

/**
 * Email a new code for the visitor's own pending claim. Says nothing either way.
 *
 * @param int    $conversation_id Conversation the visitor's chat cookie opens.
 * @param string $visitor_uuid    Visitor id from the signed chat cookie.
 * @return array{ok:true,message:string}
 */
function mankai_conv_resend_email_claim_code( $conversation_id, $visitor_uuid ) {
	$conversation_id = absint( $conversation_id );
	$claim           = $conversation_id ? mankai_conv_claim_code_pending_claim( $conversation_id ) : null;
	$email           = is_array( $claim ) ? (string) ( $claim['email'] ?? '' ) : '';
	if ( '' !== $email && '' !== trim( (string) $visitor_uuid ) && mankai_conv_claim_code_budget( 'send', $email ) ) {
		$code = mankai_conv_claim_code_issue( absint( $claim['id'] ), $conversation_id, $visitor_uuid );
		mankai_conv_claim_send_verify_mail( $email, $code, $conversation_id );
	}
	return mankai_conv_claim_accepted_result();
}
