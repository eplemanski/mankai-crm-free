<?php
/**
 * Money review: the rows everything else adds up, read once per request.
 *
 * Money in is every payment the studio received (status completed; refunded
 * ones too, for the refund figures), on the day it was paid in the studio's own
 * timezone, net of Stripe and PayPal refunds. That includes payments kept off
 * an invoice's balance (planning fees, gallery extras, older print orders):
 * they are money received all the same. A gift card counts when it's spent (a
 * gift-card payment), not when it's sold, since a sale makes no payment.
 * Expenses are the expense records, on their expense date, in the currency of
 * the account they're filed under. The Overview's Money card reads the same
 * rows (mankai_portal_money_review_months_back()), so the two always agree.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The currency the review adds up in: the site's own.
 *
 * @return string
 */
function mankai_portal_money_review_currency() {
	return function_exists( 'mankai_portal_rollup_default_currency' ) ? (string) mankai_portal_rollup_default_currency() : 'USD';
}

/**
 * Visit every published post of a type, a batch at a time (no cap, so nothing
 * is silently dropped on a big site).
 *
 * @param string               $post_type Post type.
 * @param callable             $visit     Receives each post ID.
 * @param array<string, mixed> $extra     Extra query args (meta_query).
 * @param callable|null        $prime     Receives each batch of IDs before they are visited, to warm the cache.
 * @return void
 */
function mankai_portal_money_review_walk( $post_type, callable $visit, array $extra = array(), $prime = null ) {
	$batch  = 400;
	$offset = 0;
	while ( true ) {
		$ids = get_posts(
			array(
				...$extra,
				'post_type'              => (string) $post_type,
				'post_status'            => 'publish',
				'posts_per_page'         => $batch,
				'offset'                 => $offset,
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
			)
		);
		if ( $prime && $ids ) {
			call_user_func( $prime, $ids );
		}
		foreach ( (array) $ids as $id ) {
			call_user_func( $visit, (int) $id );
		}
		if ( count( (array) $ids ) < $batch ) {
			return;
		}
		$offset += $batch;
	}
}

/**
 * Every payment received, as rows (see figures.php).
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_money_review_payments() {
	static $rows = null;
	if ( null !== $rows ) {
		return $rows;
	}
	$rows = array();
	mankai_portal_money_review_walk(
		defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ? MANKAI_PORTAL_PAYMENT_CPT : 'mankai_crm_payment',
		static function ( $pid ) use ( &$rows ) {
			$row = mankai_portal_money_review_payment_row( $pid );
			if ( null !== $row ) {
				$rows[] = $row;
			}
		},
		array(
			'meta_query' => array(
				array(
					'key'     => 'mankai_payment_status',
					'value'   => array( 'completed', 'refunded' ),
					'compare' => 'IN',
				),
			),
		),
		'mankai_portal_money_review_prime_payments'
	);
	return $rows;
}

/**
 * Load a batch of payments, what they paid for and who paid into the cache, so reading each row asks the database nothing.
 *
 * @param int[] $payment_ids Payment post IDs.
 * @return void
 */
function mankai_portal_money_review_prime_payments( array $payment_ids ) {
	$paid_for = mankai_portal_prime_records( $payment_ids, array( 'mankai_project_id' ) );
	mankai_portal_prime_records( $paid_for, array( mankai_portal_meta_key( 'session_id' ), 'mankai_invoice_source_project_id' ) );
	$payers = array();
	foreach ( $payment_ids as $payment_id ) {
		$payers[] = absint( get_post_meta( $payment_id, 'mankai_client_user_id', true ) );
	}
	mankai_portal_prime_users( $payers );
}

/**
 * One payment as a row, or null when it has no day it was paid.
 *
 * @param int $pid Payment post ID.
 * @return array<string,mixed>|null
 */
