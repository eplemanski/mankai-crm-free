<?php
/**
 * Session-type categories: the checks a single-row manager request passes before anything is saved, and the counts
 * of session types per category. The admin-post handler and the browser-drawn page both use them
 * (src/features/session-types/categories.php, src/app/resources/session-type-categories.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What is wrong with a single-row request, before anything is saved: a new category needs a name with a letter
 * or a number in it; an edit, a delete or a move needs a category that is there; a move goes up or down.
 *
 * @param array<int, array<string, mixed>> $stored Sanitized stored rows.
 * @param array<string, mixed>             $req    Unslashed request vars.
 * @return array{code: string, fields: array<string, string>} code '' (nothing wrong), `invalid` or `not_found`.
 */
function mankai_session_type_categories_request_error( array $stored, array $req ) {
	$action = sanitize_key( (string) ( $req['cp_stc_action'] ?? '' ) );
	$keys   = array_column( $stored, 'key' );
	$ok     = array(
		'code'   => '',
		'fields' => array(),
	);
	if ( 'save' === $action ) {
		$key  = mankai_session_type_category_slug( $req['cp_stc_key'] ?? '' );
		$name = trim( (string) sanitize_text_field( (string) ( $req['cp_stc_name'] ?? '' ) ) );
		if ( '' !== $key ) {
			return in_array( $key, $keys, true ) ? $ok : array(
				'code'   => 'not_found',
				'fields' => array(),
			);
		}
		if ( '' === $name || '' === mankai_session_type_category_slug( $name ) ) {
			$why = '' === $name ? __( 'Enter a name.', 'mankai-crm' ) : __( 'Use at least one letter or number in the name.', 'mankai-crm' );
			return array(
				'code'   => 'invalid',
				'fields' => array( 'name' => $why ),
			);
		}
		return $ok;
	}
	$target = 'delete' === $action ? (string) ( $req['cp_stc_delete'] ?? '' ) : '';
	if ( 'move' === $action ) {
		$parts = explode( ':', (string) ( $req['cp_stc_move'] ?? '' ), 2 );
		if ( ! in_array( $parts[0], array( 'up', 'down' ), true ) ) {
			return array(
				'code'   => 'invalid',
				'fields' => array( 'dir' => __( 'Choose up or down.', 'mankai-crm' ) ),
			);
		}
		$target = (string) ( $parts[1] ?? '' );
	}
	if ( ( 'delete' === $action || 'move' === $action ) && ! in_array( mankai_session_type_category_slug( $target ), $keys, true ) ) {
		return array(
			'code'   => 'not_found',
			'fields' => array(),
		);
	}
	return $ok;
}

/**
 * How many session types each category holds, as the manager counts them and as the booking page shows
 * them: an archived type stops counting the moment it is archived.
 *
 * @param array<int, array<string, mixed>> $session_types Session type rows.
 * @return array<string, int> Category key => number of types.
 */
function mankai_session_type_category_counts( $session_types ) {
	$counts = array();
	foreach ( (array) $session_types as $st ) {
		if ( ! is_array( $st ) || ! empty( $st['archived'] ) ) {
			continue;
		}
		$ck = mankai_session_type_category_slug( $st['category'] ?? '' );
		if ( '' === $ck ) {
			continue;
		}
		$counts[ $ck ] = ( $counts[ $ck ] ?? 0 ) + 1;
	}
	return $counts;
}
