<?php
/**
 * An AJAX handler's JSON answer, built inside an output buffer that is opened and closed around the work only.
 *
 * A handler that has to keep stray output (a notice another plugin prints) out of its JSON hands its work to
 * mankai_ajax_send_buffered(). The work returns its answer (mankai_ajax_answer()) instead of ending the request, so the
 * buffer is closed before anything is sent, on every path: a refusal, a success, and an exception.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The answer an AJAX handler's work returns to mankai_ajax_send_buffered().
 *
 * @param bool     $success Whether it is wp_send_json_success() or wp_send_json_error().
 * @param mixed    $data    The answer's data.
 * @param int|null $status  HTTP status; null for WordPress's default.
 * @return array{success:bool,data:mixed,status:int|null}
 */
function mankai_ajax_answer( $success, $data = null, $status = null ) {
	return array(
		'success' => (bool) $success,
		'data'    => $data,
		'status'  => null === $status ? null : (int) $status,
	);
}

/**
 * Run the work inside its own output buffer and return its answer. The buffer is opened and closed here: whatever the
 * work printed is discarded, a buffer it opened and left open with it, and an exception still closes it.
 *
 * @param callable $work Returns mankai_ajax_answer(); never ends the request itself.
 * @return array{success:bool,data:mixed,status:int|null}
 */
function mankai_ajax_buffered_answer( callable $work ) {
	ob_start();
	$level = ob_get_level();
	try {
		$answer = $work();
	} finally {
		while ( ob_get_level() >= $level && ob_end_clean() ) {
			continue;
		}
	}
	return is_array( $answer ) && isset( $answer['success'] ) ? $answer : mankai_ajax_answer( false, null, 500 );
}

/**
 * Send the work's answer as JSON, once its output buffer is closed (mankai_ajax_buffered_answer()).
 *
 * @param callable $work Returns mankai_ajax_answer().
 * @return void
 */
function mankai_ajax_send_buffered( callable $work ) {
	$answer = mankai_ajax_buffered_answer( $work );
	if ( $answer['success'] ) {
		wp_send_json_success( $answer['data'], $answer['status'] );
	}
	wp_send_json_error( $answer['data'], $answer['status'] );
}
