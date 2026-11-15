<?php
/**
 * Money review: the arithmetic. Plain functions over plain rows, so the page,
 * the PDFs, the CSV and the tests all read the same numbers. The rows come from
 * ledger.php:
 *   payment  id, date (Y-m-d, the studio's own day), net, gross, refunded, tax,
 *            cur, method, client, client_name, type, kind, invoice
 *   expense  id, date, amount, cur, category, title
 *   invoice  id, number, client_name, due (Y-m-d or ''), left, cur
 * Money is only ever added up inside one currency: the site's. Other
 * currencies are totalled on the side so the page can name them.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The rows dated inside a range, both ends included. Dates are Y-m-d strings,
 * so comparing them as strings compares days.
 *
 * @param array<int,array<string,mixed>> $rows  Rows with a date.
 * @param string                         $start First day.
 * @param string                         $end   Last day.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_money_review_between( array $rows, $start, $end ) {
	$out = array();
	foreach ( $rows as $row ) {
		$day = (string) ( $row['date'] ?? '' );
		if ( '' !== $day && $day >= $start && $day <= $end ) {
			$out[] = $row;
		}
	}
	return $out;
}

/**
 * Add up one field in the site currency; other currencies are summed apart.
 *
 * @param array<int,array<string,mixed>> $rows     Rows.
 * @param string                         $field    Field to add.
 * @param string                         $currency Site currency.
 * @return array{total:float,count:int,other:array<string,float>}
 */
function mankai_portal_money_review_sum( array $rows, $field, $currency ) {
	$total = 0.0;
	$count = 0;
	$other = array();
	foreach ( $rows as $row ) {
		$amount = (float) ( $row[ $field ] ?? 0 );
		$code   = strtoupper( (string) ( $row['cur'] ?? $currency ) );
		if ( $code !== $currency ) {
			$other[ $code ] = ( $other[ $code ] ?? 0.0 ) + $amount;
			continue;
		}
		$total += $amount;
		++$count;
	}
	return array(
		'total' => round( $total, 2 ),
		'count' => $count,
		'other' => array_filter(
			array_map(
				static function ( $v ) {
					return round( $v, 2 );
				},
				$other
			)
		),
	);
}

/**
 * The chart's steps for a range: one per day up to a month, one per week up to
 * three months, one per calendar month beyond that.
 *
 * @param string $start First day.
 * @param string $end   Last day.
 * @return array{unit:string,buckets:array<int,array{start:string,end:string}>}
 */
function mankai_portal_money_review_buckets( $start, $end ) {
	$first = strtotime( $start . ' 12:00:00 UTC' );
	$last  = strtotime( $end . ' 12:00:00 UTC' );
	if ( false === $first || false === $last || $last < $first ) {
		return array(
			'unit'    => 'day',
			'buckets' => array(),
		);
	}
	$days    = (int) round( ( $last - $first ) / DAY_IN_SECONDS ) + 1;
	$unit    = $days <= 31 ? 'day' : ( $days <= 92 ? 'week' : 'month' );
	$buckets = array();
	if ( 'month' === $unit ) {
		$month = gmdate( 'Y-m-01', $first );
		while ( $month <= $end ) {
			$next      = gmdate( 'Y-m-d', (int) strtotime( $month . ' 12:00:00 UTC +1 month' ) );
			$buckets[] = array(
				'start' => max( $start, $month ),
				'end'   => min( $end, gmdate( 'Y-m-d', (int) strtotime( $next . ' 12:00:00 UTC' ) - DAY_IN_SECONDS ) ),
			);
			$month     = $next;
		}
	} else {
		$step = 'week' === $unit ? 7 : 1;
		for ( $ts = $first; $ts <= $last; $ts += $step * DAY_IN_SECONDS ) {
			$buckets[] = array(
				'start' => gmdate( 'Y-m-d', $ts ),
				'end'   => gmdate( 'Y-m-d', (int) min( $last, $ts + ( $step - 1 ) * DAY_IN_SECONDS ) ),
			);
		}
	}
	return array(
		'unit'    => $unit,
		'buckets' => $buckets,
	);
}

/**
 * Money in and out for each step of the chart, in the site currency.
 *
 * @param array<int,array<string,mixed>>            $payments Payment rows.
 * @param array<int,array<string,mixed>>            $expenses Expense rows.
 * @param array<int,array{start:string,end:string}> $buckets  From mankai_portal_money_review_buckets().
 * @param string                                    $currency Site currency.
 * @return array<int,array{start:string,end:string,in:float,out:float}>
 */
