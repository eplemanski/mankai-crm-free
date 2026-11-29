<?php
/**
 * The expense details dialog (`expenses.get`, what mankai_portal_admin_render_expense_detail_html() prints, read from
 * the same values) and the two writes: `save` (add or edit, through mankai_portal_expense_store_request(), the save
 * handler's own checks and writes) and `delete` (to the trash with Undo, through mankai_portal_expense_delete_request(),
 * the delete handler's). Each write answers the list's notice, as the handler's redirect names it.
 *
 * Loaded by resources/expenses.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `get`: one expense's details dialog.
 *
 * @param array<string,mixed> $args `id`.
 * @return array<string,mixed>
 */
function mankai_app_expenses_op_get( array $args ) {
	$id = (int) ( $args['id'] ?? 0 );
	if ( ! mankai_portal_admin_get_expense_post_for_detail( $id ) ) {
		return mankai_app_fail( 'not_found', __( 'Unable to load this expense.', 'mankai-crm' ) );
	}
	return mankai_app_ok( mankai_app_shape_expense_detail( $id ), array( 'version' => mankai_app_expense_version( $id ) ) );
}

/**
 * The dialog for one expense: its title, the hero (amount, date, category), the list, the receipts and what the
 * person may do (Edit, and Delete or Move to trash when the site keeps no trash for Undo).
 *
 * @param int $id Expense post ID.
 * @return array<string,mixed>
 */
function mankai_app_shape_expense_detail( $id ) {
	$acc   = absint( get_post_meta( $id, MANKAI_PORTAL_EXPENSE_META_INVOICE_ACCOUNT_ID, true ) );
	$edate = sanitize_text_field( (string) get_post_meta( $id, MANKAI_PORTAL_EXPENSE_META_EXPENSE_DATE, true ) );
	$cat   = sanitize_key( (string) get_post_meta( $id, MANKAI_PORTAL_EXPENSE_META_CATEGORY, true ) );
	$cur   = mankai_portal_admin_effective_display_currency( $acc ? mankai_portal_get_currency( $acc ) : mankai_portal_get_default_currency() );
	$undo  = function_exists( 'mankai_undo_available' ) && mankai_undo_available();
	return array(
		'id'      => $id,
		'version' => mankai_app_expense_version( $id ),
		/* translators: %d: expense post ID. */
		'title'   => sprintf( __( 'Expense #%d', 'mankai-crm' ), $id ),
		'hero'    => array(
			'amount' => mankai_app_finance_money( mankai_portal_to_float( get_post_meta( $id, MANKAI_PORTAL_EXPENSE_META_AMOUNT, true ) ), (string) $cur ),
			'status' => $edate ? mankai_portal_client_date_wall( 'long', strtotime( $edate . ' 12:00:00' ) ) : '-',
			'method' => $cat ? mankai_portal_admin_expenses_category_label( $cat ) : '',
		),
		'rows'    => mankai_app_expense_detail_rows( $id, $acc ),
		'files'   => mankai_app_expense_detail_files( $id ),
		'may'     => array(
			'edit'   => true,
			'delete' => current_user_can( 'delete_post', $id ),
		),
		'delete'  => array(
			'label'  => $undo ? __( 'Delete', 'mankai-crm' ) : __( 'Move to trash', 'mankai-crm' ),
			// The delete form the dialog prints (mankai_portal_expense_delete_form()); the screen deletes through the dispatcher.
			'action' => mankai_app_url( admin_url( 'admin-post.php' ) ),
			'nonce'  => wp_create_nonce( 'mankai_portal_delete_expense_' . $id ),
			'ask'    => $undo ? null : array(
				'title'   => __( 'Move to trash', 'mankai-crm' ),
				'message' => __( 'Move this expense to trash?', 'mankai-crm' ),
				'ok'      => __( 'Move to trash', 'mankai-crm' ),
			),
		),
		'edit'    => array(
			'label' => __( 'Edit expense', 'mankai-crm' ),
			'url'   => mankai_app_url( mankai_portal_get_admin_expenses_page_url( array( 'cp_ex_edit' => (string) $id ) ) ),
		),
	);
}

/**
 * The details list (Invoice account, Title, Related note, Notes, Migration, Added), row by row.
 *
 * @param int $id  Expense post ID.
 * @param int $acc Its invoice account, or 0.
 * @return array<int,array<string,mixed>>
 */
