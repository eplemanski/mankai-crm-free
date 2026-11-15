<?php
/**
 * Readers for values that arrive in the address bar or in server variables.
 *
 * Pages that only show something for a link (a tab, a record number, a return from a payment page) read the
 * address through these functions. Each reader unslashes the value and cleans it with the narrowest function that
 * fits, so the caller never sees a raw superglobal, and the query string is read in one place. A link cannot carry
 * a nonce, so none of these is used to change data on the strength of the query string alone: whatever acts on a
 * value checks who is asking. Reads that change data (a POST) are not here: their handlers verify a nonce first.
 *
 * A value of the wrong shape (a list where one value is expected, or the reverse) is treated as missing.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The query string exactly as PHP parsed it (slashed). The only place that reads $_GET; callers get values from
 * the readers below, each of which cleans what it returns.
 *
 * @return array<string,mixed>
 */
function mankai_request_query_raw() {
	$query = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display state from the address; see the note at the top of this file.
	return is_array( $query ) ? $query : array();
}

/**
 * The query string as WordPress holds it (slashed), with invalid UTF-8 replaced and nothing else changed.
 *
 * For functions that take an optional $source and run their own wp_unslash() and their own cleaner over each
 * value they use, so a caller can hand them a fixed array in a test and the live query in a request. Use the
 * single-value readers below when you want one cleaned value.
 *
 * @return array<string,mixed>
 */
function mankai_request_get_source() {
	return mankai_request_text_deep( mankai_request_query_raw() );
}

/**
 * A request value with invalid UTF-8 replaced in every string in it, arrays kept as arrays.
 *
 * @param mixed $value String, number or (nested) array.
 * @return mixed
 */
function mankai_request_text_deep( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'mankai_request_text_deep', $value );
	}
	return is_scalar( $value ) ? wp_check_invalid_utf8( (string) $value ) : '';
}

/**
 * One query value, unslashed, when it is a single value (not a list).
 *
 * @param string $name Query key.
 * @return string|null Null when the key is absent or holds a list.
 */
function mankai_request_get_scalar( $name ) {
	$query = mankai_request_query_raw();
	if ( ! isset( $query[ $name ] ) || ! is_scalar( $query[ $name ] ) ) {
		return null;
	}
	return (string) wp_unslash( $query[ $name ] );
}

/**
 * Whether the address carries a query value with this name (an empty string counts, as isset() does).
 *
 * @param string $name Query key.
 * @return bool
 */
function mankai_request_has_get( $name ) {
	$query = mankai_request_query_raw();
	return isset( $query[ $name ] );
}

/**
 * Whether the address carries a non-empty query value with this name (empty() rules: '', '0' and an empty list
 * are not).
 *
 * @param string $name Query key.
 * @return bool
 */
function mankai_request_get_filled( $name ) {
	$query = mankai_request_query_raw();
	return ! empty( $query[ $name ] );
}

/**
 * A query value as plain text.
 *
 * @param string $name    Query key.
 * @param string $fallback Returned when the key is absent or holds a list.
 * @return string
 */
function mankai_request_get_text( $name, $fallback = '' ) {
	$value = mankai_request_get_scalar( $name );
	return null === $value ? $fallback : sanitize_text_field( $value );
}

/**
 * A query value as a lowercase key (letters, digits, dashes, underscores).
 *
 * @param string $name    Query key.
 * @param string $fallback Returned when the key is absent or holds a list.
 * @return string
 */
function mankai_request_get_key( $name, $fallback = '' ) {
	$value = mankai_request_get_scalar( $name );
	return null === $value ? $fallback : sanitize_key( $value );
}

/**
 * A query value as a non-negative whole number.
 *
 * @param string $name    Query key.
 * @param int    $fallback Returned when the key is absent or holds a list.
 * @return int
 */
function mankai_request_get_int( $name, $fallback = 0 ) {
	$value = mankai_request_get_scalar( $name );
	return null === $value ? $fallback : absint( $value );
}

/**
 * A query value as an email address.
 *
 * @param string $name Query key.
 * @return string
 */
function mankai_request_get_email( $name ) {
	$value = mankai_request_get_scalar( $name );
	return null === $value ? '' : sanitize_email( $value );
}

/**
 * A query value as a URL for storing or redirecting (not for printing: escape that at output).
 *
 * @param string $name Query key.
 * @return string
 */
function mankai_request_get_url( $name ) {
	$value = mankai_request_get_scalar( $name );
	return null === $value ? '' : esc_url_raw( $value );
}

/**
 * The names of the query values the address carries, as strings. For comparing against a list of names; the
 * values are read with the other readers.
 *
 * @return string[]
 */
function mankai_request_get_names() {
	return array_map( 'strval', array_keys( mankai_request_query_raw() ) );
}

/**
 * A server variable, unslashed, when it is set and a single value.
 *
 * @param string $name Server variable name.
 * @return string|null
 */
function mankai_request_server_scalar( $name ) {
	if ( ! isset( $_SERVER[ $name ] ) || ! is_scalar( $_SERVER[ $name ] ) ) {
		return null;
	}
	return (string) wp_unslash( $_SERVER[ $name ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslashed here; every caller below cleans it on its return line.
}

/**
 * A server variable as plain text (method, accept header, user agent, host).
 *
 * @param string $name Server variable name.
 * @return string
 */
function mankai_request_server_text( $name ) {
	$value = mankai_request_server_scalar( $name );
	return null === $value ? '' : sanitize_text_field( $value );
}

/**
 * A server variable that holds an address or a path (REQUEST_URI, HTTP_REFERER), cleaned for parsing.
 * Percent-encoding is kept.
 *
 * @param string $name Server variable name.
 * @return string
 */
function mankai_request_server_url( $name ) {
	$value = mankai_request_server_scalar( $name );
	return null === $value ? '' : esc_url_raw( $value );
}

/**
 * The request address (path and query) cleaned for parsing. Percent-encoding is kept.
 *
 * @return string
 */
function mankai_request_server_uri() {
	return mankai_request_server_url( 'REQUEST_URI' );
}

/**
 * The upper-case request method (GET, POST, ...).
 *
 * @return string
 */
function mankai_request_method() {
	return strtoupper( mankai_request_server_text( 'REQUEST_METHOD' ) );
}

/**
 * Puts values into the query for the duration of a server-side replay (a verified webhook that runs the
 * browser-return code for a user), and hands back what was there to put back afterwards.
 *
 * @param array<string,mixed> $values Query values to merge in.
 * @return array<string,mixed> The query as it was; pass it to mankai_request_get_restore().
 */
function mankai_request_get_swap( array $values ) {
	$previous = mankai_request_query_raw();
	$_GET     = array_merge( $previous, $values );
	return $previous;
}

/**
 * Puts the query back as mankai_request_get_swap() found it.
 *
 * @param array<string,mixed> $previous What mankai_request_get_swap() returned.
 * @return void
 */
function mankai_request_get_restore( array $previous ) {
	$_GET = $previous;
}

/**
 * Puts exactly these values in the query while a server-side render that reads its query runs (the browser-drawn
 * screens draw a PHP pane with the address the pane would have had), and hands back what was there to put back
 * afterwards with mankai_request_get_restore().
 *
 * @param array<string,mixed> $values The query the render reads (slashed, as PHP gives $_GET).
 * @return array<string,mixed> The query as it was.
 */
function mankai_request_get_replace( array $values ) {
	$previous = mankai_request_query_raw();
	$_GET     = $values;
	return $previous;
}
