<?php
/**
 * Resource `session-type-archive`: the Session type archive (route `session-type-archive`,
 * src/features/session-types/archive.php and renderer.php) as data.
 *
 * `list` and `strings` read what the page prints, from the same functions (mankai_session_types_archived_rows(),
 * mankai_session_type_archive_row_data()). The two writes are the page's own: `restore` calls the function the
 * admin-post restore handler calls (mankai_session_type_archive_store()) and `delete` the one the delete handler
 * calls (mankai_session_type_delete(), which refuses a type that is not archived). A write to a type carries that
 * type's `version` from its row; an older one, or a type that is no longer archived, answers `conflict` with the
 * row as it now is (or none). A write answers the list as it now is, so the screen redraws without asking again.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Permission for every operation here: the page's and its handlers', whoever manages the studio.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_archive_may_manage( array $args ) {
	unset( $args );
	return mankai_app_is_staff();
}

/**
 * The data the page prints for each archived type, newest first.
 *
 * @return array<int,array<string,mixed>> Each row from mankai_session_type_archive_row_data().
 */
function mankai_app_archive_rows() {
	$rows = array();
	foreach ( mankai_session_types_archived_rows() as $st ) {
		$data = mankai_session_type_archive_row_data( $st );
		if ( $data ) {
			$rows[] = $data;
		}
	}
	return $rows;
}

/**
 * A type's version: changes whenever what the row shows does, or it stops being archived.
 *
 * @param array<string,mixed> $data The page's data for the row (mankai_session_type_archive_row_data()).
 * @return string
 */
function mankai_app_archive_row_version( array $data ) {
	return mankai_app_version_of( array( $data['key'], $data['label'], $data['category'], $data['amount'], $data['when'] ) );
}

/**
 * The collection's version: every archived type's.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return string
 */
function mankai_app_archive_version( array $args = array() ) {
	unset( $args );
	return mankai_app_version_of( array_map( 'mankai_app_archive_row_version', mankai_app_archive_rows() ) );
}

/**
 * The notice the page shows for its `cp_st_arch` address flag.
 *
 * @param string $flag `restored`, `purged`, `error`, or anything else for none.
 * @return array<string,string>|null `tone` and `text`, or null.
 */
function mankai_app_archive_notice( $flag ) {
	switch ( (string) $flag ) {
		case 'restored':
			return array(
				'tone' => 'success',
				'text' => __( 'Session type restored. You will find it back in the list.', 'mankai-crm' ),
			);
		case 'purged':
			return array(
				'tone' => 'success',
				'text' => __( 'Session type deleted permanently.', 'mankai-crm' ),
			);
		case 'error':
			return array(
				'tone' => 'error',
				'text' => __( 'That session type could not be restored.', 'mankai-crm' ),
			);
	}
	return null;
}

/**
 * One archived type, as its row prints it.
 *
 * @param array<string,mixed> $data The page's data for the row (mankai_session_type_archive_row_data()).
 * @return array<string,mixed>
 */
function mankai_app_shape_archive_row( array $data ) {
	$price            = mankai_app_money( $data['amount'] );
	$price['text']    = $data['price'];
	$archived         = mankai_app_date( $data['when'], 'Y-m-d' );
	$archived['text'] = $data['archived'];
	$staff            = mankai_app_is_staff();
	return array(
		'key'      => $data['key'],
		'version'  => mankai_app_archive_row_version( $data ),
		'label'    => $data['label'],
		'category' => $data['category'],
		'price'    => $price,
		'archived' => $archived,
		'confirm'  => $data['confirm'],
		'urls'     => array(
			'restore' => mankai_app_url( mankai_session_type_archive_action_url( 'restore', $data['key'] ) ),
			'delete'  => mankai_app_url( mankai_session_type_archive_action_url( 'delete', $data['key'] ) ),
		),
		'may'      => array(
			'restore' => $staff,
			'delete'  => $staff,
		),
	);
}

/**
 * The list as it is now, with what the page draws around it.
 *
 * @param string $flag The page's `cp_st_arch` notice flag to show, or ''.
 * @param string $key  The type a write touched, or ''.
 * @return array<string,mixed>
 */
