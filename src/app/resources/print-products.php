<?php
/**
 * Resource `print-products`: the Products list (route `print-products`, src/features/print-catalog/list-view.php) as
 * data: the print shops as cards, the state tabs with their counts, the "no payment processor" notice, the select bar's
 * data and Delete from Select mode.
 *
 * `list` reads what the page prints, through the functions the page prints it from
 * (mankai_portal_print_shops_staff_states(), mankai_portal_print_products_payment_notice(), the card helpers and the
 * select bar's arguments). `delete_many` calls mankai_portal_print_shops_delete(), the function the select bar's
 * admin-ajax handler calls, then answers the list as it now is.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/print-products-access.php';
require_once __DIR__ . '/print-products-shapes.php';
require_once dirname( __DIR__, 2 ) . '/features/print-catalog/list-view.php';

/**
 * The collection's version: the shops and what the notice would say.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return string
 */
function mankai_app_print_products_version( array $args = array() ) {
	unset( $args );
	return mankai_app_version_of( array( mankai_portal_print_shops(), mankai_portal_print_products_payment_notice() ) );
}

/**
 * The list as it is now.
 *
 * @param string $tab The chosen tab ('' for All, or an unknown key).
 * @return array<string,mixed>
 */
function mankai_app_print_products_answer( $tab ) {
	$active = mankai_portal_print_products_list_tab_for( $tab );
	$shops  = mankai_portal_print_shops();
	$states = mankai_portal_print_shops_staff_states( $shops );
	$rows   = array();
	foreach ( $states['items'] as $item ) {
		$rows[] = mankai_app_shape_print_products_card( $item['shop'], $item['state'] );
	}
	$shown = '' === $active ? count( $states['items'] ) : (int) ( $states['counts'][ $active ] ?? 0 );
	$meta  = array(
		'may'        => array( 'edit' => mankai_portal_print_shop_editor_can() ),
		'has_shops'  => (bool) $shops,
		'has_items'  => (bool) $states['items'],
		'add'        => array( 'url' => mankai_app_url( mankai_portal_print_shop_editor_url( 'new' ) ) ),
		'notice'     => mankai_app_shape_print_products_notice( mankai_portal_print_products_payment_notice() ),
		'tabs'       => array(
			'tabs'   => mankai_portal_print_shop_staff_state_groups(),
			'counts' => (object) $states['counts'],
			'shown'  => $shown,
			'args'   => array(
				'param'     => 'cp_shop_state',
				'active'    => $active,
				'base_url'  => mankai_app_url( mankai_portal_print_shop_editor_grid_url() ),
				'target'    => 'cp-print-shop-grid',
				'empty'     => 'cp-print-shop-grid-empty',
				'label'     => __( 'Print shops by state', 'mankai-crm' ),
				'all_label' => __( 'All', 'mankai-crm' ),
			),
		),
		'select'     => (object) mankai_admin_portal_list_select_bar_data( mankai_portal_print_shop_select_bar_args( 'cp-print-shop-select-bar', 'cp-print-shop-grid' ) ),
		'select_bar' => 'cp-print-shop-select-bar',
		'grid'       => 'cp-print-shop-grid',
		'params'     => '' === $active ? new stdClass() : array( 'cp_shop_state' => $active ),
	);
	return mankai_app_ok( $rows, $meta );
}

/**
 * `list`.
 *
 * @param array<string,mixed> $args `cp_shop_state` (the chosen tab), `from_list`.
 * @return array<string,mixed>
 */
function mankai_app_print_products_op_list( array $args ) {
	$args = mankai_app_list_memory_args( 'print-products', $args, (array) ( mankai_app_resources()['print-products']['ops']['list']['args'] ?? array() ) );
	return mankai_app_print_products_answer( (string) ( $args['cp_shop_state'] ?? '' ) );
}

/**
 * `delete_many`: the shops Select picked, in one write, as the select bar's handler does; the answer is the list as it
 * now is, with what the toast says (`meta.deleted`). An id of no shop is reported as not deleted.
 *
 * @param array<string,mixed> $args `ids` (at most 500), `versions` (each id's card version, same order), `cp_shop_state`
 *                                   (the tab the list is on).
 * @return array<string,mixed>
 */
