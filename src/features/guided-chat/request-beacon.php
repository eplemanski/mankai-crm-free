<?php
/**
 * Guided chat: the beacon that tells a staff screen a live chat request changed, without starting WordPress.
 *
 * A staff screen used to learn of a waiting request only by asking the server (REST `guided/live/pending`), and each
 * of those asks starts WordPress, so a visible screen away from Messages asked every 30 seconds and a request could
 * wait most of its minute unseen. The beacon is one small static file in uploads that the web server hands out
 * without PHP:
 *
 *     wp-content/uploads/mankai-crm-beacon/beacon-<site token>.txt   {"n":1731600000123,"t":1731600000}
 *
 * `n` is a number that only grows and changes whenever a request is made, answered (accepted, "Not now") or
 * cancelled; `t` is the time of that change in seconds. Nothing else: no name, no message, nothing about a visitor, so
 * a stranger who finds the file learns only that the chat was used at some moment. The file name carries a random
 * per-site token so it is not a known address. The staff script (assets/js/guided-chat-staff.js) reads it every few
 * seconds and runs the real poll at once when `n` changed.
 *
 * The beacon only brings the poll forward; the poll stays the source of truth, and every failure leaves today's
 * pace in place:
 * - The staff screen is given the address only when the file is in place and uploads are on this site's own host (a
 *   cross-origin read would be blocked), and the `mankai_gchat_beacon_enabled` filter has not turned it off.
 * - Every poll answer carries the server's own `n` (`beacon`). A script that reads a file behind that number (a
 *   cache in front of uploads that ignores the query string and keeps an old copy, a write that failed) stops
 *   trusting the file for a while and polls at the old pace.
 * - A file that cannot be written means no address is sent. Uninstall removes the folder
 *   (src/core/lifecycle.php, mankai_portal_lifecycle_cache_upload_dirs()) and the option with the rest of the
 *   `mankai_gchat_` options.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'mankai_gchat_live_requested', 'mankai_gchat_beacon_bump' );
add_action( 'mankai_gchat_live_changed', 'mankai_gchat_beacon_bump' );

/**
 * The beacon's stored state: its file token and the last number written.
 *
 * @return array{token:string,n:int}
 */
function mankai_gchat_beacon_state() {
	$state = get_option( 'mankai_gchat_beacon', array() );
	$state = is_array( $state ) ? $state : array();
	return array(
		'token' => isset( $state['token'] ) && 1 === preg_match( '/^[a-z0-9]{16}$/', (string) $state['token'] ) ? (string) $state['token'] : '',
		'n'     => max( 0, (int) ( $state['n'] ?? 0 ) ),
	);
}

/**
 * The number the server is at: what the beacon file says when it is in step, and what every poll answer carries.
 *
 * @return int
 */
function mankai_gchat_beacon_seq() {
	return mankai_gchat_beacon_state()['n'];
}

/**
 * Whether the beacon may be used (the filter lets a site turn it off).
 *
 * @return bool
 */
function mankai_gchat_beacon_enabled() {
	/**
	 * Whether live chat requests are announced through the beacon file. Off: staff screens only poll, as before.
	 *
	 * @param bool $on Whether the beacon is used.
	 */
	return (bool) apply_filters( 'mankai_gchat_beacon_enabled', true );
}

/**
 * Where the beacon file is: its path and its address, or an empty array when uploads cannot be used or the
 * address is on another host than the CRM (the browser would refuse to read it).
 *
 * @param string $token The file token.
 * @return array{path?:string,url?:string}
 */
function mankai_gchat_beacon_place( $token ) {
	$uploads = wp_get_upload_dir();
	if ( '' === $token || ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) || empty( $uploads['baseurl'] ) ) {
		return array();
	}
	$scheme = is_ssl() ? 'https' : 'http';
	$url    = untrailingslashit( set_url_scheme( (string) $uploads['baseurl'], $scheme ) ) . '/mankai-crm-beacon/beacon-' . $token . '.txt';
	$mine   = wp_parse_url( admin_url(), PHP_URL_HOST );
	$theirs = wp_parse_url( $url, PHP_URL_HOST );
	if ( ! is_string( $mine ) || ! is_string( $theirs ) || strtolower( $mine ) !== strtolower( $theirs ) ) {
		return array();
	}
	return array(
		'path' => untrailingslashit( wp_normalize_path( (string) $uploads['basedir'] ) ) . '/mankai-crm-beacon/beacon-' . $token . '.txt',
		'url'  => $url,
	);
}

/**
 * Writes the beacon file for a number (whole, then renamed into place, so no read sees half of it).
 *
 * @param string $token The file token.
 * @param int    $n     The number.
 * @return bool Whether the file is in place.
 */
function mankai_gchat_beacon_write( $token, $n ) {
	$place = mankai_gchat_beacon_place( $token );
	if ( ! $place || ! function_exists( 'mankai_static_mirror_put' ) ) {
		return false;
	}
	return mankai_static_mirror_put(
		$place['path'],
		wp_json_encode(
			array(
				'n' => (int) $n,
				't' => time(),
			)
		)
	);
}

/**
 * A live chat request was made, answered or cancelled: the number goes up and the file says so.
 *
 * @return void
 */
function mankai_gchat_beacon_bump() {
	if ( ! mankai_gchat_beacon_enabled() ) {
		return;
	}
	$state = mankai_gchat_beacon_state();
	if ( '' === $state['token'] ) {
		$state['token'] = strtolower( wp_generate_password( 16, false, false ) );
	}
	// The time in milliseconds, and never less than one more than before, so two changes in one millisecond differ.
	$state['n'] = max( (int) floor( microtime( true ) * 1000 ), $state['n'] + 1 );
	update_option( 'mankai_gchat_beacon', $state, true );
	mankai_gchat_beacon_write( $state['token'], $state['n'] );
}

/**
 * The address the staff screen reads the beacon from, or an empty string when it should only poll: the beacon is off,
 * cannot be written, or sits on another host. The file is made when it is not there yet.
 *
 * @return string
 */
function mankai_gchat_beacon_url() {
	if ( ! mankai_gchat_beacon_enabled() ) {
		return '';
	}
	$state = mankai_gchat_beacon_state();
	if ( '' === $state['token'] ) {
		$state['token'] = strtolower( wp_generate_password( 16, false, false ) );
		update_option( 'mankai_gchat_beacon', $state, true );
	}
	$place = mankai_gchat_beacon_place( $state['token'] );
	if ( ! $place ) {
		return '';
	}
	// A file that is missing, or behind the stored number (a write that failed earlier), is made again.
	$text    = is_file( $place['path'] ) ? file_get_contents( $place['path'] ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file of the plugin's own in uploads.
	$current = json_decode( (string) $text, true );
	if ( ( ! is_array( $current ) || (int) ( $current['n'] ?? -1 ) !== $state['n'] ) && ! mankai_gchat_beacon_write( $state['token'], $state['n'] ) ) {
		return '';
	}
	return $place['url'];
}
