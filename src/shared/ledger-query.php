<?php
/**
 * The ledger's paid-to-date query, built for one session or invoice or for many at once.
 *
 * The ledger summary reader in shared/ledger.php asks for one record at a time. A list page that shows
 * every record's balance used to ask once per record; mankai_portal_ledger_prime_summaries() asks once for the whole
 * list and leaves each answer in that function's cache, so its numbers are exactly the ones it would have computed.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * 2026-09 multi-currency audit. This query had no currency column anywhere,
 * so a $1,000 payment and a £1,000 payment recorded against the same entity
 * both landed in one blended `paid_to_date` with nothing to say either had
 * been converted. Only payments denominated in the ENTITY's own currency now
 * count; the rest are reported separately in `currency_mismatch_count` so a
 * surface can warn. Under-counting is deliberate: a balance that visibly
 * still says "not fully paid" gets investigated, a silently blended number
 * does not.
 *
 * A payment with no `currency` meta of its own is legacy data, and legacy
 * data is USD ({@see mankai_portal_get_currency()}'s pinned fallback) - so a
 * blank matches a USD entity and is a mismatch on any other.
 * {@see mankai_portal_ledger_payment_currency_counts()} is the one PHP
 * statement of the predicate built below; keep the two in step.
 *
 * While mankai_portal_launch_usd_only() is on (the default) every entity and
 * every payment is USD, so the predicate matches everything and this is a
 * no-op: the mismatch branch only becomes reachable once the lock is lifted.
 */

/**
 * The prepared ledger query for the given sessions or invoices, all in one currency.
 *
 * One ID gives the plain query. Several give the same query for those IDs, with one row per ID (project_id).
 *
 * @param int[]  $project_ids      Session or invoice post IDs.
 * @param string $entity_currency  The currency those records are in.
 * @return string Prepared SQL.
 */
