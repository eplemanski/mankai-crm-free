<?php
/**
 * The emails WordPress sends a client for a privacy request, in the studio's email style.
 *
 * An export or an erase started from a client's pane is one of WordPress's own user requests, and WordPress
 * emails the client three times along the way: the confirmation link, the download link once the export is
 * ready, and the notice that the erase is done. Left alone they are plain text from "WordPress". Here each one
 * is rebuilt through the same branded card and sender the studio's other system emails use
 * (mankai_portal_email_wrap_fragment(), mankai_portal_wp_email_events_build_headers(), as the sign-in code
 * email does), in the studio's voice.
 *
 * Only the words, the card and the sender change. The link in each email is the one WordPress made
 * (the confirmation link carries its one-time key; the download link its file name), and nothing here touches the
 * key, its expiry, who the email goes to or when it is sent.
 *
 * Which requests: the ones the CRM started (marked when the pane creates them, mankai_privacy_request_mail_mark()).
 * A request made in Tools > Export Personal Data or Erase Personal Data keeps WordPress's own emails, unless the
 * WordPress changes switch (Settings > General > WordPress admin) is on. The staff-facing notice WordPress sends the
 * site admin when a client confirms is not touched: it is not an email a client receives.
 *
 * The filters are registered in register.php; this file loads when one of them first runs.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The post meta that marks a request the CRM started.
 *
 * @return string
 */
function mankai_privacy_request_mail_meta_key() {
	return '_mankai_privacy_mail';
}

/**
 * Marks a request as started from a client's pane, before its confirmation email is sent.
 *
 * @param int $request_id Request id.
 * @return void
 */
function mankai_privacy_request_mail_mark( $request_id ) {
	update_post_meta( absint( $request_id ), mankai_privacy_request_mail_meta_key(), '1' );
}

/**
 * Whether the emails of this request are the studio's: it was started from a client's pane, or the WordPress
 * changes switch is on.
 *
 * @param mixed $request The WP_User_Request on the email's data.
 * @return bool
 */
function mankai_privacy_request_mail_applies( $request ) {
	if ( ! ( $request instanceof WP_User_Request ) ) {
		return false;
	}
	if ( '1' === (string) get_post_meta( $request->ID, mankai_privacy_request_mail_meta_key(), true ) ) {
		return true;
	}
	return function_exists( 'mankai_portal_wp_changes_enabled' ) && mankai_portal_wp_changes_enabled();
}

/**
 * Which email this is, or '' for one this file does not restyle (a request of another kind).
 *
 * @param string          $stage   confirm, export_ready or erased (mankai_privacy_request_mail_stages()).
 * @param WP_User_Request $request The request.
 * @return string confirm_export, confirm_erase, export_ready or erased.
 */
function mankai_privacy_request_mail_kind( $stage, $request ) {
	if ( 'confirm' !== $stage ) {
		return $stage;
	}
	$kinds = array(
		'export_personal_data' => 'confirm_export',
		'remove_personal_data' => 'confirm_erase',
	);
	return $kinds[ $request->action_name ] ?? '';
}

/**
 * Answers one of WordPress's privacy email filters: the subject, the body or the headers.
 *
 * @param string $hook  The filter name (current_filter()).
 * @param mixed  $value What WordPress would send: subject, body text or headers.
 * @param array  $args  The filter's other arguments, ending in the email data WordPress built.
 * @return mixed The studio's version, or $value as WordPress made it.
 */
