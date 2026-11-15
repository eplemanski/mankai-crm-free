<?php
/**
 * Invoices workspace - data layer.
 *
 * Snapshot-based list source for the Invoices workspace. One cached scan of
 * all billable accounts (standalone mankai_crm_invoice + session ledger
 * accounts, matching the classic hub scope) powers navigator counts, the
 * money-pipeline views, status/attention filters, search, row rendering, and
 * group labels. Paid / balance / overdue are ledger-derived, so the snapshot
 * primes the shared ledger cache with one grouped SQL pass instead of
 * per-record aggregate queries.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/list-labels.php';

if ( ! defined( 'MANKAI_WS_INVOICES_SNAPSHOT_KEY' ) ) {
	define( 'MANKAI_WS_INVOICES_SNAPSHOT_KEY', 'mankai_ws_invoices_snapshot' );
}

/**
 * Days an open invoice may sit with no activity before it counts as "gone quiet".
 *
 * @return int
 */
function mankai_workspace_invoices_stale_days() {
	return 14;
}

/**
 * Drop the cached invoices snapshot (called from mankai_workspace_invalidate_counts).
 */
function mankai_workspace_invoices_invalidate_snapshot() {
	delete_transient( MANKAI_WS_INVOICES_SNAPSHOT_KEY );
	$GLOBALS['mankai_ws_invoices_snapshot'] = null;
	// The Overview's To do card keeps its Payments past due from this snapshot for ten minutes.
	if ( function_exists( 'mankai_dashboard_overview_todo_cache_clear' ) ) {
		mankai_dashboard_overview_todo_cache_clear();
	}
}

/**
 * All billable-account post IDs in hub scope: standalone invoices (incl.
 * drafts) plus session ledger accounts. The system accounts are not invoices and are left out: the
 * General / Overhead account that expenses not tied to a client hang on (src/features/expenses/domain.php), which
 * every site makes on its first visit to wp-admin and which would otherwise show as a paid $0 invoice.
 *
 * @return array<int,WP_Post>
 */
