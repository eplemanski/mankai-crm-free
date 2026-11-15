<?php
/**
 * Volume limits for form file uploads (see file-uploads.php).
 *
 * The upload action is open to anonymous visitors, with a nonce every logged-out visitor shares, so a per-IP count
 * alone lets many addresses park a lot of files for the 7 days an unsubmitted upload is kept. These limits are
 * site-wide: files and bytes per hour and per day across all visitors (charged for accepted files only), and the
 * total of uploads waiting to be submitted. A studio that really needs more changes them with the mankai_fu_upload_limits filter.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MANKAI_FU_BYTES_META = '_mankai_fu_bytes';

/**
 * The upload limits.
 *
 * @return array<string,int> ip_files_anonymous and ip_files_signed_in (per IP per 10 minutes), site_files_hour,
 *                           site_files_day, site_bytes_hour, site_bytes_day, pending_files and pending_bytes.
 */
function mankai_fu_upload_limits() {
	$defaults = array(
		'ip_files_anonymous' => 20,
		'ip_files_signed_in' => 60,
		'site_files_hour'    => 300,
		'site_files_day'     => 1500,
		'site_bytes_hour'    => 500 * MB_IN_BYTES,
		'site_bytes_day'     => 2 * GB_IN_BYTES,
		'pending_files'      => 1000,
		'pending_bytes'      => GB_IN_BYTES,
	);
	$custom   = apply_filters( 'mankai_fu_upload_limits', $defaults );
	$limits   = array();
	foreach ( $defaults as $name => $value ) {
		$limits[ $name ] = is_array( $custom ) && isset( $custom[ $name ] ) ? max( 1, (int) $custom[ $name ] ) : $value;
	}
	return $limits;
}

/**
 * Ends the request with a "too many uploads" reply.
 *
 * @param string $message What to tell the visitor.
 */
function mankai_fu_upload_refuse( $message ) {
	wp_send_json_error( array( 'message' => $message ), 429 );
}

/**
 * Refuses an upload request over the per-IP budget (stricter for a visitor who is not signed in). Every request
 * counts here, accepted or not, so one address cannot spam rejected files for free; the site-wide budgets are only
 * charged for a file that passed its checks (mankai_fu_charge_upload()).
 */
function mankai_fu_guard_upload_count() {
	if ( ! function_exists( 'mankai_pi_rate_limit' ) ) {
		return;
	}
	$limits  = mankai_fu_upload_limits();
	$max     = is_user_logged_in() ? $limits['ip_files_signed_in'] : $limits['ip_files_anonymous'];
	$limited = mankai_pi_rate_limit( 'form_upload', array( mankai_pi_client_ip() ), $max, 10 * MINUTE_IN_SECONDS );
	if ( is_wp_error( $limited ) ) {
		mankai_fu_upload_refuse( $limited->get_error_message() );
	}
}

/**
 * Files and bytes of uploads still waiting to be submitted.
 *
 * @return array{files:int,bytes:int}
 */
function mankai_fu_pending_totals() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a live total; a cached one would let a burst through.
	$row = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT COUNT(*) AS files, COALESCE( SUM( b.meta_value + 0 ), 0 ) AS bytes FROM {$wpdb->postmeta} p LEFT JOIN {$wpdb->postmeta} b ON b.post_id = p.post_id AND b.meta_key = %s WHERE p.meta_key = %s",
			MANKAI_FU_BYTES_META,
			MANKAI_FU_PENDING_META
		),
		ARRAY_A
	);
	return array(
		'files' => is_array( $row ) ? (int) $row['files'] : 0,
		'bytes' => is_array( $row ) ? (int) $row['bytes'] : 0,
	);
}

/**
 * Refuses an upload that would pass the total waiting to be submitted, once its size is known. Takes nothing from
 * any budget.
 *
 * @param int $size Size of the file in bytes.
 */
function mankai_fu_guard_upload_pending( $size ) {
	$limits  = mankai_fu_upload_limits();
	$pending = mankai_fu_pending_totals();
	if ( $pending['files'] >= $limits['pending_files'] || $pending['bytes'] + max( 0, (int) $size ) > $limits['pending_bytes'] ) {
		mankai_fu_upload_refuse( __( 'Uploads are busy right now. Please try again in a little while.', 'mankai-crm' ) );
	}
}

/**
 * Charges a file that passed its type and size checks against the site-wide budgets (files and bytes per hour and
 * per day) and refuses it when one is used up. A rejected file is never charged, so junk uploads cannot use up the
 * budget real clients need.
 *
 * @param int $size Size of the file in bytes.
 */
function mankai_fu_charge_upload( $size ) {
	if ( ! function_exists( 'mankai_pi_rate_limit' ) ) {
		return;
	}
	$size    = max( 1, (int) $size );
	$limits  = mankai_fu_upload_limits();
	$budgets = array(
		array( 'form_upload_site_h', $limits['site_files_hour'], HOUR_IN_SECONDS, 1 ),
		array( 'form_upload_site_d', $limits['site_files_day'], DAY_IN_SECONDS, 1 ),
		array( 'form_upload_bytes_h', $limits['site_bytes_hour'], HOUR_IN_SECONDS, $size ),
		array( 'form_upload_bytes_d', $limits['site_bytes_day'], DAY_IN_SECONDS, $size ),
	);
	foreach ( $budgets as $budget ) {
		if ( is_wp_error( mankai_pi_rate_limit( $budget[0], array( 'site' ), $budget[1], $budget[2], $budget[3] ) ) ) {
			mankai_fu_upload_refuse( __( 'Uploads are busy right now. Please try again in a little while.', 'mankai-crm' ) );
		}
	}
}
