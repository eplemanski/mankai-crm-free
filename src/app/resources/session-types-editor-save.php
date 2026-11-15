<?php
/**
 * Resource `session-types`, operation `save`: the Session type editor's Save. It reads the form the browser holds (the
 * whole form, every field the PHP page's form posts for the type) into the array a posted form would be and hands it to
 * mankai_portal_session_type_save() (src/features/session-types/save.php), the one function the page's own form
 * handler saves through. The dispatcher has already checked the nonce, the person, the request id (one request id
 * saves once) and the declared arguments; this checks the version the editor opened with, so a save from an editor that
 * is out of date is refused and stores nothing.
 *
 * Read only when the operation is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The key the form says the type had when the editor opened ('' for a new type).
 *
 * @param array<string,string|string[]> $fields The form argument.
 * @return string
 */
function mankai_app_session_types_save_original_key( array $fields ) {
	$value = $fields['cp_st_original_key'] ?? '';
	return sanitize_key( is_array( $value ) ? (string) end( $value ) : (string) $value );
}

/**
 * `save`: save the session type the editor holds.
 *
 * @param array<string,mixed> $args fields (the form: every field the page's form posts), version (the editor's).
 * @return array<string,mixed> data: key, created, changed; meta.after.saved: where the page's redirect goes;
 *                             meta.version: the saved type's. Refused as `conflict` when the type changed since.
 */
function mankai_app_session_types_op_save( array $args ) {
	$fields  = is_array( $args['fields'] ?? null ) ? $args['fields'] : array();
	$version = (string) ( $args['version'] ?? '' );
	if ( '' === $version ) {
		return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
	$orig = mankai_app_session_types_save_original_key( $fields );
	$item = '' === $orig ? array() : mankai_portal_admin_session_type_edit_item( $orig );
	if ( mankai_app_session_types_row_version( is_array( $item ) ? $item : array() ) !== $version ) {
		return mankai_app_fail( 'conflict' );
	}
	$post   = mankai_app_form_post( $fields, mankai_portal_session_type_editor_form_names( $item ) );
	$result = mankai_portal_session_type_save( $post, get_current_user_id() );
	if ( empty( $result['ok'] ) ) {
		return 'forbidden' === ( $result['error'] ?? '' ) ? mankai_app_fail( 'forbidden' ) : mankai_app_fail( 'invalid', (string) ( $result['message'] ?? '' ) );
	}
	$key   = (string) $result['key'];
	$saved = mankai_portal_admin_session_type_edit_item( $key );
	return mankai_app_ok(
		array(
			'key'     => $key,
			'created' => ! empty( $result['created'] ),
			'changed' => array_values( (array) ( $result['changed'] ?? array() ) ),
		),
		array(
			'version' => mankai_app_session_types_row_version( is_array( $saved ) ? $saved : array() ),
			'after'   => array( 'saved' => mankai_app_url( mankai_portal_admin_session_type_edit_url( $key, array( 'cp_st_saved' => '1' ) ) ) ),
		)
	);
}
