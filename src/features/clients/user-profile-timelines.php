<?php
/**
 * The client profile's story timelines: the pieces mankai_up_build_timelines() (users-page.php) builds its slides from,
 * in order: the person's quotes, leads and payments, indexed by what they link to; one slide per session (the path it
 * came by, then its beats from the first contact to delivery); and one slide per open quote. The beats themselves
 * come from the mankai_up_story_* helpers beside mankai_up_build_timelines().
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The person's quotes by ID, the ones converted to a session (by that session's ID), and the open ones: neither
 * converted nor approved.
 *
 * @param WP_Post[] $quotes Quote posts.
 * @return array<string, array> quotes_by_id, quote_by_entity and open_quotes.
 */
function mankai_up_story_index_quotes( $quotes ) {
	$quotes_by_id    = array();
	$quote_by_entity = array();
	$open_quotes     = array();
	foreach ( $quotes as $q ) {
		$qid                  = (int) $q->ID;
		$qs                   = sanitize_key( (string) get_post_meta( $qid, 'mankai_quote_status', true ) );
		$cid                  = absint( get_post_meta( $qid, 'mankai_converted_to', true ) );
		$lid                  = absint( get_post_meta( $qid, 'mankai_lead_id', true ) );
		$row                  = array(
			'id'            => $qid,
			'title'         => get_the_title( $qid ),
			'status'        => $qs,
			'sent'          => in_array( $qs, array( 'sent', 'approved', 'changes_requested', 'declined' ), true ),
			'approved'      => ( 'approved' === $qs ),
			'declined'      => ( 'declined' === $qs ),
			'changes'       => ( 'changes_requested' === $qs ),
			'sent_date'     => (string) get_post_meta( $qid, 'mankai_sent_at', true ),
			'approved_date' => (string) get_post_meta( $qid, 'mankai_approved_at', true ),
			'lead_id'       => $lid,
			'converted_to'  => $cid,
		);
		$quotes_by_id[ $qid ] = $row;
		if ( $cid > 0 ) {
			$quote_by_entity[ $cid ] = $row;
		} elseif ( ! in_array( $qs, array( 'approved' ), true ) ) {
			$open_quotes[] = $row;
		}
	}

	return array(
		'quotes_by_id'    => $quotes_by_id,
		'quote_by_entity' => $quote_by_entity,
		'open_quotes'     => $open_quotes,
	);
}

/**
 * The person's leads by ID, and the ones converted to a session (by that session's ID).
 *
 * @param WP_Post[] $leads Lead posts.
 * @return array<string, array> lead_by_entity and leads_by_id.
 */
function mankai_up_story_index_leads( $leads ) {
	$lead_by_entity = array();
	$leads_by_id    = array();
	foreach ( $leads as $lead ) {
		$lid = (int) $lead->ID;
		$d   = get_post_meta( $lid, 'mankai_created_at', true );
		if ( ! $d ) {
			$d = $lead->post_date;
		}
		$row                 = array(
			'id'           => $lid,
			'date'         => (string) $d,
			'status'       => sanitize_key( (string) get_post_meta( $lid, 'mankai_lead_status', true ) ),
			'converted_to' => absint( get_post_meta( $lid, 'mankai_converted_to', true ) ),
		);
		$leads_by_id[ $lid ] = $row;
		if ( $row['converted_to'] > 0 ) {
			$lead_by_entity[ $row['converted_to'] ] = $row;
		}
	}

	return array(
		'lead_by_entity' => $lead_by_entity,
		'leads_by_id'    => $leads_by_id,
	);
}

/**
 * The person's payments by the session they are linked to (project_id): how many, and the latest paid_at.
 *
 * @param WP_Post[] $payments Payment posts.
 * @return array<int, array<string, mixed>> has, last_date and count, by session ID.
 */
