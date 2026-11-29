<?php
/**
 * Mileage log: how trips read, and the deduction they add to the Money review.
 * The review asks the mankai_portal_money_review_deductions filter for the
 * deductions in a stretch of days (src/features/money-review/deductions.php);
 * this adds the trips in it: a line for the In and out slide and the PDFs'
 * in-and-out sections, a Mileage section and the whole trip log for the
 * year-end summary, and a block for the CSV. It is never money out.
 *
 * Loaded from storage.php.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_portal_money_review_deductions', 'mankai_portal_mileage_money_review_deduction', 10, 5 );

/**
 * A distance with its unit: "1,240 mi", "12.5 km".
 *
 * @param float  $distance Distance.
 * @param string $unit     mi|km.
 * @return string
 */
function mankai_portal_mileage_distance_text( $distance, $unit ) {
	$distance = round( (float) $distance, 1 );
	$shown    = number_format_i18n( $distance, abs( $distance - round( $distance ) ) < 0.05 ? 0 : 1 );
	/* translators: %s: a distance in kilometers */
	return 'km' === (string) $unit ? sprintf( __( '%s km', 'mankai-crm' ), $shown ) : sprintf( /* translators: %s: a distance in miles */ __( '%s mi', 'mankai-crm' ), $shown );
}

/**
 * A rate as money, to a tenth of a cent when it has one: "$0.725", "$0.70".
 *
 * @param float  $rate     Rate.
 * @param string $currency ISO code.
 * @return string
 */
function mankai_portal_mileage_rate_money( $rate, $currency ) {
	$rate   = (float) $rate;
	$symbol = function_exists( 'mankai_portal_get_currency_symbol' ) ? (string) mankai_portal_get_currency_symbol( strtoupper( (string) $currency ) ) : strtoupper( (string) $currency ) . ' ';
	$space  = function_exists( 'mankai_portal_currency_symbol_needs_space' ) && mankai_portal_currency_symbol_needs_space( $symbol ) ? ' ' : '';
	$places = abs( $rate * 100 - round( $rate * 100 ) ) > 0.0001 ? 3 : 2;
	return $symbol . $space . number_format_i18n( $rate, $places );
}

/**
 * Money as the Money review shows it (whole units from 1,000 up), or to the
 * cent when $exact.
 *
 * @param float  $amount   Amount.
 * @param string $currency ISO code.
 * @param bool   $exact    To the cent.
 * @return string
 */
function mankai_portal_mileage_money( $amount, $currency, $exact = false ) {
	if ( ! $exact && function_exists( 'mankai_portal_money_review_money' ) ) {
		return mankai_portal_money_review_money( (float) $amount, (string) $currency );
	}
	if ( function_exists( 'mankai_portal_money_review_exact' ) ) {
		return mankai_portal_money_review_exact( (float) $amount, (string) $currency );
	}
	return function_exists( 'mankai_portal_format_money_plain' ) ? (string) mankai_portal_format_money_plain( (float) $amount, (string) $currency ) : strtoupper( (string) $currency ) . ' ' . number_format( (float) $amount, 2 );
}

/**
 * Filter callback: the mileage deduction for a stretch of days, when any trip
 * falls in it.
 *
 * @param array<int,array<string,mixed>> $deductions Deductions so far.
 * @param string                         $start      First day, Y-m-d.
 * @param string                         $end        Last day, Y-m-d.
 * @param string                         $cur        The review's currency.
 * @param bool                           $detail     Whether the year-end tables and CSV rows are wanted too.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_mileage_money_review_deduction( $deductions, $start, $end, $cur, $detail = true ) {
	unset( $cur );
	$deductions = is_array( $deductions ) ? $deductions : array();
	$rows       = mankai_portal_mileage_trips_between( (string) $start, (string) $end );
	if ( $rows ) {
		$deductions[] = mankai_portal_mileage_review_deduction_for( $rows, mankai_portal_mileage_settings(), (string) $start, (string) $end, (bool) $detail );
	}
	return $deductions;
}

/**
 * The mileage deduction for some trips, in the shape the Money review prints
 * (src/features/money-review/deductions.php). Money is in the currency the
 * rates were set in. The year-end tables and the CSV rows are only built
 * when asked for (the reports); the review page shows the line.
 *
 * @param array<int,array<string,mixed>> $rows     From mankai_portal_mileage_trips_between().
 * @param array<string,mixed>            $settings From mankai_portal_mileage_settings().
 * @param string                         $start    First day of the stretch.
 * @param string                         $end      Last day of the stretch.
 * @param bool                           $detail   Whether to build the section, the log and the CSV rows.
 * @return array<string,mixed>
 */