function mankai_app_expense_detail_rows( $id, $acc ) {
	$acc_title = $acc ? (string) get_the_title( $acc ) : '';
	$account   = array( mankai_app_detail_text( '-' ) );
	if ( $acc && $acc_title ) {
		$url     = function_exists( 'mankai_portal_get_admin_invoice_account_detail_url' ) ? (string) mankai_portal_get_admin_invoice_account_detail_url( $acc ) : '';
		$meta    = array(
			't' => 'meta',
			'v' => '#' . $acc,
		);
		$account = array( $url ? array_merge( array( 't' => 'link' ), mankai_app_finance_link( $acc_title, $url ) ) : mankai_app_detail_text( $acc_title ), mankai_app_detail_text( ' ' ), $meta );
	}
	$title  = (string) get_the_title( $id );
	$rows   = array(
		mankai_app_detail_row( __( 'Invoice account', 'mankai-crm' ), $account, 'cp-exp-detail-account' ),
		mankai_app_detail_row( __( 'Title', 'mankai-crm' ), array( mankai_app_detail_text( $title ? $title : '-' ) ) ),
	);
	$note   = defined( 'MANKAI_PORTAL_EXPENSE_META_RELATED_NOTE' ) ? sanitize_text_field( (string) get_post_meta( $id, MANKAI_PORTAL_EXPENSE_META_RELATED_NOTE, true ) ) : '';
	$notes  = (string) get_post_meta( $id, MANKAI_PORTAL_EXPENSE_META_NOTES, true );
	$source = sanitize_text_field( (string) get_post_meta( $id, defined( 'MANKAI_PORTAL_EXPENSE_META_LEGACY_MIGRATION_SOURCE' ) ? MANKAI_PORTAL_EXPENSE_META_LEGACY_MIGRATION_SOURCE : '_mankai_legacy_migration_source', true ) );
	$batch  = sanitize_text_field( (string) get_post_meta( $id, defined( 'MANKAI_PORTAL_EXPENSE_META_LEGACY_MIGRATION_BATCH' ) ? MANKAI_PORTAL_EXPENSE_META_LEGACY_MIGRATION_BATCH : '_mankai_legacy_migration_batch', true ) );
	if ( $note ) {
		$rows[] = mankai_app_detail_row( __( 'Related note', 'mankai-crm' ), array( mankai_app_detail_text( $note ) ) );
	}
	if ( $notes ) {
		$parts = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $notes ) as $i => $line ) {
			if ( $i > 0 ) {
				$parts[] = array( 't' => 'br' );
			}
			$parts[] = mankai_app_detail_text( ( $i > 0 ? "\n" : '' ) . $line );
		}
		$rows[] = mankai_app_detail_row( __( 'Notes', 'mankai-crm' ), $parts );
	}
	if ( $source || $batch ) {
		$rows[] = mankai_app_detail_row( __( 'Migration', 'mankai-crm' ), array( mankai_app_detail_text( $source . ( $source && $batch ? ' · ' : '' ) . $batch ) ) );
	}
	$added_ts = (int) get_post_timestamp( $id );
	$added    = $added_ts > 0 ? mankai_portal_client_date( 'long', $added_ts ) . ' ' . mankai_portal_client_date( 'time', $added_ts ) : '';
	$rows[]   = mankai_app_detail_row( __( 'Added', 'mankai-crm' ), array( mankai_app_detail_text( $added ? $added : '-' ) ) );
	return $rows;
}

/**
 * The receipts and files on an expense (each a private delivery link), or null when it has none.
 *
 * @param int $id Expense post ID.
 * @return array{title:string,items:array<int,array{text:string,url:string}>}|null
 */
function mankai_app_expense_detail_files( $id ) {
	$raw  = get_post_meta( $id, MANKAI_PORTAL_EXPENSE_META_RECEIPT_IDS, true );
	$rids = is_string( $raw ) ? json_decode( $raw, true ) : array();
	$rids = is_array( $rids ) ? array_map( 'absint', $rids ) : array(); // Receipt ids: whole numbers as they are decoded.
	if ( ! $rids ) {
		return null;
	}
	$items = array();
	foreach ( $rids as $rid ) {
		$url = function_exists( 'mankai_private_media_delivery_url' ) ? mankai_private_media_delivery_url( absint( $rid ) ) : wp_get_attachment_url( $rid );
		if ( $url ) {
			/* translators: %d: attachment ID */
			$items[] = mankai_app_finance_link( sprintf( __( 'File #%d', 'mankai-crm' ), (int) $rid ), (string) $url );
		}
	}
	return array(
		'title' => __( 'Receipts & files', 'mankai-crm' ),
		'items' => $items,
	);
}

