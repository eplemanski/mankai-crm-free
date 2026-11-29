<?php
/**
 * What one row of the payment records list shows, as data: the browser-drawn Payment records screen
 * (src/app/resources/payment-records.php) prints each payment from it.
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What one payment's row shows: its client, the paid date (else the post date), the display currency, the source
 * (its invoice account and the account's kind), the sales tax, the status and the method with its icon.
 *
 * @param int $pay_id Payment post ID.
 * @return array<string, mixed> cid, cname, date_txt, cur, src_cell (escaped markup) with its parts src_title and
 *                              src_meta, sales_tax_amt, pst_raw, pst_disp, mth_disp and mth_icon (fixed SVG markup).
 */
function mankai_portal_admin_payment_records_row_data( $pay_id ) {
	$eid = absint( get_post_meta( $pay_id, 'mankai_project_id', true ) );
	$cid = $eid ? (int) get_post_meta( $eid, 'mankai_client_user_id', true ) : 0;
	$cu  = $cid > 0 ? get_user_by( 'id', $cid ) : null;
	/* translators: %d: user ID */
	$cname = $cu ? (string) $cu->display_name : ( $cid > 0 ? sprintf( __( 'User #%d', 'mankai-crm' ), $cid ) : __( '-', 'mankai-crm' ) );

	$paid_raw = sanitize_text_field( (string) get_post_meta( $pay_id, 'mankai_paid_at', true ) );
	$date_txt = '';
	if ( $paid_raw ) {
		$pdt = mankai_portal_parse_datetime_flexible( $paid_raw, false );
		if ( $pdt ) {
			$date_txt = mankai_portal_date_i18n( $pdt ); // The studio's day, not UTC's (a late-evening payment showed the next day).
		}
	}
	if ( '' === $date_txt ) {
		$date_txt = mankai_portal_client_date( 'long', (int) get_post_timestamp( $pay_id ) );
	}

	$cur = mankai_portal_get_default_currency();
	if ( $eid ) {
		$cur = mankai_portal_get_currency( $eid ) ? mankai_portal_get_currency( $eid ) : mankai_portal_get_default_currency();
	}
	$pcur = strtoupper( sanitize_text_field( (string) get_post_meta( $pay_id, 'mankai_currency', true ) ) );
	if ( $pcur ) {
		$cur = $pcur;
	}
	$cur = mankai_portal_admin_effective_display_currency( $cur );

	$src_lbl   = ( $eid && function_exists( 'mankai_portal_admin_bookkeeping_invoice_entity_label' ) )
		? mankai_portal_admin_bookkeeping_invoice_entity_label( $eid )
		: '-';
	$etitle    = $eid ? get_the_title( $eid ) : '';
	$src_title = $etitle ? $etitle : $src_lbl;
	$src_meta  = $etitle && $src_lbl && '-' !== $src_lbl ? $src_lbl : '';
	$src_cell  = '<span class="cp-pr-source-title">' . esc_html( $src_title ) . '</span>'
		. ( '' !== $src_meta ? '<span class="cp-pr-source-meta">' . esc_html( $src_meta ) . '</span>' : '' );

	$sales_tax_amt = (float) mankai_portal_payment_get_allocated_sales_tax_amount( $pay_id );

	$pst_raw  = mankai_portal_payment_get_effective_status( $pay_id );
	$pst_disp = $pst_raw ? mankai_portal_admin_finance_pr_payment_status_label( $pst_raw ) : '-';
	$mth      = sanitize_text_field( (string) get_post_meta( $pay_id, 'mankai_payment_method', true ) );
	$mth_disp = $mth ? mankai_portal_admin_finance_pr_payment_method_label( $mth ) : '-';
	$mth_icon = $mth ? mankai_portal_admin_finance_pr_payment_method_icon_html( $mth ) : '';

	return array(
		'cid'           => $cid,
		'cname'         => $cname,
		'date_txt'      => $date_txt,
		'cur'           => $cur,
		'src_cell'      => $src_cell,
		'src_title'     => $src_title,
		'src_meta'      => $src_meta,
		'sales_tax_amt' => $sales_tax_amt,
		'pst_raw'       => $pst_raw,
		'pst_disp'      => $pst_disp,
		'mth_disp'      => $mth_disp,
		'mth_icon'      => $mth_icon,
	);
}
