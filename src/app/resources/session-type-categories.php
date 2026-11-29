<?php
/**
 * Resource `session-type-categories`: the Session type categories manager (route `session-type-categories`,
 * src/features/session-types/categories.php and renderer.php) as data.
 *
 * `list` and `strings` read what the page prints. The writes are the page's own: `save` (add one, or rename and
 * show or hide one), `delete` and `move` (one place up or down) each save through
 * mankai_session_type_categories_store_request(), the function the page's admin-post handler saves through, with
 * the same request keys, and with it the same checks (mankai_session_type_categories_request_error()). A write to
 * a category carries that category's `version` from its row; an older one answers `conflict` with the category as
 * it now is. A write answers the list as it now is, so the screen redraws without asking again.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Permission for every operation here: the page's and its handler's, whoever manages the studio.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_categories_may_manage( array $args ) {
	unset( $args );
	return mankai_app_is_staff();
}

/**
 * The collection's version: the stored categories and how many session types each holds.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return string
 */
function mankai_app_categories_version( array $args = array() ) {
	unset( $args );
	return mankai_app_version_of( array( mankai_session_type_categories( false ), mankai_session_type_category_counts( mankai_app_categories_types() ) ) );
}

/**
 * The stored session types, for the counts.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_app_categories_types() {
	$settings = mankai_session_type_categories_settings();
	return is_array( $settings['session_types'] ?? null ) ? array_values( $settings['session_types'] ) : array();
}

/**
 * The message the page shows after a save, by the handler's notice.
 *
 * @param string $notice `saved`, `added`, `deleted`, or '' for none.
 * @return string
 */
function mankai_app_categories_notice_text( $notice ) {
	$texts = array(
		'deleted' => __( 'Category deleted. Its session types are now uncategorised.', 'mankai-crm' ),
		'added'   => __( 'Category added.', 'mankai-crm' ),
		'saved'   => __( 'Categories saved.', 'mankai-crm' ),
	);
	if ( '' === (string) $notice ) {
		return '';
	}
	return $texts[ (string) $notice ] ?? $texts['saved'];
}

/**
 * The list as it is now, with what the page draws around it.
 *
 * @param string $notice The handler's notice to show, or ''.
 * @param string $key    The category a write touched, or ''.
 * @return array<string,mixed>
 */
function mankai_app_categories_answer( $notice = '', $key = '' ) {
	$cats   = mankai_session_type_categories( false );
	$counts = mankai_session_type_category_counts( mankai_app_categories_types() );
	$last   = count( $cats ) - 1;
	$rows   = array();
	foreach ( $cats as $i => $cat ) {
		$rows[] = mankai_app_shape_categories_row( $cat, (int) ( $counts[ (string) $cat['key'] ] ?? 0 ), 0 === $i, $last === $i );
	}
	$meta = array(
		'may'    => array( 'add' => mankai_app_is_staff() ),
		'close'  => mankai_app_url( mankai_admin_portal_url( 'session-types' ) ),
		'form'   => array(
			'action' => mankai_app_url( admin_url( 'admin-post.php' ) ),
			'nonce'  => wp_create_nonce( 'mankai_session_type_categories_save' ),
		),
		'notice' => mankai_app_categories_notice_text( $notice ),
		// The notice key the page's redirect carries (cp_stc_saved): added, saved or deleted; '' for none.
		'saved'  => in_array( (string) $notice, array( 'added', 'saved', 'deleted' ), true ) ? (string) $notice : '',
		'key'    => (string) $key,
	);
	return mankai_app_ok( $rows, $meta );
}

/**
 * One category, as its row prints it.
 *
 * @param array<string,mixed> $cat   Category row (mankai_session_type_categories()).
 * @param int                 $count Session types in it.
 * @param bool                $first Whether it is the first row (it cannot move up).
 * @param bool                $last  Whether it is the last row (it cannot move down).
 * @return array<string,mixed>
 */
