<?php
/**
 * Wires core WordPress hooks to {@see mankai_portal_log_activity()} (business-layer events).
 * More listeners: activity-log-hooks-more.php. What each type is: activity-types.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Log one row.
 *
 * @param string              $type        Activity type slug.
 * @param string              $title       Stored headline.
 * @param int                 $project_id  The row's other record (an invoice), or 0.
 * @param int                 $session_id  Session post ID, or 0.
 * @param string              $description Longer text.
 * @param array<string,mixed> $metadata    Details (ids, never names or addresses).
 * @param array<string,mixed> $extra       Any other mankai_portal_log_activity() args: the actor, the client.
 * @return int|false
 */
function mankai_portal_activity_log_dispatch( $type, $title, $project_id = 0, $session_id = 0, $description = '', $metadata = array(), $extra = array() ) {
	$args = array_merge(
		array(
			'type'        => $type,
			'title'       => $title,
			'project_id'  => absint( $project_id ),
			'session_id'  => absint( $session_id ),
			'description' => $description,
			'metadata'    => is_array( $metadata ) ? $metadata : array(),
		),
		is_array( $extra ) ? $extra : array()
	);
	return mankai_portal_log_activity( $args );
}

/**
 * The session a post is, as project and session columns.
 *
 * @param int $entity_id Session post ID (anything else scopes to 0, 0).
 * @return array{0:int,1:int}
 */
function mankai_portal_activity_scope_from_entity( $entity_id ) {
	$scope = mankai_portal_activity_entity_to_scope( $entity_id );
	return array( $scope['project_id'], $scope['session_id'] );
}

/**
 * Who did it and whose it is, for a hook that names a client: the staff member signed in, else
 * that client, and the system on cron. The client is only taken from the hook when no staff
 * member is signed in (the id it names is then really the client's).
 *
 * @param int  $client_user_id The client the hook names, or 0.
 * @param bool $client_act     True for something only a client does (a booking, an inquiry).
 * @return array<string,mixed> mankai_portal_log_activity() args.
 */
function mankai_portal_activity_actor_args( $client_user_id, $client_act = false ) {
	$client = absint( $client_user_id );
	$args   = function_exists( 'mankai_portal_activity_actor_for' ) ? mankai_portal_activity_actor_for( $client, $client_act ) : array();
	if ( $client && 'client' === ( $args['actor_type'] ?? '' ) ) {
		$args['client_user_id'] = $client;
	}
	return $args;
}

/**
 * The stored headline for the types that used to keep a raw slug or id in it. Read back only
 * when the record a row is about is gone; the backfill rewrites old rows with it.
 *
 * @param string              $type       Activity type slug.
 * @param array<string,mixed> $meta       The row's details.
 * @param int                 $session_id The row's session.
 * @return string '' for any other type.
 */
function mankai_portal_activity_stored_title( $type, array $meta, $session_id = 0 ) {
	$word = sanitize_key( (string) ( $meta['status'] ?? ( $meta['source'] ?? ( $meta['gateway'] ?? '' ) ) ) );
	switch ( $type ) {
		case 'session_status_changed':
			$label = function_exists( 'mankai_get_session_status_label' ) ? mankai_get_session_status_label( $word ) : ucwords( str_replace( '_', ' ', $word ) );
			/* translators: %s: session status, e.g. "Shoot completed" */
			return sprintf( __( 'Session status: %s', 'mankai-crm' ), $label );
		case 'session_created':
			$by = array(
				'booking'        => __( 'Session created from an online booking', 'mankai-crm' ),
				'quote'          => __( 'Session created from an accepted quote', 'mankai-crm' ),
				'admin'          => __( 'Session added by the studio', 'mankai-crm' ),
				'calendar_quick' => __( 'Session added from the calendar', 'mankai-crm' ),
			);
			return $by[ $word ] ?? __( 'Session created', 'mankai-crm' );
		case 'refund_recorded':
			$gateways = array(
				'stripe' => 'Stripe',
				'paypal' => 'PayPal',
			);
			/* translators: %s: payment provider, e.g. "Stripe" */
			return '' === $word ? __( 'Refund recorded', 'mankai-crm' ) : sprintf( __( 'Refund recorded (%s)', 'mankai-crm' ), $gateways[ $word ] ?? ucwords( str_replace( '_', ' ', $word ) ) );
		case 'document_signed':
			$doc   = function_exists( 'mankai_portal_doc_get_instance' ) ? mankai_portal_doc_get_instance( absint( $session_id ), (string) ( $meta['instance_id'] ?? '' ) ) : null;
			$title = is_array( $doc ) ? sanitize_text_field( (string) ( $doc['title'] ?? '' ) ) : '';
			/* translators: %s: document title */
			return '' === $title ? __( 'Document signed', 'mankai-crm' ) : sprintf( __( 'Document signed: %s', 'mankai-crm' ), $title );
		case 'conversation_status_changed':
			$states = array(
				'closed'   => __( 'Conversation closed', 'mankai-crm' ),
				'open'     => __( 'Conversation reopened', 'mankai-crm' ),
				'archived' => __( 'Conversation archived', 'mankai-crm' ),
			);
			return $states[ $word ] ?? __( 'Conversation updated', 'mankai-crm' );
	}
	return '';
}

