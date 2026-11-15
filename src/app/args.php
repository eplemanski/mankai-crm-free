<?php
/**
 * An operation's arguments: the types an operation may declare, the check that every registered resource declares
 * only those (mankai_app_resource_problems()), and how a request's arguments are read against the declaration.
 *
 * A declaration is name => type, or name => array( 'type' => type, 'required' => bool, 'max' => int ). `max` is the
 * longest string (characters) or list (items) the argument may be; each type has a default (mankai_app_arg_types()).
 *
 * Reading a request (mankai_app_check_args()): an argument that is not declared is dropped; one that is declared and
 * sent with the wrong shape (a list for a string, a word for a number), or longer than its `max`, makes the whole
 * operation answer `invalid` with that field named, never run with the argument left out; a required one that is
 * missing does the same. An empty string for a number or a list of numbers counts as not sent (an address's empty
 * filter).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The argument types and the longest value each takes by default: characters for a string, items for a list.
 *
 * @return array<string,int>
 */
function mankai_app_arg_types() {
	return array(
		'text'     => 1000,
		'textarea' => 100000,
		'key'      => 200,
		'int'      => 32,
		'bool'     => 8,
		'email'    => 254,
		'url'      => 2048,
		'ints'     => 500,
		'keys'     => 500,
		'password' => 200,
		'html'     => 100000,
		'rows'     => 200,
		'form'     => 1000,
		'json'     => 2000000,
		'link'     => 10000, // Above the tracking panel's own 2,000, so its refusal and words are the handler's.
		'data'     => 100,
	);
}

/**
 * A declaration as `type`, `required`, `max` and, for a list of records, `fields`.
 *
 * A list of records (an editor's rows) is declared `array( 'rows' => array( field => declaration ) )`: type `rows`,
 * at most 200 records, each a JSON object whose fields are checked by their own declarations and whose other keys
 * are dropped. It is never read from an address.
 *
 * @param mixed $decl The declaration: a type, or an array with `type`, `required` and `max`, or with `rows`.
 * @return array{type:string,required:bool,max:int,fields:array<string,mixed>}
 */
function mankai_app_arg_decl( $decl ) {
	$types = mankai_app_arg_types();
	$rows  = is_array( $decl ) && is_array( $decl['rows'] ?? null );
	$type  = $rows ? 'rows' : ( is_array( $decl ) ? (string) ( $decl['type'] ?? '' ) : (string) $decl );
	$max   = is_array( $decl ) && isset( $decl['max'] ) ? (int) $decl['max'] : (int) ( $types[ $type ] ?? 0 );
	return array(
		'type'     => $type,
		'required' => is_array( $decl ) && ! empty( $decl['required'] ),
		'max'      => max( 0, $max ),
		'fields'   => $rows ? $decl['rows'] : array(),
	);
}

/**
 * A list of records checked against its fields' declarations (mankai_app_arg_decl()).
 *
 * @param mixed               $value  The list as sent.
 * @param array<string,mixed> $fields Field => declaration.
 * @return array<int,array<string,mixed>>|null Null when it is not a list of objects or a record has a wrong field.
 */
function mankai_app_check_rows( $value, array $fields ) {
	if ( ! is_array( $value ) || array_values( $value ) !== $value ) {
		return null;
	}
	$out = array();
	foreach ( $value as $row ) {
		$checked = is_array( $row ) ? mankai_app_check_args( $row, $fields ) : null;
		if ( null === $checked || $checked['fields'] ) {
			return null;
		}
		$out[] = $checked['args'];
	}
	return $out;
}

/**
 * What is wrong with a resource map's declarations: every argument of an unknown type, by resource and operation.
 * A resource with a problem is not offered at all (mankai_app_resources()), so a type lost in a merge refuses its
 * operations instead of running them without that argument.
 *
 * @param array<string,array<string,mixed>> $resources The resource map.
 * @return array<string,string[]> Resource name => problems.
 */
