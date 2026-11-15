<?php
/**
 * Who sends this site's email right now, and why: a mail plugin, the Email
 * delivery account, or the host's own mail. One answer for Settings > Email
 * delivery, System Health and the test email.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The sending situation.
 *
 * @return array{mode:string,reason:string,detail:string,plugin:array<string,string>|null,account:string,from:string,idle:string[],wp_mail_owner:string,override:array<string,mixed>|null,warning:string,no_studio:string}
 *   mode: plugin | account | host. reason (host mode): no_host | retired | switched_off.
 *   warning (account mode): password_unreadable | no_password | other_sender | ''.
 *   no_studio: the event key of a studio notice that went unsent for want of a studio address, or ''.
 */
function mankai_mail_delivery_status() {
	$settings = mankai_mail_get_settings();
	$stored   = get_option( MANKAI_MAIL_OPT_SETTINGS, array() );
	$status   = array(
		'mode'          => 'host',
		'reason'        => '',
		'detail'        => '',
		'plugin'        => null,
		'account'       => '',
		'from'          => '',
		'idle'          => array_map( 'mankai_mail_third_party_label', mankai_mail_idle_mail_plugins() ),
		'wp_mail_owner' => mankai_mail_third_party_label( mankai_mail_wp_mail_owner() ),
		'override'      => null,
		'warning'       => '',
		'no_studio'     => mankai_mail_no_studio_event(),
	);

	$plugin = mankai_mail_sending_plugin();
	if ( $plugin ) {
		$status['mode']   = 'plugin';
		$status['plugin'] = array(
			'slug'  => $plugin['slug'],
			'label' => $plugin['label'],
			'url'   => mankai_mail_third_party_settings_url( $plugin['slug'] ),
		);
		return $status;
	}

	$host = trim( (string) $settings['smtp_host'] );
	if ( '' === $host ) {
		$status['reason'] = 'no_host';
		return $status;
	}
	if ( mankai_mail_account_retired() ) {
		$status['reason'] = 'retired';
		return $status;
	}
	if ( ! mankai_mail_should_manage_smtp() ) {
		$status['reason'] = 'switched_off';
		$status['detail'] = implode( ', ', mankai_mail_hook_owners( 'mankai_mail_manage_smtp' ) );
		return $status;
	}

	$status['mode']    = 'account';
	$port              = absint( $settings['smtp_port'] );
	$status['account'] = $host . ':' . ( 0 === $port ? 587 : $port );
	$status['from']    = mankai_mail_account_from( $settings );
	if ( is_array( $stored ) && '' !== (string) ( $stored['smtp_password'] ?? '' ) && '' === (string) $settings['smtp_password'] ) {
		$status['warning'] = 'password_unreadable';
	} elseif ( '' !== trim( (string) $settings['smtp_username'] ) && '' === (string) $settings['smtp_password'] ) {
		$status['warning'] = 'no_password';
	}
	$seen = get_option( 'mankai_mail_override_seen', array() );
	if ( is_array( $seen ) && ! empty( $seen['at'] ) && time() - (int) $seen['at'] < 30 * DAY_IN_SECONDS ) {
		$status['override'] = $seen;
		if ( false === ( $seen['reasserted'] ?? true ) ) {
			$status['warning'] = 'other_sender';
		}
	}
	return $status;
}

/**
 * The status as words: a short value, the full sentence (Email delivery), the
 * reason when it falls back to host mail, and what follows the value (System Health).
 *
 * @param array<string,mixed>|null $status mankai_mail_delivery_status(), or null to read it.
 * @return array{ok:bool,value:string,text:string,reason:string,detail:string}
 */
