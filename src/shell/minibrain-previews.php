<?php
/**
 * Today's Tasks: what choosing a way to finish a card asks, in words made from the record as it is at that moment.
 *
 * Anything that tells the client something or touches money confirms first, and the confirm says truthfully what
 * will happen: who is emailed and which email, or that nobody is (no address, the email switched off), what card is
 * posted in Messages, the amount. The session outcomes use the same words the phone's confirm does
 * (src/features/sessions/status-confirm.php). The deck asks for these just before it shows the question
 * (`mankai_minibrain_preview`), and the work refuses to run without the answer to it
 * (minibrain-actions.php, `confirmed`).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/minibrain-channels.php';
require_once dirname( __DIR__ ) . '/features/sessions/reschedule-panel.php';

/**
 * The name an email goes by in a sentence, for the email events the deck sends.
 *
 * @param string $event Email event key.
 * @return string
 */
function mankai_minibrain_email_label( $event ) {
	$labels = array(
		'overdue_payment_reminder'  => __( 'Overdue payment reminder', 'mankai-crm' ),
		'upcoming_payment_reminder' => __( 'Upcoming payment reminder', 'mankai-crm' ),
		'document_sign_reminder'    => __( 'Contract reminder', 'mankai-crm' ),
		'questionnaire_reminder'    => __( 'Questionnaire reminder', 'mankai-crm' ),
		'quote_follow_up'           => __( 'Quote follow-up', 'mankai-crm' ),
		'quote_sent'                => __( 'Quote sent', 'mankai-crm' ),
		'gallery_access_extended'   => __( 'Gallery access extended', 'mankai-crm' ),
	);
	return $labels[ $event ] ?? $event;
}

/**
 * When a reminder of one kind last went for a record, as a sentence ending, or ''.
 *
 * @param string $obligation Obligation kind.
 * @param int    $entity_id  The record's post ID.
 * @return string
 */
function mankai_minibrain_last_reminded( $obligation, $entity_id ) {
	if ( ! function_exists( 'mankai_portal_obligation_last_sent' ) ) {
		return '';
	}
	$last = (int) mankai_portal_obligation_last_sent( $obligation, $entity_id, $obligation . ':' . $entity_id );
	/* translators: %s: a date, e.g. "Oct 24" */
	return $last > 0 ? ' ' . sprintf( __( 'Last reminded %s.', 'mankai-crm' ), mankai_portal_client_date( 'short', $last ) ) : '';
}

/**
 * The confirm for a payment reminder: the email, the Pay card, the amount.
 *
 * @param array<string,mixed> $ref The item (mankai_minibrain_parse_item()).
 * @return array<string,mixed>|WP_Error An error says why the reminder would reach nobody.
 */
function mankai_minibrain_preview_pay( array $ref ) {
	$event  = mankai_portal_obligation_payment_event_key( $ref['entity_id'] );
	$money  = '';
	$name   = '';
	$record = mankai_dashboard_overview_todo_kept()['payments']['rows'] ?? array();
	foreach ( (array) $record as $rec ) {
		if ( (int) $rec['id'] === (int) $ref['entity_id'] ) {
			$money = mankai_dashboard_overview_todo_money( $rec['rem'], $rec['cur'] );
			$name  = '' !== $rec['name'] ? ' (' . $rec['name'] . ')' : '';
		}
	}
	/* translators: %s: the email's name */
	$email = sprintf( __( 'the %s email', 'mankai-crm' ), mankai_minibrain_email_label( $event ) );
	if ( '' !== $money ) {
		/* translators: 1: the email, 2: the amount, 3: the record's name in brackets or nothing */
		$email = sprintf( __( '%1$s for %2$s%3$s', 'mankai-crm' ), $email, $money, $name );
	}
	$words = mankai_minibrain_reminder_words( mankai_minibrain_reminder_plan( 'pay', $ref['entity_id'], $event ), $event, $email, __( 'a Pay card in Messages', 'mankai-crm' ) );
	if ( ! $words['reaches'] ) {
		return new WP_Error( $words['held'] ? 'held' : 'unreachable', $words['text'] );
	}
	return array(
		'title' => __( 'Send a payment reminder?', 'mankai-crm' ),
		'text'  => $words['text'] . mankai_minibrain_last_reminded( 'pay', $ref['entity_id'] ),
		'ok'    => __( 'Send reminder', 'mankai-crm' ),
	);
}

