<?php
/**
 * Saving and deleting an expense: the checks and the writes of the admin-post handlers in renderer.php
 * (mankai_portal_handle_save_expense(), mankai_portal_handle_delete_expense()), which the browser-drawn Expenses screen
 * saves through too. The handlers keep their permission and nonce checks and where they send the browser; callers of
 * these functions check mankai_portal_user_can_manage_finance() and a nonce first.
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The save form's fields from the request, read as the handler always read them.
 *
 * @return array<string,mixed> id, account, amount, date, category, notes, title, receipts.
 */
function mankai_portal_expense_request_fields() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- read by the save handler after its own nonce check.
	$receipts = isset( $_POST['cp_expense_receipt_ids'] ) ? wp_unslash( $_POST['cp_expense_receipt_ids'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- IDs (array or comma list); every one is absint()-ed on the next lines.
	if ( ! is_array( $receipts ) ) {
		$receipts = array_filter( array_map( 'absint', explode( ',', (string) $receipts ) ) );
	}
	$fields = array(
		'id'       => isset( $_POST['cp_expense_id'] ) ? absint( $_POST['cp_expense_id'] ) : 0,
		'account'  => isset( $_POST['cp_expense_invoice_account_id'] ) ? absint( $_POST['cp_expense_invoice_account_id'] ) : 0,
		'amount'   => isset( $_POST['cp_expense_amount'] ) ? sanitize_text_field( wp_unslash( $_POST['cp_expense_amount'] ) ) : null,
		'date'     => isset( $_POST['cp_expense_date'] ) ? sanitize_text_field( wp_unslash( $_POST['cp_expense_date'] ) ) : '',
		'category' => isset( $_POST['cp_expense_category'] ) ? sanitize_key( wp_unslash( $_POST['cp_expense_category'] ) ) : '',
		'notes'    => isset( $_POST['cp_expense_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['cp_expense_notes'] ) ) : '',
		'title'    => isset( $_POST['cp_expense_title'] ) ? sanitize_text_field( wp_unslash( $_POST['cp_expense_title'] ) ) : '',
		'receipts' => array_map( 'absint', $receipts ),
	);
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	return $fields;
}

/**
 * Whether an expense may be saved over: a missing ID is a new expense; an ID must be an expense the person may edit.
 *
 * @param int $post_id Expense ID, or 0 for a new one.
 * @return string '' when it may; `invalid_id` or `forbidden` when not.
 */
function mankai_portal_expense_edit_refusal( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		// New expense: access is enforced by mankai_portal_user_can_manage_finance(). Do not pre-check
		// current_user_can( create_posts | primitive cap ) - map_meta_cap can disagree with wp_insert_post()
		// for CPTs using custom capabilities. Core will reject the insert if the user truly cannot create.
		return '';
	}
	if ( MANKAI_PORTAL_EXPENSE_CPT !== get_post_type( $post_id ) ) {
		return 'invalid_id';
	}
	return current_user_can( 'edit_post', $post_id ) ? '' : 'forbidden';
}

/**
 * The invoice account an expense is filed under: the one chosen when it is valid, else General / Overhead.
 *
 * @param int $account_id The chosen account, or 0.
 * @return int The account, or 0 when there is no valid one.
 */
function mankai_portal_expense_account_or_overhead( $account_id ) {
	$account_id = absint( $account_id );
	if ( ! $account_id || ! function_exists( 'mankai_portal_expense_validate_invoice_account' ) || ! mankai_portal_expense_validate_invoice_account( $account_id ) ) {
		// No (valid) account chosen → file it under General/Overhead instead of blocking.
		$account_id = function_exists( 'mankai_portal_expense_get_general_account_id' ) ? mankai_portal_expense_get_general_account_id() : 0;
	}
	if ( ! $account_id || ! function_exists( 'mankai_portal_expense_validate_invoice_account' ) || ! mankai_portal_expense_validate_invoice_account( $account_id ) ) {
		return 0;
	}
	return (int) $account_id;
}

/**
 * Save an expense: add one (no ID) or update one. The values are checked and cleaned as the save form's handler
 * always did: no valid account files it under General / Overhead; a missing date is today; the title is cut at 120
 * characters and, left empty, made from the account; only the receipts the person may attach are kept.
 *
 * @param array<string,mixed> $in id, account, amount (text as typed), date (Y-m-d), category, notes, title, receipts
 *                                (attachment IDs), all already unslashed.
 * @return array{ok:bool,code:string,post_id:int} code '' when saved; `invalid_id`, `forbidden`, `account` or `save`.
 */
function mankai_portal_expense_store_request( array $in ) {
	$post_id = absint( $in['id'] ?? 0 );
	$refusal = mankai_portal_expense_edit_refusal( $post_id );
	$account = '' === $refusal ? mankai_portal_expense_account_or_overhead( (int) ( $in['account'] ?? 0 ) ) : 0;
	if ( '' !== $refusal || ! $account ) {
		return array(
			'ok'      => false,
			'code'    => '' !== $refusal ? $refusal : 'account',
			'post_id' => $post_id,
		);
	}

	$amount = null === ( $in['amount'] ?? null ) ? '' : mankai_portal_to_float( sanitize_text_field( (string) $in['amount'] ) );
	$amount = function_exists( 'mankai_portal_expense_sanitize_amount_meta' ) ? mankai_portal_expense_sanitize_amount_meta( $amount ) : (string) (float) $amount;

	$date = function_exists( 'mankai_portal_expense_sanitize_expense_date_meta' ) ? mankai_portal_expense_sanitize_expense_date_meta( sanitize_text_field( (string) ( $in['date'] ?? '' ) ) ) : '';
	if ( '' === $date ) {
		$date = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
	}

	$title = trim( sanitize_text_field( (string) ( $in['title'] ?? '' ) ) );
	if ( function_exists( 'mb_strlen' ) && mb_strlen( $title ) > 120 ) {
		$title = mb_substr( $title, 0, 120 );
	} elseif ( strlen( $title ) > 120 ) {
		$title = substr( $title, 0, 120 );
	}
	$title = '' !== $title ? $title : mankai_portal_admin_expenses_build_title( $account );

	$rids = function_exists( 'mankai_portal_expense_sanitize_receipt_attachment_ids' )
		? mankai_portal_expense_sanitize_receipt_attachment_ids( array_map( 'absint', (array) ( $in['receipts'] ?? array() ) ) )
		: array();
	$uid  = get_current_user_id();
	if ( $uid && function_exists( 'mankai_portal_expense_filter_receipt_ids_for_user' ) ) {
		$rids = mankai_portal_expense_filter_receipt_ids_for_user( $rids, $uid );
	}

	if ( $post_id ) {
		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_title'  => $title,
				'post_status' => 'publish',
			)
		);
	} else {
		$post_id = wp_insert_post(
			array(
				'post_type'   => MANKAI_PORTAL_EXPENSE_CPT,
				'post_status' => 'publish',
				'post_title'  => $title,
			),
			true
		);
		if ( is_wp_error( $post_id ) || ! $post_id ) {
			return array(
				'ok'      => false,
				'code'    => 'save',
				'post_id' => 0,
			);
		}
	}

	update_post_meta( $post_id, MANKAI_PORTAL_EXPENSE_META_INVOICE_ACCOUNT_ID, $account );
	update_post_meta( $post_id, MANKAI_PORTAL_EXPENSE_META_AMOUNT, $amount );
	update_post_meta( $post_id, MANKAI_PORTAL_EXPENSE_META_EXPENSE_DATE, $date );
	update_post_meta( $post_id, MANKAI_PORTAL_EXPENSE_META_CATEGORY, sanitize_key( (string) ( $in['category'] ?? '' ) ) );
	update_post_meta( $post_id, MANKAI_PORTAL_EXPENSE_META_NOTES, sanitize_textarea_field( (string) ( $in['notes'] ?? '' ) ) );
	update_post_meta( $post_id, MANKAI_PORTAL_EXPENSE_META_RECEIPT_IDS, wp_slash( wp_json_encode( $rids ) ) );

	return array(
		'ok'      => true,
		'code'    => '',
		'post_id' => (int) $post_id,
	);
}

/**
 * Move an expense to the trash and offer Undo, as the delete handler does after its checks.
 *
 * @param int $expense_id Expense ID.
 * @return array{ok:bool,code:string,args:array<string,string>} code `delete` (not an expense) or `forbidden`; args:
 *         the address arguments the handler's redirect carries (the Undo offer, or cp_ex_deleted=1).
 */
function mankai_portal_expense_delete_request( $expense_id ) {
	$pid = absint( $expense_id );
	if ( ! $pid || ! defined( 'MANKAI_PORTAL_EXPENSE_CPT' ) || MANKAI_PORTAL_EXPENSE_CPT !== get_post_type( $pid ) ) {
		return array(
			'ok'   => false,
			'code' => 'delete',
			'args' => array(),
		);
	}
	if ( ! current_user_can( 'delete_post', $pid ) ) {
		return array(
			'ok'   => false,
			'code' => 'forbidden',
			'args' => array(),
		);
	}
	return array(
		'ok'   => true,
		'code' => '',
		'args' => (array) mankai_portal_expense_trash_for_staff( $pid ),
	);
}
