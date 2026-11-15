<?php
/**
 * Volume limits for files a chat guest sends.
 *
 * A guest (nobody signed in) can open a chat and attach files to it. Each file is capped (media.php) and each
 * conversation is (media-store.php), but a script that opens many chats could still park gigabytes a day. Guest chat
 * uploads therefore get the budgets form uploads have (src/features/forms/file-upload-limits.php, whose numbers and
 * mankai_fu_upload_limits filter are reused here): files per address per 10 minutes for every request, and site-wide
 * files and bytes per hour and per day, charged only for a file that passed its checks. One address also has a daily
 * byte budget of its own, twice one conversation's cap. Signed-in clients and staff are not limited here.
 *
 * Old guest files are not deleted automatically: whether and when to clear them is the studio's decision.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The limits: the form-upload ones plus the daily bytes one address may send (ip_bytes_day).
 *
 * @return array<string,int>
 */
function mankai_conv_guest_upload_limits() {
	$limits                 = function_exists( 'mankai_fu_upload_limits' )
		? mankai_fu_upload_limits()
		: array(
			'ip_files_anonymous' => 20,
			'site_files_hour'    => 300,
			'site_files_day'     => 1500,
			'site_bytes_hour'    => 500 * MB_IN_BYTES,
			'site_bytes_day'     => 2 * GB_IN_BYTES,
		);
	$limits['ip_bytes_day'] = 2 * mankai_conv_attachment_max_conversation_bytes();
	return $limits;
}

/**
 * Charges a guest file that passed its checks against the address's daily bytes and the site-wide budgets.
 *
 * @param int $size File size in bytes.
 * @return bool Whether every budget had room.
 */
function mankai_conv_guest_upload_charge( $size ) {
	$size    = max( 1, (int) $size );
	$limits  = mankai_conv_guest_upload_limits();
	$ip      = array( mankai_pi_client_ip() );
	$budgets = array(
		array( 'conv_upload_ip_bytes_d', $ip, $limits['ip_bytes_day'], DAY_IN_SECONDS, $size ),
		array( 'conv_upload_site_h', array( 'site' ), $limits['site_files_hour'], HOUR_IN_SECONDS, 1 ),
		array( 'conv_upload_site_d', array( 'site' ), $limits['site_files_day'], DAY_IN_SECONDS, 1 ),
		array( 'conv_upload_bytes_h', array( 'site' ), $limits['site_bytes_hour'], HOUR_IN_SECONDS, $size ),
		array( 'conv_upload_bytes_d', array( 'site' ), $limits['site_bytes_day'], DAY_IN_SECONDS, $size ),
	);
	foreach ( $budgets as $budget ) {
		if ( is_wp_error( mankai_pi_rate_limit( $budget[0], $budget[1], $budget[2], $budget[3], $budget[4] ) ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Stores a chat upload, first holding a guest's to the upload budgets. Same result shape as
 * mankai_conv_attachment_store(), which does the storing.
 *
 * @param int                 $conversation_id Conversation ID.
 * @param array<string,mixed> $file            $_FILES element.
 * @return array<string,mixed>
 */
function mankai_conv_guest_attachment_store( $conversation_id, array $file ) {
	if ( is_user_logged_in() || ! function_exists( 'mankai_pi_rate_limit' ) || ! function_exists( 'mankai_pi_client_ip' ) ) {
		return mankai_conv_attachment_store( $conversation_id, $file );
	}
	$busy   = array(
		'ok'         => false,
		'error'      => __( 'Uploads are busy right now. Please try again in a little while.', 'mankai-crm' ),
		'error_code' => 'cp_conv_att_busy',
	);
	$limits = mankai_conv_guest_upload_limits();
	// Every request counts against the address, accepted or not, so rejected files are not free to send.
	if ( is_wp_error( mankai_pi_rate_limit( 'conv_upload_ip', array( mankai_pi_client_ip() ), $limits['ip_files_anonymous'], 10 * MINUTE_IN_SECONDS ) ) ) {
		return $busy;
	}
	$size  = absint( $file['size'] ?? 0 );
	$valid = mankai_conv_attachment_validate( (string) ( $file['name'] ?? '' ), (string) ( $file['tmp_name'] ?? '' ), $size );
	if ( ! is_wp_error( $valid ) && ! mankai_conv_guest_upload_charge( $size ) ) {
		return $busy;
	}
	return mankai_conv_attachment_store( $conversation_id, $file );
}