function mankai_privacy_request_mail_apply( $hook, $value, array $args ) {
	$email_data = $args ? end( $args ) : null;
	$stage      = '';
	$part       = '';
	foreach ( mankai_privacy_request_mail_stages() as $start => $name ) {
		if ( 0 === strpos( $hook, $start ) ) {
			$stage = $name;
			$part  = substr( $hook, strlen( $start ) );
		}
	}
	if ( '' === $stage || ! is_array( $email_data ) || ! mankai_privacy_request_mail_applies( $email_data['request'] ?? null ) ) {
		return $value;
	}
	$kind = mankai_privacy_request_mail_kind( $stage, $email_data['request'] );
	if ( '' === $kind ) {
		return $value;
	}
	$copy = mankai_privacy_request_mail_copy( $kind, $email_data );
	if ( 'subject' === $part ) {
		return $copy['subject'];
	}
	if ( 'content' === $part ) {
		$html = mankai_privacy_request_mail_html( $copy );
		return '' !== $html ? $html : $value;
	}
	// The headers filter gets the finished body: the studio's sender and an HTML Content-Type go with the studio's card only.
	$body = (string) ( $args[1] ?? '' );
	if ( 'headers' !== $part || ! function_exists( 'mankai_portal_wp_email_events_build_headers' ) || ! mankai_portal_wp_email_events_is_html_document( $body ) ) {
		return $value;
	}
	return mankai_portal_wp_email_events_merge_headers( $value, mankai_portal_wp_email_events_build_headers( true ) );
}

/**
 * The studio's name as plain text, the way the studio's other emails sign themselves.
 *
 * @param array $email_data What WordPress built for the email (sitename is already plain text).
 * @return string
 */
function mankai_privacy_request_mail_studio( array $email_data ) {
	$name = function_exists( 'mankai_mail_studio_name' ) ? mankai_mail_studio_name() : '';
	return '' !== $name ? $name : (string) ( $email_data['sitename'] ?? '' );
}

/**
 * The first line of an email: the person's first name when they have an account that still has one.
 *
 * @param WP_User_Request $request The request.
 * @param string          $kind    The email's kind; an erased account no longer has a name to use.
 * @return string
 */
function mankai_privacy_request_mail_greeting( $request, $kind ) {
	$first = ( 'erased' !== $kind && ! empty( $request->user_id ) ) ? trim( (string) get_user_meta( (int) $request->user_id, 'first_name', true ) ) : '';
	/* translators: %s: the person's first name. */
	return '' !== $first ? sprintf( __( 'Hi %s,', 'mankai-crm' ), $first ) : __( 'Hello,', 'mankai-crm' );
}

/**
 * The words of one email.
 *
 * @param string $kind       confirm_export, confirm_erase, export_ready or erased.
 * @param array  $email_data What WordPress built for the email (request, confirm_url, export_file_url, expiration_date,
 *                           privacy_policy_url, sitename).
 * @return array{subject:string,intro:string,paragraphs:string[],cta_label:string,cta_url:string,note:string,link_label:string,link_url:string}
 *     Subject (plain text), the greeting, paragraphs (plain text), button label and link (empty for no button), the small
 *     line after the button, and a text link under the paragraphs (the privacy policy, empty for none).
 */
