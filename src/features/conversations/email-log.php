<?php
/**
 * Automatic client emails show up in the client's Messages thread as a log line
 * ("Session reminder emailed"), so the thread is the one record of what the
 * client was sent. Emails that already put a task card in the thread (contract,
 * questionnaire, quote, photo and payment reminders) are not logged twice.
 *
 * Only an existing thread gets the line: an email never starts a conversation.
 * Listeners on `mankai_conv_email_logged` (session Activity) hear about every logged
 * email, thread or not.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Log wording for the client emails worth a line. Other keys fall back to the
 * template's own name; staff notices and chat emails are never logged.
 *
 * @return array<string,string>
 */
function mankai_conv_email_log_labels() {
	return array(
		'upcoming_payment_reminder'    => __( 'Payment reminder emailed', 'mankai-crm' ),
		'overdue_payment_reminder'     => __( 'Overdue payment reminder emailed', 'mankai-crm' ),
		'installment_paid_in_full'     => __( 'Paid in full notice emailed', 'mankai-crm' ),
		'payment_receipt'              => __( 'Payment receipt emailed', 'mankai-crm' ),
		'refund_issued'                => __( 'Refund notice emailed', 'mankai-crm' ),
		'new_document_available'       => __( 'New document emailed', 'mankai-crm' ),
		'document_signed'              => __( 'Signed document emailed', 'mankai-crm' ),
		'document_sign_reminder'       => __( 'Contract reminder emailed', 'mankai-crm' ),
		'booking_confirmed'            => __( 'Booking confirmation emailed', 'mankai-crm' ),
		'booking_canceled'             => __( 'Cancellation emailed', 'mankai-crm' ),
		'booking_rescheduled'          => __( 'New session time emailed', 'mankai-crm' ),
		'session_reminder'             => __( 'Session reminder emailed', 'mankai-crm' ),
		'session_status_change'        => __( 'Session update emailed', 'mankai-crm' ),
		'questionnaire_sent'           => __( 'Questionnaire emailed', 'mankai-crm' ),
		'questionnaire_reminder'       => __( 'Questionnaire reminder emailed', 'mankai-crm' ),
		'quote_sent'                   => __( 'Quote emailed', 'mankai-crm' ),
		'quote_follow_up'              => __( 'Quote reminder emailed', 'mankai-crm' ),
		'gallery_proofs_ready'         => __( 'Photos ready to pick, emailed', 'mankai-crm' ),
		'gallery_delivered'            => __( 'Gallery delivery emailed', 'mankai-crm' ),
		'gallery_selection_reminder'   => __( 'Photo selection reminder emailed', 'mankai-crm' ),
		'gallery_expiry_reminder'      => __( 'Gallery closing reminder emailed', 'mankai-crm' ),
		'gallery_access_extended'      => __( 'Gallery extension emailed', 'mankai-crm' ),
		'review_request'               => __( 'Review request emailed', 'mankai-crm' ),
		'print_order_confirmation'     => __( 'Print order confirmation emailed', 'mankai-crm' ),
		'print_order_status_updated'   => __( 'Print order update emailed', 'mankai-crm' ),
		'print_order_tracking_updated' => __( 'Tracking details emailed', 'mankai-crm' ),
		'lead_appointment_scheduled'   => __( 'Appointment confirmation emailed', 'mankai-crm' ),
	);
}

/**
 * Log line for an email key, or '' when this email is not logged in chat.
 *
 * @param string $event_key Email event key.
 * @return string
 */
function mankai_conv_email_log_label( $event_key ) {
	$event_key = sanitize_key( (string) $event_key );
	$labels    = mankai_conv_email_log_labels();
	if ( isset( $labels[ $event_key ] ) ) {
		return $labels[ $event_key ];
	}
	$never = array( 'lead_auto_reply', 'client_migration_notice', 'tip_thank_you', 'gift_card_purchased', 'gift_card_balance_update' );
	if ( in_array( $event_key, $never, true ) || 0 === strpos( $event_key, 'conversation_' ) || 0 === strpos( $event_key, 'wp_' ) ) {
		return '';
	}
	$defs  = function_exists( 'mankai_portal_email_events_get_event_definitions' ) ? mankai_portal_email_events_get_event_definitions() : array();
	$label = sanitize_text_field( (string) ( $defs[ $event_key ]['label'] ?? '' ) );
	// Staff notices go to the studio, not the client.
	if ( '' === $label || false !== stripos( $label, 'admin notification' ) || $label === $event_key ) {
		return '';
	}
	/* translators: %s: email name, e.g. "Tip Request" */
	return sprintf( __( '%s emailed', 'mankai-crm' ), $label );
}

/**
 * Which record an email was about: its session, and the other ids it names.
 *
 * @param array<string,mixed> $context Email context.
 * @return array{session_id:int,ids:int[]}
 */
function mankai_conv_email_log_scope( array $context ) {
	$ids = array();
	foreach ( array( 'session_id', 'project_id', 'entity_id', 'gallery_id', 'invoice_id', 'quote_id', 'object_id' ) as $key ) {
		$id = absint( $context[ $key ] ?? 0 );
		if ( $id ) {
			$ids[] = $id;
		}
	}
	$ids     = array_values( array_unique( $ids ) );
	$session = absint( $context['session_id'] ?? 0 );
	foreach ( $ids as $id ) {
		if ( ! $session && function_exists( 'mankai_portal_activity_entity_to_scope' ) ) {
			$session = absint( mankai_portal_activity_entity_to_scope( $id )['session_id'] ?? 0 );
		}
	}
	$gallery = absint( $context['gallery_id'] ?? 0 );
	if ( ! $session && $gallery && function_exists( 'get_post_meta' ) ) {
		$session = absint( get_post_meta( $gallery, 'mankai_session_id', true ) );
	}
	return array(
		'session_id' => $session,
		'ids'        => $ids,
	);
}

