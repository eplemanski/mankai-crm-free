<?php
/**
 * The sentences activity rows read as, one function per kind. Each takes the row's context
 * (activity-lines.php) and returns a format and what fills it, or null to fall back to the
 * row's stored headline.
 *
 * In every format the person in bold is who did it ("by") unless said otherwise. "with",
 * "for" and "to" a client are only added when someone else did it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The sentence for one row.
 *
 * @param array<string,mixed> $c Line context from mankai_portal_activity_line_context().
 * @return array{fmt:string,args:string[],person:string,bold:int}|null
 */
function mankai_portal_activity_sentence( array $c ) {
	$info  = mankai_portal_activity_type_info( $c['type'] );
	$kinds = array(
		'booking'   => 'mankai_portal_activity_sentence_booking',
		'money'     => 'mankai_portal_activity_sentence_money',
		'paperwork' => 'mankai_portal_activity_sentence_paperwork',
		'gallery'   => 'mankai_portal_activity_sentence_gallery',
		'message'   => 'mankai_portal_activity_sentence_message',
	);
	if ( ! $info['known'] ) {
		return null;
	}
	// Someone other than the client did it, and the client is known: sentences then name both.
	$c['with']  = $c['has_client'] && 'client' !== $c['by_kind'];
	$c['staff'] = 'staff' === $c['by_kind'];
	$said = isset( $kinds[ $info['kind'] ] ) ? call_user_func( $kinds[ $info['kind'] ], $c ) : mankai_portal_activity_sentence_people( $c );
	return is_array( $said ) ? $said : mankai_portal_activity_sentence_more( $c );
}

/**
 * Bookings, sessions and appointments.
 *
 * @param array<string,mixed> $c Line context.
 * @return array<string,mixed>|null
 */
function mankai_portal_activity_sentence_booking( array $c ) {
	$by     = $c['by'];
	$client = $c['client'];
	$status = sanitize_key( (string) ( $c['meta']['status'] ?? '' ) );
	switch ( $c['type'] ) {
		case 'booking_submitted':
			/* translators: 1: who booked, 2: the session, e.g. "a Family session for Oct 24", 3: client name */
			return $c['with'] ? mankai_portal_activity_said( __( '%1$s booked %2$s with %3$s', 'mankai-crm' ), array( $by, $c['a_session'], $client ) )
				/* translators: 1: client name, 2: the session, e.g. "a Family session for Oct 24" */
				: mankai_portal_activity_said( __( '%1$s booked %2$s', 'mankai-crm' ), array( $by, $c['a_session'] ) );
		case 'session_created':
			if ( ! $c['staff'] ) {
				return mankai_portal_activity_said( mankai_portal_activity_stored_title( 'session_created', $c['meta'] ), array(), '' );
			}
			/* translators: 1: staff name, 2: the session, e.g. "a Family session for Oct 24", 3: client name */
			return $c['with'] ? mankai_portal_activity_said( __( '%1$s added %2$s with %3$s', 'mankai-crm' ), array( $by, $c['a_session'], $client ) )
				/* translators: 1: staff name, 2: the session, e.g. "a Family session for Oct 24" */
				: mankai_portal_activity_said( __( '%1$s added %2$s', 'mankai-crm' ), array( $by, $c['a_session'] ) );
		case 'session_status_changed':
			return mankai_portal_activity_sentence_session_status( $c, $status );
		case 'session_rescheduled':
			return mankai_portal_activity_sentence_moved( $c );
		case 'session_details_edited':
			/* translators: 1: staff name, 2: the session, e.g. "the Family session on Oct 24", 3: client name */
			return $c['with'] ? mankai_portal_activity_said( __( '%1$s edited the details of %2$s with %3$s', 'mankai-crm' ), array( $by, $c['the_session'], $client ) )
				/* translators: 1: staff name, 2: the session, e.g. "the Family session on Oct 24" */
				: mankai_portal_activity_said( __( '%1$s edited the details of %2$s', 'mankai-crm' ), array( $by, $c['the_session'] ) );
	}
	return mankai_portal_activity_sentence_appointment( $c, $status );
}

/**
 * A session's status changed.
 *
 * @param array<string,mixed> $c      Line context.
 * @param string              $status New status slug.
 * @return array<string,mixed>
 */
function mankai_portal_activity_sentence_session_status( array $c, $status ) {
	$by      = $c['by'];
	$session = $c['the_session'];
	if ( in_array( $status, array( 'cancelled', 'canceled' ), true ) ) {
		/* translators: 1: who cancelled, 2: the session, e.g. "the Family session on Oct 24", 3: client name */
		return $c['with'] ? mankai_portal_activity_said( __( '%1$s cancelled %2$s with %3$s', 'mankai-crm' ), array( $by, $session, $c['client'] ) )
			/* translators: 1: who cancelled, 2: the session, e.g. "the Family session on Oct 24" */
			: mankai_portal_activity_said( __( '%1$s cancelled %2$s', 'mankai-crm' ), array( $by, $session ) );
	}
	if ( 'no_show' === $status ) {
		/* translators: 1: who marked it, 2: the session, e.g. "the Family session on Oct 24", 3: client name */
		return $c['with'] ? mankai_portal_activity_said( __( '%1$s marked %2$s with %3$s as a no-show', 'mankai-crm' ), array( $by, $session, $c['client'] ) )
			/* translators: 1: who marked it, 2: the session, e.g. "the Family session on Oct 24" */
			: mankai_portal_activity_said( __( '%1$s marked %2$s as a no-show', 'mankai-crm' ), array( $by, $session ) );
	}
	$label = function_exists( 'mankai_get_session_status_label' ) ? (string) mankai_get_session_status_label( $status ) : ucwords( str_replace( '_', ' ', $status ) );
	/* translators: 1: who marked it, 2: the session, e.g. "the Family session on Oct 24", 3: status, e.g. "Delivered", 4: client name */
	return $c['with'] ? mankai_portal_activity_said( __( '%1$s marked %2$s with %4$s as %3$s', 'mankai-crm' ), array( $by, $session, $label, $c['client'] ) )
		/* translators: 1: who marked it, 2: the session, e.g. "the Family session on Oct 24", 3: status, e.g. "Delivered" */
		: mankai_portal_activity_said( __( '%1$s marked %2$s as %3$s', 'mankai-crm' ), array( $by, $session, $label ) );
}

