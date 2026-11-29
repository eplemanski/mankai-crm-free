<?php
/**
 * Every activity type the log knows, in one place: what it is about (kind), who gets to
 * see it (level), its icons, and which record a row of it points at.
 *
 * Levels: 0 shows on the session page only, 1 on the Activity page too, 2 on the Overview
 * as well. A type that is logged without an entry here fails tests/ActivityLogV2Test.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The kinds an activity row can be, with the name each goes by on the Activity page.
 *
 * @return array<string,string> Kind slug => label.
 */
function mankai_portal_activity_kinds() {
	return array(
		'booking'   => __( 'Bookings', 'mankai-crm' ),
		'money'     => __( 'Money', 'mankai-crm' ),
		'paperwork' => __( 'Paperwork', 'mankai-crm' ),
		'gallery'   => __( 'Galleries', 'mankai-crm' ),
		'message'   => __( 'Messages', 'mankai-crm' ),
		'lead'      => __( 'Leads', 'mankai-crm' ),
		'client'    => __( 'Clients', 'mankai-crm' ),
		'other'     => __( 'Other', 'mankai-crm' ),
	);
}

/**
 * Every type: kind, level, dashicon (session page), icon and tone (Overview, Activity page).
 *
 * The level here is the one a client or the system earns; mankai_portal_activity_type_level()
 * lowers or raises it from the row's own details. Icons are keys of
 * mankai_dashboard_overview_icon(); tones are good, info, warn, bad or muted.
 *
 * @return array<string,array{0:string,1:int,2:string,3:string,4:string}>
 */
