<?php
/**
 * The booking form's reply, and the follow-up work that runs after it.
 *
 * Emails, workflows and the guest's sign-in code are slow (a mail server answers in its own time) and differ from one
 * booking to the next: a brand-new email sends a welcome and a confirmation, an email that already has an account sends
 * a code. If the reply waited for them, how long it took would tell a guest which of the two they were. So the reply
 * always goes first. With a finish function (PHP-FPM, LiteSpeed) the connection is closed with it. Without one, the
 * answer says how long it is and that the connection ends with it ("Content-Length" and "Connection: close"), so the
 * client has all of it and is done while the follow-up work carries on.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Queue follow-up work to run once the booking is committed.
 *
 * @param callable $task Task.
 */
function mankai_bf_defer( $task ) {
	if ( is_callable( $task ) ) {
		$GLOBALS['mankai_bf_deferred'][] = $task;
	}
}

/** Run queued follow-up work; one failing task never blocks the rest. */
function mankai_bf_run_deferred() {
	$tasks                         = isset( $GLOBALS['mankai_bf_deferred'] ) && is_array( $GLOBALS['mankai_bf_deferred'] ) ? $GLOBALS['mankai_bf_deferred'] : array();
	$GLOBALS['mankai_bf_deferred'] = array();
	foreach ( $tasks as $task ) {
		try {
			call_user_func( $task );
		} catch ( \Throwable $e ) {
			mankai_log( 'Mankai CRM: booking follow-up task failed: ' . $e->getMessage() );
		}
	}
}

/**
 * Send a JSON answer and let the client go, leaving the request running for whatever follows.
 *
 * Anything a booking handler printed before the answer (a stray notice) is dropped with the handler's own output
 * buffer (mankai_bf_ajax_buffered(): that buffer and any opened on top of it), so the length the client is told is
 * the answer's. A buffer below it, which other code opened, is left as it is; the answer's length is then not told,
 * since that buffer's content goes out with it. The caller carries on afterwards and ends the request itself.
 *
 * @param array<string,mixed> $payload The JSON body: success and data.
 * @param int                 $status  HTTP status.
 * @return void
 */
function mankai_bf_end_reply( array $payload, $status = 200 ) {
	ignore_user_abort( true );
	$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
	$size  = strlen( (string) wp_json_encode( $payload, $flags ) );
	$own   = (int) ( $GLOBALS['mankai_bf_output_level'] ?? 0 );
	while ( $own > 0 && ob_get_level() >= $own && ob_end_clean() ) {
		continue;
	}
	$alone  = 0 === ob_get_level();
	$finish = function_exists( 'fastcgi_finish_request' ) || function_exists( 'litespeed_finish_request' );
	if ( ! headers_sent() ) {
		header( 'Content-Type: application/json; charset=' . get_option( 'blog_charset' ) );
		status_header( (int) $status );
		nocache_headers();
		if ( ! $finish && $alone ) {
			// A compressed answer would not be the length told: this one goes out as it is.
			// phpcs:ignore WordPress.PHP.IniSet.Risky, Squiz.PHP.DiscouragedFunctions.Discouraged -- the answer's length is only true when it is not compressed on the way out.
			ini_set( 'zlib.output_compression', '0' );
			header( 'Content-Encoding: identity' );
			header( 'Content-Length: ' . $size );
			header( 'Connection: close' );
		}
	}
	echo wp_json_encode( $payload, $flags );
	flush();
	if ( function_exists( 'fastcgi_finish_request' ) ) {
		fastcgi_finish_request();
	} elseif ( function_exists( 'litespeed_finish_request' ) ) {
		litespeed_finish_request();
	}
}

/**
 * Send the committed booking's success reply, then run follow-up work.
 *
 * The client gets its answer before emails and workflows run, on every host (see the file's note), so a slow mail
 * server can no longer time the request out and make a saved booking look like a failure, or tell a guest whether
 * their email has an account. Server-side Stripe/PayPal completion has no client to answer: its work runs first.
 *
 * @param array<string,mixed> $data Success payload.
 */
function mankai_bf_send_success_after_commit( array $data ) {
	$internal = ! empty( $GLOBALS['mankai_bf_internal_stripe_complete'] ) || ! empty( $GLOBALS['mankai_bf_internal_paypal_complete'] );
	if ( $internal || ! function_exists( 'wp_doing_ajax' ) || ! wp_doing_ajax() ) {
		mankai_bf_run_deferred();
		wp_send_json_success( $data );
	}
	mankai_bf_end_reply(
		array(
			'success' => true,
			'data'    => $data,
		)
	);
	mankai_bf_run_deferred();
	exit;
}
