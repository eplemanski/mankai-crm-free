<?php
/**
 * Invoice line items (Phase 1): structured charges on sessions and general invoices.
 *
 * Each line is a positive amount added to the billable total alongside `total_amount`
 * and the one-time finance charge (deposit+plan). Finance % still applies only to `total_amount`.
 *
 * Stored post meta key: MANKAI_PORTAL_INVOICE_LINE_ITEMS_META_KEY - array of rows, e.g.:
 * array(
 *   array( 'id' => 'appointment_fee', 'label' => 'Appointment fee', 'amount' => 50 ),
 *   array(
 *     'id' => 'print_8x10',
 *     'label' => '8×10 print',
 *     'amount' => 35,
 *     'group' => 'print_orders',
 *     'group_label' => 'Print orders',
 *   ),
 * )
 * Optional keys (portal UI Strategy A): `group` (slug, default `default`), `group_label` (section title for non-default groups).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether this post type may carry invoice line items.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function mankai_portal_invoice_line_items_post_is_supported( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return false;
	}
	$pt      = get_post_type( $post_id );
	$allowed = array( MANKAI_PORTAL_SESSION_CPT );
	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT ) {
		$allowed[] = MANKAI_PORTAL_INVOICE_CPT;
	}
	return in_array( $pt, $allowed, true );
}

/**
 * Normalize raw meta into a list of line items (positive amounts only).
 *
 * @param mixed $raw Post meta value (array or JSON string).
 * @return array<int, array{id:string,label:string,amount:float,source:string,group:string,group_label:string}>
 */
function mankai_portal_normalize_invoice_line_items_list( $raw ) {
	if ( empty( $raw ) ) {
		return array();
	}
	if ( is_string( $raw ) ) {
		$decoded = json_decode( $raw, true );
		$raw     = is_array( $decoded ) ? $decoded : array();
	}
	if ( ! is_array( $raw ) ) {
		return array();
	}

	$out = array();
	foreach ( $raw as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}

		$has_qty  = array_key_exists( 'qty', $row );
		$has_unit = array_key_exists( 'unit_price', $row );
		$qty      = 1.0;
		if ( $has_qty ) {
			$qty = mankai_portal_to_float( $row['qty'] );
		}

		if ( $has_qty || $has_unit ) {
			if ( $has_unit ) {
				$unit_price = mankai_portal_to_float( $row['unit_price'] );
			} else {
				$unit_price = isset( $row['amount'] ) ? mankai_portal_to_float( $row['amount'] ) : 0.0;
			}
			if ( $qty <= 0 || $unit_price <= 0 ) {
				continue;
			}
			$amount = $qty * $unit_price;
		} else {
			$amount = isset( $row['amount'] ) ? mankai_portal_to_float( $row['amount'] ) : 0.0;
			if ( $amount <= 0 ) {
				continue;
			}
			$qty        = 1.0;
			$unit_price = $amount;
		}

		$id    = isset( $row['id'] ) ? sanitize_key( (string) $row['id'] ) : '';
		$label = isset( $row['label'] ) ? sanitize_text_field( (string) $row['label'] ) : '';
		if ( '' === $label && isset( $row['description'] ) ) {
			$label = sanitize_text_field( (string) $row['description'] );
		}
		if ( '' === $label && isset( $row['product_name'] ) ) {
			$label = sanitize_text_field( (string) $row['product_name'] );
		}
		$source = isset( $row['source'] ) ? sanitize_key( (string) $row['source'] ) : '';
		$group  = isset( $row['group'] ) ? sanitize_key( (string) $row['group'] ) : '';
		if ( '' === $group ) {
			$group = 'default';
		}
		$group_label = isset( $row['group_label'] ) ? sanitize_text_field( (string) $row['group_label'] ) : '';
		$has_note    = array_key_exists( 'note', $row );
		$note        = isset( $row['note'] ) ? sanitize_textarea_field( (string) $row['note'] ) : '';
		$has_att     = array_key_exists( 'attachment_id', $row );
		$attach_id   = isset( $row['attachment_id'] ) ? absint( $row['attachment_id'] ) : 0;

		$built = array(
			'id'          => $id,
			'label'       => $label,
			'qty'         => round( (float) $qty, 4 ),
			'unit_price'  => mankai_portal_round_money( $unit_price ),
			'amount'      => mankai_portal_round_money( $amount ),
			'source'      => $source,
			'group'       => $group,
			'group_label' => $group_label,
			'taxable'     => 1,
		);
		if ( $has_note ) {
			$built['note'] = $note;
		}
		if ( $has_att ) {
			$built['attachment_id'] = $attach_id;
		}
		$out[] = $built;
	}

	return $out;
}