/**
 * The client's existing thread for this email, or 0. Never creates one.
 *
 * @param array<string,mixed> $context   Email context.
 * @param int                 $session   Session the email is about.
 * @param string              $recipient Address it went to.
 * @return int
 */
function mankai_conv_email_log_conversation( array $context, $session, $recipient ) {
	$session = absint( $session );
	if ( $session && function_exists( 'get_post_meta' ) ) {
		$stored = absint( get_post_meta( $session, '_mankai_conversation_id', true ) );
		if ( $stored && function_exists( 'mankai_conv_get' ) && is_array( mankai_conv_get( $stored ) ) ) {
			return $stored;
		}
	}
	$user = absint( $context['client_user_id'] ?? ( $context['user_id'] ?? 0 ) );
	if ( ! $user && $session && function_exists( 'get_post_meta' ) ) {
		$user = absint( get_post_meta( $session, 'mankai_client_user_id', true ) );
	}
	$cid = ( $user && function_exists( 'mankai_conv_context_conversation_for_user' ) ) ? absint( mankai_conv_context_conversation_for_user( $user ) ) : 0;
	if ( ! $cid && '' !== $recipient && function_exists( 'mankai_contact_ids_by_email' ) && function_exists( 'mankai_conv_get_for_contact' ) ) {
		// Only when the address belongs to exactly one contact: never guess between people.
		$contacts = (array) mankai_contact_ids_by_email( $recipient );
		$cid      = 1 === count( $contacts ) ? absint( mankai_conv_get_for_contact( absint( reset( $contacts ) ) ) ) : 0;
	}
	return $cid;
}

/**
 * Cards posted in this request, by conversation: the record ids each one names.
 *
 * @param array<string,mixed>|null $card Card just posted, or null to read.
 * @return array<int,int[]>
 */
function mankai_conv_email_log_cards_seen( $card = null ) {
	static $seen = array();
	if ( is_array( $card ) ) {
		$cid = absint( $card['conversation_id'] ?? 0 );
		if ( $cid ) {
			$ids          = array( absint( $card['object_id'] ?? 0 ), absint( $card['project_id'] ?? 0 ), absint( $card['session_id'] ?? 0 ) );
			$seen[ $cid ] = array_merge( $seen[ $cid ] ?? array(), array_filter( $ids ) );
		}
	}
	return $seen;
}

/**
 * Remember each card posted, so its email isn't logged as a second line.
 *
 * @param array<string,mixed> $card Card row.
 * @return void
 */
function mankai_conv_email_log_on_card_posted( $card ) {
	if ( is_array( $card ) ) {
		mankai_conv_email_log_cards_seen( $card );
	}
}

/**
 * Whether a card for this record was already posted in this thread during this request.
 *
 * @param int   $conversation_id Conversation ID.
 * @param int[] $ids             Record ids the email names.
 * @return bool
 */
function mankai_conv_email_log_card_covers( $conversation_id, array $ids ) {
	$seen = mankai_conv_email_log_cards_seen();
	if ( empty( $seen[ $conversation_id ] ) ) {
		return false;
	}
	return ! $ids || (bool) array_intersect( $seen[ $conversation_id ], $ids );
}

/**
 * After an email event goes out: add its log line to the client's thread.
 *
 * @param string              $event_key Email event key.
 * @param array<string,mixed> $result    ok, recipient, ...
 * @param mixed               $context   Email context.
 * @param bool                $is_test   Test sends are never logged.
 * @return void
 */
function mankai_conv_email_log_on_send( $event_key, $result, $context, $is_test = false ) {
	$label = mankai_conv_email_log_label( $event_key );
	if ( $is_test || empty( $result['ok'] ) || '' === $label ) {
		return;
	}
	$context   = is_array( $context ) ? $context : array();
	$recipient = sanitize_email( (string) ( $result['recipient'] ?? '' ) );
	$scope     = mankai_conv_email_log_scope( $context );
	$cid       = mankai_conv_email_log_conversation( $context, $scope['session_id'], $recipient );
	if ( $cid && mankai_conv_email_log_card_covers( $cid, $scope['ids'] ) ) {
		return;
	}
	$mid = 0;
	if ( $cid && function_exists( 'mankai_conv_post_message' ) ) {
		$mid = (int) mankai_conv_post_message(
			$cid,
			array(
				'kind'           => 'event',
				'event_type'     => 'emailed',
				'author_type'    => 'system',
				'body_text'      => $label,
				'ctx_auth'       => 'staff',
				'ctx_title'      => $label,
				'ctx_session_id' => $scope['session_id'],
				'ctx_project_id' => absint( $context['project_id'] ?? 0 ),
			)
		);
	}
	/**
	 * Fires after an automatic client email is logged (thread line or not).
	 *
	 * @param array<string,mixed> $entry event_key, label, conversation_id, message_id, session_id, project_id, recipient.
	 */
	do_action(
		'mankai_conv_email_logged',
		array(
			'event_key'       => sanitize_key( (string) $event_key ),
			'label'           => $label,
			'conversation_id' => $cid,
			'message_id'      => $mid,
			'session_id'      => $scope['session_id'],
			'project_id'      => absint( $context['project_id'] ?? 0 ),
			'object_type'     => sanitize_key( (string) ( $context['entity_type'] ?? '' ) ),
			'object_id'       => absint( $context['entity_id'] ?? 0 ),
			'recipient'       => $recipient,
		)
	);
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'mankai_conv_card_posted', 'mankai_conv_email_log_on_card_posted', 5, 1 );
	add_action( 'mankai_portal_email_event_send_result', 'mankai_conv_email_log_on_send', 20, 4 );
}