function mankai_portal_ledger_summary_sql( array $project_ids, $entity_currency ) {
	global $wpdb;

	$project_ids = array_values( array_map( 'absint', $project_ids ) );
	$many        = count( $project_ids ) > 1;
	$match       = $many ? 'mp.meta_value IN (' . implode( ',', array_fill( 0, count( $project_ids ), '%d' ) ) . ')' : 'mp.meta_value = %d';
	$select_id   = $many ? 'mp.meta_value AS project_id,' : '';
	$group       = $many ? ' GROUP BY mp.meta_value' : '';

	$meta_project  = 'mankai_project_id';
	$meta_amount   = 'mankai_amount';
	$meta_status   = 'mankai_payment_status';
	$meta_type     = 'mankai_payment_type';
	$meta_balance  = 'mankai_applies_to_project_balance';
	$meta_currency = 'mankai_currency';

	$payments_table = $wpdb->posts;
	$postmeta_table = $wpdb->postmeta;

	$entity_currency = strtoupper( trim( (string) $entity_currency ) );
	if ( '' === $entity_currency ) {
		$entity_currency = 'USD';
	}
	$cur_ok = ( 'USD' === $entity_currency )
		? "( mcur.meta_value IS NULL OR TRIM(mcur.meta_value) = '' OR UPPER(TRIM(mcur.meta_value)) = %s )"
		: '( mcur.meta_value IS NOT NULL AND UPPER(TRIM(mcur.meta_value)) = %s )';

	// Sum completed payments + count. Also count "installment-ish" payments.
	// NOTE: We only consider post_type mankai_crm_payment and post_status publish.
	// Rows with applies_to_project_balance = 0 are excluded from paid_to_date. Session retainers MUST use 1
	// so deposit and balance payments share one ledger: remaining = billable_total - paid_to_date.
	$refund_total_key  = defined( 'MANKAI_PORTAL_STRIPE_REFUND_TOTAL_META' ) ? MANKAI_PORTAL_STRIPE_REFUND_TOTAL_META : 'mankai_stripe_refund_total';
	$paypal_refund_key = defined( 'MANKAI_PORTAL_PAYPAL_REFUND_TOTAL_META' ) ? MANKAI_PORTAL_PAYPAL_REFUND_TOTAL_META : 'mankai_paypal_refund_total';

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- {$cur_ok} is one of the 2 literal predicates chosen above; its %s is bound below. The values come as one array_merge() list PHPCS cannot count: 43 placeholders, 43 values.
	$sql = $wpdb->prepare(
		"
	SELECT {$select_id}
		COALESCE(SUM(CASE WHEN ms.meta_value = 'completed' AND (mb.meta_value IS NULL OR mb.meta_value = '' OR mb.meta_value = '1') AND {$cur_ok} THEN CAST(ma.meta_value AS DECIMAL(18,2)) - COALESCE(CAST(mref.meta_value AS DECIMAL(18,2)), 0) - COALESCE(CAST(mrefp.meta_value AS DECIMAL(18,2)), 0) ELSE 0 END), 0) AS paid_to_date,
		COALESCE(SUM(CASE WHEN ms.meta_value = 'completed' AND (mb.meta_value IS NULL OR mb.meta_value = '' OR mb.meta_value = '1') AND {$cur_ok} THEN 1 ELSE 0 END), 0) AS count_completed,
		COALESCE(SUM(CASE WHEN ms.meta_value = 'completed' AND (mb.meta_value IS NULL OR mb.meta_value = '' OR mb.meta_value = '1') AND (mt.meta_value = 'installment' OR mt.meta_value = 'payoff' OR mt.meta_value = 'pay_in_full') AND NOT EXISTS (SELECT 1 FROM %i pcat WHERE pcat.post_id = p.ID AND pcat.meta_key = %s AND pcat.meta_value = %s) AND {$cur_ok} THEN 1 ELSE 0 END), 0) AS count_installments,
		COALESCE(SUM(CASE WHEN ms.meta_value = 'completed' AND mt.meta_value = 'deposit' AND {$cur_ok} THEN 1 ELSE 0 END), 0) AS count_deposit,
		COALESCE(SUM(CASE WHEN ms.meta_value = 'completed' AND (mb.meta_value IS NULL OR mb.meta_value = '' OR mb.meta_value = '1') AND NOT {$cur_ok} THEN 1 ELSE 0 END), 0) AS currency_mismatch_count
	FROM %i p
	INNER JOIN %i mp ON mp.post_id = p.ID AND mp.meta_key = %s AND {$match}
		AND mp.meta_id = (SELECT MAX(pm0.meta_id) FROM %i pm0 WHERE pm0.post_id = p.ID AND pm0.meta_key = %s)
	LEFT JOIN %i ma ON ma.post_id = p.ID AND ma.meta_key = %s
		AND ma.meta_id = (SELECT MAX(pm_a.meta_id) FROM %i pm_a WHERE pm_a.post_id = p.ID AND pm_a.meta_key = %s)
	LEFT JOIN %i ms ON ms.post_id = p.ID AND ms.meta_key = %s
		AND ms.meta_id = (SELECT MAX(pm_s.meta_id) FROM %i pm_s WHERE pm_s.post_id = p.ID AND pm_s.meta_key = %s)
	LEFT JOIN %i mt ON mt.post_id = p.ID AND mt.meta_key = %s
		AND mt.meta_id = (SELECT MAX(pm_t.meta_id) FROM %i pm_t WHERE pm_t.post_id = p.ID AND pm_t.meta_key = %s)
	LEFT JOIN %i mb ON mb.post_id = p.ID AND mb.meta_key = %s
		AND mb.meta_id = (SELECT MAX(pm_b.meta_id) FROM %i pm_b WHERE pm_b.post_id = p.ID AND pm_b.meta_key = %s)
	LEFT JOIN %i mref ON mref.post_id = p.ID AND mref.meta_key = %s
		AND mref.meta_id = (SELECT MAX(pm_r.meta_id) FROM %i pm_r WHERE pm_r.post_id = p.ID AND pm_r.meta_key = %s)
	LEFT JOIN %i mrefp ON mrefp.post_id = p.ID AND mrefp.meta_key = %s
		AND mrefp.meta_id = (SELECT MAX(pm_rp.meta_id) FROM %i pm_rp WHERE pm_rp.post_id = p.ID AND pm_rp.meta_key = %s)
	LEFT JOIN %i mcur ON mcur.post_id = p.ID AND mcur.meta_key = %s
		AND mcur.meta_id = (SELECT MAX(pm_cu.meta_id) FROM %i pm_cu WHERE pm_cu.post_id = p.ID AND pm_cu.meta_key = %s)
	WHERE p.post_type = %s AND p.post_status = 'publish'{$group}
	",
		array_merge(
			// SELECT-clause placeholders come first, in order: a currency per predicate, and the booked-retainer check's three.
			array( $entity_currency, $entity_currency, $postmeta_table, 'mankai_payment_category', 'retainer', $entity_currency, $entity_currency, $entity_currency ),
			// Then one array per FROM / JOIN clause, in order: each %i table name precedes that line's values.
			array( $payments_table ),
			array( $postmeta_table, $meta_project ),
			$project_ids,
			array( $postmeta_table, $meta_project ),
			array( $postmeta_table, $meta_amount, $postmeta_table, $meta_amount ),
			array( $postmeta_table, $meta_status, $postmeta_table, $meta_status ),
			array( $postmeta_table, $meta_type, $postmeta_table, $meta_type ),
			array( $postmeta_table, $meta_balance, $postmeta_table, $meta_balance ),
			array( $postmeta_table, $refund_total_key, $postmeta_table, $refund_total_key ),
			array( $postmeta_table, $paypal_refund_key, $postmeta_table, $paypal_refund_key ),
			array( $postmeta_table, $meta_currency, $postmeta_table, $meta_currency ),
			array( MANKAI_PORTAL_PAYMENT_CPT )
		)
	);
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

	return $sql;
}

