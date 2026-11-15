<?php
/**
 * The phone thread's message rows as markup: the page prints them when the thread opens, and "Load older messages"
 * gets more of the same rows back from mankai_mobile_ajax_older_messages() (src/mobile/ajax.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Desktop card or log markup for one staff row. Ordinary messages return ''.
 *
 * @param array<string,mixed> $row Message row.
 * @return string
 */
function mankai_mobile_inbox_thread_special_html( array $row ) {
	$kind = sanitize_key( (string) ( $row['kind'] ?? 'message' ) );
	if ( 'event' === $kind && function_exists( 'mankai_conv_log_row_html' ) ) {
		return mankai_conv_log_row_html( $row );
	}
	if ( ! in_array( $kind, array( 'action_card', 'nudge' ), true ) || ! function_exists( 'mankai_conv_card_thread_markup' ) ) {
		return '';
	}
	$type  = sanitize_key( (string) ( $row['author_type'] ?? '' ) );
	$seq   = absint( $row['seq'] ?? 0 );
	$html  = '<article class="cp-conv-msg cp-conv-msg--' . esc_attr( $type ? $type : 'unknown' ) . ' cp-conv-msg--kind-' . esc_attr( $kind ) . ' message-card" data-seq="' . esc_attr( (string) $seq ) . '" data-kind="' . esc_attr( $kind ) . '" data-author-type="' . esc_attr( $type ? $type : 'unknown' ) . '">';
	$html .= '<div class="cp-conv-msg__card">' . mankai_conv_card_thread_markup( $row, 'staff' ) . '</div>';
	return $html . '</article>';
}

/**
 * One file attached to a message, as a tile: a picture shows itself and opens full size, any other file shows its name and
 * size and opens (downloads). The links are the signed addresses the desktop thread uses; a file that was removed says so.
 *
 * @param array<string,mixed> $att One item from mankai_conv_public_message_attachments().
 * @return string
 */
function mankai_mobile_inbox_thread_attachment_html( array $att ) {
	$name = (string) ( $att['filename'] ?? '' );
	if ( ! empty( $att['unavailable'] ) ) {
		$gone = ! empty( $att['is_image'] ) ? __( 'Image unavailable', 'mankai-crm' ) : __( 'File unavailable', 'mankai-crm' );
		return '<span class="cpm-bubble__attachment">' . esc_html( $gone ) . '</span>';
	}
	$url     = (string) ( $att['url'] ?? '' );
	$preview = (string) ( $att['preview_url'] ?? '' );
	$size    = (string) ( $att['size_label'] ?? '' );
	$inner   = '' !== $preview
		? '<img src="' . esc_url( $preview ) . '" alt="' . esc_attr( $name ) . '" loading="lazy" />'
		: esc_html( '' !== $size ? $name . ' (' . $size . ')' : $name );
	if ( '' === $url ) {
		return '<span class="cpm-bubble__attachment">' . $inner . '</span>';
	}
	return '<a class="cpm-bubble__attachment" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . $inner . '</a>';
}

/**
 * The files attached to one stored message, as the list under its bubble header ('' when it has none). The links
 * are signed for the signed-in staff member's own place in the conversation, as on the desktop thread.
 *
 * @param array<string,mixed> $row The stored message row.
 * @return string Markup.
 */
function mankai_mobile_inbox_thread_attachments_html( array $row ) {
	$conversation_id = absint( $row['conversation_id'] ?? 0 );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_public_message_attachments' ) || ! function_exists( 'mankai_conv_staff_ensure_self_participant' ) ) {
		return '';
	}
	static $viewer = array();
	if ( ! isset( $viewer[ $conversation_id ] ) ) {
		$viewer[ $conversation_id ] = absint( mankai_conv_staff_ensure_self_participant( $conversation_id ) );
	}
	$items = '';
	foreach ( mankai_conv_public_message_attachments( $row, $conversation_id, $viewer[ $conversation_id ] ) as $att ) {
		$items .= '<li>' . mankai_mobile_inbox_thread_attachment_html( (array) $att ) . '</li>';
	}
	return '' === $items ? '' : '<ul class="cpm-bubble__attachments">' . $items . '</ul>';
}

