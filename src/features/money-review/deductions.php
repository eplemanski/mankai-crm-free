<?php
/**
 * Money review: deductions. What a studio can claim that isn't money out (the
 * miles it drove for work: src/features/mileage/reporting.php) comes in
 * through the mankai_portal_money_review_deductions filter and is printed beside
 * the money, never in it: money out, Kept, the monthly figures and the
 * Overview's Money card stay exactly as they are. With nothing to claim,
 * every page, PDF and CSV reads as it did before deductions existed.
 *
 * Each deduction a filter adds:
 *   key     short name ('mileage')
 *   label   its name ("Mileage"), the step name of its year-end section
 *   amount  what it's worth, in cur
 *   cur     ISO currency code
 *   line    one sentence for the In and out slide and the PDFs' in-and-out sections
 *   link    optional array( label, url ): a download beside the line on the slide
 *   section optional year-end summary section: headline, line, heads, rows, classes, total
 *   log     optional year-end summary list at the back: step, headline, line, heads, rows, classes, total
 *   csv     optional rows for the CSV's Deductions block
 *
 * Loaded from summary.php.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The deductions in a stretch of days, each in the shape above (an entry with
 * no line is dropped). Without $detail, a filter may leave out the section,
 * the log and the CSV rows (the review page prints only the line).
 *
 * @param string $start  First day, Y-m-d.
 * @param string $end    Last day, Y-m-d.
 * @param string $cur    Site currency.
 * @param bool   $detail Whether the year-end tables and CSV rows are wanted.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_money_review_deductions( $start, $end, $cur, $detail = true ) {
	if ( ! function_exists( 'apply_filters' ) ) {
		return array();
	}
	/**
	 * Filters what a studio can claim in a stretch of days that isn't money out.
	 *
	 * @param array<int,array<string,mixed>> $deductions Deductions (see src/features/money-review/deductions.php).
	 * @param string                         $start      First day, Y-m-d.
	 * @param string                         $end        Last day, Y-m-d.
	 * @param string                         $cur        Site currency.
	 * @param bool                           $detail     Whether the section, log and csv parts are wanted.
	 */
	$found = apply_filters( 'mankai_portal_money_review_deductions', array(), (string) $start, (string) $end, (string) $cur, (bool) $detail );
	$out   = array();
	foreach ( is_array( $found ) ? $found : array() as $row ) {
		if ( ! is_array( $row ) || '' === trim( (string) ( $row['line'] ?? '' ) ) ) {
			continue;
		}
		$out[] = array_merge(
			array(
				'key'     => '',
				'label'   => '',
				'amount'  => 0.0,
				'cur'     => (string) $cur,
				'link'    => null,
				'section' => null,
				'log'     => null,
				'csv'     => array(),
			),
			$row
		);
	}
	return $out;
}

/**
 * The deductions' lines on the In and out slide, each with its download.
 *
 * @param array<string,mixed> $s Summary.
 * @return void
 */
function mankai_portal_money_review_render_deduction_lines( array $s ) {
	foreach ( (array) ( $s['deductions'] ?? array() ) as $d ) {
		mankai_portal_deck_p( (string) $d['line'], is_array( $d['link'] ) ? $d['link'] : null );
	}
}

/**
 * The deductions' lines for a PDF's in-and-out section, each after a space
 * ('' when there are none).
 *
 * @param array<string,mixed> $f Summary or period figures.
 * @return string
 */
function mankai_portal_money_review_deduction_sentences( array $f ) {
	$text = '';
	foreach ( (array) ( $f['deductions'] ?? array() ) as $d ) {
		$text .= ' ' . (string) $d['line'];
	}
	return $text;
}

/**
 * One deduction table as a report section.
 *
 * @param int                 $n        Number.
 * @param string              $step     Step name.
 * @param array<string,mixed> $part     headline, line, heads, rows, classes, total.
 * @param bool                $at_back  The long list at the back (new page, dense rows).
 * @return string
 */
function mankai_portal_money_review_pdf_deduction_part( $n, $step, array $part, $at_back ) {
	$total = isset( $part['total'] ) && is_array( $part['total'] ) ? $part['total'] : null;
	$table = mankai_portal_report_pdf_table( (array) ( $part['heads'] ?? array() ), (array) ( $part['rows'] ?? array() ), (array) ( $part['classes'] ?? array() ), $total, $at_back );
	return mankai_portal_report_pdf_section( $n, $step, (string) ( $part['headline'] ?? '' ), (string) ( $part['line'] ?? '' ), $table, $at_back, $at_back );
}

/**
 * Year-end summary: a section per deduction (after where the money went).
 *
 * @param int                 $n Last number used (moved on past these sections).
 * @param array<string,mixed> $f From mankai_portal_money_review_period().
 * @return string
 */
function mankai_portal_money_review_pdf_deductions( &$n, array $f ) {
	$html = '';
	foreach ( (array) ( $f['deductions'] ?? array() ) as $d ) {
		if ( is_array( $d['section'] ) ) {
			$html .= mankai_portal_money_review_pdf_deduction_part( ++$n, (string) $d['label'], $d['section'], false );
		}
	}
	return $html;
}

/**
 * Year-end summary: each deduction's full list, at the back.
 *
 * @param int                 $n Last number used (moved on past these sections).
 * @param array<string,mixed> $f From mankai_portal_money_review_period().
 * @return string
 */
function mankai_portal_money_review_pdf_deduction_logs( &$n, array $f ) {
	$html = '';
	foreach ( (array) ( $f['deductions'] ?? array() ) as $d ) {
		if ( is_array( $d['log'] ) ) {
			$html .= mankai_portal_money_review_pdf_deduction_part( ++$n, (string) ( $d['log']['step'] ?? $d['label'] ), $d['log'], true );
		}
	}
	return $html;
}

/**
 * The CSV's Deductions block: a blank line, the heading, then each deduction's
 * rows (nothing at all when there are none).
 *
 * @param array<string,mixed> $f From mankai_portal_money_review_period().
 * @return array<int,array<int,string|int|float>>
 */
function mankai_portal_money_review_csv_deductions( array $f ) {
	$rows = array();
	foreach ( (array) ( $f['deductions'] ?? array() ) as $d ) {
		foreach ( (array) $d['csv'] as $row ) {
			$rows[] = (array) $row;
		}
	}
	return $rows ? array_merge( array( array(), array( __( 'Deductions', 'mankai-crm' ) ) ), $rows ) : array();
}
