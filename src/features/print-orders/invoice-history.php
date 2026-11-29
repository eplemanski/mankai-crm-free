<?php
/**
 * Print orders beside an invoice account's payment history (audit B2-13).
 *
 * A print order is a mankai_crm_payment post with payment_category = print_order.
 * The live unified-cart flow (mankai_portal_create_print_order_invoice() in
 * features/print-catalog/renderer.php) re-points each order's project_id at its
 * own print invoice with applies_to_project_balance = 1, so those orders are
 * ALREADY rows in that invoice's payment history. An order left on a session
 * with applies_to_project_balance = 0 (no print invoice was created: legacy
 * orders and the removed single-gallery checkout) is correctly kept out of the
 * balance, but the same flag also kept it out of the history built by
 * mankai_portal_get_invoice_entity_payment_history_rows(), so print money taken on
 * a job was visible only in the Print Shop.
 *
 * An order is returned here only when its flag holds a value other than '' or
 * '1'. That is exactly the set the balance ledger leaves out of paid-to-date
 * (mankai_portal_ledger_balance_flag_counts(): absent, '' and '1' count), and the
 * payment history lists exactly the counted set. So no payment is listed twice,
 * and nothing shown under 'not part of this balance' is counted in the balance.
 * Nothing here is totalled or fed to a ledger.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Print-order rows linked to an invoice entity and outside its balance.
 *
 * Same base scope as the payment history builder (published, completed,
 * project_id equal to the entity, client visibility filter) and the same
 * ordering (paid_at, newest first). The invoices workspace detail and the
 * session detail (features/sessions/view-focused-body.php) render these rows
 * too, so every screen shows the same orders with the same figures.
 *
 * @param int $entity_id Ledger entity ID (session or invoice post).
 * @param int $viewer_id 0 = staff (no client filter); else only that client's orders.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_get_invoice_entity_print_order_rows( $entity_id, $viewer_id = 0 ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id || ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) || ! function_exists( 'get_posts' ) ) {
		return array();
	}

	$ids = get_posts(
		array(
			'post_type'              => MANKAI_PORTAL_PAYMENT_CPT,
			'post_status'            => 'publish',
			'posts_per_page'         => 80,
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			// Narrow in SQL so the cap applies to real candidates; every rule is
			// re-checked in mankai_portal_invoice_print_order_rows_from_ids().
			'meta_query'             => array(
				array(
					'key'   => 'mankai_payment_category',
					'value' => 'print_order',
				),
				array(
					'key'   => 'mankai_project_id',
					'value' => (string) $entity_id,
				),
				array(
					'key'   => 'mankai_payment_status',
					'value' => 'completed',
				),
				array(
					'key'     => 'mankai_applies_to_project_balance',
					'value'   => array( '', '1' ),
					'compare' => 'NOT IN',
				),
			),
		)
	);

	return mankai_portal_invoice_print_order_rows_from_ids( (array) $ids, $entity_id, $viewer_id );
}

/**
 * Filter and shape candidate payment IDs into print-order display rows.
 *
 * Every scope rule is re-checked against post meta here, so the result does not
 * depend on how the candidate IDs were queried. Callers must pass IDs from a
 * publish-scoped query; pending orders are drafts with payment_status 'pending'
 * and are also rejected by the completed check below. A fully refunded order is
 * moved to payment_status 'refunded' (mankai_portal_sync_payment_status_after_refund())
 * and drops out here exactly as it drops out of the payment history.
 *
 * @param array<int, int|object> $ids       Candidate payment post IDs (or post objects).
 * @param int                    $entity_id Ledger entity ID.
 * @param int                    $viewer_id 0 = staff; else only that client's orders.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_invoice_print_order_rows_from_ids( array $ids, $entity_id, $viewer_id = 0 ) {
	$entity_id = absint( $entity_id );
	$viewer_id = absint( $viewer_id );
	if ( ! $entity_id ) {
		return array();
	}

	$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;

	$rows = array();
	$seen = array();
	foreach ( $ids as $raw ) {
		$pid = absint( ( is_object( $raw ) && isset( $raw->ID ) ) ? $raw->ID : $raw );
		if ( ! $pid || isset( $seen[ $pid ] ) ) {
			continue;
		}
		$seen[ $pid ] = true;

		if ( 'print_order' !== (string) get_post_meta( $pid, 'mankai_payment_category', true ) ) {
			continue;
		}
		if ( absint( get_post_meta( $pid, 'mankai_project_id', true ) ) !== $entity_id ) {
			continue;
		}
		if ( 'completed' !== (string) get_post_meta( $pid, 'mankai_payment_status', true ) ) {
			continue;
		}

		// Only orders the balance ledger leaves out; the payment history lists the rest.
		// get_post_meta() returns '' for an absent key, which counts, like '' and '1'.
		$applies = get_post_meta( $pid, 'mankai_applies_to_project_balance', true );
		$counts  = function_exists( 'mankai_portal_ledger_balance_flag_counts' )
			? mankai_portal_ledger_balance_flag_counts( $applies )
			: in_array( (string) $applies, array( '', '1' ), true );
		if ( $counts ) {
			continue;
		}

		if ( $viewer_id > 0 ) {
			$puid = (int) get_post_meta( $pid, 'mankai_client_user_id', true );
			if ( $puid && $puid !== $viewer_id ) {
				continue;
			}
		}

		// Same money readers as the payment history builder and the Print Shop
		// detail: net of gateway refunds, with the refunded part shown separately.
		$gross    = function_exists( 'mankai_portal_payment_get_ledger_gross_amount' )
			? (float) mankai_portal_payment_get_ledger_gross_amount( $pid )
			: ( function_exists( 'mankai_portal_to_float' ) ? (float) mankai_portal_to_float( get_post_meta( $pid, 'mankai_amount', true ) ) : (float) get_post_meta( $pid, 'mankai_amount', true ) );
		$amount   = function_exists( 'mankai_portal_payment_get_net_applied_amount' )
			? (float) mankai_portal_payment_get_net_applied_amount( $pid )
			: $gross;
		$refunded = round( max( 0.0, $gross - $amount ), 2 );
		if ( $refunded <= $tol ) {
			$refunded = 0.0;
		}

		// The order's own recorded currency, read through the one resolver every
		// other money reader uses. Its no-meta fallback is the literal 'USD'
		// ({@see mankai_portal_get_currency()}, 2026-09 multi-currency audit). This
		// used to hand-roll the fallback as the ENTITY's currency, then the live
		// site default - the pre-audit rule, and the one that silently re-priced a
		// legacy order at every read the moment the invoice or the site moved to
		// another currency, with no write anywhere.
		$currency = function_exists( 'mankai_portal_get_currency' )
			? strtoupper( (string) mankai_portal_get_currency( $pid ) )
			: strtoupper( sanitize_text_field( (string) get_post_meta( $pid, 'mankai_currency', true ) ) );
		if ( '' === $currency ) {
			$currency = 'USD';
		}

		$status = sanitize_key( (string) get_post_meta( $pid, 'mankai_print_order_status', true ) );
		if ( '' === $status ) {
			$status = 'paid';
		}
		$status_label = function_exists( 'mankai_get_print_order_status_label' )
			? (string) mankai_get_print_order_status_label( $status )
			: ucwords( str_replace( '_', ' ', $status ) );

		$method       = sanitize_text_field( (string) get_post_meta( $pid, 'mankai_payment_method', true ) );
		$method_label = '';
		if ( '' !== $method ) {
			$method_label = function_exists( 'mankai_portal_transaction_payment_method_label' )
				? (string) mankai_portal_transaction_payment_method_label( $method )
				: ucwords( str_replace( '_', ' ', $method ) );
		}

		$txn_id  = sanitize_text_field( (string) get_post_meta( $pid, 'mankai_gateway_transaction_id', true ) );
		$paid_at = sanitize_text_field( (string) get_post_meta( $pid, 'mankai_paid_at', true ) );

		$date_display = '';
		if ( '' !== $paid_at && function_exists( 'mysql2date' ) && function_exists( 'get_option' ) ) {
			$date_display = mankai_portal_client_date_wall( 'long', (int) mysql2date( 'U', $paid_at ) );
		} elseif ( function_exists( 'get_the_date' ) && function_exists( 'get_option' ) ) {
			$date_display = mankai_portal_client_date( 'long', (int) get_post_timestamp( $pid ) );
		}

		$rows[] = array(
			'payment_id'   => $pid,
			'amount'       => $amount,
			'gross'        => $gross,
			'refunded'     => $refunded,
			'currency'     => $currency,
			'status'       => $status,
			'status_label' => $status_label,
			'method'       => $method,
			'method_label' => $method_label,
			'txn_id'       => $txn_id,
			'paid_at'      => $paid_at,
			'date_display' => $date_display,
		);
	}

	// paid_at newest first, as the payment history builder orders; equal or
	// missing dates fall back to the newer post ID first.
	usort(
		$rows,
		static function ( $a, $b ) {
			$c = strcmp( (string) $b['paid_at'], (string) $a['paid_at'] );
			return 0 !== $c ? $c : ( (int) $b['payment_id'] <=> (int) $a['payment_id'] );
		}
	);

	return $rows;
}
