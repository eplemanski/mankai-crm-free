<?php
/**
 * Sending a quote to the client, the first time and again.
 *
 * Both go through mankai_quote_email_to_client(): the client account is made sure
 * of, the PDF is attached, the `quote_sent` email goes out, and only once it
 * has actually left does the quote count as sent (B5-10: a quote whose email
 * never went out must not start the client's clock).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Before sending a quote: ensure client_user_id exists, link lead, set lead status to quoted.
 *
 * @param int $quote_id Quote post ID.
 * @return int|WP_Error Client user ID or error.
 */
function mankai_quote_ensure_client_account_for_send( $quote_id ) {
	$quote_id = absint( $quote_id );
	$quote    = mankai_quote_get( $quote_id );
	if ( ! $quote ) {
		return new WP_Error( 'no_quote', __( 'Quote not found.', 'mankai-crm' ) );
	}

	$email = sanitize_email( $quote['client_email'] ?? '' );
	if ( ! is_email( $email ) ) {
		$email = mankai_quote_email_from_lead( $quote );
	}
	if ( ! is_email( $email ) ) {
		return new WP_Error( 'no_email', __( 'No client email on this quote.', 'mankai-crm' ) );
	}

	$uid = absint( $quote['client_user_id'] ?? 0 );
	if ( ! $uid ) {
		$uid = mankai_portal_get_or_create_client_user( $email, sanitize_text_field( $quote['client_name'] ?? '' ), 'quote', absint( $quote['lead_id'] ?? 0 ) );
		if ( is_wp_error( $uid ) ) {
			return $uid;
		}
		mankai_quote_update( $quote_id, array( 'client_user_id' => $uid ) );
	}

	$lead_id = absint( $quote['lead_id'] ?? 0 );
	if ( ! $lead_id && function_exists( 'mankai_contact_find_unique_lead_id_by_email_ci' ) ) {
		$lead_id = (int) mankai_contact_find_unique_lead_id_by_email_ci( $email );
		if ( $lead_id ) {
			mankai_quote_update( $quote_id, array( 'lead_id' => $lead_id ) );
		}
	}

	if ( $lead_id && function_exists( 'mankai_fb_get_lead' ) && function_exists( 'mankai_fb_update_lead' ) ) {
		$lead = mankai_fb_get_lead( $lead_id );
		if ( $lead && empty( $lead['converted_to'] ) && 'converted' !== sanitize_key( $lead['lead_status'] ?? 'new' ) ) {
			mankai_fb_update_lead(
				$lead_id,
				array(
					'client_user_id' => $uid,
					'lead_status'    => 'quoted',
				)
			);
		}
	}

	return $uid;
}

/**
 * The linked lead's email, stored on the quote (with the lead's name) when the
 * quote has none yet.
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @return string '' when there is none.
 */
function mankai_quote_email_from_lead( array $quote ) {
	$lid = absint( $quote['lead_id'] ?? 0 );
	if ( ! $lid || ! function_exists( 'mankai_fb_get_lead' ) ) {
		return '';
	}
	$lead = mankai_fb_get_lead( $lid );
	if ( ! $lead ) {
		return '';
	}
	$email = sanitize_email( $lead['client_email'] ?? '' );
	if ( is_email( $email ) ) {
		$name = sanitize_text_field( ! empty( $lead['client_name'] ) ? $lead['client_name'] : ( $lead['post_title'] ?? '' ) );
		mankai_quote_update(
			(int) $quote['id'],
			array(
				'client_email' => $email,
				'client_name'  => $name ? $name : ( $quote['client_name'] ?? '' ),
			)
		);
	}
	return $email;
}

/**
 * Mark a quote sent: stamp sent_at (the follow-up is timed from it, and may go
 * again for a quote sent again after changes) and archive the client's other
 * quotes that are out with them (never their drafts, which only staff can see).
 *
 * @param int $quote_id Quote post ID.
 * @return bool
 */
function mankai_quote_mark_sent( $quote_id ) {
	$quote_id = absint( $quote_id );
	$quote    = mankai_quote_get( $quote_id );
	if ( ! $quote || ! in_array( $quote['quote_status'] ?? '', array( 'draft', 'changes_requested' ), true ) ) {
		return false;
	}

	$user_id = absint( $quote['client_user_id'] ?? 0 );
	if ( $user_id ) {
		mankai_quote_archive_active( $user_id, $quote_id );
	}

	update_post_meta( $quote_id, 'mankai_quote_status', 'sent' );
	update_post_meta( $quote_id, 'mankai_sent_at', current_time( 'mysql' ) );
	delete_post_meta( $quote_id, 'mankai_changes_reason' );
	mankai_quote_rearm_follow_up( $quote_id );

	do_action( 'mankai_quote_sent', $quote_id );

	return true;
}

