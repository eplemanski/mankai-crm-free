<?php
/**
 * Client self-service rules: whether a session's client may move or cancel it
 * online, and within what limits.
 *
 * The rules are a session type setting, `self_service` on the type row. Its
 * editor and everything clients see are Pro (src/pro/self-service/). This file
 * is free because the data has to outlive a lapsed licence:
 * - both session type save paths carry `self_service` through
 *   (mankai_portal_session_type_self_service_from_raw()), so saving a type on a
 *   free build keeps what was set with Pro;
 * - a session keeps its type's rules from booking (the field is in
 *   mankai_portal_session_package_fields()), and mankai_portal_session_self_service_rules()
 *   lays the live type over that copy generously: the studio can give clients
 *   more, never take away what they booked with.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The setting's values before a studio changes anything: nothing allowed.
 *
 * Changes close `notice_hours` before the session starts. `max_reschedules`
 * counts online moves per session (0 = no limit). A move stays within
 * `window_days` of the booked date (0 = any date the booking page offers).
 * `cancel_money` is what a cancellation says about money: `kept` (the retainer
 * is non-refundable) or `review` (the studio will be in touch). Nothing is
 * ever refunded automatically.
 *
 * @return array{allow_reschedule:int,allow_cancel:int,notice_hours:int,max_reschedules:int,window_days:int,cancel_money:string}
 */
function mankai_portal_session_type_self_service_defaults() {
	return array(
		'allow_reschedule' => 0,
		'allow_cancel'     => 0,
		'notice_hours'     => 48,
		'max_reschedules'  => 1,
		'window_days'      => 0,
		'cancel_money'     => 'kept',
	);
}

/**
 * A `self_service` value, typed and clamped. A number left empty takes its
 * default, so an untouched field means what its placeholder says.
 *
 * @param mixed $raw Posted or stored value.
 * @return array{allow_reschedule:int,allow_cancel:int,notice_hours:int,max_reschedules:int,window_days:int,cancel_money:string}
 */
function mankai_portal_session_type_self_service_sanitize( $raw ) {
	$raw      = is_array( $raw ) ? $raw : array();
	$defaults = mankai_portal_session_type_self_service_defaults();
	$money    = sanitize_key( (string) ( $raw['cancel_money'] ?? '' ) );
	return array(
		'allow_reschedule' => empty( $raw['allow_reschedule'] ) ? 0 : 1,
		'allow_cancel'     => empty( $raw['allow_cancel'] ) ? 0 : 1,
		'notice_hours'     => mankai_portal_session_type_self_service_number( $raw, 'notice_hours', $defaults['notice_hours'], 8760 ),
		'max_reschedules'  => mankai_portal_session_type_self_service_number( $raw, 'max_reschedules', $defaults['max_reschedules'], 99 ),
		'window_days'      => mankai_portal_session_type_self_service_number( $raw, 'window_days', $defaults['window_days'], 730 ),
		'cancel_money'     => in_array( $money, array( 'kept', 'review' ), true ) ? $money : $defaults['cancel_money'],
	);
}

/**
 * One whole-number field of the setting: its default when missing or empty,
 * otherwise 0 to $max.
 *
 * @param array<string,mixed> $raw      The value being cleaned.
 * @param string              $key      Field.
 * @param int                 $fallback Default.
 * @param int                 $max      Largest value kept.
 * @return int
 */
function mankai_portal_session_type_self_service_number( array $raw, $key, $fallback, $max ) {
	if ( ! isset( $raw[ $key ] ) || ! is_scalar( $raw[ $key ] ) || '' === trim( (string) $raw[ $key ] ) ) {
		return (int) $fallback;
	}
	return min( (int) $max, absint( $raw[ $key ] ) );
}

/**
 * The `self_service` part of a session type row, for the save paths to add to
 * the row they rebuild (they replace the whole row, so a field they do not
 * name is lost).
 *
 * The row's own value wins: the Pro drawer always posts the whole setting.
 * Without it (a free build, where the drawer is not shown) the stored row's
 * value is kept: $stored_types and $stored_key name the row being edited.
 *
 * @param mixed  $row          Posted or stored type row.
 * @param mixed  $stored_types Stored type rows (the single-type editor passes them).
 * @param string $stored_key   Key of the stored row this save replaces ('' for a new type).
 * @return array<string,array<string,mixed>> array( 'self_service' => ... ), or empty when there is none.
 */
