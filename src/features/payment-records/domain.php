<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Payment-domain data and allocation helpers.

// Tips: their own payment rows, kept off the balance.
require_once __DIR__ . '/tips.php';

/**
 * Find a published payment post by gateway transaction id (Stripe PaymentIntent, PayPal capture id, etc.).
 * Used to prevent duplicate inserts when webhook and browser return race.
 *
 * @param string $txn_id Gateway transaction id.
 * @return int Payment post ID or 0.
 */
function mankai_portal_find_payment_id_by_gateway_transaction_id( $txn_id ) {
	$txn_id = sanitize_text_field( (string) $txn_id );
	if ( '' === $txn_id || ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return 0;
	}

	$q = new WP_Query(
		array(
			'post_type'              => MANKAI_PORTAL_PAYMENT_CPT,
			'post_status'            => 'publish',
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'meta_query'             => array(
				array(
					'key'     => 'mankai_gateway_transaction_id',
					'value'   => $txn_id,
					'compare' => '=',
					'type'    => 'CHAR',
				),
			),
		)
	);

	return ! empty( $q->posts[0] ) ? absint( $q->posts[0] ) : 0;
}

/**
 * Find a published payment by PayPal Checkout order id (token returned in the browser redirect).
 *
 * @param string $order_id PayPal order id.
 * @return int Payment post ID or 0.
 */
function mankai_portal_find_payment_id_by_paypal_order_id( $order_id ) {
	$order_id = sanitize_text_field( (string) $order_id );
	if ( '' === $order_id || ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return 0;
	}

	$q = new WP_Query(
		array(
			'post_type'              => MANKAI_PORTAL_PAYMENT_CPT,
			'post_status'            => 'publish',
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'meta_query'             => array(
				array(
					'key'     => 'mankai_paypal_order_id',
					'value'   => $order_id,
					'compare' => '=',
					'type'    => 'CHAR',
				),
			),
		)
	);

	return ! empty( $q->posts[0] ) ? absint( $q->posts[0] ) : 0;
}

/**
 * Deep link to the charge in Stripe or PayPal (not a generic activity list).
 *
 * @param string $gateway stripe|paypal or empty (inferred from $txn_id).
 * @param string $txn_id  PaymentIntent id (pi_…) or PayPal capture/order id.
 * @return string URL or empty.
 */
function mankai_portal_gateway_payment_dashboard_url( $gateway, $txn_id ) {
	$txn_id  = sanitize_text_field( (string) $txn_id );
	$gateway = sanitize_key( (string) $gateway );
	if ( '' === $txn_id ) {
		return '';
	}
	if ( '' === $gateway ) {
		if ( 0 === strpos( $txn_id, 'pi_' ) || 0 === strpos( $txn_id, 'ch_' ) || 0 === strpos( $txn_id, 'cs_' ) ) {
			$gateway = 'stripe';
		} else {
			$gateway = 'paypal';
		}
	}

	if ( 'stripe' === $gateway ) {
		$pk   = function_exists( 'get_option' ) && defined( 'MANKAI_PORTAL_OPT_STRIPE_PK' )
			? (string) get_option( MANKAI_PORTAL_OPT_STRIPE_PK, '' )
			: '';
		$test = ( 0 === strpos( $pk, 'pk_test_' ) );
		$path = $test ? 'test/payments/' : 'payments/';
		return 'https://dashboard.stripe.com/' . $path . rawurlencode( $txn_id );
	}

	if ( 'paypal' === $gateway ) {
		$mode = 'live';
		if ( function_exists( 'mankai_portal_get_setting' ) && defined( 'MANKAI_PORTAL_OPT_PAYPAL_MODE' ) ) {
			$mode = (string) mankai_portal_get_setting( MANKAI_PORTAL_OPT_PAYPAL_MODE, 'sandbox' );
		}
		$host = ( 'sandbox' === $mode ) ? 'https://www.sandbox.paypal.com' : 'https://www.paypal.com';
		return $host . '/activity/payment/' . rawurlencode( $txn_id );
	}

	return '';
}

