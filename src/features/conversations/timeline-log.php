<?php
/**
 * Log lines in a Messages thread: what happened, without anyone typing it.
 * A task done or cancelled, a contract signed, a payment recorded, a reminder
 * or notice emailed. Shown to staff and client alike as one quiet centred line
 * with an icon and the time, so the thread reads as a chat and a timeline.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/timeline-stored-formats.php';

/**
 * Icon and colour family for a log line.
 *
 * @param string $event_type Message event_type.
 * @return string done|closed|mail|money|sign|booked|info
 */
function mankai_conv_log_tone( $event_type ) {
	$map = array(
		'card_completed' => 'done',
		'approved'       => 'done',
		'submitted'      => 'done',
		'card_cancelled' => 'closed',
		'emailed'        => 'mail',
		'paid'           => 'money',
		'signed'         => 'sign',
		'booked'         => 'booked',
	);
	return $map[ sanitize_key( (string) $event_type ) ] ?? 'info';
}

/**
 * Plain-text line for an event message.
 *
 * @param array<string,mixed> $row Message row (kind = event).
 * @return string
 */
function mankai_conv_log_text( array $row ) {
	$type = sanitize_key( (string) ( $row['event_type'] ?? '' ) );
	$card = null;
	if ( in_array( $type, array( 'card_completed', 'card_cancelled' ), true ) && function_exists( 'mankai_conv_card_get' ) ) {
		$card = mankai_conv_card_get( absint( $row['action_card_id'] ?? 0 ) );
	}
	if ( is_array( $card ) ) {
		$state = ( 'card_completed' === $type ) ? 'completed' : 'cancelled';
		$what  = function_exists( 'mankai_conv_card_heading' ) ? mankai_conv_card_heading( $card, (string) ( $card['action_type'] ?? '' ) ) : (string) ( $card['title'] ?? '' );
		/* translators: 1: Done, Paid, Signed or Cancelled, 2: the task */
		return sprintf( __( '%1$s: %2$s', 'mankai-crm' ), mankai_conv_card_state_label( $state, (string) ( $card['action_type'] ?? '' ) ), sanitize_text_field( $what ) );
	}
	$text = sanitize_text_field( (string) ( $row['ctx_title'] ?? '' ) );
	if ( '' === $text ) {
		$text = sanitize_text_field( (string) ( $row['body_text'] ?? '' ) );
	}
	$text = mankai_conv_log_stored_text( $type, $text );
	return function_exists( 'mankai_portal_replace_em_dashes' ) ? mankai_portal_replace_em_dashes( $text ) : $text;
}

/**
 * The line an event was stored as, in the language in force: a writer's own line (timeline-stored-formats.php), or a
 * task's finish ("Bring a blanket: Done") with its last word translated. For a task the card
 * is gone, so the stored line is all there is; the English word at its end is one of the state words
 * mankai_conv_card_state_label() gives. Any other line comes back as it was.
 *
 * @param string $event_type The message's event type.
 * @param string $text       The stored line.
 * @return string
 */
function mankai_conv_log_stored_text( $event_type, $text ) {
	$text = (string) $text;
	// An emailed notice, a chat join or leave, a payment, booking, approval or signature: one of the writers' own lines.
	if ( in_array( $event_type, mankai_conv_log_stored_event_types(), true ) && function_exists( 'mankai_stored_text_translate' ) ) {
		$read = mankai_stored_text_translate( $text, mankai_conv_log_event_formats() );
		return '' !== $read ? $read : $text;
	}
	if ( ! in_array( $event_type, array( 'card_completed', 'card_cancelled' ), true ) || 1 !== preg_match( '/^(.*?)(?:: |^)([^:]+)$/su', $text, $m ) ) {
		return $text;
	}
	$stored = trim( $m[2] );
	$word   = mankai_stored_text_word( 'card_state', $stored );
	return $stored === $word ? $text : $m[1] . ( '' !== $m[1] ? ': ' : '' ) . $word;
}

/**
 * The text of a message as the language in force reads it: a task's finish and the labels of an inquiry a form stored as one
 * text ("Name: Dana Email: ...") were written in English; any other message keeps its text.
 *
 * @param array<string,mixed> $row Message row.
 * @return string
 */
function mankai_conv_stored_message_text( array $row ) {
	$text = (string) ( $row['body_text'] ?? '' );
	if ( 'event' === ( $row['kind'] ?? '' ) ) {
		return mankai_conv_log_stored_text( sanitize_key( (string) ( $row['event_type'] ?? '' ) ), $text );
	}
	if ( 'message' === ( $row['kind'] ?? 'message' ) && in_array( sanitize_key( (string) ( $row['ctx_surface'] ?? '' ) ), array( 'form', 'booking' ), true ) && 'client' === ( $row['author_type'] ?? 'client' ) ) {
		return mankai_conv_inquiry_text( $text );
	}
	return $text;
}