function mankai_workspace_invoices_account_posts() {
	$posts = array();

	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && post_type_exists( MANKAI_PORTAL_INVOICE_CPT ) ) {
		$args = array(
			'post_type'      => MANKAI_PORTAL_INVOICE_CPT,
			'post_status'    => array( 'publish', 'draft', 'pending' ),
			'posts_per_page' => -1,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		);
		if ( defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_SYSTEM_META_KEY' ) ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one pass per snapshot (cached for a minute); only system accounts carry this key.
				array(
					'key'     => MANKAI_PORTAL_INVOICE_ACCOUNT_SYSTEM_META_KEY,
					'compare' => 'NOT EXISTS',
				),
			);
		}
		$posts = get_posts( $args );
	}

	$job_types = function_exists( 'mankai_portal_admin_bookkeeping_invoice_post_types' )
		? mankai_portal_admin_bookkeeping_invoice_post_types()
		: array();
	if ( ! empty( $job_types ) ) {
		$jobs  = get_posts(
			array(
				'post_type'      => $job_types,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
		$posts = array_merge( $posts, $jobs );
	}

	return $posts;
}

/**
 * Refund totals per entity (Stripe + PayPal refund meta on completed payments),
 * one grouped query for the whole account set.
 *
 * @param array<int> $ids Account post IDs.
 * @return array<int,float> entity_id => refunded total.
 */
function mankai_workspace_invoices_refund_totals( array $ids ) {
	$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
	if ( empty( $ids ) || ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return array();
	}

	global $wpdb;
	$refund_total_key  = defined( 'MANKAI_PORTAL_STRIPE_REFUND_TOTAL_META' ) ? MANKAI_PORTAL_STRIPE_REFUND_TOTAL_META : 'mankai_stripe_refund_total';
	$paypal_refund_key = defined( 'MANKAI_PORTAL_PAYPAL_REFUND_TOTAL_META' ) ? MANKAI_PORTAL_PAYPAL_REFUND_TOTAL_META : 'mankai_paypal_refund_total';
	$in                = implode( ',', $ids );

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is absint()-sanitized.
	$sql = $wpdb->prepare(
		"
		SELECT mp.meta_value AS entity_id,
			COALESCE(SUM(COALESCE(CAST(mref.meta_value AS DECIMAL(18,2)), 0) + COALESCE(CAST(mrefp.meta_value AS DECIMAL(18,2)), 0)), 0) AS refunded
		FROM {$wpdb->posts} p
		INNER JOIN {$wpdb->postmeta} mp ON mp.post_id = p.ID AND mp.meta_key = 'mankai_project_id' AND mp.meta_value IN ({$in})
		LEFT JOIN {$wpdb->postmeta} mref ON mref.post_id = p.ID AND mref.meta_key = %s
		LEFT JOIN {$wpdb->postmeta} mrefp ON mrefp.post_id = p.ID AND mrefp.meta_key = %s
		WHERE p.post_type = %s AND p.post_status = 'publish'
		GROUP BY mp.meta_value
		",
		$refund_total_key,
		$paypal_refund_key,
		MANKAI_PORTAL_PAYMENT_CPT
	);
	// phpcs:enable

	$out = array();
	foreach ( (array) $wpdb->get_results( $sql, ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql prepared above.
		$val = (float) $row['refunded'];
		if ( $val > 0 ) {
			$out[ absint( $row['entity_id'] ) ] = mankai_portal_round_money( $val );
		}
	}
	return $out;
}

/**
 * Latest counted payment per account, one grouped query for the whole set.
 *
 * Same payments and date as mankai_portal_get_invoice_entity_payment_history_rows()
 * (completed, counted toward the balance; paid_at, else the payment's post
 * date), so a row's "Paid Oct 2" matches the newest payment in the pane.
 *
 * @param array<int> $ids Account post IDs.
 * @return array<int,int> entity_id => Unix timestamp.
 */
function mankai_workspace_invoices_last_paid_times( array $ids ) {
	$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
	if ( empty( $ids ) || ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return array();
	}

	global $wpdb;
	$in = implode( ',', $ids );

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is absint()-sanitized.
	$sql = $wpdb->prepare(
		"
		SELECT mp.meta_value AS entity_id, MAX(COALESCE(NULLIF(mpa.meta_value, ''), p.post_date)) AS paid_at
		FROM {$wpdb->posts} p
		INNER JOIN {$wpdb->postmeta} mp ON mp.post_id = p.ID AND mp.meta_key = 'mankai_project_id' AND mp.meta_value IN ({$in})
		INNER JOIN {$wpdb->postmeta} ms ON ms.post_id = p.ID AND ms.meta_key = 'mankai_payment_status' AND ms.meta_value = 'completed'
		LEFT JOIN {$wpdb->postmeta} mb ON mb.post_id = p.ID AND mb.meta_key = 'mankai_applies_to_project_balance'
		LEFT JOIN {$wpdb->postmeta} mpa ON mpa.post_id = p.ID AND mpa.meta_key = 'mankai_paid_at'
		WHERE p.post_type = %s AND p.post_status = 'publish' AND (mb.meta_value IS NULL OR mb.meta_value IN ('', '1'))
		GROUP BY mp.meta_value
		",
		MANKAI_PORTAL_PAYMENT_CPT
	);
	// phpcs:enable

	$out = array();
	foreach ( (array) $wpdb->get_results( $sql, ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql prepared above.
		$ts = mankai_workspace_invoices_list_local_ts( (string) $row['paid_at'] );
		if ( $ts > 0 ) {
			$out[ absint( $row['entity_id'] ) ] = $ts;
		}
	}
	return $out;
}

/**
 * Client users for the accounts, batched in one query (names and emails for rows and search).
 *
 * @param array<int> $ids Account post IDs.
 * @return array<int,WP_User> user ID => user.
 */
function mankai_workspace_invoices_client_users( array $ids ) {
	$uids = array();
	foreach ( $ids as $pid ) {
		$uid = (int) get_post_meta( $pid, 'mankai_client_user_id', true );
		if ( $uid > 0 ) {
			$uids[] = $uid;
		}
	}
	$users_by_id = array();
	if ( ! empty( $uids ) ) {
		$uq = new WP_User_Query(
			array(
				'include' => array_unique( $uids ),
				'fields'  => 'all',
			)
		);
		foreach ( (array) $uq->get_results() as $u ) {
			$users_by_id[ (int) $u->ID ] = $u;
		}
	}
	return $users_by_id;
}

/**
 * Set each paid record's pd (latest payment time); every other record gets 0.
 *
 * @param array<int,array> $records Snapshot records.
 * @return array<int,array>
 */
function mankai_workspace_invoices_attach_paid_times( array $records ) {
	$paid_ids = array();
	foreach ( $records as $rec ) {
		if ( 'paid' === $rec['st'] ) {
			$paid_ids[] = $rec['id'];
		}
	}
	$paid_times = mankai_workspace_invoices_last_paid_times( $paid_ids );
	foreach ( $records as $i => $rec ) {
		$records[ $i ]['pd'] = $paid_times[ $rec['id'] ] ?? 0;
	}
	return $records;
}

/**
 * Billing status slug for one account, from the primed ledger + meta.
 *
 * Slugs: draft | open | partial | paid | overdue | canceled | inactive.
 *
 * @param WP_Post $post Account post.
 * @param float   $paid Paid to date.
 * @param float   $rem  Remaining balance.
 * @return string
 */
function mankai_workspace_invoices_rec_status_slug( WP_Post $post, $paid, $rem ) {
	$pid = (int) $post->ID;
	$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;

	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $post->post_type ) {
		$meta = sanitize_key( (string) get_post_meta( $pid, 'mankai_invoice_status', true ) );
		if ( in_array( $meta, array( 'canceled', 'cancelled' ), true ) ) {
			return 'canceled';
		}
		if ( in_array( $post->post_status, array( 'draft', 'pending', 'auto-draft', 'future' ), true ) ) {
			return 'draft';
		}
		if ( $rem <= $tol ) {
			return 'paid';
		}
		if ( mankai_portal_is_overdue( $pid, 'open' ) ) {
			return 'overdue';
		}
		return $paid > $tol ? 'partial' : 'open';
	}

	// Session ledger account: mirror the classic hub bucket rules.
	$status_key = function_exists( 'mankai_portal_admin_bookkeeping_status_meta_key_for_post' )
		? mankai_portal_admin_bookkeeping_status_meta_key_for_post( $pid )
		: 'mankai_session_status';
	$status     = sanitize_key( (string) get_post_meta( $pid, $status_key, true ) );
	if ( '' === $status ) {
		$status = ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $post->post_type ) ? 'booked' : 'active';
	}

	if ( $rem <= $tol || 'paid' === $status ) {
		return 'paid';
	}
	if ( mankai_portal_is_overdue( $pid ) ) {
		return 'overdue';
	}
	if ( ! in_array( $status, array( 'paid', 'completed', 'canceled', 'cancelled', 'delivered' ), true ) ) {
		return $paid > $tol ? 'partial' : 'open';
	}
	return 'inactive';
}

/**
 * Ordered snapshot of all billable accounts (compact per-record arrays).
 *
 * Record shape:
 * id, k (kind: inv|proj|sess), n (title), ty (type label), uid, cn, ce,
 * cur, tot (billable), paid, rem (balance), ref (refund total),
 * st (draft|open|partial|paid|overdue|canceled|inactive),
 * due (next-due ts or 0), dl (due label when no date), pm (payment mode),
 * lock (1 when completed payments exist), remts (last reminder ts),
 * mod/crt (edited / created), pd (latest payment, paid records only).
 * Every timestamp is a real Unix timestamp (format with wp_date()).
 *
 * @return array{built:int,records:array<int,array>}
 */
function mankai_workspace_invoices_snapshot() {
	if ( isset( $GLOBALS['mankai_ws_invoices_snapshot'] ) && is_array( $GLOBALS['mankai_ws_invoices_snapshot'] ) ) {
		return $GLOBALS['mankai_ws_invoices_snapshot'];
	}

	$cached = get_transient( MANKAI_WS_INVOICES_SNAPSHOT_KEY );
	if ( is_array( $cached ) && isset( $cached['records'], $cached['built'] ) ) {
		$GLOBALS['mankai_ws_invoices_snapshot'] = $cached;
		return $cached;
	}

	$posts = mankai_workspace_invoices_account_posts();
	$ids   = wp_list_pluck( $posts, 'ID' );

	foreach ( array_chunk( $ids, 200 ) as $chunk ) {
		update_meta_cache( 'post', $chunk );
	}
	if ( function_exists( 'mankai_workspace_prime_ledger_cache' ) ) {
		mankai_workspace_prime_ledger_cache( $ids );
	}
	$refunds = mankai_workspace_invoices_refund_totals( $ids );

	$users_by_id = mankai_workspace_invoices_client_users( $ids );

	$tol     = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$records = array();

	foreach ( $posts as $p ) {
		$pid = (int) $p->ID;

		$kind = 'inv';
		if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $p->post_type ) {
			$kind = 'sess';
		}

		$tot  = (float) mankai_portal_get_billable_total_amount( $pid );
		$paid = (float) mankai_portal_calc_paid_to_date( $pid );
		$rem  = (float) mankai_portal_calc_remaining( $pid );
		if ( 'sess' === $kind && $tot <= $tol && $paid <= $tol && empty( $refunds[ $pid ] ) ) {
			// A session that bills nothing and was paid nothing is not an invoice: it showed as a "$0 Paid" row (a free
			// type, or a session staff made before it took its type's price, sessions/type-price.php). It shows once it has a value.
			continue;
		}
		$st = mankai_workspace_invoices_rec_status_slug( $p, $paid, $rem );

		$due = 0;
		$dl  = '';
		if ( $rem > $tol && ! in_array( $st, array( 'draft', 'canceled' ), true ) ) {
			$next = mankai_portal_calc_next_due_date( $pid );
			if ( ! empty( $next['date'] ) && $next['date'] instanceof DateTimeInterface ) {
				$due = (int) $next['date']->getTimestamp();
			} else {
				$dl = (string) ( $next['label'] ?? '' );
			}
		}

		$uid  = (int) get_post_meta( $pid, 'mankai_client_user_id', true );
		$user = $uid > 0 && isset( $users_by_id[ $uid ] ) ? $users_by_id[ $uid ] : null;

		$summary = mankai_portal_get_ledger_summary( $pid );

		$records[] = array(
			'id'    => $pid,
			'k'     => $kind,
			'n'     => html_entity_decode( (string) $p->post_title, ENT_QUOTES, 'UTF-8' ),
			'ty'    => function_exists( 'mankai_portal_admin_bookkeeping_invoice_entity_label' ) ? (string) mankai_portal_admin_bookkeeping_invoice_entity_label( $pid ) : '',
			'uid'   => $uid,
			'cn'    => $user ? (string) $user->display_name : '',
			'ce'    => $user ? (string) $user->user_email : '',
			'cur'   => (string) mankai_portal_get_currency( $pid ),
			'tot'   => $tot,
			'paid'  => $paid,
			'rem'   => $rem,
			'ref'   => isset( $refunds[ $pid ] ) ? (float) $refunds[ $pid ] : 0.0,
			'st'    => $st,
			'due'   => $due,
			'dl'    => $dl,
			'pm'    => sanitize_key( (string) mankai_portal_get_payment_mode( $pid ) ),
			'lock'  => ( (int) ( $summary['count_completed'] ?? 0 ) > 0 ) ? 1 : 0,
			'remts' => (int) mankai_portal_invoice_account_get_last_reminder_sent( $pid ),
			'mod'   => (int) get_post_timestamp( $p, 'modified' ),
			'crt'   => (int) get_post_timestamp( $p, 'date' ),
		);
	}
	$records = mankai_workspace_invoices_attach_paid_times( $records );

	$snapshot = array(
		'built'   => time(),
		'records' => $records,
	);

	set_transient( MANKAI_WS_INVOICES_SNAPSHOT_KEY, $snapshot, 60 );
	$GLOBALS['mankai_ws_invoices_snapshot'] = $snapshot;

	return $snapshot;
}

