<?php
/**
 * The Payment Records screen: what the browser needs to draw `route=payment-records` and the `payment-records`
 * resource it reads and writes (the list, the details dialog and refunds, Record a payment, its words). The resource's
 * callbacks are in ../resources/payment-records.php (and the files it reads), read only when one of its operations is
 * asked for.
 *
 * The details dialog is drawn by the screen (kit/detail-dialog.js) on this route and on Expenses: when either draws in
 * the browser, the page's own dialog script and its empty footer dialog are left out, so the dialog has one owner.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_screens', 'mankai_app_screen_payment_records' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_payment_records' );
add_action( 'admin_footer', 'mankai_app_finance_detail_owner', 29 );

/**
 * The Payment Records screen.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_payment_records( $screens ) {
	$screens                    = is_array( $screens ) ? $screens : array();
	$screens['payment-records'] = array(
		'chunk'   => 'payment-records',
		// The column filters, their people search, the date range and the shared dialog frame keep their own scripts
		// (CONTRACT.md 5c); the client picker of Record a payment is the column search's. The remembered view is
		// applied by the list operation itself.
		'scripts' => array( 'column-filter', 'column-filter-search', 'date-range', 'filter-menu', 'client-picker', 'choice-dialog' ),
		'early'   => false,
		'first'   => array(
			array(
				'id'       => 'list',
				'resource' => 'payment-records',
				'op'       => 'list',
			),
			array(
				'id'       => 'strings',
				'resource' => 'payment-records',
				'op'       => 'strings',
			),
		),
	);
	return $screens;
}

/**
 * The `payment-records` resource.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_payment_records( $resources ) {
	$resources                    = is_array( $resources ) ? $resources : array();
	$may                          = 'mankai_app_payments_may_manage';
	$resources['payment-records'] = array(
		'file' => dirname( __DIR__ ) . '/resources/payment-records.php',
		'ops'  => array(
			'list'    => array(
				'callback'   => 'mankai_app_payments_op_list',
				'permission' => $may,
				'args'       => array(
					'cp_pr_search' => 'text',
					'cp_pr_df'     => 'text',
					'cp_pr_dt'     => 'text',
					'cp_pr_dsrc'   => 'key',
					'cp_pr_client' => 'text',
					'cp_pr_status' => 'key',
					'cp_pr_method' => 'key',
					'cp_pr_entity' => 'int',
					'cp_pr_page'   => 'int',
					'cp_new'       => 'text',
					'from_list'    => 'bool',
				),
			),
			'get'     => array(
				'callback'   => 'mankai_app_payments_op_get',
				'permission' => $may,
				'args'       => array( 'id' => 'int' ),
			),
			'refund'  => array(
				'callback'   => 'mankai_app_payments_op_refund',
				'permission' => $may,
				'write'      => true,
				// The longest call it makes: a payment gateway's refund (the request id's claim outlasts it).
				'seconds'    => 120,
				'args'       => array(
					'id'         => 'int',
					'gateway'    => 'key',
					'amount'     => 'text',
					'version'    => 'key',
					// The gateway's idempotency key is made from it (checked by the dispatcher first).
					'request_id' => 'text',
				),
			),
			'clients' => array(
				'callback'   => 'mankai_app_payments_op_clients',
				'permission' => $may,
				'args'       => array( 'q' => 'text' ),
			),
			'items'   => array(
				'callback'   => 'mankai_app_payments_op_items',
				'permission' => $may,
				'args'       => array( 'client' => 'int' ),
			),
			'record'  => array(
				'callback'   => 'mankai_app_payments_op_record',
				'permission' => $may,
				'write'      => true,
				'args'       => array(
					'project_id'     => 'int',
					'amount'         => 'text',
					'paid_at'        => 'text',
					'payment_method' => 'key',
					'payment_note'   => 'text',
					'send_receipt'   => 'bool',
				),
			),
			'strings' => array(
				'callback'   => 'mankai_app_payments_op_strings',
				'permission' => $may,
			),
		),
	);
	return $resources;
}

/**
 * On a money screen the browser draws (Payment Records, Expenses), the screen owns the payment and expense details
 * dialog: the page's dialog script (assets/js/admin-payment-detail.js) and its empty footer dialog are left out, so a
 * row click has one owner. Its stylesheets stay. Runs just before the footer prints the dialog.
 *
 * No other screen opens that dialog (only Payment Records' rows and Expenses' rows carry its hooks), so a page the
 * browser draws never prints the footer's copy: Invoices printed it for nothing, and it left a second element with the
 * owners' id in the document after a visit from Invoices to either of them.
 *
 * @return void
 */
function mankai_app_finance_detail_owner() {
	if ( '' === mankai_app_mounted_route() ) {
		return;
	}
	if ( in_array( mankai_app_mounted_route(), array( 'payment-records', 'expenses' ), true ) ) {
		wp_dequeue_script( 'mankai-admin-payment-detail' );
	}
	remove_action( 'admin_footer', 'mankai_portal_admin_payment_detail_print_modal_shell', 30 );
}
