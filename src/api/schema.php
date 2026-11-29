<?php
/**
 * An ability's input and output are described with JSON Schema, the part of it WordPress's REST API also reads
 * (rest_validate_value_from_schema()), so the same schema serves the REST door, the Abilities bridge and the docs:
 * `type` (one, or a list), `properties`, `required`, `additionalProperties`, `items`, `enum`, `default`, `minimum`,
 * `maximum`, `minLength`, `maxLength`, `minItems`, `maxItems`, `pattern`, and the formats `email`, `uri`,
 * `date-time`, `uuid`, `text-field` and `textarea-field` (the last two as WordPress's).
 *
 * Input is checked and cleaned here, whichever door it came through: a property the schema does not declare is
 * dropped, a missing one with a `default` gets it, each string is sanitized for its format, and anything of the wrong
 * shape is refused with a message per field. Output is only checked (the contract tests check every ability's).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The type a value has, in JSON Schema's words.
 *
 * @param mixed $value Value.
 * @return string
 */
function mankai_api_schema_type_of( $value ) {
	if ( null === $value ) {
		return 'null';
	}
	if ( is_bool( $value ) ) {
		return 'boolean';
	}
	if ( is_int( $value ) ) {
		return 'integer';
	}
	if ( is_float( $value ) ) {
		return 'number';
	}
	if ( is_string( $value ) ) {
		return 'string';
	}
	if ( is_array( $value ) ) {
		return array() === $value || array_values( $value ) === $value ? 'array' : 'object';
	}
	return 'unknown';
}

/**
 * Whether a value is of one of a schema's types. An empty array passes as an object too, and an integer as a number.
 *
 * @param array<string,mixed> $schema Schema.
 * @param mixed               $value  Value.
 * @return bool
 */
function mankai_api_schema_type_ok( array $schema, $value ) {
	if ( ! isset( $schema['type'] ) ) {
		return true;
	}
	$types = (array) $schema['type'];
	$type  = mankai_api_schema_type_of( $value );
	if ( in_array( $type, $types, true ) ) {
		return true;
	}
	return ( 'integer' === $type && in_array( 'number', $types, true ) )
		|| ( array() === $value && in_array( 'object', $types, true ) );
}

/**
 * Bring a value sent as text (a query string, a form) to the schema's type where that is unambiguous: "12" for an
 * integer, "true" for a boolean, 3 for a number. Anything else is left as it came, to be refused.
 *
 * @param array<string,mixed> $schema Schema.
 * @param mixed               $value  Value.
 * @return mixed
 */
function mankai_api_schema_coerce( array $schema, $value ) {
	$types = (array) ( $schema['type'] ?? array() );
	if ( is_string( $value ) && in_array( 'integer', $types, true ) && 1 === preg_match( '/^-?\d{1,18}$/', $value ) ) {
		return (int) $value;
	}
	if ( is_string( $value ) && in_array( 'number', $types, true ) && is_numeric( $value ) ) {
		return (float) $value;
	}
	if ( in_array( 'boolean', $types, true ) && ( 'true' === $value || '1' === $value || 1 === $value ) ) {
		return true;
	}
	if ( in_array( 'boolean', $types, true ) && ( 'false' === $value || '0' === $value || 0 === $value ) ) {
		return false;
	}
	return $value;
}

/**
 * Check and clean a value against a schema.
 *
 * @param array<string,mixed> $schema Schema.
 * @param mixed               $value  Value.
 * @param string              $path   Where the value is (`email`, `people.0.name`); '' for the whole input.
 * @return array{value:mixed,errors:array<string,string>}
 */