/**
 * Line item ids managed by appointment sync - do not overwrite from admin merge.
 *
 * @return string[]
 */
function mankai_portal_invoice_line_items_protected_line_ids() {
	$ids = array();
	if ( defined( 'MANKAI_PORTAL_APPOINTMENT_INVOICE_LINE_ID_SESSION' ) ) {
		$ids[] = MANKAI_PORTAL_APPOINTMENT_INVOICE_LINE_ID_SESSION;
	}
	/**
	 * Extra protected invoice line ids (third-party or custom sync).
	 *
	 * @param string[] $ids Stable line ids.
	 */
	return apply_filters( 'mankai_portal_invoice_line_items_protected_line_ids', $ids );
}

/**
 * Whether a line id is appointment-controlled (admin bulk edit must not replace the row).
 *
 * @param string $line_id Line id.
 * @return bool
 */
function mankai_portal_invoice_line_item_id_is_protected( $line_id ) {
	$line_id = sanitize_key( (string) $line_id );
	if ( '' === $line_id ) {
		return false;
	}
	return in_array( $line_id, mankai_portal_invoice_line_items_protected_line_ids(), true );
}

/**
 * Invoice line items for a session or general invoice (filtered).
 *
 * @param int $post_id Session or invoice post ID.
 * @return array<int, array{id:string,label:string,amount:float,source:string,group:string,group_label:string}>
 */
function mankai_portal_get_invoice_line_items( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! mankai_portal_invoice_line_items_post_is_supported( $post_id ) ) {
		return array();
	}

	$meta_key = defined( 'MANKAI_PORTAL_INVOICE_LINE_ITEMS_META_KEY' ) ? MANKAI_PORTAL_INVOICE_LINE_ITEMS_META_KEY : 'mankai_invoice_line_items';
	$raw      = get_post_meta( $post_id, $meta_key, true );
	$items    = mankai_portal_normalize_invoice_line_items_list( $raw );

	/**
	 * Filter normalized invoice line items before totals and display.
	 *
	 * @param array $items   Normalized rows.
	 * @param int   $post_id Session or invoice ID.
	 */
	return apply_filters( 'mankai_portal_invoice_line_items', $items, $post_id );
}

/**
 * Sum of invoice line item amounts (extras added to billable total).
 *
 * @param int $post_id Session or invoice post ID.
 * @return float
 */
function mankai_portal_sum_invoice_line_items( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return 0.0;
	}

	$sum = 0.0;
	foreach ( mankai_portal_get_invoice_line_items( $post_id ) as $row ) {
		$sum += isset( $row['amount'] ) ? (float) $row['amount'] : 0.0;
	}
	$sum = mankai_portal_round_money( $sum );

	/**
	 * Adjust the summed extras total (after line items are merged).
	 *
	 * @param float $sum     Summed positive line amounts.
	 * @param int   $post_id Session or invoice ID.
	 */
	$sum = (float) apply_filters( 'mankai_portal_invoice_line_items_extra_total', $sum, $post_id );

	if ( $sum < 0 ) {
		return 0.0;
	}

	return mankai_portal_round_money( $sum );
}

/**
 * Parts for portal invoice display (matches admin math: base + finance + line extras).
 *
 * @param int $post_id Session or invoice post ID.
 * @return array<string,mixed>|null
 */
