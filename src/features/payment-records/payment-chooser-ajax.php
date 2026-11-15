<?php
/**
 * Record a payment, step by step: the three answers the dialog asks for (payment-chooser-data.php finds
 * them, payment-chooser-rows.php prints them). Each one is for staff who may manage finance and carries
 * the chooser's nonce; each only reads, so nothing here records a payment.
 *
 * The answers, by AJAX action:
 *   mankai_portal_payment_chooser_clients  Who paid? What was typed (nothing typed: who owes the most).
 *   mankai_portal_payment_chooser_items    What is it for? One client's open sessions and invoices.
 *   mankai_portal_payment_chooser_item     One session or invoice, for the form the invoice page opens.
 *
 * Scripts: assets/js/payment-chooser.js and assets/js/quick-create-payment.js.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_mankai_portal_payment_chooser_clients', 'mankai_portal_ajax_payment_chooser_clients' );
add_action( 'wp_ajax_mankai_portal_payment_chooser_items', 'mankai_portal_ajax_payment_chooser_items' );
add_action( 'wp_ajax_mankai_portal_payment_chooser_item', 'mankai_portal_ajax_payment_chooser_item' );

/**
 * Sends the "not allowed" answer and stops, unless the person may manage finance (a manual payment is a
 * finance operation).
 *
 * @return void
 */
function mankai_portal_payment_chooser_require_finance() {
	if ( ! mankai_portal_user_can_manage_finance() ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to record payments.', 'mankai-crm' ) ), 403 );
	}
}

/**
 * The answer sent when the page's nonce is wrong or has run out.
 *
 * @return void
 */
function mankai_portal_payment_chooser_bad_nonce() {
	wp_send_json_error( array( 'message' => __( 'Security check failed. Please reload and try again.', 'mankai-crm' ) ), 400 );
}

/**
 * AJAX: the people to choose from. Nothing typed (or one letter): the clients who owe the most. Two or
 * more letters: the clients matching, those who owe first.
 *
 * @return void
 */
function mankai_portal_ajax_payment_chooser_clients() {
	mankai_portal_payment_chooser_require_finance();
	if ( ! check_ajax_referer( 'mankai_portal_payment_chooser', 'nonce', false ) ) {
		mankai_portal_payment_chooser_bad_nonce();
	}

	$term   = isset( $_POST['q'] ) ? substr( sanitize_text_field( wp_unslash( $_POST['q'] ) ), 0, 80 ) : '';
	$owners = mankai_portal_payment_chooser_owners( (array) mankai_workspace_invoices_snapshot()['records'] );
	$search = strlen( $term ) >= 2;
	$people = $search ? mankai_portal_payment_chooser_find_clients( $term, $owners ) : mankai_portal_payment_chooser_top_owing( $owners, 5 );

	$rows = array();
	foreach ( $people as $person ) {
		$person = array_merge( $person, mankai_portal_payment_chooser_person( (int) $person['id'], $person ) );
		$rows[] = mankai_portal_payment_chooser_client_row( $person );
	}
	wp_send_json_success(
		array(
			'mode'  => $search ? 'search' : 'owing',
			'count' => count( $rows ),
			'rows'  => $rows,
		)
	);
}

/**
 * AJAX: one client's open sessions and invoices, most overdue first, and where to start an invoice for
 * them when the payment is for neither.
 *
 * @return void
 */
function mankai_portal_ajax_payment_chooser_items() {
	mankai_portal_payment_chooser_require_finance();
	if ( ! check_ajax_referer( 'mankai_portal_payment_chooser', 'nonce', false ) ) {
		mankai_portal_payment_chooser_bad_nonce();
	}

	$client_id = isset( $_POST['client'] ) ? absint( wp_unslash( $_POST['client'] ) ) : 0;
	$user      = $client_id ? get_userdata( $client_id ) : false;
	if ( ! $user instanceof WP_User || ! is_user_member_of_blog( $client_id, get_current_blog_id() ) ) {
		wp_send_json_error( array( 'message' => __( 'That client could not be found.', 'mankai-crm' ) ), 404 );
	}

	$now    = time();
	$person = mankai_portal_payment_chooser_person(
		$client_id,
		array(
			'name'  => (string) $user->display_name,
			'email' => (string) $user->user_email,
		)
	);
	$html   = '';
	$count  = 0;
	foreach ( mankai_portal_payment_chooser_records_for_client( (array) mankai_workspace_invoices_snapshot()['records'], $client_id, $now ) as $rec ) {
		$html .= mankai_portal_payment_chooser_item_row_html( mankai_portal_payment_chooser_item_row( $rec, $now ) );
		++$count;
	}
	wp_send_json_success(
		array(
			'client'          => array(
				'id'    => $client_id,
				'name'  => $person['name'],
				'email' => $person['email'],
			),
			'count'           => $count,
			'html'            => $html,
			'new_invoice_url' => function_exists( 'mankai_portal_invoice_editor_url' ) ? mankai_portal_invoice_editor_url( 0, array( 'client' => $client_id ) ) : '',
		)
	);
}

/**
 * AJAX: one session or invoice as the form shows it, for the Record payment the invoice page opens
 * (that page names only the invoice). The staff member needs access to that record, and it must be a
 * session or an invoice.
 *
 * @return void
 */
function mankai_portal_ajax_payment_chooser_item() {
	mankai_portal_payment_chooser_require_finance();
	if ( ! check_ajax_referer( 'mankai_portal_payment_chooser', 'nonce', false ) ) {
		mankai_portal_payment_chooser_bad_nonce();
	}

	$id      = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
	$summary = $id && mankai_portal_user_can_staff_access_entity( get_current_user_id(), $id ) ? mankai_portal_payment_chooser_item_summary( $id ) : null;
	if ( ! $summary ) {
		wp_send_json_error( array( 'message' => __( 'That session or invoice could not be found.', 'mankai-crm' ) ), 404 );
	}
	wp_send_json_success(
		array(
			'item' => array(
				'id'         => $summary['id'],
				'kind'       => $summary['kind'],
				'title'      => $summary['title'],
				'sub'        => $summary['sub'],
				'owed'       => sprintf(
					/* translators: %s: an amount of money, e.g. "$450" */
					__( '%s owed', 'mankai-crm' ),
					$summary['owed']
				),
				'owed_raw'   => $summary['owed_raw'],
				'receipt_to' => (string) ( $summary['receipt_to'] ?? '' ),
			),
		)
	);
}
