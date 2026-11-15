<?php
/**
 * Automated mail: a notification, a receipt, a newsletter, a bounce or an out-of-office reply, told apart
 * from a person who wrote in by what the message itself says.
 *
 * The rule is mankai_conv_automated_mail_reason(). It reads the standard headers first (the ones a program sets
 * and a person's mail program does not), then the sender's address for the well-known names no person has
 * (no-reply, mailer-daemon, postmaster, bounces, notifications). It is conservative on purpose: an address
 * such as hello@ or info@ is a real inbox, so a name like that is never judged by itself.
 *
 * What the inbound path does with the answer is in mankai_conv_ingest_submission() (inbound.php). Automated mail
 * from a sender the studio has no record of starts no conversation, no contact and no lead; it is written to a
 * short log instead (mankai_conv_inbound_log_refused()). From a client, a lead or an existing conversation it is
 * handled like any other message. Nothing here sends anything: automated mail is never answered.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Header names (lower case) and their values from whatever a mail receiver hands over: a raw header block,
 * "Name: value" lines (the shape wp_mail() takes), or a name => value map. Folded lines are joined; when a
 * header repeats, the first one that says something wins.
 *
 * @param mixed $headers Header block, list of lines, or map.
 * @return array<string,string>
 */
function mankai_conv_automated_mail_headers( $headers ) {
	if ( is_string( $headers ) ) {
		$headers = preg_split( '/\r\n|\r|\n/', (string) preg_replace( '/(?:\r\n|\r|\n)[ \t]+/', ' ', $headers ) );
	}
	$out = array();
	foreach ( (array) $headers as $key => $value ) {
		if ( is_int( $key ) ) {
			if ( ! is_string( $value ) || false === strpos( $value, ':' ) ) {
				continue;
			}
			list( $key, $value ) = explode( ':', $value, 2 );
		}
		if ( is_array( $value ) ) {
			$value = implode( ', ', array_filter( array_map( 'strval', $value ) ) );
		}
		$name = strtolower( trim( (string) $key ) );
		if ( '' === $name || ( isset( $out[ $name ] ) && '' !== $out[ $name ] ) ) {
			continue;
		}
		$out[ $name ] = trim( (string) $value );
	}
	return $out;
}

/**
 * The first standard header that marks a message as sent by a program, or ''.
 *
 * Auto-Submitted other than "no" (RFC 3834: auto-replied, auto-generated, auto-notified), Precedence bulk,
 * junk or list, List-Unsubscribe or List-Id (a mailing list or a sender's bulk system), X-Auto-Response-Suppress
 * (set by programs that do not want an automatic answer), X-Autoreply, and a null return path ("<>", the
 * envelope of a bounce).
 *
 * @param array<string,string> $headers From mankai_conv_automated_mail_headers().
 * @return string The header's name, lower case; '' when none of them is there.
 */
function mankai_conv_automated_mail_header_reason( array $headers ) {
	$parts     = explode( ';', (string) ( $headers['auto-submitted'] ?? '' ) );
	$submitted = strtolower( trim( $parts[0] ) );
	if ( '' !== $submitted && 'no' !== $submitted ) {
		return 'auto-submitted';
	}
	if ( in_array( strtolower( (string) ( $headers['precedence'] ?? '' ) ), array( 'bulk', 'junk', 'list' ), true ) ) {
		return 'precedence';
	}
	foreach ( array( 'list-unsubscribe', 'list-id', 'x-auto-response-suppress' ) as $name ) {
		if ( '' !== (string) ( $headers[ $name ] ?? '' ) ) {
			return $name;
		}
	}
	if ( ! in_array( strtolower( (string) ( $headers['x-autoreply'] ?? '' ) ), array( '', 'no', 'false', '0' ), true ) ) {
		return 'x-autoreply';
	}
	if ( 1 === preg_match( '/^<\s*>$/', (string) ( $headers['return-path'] ?? '' ) ) ) {
		return 'null-return-path';
	}
	return '';
}

/**
 * Whether the part of an address before the @ is a name only a program has: no-reply in its spellings
 * (noreply, no_reply, donotreply, do-not-reply, dont-reply), alone, at the start of the name (noreply-billing,
 * no-replyrecruiting) or as a whole word in it (messages-noreply); and mailer-daemon, postmaster, bounce(s) and
 * notification(s), alone or as a whole word at either end (bounce-8f3a, system-notifications).
 *
 * Whole words only: "Noreen Reply" (noreen.reply@), "Nora", "bouncer" and "postman" are people.
 *
 * @param string $email Address, or "Name <address>".
 * @return string 'local-part' when the name is one of those; '' otherwise.
 */
function mankai_conv_automated_local_part( $email ) {
	$email = strtolower( trim( (string) $email ) );
	if ( 1 === preg_match( '/<([^<>]+)>\s*$/', $email, $found ) ) {
		$email = $found[1];
	}
	$at    = strrpos( $email, '@' );
	$local = false === $at ? $email : substr( $email, 0, $at );
	$local = trim( (string) preg_replace( '/\+.*$/', '', $local ), " \t\"'" );
	if ( '' === $local ) {
		return '';
	}
	$no_reply = '(?:no|do[._-]?not|dont)[._-]?reply';
	$system   = '(?:mailer[._-]?daemon|postmaster|bounces?|notifications?)';
	if ( 1 === preg_match( '/^' . $no_reply . '/', $local )
		|| 1 === preg_match( '/(?:^|[._-])' . $no_reply . '(?:$|[._-])/', $local )
		|| 1 === preg_match( '/^' . $system . '(?:$|[._-])/', $local )
		|| 1 === preg_match( '/[._-]' . $system . '$/', $local ) ) {
		return 'local-part';
	}
	return '';
}

