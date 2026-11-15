<?php
/**
 * Resource `session-types`: the Session types list (route `session-types`, src/features/session-types/renderer.php
 * and list-rows.php) as data.
 *
 * `list` reads through the page's own functions, so the search, the Offering filter, its counts and addresses, the
 * rows' words and the pages are the page's for the same address. Its arguments are the page's address arguments
 * (cp_st_search, cp_st_window, cp_st_page, cp_st_saved) and the remembered view applies as on the page.
 *
 * The one write is the page's own: `archive` archives the rows Select picked through
 * mankai_session_types_archive_keys_with_undo() (src/features/session-types/bulk-archive.php), the function the
 * page's admin-ajax handler archives through, and answers the Undo offer it registers. Each picked row carries its
 * `version`; a row that changed since the list was drawn, or that no longer exists, is left as it is and reported as
 * not done, as the handler reports a key that names no type. Every operation is refused without the page's permission.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/list-pager.php';
require_once __DIR__ . '/session-types-strings.php';

if ( function_exists( 'mankai_portal_lazy_require' ) ) {
	mankai_portal_lazy_require( 'features/session-types/renderer.php' );
}

/**
 * Permission for every operation here: whoever the page and its archive handler let in.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_session_types_may( array $args ) {
	unset( $args );
	return mankai_app_is_staff();
}

/**
 * The session types the list works from: every stored type, archived ones left out.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_app_session_types_listed() {
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$types    = is_array( $settings['session_types'] ?? null ) ? array_values( $settings['session_types'] ) : array();
	return function_exists( 'mankai_session_types_exclude_archived' ) ? mankai_session_types_exclude_archived( $types ) : $types;
}

/**
 * The collection's version: every type the list can show, as stored.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return string
 */
function mankai_app_session_types_version( array $args = array() ) {
	unset( $args );
	return mankai_app_version_of( array_map( 'mankai_app_session_types_sorted', mankai_app_session_types_listed() ) );
}

/**
 * A stored value with its named entries in key order. The settings fill a row's missing fields in an order that depends
 * on the request (the page's and an AJAX call's differ for a row saved without them), and a version must not.
 *
 * @param mixed $value A stored row, or a part of one.
 * @return mixed The same value, its named entries sorted by key at every depth (lists keep their order).
 */
function mankai_app_session_types_sorted( $value ) {
	if ( ! is_array( $value ) ) {
		return $value;
	}
	$value = array_map( 'mankai_app_session_types_sorted', $value );
	if ( array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
		ksort( $value );
	}
	return $value;
}

/**
 * A session type's version: changes whenever anything stored on it does.
 *
 * @param array<string,mixed> $st Stored session type row.
 * @return string
 */
function mankai_app_session_types_row_version( array $st ) {
	return mankai_app_version_of( mankai_app_session_types_sorted( $st ) );
}

/**
 * The page's filter args for a view (mankai_portal_admin_render_session_types_list() builds the same from its address).
 *
 * @param array<string,mixed> $args The view's address arguments.
 * @return array<string,mixed>
 */
function mankai_app_session_types_view( array $args ) {
	$base                    = remove_query_arg( array( 'cp_st_window', 'cp_st_search' ), mankai_admin_portal_url( 'session-types' ) );
	list( $window, $search ) = mankai_portal_admin_session_types_known_filters( (string) ( $args['cp_st_window'] ?? '' ), (string) ( $args['cp_st_search'] ?? '' ) );
	return array(
		'search_action'  => $base,
		'base_url'       => $base,
		'clear_list_url' => $base,
		'search'         => $search,
		'window'         => $window,
		'window_options' => mankai_portal_session_type_offering_window_labels(),
		'filters_active' => '' !== $window || '' !== $search,
		'rows'           => mankai_app_session_types_listed(),
	);
}

/**
 * One session type, as its row prints it.
 *
 * @param array<string,mixed> $st  Stored session type row.
 * @param array<string,mixed> $ctx mankai_portal_admin_session_types_row_context().
 * @return array<string,mixed>
 */