/**
 * A session moved to another day or time.
 *
 * @param array<string,mixed> $c Line context.
 * @return array<string,mixed>
 */
function mankai_portal_activity_sentence_moved( array $c ) {
	$after = $c['meta']['schedule_after'] ?? array();
	$after = is_string( $after ) ? json_decode( $after, true ) : $after;
	$when  = is_array( $after ) ? mankai_portal_activity_short_date( (string) ( $after['session_date'] ?? '' ), (string) ( $after['session_time'] ?? '' ) ) : '';
	// Its date is what changed, so the session is named by its type alone.
	$session = mankai_portal_activity_session_phrase( (int) $c['session_id'], true, false );
	if ( '' === $when ) {
		/* translators: 1: who moved it, 2: the session, e.g. "the Family session", 3: client name */
		return $c['with'] ? mankai_portal_activity_said( __( '%1$s rescheduled %2$s with %3$s', 'mankai-crm' ), array( $c['by'], $session, $c['client'] ) )
			/* translators: 1: who moved it, 2: the session, e.g. "the Family session" */
			: mankai_portal_activity_said( __( '%1$s rescheduled %2$s', 'mankai-crm' ), array( $c['by'], $session ) );
	}
	/* translators: 1: who moved it, 2: the session, e.g. "the Family session", 3: new day and time, e.g. "Oct 14 at 10:00 am", 4: client name */
	return $c['with'] ? mankai_portal_activity_said( __( '%1$s moved %2$s with %4$s to %3$s', 'mankai-crm' ), array( $c['by'], $session, $when, $c['client'] ) )
		/* translators: 1: who moved it, 2: the session, e.g. "the Family session", 3: new day and time, e.g. "Oct 14 at 10:00 am" */
		: mankai_portal_activity_said( __( '%1$s moved %2$s to %3$s', 'mankai-crm' ), array( $c['by'], $session, $when ) );
}

/**
 * A lead's appointment: booked, scheduled, moved, cancelled or marked.
 *
 * @param array<string,mixed> $c      Line context.
 * @param string              $status New appointment status, for a status change.
 * @return array<string,mixed>|null
 */
function mankai_portal_activity_sentence_appointment( array $c, $status ) {
	$by   = $c['by'];
	$lead = 'lead' === $c['object_type'] ? (int) $c['object_id'] : 0;
	$when = $lead ? mankai_portal_activity_short_date( (string) get_post_meta( $lead, 'mankai_appointment_date', true ), (string) get_post_meta( $lead, 'mankai_appointment_time', true ) ) : '';
	$who  = $c['has_client'] ? $c['client'] : __( 'a lead', 'mankai-crm' );
	if ( 'appointment_booked' === $c['type'] ) {
		/* translators: 1: client name, 2: day and time, e.g. "Oct 14 at 10:00 am" */
		return '' !== $when ? mankai_portal_activity_said( __( '%1$s booked an appointment for %2$s', 'mankai-crm' ), array( $by, $when ) )
			/* translators: %s: client name */
			: mankai_portal_activity_said( __( '%s booked an appointment', 'mankai-crm' ), array( $by ) );
	}
	if ( 'lead_appointment_scheduled' === $c['type'] ) {
		if ( ! $c['staff'] ) {
			/* translators: 1: client name, 2: day and time, e.g. "Oct 14 at 10:00 am" */
			return '' !== $when ? mankai_portal_activity_said( __( 'An appointment with %1$s was scheduled for %2$s', 'mankai-crm' ), array( $who, $when ), 'client' )
				/* translators: %s: client name */
				: mankai_portal_activity_said( __( 'An appointment with %s was scheduled', 'mankai-crm' ), array( $who ), 'client' );
		}
		/* translators: 1: staff name, 2: client name, 3: day and time, e.g. "Oct 14 at 10:00 am" */
		return '' !== $when ? mankai_portal_activity_said( __( '%1$s scheduled an appointment with %2$s for %3$s', 'mankai-crm' ), array( $by, $who, $when ) )
			/* translators: 1: staff name, 2: client name */
			: mankai_portal_activity_said( __( '%1$s scheduled an appointment with %2$s', 'mankai-crm' ), array( $by, $who ) );
	}
	if ( 'appointment_status_changed' !== $c['type'] ) {
		return null;
	}
	if ( in_array( $status, array( 'cancelled', 'canceled' ), true ) ) {
		/* translators: 1: who cancelled, 2: client name */
		return mankai_portal_activity_said( __( '%1$s cancelled the appointment with %2$s', 'mankai-crm' ), array( $by, $who ) );
	}
	if ( 'rescheduled' === $status && '' !== $when ) {
		/* translators: 1: who moved it, 2: client name, 3: new day and time, e.g. "Oct 14 at 10:00 am" */
		return mankai_portal_activity_said( __( '%1$s moved the appointment with %2$s to %3$s', 'mankai-crm' ), array( $by, $who, $when ) );
	}
	$label = function_exists( 'mankai_get_appointment_status_label' ) ? (string) mankai_get_appointment_status_label( $status ) : ucwords( str_replace( '_', ' ', $status ) );
	/* translators: 1: who marked it, 2: client name, 3: status, e.g. "Completed" */
	return mankai_portal_activity_said( __( '%1$s marked the appointment with %2$s as %3$s', 'mankai-crm' ), array( $by, $who, $label ) );
}