function mankai_portal_activity_type_registry() {
	return array(
		// Bookings.
		'booking_submitted'                   => array( 'booking', 2, 'yes', 'calendar', 'good' ),
		'booking_claim_pending'               => array( 'booking', 1, 'warning', 'calendar', 'warn' ),
		'booking_claimed'                     => array( 'booking', 1, 'yes', 'calendar', 'good' ),
		'session_client_changed'              => array( 'booking', 1, 'admin-users', 'calendar', 'info' ),
		'session_created'                     => array( 'booking', 1, 'welcome-add-page', 'plus', 'info' ),
		'session_status_changed'              => array( 'booking', 1, 'admin-post', 'calendar', 'info' ),
		'session_rescheduled'                 => array( 'booking', 2, 'calendar-alt', 'calendar', 'warn' ),
		'session_details_edited'              => array( 'booking', 1, 'edit', 'pen', 'muted' ),
		'appointment_booked'                  => array( 'booking', 2, 'clock', 'calendar', 'good' ),
		'appointment_status_changed'          => array( 'booking', 1, 'clock', 'calendar', 'info' ),
		'lead_appointment_scheduled'          => array( 'booking', 0, 'clock', 'calendar', 'info' ),
		// Money.
		'payment_received'                    => array( 'money', 2, 'money-alt', 'dollar', 'good' ),
		'tip_payment_received'                => array( 'money', 2, 'money-alt', 'dollar', 'good' ),
		'refund_recorded'                     => array( 'money', 2, 'undo', 'receipt', 'bad' ),
		'payment_addon_billed'                => array( 'money', 1, 'money-alt', 'dollar', 'info' ),
		'invoice_overdue'                     => array( 'money', 1, 'warning', 'bang', 'warn' ),
		'invoice_created'                     => array( 'money', 1, 'media-text', 'receipt', 'info' ),
		'invoice_updated'                     => array( 'money', 0, 'media-text', 'receipt', 'muted' ),
		'invoice_draft_created'               => array( 'money', 0, 'media-text', 'receipt', 'muted' ),
		'invoice_draft_updated'               => array( 'money', 0, 'media-text', 'receipt', 'muted' ),
		'invoice_line_items_saved'            => array( 'money', 0, 'media-text', 'receipt', 'muted' ),
		'appointment_invoice_account_created' => array( 'money', 0, 'media-text', 'receipt', 'muted' ),
		// A gift card is money, so it shares the money icon; a coupon is a discount, so it takes the tag.
		'coupon_redeemed'                     => array( 'money', 1, 'tag', 'card', 'info' ),
		'gift_card_redeemed'                  => array( 'money', 1, 'money-alt', 'card', 'info' ),
		'print_order_placed'                  => array( 'money', 2, 'money-alt', 'image', 'good' ),
		// Paperwork.
		'document_sent'                       => array( 'paperwork', 1, 'media-document', 'file', 'info' ),
		'document_signed'                     => array( 'paperwork', 2, 'yes-alt', 'pen', 'good' ),
		'questionnaire_completed'             => array( 'paperwork', 2, 'forms', 'clipboard', 'good' ),
		'quote_sent'                          => array( 'paperwork', 1, 'chart-line', 'file', 'info' ),
		'quote_resent'                        => array( 'paperwork', 1, 'chart-line', 'file', 'info' ),
		'quote_extended'                      => array( 'paperwork', 1, 'chart-line', 'file', 'muted' ),
		'quote_viewed'                        => array( 'paperwork', 2, 'visibility', 'file', 'info' ),
		'quote_approved'                      => array( 'paperwork', 2, 'yes', 'check', 'good' ),
		'quote_changes_requested'             => array( 'paperwork', 2, 'edit', 'pen', 'warn' ),
		'quote_declined'                      => array( 'paperwork', 2, 'dismiss', 'bang', 'bad' ),
		// Galleries.
		'gallery_created'                     => array( 'gallery', 1, 'format-gallery', 'image', 'muted' ),
		'gallery_published'                   => array( 'gallery', 1, 'format-gallery', 'image', 'info' ),
		'gallery_delivered'                   => array( 'gallery', 1, 'format-gallery', 'image', 'good' ),
		'gallery_selections_submitted'        => array( 'gallery', 2, 'format-gallery', 'image', 'good' ),
		'gallery_viewed'                      => array( 'gallery', 2, 'visibility', 'image', 'info' ),
		'gallery_expiring'                    => array( 'gallery', 1, 'clock', 'bell', 'warn' ),
		'gallery_proofs_removed'              => array( 'gallery', 1, 'format-gallery', 'image', 'muted' ),
		'gallery_held_photos_deleted'         => array( 'gallery', 1, 'trash', 'image', 'warn' ),
		// Messages.
		'conversation_started'                => array( 'message', 0, 'format-chat', 'message', 'muted' ),
		'conversation_message_received'       => array( 'message', 2, 'email', 'message', 'info' ),
		'conversation_status_changed'         => array( 'message', 0, 'admin-post', 'message', 'muted' ),
		'conversation_rated'                  => array( 'message', 2, 'star-filled', 'check', 'good' ),
		'task_sent'                           => array( 'message', 1, 'list-view', 'clipboard', 'info' ),
		'task_reminder_sent'                  => array( 'message', 1, 'email', 'bell', 'muted' ),
		'task_completed'                      => array( 'message', 1, 'yes-alt', 'check', 'good' ),
		'task_cancelled'                      => array( 'message', 1, 'dismiss', 'clipboard', 'muted' ),
		'email_sent'                          => array( 'message', 1, 'email-alt', 'mail', 'muted' ),
		// Leads.
		'lead_created'                        => array( 'lead', 2, 'groups', 'userplus', 'good' ),
		'intake_submitted'                    => array( 'lead', 2, 'feedback', 'userplus', 'good' ),
		'contact_form_submitted'              => array( 'lead', 2, 'email-alt', 'mail', 'good' ),
		'lead_converted'                      => array( 'lead', 1, 'migrate', 'check', 'good' ),
		// Clients.
		'client_added'                        => array( 'client', 1, 'admin-users', 'userplus', 'info' ),
		// Other.
		'manual_update'                       => array( 'other', 1, 'megaphone', 'zap', 'info' ),
		'job_retried'                         => array( 'other', 0, 'update', 'zap', 'muted' ),
		'files_cleaned_out'                   => array( 'other', 1, 'trash', 'zap', 'warn' ),
		// A change a connected app made through the Mankai API (src/api/run.php).
		'api_call'                            => array( 'other', 0, 'admin-plugins', 'zap', 'muted' ),
	) + mankai_portal_activity_retired_types();
}

/**
 * Types nothing writes any more (action requests, the old inbox, client projects). Their rows
 * stay in the log and on session pages, so they still need a kind and a level.
 *
 * @return array<string,array{0:string,1:int,2:string,3:string,4:string}>
 */
