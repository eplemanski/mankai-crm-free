<?php
/**
 * The booking AJAX replies' output buffer: opened and closed around a public booking handler's work.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Run a public booking AJAX handler's work inside its own output buffer, so stray output cannot corrupt the JSON.
 *
 * The buffer is opened here and closed here: when the work returns, and when the handler answers through
 * wp_send_json_*() or wp_die(), whose ending is turned back into this function while the work runs
 * (mankai_bf_ajax_die_handler()), so the buffer is closed before WordPress ends the request. Only a handler that calls
 * exit itself, an uncaught error and a fatal leave the work without coming back here; the shutdown function this
 * function registers closes the buffer then. Either way it is flushed through mankai_bf_ajax_output_filter(): stray
 * notices are dropped and a fatal (an uncaught error included, whose message is printed after the work is left)
 * becomes JSON. Nothing is left for PHP to flush, and no buffer below this one (another plugin's) is touched.
 * Nothing is buffered for a replay run inside another request (a payment that already happened), or off AJAX.
 *
 * @param callable $work The handler's work.
 * @return mixed What the work returns.
 * @throws Error An error the work threw, other than the handover from mankai_bf_ajax_die_handler().
 */
function mankai_bf_ajax_buffered( callable $work ) {
	if ( ! empty( $GLOBALS['mankai_bf_internal_stripe_complete'] ) || ! empty( $GLOBALS['mankai_bf_internal_paypal_complete'] ) ) {
		return $work();
	}
	if ( ! function_exists( 'wp_doing_ajax' ) || ! wp_doing_ajax() || ! empty( $GLOBALS['mankai_bf_output_guard_on'] ) ) {
		return $work();
	}
	$GLOBALS['mankai_bf_output_guard_on'] = true;
	ob_start( 'mankai_bf_ajax_output_filter' );
	$level                             = ob_get_level();
	$GLOBALS['mankai_bf_output_level'] = $level; // mankai_bf_end_reply() answers early from this buffer up only.
	// Closes this buffer (and any a handler opened on top of it and left), once. Called below when the work returns,
	// and at shutdown when the handler ended the request itself: wp_send_json_*() and exit end it before the work
	// returns. Shutdown functions run before PHP's own end-of-request flush and after WordPress's fatal error handler,
	// whose page is then still inside this buffer for mankai_bf_ajax_output_filter() to turn into JSON.
	$closed = false;
	$close  = static function () use ( $level, &$closed ) {
		if ( $closed ) {
			return;
		}
		$closed                               = true;
		$GLOBALS['mankai_bf_output_guard_on'] = false;
		unset( $GLOBALS['mankai_bf_output_level'] );

		$open = ob_get_status( true );
		if ( ob_get_level() < $level || 'mankai_bf_ajax_output_filter' !== ( $open[ $level - 1 ]['name'] ?? '' ) ) {
			return; // Already closed (mankai_bf_end_reply() empties every buffer before it answers early).
		}
		while ( ob_get_level() >= $level && ob_end_flush() ) {
			continue;
		}
	};
	register_shutdown_function( $close );
	$die = static function () {
		return 'mankai_bf_ajax_die_handler';
	};
	add_filter( 'wp_die_ajax_handler', $die, PHP_INT_MAX );
	$ended = null;
	try {
		$result = $work(); // Another exception is left to the shutdown close, so the error it prints is turned into JSON.
	} catch ( Error $e ) {
		if ( 'mankai_bf_ajax_ended' !== $e->getMessage() ) {
			throw $e;
		}
		$ended  = $GLOBALS['mankai_bf_ajax_die_args'] ?? array();
		$result = null;
	} finally {
		remove_filter( 'wp_die_ajax_handler', $die, PHP_INT_MAX );
	}
	$close();
	if ( is_array( $ended ) ) {
		unset( $GLOBALS['mankai_bf_ajax_die_args'] );
		// The buffer is closed: WordPress's own handler ends the request now, with the words the handler gave wp_die().
		wp_die( ...array_values( $ended ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- passed on unchanged from the handler's own wp_die() call, which WordPress's handler escapes as before.
	}
	return $result;
}

/**
 * The wp_die() handler while a booking handler's work runs (mankai_bf_ajax_buffered()): the ending is handed back to
 * mankai_bf_ajax_buffered(), which closes its buffer and calls wp_die() again with the same words.
 *
 * @param mixed $message Message.
 * @param mixed $title   Title.
 * @param mixed $args    Arguments.
 * @return void
 * @throws Error Always, to leave the work.
 */
function mankai_bf_ajax_die_handler( $message = '', $title = '', $args = array() ) {
	$GLOBALS['mankai_bf_ajax_die_args'] = array( $message, $title, $args );
	throw new Error( 'mankai_bf_ajax_ended' );
}

/**
 * Output handler for mankai_bf_ajax_buffered(): drops notices/warnings printed
 * before the JSON body and turns a fatal error page into a JSON error.
 *
 * @param string $buffer Buffered output.
 * @param int    $phase  PHP_OUTPUT_HANDLER_* bitmask.
 * @return string
 */
function mankai_bf_ajax_output_filter( $buffer, $phase = 0 ) {
	if ( ! is_string( $buffer ) || '' === $buffer ) {
		return $buffer;
	}
	$pos = strpos( $buffer, '{"success":' );
	if ( false !== $pos ) {
		return 0 === $pos ? $buffer : substr( $buffer, $pos );
	}
	if ( ! ( $phase & PHP_OUTPUT_HANDLER_FINAL ) ) {
		return $buffer;
	}
	$trim = trim( $buffer );
	if ( '-1' === $trim || '0' === $trim ) {
		return $buffer;
	}
	$err   = error_get_last();
	$fatal = is_array( $err ) && in_array( (int) ( $err['type'] ?? 0 ), array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_RECOVERABLE_ERROR, E_USER_ERROR ), true );
	if ( ! $fatal && false === stripos( $buffer, 'critical error' ) ) {
		return $buffer;
	}
	$json = function_exists( 'wp_json_encode' ) ? 'wp_json_encode' : 'json_encode';
	return (string) $json(
		array(
			'success' => false,
			'data'    => array(
				'message' => function_exists( '__' )
					? __( 'The website hit an error while saving. Your answers are still on this page. Please try again in a moment, and contact the studio if it keeps happening.', 'mankai-crm' )
					: 'The website hit an error while saving. Please try again in a moment.',
				'code'    => 'cp_bf_server_error',
			),
		)
	);
}

// The admin-ajax entry of each public booking handler: the handler itself runs inside its own output buffer. Other
// code (and a payment replayed in-process) calls the handler directly and is not buffered.

/**
 * The admin-ajax entry of mankai_bf_ajax_pp_create_order(), run in its own output buffer.
 *
 * @return void
 */
function mankai_bf_ajax_pp_create_order_buffered() {
	mankai_bf_ajax_buffered( 'mankai_bf_ajax_pp_create_order' );
}

/**
 * The admin-ajax entry of mankai_bf_refresh_payment_config(), run in its own output buffer.
 *
 * @return void
 */
function mankai_bf_ajax_refresh_payment_config_buffered() {
	mankai_bf_ajax_buffered( 'mankai_bf_refresh_payment_config' );
}

/**
 * The admin-ajax entry of mankai_bf_ajax_submit_form(), run in its own output buffer.
 *
 * @return void
 */
function mankai_bf_ajax_submit_form_buffered() {
	mankai_bf_ajax_buffered( 'mankai_bf_ajax_submit_form' );
}

/**
 * The admin-ajax entry of mankai_bf_ajax_claim_confirm(), run in its own output buffer.
 *
 * @return void
 */
function mankai_bf_ajax_claim_confirm_buffered() {
	mankai_bf_ajax_buffered( 'mankai_bf_ajax_claim_confirm' );
}

/**
 * The admin-ajax entry of mankai_bf_ajax_session(), run in its own output buffer.
 *
 * @return void
 */
function mankai_bf_ajax_session_buffered() {
	mankai_bf_ajax_buffered( 'mankai_bf_ajax_session' );
}

/**
 * The admin-ajax entry of mankai_bf_ajax_release_hold(), run in its own output buffer.
 *
 * @return void
 */
function mankai_bf_ajax_release_hold_buffered() {
	mankai_bf_ajax_buffered( 'mankai_bf_ajax_release_hold' );
}

/**
 * The admin-ajax entry of mankai_bf_ajax_contract_preview(), run in its own output buffer.
 *
 * @return void
 */
function mankai_bf_ajax_contract_preview_buffered() {
	mankai_bf_ajax_buffered( 'mankai_bf_ajax_contract_preview' );
}