/**
 * A payment was recorded.
 *
 * @param int $payment_post_id Payment post ID.
 * @param int $entity_id       Session or invoice it was for.
 * @param int $user_id         The client who paid.
 * @return void
 */
function mankai_portal_activity_on_payment_recorded( $payment_post_id, $entity_id, $user_id ) {
	$payment_post_id = absint( $payment_post_id );
	$entity_id       = absint( $entity_id );
	if ( ! isset( $GLOBALS['mankai_portal_activity_log_payment_seen'] ) || ! is_array( $GLOBALS['mankai_portal_activity_log_payment_seen'] ) ) {
		$GLOBALS['mankai_portal_activity_log_payment_seen'] = array();
	}
	if ( $payment_post_id && isset( $GLOBALS['mankai_portal_activity_log_payment_seen'][ $payment_post_id ] ) ) {
		return;
	}
	if ( $payment_post_id ) {
		$GLOBALS['mankai_portal_activity_log_payment_seen'][ $payment_post_id ] = true;
	}

	list( $pid, $sid ) = mankai_portal_activity_scope_from_entity( $entity_id );
	$amount            = function_exists( 'mankai_portal_payment_get_ledger_gross_amount' )
		? mankai_portal_payment_get_ledger_gross_amount( $payment_post_id )
		: 0.0;
	$currency          = $entity_id && function_exists( 'mankai_portal_get_currency' )
		? mankai_portal_get_currency( $entity_id )
		: ( function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : 'USD' );

	mankai_portal_activity_log_dispatch(
		'payment_received',
		sprintf(
			/* translators: %s: formatted money */
			__( 'Payment received (%s)', 'mankai-crm' ),
			function_exists( 'mankai_portal_format_money_plain' ) ? mankai_portal_format_money_plain( $amount, $currency ) : (string) $amount
		),
		$pid,
		$sid,
		'',
		array_filter(
			array(
				'payment_id' => $payment_post_id,
				'entity_id'  => $entity_id,
				'amount'     => $amount,
				'currency'   => $currency,
				// What it paid for when that isn't the balance (print_order, tip, planning_fee).
				'category'   => sanitize_key( (string) get_post_meta( $payment_post_id, 'mankai_payment_category', true ) ),
			),
			static function ( $value ) {
				return '' !== $value;
			}
		),
		mankai_portal_activity_actor_args( $user_id )
	);
}

/**
 * A refund was recorded.
 *
 * @param int    $payment_id Payment post ID.
 * @param int    $entity_id  Session or invoice the payment was for.
 * @param float  $amount     Amount refunded.
 * @param string $gateway    stripe or paypal.
 * @return void
 */
function mankai_portal_activity_on_refund_recorded( $payment_id, $entity_id, $amount, $gateway ) {
	list( $pid, $sid ) = mankai_portal_activity_scope_from_entity( $entity_id );
	$meta              = array(
		'payment_id' => absint( $payment_id ),
		'entity_id'  => absint( $entity_id ),
		'amount'     => (float) $amount,
		'gateway'    => sanitize_key( (string) $gateway ),
	);
	mankai_portal_activity_log_dispatch( 'refund_recorded', mankai_portal_activity_stored_title( 'refund_recorded', $meta ), $pid, $sid, '', $meta );
}

/**
 * A document was sent for signing or reading.
 *
 * @param array<string,mixed> $instance  Document instance.
 * @param int                 $entity_id Session it was sent on.
 * @return void
 */
function mankai_portal_activity_on_document_sent( $instance, $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return;
	}
	$title             = isset( $instance['title'] ) ? sanitize_text_field( (string) $instance['title'] ) : __( 'Document', 'mankai-crm' );
	list( $pid, $sid ) = mankai_portal_activity_scope_from_entity( $entity_id );
	mankai_portal_activity_log_dispatch(
		'document_sent',
		sprintf(
			/* translators: %s: document title */
			__( 'Document sent: %s', 'mankai-crm' ),
			$title
		),
		$pid,
		$sid,
		'',
		array(
			'instance_id'  => isset( $instance['instance_id'] ) ? sanitize_key( (string) $instance['instance_id'] ) : '',
			'template_id'  => isset( $instance['template_id'] ) ? sanitize_key( (string) $instance['template_id'] ) : '',
			'template_rev' => isset( $instance['template_rev'] ) ? (string) $instance['template_rev'] : '',
			'category'     => isset( $instance['category'] ) ? sanitize_key( (string) $instance['category'] ) : '',
		)
	);
}

