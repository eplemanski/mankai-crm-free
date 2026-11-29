<?php
/**
 * Undo after delete, like Gmail: a delete shows "Session deleted" with an Undo button and a countdown of
 * about eight seconds; Undo brings the record back exactly as it was, and when the time is up the delete is
 * final, as it always was.
 *
 * How a delete adopts it:
 *   1. A feature registers its kind with the `mankai_undo_kinds` filter (a `restore` callable, optionally
 *      `can` and `finalize`; src/shared/undo-delete-posts.php builds the usual one for records kept in the
 *      WordPress trash). The registering file loads on every admin request, so the Undo request can find it.
 *   2. The delete does its work in a way that can be reversed (the WordPress trash, or a copy of what it
 *      removed in the `snapshot`) and calls mankai_undo_register(). Nothing that reaches a client (an
 *      email, a notice) may happen before the window closes: it belongs in `finalize`.
 *   3. The page that answers shows the toast: a redirect carries `cp_undo=<token>` (mankai_undo_url_args()),
 *      an AJAX answer carries mankai_undo_payload() and assets/js/cp-undo.js offers it.
 *
 * The record is one option row (undo-store.php) bound to the user who deleted. Undo needs the user's nonce,
 * the token, the same permission as the delete and an unexpired window (MANKAI_UNDO_WINDOW), and works once:
 * a second click says it is already restored. When the window closes, a scheduled event (and, as a back-up,
 * the next admin request) runs the kind's `finalize`, which is where a hard delete finally happens, so a
 * browser closed during the countdown leaves nothing half-done.
 *
 * Sites that keep no trash (EMPTY_TRASH_DAYS = 0) get no undo: mankai_undo_available() is false and the
 * delete keeps its confirm dialog.
 *
 * Loaded from shell/loader.php (on every request, so the AJAX handler and the scheduled event exist).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/undo-store.php';
require_once __DIR__ . '/undo-delete-posts.php';

/**
 * Seconds the Undo toast counts down.
 */
const MANKAI_UNDO_SECONDS = 8;

/**
 * Seconds after a delete that the server still takes an Undo: the toast's eight, the page load a redirect
 * adds, and the time hovering over the toast holds the countdown.
 */
const MANKAI_UNDO_WINDOW = 60;

/**
 * The event that makes a delete final once its window has closed.
 */
const MANKAI_UNDO_FINALIZE_EVENT = 'mankai_undo_finalize';

add_action( 'wp_ajax_mankai_undo_delete', 'mankai_undo_ajax_restore' );
add_action( MANKAI_UNDO_FINALIZE_EVENT, 'mankai_undo_finalize' );
add_action( 'admin_init', 'mankai_undo_maybe_sweep' );
add_action( 'admin_enqueue_scripts', 'mankai_undo_enqueue_script', 40 );

/**
 * Whether deletes can be taken back on this site: it keeps a trash.
 *
 * @return bool
 */
function mankai_undo_available() {
	$kept = ! defined( 'EMPTY_TRASH_DAYS' ) || (int) EMPTY_TRASH_DAYS > 0;
	/**
	 * Turns undo off (or on) for the whole site.
	 *
	 * @param bool $kept Whether the site keeps a trash.
	 */
	return (bool) apply_filters( 'mankai_undo_available', $kept );
}

/**
 * Seconds a delete can be taken back.
 *
 * @return int
 */
function mankai_undo_window() {
	return max( 5, (int) apply_filters( 'mankai_undo_window', MANKAI_UNDO_WINDOW ) );
}

/**
 * The kinds of record that can be restored, as features register them.
 *
 * @return array<string,array<string,mixed>> kind => restore (callable), can (callable, default manage_options), finalize (callable, optional).
 */
function mankai_undo_kinds() {
	$kinds = apply_filters( 'mankai_undo_kinds', array() );
	return is_array( $kinds ) ? $kinds : array();
}

/**
 * One registered kind.
 *
 * @param string $kind Kind key.
 * @return array<string,mixed>|null
 */
function mankai_undo_kind( $kind ) {
	$kinds = mankai_undo_kinds();
	return isset( $kinds[ $kind ] ) && is_array( $kinds[ $kind ] ) && is_callable( $kinds[ $kind ]['restore'] ?? null ) ? $kinds[ $kind ] : null;
}

/**
 * Whether the signed-in user may undo a delete: the permission the kind's delete needs.
 *
 * @param array<string,mixed> $kind   The registered kind.
 * @param array<string,mixed> $record The undo record.
 * @return bool
 */
function mankai_undo_user_can( array $kind, array $record ) {
	if ( is_callable( $kind['can'] ?? null ) ) {
		return (bool) call_user_func( $kind['can'], $record );
	}
	return current_user_can( 'manage_options' );
}