function mankai_api_schema_clean( array $schema, $value, $path = '' ) {
	$value = mankai_api_schema_coerce( $schema, $value );
	if ( ! mankai_api_schema_type_ok( $schema, $value ) ) {
		/* translators: %s: the kind of value expected, such as "string" or "integer". */
		return mankai_api_schema_error( $path, sprintf( __( 'Expected %s.', 'mankai-crm' ), implode( ' or ', (array) $schema['type'] ) ) );
	}
	$type = mankai_api_schema_type_of( $value );
	if ( 'object' === $type || ( 'array' === $type && array() === $value && in_array( 'object', (array) ( $schema['type'] ?? array() ), true ) ) ) {
		return mankai_api_schema_clean_object( $schema, $value, $path );
	}
	if ( 'array' === $type ) {
		return mankai_api_schema_clean_list( $schema, $value, $path );
	}
	$error = mankai_api_schema_scalar_error( $schema, $value );
	if ( '' !== $error ) {
		return mankai_api_schema_error( $path, $error );
	}
	return array(
		'value'  => is_string( $value ) ? mankai_api_schema_clean_string( $schema, $value ) : $value,
		'errors' => array(),
	);
}

/**
 * A refusal at one place.
 *
 * @param string $path    Where.
 * @param string $message Why.
 * @return array{value:null,errors:array<string,string>}
 */
function mankai_api_schema_error( $path, $message ) {
	return array(
		'value'  => null,
		'errors' => array( ( '' === $path ? 'input' : $path ) => $message ),
	);
}

/**
 * The child path of a property or an item.
 *
 * @param string     $path Parent path.
 * @param string|int $key  Property or index.
 * @return string
 */
function mankai_api_schema_child( $path, $key ) {
	return '' === $path ? (string) $key : $path . '.' . $key;
}

/**
 * Check and clean an object: declared properties only, defaults filled, required ones present.
 *
 * @param array<string,mixed> $schema Schema.
 * @param array<string,mixed> $value  Value.
 * @param string              $path   Where.
 * @return array{value:mixed,errors:array<string,string>}
 */
function mankai_api_schema_clean_object( array $schema, array $value, $path ) {
	$props  = is_array( $schema['properties'] ?? null ) ? $schema['properties'] : array();
	$extra  = $schema['additionalProperties'] ?? false;
	$out    = array();
	$errors = array();
	foreach ( $value as $key => $item ) {
		$sub = $props[ $key ] ?? ( is_array( $extra ) ? $extra : null );
		if ( null === $sub ) {
			continue; // Not declared: dropped, as the app's dispatcher drops undeclared arguments.
		}
		$res         = mankai_api_schema_clean( $sub, $item, mankai_api_schema_child( $path, (string) $key ) );
		$errors      = array_merge( $errors, $res['errors'] );
		$out[ $key ] = $res['value'];
	}
	foreach ( $props as $key => $sub ) {
		if ( ! array_key_exists( $key, $out ) && is_array( $sub ) && array_key_exists( 'default', $sub ) ) {
			$out[ $key ] = $sub['default'];
		}
	}
	foreach ( (array) ( $schema['required'] ?? array() ) as $key ) {
		if ( ! array_key_exists( (string) $key, $out ) ) {
			$errors[ mankai_api_schema_child( $path, (string) $key ) ] = __( 'Required.', 'mankai-crm' );
		}
	}
	return array(
		'value'  => $out,
		'errors' => $errors,
	);
}

/**
 * Check and clean a list, item by item.
 *
 * @param array<string,mixed> $schema Schema.
 * @param array<int,mixed>    $value  Value.
 * @param string              $path   Where.
 * @return array{value:mixed,errors:array<string,string>}
 */
function mankai_api_schema_clean_list( array $schema, array $value, $path ) {
	$count = count( $value );
	if ( isset( $schema['maxItems'] ) && $count > (int) $schema['maxItems'] ) {
		/* translators: %d: the most items allowed. */
		return mankai_api_schema_error( $path, sprintf( __( 'At most %d items.', 'mankai-crm' ), (int) $schema['maxItems'] ) );
	}
	if ( isset( $schema['minItems'] ) && $count < (int) $schema['minItems'] ) {
		/* translators: %d: the fewest items allowed. */
		return mankai_api_schema_error( $path, sprintf( __( 'At least %d items.', 'mankai-crm' ), (int) $schema['minItems'] ) );
	}
	$items  = is_array( $schema['items'] ?? null ) ? $schema['items'] : array();
	$out    = array();
	$errors = array();
	foreach ( $value as $index => $item ) {
		$res    = mankai_api_schema_clean( $items, $item, mankai_api_schema_child( $path, (int) $index ) );
		$errors = array_merge( $errors, $res['errors'] );
		$out[]  = $res['value'];
	}
	return array(
		'value'  => $out,
		'errors' => $errors,
	);
}