function mankai_portal_get_invoice_breakdown_parts( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id || ! mankai_portal_invoice_line_items_post_is_supported( $post_id ) ) {
		return null;
	}

	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === get_post_type( $post_id ) ) {
		$fin          = (float) mankai_portal_calc_finance_charge_amount( $post_id );
		$items        = mankai_portal_get_invoice_line_items( $post_id );
		$extras       = mankai_portal_round_money( mankai_portal_sum_invoice_line_items( $post_id ) );
		$tax_ex       = (float) mankai_portal_get_entity_tax_total( $post_id );
		$tax_ex       = mankai_portal_round_money( $tax_ex );
		$bill         = (float) mankai_portal_get_billable_total_amount( $post_id );
		$bill         = mankai_portal_round_money( $bill );
		$tol          = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? MANKAI_PORTAL_TOLERANCE : 0.01;
		$has_detailed = ( $fin > $tol ) || ( $extras > $tol ) || ( $tax_ex > $tol ) || ! empty( $items );
		return array(
			'base_amount'            => 0.0,
			'finance_charge'         => mankai_portal_round_money( $fin ),
			'line_items'             => $items,
			'extras_subtotal'        => $extras,
			'extras_tax_total'       => $tax_ex,
			'sales_tax_label'        => mankai_portal_get_sales_tax_label(),
			'billable_total'         => $bill,
			'has_detailed_breakdown' => $has_detailed,
		);
	}

	$base   = (float) mankai_portal_get_total_amount( $post_id );
	$base   = mankai_portal_round_money( $base );
	$fin    = (float) mankai_portal_calc_finance_charge_amount( $post_id );
	$items  = mankai_portal_get_invoice_line_items( $post_id );
	$extras = mankai_portal_round_money( mankai_portal_sum_invoice_line_items( $post_id ) );
	$tax_ex = (float) mankai_portal_get_entity_tax_total( $post_id );
	$tax_ex = mankai_portal_round_money( $tax_ex );
	$bill   = (float) mankai_portal_get_billable_total_amount( $post_id );
	$bill   = mankai_portal_round_money( $bill );
	$coupon = mankai_portal_session_coupon_credit( $post_id );

	$tol          = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? MANKAI_PORTAL_TOLERANCE : 0.01;
	$has_detailed = ( $fin > $tol ) || ( $extras > $tol ) || ( $tax_ex > $tol ) || ( $coupon > $tol ) || ! empty( $items );

	return array(
		'base_amount'            => $base,
		'finance_charge'         => mankai_portal_round_money( $fin ),
		'line_items'             => $items,
		'extras_subtotal'        => $extras,
		'extras_tax_total'       => $tax_ex,
		'coupon_credit'          => mankai_portal_round_money( $coupon ),
		'coupon_label'           => $coupon > 0 ? mankai_portal_session_coupon_credit_label( $post_id ) : __( 'Coupon', 'mankai-crm' ),
		'sales_tax_label'        => mankai_portal_get_sales_tax_label(),
		'billable_total'         => $bill,
		'has_detailed_breakdown' => $has_detailed,
	);
}

/**
 * Strategy A (Phase 7): map form-driven invoice line `source` keys to the second named group on the portal breakdown.
 * Does not change amounts, billable totals, or payment allocation - labels/grouping only.
 *
 * @param array<int, array<string,mixed>> $items   Normalized line items.
 * @param int                             $post_id Session or invoice ID.
 * @return array<int, array<string,mixed>>
 */
function mankai_portal_invoice_line_items_assign_form_booking_group( $items, $post_id ) {
	if ( ! is_array( $items ) || empty( $items ) ) {
		return $items;
	}

	$sources = apply_filters(
		'mankai_portal_invoice_line_items_form_booking_sources',
		array(
			'booking_form',
			'jetformbuilder',
			'jet_form',
			'form_builder',
			'intake_form',
		),
		$post_id
	);
	$sources = array_map( 'sanitize_key', (array) $sources );
	$sources = array_filter( array_unique( $sources ) );

	$group_slug = defined( 'MANKAI_PORTAL_INVOICE_GROUP_FORM_BOOKING' )
		? (string) MANKAI_PORTAL_INVOICE_GROUP_FORM_BOOKING
		: 'form_booking';
	$group_slug = sanitize_key( apply_filters( 'mankai_portal_invoice_form_booking_group_slug', $group_slug, $post_id ) );
	if ( '' === $group_slug ) {
		$group_slug = 'form_booking';
	}

	$default_label = apply_filters(
		'mankai_portal_invoice_form_booking_group_label',
		__( 'Form & booking', 'mankai-crm' ),
		$post_id
	);

	foreach ( $items as $i => $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$src = isset( $row['source'] ) ? sanitize_key( (string) $row['source'] ) : '';
		if ( '' === $src || ! in_array( $src, $sources, true ) ) {
			continue;
		}

		$g = isset( $row['group'] ) ? sanitize_key( (string) $row['group'] ) : '';
		if ( '' === $g ) {
			$g = 'default';
		}
		if ( 'default' !== $g ) {
			continue;
		}

		$items[ $i ]['group']       = $group_slug;
		$items[ $i ]['group_label'] = isset( $row['group_label'] ) && '' !== (string) $row['group_label']
			? (string) $row['group_label']
			: (string) $default_label;
	}

	return $items;
}