/**
 * The ids of the records a delete took: post IDs as integers, keys (a session type's, a coupon's) as clean strings.
 *
 * @param array<int,int|string> $ids Raw ids.
 * @return array<int,int|string>
 */
function mankai_undo_clean_ids( array $ids ) {
	$clean = array();
	foreach ( $ids as $id ) {
		$id = is_int( $id ) || ( is_string( $id ) && ctype_digit( $id ) ) ? absint( $id ) : (string) preg_replace( '/[^A-Za-z0-9_.-]/', '', (string) $id );
		if ( '' !== (string) $id && 0 !== $id && ! in_array( $id, $clean, true ) ) {
			$clean[] = $id;
		}
	}
	return $clean;
}

/**
 * Keep what a delete needs to be taken back, and start the clock.
 *
 * Call it after the delete has been done in a reversible way (the WordPress trash, or a snapshot taken).
 *
 * @param string                $kind     Registered kind.
 * @param array<int,int|string> $ids    The records deleted.
 * @param array<string,mixed>   $snapshot Whatever the kind's restore needs besides the ids.
 * @param string                $label    The toast's words ("Session deleted").
 * @return array{token:string,label:string,seconds:int}|null Null when this delete cannot be undone: the caller then keeps its confirm and its old message.
 */
function mankai_undo_register( $kind, array $ids, array $snapshot = array(), $label = '' ) {
	$ids = mankai_undo_clean_ids( $ids );
	if ( ! $ids || ! mankai_undo_available() || null === mankai_undo_kind( (string) $kind ) || ! get_current_user_id() ) {
		return null;
	}
	$now    = time();
	$token  = mankai_undo_store_new_token();
	$record = array(
		'token'    => $token,
		'kind'     => (string) $kind,
		'ids'      => $ids,
		'snapshot' => $snapshot,
		'user'     => (int) get_current_user_id(),
		'created'  => $now,
		'touched'  => $now,
		'expires'  => $now + mankai_undo_window(),
		'state'    => 'pending',
		'label'    => (string) $label,
	);
	if ( ! mankai_undo_store_add( $token, $record ) ) {
		return null;
	}
	if ( function_exists( 'wp_schedule_single_event' ) ) {
		wp_schedule_single_event( $record['expires'] + 10, MANKAI_UNDO_FINALIZE_EVENT, array( $token ) );
	}
	return mankai_undo_payload( $record );
}

/**
 * What the page needs to offer the Undo toast for a record.
 *
 * @param array<string,mixed> $record The undo record.
 * @return array{token:string,label:string,seconds:int}
 */
function mankai_undo_payload( array $record ) {
	return array(
		'token'   => (string) $record['token'],
		'label'   => (string) $record['label'],
		'seconds' => MANKAI_UNDO_SECONDS,
	);
}

/**
 * The query argument a redirect adds so the page it lands on offers Undo.
 *
 * @param array{token:string,label:string,seconds:int}|null $undo What mankai_undo_register() returned.
 * @return array<string,string> Empty when there is nothing to undo.
 */
function mankai_undo_url_args( $undo ) {
	return is_array( $undo ) && ! empty( $undo['token'] ) ? array( 'cp_undo' => (string) $undo['token'] ) : array();
}

/**
 * The outcome of an Undo request, as the AJAX handler answers it.
 *
 * @param bool                $ok      Whether the record is back.
 * @param int                 $status  HTTP status for a refusal.
 * @param string              $message What staff read.
 * @param array<string,mixed> $data    More for the page (url).
 * @return array{ok:bool,status:int,message:string,data:array<string,mixed>}
 */
function mankai_undo_result( $ok, $status, $message, array $data = array() ) {
	return array(
		'ok'      => (bool) $ok,
		'status'  => (int) $status,
		'message' => (string) $message,
		'data'    => $data,
	);
}

/**
 * Take a delete back for a user.
 *
 * Refuses a record that belongs to someone else, that this user may not undo, that has closed, that is
 * already restored, or that another request is working on; and one the kind's restore turns down (a session
 * whose time was taken meanwhile), which stays deleted and is finalised on schedule.
 *
 * @param string $token   Undo token.
 * @param int    $user_id The signed-in user.
 * @return array{ok:bool,status:int,message:string,data:array<string,mixed>}
 */
