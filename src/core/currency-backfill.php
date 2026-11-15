<?php
/**
 * One-time `currency` meta backfill (2026-09 multi-currency readiness audit).
 *
 * The defect this repairs: {@see mankai_portal_get_currency()} used to fall back to
 * mankai_portal_get_default_currency() - read live from site settings - for any post
 * with no `currency` meta. A money-bearing record with no meta was therefore
 * priced in whatever the site default happened to be AT EVERY READ, so changing
 * the site default silently re-priced every legacy record with no write anywhere.
 *
 * That fallback is now the literal 'USD'. This module writes the SAME literal
 * onto the stored rows, so DB and code agree and the assumption is auditable
 * instead of implicit. 'USD' is the only safe value: every normal creation path
 * writes literal 'USD' while {@see mankai_portal_launch_usd_only()} is on (the
 * default since launch), so a row with no meta either predates the meta key or
 * came from an unusual path - never "whatever is configured right now".
 *
 * Shape follows {@see mankai_portal_rollup_backfill_step()} in core/rollups.php: a
 * bounded chunk per invocation, driven from the automation cron until there is
 * nothing left, then latched with an option flag the way
 * {@see mankai_backfill_system_page_meta_once()} latches its own. Idempotent
 * by construction - the candidate query only returns posts whose `currency` meta
 * is missing or blank, and the per-post writer re-checks before writing - so it
 * is safe to run repeatedly, and a no-op on a fresh install.
 *
 * Manual run (do this BEFORE flipping any currency-related flag):
 *   wp mankai currency-backfill [--dry-run] [--batch=<n>] [--force]
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Post meta key holding a record's ISO currency code. */
if ( ! defined( 'MANKAI_PORTAL_CURRENCY_META_KEY' ) ) {
	define( 'MANKAI_PORTAL_CURRENCY_META_KEY', 'mankai_currency' );
}

/** Option latched to '1' once no money-bearing post is missing `currency`. */
if ( ! defined( 'MANKAI_PORTAL_CURRENCY_BACKFILL_OPTION' ) ) {
	define( 'MANKAI_PORTAL_CURRENCY_BACKFILL_OPTION', 'mankai_portal_currency_backfill_v1' );
}

/**
 * Post types whose posts carry a money amount, and therefore a currency.
 *
 * Every one of these registers a `currency` meta key (see
 * MANKAI_SESSION_META_KEYS, MANKAI_INVOICE_META_KEYS and MANKAI_PAYMENT_META_KEYS in
 * core/constants.php; quotes write it in features/quotes/domain.php). Expenses
 * are included because they are money rows on the same ledger surfaces, so a
 * pinned 'USD' is correct for them too even though they read the site default
 * today. Constants are resolved at call time, not include time, because the
 * quotes feature loads after core/.
 *
 * @return string[]
 */
function mankai_portal_currency_backfill_post_types() {
	$types = array(
		defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session',
		defined( 'MANKAI_PORTAL_INVOICE_CPT' ) ? MANKAI_PORTAL_INVOICE_CPT : 'mankai_crm_invoice',
		defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ? MANKAI_PORTAL_PAYMENT_CPT : 'mankai_crm_payment',
		defined( 'MANKAI_PORTAL_EXPENSE_CPT' ) ? MANKAI_PORTAL_EXPENSE_CPT : 'mankai_crm_expense',
		defined( 'MANKAI_QUOTE_CPT' ) ? MANKAI_QUOTE_CPT : 'mankai_crm_quote',
	);

	$out = array();
	foreach ( $types as $type ) {
		$type = trim( (string) $type );
		if ( '' !== $type && ! in_array( $type, $out, true ) ) {
			$out[] = $type;
		}
	}
	return $out;
}

/**
 * Whether the backfill has already reported nothing left to do.
 *
 * @return bool
 */
function mankai_portal_currency_backfill_is_complete() {
	return '1' === (string) get_option( MANKAI_PORTAL_CURRENCY_BACKFILL_OPTION, '' );
}

/**
 * SQL fragment + args selecting money-bearing posts with no usable currency.
 *
 * A post counts as missing when it has no `currency` meta row at all OR every
 * row it has is blank - {@see mankai_portal_get_currency()} treats both the same, so
 * the backfill must too. NOT EXISTS (rather than a LEFT JOIN) keeps it to one
 * row per post even when a post carries duplicate meta rows.
 *
 * @return array{where:string,args:array<int,string>}
 */