/**
 * One snapshot record by account ID (index cached per snapshot build).
 *
 * @param int $pid Account post ID.
 * @return array|null
 */
function mankai_workspace_invoices_snapshot_record( $pid ) {
	static $map   = null;
	static $built = 0;

	$snapshot = mankai_workspace_invoices_snapshot();
	if ( null === $map || $built !== $snapshot['built'] ) {
		$map   = array();
		$built = $snapshot['built'];
		foreach ( $snapshot['records'] as $rec ) {
			$map[ $rec['id'] ] = $rec;
		}
	}

	return $map[ (int) $pid ] ?? null;
}

// ─────────────────────────────────────────────────────────────────────────────
// Derived state helpers
// ─────────────────────────────────────────────────────────────────────────────

/**
 * True when the next due date is today (site TZ) and money is still owed.
 *
 * @param array $rec Snapshot record.
 * @return bool
 */
function mankai_workspace_invoices_rec_due_today( array $rec ) {
	if ( $rec['due'] <= 0 || ! in_array( $rec['st'], array( 'open', 'partial', 'overdue' ), true ) ) {
		return false;
	}
	return wp_date( 'Y-m-d', $rec['due'] ) === wp_date( 'Y-m-d' );
}

/**
 * True for unpaid accounts with no activity (edit, payment, reminder) for the
 * stale window - the "gone quiet" money.
 *
 * @param array $rec Snapshot record.
 * @return bool
 */