/**
 * Money: payments, tips, refunds, late payments, invoices, coupons, gift cards, print orders.
 * Amounts are '' for a viewer who may not see them, and the sentence then leaves them out.
 *
 * @param array<string,mixed> $c Line context.
 * @return array<string,mixed>|null
 */
function mankai_portal_activity_sentence_money( array $c ) {
	$by     = $c['by'];
	$client = $c['client'];
	$amount = mankai_portal_activity_line_money( $c, $c['meta']['amount'] ?? 0, (string) ( $c['meta']['currency'] ?? '' ) );
	switch ( $c['type'] ) {
		case 'payment_received':
			return mankai_portal_activity_sentence_payment( $c, $amount );
		case 'tip_payment_received':
			/* translators: 1: client name, 2: amount, e.g. "$25.00" */
			return '' !== $amount ? mankai_portal_activity_said( __( '%1$s left a %2$s tip', 'mankai-crm' ), array( $by, $amount ) )
				/* translators: %s: client name */
				: mankai_portal_activity_said( __( '%s left a tip', 'mankai-crm' ), array( $by ) );
		case 'refund_recorded':
			return mankai_portal_activity_sentence_refund( $c, $amount );
		case 'invoice_overdue':
			return mankai_portal_activity_sentence_overdue( $c );
		case 'invoice_created':
		case 'invoice_updated':
		case 'invoice_draft_created':
		case 'invoice_draft_updated':
			return mankai_portal_activity_sentence_invoice( $c );
		case 'coupon_redeemed':
			// The coupon is the client's whoever keyed it in.
			$mine = $c['has_client'] && 'client' !== $c['by_kind'];
			$code = sanitize_text_field( (string) ( $c['meta']['coupon_code'] ?? '' ) );
			$off  = rtrim( rtrim( number_format( (float) ( $c['meta']['discount_pct'] ?? 0 ), 2, '.', '' ), '0' ), '.' );
			/* translators: 1: client name, 2: coupon code, 3: percent off, e.g. "20" */
			return '' === $code ? null : mankai_portal_activity_said( __( '%1$s used the coupon %2$s (%3$s%% off)', 'mankai-crm' ), array( $mine ? $client : $by, $code, $off ), $mine ? 'client' : 'by' );
		case 'gift_card_redeemed':
			/* translators: 1: client name, 2: amount, e.g. "$50.00" */
			return '' !== $amount ? mankai_portal_activity_said( __( '%1$s paid %2$s with a gift card', 'mankai-crm' ), array( $by, $amount ) )
				/* translators: %s: client name */
				: mankai_portal_activity_said( __( '%s paid with a gift card', 'mankai-crm' ), array( $by ) );
		case 'print_order_placed':
			$gallery = mankai_portal_activity_post_title( absint( $c['meta']['gallery_id'] ?? 0 ) );
			/* translators: 1: client name, 2: gallery title */
			return '' !== $gallery ? mankai_portal_activity_said( __( '%1$s ordered prints from %2$s', 'mankai-crm' ), array( $by, $gallery ) )
				/* translators: %s: client name */
				: mankai_portal_activity_said( __( '%s placed a print order', 'mankai-crm' ), array( $by ) );
	}
	return null;
}

/**
 * A payment was received or recorded.
 *
 * @param array<string,mixed> $c      Line context.
 * @param string              $amount Amount as text, or '' when it may not show.
 * @return array<string,mixed>
 */
function mankai_portal_activity_sentence_payment( array $c, $amount ) {
	$by = $c['by'];
	if ( $c['staff'] ) {
		if ( '' !== $amount ) {
			/* translators: 1: staff name, 2: amount, e.g. "$250.00", 3: client name */
			return $c['with'] ? mankai_portal_activity_said( __( '%1$s recorded a %2$s payment from %3$s', 'mankai-crm' ), array( $by, $amount, $c['client'] ) )
				/* translators: 1: staff name, 2: amount, e.g. "$250.00" */
				: mankai_portal_activity_said( __( '%1$s recorded a %2$s payment', 'mankai-crm' ), array( $by, $amount ) );
		}
		/* translators: 1: staff name, 2: client name */
		return $c['with'] ? mankai_portal_activity_said( __( '%1$s recorded a payment from %2$s', 'mankai-crm' ), array( $by, $c['client'] ) )
			/* translators: %s: staff name */
			: mankai_portal_activity_said( __( '%s recorded a payment', 'mankai-crm' ), array( $by ) );
	}
	$for = $c['session_id'] ? $c['the_session'] : '';
	if ( '' !== $amount ) {
		/* translators: 1: client name, 2: amount, e.g. "$250.00", 3: the session, e.g. "the Family session on Oct 24" */
		return '' !== $for ? mankai_portal_activity_said( __( '%1$s paid %2$s for %3$s', 'mankai-crm' ), array( $by, $amount, $for ) )
			/* translators: 1: client name, 2: amount, e.g. "$250.00" */
			: mankai_portal_activity_said( __( '%1$s paid %2$s', 'mankai-crm' ), array( $by, $amount ) );
	}
	/* translators: 1: client name, 2: the session, e.g. "the Family session on Oct 24" */
	return '' !== $for ? mankai_portal_activity_said( __( '%1$s made a payment for %2$s', 'mankai-crm' ), array( $by, $for ) )
		/* translators: %s: client name */
		: mankai_portal_activity_said( __( '%s made a payment', 'mankai-crm' ), array( $by ) );
}

