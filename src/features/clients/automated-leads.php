<?php
/**
 * Leads that automated mail made. A notification, a receipt or a newsletter that reached the studio became a
 * lead in the New stage, so it sat in the Overview's To do card and the Clients list's New inquiries choice
 * as if somebody had asked for something. Such a lead keeps a marker (post meta `_mankai_automated_sender`:
 * the reason, or "0" once it was looked at and is a person), and the New inquiries rule leaves a marked lead
 * out (new-inquiries.php). Nothing is deleted: a marked lead stays in the Clients directory.
 *
 * Three ways in:
 *  - A lead made from mail is judged when it is created (mankai_clients_lead_on_created()), from the message's
 *    headers when the caller passes them as `email_headers`, else from the address.
 *  - Leads the removed mailbox sync made (source communications_email, imap_sync or email; its
 *    idempotency key starts "comm_thread_") are judged once, in a resumable pass of 200 at a time
 *    (mankai_clients_automated_scan_run(), on the first staff page and on the automation cron, then latched).
 *    Their headers were never kept, so only the address says anything; and a lead that is still New, whose
 *    sender the studio has no other record of, counts as an import nobody acted on ("inbox-import").
 *  - mankai_conv_ingest_submission() (inbound.php) turns automated mail from strangers away before any lead.
 *
 * The rule itself is mankai_conv_automated_mail_reason() (conversations/automated-mail.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Post meta on a lead: why it counts as automated mail; "0" when it was looked at and is a person. */
const MANKAI_CLIENTS_AUTOMATED_META = '_mankai_automated_sender';

/** Option latched to "1" once no mail-made lead is left to look at. */
const MANKAI_CLIENTS_AUTOMATED_SCAN_OPTION = 'mankai_portal_automated_leads_scan';

/**
 * Why a lead counts as automated mail, as it was marked.
 *
 * @param int $lead_id Lead post ID.
 * @return string The reason; '' when it is not marked (or was looked at and is a person).
 */
function mankai_clients_lead_automated_reason( $lead_id ) {
	$stored = get_post_meta( absint( $lead_id ), MANKAI_CLIENTS_AUTOMATED_META, true );
	return is_scalar( $stored ) && '0' !== (string) $stored ? (string) $stored : '';
}

/**
 * Mark a lead as looked at: automated mail for a reason, or a person when there is none.
 *
 * @param int    $lead_id Lead post ID.
 * @param string $reason  Why it is automated; '' for a person.
 * @return void
 */
function mankai_clients_lead_mark_automated( $lead_id, $reason ) {
	update_post_meta( absint( $lead_id ), MANKAI_CLIENTS_AUTOMATED_META, '' === $reason ? '0' : $reason );
}

/**
 * The lead `source` values that mean the lead was made from an email (the removed mailbox sync wrote the first).
 *
 * @return string[]
 */
function mankai_clients_lead_mail_sources() {
	return array( 'communications_email', 'imap_sync', 'email' );
}

/**
 * Whether a lead was made from an email rather than typed in by a person (a form, a booking, the chat, the studio).
 *
 * @param mixed $source Lead `source`.
 * @param mixed $key    Lead `idempotency_key`.
 * @return bool
 */
function mankai_clients_lead_is_mail_made( $source, $key ) {
	return in_array( strtolower( trim( (string) $source ) ), mankai_clients_lead_mail_sources(), true ) || 0 === strpos( (string) $key, 'comm_thread_' );
}

/**
 * Judge a lead as it is created: only a lead made from mail (its data says so, or carries `email_headers`).
 * The headers, when given, are the message's own; without them the address is all there is.
 *
 * @param int                 $lead_id Lead post ID.
 * @param array<string,mixed> $data    The lead's data as mankai_fb_create_lead() got it.
 * @return void
 */
function mankai_clients_lead_on_created( $lead_id, $data ) {
	$data = is_array( $data ) ? $data : array();
	if ( ! array_key_exists( 'email_headers', $data ) && ! mankai_clients_lead_is_mail_made( $data['source'] ?? '', $data['idempotency_key'] ?? '' ) ) {
		return;
	}
	$reason = mankai_conv_automated_mail_reason( (string) ( $data['client_email'] ?? '' ), $data['email_headers'] ?? array() );
	mankai_clients_lead_mark_automated( $lead_id, $reason );
	if ( '' !== $reason ) {
		mankai_clients_automated_counts_changed();
	}
}
add_action( 'mankai_portal_lead_created', 'mankai_clients_lead_on_created', 5, 2 );

/**
 * Whether the studio has a record of this address besides the lead itself: an account, a contact, another
 * lead (somebody wrote in through a form too), or a conversation. Such a person is never judged.
 *
 * @param int    $lead_id Lead post ID.
 * @param string $email   The lead's address, lower case.
 * @return bool
 */
