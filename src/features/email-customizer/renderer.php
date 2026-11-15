<?php
/**
 * The Emails route (email-customizer): each email's on/off switch and Send test (the list is drawn by the browser). The editor that
 * changes an email's words and layout is the Pro module in src/pro/email-customizer/; this file only
 * offers it the hooks it plugs into (mankai_portal_email_can_customize_templates, mankai_portal_email_customizer_list_urls,
 * mankai_portal_email_customizer_row_links and mankai_portal_email_customizer_editor).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/list-data.php';
require_once __DIR__ . '/list-filters.php';
require_once __DIR__ . '/list-rows.php';
require_once __DIR__ . '/switch-guard.php';
require_once __DIR__ . '/conversation-send-test.php';

/**
 * The email customizer route's PHP page: the editor of a module that edits emails, where one is there (ec_design for
 * the shared design, ec_edit for one email, ec_new for a studio email of its own). The list is a retired page (the
 * browser draws it), so any other address ends in the retired card.
 *
 * @return void
 */
function mankai_admin_portal_email_customizer_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		echo '<p>' . esc_html__( 'You do not have permission to access this page.', 'mankai-crm' ) . '</p>';
		return;
	}

	$edit_key  = isset( $_GET['ec_edit'] ) ? sanitize_key( wp_unslash( $_GET['ec_edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen to show; nothing is saved.
	$is_new    = isset( $_GET['ec_new'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen to show.
	$is_wp     = ! empty( $_GET['ec_wp'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen to show.
	$is_design = ! empty( $_GET['ec_design'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen to show.

	$screen = '';
	if ( $is_design ) {
		$screen = 'design';
	} elseif ( $is_new ) {
		$screen = 'new';
	} elseif ( '' !== $edit_key ) {
		$screen = 'edit';
	}

	if ( '' !== $screen && mankai_portal_email_can_customize_templates() && has_action( 'mankai_portal_email_customizer_editor' ) ) {
		/**
		 * Prints the editor for one screen of this route. The Pro module answers it.
		 *
		 * @param string $screen   'design' (the shared design), 'edit' (one email) or 'new' (a studio email of its own).
		 * @param string $edit_key The email being edited ('' for the design and for a new one).
		 * @param bool   $is_wp    Whether it is one of the WordPress account emails.
		 */
		do_action( 'mankai_portal_email_customizer_editor', $screen, $edit_key, $is_wp );
		return;
	}

	mankai_app_retired_page(); // The list has no PHP page (src/app/retired.php).
}

/*
 * ================================================================
 * LIST VIEW - Full-bleed flat table (Workflows / Documents parity);
 * its rows and filters: list-filters.php.
 * ================================================================
 */

/**
 * Dashicon slug (no prefix) that best represents one email template.
 *
 * @param string $event_key Event or custom-template key.
 * @return string
 */
function mankai_portal_admin_email_template_dashicon( $event_key ) {
	$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $event_key ) : strtolower( (string) $event_key );
	$map = array(
		'conversation_identify_verify'         => 'email-alt',
		'conversation_action_card'             => 'index-card',
		'conversation_missed_messages'         => 'format-chat',
		'installment_paid_in_full'             => 'yes-alt',
		'upcoming_payment_reminder'            => 'clock',
		'overdue_payment_reminder'             => 'warning',
		// rules-allow: file-size the template icon, tone and sends-when maps live in this file, which is already over 1000 lines
		'invoice_ready'                        => 'text-page',
		'payment_receipt'                      => 'media-text',
		'refund_issued'                        => 'undo',
		'gift_card_purchased'                  => 'tickets-alt',
		'gift_card_balance_update'             => 'money-alt',
		'new_document_available'               => 'media-document',
		'document_signed'                      => 'yes',
		'document_sign_reminder'               => 'edit',
		'booking_confirmed'                    => 'calendar-alt',
		'booking_canceled'                     => 'dismiss',
		'booking_rescheduled'                  => 'calendar',
		'session_reminder'                     => 'backup',
		'session_status_change'                => 'camera',
		'lead_appointment_scheduled'           => 'groups',
		'gallery_proofs_ready'                 => 'heart',
		'gallery_delivered'                    => 'format-gallery',
		'gallery_selection_reminder'           => 'images-alt2',
		'gallery_expiry_reminder'              => 'hourglass',
		'gallery_access_extended'              => 'clock',
		'review_request'                       => 'star-filled',
		'print_order_confirmation'             => 'printer',
		'print_order_status_updated'           => 'update-alt',
		'print_order_tracking_updated'         => 'location',
		'quote_sent'                           => 'media-spreadsheet',
		'quote_follow_up'                      => 'phone',
		'quote_changes_requested'              => 'welcome-write-blog',
		'quote_declined'                       => 'no-alt',
		'contact_form_received'                => 'feedback',
		'lead_auto_reply'                      => 'share',
		'questionnaire_sent'                   => 'list-view',
		'questionnaire_reminder'               => 'clipboard',
		'wp_new_user_notification_email_admin' => 'admin-users',
		'wp_new_user_notification_email'       => 'id-alt',
		'wp_retrieve_password'                 => 'unlock',
		'wp_password_change_email'             => 'privacy',
		'wp_email_change_email'                => 'email',
		'client_migration_notice'              => 'migrate',
	);
	if ( isset( $map[ $key ] ) ) {
		return $map[ $key ];
	}
	if ( 0 === strpos( $key, 'conversation_' ) ) {
		return 'format-chat';
	}
	if ( 0 === strpos( $key, 'booking_' ) || 0 === strpos( $key, 'session_' ) ) {
		return 'calendar-alt';
	}
	if ( 0 === strpos( $key, 'print_' ) ) {
		return 'printer';
	}
	if ( 0 === strpos( $key, 'quote_' ) ) {
		return 'media-spreadsheet';
	}
	if ( 0 === strpos( $key, 'gallery_' ) ) {
		return 'format-gallery';
	}
	if ( 0 === strpos( $key, 'gift_' ) ) {
		return 'tickets-alt';
	}
	if ( 0 === strpos( $key, 'document_' ) ) {
		return 'media-document';
	}
	if ( 0 === strpos( $key, 'wp_' ) ) {
		return 'wordpress'; // phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- the dashicon's slug.
	}
	return 'email-alt2';
}

/**
 * Solid tile tone for a template icon (white glyph on color).
 *
 * @param string $event_key Event or custom-template key.
 * @return string
 */
function mankai_portal_admin_email_template_icon_tone( $event_key ) {
	$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $event_key ) : strtolower( (string) $event_key );
	$map = array(
		'conversation_identify_verify'         => 'blue',
		'conversation_action_card'             => 'indigo',
		'conversation_missed_messages'         => 'sky',
		'installment_paid_in_full'             => 'green',
		'upcoming_payment_reminder'            => 'amber',
		'overdue_payment_reminder'             => 'red',
		'invoice_ready'                        => 'blue',
		'payment_receipt'                      => 'teal',
		'refund_issued'                        => 'rose',
		'gift_card_purchased'                  => 'fuchsia',
		'gift_card_balance_update'             => 'amber',
		'new_document_available'               => 'sky',
		'document_signed'                      => 'green',
		'document_sign_reminder'               => 'orange',
		'booking_confirmed'                    => 'blue',
		'booking_canceled'                     => 'red',
		'booking_rescheduled'                  => 'cyan',
		'session_reminder'                     => 'amber',
		'session_status_change'                => 'indigo',
		'lead_appointment_scheduled'           => 'sky',
		'gallery_proofs_ready'                 => 'violet',
		'gallery_delivered'                    => 'pink',
		'gallery_selection_reminder'           => 'fuchsia',
		'gallery_expiry_reminder'              => 'orange',
		'gallery_access_extended'              => 'green',
		'review_request'                       => 'amber',
		'print_order_confirmation'             => 'orange',
		'print_order_status_updated'           => 'cyan',
		'print_order_tracking_updated'         => 'teal',
		'quote_sent'                           => 'indigo',
		'quote_follow_up'                      => 'amber',
		'quote_changes_requested'              => 'orange',
		'quote_declined'                       => 'rose',
		'contact_form_received'                => 'teal',
		'lead_auto_reply'                      => 'sky',
		'questionnaire_sent'                   => 'violet',
		'questionnaire_reminder'               => 'pink',
		'wp_new_user_notification_email_admin' => 'slate',
		'wp_new_user_notification_email'       => 'blue',
		'wp_retrieve_password'                 => 'amber',
		'wp_password_change_email'             => 'violet',
		'wp_email_change_email'                => 'sky',
		'client_migration_notice'              => 'cyan',
	);
	if ( isset( $map[ $key ] ) ) {
		return $map[ $key ];
	}
	if ( 0 === strpos( $key, 'conversation_' ) ) {
		return 'indigo';
	}
	if ( 0 === strpos( $key, 'booking_' ) || 0 === strpos( $key, 'session_' ) ) {
		return 'blue';
	}
	if ( 0 === strpos( $key, 'print_' ) ) {
		return 'orange';
	}
	if ( 0 === strpos( $key, 'quote_' ) ) {
		return 'indigo';
	}
	if ( 0 === strpos( $key, 'gallery_' ) ) {
		return 'pink';
	}
	if ( 0 === strpos( $key, 'gift_' ) ) {
		return 'fuchsia';
	}
	if ( 0 === strpos( $key, 'document_' ) ) {
		return 'sky';
	}
	if ( 0 === strpos( $key, 'wp_' ) ) {
		return 'slate';
	}
	return 'slate';
}

/*
================================================================
	HELPERS
	================================================================
*/

/**
 * Returns the stored email events config.
 *
 * @return array Saved config, or an empty array when none is stored.
 */
function mankai_admin_portal_ec_get_config() {
	$opt = defined( 'MANKAI_PORTAL_OPT_EMAIL_EVENTS' ) ? MANKAI_PORTAL_OPT_EMAIL_EVENTS : 'mankai_portal_email_events_config';
	return get_option( $opt, array() );
}

/**
 * Saves the email events config.
 *
 * @param array $config Email events config to store.
 * @return void The option is updated.
 */
function mankai_admin_portal_ec_save_config( $config ) {
	$opt = defined( 'MANKAI_PORTAL_OPT_EMAIL_EVENTS' ) ? MANKAI_PORTAL_OPT_EMAIL_EVENTS : 'mankai_portal_email_events_config';
	update_option( $opt, $config, false );
}

/*
================================================================
	AJAX: Toggle on/off
	================================================================
*/

/**
 * AJAX: the Emails list's on/off switch. Staff only, nonce checked; an email that does not exist, or
 * switching off one that is always sent, is refused with a JSON error.
 *
 * @return void
 */
function mankai_admin_portal_ec_ajax_toggle() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( __( 'Unauthorized', 'mankai-crm' ) );
	}
	check_ajax_referer( 'mankai_ec_toggle', 'nonce' );

	$key     = sanitize_key( wp_unslash( $_POST['ec_key'] ?? '' ) );
	$enabled = absint( wp_unslash( $_POST['enabled'] ?? 0 ) ) ? 1 : 0;
	$is_wp   = ! empty( $_POST['ec_wp'] );

	// The refusal and the save are switch-guard.php's, which the browser-drawn Emails list saves through too.
	$refused = mankai_admin_portal_ec_set_enabled( $key, $enabled, $is_wp );
	if ( '' !== $refused ) {
		wp_send_json_error( $refused );
		return;
	}
	wp_send_json_success();
}

/*
================================================================
	AJAX: Send test email
	================================================================
*/

/**
 * Sends a test of one email template and returns the result as JSON.
 *
 * @return void Sends a JSON response and stops.
 */
function mankai_admin_portal_ec_ajax_send_test() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( __( 'Unauthorized', 'mankai-crm' ) );
	}
	check_ajax_referer( 'mankai_ec_send_test', 'nonce' );

	$key   = sanitize_key( wp_unslash( $_POST['ec_key'] ?? '' ) );
	$is_wp = ! empty( $_POST['ec_wp'] );

	if ( ! $key ) {
		wp_send_json_error( __( 'Missing event key.', 'mankai-crm' ) );
	}

	$result = mankai_admin_portal_ec_send_test_run( $key, $is_wp );

	if ( ! empty( $result['ok'] ) ) {
		wp_send_json_success( __( 'Sent!', 'mankai-crm' ) );
	} else {
		wp_send_json_error( $result['message'] ?? __( 'Send failed. Check your Admin Test Email setting in Email Events.', 'mankai-crm' ) );
	}
}

/**
 * Sends the test of one email to the studio's Admin Test Email, the way the Emails list and the editor's button do.
 * The caller has already checked who may do this. Nothing here reads a request.
 *
 * @param string $key   Event key.
 * @param bool   $is_wp Whether it is one of the WordPress account emails.
 * @return array<string,mixed> `ok`, and `message` when it was not sent.
 */
function mankai_admin_portal_ec_send_test_run( $key, $is_wp ) {
	$result = array( 'ok' => false );

	if ( $is_wp && function_exists( 'mankai_portal_wp_email_events_send_test' ) ) {
		$result = mankai_portal_wp_email_events_send_test( $key );
	} elseif ( ! $is_wp && function_exists( 'mankai_portal_email_events_send_test' ) ) {
		$result = function_exists( 'mankai_portal_ec_send_test' ) ? mankai_portal_ec_send_test( $key ) : mankai_portal_email_events_send_test( $key );
	}
	return (array) $result;
}
