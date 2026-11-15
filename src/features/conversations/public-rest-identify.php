<?php
/**
 * The chat visitor gives a name and email, and proves the email with a code.
 *
 * `POST /public/conversation/identify` starts an email claim on the visitor's thread (Phase 02), which emails a
 * six-digit code to whatever address was typed. `POST /public/conversation/confirm` takes that code back, and only
 * from the browser it was sent for (claim-codes.php); `POST /public/conversation/resend` mails a new one. A page on
 * another site that made the visitor's browser post here could otherwise start or answer a claim on that visitor's
 * thread, so every one of these must come from this site and carry the thread's CSRF token, which the widget sends.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * POST /public/conversation/identify
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mankai_conv_public_rest_identify( $request ) {
	$started = microtime( true );
	$payload = mankai_conv_public_visitor_payload();
	$uuid    = is_array( $payload ) ? (string) ( $payload['visitor_uuid'] ?? '' ) : '';
	$rate    = mankai_conv_public_rate_limit( 'conv_public_identify', $uuid, 5, 900 );
	if ( is_wp_error( $rate ) ) {
		if ( function_exists( 'mankai_conv_token_pad_response' ) ) {
			mankai_conv_token_pad_response( $started );
		}
		return mankai_conv_public_rest_err( $rate );
	}

	$cid = is_array( $payload ) ? mankai_conv_public_resume_conversation_id( $payload ) : 0;
	if ( $cid && ! mankai_conv_public_write_request_ok( $cid, $request ) ) {
		return mankai_conv_public_csrf_refusal();
	}
	$email = sanitize_email( (string) mankai_conv_public_param( $request, 'email', '' ) );
	$name  = sanitize_text_field( (string) mankai_conv_public_param( $request, 'name', '' ) );

	$accepted = function_exists( 'mankai_conv_claim_accepted_result' )
		? mankai_conv_claim_accepted_result()
		: array(
			'ok'      => true,
			'message' => __( 'If that email is valid, a 6-digit code is on its way.', 'mankai-crm' ),
		);

	if ( $cid && $email && function_exists( 'mankai_conv_submit_email_claim' ) ) {
		$claim = mankai_conv_submit_email_claim( $cid, $email, $uuid );
		if ( ! is_wp_error( $claim ) ) {
			mankai_conv_public_identify_side_effects( $cid, $email, $name );
		}
	}

	if ( function_exists( 'mankai_conv_token_pad_response' ) ) {
		mankai_conv_token_pad_response( $started );
	} elseif ( function_exists( 'mankai_conv_rest_claim_pad' ) ) {
		mankai_conv_rest_claim_pad( $started );
	}

	return mankai_conv_public_rest_ok( $accepted );
}

/**
 * The visitor's own thread for a code request (confirm or resend), or the error that ends the request.
 *
 * @param WP_REST_Request|array<string,mixed> $request Request.
 * @param string                              $action  Rate-limit budget name.
 * @return array{cid:int,uuid:string}|WP_Error
 */
function mankai_conv_public_code_request( $request, $action ) {
	$payload = mankai_conv_public_visitor_payload();
	$uuid    = is_array( $payload ) && empty( $payload['unsigned'] ) ? (string) ( $payload['visitor_uuid'] ?? '' ) : '';
	$rate    = mankai_conv_public_rate_limit( $action, $uuid, 10, 600 );
	if ( is_wp_error( $rate ) ) {
		return mankai_conv_public_rest_err( $rate );
	}
	$cid = '' !== $uuid ? mankai_conv_public_resume_conversation_id( $payload ) : 0;
	if ( ! $cid ) {
		return mankai_conv_public_rest_err( new WP_Error( 'cp_conv_rest_forbidden', __( 'No conversation to confirm.', 'mankai-crm' ), array( 'status' => 403 ) ) );
	}
	if ( ! mankai_conv_public_write_request_ok( $cid, $request ) ) {
		return mankai_conv_public_csrf_refusal();
	}
	return array(
		'cid'  => $cid,
		'uuid' => $uuid,
	);
}

/**
 * What a confirmed code answers: the thread the visitor is now on (a merge moves them to the contact's own), its
 * state and a fresh CSRF token. A refused code says only why, in words the visitor can act on.
 *
 * @param array<string,mixed> $result mankai_conv_confirm_email_claim_code() result.
 * @return WP_REST_Response|WP_Error
 */
function mankai_conv_public_code_answer( array $result ) {
	if ( empty( $result['ok'] ) ) {
		list( $code, $words, $status ) = mankai_conv_claim_code_refusal( (string) ( $result['reason'] ?? '' ) );
		return mankai_conv_public_rest_err( new WP_Error( 'cp_conv_code_' . $code, $words, array( 'status' => $status ) ) );
	}
	$cid  = absint( $result['conversation_id'] ?? 0 );
	$conv = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $cid ) : null;
	$out  = array(
		'ok'              => true,
		'conversation_id' => $cid,
		'message'         => __( 'Thanks, your email is confirmed.', 'mankai-crm' ),
	);
	if ( is_array( $conv ) ) {
		$out = array_merge( $out, mankai_conv_public_conversation_meta( $conv ) );
	}
	if ( function_exists( 'mankai_conv_csrf_token' ) ) {
		$out['csrf'] = mankai_conv_csrf_token( $cid );
	}
	return mankai_conv_public_rest_ok( $out );
}

/**
 * POST /public/conversation/confirm
 *
 * @param WP_REST_Request|array<string,mixed> $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mankai_conv_public_rest_confirm( $request ) {
	$asked = mankai_conv_public_code_request( $request, 'conv_public_confirm' );
	if ( ! is_array( $asked ) ) {
		return $asked;
	}
	$code = sanitize_text_field( (string) mankai_conv_public_param( $request, 'code', '' ) );
	return mankai_conv_public_code_answer( mankai_conv_confirm_email_claim_code( $asked['cid'], $asked['uuid'], $code ) );
}

/**
 * POST /public/conversation/resend
 *
 * @param WP_REST_Request|array<string,mixed> $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mankai_conv_public_rest_resend( $request ) {
	$asked = mankai_conv_public_code_request( $request, 'conv_public_resend' );
	if ( ! is_array( $asked ) ) {
		return $asked;
	}
	return mankai_conv_public_rest_ok( mankai_conv_resend_email_claim_code( $asked['cid'], $asked['uuid'] ) );
}