/**
 * Turn a mankai_portal_email_events_trigger() result into a staff-facing WP_Error.
 *
 * B5-10: the trigger reports ok=false both for a hard delivery failure and for
 * a deliberate skip (event switched off in the Email Customizer, recipient
 * opted out, duplicate suppressed). Neither one put the quote in front of the
 * client, so neither may be reported as a successful send, but they need
 * different error codes so staff know whether to retry or to re-enable the
 * event.
 *
 * @param mixed  $mail    Result array from mankai_portal_email_events_trigger().
 * @param string $trailer Optional sentence appended to describe what was (not) recorded.
 * @return WP_Error
 */
function mankai_quote_mail_error_from_result( $mail, $trailer = '' ) {
	$mail    = is_array( $mail ) ? $mail : array();
	$detail  = trim( (string) ( $mail['message'] ?? '' ) );
	$skipped = ! empty( $mail['skipped'] );

	if ( '' === $detail ) {
		$detail = $skipped
			? __( 'the "Quote Sent" email event is turned off.', 'mankai-crm' )
			: __( 'the mail server rejected the message.', 'mankai-crm' );
	}

	$message = sprintf(
		/* translators: %s: reason the quote email did not go out. */
		__( 'The quote email did not go out: %s', 'mankai-crm' ),
		$detail
	);

	$trailer = trim( (string) $trailer );
	if ( '' !== $trailer ) {
		$message .= ' ' . $trailer;
	}

	return new WP_Error( $skipped ? 'mail_skipped' : 'mail_failed', $message );
}

/**
 * The client's link to their quote.
 *
 * @param int $quote_id Quote post ID.
 * @return string '' when the portal has no quote page.
 */
function mankai_quote_client_url( $quote_id ) {
	$url = function_exists( 'mankai_portal_get_portal_route_url' ) ? (string) mankai_portal_get_portal_route_url( 'quote_view' ) : '';
	return '' !== $url ? add_query_arg( 'quote_id', absint( $quote_id ), $url ) : '';
}

/**
 * Why a quote can't go to the client yet, or null when it can.
 *
 * @param array<string,mixed> $quote mankai_quote_get() row (after the account check).
 * @return WP_Error|null
 */
function mankai_quote_send_blocker( array $quote ) {
	if ( '' === trim( (string) ( $quote['title'] ?? '' ) ) ) {
		return new WP_Error( 'title', __( 'Add a quote title before sending.', 'mankai-crm' ) );
	}
	if ( ! is_email( sanitize_email( (string) ( $quote['client_email'] ?? '' ) ) ) ) {
		return new WP_Error( 'email', __( 'No client email address.', 'mankai-crm' ) );
	}
	if ( ! mankai_quote_lines_normalize( $quote['line_items'] ?? array() ) ) {
		return new WP_Error( 'lines', __( 'Add at least one line before sending.', 'mankai-crm' ) );
	}
	$own  = (string) ( $quote['valid_until'] ?? '' );
	$left = mankai_quote_is_ymd( $own ) ? mankai_quote_days_left( array( 'valid_until' => $own ) ) : null;
	if ( null !== $left && $left < 0 ) {
		return new WP_Error( 'expired', __( 'The valid-until date has passed. Change it, or clear it to use the default, before sending.', 'mankai-crm' ) );
	}
	return null;
}

/**
 * What the staff "Send this quote?" confirmation tells them the client gets: the link, and the PDF only when
 * the site can make one (the email goes without it when dompdf is missing).
 *
 * @return string
 */
function mankai_quote_send_confirm_message() {
	if ( function_exists( 'mankai_portal_quote_pdf_available' ) && mankai_portal_quote_pdf_available() ) {
		return __( 'The client gets an email with a link to the quote and the PDF.', 'mankai-crm' );
	}
	return __( 'The client gets an email with a link to the quote.', 'mankai-crm' );
}

/**
 * Make sure of the client's account, attach the PDF and send the `quote_sent`
 * email. Nothing about the quote's status changes here.
 *
 * @param int    $quote_id Quote post ID.
 * @param string $trailer  What to add to a mail error ("left unsent" / "not resent").
 * @return true|WP_Error
 */