/**
 * A document was signed.
 *
 * @param string $instance_id Document instance id.
 * @param int    $entity_id   Session it is on.
 * @param int    $user_id     Who signed.
 * @return void
 */
function mankai_portal_activity_on_document_signed( $instance_id, $entity_id, $user_id ) {
	$entity_id         = absint( $entity_id );
	list( $pid, $sid ) = mankai_portal_activity_scope_from_entity( $entity_id );
	$meta              = array(
		'instance_id' => sanitize_key( (string) $instance_id ),
		'signer_id'   => absint( $user_id ),
	);
	mankai_portal_activity_log_dispatch( 'document_signed', mankai_portal_activity_stored_title( 'document_signed', $meta, $entity_id ), $pid, $sid, '', $meta, mankai_portal_activity_actor_args( $user_id, true ) );
}

/**
 * A phase invoice was created.
 *
 * @param int    $invoice_id       Invoice post ID.
 * @param int    $project_id       Session it bills.
 * @param string $milestone_row_id Phase row id.
 * @param array  $args             Creation args.
 * @return void
 */
function mankai_portal_activity_on_milestone_invoice_created( $invoice_id, $project_id, $milestone_row_id, $args ) {
	unset( $args );
	$project_id = absint( $project_id );
	mankai_portal_activity_log_dispatch(
		'invoice_created',
		__( 'Milestone invoice created', 'mankai-crm' ),
		$project_id,
		0,
		'',
		array(
			'invoice_id'   => absint( $invoice_id ),
			'milestone_id' => sanitize_key( (string) $milestone_row_id ),
			'scope'        => 'milestone',
		)
	);
}

/**
 * A session was created.
 *
 * @param int    $post_id Session post ID.
 * @param string $source  booking, quote, admin or calendar_quick.
 * @return void
 */
function mankai_portal_activity_on_session_created( $post_id, $source ) {
	$meta = array( 'source' => sanitize_key( (string) $source ) );
	mankai_portal_activity_log_dispatch( 'session_created', mankai_portal_activity_stored_title( 'session_created', $meta ), 0, absint( $post_id ), '', $meta );
}

/**
 * A session's status changed.
 *
 * @param int    $post_id    Session post ID.
 * @param string $new_status New status slug.
 * @return void
 */
function mankai_portal_activity_on_session_status_changed( $post_id, $new_status ) {
	$meta = array( 'status' => sanitize_key( (string) $new_status ) );
	mankai_portal_activity_log_dispatch( 'session_status_changed', mankai_portal_activity_stored_title( 'session_status_changed', $meta ), 0, absint( $post_id ), '', $meta );
}

/**
 * A session moved to another date or time.
 *
 * @param int                 $session_id Session post ID.
 * @param mixed               $before     session_date and session_time before the move.
 * @param mixed               $after      The same, after it.
 * @param array<string,mixed> $context    actor (staff|client), user_id, source.
 * @return void
 */
function mankai_portal_activity_on_session_rescheduled( $session_id, $before, $after, $context = array() ) {
	$session_id = absint( $session_id );
	$by_client  = is_array( $context ) && 'client' === ( $context['actor'] ?? '' );
	mankai_portal_activity_log_dispatch(
		'session_rescheduled',
		__( 'Session rescheduled', 'mankai-crm' ),
		0,
		$session_id,
		'',
		array(
			'schedule_before' => is_scalar( $before ) ? (string) $before : wp_json_encode( $before ),
			'schedule_after'  => is_scalar( $after ) ? (string) $after : wp_json_encode( $after ),
		),
		$by_client ? mankai_portal_activity_actor_args( absint( $context['user_id'] ?? 0 ), true ) : array()
	);
}

/**
 * A client booked a session.
 *
 * @param int   $session_id Session post ID.
 * @param int   $user_id    Client user ID.
 * @param array $values     Booking answers. Not kept.
 * @return void
 */
function mankai_portal_activity_on_booking_submitted( $session_id, $user_id, $values ) {
	unset( $values );
	mankai_portal_activity_log_dispatch(
		'booking_submitted',
		__( 'Booking submitted', 'mankai-crm' ),
		0,
		absint( $session_id ),
		'',
		array( 'user_id' => absint( $user_id ) ),
		mankai_portal_activity_actor_args( $user_id, true )
	);
}

/**
 * The client a quote is for.
 *
 * @param int $quote_id Quote post ID.
 * @return int User ID, or 0.
 */
