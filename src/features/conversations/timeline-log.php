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
	return function_exists( 'mankai_portal_replace_em_dashes' ) ? mankai_portal_replace_em_dashes( $text ) : $text;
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
	$fmt = function_exists( 'get_option' ) ? (string) get_option( 'time_format', 'g:i a' ) : 'g:i a';
	return function_exists( 'wp_date' ) ? (string) wp_date( $fmt, $ts ) : gmdate( $fmt, $ts );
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