function mankai_portal_mileage_review_deduction_for( array $rows, array $settings, $start, $end, $detail = true ) {
	$totals = mankai_portal_mileage_totals( $rows );
	$cur    = (string) $settings['currency'];
	$unit   = (string) $settings['unit'];
	$link   = null;
	if ( function_exists( 'mankai_portal_mileage_csv_url' ) && function_exists( 'wp_create_nonce' ) ) {
		$link = array(
			'label' => __( 'Trip log (CSV)', 'mankai-crm' ),
			'url'   => mankai_portal_mileage_csv_url( (string) $start, (string) $end ),
		);
	}
	return array(
		'key'     => 'mileage',
		'label'   => __( 'Mileage', 'mankai-crm' ),
		'amount'  => (float) $totals['amount'],
		'cur'     => $cur,
		'line'    => mankai_portal_mileage_review_line( $totals, $cur, $unit ),
		'link'    => $link,
		'section' => $detail ? mankai_portal_mileage_review_section( $rows, $totals, $cur, $unit ) : null,
		'log'     => $detail ? mankai_portal_mileage_review_log( $rows, $totals, $cur, $unit ) : null,
		'csv'     => $detail ? mankai_portal_mileage_review_csv( $rows, $totals, $cur, $unit ) : array(),
	);
}

/**
 * "You also drove 1,240 mi for work, a $930 tax deduction at your rate. It isn't money out."
 *
 * @param array<string,mixed> $totals From mankai_portal_mileage_totals().
 * @param string              $cur    ISO code.
 * @param string              $unit   mi|km.
 * @return string
 */
function mankai_portal_mileage_review_line( array $totals, $cur, $unit ) {
	$dist = mankai_portal_mileage_distance_text( (float) $totals['distance'], $unit );
	// Only when no trip has a rate: a rate of 0 the studio chose is a deduction of 0.
	if ( (int) $totals['no_rate'] >= (int) $totals['count'] ) {
		/* translators: %s: distance driven, e.g. 1,240 mi */
		return sprintf( __( 'You also drove %s for work. Add a rate for these dates to see the deduction. It isn\'t money out.', 'mankai-crm' ), $dist );
	}
	/* translators: 1: distance driven, e.g. 1,240 mi, 2: the deduction it adds up to */
	$line = sprintf( _n( 'You also drove %1$s for work, a %2$s tax deduction at your rate.', 'You also drove %1$s for work, a %2$s tax deduction at your rates.', max( 1, (int) $totals['rates'] ), 'mankai-crm' ), $dist, mankai_portal_mileage_money( (float) $totals['amount'], $cur ) );
	if ( (int) $totals['no_rate'] > 0 ) {
		/* translators: %s: number of trips */
		$line .= ' ' . sprintf( _n( '%s trip has no rate for its date, so it isn\'t counted.', '%s trips have no rate for their dates, so they aren\'t counted.', (int) $totals['no_rate'], 'mankai-crm' ), number_format_i18n( (int) $totals['no_rate'] ) );
	}
	return $line . ' ' . __( 'It isn\'t money out.', 'mankai-crm' );
}

/**
 * Trips grouped by calendar month (Y-m => count, distance, amount), in order.
 *
 * @param array<int,array<string,mixed>> $rows From mankai_portal_mileage_trips_between().
 * @return array<string,array{count:int,distance:float,amount:float}>
 */