function mankai_privacy_request_mail_copy( $kind, array $email_data ) {
	$studio = mankai_privacy_request_mail_studio( $email_data );
	$copy   = array(
		'subject'    => '',
		'intro'      => mankai_privacy_request_mail_greeting( $email_data['request'], $kind ),
		'paragraphs' => array(),
		'cta_label'  => '',
		'cta_url'    => '',
		'note'       => '',
		'link_label' => '',
		'link_url'   => '',
	);
	switch ( $kind ) {
		case 'confirm_export':
			$copy['subject'] = __( 'Confirm your data export', 'mankai-crm' );
			/* translators: %s: studio name. */
			$copy['paragraphs'][] = sprintf( __( 'We have started a request for a copy of the personal information %s keeps about you, such as your contact details, bookings, invoices and messages.', 'mankai-crm' ), $studio );
			$copy['paragraphs'][] = __( 'To go ahead, please confirm below. Once you do, we will email you a link to download it.', 'mankai-crm' );
			$copy['cta_label']    = __( 'Confirm and send my data', 'mankai-crm' );
			$copy['note']         = __( 'If you did not ask for this, you can safely ignore this email. Nothing is sent unless you confirm.', 'mankai-crm' );
			break;
		case 'confirm_erase':
			$copy['subject'] = __( 'Confirm your data erasure', 'mankai-crm' );
			/* translators: %s: studio name. */
			$copy['paragraphs'][] = sprintf( __( 'We have started a request to erase the personal information %s keeps about you.', 'mankai-crm' ), $studio );
			$copy['paragraphs'][] = __( 'Erasing removes your details and cannot be undone. Records the studio needs for its books, such as invoices and payments, stay without your name.', 'mankai-crm' );
			$copy['paragraphs'][] = __( 'If you want to go ahead, please confirm below.', 'mankai-crm' );
			$copy['cta_label']    = __( 'Confirm and erase my data', 'mankai-crm' );
			$copy['note']         = __( 'If you did not ask for this, you can safely ignore this email. Nothing is erased unless you confirm.', 'mankai-crm' );
			break;
		case 'export_ready':
			$copy['subject']      = __( 'Your data export is ready', 'mankai-crm' );
			$copy['paragraphs'][] = __( 'The copy of your personal information you asked for is ready to download.', 'mankai-crm' );
			/* translators: %s: the date the download link stops working, such as November 6, 2026. */
			$copy['paragraphs'][] = sprintf( __( 'For your privacy and security, the file is deleted on %s, so please download it before then.', 'mankai-crm' ), (string) ( $email_data['expiration_date'] ?? '' ) );
			$copy['cta_label']    = __( 'Download my data', 'mankai-crm' );
			$copy['note']         = __( 'Please do not forward this email: anyone with the link can download your data.', 'mankai-crm' );
			break;
		default:
			$copy['subject'] = __( 'Your data has been erased', 'mankai-crm' );
			/* translators: %s: studio name. */
			$copy['paragraphs'][] = sprintf( __( 'Your request to erase your personal information from %s is complete.', 'mankai-crm' ), $studio );
			$copy['paragraphs'][] = __( 'Records the studio needs for its books, such as invoices and payments, are kept without your name.', 'mankai-crm' );
			/* translators: %s: studio name. */
			$copy['note'] = sprintf( __( 'If you have any questions, please get in touch with %s.', 'mankai-crm' ), $studio );
	}
	if ( 'erased' === $kind && ! empty( $email_data['privacy_policy_url'] ) ) {
		$copy['link_label'] = __( 'Read our privacy policy', 'mankai-crm' );
		$copy['link_url']   = (string) $email_data['privacy_policy_url'];
	}
	$urls = array(
		'confirm_export' => 'confirm_url',
		'confirm_erase'  => 'confirm_url',
		'export_ready'   => 'export_file_url',
	);
	// The link is WordPress's own, as it built it.
	$copy['cta_url'] = isset( $urls[ $kind ] ) ? (string) ( $email_data[ $urls[ $kind ] ] ?? '' ) : '';
	return $copy;
}

/**
 * The email's body in the studio's card.
 *
 * @param array $copy From mankai_privacy_request_mail_copy().
 * @return string The whole HTML document, or '' when the card is not available (WordPress's own text is sent then).
 */
function mankai_privacy_request_mail_html( array $copy ) {
	if ( ! function_exists( 'mankai_portal_email_wrap_fragment' ) ) {
		return '';
	}
	$body = '<p><strong>' . esc_html( $copy['intro'] ) . '</strong></p>';
	foreach ( $copy['paragraphs'] as $paragraph ) {
		$body .= '<p>' . esc_html( $paragraph ) . '</p>';
	}
	if ( '' !== $copy['link_url'] ) {
		$body .= '<p><a href="' . esc_url( $copy['link_url'] ) . '">' . esc_html( $copy['link_label'] ) . '</a></p>';
	}
	$card = mankai_portal_email_wrap_fragment(
		$body,
		array(
			'subject'      => $copy['subject'],
			'cta_label'    => $copy['cta_label'],
			'cta_url'      => $copy['cta_url'],
			'closing_text' => esc_html( $copy['note'] ),
			'event_key'    => 'wp_core_privacy',
		)
	);
	return is_string( $card ) ? trim( $card ) : '';
}
