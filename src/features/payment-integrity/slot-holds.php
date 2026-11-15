<?php
/**
 * Atomic expiring slot holds (PAY-002).
 *
 * A hold reserves one calendar slot for one checkout attempt *before* any
 * gateway charge can start, and is consumed exactly once at booking commit.
 *
 * Storage: one options-table row per slot (`add_option` uniqueness is the
 * atomic primitive — durable on stock WordPress and with object caches,
 * because options always hit MySQL's unique key on option_name).
 * Payload is versioned: array{v:int, token:string, expires:int, created:int}.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__, 2 ) . '/shared/option-cache.php';

/** Default hold lifetime: long enough to finish an external checkout. */
if ( ! defined( 'MANKAI_PI_SLOT_HOLD_TTL' ) ) {
	define( 'MANKAI_PI_SLOT_HOLD_TTL', 30 * 60 );
}

/**
 * Minutes a Stripe Checkout session stays payable. Stripe's minimum is 30;
 * the margin absorbs clock drift between this server and Stripe.
 */
if ( ! defined( 'MANKAI_PI_CHECKOUT_SESSION_MINUTES' ) ) {
	define( 'MANKAI_PI_CHECKOUT_SESSION_MINUTES', 35 );
}

/**
 * Hold lifetime for one external checkout attempt (Stripe or PayPal).
 *
 * Outlives the Stripe Checkout session (created to expire first) so a client
 * who pays at the last minute still owns the slot, yet short enough that an
 * abandoned attempt frees the slot for everyone else within the hour. The
 * payload that survives webhook retries keeps its own, longer lifetime.
 *
 * @param string $gateway 'stripe' (default) or 'paypal', whose orders are approved in minutes and hold for less.
 * @return int Seconds.
 */
function mankai_pi_slot_hold_checkout_ttl( $gateway = 'stripe' ) {
	if ( 'paypal' === $gateway ) {
		// A PayPal order is approved in minutes, and a slow payer still gets the slot while it is free
		// (an expired hold still counts as owned), so it does not need the Stripe session's lifetime.
		return max( 300, (int) ( function_exists( 'apply_filters' ) ? apply_filters( 'mankai_pi_slot_hold_paypal_ttl', 15 * 60 ) : 15 * 60 ) );
	}
	$ttl = ( (int) MANKAI_PI_CHECKOUT_SESSION_MINUTES + 5 ) * 60;
	if ( function_exists( 'apply_filters' ) ) {
		$ttl = (int) apply_filters( 'mankai_pi_slot_hold_checkout_ttl', $ttl );
	}
	return max( (int) MANKAI_PI_SLOT_HOLD_TTL, $ttl );
}

/**
 * Hold owner for a checkout request.
 *
 * The booking page sends a random per-tab `hold_owner`, so a client who backs
 * out of checkout and tries again re-enters their own hold instead of being
 * told someone else is booking the slot. Falls back to the checkout token.
 *
 * @param string $fallback Checkout token used when the page sent no owner.
 * @return string
 */
function mankai_pi_slot_hold_owner_from_request( $fallback ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- callers verify the nonce first; the token is validated against /^[A-Za-z0-9]{24,64}$/ below, not transformed.
	$raw = isset( $_POST['hold_owner'] ) && is_string( $_POST['hold_owner'] ) ? (string) wp_unslash( $_POST['hold_owner'] ) : '';
	if ( preg_match( '/^[A-Za-z0-9]{24,64}$/', $raw ) ) {
		return 'v_' . $raw;
	}
	return (string) $fallback;
}

/**
 * Create an option row only when it does not exist yet — a real mutex.
 *
 * Core's add_option() is not one: it writes with INSERT … ON DUPLICATE KEY UPDATE,
 * so two racing requests can both "add" and the second silently overwrites
 * the first. INSERT IGNORE on the unique option_name key lets exactly one
 * request win, with or without a persistent object cache.
 *
 * @param string $name  Option name.
 * @param mixed  $value Value (serialized like core).
 * @return bool True only for the request that created the row.
 */