function mankai_up_story_payments_by_entity( $payments ) {
	$payment_by_entity = array();
	foreach ( $payments as $pay ) {
		$linked = absint( get_post_meta( $pay->ID, 'mankai_project_id', true ) );
		if ( ! $linked ) {
			continue;
		}
		$pd = (string) get_post_meta( $pay->ID, 'mankai_paid_at', true );
		if ( ! isset( $payment_by_entity[ $linked ] ) ) {
			$payment_by_entity[ $linked ] = array(
				'has'       => true,
				'last_date' => '',
				'count'     => 0,
			);
		}
		++$payment_by_entity[ $linked ]['count'];
		if ( $pd && ( ! $payment_by_entity[ $linked ]['last_date'] || $pd > $payment_by_entity[ $linked ]['last_date'] ) ) {
			$payment_by_entity[ $linked ]['last_date'] = $pd;
		}
	}

	return $payment_by_entity;
}

/**
 * One session's story slide: the path it came by, its beats from the first contact to delivery, and the first beat
 * still open as "now".
 *
 * @param array<string, mixed> $entity            The session: id, type and title.
 * @param array                $quotes_by_id      Quote rows by quote ID.
 * @param array                $quote_by_entity   Quote rows by the session they converted to.
 * @param array                $lead_by_entity    Lead rows by the session they converted to.
 * @param array                $leads_by_id       Lead rows by lead ID.
 * @param array                $payment_by_entity Payment summaries by session ID.
 * @return array<string, mixed> The slide: id, title, type, path, path_label, path_lede, now_label and milestones.
 */
function mankai_up_story_entity_timeline( array $entity, array $quotes_by_id, array $quote_by_entity, array $lead_by_entity, array $leads_by_id, array $payment_by_entity ) {
	$eid   = (int) $entity['id'];
	$etype = $entity['type'];
	$beats = array();

	$origin     = mankai_up_story_entity_origin( $eid, $quotes_by_id, $quote_by_entity, $lead_by_entity, $leads_by_id );
	$path       = $origin['path'];
	$path_label = $origin['path_label'];
	$path_lede  = $origin['path_lede'];

	$beats = mankai_up_story_origin_beats( $beats, $eid, $origin );

	// Questionnaire — only when a form is attached / answered.
	mankai_up_story_push_questionnaire_beat( $beats, $eid, $etype );

	// Contracts / documents — one beat per attached doc.
	mankai_up_story_push_contract_beats( $beats, $eid, $path );

	// Payment — include when billable or money already moved.
	$beats = mankai_up_story_payment_beat( $beats, $eid, $payment_by_entity );

	// Delivery / completion — always the closing chapter for an entity.
	$delivery = mankai_up_story_delivery_state( $eid, $etype );
	mankai_up_story_push_beat(
		$beats,
		'delivered',
		__( 'Deliver gallery', 'mankai-crm' ),
		$delivery['detail'],
		$delivery['done'],
		$delivery['date']
	);
	if ( $delivery['done'] ) {
		$beats[ count( $beats ) - 1 ]['label'] = __( 'Gallery delivered', 'mankai-crm' );
	}

	$beats = mankai_up_story_mark_active( $beats );
	$now   = mankai_up_story_now_label( $beats );

	return array(
		'id'         => $eid,
		'title'      => $entity['title'],
		'type'       => $etype,
		'path'       => $path,
		'path_label' => $path_label,
		'path_lede'  => $path_lede,
		'now_label'  => $now,
		'milestones' => $beats,
	);
}

/**
 * Where a session came from: its quote (the one it was created from, else one converted to it), the lead behind it
 * (converted to it, else the quote's lead), whether it was booked online, and the path those make, with its label
 * and lede.
 *
 * @param int   $eid             Session ID.
 * @param array $quotes_by_id    Quote rows by quote ID.
 * @param array $quote_by_entity Quote rows by the session they converted to.
 * @param array $lead_by_entity  Lead rows by the session they converted to.
 * @param array $leads_by_id     Lead rows by lead ID.
 * @return array<string, mixed> eq, linked_lead, booked_at, is_direct, has_quote, has_lead, path, path_label and path_lede.
 */