function mankai_app_shape_session_types_row( array $st, array $ctx ) {
	$p = mankai_portal_admin_session_types_row_parts( $st, $ctx );
	return array(
		'key'      => $p['key'],
		'version'  => mankai_app_session_types_row_version( $st ),
		'label'    => mankai_app_shown_text( $p['label'] ),
		'tagline'  => mankai_app_shown_text( $p['tagline'] ),
		'active'   => $p['active'],
		'edit_url' => mankai_app_url( $p['edit_url'] ),
		'check'    => mankai_admin_portal_list_select_check_label( $p['label'] ),
		'color'    => $p['color'],
		'offering' => $p['offering'],
		'price'    => $p['price'],
		'duration' => $p['duration'],
		'location' => $p['location'],
		'booking'  => array(
			'url'   => $p['booking_url'],
			'label' => sprintf(
				/* translators: %s: session type name */
				__( 'Copy booking link for %s', 'mankai-crm' ),
				$p['label']
			),
		),
		'status'   => array(
			'text'    => $p['active'] ? __( 'Active', 'mankai-crm' ) : __( 'Inactive', 'mankai-crm' ),
			'classes' => $p['active']
				? 'cp-admin-status--approved cp-admin-status--success cp-admin-status--solid'
				: 'cp-admin-status--inactive cp-admin-status--neutral',
		),
	);
}

/**
 * The notice the page shows for its `cp_st_saved` address flag.
 *
 * @param string $flag The flag, or ''.
 * @return array<string,string>|null `tone` and `text`, or null.
 */
function mankai_app_session_types_notice( $flag ) {
	return '' === $flag ? null : array(
		'tone' => 'success',
		'text' => mankai_portal_admin_session_types_saved_message( $flag ),
	);
}

/**
 * The More menu's links as data: the page's links (modules add theirs through the page's own filter).
 *
 * @return array<int,array{url:string,label:string,icon:string}>
 */
function mankai_app_session_types_more() {
	$out = array();
	foreach ( mankai_session_types_list_more_links() as $link ) {
		if ( is_array( $link ) && ! empty( $link['url'] ) && ! empty( $link['label'] ) ) {
			$out[] = array(
				'url'   => mankai_app_url( (string) $link['url'] ),
				'label' => (string) $link['label'],
				'icon'  => (string) ( $link['icon'] ?? '' ),
			);
		}
	}
	return $out;
}

/**
 * The list for a view, with what the page draws around it.
 *
 * @param array<string,mixed> $args The view's address arguments.
 * @return array<string,mixed>
 */
function mankai_app_session_types_answer( array $args ) {
	$fa    = mankai_app_session_types_view( $args );
	$view  = mankai_portal_admin_session_types_filter_rows( $fa['rows'], $fa );
	$page  = $view ? mankai_ap_paginate_items( $view, 'cp_st_page', 20, (int) ( $args['cp_st_page'] ?? 0 ) ) : null;
	$items = $page ? $page['items'] : array();
	$ctx   = mankai_portal_admin_session_types_row_context();
	$rows  = array_map(
		static function ( $st ) use ( $ctx ) {
			return mankai_app_shape_session_types_row( $st, $ctx );
		},
		$items
	);
	$meta  = array(
		'may'      => array(
			'add'    => true,
			'select' => true,
			'undo'   => function_exists( 'mankai_undo_available' ) && mankai_undo_available(),
		),
		// none: no session types at all; match: the filters leave none; '': a table.
		'empty'    => $fa['rows'] ? ( $view ? '' : 'match' ) : 'none',
		'filtered' => (bool) $fa['filters_active'],
		'filters'  => array(
			'search' => $fa['search'],
			'window' => $fa['window'],
		),
		'base'     => mankai_app_url( $fa['base_url'] ),
		'add_url'  => mankai_app_url( mankai_admin_portal_url( 'session-types', array( 'cp_edit_st' => 'new' ) ) ),
		'column'   => mankai_app_shape_column_filter_args( mankai_portal_admin_session_types_offering_filter_args( $fa ) ),
		'pager'    => $page ? mankai_app_shape_list_pager( $page, mankai_portal_admin_session_types_list_url( $fa ), __( 'Session types pagination', 'mankai-crm' ), __( 'session types', 'mankai-crm' ) ) : null,
		'more'     => mankai_app_session_types_more(),
		// The bar's words and fields; the old handler's nonce stays with the PHP page (the door has its own).
		'select'   => (object) array_diff_key( mankai_admin_portal_list_select_bar_data( mankai_session_types_list_select_bar_args() ), array( 'nonce' => true ) ),
		'notice'   => mankai_app_session_types_notice( (string) ( $args['cp_st_saved'] ?? '' ) ),
	);
	// The view this list is, as address arguments: the router writes them into the address (a remembered view too).
	$meta['params']  = (object) array_filter(
		array(
			'cp_st_search' => $fa['search'],
			'cp_st_window' => $fa['window'],
		),
		'strlen'
	);
	$meta['version'] = mankai_app_version_of( array( $rows, $meta['filters'], $page ? $page['paged'] : 0, count( $view ) ) );
	return mankai_app_ok( $rows, $meta );
}