function mankai_portal_currency_backfill_candidate_clause() {
	global $wpdb;

	$types        = mankai_portal_currency_backfill_post_types();
	$placeholders = implode( ', ', array_fill( 0, count( $types ), '%s' ) );

	$where = "p.post_type IN ({$placeholders})
		 AND p.post_status NOT IN ('auto-draft', 'inherit')
		 AND NOT EXISTS (
			SELECT 1 FROM {$wpdb->postmeta} m
			WHERE m.post_id = p.ID AND m.meta_key = %s AND TRIM(m.meta_value) <> ''
		 )";

	$args   = array_values( $types );
	$args[] = MANKAI_PORTAL_CURRENCY_META_KEY;

	return array(
		'where' => $where,
		'args'  => $args,
	);
}

/**
 * Money-bearing posts still missing a currency (single COUNT).
 *
 * @return int
 */
function mankai_portal_currency_backfill_missing_count() {
	global $wpdb;

	$clause = mankai_portal_currency_backfill_candidate_clause();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(p.ID) FROM {$wpdb->posts} p WHERE {$clause['where']}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- fixed SQL from mankai_portal_currency_backfill_candidate_clause(); its placeholders are made there and bound from $clause['args'], which the sniff cannot follow.
			$clause['args']
		)
	);
}

/**
 * Next bounded page of post IDs still missing a currency.
 *
 * @param int $limit Chunk size.
 * @return int[]
 */
function mankai_portal_currency_backfill_candidate_ids( $limit = 200 ) {
	global $wpdb;

	$limit  = max( 1, min( 1000, (int) $limit ) );
	$clause = mankai_portal_currency_backfill_candidate_clause();
	$args   = $clause['args'];
	$args[] = $limit;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p WHERE {$clause['where']} ORDER BY p.ID ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed SQL from mankai_portal_currency_backfill_candidate_clause(); its values are placeholders bound from $args.
			$args
		)
	);

	return array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
}

/**
 * Pin one post's currency to 'USD' when, and only when, it has none.
 *
 * Deliberately NOT mankai_portal_get_default_currency(): that is the live site
 * setting, and stamping it would bake today's configuration into yesterday's
 * money. The literal matches {@see mankai_portal_get_currency()}'s fallback exactly,
 * so this migration can never change what any record is worth - it only makes
 * the existing answer durable.
 *
 * @param int $post_id Money-bearing post ID.
 * @return bool True when this call wrote the meta.
 */
function mankai_portal_currency_backfill_post( $post_id ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 ) {
		return false;
	}

	if ( ! in_array( (string) get_post_type( $post_id ), mankai_portal_currency_backfill_post_types(), true ) ) {
		return false;
	}

	$existing = get_post_meta( $post_id, MANKAI_PORTAL_CURRENCY_META_KEY, true );
	$existing = is_scalar( $existing ) ? trim( (string) $existing ) : '';
	if ( '' !== $existing ) {
		// Already denominated. A stored currency is never rewritten.
		return false;
	}

	return (bool) update_post_meta( $post_id, MANKAI_PORTAL_CURRENCY_META_KEY, 'USD' );
}

/**
 * Backfill one bounded chunk. Never touches more than $limit posts per call.
 *
 * @param int $limit Chunk size.
 * @return array{examined:int,written:int}
 */
function mankai_portal_currency_backfill_step( $limit = 200 ) {
	$limit = (int) apply_filters( 'mankai_portal_currency_backfill_chunk', $limit );
	$limit = max( 1, min( 1000, $limit ) );

	$ids     = mankai_portal_currency_backfill_candidate_ids( $limit );
	$written = 0;
	foreach ( $ids as $id ) {
		if ( mankai_portal_currency_backfill_post( $id ) ) {
			++$written;
		}
	}

	return array(
		'examined' => count( $ids ),
		'written'  => $written,
	);
}

/**
 * Automation cron: one chunk per tick until nothing is left, then latch.
 */
function mankai_portal_currency_backfill_cron_step() {
	if ( mankai_portal_currency_backfill_is_complete() ) {
		return;
	}

	$step = mankai_portal_currency_backfill_step();
	if ( (int) $step['examined'] < 1 ) {
		// Nothing left (including a fresh install with no money posts at all).
		update_option( MANKAI_PORTAL_CURRENCY_BACKFILL_OPTION, '1', false );
	}
}
add_action( 'mankai_portal_automation_cron', 'mankai_portal_currency_backfill_cron_step', 45 );