function mankai_up_story_entity_origin( $eid, array $quotes_by_id, array $quote_by_entity, array $lead_by_entity, array $leads_by_id ) {
	$source_quote_id = absint( get_post_meta( $eid, '_mankai_source_quote_id', true ) );
	$eq              = null;
	if ( $source_quote_id && isset( $quotes_by_id[ $source_quote_id ] ) ) {
		$eq = $quotes_by_id[ $source_quote_id ];
	} elseif ( isset( $quote_by_entity[ $eid ] ) ) {
		$eq = $quote_by_entity[ $eid ];
	}

	$linked_lead = $lead_by_entity[ $eid ] ?? null;
	if ( ! $linked_lead && $eq && ! empty( $eq['lead_id'] ) && isset( $leads_by_id[ $eq['lead_id'] ] ) ) {
		$linked_lead = $leads_by_id[ $eq['lead_id'] ];
	}

	$booked_at  = (string) get_post_meta( $eid, '_mankai_booked_at', true );
	$is_booking = ( '' !== $booked_at ) || ( 1 === (int) get_post_meta( $eid, 'mankai_booking_questionnaire_embedded', true ) );
	$is_direct  = $is_booking && ! $eq;
	$has_quote  = (bool) $eq;
	$has_lead   = (bool) $linked_lead;

	if ( $has_quote && $has_lead ) {
		$path       = 'lead_quote_book';
		$path_label = __( 'Lead → quote → booked', 'mankai-crm' );
		$path_lede  = __( 'Started as a lead, moved through a quote, then became this booking.', 'mankai-crm' );
	} elseif ( $has_quote ) {
		$path       = 'quote_book';
		$path_label = __( 'From quote', 'mankai-crm' );
		$path_lede  = __( 'Converted from an approved quote. No separate lead step on this path.', 'mankai-crm' );
	} elseif ( $is_direct ) {
		$path       = 'direct_book';
		$path_label = __( 'Booked online', 'mankai-crm' );
		$path_lede  = __( 'Reserved directly from your booking page. Skipped lead and quote.', 'mankai-crm' );
	} elseif ( $has_lead ) {
		$path       = 'lead_convert';
		$path_label = __( 'Lead converted', 'mankai-crm' );
		$path_lede  = __( 'Converted from a lead without a quote in between.', 'mankai-crm' );
	} else {
		$path       = 'staff_manual';
		$path_label = __( 'Added by you', 'mankai-crm' );
		$path_lede  = __( 'Created manually in the CRM, not from a public booking or quote.', 'mankai-crm' );
	}

	return array(
		'eq'          => $eq,
		'linked_lead' => $linked_lead,
		'booked_at'   => $booked_at,
		'is_direct'   => $is_direct,
		'has_quote'   => $has_quote,
		'has_lead'    => $has_lead,
		'path'        => $path,
		'path_label'  => $path_label,
		'path_lede'   => $path_lede,
	);
}

/**
 * Adds the beats before the work: the lead captured (lead paths only), the quote sent and approved (quote paths
 * only), and the booking (online, from the quote, or on the books).
 *
 * @param array                $beats  The beats so far.
 * @param int                  $eid    Session ID.
 * @param array<string, mixed> $origin mankai_up_story_entity_origin() for the session.
 * @return array The beats.
 */