function mankai_workspace_invoices_rec_stale( array $rec ) {
	if ( ! in_array( $rec['st'], array( 'open', 'overdue' ), true ) ) {
		return false;
	}
	$last = max( (int) $rec['mod'], (int) $rec['remts'] );
	if ( $last <= 0 ) {
		return false;
	}
	return ( time() - $last ) >= ( mankai_workspace_invoices_stale_days() * DAY_IN_SECONDS );
}

/**
 * Whether a record matches an attention key.
 *
 * @param array  $rec Snapshot record.
 * @param string $key Attention key.
 * @return bool
 */
function mankai_workspace_invoices_rec_attention( array $rec, $key ) {
	switch ( $key ) {
		case 'overdue':
			return 'overdue' === $rec['st'];
		case 'due_today':
			return mankai_workspace_invoices_rec_due_today( $rec );
		case 'stale':
			return mankai_workspace_invoices_rec_stale( $rec );
	}
	return false;
}

// ─────────────────────────────────────────────────────────────────────────────
// Filtering + paging (query_page provider callback)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Snapshot records matching the current workspace state, in display order.
 *
 * @param array $state Workspace state.
 * @return array<int,array>
 */
function mankai_workspace_invoices_filtered_records( array $state ) {
	$snapshot = mankai_workspace_invoices_snapshot();
	$tol      = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;

	$out = array();
	foreach ( $snapshot['records'] as $rec ) {
		if ( ! mankai_workspace_invoices_list_in_view( $rec, $state['view'] ) ) {
			continue;
		}
		if ( '' !== $state['status'] ) {
			if ( 'refunded' === $state['status'] ) {
				if ( $rec['ref'] <= $tol ) {
					continue;
				}
			} elseif ( $rec['st'] !== $state['status'] ) {
				continue;
			}
		}
		if ( '' !== $state['attention'] && ! mankai_workspace_invoices_rec_attention( $rec, $state['attention'] ) ) {
			continue;
		}
		if ( '' !== $state['search'] ) {
			$needle = strtolower( $state['search'] );
			$hay    = strtolower( $rec['n'] . ' #' . $rec['id'] . ' ' . $rec['id'] . ' ' . $rec['cn'] . ' ' . $rec['ce'] . ' ' . $rec['st'] . ' ' . $rec['ty'] );
			if ( false === strpos( $hay, $needle ) ) {
				continue;
			}
		}
		$out[] = $rec;
	}

	// One order per view, the same one its headings follow (list-labels.php).
	return mankai_workspace_invoices_list_sort( $out, $state['view'], time() );
}