function mankai_portal_money_review_payment_row( $pid ) {
	$post = get_post( $pid );
	$day  = mankai_portal_money_review_paid_day( (string) get_post_meta( $pid, 'mankai_paid_at', true ), $post ? (string) $post->post_date : '' );
	if ( '' === $day ) {
		return null;
	}
	$refunded = function_exists( 'mankai_portal_payment_get_gateway_refund_total' ) ? (float) mankai_portal_payment_get_gateway_refund_total( $pid ) : 0.0;
	$gross    = function_exists( 'mankai_portal_payment_get_ledger_gross_amount' ) ? (float) mankai_portal_payment_get_ledger_gross_amount( $pid ) : (float) get_post_meta( $pid, 'mankai_amount', true );
	$net      = function_exists( 'mankai_portal_payment_get_net_applied_amount' ) ? (float) mankai_portal_payment_get_net_applied_amount( $pid ) : max( 0.0, $gross - $refunded );
	$for      = mankai_portal_money_review_what_for( $pid );
	$client   = absint( get_post_meta( $pid, 'mankai_client_user_id', true ) );
	return array(
		'id'          => (int) $pid,
		'date'        => $day,
		'net'         => round( $net, 2 ),
		'gross'       => round( $gross, 2 ),
		'refunded'    => round( $refunded, 2 ),
		'tax'         => $net > 0 && function_exists( 'mankai_portal_payment_get_allocated_sales_tax_amount' ) ? round( (float) mankai_portal_payment_get_allocated_sales_tax_amount( $pid ), 2 ) : 0.0,
		'cur'         => function_exists( 'mankai_portal_enhanced_entity_currency' ) ? (string) mankai_portal_enhanced_entity_currency( $pid ) : mankai_portal_money_review_currency(),
		'method'      => mankai_portal_money_review_normalize_method( (string) get_post_meta( $pid, 'mankai_payment_method', true ) ),
		'client'      => $client,
		'client_name' => mankai_portal_money_review_client_name( $client, (int) get_post_meta( $pid, 'mankai_project_id', true ) ),
		'session'     => $for['session'],
		'type'        => $for['label'],
		'kind'        => $for['kind'],
		'invoice'     => $for['invoice'],
	);
}

/**
 * The day a payment was made, Y-m-d in the studio's timezone. paid_at is
 * written as the site's local time ("Y-m-d H:i:s"), so its first ten
 * characters are the day; anything else typed in is read in the site's
 * timezone; with no paid_at, the day the payment was recorded.
 *
 * @param string $paid_at   Payment's paid_at.
 * @param string $post_date Payment's post_date (site-local).
 * @return string Y-m-d, or '' when neither can be read.
 */
function mankai_portal_money_review_paid_day( $paid_at, $post_date ) {
	foreach ( array( trim( (string) $paid_at ), trim( (string) $post_date ) ) as $value ) {
		if ( '' === $value || 0 === strpos( $value, '0000' ) ) {
			continue;
		}
		if ( preg_match( '/^(\d{4}-\d{2}-\d{2})/', $value, $m ) ) {
			return $m[1];
		}
		try {
			return ( new DateTimeImmutable( $value, function_exists( 'wp_timezone' ) ? wp_timezone() : null ) )->format( 'Y-m-d' );
		} catch ( Exception $e ) {
			continue;
		}
	}
	return '';
}

/**
 * What a payment paid for: its session type, print orders, gallery extras,
 * planning fees, an appointment, another invoice, or something else.
 *
 * @param int $pid Payment post ID.
 * @return array{label:string,kind:string,session:int,invoice:int}
 */
