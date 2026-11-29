<?php
/**
 * What the payment detail modal shows, read before it prints (mankai_portal_admin_render_payment_detail_html(),
 * ajax.php): the amount and the display currency, the status, method and type, when it was paid and created,
 * the client, the source, the record it was detached from, the gateway IDs and the sales tax. Moved unchanged
 * out of mankai_portal_admin_render_payment_detail_html() (sweep 5), which now calls these in order.
 *
 * Loaded from ajax.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The payment's facts for the modal's summary, read in the order the modal has always read them.
 *
 * @param int $payment_id Payment post ID.
 * @return array<string, mixed> amount, currency, pst_disp, method, method_disp, ptype_disp, paid_display,
 *                              post_local, client_name, source_html (escaped markup), orphaned_from, gateway_txn,
 *                              paypal_oid and sales_tax_alloc.
 */
function mankai_portal_admin_payment_detail_facts( $payment_id ) {
	$amount    = mankai_portal_to_float( get_post_meta( $payment_id, 'mankai_amount', true ) );
	$entity_id = absint( get_post_meta( $payment_id, 'mankai_project_id', true ) );

	$currency = mankai_portal_admin_payment_detail_currency( $payment_id, $entity_id );

	$pst      = mankai_portal_payment_get_effective_status( $payment_id );
	$pst_disp = mankai_get_payment_status_label( $pst );

	$method = sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_payment_method', true ) );
	// Audit B2-17: slug, not a word - ucfirst() printed "Gift_card".
	$method_disp = $method
		? ( function_exists( 'mankai_portal_transaction_payment_method_label' )
			? mankai_portal_transaction_payment_method_label( $method )
			: ucwords( str_replace( '_', ' ', $method ) ) )
		: '-';

	$ptype      = sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_payment_type', true ) );
	$ptype_disp = mankai_portal_payment_kind_label( $payment_id, $ptype );
	$ptype_disp = '' !== $ptype_disp ? $ptype_disp : '-';

	$paid_display = mankai_portal_admin_payment_detail_paid_display( $payment_id );

	$post_ts    = (int) get_post_timestamp( $payment_id );
	$post_local = $post_ts > 0 ? mankai_portal_client_date( 'long', $post_ts ) . ' ' . mankai_portal_client_date( 'time', $post_ts ) : '';

	$client_name = mankai_portal_admin_payment_detail_client_name( $entity_id );
	$source_html = mankai_portal_admin_payment_detail_source_html( $payment_id, $entity_id );

	// B5-24: mankai_portal_detach_payments_by_meta_key() stamps _orphaned_from when
	// the linked session/project/invoice is deleted and clears project_id, so
	// the payment survives with no visible explanation for why its Source went
	// blank. The marker had exactly one occurrence in the tree - the write.
	$orphaned_from = absint( get_post_meta( $payment_id, '_mankai_orphaned_from', true ) );

	$gateway_txn = sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_gateway_transaction_id', true ) );
	$paypal_oid  = sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_paypal_order_id', true ) );

	$sales_tax_alloc = (float) mankai_portal_payment_get_allocated_sales_tax_amount( $payment_id );

	return array(
		'amount'          => $amount,
		'currency'        => $currency,
		'pst_disp'        => $pst_disp,
		'method'          => $method,
		'method_disp'     => $method_disp,
		'ptype_disp'      => $ptype_disp,
		'paid_display'    => $paid_display,
		'post_local'      => $post_local,
		'client_name'     => $client_name,
		'source_html'     => $source_html,
		'orphaned_from'   => $orphaned_from,
		'gateway_txn'     => $gateway_txn,
		'paypal_oid'      => $paypal_oid,
		'sales_tax_alloc' => $sales_tax_alloc,
	);
}

/**
 * The currency the modal shows amounts in: the payment's own, else its invoice account's, else the site's, then
 * the admin's display currency for it.
 *
 * @param int $payment_id Payment post ID.
 * @param int $entity_id  Invoice account ID, or 0.
 * @return string
 */