function mankai_app_shape_categories_row( array $cat, $count, $first, $last ) {
	$key    = (string) $cat['key'];
	$name   = (string) $cat['name'];
	$active = ! empty( $cat['active'] );
	$action = static function ( array $args ) {
		return function_exists( 'mankai_portal_admin_session_type_categories_action_url' ) ? mankai_app_url( mankai_portal_admin_session_type_categories_action_url( $args ) ) : '';
	};
	return array(
		'key'     => $key,
		'version' => mankai_app_categories_row_version( $cat ),
		'name'    => $name,
		'active'  => $active,
		'shown'   => $active ? __( 'Yes', 'mankai-crm' ) : __( 'No', 'mankai-crm' ),
		'count'   => (int) $count,
		'link'    => mankai_app_url( mankai_session_type_category_booking_url( $key ) ),
		'confirm' => sprintf(
			/* translators: %s: category name */
			__( 'Delete “%s”? Its session types become uncategorised. Nothing else is deleted.', 'mankai-crm' ),
			$name
		),
		'urls'    => array(
			'up'     => $first ? '' : $action(
				array(
					'cp_stc_action' => 'move',
					'cp_stc_move'   => 'up:' . $key,
				)
			),
			'down'   => $last ? '' : $action(
				array(
					'cp_stc_action' => 'move',
					'cp_stc_move'   => 'down:' . $key,
				)
			),
			'delete' => $action(
				array(
					'cp_stc_action' => 'delete',
					'cp_stc_delete' => $key,
				)
			),
		),
		'may'     => array(
			'edit'   => true,
			'delete' => true,
			'up'     => ! $first,
			'down'   => ! $last,
		),
	);
}

/**
 * `list`.
 *
 * @param array<string,mixed> $args `cp_stc_saved`: the notice the page's address carries after a save.
 * @return array<string,mixed>
 */
function mankai_app_categories_op_list( array $args ) {
	return mankai_app_categories_answer( (string) ( $args['cp_stc_saved'] ?? '' ) );
}

/**
 * A category's version: changes whenever its name, place or Shown does.
 *
 * @param array<string,mixed> $cat Category row.
 * @return string
 */
function mankai_app_categories_row_version( array $cat ) {
	return mankai_app_version_of( array( (string) $cat['key'], (string) $cat['name'], (int) $cat['order'], ! empty( $cat['active'] ) ) );
}

/**
 * Save one request through the page's own save function, after checking the version of the category it changes.
 * The checks of the request itself are the page's (mankai_session_type_categories_request_error(), inside
 * mankai_session_type_categories_store_request()); none are repeated here.
 *
 * @param array<string,mixed> $req  The page's request vars.
 * @param string              $key  The category it changes, or '' for a new one.
 * @param array<string,mixed> $args The operation's arguments (`version`).
 * @return array<string,mixed>
 */
function mankai_app_categories_store( array $req, $key, array $args ) {
	$row = null;
	foreach ( mankai_session_type_categories( false ) as $cat ) {
		if ( '' !== (string) $key && (string) $cat['key'] === (string) $key ) {
			$row = $cat;
		}
	}
	if ( null !== $row ) {
		$version = (string) ( $args['version'] ?? '' );
		if ( '' === $version ) {
			return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
		}
		if ( mankai_app_categories_row_version( $row ) !== $version ) {
			$answer = mankai_app_categories_answer();
			$now    = array_values( array_filter( (array) $answer['data'], static fn( $r ) => $r['key'] === (string) $key ) );
			return mankai_app_fail( 'conflict', '', array(), array( 'current' => $now ? $now[0] : null ) );
		}
	}
	$before = array_column( mankai_session_type_categories( false ), 'key' );
	$res    = mankai_session_type_categories_store_request( $req );
	if ( '' !== $res['error']['code'] ) {
		return mankai_app_fail( $res['error']['code'], '', $res['error']['fields'] );
	}
	if ( '' === (string) $key ) {
		$added = array_values( array_diff( array_column( $res['categories'], 'key' ), $before ) );
		$key   = $added ? (string) $added[0] : mankai_app_categories_key_named( $res['categories'], (string) ( $req['cp_stc_name'] ?? '' ) );
	}
	return mankai_app_categories_answer( (string) $res['notice'], (string) $key );
}

/**
 * `save`: add a category (no key) or rename, show or hide one (its key and `version`; the key itself never changes).
 *
 * @param array<string,mixed> $args key, name, active, version.
 * @return array<string,mixed>
 */