function mankai_portal_activity_quote_client( $quote_id ) {
	return absint( get_post_meta( absint( $quote_id ), 'mankai_client_user_id', true ) );
}

/**
 * A quote was sent.
 *
 * @param int $quote_id Quote post ID.
 * @return void
 */
function mankai_portal_activity_on_quote_sent( $quote_id ) {
	$quote_id = absint( $quote_id );
	$mode     = (string) get_post_meta( $quote_id, 'mankai_quote_mode', true );
	mankai_portal_activity_log_dispatch(
		'quote_sent',
		__( 'Quote sent', 'mankai-crm' ),
		0,
		0,
		'',
		array(
			'quote_id' => $quote_id,
			'mode'     => sanitize_key( $mode ),
		)
	);
}

/**
 * A quote was accepted.
 *
 * @param int $quote_id  Quote post ID.
 * @param int $entity_id Session made from it.
 * @return void
 */
function mankai_portal_activity_on_quote_approved( $quote_id, $entity_id ) {
	list( $pid, $sid ) = mankai_portal_activity_scope_from_entity( $entity_id );
	mankai_portal_activity_log_dispatch(
		'quote_approved',
		__( 'Quote approved', 'mankai-crm' ),
		$pid,
		$sid,
		'',
		array(
			'quote_id'  => absint( $quote_id ),
			'entity_id' => absint( $entity_id ),
		),
		mankai_portal_activity_actor_args( mankai_portal_activity_quote_client( $quote_id ), true )
	);
}

/**
 * The client asked for changes to a quote.
 *
 * @param int    $quote_id Quote post ID.
 * @param string $message  What they asked for.
 * @return void
 */
function mankai_portal_activity_on_quote_changes_requested( $quote_id, $message ) {
	mankai_portal_activity_log_dispatch(
		'quote_changes_requested',
		__( 'Quote changes requested', 'mankai-crm' ),
		0,
		0,
		wp_strip_all_tags( (string) $message ),
		array(
			'quote_id' => absint( $quote_id ),
		),
		mankai_portal_activity_actor_args( mankai_portal_activity_quote_client( $quote_id ), true )
	);
}

/**
 * A quote was declined.
 *
 * @param int    $quote_id Quote post ID.
 * @param string $reason   Why, when given.
 * @return void
 */
function mankai_portal_activity_on_quote_declined( $quote_id, $reason ) {
	mankai_portal_activity_log_dispatch(
		'quote_declined',
		__( 'Quote declined', 'mankai-crm' ),
		0,
		0,
		wp_strip_all_tags( (string) $reason ),
		array( 'quote_id' => absint( $quote_id ) ),
		mankai_portal_activity_actor_args( mankai_portal_activity_quote_client( $quote_id ), true )
	);
}

/**
 * A lead was created.
 *
 * @param int   $lead_id Lead post ID.
 * @param array $data    Lead fields.
 * @return void
 */
function mankai_portal_activity_on_lead_created( $lead_id, $data ) {
	// A form's own row (inquiry, contact form) is the headline for the lead it makes.
	$from_form = is_array( $data ) && ! empty( $data['intake_form_id'] );
	mankai_portal_activity_log_dispatch(
		'lead_created',
		__( 'Lead submitted', 'mankai-crm' ),
		0,
		0,
		'',
		array_filter(
			array(
				'lead_id' => absint( $lead_id ),
				'via'     => $from_form ? 'form' : '',
			)
		),
		$from_form ? mankai_portal_activity_actor_args( is_array( $data ) ? absint( $data['client_user_id'] ?? 0 ) : 0, true ) : array()
	);
}

/**
 * A lead became a session.
 *
 * @param int $lead_id    Lead post ID.
 * @param int $session_id Session made from it.
 * @return void
 */
function mankai_portal_activity_on_lead_converted( $lead_id, $session_id ) {
	list( $pid, $sid ) = mankai_portal_activity_scope_from_entity( $session_id );
	mankai_portal_activity_log_dispatch(
		'lead_converted',
		__( 'Lead converted to a session', 'mankai-crm' ),
		$pid,
		$sid,
		'',
		array(
			'lead_id' => absint( $lead_id ),
		)
	);
}

/**
 * An inquiry form was sent in.
 *
 * @param int   $lead_id Lead post ID.
 * @param int   $user_id Client user ID, or 0.
 * @param array $values  Answers. Not kept.
 * @return void
 */
function mankai_portal_activity_on_intake_submitted( $lead_id, $user_id, $values ) {
	unset( $values );
	mankai_portal_activity_log_dispatch(
		'intake_submitted',
		__( 'Intake form submitted', 'mankai-crm' ),
		0,
		0,
		'',
		array(
			'lead_id' => absint( $lead_id ),
			'user_id' => absint( $user_id ),
		),
		mankai_portal_activity_actor_args( $user_id, true )
	);
}