function mankai_portal_money_review_what_for( $pid ) {
	$category = sanitize_key( (string) get_post_meta( $pid, 'mankai_payment_category', true ) );
	$project  = absint( get_post_meta( $pid, 'mankai_project_id', true ) );
	$type     = $project ? (string) get_post_type( $project ) : '';
	$as       = static function ( $label, $kind, $invoice = 0 ) {
		return array(
			'label'   => $label,
			'kind'    => $kind,
			'session' => 0,
			'invoice' => $invoice,
		);
	};
	if ( 'print_order' === $category ) {
		return $as( __( 'Print orders', 'mankai-crm' ), 'print' );
	}
	if ( 'selection_extras' === $category ) {
		return $as( __( 'Gallery extras', 'mankai-crm' ), 'extras' );
	}
	if ( 'planning_fee' === $category ) {
		return $as( __( 'Planning fees', 'mankai-crm' ), 'planning' );
	}
	if ( 'tip' === $category ) {
		// Its own row, so tips never inflate what a session type or an invoice brought in.
		return $as( __( 'Tips', 'mankai-crm' ), 'tip' );
	}
	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	if ( $session_cpt === $type ) {
		return array_merge( $as( '', 'session' ), mankai_portal_money_review_session_for( $project ) );
	}
	if ( ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) ? MANKAI_PORTAL_INVOICE_CPT : 'mankai_crm_invoice' ) !== $type ) {
		// A retainer taken before its session was made, or an account that no longer exists.
		return 'retainer' === $category ? $as( __( 'Retainers', 'mankai-crm' ), 'session' ) : $as( __( 'Other payments', 'mankai-crm' ), 'other' );
	}
	if ( 'print_order' === (string) get_post_meta( $project, 'mankai_invoice_type', true ) ) {
		return $as( __( 'Print orders', 'mankai-crm' ), 'print', $project );
	}
	if ( 'appointment' === (string) get_post_meta( $project, 'mankai_invoice_account_kind', true ) ) {
		return $as( __( 'Appointments', 'mankai-crm' ), 'appointment', $project );
	}
	// An invoice made for a session (its phases too) counts as that session's type.
	foreach ( array( 'session_id', 'mankai_invoice_source_project_id' ) as $key ) {
		$link = absint( get_post_meta( $project, mankai_portal_meta_key( $key ), true ) );
		if ( $link && in_array( get_post_type( $link ), array( $session_cpt ), true ) ) {
			return array_merge( $as( '', 'session', $project ), mankai_portal_money_review_session_for( $link ) );
		}
	}
	return $as( __( 'Other invoices', 'mankai-crm' ), 'invoice', $project );
}

/**
 * Whether an invoice bills one phase of a session (its session's balance already counts it).
 *
 * @param int $invoice_id Invoice post ID.
 * @return bool
 */
function mankai_portal_money_review_is_phase_invoice( $invoice_id ) {
	return 'project_milestone' === (string) get_post_meta( $invoice_id, 'mankai_invoice_type', true )
		|| 'project_milestone' === (string) get_post_meta( $invoice_id, 'mankai_invoice_account_category', true );
}

/**
 * A session's type name (cached per session).
 *
 * @param int $sid Session ID.
 * @return array{label:string,kind:string,session:int}
 */
function mankai_portal_money_review_session_for( $sid ) {
	static $names = array();
	if ( ! isset( $names[ $sid ] ) ) {
		$row           = function_exists( 'mankai_portal_session_type_row' ) ? (array) mankai_portal_session_type_row( $sid ) : array();
		$label         = trim( (string) ( $row['label'] ?? '' ) );
		$key           = (string) get_post_meta( $sid, 'mankai_session_type', true );
		$label         = '' !== $label ? $label : ( '' !== $key && function_exists( 'mankai_get_session_type_label' ) ? trim( (string) mankai_get_session_type_label( $key ) ) : '' );
		$names[ $sid ] = '' !== $label ? $label : __( 'Sessions', 'mankai-crm' );
	}
	return array(
		'label'   => $names[ $sid ],
		'kind'    => 'session',
		'session' => (int) $sid,
	);
}

/**
 * The name to show for whoever paid (cached): the client's account name, else
 * the name on the invoice or session the payment was for.
 *
 * @param int $uid     Client user ID (0 when none).
 * @param int $project What the payment was for.
 * @return string
 */
