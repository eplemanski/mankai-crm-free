<?php
/**
 * The Add and Edit expense dialog as data: `expenses.editor` (what the dialog needs on the page: the account picker's
 * data, the plain account list when no client has an account, today, where a receipt is uploaded, and the expense the
 * address asks to edit) and `expenses.form` (one expense's values for the dialog), read through the functions the
 * page's form is printed from (src/features/expenses/form-sections.php, renderer.php).
 *
 * Loaded by resources/expenses.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An expense's version: changes whenever anything the dialog shows changes.
 *
 * @param int $id Expense post ID.
 * @return string
 */
function mankai_app_expense_version( $id ) {
	$keys = array( MANKAI_PORTAL_EXPENSE_META_INVOICE_ACCOUNT_ID, MANKAI_PORTAL_EXPENSE_META_AMOUNT, MANKAI_PORTAL_EXPENSE_META_EXPENSE_DATE, MANKAI_PORTAL_EXPENSE_META_CATEGORY, MANKAI_PORTAL_EXPENSE_META_NOTES, MANKAI_PORTAL_EXPENSE_META_RECEIPT_IDS );
	$seen = array( (string) get_post_field( 'post_title', $id, 'raw' ), (string) get_post_status( $id ) );
	foreach ( $keys as $key ) {
		$seen[] = (string) get_post_meta( $id, $key, true );
	}
	return mankai_app_version_of( $seen );
}

/**
 * The dialog's values for an expense, or for a new one (today, the account asked for, else General / Overhead), with
 * the category choices the form offers for it.
 *
 * @param int $id      Expense post ID, or 0 for a new one.
 * @param int $prefill Account to choose on a new expense, or 0.
 * @return array<string,mixed>
 */
function mankai_app_expense_form_values( $id, $prefill ) {
	$form                   = mankai_portal_admin_expenses_form_values( $id, ! $id, $prefill, false );
	list( $slugs, $labels ) = mankai_portal_admin_expenses_form_categories( (string) $form['category'] );
	$categories             = array();
	foreach ( $slugs as $slug ) {
		$categories[] = array(
			'value' => (string) $slug,
			'label' => mankai_portal_admin_expenses_category_label( $slug, $labels ),
		);
	}
	$receipts = array();
	foreach ( mankai_portal_admin_expenses_receipt_rows( (array) $form['rids'] ) as $row ) {
		$receipts[] = array(
			'id'   => (int) $row[0],
			'url'  => mankai_app_url( (string) $row[1] ),
			'name' => (string) $row[2],
		);
	}
	return array(
		'id'         => (int) $id,
		'version'    => $id ? mankai_app_expense_version( $id ) : '',
		'title'      => (string) $form['expense_title'],
		'amount'     => (string) $form['amount'],
		'date'       => (string) $form['edate'],
		'category'   => (string) $form['category'],
		'notes'      => (string) $form['notes'],
		'account'    => (int) $form['acc_sel'],
		'receipts'   => $receipts,
		'categories' => $categories,
	);
}

/**
 * `form`: one expense's values for the dialog (an expense the person may not edit is `not_found`).
 *
 * @param array<string,mixed> $args `id`.
 * @return array<string,mixed>
 */
function mankai_app_expenses_op_form( array $args ) {
	$id = absint( $args['id'] ?? 0 );
	if ( $id && ! mankai_app_expense_editable( $id ) ) {
		return mankai_app_fail( 'not_found', __( 'That expense could not be opened for editing.', 'mankai-crm' ) );
	}
	return mankai_app_ok( mankai_app_expense_form_values( $id, 0 ) );
}

/**
 * `editor`: what the dialog needs on the page, and the values it opens with: the expense the address names
 * (cp_ex_edit), else a new one with the account the address names (cp_ex_account). `open` says whether the dialog opens
 * by itself, as the page's script does for those addresses.
 *
 * @param array<string,mixed> $args cp_ex_edit, cp_ex_account, cp_ex_client (the list's client filter narrows the accounts).
 * @return array<string,mixed>
 */