/**
 * The contact form was sent in. The address is not kept: the lead has it.
 *
 * @param int    $lead_id   Lead post ID.
 * @param string $email     The visitor's address. Not kept.
 * @param array  $fields    Answers. Not kept.
 * @param string $form_mode Form mode.
 * @return void
 */
function mankai_portal_activity_on_contact_form_submitted( $lead_id, $email, $fields, $form_mode ) {
	unset( $email, $fields );
	mankai_portal_activity_log_dispatch(
		'contact_form_submitted',
		__( 'Contact form submitted', 'mankai-crm' ),
		0,
		0,
		'',
		array(
			'lead_id'   => absint( $lead_id ),
			'form_mode' => sanitize_key( (string) $form_mode ),
		),
		mankai_portal_activity_actor_args( absint( get_post_meta( absint( $lead_id ), 'mankai_client_user_id', true ) ), true )
	);
}

/**
 * A lead's appointment was set and its confirmation attempted.
 *
 * @param int   $lead_id       Lead post ID.
 * @param array $email_context Email context. Not kept.
 * @return void
 */
function mankai_portal_activity_on_lead_appointment_scheduled( $lead_id, $email_context ) {
	unset( $email_context );
	mankai_portal_activity_log_dispatch(
		'lead_appointment_scheduled',
		__( 'Lead appointment scheduled', 'mankai-crm' ),
		0,
		0,
		'',
		array(
			'lead_id' => absint( $lead_id ),
		)
	);
}

/**
 * A gallery was created.
 *
 * @param int   $post_id Gallery post ID.
 * @param array $data    Gallery fields.
 * @return void
 */
function mankai_portal_activity_on_gallery_created( $post_id, $data ) {
	$session_id = isset( $data['session_id'] ) ? absint( $data['session_id'] ) : 0;
	mankai_portal_activity_log_dispatch(
		'gallery_created',
		__( 'Gallery created', 'mankai-crm' ),
		0,
		$session_id,
		'',
		array(
			'gallery_id' => absint( $post_id ),
		)
	);
}

/**
 * A gallery was published for picking.
 *
 * @param int $gallery_id Gallery post ID.
 * @return void
 */
function mankai_portal_activity_on_gallery_published( $gallery_id ) {
	$session_id = (int) get_post_meta( $gallery_id, 'mankai_session_id', true );
	mankai_portal_activity_log_dispatch(
		'gallery_published',
		__( 'Gallery published', 'mankai-crm' ),
		0,
		$session_id,
		'',
		array( 'gallery_id' => absint( $gallery_id ) ) + ( function_exists( 'mankai_gallery_send_note_activity_meta' ) ? mankai_gallery_send_note_activity_meta( $gallery_id, 'gallery_proofs_ready' ) : array() ) // Whether the email carried the photographer's note.
	);
}

/**
 * A gallery was delivered.
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $session_id Its session.
 * @param int $user_id    Its client.
 * @return void
 */
function mankai_portal_activity_on_gallery_delivered( $gallery_id, $session_id, $user_id ) {
	$session_id = absint( $session_id );
	if ( ! $session_id ) {
		$session_id = (int) get_post_meta( $gallery_id, 'mankai_session_id', true );
	}
	mankai_portal_activity_log_dispatch(
		'gallery_delivered',
		__( 'Gallery delivered', 'mankai-crm' ),
		0,
		$session_id,
		'',
		array(
			'gallery_id' => absint( $gallery_id ),
			'user_id'    => absint( $user_id ),
		) + ( function_exists( 'mankai_gallery_send_note_activity_meta' ) ? mankai_gallery_send_note_activity_meta( $gallery_id, 'gallery_delivered' ) : array() ) // Whether the email carried the photographer's note.
	);
}

/**
 * The client sent in their photo picks.
 *
 * @param int $gallery_id Gallery post ID.
 * @param int $user_id    Who submitted them.
 * @return void
 */
function mankai_portal_activity_on_gallery_selections_submitted( $gallery_id, $user_id ) {
	$session_id = (int) get_post_meta( $gallery_id, 'mankai_session_id', true );
	mankai_portal_activity_log_dispatch(
		'gallery_selections_submitted',
		__( 'Gallery selections submitted', 'mankai-crm' ),
		0,
		$session_id,
		'',
		array(
			'gallery_id' => absint( $gallery_id ),
			'user_id'    => absint( $user_id ),
		),
		mankai_portal_activity_actor_args( $user_id, true )
	);
}

