<?php
/**
 * Limits: how much one connected app may change in an hour and in a day, so a stuck loop or a confused assistant
 * cannot flood the studio or its clients.
 *
 * Two counts per app:
 * - `changes`: every call that changes something (risk level other than `read`), drafts on the Approvals list
 *   included. 100 an hour, 500 a day.
 * - `client`: every call that reaches a client (`sends-to-clients`), drafts included. 10 an hour, 20 a day.
 *
 * The studio can set an app's own limits on its card (its connection's `limits`). Over a limit, the call is refused
 * with `mankai_api_rate_limited` and the seconds until the count resets, and nothing runs. Mankai's own code, signed-in
 * people and add-ons have no limits. A dry run counts for nothing.
 *
 * The counts are kept in transients, one per app, count and window; they reset by themselves.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The default limits.
 *
 * @return array<string,int> `changes_hour`, `changes_day`, `client_hour`, `client_day`.
 */
function mankai_api_default_limits() {
	$limits = array(
		'changes_hour' => 100,
		'changes_day'  => 500,
		'client_hour'  => 10,
		'client_day'   => 20,
	);
	/**
	 * Filters the default limits of a connected app (each a count; 0 means none may run).
	 *
	 * @param array<string,int> $limits `changes_hour`, `changes_day`, `client_hour`, `client_day`.
	 */
	$filtered = apply_filters( 'mankai_api_default_limits', $limits );
	return mankai_api_clean_limits( is_array( $filtered ) ? $filtered : array(), $limits );
}

/**
 * Limits cleaned: each a whole number from 0 to 100000, the fallback where one is missing.
 *
 * @param mixed             $given    As given.
 * @param array<string,int> $fallback The limits to fall back on.
 * @return array<string,int>
 */
function mankai_api_clean_limits( $given, array $fallback ) {
	$given = is_array( $given ) ? $given : array();
	$out   = array();
	foreach ( $fallback as $key => $value ) {
		$out[ $key ] = isset( $given[ $key ] ) && is_numeric( $given[ $key ] ) ? min( 100000, max( 0, (int) $given[ $key ] ) ) : (int) $value;
	}
	return $out;
}

/**
 * A connection's limits: its own, where the studio set them, else the defaults.
 *
 * @param array<string,mixed> $connection The connection.
 * @return array<string,int>
 */
function mankai_api_limits_for( array $connection ) {
	return mankai_api_clean_limits( $connection['limits'] ?? array(), mankai_api_default_limits() );
}

/**
 * The counts an ability's call adds to: `changes`, and `client` when it reaches a client.
 *
 * @param array<string,mixed> $ability The ability.
 * @return string[]
 */
function mankai_api_limit_counts( array $ability ) {
	if ( 'read' === $ability['risk'] ) {
		return array();
	}
	return 'sends-to-clients' === $ability['risk'] ? array( 'changes', 'client' ) : array( 'changes' );
}

/**
 * The windows a count is kept over: name => seconds.
 *
 * @return array<string,int>
 */
function mankai_api_limit_windows() {
	return array(
		'hour' => HOUR_IN_SECONDS,
		'day'  => DAY_IN_SECONDS,
	);
}

/**
 * Where one count is kept.
 *
 * @param string $connection_id The connection's id.
 * @param string $count         `changes` or `client`.
 * @param string $window        `hour` or `day`.
 * @param int    $now           Unix time.
 * @return string
 */
function mankai_api_limit_key( $connection_id, $count, $window, $now ) {
	$seconds = mankai_api_limit_windows()[ $window ];
	return 'mankai_api_lim_' . md5( $connection_id . '|' . $count . '|' . $window . '|' . (int) floor( $now / $seconds ) );
}

/**
 * Why a connection may not make this call now, or null (it is under every limit).
 *
 * @param array<string,mixed> $ability    The ability.
 * @param array<string,mixed> $connection The connection.
 * @param int|null            $now        Unix time (tests), or null for now.
 * @return WP_Error|null
 */
function mankai_api_limit_refusal( array $ability, array $connection, $now = null ) {
	$now    = null === $now ? time() : (int) $now;
	$limits = mankai_api_limits_for( $connection );
	foreach ( mankai_api_limit_counts( $ability ) as $count ) {
		foreach ( mankai_api_limit_windows() as $window => $seconds ) {
			$used = (int) get_transient( mankai_api_limit_key( (string) $connection['id'], $count, $window, $now ) );
			if ( $used < $limits[ $count . '_' . $window ] ) {
				continue;
			}
			$wait = $seconds - ( $now % $seconds );
			return new WP_Error(
				'mankai_api_rate_limited',
				'client' === $count
					/* translators: %d: minutes until the app may try again. */
					? sprintf( _n( 'This app has sent as many client messages as the studio allows for now. Try again in %d minute.', 'This app has sent as many client messages as the studio allows for now. Try again in %d minutes.', (int) ceil( $wait / 60 ), 'mankai-crm' ), (int) ceil( $wait / 60 ) )
					/* translators: %d: minutes until the app may try again. */
					: sprintf( _n( 'This app has made as many changes as the studio allows for now. Try again in %d minute.', 'This app has made as many changes as the studio allows for now. Try again in %d minutes.', (int) ceil( $wait / 60 ), 'mankai-crm' ), (int) ceil( $wait / 60 ) ),
				array(
					'status'      => 429,
					'retry_after' => $wait,
				)
			);
		}
	}
	return null;
}

/**
 * Count a call against a connection's limits.
 *
 * @param array<string,mixed> $ability    The ability.
 * @param array<string,mixed> $connection The connection.
 * @param int|null            $now        Unix time (tests), or null for now.
 * @return void
 */
function mankai_api_limit_count( array $ability, array $connection, $now = null ) {
	$now = null === $now ? time() : (int) $now;
	foreach ( mankai_api_limit_counts( $ability ) as $count ) {
		foreach ( mankai_api_limit_windows() as $window => $seconds ) {
			$key = mankai_api_limit_key( (string) $connection['id'], $count, $window, $now );
			set_transient( $key, (int) get_transient( $key ) + 1, $seconds );
		}
	}
}