function mankai_pi_option_add_exclusive( $name, $value ) {
	global $wpdb;
	$name = (string) $name;
	if ( '' === $name ) {
		return false;
	}
	if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || empty( $wpdb->options ) || ! method_exists( $wpdb, 'query' ) || ! method_exists( $wpdb, 'prepare' ) ) {
		return (bool) add_option( $name, $value, '', false );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- atomic insert-if-absent has no core API.
	$rows = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `{$wpdb->options}` (`option_name`, `option_value`, `autoload`) VALUES (%s, %s, %s)", $name, maybe_serialize( $value ), 'off' ) );
	if ( function_exists( 'wp_cache_delete' ) ) {
		wp_cache_delete( $name, 'options' );
		$notoptions = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $notoptions ) && isset( $notoptions[ $name ] ) ) {
			unset( $notoptions[ $name ] );
			wp_cache_set( 'notoptions', $notoptions, 'options' );
		}
	}
	return 1 === (int) $rows;
}

/**
 * Read an option straight from the database (no object cache), for lock rows
 * that other requests create and delete behind the cache's back.
 *
 * @param string $name Option name.
 * @return mixed|null Null when the row does not exist.
 */
function mankai_pi_option_get_uncached( $name ) {
	global $wpdb;
	$name = (string) $name;
	if ( '' === $name ) {
		return null;
	}
	if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || empty( $wpdb->options ) || ! method_exists( $wpdb, 'get_var' ) || ! method_exists( $wpdb, 'prepare' ) ) {
		return get_option( $name, null );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM `{$wpdb->options}` WHERE option_name = %s LIMIT 1", $name ) );
	return null === $raw ? null : maybe_unserialize( $raw );
}

/**
 * Delete an option only while it still holds the value this request saw, so
 * clearing an expired lock can never delete a lock another request just took.
 *
 * @param string $name     Option name.
 * @param mixed  $expected Value read before deciding to delete.
 */
function mankai_pi_option_delete_if_unchanged( $name, $expected ) {
	global $wpdb;
	$name = (string) $name;
	if ( '' === $name ) {
		return;
	}
	if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || empty( $wpdb->options ) || ! method_exists( $wpdb, 'query' ) || ! method_exists( $wpdb, 'prepare' ) ) {
		delete_option( $name );
		return;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE option_name = %s AND option_value = %s", $name, maybe_serialize( $expected ) ) );
	if ( function_exists( 'wp_cache_delete' ) ) {
		wp_cache_delete( $name, 'options' );
	}
}

/**
 * High-entropy opaque token for holds / reservations / request ids.
 *
 * @return string 32 chars, [a-zA-Z0-9].
 */
function mankai_pi_token() {
	if ( function_exists( 'wp_generate_password' ) ) {
		return wp_generate_password( 32, false, false );
	}
	return substr( bin2hex( random_bytes( 24 ) ), 0, 32 );
}

/**
 * Option name for a slot hold. Empty string when the date is malformed.
 *
 * @param string $date Y-m-d.
 * @param string $time H:i (empty = date-only hold).
 * @return string
 */
function mankai_pi_slot_hold_option_name( $date, $time ) {
	$date = sanitize_text_field( (string) $date );
	$time = sanitize_text_field( (string) $time );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return '';
	}
	$time_part = ( $time && preg_match( '/^\d{1,2}:\d{2}$/', $time ) ) ? str_replace( ':', '-', $time ) : '00-00';
	return 'mankai_pi_slot_hold_' . $date . '_' . $time_part;
}

/**
 * Read the current hold for a slot (expired payloads are returned as-is; callers decide).
 *
 * @param string $date Y-m-d.
 * @param string $time H:i.
 * @return array|null
 */
function mankai_pi_slot_hold_get( $date, $time ) {
	$opt = mankai_pi_slot_hold_option_name( $date, $time );
	if ( '' === $opt ) {
		return null;
	}
	$row = mankai_pi_option_get_uncached( $opt );
	return is_array( $row ) ? $row : null;
}

/**
 * Acquire (or re-enter / refresh) a hold on a slot.
 *
 * @param string   $date     Y-m-d.
 * @param string   $time     H:i.
 * @param string   $token    Owner token (checkout token / PayPal order id).
 * @param int      $ttl      Lifetime seconds.
 * @param string[] $visitors Who is asking, for an anonymous checkout ('ip:...', 'email:...'; see
 *                           mankai_pi_slot_hold_request_visitors()). Each may keep only a few holds at a time.
 * @return true|WP_Error `cp_pi_slot_held` when another active checkout owns the slot; `cp_pi_hold_cap` when the
 *                       visitor already holds as many slots as one visitor may.
 */
