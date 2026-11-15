<?php
/**
 * Activity export: what the list shows for its search and filters, as a CSV for a spreadsheet, one
 * row per event, newest first, at most 5,000 rows. Downloaded through admin-post with a nonce, staff
 * only. mankai_portal_report_csv_send() (src/shared/report-pdf.php) makes the cells safe. Amounts are in a
 * sentence only for people who manage the studio's money, as on the page.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Most rows an export holds.
 *
 * @return int
 */
function mankai_portal_activity_csv_limit() {
	return 5000;
}

/**
 * Download link for a view: its search and filters, not its page.
 *
 * @param array<string,mixed> $filters The view's filters.
 * @return string A raw URL (the page escapes it).
 */
function mankai_portal_activity_report_url( array $filters ) {
	// add_query_arg() leaves values as they are, so a search with a space or an ampersand is encoded here.
	$args = array_map( 'rawurlencode', mankai_portal_activity_list_query( array_merge( $filters, array( 'paged' => 1 ) ) ) );
	return add_query_arg(
		$args + array(
			'action'   => 'mankai_portal_activity_report',
			'_wpnonce' => wp_create_nonce( 'mankai_portal_activity_report' ),
		),
		admin_url( 'admin-post.php' )
	);
}

/**
 * The export as spreadsheet rows: a header, then each event with its date and time, what it was
 * about, who did it, the sentence and where it links. A note closes a list that was cut short.
 *
 * @param array<string,mixed> $events From mankai_portal_activity_list() (with sentences).
 * @return array<int,array<int,string>>
 */
function mankai_portal_activity_csv_rows( array $events ) {
	$kinds = mankai_portal_activity_kind_labels();
	$rows  = array(
		array( __( 'Date', 'mankai-crm' ), __( 'Time', 'mankai-crm' ), __( 'Kind', 'mankai-crm' ), __( 'Done by', 'mankai-crm' ), __( 'Who', 'mankai-crm' ), __( 'Activity', 'mankai-crm' ), __( 'Link', 'mankai-crm' ) ),
	);
	foreach ( (array) $events['rows'] as $row ) {
		$line   = (array) ( $row['line'] ?? array() );
		$actor  = mankai_portal_activity_list_actor( $row );
		$kind   = (string) ( '' !== (string) ( $row['kind'] ?? '' ) ? $row['kind'] : ( $line['kind'] ?? '' ) );
		$rows[] = array(
			substr( (string) $row['created_at'], 0, 10 ),
			substr( (string) $row['created_at'], 11, 5 ),
			(string) ( $kinds[ $kind ] ?? '' ),
			$actor['label'],
			'system' === $actor['kind'] ? '' : $actor['name'],
			(string) ( $line['text'] ?? '' ),
			(string) ( $line['url'] ?? '' ),
		);
	}
	if ( (int) $events['total'] > count( (array) $events['rows'] ) ) {
		$rows[] = array();
		/* translators: %s: how many rows the export holds, e.g. 5,000 */
		$rows[] = array( '', '', '', '', '', sprintf( __( 'This is the newest %s. Pick a shorter range or a filter for the rest.', 'mankai-crm' ), number_format_i18n( mankai_portal_activity_csv_limit() ) ), '' );
	}
	return $rows;
}

/**
 * Send the export as a CSV download (admin-post).
 *
 * @return void
 */
function mankai_portal_activity_handle_report() {
	check_admin_referer( 'mankai_portal_activity_report' );
	if ( ! mankai_portal_activity_can_view() ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'mankai-crm' ), '', array( 'response' => 403 ) );
	}
	$filters = array_merge( mankai_portal_activity_list_request(), array( 'paged' => 1 ) );
	$list    = mankai_portal_activity_list( $filters, null, mankai_portal_activity_csv_limit() );
	mankai_portal_report_csv_send( mankai_portal_activity_csv_rows( $list ), 'activity-' . wp_date( 'Y-m-d' ) );
}
add_action( 'admin_post_mankai_portal_activity_report', 'mankai_portal_activity_handle_report' );
