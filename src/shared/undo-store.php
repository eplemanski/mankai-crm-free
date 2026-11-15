<?php
/**
 * Where a delete's undo record lives while the Undo toast counts down.
 *
 * One option row per delete (`mankai_undo_<token>`, never autoloaded). The row says who deleted what, the
 * kind of record it was, what restoring it needs (`snapshot`), when the undo window closes and where the
 * delete stands: pending (can be undone), working (an undo or a finalise holds it), restored, or final.
 * Every change of state is a compare-and-swap on the stored text, so two requests (a double click, the toast
 * and a second tab, the undo and the scheduled finalise) can never both win.
 *
 * Outside WordPress's database (no $wpdb) the same calls fall back to the options API, which is enough for
 * a single request.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The start of every undo record's option name.
 */
const MANKAI_UNDO_OPTION_PREFIX = 'mankai_undo_';

/**
 * Whether a string can be an undo token (32 letters and digits).
 *
 * @param mixed $token Candidate.
 * @return bool
 */
function mankai_undo_token_is_valid( $token ) {
	return is_string( $token ) && 1 === preg_match( '/^[A-Za-z0-9]{32}$/', $token );
}

/**
 * A new unguessable token.
 *
 * @return string
 */
function mankai_undo_store_new_token() {
	if ( function_exists( 'wp_generate_password' ) ) {
		return wp_generate_password( 32, false, false );
	}
	return substr( bin2hex( random_bytes( 24 ) ), 0, 32 );
}

/**
 * The option name of a token's record.
 *
 * @param string $token Undo token.
 * @return string
 */
function mankai_undo_store_name( $token ) {
	return MANKAI_UNDO_OPTION_PREFIX . $token;
}

/**
 * Whether the real database is there to do the atomic writes.
 *
 * @return bool
 */
function mankai_undo_store_has_db() {
	global $wpdb;
	return isset( $wpdb ) && is_object( $wpdb ) && ! empty( $wpdb->options ) && method_exists( $wpdb, 'query' ) && method_exists( $wpdb, 'prepare' ) && method_exists( $wpdb, 'get_var' );
}

/**
 * Forget WordPress's cached copy of a record, after a write behind its back.
 *
 * @param string $name Option name.
 * @return void
 */
function mankai_undo_store_forget( $name ) {
	if ( function_exists( 'wp_cache_delete' ) ) {
		wp_cache_delete( $name, 'options' );
	}
}

/**
 * Create a token's record, only if it does not exist yet.
 *
 * @param string              $token  Undo token.
 * @param array<string,mixed> $record The record.
 * @return bool True for the request that created it.
 */
function mankai_undo_store_add( $token, array $record ) {
	$name = mankai_undo_store_name( $token );
	if ( ! mankai_undo_store_has_db() ) {
		return (bool) add_option( $name, $record, '', false );
	}
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- an atomic insert-if-absent has no core API; the value is prepared.
	$rows = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `{$wpdb->options}` (`option_name`, `option_value`, `autoload`) VALUES (%s, %s, %s)", $name, maybe_serialize( $record ), 'off' ) );
	mankai_undo_store_forget( $name );
	return 1 === (int) $rows;
}

/**
 * Read a token's record straight from the database.
 *
 * @param string $token Undo token.
 * @return array{record:array<string,mixed>,raw:string}|null The record and the exact text it is stored as; null when there is none.
 */
function mankai_undo_store_read( $token ) {
	if ( ! mankai_undo_token_is_valid( $token ) ) {
		return null;
	}
	$name = mankai_undo_store_name( $token );
	if ( ! mankai_undo_store_has_db() ) {
		$value = get_option( $name, null );
		return is_array( $value ) ? array(
			'record' => $value,
			'raw'    => maybe_serialize( $value ),
		) : null;
	}
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the record is changed behind the options cache, so it is read past it.
	$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM `{$wpdb->options}` WHERE option_name = %s LIMIT 1", $name ) );
	if ( null === $raw ) {
		return null;
	}
	$record = maybe_unserialize( $raw );
	return is_array( $record ) ? array(
		'record' => $record,
		'raw'    => (string) $raw,
	) : null;
}

/**
 * Change a record only while it is still exactly what the caller read.
 *
 * @param string              $token Undo token.
 * @param string              $raw   The text read with mankai_undo_store_read().
 * @param array<string,mixed> $next  The record to store.
 * @return bool True when this call made the change.
 */
function mankai_undo_store_swap( $token, $raw, array $next ) {
	$name = mankai_undo_store_name( $token );
	if ( ! mankai_undo_store_has_db() ) {
		$held = get_option( $name, null );
		if ( ! is_array( $held ) || maybe_serialize( $held ) !== $raw ) {
			return false;
		}
		update_option( $name, $next, false );
		return true;
	}
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a compare-and-swap has no core API; both values are prepared.
	$rows = $wpdb->query( $wpdb->prepare( "UPDATE `{$wpdb->options}` SET option_value = %s WHERE option_name = %s AND option_value = %s", maybe_serialize( $next ), $name, $raw ) );
	mankai_undo_store_forget( $name );
	return 1 === (int) $rows;
}

/**
 * Remove a token's record.
 *
 * @param string $token Undo token.
 * @return void
 */
function mankai_undo_store_delete( $token ) {
	if ( mankai_undo_token_is_valid( $token ) ) {
		delete_option( mankai_undo_store_name( $token ) );
	}
}

/**
 * The tokens of the records still stored, oldest names first.
 *
 * @param int $limit Most to return.
 * @return string[]
 */
function mankai_undo_store_tokens( $limit = 50 ) {
	if ( ! mankai_undo_store_has_db() || ! method_exists( $GLOBALS['wpdb'], 'get_col' ) ) {
		return array();
	}
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- no core API lists options by prefix.
	$names = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM `{$wpdb->options}` WHERE option_name LIKE %s ORDER BY option_id ASC LIMIT %d", $wpdb->esc_like( MANKAI_UNDO_OPTION_PREFIX ) . '%', max( 1, (int) $limit ) ) );
	$out   = array();
	foreach ( $names as $name ) {
		$token = substr( (string) $name, strlen( MANKAI_UNDO_OPTION_PREFIX ) );
		if ( mankai_undo_token_is_valid( $token ) ) {
			$out[] = $token;
		}
	}
	return $out;
}