function mankai_portal_money_review_client_name( $uid, $project ) {
	static $names = array();
	$key          = $uid > 0 ? 'u' . $uid : 'p' . $project;
	if ( isset( $names[ $key ] ) ) {
		return $names[ $key ];
	}
	$name = '';
	if ( $uid > 0 ) {
		$user = get_userdata( $uid );
		$name = $user ? trim( (string) $user->display_name ) : '';
	}
	if ( '' === $name && $project > 0 && function_exists( 'mankai_portal_invoice_document_get_recipient' ) ) {
		$who  = (array) mankai_portal_invoice_document_get_recipient( $project );
		$name = trim( (string) ( $who['name'] ?? '' ) );
	}
	$names[ $key ] = $name;
	return $name;
}

/**
 * A payment method in its one spelling (card, stripe, paypal, cash, check,
 * bank_transfer, gift_card, manual, other).
 *
 * @param string $raw Stored method.
 * @return string
 */
function mankai_portal_money_review_normalize_method( $raw ) {
	if ( function_exists( 'mankai_portal_admin_finance_pr_normalize_payment_method' ) ) {
		return sanitize_key( (string) mankai_portal_admin_finance_pr_normalize_payment_method( $raw ) );
	}
	return sanitize_key( (string) $raw );
}

/**
 * A payment method's name.
 *
 * @param string $key From mankai_portal_money_review_normalize_method().
 * @return string
 */
function mankai_portal_money_review_method_label( $key ) {
	if ( '' === $key || 'other' === $key ) {
		return __( 'Other', 'mankai-crm' );
	}
	if ( function_exists( 'mankai_portal_admin_finance_pr_payment_method_label' ) ) {
		return (string) mankai_portal_admin_finance_pr_payment_method_label( $key );
	}
	$labels = array(
		'stripe'        => 'Stripe',
		'paypal'        => 'PayPal',
		'card'          => __( 'Card', 'mankai-crm' ),
		'cash'          => __( 'Cash', 'mankai-crm' ),
		'check'         => __( 'Check', 'mankai-crm' ),
		'bank_transfer' => __( 'Bank transfer', 'mankai-crm' ),
		'gift_card'     => __( 'Gift card', 'mankai-crm' ),
		'manual'        => __( 'Manual', 'mankai-crm' ),
	);
	return $labels[ $key ] ?? ucfirst( str_replace( '_', ' ', $key ) );
}

/**
 * Every expense, as rows (see figures.php).
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_money_review_expenses() {
	static $rows = null;
	if ( null !== $rows ) {
		return $rows;
	}
	$rows = array();
	if ( ! defined( 'MANKAI_PORTAL_EXPENSE_CPT' ) || ! post_type_exists( MANKAI_PORTAL_EXPENSE_CPT ) ) {
		return $rows;
	}
	mankai_portal_money_review_walk(
		MANKAI_PORTAL_EXPENSE_CPT,
		static function ( $eid ) use ( &$rows ) {
			$day    = (string) get_post_meta( $eid, 'mankai_expense_date', true );
			$amount = function_exists( 'mankai_portal_to_float' ) ? (float) mankai_portal_to_float( get_post_meta( $eid, 'mankai_amount', true ) ) : (float) get_post_meta( $eid, 'mankai_amount', true );
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}/', $day ) || $amount <= 0 ) {
				return;
			}
			$account = absint( get_post_meta( $eid, 'mankai_invoice_account_id', true ) );
			$rows[]  = array(
				'id'       => (int) $eid,
				'date'     => substr( $day, 0, 10 ),
				'amount'   => round( $amount, 2 ),
				'cur'      => $account > 0 && function_exists( 'mankai_portal_enhanced_entity_currency' ) ? (string) mankai_portal_enhanced_entity_currency( $account ) : mankai_portal_money_review_currency(),
				'category' => sanitize_key( (string) get_post_meta( $eid, 'mankai_category', true ) ),
				'title'    => (string) get_post_field( 'post_title', $eid, 'raw' ),
			);
		},
		array(),
		'mankai_portal_money_review_prime_expenses'
	);
	return $rows;
}

/**
 * Load a batch of expenses and the accounts they are filed under into the cache.
 *
 * @param int[] $expense_ids Expense post IDs.
 * @return void
 */