/**
 * A refund was issued.
 *
 * @param array<string,mixed> $c      Line context.
 * @param string              $amount Amount as text, or '' when it may not show.
 * @return array<string,mixed>|null
 */
function mankai_portal_activity_sentence_refund( array $c, $amount ) {
	if ( $c['staff'] ) {
		if ( '' !== $amount ) {
			/* translators: 1: staff name, 2: amount, e.g. "$50.00", 3: client name */
			return $c['with'] ? mankai_portal_activity_said( __( '%1$s refunded %2$s to %3$s', 'mankai-crm' ), array( $c['by'], $amount, $c['client'] ) )
				/* translators: 1: staff name, 2: amount, e.g. "$50.00" */
				: mankai_portal_activity_said( __( '%1$s refunded %2$s', 'mankai-crm' ), array( $c['by'], $amount ) );
		}
		/* translators: 1: staff name, 2: client name */
		return $c['with'] ? mankai_portal_activity_said( __( '%1$s issued a refund to %2$s', 'mankai-crm' ), array( $c['by'], $c['client'] ) )
			/* translators: %s: staff name */
			: mankai_portal_activity_said( __( '%s issued a refund', 'mankai-crm' ), array( $c['by'] ) );
	}
	if ( ! $c['has_client'] ) {
		return null;
	}
	/* translators: 1: client name, 2: amount, e.g. "$50.00" */
	return '' !== $amount ? mankai_portal_activity_said( __( '%1$s was refunded %2$s', 'mankai-crm' ), array( $c['client'], $amount ), 'client' )
		/* translators: %s: client name */
		: mankai_portal_activity_said( __( '%s was sent a refund', 'mankai-crm' ), array( $c['client'] ), 'client' );
}

/**
 * A balance is late (an overdue reminder went out).
 *
 * @param array<string,mixed> $c Line context.
 * @return array<string,mixed>|null
 */
function mankai_portal_activity_sentence_overdue( array $c ) {
	if ( ! $c['has_client'] ) {
		return null;
	}
	$for  = $c['session_id'] ? $c['the_session'] : '';
	$days = preg_match( '/^late_(\d+)$/', (string) ( $c['meta']['stage'] ?? '' ), $found ) ? (int) $found[1] : 0;
	if ( $days > 0 ) {
		/* translators: %d: number of days */
		$late = sprintf( _n( '%d day', '%d days', $days, 'mankai-crm' ), $days );
		/* translators: 1: client name, 2: how long, e.g. "9 days", 3: the session, e.g. "the Family session on Oct 24" */
		return '' !== $for ? mankai_portal_activity_said( __( '%1$s is %2$s late paying for %3$s', 'mankai-crm' ), array( $c['client'], $late, $for ), 'client' )
			/* translators: 1: client name, 2: how long, e.g. "9 days" */
			: mankai_portal_activity_said( __( '%1$s is %2$s late with a payment', 'mankai-crm' ), array( $c['client'], $late ), 'client' );
	}
	/* translators: 1: client name, 2: the session, e.g. "the Family session on Oct 24" */
	return '' !== $for ? mankai_portal_activity_said( __( '%1$s has an overdue payment for %2$s', 'mankai-crm' ), array( $c['client'], $for ), 'client' )
		/* translators: %s: client name */
		: mankai_portal_activity_said( __( '%s has an overdue payment', 'mankai-crm' ), array( $c['client'] ), 'client' );
}

/**
 * An invoice was created, updated or saved as a draft.
 *
 * @param array<string,mixed> $c Line context.
 * @return array<string,mixed>
 */
function mankai_portal_activity_sentence_invoice( array $c ) {
	$staff = array(
		/* translators: 1: staff name, 2: client name */
		'invoice_created'       => array( __( '%1$s created an invoice for %2$s', 'mankai-crm' ), __( '%s created an invoice', 'mankai-crm' ) ),
		/* translators: 1: staff name, 2: client name */
		'invoice_updated'       => array( __( '%1$s updated the invoice for %2$s', 'mankai-crm' ), __( '%s updated an invoice', 'mankai-crm' ) ),
		/* translators: 1: staff name, 2: client name */
		'invoice_draft_created' => array( __( '%1$s saved an invoice draft for %2$s', 'mankai-crm' ), __( '%s saved an invoice draft', 'mankai-crm' ) ),
		/* translators: 1: staff name, 2: client name */
		'invoice_draft_updated' => array( __( '%1$s updated the invoice draft for %2$s', 'mankai-crm' ), __( '%s updated an invoice draft', 'mankai-crm' ) ),
	);
	if ( $c['staff'] ) {
		return $c['with'] ? mankai_portal_activity_said( $staff[ $c['type'] ][0], array( $c['by'], $c['client'] ) ) : mankai_portal_activity_said( $staff[ $c['type'] ][1], array( $c['by'] ) );
	}
	if ( 'invoice_created' === $c['type'] && $c['has_client'] ) {
		/* translators: %s: client name */
		return mankai_portal_activity_said( __( 'An invoice was created for %s', 'mankai-crm' ), array( $c['client'] ), 'client' );
	}
	return mankai_portal_activity_said( 'invoice_created' === $c['type'] ? __( 'An invoice was created', 'mankai-crm' ) : __( 'An invoice was updated', 'mankai-crm' ), array(), '' );
}

