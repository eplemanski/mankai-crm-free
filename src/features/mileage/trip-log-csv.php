<?php
/**
 * Mileage log as a CSV: every trip in a year (or any stretch of days) with the
 * fields a tax office asks for (date, where from and to, why, how far) and
 * the deduction. Free, so a studio can always take its log out; the Mileage
 * page links it (Export CSV) and so does the Money review's mileage line.
 * Whoever manages the finances, behind a nonce. mankai_portal_report_csv_send()
 * (src/shared/report-pdf.php) makes the cells safe.
 *
 * Loaded from storage.php.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Download link for the log over some days.
 *
 * @param string $start First day, Y-m-d.
 * @param string $end   Last day, Y-m-d.
 * @return string Raw URL (escape it where it's printed).
 */
function mankai_portal_mileage_csv_url( $start, $end ) {
	return add_query_arg(
		array(
			'action'   => 'mankai_portal_mileage_csv',
			'from'     => mankai_portal_mileage_date( (string) $start ),
			'to'       => mankai_portal_mileage_date( (string) $end ),
			'_wpnonce' => wp_create_nonce( 'mankai_portal_mileage_csv' ),
		),
		admin_url( 'admin-post.php' )
	);
}

/**
 * The file name for a stretch: mileage-log-2026 for a calendar year, else
 * mileage-log-<first>-to-<last>.
 *
 * @param string $start First day, Y-m-d.
 * @param string $end   Last day, Y-m-d.
 * @return string
 */
function mankai_portal_mileage_csv_slug( $start, $end ) {
	$year = substr( (string) $start, 0, 4 );
	if ( $year . '-01-01' === (string) $start && $year . '-12-31' === (string) $end ) {
		return 'mileage-log-' . $year;
	}
	return 'mileage-log-' . $start . '-to-' . $end;
}

/**
 * The rows: a title line, then one row per trip and a total. Distances are in
 * the studio's unit and amounts are plain numbers, so a spreadsheet adds them.
 *
 * @param array<int,array<string,mixed>> $rows     From mankai_portal_mileage_trips_between().
 * @param array<string,mixed>            $settings From mankai_portal_mileage_settings().
 * @param string                         $start    First day, Y-m-d.
 * @param string                         $end      Last day, Y-m-d.
 * @return array<int,array<int,string|int|float>>
 */
function mankai_portal_mileage_csv_table( array $rows, array $settings, $start, $end ) {
	$unit = (string) $settings['unit'];
	$out  = array(
		array( __( 'Mileage log', 'mankai-crm' ), (string) $start, (string) $end, (string) $settings['currency'] ),
		array(),
		array( __( 'Date', 'mankai-crm' ), __( 'From', 'mankai-crm' ), _x( 'To', 'trip destination', 'mankai-crm' ), __( 'Purpose', 'mankai-crm' ), __( 'One way', 'mankai-crm' ), __( 'Round trip', 'mankai-crm' ), __( 'Distance', 'mankai-crm' ), __( 'Unit', 'mankai-crm' ), _x( 'Rate', 'mileage rate per distance unit', 'mankai-crm' ), __( 'Deduction', 'mankai-crm' ), __( 'Session', 'mankai-crm' ), __( 'Notes', 'mankai-crm' ) ),
	);
	foreach ( $rows as $row ) {
		$session = (int) $row['session_id'];
		$out[]   = array(
			(string) $row['date'],
			(string) $row['from'],
			(string) $row['to'],
			(string) $row['purpose'],
			round( (float) $row['total'] / ( empty( $row['round_trip'] ) ? 1 : 2 ), 2 ),
			empty( $row['round_trip'] ) ? __( 'No', 'mankai-crm' ) : __( 'Yes', 'mankai-crm' ),
			(float) $row['total'],
			$unit,
			null === $row['rate'] ? '' : (float) $row['rate'],
			(float) $row['amount'],
			$session > 0 ? (string) get_post_field( 'post_title', $session, 'raw' ) : '',
			(string) $row['notes'],
		);
	}
	$totals = mankai_portal_mileage_totals( $rows );
	$out[]  = array();
	$out[]  = array( __( 'Total', 'mankai-crm' ), '', '', '', '', '', (float) $totals['distance'], $unit, '', (float) $totals['amount'] );
	return $out;
}

/**
 * Send the log as a CSV download (admin-post).
 *
 * @return void
 */
function mankai_portal_mileage_handle_csv() {
	check_admin_referer( 'mankai_portal_mileage_csv' );
	if ( ! mankai_portal_mileage_can_manage() ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'mankai-crm' ), '', array( 'response' => 403 ) );
	}
	$start = mankai_portal_mileage_date( isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '' );
	$end   = mankai_portal_mileage_date( isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '' );
	if ( '' === $start || '' === $end || $end < $start || ! function_exists( 'mankai_portal_report_csv_send' ) ) {
		wp_die( esc_html__( "That trip log couldn't be found. Go back and pick it again.", 'mankai-crm' ), '', array( 'response' => 404 ) );
	}
	mankai_portal_report_csv_send( mankai_portal_mileage_csv_table( mankai_portal_mileage_trips_between( $start, $end ), mankai_portal_mileage_settings(), $start, $end ), mankai_portal_mileage_csv_slug( $start, $end ) );
}
add_action( 'admin_post_mankai_portal_mileage_csv', 'mankai_portal_mileage_handle_csv' );