function mankai_app_categories_op_save( array $args ) {
	$key = (string) ( $args['key'] ?? '' );
	$on  = true;
	if ( array_key_exists( 'active', $args ) ) {
		$on = (bool) $args['active'];
	} else {
		// The page's form always sends Shown; left out here, an edit keeps it and a new category is shown.
		foreach ( mankai_session_type_categories( false ) as $cat ) {
			$on = (string) $cat['key'] === $key ? ! empty( $cat['active'] ) : $on;
		}
	}
	return mankai_app_categories_store(
		array(
			'cp_stc_action' => 'save',
			'cp_stc_key'    => $key,
			'cp_stc_name'   => (string) ( $args['name'] ?? '' ),
			'cp_stc_active' => $on ? '1' : '0',
		),
		$key,
		$args
	);
}

/**
 * The key of the category carrying a name (an add that found one already there).
 *
 * @param array<int,array<string,mixed>> $categories Rows.
 * @param string                         $name       Name.
 * @return string
 */
function mankai_app_categories_key_named( array $categories, $name ) {
	foreach ( $categories as $row ) {
		if ( 0 === strcasecmp( (string) $row['name'], trim( (string) $name ) ) ) {
			return (string) $row['key'];
		}
	}
	return '';
}

/**
 * `delete`: one category; its session types become uncategorised.
 *
 * @param array<string,mixed> $args key, version.
 * @return array<string,mixed>
 */
function mankai_app_categories_op_delete( array $args ) {
	$key = (string) ( $args['key'] ?? '' );
	return mankai_app_categories_store(
		array(
			'cp_stc_action' => 'delete',
			'cp_stc_delete' => $key,
		),
		$key,
		$args
	);
}

/**
 * `move`: one category one place up or down (at the edge, nothing moves, as on the page).
 *
 * @param array<string,mixed> $args key, dir (`up` or `down`), version.
 * @return array<string,mixed>
 */
function mankai_app_categories_op_move( array $args ) {
	$key = (string) ( $args['key'] ?? '' );
	return mankai_app_categories_store(
		array(
			'cp_stc_action' => 'move',
			'cp_stc_move'   => (string) ( $args['dir'] ?? '' ) . ':' . $key,
		),
		$key,
		$args
	);
}

/**
 * `strings`: the words the page and its add and edit popup print.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_categories_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		array(
			'title'            => __( 'Session type categories', 'mankai-crm' ),
			'description'      => __( 'Categories sort your session types into rows on your booking page.', 'mankai-crm' ),
			'new'              => __( '+ New category', 'mankai-crm' ),
			'name'             => __( 'Name', 'mankai-crm' ),
			'types'            => __( 'Session types', 'mankai-crm' ),
			'shown'            => __( 'Shown', 'mankai-crm' ),
			'order'            => _x( 'Order', 'sort order', 'mankai-crm' ),
			'actions'          => __( 'Actions', 'mankai-crm' ),
			'empty'            => __( 'No categories yet. Use the add control in the bar above - for example Portraits, Weddings or Headshots - then pick one on each session type.', 'mankai-crm' ),
			'move_up'          => __( 'Move up', 'mankai-crm' ),
			'move_down'        => __( 'Move down', 'mankai-crm' ),
			'edit'             => __( 'Edit', 'mankai-crm' ),
			'copy_link'        => __( 'Copy link', 'mankai-crm' ),
			'delete'           => __( 'Delete', 'mankai-crm' ),
			'delete_title'     => __( 'Delete category?', 'mankai-crm' ),
			'add_title'        => __( 'Add category', 'mankai-crm' ),
			'edit_title'       => __( 'Edit category', 'mankai-crm' ),
			'lede'             => __( 'A category groups session types on your booking page.', 'mankai-crm' ),
			'close'            => __( 'Close', 'mankai-crm' ),
			'name_placeholder' => __( 'e.g. Portraits', 'mankai-crm' ),
			'link_key'         => __( 'Link key', 'mankai-crm' ),
			'link_key_hint'    => __( 'Set from the name when the category is created, and never changed afterwards - booking links already point at it.', 'mankai-crm' ),
			'show_on_booking'  => __( 'Show this category on the booking page', 'mankai-crm' ),
			'cancel'           => __( 'Cancel', 'mankai-crm' ),
			'save'             => __( 'Save category', 'mankai-crm' ),
		),
		array( 'writes' => mankai_app_resource_writes( 'session-type-categories' ) )
	);
}
