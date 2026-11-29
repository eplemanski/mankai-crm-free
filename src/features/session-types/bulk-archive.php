<?php
/**
 * Archiving session types from their list, like Select in the iPhone's Photos: Select
 * (src/shell/list-select.php) picks rows and this archives them in one write
 * (mankai_session_type_archive_store_many() in archive.php), with an Undo. The editor's Archive uses the same
 * write and Undo for its one type. Archived types leave the booking pages
 * and pickers, sessions that use them keep them, and Archives restores them; deleting for good
 * stays on the Archive screen.
 *
 * Also the list's other command bar tools: the More menu (Archives, Categories).
 *
 * Loaded from renderer.php (staff requests, admin-ajax included).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the list's select bar says and asks (the Select button points at it): Archive asks first, then archives the
 * picked rows of #cp-session-types-table.
 *
 * @return array<string,mixed> The arguments mankai_admin_portal_list_select_bar_html() and _bar_data() take.
 */
function mankai_session_types_list_select_bar_args() {
	return array(
		'id'           => 'cp-session-types-select-bar',
		'target'       => 'cp-session-types-table',
		'action'       => 'mankai_session_types_bulk_archive',
		'nonce_action' => 'mankai_session_types_bulk_archive',
		/* translators: %d: 1 */
		'one'          => __( 'Archive %d session type?', 'mankai-crm' ),
		/* translators: %d: how many session types */
		'many'         => __( 'Archive %d session types?', 'mankai-crm' ),
		'note'         => __( 'They leave your booking pages and pickers. Sessions that use them keep them, and you can restore them from Archives.', 'mankai-crm' ),
		/* translators: %d: 1 */
		'done_one'     => __( '%d session type archived.', 'mankai-crm' ),
		/* translators: %d: how many session types */
		'done_many'    => __( '%d session types archived.', 'mankai-crm' ),
		'verb'         => _x( 'Archive', 'button: archive it', 'mankai-crm' ),
		'undo'         => true,
	);
}

/**
 * Archive session types in one write and register the Undo that puts their flags back: the list's Select and the
 * editor's Archive (archive.php) both go through here. An Undo is only registered for a type this request archived,
 * and only where the site can undo (mankai_undo_available()).
 *
 * @param array<int,string> $keys  Session type keys.
 * @param string            $label The Undo toast's words ('' where the page words its own).
 * @return array{res:array{done:string[],failed:string[]},undo:array<string,mixed>|null} The write's outcome and the Undo offer.
 */
function mankai_session_types_archive_keys_with_undo( array $keys, $label = '' ) {
	$before = mankai_session_types_unarchived_flags( $keys );
	$res    = mankai_session_type_archive_store_many( $keys, true );
	$fresh  = array_values( array_intersect( $res['done'], array_map( 'strval', array_keys( $before ) ) ) ); // Archived by this request, not before.
	$undo   = $fresh ? mankai_undo_register( 'session_type_archive', $fresh, array( 'flags' => array_intersect_key( $before, array_flip( $fresh ) ) ), (string) $label ) : null;
	return array(
		'res'  => $res,
		'undo' => $undo,
	);
}

/**
 * AJAX: archive the session types the list's Select picked, in one write. The ids are type keys;
 * one that names no type comes back as failed, one already archived as done.
 *
 * @return void
 */
function mankai_session_types_ajax_bulk_archive() {
	$keys = mankai_admin_portal_list_select_request_ids( 'mankai_session_types_bulk_archive', 'sanitize_key' );
	$out  = mankai_session_types_archive_keys_with_undo( $keys );
	mankai_admin_portal_list_select_send_result( $out['res']['done'], $out['res']['failed'], '', $out['undo'] );
}
add_action( 'wp_ajax_mankai_session_types_bulk_archive', 'mankai_session_types_ajax_bulk_archive' );

/**
 * The option the archive write reads and its session type rows.
 *
 * @return array{0:string,1:array<string,mixed>} Option name and the option as stored.
 */
function mankai_session_types_archive_source() {
	$opt = function_exists( 'mankai_session_type_categories_option_key' ) ? mankai_session_type_categories_option_key() : 'mankai_portal_portal_foundation_settings';
	$raw = get_option( $opt, array() );
	return array( $opt, is_array( $raw ) ? $raw : array() );
}

/**
 * What the archive flags of these session types are now, for the types that are not archived: the stored value
 * of each flag, or null where the row has none. Undo puts exactly this back.
 *
 * @param array<int,string> $keys Session type keys.
 * @return array<string,array{archived:mixed,archived_at:mixed}> Key => flags.
 */
function mankai_session_types_unarchived_flags( array $keys ) {
	$out = array();
	foreach ( (array) ( mankai_session_types_archive_source()[1]['session_types'] ?? array() ) as $row ) {
		$key = is_array( $row ) ? sanitize_key( (string) ( $row['key'] ?? '' ) ) : '';
		if ( '' !== $key && in_array( $key, $keys, true ) && ! mankai_session_type_is_archived( $row ) ) {
			$out[ $key ] = array(
				'archived'    => $row['archived'] ?? null,
				'archived_at' => $row['archived_at'] ?? null,
			);
		}
	}
	return $out;
}

/**
 * Put the archive flags of session types back as they were before Select archived them: a flag the row did not
 * have is removed, not written as 0.
 *
 * @param array<string,array<string,mixed>> $flags Key => flags (mankai_session_types_unarchived_flags()).
 * @return bool Whether every type was found and the option written.
 */
function mankai_session_types_restore_flags( array $flags ) {
	list( $opt, $raw ) = mankai_session_types_archive_source();
	$types             = is_array( $raw['session_types'] ?? null ) ? array_values( $raw['session_types'] ) : array();
	$found             = 0;
	foreach ( $types as $i => $row ) {
		$key = is_array( $row ) ? sanitize_key( (string) ( $row['key'] ?? '' ) ) : '';
		if ( '' === $key || ! isset( $flags[ $key ] ) ) {
			continue;
		}
		foreach ( array( 'archived', 'archived_at' ) as $flag ) {
			if ( null === ( $flags[ $key ][ $flag ] ?? null ) ) {
				unset( $types[ $i ][ $flag ] );
			} else {
				$types[ $i ][ $flag ] = $flags[ $key ][ $flag ];
			}
		}
		++$found;
	}
	return count( $flags ) === $found && mankai_session_types_save_rows( $opt, $raw, $types );
}

add_filter( 'mankai_undo_kinds', 'mankai_session_types_undo_kinds' );

/**
 * Add the archive kind to the kinds Undo can restore: session types Select just archived come back from
 * Archives with the same restore the Archives screen uses, so booking pages and pickers list them again.
 *
 * @param array<string,array<string,mixed>> $kinds Registered kinds.
 * @return array<string,array<string,mixed>>
 */
function mankai_session_types_undo_kinds( $kinds ) {
	$kinds['session_type_archive'] = array(
		'can'     => static function () {
			return current_user_can( 'manage_options' );
		},
		'restore' => static function ( array $record ) {
			if ( ! mankai_session_types_restore_flags( (array) ( $record['snapshot']['flags'] ?? array() ) ) ) {
				return new WP_Error( 'undo_failed', __( 'Couldn’t restore it. Nothing was changed.', 'mankai-crm' ) );
			}
			return array( 'message' => __( 'Restored.', 'mankai-crm' ) );
		},
	);
	return $kinds;
}
