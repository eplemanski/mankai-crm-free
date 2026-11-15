<?php
/**
 * Staff Messages workspace pane: what the right-hand pane loads and prints around its thread.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mankai_conv_allowed_html' ) ) {
	require_once __DIR__ . '/allowed-html.php';
}

/**
 * Loads what the pane needs: the participants (with the viewer added), the newest messages and the highest seq.
 *
 * @param int $conversation_id Conversation ID.
 * @return array{participants: array, self_pid: int, messages: array, last_seq: int}
 */
function mankai_conv_staff_workspace_pane_load( $conversation_id ) {
	$participants = function_exists( 'mankai_conv_get_participants' ) ? mankai_conv_get_participants( $conversation_id ) : array();
	$self_pid     = function_exists( 'mankai_conv_staff_ensure_self_participant' ) ? mankai_conv_staff_ensure_self_participant( $conversation_id ) : 0;
	if ( $self_pid && function_exists( 'mankai_conv_get_participants' ) ) {
		$participants = mankai_conv_get_participants( $conversation_id );
	}
	$messages = function_exists( 'mankai_conv_get_messages' )
		? mankai_conv_get_messages(
			$conversation_id,
			array(
				'audience' => 'staff',
				'limit'    => 100,
			)
		)
		: array();
	$last_seq = 0;
	foreach ( $messages as $msg ) {
		$seq = absint( $msg['seq'] ?? 0 );
		if ( $seq > $last_seq ) {
			$last_seq = $seq;
		}
	}

	return array(
		'participants' => $participants,
		'self_pid'     => $self_pid,
		'messages'     => $messages,
		'last_seq'     => $last_seq,
	);
}

/**
 * Works out the presence line under the contact name and whether the client is in the chat right now.
 *
 * @param array $participants Participants.
 * @return array{presence: string, is_online: bool}
 */
function mankai_conv_staff_workspace_pane_presence( $participants ) {
	$last_seen = function_exists( 'mankai_conv_staff_client_last_seen' ) ? mankai_conv_staff_client_last_seen( $participants ) : '';
	$presence  = function_exists( 'mankai_conv_staff_presence_label' )
		? mankai_conv_staff_presence_label( $last_seen )
		: '';
	// "unknown" reads like a bug in the header; the client's email is useful.
	if ( __( 'unknown', 'mankai-crm' ) === $presence ) {
		$presence = '';
		foreach ( $participants as $part_row ) {
			if ( is_array( $part_row ) && 'client' === (string) ( $part_row['party_type'] ?? '' ) && '' !== trim( (string) ( $part_row['contact_email'] ?? '' ) ) ) {
				$presence = sanitize_email( (string) $part_row['contact_email'] );
				break;
			}
		}
	}
	$is_online = false;
	if ( '' !== trim( (string) $last_seen ) ) {
		$seen_ts   = strtotime( trim( (string) $last_seen ) . ' UTC' );
		$window    = defined( 'MANKAI_CONV_PRESENCE_WINDOW' ) ? (int) MANKAI_CONV_PRESENCE_WINDOW : 90;
		$is_online = $seen_ts && ( time() - $seen_ts ) <= $window;
	}

	return array(
		'presence'  => $presence,
		'is_online' => $is_online,
	);
}

/**
 * Echoes the pane header: avatar, presence dot, name, identity chip and the Details button.
 *
 * @param array<string, mixed> $conversation    Conversation row.
 * @param int                  $conversation_id Conversation ID.
 * @param string               $contact_name    Contact display name.
 * @param string               $presence        Presence line.
 * @param bool                 $is_online       Whether the client is in the chat right now.
 * @param string               $identity_state  Conversation identity_state.
 * @return void
 */
function mankai_conv_staff_workspace_pane_echo_header( $conversation, $conversation_id, $contact_name, $presence, $is_online, $identity_state ) {
	echo '<header class="thread-header cp-conv-workspace__header">';
	echo '<div class="cp-conv-workspace__header-id">';
	echo '<span class="cp-conv-workspace__header-avatar">';
	if ( function_exists( 'mankai_conv_ui_avatar_html' ) ) {
		echo wp_kses( mankai_conv_ui_avatar_html( $contact_name, $contact_name . '#' . $conversation_id, 'lg' ), mankai_conv_allowed_html() );
	}
	echo '<span class="cp-conv-presence-dot' . ( $is_online ? ' is-online' : '' ) . '"></span>';
	echo '</span>';
	echo '<div class="cp-conv-workspace__header-text">';
	echo '<h2 class="cp-conv-workspace__title">' . esc_html( $contact_name ) . '</h2>';
	if ( '' !== $identity_state && function_exists( 'mankai_conv_staff_identity_chip_html' ) ) {
		echo wp_kses( mankai_conv_staff_identity_chip_html( $identity_state, $conversation ), mankai_conv_allowed_html() );
	}
	echo '<p class="cp-conv-workspace__presence" data-cp-conv-presence="1">' . esc_html( $presence ) . '</p>';
	echo '</div>';
	echo '</div>';
	echo '<div class="cp-conv-workspace__header-actions">';
	// No status switcher: ending and reopening live in Details, where the
	// close-or-archive rule can explain itself.
	echo '<button type="button" class="cp-conv-pillbtn" data-cp-conv-drawer="1">';
	echo '<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><rect x="3.5" y="4.5" width="17" height="15" rx="2.5"/><path d="M14.5 4.5v15"/></svg>';
	echo '<span>' . esc_html__( 'Details', 'mankai-crm' ) . '</span>';
	echo '</button>';
	echo '</div></header>';
}

