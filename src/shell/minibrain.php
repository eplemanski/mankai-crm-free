<?php
/**
 * Today's Tasks, the requests behind the deck (lazy, SLS-08): the scan that lists what is waiting, putting a card
 * aside for later or for good (and taking that back) and the Celebrations setting (Account settings). The chrome,
 * the count and the cache stay in minibrain-register.php; what a card says and offers is in minibrain-todo.php,
 * minibrain-items.php and minibrain-options.php; finishing one is in minibrain-actions.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_MINIBRAIN_SNOOZE_META' ) ) {
	require_once __DIR__ . '/minibrain-register.php';
}

require_once __DIR__ . '/minibrain-todo.php';
require_once __DIR__ . '/minibrain-items.php';
require_once __DIR__ . '/minibrain-options.php';
require_once __DIR__ . '/minibrain-actions.php';

/**
 * Sends the "not allowed" answer and stops, unless the request carries the deck's nonce and comes from an admin.
 *
 * @return void
 */
function mankai_minibrain_ajax_guard() {
	check_ajax_referer( 'mankai_minibrain', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Not allowed.', 'mankai-crm' ) ), 403 );
	}
}

/**
 * Which surface a request is for: the phone page, or the computer's overlay.
 *
 * @return string desk or phone.
 */
function mankai_minibrain_request_surface() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller checked the nonce.
	return isset( $_POST['surface'] ) && 'phone' === sanitize_key( wp_unslash( $_POST['surface'] ) ) ? 'phone' : 'desk';
}

/**
 * How many tasks the viewer finished in Today's Tasks today (site time). There is no daily quota: the deck counts up.
 *
 * @param int $user_id User ID.
 * @return int
 */
function mankai_minibrain_done_today( $user_id ) {
	$saved = get_user_meta( absint( $user_id ), MANKAI_MINIBRAIN_DONE_META, true );
	return is_array( $saved ) && wp_date( 'Y-m-d' ) === ( $saved['day'] ?? '' ) ? max( 0, (int) ( $saved['count'] ?? 0 ) ) : 0;
}

/**
 * AJAX: one task finished (delta 1) or its finish taken back with Undo (delta -1). The count starts again each day.
 *
 * @return void
 */
function mankai_minibrain_ajax_done() {
	mankai_minibrain_ajax_guard();
	$delta = isset( $_POST['delta'] ) && '-1' === sanitize_text_field( wp_unslash( $_POST['delta'] ) ) ? -1 : 1; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by the request guard.
	$uid   = get_current_user_id();
	$count = max( 0, mankai_minibrain_done_today( $uid ) + $delta );
	update_user_meta(
		$uid,
		MANKAI_MINIBRAIN_DONE_META,
		array(
			'day'   => wp_date( 'Y-m-d' ),
			'count' => $count,
		)
	);
	wp_send_json_success( array( 'done_today' => $count ) );
}

/**
 * The viewer's Celebrations setting: full, calm or off; '' when they never chose (the deck then picks by the
 * device's motion setting).
 *
 * @param int $user_id User ID.
 * @return string
 */
function mankai_minibrain_celebrate_pref( $user_id ) {
	$pref = sanitize_key( (string) get_user_meta( absint( $user_id ), MANKAI_MINIBRAIN_CELEBRATE_META, true ) );
	return in_array( $pref, array( 'full', 'calm', 'off' ), true ) ? $pref : '';
}

/**
 * What the Later picker needs to know in site time: today, the last day it offers, and when the two quick choices
 * come back.
 *
 * @return array<string,string>
 */
function mankai_minibrain_later_facts() {
	$zone     = wp_timezone();
	$now      = new DateTimeImmutable( 'now', $zone );
	$format   = static function ( $stamp ) use ( $zone ) {
		return mankai_portal_client_date( 'weekday_short', $stamp, $zone ) . ', ' . mankai_portal_client_date( 'time', $stamp, $zone );
	};
	$tomorrow = mankai_minibrain_resolve_snooze_until( 'tomorrow' );
	$monday   = mankai_minibrain_resolve_snooze_until( 'monday' );
	return array(
		'today'    => $now->format( 'Y-m-d' ),
		'max'      => $now->modify( '+1 year' )->format( 'Y-m-d' ),
		'tomorrow' => $format( $tomorrow ),
		'monday'   => $format( $monday ),
	);
}

/**
 * AJAX: the scan Today's Tasks opens with. It answers with the Overview card's items in the card's order (as many as
 * the deck can show), how many are waiting (the number in the card's heading and on the badge) and the viewer's
 * settings.
 *
 * @return void
 */