/**
 * Gross payment amount used by ledger SQL and refund caps (post meta `amount` only - not `payment_amount`).
 *
 * @param int $payment_id Payment post ID.
 * @return float Rounded money (never negative).
 */
function mankai_portal_payment_get_ledger_gross_amount( $payment_id ) {
	$payment_id = absint( $payment_id );
	if ( ! $payment_id ) {
		return 0.0;
	}
	$gross = mankai_portal_to_float( get_post_meta( $payment_id, 'mankai_amount', true ) );
	if ( $gross < 0 ) {
		$gross = 0.0;
	}
	return mankai_portal_round_money( $gross );
}

/**
 * Gateway refunds recorded against one payment (Stripe + PayPal totals).
 *
 * One definition, so no surface re-derives "net" by subtracting these itself.
 *
 * @param int $payment_id Payment post ID.
 * @return float Rounded money (never negative).
 */
function mankai_portal_payment_get_gateway_refund_total( $payment_id ) {
	$payment_id = absint( $payment_id );
	if ( ! $payment_id ) {
		return 0.0;
	}

	$sk = defined( 'MANKAI_PORTAL_STRIPE_REFUND_TOTAL_META' ) ? MANKAI_PORTAL_STRIPE_REFUND_TOTAL_META : 'mankai_stripe_refund_total';
	$pk = defined( 'MANKAI_PORTAL_PAYPAL_REFUND_TOTAL_META' ) ? MANKAI_PORTAL_PAYPAL_REFUND_TOTAL_META : 'mankai_paypal_refund_total';

	$stripe_rt = mankai_portal_to_float( get_post_meta( $payment_id, $sk, true ) );
	$paypal_rt = mankai_portal_to_float( get_post_meta( $payment_id, $pk, true ) );

	$total = $stripe_rt + $paypal_rt;
	if ( $total < 0 ) {
		$total = 0.0;
	}

	return mankai_portal_round_money( $total );
}

/**
 * Net amount applied to the invoice-account ledger (gross `amount` minus Stripe/PayPal refund totals).
 * Matches mankai_portal_get_ledger_summary() / SQL semantics.
 *
 * @param int $payment_id Payment post ID.
 * @return float Rounded money (never negative).
 */
function mankai_portal_payment_get_net_applied_amount( $payment_id ) {
	$payment_id = absint( $payment_id );
	if ( ! $payment_id ) {
		return 0.0;
	}

	$net = mankai_portal_payment_get_ledger_gross_amount( $payment_id )
		- mankai_portal_payment_get_gateway_refund_total( $payment_id );
	if ( $net < 0 ) {
		$net = 0.0;
	}

	return mankai_portal_round_money( $net );
}

/**
 * Gross amount for display surfaces, tolerating the legacy `payment_amount` mirror.
 *
 * `amount` is the money key: the ledger SQL, the refund caps and
 * mankai_portal_payment_get_ledger_gross_amount() read it and nothing else.
 * `payment_amount` is a byte-identical duplicate that every gateway writes
 * alongside it and that MANKAI_PAYMENT_META_KEYS never registered (audit A6-31).
 * Client-facing surfaces used to reconcile the two themselves — some with
 * max(), some preferring the mirror over `amount` — so a write path that ever
 * updated one and not the other would have produced a silently wrong figure
 * instead of an error.
 *
 * Reading the mirror now happens in exactly this function, and only as a
 * fallback for rows old enough to predate `amount`. Every other surface calls
 * this (or the net variant) and cannot disagree with the ledger.
 *
 * @param int $payment_id Payment post ID.
 * @return float Rounded money (never negative).
 */
function mankai_portal_payment_get_display_gross_amount( $payment_id ) {
	$payment_id = absint( $payment_id );
	if ( ! $payment_id ) {
		return 0.0;
	}

	$gross = mankai_portal_payment_get_ledger_gross_amount( $payment_id );
	if ( $gross > 0 ) {
		return $gross;
	}

	$legacy = mankai_portal_to_float( get_post_meta( $payment_id, 'mankai_payment_amount', true ) );
	if ( $legacy <= 0 ) {
		return 0.0;
	}

	return mankai_portal_round_money( $legacy );
}