/**
 * The confirm for a reminder about the contract, the questionnaire or the retainer of a session.
 *
 * @param array<string,mixed> $ref The item.
 * @param string              $key sign, questionnaire or pay.
 * @return array<string,mixed>|WP_Error An error says why the reminder would reach nobody.
 */
function mankai_minibrain_preview_prep( array $ref, $key ) {
	if ( 'pay' === $key ) {
		$out = mankai_minibrain_preview_pay( $ref );
		if ( ! is_wp_error( $out ) ) {
			$out['title'] = __( 'Send a retainer reminder?', 'mankai-crm' );
		}
		return $out;
	}
	$sign = 'sign' === $key;
	$doc  = $sign && function_exists( 'mankai_portal_doc_get_primary_unsigned_instance' ) ? mankai_portal_doc_get_primary_unsigned_instance( $ref['entity_id'] ) : null;
	$name = is_array( $doc ) && '' !== (string) ( $doc['title'] ?? '' ) ? (string) $doc['title'] : '';
	$mail = $sign
		/* translators: %s: the document's name in quotes, or nothing */
		? sprintf( __( 'the Contract reminder email asking them to sign %s', 'mankai-crm' ), '' !== $name ? '“' . $name . '”' : __( 'the contract', 'mankai-crm' ) )
		: __( 'the Questionnaire reminder email again', 'mankai-crm' );
	$card  = $sign ? __( 'a card in Messages', 'mankai-crm' ) : __( 'the card in Messages posted again', 'mankai-crm' );
	$event = $sign ? 'document_sign_reminder' : 'questionnaire_reminder';
	$words = mankai_minibrain_reminder_words( mankai_minibrain_reminder_plan( $key, $ref['entity_id'], $event ), $event, $mail, $card );
	if ( ! $words['reaches'] ) {
		return new WP_Error( $words['held'] ? 'held' : 'unreachable', $words['text'] );
	}
	return array(
		'title' => $sign ? __( 'Send a contract reminder?', 'mankai-crm' ) : __( 'Send the questionnaire again?', 'mankai-crm' ),
		'text'  => $words['text'] . mankai_minibrain_last_reminded( $key, $ref['entity_id'] ),
		'ok'    => $sign ? __( 'Send reminder', 'mankai-crm' ) : __( 'Send again', 'mankai-crm' ),
	);
}

/**
 * The confirm for turning the automatic payment reminders on.
 *
 * @return array<string,mixed>
 */
function mankai_minibrain_preview_offer() {
	$cfg    = mankai_portal_pay_reminders_settings();
	$before = (int) ( $cfg['days_before'] ?? 0 );
	$late   = implode( ', ', array_map( 'intval', (array) ( $cfg['late_days'] ?? array() ) ) );
	return array(
		'title' => __( 'Turn on automatic reminders?', 'mankai-crm' ),
		'text'  => sprintf(
			/* translators: 1: days before the due date, 2: late days such as "3, 7, 14", 3: the oldest a payment can be and still get one */
			__( 'From now on Mankai emails clients about a payment %1$d days before it is due, on the due day, and %2$s days after. It never reminds about anything more than %3$d days late. You can change this any time in Settings.', 'mankai-crm' ),
			$before,
			'' !== $late ? $late : '3, 7, 14',
			mankai_portal_pay_reminders_max_age_days()
		),
		'ok'    => __( 'Turn on', 'mankai-crm' ),
	);
}

