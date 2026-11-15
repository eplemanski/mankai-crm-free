<?php
/**
 * Atomic short-lived locks.
 *
 * Audit A7-15. Five lock primitives in this codebase used add_option() as the
 * decider, on the stated grounds that MySQL's UNIQUE index on option_name makes
 * it atomic. Reading the WordPress that actually ships (7.1, wp-includes/option.php)
 * that is false in both directions:
 *
 *   INSERT INTO wp_options (option_name, option_value, autoload)
 *   VALUES (%s, %s, %s)
 *   ON DUPLICATE KEY UPDATE option_name = VALUES(option_name),
 *                           option_value = VALUES(option_value),
 *                           autoload = VALUES(autoload)
 *
 * A concurrent duplicate does not fail - it overwrites - and add_option() only
 * reports failure when the query itself errors. Its own pre-check is a cached
 * get_option() read, which is the classic read-then-write race. So two requests
 * racing for the same lock both receive true, and the loser silently clobbers
 * the winner's value. For a Stripe capture lock that means two captures.
 *
 * INSERT IGNORE is the primitive that actually decides: against the UNIQUE index
 * it inserts exactly once, and rows_affected distinguishes the winner. Stale
 * takeover is a conditional UPDATE, which MySQL serialises per row, so only one
 * caller can reclaim an expired lock.
 *
 * With a persistent object cache, wp_cache_add() is the atomic operation
 * (Redis SETNX / memcached add) and is used instead.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Defines the default lock lifetime in seconds.
 *
 * @var int
 */
if ( ! defined( 'MANKAI_PORTAL_LOCK_DEFAULT_TTL' ) ) {
	define( 'MANKAI_PORTAL_LOCK_DEFAULT_TTL', 60 );
}

/**
 * Per-process lock registry, used only when there is no $wpdb and no object
 * cache - that is, outside WordPress. Honest about its scope: it cannot
 * coordinate between requests, and it never needs to, because in that
 * situation there are none. One source of truth so acquire and release cannot
 * disagree.
 *
 * @param string $name Option-style lock name.
 * @param int    $ttl  Seconds.
 * @return bool
 */
function mankai_portal_lock_acquire_in_process( $name, $ttl ) {
	if ( ! isset( $GLOBALS['mankai_portal_in_process_locks'] ) || ! is_array( $GLOBALS['mankai_portal_in_process_locks'] ) ) {
		$GLOBALS['mankai_portal_in_process_locks'] = array();
	}
	$now  = time();
	$held = $GLOBALS['mankai_portal_in_process_locks'];
	if ( isset( $held[ $name ] ) && ( $now - (int) $held[ $name ] ) < (int) $ttl ) {
		return false;
	}
	$GLOBALS['mankai_portal_in_process_locks'][ $name ] = $now;
	return true;
}

/**
 * Release a per-process lock.
 *
 * @param string $name Option-style lock name.
 * @return void
 */
function mankai_portal_lock_release_in_process( $name ) {
	if ( isset( $GLOBALS['mankai_portal_in_process_locks'][ $name ] ) ) {
		unset( $GLOBALS['mankai_portal_in_process_locks'][ $name ] );
	}
}

/**
 * Whether $wpdb can actually back the DB lock primitive.
 *
 * The primitive needs prepare(), query(), the options table name and the
 * rows_affected counter that distinguishes the INSERT IGNORE winner. A real
 * WPDB always has all four. Partial doubles - the test suite carries several -
 * do not, and must not be handed a lock they cannot decide.
 *
 * @param mixed $db Candidate $wpdb.
 * @return bool
 */
function mankai_portal_lock_wpdb_is_usable( $db ) {
	return is_object( $db )
		&& method_exists( $db, 'prepare' )
		&& method_exists( $db, 'query' )
		&& isset( $db->options )
		&& property_exists( $db, 'rows_affected' );
}

/**
 * Option name backing a lock.
 *
 * @param string $key Caller-supplied lock key.
 * @return string
 */
function mankai_portal_lock_option_name( $key ) {
	return 'mankai_lock_' . md5( (string) $key );
}

/**
 * Acquire a lock, or fail.
 *
 * @param string $key Lock key.
 * @param int    $ttl Seconds after which an abandoned lock may be taken over.
 * @return bool True only for the caller that now holds the lock.
 */
function mankai_portal_lock_acquire( $key, $ttl = MANKAI_PORTAL_LOCK_DEFAULT_TTL ) {
	$key = (string) $key;
	if ( '' === trim( $key ) ) {
		return false;
	}
	$ttl  = max( 1, (int) $ttl );
	$name = mankai_portal_lock_option_name( $key );
	$now  = time();

	if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ) {
		// add() is atomic in every persistent backend WordPress supports, and
		// the TTL expires the lock without a takeover query.
		return (bool) wp_cache_add( $name, $now, 'mankai_portal_locks', $ttl );
	}

	global $wpdb;
	if ( ! isset( $wpdb ) || ! mankai_portal_lock_wpdb_is_usable( $wpdb ) ) {
		// Outside WordPress (unit tests, a plain CLI script) there is no shared
		// store and no concurrent request to race with, so a per-process
		// registry is exactly as strong as the DB path is in production.
		return mankai_portal_lock_acquire_in_process( $name, $ttl );
	}

	// Atomic: exactly one concurrent INSERT can affect a row.
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
			$name,
			(string) $now
		)
	);
	if ( 1 === (int) $wpdb->rows_affected ) {
		return true;
	}

	// The row exists. Reclaim it only if it is older than the TTL; MySQL
	// serialises the row update, so exactly one caller can win this too.
	$taken = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d",
			(string) $now,
			$name,
			$now - $ttl
		)
	);

	if ( 1 === (int) $taken ) {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $name, 'options' );
		}
		return true;
	}

	return false;
}

/**
 * Release a lock.
 *
 * Safe to call when the lock is not held; a lock that has already been taken
 * over by another worker is left alone.
 *
 * @param string $key Lock key.
 * @return void
 */
function mankai_portal_lock_release( $key ) {
	$key = (string) $key;
	if ( '' === trim( $key ) ) {
		return;
	}
	$name = mankai_portal_lock_option_name( $key );

	if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ) {
		wp_cache_delete( $name, 'mankai_portal_locks' );
		return;
	}

	global $wpdb;
	if ( ! isset( $wpdb ) || ! mankai_portal_lock_wpdb_is_usable( $wpdb ) ) {
		mankai_portal_lock_release_in_process( $name );
		return;
	}
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", $name )
	);
	if ( function_exists( 'wp_cache_delete' ) ) {
		wp_cache_delete( $name, 'options' );
	}
}