function mankai_portal_money_review_series( array $payments, array $expenses, array $buckets, $currency ) {
	$series = array();
	foreach ( $buckets as $bucket ) {
		$series[] = array(
			'start' => $bucket['start'],
			'end'   => $bucket['end'],
			'in'    => mankai_portal_money_review_sum( mankai_portal_money_review_between( $payments, $bucket['start'], $bucket['end'] ), 'net', $currency )['total'],
			'out'   => mankai_portal_money_review_sum( mankai_portal_money_review_between( $expenses, $bucket['start'], $bucket['end'] ), 'amount', $currency )['total'],
		);
	}
	return $series;
}

/**
 * Totals grouped by something (a session type, a client, a category), largest first.
 *
 * @param array<int,array<string,mixed>> $rows     Rows.
 * @param string                         $field    Field to add.
 * @param string                         $currency Site currency.
 * @param callable                       $key_of   Row => array( key, label ); a '' key skips the row.
 * @return array<int,array{key:string,label:string,total:float,count:int}>
 */
function mankai_portal_money_review_group( array $rows, $field, $currency, callable $key_of ) {
	$groups = array();
	foreach ( $rows as $row ) {
		if ( strtoupper( (string) ( $row['cur'] ?? $currency ) ) !== $currency ) {
			continue;
		}
		list( $key, $label ) = call_user_func( $key_of, $row );
		$key                 = (string) $key;
		if ( '' === $key ) {
			continue;
		}
		if ( ! isset( $groups[ $key ] ) ) {
			$groups[ $key ] = array(
				'key'   => $key,
				'label' => (string) $label,
				'total' => 0.0,
				'count' => 0,
			);
		}
		$groups[ $key ]['total'] += (float) ( $row[ $field ] ?? 0 );
		++$groups[ $key ]['count'];
	}
	$groups = array_values( $groups );
	foreach ( $groups as $i => $group ) {
		$groups[ $i ]['total'] = round( $group['total'], 2 );
	}
	usort(
		$groups,
		static function ( $a, $b ) {
			if ( $a['total'] !== $b['total'] ) {
				return $b['total'] <=> $a['total'];
			}
			return $a['count'] !== $b['count'] ? $b['count'] <=> $a['count'] : strcmp( $a['label'], $b['label'] );
		}
	);
	return $groups;
}

/**
 * The step of the chart that brought in the most (null when nothing came in).
 *
 * @param array<int,array{start:string,end:string,in:float,out:float}> $series From mankai_portal_money_review_series().
 * @return array{start:string,end:string,in:float,out:float}|null
 */
function mankai_portal_money_review_best( array $series ) {
	$best = null;
	foreach ( $series as $step ) {
		if ( (float) $step['in'] > 0 && ( null === $best || (float) $step['in'] > (float) $best['in'] ) ) {
			$best = $step;
		}
	}
	return $best;
}

/**
 * What's owed on a day, by how late it is. An invoice with nothing left, or in
 * another currency, isn't counted (other currencies are summed apart).
 *
 * @param array<int,array<string,mixed>> $invoices Invoice rows.
 * @param string                         $today    Y-m-d.
 * @param string                         $currency Site currency.
 * @return array{total:float,count:int,late:float,late_count:int,soon:float,buckets:array<string,array{total:float,count:int}>,late_list:array<int,array<string,mixed>>,other:array<string,float>}
 */