/**
 * Why a quote cannot be sent again right now, or null: the sender's own reasons (expired, withdrawn ...) and the
 * email's (no address, a guest who has not confirmed, the Quote sent email switched off).
 *
 * @param int $quote_id Quote post ID.
 * @return WP_Error|null
 */
function mankai_minibrain_quote_blocker( $quote_id ) {
	$quote   = function_exists( 'mankai_quote_get' ) ? mankai_quote_get( $quote_id ) : null;
	$blocked = is_array( $quote ) && function_exists( 'mankai_quote_send_blocker' ) ? mankai_quote_send_blocker( $quote ) : null;
	if ( is_wp_error( $blocked ) ) {
		return $blocked;
	}
	$first = mankai_minibrain_first_name( (string) get_post_meta( $quote_id, 'mankai_client_name', true ) );
	$first = '' !== $first ? $first : __( 'The client', 'mankai-crm' );
	$state = mankai_minibrain_email_state( 'quote_sent', sanitize_email( (string) get_post_meta( $quote_id, 'mankai_client_email', true ) ), absint( get_post_meta( $quote_id, 'mankai_client_user_id', true ) ) );
	if ( 'none' === $state ) {
		/* translators: %s: the client's first name */
		return new WP_Error( 'unreachable', sprintf( __( '%s has no email address on the quote, so it cannot be sent again.', 'mankai-crm' ), $first ) );
	}
	if ( 'held' === $state ) {
		/* translators: %s: the client's first name */
		return new WP_Error( 'held', sprintf( __( '%s has not confirmed their booking yet, so the quote cannot be emailed to them. Nothing was sent.', 'mankai-crm' ), $first ) );
	}
	if ( 'off' === $state ) {
		return new WP_Error( 'mail_off', __( 'The Quote sent email is switched off in Emails, so the quote cannot be sent again.', 'mankai-crm' ) );
	}
	return null;
}

/**
 * The confirm for sending a quote again: who gets it, and that the automatic follow-up starts over.
 *
 * @param array<string,mixed> $ref The item.
 * @return array<string,mixed>|WP_Error An error says why it cannot be sent.
 */
function mankai_minibrain_preview_quote( array $ref ) {
	$id      = $ref['entity_id'];
	$blocked = mankai_minibrain_quote_blocker( $id );
	if ( $blocked ) {
		return $blocked;
	}
	$quote = function_exists( 'mankai_quote_get' ) ? mankai_quote_get( $id ) : null;
	$total = is_array( $quote ) && function_exists( 'mankai_quote_currency' ) ? mankai_dashboard_overview_todo_money( (float) get_post_meta( $id, 'mankai_total_price', true ), mankai_quote_currency( $quote ) ) : '';
	$first = mankai_minibrain_first_name( (string) get_post_meta( $id, 'mankai_client_name', true ) );
	$first = '' !== $first ? $first : __( 'The client', 'mankai-crm' );
	$auto  = function_exists( 'mankai_portal_obligation_last_sent' ) ? (int) mankai_portal_obligation_last_sent( 'quote', $id, 'quote:' . $id ) : 0;
	/* translators: 1: the client's first name, 2: the quote's name, 3: its total */
	$text = sprintf( __( '%1$s gets the quote email again with a link to “%2$s”, %3$s.', 'mankai-crm' ), $first, (string) get_the_title( $id ), $total );
	// Sending it again restarts the automatic follow-up clock (mankai_quote_rearm_follow_up()): the follow-up goes after 3 days with no answer.
	$text .= ' ' . ( mankai_minibrain_email_is_on( 'quote_follow_up' )
		? __( 'It also restarts the automatic follow-up: if they have not answered in 3 days, the Quote follow-up email goes out again.', 'mankai-crm' )
		: __( 'The automatic follow-up is switched off in Emails, so none follows.', 'mankai-crm' ) );
	return array(
		'title' => __( 'Send the quote again?', 'mankai-crm' ),
		/* translators: %s: a date */
		'text'  => $text . ( $auto > 0 ? ' ' . sprintf( __( 'The automatic follow-up went on %s.', 'mankai-crm' ), mankai_portal_client_date( 'short', $auto ) ) : '' ),
		'ok'    => __( 'Send again', 'mankai-crm' ),
	);
}

