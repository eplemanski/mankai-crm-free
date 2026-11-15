<?php
/**
 * No mail goes to the address an erased account is given.
 *
 * Erasing a client's account (account.php) gives it an address that cannot exist:
 * deleted-client-<id>@deleted.invalid (the .invalid domain is reserved, so no mailbox is behind it). The
 * sessions, invoices and quotes the studio keeps still point at that account, so a workflow that runs on a
 * date ("three days before the session") finds the account, takes its address and writes to it.
 * Nothing could deliver that. It would only sit in the delivery log as a failure, queue retries, and
 * look like a mail problem.
 *
 * So a send whose recipients are all placeholder addresses is stopped before it starts, on WordPress's own
 * pre_wp_mail hook, which every send goes through (mankai_mail() included). No call site changes, so the
 * delivery log still records the function that sent. The send answers "done": the caller has nothing to
 * retry. It is not an email, so it is not logged (the observer asks the filter below). A send with at
 * least one real recipient goes out as usual.
 *
 * Loads with the core files, not the staff files: mail is sent on public requests and in cron too.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'pre_wp_mail', 'mankai_privacy_stop_placeholder_mail', 10, 2 );
add_filter( 'mankai_mail_observer_log_short_circuit', 'mankai_privacy_keep_placeholder_mail_out_of_log', 10, 2 );

/**
 * The domain of the address an erased account is given.
 *
 * @return string
 */
function mankai_privacy_placeholder_domain() {
	return 'deleted.invalid';
}

/**
 * The domains of addresses no mailbox is behind: an erased account's, and a booking's placeholder account's
 * (src/portal/booking-claim.php).
 *
 * @return string[]
 */
function mankai_privacy_placeholder_domains() {
	$domains = array( mankai_privacy_placeholder_domain() );
	if ( defined( 'MANKAI_BF_CLAIM_DOMAIN' ) ) {
		$domains[] = MANKAI_BF_CLAIM_DOMAIN;
	}
	return $domains;
}

/**
 * Whether an address is on a placeholder domain.
 *
 * @param string $email Address.
 * @return bool
 */
function mankai_privacy_is_placeholder_email( $email ) {
	$email = strtolower( trim( (string) $email ) );
	foreach ( mankai_privacy_placeholder_domains() as $domain ) {
		$suffix = '@' . $domain;
		if ( strlen( $email ) > strlen( $suffix ) && substr( $email, -strlen( $suffix ) ) === $suffix ) {
			return true;
		}
	}
	return false;
}

/**
 * The addresses written in a recipient field: a string or a list, "Name <a@b>" and quoted names with
 * commas allowed. Only the address parts are returned, so a display name never splits a recipient.
 *
 * @param mixed $field To, Cc or Bcc value.
 * @return string[]
 */
function mankai_privacy_mail_addresses( $field ) {
	$text = is_array( $field ) ? implode( ',', array_map( 'strval', $field ) ) : (string) $field;
	preg_match_all( '/[^\s<>,;"\']+@[^\s<>,;"\']+/', $text, $found );
	return $found[0];
}

/**
 * The Cc and Bcc values in wp_mail() headers, given as one string or as a list of lines.
 *
 * @param mixed $headers wp_mail() headers.
 * @return string Every Cc and Bcc value, comma-joined.
 */
function mankai_privacy_mail_copy_recipients( $headers ) {
	$lines = is_array( $headers ) ? $headers : preg_split( '/\r\n|\r|\n/', (string) $headers );
	$out   = array();
	foreach ( (array) $lines as $line ) {
		if ( preg_match( '/^\s*(cc|bcc)\s*:(.*)$/i', (string) $line, $match ) ) {
			$out[] = $match[2];
		}
	}
	return implode( ',', $out );
}

/**
 * Whether a message is addressed only to placeholder addresses: every To, Cc and Bcc recipient.
 *
 * @param mixed $atts wp_mail() arguments.
 * @return bool False when there is no recipient or any of them is a real address.
 */
function mankai_privacy_mail_is_for_placeholders_only( $atts ) {
	if ( ! is_array( $atts ) ) {
		return false;
	}
	$recipients = array_merge(
		mankai_privacy_mail_addresses( $atts['to'] ?? '' ),
		mankai_privacy_mail_addresses( mankai_privacy_mail_copy_recipients( $atts['headers'] ?? '' ) )
	);
	if ( ! $recipients ) {
		return false;
	}
	foreach ( $recipients as $one ) {
		if ( ! mankai_privacy_is_placeholder_email( $one ) ) {
			return false;
		}
	}
	return true;
}

/**
 * `pre_wp_mail`: answers for a message that is only for placeholder addresses.
 *
 * @param null|bool           $result Null to let wp_mail() carry on; another answer is left as it is.
 * @param array<string,mixed> $atts   to, subject, message, headers, attachments.
 * @return null|bool
 */
function mankai_privacy_stop_placeholder_mail( $result, $atts = array() ) {
	if ( null !== $result || ! mankai_privacy_mail_is_for_placeholders_only( $atts ) ) {
		return $result;
	}
	return true;
}

/**
 * `mankai_mail_observer_log_short_circuit`: no delivery-log row for a message that was stopped here.
 *
 * @param bool                $log  Whether to log it.
 * @param array<string,mixed> $atts to, subject, message, headers, attachments.
 * @return bool
 */
function mankai_privacy_keep_placeholder_mail_out_of_log( $log, $atts = array() ) {
	return $log && ! mankai_privacy_mail_is_for_placeholders_only( $atts );
}
