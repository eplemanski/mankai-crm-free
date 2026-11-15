<?php
/**
 * Materialized financial rollups (PERF-002).
 *
 * The dashboard's landing-page KPIs previously walked EVERY session
 * and ran per-entity ledger math (posts_per_page = -1 + O(n) PHP) on every
 * load. This module materializes each entity's billable total / paid-to-date
 * into indexed post meta:
 *
 *   _mankai_fin_total  — billable total (snapshot/milestone aware)
 *   _mankai_fin_paid   — paid to date (ledger summary)
 *   _mankai_fin_due    — max(0, total - paid)
 *   _mankai_fin_synced — last recompute timestamp
 *
 * Rollups are:
 *   - updated synchronously on the writes that change them (payment recorded,
 *     entity saved, status changed),
 *   - backfilled in bounded chunks from the automation cron,
 *   - aggregated by single indexed SQL SUM/COUNT queries on the dashboard,
 *   - invalidated together with the dashboard KPI transient.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Drop the cached dashboard KPI payload (legacy mode keys and module keys).
 */
function mankai_portal_kpi_cache_invalidate() {
	// The Overview's To do card keeps what is past due the same way.
	if ( function_exists( 'mankai_dashboard_overview_todo_cache_clear' ) ) {
		mankai_dashboard_overview_todo_cache_clear();
	}
	delete_transient( 'mankai_portal_kpi_v1_photo' );
	delete_transient( 'mankai_portal_kpi_v1_dev' );
	foreach ( array( 's0p0', 's1p0', 's0p1', 's1p1' ) as $suffix ) {
		delete_transient( 'mankai_portal_kpi_v2_' . $suffix );
		delete_transient( 'mankai_portal_kpi_v3_' . $suffix );
	}
}

/**
 * Recompute and store the financial rollup meta for one entity.
 *
 * @param int $entity_id Session post ID.
 * @return array{total:float,paid:float,due:float}|null Null when not applicable.
 */
function mankai_portal_rollup_update_entity( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return null;
	}

	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	if ( get_post_type( $entity_id ) !== $session_cpt ) {
		return null;
	}

	$total = function_exists( 'mankai_portal_get_billable_total_amount' )
		? (float) mankai_portal_get_billable_total_amount( $entity_id )
		: (float) get_post_meta( $entity_id, 'mankai_total_amount', true );
	$paid  = function_exists( 'mankai_portal_calc_paid_to_date' )
		? (float) mankai_portal_calc_paid_to_date( $entity_id )
		: 0.0;
	$due   = max( 0.0, $total - $paid );

	update_post_meta( $entity_id, '_mankai_fin_total', (string) round( $total, 2 ) );
	update_post_meta( $entity_id, '_mankai_fin_paid', (string) round( $paid, 2 ) );
	update_post_meta( $entity_id, '_mankai_fin_due', (string) round( $due, 2 ) );
	update_post_meta( $entity_id, '_mankai_fin_synced', (string) time() );

	mankai_portal_kpi_cache_invalidate();

	return array(
		'total' => $total,
		'paid'  => $paid,
		'due'   => $due,
	);
}

/**
 * Payment recorded → refresh the paid entity's rollup.
 *
 * @param int $payment_id Payment post ID (unused).
 * @param int $entity_id  Entity the payment applies to.
 */
function mankai_portal_rollup_on_payment_recorded( $payment_id, $entity_id = 0 ) {
	unset( $payment_id );
	mankai_portal_rollup_update_entity( absint( $entity_id ) );
}
add_action( 'mankai_portal_payment_recorded', 'mankai_portal_rollup_on_payment_recorded', 30, 2 );

/**
 * Entity saved / status changed → refresh its rollup.
 *
 * @param int $entity_id Entity post ID.
 */
function mankai_portal_rollup_on_entity_changed( $entity_id ) {
	mankai_portal_rollup_update_entity( absint( $entity_id ) );
}
add_action( 'mankai_portal_session_status_changed', 'mankai_portal_rollup_on_entity_changed', 30 );
// A new session's price, coupon and payments are written after its post is inserted, which is when the first rollup is worked out: refresh it once the creating code announces the session (staff create, quote acceptance, calendar).
add_action( 'mankai_portal_session_created', 'mankai_portal_rollup_on_entity_changed', 100 );

add_action(
	'init',
	function () {
		$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
		// Recompute after any full save of the entity (meta already written).
		add_action( 'save_post_' . $session_cpt, 'mankai_portal_rollup_on_entity_changed', 99 );
	},
	25
);

/**
 * Backfill one bounded chunk of missing rollups. Called from the automation
 * cron until coverage is complete; never runs more than $limit ledger
 * computations per invocation.
 *
 * @param int $limit Chunk size.
 * @return int Entities processed.
 */
function mankai_portal_rollup_backfill_step( $limit = 100 ) {
	global $wpdb;

	$limit = max( 1, min( 500, (int) apply_filters( 'mankai_portal_rollup_backfill_chunk', $limit ) ) );

	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';

	$ids = $wpdb->get_col(
		$wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT p.ID
		 FROM {$wpdb->posts} p
		 LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_mankai_fin_total'
		 WHERE p.post_type = %s AND p.post_status = 'publish' AND m.meta_id IS NULL
		 ORDER BY p.ID ASC
		 LIMIT %d",
			$session_cpt,
			$limit
		)
	);

	foreach ( (array) $ids as $id ) {
		mankai_portal_rollup_update_entity( (int) $id );
	}

	return count( (array) $ids );
}
add_action( 'mankai_portal_automation_cron', 'mankai_portal_rollup_backfill_step', 40 );

/**
 * Currency an aggregate is HEADLINED in: the site's own Currency setting.
 *
 * This is a display choice, not a property of the stored rows — which is why it
 * is a separate function from mankai_portal_rollup_row_fallback_currency() below.
 *
 * @return string Uppercase ISO code.
 */
function mankai_portal_rollup_default_currency() {
	$code = function_exists( 'mankai_portal_get_default_currency' )
		? (string) mankai_portal_get_default_currency()
		: 'USD';
	$code = strtoupper( trim( $code ) );
	return '' !== $code ? $code : 'USD';
}

/**
 * Currency bucket a money row with no `currency` meta of its own belongs to.
 *
 * Deliberately NOT the site default. {@see mankai_portal_get_currency()} in
 * src/shared/ledger.php pins a meta-less record to the literal 'USD', and
 * src/core/currency-backfill.php writes that same literal onto the stored rows,
 * precisely so that changing the site's Currency setting cannot silently
 * re-price legacy history. The rollups have to group on the same fallback or the
 * dashboard would bucket a legacy row differently from every other surface that
 * reads it. (Under mankai_portal_launch_usd_only() — the default — the site currency
 * is USD too, so the two coincide on every install today.)
 *
 * @return string Uppercase ISO code.
 */
function mankai_portal_rollup_row_fallback_currency() {
	return 'USD';
}