function mankai_mail_delivery_status_text( $status = null ) {
	$status = is_array( $status ) ? $status : mankai_mail_delivery_status();
	$extra  = mankai_mail_delivery_status_notes( $status );
	$reason = '';

	if ( 'plugin' === $status['mode'] ) {
		$label = (string) $status['plugin']['label'];
		$ok    = true;
		/* translators: %s: mail plugin name, e.g. FluentSMTP. */
		$value = sprintf( __( 'sent by %s', 'mankai-crm' ), $label );
		/* translators: %s: mail plugin name, e.g. FluentSMTP. */
		$lead = sprintf( __( 'Email is sent by %s.', 'mankai-crm' ), $label );
		$rest = __( 'Its own settings decide the account and the From address.', 'mankai-crm' );
	} elseif ( 'account' === $status['mode'] && 'other_sender' === $status['warning'] ) {
		$ok = false;
		/* translators: %s: mail server and port. */
		$value = sprintf( __( 'another mail server is used instead of %s', 'mankai-crm' ), $status['account'] );
		/* translators: %s: mail server and port. */
		$lead = sprintf( __( 'Email: another mail server is used instead of your account on %s.', 'mankai-crm' ), $status['account'] );
		$rest = '';
	} elseif ( 'account' === $status['mode'] ) {
		$ok = '' === $status['warning'];
		/* translators: %s: mail server and port. */
		$value = sprintf( __( 'sending through %s', 'mankai-crm' ), $status['account'] );
		/* translators: %s: mail server and port. */
		$lead = sprintf( __( 'Email: sending through your account on %s.', 'mankai-crm' ), $status['account'] );
		/* translators: %s: From address. */
		$rest = '' !== $status['from'] ? sprintf( __( 'From %s.', 'mankai-crm' ), $status['from'] ) : __( 'From the address each email sets.', 'mankai-crm' );
	} else {
		$ok      = false;
		$reasons = array(
			'no_host'      => __( 'no mail plugin is set up', 'mankai-crm' ),
			'retired'      => __( 'the CRM’s old sending account was switched off when email moved to FluentSMTP, and FluentSMTP isn’t sending now', 'mankai-crm' ),
			/* translators: %s: plugin or file names. */
			'switched_off' => sprintf( __( 'code on this site switches the sending account off (%s)', 'mankai-crm' ), '' !== $status['detail'] ? $status['detail'] : __( 'a mankai_mail_manage_smtp filter, often in a must-use plugin', 'mankai-crm' ) ),
		);
		$reason  = $reasons[ $status['reason'] ] ?? $reasons['no_host'];
		/* translators: %s: why. */
		$value = sprintf( __( 'falling back to host mail because %s', 'mankai-crm' ), $reason );
		/* translators: %s: why. */
		$lead = sprintf( __( 'Email: falling back to host mail (PHP mail) because %s.', 'mankai-crm' ), $reason );
		$rest = __( 'Host mail often lands in spam, and some hosts cap it (EasyWP allows 50 a day). To fix it, set up FluentSMTP: Settings > Email delivery shows how.', 'mankai-crm' );
	}

	if ( ! empty( $status['no_studio'] ) ) {
		$ok = false;
	}

	return array(
		'ok'     => $ok,
		'value'  => $value,
		'text'   => trim( $lead . ' ' . $rest . ' ' . $extra ),
		'reason' => $reason,
		'detail' => trim( $rest . ' ' . $extra ),
	);
}

/**
 * The sentences that qualify the status: an unreadable password, a plugin that
 * isn't set up, a replaced wp_mail(), an override the account was put back after.
 *
 * @param array<string,mixed> $status mankai_mail_delivery_status().
 * @return string
 */