function mankai_app_resource_problems( array $resources ) {
	$types    = mankai_app_arg_types();
	$problems = array();
	foreach ( $resources as $name => $resource ) {
		$ops = is_array( $resource['ops'] ?? null ) ? $resource['ops'] : array();
		foreach ( $ops as $op => $entry ) {
			$args = is_array( $entry['args'] ?? null ) ? $entry['args'] : array();
			foreach ( $args as $arg => $decl ) {
				$decl = mankai_app_arg_decl( $decl );
				foreach ( array_merge( array( $arg => $decl ), $decl['fields'] ) as $field => $one ) {
					$type = mankai_app_arg_decl( $one )['type'];
					if ( ! isset( $types[ $type ] ) || ( $field !== $arg && 'rows' === $type ) ) {
						$problems[ (string) $name ][] = sprintf( '%s.%s: argument %s has an unknown type "%s"', $name, $op, $field, $type );
					}
				}
			}
		}
	}
	return $problems;
}

/**
 * The resource map without the resources whose declarations are wrong, each reported once per request.
 *
 * @param array<string,array<string,mixed>> $resources The resource map.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_drop_broken_resources( array $resources ) {
	static $told = array();
	foreach ( mankai_app_resource_problems( $resources ) as $name => $problems ) {
		unset( $resources[ $name ] );
		if ( isset( $told[ $name ] ) ) {
			continue;
		}
		$told[ $name ] = true;
		$text          = 'Mankai app: resource ' . $name . ' is not offered: ' . implode( '; ', $problems );
		if ( function_exists( 'mankai_log' ) ) {
			mankai_log( $text );
		}
		if ( function_exists( '_doing_it_wrong' ) ) {
			_doing_it_wrong( 'mankai_app_resources', esc_html( $text ), '1.2.0' );
		}
	}
	return $resources;
}

/**
 * A request's arguments read against an operation's declaration.
 *
 * @param array<string,mixed> $raw  Arguments as sent (already unslashed by the door).
 * @param array<string,mixed> $spec Name => declaration.
 * @return array{args:array<string,mixed>,fields:array<string,string>} The clean arguments, and what is wrong (field
 *                                                                      name => words); fields not empty means the
 *                                                                      operation answers `invalid`.
 */
function mankai_app_check_args( array $raw, array $spec ) {
	$args   = array();
	$fields = array();
	foreach ( $spec as $name => $decl ) {
		$decl = mankai_app_arg_decl( $decl );
		$sent = array_key_exists( $name, $raw ) && ! ( '' === $raw[ $name ] && in_array( $decl['type'], array( 'int', 'ints' ), true ) );
		if ( ! $sent ) {
			if ( $decl['required'] ) {
				$fields[ $name ] = __( 'This is needed.', 'mankai-crm' );
			}
			continue;
		}
		$value = $raw[ $name ];
		$long  = is_array( $value ) ? count( $value ) > $decl['max'] : ( is_scalar( $value ) && mb_strlen( (string) $value ) > $decl['max'] );
		$clean = $long ? null : ( 'rows' === $decl['type'] ? mankai_app_check_rows( $value, $decl['fields'] ) : mankai_app_sanitize_value( $value, $decl['type'] ) );
		if ( null === $clean ) {
			$fields[ $name ] = $long
				/* translators: %d: the most characters or items the field takes */
				? sprintf( __( 'This is too long (at most %d).', 'mankai-crm' ), $decl['max'] )
				: __( 'This is not a value this field takes.', 'mankai-crm' );
			continue;
		}
		$args[ $name ] = $clean;
	}
	return array(
		'args'   => $args,
		'fields' => $fields,
	);
}

/**
 * The arguments a declaration names, each sanitized by its type, leaving out (rather than refusing) one that cannot
 * be its type: for values the plugin itself holds, such as a remembered list view (list-memory.php).
 *
 * @param array<string,mixed> $raw  Arguments.
 * @param array<string,mixed> $spec Name => declaration.
 * @return array<string,mixed>
 */
function mankai_app_sanitize_args( array $raw, array $spec ) {
	$out = array();
	foreach ( $spec as $name => $decl ) {
		if ( ! array_key_exists( $name, $raw ) ) {
			continue;
		}
		$value = mankai_app_sanitize_value( $raw[ $name ], mankai_app_arg_decl( $decl )['type'] );
		if ( null !== $value ) {
			$out[ $name ] = $value;
		}
	}
	return $out;
}