/**
 * Display gross net of gateway refunds.
 *
 * Identical arithmetic to mankai_portal_payment_get_net_applied_amount(); differs
 * only in tolerating the legacy `payment_amount` mirror for pre-`amount` rows.
 * Use this wherever a client is shown what a payment was worth.
 *
 * @param int $payment_id Payment post ID.
 * @return float Rounded money (never negative).
 */
function mankai_portal_payment_get_display_net_amount( $payment_id ) {
	$payment_id = absint( $payment_id );
	if ( ! $payment_id ) {
		return 0.0;
	}

	$net = mankai_portal_payment_get_display_gross_amount( $payment_id )
		- mankai_portal_payment_get_gateway_refund_total( $payment_id );
	if ( $net < 0 ) {
		$net = 0.0;
	}

	return mankai_portal_round_money( $net );
}

/**
 * Sync `paid_amount` on a session post from ledger (completed payments net of gateway refunds).
 *
 * @param int $entity_id Session post ID.
 */
function mankai_portal_sync_paid_amount_meta_for_entity( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return;
	}
	$pt = get_post_type( $entity_id );
	if ( ! $pt ) {
		return;
	}
	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== $pt ) {
		return;
	}
	$paid = (float) mankai_portal_calc_paid_to_date( $entity_id );
	$paid = mankai_portal_round_money( $paid );
	update_post_meta( $entity_id, 'mankai_paid_amount', $paid );
}

/**
 * Sync `paid_amount` for the entity linked to a payment post (after gateway refunds or new payments).
 *
 * @param int $payment_id Payment post ID.
 */
function mankai_portal_sync_paid_amount_meta_for_payment( $payment_id ) {
	$payment_id = absint( $payment_id );
	if ( ! $payment_id ) {
		return;
	}
	$entity_id = absint( get_post_meta( $payment_id, 'mankai_project_id', true ) );
	mankai_portal_sync_paid_amount_meta_for_entity( $entity_id );
}

/**
 * Returns completed payment post IDs for a user, matched by user ID or login.
 *
 * @param int $user_id User ID.
 * @param int $limit   Maximum number of IDs to return.
 * @return int[] Payment post IDs, newest first.
 */
function mankai_portal_query_user_payment_ids( $user_id, $limit = 50 ) {
	static $cache = array();

	$user_id = absint( $user_id );
	$limit   = max( 1, absint( $limit ) );

	$key = $user_id . ':' . $limit;
	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}

	$user  = get_user_by( 'id', $user_id );
	$login = ( $user && ! is_wp_error( $user ) ) ? (string) $user->user_login : '';

	global $wpdb;
	$posts    = $wpdb->posts;
	$postmeta = $wpdb->postmeta;

	// Account transaction history:
	// - Match by client_user_id (user ID) OR client_username (login)
	// - Include payments without project_id (planning fee / account-level)
	$sql = $wpdb->prepare(
		"
		SELECT DISTINCT p.ID
		FROM %i p
			INNER JOIN %i m_status
				ON (m_status.post_id = p.ID AND m_status.meta_key = 'mankai_payment_status' AND m_status.meta_value = 'completed')
			LEFT JOIN %i m_client
				ON (m_client.post_id = p.ID AND m_client.meta_key = 'mankai_client_user_id')
			LEFT JOIN %i m_username
				ON (m_username.post_id = p.ID AND m_username.meta_key = 'mankai_client_username')
		WHERE p.post_type = %s
			AND p.post_status = 'publish'
			AND (
				(m_client.meta_value = %s)
				OR (m_username.meta_value = %s)
			)
		ORDER BY p.post_date DESC
		LIMIT %d
		",
		array( $posts, $postmeta, $postmeta, $postmeta, MANKAI_PORTAL_PAYMENT_CPT, (string) $user_id, $login, $limit )
	);

	$rows = $wpdb->get_col( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql prepared above.
	$ids  = array_map( 'absint', (array) $rows );

	$cache[ $key ] = $ids;
	return $ids;
}



