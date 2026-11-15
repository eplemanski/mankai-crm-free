<?php
/**
 * Guided chat: holding a time while the visitor books it.
 *
 * Not a second hold system. This is the booking page's own slot hold (features/payment-integrity/slot-holds.php,
 * PAY-002): one atomic option row per slot, owner token, expiry, consumed once when the booking is committed. The
 * guided chat takes a hold with an owner token the booking page can re-enter, so the visitor who follows the link
 * keeps the time while they fill the form and pay, and nobody else can book it meanwhile.
 *
 * Rules on top of the booking hold: only a time the booking engine says is open can be held; a visitor holds one
 * time at a time (a new hold replaces the old one); a short lifetime (a setting, 5 to 30 minutes); the link carries
 * a signed token, so only the person who got it can use the hold; and the address and the visitor are rate limited
 * by the route.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The hold owner the booking page re-enters: the same `v_` form its per-tab owner id takes.
 *
 * @param string $secret Random secret of the hold (24 to 64 letters and digits).
 * @return string
 */
function mankai_gchat_hold_owner( $secret ) {
	return 'v_' . $secret;
}

/**
 * The hold a visitor currently has, if it is still live.
 *
 * @param string $sid Visitor id.
 * @return array{date:string,time:string,secret:string,type:string,expires:int}|null
 */
function mankai_gchat_hold_of( $sid ) {
	$row = get_transient( 'mankai_gchat_hold_' . $sid );
	if ( ! is_array( $row ) || (int) ( $row['expires'] ?? 0 ) < time() ) {
		return null;
	}
	return $row;
}

/** Most times one visitor may be given the same time in an hour: the first hold, and one more (a longer hold, or a hold again after it ended). */
if ( ! defined( 'MANKAI_GCHAT_HOLD_GRANTS' ) ) {
	define( 'MANKAI_GCHAT_HOLD_GRANTS', 2 );
}

/**
 * What this visitor has already been given of one time in the last hour.
 *
 * @param string $sid  Visitor id.
 * @param string $slot Y-m-d|H:i.
 * @return array{slot:string,n:int,first:int} n is how many holds of this time they were given, first when the first began.
 */
function mankai_gchat_hold_grants( $sid, $slot ) {
	$log = get_transient( 'mankai_gchat_grants_' . $sid );
	if ( is_array( $log ) && ( $log['slot'] ?? '' ) === $slot ) {
		return array(
			'slot'  => $slot,
			'n'     => (int) ( $log['n'] ?? 0 ),
			'first' => (int) ( $log['first'] ?? time() ),
		);
	}
	return array(
		'slot'  => $slot,
		'n'     => 0,
		'first' => time(),
	);
}

/**
 * Takes a hold on a time for a visitor.
 *
 * The time must be one the booking engine accepts right now, every time: a hold the visitor already has does not skip
 * that check, so a time that was booked meanwhile, or whose hold a booking used up, is never held again. A visitor
 * holds one time at a time, may be given the same time at most twice in an hour (MANKAI_GCHAT_HOLD_GRANTS), and a
 * hold never lasts past twice the configured minutes from its first moment.
 *
 * @param string $sid      Visitor id.
 * @param string $ymd      Y-m-d.
 * @param string $time     H:i.
 * @param string $type_key Session type key.
 * @return array{minutes:int,expires_in:int,token:string,date:string,time:string,type:string}|WP_Error
 *         Codes: `invalid` (not a time), `taken` (the booking engine does not offer it: someone else holds or booked it), `limit` (this visitor had this time twice already, or this address holds as many as it may).
 */