/**
 * One argument by its declared type.
 *
 * Types: `text` (one line), `textarea`, `html` (staff-written text that keeps the tags a post may hold, through
 * wp_kses_post(): a session's internal notes, a document template's body), `link` (an http(s) address kept as one through esc_url_raw(), anything
 * else as one line of text: a tracking link or number; a screen never prints it as an href without esc_url()),
 * `key`, `int`, `bool`, `email`, `url`, `ints` and `keys` (lists), `form` (a page's form fields,
 * mankai_app_form_fields()), `rows` (a list of records), and `password`: a string kept exactly as typed, never
 * sanitized (that would change the password; WordPress hashes it
 * as typed). Only an operation that hands it to WordPress's own password handling declares one, and nothing keeps
 * it (writes.php keeps answers, never arguments). `json`: a JSON document as text, kept as typed (a text sanitizer
 * would change what is inside it); the operation decodes it and sanitizes what it keeps, as the form builder's save
 * does (mankai_fb_sanitize_form_data()). `data`
 * is a structure of lists and records of text and numbers (the Print shop editor's shop with its size rows, at most
 * four deep and 5,000 values), kept as sent for an operation that hands it to the function the old handler saves
 * through, which sanitizes it field by field. A list with one item that cannot be its type is not a list of
 * that type.
 *
 * @param mixed  $value The value as sent.
 * @param string $type  Its declared type.
 * @return mixed The clean value, or null when it cannot be one.
 */
function mankai_app_sanitize_value( $value, $type ) {
	if ( 'form' === $type ) {
		return mankai_app_form_fields( $value );
	}
	if ( 'ints' === $type || 'keys' === $type ) {
		if ( ! is_array( $value ) || array_values( $value ) !== $value ) {
			return null;
		}
		$one   = 'ints' === $type ? 'int' : 'key';
		$items = array_map( static fn( $v ) => mankai_app_sanitize_value( $v, $one ), $value );
		return in_array( null, $items, true ) ? null : $items;
	}
	if ( 'data' === $type ) {
		return mankai_app_data_is_plain( $value ) ? $value : null;
	}
	if ( ! is_scalar( $value ) ) {
		return null;
	}
	switch ( $type ) {
		case 'int':
			return is_numeric( $value ) ? (int) $value : null;
		case 'bool':
			return mankai_app_sanitize_bool( $value );
		case 'key':
			return sanitize_key( (string) $value );
		case 'textarea':
			return sanitize_textarea_field( (string) $value );
		case 'email':
			return sanitize_email( (string) $value );
		case 'url':
			return esc_url_raw( (string) $value );
		case 'password':
		case 'json':
			return is_string( $value ) ? $value : null;
		case 'html':
			return wp_kses_post( (string) $value );
		case 'link':
			$value = trim( (string) $value );
			return preg_match( '#^https?://#i', $value ) ? esc_url_raw( $value ) : sanitize_text_field( $value );
		case 'text':
			return sanitize_text_field( (string) $value );
	}
	return null;
}

/**
 * Whether a value is a plain structure: lists and records, at most four deep and 5,000 values, holding only text,
 * numbers, yes or no and nothing, none of the text over 20,000 characters.
 *
 * @param mixed $value The value as sent.
 * @param int   $depth How deep it is.
 * @param int   $seen  Values counted so far.
 * @return bool
 */
function mankai_app_data_is_plain( $value, $depth = 0, &$seen = 0 ) {
	if ( ++$seen > 5000 || $depth > 4 ) {
		return false;
	}
	if ( is_array( $value ) ) {
		foreach ( $value as $one ) {
			if ( ! mankai_app_data_is_plain( $one, $depth + 1, $seen ) ) {
				return false;
			}
		}
		return true;
	}
	return null === $value || is_bool( $value ) || is_int( $value ) || is_float( $value ) || ( is_string( $value ) && mb_strlen( $value ) <= 20000 );
}