/**
 * What an access-extended email does for a gallery: the sentence about the email.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param string $date       The new closing date, as the email words it.
 * @return string
 */
function mankai_minibrain_extend_email_line( $gallery_id, $date ) {
	$user_id = absint( get_post_meta( $gallery_id, 'mankai_client_user_id', true ) );
	$user    = $user_id ? get_userdata( $user_id ) : false;
	$state   = mankai_minibrain_email_state( 'gallery_access_extended', $user ? (string) $user->user_email : '', $user_id );
	if ( 'on' === $state ) {
		/* translators: %s: the new closing date */
		return sprintf( __( 'The client gets an email that says they have more time, until %s.', 'mankai-crm' ), $date );
	}
	if ( 'off' === $state ) {
		return __( 'Nobody is emailed: the Gallery access extended email is switched off in Emails.', 'mankai-crm' );
	}
	if ( 'held' === $state ) {
		return __( 'Nobody is emailed: the client has not confirmed their booking yet.', 'mankai-crm' );
	}
	return __( 'Nobody is emailed: this gallery has no client with an email address.', 'mankai-crm' );
}

/**
 * The confirm for giving a delivered gallery 30 more days.
 *
 * @param array<string,mixed> $ref The item.
 * @return array<string,mixed>
 */
function mankai_minibrain_preview_extend( array $ref ) {
	$date  = mankai_portal_gallery_expiry_target( $ref['entity_id'], 'extend', 30, '' );
	$label = '' !== (string) $date ? mankai_portal_gallery_expiry_label( (string) $date ) : '';
	return array(
		'title' => __( 'Give them more time?', 'mankai-crm' ),
		/* translators: %s: the new closing date */
		'text'  => sprintf( __( 'The gallery stays open until %s.', 'mankai-crm' ), $label ) . ' ' . mankai_minibrain_extend_email_line( $ref['entity_id'], $label ),
		'ok'    => __( 'Extend access', 'mankai-crm' ),
	);
}

/**
 * The confirm for a session outcome, in the words the phone uses.
 *
 * @param array<string,mixed> $ref    The item.
 * @param string              $status The status it would move to.
 * @return array<string,mixed>
 */
function mankai_minibrain_preview_outcome( array $ref, $status ) {
	$ask = mankai_mobile_status_confirm( 'session', $ref['entity_id'], $status );
	return array(
		'title'  => (string) ( $ask['title'] ?? '' ),
		'text'   => (string) ( $ask['message'] ?? '' ),
		'ok'     => (string) ( $ask['ok'] ?? __( 'Continue', 'mankai-crm' ) ),
		'cancel' => (string) ( $ask['cancel'] ?? __( 'Go back', 'mankai-crm' ) ),
		'danger' => ! empty( $ask['danger'] ),
	);
}

/**
 * The free times a session could move to in the next three weeks, the soonest first, with the lines it asks.
 *
 * @param array<string,mixed> $ref The item.
 * @return array<string,mixed> A `times` preview.
 */
