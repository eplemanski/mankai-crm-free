<?php
/**
 * Record a payment as data: the two steps of the Record a payment dialog (`payment-records.clients`, who paid;
 * `payment-records.items`, what it is for: src/features/payment-records/payment-chooser-*.php) and the save
 * (`payment-records.record`) through mankai_portal_manual_payment_record(), the function the quick Record payment form's
 * handler saves through (native-manual-form.php).
 *
 * Loaded by resources/payment-records.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `clients`: who may have paid. With fewer than two letters typed, the five who owe the most; otherwise the clients
 * found (mankai_portal_ajax_payment_chooser_clients()). Rows in the client picker's own shape.
 *
 * @param array<string,mixed> $args `q`, what was typed.
 * @return array<string,mixed>
 */
function mankai_app_payments_op_clients( array $args ) {
	$term   = substr( (string) ( $args['q'] ?? '' ), 0, 80 );
	$owners = mankai_portal_payment_chooser_owners( (array) mankai_workspace_invoices_snapshot()['records'] );
	$search = strlen( $term ) >= 2;
	$people = $search ? mankai_portal_payment_chooser_find_clients( $term, $owners ) : mankai_portal_payment_chooser_top_owing( $owners, 5 );
	$rows   = array();
	foreach ( $people as $person ) {
		$person = array_merge( $person, mankai_portal_payment_chooser_person( (int) $person['id'], $person ) );
		$row    = mankai_portal_payment_chooser_client_row( $person );
		$rows[] = array(
			'id'             => (string) $row['id'],
			'user_id'        => (int) $row['user_id'],
			'name'           => (string) $row['name'],
			'email'          => (string) $row['email'],
			'trailing'       => (string) $row['trailing'],
			'trailing_muted' => (bool) $row['trailing_muted'],
			'palette'        => (int) $row['palette'],
		);
	}
	return mankai_app_ok(
		$rows,
		array(
			'mode' => $search ? 'search' : 'owing',
			'term' => $term,
		)
	);
}

/**
 * `items`: the client's open sessions and invoices, each with what is owed (mankai_portal_ajax_payment_chooser_items()),
 * the client as the dialog names them, and the address that starts an invoice for them.
 *
 * @param array<string,mixed> $args `client`, a user ID.
 * @return array<string,mixed>
 */
function mankai_app_payments_op_items( array $args ) {
	$client_id = absint( $args['client'] ?? 0 );
	$user      = $client_id ? get_userdata( $client_id ) : false;
	if ( ! $user instanceof WP_User || ! is_user_member_of_blog( $client_id, get_current_blog_id() ) ) {
		return mankai_app_fail( 'not_found', __( 'That client could not be found.', 'mankai-crm' ) );
	}
	$now    = time();
	$person = mankai_portal_payment_chooser_person(
		$client_id,
		array(
			'name'  => (string) $user->display_name,
			'email' => (string) $user->user_email,
		)
	);
	$rows   = array();
	foreach ( mankai_portal_payment_chooser_records_for_client( (array) mankai_workspace_invoices_snapshot()['records'], $client_id, $now ) as $rec ) {
		$rows[] = mankai_app_shape_payment_item( mankai_portal_payment_chooser_item_row( $rec, $now ) );
	}
	return mankai_app_ok(
		$rows,
		array(
			'client'          => array(
				'id'   => $client_id,
				'name' => (string) $person['name'],
			),
			'new_invoice_url' => function_exists( 'mankai_portal_invoice_editor_url' ) ? mankai_app_url( mankai_portal_invoice_editor_url( 0, array( 'client' => $client_id ) ) ) : '',
		)
	);
}

/**
 * One open session or invoice as the second step lists it (mankai_portal_payment_chooser_item_row_html()): its kind,
 * title, the line under it (kind, date, status; a late status is marked), what is owed, and what the form needs.
 *
 * @param array<string,mixed> $row From mankai_portal_payment_chooser_item_row().
 * @return array<string,mixed>
 */