/**
 * Paperwork: documents, questionnaires and quotes.
 *
 * @param array<string,mixed> $c Line context.
 * @return array<string,mixed>|null
 */
function mankai_portal_activity_sentence_paperwork( array $c ) {
	$by     = $c['by'];
	$client = $c['client'];
	switch ( $c['type'] ) {
		case 'document_sent':
		case 'document_signed':
			return mankai_portal_activity_sentence_document( $c );
		case 'questionnaire_completed':
			if ( $c['staff'] ) {
				/* translators: 1: staff name, 2: client name */
				return $c['with'] ? mankai_portal_activity_said( __( '%1$s filled in the questionnaire for %2$s', 'mankai-crm' ), array( $by, $client ) )
					/* translators: %s: staff name */
					: mankai_portal_activity_said( __( '%s filled in a questionnaire', 'mankai-crm' ), array( $by ) );
			}
			/* translators: 1: client name, 2: the session, e.g. "the Family session on Oct 24" */
			return $c['session_id'] ? mankai_portal_activity_said( __( '%1$s filled in the questionnaire for %2$s', 'mankai-crm' ), array( $by, $c['the_session'] ) )
				/* translators: %s: client name */
				: mankai_portal_activity_said( __( '%s filled in the questionnaire', 'mankai-crm' ), array( $by ) );
	}
	return 0 === strpos( $c['type'], 'quote_' ) ? mankai_portal_activity_sentence_quote( $c ) : null;
}

/**
 * A document was sent or signed.
 *
 * @param array<string,mixed> $c Line context.
 * @return array<string,mixed>
 */
function mankai_portal_activity_sentence_document( array $c ) {
	$doc   = ( $c['session_id'] && function_exists( 'mankai_portal_doc_get_instance' ) ) ? mankai_portal_doc_get_instance( (int) $c['session_id'], (string) ( $c['meta']['instance_id'] ?? '' ) ) : null;
	$title = is_array( $doc ) ? mankai_portal_activity_plain( $doc['title'] ?? '' ) : '';
	$title = '' !== $title ? $title : mankai_portal_activity_title_tail( $c['title'] );
	$title = '' !== $title ? $title : __( 'a document', 'mankai-crm' );
	if ( 'document_signed' === $c['type'] ) {
		if ( ! $c['staff'] ) {
			/* translators: 1: client name, 2: document title */
			return mankai_portal_activity_said( __( '%1$s signed %2$s', 'mankai-crm' ), array( $c['by'], $title ) );
		}
		/* translators: 1: staff name, 2: document title, 3: client name */
		return $c['with'] ? mankai_portal_activity_said( __( '%1$s marked %2$s as signed by %3$s', 'mankai-crm' ), array( $c['by'], $title, $c['client'] ) )
			/* translators: 1: staff name, 2: document title */
			: mankai_portal_activity_said( __( '%1$s marked %2$s as signed', 'mankai-crm' ), array( $c['by'], $title ) );
	}
	if ( $c['staff'] ) {
		/* translators: 1: staff name, 2: document title, 3: client name */
		return $c['with'] ? mankai_portal_activity_said( __( '%1$s sent %2$s to %3$s', 'mankai-crm' ), array( $c['by'], $title, $c['client'] ) )
			/* translators: 1: staff name, 2: document title */
			: mankai_portal_activity_said( __( '%1$s sent %2$s', 'mankai-crm' ), array( $c['by'], $title ) );
	}
	/* translators: 1: document title, 2: client name */
	return $c['has_client'] ? mankai_portal_activity_said( __( '%1$s was sent to %2$s', 'mankai-crm' ), array( $title, $c['client'] ), 'client', 1 )
		/* translators: %s: document title */
		: mankai_portal_activity_said( __( '%s was sent', 'mankai-crm' ), array( $title ), '' );
}

/**
 * A quote was sent, sent again, extended, opened or answered.
 *
 * @param array<string,mixed> $c Line context.
 * @return array<string,mixed>|null
 */