/**
 * What is wrong with a single value (a string, a number, a boolean, null), or ''.
 *
 * @param array<string,mixed> $schema Schema.
 * @param mixed               $value  Value.
 * @return string
 */
function mankai_api_schema_scalar_error( array $schema, $value ) {
	if ( isset( $schema['enum'] ) && is_array( $schema['enum'] ) && ! in_array( $value, $schema['enum'], true ) ) {
		/* translators: %s: the values allowed, separated by commas. */
		return sprintf( __( 'One of: %s.', 'mankai-crm' ), implode( ', ', array_map( 'wp_json_encode', $schema['enum'] ) ) );
	}
	if ( is_int( $value ) || is_float( $value ) ) {
		return mankai_api_schema_number_error( $schema, $value );
	}
	return is_string( $value ) ? mankai_api_schema_string_error( $schema, $value ) : '';
}

/**
 * What is wrong with a number, or ''.
 *
 * @param array<string,mixed> $schema Schema.
 * @param int|float           $value  Value.
 * @return string
 */
function mankai_api_schema_number_error( array $schema, $value ) {
	if ( isset( $schema['minimum'] ) && $value < $schema['minimum'] ) {
		/* translators: %s: the smallest number allowed. */
		return sprintf( __( 'At least %s.', 'mankai-crm' ), (string) $schema['minimum'] );
	}
	if ( isset( $schema['maximum'] ) && $value > $schema['maximum'] ) {
		/* translators: %s: the largest number allowed. */
		return sprintf( __( 'At most %s.', 'mankai-crm' ), (string) $schema['maximum'] );
	}
	return '';
}

/**
 * What is wrong with a string, or ''.
 *
 * @param array<string,mixed> $schema Schema.
 * @param string              $value  Value.
 * @return string
 */
function mankai_api_schema_string_error( array $schema, $value ) {
	$length = function_exists( 'mb_strlen' ) ? mb_strlen( $value ) : strlen( $value );
	if ( isset( $schema['maxLength'] ) && $length > (int) $schema['maxLength'] ) {
		/* translators: %d: the most characters allowed. */
		return sprintf( __( 'At most %d characters.', 'mankai-crm' ), (int) $schema['maxLength'] );
	}
	if ( isset( $schema['minLength'] ) && $length < (int) $schema['minLength'] ) {
		/* translators: %d: the fewest characters allowed. */
		return sprintf( __( 'At least %d characters.', 'mankai-crm' ), (int) $schema['minLength'] );
	}
	if ( isset( $schema['pattern'] ) && 1 !== preg_match( '/' . str_replace( '/', '\/', (string) $schema['pattern'] ) . '/u', $value ) ) {
		return __( 'Not in the expected form.', 'mankai-crm' );
	}
	return mankai_api_schema_format_error( (string) ( $schema['format'] ?? '' ), $value );
}

/**
 * What is wrong with a string for its format, or ''.
 *
 * @param string $format Format.
 * @param string $value  Value.
 * @return string
 */
function mankai_api_schema_format_error( $format, $value ) {
	$ok = true;
	if ( 'email' === $format ) {
		$ok = false !== filter_var( $value, FILTER_VALIDATE_EMAIL );
	} elseif ( 'uri' === $format ) {
		$ok = 1 === preg_match( '#^https?://#i', $value ) && false !== filter_var( $value, FILTER_VALIDATE_URL );
	} elseif ( 'date-time' === $format ) {
		$ok = 1 === preg_match( '/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?(\.\d+)?(Z|[+-]\d{2}:?\d{2})?$/', $value );
	} elseif ( 'uuid' === $format ) {
		$ok = 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value );
	}
	return $ok ? '' : __( 'Not in the expected form.', 'mankai-crm' );
}