function mankai_portal_admin_payment_detail_currency( $payment_id, $entity_id ) {
	$currency = strtoupper( sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_currency', true ) ) );
	if ( ! $currency && $entity_id ) {
		$ec = mankai_portal_get_currency( $entity_id );
		if ( $ec ) {
			$currency = strtoupper( (string) $ec );
		}
	}
	if ( ! $currency ) {
		$currency = mankai_portal_get_default_currency();
	}
	$currency = mankai_portal_admin_effective_display_currency( $currency );

	return $currency;
}

/**
 * When the payment was paid, as the modal shows it: paid_at in the site's date and time formats (parsed when it
 * can be), else the post's date.
 *
 * @param int $payment_id Payment post ID.
 * @return string|int|false
 */
function mankai_portal_admin_payment_detail_paid_display( $payment_id ) {
	$paid_raw     = sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_paid_at', true ) );
	$paid_display = '';
	if ( $paid_raw ) {
		$pdt = mankai_portal_parse_datetime_flexible( $paid_raw, false );
		if ( $pdt ) {
			$paid_display = mankai_portal_datetime_i18n( $pdt );
		} else {
			$paid_stamp   = (int) mysql2date( 'U', $paid_raw );
			$paid_display = $paid_stamp > 0 ? mankai_portal_client_date_wall( 'long', $paid_stamp ) . ' ' . mankai_portal_client_date_wall( 'time', $paid_stamp ) : '';
		}
	}
	if ( '' === $paid_display ) {
		$created_ts   = (int) get_post_timestamp( $payment_id );
		$paid_display = $created_ts > 0 ? mankai_portal_client_date( 'long', $created_ts ) . ' ' . mankai_portal_client_date( 'time', $created_ts ) : '';
	}

	return $paid_display;
}

/**
 * The client the modal names: the invoice account's client, "User #ID" when that user is gone, "Unassigned" when
 * the account has none, and '-' without an account.
 *
 * @param int $entity_id Invoice account ID, or 0.
 * @return string
 */
function mankai_portal_admin_payment_detail_client_name( $entity_id ) {
	$client_name = '-';
	if ( $entity_id ) {
		$cid = (int) get_post_meta( $entity_id, 'mankai_client_user_id', true );
		if ( $cid > 0 ) {
			$cu = get_user_by( 'id', $cid );
			/* translators: %d: user ID */
			$client_name = $cu ? (string) $cu->display_name : sprintf( __( 'User #%d', 'mankai-crm' ), $cid );
		} else {
			$client_name = __( 'Unassigned', 'mankai-crm' );
		}
	}

	return $client_name;
}

/**
 * The payment's source as the modal shows it: its invoice account, linked when the account has a detail page;
 * without an account, its category (planning fee, manual adjustment, image selections with their note, print
 * order, any other category as saved, else Other).
 *
 * @param int $payment_id Payment post ID.
 * @param int $entity_id  Invoice account ID, or 0.
 * @return string Escaped markup.
 */
function mankai_portal_admin_payment_detail_source_html( $payment_id, $entity_id ) {
	$source = mankai_portal_admin_payment_detail_source_parts( $payment_id, $entity_id );
	return '' !== $source['url'] ? '<a href="' . esc_url( $source['url'] ) . '">' . esc_html( $source['text'] ) . '</a>' : esc_html( $source['text'] );
}

/**
 * What mankai_portal_admin_payment_detail_source_html() prints, as data: the words, and the account's detail page
 * when the words are a link ('' when they are not).
 *
 * @param int $payment_id Payment post ID.
 * @param int $entity_id  Invoice account ID, or 0.
 * @return array{text:string,url:string}
 */
function mankai_portal_admin_payment_detail_source_parts( $payment_id, $entity_id ) {
	if ( $entity_id ) {
		$etitle     = get_the_title( $entity_id );
		$etitle     = is_string( $etitle ) && '' !== $etitle ? $etitle : __( '(No title)', 'mankai-crm' );
		$detail_url = function_exists( 'mankai_portal_get_admin_invoice_account_detail_url' )
			? (string) mankai_portal_get_admin_invoice_account_detail_url( $entity_id )
			: '';
		return array(
			'text' => $etitle,
			'url'  => $detail_url,
		);
	}
	$cat  = sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_payment_category', true ) );
	$text = __( 'Other', 'mankai-crm' );
	if ( 'planning_fee' === $cat ) {
		$text = __( 'Planning fee', 'mankai-crm' );
	} elseif ( 'manual_adjustment' === $cat ) {
		$text = __( 'Manual adjustment', 'mankai-crm' );
	} elseif ( 'selection_extras' === $cat ) {
		$note = mankai_gc_redact_codes_in_text( sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_payment_note', true ) ) );
		$text = $note ? $note : __( 'Additional image selections', 'mankai-crm' );
	} elseif ( 'print_order' === $cat ) {
		$text = __( 'Print order', 'mankai-crm' );
	} elseif ( $cat ) {
		$text = $cat;
	}
	return array(
		'text' => $text,
		'url'  => '',
	);
}