function mankai_app_print_products_op_delete_many( array $args ) {
	$ids = array_slice( array_values( array_unique( array_filter( array_map( 'strval', (array) ( $args['ids'] ?? array() ) ) ) ) ), 0, MANKAI_ADMIN_PORTAL_LIST_SELECT_MAX );
	if ( ! $ids ) {
		return mankai_app_fail( 'invalid', '', array( 'ids' => __( 'Nothing was selected.', 'mankai-crm' ) ) );
	}
	$stale = mankai_app_print_products_stale( (array) ( $args['ids'] ?? array() ), (array) ( $args['versions'] ?? array() ) );
	if ( $stale ) {
		return $stale;
	}
	$gone   = mankai_portal_print_shops_delete( $ids );
	$list   = mankai_app_print_products_answer( (string) ( $args['cp_shop_state'] ?? '' ) );
	$failed = count( $ids ) - count( $gone );
	$words  = mankai_portal_print_shop_select_bar_args( '', '' );
	$lines  = array();
	if ( $gone ) {
		$lines[] = sprintf( (string) ( 1 === count( $gone ) ? $words['done_one'] : $words['done_many'] ), count( $gone ) );
	}
	if ( $failed ) {
		/* translators: %d: how many picked items were left as they were */
		$lines[] = sprintf( __( '%d couldn’t be changed.', 'mankai-crm' ), $failed );
	}
	$list['meta']['deleted'] = array(
		'variant' => $failed ? 'error' : 'success',
		'title'   => $failed ? __( 'Not done', 'mankai-crm' ) : __( 'Done', 'mankai-crm' ),
		'message' => implode( ' ', $lines ),
	);
	return $list;
}

/**
 * Whether the shops picked changed since the list was drawn (review 4, finding 5): each id comes with its card's version,
 * in the same order; a shop whose version is not the one sent stops the whole delete (`conflict`), so nothing goes. An
 * id of no shop is left to the delete, which reports it as not deleted.
 *
 * @param array<int,mixed> $ids      The ids as sent.
 * @param array<int,mixed> $versions Their versions, in the same order.
 * @return array<string,mixed>|null A refusal, or null.
 */
function mankai_app_print_products_stale( array $ids, array $versions ) {
	$ids      = array_values( array_map( 'strval', $ids ) );
	$versions = array_values( array_map( 'strval', $versions ) );
	if ( count( $versions ) !== count( $ids ) ) {
		return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
	foreach ( $ids as $i => $id ) {
		$shop = '' !== $id ? mankai_portal_print_shop( $id ) : null;
		if ( is_array( $shop ) && mankai_app_print_products_card_version( $shop ) !== $versions[ $i ] ) {
			return mankai_app_fail( 'conflict', '', array(), array( 'current' => null ) );
		}
	}
	return null;
}

/**
 * `strings`: the words the page and its select bar print.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_print_products_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		array(
			'title'        => __( 'Products', 'mankai-crm' ),
			'add'          => __( 'Add print shop', 'mankai-crm' ),
			'select'       => __( 'Select', 'mankai-crm' ),
			'cancel'       => __( 'Cancel', 'mankai-crm' ),
			'selection'    => __( 'Selection', 'mankai-crm' ),
			'select_all'   => __( 'Select all', 'mankai-crm' ),
			'select_clear' => __( 'Deselect all', 'mankai-crm' ),
			'select_none'  => __( 'Select items', 'mankai-crm' ),
			'working'      => __( 'Working…', 'mankai-crm' ),
			'selected'     => mankai_app_forms( '%d selected', '%d selected' ),
			'no_shops'     => __( 'No print shops here.', 'mankai-crm' ),
			'empty_title'  => __( 'Add a print shop', 'mankai-crm' ),
			'edit'         => __( 'Edit', 'mankai-crm' ),
		),
		array( 'writes' => mankai_app_resource_writes( 'print-products' ) )
	);
}