/**
 * A yes or no as sent from a form or as JSON.
 *
 * @param bool|int|float|string $value The value.
 * @return bool|null Null when it is neither.
 */
function mankai_app_sanitize_bool( $value ) {
	if ( is_bool( $value ) ) {
		return $value;
	}
	$word = strtolower( trim( (string) $value ) );
	if ( in_array( $word, array( '1', 'true', 'on', 'yes' ), true ) ) {
		return true;
	}
	if ( in_array( $word, array( '0', 'false', 'off', 'no', '' ), true ) ) {
		return false;
	}
	return null;
}

/** The most fields a `form` argument may hold. */
const MANKAI_APP_FORM_MAX_FIELDS = 1000;

/** The most characters a `form` argument may hold, names and values together. */
const MANKAI_APP_FORM_MAX_SIZE = 262144;

/**
 * A `form` argument: a page's form fields as the browser reads them from the form (`new FormData( form )`), a flat
 * map of field name to its value, or to the list of its values when the form posts the name more than once (a
 * switch's hidden "off" and its checkbox). Anything else (a nested value, a number of fields or characters over the
 * limits) is not a form. Nothing is cleaned here: the save that reads the fields keeps only the saved page's own
 * (mankai_app_form_post()), and each field is sanitized by the save function the page's own handler calls.
 *
 * @param mixed $value The argument as sent.
 * @return array<string,string|string[]>|null The fields, or null.
 */
function mankai_app_form_fields( $value ) {
	if ( ! is_array( $value ) || count( $value ) > MANKAI_APP_FORM_MAX_FIELDS ) {
		return null;
	}
	$size = 0;
	$out  = array();
	foreach ( $value as $name => $field ) {
		$list = is_array( $field ) ? $field : array( $field );
		if ( ! is_string( $name ) || '' === $name || array_values( $list ) !== $list ) {
			return null;
		}
		foreach ( $list as $one ) {
			if ( ! is_string( $one ) ) {
				return null;
			}
			$size += strlen( $one );
		}
		$size += strlen( $name );
		if ( $size > MANKAI_APP_FORM_MAX_SIZE ) {
			return null;
		}
		$out[ $name ] = $field;
	}
	return $out;
}

/**
 * The fields of a `form` argument a page honours, read into the array PHP's `$_POST` would hold for them
 * (wp_parse_str(), as PHP reads a posted body): only the names the page's own form carries are kept. A name with
 * __INDEX__ in it (a row a page adds from a template) stands for that name with any number there.
 *
 * @param array<string,string|string[]> $fields  The argument (mankai_app_form_fields()).
 * @param string[]                      $allowed The page's field names.
 * @return array<string,mixed>
 */
function mankai_app_form_post( array $fields, array $allowed ) {
	$pairs = array();
	foreach ( $fields as $name => $field ) {
		if ( ! mankai_app_form_name_allowed( (string) $name, $allowed ) ) {
			continue;
		}
		foreach ( (array) $field as $one ) {
			$pairs[] = rawurlencode( (string) $name ) . '=' . rawurlencode( (string) $one );
		}
	}
	$post = array();
	wp_parse_str( implode( '&', $pairs ), $post );
	return $post;
}

/**
 * Whether a field name is one a page's form carries (mankai_app_form_post()).
 *
 * @param string   $name    Field name.
 * @param string[] $allowed The page's field names; __INDEX__ in one stands for any number, __ROWKEY__ for the key a page's
 *                          script gave a row it copied from a template (letters, digits, underscores and hyphens).
 * @return bool
 */
function mankai_app_form_name_allowed( $name, array $allowed ) {
	if ( in_array( $name, $allowed, true ) ) {
		return true;
	}
	foreach ( $allowed as $one ) {
		$pattern = str_replace( array( '__INDEX__', '__ROWKEY__' ), array( '[0-9]{1,4}', '[0-9A-Za-z_-]{1,40}' ), preg_quote( (string) $one, '/' ) );
		if ( preg_quote( (string) $one, '/' ) !== $pattern && 1 === preg_match( '/^' . $pattern . '$/', $name ) ) {
			return true;
		}
	}
	return false;
}
