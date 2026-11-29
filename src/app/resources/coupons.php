<?php
/**
 * Resource `coupons`: the Coupons page (route `coupons`, src/features/coupons/renderer.php) as data.
 *
 * `list` reads through the page's own functions, so the search, the column filters, their counts and addresses, the
 * rows' words and the pages are the page's for the same address. Its arguments are the page's address arguments
 * (cp_cpn_search, cp_cpn_status, cp_cpn_applies, cp_cpn_page) and the remembered view applies as on the page.
 *
 * The writes are the page's own: `save` (create one, or change one) and `delete` save through
 * mankai_coupon_staff_save() and mankai_coupon_staff_delete() (src/features/coupons/staff-writes.php), the functions
 * the page's admin-ajax handlers save through, with their checks. A write to a coupon carries that coupon's `version`
 * from its row; an older one answers `conflict` with the coupon as it now is. The screen asks for the list in the
 * same request, after the write. Every operation is refused without the finance permission.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/list-pager.php';
require_once __DIR__ . '/coupons-strings.php';

if ( function_exists( 'mankai_portal_lazy_require' ) ) {
	mankai_portal_lazy_require( 'features/coupons/renderer.php' );
}

/**
 * Permission for every operation here: whoever may manage the studio's money, as the page and its handlers ask.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_coupons_may( array $args ) {
	unset( $args );
	return mankai_portal_user_can_manage_finance();
}

/**
 * The collection's version: every coupon the list shows, as stored.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return string
 */
function mankai_app_coupons_version( array $args = array() ) {
	unset( $args );
	return mankai_app_version_of( mankai_coupon_get_all() );
}

/**
 * The page's filter args for a view (mankai_portal_admin_coupons_page() builds the same from its address).
 *
 * @param array<string,mixed> $args The view's address arguments.
 * @return array<string,mixed>
 */
function mankai_app_coupons_view( array $args ) {
	$search                   = (string) ( $args['cp_cpn_search'] ?? '' );
	$base                     = mankai_admin_portal_url( 'coupons' );
	list( $status, $applies ) = mankai_portal_admin_coupons_known_filters( (string) ( $args['cp_cpn_status'] ?? '' ), (string) ( $args['cp_cpn_applies'] ?? '' ) );
	return array(
		'search_action'         => $base,
		'search_use_admin_page' => false,
		'search'                => $search,
		'status'                => $status,
		'applies'               => $applies,
		'show_applies'          => mankai_coupon_show_applies_to_field(),
		'clear_list_url'        => $base,
		'base_url'              => $base,
		'filters_active'        => '' !== $status || '' !== $search || '' !== $applies,
		'rows'                  => mankai_coupon_get_all(),
	);
}

/**
 * A coupon's version: changes whenever anything stored on it does (its used count too).
 *
 * @param array<string,mixed> $coupon Coupon row.
 * @return string
 */
function mankai_app_coupons_row_version( array $coupon ) {
	return mankai_app_version_of( $coupon );
}

/**
 * One coupon, as its row prints it, with what the edit dialog is filled with (coupons.js, mankaiCpnEdit()).
 *
 * @param array<string,mixed> $c Coupon row.
 * @return array<string,mixed>
 */
function mankai_app_shape_coupons_row( array $c ) {
	$p = mankai_portal_admin_coupons_row_parts( $c );
	return array(
		'id'      => (string) $c['id'],
		'version' => mankai_app_coupons_row_version( $c ),
		'code'    => mankai_app_shown_text( $c['code'] ),
		'cells'   => array(
			'discount' => $p['discount'],
			'applies'  => $p['applies'],
			'usage'    => $p['usage'],
			'who'      => mankai_app_shown_text( $p['who'] ),
		),
		'status'  => array(
			'text'    => $p['status'],
			'classes' => $p['status_class'],
		),
		'form'    => array(
			'code'          => (string) $c['code'],
			'discount_pct'  => empty( $c['discount_pct'] ) ? '10' : (string) $c['discount_pct'],
			'applies_to'    => (string) ( $c['applies_to'] ?? '' ),
			'max_uses'      => (string) (int) ( $c['max_uses'] ?? 0 ),
			'assigned_user' => (string) (int) ( $c['assigned_user'] ?? 0 ),
			'active'        => ! empty( $c['active'] ),
		),
	);
}

/**
 * The list for a view, with what the page draws around it.
 *
 * @param array<string,mixed> $args The view's address arguments.
 * @return array<string,mixed>
 */
function mankai_app_coupons_answer( array $args ) {
	$fa   = mankai_app_coupons_view( $args );
	$view = mankai_portal_admin_coupons_filter_rows( $fa['rows'], $fa );
	$page = mankai_ap_paginate_items( $view, 'cp_cpn_page', 20, (int) ( $args['cp_cpn_page'] ?? 0 ) );
	$rows = array_map( 'mankai_app_shape_coupons_row', $page['items'] );
	$meta = array(
		// undo: a delete is offered back in a toast, so it asks nothing first (coupons.js, cpCpnDel()).
		'may'          => array(
			'add'  => mankai_portal_user_can_manage_finance(),
			'undo' => function_exists( 'mankai_undo_available' ) && mankai_undo_available(),
		),
		'show_applies' => (bool) $fa['show_applies'],
		'filtered'     => (bool) $fa['filters_active'],
		'filters'      => array(
			'search'  => $fa['search'],
			'status'  => $fa['status'],
			'applies' => $fa['applies'],
		),
		'base'         => mankai_app_url( $fa['base_url'] ),
		'columns'      => mankai_app_coupons_columns( $fa ),
		'pager'        => mankai_app_shape_list_pager( $page, mankai_portal_admin_coupons_list_url( $fa ), __( 'Coupon list pagination', 'mankai-crm' ), __( 'coupons', 'mankai-crm' ) ),
		'users'        => array_map(
			static function ( $u ) {
				return array(
					'id'    => (int) $u['id'],
					'label' => mankai_app_shown_text( $u['label'] ),
				);
			},
			mankai_portal_admin_coupons_user_choices()
		),
	);
	// The view this list is, as address arguments: the router writes them into the address (a remembered view too).
	$meta['params']  = (object) array_filter(
		array(
			'cp_cpn_search'  => $fa['search'],
			'cp_cpn_status'  => $fa['status'],
			'cp_cpn_applies' => $fa['applies'],
		),
		'strlen'
	);
	$meta['version'] = mankai_app_version_of( array( $rows, $meta['filters'], $page['paged'], count( $view ) ) );
	return mankai_app_ok( $rows, $meta );
}