function mankai_pi_slot_hold_acquire( $date, $time, $token, $ttl = MANKAI_PI_SLOT_HOLD_TTL, array $visitors = array() ) {
	$opt   = mankai_pi_slot_hold_option_name( $date, $time );
	$token = (string) $token;
	if ( '' === $opt || '' === $token ) {
		return new WP_Error( 'cp_pi_slot_invalid', __( 'Invalid slot.', 'mankai-crm' ) );
	}
	$ttl     = max( 60, (int) $ttl );
	$ids     = mankai_pi_slot_hold_visitor_ids( $visitors );
	$payload = array(
		'v'        => 1,
		'token'    => $token,
		'expires'  => time() + $ttl,
		'created'  => time(),
		'visitors' => $ids,
	);
	if ( ! $ids ) {
		return mankai_pi_slot_hold_take( $opt, $payload, $token );
	}

	// Count, take and record under each visitor's lock, so parallel checkout starts cannot all pass the cap.
	$locks = array();
	foreach ( $ids as $id ) {
		if ( function_exists( 'mankai_portal_lock_acquire' ) ) {
			if ( ! mankai_portal_lock_acquire( 'pi_hold_cap|' . $id, 10 ) ) {
				mankai_pi_slot_hold_release_locks( $locks );
				return mankai_pi_slot_hold_cap_error();
			}
			$locks[] = 'pi_hold_cap|' . $id;
		}
	}
	try {
		foreach ( $ids as $id ) {
			if ( mankai_pi_slot_hold_active_for_visitor( $id, $opt ) >= mankai_pi_slot_hold_max_per_visitor() ) {
				return mankai_pi_slot_hold_cap_error();
			}
		}
		$taken = mankai_pi_slot_hold_take( $opt, $payload, $token );
		if ( true === $taken ) {
			foreach ( $ids as $id ) {
				mankai_pi_slot_hold_index_add( $id, $opt );
			}
		}
		return $taken;
	} finally {
		mankai_pi_slot_hold_release_locks( $locks );
	}
}

/**
 * Takes the hold row for a slot: new, re-entered by its owner, or taken over from an expired owner.
 *
 * @param string              $opt     Hold option name.
 * @param array<string,mixed> $payload Hold payload.
 * @param string              $token   Owner token.
 * @return true|WP_Error `cp_pi_slot_held` when another active checkout owns the slot.
 */
function mankai_pi_slot_hold_take( $opt, array $payload, $token ) {
	if ( mankai_pi_option_add_exclusive( $opt, $payload ) ) {
		return true;
	}

	$row = mankai_pi_option_get_uncached( $opt );
	if ( is_array( $row ) && hash_equals( (string) ( $row['token'] ?? '' ), $token ) ) {
		// Re-entrant: same checkout (or same visitor retrying) refreshing its own hold.
		update_option( $opt, $payload, false );
		return true;
	}
	if ( is_array( $row ) && (int) ( $row['expires'] ?? 0 ) < time() ) {
		// Expired foreign hold: take it over. The conditional delete + exclusive
		// insert keep exactly one winner if two stealers race.
		mankai_pi_option_delete_if_unchanged( $opt, $row );
		if ( mankai_pi_option_add_exclusive( $opt, $payload ) ) {
			return true;
		}
	}

	return new WP_Error(
		'cp_pi_slot_held',
		__( 'This time slot is currently being booked by someone else. Please choose a different time or try again in a few minutes.', 'mankai-crm' )
	);
}

/**
 * Opaque, stable ids for the visitors behind a checkout (an address and an email each become one), sorted so locks
 * are always taken in the same order.
 *
 * @param string[] $visitors Strings like 'ip:203.0.113.5' and 'email:ana@example.com'.
 * @return string[] Sixteen-character ids, no duplicates.
 */