/**
 * `save` (a write): add an expense (no id) or update one (its id and `version`), through the save handler's own
 * checks and writes. Answers the notice the handler's redirect names (cp_ex_saved=1, or cp_ex_err=account|save) and the
 * expense saved.
 *
 * @param array<string,mixed> $args id, title, amount, date, category, notes, account, receipts, version, request_id.
 * @return array<string,mixed>
 */
function mankai_app_expenses_op_save( array $args ) {
	$id = absint( $args['id'] ?? 0 );
	if ( $id ) {
		if ( ! mankai_app_expense_editable( $id ) ) {
			return mankai_app_fail( 'not_found', __( 'That expense could not be opened for editing.', 'mankai-crm' ) );
		}
		$version = (string) ( $args['version'] ?? '' );
		if ( '' === $version ) {
			return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
		}
		if ( mankai_app_expense_version( $id ) !== $version ) {
			return mankai_app_fail( 'conflict', '', array(), array( 'current' => mankai_app_expense_form_values( $id, 0 ) ) );
		}
	}
	$saved = mankai_portal_expense_store_request(
		array(
			'id'       => $id,
			'account'  => (int) ( $args['account'] ?? 0 ),
			'amount'   => array_key_exists( 'amount', $args ) ? (string) $args['amount'] : null,
			'date'     => (string) ( $args['date'] ?? '' ),
			'category' => (string) ( $args['category'] ?? '' ),
			'notes'    => (string) ( $args['notes'] ?? '' ),
			'title'    => (string) ( $args['title'] ?? '' ),
			'receipts' => (array) ( $args['receipts'] ?? array() ),
		)
	);
	if ( ! $saved['ok'] ) {
		$code = in_array( $saved['code'], array( 'invalid_id', 'forbidden' ), true ) ? 'forbidden' : 'invalid';
		return mankai_app_fail( $code, __( 'Could not complete that action. Check the invoice account and try again.', 'mankai-crm' ), 'invalid' === $code ? array( 'account' => __( 'Could not complete that action. Check the invoice account and try again.', 'mankai-crm' ) ) : array() );
	}
	return mankai_app_ok(
		array( 'id' => (int) $saved['post_id'] ),
		array( 'saved' => array( 'cp_ex_saved' => '1' ) )
	);
}

/**
 * `delete` (a write): move an expense to the trash through the delete handler's checks, and answer what its redirect
 * carries: the Undo offer (as cp-undo.js takes it), or cp_ex_deleted=1 when the site keeps no trash.
 *
 * @param array<string,mixed> $args id, version, request_id.
 * @return array<string,mixed>
 */
function mankai_app_expenses_op_delete( array $args ) {
	$id = absint( $args['id'] ?? 0 );
	if ( ! mankai_portal_admin_get_expense_post_for_detail( $id ) ) {
		return mankai_app_fail( 'not_found', __( 'Unable to load this expense.', 'mankai-crm' ) );
	}
	$version = (string) ( $args['version'] ?? '' );
	if ( '' === $version ) {
		return mankai_app_fail( 'invalid', '', array( 'version' => __( 'Reload the page and try again.', 'mankai-crm' ) ) );
	}
	if ( mankai_app_expense_version( $id ) !== $version ) {
		return mankai_app_fail( 'conflict', '', array(), array( 'current' => mankai_app_shape_expense_detail( $id ) ) );
	}
	$done = mankai_portal_expense_delete_request( $id );
	if ( ! $done['ok'] ) {
		return mankai_app_fail( 'forbidden' === $done['code'] ? 'forbidden' : 'not_found' );
	}
	$token = (string) ( $done['args']['cp_undo'] ?? '' );
	$read  = '' !== $token && mankai_undo_token_is_valid( $token ) ? mankai_undo_store_read( $token ) : null;
	return mankai_app_ok(
		array(
			'id'   => $id,
			'undo' => $read ? mankai_undo_payload( (array) $read['record'] ) : null,
		),
		array( 'saved' => array_map( 'strval', (array) $done['args'] ) )
	);
}