/**
 * Echoes the message log: day dividers, one row per message and the "Seen" mark on the last staff message.
 *
 * @param array  $messages        Messages, oldest first.
 * @param array  $participants    Participants.
 * @param string $identity_state  Conversation identity_state.
 * @param int    $conversation_id Conversation ID.
 * @param int    $self_pid        Viewer participant ID.
 * @return void
 */
function mankai_conv_staff_workspace_pane_echo_log( $messages, $participants, $identity_state, $conversation_id, $self_pid ) {
	echo '<div class="cp-conv-thread__log" id="cp-conv-thread-log" role="log">';
	if ( $messages ) {
		$client_read_seq = 0;
		foreach ( $participants as $part ) {
			if ( 'client' === (string) ( $part['party_type'] ?? '' ) && empty( $part['revoked_at'] ) ) {
				$client_read_seq = max( $client_read_seq, absint( $part['last_read_seq'] ?? 0 ) );
			}
		}
		$last_staff_seq = 0;
		foreach ( $messages as $msg ) {
			if ( is_array( $msg ) && 'staff' === (string) ( $msg['author_type'] ?? '' ) && 'message' === (string) ( $msg['kind'] ?? '' ) ) {
				$last_staff_seq = max( $last_staff_seq, absint( $msg['seq'] ?? 0 ) );
			}
		}
		$prev     = null;
		$prev_day = '';
		foreach ( $messages as $msg ) {
			if ( ! is_array( $msg ) ) {
				continue;
			}
			if ( function_exists( 'mankai_conv_ui_day_label' ) && function_exists( 'mankai_conv_ui_day_divider_markup' ) ) {
				$day = mankai_conv_ui_day_label( (string) ( $msg['created_at'] ?? '' ) );
				if ( '' !== $day && $day !== $prev_day ) {
					echo wp_kses( mankai_conv_ui_day_divider_markup( $day ), mankai_conv_allowed_html() );
					$prev_day = $day;
				}
			}
			$msg['_identity_state'] = $identity_state;
			$msg['_prev']           = $prev;
			$seq                    = absint( $msg['seq'] ?? 0 );
			if ( $seq && $seq === $last_staff_seq && $client_read_seq >= $seq ) {
				$msg['_seen'] = true;
			}
			if ( function_exists( 'mankai_conv_staff_echo_message_row' ) ) {
				mankai_conv_staff_echo_message_row( $msg, $participants, $conversation_id, $self_pid );
			}
			$prev = $msg;
		}
	} else {
		echo '<p class="cp-conv-thread__empty empty-state">' . esc_html__( 'No messages yet.', 'mankai-crm' ) . '</p>';
	}
	echo '</div>';
}

/**
 * Echoes the read-only footer of a closed or archived thread (with the Reopen button for a closed one).
 *
 * @param string $status          Conversation status, "closed" or "archived".
 * @param string $thread_url      POST target.
 * @param int    $conversation_id Conversation ID.
 * @return void
 */
function mankai_conv_staff_workspace_pane_echo_ended( $status, $thread_url, $conversation_id ) {
	echo '<div class="composer-wrap cp-conv-workspace__ended-wrap">';
	echo '<div class="cp-conv-workspace__ended" role="status">';
	if ( 'archived' === $status ) {
		echo '<span class="cp-conv-workspace__ended-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4.5h16v3.5H4zM5.5 8v10.5A1.5 1.5 0 0 0 7 20h10a1.5 1.5 0 0 0 1.5-1.5V8M10 12h4"/></svg></span>';
		echo '<p class="cp-conv-workspace__ended-title">' . esc_html__( 'This chat was archived', 'mankai-crm' ) . '</p>';
		echo '<p class="cp-conv-workspace__ended-text">' . esc_html__( 'Guests start a new chat instead of reopening an old one. It stays here as a record.', 'mankai-crm' ) . '</p>';
	} else {
		echo '<span class="cp-conv-workspace__ended-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M7.5 11V8a4.5 4.5 0 0 1 9 0v3M5.5 11h13v9h-13z"/></svg></span>';
		echo '<p class="cp-conv-workspace__ended-title">' . esc_html__( 'This conversation is closed', 'mankai-crm' ) . '</p>';
		echo '<p class="cp-conv-workspace__ended-text">' . esc_html__( 'Reopen it to send a message.', 'mankai-crm' ) . '</p>';
		echo '<form method="post" action="' . esc_url( $thread_url ) . '">';
		if ( function_exists( 'wp_nonce_field' ) ) {
			wp_nonce_field( 'mankai_conv_staff_thread_' . $conversation_id );
		}
		echo '<input type="hidden" name="cp_conv_staff_action" value="reopen" />';
		echo '<button type="submit" class="cp-conv-workspace__ended-btn">' . esc_html__( 'Reopen conversation', 'mankai-crm' ) . '</button>';
		echo '</form>';
	}
	echo '</div></div>';
}