function mankai_portal_activity_sentence_quote( array $c ) {
	$by     = $c['by'];
	$client = $c['has_client'] ? $c['client'] : __( 'a client', 'mankai-crm' );
	$quote  = 'quote' === $c['object_type'] ? (int) $c['object_id'] : 0;
	$mine   = array(
		/* translators: %s: client name */
		'quote_viewed'            => __( '%s opened their quote', 'mankai-crm' ),
		/* translators: %s: client name */
		'quote_approved'          => __( '%s accepted their quote', 'mankai-crm' ),
		/* translators: %s: client name */
		'quote_changes_requested' => __( '%s asked for changes to their quote', 'mankai-crm' ),
		/* translators: %s: client name */
		'quote_declined'          => __( '%s declined their quote', 'mankai-crm' ),
	);
	$staff  = array(
		/* translators: 1: staff name, 2: client name */
		'quote_sent'              => __( '%1$s sent a quote to %2$s', 'mankai-crm' ),
		/* translators: 1: staff name, 2: client name */
		'quote_resent'            => __( '%1$s sent the quote to %2$s again', 'mankai-crm' ),
		/* translators: 1: staff name, 2: client name */
		'quote_extended'          => __( '%1$s extended the quote for %2$s', 'mankai-crm' ),
		/* translators: 1: staff name, 2: client name */
		'quote_viewed'            => __( '%1$s opened the quote for %2$s', 'mankai-crm' ),
		/* translators: 1: staff name, 2: client name */
		'quote_approved'          => __( '%1$s marked the quote for %2$s as accepted', 'mankai-crm' ),
		/* translators: 1: staff name, 2: client name */
		'quote_changes_requested' => __( '%1$s asked for changes to the quote for %2$s', 'mankai-crm' ),
		/* translators: 1: staff name, 2: client name */
		'quote_declined'          => __( '%1$s marked the quote for %2$s as declined', 'mankai-crm' ),
	);
	if ( ! isset( $staff[ $c['type'] ] ) ) {
		return null;
	}
	if ( 'client' === $c['by_kind'] && isset( $mine[ $c['type'] ] ) ) {
		$total = ( 'quote_approved' === $c['type'] && $quote ) ? mankai_portal_activity_line_money( $c, get_post_meta( $quote, 'mankai_total_price', true ), (string) get_post_meta( $quote, 'mankai_currency', true ) ) : '';
		/* translators: 1: client name, 2: the quote's total, e.g. "$1,200.00" */
		return '' !== $total ? mankai_portal_activity_said( __( '%1$s accepted their %2$s quote', 'mankai-crm' ), array( $by, $total ) ) : mankai_portal_activity_said( $mine[ $c['type'] ], array( $by ) );
	}
	$until = 'quote_extended' === $c['type'] ? mankai_portal_activity_short_date( (string) ( $c['meta']['until'] ?? '' ) ) : '';
	if ( '' !== $until ) {
		/* translators: 1: who extended it, 2: client name, 3: new last day, e.g. "Oct 24" */
		return mankai_portal_activity_said( __( '%1$s extended the quote for %2$s to %3$s', 'mankai-crm' ), array( $by, $client, $until ) );
	}
	return mankai_portal_activity_said( $staff[ $c['type'] ], array( $by, $client ) );
}

/**
 * Galleries: created, published, delivered, opened, picked from, about to close.
 *
 * @param array<string,mixed> $c Line context.
 * @return array<string,mixed>|null
 */
function mankai_portal_activity_sentence_gallery( array $c ) {
	$by    = $c['by'];
	$title = mankai_portal_activity_post_title( absint( $c['meta']['gallery_id'] ?? 0 ) );
	$title = '' !== $title ? $title : __( 'a gallery', 'mankai-crm' );
	$noted = mankai_portal_activity_sentence_gallery_noted( $c, $by, $title ); // A publish or a delivery whose email carried the photographer's note.
	if ( null !== $noted ) {
		return $noted;
	}
	switch ( $c['type'] ) {
		case 'gallery_selections_submitted':
			/* translators: 1: client name, 2: gallery title */
			return mankai_portal_activity_said( __( '%1$s sent in their photo picks for %2$s', 'mankai-crm' ), array( $by, $title ) );
		case 'gallery_viewed':
			/* translators: 1: client name, 2: gallery title */
			return mankai_portal_activity_said( __( '%1$s opened the gallery %2$s for the first time', 'mankai-crm' ), array( $by, $title ) );
		case 'gallery_expiring':
			if ( ! $c['has_client'] ) {
				return null;
			}
			$closes = mankai_portal_activity_short_date( (string) ( $c['meta']['expiry'] ?? '' ) );
			/* translators: 1: client name, 2: gallery title, 3: closing day, e.g. "Oct 30" */
			return '' !== $closes ? mankai_portal_activity_said( __( '%1$s was reminded that the gallery %2$s closes on %3$s', 'mankai-crm' ), array( $c['client'], $title, $closes ), 'client' )
				/* translators: 1: client name, 2: gallery title */
				: mankai_portal_activity_said( __( '%1$s was reminded that the gallery %2$s closes soon', 'mankai-crm' ), array( $c['client'], $title ), 'client' );
		case 'gallery_delivered':
			/* translators: 1: who delivered it, 2: gallery title, 3: client name */
			return $c['with'] ? mankai_portal_activity_said( __( '%1$s delivered the gallery %2$s to %3$s', 'mankai-crm' ), array( $by, $title, $c['client'] ) )
				/* translators: 1: who delivered it, 2: gallery title */
				: mankai_portal_activity_said( __( '%1$s delivered the gallery %2$s', 'mankai-crm' ), array( $by, $title ) );
		case 'gallery_published':
			/* translators: 1: who published it, 2: gallery title, 3: client name */
			return $c['with'] ? mankai_portal_activity_said( __( '%1$s published the gallery %2$s for %3$s', 'mankai-crm' ), array( $by, $title, $c['client'] ) )
				/* translators: 1: who published it, 2: gallery title */
				: mankai_portal_activity_said( __( '%1$s published the gallery %2$s', 'mankai-crm' ), array( $by, $title ) );
		case 'gallery_created':
			/* translators: 1: who created it, 2: gallery title, 3: client name */
			return $c['with'] ? mankai_portal_activity_said( __( '%1$s created the gallery %2$s for %3$s', 'mankai-crm' ), array( $by, $title, $c['client'] ) )
				/* translators: 1: who created it, 2: gallery title */
				: mankai_portal_activity_said( __( '%1$s created the gallery %2$s', 'mankai-crm' ), array( $by, $title ) );
	}
	return null;
}

