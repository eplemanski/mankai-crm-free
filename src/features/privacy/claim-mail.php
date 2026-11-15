<?php
/**
 * No mail ever goes to a held booking's placeholder address.
 *
 * A guest who books with an existing client's email is held under a placeholder account whose address is
 * unconfirmed-<id>@claim.invalid (src/portal/booking-claim.php). The .invalid domain is reserved, so no mailbox
 * is behind it. The senders that matter hold their mail for the client (a receipt, a gift card's balance), but a
 * reminder, a workflow step or a staff send to "the client" reads the account's address too, and nothing may
 * go out to it: the guest's own address is the typed one, and the client's is theirs.
 *
 * So, whatever the sender and however it sends (wp_mail(), mankai_mail(), a mailer plugin that replaces it):
 *  - a message only for claim addresses loses every recipient the moment wp_mail() is called, before any other filter sees
 *    it, and is marked refused (an X-Mankai-Refused header); pre_wp_mail then answers "not sent", so nothing logs it
 *    as sent, it leaves no delivery-log row, and mankai_mail() queues no retry for it;
 *  - a message that also has a real recipient loses the claim addresses and goes to the rest (the wp_mail filter);
 *  - whatever still reaches the mailer is cleared of them there (phpmailer_init).
 *
 * Unlike the erased accounts' address (placeholder-mail.php), which answers "done", this answers "not sent": a
 * caller that logs "emailed to the client" on success must not log it for a message that went nowhere.
 *
 * Loads with the core files, not the staff files: mail is sent on public requests and in cron too.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'pre_wp_mail', 'mankai_privacy_refuse_claim_mail', PHP_INT_MIN, 2 );
add_filter( 'wp_mail', 'mankai_privacy_drop_claim_recipients', PHP_INT_MIN );
add_filter( 'mankai_mail_observer_log_short_circuit', 'mankai_privacy_keep_refused_claim_mail_out_of_log', 10, 2 );
add_action( 'phpmailer_init', 'mankai_privacy_clear_claim_recipients_from_mailer', PHP_INT_MAX );

/**
 * Whether an address is a held booking's placeholder address.
 *
 * @param string $email Address.
 * @return bool
 */
function mankai_privacy_is_claim_email( $email ) {
	$suffix = '@' . ( defined( 'MANKAI_BF_CLAIM_DOMAIN' ) ? MANKAI_BF_CLAIM_DOMAIN : 'claim.invalid' );
	$email  = strtolower( trim( (string) $email ) );
	return strlen( $email ) > strlen( $suffix ) && substr( $email, -strlen( $suffix ) ) === $suffix;
}

/**
 * Every To, Cc and Bcc address of a message.
 *
 * @param mixed $atts wp_mail() arguments.
 * @return string[]
 */
function mankai_privacy_claim_mail_recipients( $atts ) {
	if ( ! is_array( $atts ) ) {
		return array();
	}
	return array_merge(
		mankai_privacy_mail_addresses( $atts['to'] ?? '' ),
		mankai_privacy_mail_addresses( mankai_privacy_mail_copy_recipients( $atts['headers'] ?? '' ) )
	);
}

/**
 * Whether a message is addressed only to placeholder addresses of held bookings.
 *
 * @param mixed $atts wp_mail() arguments.
 * @return bool False when there is no recipient or any of them is a real address.
 */