/**
 * Provider query_page callback: one page of matching account IDs.
 *
 * @param array $state  Workspace state.
 * @param int   $limit  Page size.
 * @param int   $offset Offset.
 * @return array{ids:array<int>,has_more:bool}
 */
function mankai_workspace_invoices_query_page( array $state, $limit, $offset ) {
	$records = mankai_workspace_invoices_filtered_records( $state );
	$page    = array_slice( $records, $offset, $limit + 1 );

	$has_more = count( $page ) > $limit;
	if ( $has_more ) {
		$page = array_slice( $page, 0, $limit );
	}

	return array(
		'ids'      => array_map(
			static function ( $rec ) {
				return $rec['id']; },
			$page
		),
		'has_more' => $has_more,
	);
}

// ─────────────────────────────────────────────────────────────────────────────
// Counts (navigator)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Provider counts callback: view / status / attention counts from the snapshot.
 *
 * @return array{views:array,statuses:array,attention:array}
 */
function mankai_workspace_invoices_counts() {
	$snapshot = mankai_workspace_invoices_snapshot();
	$tol      = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;

	$views     = array_fill_keys( array_keys( mankai_workspace_invoices_list_views() ), 0 );
	$statuses  = array(
		'draft'    => 0,
		'open'     => 0,
		'partial'  => 0,
		'overdue'  => 0,
		'paid'     => 0,
		'refunded' => 0,
		'canceled' => 0,
		'inactive' => 0,
	);
	$attention = array(
		'overdue'   => 0,
		'due_today' => 0,
		'stale'     => 0,
	);

	foreach ( $snapshot['records'] as $rec ) {
		foreach ( array_keys( $views ) as $view ) {
			if ( mankai_workspace_invoices_list_in_view( $rec, $view ) ) {
				++$views[ $view ];
			}
		}
		if ( isset( $statuses[ $rec['st'] ] ) ) {
			++$statuses[ $rec['st'] ];
		}
		if ( $rec['ref'] > $tol ) {
			++$statuses['refunded'];
		}
		foreach ( array_keys( $attention ) as $key ) {
			if ( mankai_workspace_invoices_rec_attention( $rec, $key ) ) {
				++$attention[ $key ];
			}
		}
	}

	return compact( 'views', 'statuses', 'attention' );
}