/**
 * Optional: Attach payments created before user ID existed by matching client_username to current login.
 * Runs lightly (max once per day per user).
 *
 * @param int $user_id User ID.
 * @return void
 */
function mankai_portal_auto_attach_username_payments( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return; }

	$last = (int) get_user_meta( $user_id, '_mankai_portal_auto_attach_last', true );
	if ( $last && ( time() - $last ) < DAY_IN_SECONDS ) {
		return;
	}

	$user = get_user_by( 'id', $user_id );
	if ( ! $user || is_wp_error( $user ) ) {
		return; }
	$login = (string) $user->user_login;
	if ( '' === $login ) {
		return; }

	$args = array(
		'post_type'      => MANKAI_PORTAL_PAYMENT_CPT,
		'post_status'    => 'publish',
		'fields'         => 'ids',
		'posts_per_page' => 200,
		'orderby'        => 'date',
		'order'          => 'DESC',
		'meta_query'     => array(
			array(
				'key'     => 'mankai_client_username',
				'value'   => $login,
				'compare' => '=',
			),
			array(
				'relation' => 'OR',
				array(
					'key'     => 'mankai_client_user_id',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => 'mankai_client_user_id',
					'value'   => '0',
					'compare' => '=',
				),
				array(
					'key'     => 'mankai_client_user_id',
					'value'   => '',
					'compare' => '=',
				),
			),
		),
	);

	$ids = get_posts( $args );
	if ( ! empty( $ids ) ) {
		foreach ( $ids as $pid ) {
			update_post_meta( $pid, 'mankai_client_user_id', $user_id );
		}
	}

	update_user_meta( $user_id, '_mankai_portal_auto_attach_last', time() );
}


/**
 * Build an allocation map for a project's completed payments so we can display how much of each payment
 * was applied to the one-time finance charge (and deposit) without storing derived values.
 *
 * Allocation order (waterfall):
 *   1) Finance charge (if any)
 *   2) Deposit required (if any)
 *   3) Everything else (installments/payoff/etc)
 *
 * @param int $project_id Project post ID.
 * @return array Map of payment ID to applied finance and deposit amounts.
 */
function mankai_portal_get_project_payment_allocation_map( $project_id ) {
	static $cache = array();

	$project_id = absint( $project_id );
	if ( ! $project_id ) {
		return array();
	}

	if ( isset( $cache[ $project_id ] ) ) {
		return $cache[ $project_id ];
	}

	$finance_total = mankai_portal_calc_finance_charge_amount( $project_id );
	$deposit_total = mankai_portal_calc_deposit_required( $project_id );

	$ids = get_posts(
		array(
			'post_type'              => MANKAI_PORTAL_PAYMENT_CPT,
			'post_status'            => 'publish',
			'fields'                 => 'ids',
			'posts_per_page'         => 500,
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'meta_query'             => array(
				array(
					'key'     => 'mankai_project_id',
					'value'   => $project_id,
					'compare' => '=',
				),
				array(
					'key'     => 'mankai_payment_status',
					'value'   => 'completed',
					'compare' => '=',
				),
				array(
					'relation' => 'OR',
					array(
						'key'     => 'mankai_applies_to_project_balance',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => 'mankai_applies_to_project_balance',
						'value'   => '',
						'compare' => '=',
					),
					array(
						'key'     => 'mankai_applies_to_project_balance',
						'value'   => '1',
						'compare' => '=',
					),
				),
			),
		)
	);

	if ( empty( $ids ) ) {
		$cache[ $project_id ] = array();
		return $cache[ $project_id ];
	}

	update_meta_cache( 'post', $ids );

	$rows = array();
	foreach ( $ids as $pid ) {
		$paid_at_raw = sanitize_text_field( (string) get_post_meta( $pid, 'mankai_paid_at', true ) );
		$ts          = 0;

		if ( $paid_at_raw ) {
			$dt = mankai_portal_parse_datetime_flexible( $paid_at_raw, false );
			if ( $dt ) {
				$ts = (int) $dt->format( 'U' );
			}
		}

		if ( ! $ts ) {
			$ts = (int) get_post_time( 'U', true, $pid );
		}

		$rows[] = array(
			'id' => absint( $pid ),
			'ts' => $ts,
		);
	}

	usort(
		$rows,
		function ( $a, $b ) {
			if ( $a['ts'] === $b['ts'] ) {
				return $a['id'] <=> $b['id'];
			}
			return $a['ts'] <=> $b['ts'];
		}
	);

	$map               = array();
	$finance_remaining = (float) $finance_total;
	$deposit_remaining = (float) $deposit_total;

	foreach ( $rows as $row ) {
		$pid    = $row['id'];
		$amount = mankai_portal_payment_get_net_applied_amount( $pid );

		$finance_applied = 0.0;
		$deposit_applied = 0.0;

		$left = (float) $amount;

		if ( $finance_remaining > MANKAI_PORTAL_TOLERANCE && $left > 0 ) {
			$finance_applied   = min( $left, $finance_remaining );
			$finance_remaining = max( 0, $finance_remaining - $finance_applied );
			$left              = max( 0, $left - $finance_applied );
		}

		if ( $deposit_remaining > MANKAI_PORTAL_TOLERANCE && $left > 0 ) {
			$deposit_applied   = min( $left, $deposit_remaining );
			$deposit_remaining = max( 0, $deposit_remaining - $deposit_applied );
			$left              = max( 0, $left - $deposit_applied );
		}

		$map[ $pid ] = array(
			'finance_applied' => mankai_portal_round_money( $finance_applied ),
			'deposit_applied' => mankai_portal_round_money( $deposit_applied ),
		);
	}

	$cache[ $project_id ] = $map;
	return $cache[ $project_id ];
}