function mankai_up_story_origin_beats( array $beats, $eid, array $origin ) {
	$eq          = $origin['eq'];
	$linked_lead = $origin['linked_lead'];
	$booked_at   = $origin['booked_at'];
	$is_direct   = $origin['is_direct'];
	$has_quote   = $origin['has_quote'];
	$has_lead    = $origin['has_lead'];

	// Lead beat — only when this entity actually came from a lead.
	if ( $has_lead ) {
		mankai_up_story_push_beat(
			$beats,
			'lead',
			__( 'Lead captured', 'mankai-crm' ),
			__( 'Inquiry landed in your pipeline.', 'mankai-crm' ),
			true,
			mankai_up_story_fmt_date( $linked_lead['date'] ?? '' )
		);
	}

	// Quote beats — only on quote paths.
	if ( $has_quote ) {
		$q_sent = ! empty( $eq['sent'] ) || ! empty( $eq['approved'] );
		mankai_up_story_push_beat(
			$beats,
			'quote_sent',
			__( 'Quote sent', 'mankai-crm' ),
			__( 'Pricing shared with the client.', 'mankai-crm' ),
			$q_sent,
			mankai_up_story_fmt_date( $eq['sent_date'] ?? '' )
		);
		mankai_up_story_push_beat(
			$beats,
			'quote_approved',
			__( 'Quote approved', 'mankai-crm' ),
			__( 'Client accepted. Ready to book the work.', 'mankai-crm' ),
			! empty( $eq['approved'] ),
			mankai_up_story_fmt_date( $eq['approved_date'] ?? '' )
		);
	}

	// Created / booked beat.
	$created_raw = $booked_at ? $booked_at : get_the_date( 'Y-m-d H:i:s', $eid );
	if ( $is_direct ) {
		mankai_up_story_push_beat(
			$beats,
			'booked',
			__( 'Booked online', 'mankai-crm' ),
			__( 'Client reserved the date from your public booking form.', 'mankai-crm' ),
			true,
			mankai_up_story_fmt_date( $created_raw )
		);
	} else {
		mankai_up_story_push_beat(
			$beats,
			'booked',
			__( 'Session booked', 'mankai-crm' ),
			$has_quote
				? __( 'Session created from the approved quote.', 'mankai-crm' )
				: __( 'Session is on the books.', 'mankai-crm' ),
			true,
			mankai_up_story_fmt_date( $created_raw )
		);
	}

	return $beats;
}

/**
 * Adds the payment beat when the session is billable or money already moved: paid in full, the balance still to
 * collect, or the retainer or payment still outstanding.
 *
 * @param array $beats             The beats so far.
 * @param int   $eid               Session ID.
 * @param array $payment_by_entity Payment summaries by session ID.
 * @return array The beats.
 */
function mankai_up_story_payment_beat( array $beats, $eid, array $payment_by_entity ) {
	$total    = function_exists( 'mankai_portal_get_billable_total_amount' )
		? (float) mankai_portal_get_billable_total_amount( $eid )
		: (float) get_post_meta( $eid, 'mankai_total_amount', true );
	$paid     = function_exists( 'mankai_portal_calc_paid_to_date' )
		? (float) mankai_portal_calc_paid_to_date( $eid )
		: 0.0;
	$has_pay  = ! empty( $payment_by_entity[ $eid ] ) || $paid > 0;
	$pay_done = ( $total > 0 && $paid >= $total ) || ( $total <= 0 && $has_pay );
	if ( $total > 0 || $has_pay ) {
		if ( $pay_done ) {
			$p_label  = __( 'Paid in full', 'mankai-crm' );
			$p_detail = __( 'Nothing left outstanding on this booking.', 'mankai-crm' );
		} elseif ( $paid > 0 ) {
			$p_label  = __( 'Collect balance', 'mankai-crm' );
			$p_detail = sprintf(
				/* translators: 1: amount paid, 2: total */
				__( '%1$s of %2$s received so far.', 'mankai-crm' ),
				mankai_portal_format_money_plain( $paid ),
				mankai_portal_format_money_plain( $total )
			);
		} else {
			$retainer = (float) get_post_meta( $eid, 'mankai_retainer_amount', true );
			$p_label  = $retainer > 0 ? __( 'Collect retainer', 'mankai-crm' ) : __( 'Collect payment', 'mankai-crm' );
			/* translators: %s: total amount */
			$p_detail = sprintf( __( '%s still outstanding.', 'mankai-crm' ), mankai_portal_format_money_plain( max( 0, $total - $paid ) ) );
		}
		mankai_up_story_push_beat(
			$beats,
			'paid',
			$p_label,
			$p_detail,
			$pay_done,
			$has_pay ? mankai_up_story_fmt_date( $payment_by_entity[ $eid ]['last_date'] ?? '' ) : ''
		);
	}

	return $beats;
}