// ─────────────────────────────────────────────────────────────────────────────
// Rows (group labels, row HTML)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Provider row_group callback: the record's heading in the current view
 * (mankai_workspace_invoices_list_group(), the same rule its order follows).
 *
 * @param array $provider Provider config (unused).
 * @param array $state    Workspace state.
 * @param int   $pid      Account ID.
 * @return string
 */
function mankai_workspace_invoices_row_group( array $provider, array $state, $pid ) {
	unset( $provider );
	$rec = mankai_workspace_invoices_snapshot_record( $pid );
	if ( ! $rec ) {
		return '';
	}
	return mankai_workspace_invoices_list_group( $rec, $state['view'], time() )['label'];
}

/**
 * Status pill classes for a billing slug (shared cp-admin-status tokens).
 *
 * @param string $st Status slug.
 * @return array{label:string,classes:string}
 */
function mankai_workspace_invoices_status_pill( $st ) {
	$labels   = array(
		'draft'    => __( 'Draft', 'mankai-crm' ),
		'open'     => __( 'Open', 'mankai-crm' ),
		'partial'  => __( 'Partial', 'mankai-crm' ),
		'paid'     => __( 'Paid', 'mankai-crm' ),
		'overdue'  => __( 'Overdue', 'mankai-crm' ),
		'canceled' => __( 'Cancelled', 'mankai-crm' ),
		'inactive' => __( 'Inactive', 'mankai-crm' ),
	);
	$variants = array(
		'draft'    => 'neutral',
		'open'     => 'info',
		'partial'  => 'warning',
		'paid'     => 'success',
		'overdue'  => 'danger',
		'canceled' => 'neutral',
		'inactive' => 'neutral',
	);
	$variant  = $variants[ $st ] ?? 'neutral';
	$solid    = ' cp-admin-status--solid';

	return array(
		'label'   => $labels[ $st ] ?? ucwords( str_replace( '_', ' ', $st ) ),
		'classes' => 'cp-admin-status cp-admin-status--' . sanitize_html_class( $st ) . ' cp-admin-status--' . $variant . $solid,
	);
}

