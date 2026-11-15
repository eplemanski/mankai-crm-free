<?php
/**
 * Money review reports: the download links, what the pickers offer, and the
 * admin-post handler that builds a PDF or CSV and sends it straight away.
 * Kinds: review (the page's range), month, quarter, year. Staff with the
 * finances only, behind a nonce. PDFs: report-review-pdf.php,
 * report-statement-pdf.php, report-year-pdf.php. CSV: report-csv.php.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Download link for a report.
 *
 * @param string $kind   review|month|quarter|year.
 * @param string $format pdf|csv.
 * @param string $value  Days for review, Y-m for a month, Y-q for a quarter (2026-3), Y for a year.
 * @return string Raw URL (escape it where it's printed).
 */
function mankai_portal_money_review_report_url( $kind, $format, $value ) {
	return add_query_arg(
		array(
			'action'   => 'mankai_portal_money_review_report',
			'kind'     => sanitize_key( $kind ),
			'format'   => 'csv' === $format ? 'csv' : 'pdf',
			'value'    => preg_replace( '/[^0-9-]/', '', (string) $value ),
			'_wpnonce' => wp_create_nonce( 'mankai_portal_money_review_report' ),
		),
		admin_url( 'admin-post.php' )
	);
}

/**
 * The stretch of days a report covers, or null when the value doesn't make sense.
 *
 * @param string $kind  review|month|quarter|year.
 * @param string $value See mankai_portal_money_review_report_url().
 * @param string $today Y-m-d.
 * @return array{kind:string,start:string,end:string,title:string,slug:string,days:int}|null
 */