function mankai_minibrain_preview_times( array $ref ) {
	$id       = (int) $ref['entity_id'];
	$type     = sanitize_key( (string) get_post_meta( $id, 'mankai_session_type', true ) );
	$duration = absint( get_post_meta( $id, 'mankai_session_duration', true ) );
	$minutes  = $duration > 0 ? $duration : ( function_exists( 'mankai_cal_session_type_default_duration' ) ? (int) mankai_cal_session_type_default_duration( $type ) : 60 );
	$slots    = array();
	$day      = new DateTimeImmutable( 'tomorrow', wp_timezone() );
	for ( $i = 0; $i < 21 && ! isset( $slots[4] ); $i++, $day = $day->modify( '+1 day' ) ) {
		foreach ( (array) mankai_cal_staff_session_slots( $day->format( 'Y-m-d' ), $type, $duration, $id ) as $slot ) {
			$start   = date_create_immutable( $day->format( 'Y-m-d' ) . ' ' . $slot['value'], wp_timezone() );
			$slots[] = array(
				'value' => $day->format( 'Y-m-d' ) . '|' . $slot['value'],
				'day'   => mankai_portal_client_date( 'weekday_short', $start ? $start->getTimestamp() : 0 ),
				/* translators: 1: start time, 2: end time */
				'range' => $start ? sprintf( _x( '%1$s to %2$s', 'a range from a start to an end', 'mankai-crm' ), mankai_portal_client_date( 'time', $start->getTimestamp() ), mankai_portal_client_date( 'time', $start->getTimestamp() + ( $minutes * MINUTE_IN_SECONDS ) ) ) : $slot['label'],
			);
			if ( isset( $slots[4] ) ) {
				break;
			}
		}
	}
	// What the session page says above Confirm for the same move (email on or off, a guest, the note in Messages).
	$notes = mankai_portal_session_reschedule_client_notes( $id );
	return array(
		'kind'     => 'times',
		'title'    => __( 'Pick a new time', 'mankai-crm' ),
		'sub'      => __( 'Free times only, buffers included.', 'mankai-crm' ),
		'ok'       => __( 'Move session', 'mankai-crm' ),
		'say_html' => esc_html( (string) ( $notes['move'] ?? '' ) ),
		'slots'    => $slots,
		'empty'    => __( 'No free time in the next three weeks. Open the calendar to find one.', 'mankai-crm' ),
	);
}

/**
 * What happens to a quick reply, as a sentence: where the client sees it and whether an email follows.
 *
 * @param string $kind  Source key.
 * @param string $first The person's first name.
 * @return string
 */
function mankai_minibrain_compose_words( $kind, $first ) {
	$sees = mankai_minibrain_email_is_on( 'conversation_missed_messages' )
		/* translators: %s: the person's first name */
		? sprintf( __( '%s sees this in the client chat. If it goes unread, the Missed messages email follows.', 'mankai-crm' ), $first )
		/* translators: %s: the person's first name */
		: sprintf( __( '%s sees this in the client chat. Nothing is emailed: the Missed messages email is switched off in Emails.', 'mankai-crm' ), $first );
	return 'inquiries' === $kind ? $sees . ' ' . __( 'The inquiry moves to Contacted.', 'mankai-crm' ) : $sees;
}

/**
 * The window a quick reply is written in: who it is for, what they last said, and what happens to the message.
 *
 * @param array<string,mixed> $ref The item.
 * @return array<string,mixed>|WP_Error A `compose` preview; an error when the reply would reach nobody.
 */