/**
 * Published general (standalone) invoice posts assigned to a portal user.
 *
 * @param int                  $user_id WP user ID.
 * @param array<string, mixed> $args Optional. `posts_per_page` (int), `post_status` (string|string[]; default `publish`).
 * @return array<int, \WP_Post>
 */
function mankai_portal_get_general_invoices_for_user( $user_id, $args = array() ) {
	$user_id = absint( $user_id );
	if ( ! $user_id || ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || ! post_type_exists( MANKAI_PORTAL_INVOICE_CPT ) ) {
		return array();
	}

	$limit = isset( $args['posts_per_page'] ) ? max( 1, absint( $args['posts_per_page'] ) ) : 200;

	$post_status = isset( $args['post_status'] ) ? $args['post_status'] : 'publish';
	if ( ! is_array( $post_status ) ) {
		$post_status = array( $post_status );
	}
	$post_status = array_values( array_filter( array_map( 'sanitize_key', $post_status ) ) );
	if ( empty( $post_status ) ) {
		$post_status = array( 'publish' );
	}

	$q = new WP_Query(
		array(
			'post_type'              => MANKAI_PORTAL_INVOICE_CPT,
			'post_status'            => $post_status,
			'posts_per_page'         => $limit,
			'orderby'                => 'modified',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_query'             => array(
				array(
					'key'     => 'mankai_client_user_id',
					'value'   => $user_id,
					'type'    => 'NUMERIC',
					'compare' => '=',
				),
			),
		)
	);

	return is_array( $q->posts ) ? $q->posts : array();
}

/**
 * Compute billing status for a standalone invoice from ledger balance, payments, and due schedule.
 * Does not read canceled - caller must skip canceled invoices.
 *
 * Slugs: draft, paid, overdue, partial, open.
 *
 * @param int $invoice_id Invoice post ID.
 * @return string Status slug.
 */
function mankai_portal_compute_invoice_billing_status( $invoice_id ) {
	$invoice_id = absint( $invoice_id );
	if ( $invoice_id < 1 || ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || MANKAI_PORTAL_INVOICE_CPT !== get_post_type( $invoice_id ) ) {
		return '';
	}

	$pst = get_post_status( $invoice_id );
	if ( in_array( $pst, array( 'draft', 'pending', 'auto-draft', 'future' ), true ) ) {
		return 'draft';
	}

	$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$remaining = (float) mankai_portal_calc_remaining( $invoice_id );
	if ( $remaining <= $tol ) {
		return 'paid';
	}

	$paid = (float) mankai_portal_calc_paid_to_date( $invoice_id );

	// Overdue uses ledger + schedule; pass a neutral status so a stale "paid" meta cannot block detection.
	if ( mankai_portal_is_overdue( $invoice_id, 'open' ) ) {
		return 'overdue';
	}

	if ( $paid > $tol ) {
		return 'partial';
	}

	return 'open';
}

/**
 * Set `invoice_status` on a mankai_crm_invoice post from ledger (paid, partial, open, overdue, draft). Does not override canceled.
 *
 * @param int $invoice_id Invoice post ID.
 */