function mankai_portal_money_review_prime_expenses( array $expense_ids ) {
	mankai_portal_prime_records( $expense_ids, array( 'mankai_invoice_account_id' ) );
}

/**
 * Expense category names.
 *
 * @return array<string,string>
 */
function mankai_portal_money_review_category_labels() {
	if ( function_exists( 'mankai_portal_admin_expenses_category_labels' ) ) {
		return (array) mankai_portal_admin_expenses_category_labels();
	}
	return array(
		'travel'     => __( 'Travel', 'mankai-crm' ),
		'gear'       => __( 'Gear', 'mankai-crm' ),
		'software'   => __( 'Software', 'mankai-crm' ),
		'mileage'    => __( 'Mileage paid to others', 'mankai-crm' ),
		'meals'      => __( 'Meals', 'mankai-crm' ),
		'contractor' => __( 'Contractor', 'mankai-crm' ),
		'other'      => __( 'Other', 'mankai-crm' ),
	);
}

/**
 * What clients owe right now: open sessions and invoices with money left. A
 * phase invoice is left out, because its session's balance already counts it.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_money_review_invoices() {
	if ( ! function_exists( 'mankai_workspace_invoices_snapshot' ) ) {
		return array();
	}
	$rows = array();
	$snap = (array) mankai_workspace_invoices_snapshot();
	foreach ( (array) ( $snap['records'] ?? array() ) as $r ) {
		if ( ! is_array( $r ) || ! in_array( (string) ( $r['st'] ?? '' ), array( 'open', 'partial', 'overdue' ), true ) || (float) ( $r['rem'] ?? 0 ) <= 0 ) {
			continue;
		}
		if ( 'inv' === ( $r['k'] ?? '' ) && mankai_portal_money_review_is_phase_invoice( (int) $r['id'] ) ) {
			continue;
		}
		$rows[] = array(
			'id'          => (int) $r['id'],
			'number'      => (string) ( $r['n'] ?? '' ),
			'client_name' => (string) ( $r['cn'] ?? '' ),
			'due'         => (int) ( $r['due'] ?? 0 ) > 0 ? (string) wp_date( 'Y-m-d', (int) $r['due'] ) : '',
			'left'        => round( (float) $r['rem'], 2 ),
			'cur'         => strtoupper( (string) ( $r['cur'] ?? mankai_portal_money_review_currency() ) ),
		);
	}
	return $rows;
}

/**
 * Coupon uses in a range, from the activity log.
 *
 * @param string $start First day.
 * @param string $end   Last day.
 * @return array<int,array{date:string,code:string,discount:float,cur:string}>
 */
function mankai_portal_money_review_coupon_rows( $start, $end ) {
	global $wpdb;
	if ( ! function_exists( 'mankai_portal_activity_log_table_name' ) ) {
		return array();
	}
	$table = mankai_portal_activity_log_table_name();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own log table (name from its helper), read once per report.
	$found = $wpdb->get_results( $wpdb->prepare( "SELECT metadata, created_at FROM {$table} WHERE activity_type = %s AND created_at BETWEEN %s AND %s", 'coupon_redeemed', $start . ' 00:00:00', $end . ' 23:59:59' ), ARRAY_A );
	$rows  = array();
	foreach ( (array) $found as $found_row ) {
		$meta   = json_decode( (string) $found_row['metadata'], true );
		$meta   = is_array( $meta ) ? $meta : array();
		$rows[] = array(
			'date'     => substr( (string) $found_row['created_at'], 0, 10 ),
			'code'     => (string) ( $meta['coupon_code'] ?? '' ),
			'discount' => (float) ( $meta['discount'] ?? 0 ),
			'cur'      => strtoupper( '' !== (string) ( $meta['currency'] ?? '' ) ? (string) $meta['currency'] : mankai_portal_money_review_currency() ),
		);
	}
	return $rows;
}