/**
 * A gallery published or delivered to a client with a note from the photographer in its email
 * (the row says only that there was one, galleries/send-note.php): the usual sentence, ending
 * with that. Null for every other row.
 *
 * @param array<string,mixed> $c     Line context.
 * @param string              $by    Who did it.
 * @param string              $title Gallery title.
 * @return array<string,mixed>|null
 */
function mankai_portal_activity_sentence_gallery_noted( array $c, $by, $title ) {
	if ( empty( $c['meta']['note'] ) || ! $c['with'] || ! in_array( $c['type'], array( 'gallery_published', 'gallery_delivered' ), true ) ) {
		return null;
	}
	return 'gallery_delivered' === $c['type']
		/* translators: 1: who delivered it, 2: gallery title, 3: client name */
		? mankai_portal_activity_said( __( '%1$s delivered the gallery %2$s to %3$s, with a note in the email', 'mankai-crm' ), array( $by, $title, $c['client'] ) )
		/* translators: 1: who published it, 2: gallery title, 3: client name */
		: mankai_portal_activity_said( __( '%1$s published the gallery %2$s for %3$s, with a note in the email', 'mankai-crm' ), array( $by, $title, $c['client'] ) );
}

/**
 * Messages: what was written (never the text), tasks, ratings and automatic emails.
 *
 * @param array<string,mixed> $c Line context.
 * @return array<string,mixed>|null
 */
function mankai_portal_activity_sentence_message( array $c ) {
	$by     = $c['by'];
	$client = $c['has_client'] ? $c['client'] : __( 'a visitor', 'mankai-crm' );
	switch ( $c['type'] ) {
		case 'conversation_message_received':
			if ( ! empty( $c['meta']['note'] ) ) {
				/* translators: 1: staff name, 2: client name */
				return mankai_portal_activity_said( __( '%1$s added a note about %2$s', 'mankai-crm' ), array( $by, $client ) );
			}
			if ( 'client' === $c['by_kind'] ) {
				/* translators: %s: client name */
				return mankai_portal_activity_said( __( '%s sent a message', 'mankai-crm' ), array( $c['has_client'] ? $by : __( 'A visitor', 'mankai-crm' ) ) );
			}
			/* translators: 1: staff name, 2: client name */
			return $c['staff'] ? mankai_portal_activity_said( __( '%1$s replied to %2$s', 'mankai-crm' ), array( $by, $client ) )
				/* translators: %s: client name */
				: mankai_portal_activity_said( __( 'An automatic message went to %s', 'mankai-crm' ), array( $client ), 'client' );
		case 'conversation_started':
			/* translators: %s: client name */
			return mankai_portal_activity_said( __( 'A conversation with %s started', 'mankai-crm' ), array( $client ), 'client' );
		case 'conversation_status_changed':
			$status = sanitize_key( (string) ( $c['meta']['status'] ?? '' ) );
			$states = array(
				/* translators: %s: client name */
				'closed'   => __( 'The conversation with %s was closed', 'mankai-crm' ),
				/* translators: %s: client name */
				'open'     => __( 'The conversation with %s was reopened', 'mankai-crm' ),
				/* translators: %s: client name */
				'archived' => __( 'The conversation with %s was archived', 'mankai-crm' ),
			);
			return isset( $states[ $status ] ) ? mankai_portal_activity_said( $states[ $status ], array( $client ), 'client' ) : null;
		case 'conversation_rated':
			/* translators: 1: client name, 2: their score, 3: the top score */
			return mankai_portal_activity_said( __( '%1$s rated the chat %2$d out of %3$d', 'mankai-crm' ), array( $c['has_client'] ? $by : __( 'A visitor', 'mankai-crm' ), absint( $c['meta']['score'] ?? 0 ), max( 1, absint( $c['meta']['max'] ?? 5 ) ) ) );
		case 'email_sent':
			return mankai_portal_activity_sentence_email( $c );
	}
	return 0 === strpos( $c['type'], 'task_' ) ? mankai_portal_activity_sentence_task( $c ) : null;
}

/**
 * An automatic email: "Session reminder emailed to Dana Lee".
 *
 * @param array<string,mixed> $c Line context.
 * @return array<string,mixed>
 */
function mankai_portal_activity_sentence_email( array $c ) {
	$key   = sanitize_key( (string) ( $c['meta']['event_key'] ?? '' ) );
	$label = ( '' !== $key && function_exists( 'mankai_conv_email_log_label' ) ) ? (string) mankai_conv_email_log_label( $key ) : '';
	$label = '' !== $label ? $label : $c['title'];
	// A notice to the studio went to no client.
	if ( ! $c['has_client'] || false !== strpos( $key, 'studio' ) ) {
		return mankai_portal_activity_said( '%s', array( $label ), '' );
	}
	/* translators: 1: what was emailed, e.g. "Session reminder emailed", 2: client name */
	return mankai_portal_activity_said( _x( '%1$s to %2$s', 'an email sent to a client', 'mankai-crm' ), array( $label, $c['client'] ), 'client', 1 );
}

/**
 * A Messages task: sent, reminded about, finished or cancelled.
 *
 * @param array<string,mixed> $c Line context.
 * @return array<string,mixed>
 */
