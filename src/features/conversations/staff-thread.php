<?php
/**
 * Staff conversation thread at /mkportal/conversations/{id}/.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mankai_conv_allowed_html' ) ) {
	require_once __DIR__ . '/allowed-html.php';
}

if ( ! function_exists( 'mankai_conv_ui_message_avatar_html' ) && is_readable( __DIR__ . '/ui-components.php' ) ) {
	require_once __DIR__ . '/ui-components.php';
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Conversation id from the trailing portal path or a legacy query arg.
 *
 * The route map matches the first segment only (`conversations`), so `17` in
 * `/mkportal/conversations/17/` arrives on `$GLOBALS['mankai_admin_portal_current_route']`.
 *
 * @return int
 */
function mankai_conv_staff_resolve_conversation_id() {
	$route = isset( $GLOBALS['mankai_admin_portal_current_route'] ) ? trim( (string) $GLOBALS['mankai_admin_portal_current_route'], '/' ) : '';
	if ( '' !== $route ) {
		$parts = array_values( array_filter( array_map( 'trim', explode( '/', strtolower( $route ) ) ) ) );
		if ( isset( $parts[0], $parts[1] ) && 'conversations' === $parts[0] && ctype_digit( (string) $parts[1] ) ) {
			return absint( $parts[1] );
		}
	}
	return mankai_request_get_int( 'conversation' );
}

/**
 * Pretty (or wp-admin) URL for one conversation.
 *
 * @param int $conversation_id Conversation ID.
 * @return string
 */
function mankai_conv_staff_thread_url( $conversation_id ) {
	$conversation_id = absint( $conversation_id );
	if ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && function_exists( 'mankai_admin_portal_url' ) ) {
		return $conversation_id
			? mankai_admin_portal_url( 'conversations/' . $conversation_id )
			: mankai_admin_portal_url( 'conversations' );
	}
	return add_query_arg(
		array(
			'page'         => 'mankai-crm-menu-communications',
			'conversation' => $conversation_id,
		),
		admin_url( 'admin.php' )
	);
}

/**
 * Timestamp in the site timezone.
 *
 * @param string $utc UTC datetime.
 * @return string
 */
function mankai_conv_staff_format_site_time( $utc ) {
	$utc = trim( (string) $utc );
	if ( '' === $utc ) {
		return '-';
	}
	$ts = strtotime( $utc . ' UTC' );
	if ( ! $ts ) {
		return '-';
	}
	return mankai_portal_client_date( 'long', $ts ) . ' ' . mankai_portal_client_date( 'time', $ts );
}

/**
 * Client presence label. Never prints "offline" for a missing row.
 *
 * @param string $last_seen_at UTC datetime or empty.
 * @return string
 */
function mankai_conv_staff_presence_label( $last_seen_at ) {
	$raw = trim( (string) $last_seen_at );
	if ( '' === $raw ) {
		return __( 'unknown', 'mankai-crm' );
	}
	$ts = strtotime( $raw . ' UTC' );
	if ( ! $ts ) {
		return __( 'unknown', 'mankai-crm' );
	}
	$age    = time() - $ts;
	$window = defined( 'MANKAI_CONV_PRESENCE_WINDOW' ) ? (int) MANKAI_CONV_PRESENCE_WINDOW : 90;
	if ( $age <= $window ) {
		return __( 'Active now', 'mankai-crm' );
	}
	$recent = defined( 'MINUTE_IN_SECONDS' ) ? 15 * MINUTE_IN_SECONDS : 900;
	if ( $age <= $recent ) {
		return __( 'Active recently', 'mankai-crm' );
	}
	return sprintf(
		/* translators: %s: how long ago, e.g. "3 hours ago" */
		__( 'Last seen %s', 'mankai-crm' ),
		mankai_portal_time_ago( $ts, time() )
	);
}

/**
 * Human label for a conversation identity_state.
 *
 * @param string $state identity_state.
 * @return string
 */
function mankai_conv_identity_state_label( $state ) {
	$state = sanitize_key( (string) $state );
	// Plain words for who this is, not how the identity system classifies them.
	$map = array(
		'anonymous'     => __( 'Visitor', 'mankai-crm' ),
		'asserted'      => __( 'Email not confirmed', 'mankai-crm' ),
		'claim_pending' => __( 'Confirming their email', 'mankai-crm' ),
		'ambiguous'     => __( 'Email matches several people', 'mankai-crm' ),
		'verified'      => __( 'Confirmed contact', 'mankai-crm' ),
		'staff_linked'  => __( 'Linked to a client', 'mankai-crm' ),
	);
	return isset( $map[ $state ] ) ? $map[ $state ] : $state;
}

