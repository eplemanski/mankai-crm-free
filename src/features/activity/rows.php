<?php
/**
 * What the Activity list's rows and the Overview's Activity card both take for the rows they print: a
 * row's time of day and a sentence with its dates kept whole. The sentence itself is built by
 * mankai_portal_activity_line() (src/shared/activity-lines.php); the list is list-rows.php and the card is
 * src/features/dashboard/overview-activity.php.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A row's time of day, and the full date and time for a tooltip.
 *
 * @param array<string,mixed> $row Feed row (its Unix `timestamp`).
 * @return array{clock:string,full:string,iso:string} Empty strings when the row has no time.
 */
function mankai_portal_activity_row_time( array $row ) {
	$stamp = (int) ( $row['timestamp'] ?? 0 );
	if ( $stamp < 1 ) {
		return array(
			'clock' => '',
			'full'  => '',
			'iso'   => '',
		);
	}
	$clock = (string) get_option( 'time_format', 'g:i a' );
	return array(
		'clock' => (string) wp_date( $clock, $stamp ),
		'full'  => (string) wp_date( (string) get_option( 'date_format', 'F j, Y' ) . ' ' . $clock, $stamp ),
		'iso'   => (string) wp_date( 'c', $stamp ),
	);
}

/**
 * A sentence with its dates kept whole: the space between a month's short name (as the site's language
 * writes it) and the day after it becomes a no-break space, so a narrow cell never leaves "Nov / 1" with
 * the day number alone on a line. A year ("Nov 2026") and a longer number are left as they are.
 *
 * @param string $html Escaped sentence markup (mankai_portal_activity_line()).
 * @return string The same markup.
 */
function mankai_portal_activity_keep_dates_whole( $html ) {
	global $wp_locale;
	$html = (string) $html;
	if ( ! is_object( $wp_locale ) || empty( $wp_locale->month_abbrev ) ) {
		return $html;
	}
	$months = array();
	foreach ( array_unique( array_values( (array) $wp_locale->month_abbrev ) ) as $name ) {
		$months[] = preg_quote( (string) $name, '/' );
	}
	$kept = preg_replace( '/(?<!\p{L})(' . implode( '|', $months ) . ') (\d{1,2})(?!\d)/u', '${1}' . "\u{A0}" . '${2}', $html );
	return is_string( $kept ) ? $kept : $html;
}
