<?php
/**
 * Session type editor (route session-types, ?cp_edit_st=): the Actions menu in its page header, left of Save.
 *
 * View on booking page opens the type's public booking link in a new tab. Archive session type is the destructive
 * item (last, after a divider, in red): it submits the hidden archive form (edit-screen-panels.php) with the
 * script in assets/js/session-types-editor.js, one click with an Undo toast where Undo works
 * (mankai_session_types_archive_keys_with_undo() in bulk-archive.php), after a question where it does not.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The items of the editor header's Actions menu, in the order they are shown (the page prints them, and the browser
 * draws them from the resource): View on booking page, then Archive session type after a divider, in red.
 *
 * @param string $key The type's key.
 * @return array<int,array<string,mixed>> Each: label, icon, tag, attrs and danger
 *                                        (mankai_workspace_header_actions_menu()); none for a type with no key.
 */
function mankai_portal_session_type_editor_header_items( $key ) {
	$key = sanitize_key( (string) $key );
	if ( '' === $key ) {
		return array();
	}
	$items       = array();
	$booking_url = function_exists( 'mankai_session_type_booking_url' ) ? mankai_session_type_booking_url( $key ) : '';
	if ( '' !== $booking_url ) {
		$items[] = array(
			'tag'   => 'a',
			'label' => __( 'View on booking page', 'mankai-crm' ),
			'icon'  => 'visibility',
			'attrs' => array(
				'href'   => $booking_url,
				'target' => '_blank',
				'rel'    => 'noopener',
			),
		);
	}
	$items[] = array(
		'label'  => __( 'Archive session type', 'mankai-crm' ),
		'icon'   => 'archive',
		'danger' => true,
		'attrs'  => array(
			'id'           => 'cp-ste-delete-trigger',
			'data-cp-undo' => function_exists( 'mankai_undo_available' ) && mankai_undo_available() ? '1' : '0',
		),
	);
	return $items;
}