/**
 * Whether the person on this conversation has a client (portal) account.
 *
 * Confirming an email does not make someone a client: a lead can be confirmed
 * and still have no account. Only a WordPress user behind the contact, or on the
 * client participant, counts.
 *
 * @param array<string,mixed> $conversation Conversation row.
 * @return bool
 */
function mankai_conv_conversation_has_client_account( array $conversation ) {
	$contact_id = absint( $conversation['contact_id'] ?? 0 );
	if ( $contact_id && function_exists( 'mankai_contact_get' ) ) {
		$contact = mankai_contact_get( $contact_id );
		if ( is_array( $contact ) && absint( $contact['wp_user_id'] ?? 0 ) ) {
			return true;
		}
	}
	if ( function_exists( 'mankai_conv_get_participants' ) ) {
		foreach ( mankai_conv_get_participants( absint( $conversation['id'] ?? 0 ), 'client' ) as $part ) {
			if ( is_array( $part ) && absint( $part['user_id'] ?? 0 ) ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * Pill label that says who this person is and how they reached you.
 *
 * "Client" and "Lead" for people you know; for everyone else, where they came
 * from (website chat, contact form, email) or what is still outstanding.
 *
 * @param string              $state        identity_state.
 * @param array<string,mixed> $conversation Conversation row ('' state-only fallback when empty).
 * @return string
 */
function mankai_conv_identity_friendly_label( $state, array $conversation = array() ) {
	$state = sanitize_key( (string) $state );
	if ( ! $conversation ) {
		return mankai_conv_identity_state_label( $state );
	}
	$origin = sanitize_key( (string) ( $conversation['origin'] ?? '' ) );

	switch ( $state ) {
		case 'verified':
		case 'staff_linked':
			if ( mankai_conv_conversation_has_client_account( $conversation ) ) {
				return __( 'Client', 'mankai-crm' );
			}
			return absint( $conversation['contact_id'] ?? 0 ) ? __( 'Lead', 'mankai-crm' ) : __( 'Confirmed contact', 'mankai-crm' );
		case 'anonymous':
			if ( 'widget' === $origin ) {
				return __( 'Website chat visitor', 'mankai-crm' );
			}
			if ( 'form' === $origin ) {
				return __( 'Contact form enquiry', 'mankai-crm' );
			}
			if ( 'email' === $origin ) {
				return __( 'Emailed in', 'mankai-crm' );
			}
			return __( 'Visitor', 'mankai-crm' );
		case 'asserted':
			return 'widget' === $origin ? __( 'Chat visitor, email not confirmed', 'mankai-crm' ) : __( 'Email not confirmed', 'mankai-crm' );
		case 'claim_pending':
			return 'widget' === $origin ? __( 'Chat visitor, confirming email', 'mankai-crm' ) : __( 'Confirming their email', 'mankai-crm' );
	}
	return mankai_conv_identity_state_label( $state );
}

/**
 * Whether this identity must not be presented as the client.
 *
 * @param string $state identity_state.
 * @return bool
 */
function mankai_conv_identity_state_is_unproven( $state ) {
	return in_array( sanitize_key( (string) $state ), array( 'anonymous', 'asserted', 'claim_pending', 'ambiguous' ), true );
}

/**
 * Chip markup for a conversation identity_state.
 *
 * @param string $state identity_state.
 * @return string
 */
function mankai_conv_staff_identity_chip_html( $state, array $conversation = array() ) {
	$state = sanitize_key( (string) $state );
	// With the conversation row the pill can say "Client", "Lead" or where the
	// person came from; state-only callers get the plain default wording.
	$label    = mankai_conv_identity_friendly_label( $state, $conversation );
	$unproven = mankai_conv_identity_state_is_unproven( $state );
	$class    = 'cp-conv-identity-chip cp-conv-identity-chip--' . ( $state ? $state : 'unknown' );
	if ( $unproven ) {
		$class .= ' cp-conv-identity-chip--unproven';
	}
	return '<span class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</span>';
}

/**
 * Author label for a staff-visible message. Never falls back to another person's email
 * unless the viewer can list users. Unproven threads are never labelled "Client".
 *
 * @param array<string, mixed>             $row            Message row.
 * @param array<int, array<string, mixed>> $participants   Live participants.
 * @param string                           $identity_state Conversation identity_state.
 * @return string
 */
function mankai_conv_staff_message_author_label( array $row, array $participants, $identity_state = '' ) {
	$type     = sanitize_key( (string) ( $row['author_type'] ?? '' ) );
	$unproven = function_exists( 'mankai_conv_identity_state_is_unproven' ) && mankai_conv_identity_state_is_unproven( $identity_state );

	$label = sanitize_text_field( (string) ( $row['author_label'] ?? '' ) );
	if ( '' !== $label ) {
		// The chat assistant shows by its name alone, as the phone thread shows it: the name ("<Studio> assistant" unless
		// the studio named it) already says what it is, and the owner asked for no Assistant tag.
		return $label;
	}

	$uid = absint( $row['author_user_id'] ?? 0 );
	if ( $uid && function_exists( 'get_userdata' ) ) {
		$user = get_userdata( $uid );
		if ( $user && isset( $user->display_name ) && '' !== (string) $user->display_name ) {
			return sanitize_text_field( (string) $user->display_name );
		}
	}

	$pid = absint( $row['author_participant_id'] ?? 0 );
	if ( $pid ) {
		foreach ( $participants as $part ) {
			if ( absint( $part['id'] ?? 0 ) !== $pid ) {
				continue;
			}
			$name = sanitize_text_field( (string) ( $part['display_name'] ?? '' ) );
			if ( '' !== $name ) {
				return $name;
			}
			if ( function_exists( 'mankai_conv_staff_can_see_participant_email' ) && mankai_conv_staff_can_see_participant_email() ) {
				$email = sanitize_email( (string) ( $part['contact_email'] ?? '' ) );
				if ( '' !== $email ) {
					return $email;
				}
			}
		}
	}

	if ( 'staff' === $type ) {
		return __( 'Staff', 'mankai-crm' );
	}
	if ( 'system' === $type || 'automation' === $type || 'assistant' === $type ) {
		return __( 'System', 'mankai-crm' );
	}
	if ( $unproven ) {
		return __( 'Visitor', 'mankai-crm' );
	}
	return __( 'Client', 'mankai-crm' );
}

/**
 * The avatar beside a message in the staff thread: the chat assistant gets the face the chat widget shows (its
 * picture or its own mark, the same address the live poll sends), everyone else the usual photo or initials.
 *
 * @param string                           $author       Display name.
 * @param array<string, mixed>             $row          Message row.
 * @param array<int, array<string, mixed>> $participants Participants.
 * @return string
 */
function mankai_conv_staff_thread_message_avatar( $author, array $row, array $participants ) {
	if ( 'assistant' === (string) ( $row['author_type'] ?? '' ) && function_exists( 'mankai_gchat_assistant_avatar_url' ) ) {
		return mankai_conv_ui_avatar_html( $author, 'assistant', 'sm', 'cp-conv-msg__av', mankai_gchat_assistant_avatar_url() );
	}
	return mankai_conv_ui_message_avatar_html( $author, $row, $participants );
}

/**
 * Contact display name for the thread header.
 *
 * @param array<string, mixed>             $conversation Conversation row.
 * @param array<int, array<string, mixed>> $participants Participants.
 * @return string
 */
function mankai_conv_staff_thread_contact_name( array $conversation, array $participants ) {
	foreach ( $participants as $part ) {
		if ( 'client' !== (string) ( $part['party_type'] ?? '' ) ) {
			continue;
		}
		$name = sanitize_text_field( (string) ( $part['display_name'] ?? '' ) );
		if ( '' !== $name ) {
			return $name;
		}
	}

	$contact_id = absint( $conversation['contact_id'] ?? 0 );
	if ( $contact_id && function_exists( 'mankai_contacts_table' ) && function_exists( 'mankai_contact_schema_ready' ) && mankai_contact_schema_ready() ) {
		global $wpdb;
		$table = mankai_contacts_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$name = sanitize_text_field( (string) $wpdb->get_var( $wpdb->prepare( "SELECT display_name FROM {$table} WHERE id = %d", $contact_id ) ) );
		if ( '' !== $name ) {
			return $name;
		}
	}

	$subject = sanitize_text_field( (string) ( $conversation['subject'] ?? '' ) );
	if ( '' !== $subject ) {
		return $subject;
	}

	return sprintf(
		/* translators: %d: conversation ID */
		__( 'Conversation #%d', 'mankai-crm' ),
		absint( $conversation['id'] ?? 0 )
	);
}

/**
 * First client participant's last_seen_at, or ''.
 *
 * @param array<int, array<string, mixed>> $participants Participants.
 * @return string
 */
function mankai_conv_staff_client_last_seen( array $participants ) {
	foreach ( $participants as $part ) {
		if ( 'client' === (string) ( $part['party_type'] ?? '' ) ) {
			return (string) ( $part['last_seen_at'] ?? '' );
		}
	}
	return '';
}

/**
 * Ensure the current staff member is a live participant so read/presence can write.
 *
 * @param int $conversation_id Conversation ID.
 * @return int Participant ID, or 0.
 */
function mankai_conv_staff_ensure_self_participant( $conversation_id ) {
	$conversation_id = absint( $conversation_id );
	$uid             = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	if ( ! $conversation_id || ! $uid || ! function_exists( 'mankai_conv_add_participant' ) ) {
		return 0;
	}
	$user = function_exists( 'get_userdata' ) ? get_userdata( $uid ) : null;
	return mankai_conv_add_participant(
		$conversation_id,
		array(
			'party_type'    => 'staff',
			'user_id'       => $uid,
			'display_name'  => ( $user && isset( $user->display_name ) ) ? (string) $user->display_name : '',
			'contact_email' => ( $user && isset( $user->user_email ) ) ? (string) $user->user_email : '',
		)
	);
}

/**
 * Attachments listed by filename, linked only through the signed media URL.
 *
 * @param array<string, mixed> $row            Message row.
 * @param int                  $conversation_id Conversation ID.
 * @param int                  $participant_id  Viewer participant ID.
 * @return array<int, array{id:int,filename:string,url:string}>
 */
function mankai_conv_staff_message_attachments( array $row, $conversation_id, $participant_id ) {
	if ( function_exists( 'mankai_conv_public_message_attachments' ) ) {
		return mankai_conv_public_message_attachments( $row, $conversation_id, $participant_id, true );
	}
	return array();
}

/**
 * Whether a thread action POST expects JSON (mobile composer sheet).
 *
 * @return bool
 */
function mankai_conv_staff_thread_action_is_async() {
	if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
		return true;
	}
	if ( ! in_array( mankai_request_server_text( 'HTTP_X_CP_CONV_THREAD_ACTION' ), array( '', '0' ), true ) ) {
		return true;
	}
	return ( false !== strpos( mankai_request_server_text( 'HTTP_ACCEPT' ), 'application/json' ) );
}

/**
 * No-JS staff reply when the poller did not bind.
 *
 * @return void
 */
function mankai_conv_staff_maybe_handle_composer_post() {
	if ( empty( $_POST['body_text'] ) ) {
		return;
	}
	// Only picks the conversation: the CSRF token or nonce below is checked against it before anything is saved.
	$id = absint( wp_unslash( $_POST['conversation_id'] ?? 0 ) );
	if ( ! $id ) {
		$id = absint( wp_unslash( $_POST['cp_conv_conversation_id'] ?? 0 ) );
	}
	if ( ! $id ) {
		$id = mankai_conv_staff_resolve_conversation_id();
	}
	if ( ! $id ) {
		return;
	}
	if ( ! mankai_conv_user_is_staff() ) {
		return;
	}
	$csrf = isset( $_POST['csrf'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['csrf'] ) ) : '';
	$ok   = function_exists( 'mankai_conv_verify_csrf' ) && $csrf && mankai_conv_verify_csrf( $id, $csrf );
	if ( ! $ok && function_exists( 'wp_verify_nonce' ) ) {
		$ok = (bool) wp_verify_nonce( sanitize_text_field( wp_unslash( (string) ( $_POST['_wpnonce'] ?? '' ) ) ), 'mankai_conv_staff_thread_' . $id );
	}
	if ( ! $ok ) {
		return;
	}
	$body = sanitize_textarea_field( wp_unslash( (string) $_POST['body_text'] ) );
	if ( '' === $body || ! function_exists( 'mankai_conv_post_message' ) ) {
		return;
	}
	$uid = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	$pid = function_exists( 'mankai_conv_staff_ensure_self_participant' ) ? absint( mankai_conv_staff_ensure_self_participant( $id ) ) : 0;
	mankai_conv_post_message(
		$id,
		array(
			'kind'                  => 'message',
			'author_type'           => 'staff',
			'author_user_id'        => $uid,
			'author_participant_id' => $pid,
			'ctx_auth'              => 'staff',
			'body_text'             => $body,
		)
	);
	if ( function_exists( 'wp_safe_redirect' ) && function_exists( 'mankai_conv_staff_thread_url' ) ) {
		wp_safe_redirect( mankai_conv_staff_thread_url( $id ) );
		exit;
	}
}

/**
 * Run thread POST handlers before admin chrome output (redirect / JSON still work).
 *
 * @return void
 */
function mankai_conv_staff_maybe_handle_thread_actions_early() {
	if ( 'POST' !== mankai_request_method() ) {
		return;
	}
	if ( empty( $_POST['cp_conv_staff_action'] ) ) {
		mankai_conv_staff_maybe_handle_composer_post();
		return;
	}
	if ( ! function_exists( 'mankai_admin_portal_is_mankai_admin_request' ) || ! mankai_admin_portal_is_mankai_admin_request() ) {
		return;
	}
	// The mobile sheet posts the conversation id; the page posts to its own address. Only picks the conversation:
	// mankai_conv_staff_handle_thread_actions() checks that conversation's nonce before it does anything.
	$conversation_id = absint( wp_unslash( $_POST['cp_conv_conversation_id'] ?? 0 ) );
	if ( ! $conversation_id ) {
		$conversation_id = mankai_conv_staff_resolve_conversation_id();
	}
	if ( ! $conversation_id ) {
		return;
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'mankai_conv_staff_thread_' . $conversation_id ) ) {
		// Same answer the handler gives: a JSON 403 for the mobile sheet, nothing for a plain post.
		if ( mankai_conv_staff_thread_action_is_async() ) {
			wp_send_json_error(
				array( 'message' => __( 'Could not update this conversation.', 'mankai-crm' ) ),
				403
			);
		}
		return;
	}
	mankai_conv_staff_handle_thread_actions( $conversation_id );
}
add_action( 'admin_init', 'mankai_conv_staff_maybe_handle_thread_actions_early', 1 );

/**
 * Handle status / assignment POSTs on the thread.
 *
 * @param int $conversation_id Conversation ID.
 * @return void
 */
function mankai_conv_staff_handle_thread_actions( $conversation_id ) {
	static $handled = false;
	if ( $handled ) {
		return;
	}

	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || empty( $_POST['cp_conv_staff_action'] ) ) {
		return;
	}
	if ( ! function_exists( 'wp_verify_nonce' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'mankai_conv_staff_thread_' . $conversation_id ) ) {
		if ( mankai_conv_staff_thread_action_is_async() ) {
			wp_send_json_error(
				array( 'message' => __( 'Could not update this conversation.', 'mankai-crm' ) ),
				403
			);
		}
		return;
	}
	if ( ! mankai_conv_user_is_staff() ) {
		if ( mankai_conv_staff_thread_action_is_async() ) {
			wp_send_json_error(
				array( 'message' => __( 'You are not allowed to update this conversation.', 'mankai-crm' ) ),
				403
			);
		}
		return;
	}

	$handled = true;
	$action  = sanitize_key( wp_unslash( $_POST['cp_conv_staff_action'] ) );
	$actor   = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	$status  = '';

	if ( 'end' === $action && function_exists( 'mankai_conv_end' ) ) {
		// Archives a guest chat, closes a lead or client thread.
		$status = mankai_conv_end( $conversation_id, 'staff', $actor );
	} elseif ( 'reopen' === $action && function_exists( 'mankai_conv_reopen' ) ) {
		$status = mankai_conv_reopen( $conversation_id, 'staff', $actor ) ? 'open' : '';
	} elseif ( 'status' === $action ) {
		// The mobile sheet still posts open/closed under the old action name.
		// Route it through the lifecycle so it obeys the same close/archive rule.
		$requested = sanitize_key( wp_unslash( $_POST['cp_conv_status'] ?? '' ) );
		if ( 'closed' === $requested && function_exists( 'mankai_conv_end' ) ) {
			$status = mankai_conv_end( $conversation_id, 'staff', $actor );
		} elseif ( 'open' === $requested && function_exists( 'mankai_conv_reopen' ) ) {
			$status = mankai_conv_reopen( $conversation_id, 'staff', $actor ) ? 'open' : '';
		}
	} elseif ( 'assign' === $action && function_exists( 'mankai_conv_assign_staff' ) ) {
		$uid = absint( wp_unslash( $_POST['cp_conv_assign'] ?? 0 ) );
		mankai_conv_assign_staff( $conversation_id, $uid, $actor );
	} elseif ( 'resolve_identity' === $action && function_exists( 'mankai_conv_resolve_ambiguous' ) ) {
		$chosen = absint( wp_unslash( $_POST['cp_conv_contact_id'] ?? 0 ) );
		if ( $chosen ) {
			mankai_conv_resolve_ambiguous( $conversation_id, $chosen );
		}
	} elseif ( 'revoke_tokens' === $action && function_exists( 'mankai_conv_revoke_all_access' ) ) {
		mankai_conv_revoke_all_access( $conversation_id, $actor );
	}

	if ( mankai_conv_staff_thread_action_is_async() ) {
		wp_send_json_success(
			array(
				'conversation_id' => $conversation_id,
				'status'          => $status,
			)
		);
	}

	if ( function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface()
		&& function_exists( 'mankai_mobile_communications_thread_url' ) ) {
		wp_safe_redirect( mankai_mobile_communications_thread_url( $conversation_id ) );
	} else {
		wp_safe_redirect( mankai_conv_staff_thread_url( $conversation_id ) );
	}
	exit;
}

/**
 * Echo one message row. Client HTML is never rendered — body_text only, escaped.
 *
 * @param array<string, mixed>             $row            Message row.
 * @param array<int, array<string, mixed>> $participants   Participants.
 * @param int                              $conversation_id Conversation ID.
 * @param int                              $participant_id  Viewer participant ID.
 * @return void
 */
function mankai_conv_staff_echo_message_row( array $row, array $participants, $conversation_id, $participant_id ) {
	$kind = sanitize_key( (string) ( $row['kind'] ?? 'message' ) );
	if ( 'event' === $kind && function_exists( 'mankai_conv_log_row_html' ) ) {
		echo wp_kses( mankai_conv_log_row_html( $row ), mankai_conv_allowed_html() );
		return;
	}
	$type     = sanitize_key( (string) ( $row['author_type'] ?? '' ) );
	$seq      = absint( $row['seq'] ?? 0 );
	$is_note  = ( 'note' === $kind );
	$identity = sanitize_key( (string) ( $row['_identity_state'] ?? '' ) );
	$author   = mankai_conv_staff_message_author_label( $row, $participants, $identity );
	$when     = mankai_conv_staff_format_site_time( (string) ( $row['created_at'] ?? '' ) );
	$body     = function_exists( 'mankai_conv_stored_message_text' ) ? mankai_conv_stored_message_text( $row ) : (string) ( $row['body_text'] ?? '' ); // An inquiry or task line stored in English reads in the language in force.
	if ( function_exists( 'mankai_portal_replace_em_dashes' ) ) {
		$body = mankai_portal_replace_em_dashes( $body );
	}
	$atts = mankai_conv_staff_message_attachments( $row, $conversation_id, $participant_id );

	$classes   = array( 'cp-conv-msg' );
	$classes[] = 'cp-conv-msg--' . ( $type ? $type : 'unknown' );
	$classes[] = 'cp-conv-msg--kind-' . ( $kind ? $kind : 'message' );
	if ( $is_note ) {
		$classes[] = 'cp-conv-msg--note';
		$classes[] = 'message-note';
	} elseif ( in_array( $kind, array( 'action_card', 'nudge' ), true ) ) {
		$classes[] = 'message-card'; // Task cards sit on the studio's side, whoever posted them.
	} elseif ( 'system' === $type || 'automation' === $type ) {
		$classes[] = 'message-system';
	} else {
		$classes[] = 'message-human';
	}
	if ( 'client' === $type && function_exists( 'mankai_conv_identity_state_is_unproven' ) && mankai_conv_identity_state_is_unproven( $identity ) ) {
		$classes[] = 'cp-conv-msg--unproven';
	}

	$ctx_type = sanitize_key( (string) ( $row['ctx_object_type'] ?? '' ) );
	$ctx_id   = absint( $row['ctx_object_id'] ?? 0 );
	$ctx_key  = function_exists( 'mankai_conv_context_activity_key' ) ? mankai_conv_context_activity_key( $row ) : '';
	echo '<article class="' . esc_attr( implode( ' ', $classes ) ) . '" data-seq="' . esc_attr( (string) $seq ) . '" data-kind="' . esc_attr( $kind ) . '" data-author-type="' . esc_attr( $type ? $type : 'unknown' ) . '"';
	if ( $ctx_type ) {
		echo ' data-ctx-type="' . esc_attr( $ctx_type ) . '" data-ctx-id="' . esc_attr( (string) $ctx_id ) . '"';
	}
	if ( $ctx_key ) {
		echo ' data-ctx-key="' . esc_attr( $ctx_key ) . '"';
	}
	echo '>';
	echo '<header class="cp-conv-msg__meta">';
	if ( ! in_array( $type, array( 'system', 'automation' ), true ) && function_exists( 'mankai_conv_ui_message_avatar_html' ) ) {
		echo wp_kses( mankai_conv_staff_thread_message_avatar( $author, $row, $participants ), mankai_conv_allowed_html() );
	}
	echo '<span class="cp-conv-msg__author">' . esc_html( $author ) . '</span>';
	echo '<time class="cp-conv-msg__time" datetime="' . esc_attr( (string) ( $row['created_at'] ?? '' ) ) . '">' . esc_html( $when ) . '</time>';
	if ( function_exists( 'mankai_conv_context_disclosure_markup' ) ) {
		echo wp_kses( mankai_conv_context_disclosure_markup( $row ), mankai_conv_allowed_html() );
	}
	if ( $is_note ) {
		echo '<span class="cp-conv-msg__note-flag">' . esc_html__( 'Internal note, not visible to the client', 'mankai-crm' ) . '</span>';
	}
	echo '</header>';
	if ( in_array( $kind, array( 'action_card', 'nudge' ), true ) && function_exists( 'mankai_conv_card_thread_markup' ) ) {
		echo '<div class="cp-conv-msg__card">' . wp_kses( mankai_conv_card_thread_markup( $row, 'staff' ), mankai_conv_allowed_html() ) . '</div>';
	} else {
		if ( $atts ) {
			echo '<ul class="cp-conv-msg__attachments attachment">';
			foreach ( $atts as $att ) {
				if ( function_exists( 'mankai_conv_attachment_echo_item' ) ) {
					mankai_conv_attachment_echo_item( $att );
				}
			}
			echo '</ul>';
		}
		if ( '' !== $body ) {
			echo '<div class="cp-conv-msg__body">';
			echo '<div class="cp-conv-msg__text">' . esc_html( $body ) . '</div>';
			echo '</div>';
		}
	}
	if ( ! empty( $row['_seen'] ) ) {
		echo '<span class="cp-conv-msg__seen">' . esc_html__( 'Seen', 'mankai-crm' ) . '</span>';
	}
	echo '</article>';
}

/**
 * Enqueue the poller when a thread is the current view.
 *
 * Portal render enqueues from the page callback (before wp_head). wp-admin
 * fires `admin_enqueue_scripts` first, so this hook covers that path.
 *
 * @return void
 */
function mankai_conv_staff_maybe_enqueue_thread() {
	if ( ! mankai_conv_user_is_staff() ) {
		return;
	}
	$id = function_exists( 'mankai_conv_staff_resolve_conversation_id' ) ? mankai_conv_staff_resolve_conversation_id() : 0;
	if ( $id && function_exists( 'mankai_conv_enqueue_poll_script' ) ) {
		mankai_conv_enqueue_poll_script( $id );
	}
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'wp_enqueue_scripts', 'mankai_conv_staff_maybe_enqueue_thread', 20 );
	add_action( 'admin_enqueue_scripts', 'mankai_conv_staff_maybe_enqueue_thread', 20 );
}