function mankai_app_shape_payment_item( array $row ) {
	$meta = array( array( 'text' => mankai_app_finance_text( $row['kind_label'] ) ) );
	if ( '' !== (string) $row['when'] ) {
		$meta[] = array( 'text' => (string) $row['when'] );
	}
	if ( '' !== (string) $row['status'] ) {
		$meta[] = array(
			'text' => (string) $row['status'],
			'late' => 'danger' === $row['tone'],
		);
	}
	return array(
		'id'         => (int) $row['id'],
		'kind'       => (string) $row['kind'],
		'title'      => mankai_app_finance_text( $row['title'] ),
		'sub'        => mankai_app_finance_text( $row['sub'] ),
		'meta'       => $meta,
		/* translators: %s: an amount of money, e.g. "$450" */
		'owed'       => '' !== (string) $row['owed'] ? sprintf( __( '%s owed', 'mankai-crm' ), (string) $row['owed'] ) : '',
		'owed_raw'   => (string) $row['owed_raw'],
		'client'     => (int) $row['client_id'],
		'receipt_to' => (string) ( $row['receipt_to'] ?? '' ),
	);
}

/**
 * `record` (a write): record a manual payment on a session or invoice, through the quick Record payment form's own
 * save function, validation included. A refused amount or record names the field.
 *
 * @param array<string,mixed> $args project_id, amount, paid_at, payment_method, payment_note, send_receipt, request_id.
 * @return array<string,mixed> { id, clamped, message }.
 */
function mankai_app_payments_op_record( array $args ) {
	$in = array( 'receipt_declined' => array_key_exists( 'send_receipt', $args ) && false === $args['send_receipt'] );
	foreach ( array( 'project_id', 'amount', 'paid_at', 'payment_method', 'payment_note' ) as $key ) {
		$in[ $key ] = (string) ( $args[ $key ] ?? '' );
	}
	$out = mankai_portal_manual_payment_record( $in );
	if ( empty( $out['ok'] ) ) {
		return mankai_app_fail( $out['code'], $out['message'], 'invalid' === $out['code'] ? array( $out['field'] => $out['message'] ) : array() );
	}
	return mankai_app_ok(
		array(
			'id'      => (int) $out['id'],
			'clamped' => (bool) $out['clamped'],
			'message' => (string) $out['message'],
		)
	);
}

/**
 * The Record a payment dialog's words (mankai_portal_payment_chooser_i18n() and its panes).
 *
 * @return array<string,string>
 */
function mankai_app_payment_chooser_words() {
	$words = array();
	foreach ( mankai_portal_payment_chooser_i18n() as $key => $text ) {
		$words[ 'chooser_' . $key ] = (string) $text;
	}
	return array_merge(
		$words,
		array(
			'chooser_label'       => __( 'Record a payment', 'mankai-crm' ),
			'chooser_who'         => __( 'Who paid?', 'mankai-crm' ),
			/* translators: %d: the step the person is on, 1 or 2 (of 2) */
			'chooser_step_1'      => sprintf( __( 'Step %d of 2', 'mankai-crm' ), 1 ),
			/* translators: %d: the step the person is on, 1 or 2 (of 2) */
			'chooser_step_2'      => sprintf( __( 'Step %d of 2', 'mankai-crm' ), 2 ),
			'chooser_who_lede'    => __( 'Search for the client who paid you, then choose what the payment is for.', 'mankai-crm' ),
			'chooser_what'        => __( 'What is it for?', 'mankai-crm' ),
			'chooser_search'      => __( 'Search clients by name or email', 'mankai-crm' ),
			'chooser_clients'     => __( 'Clients', 'mankai-crm' ),
			'chooser_cancel'      => __( 'Cancel', 'mankai-crm' ),
			'chooser_back'        => __( 'Back', 'mankai-crm' ),
			'chooser_close'       => __( 'Close', 'mankai-crm' ),
			'chooser_items_label' => __( 'Open sessions and invoices', 'mankai-crm' ),
			'chooser_picker'      => (string) wp_json_encode( mankai_admin_portal_client_picker_strings() ),
		)
	);
}