/**
 * A print order was placed.
 *
 * @param int   $payment_id  Payment post ID (the order).
 * @param int   $gallery_id  Gallery ordered from.
 * @param int   $user_id     Client user ID.
 * @param array $order_items Order lines. Only their count is kept.
 * @return void
 */
function mankai_portal_activity_on_print_order_placed( $payment_id, $gallery_id, $user_id, $order_items ) {
	$session_id = (int) get_post_meta( $gallery_id, 'mankai_session_id', true );
	mankai_portal_activity_log_dispatch(
		'print_order_placed',
		__( 'Print order placed', 'mankai-crm' ),
		0,
		$session_id,
		'',
		array(
			'payment_id' => absint( $payment_id ),
			'gallery_id' => absint( $gallery_id ),
			'user_id'    => absint( $user_id ),
			'items'      => is_array( $order_items ) ? count( $order_items ) : 0,
		),
		mankai_portal_activity_actor_args( $user_id, true )
	);
}

/**
 * Newest project/session context tagged on a conversation's messages.
 *
 * Audit B5-18: conversation_started and conversation_status_changed dispatched
 * with project_id 0 and session_id 0, and mankai_portal_activity_log_query() only
 * ever filters on a POSITIVE id, so those rows were structurally unreachable -
 * written on every conversation and readable only in SQL. The sibling hook
 * mankai_portal_activity_on_conversation_message_received() already resolves the
 * same columns from the message row; this does it per conversation so the rows
 * land on the session feed that renders them today.
 *
 * The conversations table itself has no ctx columns - only messages do - so a
 * conversation with no messages yet still resolves to 0/0 and behaves exactly
 * as before.
 *
 * @param int $conversation_id Conversation ID.
 * @return array{0:int,1:int} [ project_id, session_id ]
 */
function mankai_portal_activity_conversation_context( $conversation_id ) {
	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_messages_table' ) ) {
		return array( 0, 0 );
	}
	if ( function_exists( 'mankai_conv_schema_ready' ) && ! mankai_conv_schema_ready() ) {
		return array( 0, 0 );
	}

	global $wpdb;
	$table = mankai_conv_messages_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$row = $wpdb->get_row(
		$wpdb->prepare(
			'SELECT ctx_project_id, ctx_session_id FROM %i WHERE conversation_id = %d AND ( ctx_project_id > 0 OR ctx_session_id > 0 ) ORDER BY id DESC LIMIT 1',
			$table,
			$conversation_id
		),
		ARRAY_A
	);
	if ( ! is_array( $row ) ) {
		return array( 0, 0 );
	}
	return array( absint( $row['ctx_project_id'] ?? 0 ), absint( $row['ctx_session_id'] ?? 0 ) );
}

/**
 * A conversation started.
 *
 * @param int                 $conversation_id Conversation ID.
 * @param array<string,mixed> $args            Creation args from mankai_conv_create().
 * @return void
 */
function mankai_portal_activity_on_conversation_started( $conversation_id, $args ) {
	unset( $args );
	list( $project_id, $session_id ) = mankai_portal_activity_conversation_context( $conversation_id );
	mankai_portal_activity_log_dispatch(
		'conversation_started',
		__( 'Conversation started', 'mankai-crm' ),
		$project_id,
		$session_id,
		'',
		array( 'conversation_id' => absint( $conversation_id ) )
	);
}

/**
 * What the log needs to know about one message, never its text: its kind, where it was sent
 * from, who wrote it, and whether it is the first from that side after a quiet half hour.
 *
 * @param int $message_id Message ID.
 * @return array<string,mixed> kind, project_id, session_id, author (client|staff|system),
 *                             author_user_id, burst (1 when the same side wrote in the half
 *                             hour before). Empty when the message is gone.
 */
function mankai_portal_activity_message_facts( $message_id ) {
	global $wpdb;
	if ( ! function_exists( 'mankai_conv_messages_table' ) ) {
		return array();
	}
	$table = mankai_conv_messages_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT conversation_id, kind, author_type, author_user_id, ctx_project_id, ctx_session_id, created_at FROM %i WHERE id = %d', $table, absint( $message_id ) ), ARRAY_A );
	if ( ! is_array( $row ) ) {
		return array();
	}

	$author_type = sanitize_key( (string) ( $row['author_type'] ?? '' ) );
	$author      = 'client' === $author_type ? 'client' : ( 'staff' === $author_type ? 'staff' : 'system' );
	$sent        = strtotime( (string) ( $row['created_at'] ?? '' ) . ' UTC' );
	$burst       = 0;
	// Message times are UTC. With no time (or no author kept) there is no gap to measure.
	if ( $sent && '' !== $author_type && 'system' !== $author ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$earlier = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM %i WHERE conversation_id = %d AND author_type = %s AND id < %d AND created_at > %s AND kind NOT IN ( 'action_card', 'nudge', 'event', 'note' ) LIMIT 1",
				$table,
				absint( $row['conversation_id'] ?? 0 ),
				$author_type,
				absint( $message_id ),
				gmdate( 'Y-m-d H:i:s', $sent - 30 * 60 )
			)
		);
		$burst   = $earlier ? 1 : 0;
	}

	return array(
		'kind'           => sanitize_key( (string) ( $row['kind'] ?? '' ) ),
		'project_id'     => absint( $row['ctx_project_id'] ?? 0 ),
		'session_id'     => absint( $row['ctx_session_id'] ?? 0 ),
		'author'         => '' === $author_type ? '' : $author,
		'author_user_id' => absint( $row['author_user_id'] ?? 0 ),
		'burst'          => $burst,
	);
}