/**
 * An inquiry a form stored as lines of "Label: value" (mankai_conv_inbound_format_fields()), with the labels the form
 * itself has in the language in force. Each label is read once, from the start of a line; custom fields keep their name.
 *
 * @param string $text The stored text.
 * @return string
 */
function mankai_conv_inquiry_text( $text ) {
	$labels = array(
		'Name'    => __( 'Name', 'mankai-crm' ),
		'Email'   => __( 'Email', 'mankai-crm' ),
		'Phone'   => __( 'Phone', 'mankai-crm' ),
		'Message' => __( 'Message', 'mankai-crm' ),
	);
	$lines  = explode( "\n", (string) $text );
	foreach ( $lines as $at => $line ) {
		$colon = strpos( $line, ': ' );
		$label = false === $colon ? '' : substr( $line, 0, $colon );
		if ( isset( $labels[ $label ] ) ) {
			$lines[ $at ] = $labels[ $label ] . substr( $line, $colon );
			unset( $labels[ $label ] );
		}
	}
	return implode( "\n", $lines );
}

/**
 * Time of day for a log line, in the site's timezone and format.
 *
 * @param string $created_at UTC datetime.
 * @return string
 */
function mankai_conv_log_time( $created_at ) {
	$ts = strtotime( (string) $created_at . ' UTC' );
	if ( ! $ts ) {
		return '';
	}
	return mankai_portal_client_date( 'time', $ts );
}

/**
 * Inner markup of one log line.
 *
 * @param array<string,mixed> $row Message row (kind = event).
 * @return string
 */
function mankai_conv_log_line_html( array $row ) {
	$icons = array(
		'done'   => '<path d="m6.5 12.5 3.6 3.6 7.4-7.6"/>',
		'closed' => '<path d="m7.5 7.5 9 9M16.5 7.5l-9 9"/>',
		'mail'   => '<rect x="3.5" y="6" width="17" height="12" rx="2"/><path d="m4 7 8 6 8-6"/>',
		'money'  => '<rect x="4" y="6.5" width="16" height="11" rx="2"/><path d="M4 10h16M7.5 14.2h3"/>',
		'sign'   => '<path d="M4 16.5 14.2 6.3a1.8 1.8 0 0 1 2.5 2.5L6.5 19H4v-2.5Z"/>',
		'booked' => '<path d="M5.5 7.5h13v11h-13z"/><path d="M5.5 10.5h13M8.5 5.5v3M15.5 5.5v3"/>',
		'info'   => '<circle cx="12" cy="12" r="7.5"/><path d="M12 11v4.5M12 8.2v.1"/>',
	);
	$tone  = mankai_conv_log_tone( (string) ( $row['event_type'] ?? '' ) );
	$text  = mankai_conv_log_text( $row );
	$time  = mankai_conv_log_time( (string) ( $row['created_at'] ?? '' ) );
	$out   = '<div class="cp-conv-log cp-conv-log--' . esc_attr( $tone ) . '" data-event-type="' . esc_attr( sanitize_key( (string) ( $row['event_type'] ?? '' ) ) ) . '">';
	$out  .= '<span class="cp-conv-log__icon" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">' . $icons[ $tone ] . '</svg></span>';
	$out  .= '<span class="cp-conv-log__text">' . esc_html( $text ) . '</span>';
	if ( '' !== $time ) {
		$out .= '<time class="cp-conv-log__time" datetime="' . esc_attr( (string) ( $row['created_at'] ?? '' ) ) . '">' . esc_html( $time ) . '</time>';
	}
	return $out . '</div>';
}

/**
 * A whole thread row for an event message (no author header: the line says it all).
 *
 * @param array<string,mixed> $row Message row (kind = event).
 * @return string
 */
function mankai_conv_log_row_html( array $row ) {
	$seq = absint( $row['seq'] ?? 0 );
	return '<article class="cp-conv-msg cp-conv-msg--system cp-conv-msg--kind-event message-system cp-conv-msg--log" data-seq="' . esc_attr( (string) $seq )
		. '" data-kind="event" data-author-type="' . esc_attr( sanitize_key( (string) ( $row['author_type'] ?? 'system' ) ) ) . '">'
		. mankai_conv_log_line_html( $row ) . '</article>';
}
