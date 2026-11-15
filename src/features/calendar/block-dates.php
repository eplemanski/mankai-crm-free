<?php
/**
 * The dates of a block of time the Block off time form sends: what the server refuses before anything is saved
 * (a start in the past, an end before the start), as the plain message the dialog shows.
 *
 * Loaded on every admin request, with the calendar's other block code (src/features/calendar/slot-blocks.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The first problem with a block's dates, in words the person can act on.
 *
 * A weekly block is one weekday and pins its own end to its start, so only a span is checked for its end.
 *
 * @param array<string,mixed> $data The block form's fields (start_date, end_date, is_recurring).
 * @param string              $today Today, Y-m-d, in the site's time zone.
 * @return string The message, or '' when the dates are fine.
 */
function mankai_cal_block_dates_problem( array $data, $today ) {
	$start = sanitize_text_field( (string) ( $data['start_date'] ?? '' ) );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start ) || $start < (string) $today ) {
		return __( 'Choose today or a future date.', 'mankai-crm' );
	}
	if ( ! empty( $data['is_recurring'] ) ) {
		return '';
	}
	$end = sanitize_text_field( (string) ( $data['end_date'] ?? '' ) );
	if ( '' !== $end && ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end ) || $end < $start ) ) {
		return __( 'The end date cannot be before the start date.', 'mankai-crm' );
	}
	return '';
}