add_action( 'mankai_portal_payment_recorded', 'mankai_portal_snapshot_billable_on_payment', 5, 2 );
/**
 * Locks the entity billable total when a payment is recorded.
 *
 * @param int $payment_id Payment post ID (unused).
 * @param int $entity_id  Session, project, or invoice ID.
 * @return void
 */
function mankai_portal_snapshot_billable_on_payment( $payment_id, $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return;
	}
	mankai_portal_lock_entity_billable_total( $entity_id );
}

add_action( 'mankai_portal_payment_recorded', 'mankai_portal_sync_invoice_status_after_any_payment', 18, 2 );
/**
 * Keep mankai_crm_invoice billing status in sync after any payment (partial or full).
 *
 * @param int $payment_id Payment post ID (unused).
 * @param int $entity_id  Invoice post ID.
 * @return void
 */
function mankai_portal_sync_invoice_status_after_any_payment( $payment_id, $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id || ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) || MANKAI_PORTAL_INVOICE_CPT !== get_post_type( $entity_id ) ) {
		return;
	}
	mankai_portal_sync_cp_invoice_status_from_ledger( $entity_id );
}

add_action( 'mankai_portal_payment_recorded', 'mankai_portal_maybe_mark_retainer_paid', 19, 2 );
/**
 * Tag a covering payment as the retainer and flip retainer_paid when the hold is met.
 *
 * @param int $payment_id Payment post ID.
 * @param int $entity_id  Session, project, or invoice ID.
 * @return void
 */