function mankai_clients_lead_sender_is_known( $lead_id, $email ) {
	if ( absint( get_post_meta( $lead_id, 'mankai_client_user_id', true ) ) || email_exists( $email ) ) {
		return true;
	}
	$resolved = function_exists( 'mankai_contact_resolve_by_email' ) ? mankai_contact_resolve_by_email( $email ) : array();
	if ( ! empty( $resolved['contact_ids'] ) || in_array( (string) ( $resolved['kind'] ?? '' ), array( 'single_user', 'ambiguous' ), true ) ) {
		return true;
	}
	foreach ( (array) ( $resolved['candidates'] ?? array() ) as $candidate ) {
		foreach ( (array) ( $candidate['lead_ids'] ?? array() ) as $other ) {
			if ( absint( $other ) !== absint( $lead_id ) ) {
				return true;
			}
		}
	}
	return function_exists( 'mankai_conv_find_unbound_for_email' ) && mankai_conv_find_unbound_for_email( $email ) > 0;
}

/**
 * Judge a lead the removed mailbox sync made. Its message is gone, so the address is all the rule has; a lead
 * that is still New and whose sender the studio knows nothing else about is an import nobody acted on.
 *
 * @param int $lead_id Lead post ID (made from mail).
 * @return string Why it counts as automated mail; '' for a person.
 */
function mankai_clients_lead_classify( $lead_id ) {
	$lead_id = absint( $lead_id );
	$email   = strtolower( trim( (string) sanitize_email( (string) get_post_meta( $lead_id, 'mankai_client_email', true ) ) ) );
	if ( '' === $email || mankai_clients_lead_sender_is_known( $lead_id, $email ) ) {
		return '';
	}
	$reason = mankai_conv_automated_mail_reason( $email );
	$status = sanitize_key( (string) get_post_meta( $lead_id, 'mankai_lead_status', true ) );
	if ( '' === $reason && ( '' === $status || 'new' === $status ) && 0 === absint( get_post_meta( $lead_id, 'mankai_converted_to', true ) ) ) {
		$reason = 'inbox-import';
	}
	return $reason;
}

/**
 * Tell the lists that count New inquiries that a lead was marked (the Clients list's counts and the Overview's
 * To do card keep them for a minute and ten minutes).
 *
 * @return void
 */
function mankai_clients_automated_counts_changed() {
	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'client' );
	}
	if ( function_exists( 'mankai_dashboard_overview_todo_cache_clear' ) ) {
		mankai_dashboard_overview_todo_cache_clear();
	}
}

/**
 * Judge the next lot of mail-made leads nobody has judged. Every lead looked at gets a marker, so the next lot
 * is always new ones and a run that stops half way carries on where it was.
 *
 * @param int $limit How many to look at (1-1000).
 * @return array{examined:int,marked:int} Leads looked at, and how many of them were marked as automated mail.
 */
function mankai_clients_automated_scan_step( $limit = 200 ) {
	$ids    = get_posts(
		array(
			'post_type'              => MANKAI_PORTAL_LEAD_CPT,
			'post_status'            => 'any',
			'posts_per_page'         => max( 1, min( 1000, (int) $limit ) ),
			'fields'                 => 'ids',
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a one-time sweep of the few leads the removed mailbox sync made, latched when done.
				'relation' => 'AND',
				array(
					'key'     => MANKAI_CLIENTS_AUTOMATED_META,
					'compare' => 'NOT EXISTS',
				),
				array(
					'relation' => 'OR',
					array(
						'key'     => 'mankai_source',
						'value'   => mankai_clients_lead_mail_sources(),
						'compare' => 'IN',
					),
					array(
						'key'     => 'mankai_idempotency_key',
						'value'   => 'comm_thread_',
						'compare' => 'LIKE',
					),
				),
			),
		)
	);
	$marked = 0;
	foreach ( $ids as $lead_id ) {
		$reason = mankai_clients_lead_classify( $lead_id );
		mankai_clients_lead_mark_automated( $lead_id, $reason );
		if ( '' !== $reason ) {
			++$marked;
		}
	}
	return array(
		'examined' => count( $ids ),
		'marked'   => $marked,
	);
}

/**
 * One lot of the sweep, until nothing is left and then never again.
 *
 * @return void
 */
function mankai_clients_automated_scan_run() {
	if ( '1' === (string) get_option( MANKAI_CLIENTS_AUTOMATED_SCAN_OPTION, '' ) || ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) || ! post_type_exists( MANKAI_PORTAL_LEAD_CPT ) ) {
		return;
	}
	$step = mankai_clients_automated_scan_step();
	if ( $step['marked'] > 0 ) {
		mankai_clients_automated_counts_changed();
	}
	if ( $step['examined'] < 1 ) {
		update_option( MANKAI_CLIENTS_AUTOMATED_SCAN_OPTION, '1', false );
	}
}
add_action( 'mankai_portal_automation_cron', 'mankai_clients_automated_scan_run', 47 );

/**
 * The first staff page after an update does a lot of the sweep, so the To do card is clean at once.
 *
 * @return void
 */
function mankai_clients_automated_scan_on_admin() {
	if ( current_user_can( 'manage_options' ) ) {
		mankai_clients_automated_scan_run();
	}
}
add_action( 'admin_init', 'mankai_clients_automated_scan_on_admin' );