/**
 * A message was posted in a conversation. Its text is never kept.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $message_id      Message ID.
 * @param int $seq             Allocated sequence number.
 * @return void
 */
function mankai_portal_activity_on_conversation_message_received( $conversation_id, $message_id, $seq ) {
	$facts = mankai_portal_activity_message_facts( $message_id );
	$kind  = (string) ( $facts['kind'] ?? '' );

	/*
	 * A task card (and its reminders) and a system event already get their own
	 * specific Activity row - see features/conversations/session-activity.php
	 * and this file's other dispatchers. Logging the generic line here too for
	 * the same message would duplicate every task sent, reminder and card
	 * completion.
	 */
	if ( in_array( $kind, array( 'action_card', 'nudge', 'event' ), true ) ) {
		return;
	}

	// The message itself says who wrote it, whoever the request ran as: a reply sent by email runs
	// as nobody, and a visitor with no account is still the client.
	$author = (string) ( $facts['author'] ?? '' );
	$actors = array(
		'client' => 'client',
		'staff'  => 'user',
		'system' => 'system',
	);
	$extra  = isset( $actors[ $author ] ) ? array(
		'actor_type'    => $actors[ $author ],
		'actor_user_id' => absint( $facts['author_user_id'] ?? 0 ),
	) : array();

	mankai_portal_activity_log_dispatch(
		'conversation_message_received',
		__( 'Conversation message received', 'mankai-crm' ),
		absint( $facts['project_id'] ?? 0 ),
		absint( $facts['session_id'] ?? 0 ),
		'',
		array_filter(
			array(
				'conversation_id' => absint( $conversation_id ),
				'message_id'      => absint( $message_id ),
				'seq'             => absint( $seq ),
				'author'          => $author,
				'burst'           => absint( $facts['burst'] ?? 0 ),
				'note'            => 'note' === $kind ? 1 : 0,
			)
		),
		$extra
	);
}

/**
 * A conversation was closed, reopened or archived.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $status          New status.
 * @param string $previous        Previous status.
 * @return void
 */
function mankai_portal_activity_on_conversation_status_changed( $conversation_id, $status, $previous ) {
	// Audit B5-18: see mankai_portal_activity_conversation_context().
	list( $conv_project_id, $conv_session_id ) = mankai_portal_activity_conversation_context( $conversation_id );
	$meta                                      = array(
		'conversation_id' => absint( $conversation_id ),
		'status'          => sanitize_key( (string) $status ),
		'previous'        => sanitize_key( (string) $previous ),
	);
	mankai_portal_activity_log_dispatch( 'conversation_status_changed', mankai_portal_activity_stored_title( 'conversation_status_changed', $meta ), $conv_project_id, $conv_session_id, '', $meta );
}

/**
 * A questionnaire was filled in.
 *
 * @param int $entity_id Session it is on.
 * @param int $user_id   Who filled it in.
 * @return void
 */
function mankai_portal_activity_on_questionnaire_completed( $entity_id, $user_id ) {
	$entity_id         = absint( $entity_id );
	list( $pid, $sid ) = mankai_portal_activity_scope_from_entity( $entity_id );
	mankai_portal_activity_log_dispatch(
		'questionnaire_completed',
		__( 'Questionnaire completed', 'mankai-crm' ),
		$pid,
		$sid,
		'',
		array( 'user_id' => absint( $user_id ) ),
		mankai_portal_activity_actor_args( $user_id, true )
	);
}

/**
 * An appointment invoice's lines were saved. Only their count is kept.
 *
 * @param int   $post_id Post the lines are on.
 * @param array $rows    The lines.
 * @return void
 */
function mankai_portal_activity_on_invoice_line_items_saved( $post_id, $rows ) {
	mankai_portal_activity_log_dispatch(
		'invoice_line_items_saved',
		__( 'Invoice line items saved', 'mankai-crm' ),
		0,
		0,
		'',
		array(
			'post_id' => absint( $post_id ),
			'lines'   => is_array( $rows ) ? count( $rows ) : 0,
		)
	);
}