function mankai_minibrain_preview_compose( array $ref ) {
	$kind   = (string) $ref['kind'];
	$id     = (int) $ref['entity_id'];
	$target = mankai_minibrain_message_target( $kind, $id );
	$last   = '';
	$ago    = '';
	$name   = '';
	if ( $target['conversation_id'] && function_exists( 'mankai_conv_staff_query_list' ) ) {
		$list = mankai_conv_staff_query_list( '', '', 1, 1, 0, array( 'ids' => array( $target['conversation_id'] ) ) );
		$row  = (array) ( $list['rows'][0] ?? array() );
		$name = (string) ( $row['display_name'] ?? '' );
		$last = (string) ( $row['preview'] ?? '' );
		$when = mankai_dashboard_overview_todo_utc_ts( (string) ( $row['last_client_at'] ?? '' ) );
		$ago  = implode( ' · ', array_filter( array( $name, $when > 0 ? mankai_portal_time_ago( $when, time() ) : '' ) ) );
	} elseif ( in_array( $kind, array( 'inquiries', 'lead_cold' ), true ) ) {
		$name = trim( (string) get_the_title( $id ) );
		$last = mankai_minibrain_lead_message( $id );
		$ago  = $name;
	} else {
		$name = (string) get_post_meta( $id, 'mankai_client_name', true );
	}
	$first = mankai_minibrain_first_name( $name );
	$first = '' !== $first ? $first : __( 'The client', 'mankai-crm' );
	$reach = mankai_minibrain_reply_reach( $kind, $id );
	if ( ! $reach['reaches'] ) {
		/* translators: %s: the person's first name */
		return new WP_Error( 'unreachable', sprintf( __( '%s has no email address or account on file yet, so a reply cannot reach them. Nothing will be sent. Open the record to add one.', 'mankai-crm' ), $first ) );
	}
	return array(
		'kind'        => 'compose',
		/* translators: %s: the person's first name */
		'title'       => sprintf( __( 'Reply to %s', 'mankai-crm' ), $first ),
		'to'          => $first,
		'last'        => $last,
		'ago'         => $ago,
		'say_html'    => esc_html( mankai_minibrain_compose_words( $kind, $first ) ),
		/* translators: %s: the person's first name */
		'placeholder' => sprintf( __( 'Write your reply to %s…', 'mankai-crm' ), $first ),
		'ok'          => __( 'Send reply', 'mankai-crm' ),
		'open_url'    => $reach['conversation_id'] ? mankai_minibrain_thread_url( $reach['conversation_id'], 'desk' ) : '',
	);
}

/**
 * The question to ask before a way of finishing a card runs, for the way chosen.
 *
 * @param array<string,mixed> $ref The item (mankai_minibrain_parse_item()).
 * @param string              $key The way chosen (an option's key).
 * @return array<string,mixed>|WP_Error A `confirm`, `compose` or `times` preview; empty for a way that asks nothing; an error says why it cannot be done.
 */
function mankai_minibrain_preview_for( array $ref, $key ) {
	$ask = array();
	if ( 'quote_waiting' === $ref['kind'] && 'resend' === $key ) {
		$ask = mankai_minibrain_preview_quote( $ref );
		if ( is_wp_error( $ask ) ) {
			return $ask;
		}
	}
	if ( 'write' === $key ) {
		return mankai_minibrain_preview_compose( $ref );
	}
	if ( 'reschedule' === $key ) {
		return mankai_minibrain_preview_times( $ref );
	}
	if ( 'outcomes' === $ref['kind'] && in_array( $key, array( 'shoot_completed', 'no_show', 'cancelled' ), true ) ) {
		$ask = mankai_minibrain_preview_outcome( $ref, $key );
	} elseif ( 'prep' === $ref['kind'] ) {
		$ask = mankai_minibrain_preview_prep( $ref, $key );
	} elseif ( 'payments' === $ref['kind'] && 'remind' === $key ) {
		$ask = mankai_minibrain_preview_pay( $ref );
	} elseif ( 'offers' === $ref['kind'] ) {
		$ask = mankai_minibrain_preview_offer();
	} elseif ( 'gallery' === $ref['kind'] && 'extend' === $key ) {
		$ask = mankai_minibrain_preview_extend( $ref );
	}
	if ( is_wp_error( $ask ) ) {
		return $ask;
	}
	if ( ! $ask ) {
		return array();
	}
	return array(
		'kind'      => 'confirm',
		'title'     => $ask['title'],
		'body_html' => esc_html( $ask['text'] ),
		'ok'        => $ask['ok'],
		'cancel'    => $ask['cancel'] ?? __( 'Go back', 'mankai-crm' ),
		'danger'    => ! empty( $ask['danger'] ),
	);
}