function mankai_portal_maybe_mark_retainer_paid( $payment_id, $entity_id ) {
	$payment_id = absint( $payment_id );
	$entity_id  = absint( $entity_id );
	if ( ! $entity_id ) {
		return;
	}

	$tol      = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$retainer = mankai_portal_to_float( get_post_meta( $entity_id, 'mankai_retainer_amount', true ) );
	if ( $retainer <= $tol ) {
		return;
	}

	if ( $payment_id ) {
		$cat = sanitize_key( (string) get_post_meta( $payment_id, 'mankai_payment_category', true ) );
		if ( '' === $cat ) {
			$amount      = (float) mankai_portal_payment_get_net_applied_amount( $payment_id );
			$paid        = (float) mankai_portal_calc_paid_to_date( $entity_id );
			$paid_before = max( 0.0, $paid - $amount );
			if ( $paid_before < ( $retainer - $tol ) && $amount > $tol ) {
				update_post_meta( $payment_id, 'mankai_payment_category', 'retainer' );
			}
		}
	}

	$unpaid = (float) mankai_portal_unpaid_retainer_amount( $entity_id );
	if ( $unpaid > $tol || get_post_meta( $entity_id, 'mankai_retainer_paid', true ) ) {
		return;
	}
	update_post_meta( $entity_id, 'mankai_retainer_paid', 1 );
	if ( function_exists( 'current_time' ) ) {
		update_post_meta( $entity_id, 'mankai_retainer_paid_at', current_time( 'mysql' ) );
	}
}

add_action( 'mankai_portal_payment_recorded', 'mankai_portal_maybe_mark_entity_paid', 20, 2 );
/**
 * Marks a session fully paid when nothing remains due.
 *
 * @param int $payment_id Payment post ID (unused).
 * @param int $entity_id  Session, project, or invoice ID.
 * @return void
 */
function mankai_portal_maybe_mark_entity_paid( $payment_id, $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return;
	}
	$remaining = mankai_portal_calc_remaining( $entity_id );
	if ( $remaining > 0 ) {
		return;
	}
	$pt = get_post_type( $entity_id );

	$canceled_statuses = array( 'canceled', 'cancelled', 'paused', 'archived' );

	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $pt ) {
		return;
	}
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $pt ) {
		$sess_status = get_post_meta( $entity_id, 'mankai_session_status', true );
		if ( in_array( $sess_status, $canceled_statuses, true ) ) {
			return;
		}
		update_post_meta( $entity_id, 'mankai_payment_fully_received', 1 );
		update_post_meta( $entity_id, 'mankai_payment_fully_received_at', current_time( 'mysql' ) );
	}
}

add_action( 'mankai_portal_refund_recorded', 'mankai_portal_maybe_reopen_entity_after_refund', 10, 4 );
/**
 * Clears the fully-paid flag when a refund leaves a balance due.
 *
 * @param int    $payment_id    Payment post ID (unused).
 * @param int    $entity_id     Linked project, session, or invoice ID.
 * @param float  $refund_amount Amount just refunded (unused).
 * @param string $gateway       Payment gateway slug (unused).
 * @return void
 */
function mankai_portal_maybe_reopen_entity_after_refund( $payment_id, $entity_id, $refund_amount, $gateway ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return;
	}
	mankai_portal_invalidate_ledger_cache( $entity_id );
	$remaining = mankai_portal_calc_remaining( $entity_id );
	if ( $remaining <= 0 ) {
		return;
	}
	$pt = get_post_type( $entity_id );
	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $pt ) {
		mankai_portal_sync_cp_invoice_status_from_ledger( $entity_id );
	}
	$fully_received = get_post_meta( $entity_id, 'mankai_payment_fully_received', true );
	if ( $fully_received ) {
		delete_post_meta( $entity_id, 'mankai_payment_fully_received' );
		delete_post_meta( $entity_id, 'mankai_payment_fully_received_at' );
	}
}

add_action( 'mankai_portal_refund_recorded', 'mankai_portal_sync_payment_status_after_refund', 20, 4 );
/**
 * Keep `payment_status` accurate after gateway refunds (Stripe/PayPal admin + webhooks).
 *
 * Fully refunded (net applied < 1¢) → 'refunded'; partial refund keeps 'completed'
 * so the remaining balance stays refundable (eligibility checks require 'completed').
 *
 * @param int    $payment_id    Payment post ID.
 * @param int    $entity_id     Linked project/session/invoice ID (unused).
 * @param float  $refund_amount Amount just refunded (unused; totals re-read from meta).
 * @param string $gateway       'stripe' | 'paypal' (unused).
 * @return void
 */