function mankai_mail_delivery_status_notes( array $status ) {
	$notes = array();
	if ( ! empty( $status['no_studio'] ) ) {
		$notes[] = __( 'Emails meant for you (new bookings, payments, contact form messages) were not sent because the site has no valid studio email address. Add one in Settings > General.', 'mankai-crm' );
	}
	if ( 'password_unreadable' === $status['warning'] ) {
		$notes[] = __( 'The saved password can’t be read on this server (its security keys changed, for example after a move), so the mail server will refuse the sign-in. Set up FluentSMTP with the same account and type the password there: Settings > Email delivery shows how.', 'mankai-crm' );
	} elseif ( 'no_password' === $status['warning'] ) {
		$notes[] = __( 'A username is saved without a password, so the mail server will refuse the sign-in.', 'mankai-crm' );
	}
	if ( ! empty( $status['idle'] ) ) {
		/* translators: %s: mail plugin names. */
		$notes[] = sprintf( __( '%s is installed but not set up, so it doesn’t send anything itself.', 'mankai-crm' ), implode( ', ', $status['idle'] ) );
	}
	if ( '' !== $status['wp_mail_owner'] && 'plugin' !== $status['mode'] ) {
		/* translators: %s: plugin name. */
		$notes[] = sprintf( __( 'WordPress’s mail function is replaced by %s, which may send its own way: the Delivery log shows how each email really went.', 'mankai-crm' ), $status['wp_mail_owner'] );
	}
	if ( is_array( $status['override'] ) && false === ( $status['override']['reasserted'] ?? true ) ) {
		$owners  = implode( ', ', (array) ( $status['override']['owners'] ?? array() ) );
		$notes[] = '' !== $owners
			/* translators: %s: plugin or file names. */
			? sprintf( __( 'Other code (%s) sends email through its own mail server instead of this account. Turn one of them off so it is clear which one sends.', 'mankai-crm' ), $owners )
			: __( 'Other code sends email through its own mail server instead of this account. Turn one of them off so it is clear which one sends.', 'mankai-crm' );
	} elseif ( is_array( $status['override'] ) ) {
		$owners  = implode( ', ', (array) ( $status['override']['owners'] ?? array() ) );
		$notes[] = '' !== $owners
			/* translators: %s: plugin or file names. */
			? sprintf( __( 'Other code (%s) changed how email is sent after the CRM set it; the CRM put your account back each time.', 'mankai-crm' ), $owners )
			: __( 'Other code changed how email is sent after the CRM set it; the CRM put your account back each time.', 'mankai-crm' );
	}
	return implode( ' ', $notes );
}

/**
 * Remember that a notice meant for the studio was not sent because the site has no valid studio email address.
 *
 * The recipient lookup (mankai_portal_email_events_find_live_recipient()) skips the send and logs a line that is quiet
 * by default, so the studio never learned its new-booking, payment and contact-form notices were going nowhere. This marks the moment
 * (at most once in five minutes per event) for the Email delivery status and System Health to report.
 *
 * @param string $event_key Email event key, e.g. payment_studio_received.
 * @return void
 */
function mankai_mail_note_no_studio_address( $event_key ) {
	$event_key = sanitize_key( (string) $event_key );
	$seen      = get_option( 'mankai_mail_no_studio_seen', array() );
	if ( is_array( $seen ) && ( $seen['event'] ?? '' ) === $event_key && ! empty( $seen['at'] ) && time() - (int) $seen['at'] < 5 * MINUTE_IN_SECONDS ) {
		return;
	}
	update_option(
		'mankai_mail_no_studio_seen',
		array(
			'at'    => time(),
			'event' => $event_key,
		),
		false
	);
}

/**
 * The event key of a studio notice that went unsent in the last 30 days for want of a studio email address, or ''.
 *
 * Empty again as soon as the site has a valid studio address: the note answers "is it still broken", not "did it ever break".
 *
 * @return string
 */
function mankai_mail_no_studio_event() {
	$seen = get_option( 'mankai_mail_no_studio_seen', array() );
	if ( ! is_array( $seen ) || empty( $seen['at'] ) || time() - (int) $seen['at'] >= 30 * DAY_IN_SECONDS ) {
		return '';
	}
	if ( function_exists( 'mankai_portal_studio_email' ) && '' !== mankai_portal_studio_email() ) {
		return '';
	}
	return sanitize_key( (string) ( $seen['event'] ?? '' ) );
}