function mankai_portal_session_type_self_service_from_raw( $row, $stored_types = array(), $stored_key = '' ) {
	if ( is_array( $row ) && isset( $row['self_service'] ) && is_array( $row['self_service'] ) ) {
		return array( 'self_service' => mankai_portal_session_type_self_service_sanitize( $row['self_service'] ) );
	}
	$stored_key = sanitize_key( (string) $stored_key );
	if ( '' === $stored_key || ! is_array( $stored_types ) ) {
		return array();
	}
	foreach ( $stored_types as $stored ) {
		if ( is_array( $stored ) && sanitize_key( (string) ( $stored['key'] ?? '' ) ) === $stored_key ) {
			return isset( $stored['self_service'] ) && is_array( $stored['self_service'] )
				? array( 'self_service' => mankai_portal_session_type_self_service_sanitize( $stored['self_service'] ) )
				: array();
		}
	}
	return array();
}

/**
 * The rules that apply to one session: the copy it was booked with, laid under
 * its live type (mankai_portal_session_self_service_merge()).
 *
 * A session booked before the setting existed has no copy of it and reads its
 * live type (mankai_portal_session_package() does that for any field added later).
 *
 * @param int $session_id Session post ID.
 * @return array<string,mixed> See mankai_portal_session_self_service_merge().
 */
function mankai_portal_session_self_service_rules( $session_id ) {
	$package  = function_exists( 'mankai_portal_session_package' ) ? mankai_portal_session_package( absint( $session_id ) ) : array();
	$type_key = sanitize_key( (string) ( $package['type_key'] ?? '' ) );
	$live_row = ( '' !== $type_key && function_exists( 'mankai_portal_get_session_type_by_key' ) ) ? mankai_portal_get_session_type_by_key( $type_key ) : null;
	$live     = is_array( $live_row ) ? ( $live_row['self_service'] ?? array() ) : array();
	return mankai_portal_session_self_service_merge( $package['self_service'] ?? array(), $live );
}

/**
 * Merge the booked copy with the live type, generously.
 *
 * An action is allowed when either copy allows it. Its limits come only from
 * the copies that allow it: the shortest notice, the most moves and the widest
 * window (0 = no limit beats any number). What a cancellation says about money
 * is the booked copy's when that copy offered cancelling (the client agreed to
 * it), otherwise the live type's: a copy that never offered it chose no words.
 *
 * @param mixed $locked The session's copy of `self_service`.
 * @param mixed $live   The live type's `self_service`.
 * @return array{allow_reschedule:int,allow_cancel:int,reschedule_notice_hours:int,cancel_notice_hours:int,max_reschedules:int,window_days:int,cancel_money:string}
 */
function mankai_portal_session_self_service_merge( $locked, $live ) {
	$locked = mankai_portal_session_type_self_service_sanitize( $locked );
	$live   = mankai_portal_session_type_self_service_sanitize( $live );
	$move   = array();
	$cancel = array();
	foreach ( array( $locked, $live ) as $copy ) {
		if ( $copy['allow_reschedule'] ) {
			$move[] = $copy;
		}
		if ( $copy['allow_cancel'] ) {
			$cancel[] = $copy;
		}
	}
	return array(
		'allow_reschedule'        => $move ? 1 : 0,
		'allow_cancel'            => $cancel ? 1 : 0,
		'reschedule_notice_hours' => $move ? min( array_column( $move, 'notice_hours' ) ) : $locked['notice_hours'],
		'cancel_notice_hours'     => $cancel ? min( array_column( $cancel, 'notice_hours' ) ) : $locked['notice_hours'],
		'max_reschedules'         => $move ? mankai_portal_session_self_service_widest( array_column( $move, 'max_reschedules' ) ) : $locked['max_reschedules'],
		'window_days'             => $move ? mankai_portal_session_self_service_widest( array_column( $move, 'window_days' ) ) : $locked['window_days'],
		'cancel_money'            => $cancel ? $cancel[0]['cancel_money'] : $locked['cancel_money'], // The booked copy comes first.
	);
}

/**
 * The most generous of several limits where 0 means "no limit".
 *
 * @param int[] $limits Limits.
 * @return int
 */
function mankai_portal_session_self_service_widest( array $limits ) {
	$limits = array_map( 'intval', $limits );
	if ( ! $limits || in_array( 0, $limits, true ) ) {
		return 0;
	}
	return max( $limits );
}