/**
 * The bubble for one ordinary message: who sent it, when, the files it carries and the cleaned body. An internal note
 * is its own yellow bubble with dark text (the sent bubble's white text on that yellow was unreadable).
 *
 * @param array<string,mixed> $msg              Record from mankai_mobile_communications_message_records().
 * @param string              $attachments_html The message's files, from mankai_mobile_inbox_thread_attachments_html().
 * @return string
 */
function mankai_mobile_inbox_thread_bubble_html( array $msg, $attachments_html = '' ) {
	$dir        = sanitize_key( (string) ( $msg['direction'] ?? 'inbound' ) );
	$is_out     = ( 'outbound' === $dir );
	$note       = ! empty( $msg['is_note'] );
	$sender     = (string) ( $msg['sender'] ?? '' );
	$date       = (string) ( $msg['date_label'] ?? '' );
	$bubble_cls = 'cpm-bubble' . ( $is_out ? ' cpm-bubble--sent' : ' cpm-bubble--received' );
	if ( $note ) {
		$bubble_cls = 'cpm-bubble cpm-bubble--note';
	}
	$html = '<article class="' . esc_attr( $bubble_cls ) . '"><div class="cpm-bubble__header">';
	if ( ! $is_out && $sender ) {
		$avatar = function_exists( 'mankai_ui_person_avatar_html' ) ? mankai_ui_person_avatar_html( $sender, $sender, 'sm' ) : esc_html( mb_substr( $sender, 0, 1 ) );
		$html  .= '<span class="cpm-bubble__avatar" aria-hidden="true">' . $avatar . '</span>';
	}
	$html .= '<div class="cpm-bubble__meta">';
	$html .= $sender ? '<span class="cpm-bubble__sender">' . esc_html( $sender ) . '</span>' : '';
	$html .= $date ? '<span class="cpm-bubble__date">' . esc_html( $date ) . '</span>' : '';
	$html .= '</div>';
	$html .= $note ? '<span class="cpm-bubble__badge">' . esc_html__( 'Note', 'mankai-crm' ) . '</span>' : '';
	$html .= '</div>' . $attachments_html . '<div class="cpm-bubble__body">' . ( $msg['body_html'] ?? '' ) . '</div></article>';
	return $html;
}

/**
 * The thread's message rows, oldest first: a divider when the subject changed, a task card or log line for the rows
 * that are one, a bubble for the rest.
 *
 * @param array<int, array<string,mixed>> $records Records from mankai_mobile_communications_message_records().
 * @param array<int, array<string,mixed>> $by_id   The stored rows by message id (cards and log lines read their own fields).
 * @return string Markup. The bodies in it were cleaned with wp_kses_post() when the records were made.
 */
function mankai_mobile_inbox_thread_rows_html( array $records, array $by_id ) {
	$html = '';
	foreach ( $records as $msg ) {
		if ( ! is_array( $msg ) ) {
			continue;
		}
		$subject_div = (string) ( $msg['subject_divider'] ?? '' );
		if ( '' !== $subject_div ) {
			/* translators: %s: the new subject line. */
			$subject_label = sprintf( __( 'Subject changed to: %s', 'mankai-crm' ), $subject_div );
			$html         .= '<div class="cpm-subject-divider" aria-label="' . esc_attr( $subject_label ) . '"><span class="cpm-subject-divider__line"></span>'
				. '<span class="cpm-subject-divider__text">' . esc_html( $subject_div ) . '</span><span class="cpm-subject-divider__line"></span></div>';
		}
		$row     = $by_id[ (int) ( $msg['id'] ?? 0 ) ] ?? null;
		$special = is_array( $row ) ? mankai_mobile_inbox_thread_special_html( $row ) : '';
		$html   .= '' !== $special ? $special : mankai_mobile_inbox_thread_bubble_html( $msg, is_array( $row ) ? mankai_mobile_inbox_thread_attachments_html( $row ) : '' );
	}
	return $html;
}
