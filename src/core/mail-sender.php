<?php
/**
 * Who the CRM's email says it is from: the From address, the sender name and the Reply-To address that mankai_mail()
 * puts on an email that doesn't set its own.
 *
 * They used to live inside the old sending account (mankai_mail_settings). Since stage 2 of retiring that account
 * they live in the mankai_mail_sender option, copied from the account (or from its backup) the first time they are
 * read, so a site keeps the same From, name and Reply-To after the account's options are deleted.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The sender, copied on first read from the old account or its backup.
 *
 * @return array{from_email:string,from_name:string,reply_to:string}
 */
function mankai_mail_sender() {
	$sender = get_option( 'mankai_mail_sender', false );
	if ( ! is_array( $sender ) ) {
		$sender = mankai_mail_sender_copy();
	}
	return array(
		'from_email' => (string) ( $sender['from_email'] ?? '' ),
		'from_name'  => (string) ( $sender['from_name'] ?? '' ),
		'reply_to'   => (string) ( $sender['reply_to'] ?? '' ),
	);
}

/**
 * Copy From, name and Reply-To into mankai_mail_sender from the old account, or from its backup once the account is
 * gone, or from the Communications option on a site so old its account was never copied out of it. A site that never
 * had any of these gets an empty sender, so the copy runs once. Nothing is saved while a site that still needs the old
 * account waits for its one-time copy out of the Communications option.
 *
 * @return array{from_email:string,from_name:string,reply_to:string} The sender.
 */
function mankai_mail_sender_copy() {
	$saved = get_option( 'mankai_mail_sender', false );
	if ( is_array( $saved ) ) {
		return $saved;
	}
	$account = get_option( 'mankai_mail_settings', false );
	$source  = is_array( $account ) ? $account : get_option( 'mankai_mail_settings_backup', array() );
	$source  = is_array( $source ) ? $source : array();
	$comm    = get_option( 'mankai_comm_email_settings', array() );
	$address = is_array( $comm ) ? (string) ( $comm['email_address'] ?? '' ) : '';
	$sender  = array(
		'from_email' => sanitize_email( (string) ( $source['from_email'] ?? $address ) ),
		'from_name'  => sanitize_text_field( (string) ( $source['from_name'] ?? '' ) ),
		'reply_to'   => sanitize_email( (string) ( $source['reply_to'] ?? $address ) ),
	);
	$waiting = ! is_array( $account ) && function_exists( 'mankai_mail_legacy_smtp_needed' ) && mankai_mail_legacy_smtp_needed();
	if ( ! $waiting ) {
		update_option( 'mankai_mail_sender', $sender, false );
	}
	return $sender;
}