/**
 * An invoice account was opened for a lead's appointment.
 *
 * @param int   $invoice_id Invoice post ID.
 * @param int   $lead_id    Lead post ID.
 * @param array $extra      Creation args. Not kept.
 * @return void
 */
function mankai_portal_activity_on_appointment_invoice_account_created( $invoice_id, $lead_id, $extra ) {
	unset( $extra );
	mankai_portal_activity_log_dispatch(
		'appointment_invoice_account_created',
		__( 'Appointment invoice account created', 'mankai-crm' ),
		0,
		0,
		'',
		array(
			'invoice_id' => absint( $invoice_id ),
			'lead_id'    => absint( $lead_id ),
		)
	);
}

/**
 * Register handlers.
 */
function mankai_portal_activity_log_register_hooks() {
	add_action( 'mankai_portal_payment_recorded', 'mankai_portal_activity_on_payment_recorded', 30, 3 );
	add_action( 'mankai_portal_refund_recorded', 'mankai_portal_activity_on_refund_recorded', 30, 4 );
	add_action( 'mankai_portal_document_sent', 'mankai_portal_activity_on_document_sent', 30, 2 );
	add_action( 'mankai_portal_document_signed', 'mankai_portal_activity_on_document_signed', 30, 3 );
	add_action( 'mankai_portal_milestone_invoice_created', 'mankai_portal_activity_on_milestone_invoice_created', 30, 4 );
	add_action( 'mankai_portal_session_created', 'mankai_portal_activity_on_session_created', 30, 2 );
	add_action( 'mankai_portal_session_status_changed', 'mankai_portal_activity_on_session_status_changed', 30, 2 );
	add_action( 'mankai_portal_session_rescheduled', 'mankai_portal_activity_on_session_rescheduled', 30, 4 );
	add_action( 'mankai_portal_booking_submitted', 'mankai_portal_activity_on_booking_submitted', 30, 3 );
	add_action( 'mankai_quote_sent', 'mankai_portal_activity_on_quote_sent', 30, 1 );
	add_action( 'mankai_quote_approved', 'mankai_portal_activity_on_quote_approved', 30, 2 );
	add_action( 'mankai_quote_changes_requested', 'mankai_portal_activity_on_quote_changes_requested', 30, 2 );
	add_action( 'mankai_quote_declined', 'mankai_portal_activity_on_quote_declined', 30, 2 );
	add_action( 'mankai_portal_lead_created', 'mankai_portal_activity_on_lead_created', 30, 2 );
	add_action( 'mankai_portal_lead_converted', 'mankai_portal_activity_on_lead_converted', 30, 2 );
	add_action( 'mankai_portal_intake_submitted', 'mankai_portal_activity_on_intake_submitted', 30, 3 );
	add_action( 'mankai_portal_contact_form_submitted', 'mankai_portal_activity_on_contact_form_submitted', 30, 4 );
	add_action( 'mankai_portal_lead_appointment_scheduled', 'mankai_portal_activity_on_lead_appointment_scheduled', 30, 2 );
	add_action( 'mankai_portal_gallery_created', 'mankai_portal_activity_on_gallery_created', 30, 2 );
	add_action( 'mankai_portal_gallery_published', 'mankai_portal_activity_on_gallery_published', 30, 1 );
	add_action( 'mankai_portal_gallery_delivered', 'mankai_portal_activity_on_gallery_delivered', 30, 3 );
	add_action( 'mankai_portal_gallery_selections_submitted', 'mankai_portal_activity_on_gallery_selections_submitted', 30, 2 );
	add_action( 'mankai_portal_print_order_placed', 'mankai_portal_activity_on_print_order_placed', 30, 4 );
	add_action( 'mankai_conversation_started', 'mankai_portal_activity_on_conversation_started', 30, 2 );
	add_action( 'mankai_conversation_message_received', 'mankai_portal_activity_on_conversation_message_received', 30, 3 );
	add_action( 'mankai_conversation_status_changed', 'mankai_portal_activity_on_conversation_status_changed', 30, 3 );
	add_action( 'mankai_portal_questionnaire_completed', 'mankai_portal_activity_on_questionnaire_completed', 30, 2 );
	add_action( 'mankai_portal_invoice_line_items_saved', 'mankai_portal_activity_on_invoice_line_items_saved', 30, 2 );
	add_action( 'mankai_portal_appointment_invoice_account_created', 'mankai_portal_activity_on_appointment_invoice_account_created', 30, 3 );
}

add_action( 'plugins_loaded', 'mankai_portal_activity_log_register_hooks', 20 );
