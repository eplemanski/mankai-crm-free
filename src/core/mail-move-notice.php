<?php
/**
 * The notice on CRM pages for a site that still sends through the CRM's own
 * sending account: email is moving to FluentSMTP. Sites without that account
 * never see it. Each admin can dismiss it for themselves.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the notice is due for the current user: an admin, on a site whose
 * own account sends right now, who hasn't dismissed it.
 *
 * @return bool
 */
function mankai_mail_move_notice_due() {
	if ( ! current_user_can( 'manage_options' ) || ! mankai_mail_account_in_use() ) {
		return false;
	}
	if ( get_user_meta( get_current_user_id(), 'mankai_portal_mail_move_notice_dismissed', true ) ) {
		return false;
	}
	$status = mankai_mail_delivery_status();
	return 'account' === $status['mode'];
}

/**
 * Why the last email through the account failed, when the most recent one did.
 *
 * @return string Error text, or '' when the last one went (or none is logged).
 */
function mankai_mail_move_account_last_error() {
	global $wpdb;
	if ( ! function_exists( 'mankai_mail_log_ready' ) || ! mankai_mail_log_ready() ) {
		return '';
	}
	$table = mankai_mail_log_table();
	$row   = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one row, read once per page.
		$wpdb->prepare( "SELECT status, error FROM {$table} WHERE transport = %s AND status IN ('sent','failed','retrying') ORDER BY id DESC LIMIT 1", 'smtp' ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from mankai_mail_log_table().
		ARRAY_A
	);
	if ( ! is_array( $row ) || 'sent' === $row['status'] ) {
		return '';
	}
	return '' !== (string) $row['error'] ? (string) $row['error'] : __( 'the mail server refused it', 'mankai-crm' );
}

/**
 * The notice's HTML for the top of a CRM page.
 *
 * @param string[] $banners HTML of the banners already queued.
 * @return string[]
 */
function mankai_mail_move_notice_banner( $banners ) {
	if ( ! mankai_mail_move_notice_due() ) {
		return $banners;
	}
	$settings = mankai_admin_portal_url( 'settings', array( 'cps_tab' => 'comm-smtp' ) );
	$dismiss  = wp_nonce_url( admin_url( 'admin-post.php?action=mankai_mail_dismiss_move_notice' ), 'mankai_mail_dismiss_move_notice' );
	$error    = mankai_mail_move_account_last_error();

	$html = '<div class="notice notice-warning inline cp-portal-notice cp-hub-inline-notice cp-admin-notice cp-admin-notice--warning cp-mail-move-notice" role="status"><p>';
	if ( '' === $error ) {
		$html .= esc_html__( 'Mankai CRM is moving email sending to FluentSMTP. Your email still works.', 'mankai-crm' ) . ' ';
	} else {
		$html .= esc_html__( 'Mankai CRM is moving email sending to FluentSMTP.', 'mankai-crm' ) . ' ';
		/* translators: %s: the mail server's error. */
		$html .= esc_html( sprintf( __( 'The last email through the CRM’s sending account failed: %s. FluentSMTP fixes this.', 'mankai-crm' ), $error ) ) . ' ';
	}
	$html .= '<a href="' . esc_url( $settings ) . '">' . esc_html__( 'Set it up in Settings > Email delivery.', 'mankai-crm' ) . '</a> ';
	$html .= '<a class="cp-mail-move-notice__dismiss" href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss', 'mankai-crm' ) . '</a>';
	$html .= '</p></div>';

	$banners[] = $html;
	return $banners;
}

/**
 * Dismiss the notice for the current admin, then go back.
 *
 * @return void
 */
function mankai_mail_dismiss_move_notice() {
	check_admin_referer( 'mankai_mail_dismiss_move_notice' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'mankai-crm' ), '', array( 'response' => 403 ) );
	}
	update_user_meta( get_current_user_id(), 'mankai_portal_mail_move_notice_dismissed', time() );
	$back = wp_get_referer();
	wp_safe_redirect( $back ? $back : admin_url( 'admin.php?page=mankai' ) );
	exit;
}

if ( function_exists( 'add_action' ) ) {
	add_filter( 'mankai_admin_portal_top_banners', 'mankai_mail_move_notice_banner', 30 );
	add_action( 'admin_post_mankai_mail_dismiss_move_notice', 'mankai_mail_dismiss_move_notice' );
}