/**
 * A string cleaned for its format: one line of text unless the schema says it is several (`textarea-field`), an
 * address as an address. A value the schema limits to a pattern or a list is kept as checked.
 *
 * @param array<string,mixed> $schema Schema.
 * @param string              $value  Value.
 * @return string
 */
function mankai_api_schema_clean_string( array $schema, $value ) {
	$format = (string) ( $schema['format'] ?? '' );
	if ( isset( $schema['enum'] ) || isset( $schema['pattern'] ) || in_array( $format, array( 'uuid', 'date-time' ), true ) ) {
		return $value;
	}
	if ( 'email' === $format ) {
		return sanitize_email( $value );
	}
	if ( 'uri' === $format ) {
		return esc_url_raw( $value );
	}
	return 'textarea-field' === $format ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
}

/**
 * Whether a value matches a schema, without cleaning it (the output side: an ability's answer, in the contract
 * tests). Undeclared object properties are reported only when `additionalProperties` is false.
 *
 * @param array<string,mixed> $schema Schema.
 * @param mixed               $value  Value.
 * @param string              $path   Where.
 * @return array<string,string> Path => what is wrong; empty when it matches.
 */
function mankai_api_schema_check( array $schema, $value, $path = '' ) {
	if ( ! mankai_api_schema_type_ok( $schema, $value ) ) {
		/* translators: 1: the kind of value expected, 2: the kind found. */
		return array( ( '' === $path ? 'output' : $path ) => sprintf( __( 'Expected %1$s, found %2$s.', 'mankai-crm' ), implode( ' or ', (array) $schema['type'] ), mankai_api_schema_type_of( $value ) ) );
	}
	$type = mankai_api_schema_type_of( $value );
	if ( 'object' === $type || ( array() === $value && in_array( 'object', (array) ( $schema['type'] ?? array() ), true ) ) ) {
		return mankai_api_schema_check_object( $schema, (array) $value, $path );
	}
	if ( 'array' === $type ) {
		$errors = array();
		foreach ( $value as $index => $item ) {
			$errors = array_merge( $errors, mankai_api_schema_check( is_array( $schema['items'] ?? null ) ? $schema['items'] : array(), $item, mankai_api_schema_child( $path, (int) $index ) ) );
		}
		return $errors;
	}
	$error = mankai_api_schema_scalar_error( $schema, $value );
	return '' === $error ? array() : array( ( '' === $path ? 'output' : $path ) => $error );
}

/**
 * Whether an object matches its schema.
 *
 * @param array<string,mixed> $schema Schema.
 * @param array<string,mixed> $value  Value.
 * @param string              $path   Where.
 * @return array<string,string>
 */
function mankai_api_schema_check_object( array $schema, array $value, $path ) {
	$props  = is_array( $schema['properties'] ?? null ) ? $schema['properties'] : array();
	$errors = array();
	foreach ( (array) ( $schema['required'] ?? array() ) as $key ) {
		if ( ! array_key_exists( (string) $key, $value ) ) {
			$errors[ mankai_api_schema_child( $path, (string) $key ) ] = __( 'Missing.', 'mankai-crm' );
		}
	}
	foreach ( $value as $key => $item ) {
		if ( isset( $props[ $key ] ) ) {
			$errors = array_merge( $errors, mankai_api_schema_check( $props[ $key ], $item, mankai_api_schema_child( $path, (string) $key ) ) );
		} elseif ( false === ( $schema['additionalProperties'] ?? true ) ) {
			$errors[ mankai_api_schema_child( $path, (string) $key ) ] = __( 'Not declared.', 'mankai-crm' );
		} elseif ( is_array( $schema['additionalProperties'] ?? null ) ) {
			$errors = array_merge( $errors, mankai_api_schema_check( $schema['additionalProperties'], $item, mankai_api_schema_child( $path, (string) $key ) ) );
		}
	}
	return $errors;
}