/**
 * The two column filters: Applies To (only where its column shows) and Status.
 *
 * @param array<string,mixed> $fa The view's filter args.
 * @return array{applies:array<string,mixed>|null,status:array<string,mixed>}
 */
function mankai_app_coupons_columns( array $fa ) {
	$column = static function ( $name, $label ) use ( $fa ) {
		return mankai_app_shape_column_filter_args( mankai_portal_admin_coupons_column_filter_args( $fa, $name, $label, mankai_portal_admin_coupons_filter_choices( $name ) ) );
	};
	return array(
		'applies' => $fa['show_applies'] ? $column( 'applies', __( 'Applies To', 'mankai-crm' ) ) : null,
		'status'  => $column( 'status', __( 'Status', 'mankai-crm' ) ),
	);
}

/**
 * `list`: one page of the coupons the view leaves.
 *
 * @param array<string,mixed> $args Address arguments (declared in ../screens/coupons.php).
 * @return array<string,mixed>
 */
function mankai_app_coupons_op_list( array $args ) {
	$spec = (array) ( mankai_app_resources()['coupons']['ops']['list']['args'] ?? array() );
	return mankai_app_coupons_answer( mankai_app_list_memory_args( 'coupons', $args, $spec ) );
}

/**
 * The stored coupon a write names, checked against the version the screen had; or the refusal.
 *
 * @param array<string,mixed> $args id, version.
 * @return array<string,mixed>|null A refusal (mankai_app_fail()), or null when the write may go on.
 */
function mankai_app_coupons_refusal( array $args ) {
	$coupon = mankai_coupon_get( (string) ( $args['id'] ?? '' ) );
	if ( null === $coupon ) {
		return mankai_app_fail( 'not_found' );
	}
	$version = (string) ( $args['version'] ?? '' );
	if ( '' === $version ) {
		return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
	if ( mankai_app_coupons_row_version( $coupon ) !== $version ) {
		return mankai_app_fail( 'conflict', '', array(), array( 'current' => mankai_app_shape_coupons_row( $coupon ) ) );
	}
	return null;
}

/**
 * `save`: create a coupon (no id) or change one (its id and `version`), through the page's save.
 *
 * @param array<string,mixed> $args id, code, discount_pct, applies_to, max_uses, assigned_user, active, version.
 * @return array<string,mixed>
 */
function mankai_app_coupons_op_save( array $args ) {
	$id      = (string) ( $args['id'] ?? '' );
	$refused = '' !== $id ? mankai_app_coupons_refusal( $args ) : null;
	if ( null !== $refused ) {
		return $refused;
	}
	// The page's script refuses an empty code before it asks (coupons.js, cpCpnSave()).
	if ( '' === trim( (string) ( $args['code'] ?? '' ) ) ) {
		return mankai_app_fail( 'invalid', __( 'Coupon code is required.', 'mankai-crm' ), array( 'code' => __( 'Coupon code is required.', 'mankai-crm' ) ) );
	}
	// The handler's own reading of each field (mankai_coupon_ajax_save()).
	$res = mankai_coupon_staff_save(
		$id,
		array(
			'code'          => (string) ( $args['code'] ?? '' ),
			'discount_pct'  => floatval( (string) ( $args['discount_pct'] ?? '10' ) ),
			'applies_to'    => (string) ( $args['applies_to'] ?? 'retainer' ),
			'max_uses'      => absint( (string) ( $args['max_uses'] ?? '0' ) ),
			'assigned_user' => absint( (string) ( $args['assigned_user'] ?? '0' ) ),
			'active'        => ! empty( $args['active'] ),
		)
	);
	if ( ! $res['ok'] ) {
		return in_array( $res['reason'], array( 'taken', 'code' ), true )
			? mankai_app_fail( 'invalid', $res['message'], array( 'code' => $res['message'] ) )
			: mankai_app_fail( 'server', $res['message'] );
	}
	return mankai_app_ok(
		array( 'id' => $res['id'] ),
		array( 'message' => $res['message'] )
	);
}

/**
 * `delete`: one coupon (its id and `version`), through the page's delete: hidden while its Undo offer lasts.
 *
 * @param array<string,mixed> $args id, version.
 * @return array<string,mixed> meta.undo: the Undo offer for mankaiUndo.offer(), or null where Undo does not work.
 */
function mankai_app_coupons_op_delete( array $args ) {
	$refused = mankai_app_coupons_refusal( $args );
	if ( null !== $refused ) {
		return $refused;
	}
	$id  = (string) $args['id'];
	$res = mankai_coupon_staff_delete( $id );
	if ( ! $res['ok'] ) {
		return mankai_app_fail( 'server', $res['message'] );
	}
	return mankai_app_ok(
		array( 'id' => $id ),
		array(
			'message' => $res['message'],
			'undo'    => $res['undo'],
		)
	);
}