function mankai_portal_activity_sentence_task( array $c ) {
	$card = ( 'task' === $c['object_type'] && function_exists( 'mankai_conv_card_get' ) ) ? mankai_conv_card_get( (int) $c['object_id'] ) : null;
	$task = is_array( $card ) ? mankai_portal_activity_plain( $card['title'] ?? '' ) : '';
	$task = '' !== $task ? $task : mankai_portal_activity_title_tail( $c['title'] );
	// A title the plugin gave the task ("Select photos") was stored in the language of the day: read it in today's.
	$task = function_exists( 'mankai_stored_text_word' ) && '' !== $task ? mankai_stored_text_word( 'card_title', $task ) : $task;
	$task = '' !== $task ? $task : __( 'a task', 'mankai-crm' );
	$by   = $c['by'];
	$who  = $c['has_client'] ? $c['client'] : __( 'a client', 'mankai-crm' );
	if ( 'task_completed' === $c['type'] && 'client' === $c['by_kind'] ) {
		/* translators: 1: client name, 2: task title */
		return mankai_portal_activity_said( __( '%1$s finished a task: %2$s', 'mankai-crm' ), array( $by, $task ) );
	}
	if ( 'task_reminder_sent' === $c['type'] || ! $c['staff'] ) {
		$passive = array(
			/* translators: 1: client name, 2: task title */
			'task_sent'          => __( '%1$s was sent a task: %2$s', 'mankai-crm' ),
			/* translators: 1: client name, 2: task title */
			'task_reminder_sent' => __( '%1$s was reminded about a task: %2$s', 'mankai-crm' ),
			/* translators: 1: client name, 2: task title */
			'task_completed'     => __( 'A task for %1$s was finished: %2$s', 'mankai-crm' ),
			/* translators: 1: client name, 2: task title */
			'task_cancelled'     => __( 'A task for %1$s was cancelled: %2$s', 'mankai-crm' ),
		);
		// The first two start with the person, so a nameless one takes a capital.
		$starts = in_array( $c['type'], array( 'task_sent', 'task_reminder_sent' ), true ) && ! $c['has_client'];
		return mankai_portal_activity_said( $passive[ $c['type'] ] ?? '%2$s', array( $starts ? __( 'A client', 'mankai-crm' ) : $who, $task ), $c['has_client'] ? 'client' : '' );
	}
	$active = array(
		/* translators: 1: staff name, 2: client name, 3: task title */
		'task_sent'      => __( '%1$s sent %2$s a task: %3$s', 'mankai-crm' ),
		/* translators: 1: staff name, 2: client name, 3: task title */
		'task_completed' => __( '%1$s marked a task done for %2$s: %3$s', 'mankai-crm' ),
		/* translators: 1: staff name, 2: client name, 3: task title */
		'task_cancelled' => __( '%1$s cancelled a task for %2$s: %3$s', 'mankai-crm' ),
	);
	return mankai_portal_activity_said( $active[ $c['type'] ] ?? '%3$s', array( $by, $who, $task ) );
}

/**
 * Leads, clients and the rest: inquiries, new leads and clients, updates the studio posts.
 *
 * @param array<string,mixed> $c Line context.
 * @return array<string,mixed>|null
 */
function mankai_portal_activity_sentence_people( array $c ) {
	$by   = $c['by'];
	$name = $c['has_client'] ? $c['client'] : __( 'Someone', 'mankai-crm' );
	switch ( $c['type'] ) {
		case 'intake_submitted':
			/* translators: %s: the person's name */
			return mankai_portal_activity_said( __( '%s sent an inquiry', 'mankai-crm' ), array( $c['staff'] ? $by : $name ) );
		case 'contact_form_submitted':
			/* translators: %s: the person's name */
			return mankai_portal_activity_said( __( '%s sent a message through the contact form', 'mankai-crm' ), array( $c['staff'] ? $by : $name ) );
		case 'lead_created':
			/* translators: 1: staff name, 2: the lead's name */
			return $c['staff'] ? mankai_portal_activity_said( __( '%1$s added %2$s as a lead', 'mankai-crm' ), array( $by, $name ) )
				/* translators: %s: the lead's name */
				: mankai_portal_activity_said( __( '%s is a new lead', 'mankai-crm' ), array( $name ), 'client' );
		case 'lead_converted':
			/* translators: 1: staff name, 2: the lead's name */
			return $c['staff'] ? mankai_portal_activity_said( __( '%1$s turned the lead %2$s into a session', 'mankai-crm' ), array( $by, $name ) )
				/* translators: %s: the lead's name */
				: mankai_portal_activity_said( __( 'The lead %s became a session', 'mankai-crm' ), array( $name ), 'client' );
		case 'client_added':
			/* translators: 1: staff name, 2: client name */
			return $c['staff'] ? mankai_portal_activity_said( __( '%1$s added %2$s as a client', 'mankai-crm' ), array( $by, $name ) )
				/* translators: %s: client name */
				: mankai_portal_activity_said( __( '%s is a new client', 'mankai-crm' ), array( $name ), 'client' );
		case 'manual_update':
			// The update a sent or signed document posts for the client by itself: nobody wrote it, so it keeps its own headline.
			if ( ! $c['staff'] || 0 === strpos( sanitize_key( (string) ( $c['meta']['source'] ?? '' ) ), 'document_' ) ) {
				return null;
			}
			/* translators: 1: staff name, 2: the update's own headline */
			return mankai_portal_activity_said( __( '%1$s posted an update: %2$s', 'mankai-crm' ), array( $by, $c['title'] ) );
		case 'job_retried':
			/* translators: %s: staff name */
			return $c['staff'] ? mankai_portal_activity_said( __( '%s retried a background job', 'mankai-crm' ), array( $by ) )
				: mankai_portal_activity_said( __( 'A background job was retried', 'mankai-crm' ), array(), '' );
	}
	return null;
}