function mankai_portal_money_review_aging( array $invoices, $today, $currency ) {
	$buckets  = array(
		'not_due' => array(
			'total' => 0.0,
			'count' => 0,
		),
		'late_30' => array(
			'total' => 0.0,
			'count' => 0,
		),
		'late_60' => array(
			'total' => 0.0,
			'count' => 0,
		),
		'late_61' => array(
			'total' => 0.0,
			'count' => 0,
		),
	);
	$today_ts = (int) strtotime( $today . ' 12:00:00 UTC' );
	$soon_end = gmdate( 'Y-m-d', $today_ts + 30 * DAY_IN_SECONDS );
	$out      = array(
		'total'      => 0.0,
		'count'      => 0,
		'late'       => 0.0,
		'late_count' => 0,
		'soon'       => 0.0,
		'late_list'  => array(),
		'other'      => array(),
	);
	foreach ( $invoices as $invoice ) {
		$left = round( (float) ( $invoice['left'] ?? 0 ), 2 );
		if ( $left <= 0 ) {
			continue;
		}
		$code = strtoupper( (string) ( $invoice['cur'] ?? $currency ) );
		if ( $code !== $currency ) {
			$out['other'][ $code ] = round( ( $out['other'][ $code ] ?? 0.0 ) + $left, 2 );
			continue;
		}
		$due                       = (string) ( $invoice['due'] ?? '' );
		$late                      = ( '' !== $due && $due < $today ) ? (int) round( ( $today_ts - (int) strtotime( $due . ' 12:00:00 UTC' ) ) / DAY_IN_SECONDS ) : 0;
		$key                       = 0 === $late ? 'not_due' : ( $late <= 30 ? 'late_30' : ( $late <= 60 ? 'late_60' : 'late_61' ) );
		$buckets[ $key ]['total'] += $left;
		++$buckets[ $key ]['count'];
		$out['total'] += $left;
		++$out['count'];
		if ( $late > 0 ) {
			$out['late'] += $left;
			++$out['late_count'];
			$out['late_list'][] = array_merge( $invoice, array( 'days_late' => $late ) );
		} elseif ( '' !== $due && $due <= $soon_end ) {
			$out['soon'] += $left;
		}
	}
	foreach ( $buckets as $key => $bucket ) {
		$buckets[ $key ]['total'] = round( $bucket['total'], 2 );
	}
	usort(
		$out['late_list'],
		static function ( $a, $b ) {
			return $a['days_late'] !== $b['days_late'] ? $b['days_late'] <=> $a['days_late'] : (float) $b['left'] <=> (float) $a['left'];
		}
	);
	$out['total']   = round( $out['total'], 2 );
	$out['late']    = round( $out['late'], 2 );
	$out['soon']    = round( $out['soon'], 2 );
	$out['buckets'] = $buckets;
	return $out;
}

/**
 * Coupon uses counted by code, most used first, with the discount each gave.
 *
 * @param array<int,array<string,mixed>> $uses     Rows: date, code, discount, cur.
 * @param string                         $currency Site currency.
 * @return array<int,array{code:string,uses:int,discount:float}>
 */
function mankai_portal_money_review_coupon_uses( array $uses, $currency ) {
	$codes = array();
	foreach ( $uses as $use ) {
		$code = strtoupper( trim( (string) ( $use['code'] ?? '' ) ) );
		if ( '' === $code ) {
			continue;
		}
		if ( ! isset( $codes[ $code ] ) ) {
			$codes[ $code ] = array(
				'code'     => $code,
				'uses'     => 0,
				'discount' => 0.0,
			);
		}
		++$codes[ $code ]['uses'];
		if ( strtoupper( (string) ( $use['cur'] ?? $currency ) ) === $currency ) {
			$codes[ $code ]['discount'] = round( $codes[ $code ]['discount'] + (float) ( $use['discount'] ?? 0 ), 2 );
		}
	}
	$codes = array_values( $codes );
	usort(
		$codes,
		static function ( $a, $b ) {
			if ( $a['uses'] !== $b['uses'] ) {
				return $b['uses'] <=> $a['uses'];
			}
			return $a['discount'] !== $b['discount'] ? $b['discount'] <=> $a['discount'] : strcmp( $a['code'], $b['code'] );
		}
	);
	return $codes;
}

/**
 * How many of the clients who paid in a range had paid before it.
 *
 * @param array<int,array<string,mixed>> $in_range Payment rows in the range.
 * @param array<int,array<string,mixed>> $all      Every payment row.
 * @param string                         $start    First day of the range.
 * @return array{clients:int,returning:int}
 */
function mankai_portal_money_review_returning( array $in_range, array $all, $start ) {
	$before = array();
	foreach ( $all as $row ) {
		if ( (int) ( $row['client'] ?? 0 ) > 0 && (string) $row['date'] < $start ) {
			$before[ (int) $row['client'] ] = true;
		}
	}
	$clients = array();
	foreach ( $in_range as $row ) {
		if ( (int) ( $row['client'] ?? 0 ) > 0 ) {
			$clients[ (int) $row['client'] ] = true;
		}
	}
	return array(
		'clients'   => count( $clients ),
		'returning' => count( array_intersect_key( $clients, $before ) ),
	);
}