/**
 * A ledger summary (what mankai_portal_get_ledger_summary() returns) from one row of the ledger query.
 *
 * @param array<string, mixed> $row A row from mankai_portal_ledger_summary_sql(), or an empty array for no payments.
 * @return array Paid amount, completed and installment counts, deposit flag, and currency mismatch count.
 */
function mankai_portal_ledger_summary_from_row( array $row ) {
	$paid_to_date       = isset( $row['paid_to_date'] ) ? (float) $row['paid_to_date'] : 0.0;
	$paid_to_date       = max( 0.0, $paid_to_date );
	$count_completed    = isset( $row['count_completed'] ) ? (int) $row['count_completed'] : 0;
	$count_installments = isset( $row['count_installments'] ) ? (int) $row['count_installments'] : 0;
	$count_deposit      = isset( $row['count_deposit'] ) ? (int) $row['count_deposit'] : 0;
	$count_mismatch     = isset( $row['currency_mismatch_count'] ) ? (int) $row['currency_mismatch_count'] : 0;

	return array(
		'paid_to_date'            => mankai_portal_round_money( $paid_to_date ),
		'count_completed'         => $count_completed,
		'count_installments'      => $count_installments,
		'has_deposit_payment'     => $count_deposit > 0,

		/*
		 * Additive (2026-09 multi-currency audit): completed payments that WOULD
		 * have counted toward this balance but are denominated in another
		 * currency, so they were left out of every figure above. Safe for any
		 * caller to ignore; a caller that wants to warn about a blended ledger
		 * reads it. NOT part of the balance contract - never add it to a total.
		 */
		'currency_mismatch_count' => max( 0, $count_mismatch ),
	);
}

/**
 * Work out the ledger summary of many sessions or invoices in one query per currency, and cache each.
 *
 * Afterwards mankai_portal_get_ledger_summary() answers for these IDs from memory with the same figures it would
 * have computed itself. Records billed by phase (milestones) are left to it, as it sums their invoices instead.
 *
 * @param int[] $ids Session or invoice post IDs about to be summed in a loop.
 * @return void
 */
function mankai_portal_ledger_prime_summaries( array $ids ) {
	if ( ! isset( $GLOBALS['mankai_portal_ledger_summary_cache'] ) || ! is_array( $GLOBALS['mankai_portal_ledger_summary_cache'] ) ) {
		$GLOBALS['mankai_portal_ledger_summary_cache'] = array();
	}

	global $wpdb;
	$by_currency = array();
	foreach ( array_unique( array_filter( array_map( 'absint', $ids ) ) ) as $id ) {
		if ( isset( $GLOBALS['mankai_portal_ledger_summary_cache'][ $id ] ) ) {
			continue;
		}
		if ( mankai_portal_project_entity_uses_milestone_billing( $id ) ) {
			continue;
		}
		$currency                   = strtoupper( trim( (string) mankai_portal_get_currency( $id ) ) );
		$by_currency[ $currency ][] = $id;
	}

	foreach ( $by_currency as $currency => $group ) {
		foreach ( array_chunk( $group, 200 ) as $chunk ) {
			if ( count( $chunk ) < 2 ) {
				continue; // One record is the plain query, which the ledger runs itself.
			}
			$sums = array();
			foreach ( (array) $wpdb->get_results( mankai_portal_ledger_summary_sql( $chunk, (string) $currency ), ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared in mankai_portal_ledger_summary_sql().
				$id = absint( $row['project_id'] );
				foreach ( array( 'paid_to_date', 'count_completed', 'count_installments', 'count_deposit', 'currency_mismatch_count' ) as $column ) {
					$sums[ $id ][ $column ] = ( $sums[ $id ][ $column ] ?? 0 ) + $row[ $column ];
				}
			}
			foreach ( $chunk as $id ) {
				$GLOBALS['mankai_portal_ledger_summary_cache'][ $id ] = mankai_portal_ledger_summary_from_row( $sums[ $id ] ?? array() );
			}
		}
	}
}