/**
 * `editor`: the Session type editor for an address (session-types-editor.php, read now).
 *
 * @param array<string,mixed> $args cp_edit_st, cp_st_saved.
 * @return array<string,mixed>
 */
function mankai_app_session_types_op_editor_read( array $args ) {
	require_once __DIR__ . '/session-types-editor.php';
	return mankai_app_session_types_op_editor( $args );
}

/**
 * `save`: the editor's form saved through the page's own save function (session-types-editor-save.php, read now).
 *
 * @param array<string,mixed> $args fields (the form), version.
 * @return array<string,mixed>
 */
function mankai_app_session_types_op_save_write( array $args ) {
	require_once __DIR__ . '/session-types-editor-save.php';
	return mankai_app_session_types_op_save( $args );
}

/**
 * `list`: one page of the session types the view leaves. An address that is the editor's has no list to draw (the
 * screen's first operations are the same for both): it answers nothing.
 *
 * @param array<string,mixed> $args Address arguments (declared in ../screens/session-types.php).
 * @return array<string,mixed>
 */
function mankai_app_session_types_op_list( array $args ) {
	if ( '' !== (string) ( $args['cp_edit_st'] ?? '' ) ) {
		return mankai_app_ok(
            array(),
            array(
				'editing' => true,
				'version' => 'editing',
            )
        );
	}
	$spec = (array) ( mankai_app_resources()['session-types']['ops']['list']['args'] ?? array() );
	return mankai_app_session_types_answer( mankai_app_list_memory_args( 'session-types', $args, $spec ) );
}

/**
 * `archive`: the rows Select picked (or the one type the editor is on), in one write through the page's own function.
 *
 * @param array<string,mixed> $args keys, versions (in the same order), editor (the editor's one type).
 * @return array<string,mixed> data: { archived, failed } (keys); meta.undo: the Undo offer, or null.
 */
function mankai_app_session_types_op_archive( array $args ) {
	$keys     = array_values( (array) ( $args['keys'] ?? array() ) );
	$versions = array_values( (array) ( $args['versions'] ?? array() ) );
	if ( ! $keys || count( $keys ) !== count( $versions ) ) {
		return mankai_app_fail( 'invalid', '', array( 'keys' => __( 'Nothing was selected.', 'mankai-crm' ) ) );
	}
	$now = array();
	foreach ( mankai_app_session_types_listed() as $st ) {
		$now[ sanitize_key( (string) ( $st['key'] ?? '' ) ) ] = mankai_app_session_types_row_version( $st );
	}
	$ready  = array();
	$failed = array();
	foreach ( array_slice( array_unique( $keys ), 0, MANKAI_ADMIN_PORTAL_LIST_SELECT_MAX ) as $key ) {
		$at = array_search( $key, $keys, true );
		if ( isset( $now[ $key ] ) && $versions[ $at ] === $now[ $key ] ) {
			$ready[] = $key;
		} else {
			$failed[] = $key;
		}
	}
	// The editor's Archive words its Undo toast with the type's name, as the editor's own handler does.
	$label = ! empty( $args['editor'] ) && 1 === count( $ready ) ? mankai_session_type_archive_undo_label( $ready[0] ) : '';
	$out   = $ready ? mankai_session_types_archive_keys_with_undo( $ready, $label ) : array(
		'res'  => array(
			'done'   => array(),
			'failed' => array(),
		),
		'undo' => null,
	);
	return mankai_app_ok(
		array(
			'archived' => array_values( $out['res']['done'] ),
			'failed'   => array_values( array_merge( $failed, $out['res']['failed'] ) ),
		),
		array(
			'undo' => is_array( $out['undo'] ) && ! empty( $out['undo']['token'] ) && $out['res']['done'] ? $out['undo'] : null,
		)
	);
}
