<?php
/**
 * The Expenses screen: what the browser needs to draw `route=expenses` and the `expenses` resource it reads and writes
 * (the list, the Add and Edit expense dialog, the details dialog, save, delete, its words). The resource's callbacks
 * are in ../resources/expenses.php (and the files it reads), read only when one of its operations is asked for.
 *
 * A receipt file travels outside the dispatcher, to the page's existing upload handler (kit/receipt-upload.js; the
 * nonce comes in `expenses.editor`): see docs/implementation/browser-app/screens/expenses.md, section 6.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_screens', 'mankai_app_screen_expenses' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_expenses' );

/**
 * The Expenses screen.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_expenses( $screens ) {
	$screens             = is_array( $screens ) ? $screens : array();
	$screens['expenses'] = array(
		'chunk'   => 'expenses',
		// The column filters, their account search, the date range and the editor's client and account picker keep
		// their own scripts (CONTRACT.md 5c). The remembered view is applied by the list operation itself.
		'scripts' => array( 'column-filter', 'column-filter-search', 'date-range', 'filter-menu', 'client-picker', 'account-picker' ),
		'early'   => false,
		'first'   => array(
			array(
				'id'       => 'list',
				'resource' => 'expenses',
				'op'       => 'list',
			),
			array(
				'id'       => 'editor',
				'resource' => 'expenses',
				'op'       => 'editor',
			),
			array(
				'id'       => 'strings',
				'resource' => 'expenses',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The `expenses` resource.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_expenses( $resources ) {
	$resources             = is_array( $resources ) ? $resources : array();
	$may                   = 'mankai_app_expenses_may_manage';
	$resources['expenses'] = array(
		'file' => dirname( __DIR__ ) . '/resources/expenses.php',
		'ops'  => array(
			'list'    => array(
				'callback'   => 'mankai_app_expenses_op_list',
				'permission' => $may,
				'args'       => array(
					'cp_ex_search'  => 'text',
					'cp_ex_df'      => 'text',
					'cp_ex_dt'      => 'text',
					'cp_ex_cat'     => 'key',
					'cp_ex_client'  => 'text',
					'cp_ex_account' => 'int',
					'cp_ex_page'    => 'int',
					'cp_ex_saved'   => 'text',
					'cp_ex_deleted' => 'text',
					'cp_ex_err'     => 'key',
					'cp_ex_edit'    => 'text',
					'from_list'     => 'bool',
				),
			),
			'editor'  => array(
				'callback'   => 'mankai_app_expenses_op_editor',
				'permission' => $may,
				'args'       => array(
					'cp_ex_edit'    => 'text',
					'cp_ex_account' => 'int',
					'cp_ex_client'  => 'text',
				),
			),
			'form'    => array(
				'callback'   => 'mankai_app_expenses_op_form',
				'permission' => $may,
				'args'       => array( 'id' => 'int' ),
			),
			'get'     => array(
				'callback'   => 'mankai_app_expenses_op_get',
				'permission' => $may,
				'args'       => array( 'id' => 'int' ),
			),
			'save'    => array(
				'callback'   => 'mankai_app_expenses_op_save',
				'permission' => $may,
				'write'      => true,
				'args'       => array(
					'id'       => 'int',
					'title'    => 'text',
					'amount'   => 'text',
					'date'     => 'text',
					'category' => 'key',
					'notes'    => 'textarea',
					'account'  => 'int',
					'receipts' => 'ints',
					'version'  => 'key',
				),
			),
			'delete'  => array(
				'callback'   => 'mankai_app_expenses_op_delete',
				'permission' => $may,
				'write'      => true,
				'args'       => array(
					'id'      => 'int',
					'version' => 'key',
				),
			),
			'strings' => array(
				'callback'   => 'mankai_app_expenses_op_strings',
				'permission' => $may,
			),
		),
	);
	return $resources;
}

/**
 * Load the client and invoice account picker's script (assets/js/finance-account-picker.js) the way its markup helper
 * prints it (mankai_portal_finance_user_account_picker_print_bootstrap_script()), as an ordinary footer script: the
 * screen draws the picker's markup after the page has loaded, and the script starts it on `cp-finance-uap-init`.
 *
 * @return void
 */
function mankai_app_expenses_enqueue_account_picker() {
	if ( function_exists( 'mankai_admin_portal_client_picker_enqueue' ) ) {
		mankai_admin_portal_client_picker_enqueue();
	}
	$js = 'assets/js/finance-account-picker.js';
	wp_enqueue_script( 'mankai-finance-account-picker', trailingslashit( MANKAI_PORTAL_URL ) . $js, array( 'mankai-client-picker' ), mankai_portal_get_asset_version( $js ), true );
}
