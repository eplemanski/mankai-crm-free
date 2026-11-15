<?php
/**
 * How long something takes, in plain words: "1 hour 30 minutes", never "90 minutes". Every place that
 * shows how long a session, a session type or an add-on is uses mankai_portal_duration_words(); screens that
 * recompute a length while people pick things (booking add-ons, the session type editor) use its twin in
 * the browser, assets/js/duration-words.js, with the same translated words.
 *
 * Safe to load on its own (no hooks, no currency helpers), like civil-date.php beside it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A length in plain words, hours then minutes: 45 is "45 minutes", 60 "1 hour", 90 "1 hour 30 minutes",
 * 475 "7 hours 55 minutes". Halves are not special ("1 hour 30 minutes", not "an hour and a half").
 *
 * @param int|string $minutes Length in minutes.
 * @return string '' when there is no length (0, less, or empty).
 */
function mankai_portal_duration_words( $minutes ): string {
	$minutes = (int) $minutes;
	if ( $minutes < 1 ) {
		return '';
	}
	$hours = intdiv( $minutes, 60 );
	$rest  = $minutes % 60;
	$parts = array();
	if ( $hours > 0 ) {
		/* translators: %s: number of hours. */
		$parts[] = sprintf( _n( '%s hour', '%s hours', $hours, 'mankai-crm' ), $hours );
	}
	if ( $rest > 0 ) {
		/* translators: %s: number of minutes. */
		$parts[] = sprintf( _n( '%s minute', '%s minutes', $rest, 'mankai-crm' ), $rest );
	}
	if ( 2 === count( $parts ) ) {
		/* translators: A length of time. 1: the hours, e.g. "7 hours"; 2: the minutes, e.g. "55 minutes". */
		return sprintf( _x( '%1$s %2$s', 'hours then minutes', 'mankai-crm' ), $parts[0], $parts[1] );
	}
	return $parts[0];
}

/**
 * The words assets/js/duration-words.js builds a length from: the same strings as
 * mankai_portal_duration_words(), with each unit's one and many forms.
 *
 * @return array{hour:string,hours:string,minute:string,minutes:string,join:string}
 */
function mankai_portal_duration_words_l10n(): array {
	return array(
		/* translators: %s: number of hours. */
		'hour'    => _n( '%s hour', '%s hours', 1, 'mankai-crm' ),
		/* translators: %s: number of hours. */
		'hours'   => _n( '%s hour', '%s hours', 2, 'mankai-crm' ),
		/* translators: %s: number of minutes. */
		'minute'  => _n( '%s minute', '%s minutes', 1, 'mankai-crm' ),
		/* translators: %s: number of minutes. */
		'minutes' => _n( '%s minute', '%s minutes', 2, 'mankai-crm' ),
		/* translators: A length of time. 1: the hours, e.g. "7 hours"; 2: the minutes, e.g. "55 minutes". */
		'join'    => _x( '%1$s %2$s', 'hours then minutes', 'mankai-crm' ),
	);
}

/**
 * Registers assets/js/duration-words.js (window.mankaiDurationWords) with its words, once per request, and
 * returns its handle for a script's dependency list.
 *
 * @return string Script handle.
 */
function mankai_portal_duration_words_script(): string {
	$handle = 'mankai-duration-words';
	if ( wp_script_is( $handle, 'registered' ) ) {
		return $handle;
	}
	$rel  = 'assets/js/duration-words.js';
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
	$ver  = file_exists( $path ) ? (string) filemtime( $path ) : false;
	wp_register_script( $handle, trailingslashit( MANKAI_PORTAL_URL ) . $rel, array(), $ver, true );
	wp_add_inline_script(
		$handle,
		'window.mankaiDurationWordsL10n = ' . wp_json_encode( mankai_portal_duration_words_l10n(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
		'before'
	);
	return $handle;
}