function mankai_app_expenses_op_editor( array $args ) {
	$raw_edit                     = (string) ( $args['cp_ex_edit'] ?? '' );
	$edit                         = absint( $raw_edit );
	$client                       = is_numeric( (string) ( $args['cp_ex_client'] ?? '' ) ) ? (int) $args['cp_ex_client'] : -1;
	$posts                        = mankai_portal_admin_expenses_query_invoice_accounts( $client, array( 'fields' => 'all' ) );
	$choices                      = mankai_portal_admin_expenses_account_choice_labels_from_posts( $posts );
	$editable                     = $edit > 0 && mankai_app_expense_editable( $edit );
	$prefill                      = ( '' === $raw_edit || 0 === $edit ) ? absint( $args['cp_ex_account'] ?? 0 ) : 0;
	list( $payload, $use_picker ) = mankai_portal_admin_expenses_form_account_picker( array( 'account_posts' => $posts ) );

	$accounts = array();
	foreach ( $choices as $aid => $atitle ) {
		$accounts[] = array(
			'value' => (string) $aid,
			'label' => $atitle . ' #' . $aid,
		);
	}
	// New expense starts over as the page's script does (expenses-list-modal.js resetForNew()): the account the
	// address names, else none, so the picker chooses General / Overhead.
	$new            = mankai_app_expense_form_values( 0, $prefill );
	$new['account'] = $prefill;
	$open           = '';
	if ( $editable ) {
		$open = 'edit';
	} elseif ( '0' === $raw_edit ) {
		$open = 'new';
	}
	return mankai_app_ok(
		array(
			'picker'   => $use_picker ? mankai_app_expense_picker( (array) $payload ) : null,
			'accounts' => $use_picker ? array() : $accounts,
			'today'    => (string) wp_date( 'Y-m-d' ),
			'nonce'    => wp_create_nonce( 'mankai_portal_save_expense' ),
			'action'   => mankai_app_url( admin_url( 'admin-post.php' ) ),
			'upload'   => array(
				'url'    => mankai_app_url( admin_url( 'admin-ajax.php' ) ),
				'action' => 'mankai_portal_expense_upload_receipt',
				'nonce'  => wp_create_nonce( 'mankai_portal_expense_receipt_upload' ),
			),
			'values'   => mankai_app_expense_form_values( $editable ? $edit : 0, $prefill ),
			'new'      => $new,
			'idle'     => ( $editable || $prefill ) ? mankai_app_expense_form_values( 0, 0 ) : null, // The list's own dialog after a save (null: `values`).
			'open'     => $open,
		)
	);
}

/**
 * The client and account picker's data (mankai_portal_finance_render_user_account_picker()): the payload its script
 * reads, as the JSON text the page prints; the client picker's people and words, as its attributes hold them.
 *
 * @param array<string,mixed> $payload From mankai_portal_finance_user_account_picker_data_from_posts().
 * @return array<string,string>
 */
function mankai_app_expense_picker( array $payload ) {
	return array(
		'payload' => (string) wp_json_encode( $payload, JSON_HEX_TAG | JSON_HEX_AMP ),
		'people'  => (string) wp_json_encode( mankai_portal_finance_user_account_picker_people( $payload ) ),
		'strings' => (string) wp_json_encode( mankai_admin_portal_client_picker_strings() ),
		'pick'    => isset( $payload['strings']['pickAccount'] ) ? (string) $payload['strings']['pickAccount'] : __( '- Select invoice account -', 'mankai-crm' ),
	);
}

/**
 * The dialog's words (form-sections.php) and the receipts part's (the uploader's words).
 *
 * @return array<string,string>
 */
function mankai_app_expense_editor_words() {
	return array(
		'add_title'          => __( 'Add expense', 'mankai-crm' ),
		'edit_title'         => __( 'Edit expense', 'mankai-crm' ),
		'close'              => __( 'Close', 'mankai-crm' ),
		'field_title'        => __( 'Title', 'mankai-crm' ),
		'title_placeholder'  => __( 'e.g. Flight to client site', 'mankai-crm' ),
		'title_hint'         => __( 'Shown in lists and reports. If left blank, a title is generated from the invoice account.', 'mankai-crm' ),
		'field_category'     => __( 'Category', 'mankai-crm' ),
		'category_none'      => __( '- None -', 'mankai-crm' ),
		'field_account'      => __( 'Invoice account', 'mankai-crm' ),
		'account_select'     => __( '- Select -', 'mankai-crm' ),
		'field_client'       => __( 'Client', 'mankai-crm' ),
		'optional'           => __( '(optional)', 'mankai-crm' ),
		'client_search'      => __( 'Search clients by name or email…', 'mankai-crm' ),
		'client_search_aria' => __( 'Search clients', 'mankai-crm' ),
		'clients'            => __( 'Clients', 'mankai-crm' ),
		'field_amount'       => __( 'Amount', 'mankai-crm' ),
		'amount_placeholder' => __( '0.00', 'mankai-crm' ),
		'field_date'         => __( 'Expense date', 'mankai-crm' ),
		'field_notes'        => __( 'Notes', 'mankai-crm' ),
		'notes_placeholder'  => __( 'Optional. Vendor, receipt details, etc.', 'mankai-crm' ),
		'field_receipts'     => __( 'Receipts', 'mankai-crm' ),
		'receipts_aria'      => __( 'Receipt uploads', 'mankai-crm' ),
		'receipts_drop'      => __( 'Drop receipts or browse', 'mankai-crm' ),
		'receipts_hint'      => __( 'Images or PDF · multiple files OK', 'mankai-crm' ),
		'receipts_uploaded'  => __( 'Uploaded receipts', 'mankai-crm' ),
		'receipt_pdf'        => __( 'PDF receipt', 'mankai-crm' ),
		'receipt_image'      => __( 'Image receipt', 'mankai-crm' ),
		'receipt_file'       => __( 'Receipt', 'mankai-crm' ),
		/* translators: %d: attachment ID. */
		'receipt_attachment' => __( 'Attachment #%d', 'mankai-crm' ),
		'receipt_open'       => __( 'Tap to open', 'mankai-crm' ),
		/* translators: %s: file name. */
		'receipt_remove'     => __( 'Remove %s', 'mankai-crm' ),
		'upload_failed'      => __( 'Upload failed.', 'mankai-crm' ),
		'cancel'             => __( 'Cancel', 'mankai-crm' ),
		'save'               => __( 'Save expense', 'mankai-crm' ),
	);
}