function mankai_undo_restore( $token, $user_id ) {
	$gone = mankai_undo_result( false, 410, __( 'This can’t be undone anymore.', 'mankai-crm' ) );
	$read = mankai_undo_store_read( $token );
	if ( null === $read ) {
		return $gone;
	}
	$record = $read['record'];
	$kind   = mankai_undo_kind( (string) ( $record['kind'] ?? '' ) );
	if ( null === $kind || (int) ( $record['user'] ?? 0 ) !== (int) $user_id || ! mankai_undo_user_can( $kind, $record ) ) {
		return mankai_undo_result( false, 403, __( 'You can’t undo this.', 'mankai-crm' ) );
	}
	$state = (string) ( $record['state'] ?? '' );
	if ( 'restored' === $state ) {
		return mankai_undo_result( true, 200, __( 'Already restored.', 'mankai-crm' ), (array) ( $record['result'] ?? array() ) );
	}
	if ( 'working' === $state ) {
		return mankai_undo_result( false, 409, __( 'This is being restored. Try again in a moment.', 'mankai-crm' ) );
	}
	if ( 'pending' !== $state || time() >= (int) ( $record['expires'] ?? 0 ) ) {
		return $gone;
	}
	$working = array_merge(
		$record,
		array(
			'state'   => 'working',
			'touched' => time(),
		)
	);
	if ( ! mankai_undo_store_swap( $token, $read['raw'], $working ) ) {
		return mankai_undo_result( false, 409, __( 'This is being restored. Try again in a moment.', 'mankai-crm' ) );
	}
	return mankai_undo_finish_restore( $token, $kind, $working );
}

/**
 * Run a kind's restore on a record this request holds, and leave the record in the state the outcome calls for.
 *
 * @param string              $token   Undo token.
 * @param array<string,mixed> $kind    The registered kind.
 * @param array<string,mixed> $working The record, in state "working".
 * @return array{ok:bool,status:int,message:string,data:array<string,mixed>}
 */
function mankai_undo_finish_restore( $token, array $kind, array $working ) {
	try {
		$out = call_user_func( $kind['restore'], $working );
	} catch ( Throwable $e ) {
		mankai_log( 'Undo restore failed: ' . $e->getMessage() );
		$out = new WP_Error( 'undo_failed', __( 'Couldn’t restore it. Nothing was changed.', 'mankai-crm' ) );
	}
	$now  = mankai_undo_store_read( $token );
	$held = null === $now ? $working : $now['record'];
	$raw  = null === $now ? '' : $now['raw'];
	if ( is_wp_error( $out ) ) {
		// Still deleted: back to pending so the scheduled finalise makes it final.
		mankai_undo_store_swap(
			$token,
			$raw,
			array_merge(
				$held,
				array(
					'state'   => 'pending',
					'touched' => time(),
				)
			)
		);
		$error_data = $out->get_error_data();
		return mankai_undo_result( false, 409, $out->get_error_message(), is_array( $error_data ) ? $error_data : array() );
	}
	$data    = is_array( $out ) ? $out : array();
	$message = '' !== (string) ( $data['message'] ?? '' ) ? (string) $data['message'] : __( 'Restored.', 'mankai-crm' );
	unset( $data['message'] );
	mankai_undo_store_swap(
		$token,
		$raw,
		array_merge(
			$held,
			array(
				'state'   => 'restored',
				'touched' => time(),
				'result'  => $data,
			)
		)
	);
	do_action( 'mankai_undo_restored', (string) $held['kind'], (array) $held['ids'] );
	return mankai_undo_result( true, 200, $message, $data );
}

/**
 * AJAX: take a delete back (the Undo button).
 *
 * @return void
 */
function mankai_undo_ajax_restore() {
	check_ajax_referer( 'mankai_undo', 'nonce' );
	$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
	if ( ! get_current_user_id() || ! mankai_undo_token_is_valid( $token ) ) {
		wp_send_json_error( array( 'message' => __( 'This can’t be undone anymore.', 'mankai-crm' ) ), 410 );
	}
	$result = mankai_undo_restore( $token, get_current_user_id() );
	if ( $result['ok'] ) {
		wp_send_json_success( array_merge( $result['data'], array( 'message' => $result['message'] ) ) );
	}
	wp_send_json_error( array_merge( $result['data'], array( 'message' => $result['message'] ) ), $result['status'] );
}

/**
 * Make a delete final once its window has closed (the scheduled event; the sweep calls it too).
 *
 * Runs the kind's `finalize` (a hard delete, a stored file removed) for a record nobody undid, then drops
 * the record. A record that was restored is just dropped. One still inside its window is left alone.
 *
 * @param string $token Undo token.
 * @return void
 */