/**
 * Gift cards: sold in a range (bought by a client, not issued by the studio),
 * spent in it (gift-card payments), and what's still on active cards now.
 *
 * @param string                         $start    First day.
 * @param string                         $end      Last day.
 * @param array<int,array<string,mixed>> $payments Payment rows in the range.
 * @param string                         $cur      Site currency.
 * @return array{sold:float,sold_count:int,redeemed:float,balance:float}
 */
function mankai_portal_money_review_gift( $start, $end, array $payments, $cur ) {
	$out = array(
		'sold'       => 0.0,
		'sold_count' => 0,
		'redeemed'   => 0.0,
		'balance'    => 0.0,
	);
	foreach ( function_exists( 'mankai_gc_get_all' ) ? (array) mankai_gc_get_all() : array() as $card ) {
		if ( ! is_array( $card ) || strtoupper( '' !== (string) ( $card['currency'] ?? '' ) ? (string) $card['currency'] : $cur ) !== $cur ) {
			continue;
		}
		$day = substr( (string) ( $card['created_at'] ?? '' ), 0, 10 );
		if ( '' !== (string) ( $card['txn_id'] ?? '' ) && $day >= $start && $day <= $end ) {
			$out['sold'] += (float) ( $card['original_value'] ?? 0 );
			++$out['sold_count'];
		}
		if ( ! empty( $card['active'] ) ) {
			$out['balance'] += max( 0.0, (float) ( $card['balance'] ?? 0 ) );
		}
	}
	foreach ( $payments as $row ) {
		if ( 'gift_card' === $row['method'] && strtoupper( (string) $row['cur'] ) === $cur ) {
			$out['redeemed'] += (float) $row['net'];
		}
	}
	return array_map(
		static function ( $v ) {
			return is_float( $v ) ? round( $v, 2 ) : $v;
		},
		$out
	);
}

/**
 * Sessions booked in a range (the Overview's own count): all of them, the ones
 * booked online, and how many of each type.
 *
 * @param string $start First day.
 * @param string $end   Last day.
 * @return array{count:int,online:int,types:array<string,int>}
 */
function mankai_portal_money_review_bookings( $start, $end ) {
	static $cache = array();
	if ( isset( $cache[ $start . $end ] ) ) {
		return $cache[ $start . $end ];
	}
	$out = array(
		'count'  => 0,
		'online' => 0,
		'types'  => array(),
	);
	if ( function_exists( 'mankai_dashboard_overview_booked_session_ids' ) ) {
		$ids           = mankai_dashboard_overview_booked_session_ids( $start, $end, false );
		$out['count']  = count( $ids );
		$out['online'] = count( mankai_dashboard_overview_booked_session_ids( $start, $end, true ) );
		foreach ( $ids as $sid ) {
			$label                  = mankai_portal_money_review_session_for( (int) $sid )['label'];
			$out['types'][ $label ] = ( $out['types'][ $label ] ?? 0 ) + 1;
		}
	}
	$cache[ $start . $end ] = $out;
	return $out;
}

/**
 * The first year with a payment or an expense in it.
 *
 * @param int $fallback Year to use when there is nothing yet.
 * @return int
 */
function mankai_portal_money_review_first_year( $fallback ) {
	$first = (int) $fallback;
	foreach ( array_merge( mankai_portal_money_review_payments(), mankai_portal_money_review_expenses() ) as $row ) {
		$first = min( $first, (int) substr( (string) $row['date'], 0, 4 ) );
	}
	return max( 2000, $first );
}