function mankai_minibrain_ajax_scan() {
	mankai_minibrain_ajax_guard();

	$errors = array();
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- held for this one AJAX scan so a notice cannot corrupt the JSON answer; restored on both exits below.
	set_error_handler(
		function ( $errno, $errstr, $errfile, $errline ) use ( &$errors ) {
			$errors[] = $errstr . ' in ' . basename( $errfile ) . ':' . $errline;
			return true;
		}
	);
	ob_start();

	try {
		$surface = mankai_minibrain_request_surface();
		$list    = mankai_minibrain_todo_list( $surface );
		$uid     = get_current_user_id();
		$now     = time();
		$snoozed = 0;
		foreach ( mankai_minibrain_get_snoozed( $uid ) as $until ) {
			if ( $until > $now && PHP_INT_MAX !== $until ) {
				++$snoozed;
			}
		}
		if ( 'phone' !== $surface ) {
			set_transient( mankai_minibrain_cache_key( $uid ), $list['waiting'], MANKAI_MINIBRAIN_CACHE_TTL );
			mankai_minibrain_set_last_badge_count( $uid, mankai_minibrain_badge_mode_suffix(), $list['waiting'] );
		}
		$response = array(
			'items'         => mankai_minibrain_sanitize_all_items( $list['items'] ),
			'total'         => $list['waiting'],
			'done_today'    => mankai_minibrain_done_today( $uid ),
			'snoozed_count' => $snoozed,
			'prefs'         => array( 'celebrate' => mankai_minibrain_celebrate_pref( $uid ) ),
			'later'         => mankai_minibrain_later_facts(),
		);
		ob_end_clean();
		restore_error_handler();
		if ( ! empty( $errors ) ) {
			$response['_debug_warnings'] = array_slice( $errors, 0, 5 );
		}
		wp_send_json_success( $response );
	} catch ( \Throwable $e ) {
		ob_end_clean();
		restore_error_handler();
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			wp_send_json_error(
				array(
					'message'  => 'Scan error: ' . $e->getMessage(),
					'file'     => basename( $e->getFile() ) . ':' . $e->getLine(),
					'warnings' => array_slice( $errors, 0, 5 ),
				)
			);
		}
		wp_send_json_error( array( 'message' => __( 'An unexpected error occurred while scanning. Please try again.', 'mankai-crm' ) ) );
	}
}

/**
 * The item key a request names, or the error that stops it.
 *
 * @return string
 */
function mankai_minibrain_request_item_id() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the callers checked the nonce.
	$item_id = isset( $_POST['item_id'] ) ? sanitize_text_field( wp_unslash( $_POST['item_id'] ) ) : '';
	if ( '' === $item_id ) {
		wp_send_json_error( array( 'message' => __( 'Missing parameters.', 'mankai-crm' ) ) );
	}
	// A key the deck makes is letters, digits and _ : . - (a day, a hash); anything else would only fill the viewer's list.
	if ( 1 !== preg_match( '/^[A-Za-z0-9_:.-]{1,120}$/', $item_id ) ) {
		wp_send_json_error( array( 'message' => __( 'That is not something on your list.', 'mankai-crm' ) ), 400 );
	}
	return $item_id;
}

/**
 * Put an item aside for the viewer, for a while (a Unix time) or for good (PHP_INT_MAX).
 *
 * Their list is theirs: it is kept in their own user meta, so nobody else's list changes.
 *
 * @param int    $user_id User ID.
 * @param string $item_id Item key.
 * @param int    $until   Unix time, or PHP_INT_MAX.
 * @return void
 */
function mankai_minibrain_put_aside( $user_id, $item_id, $until ) {
	$snoozed             = mankai_minibrain_get_snoozed( $user_id );
	$snoozed[ $item_id ] = $until;
	update_user_meta( $user_id, MANKAI_MINIBRAIN_SNOOZE_META, $snoozed );
	mankai_minibrain_invalidate_cache( $user_id );
}

/**
 * AJAX: put an item aside for a while: it leaves the Overview card and Today's Tasks until then.
 *
 * @return void
 */
