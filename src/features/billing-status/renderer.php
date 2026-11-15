<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Legacy Billing Status admin route: redirect to Invoices, the live finance
 * destination for balances and due dates.
 *
 * FEAT-001: this used to target the removed Bookkeeping page via
 * mankai_portal_get_admin_bookkeeping_page_url(), which resolves to the dashboard
 * — a dead redirect that stranded operators. Old URLs
 * (?page=cp-ledger-portal-billing-status, /mkportal/billing-status/) remain
 * valid and now land on Invoices with a migration marker.
 */
function mankai_portal_admin_billing_status_page() {
	if ( ! mankai_portal_user_can_manage_finance() ) {
		return;
	}

	$url = function_exists( 'mankai_portal_get_admin_invoices_page_url' )
		? mankai_portal_get_admin_invoices_page_url( array( 'cp_migrated_from' => 'billing-status' ) )
		: add_query_arg(
			array(
				'page'             => 'cp-ledger-portal-invoices',
				'cp_migrated_from' => 'billing-status',
			),
			admin_url( 'admin.php' )
		);

	wp_safe_redirect( $url );
	exit;
}

/**
 * Billing status is retired and forwards to Invoices. Redirect before the admin header: from the page
 * callback the redirect fails (headers already sent) and leaves a blank page, on phones too.
 *
 * @return void
 */
function mankai_portal_billing_status_route_redirect() {
	if ( function_exists( 'mankai_admin_portal_is_mankai_admin_request' ) && mankai_admin_portal_is_mankai_admin_request()
		&& function_exists( 'mankai_admin_portal_parse_admin_route_query' ) && 'billing-status' === mankai_admin_portal_parse_admin_route_query() ) {
		mankai_portal_admin_billing_status_page();
	}
}
add_action( 'admin_init', 'mankai_portal_billing_status_route_redirect', 1 );