function mankai_undo_finalize( $token ) {
	$read = mankai_undo_store_read( (string) $token );
	if ( null === $read ) {
		return;
	}
	$record = $read['record'];
	$now    = time();
	if ( $now < (int) ( $record['expires'] ?? 0 ) ) {
		return;
	}
	$state = (string) ( $record['state'] ?? '' );
	if ( in_array( $state, array( 'working', 'finalizing' ), true ) && $now - (int) ( $record['touched'] ?? 0 ) < 5 * MINUTE_IN_SECONDS ) {
		return; // Another request is on it; the sweep comes back to it.
	}
	if ( 'restored' !== $state ) {
		$final = array_merge(
			$record,
			array(
				'state'   => 'finalizing',
				'touched' => $now,
			)
		);
		if ( ! mankai_undo_store_swap( (string) $token, $read['raw'], $final ) ) {
			return;
		}
		if ( mankai_undo_run_finalize( (string) $token, $final ) ) {
			return; // The kind could not finish yet (its list was busy): the record stays and the next sweep comes back.
		}
	}
	mankai_undo_store_delete( (string) $token );
}

/**
 * Run a kind's finalize. A finalize that returns false asks to be tried again (its data was busy): the record goes
 * back to state "retry", which is not restorable, and is tried again by the next sweep, up to five times.
 *
 * @param string              $token  Undo token.
 * @param array<string,mixed> $record The record, in state "finalizing".
 * @return bool True when the record must be kept for another try.
 */
function mankai_undo_run_finalize( $token, array $record ) {
	$kind = mankai_undo_kind( (string) ( $record['kind'] ?? '' ) );
	if ( null === $kind || ! is_callable( $kind['finalize'] ?? null ) ) {
		return false;
	}
	try {
		$done = call_user_func( $kind['finalize'], $record );
	} catch ( Throwable $e ) {
		mankai_log( 'Undo finalize failed: ' . $e->getMessage() );
		return false;
	}
	$tries = (int) ( $record['tries'] ?? 0 ) + 1;
	if ( false !== $done || $tries >= 5 ) {
		return false;
	}
	$read = mankai_undo_store_read( $token );
	if ( null === $read ) {
		return false;
	}
	mankai_undo_store_swap(
		$token,
		$read['raw'],
		array_merge(
			$read['record'],
			array(
				'state'   => 'retry',
				'tries'   => $tries,
				'touched' => time(),
			)
		)
	);
	return true;
}

/**
 * Back-up for the scheduled event: on an admin request, at most every half minute, finalise the deletes whose
 * window has closed. Sites whose cron only runs on visits (or not at all) still finish every delete.
 *
 * @return void
 */
function mankai_undo_maybe_sweep() {
	if ( ! get_current_user_id() || false !== get_transient( 'mankai_undo_swept' ) ) {
		return;
	}
	set_transient( 'mankai_undo_swept', 1, 30 );
	foreach ( mankai_undo_store_tokens() as $token ) {
		mankai_undo_finalize( $token );
	}
}

/**
 * The delete this page was opened after, when its redirect carried a token that is still good for this user.
 *
 * @return array{token:string,label:string,seconds:int}|null
 */
function mankai_undo_pending_for_request() {
	// Only reads which of the user's own deletes to offer; undoing needs the nonce.
	$token = mankai_request_get_text( 'cp_undo' );
	$read  = mankai_undo_token_is_valid( $token ) ? mankai_undo_store_read( $token ) : null;
	if ( null === $read ) {
		return null;
	}
	$record = $read['record'];
	if ( (int) ( $record['user'] ?? 0 ) !== (int) get_current_user_id() || 'pending' !== ( $record['state'] ?? '' ) || time() >= (int) ( $record['expires'] ?? 0 ) ) {
		return null;
	}
	return mankai_undo_payload( $record );
}

/**
 * Load the Undo script on the staff pages, with its words, the nonce and the delete this page follows.
 *
 * @return void
 */
function mankai_undo_enqueue_script() {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || ! get_current_user_id() || ! wp_script_is( 'mankai-portal-toast', 'enqueued' ) ) {
		return;
	}
	$js = 'assets/js/cp-undo.js';
	wp_enqueue_script( 'mankai-undo', trailingslashit( MANKAI_PORTAL_URL ) . $js, array( 'mankai-portal-toast' ), mankai_portal_get_asset_version( $js ), true );
	wp_localize_script(
		'mankai-undo',
		'mankaiUndoData',
		array(
			'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'mankai_undo' ),
			'pending'  => mankai_undo_pending_for_request(),
			'undo'     => __( 'Undo', 'mankai-crm' ),
			'restored' => __( 'Restored.', 'mankai-crm' ),
			'cantUndo' => __( 'Couldn’t undo', 'mankai-crm' ),
			'failed'   => __( 'Couldn’t reach the site. Check your connection and try again.', 'mankai-crm' ),
			'tooLate'  => __( 'This can’t be undone anymore.', 'mankai-crm' ),
		)
	);
}