function mankai_portal_mileage_by_month( array $rows ) {
	$months = array();
	foreach ( $rows as $row ) {
		$key = substr( (string) $row['date'], 0, 7 );
		if ( ! isset( $months[ $key ] ) ) {
			$months[ $key ] = array(
				'count'    => 0,
				'distance' => 0.0,
				'amount'   => 0.0,
			);
		}
		++$months[ $key ]['count'];
		$months[ $key ]['distance'] += (float) $row['total'];
		$months[ $key ]['amount']   += (float) $row['amount'];
	}
	ksort( $months );
	return $months;
}

/**
 * The year-end summary's Mileage section: the trips, distance and deduction
 * month by month.
 *
 * @param array<int,array<string,mixed>> $rows   From mankai_portal_mileage_trips_between().
 * @param array<string,mixed>            $totals From mankai_portal_mileage_totals().
 * @param string                         $cur    ISO code.
 * @param string                         $unit   mi|km.
 * @return array<string,mixed>
 */
function mankai_portal_mileage_review_section( array $rows, array $totals, $cur, $unit ) {
	$months = mankai_portal_mileage_by_month( $rows );
	$years  = count( array_unique( array_map( static fn( $key ) => substr( (string) $key, 0, 4 ), array_keys( $months ) ) ) );
	$table  = array();
	foreach ( $months as $key => $month ) {
		$name    = function_exists( 'mankai_portal_deck_day' ) ? mankai_portal_deck_day( $key . '-01', $years > 1 ? 'M Y' : 'F' ) : $key;
		$table[] = array( $name, number_format_i18n( (int) $month['count'] ), mankai_portal_mileage_distance_text( (float) $month['distance'], $unit ), mankai_portal_mileage_money( round( (float) $month['amount'], 2 ), $cur, true ) );
	}
	$dist = mankai_portal_mileage_distance_text( (float) $totals['distance'], $unit );
	return array(
		/* translators: 1: distance driven, 2: the deduction */
		'headline' => (float) $totals['amount'] > 0 ? sprintf( __( 'You drove %1$s for work, a %2$s tax deduction', 'mankai-crm' ), $dist, mankai_portal_mileage_money( (float) $totals['amount'], $cur ) ) : sprintf( /* translators: %s: distance driven */ __( 'You drove %s for work', 'mankai-crm' ), $dist ),
		'line'     => __( 'Each trip counts its distance, both ways for a round trip, at your rate for its date. A tax deduction lowers your taxable income: it isn\'t money you get back, and what you kept stays the same.', 'mankai-crm' ),
		'heads'    => array( __( 'Month', 'mankai-crm' ), __( 'Trips', 'mankai-crm' ), __( 'Distance', 'mankai-crm' ), __( 'Deduction', 'mankai-crm' ) ),
		'rows'     => $table,
		'classes'  => array( '', 'num', 'num', 'num' ),
		'total'    => array( __( 'Total', 'mankai-crm' ), number_format_i18n( (int) $totals['count'] ), $dist, mankai_portal_mileage_money( (float) $totals['amount'], $cur, true ) ),
	);
}

/**
 * The distance a trip counts, as it reads in a list: "46 mi, round trip".
 *
 * @param array<string,mixed> $row  From mankai_portal_mileage_compute().
 * @param string              $unit mi|km.
 * @return string
 */
function mankai_portal_mileage_row_distance( array $row, $unit ) {
	$dist = mankai_portal_mileage_distance_text( (float) $row['total'], $unit );
	/* translators: %s: distance there and back, e.g. 46 mi */
	return empty( $row['round_trip'] ) ? $dist : sprintf( __( '%s, round trip', 'mankai-crm' ), $dist );
}

/**
 * The year-end summary's list at the back: every trip, the record a tax
 * office asks for (date, where, why, how far).
 *
 * @param array<int,array<string,mixed>> $rows   From mankai_portal_mileage_trips_between().
 * @param array<string,mixed>            $totals From mankai_portal_mileage_totals().
 * @param string                         $cur    ISO code.
 * @param string                         $unit   mi|km.
 * @return array<string,mixed>
 */