function mankai_portal_money_review_report_period( $kind, $value, $today ) {
	$value = (string) $value;
	if ( 'review' === $kind ) {
		$days  = mankai_portal_money_review_requested_days( absint( $value ) );
		$range = mankai_portal_deck_range_for( $days, $today );
		$words = mankai_portal_money_review_period_words( $days );
		return array(
			'kind'  => 'review',
			'start' => $range['start'],
			'end'   => $range['end'],
			/* translators: %s: e.g. "in the last 12 months" */
			'title' => sprintf( __( 'Your money %s', 'mankai-crm' ), $words['period'] ),
			'slug'  => 'money-review-' . $range['start'] . '-to-' . $range['end'],
			'days'  => $days,
		);
	}
	if ( 'month' === $kind && preg_match( '/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $m ) ) {
		$start = $m[1] . '-' . $m[2] . '-01';
		return array(
			'kind'  => 'month',
			'start' => $start,
			'end'   => gmdate( 'Y-m-t', (int) strtotime( $start . ' 12:00:00 UTC' ) ),
			'title' => mankai_portal_deck_day( $start, 'F Y' ),
			'slug'  => 'monthly-statement-' . $m[1] . '-' . $m[2],
			'days'  => 0,
		);
	}
	if ( 'quarter' === $kind && preg_match( '/^(\d{4})-([1-4])$/', $value, $m ) ) {
		$first = sprintf( '%s-%02d-01', $m[1], 3 * (int) $m[2] - 2 );
		$last  = sprintf( '%s-%02d-01', $m[1], 3 * (int) $m[2] );
		return array(
			'kind'  => 'quarter',
			'start' => $first,
			'end'   => gmdate( 'Y-m-t', (int) strtotime( $last . ' 12:00:00 UTC' ) ),
			'title' => mankai_portal_money_review_quarter_name( (int) $m[1], (int) $m[2] ),
			'slug'  => 'quarterly-summary-' . $m[1] . '-q' . $m[2],
			'days'  => 0,
		);
	}
	if ( 'year' === $kind && preg_match( '/^(\d{4})$/', $value, $m ) && (int) $m[1] >= 2000 && (int) $m[1] <= 2100 ) {
		return array(
			'kind'  => 'year',
			'start' => $m[1] . '-01-01',
			'end'   => $m[1] . '-12-31',
			'title' => $m[1],
			'slug'  => 'year-end-summary-' . $m[1],
			'days'  => 0,
		);
	}
	return null;
}

/**
 * "July to September 2026".
 *
 * @param int $year    Year.
 * @param int $quarter 1-4.
 * @return string
 */
function mankai_portal_money_review_quarter_name( $year, $quarter ) {
	$first = sprintf( '%04d-%02d-01', $year, 3 * $quarter - 2 );
	$last  = sprintf( '%04d-%02d-01', $year, 3 * $quarter );
	/* translators: 1: first month, 2: last month, 3: year */
	return sprintf( __( '%1$s to %2$s %3$s', 'mankai-crm' ), mankai_portal_deck_day( $first, 'F' ), mankai_portal_deck_day( $last, 'F' ), $year );
}

/**
 * What the report pickers offer, and what each starts on: the last whole month,
 * the last whole quarter, and last year until the end of April (tax season),
 * this year after that.
 *
 * @param string $today Y-m-d ('' for today).
 * @return array<string,array{options:array<string,string>,selected:string}>
 */
function mankai_portal_money_review_report_choices( $today = '' ) {
	$today = '' !== $today ? $today : mankai_portal_money_review_today();
	$year  = (int) substr( $today, 0, 4 );
	$month = (int) substr( $today, 5, 2 );

	$months = array();
	for ( $i = 0; $i < 24; $i++ ) {
		$ym            = gmdate( 'Y-m', (int) strtotime( sprintf( '%04d-%02d-01 12:00:00 UTC', $year, $month ) . ' -' . $i . ' months' ) );
		$months[ $ym ] = 0 === $i
			/* translators: %s: this month, e.g. September 2026 */
			? sprintf( __( '%s (so far)', 'mankai-crm' ), mankai_portal_deck_day( $ym, 'F Y' ) )
			: mankai_portal_deck_day( $ym, 'F Y' );
	}

	$quarters = array();
	$q        = (int) ceil( $month / 3 );
	for ( $i = 0, $y = $year; $i < 8; $i++ ) {
		$name                      = mankai_portal_money_review_quarter_name( $y, $q );
		$quarters[ $y . '-' . $q ] = 0 === $i ? sprintf( /* translators: %s: this quarter */ __( '%s (so far)', 'mankai-crm' ), $name ) : $name;
		if ( --$q < 1 ) {
			$q = 4;
			--$y;
		}
	}

	$years = array();
	$first = min( $year - 1, mankai_portal_money_review_first_year( $year ) );
	for ( $y = $year; $y >= $first; $y-- ) {
		$years[ (string) $y ] = $y === $year ? sprintf( /* translators: %s: this year */ __( '%s (so far)', 'mankai-crm' ), $y ) : (string) $y;
	}

	return array(
		'month'   => array(
			'options'  => $months,
			'selected' => (string) array_keys( $months )[1],
		),
		'quarter' => array(
			'options'  => $quarters,
			'selected' => (string) array_keys( $quarters )[1],
		),
		'year'    => array(
			'options'  => $years,
			'selected' => (string) ( $month <= 4 ? $year - 1 : $year ),
		),
	);
}

/**
 * Send a report as a PDF or CSV download (admin-post).
 *
 * @return void
 */
function mankai_portal_money_review_handle_report() {
	check_admin_referer( 'mankai_portal_money_review_report' );
	if ( ! mankai_portal_money_review_can_view() ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'mankai-crm' ), '', array( 'response' => 403 ) );
	}
	$kind   = isset( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : 'review';
	$format = isset( $_GET['format'] ) && 'csv' === sanitize_key( wp_unslash( $_GET['format'] ) ) ? 'csv' : 'pdf';
	$value  = isset( $_GET['value'] ) ? preg_replace( '/[^0-9-]/', '', sanitize_text_field( wp_unslash( $_GET['value'] ) ) ) : '';
	$period = mankai_portal_money_review_report_period( $kind, $value, mankai_portal_money_review_today() );
	if ( null === $period ) {
		wp_die( esc_html__( "That report couldn't be found. Go back and pick it again.", 'mankai-crm' ), '', array( 'response' => 404 ) );
	}
	if ( 'csv' === $format ) {
		mankai_portal_report_csv_send( mankai_portal_money_review_csv_rows( $period ), $period['slug'] );
	}
	$pdf = mankai_portal_money_review_pdf( $period );
	if ( '' === $pdf ) {
		wp_die( esc_html__( 'PDF reports are not available on this server.', 'mankai-crm' ), '', array( 'response' => 500 ) );
	}
	mankai_portal_report_pdf_send( $pdf, $period['slug'] );
}
add_action( 'admin_post_mankai_portal_money_review_report', 'mankai_portal_money_review_handle_report' );

/**
 * The PDF for a report period.
 *
 * @param array<string,mixed> $period From mankai_portal_money_review_report_period().
 * @return string PDF bytes ('' when Dompdf isn't available).
 */
function mankai_portal_money_review_pdf( array $period ) {
	if ( 'review' === $period['kind'] ) {
		return mankai_portal_money_review_review_pdf( mankai_portal_money_review_summary( (int) $period['days'] ) );
	}
	if ( 'year' === $period['kind'] ) {
		return mankai_portal_money_review_year_pdf( $period );
	}
	return mankai_portal_money_review_statement_pdf( $period );
}
