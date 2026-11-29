<?php
/**
 * Shared portal conversation components (CONTRACTS.md §6).
 *
 * The Messages page and the persistent drawer render the same markup for
 * messages, the composer, the unread divider, context chips, and states.
 * Two renderers would drift; one function cannot.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( is_readable( __DIR__ . '/ui-components.php' ) ) {
	require_once __DIR__ . '/ui-components.php';
}

/**
 * Escapes text for HTML content.
 *
 * @param string $text Text.
 * @return string
 */
function mankai_conv_portal_esc_html( $text ) {
	return function_exists( 'esc_html' ) ? esc_html( $text ) : htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

/**
 * Escapes text for an HTML attribute.
 *
 * @param string $text Text.
 * @return string
 */
function mankai_conv_portal_esc_attr( $text ) {
	return function_exists( 'esc_attr' ) ? esc_attr( $text ) : htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

/**
 * Canonical article markup for one client-visible message.
 *
 * Used by the drawer and `/account/messages/`. body_html is never rendered.
 *
 * @param array<string, mixed> $row             Message row.
 * @param int                  $conversation_id Conversation ID.
 * @param int                  $viewer_pid      Viewer participant ID.
 * @param string               $studio          Studio display name.
 * @param array|null           $prev            Previous message row used for continuation grouping, or null.
 * @return string
 */
function mankai_conv_portal_message_markup( array $row, $conversation_id, $viewer_pid, $studio, $prev = null ) {
	$kind = sanitize_key( (string) ( $row['kind'] ?? 'message' ) );
	if ( 'event' === $kind && function_exists( 'mankai_conv_log_row_html' ) ) {
		return mankai_conv_log_row_html( $row );
	}
	$type   = sanitize_key( (string) ( $row['author_type'] ?? '' ) );
	$seq    = absint( $row['seq'] ?? 0 );
	$author = function_exists( 'mankai_conv_portal_message_author_label' )
		? mankai_conv_portal_message_author_label( $row, $viewer_pid, $studio )
		: (string) ( $row['author_label'] ?? $studio );
	$when   = function_exists( 'mankai_conv_portal_format_site_time' )
		? mankai_conv_portal_format_site_time( (string) ( $row['created_at'] ?? '' ) )
		: (string) ( $row['created_at'] ?? '' );
	$body   = function_exists( 'mankai_conv_stored_message_text' ) ? mankai_conv_stored_message_text( $row ) : (string) ( $row['body_text'] ?? '' ); // An inquiry or task line stored in English reads in the language in force.
	if ( function_exists( 'mankai_portal_replace_em_dashes' ) ) {
		$body = mankai_portal_replace_em_dashes( $body );
	}
	if ( $conversation_id && $viewer_pid && function_exists( 'mankai_conv_public_message_attachments' ) ) {
		$atts = mankai_conv_public_message_attachments( $row, $conversation_id, $viewer_pid );
	} else {
		$raw  = $row['attachments'] ?? array();
		$atts = is_array( $raw ) ? $raw : array();
	}

	$is_card   = in_array( $kind, array( 'action_card', 'nudge' ), true );
	$classes   = array( 'cp-conv-msg', $is_card ? 'message-card' : 'message-human' );
	$classes[] = 'cp-conv-msg--' . ( $type ? $type : 'unknown' );
	$classes[] = 'cp-conv-msg--kind-' . ( $kind ? $kind : 'message' );
	$prev_type = is_array( $prev ) ? sanitize_key( (string) ( $prev['author_type'] ?? '' ) ) : '';
	$prev_kind = is_array( $prev ) ? sanitize_key( (string) ( $prev['kind'] ?? 'message' ) ) : '';
	if (
		is_array( $prev )
		&& $prev_type === $type
		&& $prev_kind === $kind
		&& ! in_array( $kind, array( 'action_card', 'nudge', 'note' ), true )
	) {
		$classes[] = 'cp-conv-msg--cont';
	}
	if ( 'note' === $kind ) {
		$classes[] = 'cp-conv-msg--note';
		$classes[] = 'message-note';
	}
	if ( ! $is_card && ( 'system' === $type || 'automation' === $type ) ) {
		$classes[] = 'message-system';
	}

	$ctx_type = sanitize_key( (string) ( $row['ctx_object_type'] ?? '' ) );
	$ctx_id   = absint( $row['ctx_object_id'] ?? 0 );
	$html     = '<article class="' . mankai_conv_portal_esc_attr( implode( ' ', $classes ) ) . '" data-seq="' . mankai_conv_portal_esc_attr( (string) $seq ) . '" data-kind="' . mankai_conv_portal_esc_attr( $kind ) . '" data-author-type="' . mankai_conv_portal_esc_attr( $type ? $type : 'unknown' ) . '"';
	if ( $ctx_type ) {
		$html .= ' data-ctx-type="' . mankai_conv_portal_esc_attr( $ctx_type ) . '" data-ctx-id="' . mankai_conv_portal_esc_attr( (string) $ctx_id ) . '"';
	}
	$html .= '>';
	$html .= '<header class="cp-conv-msg__meta">';
	if ( ! in_array( $type, array( 'system', 'automation' ), true ) ) {
		if ( in_array( $type, array( 'staff', 'assistant' ), true ) && function_exists( 'mankai_conv_ui_avatar_html' ) ) {
			$logo  = function_exists( 'mankai_portal_get_client_logo_url' ) ? (string) mankai_portal_get_client_logo_url( 'light' ) : '';
			$html .= mankai_conv_ui_avatar_html( $studio, 'studio:' . $studio, 'sm', 'cp-conv-msg__av', $logo );
		} elseif ( function_exists( 'mankai_conv_ui_message_avatar_html' ) ) {
			$avatar_name = $author;
			if ( function_exists( 'wp_get_current_user' ) && ( 'You' === $author || 'client' === $type ) ) {
				$me = wp_get_current_user();
				if ( $me && ! empty( $me->display_name ) ) {
					$avatar_name = (string) $me->display_name;
				}
			}
			$html .= mankai_conv_ui_message_avatar_html( $avatar_name, $row );
		}
	}
	$html .= '<span class="cp-conv-msg__author">' . mankai_conv_portal_esc_html( $author ) . '</span>';
	$html .= '<time class="cp-conv-msg__time" datetime="' . mankai_conv_portal_esc_attr( (string) ( $row['created_at'] ?? '' ) ) . '">' . mankai_conv_portal_esc_html( $when ) . '</time>';
	if ( 'note' === $kind ) {
		$note  = function_exists( 'mankai_conv_ui_note_label' ) ? mankai_conv_ui_note_label() : 'Internal note, not visible to the client';
		$html .= '<span class="cp-conv-msg__note-flag">' . mankai_conv_portal_esc_html( $note ) . '</span>';
	}
	$html .= '</header>';
	if ( in_array( $kind, array( 'action_card', 'nudge' ), true ) && function_exists( 'mankai_conv_card_thread_markup' ) ) {
		$html .= '<div class="cp-conv-msg__card">' . mankai_conv_card_thread_markup( $row, 'client' ) . '</div>';
	} else {
		if ( $atts ) {
			$html .= '<ul class="cp-conv-msg__attachments attachment">';
			foreach ( $atts as $att ) {
				if ( ! is_array( $att ) ) {
					continue;
				}
				if ( function_exists( 'mankai_conv_attachment_echo_item' ) ) {
					ob_start();
					mankai_conv_attachment_echo_item( $att );
					$html .= (string) ob_get_clean();
				}
			}
			$html .= '</ul>';
		}
		if ( '' !== $body ) {
			$html .= '<div class="cp-conv-msg__body">';
			$html .= '<div class="cp-conv-msg__text">' . mankai_conv_portal_esc_html( $body ) . '</div>';
			$html .= '</div>';
		}
	}
	$html .= '</article>';
	return $html;
}

/**
 * Unread divider. Last-read sequence is stored so this does not jump on reload.
 *
 * @return string
 */
function mankai_conv_portal_unread_divider_markup() {
	$label = function_exists( '__' ) ? __( 'New messages', 'mankai-crm' ) : 'New messages';
	return '<div class="cp-conv-unread-divider unread-divider" role="separator"><span>' . mankai_conv_portal_esc_html( $label ) . '</span></div>';
}

/**
 * Named empty / loading / error states from CONTRACTS.md §6.
 *
 * @param string $state   empty-state|loading-state|offline-state|failed-send-retry|muted-state|closed-conversation|permission-denied.
 * @param string $message Optional override.
 * @return string
 */
function mankai_conv_portal_state_markup( $state, $message = '' ) {
	if ( function_exists( 'mankai_conv_ui_state_markup' ) ) {
		return mankai_conv_ui_state_markup( $state, $message );
	}
	$state = sanitize_key( (string) $state );
	$text  = (string) $message;
	return '<div class="cp-conv-state ' . mankai_conv_portal_esc_attr( $state ) . '" data-cp-conv-state="' . mankai_conv_portal_esc_attr( $state ) . '" role="status"><p class="cp-conv-state__msg">' . mankai_conv_portal_esc_html( $text ) . '</p></div>';
}

/**
 * Thread log used by both the drawer and the full page.
 *
 * @param array<string, mixed> $args messages, conversation_id, viewer_pid, studio, last_read_seq, empty.
 * @return string
 */
function mankai_conv_portal_thread_log_markup( array $args ) {
	$messages        = isset( $args['messages'] ) && is_array( $args['messages'] ) ? $args['messages'] : array();
	$conversation_id = absint( $args['conversation_id'] ?? 0 );
	$viewer_pid      = absint( $args['viewer_pid'] ?? 0 );
	$studio          = (string) ( $args['studio'] ?? '' );
	$last_read_seq   = absint( $args['last_read_seq'] ?? 0 );
	$empty           = (string) ( $args['empty'] ?? '' );
	if ( '' === $empty ) {
		$empty = function_exists( '__' ) ? __( 'No messages yet. Write a note below to start the conversation.', 'mankai-crm' ) : 'No messages yet. Write a note below to start the conversation.';
	}

	$html  = function_exists( 'mankai_conv_ui_live_region_markup' ) ? mankai_conv_ui_live_region_markup() : '';
	$html .= '<div class="cp-conv-thread__log" id="cp-conv-thread-log" role="log">';
	if ( $messages ) {
		$divider_done = $last_read_seq < 1;
		$prev_msg     = null;
		$prev_day     = '';
		foreach ( $messages as $msg ) {
			if ( ! is_array( $msg ) ) {
				continue;
			}
			if ( function_exists( 'mankai_conv_ui_day_label' ) && function_exists( 'mankai_conv_ui_day_divider_markup' ) ) {
				$day = mankai_conv_ui_day_label( (string) ( $msg['created_at'] ?? '' ) );
				if ( '' !== $day && $day !== $prev_day ) {
					$html    .= mankai_conv_ui_day_divider_markup( $day );
					$prev_day = $day;
				}
			}
			$seq = absint( $msg['seq'] ?? 0 );
			if ( ! $divider_done && $seq > $last_read_seq ) {
				$html        .= mankai_conv_portal_unread_divider_markup();
				$divider_done = true;
			}
			$html    .= mankai_conv_portal_message_markup( $msg, $conversation_id, $viewer_pid, $studio, $prev_msg );
			$prev_msg = $msg;
		}
	} else {
		$html .= '<p class="cp-conv-thread__empty empty-state">' . mankai_conv_portal_esc_html( $empty ) . '</p>';
	}
	$html .= '</div>';
	return $html;
}

/**
 * Composer used by both surfaces. Same ids so one poller can bind.
 *
 * @param array<string, mixed> $args conversation_id, action, disabled, context.
 * @return string
 */
function mankai_conv_portal_composer_markup( array $args ) {
	ob_start();
	mankai_conv_portal_echo_composer( $args );
	return (string) ob_get_clean();
}

/**
 * Print the composer used by both surfaces. Same ids so one poller can bind.
 *
 * @param array<string, mixed> $args conversation_id, action, disabled, context, hint.
 * @return void
 */
function mankai_conv_portal_echo_composer( array $args ) {
	$conversation_id = absint( $args['conversation_id'] ?? 0 );
	$action          = (string) ( $args['action'] ?? '' );
	$disabled        = ! empty( $args['disabled'] );
	$context         = isset( $args['context'] ) && is_array( $args['context'] ) ? $args['context'] : null;
	$accept          = function_exists( 'mankai_conv_attachment_accept_attr' ) ? mankai_conv_attachment_accept_attr() : '.jpg,.jpeg,.png,.pdf';
	$reply           = __( 'Reply', 'mankai-crm' );
	$placeholder     = __( 'Write a message…', 'mankai-crm' );
	$attach          = __( 'Attach files', 'mankai-crm' );
	$send            = __( 'Send', 'mankai-crm' );
	$dis_attr        = $disabled ? ' disabled' : '';

	echo '<div class="composer-wrap">';
	echo '<form class="cp-conv-reply composer is-reply" id="cp-conv-reply" action="' . esc_url( $action ) . '" method="post" data-composer-mode="message">';
	echo '<div class="cp-conv-reply__context" data-cp-conv-context-slot="1" hidden';
	if ( is_array( $context ) ) {
		echo ' data-object-type="' . esc_attr( sanitize_key( (string) ( $context['object_type'] ?? '' ) ) ) . '"';
		echo ' data-object-id="' . esc_attr( (string) absint( $context['object_id'] ?? 0 ) ) . '"';
		echo ' data-route="' . esc_attr( sanitize_key( (string) ( $context['route'] ?? '' ) ) ) . '"';
	}
	echo '></div>';
	echo '<ul class="cp-conv-reply__pending" data-cp-conv-pending="1" hidden></ul>';
	echo '<div class="composer__drop" data-cp-conv-drop="1">';
	echo '<label class="screen-reader-text" for="cp-conv-reply-body">' . esc_html( $reply ) . '</label>';
	echo '<textarea id="cp-conv-reply-body" name="body_text" class="cp-conv-reply__input composer__input" rows="2" placeholder="' . esc_attr( $placeholder ) . '"' . esc_attr( $dis_attr ) . '></textarea>';
	// Files go up only through the script (cp-conversation-poll.js uploads each one as it is picked), so the file input
	// prints switched off and the script turns it on; the attach button shows once the script has bound the form
	// (data-cp-poll-bound, portal-messages.css). A reply sent without the script has no files to drop.
	echo '<input id="cp-conv-reply-files" class="cp-conv-reply__file" type="file" name="attachments[]" multiple accept="' . esc_attr( $accept ) . '" style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);border:0;" disabled />';
	echo '<div class="composer__bar">';
	echo '<label class="composer__tool composer__tool--icon" for="cp-conv-reply-files" title="' . esc_attr( $attach ) . '">';
	echo '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true" style="width:15px;height:15px;display:block;flex-shrink:0;"><path d="m20 11.5-7.8 7.8a5 5 0 0 1-7-7l8.2-8.2a3.3 3.3 0 0 1 4.7 4.7l-8.2 8.1a1.7 1.7 0 0 1-2.4-2.4l7.6-7.5"/></svg>';
	echo '<span class="screen-reader-text">' . esc_html( $attach ) . '</span>';
	echo '</label>';
	echo '<button type="submit" class="composer__send" data-cp-conv-kind="message" aria-label="' . esc_attr( $send ) . '"' . esc_attr( $dis_attr ) . '>';
	echo '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true" style="width:16px;height:16px;display:block;"><path d="M12 19V5.5"/><path d="m5.5 11.5 6.5-6 6.5 6"/></svg>';
	echo '</button>';
	echo '</div></div>';
	echo '<p class="cp-conv-reply__error" id="cp-conv-reply-error" hidden></p>';
	echo '<input type="hidden" name="conversation_id" value="' . esc_attr( (string) $conversation_id ) . '" />';
	$csrf = ( $conversation_id && function_exists( 'mankai_conv_csrf_token' ) ) ? mankai_conv_csrf_token( $conversation_id ) : '';
	if ( '' !== $csrf ) {
		echo '<input type="hidden" name="csrf" value="' . esc_attr( $csrf ) . '" />';
	}
	echo '</form>';
	$hint = isset( $args['hint'] ) ? sanitize_text_field( (string) $args['hint'] ) : '';
	if ( '' !== $hint ) {
		echo '<p class="cp-conv-reply__hint">' . esc_html( $hint ) . '</p>';
	}
	echo '</div>';
}

/**
 * Shared thread root attributes, as name => value, so the poller binds the same way on both views.
 *
 * @param array<string, mixed> $args conversation_id, last_seq, last_read_seq, poll (auto|manual), csrf.
 * @return array<string,string>
 */
function mankai_conv_portal_thread_root_attr_values( array $args ) {
	$id        = absint( $args['conversation_id'] ?? 0 );
	$last_seq  = absint( $args['last_seq'] ?? 0 );
	$last_read = absint( $args['last_read_seq'] ?? 0 );
	$poll      = sanitize_key( (string) ( $args['poll'] ?? 'auto' ) );
	$csrf      = isset( $args['csrf'] ) ? (string) $args['csrf'] : '';
	if ( '' === $csrf && $id && function_exists( 'mankai_conv_csrf_token' ) ) {
		$csrf = mankai_conv_csrf_token( $id );
	}
	if ( ! in_array( $poll, array( 'auto', 'manual' ), true ) ) {
		$poll = 'auto';
	}
	return array(
		'class'                => 'cp-conv-thread cp-conv-surface',
		'data-cp-conv-thread'  => '1',
		'data-cp-conv-persist' => '1',
		'data-cp-conv-poll'    => $poll,
		'data-conversation-id' => (string) $id,
		'data-since-seq'       => (string) $last_seq,
		'data-last-read-seq'   => (string) $last_read,
		'data-csrf'            => $csrf,
	);
}

/**
 * Shared thread root attributes so the poller binds the same way on both views.
 *
 * @param array<string, mixed> $args conversation_id, last_seq, last_read_seq, poll (auto|manual).
 * @return string Escaped attribute string.
 */
function mankai_conv_portal_thread_root_attrs( array $args ) {
	$out = array();
	foreach ( mankai_conv_portal_thread_root_attr_values( $args ) as $name => $value ) {
		$out[] = $name . '="' . mankai_conv_portal_esc_attr( $value ) . '"';
	}
	return implode( ' ', $out );
}