function mankai_portal_sync_cp_invoice_status_from_ledger( $invoice_id ) {
	$invoice_id = absint( $invoice_id );
	if ( $invoice_id < 1 || ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || MANKAI_PORTAL_INVOICE_CPT !== get_post_type( $invoice_id ) ) {
		return;
	}
	$cur = sanitize_key( (string) get_post_meta( $invoice_id, 'mankai_invoice_status', true ) );
	if ( in_array( $cur, array( 'canceled', 'cancelled' ), true ) ) {
		return;
	}
	$computed = mankai_portal_compute_invoice_billing_status( $invoice_id );
	if ( '' === $computed ) {
		return;
	}
	update_post_meta( $invoice_id, 'mankai_invoice_status', $computed );
}

/**
 * Badge label for a standalone invoice row on the client Invoices page (print, appointment, general, etc.).
 *
 * @param int $invoice_id Invoice post ID (mankai_crm_invoice).
 * @return string
 */
function mankai_portal_get_invoice_portal_list_kind_label( $invoice_id ) {
	$invoice_id = absint( $invoice_id );
	if ( $invoice_id < 1 ) {
		return __( 'Invoice', 'mankai-crm' );
	}
	$itype = sanitize_key( (string) get_post_meta( $invoice_id, 'mankai_invoice_type', true ) );
	if ( defined( 'MANKAI_PORTAL_INVOICE_TYPE_PRINT_ORDER' ) && MANKAI_PORTAL_INVOICE_TYPE_PRINT_ORDER === $itype ) {
		return __( 'Print order', 'mankai-crm' );
	}
	if ( defined( 'MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE' ) && MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE === $itype ) {
		return __( 'Session milestone', 'mankai-crm' );
	}
	$kind_key = defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_KIND_META_KEY' ) ? MANKAI_PORTAL_INVOICE_ACCOUNT_KIND_META_KEY : 'mankai_invoice_account_kind';
	$kind     = sanitize_key( (string) get_post_meta( $invoice_id, $kind_key, true ) );
	$appt     = defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_KIND_APPOINTMENT' ) ? MANKAI_PORTAL_INVOICE_ACCOUNT_KIND_APPOINTMENT : 'appointment';
	if ( $appt === $kind ) {
		return __( 'Appointment', 'mankai-crm' );
	}
	return __( 'General invoice', 'mankai-crm' );
}

add_filter( 'mankai_portal_invoice_line_items', 'mankai_portal_invoice_line_items_assign_form_booking_group', 15, 2 );

/**
 * Billing bucket of an invoice account: paid, current, overdue or inactive.
 *
 * Here, loaded on every request, because the clients list's standing and the milestone checks ask for it too:
 * in the lazily loaded invoices page they got nothing outside the invoices route.
 *
 * @param int $post_id Entity post ID.
 * @return string paid|current|overdue|inactive
 */
function mankai_portal_admin_invoice_account_billing_bucket( $post_id ) {
	$post_id   = absint( $post_id );
	$tol       = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? MANKAI_PORTAL_TOLERANCE : 0.01;
	$remaining = (float) mankai_portal_calc_remaining( $post_id );
	$status    = '';
	if ( function_exists( 'mankai_portal_admin_bookkeeping_status_meta_key_for_post' ) ) {
		$status = sanitize_key( (string) get_post_meta( $post_id, mankai_portal_admin_bookkeeping_status_meta_key_for_post( $post_id ), true ) );
	}
	if ( ! $status ) {
		if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === get_post_type( $post_id ) ) {
			$status = 'open';
		} else {
			$status = ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === get_post_type( $post_id ) ) ? 'booked' : 'active';
		}
	}
	$is_paid_off = ( $remaining <= $tol || 'paid' === $status );
	$is_active   = ! in_array( $status, array( 'paid', 'completed', 'canceled', 'cancelled', 'delivered' ), true );

	if ( $is_paid_off ) {
		return 'paid';
	}
	// Single source of truth: matches portal / bookkeeping overdue rules (pay-in-full, deposit, payment plan fee, installment dates).
	if ( mankai_portal_is_overdue( $post_id ) ) {
		return 'overdue';
	}
	if ( $is_active ) {
		return 'current';
	}
	return 'inactive';
}