function mankai_portal_mileage_review_log( array $rows, array $totals, $cur, $unit ) {
	$table = array();
	foreach ( $rows as $row ) {
		$table[] = array(
			function_exists( 'mankai_portal_deck_day' ) ? mankai_portal_deck_day( (string) $row['date'], 'M j' ) : (string) $row['date'],
			'' !== (string) $row['from'] ? (string) $row['from'] : '-',
			'' !== (string) $row['to'] ? (string) $row['to'] : '-',
			'' !== (string) $row['purpose'] ? (string) $row['purpose'] : '-',
			mankai_portal_mileage_row_distance( $row, $unit ),
			empty( $row['has_rate'] ) ? __( 'No rate', 'mankai-crm' ) : mankai_portal_mileage_money( (float) $row['amount'], $cur, true ),
		);
	}
	$dist = mankai_portal_mileage_distance_text( (float) $totals['distance'], $unit );
	return array(
		'step'     => __( 'Every trip', 'mankai-crm' ),
		/* translators: 1: number of trips, 2: distance driven */
		'headline' => sprintf( _n( '%1$s trip came to %2$s', '%1$s trips came to %2$s', (int) $totals['count'], 'mankai-crm' ), number_format_i18n( (int) $totals['count'] ), $dist ),
		'line'     => __( 'The date, where you drove, why and how far: the record a tax office asks you to keep.', 'mankai-crm' ),
		'heads'    => array( __( 'Date', 'mankai-crm' ), __( 'From', 'mankai-crm' ), _x( 'To', 'trip destination', 'mankai-crm' ), __( 'Purpose', 'mankai-crm' ), __( 'Distance', 'mankai-crm' ), __( 'Deduction', 'mankai-crm' ) ),
		'rows'     => $table,
		'classes'  => array( 'muted', '', '', '', 'num', 'num' ),
		'total'    => array( __( 'Total', 'mankai-crm' ), '', '', '', $dist, mankai_portal_mileage_money( (float) $totals['amount'], $cur, true ) ),
	);
}

/**
 * The CSV's rows for mileage: the totals, then every trip. Amounts are plain
 * numbers so a spreadsheet adds them.
 *
 * @param array<int,array<string,mixed>> $rows   From mankai_portal_mileage_trips_between().
 * @param array<string,mixed>            $totals From mankai_portal_mileage_totals().
 * @param string                         $cur    ISO code.
 * @param string                         $unit   mi|km.
 * @return array<int,array<int,string|int|float>>
 */
function mankai_portal_mileage_review_csv( array $rows, array $totals, $cur, $unit ) {
	$out = array(
		array( __( 'What', 'mankai-crm' ), __( 'Trips', 'mankai-crm' ), __( 'Distance', 'mankai-crm' ), __( 'Unit', 'mankai-crm' ), __( 'Deduction', 'mankai-crm' ), __( 'Currency', 'mankai-crm' ) ),
		array( __( 'Mileage', 'mankai-crm' ), (int) $totals['count'], (float) $totals['distance'], (string) $unit, (float) $totals['amount'], (string) $cur ),
		array(),
		array( __( 'Mileage log', 'mankai-crm' ) ),
		array( __( 'Date', 'mankai-crm' ), __( 'From', 'mankai-crm' ), _x( 'To', 'trip destination', 'mankai-crm' ), __( 'Purpose', 'mankai-crm' ), __( 'Distance', 'mankai-crm' ), __( 'Unit', 'mankai-crm' ), __( 'Round trip', 'mankai-crm' ), _x( 'Rate', 'mileage rate per distance unit', 'mankai-crm' ), __( 'Deduction', 'mankai-crm' ) ),
	);
	foreach ( $rows as $row ) {
		$out[] = array( (string) $row['date'], (string) $row['from'], (string) $row['to'], (string) $row['purpose'], (float) $row['total'], (string) $unit, empty( $row['round_trip'] ) ? __( 'No', 'mankai-crm' ) : __( 'Yes', 'mankai-crm' ), null === $row['rate'] ? '' : (float) $row['rate'], (float) $row['amount'] );
	}
	return $out;
}