function mankai_portal_activity_retired_types() {
	return array(
		'action_item_created'         => array( 'message', 0, 'list-view', 'clipboard', 'muted' ),
		'action_item_status_changed'  => array( 'message', 0, 'list-view', 'clipboard', 'muted' ),
		'action_item_archived'        => array( 'message', 0, 'list-view', 'clipboard', 'muted' ),
		'action_item_reopened'        => array( 'message', 0, 'list-view', 'clipboard', 'muted' ),
		'action_item_reminder_sent'   => array( 'message', 0, 'email', 'bell', 'muted' ),
		'contract_sign_reminder_sent' => array( 'paperwork', 0, 'email', 'bell', 'muted' ),
		'comm_thread_created'         => array( 'message', 0, 'format-chat', 'mail', 'muted' ),
		'comm_reply_received'         => array( 'message', 0, 'email', 'mail', 'muted' ),
		'support_request_sent'        => array( 'message', 0, 'admin-comments', 'message', 'muted' ),
		'asset_uploaded'              => array( 'other', 0, 'upload', 'file', 'muted' ),
		'project_created'             => array( 'other', 0, 'welcome-add-page', 'plus', 'muted' ),
		'project_status_changed'      => array( 'other', 0, 'admin-post', 'zap', 'muted' ),
		'project_update_added'        => array( 'other', 0, 'megaphone', 'zap', 'muted' ),
		'milestone_completed'         => array( 'other', 0, 'flag', 'check', 'muted' ),
		'quote_created'               => array( 'paperwork', 0, 'chart-line', 'file', 'muted' ),
	);
}

/**
 * Types that are a client's own doing whoever the request ran as: a payment a gateway reports
 * or a booking by a visitor who isn't signed in was still made by the client.
 *
 * @return string[]
 */
function mankai_portal_activity_client_types() {
	return array(
		'booking_submitted',
		'appointment_booked',
		'payment_received',
		'tip_payment_received',
		'print_order_placed',
		'document_signed',
		'questionnaire_completed',
		'quote_viewed',
		'quote_approved',
		'quote_changes_requested',
		'quote_declined',
		'gallery_selections_submitted',
		'gallery_viewed',
		'conversation_rated',
		'intake_submitted',
		'contact_form_submitted',
		'coupon_redeemed',
		'gift_card_redeemed',
	);
}

/**
 * What a type is: its kind, the level this row earns, and its icons.
 *
 * @param string              $type       Activity type slug.
 * @param array<string,mixed> $metadata   The row's details (status, source, burst...).
 * @param string              $actor_type user (staff), client or system; '' when unknown.
 * @return array{kind:string,level:int,known:bool,dashicon:string,icon:string,tone:string}
 */
function mankai_portal_activity_type_info( $type, $metadata = array(), $actor_type = '' ) {
	$type     = sanitize_key( (string) $type );
	$registry = mankai_portal_activity_type_registry();
	$known    = isset( $registry[ $type ] );
	$entry    = $known ? $registry[ $type ] : array( 'other', 1, 'marker', 'zap', 'muted' );

	return array(
		'kind'     => (string) $entry[0],
		'level'    => mankai_portal_activity_type_level( $type, (int) $entry[1], is_array( $metadata ) ? $metadata : array(), (string) $actor_type ),
		'known'    => $known,
		'dashicon' => 'dashicons-' . $entry[2],
		'icon'     => (string) $entry[3],
		'tone'     => (string) $entry[4],
	);
}

/**
 * The level one row earns. The type's own level, moved by what the row says: a cancellation
 * is a headline and a "booked" status is not, a session a booking made is covered by the
 * booking's own row, a second message in a burst stays off the feeds. Whatever staff do
 * themselves never reaches the Overview.
 *
 * @param string              $type       Activity type slug.
 * @param int                 $level      The type's level from the registry.
 * @param array<string,mixed> $meta       The row's details.
 * @param string              $actor_type user (staff), client or system.
 * @return int 0, 1 or 2.
 */