/**
 * Run the backfill to completion (manual / CLI entry point).
 *
 * @param array $args { Options for the backfill run.
 *     @type bool $dry_run Report the outstanding count only; write nothing.
 *     @type int  $batch   Chunk size per iteration (default 200).
 *     @type bool $force   Re-run even when the completion flag is already set.
 * }
 * @return array{examined:int,written:int,would_write:int,remaining:int,batches:int,dry_run:bool,skipped:bool}
 */
function mankai_portal_currency_backfill_run( $args = array() ) {
	$args    = is_array( $args ) ? $args : array();
	$dry_run = ! empty( $args['dry_run'] );
	$force   = ! empty( $args['force'] );
	$batch   = isset( $args['batch'] ) ? absint( $args['batch'] ) : 200;
	$batch   = max( 1, min( 1000, $batch ) );

	$out = array(
		'examined'    => 0,
		'written'     => 0,
		'would_write' => 0,
		'remaining'   => 0,
		'batches'     => 0,
		'dry_run'     => $dry_run,
		'skipped'     => false,
	);

	if ( $dry_run ) {
		$out['would_write'] = mankai_portal_currency_backfill_missing_count();
		$out['remaining']   = $out['would_write'];
		return $out;
	}

	// The flag exists so the cron stops working forever; a deliberate manual run
	// (the point of this entry point) re-checks the database regardless, but an
	// automated caller can opt out by not passing force.
	if ( ! $force && mankai_portal_currency_backfill_is_complete() ) {
		$out['skipped']   = true;
		$out['remaining'] = 0;
		return $out;
	}

	$guard = 0;
	do {
		$step             = mankai_portal_currency_backfill_step( $batch );
		$out['examined'] += (int) $step['examined'];
		$out['written']  += (int) $step['written'];
		++$out['batches'];
		++$guard;
		// Stop on no progress rather than re-selecting the same rows forever.
	} while ( (int) $step['examined'] > 0 && (int) $step['written'] > 0 && $guard < 10000 );

	$out['remaining'] = mankai_portal_currency_backfill_missing_count();
	if ( 0 === (int) $out['remaining'] ) {
		update_option( MANKAI_PORTAL_CURRENCY_BACKFILL_OPTION, '1', false );
	}

	return $out;
}

if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
	/**
	 * Pin `currency` = USD on every money-bearing post that has none.
	 *
	 * Run this BEFORE changing the site currency or lifting
	 * MANKAI_PORTAL_LAUNCH_USD_ONLY: afterwards, legacy rows with no meta are
	 * indistinguishable from rows genuinely in the new currency.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Report how many posts would be written; change nothing.
	 *
	 * [--batch=<n>]
	 * : Posts per chunk (1-1000, default 200).
	 *
	 * [--force]
	 * : Run even when the completion flag is already set.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mankai currency-backfill --dry-run
	 *     wp mankai currency-backfill --batch=500
	 */
	$mankai_portal_cli_currency_backfill = function ( $args, $assoc_args ) {
		$result = mankai_portal_currency_backfill_run(
			array(
				'dry_run' => ! empty( $assoc_args['dry-run'] ),
				'force'   => ! empty( $assoc_args['force'] ),
				'batch'   => isset( $assoc_args['batch'] ) ? absint( $assoc_args['batch'] ) : 200,
			)
		);

		if ( ! empty( $result['dry_run'] ) ) {
			WP_CLI::success( sprintf( 'Dry run: %d post(s) would get currency=USD.', (int) $result['would_write'] ) );
			return;
		}
		if ( ! empty( $result['skipped'] ) ) {
			WP_CLI::success( 'Currency backfill already completed; nothing to do (use --force to re-check).' );
			return;
		}

		WP_CLI::line( 'result: ' . wp_json_encode( $result ) );
		if ( (int) $result['remaining'] > 0 ) {
			WP_CLI::warning( sprintf( '%d post(s) still have no currency; safe to re-run.', (int) $result['remaining'] ) );
			return;
		}
		WP_CLI::success( sprintf( 'Currency backfill complete (%d post(s) written).', (int) $result['written'] ) );
	};
	WP_CLI::add_command( 'mankai currency-backfill', $mankai_portal_cli_currency_backfill );
}
