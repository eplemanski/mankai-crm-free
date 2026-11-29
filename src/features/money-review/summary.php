<?php
/**
 * Money review: everything the page and the review PDF show for one range, put
 * together from the ledger (ledger.php) with the arithmetic in figures.php.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/deductions.php';

/**
 * Today in the studio's own timezone, Y-m-d.
 *
 * @return string
 */
function mankai_portal_money_review_today() {
	return (string) current_time( 'Y-m-d' );
}

/**
 * The summary for the last $days days (12 calendar months for 365).
 *
 * @param int $days 30, 90 or 365.
 * @return array<string,mixed>
 */
function mankai_portal_money_review_summary( $days ) {
	static $cache = array();
	$range        = mankai_portal_deck_range_for( mankai_portal_money_review_requested_days( $days ), mankai_portal_money_review_today() );
	$key          = $range['days'] . $range['end'];
	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}
	$cur      = mankai_portal_money_review_currency();
	$all      = mankai_portal_money_review_payments();
	$payments = mankai_portal_money_review_between( $all, $range['start'], $range['end'] );
	$expenses = mankai_portal_money_review_between( mankai_portal_money_review_expenses(), $range['start'], $range['end'] );
	$period   = mankai_portal_money_review_period( $payments, $expenses, $range['start'], $range['end'], $cur, 'lines' );
	$before   = mankai_portal_money_review_sum( mankai_portal_money_review_between( $all, $range['prev_start'], $range['prev_end'] ), 'net', $cur );
	$uses     = mankai_portal_money_review_coupon_rows( $range['start'], $range['end'] );

	$cache[ $key ]                = array_merge(
		$period,
		array(
			'range'           => $range,
			'change'          => mankai_portal_deck_change( $period['in']['total'], $before['total'] ),
			'clients'         => mankai_portal_money_review_group( $period['paid'], 'net', $cur, 'mankai_portal_money_review_client_key' ),
			'returning'       => mankai_portal_money_review_returning( $period['paid'], $all, $range['start'] ),
			'owed'            => mankai_portal_money_review_aging( mankai_portal_money_review_invoices(), $range['end'], $cur ),
			'coupons'         => mankai_portal_money_review_coupon_uses( $uses, $cur ),
			'coupon_discount' => mankai_portal_money_review_sum( $uses, 'discount', $cur )['total'],
			'gift'            => mankai_portal_money_review_gift( $range['start'], $range['end'], $payments, $cur ),
			'booked'          => mankai_portal_money_review_bookings( $range['start'], $range['end'] ),
			'funnel'          => mankai_portal_money_review_funnel( $range['start'], $range['end'] ),
			'last'            => mankai_portal_money_review_latest( $all ),
		)
	);
	$cache[ $key ]['per_session'] = mankai_portal_money_review_per_session( $cache[ $key ]['types'] );
	return $cache[ $key ];
}

/**
 * Money in, sales tax and money out for each of the last $months calendar
 * months (this one included), for the Overview's Money card. Other currencies
 * are totalled in by_currency for the card to name.
 *
 * @param int $months Months, this one included.
 * @return array{series:array<int,array{key:string,label:string,income:float,tax:float,expense:float}>,currency:string,by_currency:array<string,array{income:float,expense:float}>}
 */
function mankai_portal_money_review_months_back( $months ) {
	$today = mankai_portal_money_review_today();
	$first = gmdate( 'Y-m-01', (int) strtotime( substr( $today, 0, 7 ) . '-01 12:00:00 UTC -' . ( max( 1, (int) $months ) - 1 ) . ' months' ) );
	$cur   = mankai_portal_money_review_currency();
	$f     = mankai_portal_money_review_period(
		mankai_portal_money_review_between( mankai_portal_money_review_payments(), $first, $today ),
		mankai_portal_money_review_between( mankai_portal_money_review_expenses(), $first, $today ),
		$first,
		$today,
		$cur,
		'none'
	);
	$out   = array(
		'series'      => array(),
		'currency'    => $cur,
		'by_currency' => array(),
	);
	foreach ( mankai_portal_money_review_months( $f ) as $month ) {
		$out['series'][] = array(
			'key'     => substr( $month['start'], 0, 7 ),
			'label'   => mankai_portal_deck_day( $month['start'], 'M' ),
			'income'  => (float) $month['in'],
			'tax'     => mankai_portal_money_review_sum( mankai_portal_money_review_between( $f['paid'], $month['start'], $month['end'] ), 'tax', $cur )['total'],
			'expense' => (float) $month['out'],
		);
	}
	$sums = array(
		'income'  => $f['in'],
		'expense' => $f['out'],
	);
	foreach ( $sums as $field => $sum ) {
		foreach ( array( $cur => $sum['total'] ) + $sum['other'] as $code => $amount ) {
			$out['by_currency'][ $code ]           = $out['by_currency'][ $code ] ?? array(
				'income'  => 0.0,
				'expense' => 0.0,
			);
			$out['by_currency'][ $code ][ $field ] = (float) $amount;
		}
	}
	return $out;
}