function mankai_gchat_hold_take( $sid, $ymd, $time, $type_key ) {
	$time = (string) $time;
	$st   = mankai_gchat_bookable_type( $type_key );
	if ( ! preg_match( '/^\d{1,2}:\d{2}$/', $time ) || null === $st ) {
		return new WP_Error( 'invalid', __( 'That time is not available.', 'mankai-crm' ) );
	}
	$time = str_pad( $time, 5, '0', STR_PAD_LEFT );
	$mine = mankai_gchat_hold_of( $sid );
	$own  = $mine && $mine['date'] === $ymd && $mine['time'] === $time && mankai_pi_slot_hold_owned_by( $ymd, $time, mankai_gchat_hold_owner( (string) $mine['secret'] ) );
	if ( $own ? mankai_gchat_slot_refused( $ymd, $time, $st, true ) : ! in_array( $time, array_column( mankai_gchat_type_day_slots( $ymd, $type_key ), 'value' ), true ) ) {
		// The visitor's own hold takes the time off the open list, so for it the booking check itself is asked.
		return new WP_Error( 'taken', __( 'That time is no longer available.', 'mankai-crm' ) );
	}
	$grants = mankai_gchat_hold_grants( $sid, $ymd . '|' . $time );
	if ( $grants['n'] >= MANKAI_GCHAT_HOLD_GRANTS ) {
		return new WP_Error( 'limit', __( 'That time has been on hold for you for as long as it can be.', 'mankai-crm' ) );
	}
	$ttl    = mankai_gchat_get_settings()['hold_minutes'] * MINUTE_IN_SECONDS;
	$ttl    = $own ? max( 60, min( $ttl, $grants['first'] + 2 * $ttl - time() ) ) : $ttl;
	$secret = $own ? (string) $mine['secret'] : mankai_pi_token();
	$ip     = function_exists( 'mankai_pi_client_ip' ) ? mankai_pi_client_ip() : '';
	$got    = mankai_pi_slot_hold_acquire( $ymd, $time, mankai_gchat_hold_owner( $secret ), $ttl, '' !== $ip ? array( 'ip:' . $ip ) : array() );
	if ( is_wp_error( $got ) ) {
		return new WP_Error( 'cp_pi_hold_cap' === $got->get_error_code() ? 'limit' : 'taken', $got->get_error_message() );
	}
	if ( $mine && ! $own ) {
		// One hold per visitor: the old time goes back on the calendar once the new one is theirs.
		mankai_pi_slot_hold_release( (string) $mine['date'], (string) $mine['time'], mankai_gchat_hold_owner( (string) $mine['secret'] ) );
	}
	return mankai_gchat_hold_record( $sid, $grants, $secret, $type_key, $ttl );
}

/**
 * Remembers a hold that was just made and builds the answer for the visitor.
 *
 * @param string                             $sid      Visitor id.
 * @param array{slot:string,n:int,first:int} $grants   mankai_gchat_hold_grants() before this hold.
 * @param string                             $secret   Owner secret of the hold.
 * @param string                             $type_key Session type key.
 * @param int                                $ttl      Seconds the hold lasts from now.
 * @return array{minutes:int,expires_in:int,token:string,date:string,time:string,type:string}
 */
function mankai_gchat_hold_record( $sid, array $grants, $secret, $type_key, $ttl ) {
	list( $ymd, $time ) = explode( '|', $grants['slot'] );
	$type               = sanitize_key( (string) $type_key );
	set_transient(
		'mankai_gchat_hold_' . $sid,
		array(
			'date'    => $ymd,
			'time'    => $time,
			'secret'  => $secret,
			'type'    => $type,
			'expires' => time() + $ttl,
		),
		$ttl
	);
	set_transient(
		'mankai_gchat_grants_' . $sid,
		array(
			'slot'  => $grants['slot'],
			'n'     => $grants['n'] + 1,
			'first' => $grants['first'],
		),
		HOUR_IN_SECONDS
	);
	return array(
		'minutes'    => (int) ceil( $ttl / MINUTE_IN_SECONDS ),
		'expires_in' => $ttl,
		'token'      => mankai_gchat_sign(
			array(
				's' => $secret,
				'd' => $ymd,
				't' => $time,
				'k' => $type,
				'e' => time() + $ttl,
			)
		),
		'date'       => $ymd,
		'time'       => $time,
		'type'       => $type,
	);
}

/**
 * The hold a booking link proves, when it is still live: signed, unexpired and still owned in the calendar.
 *
 * @param string $token The `hold` argument of a booking link.
 * @return array{secret:string,date:string,time:string,type:string}|null
 */
function mankai_gchat_hold_from_link( $token ) {
	$payload = mankai_gchat_unsign( $token );
	if ( ! is_array( $payload ) || ! preg_match( '/^[A-Za-z0-9]{24,64}$/', (string) ( $payload['s'] ?? '' ) ) ) {
		return null;
	}
	$date = (string) ( $payload['d'] ?? '' );
	$time = (string) ( $payload['t'] ?? '' );
	$row  = mankai_pi_slot_hold_get( $date, $time );
	if ( ! is_array( $row ) || (int) ( $row['expires'] ?? 0 ) < time() || ! mankai_pi_slot_hold_owned_by( $date, $time, mankai_gchat_hold_owner( (string) $payload['s'] ) ) ) {
		return null;
	}
	return array(
		'secret' => (string) $payload['s'],
		'date'   => $date,
		'time'   => $time,
		'type'   => sanitize_key( (string) ( $payload['k'] ?? '' ) ),
	);
}
