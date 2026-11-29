<?php
/**
 * Settings > Email delivery: "Send test email". Sends a real email to the
 * signed-in admin through the same path as every CRM email and reports what
 * really happened: the transport and server, the From used, or the exact error.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AJAX: send the test email to the current user.
 *
 * @return void
 */
function mankai_comm_handle_send_test_email() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( __( 'Not allowed.', 'mankai-crm' ) );
	}
	check_ajax_referer( 'mankai_comm_save_settings', 'cp_comm_settings_nonce' );

	$to = (string) wp_get_current_user()->user_email;
	if ( ! is_email( $to ) ) {
		wp_send_json_error( __( 'Your user account has no valid email address to send the test to.', 'mankai-crm' ) );
	}
	$report = mankai_comm_send_test_email( $to );
	if ( $report['ok'] ) {
		wp_send_json_success( $report['message'] );
	}
	wp_send_json_error( $report['message'] );
}

/**
 * Send the test and describe the outcome.
 *
 * @param string $to Recipient.
 * @return array{ok:bool,message:string}
 */
function mankai_comm_send_test_email( $to ) {
	$site = function_exists( 'mankai_portal_email_events_studio_site_name' ) ? mankai_portal_email_events_studio_site_name() : (string) get_bloginfo( 'name' );
	$site = wp_specialchars_decode( $site, ENT_QUOTES );
	/* translators: %s: studio name. */
	$subject = sprintf( __( 'Test email from %s', 'mankai-crm' ), $site );
	$body    = '<p>' . esc_html__( 'This is a test from Settings > Email delivery. If it reached you, email from your CRM reaches this inbox.', 'mankai-crm' ) . '</p>';
	$before  = mankai_mail_delivery_status();

	// From and Reply-To as every CRM email has them, so the test shows the sender clients see.
	$config   = function_exists( 'mankai_portal_email_events_get_config' ) ? mankai_portal_email_events_get_config() : array();
	$headers  = function_exists( 'mankai_portal_email_events_send_headers' ) && is_array( $config['global'] ?? null )
		? mankai_portal_email_events_send_headers( array(), $config['global'], array() )
		: array();
	$sent     = (bool) mankai_mail(
		$to,
		$subject,
		$body,
		array(
			'event_key' => 'mail_test',
			'headers'   => $headers,
			'retry'     => false,
		)
	);
	$delivery = mankai_mail_observer_last_delivery();
	$retired  = function_exists( 'mankai_mail_move_after_test' ) && mankai_mail_move_after_test( $sent, $delivery, $before );
	$report   = mankai_comm_send_test_report( $sent, $to, $delivery, mankai_mail_delivery_status() );
	$note     = mankai_comm_send_test_move_note( $sent, $retired, $before );
	if ( '' !== $note ) {
		$report['message'] .= ' ' . $note;
	}
	return $report;
}

/**
 * What a FluentSMTP test did to the CRM's old sending account.
 *
 * @param bool                $sent    Whether the test went.
 * @param bool                $retired Whether the old account was switched off by it.
 * @param array<string,mixed> $status  mankai_mail_delivery_status() before the test.
 * @return string
 */
function mankai_comm_send_test_move_note( $sent, $retired, array $status ) {
	if ( $retired ) {
		return __( 'The CRM’s old sending account is now switched off: FluentSMTP sends your email, and the account’s details are removed from the CRM.', 'mankai-crm' );
	}
	$fluent = 'plugin' === $status['mode'] && 'fluent-smtp' === ( $status['plugin']['slug'] ?? '' );
	if ( ! $sent && $fluent && mankai_mail_account_in_use() ) {
		return __( 'The CRM’s old sending account stays on until a test goes through FluentSMTP: fix the error in FluentSMTP and send another test.', 'mankai-crm' );
	}
	return '';
}

/**
 * The words for a test result.
 *
 * @param bool                 $sent     Whether wp_mail() accepted it.
 * @param string               $to       Recipient.
 * @param array<string,string> $delivery mankai_mail_observer_last_delivery().
 * @param array<string,mixed>  $status   mankai_mail_delivery_status().
 * @return array{ok:bool,message:string}
 */
function mankai_comm_send_test_report( $sent, $to, array $delivery, array $status ) {
	$via  = '' !== $delivery['transport_detail'] ? $delivery['transport_detail'] : __( 'WordPress mail', 'mankai-crm' );
	$from = '' !== $delivery['from_address'] ? $delivery['from_address'] : __( 'not recorded', 'mankai-crm' );

	if ( ! $sent ) {
		$error = '' !== $delivery['error'] ? mankai_mail_sanitize_error( $delivery['error'] ) : __( 'no reason given', 'mankai-crm' );
		return array(
			'ok'      => false,
			/* translators: 1: transport, 2: the error, 3: what to do. */
			'message' => sprintf( __( 'Not sent through %1$s: %2$s. %3$s', 'mankai-crm' ), $via, $error, mankai_comm_settings_log_error_hint( 'failed', $error ) ),
		);
	}

	/* translators: 1: recipient, 2: transport, 3: From. */
	$message = sprintf( __( 'Sent to %1$s through %2$s, from %3$s.', 'mankai-crm' ), $to, $via, $from );
	if ( in_array( $delivery['transport'], array( 'php_mail', 'sendmail', 'wp_mail' ), true ) ) {
		$reason   = mankai_mail_delivery_status_text( $status )['reason'];
		$message .= ' ' . ( '' !== $reason
			/* translators: %s: why email falls back to host mail. */
			? sprintf( __( 'That is the host’s own mail, not a sending account, because %s.', 'mankai-crm' ), $reason )
			: __( 'That is the host’s own mail, not your sending account: something on this site changed it after the CRM set your account. System Health names it.', 'mankai-crm' ) );
	}
	$message .= ' ' . __( 'Check that inbox, and its spam folder.', 'mankai-crm' );
	return array(
		'ok'      => true,
		'message' => $message,
	);
}