function mankai_minibrain_ajax_snooze() {
	mankai_minibrain_ajax_guard();
	$item_id  = mankai_minibrain_request_item_id();
	$duration = isset( $_POST['duration'] ) ? sanitize_text_field( wp_unslash( $_POST['duration'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in the guard.
	$until    = mankai_minibrain_resolve_snooze_until( $duration );
	if ( ! $until ) {
		wp_send_json_error( array( 'message' => __( 'Invalid duration.', 'mankai-crm' ) ) );
	}
	mankai_minibrain_put_aside( get_current_user_id(), $item_id, $until );
	wp_send_json_success( array( 'snoozed_until' => $until ) );
}

/**
 * AJAX: take an item off the viewer's list for good ("Remove from my list").
 *
 * @return void
 */
function mankai_minibrain_ajax_dismiss() {
	mankai_minibrain_ajax_guard();
	mankai_minibrain_put_aside( get_current_user_id(), mankai_minibrain_request_item_id(), PHP_INT_MAX );
	wp_send_json_success();
}

/**
 * AJAX: take a snooze or a removal back (the toast's Undo): the item is on the viewer's list again.
 *
 * @return void
 */
function mankai_minibrain_ajax_unsnooze() {
	mankai_minibrain_ajax_guard();
	$item_id = mankai_minibrain_request_item_id();
	$uid     = get_current_user_id();
	$snoozed = mankai_minibrain_get_snoozed( $uid );
	unset( $snoozed[ $item_id ] );
	update_user_meta( $uid, MANKAI_MINIBRAIN_SNOOZE_META, $snoozed );
	mankai_minibrain_invalidate_cache( $uid );
	wp_send_json_success();
}

/**
 * AJAX: save the viewer's Celebrations setting.
 *
 * @return void
 */
function mankai_minibrain_ajax_prefs() {
	mankai_minibrain_ajax_guard();
	$pref = isset( $_POST['celebrate'] ) ? sanitize_key( wp_unslash( $_POST['celebrate'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in the guard.
	if ( ! in_array( $pref, array( 'full', 'calm', 'off' ), true ) ) {
		wp_send_json_error( array( 'message' => __( 'Missing parameters.', 'mankai-crm' ) ) );
	}
	update_user_meta( get_current_user_id(), MANKAI_MINIBRAIN_CELEBRATE_META, $pref );
	wp_send_json_success( array( 'celebrate' => $pref ) );
}

/**
 * When a snooze ends, in the site's timezone.
 *
 * @param string $duration tomorrow (9:00 tomorrow), monday (9:00 next Monday), date:Y-m-d (9:00 that day, a day after
 *                         today and within a year), or the older 1h, today, 3d and 1w.
 * @return int Unix time; 0 for a duration it does not know.
 */
function mankai_minibrain_resolve_snooze_until( $duration ) {
	$zone = wp_timezone();
	// The card's clock, so a test can set it; the real time on a live site.
	$tick = function_exists( 'mankai_dashboard_overview_todo_clock' ) ? mankai_dashboard_overview_todo_clock() : time();
	$now  = ( new DateTimeImmutable( '@' . $tick ) )->setTimezone( $zone );
	switch ( $duration ) {
		case '1h':
			return $now->getTimestamp() + HOUR_IN_SECONDS;
		case 'today':
			$eod = $now->setTime( 18, 0 )->getTimestamp();
			return $eod > $now->getTimestamp() ? $eod : $now->getTimestamp() + HOUR_IN_SECONDS;
		case 'tomorrow':
			return $now->modify( 'tomorrow' )->setTime( 9, 0 )->getTimestamp();
		case 'monday':
			return $now->modify( 'next monday' )->setTime( 9, 0 )->getTimestamp();
		case '3d':
			return $now->getTimestamp() + ( 3 * DAY_IN_SECONDS );
		case '1w':
			return $now->getTimestamp() + WEEK_IN_SECONDS;
	}
	if ( 0 !== strpos( (string) $duration, 'date:' ) ) {
		return 0;
	}
	$day = DateTimeImmutable::createFromFormat( '!Y-m-d', substr( (string) $duration, 5 ), $zone );
	if ( ! $day || $day->format( 'Y-m-d' ) !== substr( (string) $duration, 5 ) ) {
		return 0;
	}
	$day = $day->setTime( 9, 0 );
	return $day->getTimestamp() > $now->setTime( 23, 59, 59 )->getTimestamp() && $day <= $now->modify( '+1 year 1 day' ) ? $day->getTimestamp() : 0;
}

/**
 * Items with their title and detail as plain text.
 *
 * @param array<int,array<string,mixed>> $items Items.
 * @return array<int,array<string,mixed>>
 */
function mankai_minibrain_sanitize_all_items( $items ) {
	foreach ( $items as &$item ) {
		foreach ( array( 'detail', 'title' ) as $field ) {
			if ( ! empty( $item[ $field ] ) ) {
				$item[ $field ] = trim( wp_strip_all_tags( html_entity_decode( $item[ $field ], ENT_QUOTES, 'UTF-8' ) ) );
			}
		}
	}
	unset( $item );
	return $items;
}