/**
 * Why a message counts as automated mail, or '' when it reads like a person.
 *
 * This is the one rule: the inbound path, the lead auto-reply and the lead sweep all ask it. A studio can
 * adjust it with the `mankai_conv_automated_mail_reason` filter (return '' to treat an address as a person, or
 * a short reason to refuse one more kind).
 *
 * @param string $email   Sender's address, or "Name <address>".
 * @param mixed  $headers The message's headers (raw block, lines, or map); none for mail whose headers are gone.
 * @return string Header name or 'local-part'; '' for a person.
 */
function mankai_conv_automated_mail_reason( $email, $headers = array() ) {
	$headers = mankai_conv_automated_mail_headers( $headers );
	$reason  = mankai_conv_automated_mail_header_reason( $headers );
	if ( '' === $reason ) {
		$reason = mankai_conv_automated_local_part( $email );
	}
	/**
	 * Filters why a message counts as automated mail.
	 *
	 * @param string               $reason  The rule's answer: a header name, 'local-part', or '' for a person.
	 * @param string               $email   Sender's address as given.
	 * @param array<string,string> $headers The message's headers, names in lower case.
	 */
	$reason = apply_filters( 'mankai_conv_automated_mail_reason', $reason, (string) $email, $headers );
	return substr( sanitize_key( (string) $reason ), 0, 40 );
}

/**
 * Whether the studio already has a record of the sender: an account, a contact, a lead somebody wrote in
 * through, or a conversation with that address. Automated mail from such a sender is handled like any other
 * message from them (a client's out-of-office reply lands in their thread). A lead that is only there because
 * automated mail made it does not count: the next mail from that sender is still a stranger's.
 *
 * @param string              $email    Sender's address.
 * @param string              $kind     Resolver kind: none, single_lead, single_user or ambiguous.
 * @param array<string,mixed> $resolved mankai_contact_resolve_by_email() result.
 * @return bool
 */
function mankai_conv_inbound_sender_is_known( $email, $kind, array $resolved ) {
	if ( in_array( $kind, array( 'single_user', 'ambiguous' ), true ) ) {
		return true;
	}
	if ( 'single_lead' === $kind && ! mankai_conv_inbound_known_only_by_automated_leads( $resolved ) ) {
		return true;
	}
	return mankai_conv_find_unbound_for_email( $email ) > 0;
}

/**
 * Whether everything the studio has on a sender is leads that automated mail made (and no account).
 *
 * @param array<string,mixed> $resolved mankai_contact_resolve_by_email() result.
 * @return bool
 */
function mankai_conv_inbound_known_only_by_automated_leads( array $resolved ) {
	if ( ! function_exists( 'mankai_clients_lead_automated_reason' ) ) {
		return false;
	}
	$leads = array();
	foreach ( (array) ( $resolved['candidates'] ?? array() ) as $candidate ) {
		if ( ! empty( $candidate['user_ids'] ) ) {
			return false;
		}
		$leads = array_merge( $leads, array_map( 'absint', (array) ( $candidate['lead_ids'] ?? array() ) ) );
	}
	foreach ( $leads as $lead_id ) {
		if ( '' === mankai_clients_lead_automated_reason( $lead_id ) ) {
			return false;
		}
	}
	return array() !== $leads;
}

/**
 * Keep a line about automated mail the inbound path turned away, so nothing disappears without a trace: the
 * newest hundred, newest first, in the `mankai_conv_inbound_refused` option, and the `mankai_conv_inbound_mail_refused`
 * action for anything that wants to keep more. (The mail log is the log of what the site sends, so it is not
 * used for what arrives.)
 *
 * @param string $email   Sender's address.
 * @param string $name    Sender's name.
 * @param string $subject Subject.
 * @param string $reason  Why (mankai_conv_automated_mail_reason()).
 * @return void
 */
function mankai_conv_inbound_log_refused( $email, $name, $subject, $reason ) {
	$entry = array(
		'at'      => gmdate( 'Y-m-d H:i:s' ),
		'from'    => substr( (string) $email, 0, 191 ),
		'name'    => substr( (string) $name, 0, 191 ),
		'subject' => substr( (string) $subject, 0, 200 ),
		'reason'  => (string) $reason,
	);
	$log   = get_option( 'mankai_conv_inbound_refused', array() );
	$log   = is_array( $log ) ? $log : array();
	array_unshift( $log, $entry );
	update_option( 'mankai_conv_inbound_refused', array_slice( $log, 0, 100 ), false );
	/**
	 * Fires when the inbound path turns away automated mail from a sender the studio has no record of.
	 *
	 * @param array<string,string> $entry at, from, name, subject, reason.
	 */
	do_action( 'mankai_conv_inbound_mail_refused', $entry );
}
