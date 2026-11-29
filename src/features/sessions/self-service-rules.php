<?php
/**
 * Client self-service rules: whether a session's client may move or cancel it online, and within what limits.
 *
 * The rules are a session type setting, `self_service` on the type row. Its editor, its typing and the rules
 * clients meet are an add-on's. This file is free because the data has to outlive that add-on:
 * both session type save paths carry `self_service` through
 * (mankai_portal_session_type_self_service_from_raw()), so saving a type on a free build keeps what was set
 * with the add-on. A session keeps its type's rules from booking (the field is in
 * mankai_portal_session_package_fields()).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A `self_service` value as it is kept: its keys and plain values cleaned, whole numbers left as numbers. The
 * module that edits the setting types and clamps each field through the filter.
 *
 * @param array<string,mixed> $value Posted or stored value.
 * @return array<string,mixed>
 */
function mankai_portal_session_type_self_service_kept( array $value ) {
	$clean = array();
	foreach ( $value as $key => $item ) {
		$key = sanitize_key( (string) $key );
		if ( '' === $key || ! is_scalar( $item ) ) {
			continue;
		}
		$clean[ $key ] = is_string( $item ) ? sanitize_text_field( $item ) : $item;
	}
	/**
	 * Filters a session type's `self_service` value as it is kept.
	 *
	 * @param array<string,mixed> $clean The value, cleaned.
	 */
	return (array) apply_filters( 'mankai_portal_session_type_self_service_clean', $clean );
}

/**
 * The `self_service` part of a session type row, for the save paths to add to
 * the row they rebuild (they replace the whole row, so a field they do not
 * name is lost).
 *
 * The row's own value wins: the add-on drawer always posts the whole setting.
 * Without it (a build with no drawer) the stored row's value is kept:
 * $stored_types and $stored_key name the row being edited.
 *
 * @param mixed  $row          Posted or stored type row.
 * @param mixed  $stored_types Stored type rows (the single-type editor passes them).
 * @param string $stored_key   Key of the stored row this save replaces ('' for a new type).
 * @return array<string,array<string,mixed>> array( 'self_service' => ... ), or empty when there is none.
 */
function mankai_portal_session_type_self_service_from_raw( $row, $stored_types = array(), $stored_key = '' ) {
	if ( is_array( $row ) && isset( $row['self_service'] ) && is_array( $row['self_service'] ) ) {
		return array( 'self_service' => mankai_portal_session_type_self_service_kept( $row['self_service'] ) );
	}
	$stored_key = sanitize_key( (string) $stored_key );
	if ( '' === $stored_key || ! is_array( $stored_types ) ) {
		return array();
	}
	foreach ( $stored_types as $stored ) {
		if ( is_array( $stored ) && sanitize_key( (string) ( $stored['key'] ?? '' ) ) === $stored_key ) {
			return isset( $stored['self_service'] ) && is_array( $stored['self_service'] )
				? array( 'self_service' => mankai_portal_session_type_self_service_kept( $stored['self_service'] ) )
				: array();
		}
	}
	return array();
}