function mankai_quote_email_to_client( $quote_id, $trailer ) {
	$ensured = mankai_quote_ensure_client_account_for_send( $quote_id );
	if ( is_wp_error( $ensured ) ) {
		return $ensured;
	}
	$quote   = mankai_quote_get( $quote_id );
	$blocker = $quote ? mankai_quote_send_blocker( $quote ) : new WP_Error( 'not_found', __( 'Quote not found.', 'mankai-crm' ) );
	if ( $blocker ) {
		return $blocker;
	}

	mankai_quote_store_total( $quote_id );
	$quote    = mankai_quote_get( $quote_id );
	$email    = sanitize_email( (string) $quote['client_email'] );
	$pdf_path = function_exists( 'mankai_quote_generate_pdf' ) ? (string) mankai_quote_generate_pdf( $quote_id ) : '';
	$mail     = array(
		'ok'      => false,
		'message' => __( 'Email events are unavailable.', 'mankai-crm' ),
	);
	if ( function_exists( 'mankai_portal_email_events_trigger' ) ) {
		$mail = mankai_portal_email_events_trigger(
			'quote_sent',
			array(
				'quote_id'            => (int) $quote['id'],
				'client_email'        => $email,
				'client_name'         => $quote['client_name'] ?? '',
				'_override_recipient' => $email,
				'pdf_path'            => $pdf_path,
				'quote_title'         => $quote['title'] ?? '',
				'quote_total'         => mankai_quote_format_currency( $quote['total_price'] ?? 0, mankai_quote_currency( $quote ) ),
				'quote_url'           => mankai_quote_client_url( (int) $quote['id'] ),
			)
		);
	}
	return empty( $mail['ok'] ) ? mankai_quote_mail_error_from_result( $mail, $trailer ) : true;
}

/**
 * Send a draft (or a quote the client asked to change) to the client.
 *
 * @param int $quote_id Quote ID.
 * @return true|WP_Error
 */
function mankai_quote_deliver_to_client( $quote_id ) {
	$quote_id = absint( $quote_id );
	$quote    = mankai_quote_get( $quote_id );
	if ( ! $quote ) {
		return new WP_Error( 'not_found', __( 'Quote not found.', 'mankai-crm' ) );
	}
	if ( ! in_array( sanitize_key( (string) ( $quote['quote_status'] ?? '' ) ), array( 'draft', 'changes_requested' ), true ) ) {
		return new WP_Error( 'status', __( 'This quote cannot be sent in its current status.', 'mankai-crm' ) );
	}

	$sent = mankai_quote_email_to_client( $quote_id, __( 'The quote has been left unsent.', 'mankai-crm' ) );
	if ( is_wp_error( $sent ) ) {
		return $sent;
	}
	if ( ! mankai_quote_mark_sent( $quote_id ) ) {
		return new WP_Error( 'send', __( 'Could not mark quote as sent.', 'mankai-crm' ) );
	}
	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'quote' );
	}
	return true;
}

/**
 * Send a sent quote again (after an edit, or as a nudge). Its sent date moves
 * to today, so a quote on the default validity gets a fresh one, and the
 * follow-up reminder can go out again.
 *
 * @param int $quote_id Quote ID.
 * @return true|WP_Error
 */
function mankai_quote_resend_to_client( $quote_id ) {
	$quote_id = absint( $quote_id );
	$quote    = mankai_quote_get( $quote_id );
	if ( ! $quote ) {
		return new WP_Error( 'not_found', __( 'Quote not found.', 'mankai-crm' ) );
	}
	if ( 'sent' !== ( $quote['quote_status'] ?? '' ) ) {
		return new WP_Error( 'status', __( 'Only sent quotes can be resent.', 'mankai-crm' ) );
	}

	$sent = mankai_quote_email_to_client( $quote_id, __( 'The quote was not resent and its sent date is unchanged.', 'mankai-crm' ) );
	if ( is_wp_error( $sent ) ) {
		return $sent;
	}
	update_post_meta( $quote_id, 'mankai_sent_at', current_time( 'mysql' ) );
	mankai_quote_rearm_follow_up( $quote_id );
	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'quote' );
	}

	/**
	 * A sent quote went to the client again.
	 *
	 * @param int $quote_id Quote post ID.
	 */
	do_action( 'mankai_quote_resent', $quote_id );
	return true;
}

/**
 * Let the follow-up reminder go again, 3 days after this send (its timing reads `sent_at`,
 * src/features/email-events/scheduled-reminders.php). The cron sends it once per send, and it
 * checks the Remind facade's clock as well as the older marker, so both are cleared.
 *
 * @param int $quote_id Quote post ID.
 * @return void
 */
function mankai_quote_rearm_follow_up( $quote_id ) {
	if ( function_exists( 'mankai_portal_obligation_rearm' ) ) {
		mankai_portal_obligation_rearm( 'quote', $quote_id );
		return;
	}
	delete_post_meta( absint( $quote_id ), '_mankai_quote_followup_sent' );
}
