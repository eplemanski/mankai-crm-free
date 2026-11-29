<?php
/**
 * The workspace rows' date column (weekday and day number): its words, and the markup the PHP rows print from
 * them. The browser-drawn lists read the words (src/app/resources/sessions.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The date column's words for a stored date.
 *
 * @param string $date_raw Y-m-d or parseable date string.
 * @return array{dow:string,dom:string}|null Null when there is no date (the column is empty).
 */
function mankai_workspace_row_date_col_parts( $date_raw ) {
	$raw = trim( (string) $date_raw );
	$ts  = '' !== $raw ? strtotime( $raw ) : false;
	if ( ! $ts ) {
		return null;
	}
	return array(
		'dow' => mankai_portal_client_date_wall( 'weekday_abbr', $ts ),
		'dom' => (string) date_i18n( 'j', $ts ),
	);
}

/**
 * Left date column for workspace list rows (weekday + day number).
 *
 * @param string $date_raw Y-m-d or parseable date string.
 * @return string
 */
function mankai_workspace_render_row_date_col( $date_raw ) {
	$parts = mankai_workspace_row_date_col_parts( $date_raw );
	if ( null === $parts ) {
		return '<span class="cp-ws-row__datecol cp-ws-row__datecol--empty" aria-hidden="true"></span>';
	}

	return '<span class="cp-ws-row__datecol" aria-hidden="true">'
		. '<span class="cp-ws-row__dow">' . esc_html( $parts['dow'] ) . '</span>'
		. '<span class="cp-ws-row__dom">' . esc_html( $parts['dom'] ) . '</span>'
		. '</span>';
}
