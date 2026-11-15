<?php
/**
 * Moving email sending to FluentSMTP: stage 1 of retiring the CRM's own sending
 * account (mankai_mail_settings).
 *
 * The account keeps sending exactly as before until FluentSMTP is set up and a
 * "Send a test email" goes through it. Then the account is switched off by a flag
 * (mankai_mail_settings_retired) and nothing is deleted. Its stored password is
 * removed only after FluentSMTP has carried two emails in normal use and seven
 * days have passed, whichever comes later. Host, port, encryption, username and
 * From are copied to mankai_mail_settings_backup, which stays until stage 2 removes
 * this code.
 *
 * mankai_mail_settings keeps its old format throughout, so an older plugin version
 * still reads it and sends. Nothing here writes to FluentSMTP or any other plugin.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a sending account of the CRM's own is saved (a mail server is filled in).
 *
 * @return bool
 */
function mankai_mail_has_account() {
	$stored = get_option( 'mankai_mail_settings', array() );
	return is_array( $stored ) && '' !== trim( (string) ( $stored['smtp_host'] ?? '' ) );
}

/**
 * Whether the account was switched off after the move to FluentSMTP.
 *
 * @return bool
 */
function mankai_mail_account_retired() {
	$retired = get_option( 'mankai_mail_settings_retired', array() );
	return is_array( $retired ) && ! empty( $retired['at'] );
}

/**
 * Whether the account is saved and not switched off: it sends whenever no mail
 * plugin is set up.
 *
 * @return bool
 */
function mankai_mail_account_in_use() {
	return mankai_mail_has_account() && ! mankai_mail_account_retired();
}

/**
 * Switch the account off: copy what identifies it to the backup option and set
 * the flag. The account's own option is left exactly as it is.
 *
 * @param string $via Mail plugin that now sends (signature key).
 * @param int    $now Unix time (0 = now).
 * @return bool Whether it was switched off now.
 */
function mankai_mail_retire_account( $via, $now = 0 ) {
	if ( ! mankai_mail_account_in_use() ) {
		return false;
	}
	$stored = (array) get_option( 'mankai_mail_settings', array() );
	$keep   = array( 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_username', 'from_email', 'from_name', 'reply_to', 'smtp_verify_cert' );
	update_option( 'mankai_mail_settings_backup', array_intersect_key( $stored, array_flip( $keep ) ), false );
	update_option(
		'mankai_mail_settings_retired',
		array(
			'at'               => $now ? (int) $now : time(),
			'via'              => sanitize_key( (string) $via ),
			'sends'            => 0,
			'password_removed' => 0,
		),
		false
	);
	return true;
}

/**
 * After "Send a test email": switch the account off when the test went through
 * FluentSMTP and the account is still in use.
 *
 * @param bool                 $sent     What wp_mail() returned.
 * @param array<string,string> $delivery mankai_mail_observer_last_delivery().
 * @param array<string,mixed>  $status   mankai_mail_delivery_status(), read before the send.
 * @return bool Whether the account was switched off now.
 */
function mankai_mail_move_after_test( $sent, array $delivery, array $status ) {
	$through_fluent = 'plugin' === ( $status['mode'] ?? '' )
		&& 'fluent-smtp' === ( $status['plugin']['slug'] ?? '' )
		&& 'plugin' === ( $delivery['transport'] ?? '' )
		&& 'sent' === ( $delivery['status'] ?? '' );
	return $sent && $through_fluent && mankai_mail_retire_account( 'fluent-smtp' );
}

/**
 * Count an email FluentSMTP carried in normal use after the switch (the test
 * email doesn't count), then see whether the old password can go.
 *
 * @param array<string,mixed> $row The delivery log row of a finished send.
 * @return void
 */
function mankai_mail_move_note_send( $row ) {
	$retired = get_option( 'mankai_mail_settings_retired', array() );
	if ( ! is_array( $retired ) || empty( $retired['at'] ) || ! empty( $retired['password_removed'] ) || ! is_array( $row ) ) {
		return;
	}
	$plugin = function_exists( 'mankai_mail_sending_plugin' ) ? mankai_mail_sending_plugin() : null;
	if ( 'sent' !== ( $row['status'] ?? '' ) || 'plugin' !== ( $row['transport'] ?? '' ) || 'mail_test' === ( $row['event_key'] ?? '' ) || 'fluent-smtp' !== ( $plugin['slug'] ?? '' ) ) {
		return;
	}
	$retired['sends'] = absint( $retired['sends'] ?? 0 ) + 1;
	update_option( 'mankai_mail_settings_retired', $retired, false );
	mankai_mail_move_maybe_remove_password();
}

/**
 * Remove the old account's stored password once FluentSMTP has carried two
 * emails in normal use and seven days have passed since the switch.
 *
 * @param int $now Unix time (0 = now).
 * @return bool Whether it was removed now.
 */
function mankai_mail_move_maybe_remove_password( $now = 0 ) {
	$retired = get_option( 'mankai_mail_settings_retired', array() );
	$now     = $now ? (int) $now : time();
	if ( ! is_array( $retired ) || empty( $retired['at'] ) || ! empty( $retired['password_removed'] ) ) {
		return false;
	}
	if ( absint( $retired['sends'] ?? 0 ) < 2 || $now < (int) $retired['at'] + 7 * DAY_IN_SECONDS ) {
		return false;
	}
	$stored = get_option( 'mankai_mail_settings', array() );
	if ( is_array( $stored ) && '' !== (string) ( $stored['smtp_password'] ?? '' ) ) {
		$stored['smtp_password'] = '';
		update_option( 'mankai_mail_settings', $stored, false );
	}
	$retired['password_removed'] = $now;
	update_option( 'mankai_mail_settings_retired', $retired, false );
	return true;
}

/**
 * Daily: the seven days may pass without another email.
 *
 * @return void
 */
function mankai_mail_move_daily() {
	mankai_mail_move_maybe_remove_password();
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'mankai_mail_observed', 'mankai_mail_move_note_send' );
	add_action( 'mankai_portal_webhook_cron', 'mankai_mail_move_daily', 61 );
}