/**
 * The label of the beat marked "now", or '' when every beat is done.
 *
 * @param array $beats The beats, after mankai_up_story_mark_active().
 * @return string
 */
function mankai_up_story_now_label( array $beats ) {
	$now = '';
	foreach ( $beats as $b ) {
		if ( ! empty( $b['active'] ) ) {
			$now = $b['label'];
			break;
		}
	}
	return $now;
}

/**
 * An open quote's own story slide, for a quote that never converted: the lead behind it, the quote drafting or
 * sent, then changes requested, declined or awaiting approval.
 *
 * @param array $oq          The quote's row.
 * @param array $leads_by_id Lead rows by lead ID.
 * @return array<string, mixed> The slide: title, type, path, path_label, path_lede, now_label, milestones and quote_id.
 */
function mankai_up_story_open_quote_timeline( array $oq, array $leads_by_id ) {
	$beats  = array();
	$q_lead = ( ! empty( $oq['lead_id'] ) && isset( $leads_by_id[ $oq['lead_id'] ] ) )
		? $leads_by_id[ $oq['lead_id'] ]
		: null;

	if ( $q_lead ) {
		mankai_up_story_push_beat(
			$beats,
			'lead',
			__( 'Lead captured', 'mankai-crm' ),
			__( 'Inquiry landed in your pipeline.', 'mankai-crm' ),
			true,
			mankai_up_story_fmt_date( $q_lead['date'] )
		);
	}

	if ( 'draft' === $oq['status'] || '' === $oq['status'] ) {
		mankai_up_story_push_beat(
			$beats,
			'quote_draft',
			__( 'Quote drafting', 'mankai-crm' ),
			__( 'Finish and send when pricing is ready.', 'mankai-crm' ),
			false,
			''
		);
	} else {
		mankai_up_story_push_beat(
			$beats,
			'quote_sent',
			__( 'Quote sent', 'mankai-crm' ),
			__( 'Waiting on the client to respond.', 'mankai-crm' ),
			! empty( $oq['sent'] ),
			mankai_up_story_fmt_date( $oq['sent_date'] )
		);
	}

	if ( ! empty( $oq['changes'] ) ) {
		mankai_up_story_push_beat(
			$beats,
			'quote_changes',
			__( 'Changes requested', 'mankai-crm' ),
			__( 'Client asked for edits. Revise and resend.', 'mankai-crm' ),
			false,
			''
		);
	} elseif ( ! empty( $oq['declined'] ) ) {
		mankai_up_story_push_beat(
			$beats,
			'quote_declined',
			__( 'Quote declined', 'mankai-crm' ),
			__( 'This quote was declined. Archive or send a new one.', 'mankai-crm' ),
			true,
			''
		);
	} else {
		mankai_up_story_push_beat(
			$beats,
			'quote_approved',
			__( 'Awaiting approval', 'mankai-crm' ),
			__( 'Once approved, you can turn this into a booking.', 'mankai-crm' ),
			false,
			''
		);
	}

	$beats = mankai_up_story_mark_active( $beats );
	$now   = mankai_up_story_now_label( $beats );

	$path_label = $q_lead ? __( 'Lead → quote', 'mankai-crm' ) : __( 'Quote in progress', 'mankai-crm' );
	$path_lede  = $q_lead
		? __( 'Still in the quote stage. No session yet.', 'mankai-crm' )
		: __( 'A quote is open for this client with nothing booked yet.', 'mankai-crm' );

	return array(
		'title'      => $oq['title'] ? $oq['title'] : __( 'Open quote', 'mankai-crm' ),
		'type'       => 'quote',
		'path'       => 'quote_only',
		'path_label' => $path_label,
		'path_lede'  => $path_lede,
		'now_label'  => $now,
		'milestones' => $beats,
		'quote_id'   => $oq['id'],
	);
}
