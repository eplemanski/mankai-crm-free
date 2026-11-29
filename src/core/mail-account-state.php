<?php
/**
 * The CRM's old sending account (mankai_mail_settings), stage 2 of retiring it.
 *
 * Stage 1 (Mankai 1.1) stopped new accounts and switched a saved one off once a "Send a test email" went through
 * FluentSMTP. Stage 2 takes its code out of every site that no longer needs it:
 *
 * - A site whose account still sends (saved, not switched off) loads src/core/mail-legacy-smtp.php: it keeps sending
 *   through that account, sees the notice that email is moving to FluentSMTP, and moves the day a test goes through
 *   FluentSMTP. That file goes one release later.
 * - A site that moved (mankai_mail_settings_retired set) never loads it. On the first request after the update, the
 *   account's own options are deleted (password included); what identified the account stays in
 *   mankai_mail_settings_backup until the move is confirmed (FluentSMTP carried two emails and seven days passed).
 *
 * From, Reply-To and the sender name live in mankai_mail_sender (mail-sender.php) from now on, copied before anything
 * is deleted.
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
 * Whether the account is saved and not switched off: it sends whenever no mail plugin is set up.
 *
 * @return bool
 */
function mankai_mail_account_in_use() {
	return mankai_mail_has_account() && ! mankai_mail_account_retired();
}

/**
 * Whether this site still needs the old account's code: its account sends, or a very old site still has the account
 * in the Communications option, waiting for its one-time copy into mankai_mail_settings.
 *
 * @return bool
 */
function mankai_mail_legacy_smtp_needed() {
	if ( mankai_mail_account_in_use() ) {
		return true;
	}
	if ( mankai_mail_account_retired() || get_option( 'mankai_mail_settings_migrated' ) ) {
		return false;
	}
	$comm = get_option( 'mankai_comm_email_settings', array() );
	return is_array( $comm ) && '' !== trim( (string) ( $comm['smtp_host'] ?? '' ) );
}

/**
 * Stage 2 on a site that moved: copy the sender into mankai_mail_sender, then delete the account's own options.
 * mankai_mail_settings_backup stays until the move is confirmed; the switched-off record stays as the marker.
 *
 * @return bool Whether anything was deleted on this call.
 */
function mankai_mail_stage2_cleanup() {
	if ( ! mankai_mail_account_retired() || false === get_option( 'mankai_mail_settings', false ) ) {
		return false;
	}
	if ( function_exists( 'mankai_mail_sender_copy' ) ) {
		mankai_mail_sender_copy();
	}
	delete_option( 'mankai_mail_settings' );
	delete_option( 'mankai_mail_settings_migrated' );
	delete_option( 'mankai_mail_override_seen' );
	mankai_mail_move_maybe_confirm();
	return true;
}

/**
 * Count an email FluentSMTP carried in normal use after the switch (the test email doesn't count), then see whether
 * the move is confirmed.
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
	mankai_mail_move_maybe_confirm();
}

/**
 * The move is confirmed once FluentSMTP has carried two emails in normal use and seven days have passed since the
 * switch. Then the old password goes, if a site still has it, and so does the backup of the account's details.
 *
 * @param int $now Unix time (0 = now).
 * @return bool Whether the move was confirmed on this call.
 */
function mankai_mail_move_maybe_confirm( $now = 0 ) {
	$retired = get_option( 'mankai_mail_settings_retired', array() );
	$now     = $now ? (int) $now : time();
	if ( ! is_array( $retired ) || empty( $retired['at'] ) ) {
		return false;
	}
	if ( empty( $retired['password_removed'] ) ) {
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
	}
	return (bool) delete_option( 'mankai_mail_settings_backup' );
}

/**
 * Daily: the seven days may pass without another email.
 *
 * @return void
 */
function mankai_mail_move_daily() {
	mankai_mail_move_maybe_confirm();
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'init', 'mankai_mail_stage2_cleanup', 7 );
	add_action( 'mankai_mail_observed', 'mankai_mail_move_note_send' );
	add_action( 'mankai_portal_webhook_cron', 'mankai_mail_move_daily', 61 );
}