function mankai_portal_activity_type_level( $type, $level, array $meta, $actor_type ) {
	$staff = 'user' === $actor_type;
	$word  = static function ( $key ) use ( $meta ) {
		return sanitize_key( (string) ( $meta[ $key ] ?? '' ) );
	};

	switch ( $type ) {
		case 'session_created':
			$level = in_array( $word( 'source' ), array( 'booking', 'quote' ), true ) ? 0 : 1;
			break;
		case 'session_status_changed':
			$status = $word( 'status' );
			if ( in_array( $status, array( 'cancelled', 'canceled', 'no_show' ), true ) ) {
				$level = 2;
			} elseif ( in_array( $status, array( '', 'pending', 'payment_pending', 'booked', 'confirmed' ), true ) ) {
				$level = 0;
			}
			break;
		case 'appointment_status_changed':
			$level = in_array( $word( 'status' ), array( 'cancelled', 'canceled', 'no_show', 'rescheduled' ), true ) ? 2 : 1;
			break;
		case 'conversation_message_received':
			$level = mankai_portal_activity_message_level( $meta, $actor_type );
			break;
		case 'email_sent':
			// A notice to the studio itself is not something a client was sent.
			$level = false !== strpos( $word( 'event_key' ), 'studio' ) ? 0 : $level;
			break;
		case 'manual_update':
			// Posted beside a document's own row, which already says it.
			$level = 0 === strpos( $word( 'source' ), 'document_' ) ? 0 : $level;
			break;
		case 'lead_created':
			// A form's own row (inquiry, contact form) is the headline for a lead it made.
			$level = 'form' === $word( 'via' ) ? 0 : $level;
			break;
		case 'lead_appointment_scheduled':
			// Staff scheduling one is theirs to see; a booked one has its own row.
			return $staff ? 1 : 0;
		case 'invoice_created':
			$level = ( ! $staff && 'milestone' === $word( 'scope' ) ) ? 0 : $level;
			break;
		case 'payment_received':
			// A print order is announced by its own row.
			$level = 'print_order' === $word( 'category' ) ? 0 : $level;
			break;
	}

	return ( $staff && $level > 1 ) ? 1 : max( 0, min( 2, (int) $level ) );
}

/**
 * The level of one message row: the first a client sends after a quiet half hour is a
 * headline, a staff reply is theirs to see, and the rest of a burst, private notes and
 * automatic messages stay on the session page.
 *
 * @param array<string,mixed> $meta       author (client|staff|system), burst, note.
 * @param string              $actor_type The row's actor, for rows from before author was kept.
 * @return int
 */
function mankai_portal_activity_message_level( array $meta, $actor_type ) {
	if ( ! empty( $meta['burst'] ) || ! empty( $meta['note'] ) ) {
		return 0;
	}
	$author = sanitize_key( (string) ( $meta['author'] ?? '' ) );
	if ( '' === $author ) {
		$author = 'client' === $actor_type ? 'client' : ( 'user' === $actor_type ? 'staff' : 'system' );
	}
	if ( 'client' === $author ) {
		return 2;
	}
	return 'staff' === $author ? 1 : 0;
}

/**
 * Which record a row is about and whose it is, from the row's own details and the records
 * it names. The writer and the backfill both fill the row's columns from this.
 *
 * @param string              $type       Activity type slug.
 * @param int                 $session_id The row's session (0 when none).
 * @param int                 $project_id The row's other record (an invoice, or 0).
 * @param array<string,mixed> $meta       The row's details.
 * @return array{client_user_id:int,object_type:string,object_id:int}
 */
function mankai_portal_activity_refs( $type, $session_id, $project_id, array $meta ) {
	$session_id = absint( $session_id );
	$object     = '';
	$object_id  = 0;

	// The record the row names, most specific first (a print order names its payment and its gallery).
	$named = array(
		'quote_id'        => 'quote',
		'payment_id'      => 'payment',
		'invoice_id'      => 'invoice',
		'gallery_id'      => 'gallery',
		'lead_id'         => 'lead',
		'card_id'         => 'task',
		'conversation_id' => 'conversation',
	);
	foreach ( $named as $key => $name ) {
		if ( absint( $meta[ $key ] ?? 0 ) > 0 ) {
			$object    = $name;
			$object_id = absint( $meta[ $key ] );
			break;
		}
	}
	if ( '' === $object && 'client_added' === sanitize_key( (string) $type ) && absint( $meta['user_id'] ?? 0 ) > 0 ) {
		$object    = 'client';
		$object_id = absint( $meta['user_id'] );
	}
	// A coupon or gift card says which record it was used on.
	$entity_type = sanitize_key( (string) ( $meta['entity_type'] ?? '' ) );
	if ( '' === $object && absint( $meta['entity_id'] ?? 0 ) > 0 && in_array( $entity_type, array( 'session', 'invoice', 'lead' ), true ) ) {
		$object    = $entity_type;
		$object_id = absint( $meta['entity_id'] );
	}
	if ( '' === $object && $session_id > 0 ) {
		$object    = 'session';
		$object_id = $session_id;
	}
	if ( '' === $object && absint( $project_id ) > 0 && defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === get_post_type( absint( $project_id ) ) ) {
		$object    = 'invoice';
		$object_id = absint( $project_id );
	}

	return array(
		'client_user_id' => mankai_portal_activity_refs_client( $object, $object_id, $session_id, $meta ),
		'object_type'    => $object,
		'object_id'      => $object_id,
	);
}