function mankai_privacy_mail_is_for_claim_only( $atts ) {
	$recipients = mankai_privacy_claim_mail_recipients( $atts );
	if ( ! $recipients ) {
		return false;
	}
	foreach ( $recipients as $one ) {
		if ( ! mankai_privacy_is_claim_email( $one ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Whether wp_mail() has already refused this message (it was only for claim addresses and lost them all).
 *
 * @param mixed $atts wp_mail() arguments.
 * @return bool
 */
function mankai_privacy_claim_mail_is_refused( $atts ) {
	$lines = is_array( $atts ) ? ( $atts['headers'] ?? array() ) : array();
	$lines = is_array( $lines ) ? $lines : preg_split( '/\r\n|\r|\n/', (string) $lines );
	foreach ( (array) $lines as $line ) {
		if ( 0 === stripos( ltrim( (string) $line ), 'x-mankai-refused:' ) ) {
			return true;
		}
	}
	return false;
}

/**
 * `pre_wp_mail`, first: a message only for held bookings' placeholder addresses is not sent.
 *
 * @param null|bool           $result Null to let wp_mail() carry on.
 * @param array<string,mixed> $atts   to, subject, message, headers, attachments.
 * @return null|bool False for such a message, otherwise as it came.
 */
function mankai_privacy_refuse_claim_mail( $result, $atts = array() ) {
	return null === $result && ( mankai_privacy_claim_mail_is_refused( $atts ) || mankai_privacy_mail_is_for_claim_only( $atts ) ) ? false : $result;
}

/**
 * `mankai_mail_observer_log_short_circuit`: no delivery-log row for a message that was refused here: it is not an email.
 *
 * @param bool                $log  Whether to log it.
 * @param array<string,mixed> $atts to, subject, message, headers, attachments.
 * @return bool
 */
function mankai_privacy_keep_refused_claim_mail_out_of_log( $log, $atts = array() ) {
	return $log && ! mankai_privacy_claim_mail_is_refused( $atts ) && ! mankai_privacy_mail_is_for_claim_only( $atts );
}

/**
 * A list of recipients without the claim addresses: "a@x, Name <b@y>" or an array of such.
 *
 * @param string|string[] $field A To value, or a Cc or Bcc header's value.
 * @return string|string[] The same kind of value, with the entries that name a claim address left out.
 */
function mankai_privacy_without_claim_addresses( $field ) {
	$entries = is_array( $field ) ? $field : preg_split( '/,(?=(?:[^"]*"[^"]*")*[^"]*$)/', (string) $field );
	$kept    = array();
	foreach ( (array) $entries as $entry ) {
		$named = array_filter( mankai_privacy_mail_addresses( (string) $entry ), 'mankai_privacy_is_claim_email' );
		if ( ! $named && '' !== trim( (string) $entry ) ) {
			$kept[] = trim( (string) $entry );
		}
	}
	return is_array( $field ) ? $kept : implode( ', ', $kept );
}

/**
 * `wp_mail`, first: a message with a real recipient and a claim address goes to the real one only. A message only for
 * claim addresses loses all of them and is marked refused, so no later filter, mailer plugin or log sees a claim
 * address, and pre_wp_mail answers "not sent" next.
 *
 * @param array<string,mixed> $atts to, subject, message, headers, attachments.
 * @return array<string,mixed>
 */
function mankai_privacy_drop_claim_recipients( $atts ) {
	if ( ! is_array( $atts ) || ! array_filter( mankai_privacy_claim_mail_recipients( $atts ), 'mankai_privacy_is_claim_email' ) ) {
		return $atts;
	}
	$only       = mankai_privacy_mail_is_for_claim_only( $atts );
	$atts['to'] = $only ? array() : mankai_privacy_without_claim_addresses( $atts['to'] ?? '' );
	$lines      = $atts['headers'] ?? array();
	$lines      = is_array( $lines ) ? $lines : preg_split( '/\r\n|\r|\n/', (string) $lines );
	$headers    = array();
	foreach ( (array) $lines as $line ) {
		if ( '' === trim( (string) $line ) ) {
			continue;
		}
		if ( preg_match( '/^(\s*(?:cc|bcc)\s*:)(.*)$/i', (string) $line, $match ) ) {
			$rest = $only ? '' : mankai_privacy_without_claim_addresses( $match[2] );
			if ( '' !== $rest ) {
				$headers[] = $match[1] . ' ' . $rest;
			}
			continue;
		}
		$headers[] = $line;
	}
	if ( $only ) {
		$headers[] = 'X-Mankai-Refused: held-booking-address';
	}
	$atts['headers'] = is_array( $atts['headers'] ?? '' ) ? $headers : implode( "\n", $headers );
	return $atts;
}

/**
 * `phpmailer_init`, last: whatever reaches the mailer loses the claim addresses there too (a mailer plugin that builds
 * the message its own way). With no recipient left, the send fails and nothing goes out.
 *
 * @param object $mailer The PHPMailer.
 * @return void
 */
function mankai_privacy_clear_claim_recipients_from_mailer( $mailer ) {
	if ( ! is_object( $mailer ) || ! method_exists( $mailer, 'getAllRecipientAddresses' ) ) {
		return;
	}
	$has = false;
	foreach ( array_keys( (array) $mailer->getAllRecipientAddresses() ) as $address ) {
		$has = $has || mankai_privacy_is_claim_email( (string) $address );
	}
	if ( ! $has ) {
		return;
	}
	$lists = array(
		'addAddress' => (array) $mailer->getToAddresses(),
		'addCC'      => (array) $mailer->getCcAddresses(),
		'addBCC'     => (array) $mailer->getBccAddresses(),
	);
	$mailer->clearAllRecipients();
	foreach ( $lists as $add => $rows ) {
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && ! mankai_privacy_is_claim_email( (string) ( $row[0] ?? '' ) ) ) {
				$mailer->{$add}( (string) $row[0], (string) ( $row[1] ?? '' ) );
			}
		}
	}
}