/**
 * The money figures for any stretch of days (the page's range, a month, a
 * quarter, a year): in, out, the chart, and the groupings.
 *
 * @param array<int,array<string,mixed>> $payments Payment rows in the stretch.
 * @param array<int,array<string,mixed>> $expenses Expense rows in the stretch.
 * @param string                         $start    First day.
 * @param string                         $end      Last day.
 * @param string                         $cur      Site currency.
 * @param string                         $claims   Deductions: full (the reports), lines (the page), none (the Overview card).
 * @return array<string,mixed>
 */
function mankai_portal_money_review_period( array $payments, array $expenses, $start, $end, $cur, $claims = 'full' ) {
	// A payment refunded in full is kept for the refund figures, not counted as money in.
	$paid    = array_values(
		array_filter(
			$payments,
			static function ( $row ) {
				return (float) $row['net'] > 0;
			}
		)
	);
	$refunds = array_values(
		array_filter(
			$payments,
			static function ( $row ) use ( $cur ) {
				return (float) $row['refunded'] > 0 && strtoupper( (string) $row['cur'] ) === $cur;
			}
		)
	);
	$in      = mankai_portal_money_review_sum( $paid, 'net', $cur );
	$out     = mankai_portal_money_review_sum( $expenses, 'amount', $cur );
	$buckets = mankai_portal_money_review_buckets( $start, $end );
	$series  = mankai_portal_money_review_series( $paid, $expenses, $buckets['buckets'], $cur );
	$biggest = null;
	foreach ( $paid as $row ) {
		if ( strtoupper( (string) $row['cur'] ) === $cur && ( null === $biggest || (float) $row['net'] > (float) $biggest['net'] ) ) {
			$biggest = $row;
		}
	}
	return array(
		'currency'     => $cur,
		'start'        => $start,
		'end'          => $end,
		'payments'     => $payments,
		'paid'         => $paid,
		'expense_rows' => $expenses,
		'in'           => $in,
		'out'          => $out,
		'kept'         => round( $in['total'] - $out['total'], 2 ),
		'gross'        => mankai_portal_money_review_sum( $payments, 'gross', $cur )['total'],
		'refunded'     => mankai_portal_money_review_sum( $refunds, 'refunded', $cur )['total'],
		'refund_count' => count( $refunds ),
		'tax'          => mankai_portal_money_review_sum( $paid, 'tax', $cur )['total'],
		'unit'         => $buckets['unit'],
		'series'       => $series,
		'biggest'      => $biggest,
		'categories'   => mankai_portal_money_review_group( $expenses, 'amount', $cur, 'mankai_portal_money_review_category_key' ),
		'types'        => mankai_portal_money_review_types( $paid, $cur ),
		'methods'      => mankai_portal_money_review_group( $paid, 'net', $cur, 'mankai_portal_money_review_method_key' ),
		// What the studio can claim beside the money (mileage), never part of out or kept.
		'deductions'   => 'none' === $claims ? array() : mankai_portal_money_review_deductions( $start, $end, $cur, 'full' === $claims ),
	);
}

/**
 * Group key for a payment's client.
 *
 * @param array<string,mixed> $row Payment row.
 * @return array{0:string,1:string}
 */
function mankai_portal_money_review_client_key( array $row ) {
	$name = trim( (string) $row['client_name'] );
	if ( (int) $row['client'] > 0 ) {
		return array( 'u' . (int) $row['client'], '' !== $name ? $name : __( 'A client', 'mankai-crm' ) );
	}
	return array( '' !== $name ? 'n' . strtolower( $name ) : '', $name );
}

/**
 * Group key for an expense's category.
 *
 * @param array<string,mixed> $row Expense row.
 * @return array{0:string,1:string}
 */
