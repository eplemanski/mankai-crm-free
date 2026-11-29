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
 * The query string as PHP parsed it (still slashed, as WordPress holds it), every value cleaned as plain text. The
 * only place that reads $_GET for its values; callers get values from the readers below, each of which cleans
 * what it returns.
 *
 * @return array<string,mixed>
 */
function mankai_request_query_raw() {
	// Unslashed, cleaned, then slashed again: the contract of this function is a slashed query, as WordPress holds it.
	return is_array( $_GET ) ? mankai_request_text_deep( wp_unslash( $_GET ), true ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display state from the address; see the note at the top of this file.
}

/**
 * The query string as WordPress holds it (slashed), every value cleaned as plain text (tags and stray octets gone).
 *
 * For functions that take an optional $source and run their own wp_unslash() and their own cleaner over each
 * value they use, so a caller can hand them a fixed array in a test and the live query in a request. Use the
 * single-value readers below when you want one cleaned value.
 *
 * @return array<string,mixed>
 */
function mankai_request_get_source() {
	return mankai_request_query_raw();
}

/**
 * A request value with every string in it cleaned as plain text (sanitize_text_field()), arrays kept as arrays.
 *
 * @param mixed $value String, number or (nested) array.
 * @param bool  $slash Whether to add the slashes WordPress puts on request values back after cleaning.
 * @return mixed
 */
function mankai_request_text_deep( $value, $slash = false ) {
	if ( is_array( $value ) ) {
		return array_map(
			static function ( $item ) use ( $slash ) {
				return mankai_request_text_deep( $item, $slash );
			},
			$value
		);
	}
	if ( ! is_scalar( $value ) ) {
		return '';
	}
	$text = sanitize_text_field( (string) $value );
	return $slash ? addslashes( $text ) : $text;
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
 * A server variable, unslashed and cleaned as plain text, when it is set and a single value.
 *
 * @param string $name Server variable name.
 * @return string|null
 */
function mankai_request_server_scalar( $name ) {
	if ( ! isset( $_SERVER[ $name ] ) || ! is_scalar( $_SERVER[ $name ] ) ) {
		return null;
	}
	return sanitize_text_field( wp_unslash( $_SERVER[ $name ] ) );
}

/**
 * A server variable as plain text (method, accept header, user agent, host).
 *
 * @param string $name Server variable name.
 * @return string
 */
function mankai_request_server_text( $name ) {
	$value = mankai_request_server_scalar( $name );
	return null === $value ? '' : $value;
}

/**
 * A server variable that holds an address or a path (REQUEST_URI, HTTP_REFERER), cleaned for parsing.
 * Percent-encoding is kept.
 *
 * @param string $name     Server variable name.
 * @param string $fallback What to return when it is missing or empty after cleaning.
 * @return string
 */
function mankai_request_server_url( $name, $fallback = '' ) {
	if ( ! isset( $_SERVER[ $name ] ) || ! is_scalar( $_SERVER[ $name ] ) ) {
		return $fallback;
	}
	$url = esc_url_raw( wp_unslash( $_SERVER[ $name ] ) );
	return '' === $url ? $fallback : $url;
}

/**
 * The request address (path and query) cleaned for parsing. Percent-encoding is kept.
 *
 * @param string $fallback What to return when there is none.
 * @return string
 */
function mankai_request_server_uri( $fallback = '' ) {
	return mankai_request_server_url( 'REQUEST_URI', $fallback );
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
	$previous = mankai_request_query_raw(); // The query as the readers see it: cleaned, slashed.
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
	$previous = mankai_request_query_raw(); // The query as the readers see it: cleaned, slashed.
	$_GET     = $values;
	return $previous;
}

/**
 * Puts the rich-text fields of a form back into a copy of it that was cleaned as plain text.
 *
 * A form that mixes plain fields and studio-written HTML is read twice where it comes in: once through
 * sanitize_textarea_field() and once through wp_kses_post(). This takes every field whose key is in $rich_keys from
 * the second copy and every other field from the first, at any depth, so a plain field never gains `&amp;` and an
 * HTML field keeps its markup.
 *
 * @param array<string,mixed> $plain     The form with every string cleaned as plain text.
 * @param array<string,mixed> $rich      The same form with every string run through wp_kses_post().
 * @param string[]            $rich_keys Keys whose value is HTML.
 * @return array<string,mixed>
 */
function mankai_request_merge_rich( array $plain, array $rich, array $rich_keys ) {
	foreach ( $plain as $key => $value ) {
		if ( ! array_key_exists( $key, $rich ) ) {
			continue;
		}
		if ( in_array( (string) $key, $rich_keys, true ) ) {
			$plain[ $key ] = $rich[ $key ];
		} elseif ( is_array( $value ) && is_array( $rich[ $key ] ) ) {
			$plain[ $key ] = mankai_request_merge_rich( $value, $rich[ $key ], $rich_keys );
		}
	}
	return $plain;
}

/**
 * One uploaded file as PHP received it, each part cleaned for what it is: the name as plain text, the type as a
 * mime type, the temporary path with markup taken out and nothing else changed (is_uploaded_file() still has to confirm
 * it), the size and error code as whole numbers. A missing or multiple-file upload gives an
 * empty array.
 *
 * @param string $key The upload's field name.
 * @return array{name:string,type:string,tmp_name:string,error:int,size:int}|array{}
 */
function mankai_request_file( $key ) {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- the callers verify their nonce (or their upload token) before they read a file.
	if ( ! isset( $_FILES[ $key ] ) || ! is_array( $_FILES[ $key ] ) ) {
		return array();
	}
	if ( ! isset( $_FILES[ $key ]['name'], $_FILES[ $key ]['tmp_name'] ) || ! is_string( $_FILES[ $key ]['name'] ) || ! is_string( $_FILES[ $key ]['tmp_name'] ) ) {
		return array();
	}
	return array(
		'name'     => sanitize_text_field( $_FILES[ $key ]['name'] ),
		'type'     => isset( $_FILES[ $key ]['type'] ) && is_string( $_FILES[ $key ]['type'] ) ? sanitize_mime_type( $_FILES[ $key ]['type'] ) : '',
		'tmp_name' => wp_strip_all_tags( $_FILES[ $key ]['tmp_name'] ),
		'error'    => isset( $_FILES[ $key ]['error'] ) && ! is_array( $_FILES[ $key ]['error'] ) ? absint( $_FILES[ $key ]['error'] ) : 0,
		'size'     => isset( $_FILES[ $key ]['size'] ) && ! is_array( $_FILES[ $key ]['size'] ) ? absint( $_FILES[ $key ]['size'] ) : 0,
	);
	// phpcs:enable WordPress.Security.NonceVerification.Missing
}

/**
 * A posted form field that holds an array of fields (a settings group, a list of rows), unslashed and cleaned at
 * every depth: plain text with line breaks kept, except the fields named in $kinds, which are read the way their
 * content needs. `html` fields hold studio-written HTML and go through wp_kses_post(); `url` fields hold addresses
 * and go through esc_url_raw(), which keeps their percent-encoding. The caller has verified its nonce.
 *
 * @param string                 $key   The `$_POST` key.
 * @param array<string,string[]> $kinds Field names, at any depth, by kind: `html` and `url`.
 * @return array<string,mixed> Empty when the field is missing or not an array.
 */
function mankai_request_post_form( $key, array $kinds = array() ) {
	if ( ! isset( $_POST[ $key ] ) || ! is_array( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- every caller has verified its nonce.
		return array();
	}
	$form = (array) map_deep( wp_unslash( $_POST[ $key ] ), 'sanitize_textarea_field' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- as above.
	if ( ! empty( $kinds['html'] ) ) {
		$rich = (array) map_deep( wp_unslash( $_POST[ $key ] ), 'wp_kses_post' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- as above.
		$form = mankai_request_merge_rich( $form, $rich, $kinds['html'] );
	}
	if ( ! empty( $kinds['url'] ) ) {
		$urls = (array) map_deep( wp_unslash( $_POST[ $key ] ), 'esc_url_raw' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- as above.
		$form = mankai_request_merge_rich( $form, $urls, $kinds['url'] );
	}
	return $form;
}

/**
 * Every field of the posted form, unslashed and cleaned as mankai_request_post_form() cleans a group of fields. For
 * handlers that hand the whole form to a function that reads the fields it needs and cleans each by its type.
 *
 * @param array<string,string[]> $kinds Field names by kind: `html` and `url` (see mankai_request_post_form()), and `raw`:
 *                                      fields (a password) that are unslashed and nothing more, because a cleaner
 *                                      would change what the person typed.
 * @return array<string,mixed>
 */
function mankai_request_post_all( array $kinds = array() ) {
	$form = (array) map_deep( wp_unslash( $_POST ), 'sanitize_textarea_field' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- every caller has verified its nonce.
	if ( ! empty( $kinds['html'] ) ) {
		$rich = (array) map_deep( wp_unslash( $_POST ), 'wp_kses_post' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- as above.
		$form = mankai_request_merge_rich( $form, $rich, $kinds['html'] );
	}
	if ( ! empty( $kinds['url'] ) ) {
		$urls = (array) map_deep( wp_unslash( $_POST ), 'esc_url_raw' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- as above.
		$form = mankai_request_merge_rich( $form, $urls, $kinds['url'] );
	}
	if ( ! empty( $kinds['raw'] ) ) {
		$form = mankai_request_merge_rich( $form, (array) wp_unslash( $_POST ), $kinds['raw'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- as above.
	}
	return $form;
}

/**
 * A decoded JSON value with every string cleaned as plain text, at any depth. Numbers, booleans and null are kept as
 * they are (sanitize_text_field() would turn `false` into an empty string), and so are the shape and the order.
 *
 * @param mixed $value     What json_decode( $text, true ) gave.
 * @param bool  $multiline True keeps line breaks in the strings (sanitize_textarea_field()).
 * @return mixed
 */
function mankai_request_sanitize_decoded( $value, $multiline = false ) {
	if ( is_array( $value ) ) {
		$out = array();
		foreach ( $value as $key => $item ) {
			$out[ is_string( $key ) ? sanitize_text_field( $key ) : $key ] = mankai_request_sanitize_decoded( $item, $multiline );
		}
		return $out;
	}
	if ( is_string( $value ) ) {
		return $multiline ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
	}
	return $value;
}

/**
 * The names of the cookies the request carries, as plain strings. For code that looks for a cookie by the shape of
 * its name; the values are read one at a time by whatever needs them.
 *
 * @return string[]
 */
function mankai_request_cookie_names() {
	return array_map( 'sanitize_text_field', array_map( 'strval', array_keys( is_array( $_COOKIE ) ? $_COOKIE : array() ) ) );
}