function mankai_portal_sync_payment_status_after_refund( $payment_id, $entity_id, $refund_amount, $gateway ) {
	$payment_id = absint( $payment_id );
	if ( ! $payment_id ) {
		return;
	}

	$sk = defined( 'MANKAI_PORTAL_STRIPE_REFUND_TOTAL_META' ) ? MANKAI_PORTAL_STRIPE_REFUND_TOTAL_META : 'mankai_stripe_refund_total';
	$pk = defined( 'MANKAI_PORTAL_PAYPAL_REFUND_TOTAL_META' ) ? MANKAI_PORTAL_PAYPAL_REFUND_TOTAL_META : 'mankai_paypal_refund_total';

	$stripe_rt    = mankai_portal_to_float( get_post_meta( $payment_id, $sk, true ) );
	$paypal_rt    = mankai_portal_to_float( get_post_meta( $payment_id, $pk, true ) );
	$refund_total = $stripe_rt + $paypal_rt;
	$currency     = strtoupper( sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_currency', true ) ) );
	$tol          = mankai_portal_money_tolerance( $currency );
	$status       = sanitize_key( (string) get_post_meta( $payment_id, 'mankai_payment_status', true ) );

	if ( $refund_total <= $tol ) {
		if ( 'refunded' === $status ) {
			update_post_meta( $payment_id, 'mankai_payment_status', 'completed' );
		}
		return;
	}

	$net = mankai_portal_payment_get_net_applied_amount( $payment_id );

	if ( $net <= $tol ) {
		if ( 'refunded' !== $status ) {
			update_post_meta( $payment_id, 'mankai_payment_status', 'refunded' );
		}
	} elseif ( 'refunded' === $status ) {
		// Partial refund on a payment previously marked refunded (e.g. corrected webhook totals).
		update_post_meta( $payment_id, 'mankai_payment_status', 'completed' );
	}
}

/**
 * Effective payment status for display: derives 'refunded' for completed payments
 * whose gateway refunds consumed the full amount, healing stale meta from refunds
 * recorded before status syncing existed.
 *
 * @param int $payment_id Payment post ID.
 * @return string Status slug ('' when unset).
 */
function mankai_portal_payment_get_effective_status( $payment_id ) {
	$payment_id = absint( $payment_id );
	if ( ! $payment_id ) {
		return '';
	}
	$status = sanitize_key( (string) get_post_meta( $payment_id, 'mankai_payment_status', true ) );
	if ( 'completed' !== $status ) {
		return $status;
	}

	$sk = defined( 'MANKAI_PORTAL_STRIPE_REFUND_TOTAL_META' ) ? MANKAI_PORTAL_STRIPE_REFUND_TOTAL_META : 'mankai_stripe_refund_total';
	$pk = defined( 'MANKAI_PORTAL_PAYPAL_REFUND_TOTAL_META' ) ? MANKAI_PORTAL_PAYPAL_REFUND_TOTAL_META : 'mankai_paypal_refund_total';

	$stripe_rt    = mankai_portal_to_float( get_post_meta( $payment_id, $sk, true ) );
	$paypal_rt    = mankai_portal_to_float( get_post_meta( $payment_id, $pk, true ) );
	$refund_total = $stripe_rt + $paypal_rt;
	$currency     = strtoupper( sanitize_text_field( (string) get_post_meta( $payment_id, 'mankai_currency', true ) ) );
	$tol          = mankai_portal_money_tolerance( $currency );
	if ( $refund_total <= $tol ) {
		return $status;
	}

	if ( mankai_portal_payment_get_net_applied_amount( $payment_id ) <= $tol ) {
		update_post_meta( $payment_id, 'mankai_payment_status', 'refunded' );
		return 'refunded';
	}

	return $status;
}

add_action( 'admin_init', 'mankai_portal_migrate_lock_billable_snapshots', 99 );
/**
 * Locks a billable-total snapshot on entities that have a completed payment, once.
 *
 * @return void
 */
function mankai_portal_migrate_lock_billable_snapshots() {
	$opt = 'mankai_portal_billable_snapshot_migration_done';
	if ( get_option( $opt ) ) {
		return;
	}
	if ( ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return;
	}
	global $wpdb;
	$entity_ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT pm.meta_value
		 FROM {$wpdb->postmeta} pm
		 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = %s AND p.post_status = 'publish'
		 INNER JOIN {$wpdb->postmeta} ps ON ps.post_id = pm.post_id AND ps.meta_key = 'mankai_payment_status' AND ps.meta_value = 'completed'
		 WHERE pm.meta_key = 'mankai_project_id' AND pm.meta_value != '' AND pm.meta_value != '0'",
			MANKAI_PORTAL_PAYMENT_CPT
		)
	);
	if ( $entity_ids ) {
		foreach ( $entity_ids as $eid ) {
			$eid = absint( $eid );
			if ( $eid && get_post( $eid ) ) {
				$existing = get_post_meta( $eid, 'mankai_billable_total_snapshot', true );
				if ( '' === $existing || false === $existing ) {
					mankai_portal_lock_entity_billable_total( $eid );
				}
			}
		}
	}
	update_option( $opt, 1, false );
}