function mankai_pi_slot_hold_visitor_ids( array $visitors ) {
	$salt = function_exists( 'wp_salt' ) ? (string) wp_salt( 'auth' ) : 'mankai';
	$ids  = array();
	foreach ( $visitors as $visitor ) {
		$visitor = strtolower( trim( (string) $visitor ) );
		if ( '' !== $visitor ) {
			$ids[ substr( hash_hmac( 'sha256', $visitor, 'cp-pi-hold-visitor|' . $salt ), 0, 16 ) ] = true;
		}
	}
	$ids = array_keys( $ids );
	sort( $ids );
	return $ids;
}

/**
 * Who is asking for a checkout hold, when it is an anonymous visitor: the address and the email they typed.
 * A signed-in client is not capped here.
 *
 * Callers have checked the nonce already.
 *
 * @return string[] Visitor strings for mankai_pi_slot_hold_acquire(), empty for a signed-in client.
 */
function mankai_pi_slot_hold_request_visitors() {
	if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
		return array();
	}
	$visitors = array();
	$ip       = function_exists( 'mankai_pi_client_ip' ) ? mankai_pi_client_ip() : '';
	if ( '' !== $ip ) {
		$visitors[] = 'ip:' . $ip;
	}
	$email = sanitize_email( wp_unslash( $_POST['client_email'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller checked the nonce.
	if ( '' !== $email ) {
		$visitors[] = 'email:' . $email;
	}
	return $visitors;
}

/**
 * Most slots one anonymous visitor (one address, one email) may hold at the same time.
 *
 * @return int
 */
function mankai_pi_slot_hold_max_per_visitor() {
	return max( 1, (int) ( function_exists( 'apply_filters' ) ? apply_filters( 'mankai_pi_slot_hold_max_per_visitor', 3 ) : 3 ) );
}

/**
 * The error for a visitor who already holds as many slots as one visitor may.
 *
 * @return WP_Error
 */
function mankai_pi_slot_hold_cap_error() {
	return new WP_Error(
		'cp_pi_hold_cap',
		__( 'You already have time slots on hold from this connection. Please finish or cancel that checkout first, or try again in a few minutes.', 'mankai-crm' )
	);
}

/**
 * Releases the visitor locks mankai_pi_slot_hold_acquire() took.
 *
 * @param string[] $locks Lock keys.
 */
function mankai_pi_slot_hold_release_locks( array $locks ) {
	foreach ( $locks as $lock ) {
		mankai_portal_lock_release( $lock );
	}
}

/**
 * Option that lists the slots a visitor holds (a slot's hold row stays the truth; this is only where to look).
 *
 * @param string $id Visitor id.
 * @return string
 */
function mankai_pi_slot_hold_index_name( $id ) {
	return 'mankai_pi_hold_idx_' . $id;
}

/**
 * Remembers that a visitor holds a slot.
 *
 * @param string $id  Visitor id.
 * @param string $opt Hold option name.
 */
function mankai_pi_slot_hold_index_add( $id, $opt ) {
	mankai_portal_option_cache_forget( mankai_pi_slot_hold_index_name( $id ) ); // Under the visitor's lock: the stored list, not this request's copy.
	$index = get_option( mankai_pi_slot_hold_index_name( $id ), array() );
	$index = is_array( $index ) ? $index : array();
	if ( ! in_array( $opt, $index, true ) ) {
		$index[] = $opt;
		update_option( mankai_pi_slot_hold_index_name( $id ), array_values( $index ), false );
	}
}

/**
 * How many slots a visitor holds right now, other than the one being asked for. Holds that have expired, were
 * released or consumed, or belong to somebody else are dropped from the visitor's list as they are found.
 *
 * @param string $id         Visitor id.
 * @param string $except_opt Hold option name of the slot being asked for.
 * @return int
 */
function mankai_pi_slot_hold_active_for_visitor( $id, $except_opt ) {
	$name = mankai_pi_slot_hold_index_name( $id );
	mankai_portal_option_cache_forget( $name ); // Under the visitor's lock: the stored list, not this request's copy.
	$index = get_option( $name, array() );
	$index = is_array( $index ) ? $index : array();
	$live  = array();
	$count = 0;
	foreach ( $index as $opt ) {
		$row = mankai_pi_option_get_uncached( $opt );
		if ( is_array( $row ) && (int) ( $row['expires'] ?? 0 ) >= time() && in_array( $id, (array) ( $row['visitors'] ?? array() ), true ) ) {
			$live[] = $opt;
			if ( $opt !== $except_opt ) {
				++$count;
			}
		}
	}
	if ( count( $live ) !== count( $index ) ) {
		update_option( $name, $live, false );
	}
	return $count;
}

/**
 * Whether the given token owns the hold on a slot (expired-but-unclaimed still counts
 * as owned so a slow checkout can complete when the slot is still free).
 *
 * @param string $date  Y-m-d.
 * @param string $time  H:i.
 * @param string $token Owner token.
 * @return bool
 */
function mankai_pi_slot_hold_owned_by( $date, $time, $token ) {
	$row = mankai_pi_slot_hold_get( $date, $time );
	if ( ! is_array( $row ) || '' === (string) $token ) {
		return false;
	}
	return hash_equals( (string) ( $row['token'] ?? '' ), (string) $token );
}

/**
 * Whether a slot has an active hold owned by someone else.
 *
 * @param string $date  Y-m-d.
 * @param string $time  H:i.
 * @param string $token Requesting token ('' for holders-less checks, e.g. free submits).
 * @return bool
 */
function mankai_pi_slot_hold_blocked_for( $date, $time, $token = '' ) {
	$row = mankai_pi_slot_hold_get( $date, $time );
	if ( ! is_array( $row ) ) {
		return false;
	}
	if ( (int) ( $row['expires'] ?? 0 ) < time() ) {
		return false;
	}
	if ( '' !== (string) $token && hash_equals( (string) ( $row['token'] ?? '' ), (string) $token ) ) {
		return false;
	}
	return true;
}

/**
 * Every slot between two dates that someone is paying for right now, in one read: hold option
 * name (mankai_pi_slot_hold_option_name()) => true.
 *
 * For a caller that asks about a month of slots at once. mankai_pi_slot_hold_blocked_for() answers for
 * one slot, and reads its row each time.
 *
 * @param string $from_ymd First date, Y-m-d.
 * @param string $to_ymd   Last date, Y-m-d.
 * @return array<string,bool>
 */
function mankai_pi_slot_holds_active_between( $from_ymd, $to_ymd ) {
	global $wpdb;
	if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || empty( $wpdb->options ) || ! method_exists( $wpdb, 'get_results' ) || ! method_exists( $wpdb, 'prepare' ) ) {
		return array();
	}
	$prefix = 'mankai_pi_slot_hold_';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- hold rows are read past the object cache, like every other hold read.
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM `{$wpdb->options}` WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ), ARRAY_A );
	$held = array();
	$now  = time();
	foreach ( (array) $rows as $row ) {
		$name = (string) ( $row['option_name'] ?? '' );
		$date = substr( $name, strlen( $prefix ), 10 );
		$hold = maybe_unserialize( $row['option_value'] ?? '' );
		if ( $date >= (string) $from_ymd && $date <= (string) $to_ymd && is_array( $hold ) && (int) ( $hold['expires'] ?? 0 ) >= $now ) {
			$held[ $name ] = true;
		}
	}
	return $held;
}

/**
 * Consume a hold exactly once (owner only). Idempotent: consuming an
 * already-consumed hold returns false without side effects.
 *
 * @param string $date  Y-m-d.
 * @param string $time  H:i.
 * @param string $token Owner token.
 * @return bool True when this call removed the owned hold.
 */
function mankai_pi_slot_hold_consume( $date, $time, $token ) {
	$opt = mankai_pi_slot_hold_option_name( $date, $time );
	if ( '' === $opt || ! mankai_pi_slot_hold_owned_by( $date, $time, $token ) ) {
		return false;
	}
	return (bool) delete_option( $opt );
}

/**
 * Release a hold (owner only) without consuming a booking, e.g. cancelled checkout.
 *
 * @param string $date  Y-m-d.
 * @param string $time  H:i.
 * @param string $token Owner token.
 */
function mankai_pi_slot_hold_release( $date, $time, $token ) {
	mankai_pi_slot_hold_consume( $date, $time, $token );
}