function mankai_portal_money_review_category_key( array $row ) {
	$key    = '' !== (string) $row['category'] ? (string) $row['category'] : 'other';
	$labels = mankai_portal_money_review_category_labels();
	if ( ! isset( $labels[ $key ] ) && function_exists( 'mankai_portal_admin_expenses_category_label' ) ) {
		// A category an import, the quote conversion or an extension stored: the name the expenses list gives it.
		return array( $key, mankai_portal_admin_expenses_category_label( $key, $labels ) );
	}
	return array( $key, $labels[ $key ] ?? ucfirst( str_replace( array( '_', '-' ), ' ', $key ) ) );
}

/**
 * Group key for a payment's method.
 *
 * @param array<string,mixed> $row Payment row.
 * @return array{0:string,1:string}
 */
function mankai_portal_money_review_method_key( array $row ) {
	$key = '' !== (string) $row['method'] ? (string) $row['method'] : 'other';
	return array( $key, mankai_portal_money_review_method_label( $key ) );
}

/**
 * Money in by what it paid for: each session type, print orders, the rest;
 * each with how many different sessions it came from.
 *
 * @param array<int,array<string,mixed>> $paid Payment rows.
 * @param string                         $cur  Site currency.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_money_review_types( array $paid, $cur ) {
	$groups   = mankai_portal_money_review_group(
		$paid,
		'net',
		$cur,
		static function ( $row ) {
			return array( (string) $row['type'], (string) $row['type'] );
		}
	);
	$sessions = array();
	foreach ( $paid as $row ) {
		if ( (int) ( $row['session'] ?? 0 ) > 0 && strtoupper( (string) $row['cur'] ) === $cur ) {
			$sessions[ (string) $row['type'] ][ (int) $row['session'] ] = true;
		}
	}
	foreach ( $groups as $i => $group ) {
		$groups[ $i ]['sessions'] = isset( $sessions[ $group['key'] ] ) ? count( $sessions[ $group['key'] ] ) : 0;
	}
	return $groups;
}

/**
 * Average money in per session paid for (0 when no payment names a session).
 *
 * @param array<int,array<string,mixed>> $types From mankai_portal_money_review_types().
 * @return float
 */
function mankai_portal_money_review_per_session( array $types ) {
	$money    = 0.0;
	$sessions = 0;
	foreach ( $types as $type ) {
		if ( (int) $type['sessions'] > 0 ) {
			$money    += (float) $type['total'];
			$sessions += (int) $type['sessions'];
		}
	}
	return $sessions > 0 ? round( $money / $sessions, 2 ) : 0.0;
}

/**
 * The most recent payment of all (null when there is none).
 *
 * @param array<int,array<string,mixed>> $all Every payment row.
 * @return array<string,mixed>|null
 */
function mankai_portal_money_review_latest( array $all ) {
	$last = null;
	foreach ( $all as $row ) {
		if ( (float) $row['net'] > 0 && ( null === $last || (string) $row['date'] > (string) $last['date'] || ( $row['date'] === $last['date'] && (int) $row['id'] > (int) $last['id'] ) ) ) {
			$last = $row;
		}
	}
	return $last;
}

/**
 * Inquiries, quotes and bookings in a range, and website visitors when Koko
 * Analytics is running (the Website analytics page reads the same numbers).
 *
 * @param string $start First day.
 * @param string $end   Last day.
 * @return array{visitors:int|null,inquiries:int,quoted:int,booked:int}
 */
function mankai_portal_money_review_funnel( $start, $end ) {
	$crm      = function_exists( 'mankai_portal_analytics_crm_funnel' ) ? mankai_portal_analytics_crm_funnel( $start, $end ) : array(
		'inquiries' => 0,
		'quoted'    => 0,
	);
	$visitors = null;
	if ( function_exists( 'mankai_portal_analytics_connected' ) && mankai_portal_analytics_connected() && function_exists( 'mankai_portal_analytics_koko_totals' ) ) {
		$totals   = mankai_portal_analytics_koko_totals( $start, $end );
		$visitors = is_array( $totals ) ? (int) $totals['visitors'] : null;
	}
	$booked = mankai_portal_money_review_bookings( $start, $end );
	return array(
		'visitors'  => $visitors,
		'inquiries' => (int) $crm['inquiries'],
		'quoted'    => (int) $crm['quoted'],
		'booked'    => (int) $booked['count'],
	);
}