add_action( 'admin_init', 'mankai_portal_migrate_finance_charge_snapshots', 100 );
/**
 * Stores a finance-charge snapshot on entities that already have a billable-total snapshot, once.
 *
 * @return void
 */
function mankai_portal_migrate_finance_charge_snapshots() {
	$opt = 'mankai_portal_finance_charge_snapshot_migration_done';
	if ( get_option( $opt ) ) {
		return;
	}
	global $wpdb;
	$entity_ids = $wpdb->get_col(
		"SELECT DISTINCT post_id FROM {$wpdb->postmeta}
		 WHERE meta_key = 'mankai_billable_total_snapshot'
		 AND meta_value != '' AND meta_value != '0'"
	);
	if ( $entity_ids ) {
		foreach ( $entity_ids as $eid ) {
			$eid = absint( $eid );
			if ( ! $eid ) {
				continue;
			}
			$existing_fc = get_post_meta( $eid, 'mankai_finance_charge_snapshot', true );
			if ( '' !== $existing_fc && false !== $existing_fc ) {
				continue;
			}
			$fin = mankai_portal_round_money( (float) mankai_portal_calc_finance_charge_amount( $eid ) );
			update_post_meta( $eid, 'mankai_finance_charge_snapshot', (string) $fin );
		}
	}
	update_option( $opt, 1, false );
}

/**
 * Whether this post may store invoice reminder meta (session or standalone invoice account).
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function mankai_portal_invoice_account_supports_reminder_meta( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return false;
	}
	$pt = get_post_type( $post_id );
	if ( ! $pt ) {
		return false;
	}
	$allowed = array_filter(
		array(
			defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : '',
			defined( 'MANKAI_PORTAL_INVOICE_CPT' ) ? MANKAI_PORTAL_INVOICE_CPT : '',
		)
	);
	return in_array( $pt, $allowed, true );
}

/**
 * Record that a payment reminder was sent (manual hub or MiniBrain).
 *
 * @param int $entity_id Post ID.
 */
function mankai_portal_invoice_account_record_last_reminder_sent( $entity_id ) {
	if ( ! defined( 'MANKAI_PORTAL_INVOICE_LAST_REMINDER_META' ) ) {
		return;
	}
	$entity_id = absint( $entity_id );
	if ( ! $entity_id || ! mankai_portal_invoice_account_supports_reminder_meta( $entity_id ) ) {
		return;
	}
	update_post_meta( $entity_id, MANKAI_PORTAL_INVOICE_LAST_REMINDER_META, time() );
}

/**
 * Unix timestamp of last recorded payment reminder, or 0.
 *
 * @param int $entity_id Post ID.
 * @return int
 */
function mankai_portal_invoice_account_get_last_reminder_sent( $entity_id ) {
	if ( ! defined( 'MANKAI_PORTAL_INVOICE_LAST_REMINDER_META' ) ) {
		return 0;
	}
	$raw = get_post_meta( absint( $entity_id ), MANKAI_PORTAL_INVOICE_LAST_REMINDER_META, true );
	return $raw ? absint( $raw ) : 0;
}