function mankai_app_archive_answer( $flag = '', $key = '' ) {
	$rows = mankai_app_archive_rows();
	return mankai_app_ok(
		array_map( 'mankai_app_shape_archive_row', $rows ),
		array(
			'total'   => count( $rows ),
			'close'   => mankai_app_url( mankai_admin_portal_url( 'session-types' ) ),
			'notice'  => mankai_app_archive_notice( $flag ),
			// The flag the page's redirect carries (cp_st_arch): restored or purged after a write; '' for none.
			'saved'   => in_array( (string) $flag, array( 'restored', 'purged' ), true ) ? (string) $flag : '',
			'key'     => (string) $key,
			'version' => mankai_app_archive_version(),
		)
	);
}

/**
 * `list`.
 *
 * @param array<string,mixed> $args `cp_st_arch`: the notice flag the page's address carries.
 * @return array<string,mixed>
 */
function mankai_app_archive_op_list( array $args ) {
	return mankai_app_archive_answer( (string) ( $args['cp_st_arch'] ?? '' ) );
}

/**
 * Check a write's key and version against the archived type it names.
 *
 * @param array<string,mixed> $args The operation's arguments (`key`, `version`).
 * @return array<string,mixed>|null A refusal, or null when the write may go ahead.
 */
function mankai_app_archive_refusal( array $args ) {
	$key = (string) ( $args['key'] ?? '' );
	if ( '' === $key ) {
		return mankai_app_fail( 'invalid', '', array( 'key' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
	$now = null;
	foreach ( mankai_app_archive_rows() as $data ) {
		if ( $data['key'] === $key ) {
			$now = mankai_app_shape_archive_row( $data );
		}
	}
	if ( null === $now ) {
		// No longer archived (restored in another tab) is a change; no such type at all is not found.
		return 'none' === mankai_session_type_archive_state( $key ) ? mankai_app_fail( 'not_found' ) : mankai_app_fail( 'conflict', '', array(), array( 'current' => null ) );
	}
	if ( '' === (string) ( $args['version'] ?? '' ) ) {
		return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
	return $now['version'] === (string) $args['version'] ? null : mankai_app_fail( 'conflict', '', array(), array( 'current' => $now ) );
}

/**
 * `restore`: one archived type goes back to the Session types list.
 *
 * @param array<string,mixed> $args key, version.
 * @return array<string,mixed>
 */
function mankai_app_archive_op_restore( array $args ) {
	$refused = mankai_app_archive_refusal( $args );
	if ( $refused ) {
		return $refused;
	}
	$key = (string) $args['key'];
	return mankai_session_type_archive_store( $key, false )
		? mankai_app_archive_answer( 'restored', $key )
		: mankai_app_fail( 'server' );
}

/**
 * `delete`: one archived type, for good. A type that is not archived is never deleted.
 *
 * @param array<string,mixed> $args key, version.
 * @return array<string,mixed>
 */
function mankai_app_archive_op_delete( array $args ) {
	$refused = mankai_app_archive_refusal( $args );
	if ( $refused ) {
		return $refused;
	}
	$key    = (string) $args['key'];
	$result = mankai_session_type_delete( $key );
	if ( 'deleted' === $result ) {
		return mankai_app_archive_answer( 'purged', $key );
	}
	return 'not_found' === $result ? mankai_app_fail( 'not_found' ) : mankai_app_fail( 'conflict', '', array(), array( 'current' => null ) );
}

/**
 * `strings`: the words the page prints.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_archive_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		array(
			'title'        => __( 'Session type archive', 'mankai-crm' ),
			'description'  => __( 'Session types you archived. Sessions and bookings that already use one keep working; nothing new can be booked with it.', 'mankai-crm' ),
			'name'         => __( 'Name', 'mankai-crm' ),
			'category'     => __( 'Category', 'mankai-crm' ),
			'price'        => __( 'Price', 'mankai-crm' ),
			'archived'     => __( 'Archived', 'mankai-crm' ),
			'actions'      => __( 'Actions', 'mankai-crm' ),
			'empty'        => __( 'Nothing archived yet. Session types you archive are kept here so you can bring them back.', 'mankai-crm' ),
			'restore'      => __( 'Restore', 'mankai-crm' ),
			'delete'       => __( 'Delete permanently', 'mankai-crm' ),
			'delete_title' => __( 'Delete session type permanently?', 'mankai-crm' ),
			'close'        => __( 'Close', 'mankai-crm' ),
		),
		array( 'writes' => mankai_app_resource_writes( 'session-type-archive' ) )
	);
}