/**
 * The client a record belongs to: the record's own, else the session's, else the user the
 * row names (a booking, a questionnaire, a new account).
 *
 * @param string              $record     session, lead, quote, invoice, gallery, payment, conversation, task or client.
 * @param int                 $record_id  That record's id.
 * @param int                 $session_id The row's session.
 * @param array<string,mixed> $meta       The row's details.
 * @return int User id, or 0.
 */
function mankai_portal_activity_refs_client( $record, $record_id, $session_id, array $meta ) {
	$client = 0;
	if ( 'client' === $record ) {
		$client = absint( $record_id );
	} elseif ( 'conversation' === $record ) {
		$client = mankai_portal_activity_conversation_client( $record_id );
	} elseif ( 'task' === $record ) {
		$card = function_exists( 'mankai_conv_card_get' ) ? mankai_conv_card_get( $record_id ) : null;
		if ( is_array( $card ) ) {
			$session_id = $session_id > 0 ? $session_id : absint( $card['session_id'] ?? 0 );
			$client     = mankai_portal_activity_conversation_client( absint( $card['conversation_id'] ?? 0 ) );
		}
	} elseif ( '' !== $record && $record_id > 0 ) {
		$client = absint( get_post_meta( $record_id, 'mankai_client_user_id', true ) );
	}
	if ( ! $client && $session_id > 0 ) {
		$client = absint( get_post_meta( $session_id, 'mankai_client_user_id', true ) );
	}
	if ( ! $client && absint( $meta['conversation_id'] ?? 0 ) > 0 && 'conversation' !== $record ) {
		$client = mankai_portal_activity_conversation_client( absint( $meta['conversation_id'] ) );
	}
	if ( ! $client ) {
		$client = absint( $meta['user_id'] ?? 0 );
	}
	return $client;
}

/**
 * Who each conversation is with: the client's user id (0 for a lead or a visitor) and the
 * name Messages shows. One query for all the ids asked about; kept for the request.
 *
 * @param int[] $ids Conversation ids.
 * @return array<int,array{user_id:int,name:string}> By conversation id; unknown ids are left out.
 */
function mankai_portal_activity_conversation_people( array $ids ) {
	static $known = array();
	global $wpdb;

	$ids  = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	$todo = array_values( array_diff( $ids, array_keys( $known ) ) );
	if ( $todo && function_exists( 'mankai_conv_table' ) && function_exists( 'mankai_contacts_table' ) && ( ! function_exists( 'mankai_conv_schema_ready' ) || mankai_conv_schema_ready() ) ) {
		$in = implode( ',', array_fill( 0, count( $todo ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- kept in $known for the request.
		$rows = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in is a list of %d placeholders, one per id.
			$wpdb->prepare( "SELECT c.id, t.wp_user_id, t.display_name FROM %i c LEFT JOIN %i t ON t.id = c.contact_id WHERE c.id IN ({$in})", array_merge( array( mankai_conv_table(), mankai_contacts_table() ), $todo ) ),
			ARRAY_A
		);
		foreach ( (array) $rows as $row ) {
			$known[ absint( $row['id'] ) ] = array(
				'user_id' => absint( $row['wp_user_id'] ?? 0 ),
				'name'    => sanitize_text_field( (string) ( $row['display_name'] ?? '' ) ),
			);
		}
	}
	foreach ( $todo as $id ) {
		if ( ! isset( $known[ $id ] ) ) {
			$known[ $id ] = array(
				'user_id' => 0,
				'name'    => '',
			);
		}
	}
	return array_intersect_key( $known, array_flip( $ids ) );
}

/**
 * The client user a conversation is with, or 0 (a lead or a visitor has no account).
 *
 * @param int $conversation_id Conversation id.
 * @return int
 */
function mankai_portal_activity_conversation_client( $conversation_id ) {
	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id ) {
		return 0;
	}
	$people = mankai_portal_activity_conversation_people( array( $conversation_id ) );
	return (int) ( $people[ $conversation_id ]['user_id'] ?? 0 );
}