/**
 * What one invoice list row shows, as data: its address, the title and the
 * amount with their fallbacks, the client, the status line and the tile's date.
 * The row's markup (mankai_workspace_invoices_render_row()) is built from it,
 * and so is the browser-drawn list (src/app/resources/invoices.php).
 *
 * @param array $rec   Snapshot record.
 * @param array $state Workspace state.
 * @param int   $now   Timestamp for "now".
 * @return array{id:int,url:string,selected:bool,title:string,client:string,amount:float,money:string,status:array{text:string,tone:string},tile:int}
 */
function mankai_workspace_invoices_row_parts( array $rec, array $state, $now ) {
	$pid                   = (int) $rec['id'];
	$args                  = mankai_workspace_state_query_args( array( 'default_view' => mankai_workspace_invoices_list_default_view() ), $state );
	$args['cp_invoice_id'] = $pid;
	$amount                = mankai_workspace_invoices_list_amount( $rec );

	return array(
		'id'       => $pid,
		'url'      => mankai_workspace_url(
			array(
				'entity' => 'invoice',
				'route'  => 'invoices',
			),
			$args
		),
		'selected' => ( (int) $state['id'] === $pid ),
		'title'    => '' !== $rec['n'] ? $rec['n'] : __( '(untitled invoice)', 'mankai-crm' ),
		'client'   => '' !== $rec['cn'] ? $rec['cn'] : ( '' !== $rec['ce'] ? $rec['ce'] : __( 'No client assigned', 'mankai-crm' ) ),
		'amount'   => $amount,
		'money'    => function_exists( 'mankai_workspace_money_short' ) ? mankai_workspace_money_short( $amount, $rec['cur'] ) : number_format_i18n( $amount, 2 ),
		'status'   => mankai_workspace_invoices_list_status( $rec, $now ),
		'tile'     => mankai_workspace_invoices_list_tile_ts( $rec ),
	);
}

/**
 * Provider render_row callback: one invoice list row, laid out like a session
 * row (mankai_workspace_sessions_render_row()): a date tile, then the title with
 * the amount, then the client with one status line.
 *
 * @param int   $pid   Account ID.
 * @param array $state Workspace state.
 * @return string
 */
function mankai_workspace_invoices_render_row( $pid, array $state ) {
	$rec = mankai_workspace_invoices_snapshot_record( absint( $pid ) );
	if ( ! $rec ) {
		return '';
	}
	$now  = time();
	$row  = mankai_workspace_invoices_row_parts( $rec, $state, $now );
	$tone = '' !== $row['status']['tone'] ? ' cp-ws-row__time--' . $row['status']['tone'] : '';

	$html  = '<a class="cp-ws-row cp-ws-row--invoice' . ( $row['selected'] ? ' is-active' : '' ) . '" role="listitem" href="' . esc_url( $row['url'] ) . '" data-ws-row="' . esc_attr( (string) $row['id'] ) . '"' . ( $row['selected'] ? ' aria-current="true"' : '' ) . '>';
	$html .= mankai_workspace_invoices_list_tile_html( $row['tile'], $now );
	$html .= '<span class="cp-ws-row__body">';
	$html .= '<span class="cp-ws-row__titlerow"><span class="cp-ws-row__title">' . esc_html( $row['title'] ) . '</span><span class="cp-ws-row__amount">' . esc_html( $row['money'] ) . '</span></span>';
	$html .= '<span class="cp-ws-row__sub"><span class="cp-ws-row__client">' . esc_html( $row['client'] ) . '</span><span class="' . esc_attr( 'cp-ws-row__time' . $tone ) . '">' . esc_html( $row['status']['text'] ) . '</span></span>';
	$html .= '</span>';
	$html .= '</a>';

	return $html;
}

/**
 * How many accounts the Invoices list shows as Overdue (the Overview "Past due" card).
 *
 * Reads the list's own snapshot, so it applies the same rules as the status pills and reminders
 * (mankai_portal_is_overdue(), the due-date override included) and shares the snapshot's batched,
 * cached reads instead of querying each record.
 *
 * @return int
 */
function mankai_workspace_invoices_overdue_count() {
	$count = 0;
	foreach ( (array) ( mankai_workspace_invoices_snapshot()['records'] ?? array() ) as $rec ) {
		if ( 'overdue' === ( $rec['st'] ?? '' ) ) {
			++$count;
		}
	}
	return $count;
}
