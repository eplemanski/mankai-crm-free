<?php
/**
 * Conversation REST routes under `mankai-crm/v1`.
 *
 * This is the first production caller of `mankai_conv_post_message()`. Until these
 * routes exist, `mankai_conversation_message_received` never fires and the
 * notification engine is dead on a live site.
 *
 * Authorization is a shared permission callback: a logged-in participant, a
 * valid conversation cookie session, or staff (mankai_conv_user_is_staff(), an
 * admin). Never authorize on a request parameter alone.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/unread-summary.php';
require_once __DIR__ . '/public-rest.php';
require_once __DIR__ . '/rest-message-labels.php';
require_once __DIR__ . '/timeline-log.php';
require_once __DIR__ . '/rest-routes.php';
require_once __DIR__ . '/rest-post-message.php';

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Register the conversation REST routes.
 *
 * @return void
 */
function mankai_conv_rest_register() {
	mankai_conv_rest_register_list_routes();
	mankai_conv_rest_register_message_routes();
	mankai_conv_rest_register_card_route();
	mankai_conv_rest_register_attachment_routes();
	mankai_conv_rest_register_read_claim_routes();
	mankai_conv_rest_register_typing_route();

	if ( function_exists( 'mankai_conv_public_rest_register' ) ) {
		mankai_conv_public_rest_register();
	}
}
add_action( 'rest_api_init', 'mankai_conv_rest_register' );

/**
 * Whether the current user is staff (mankai_conv_user_is_staff()). A logged-out caller is never staff.
 *
 * @return bool
 */
function mankai_conv_rest_is_staff() {
	$uid = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	return $uid > 0 && mankai_conv_user_is_staff( $uid );
}

/**
 * Conversation ids covered by valid cookie sessions on this request.
 *
 * @return int[]
 */
function mankai_conv_rest_cookie_conversation_ids() {
	$ids = array();
	if ( empty( $_COOKIE ) || ! function_exists( 'mankai_conv_session_from_cookie' ) ) {
		return $ids;
	}
	foreach ( mankai_request_cookie_names() as $name ) {
		if ( ! preg_match( '/^mankai_conv_(\d+)$/', (string) $name, $m ) ) {
			continue;
		}
		$cid = absint( $m[1] );
		if ( ! $cid ) {
			continue;
		}
		$session = mankai_conv_session_from_cookie( $cid );
		if ( ! empty( $session['ok'] ) ) {
			$ids[] = $cid;
		}
	}
	return array_values( array_unique( $ids ) );
}

/**
 * Shared permission callback for every conversation route.
 *
 * @param WP_REST_Request $request Request.
 * @return true|WP_Error
 */
function mankai_conv_rest_permission( WP_REST_Request $request ) {
	$id = absint( $request->get_param( 'id' ) );

	if ( $id < 1 ) {
		if ( mankai_conv_rest_is_staff() ) {
			return true;
		}
		$uid = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
		if ( $uid > 0 ) {
			return true;
		}
		if ( mankai_conv_rest_cookie_conversation_ids() ) {
			return true;
		}
		return new WP_Error(
			'cp_conv_rest_auth',
			__( 'You are not allowed to view conversations.', 'mankai-crm' ),
			array( 'status' => 401 )
		);
	}

	if ( mankai_conv_rest_is_staff() ) {
		return true;
	}

	$uid = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	if ( $uid && mankai_conv_rest_logged_in_client_may_access( $id, $uid ) ) {
		return true;
	}

	// Leftover cookies on a shared browser must not grant a logged-in client
	// someone else's thread. Guests still authenticate by cookie alone.
	if ( $uid > 0 ) {
		return new WP_Error(
			'cp_conv_rest_forbidden',
			__( 'You are not allowed to access this conversation.', 'mankai-crm' ),
			array( 'status' => 403 )
		);
	}

	if ( function_exists( 'mankai_conv_session_from_cookie' ) ) {
		$session = mankai_conv_session_from_cookie( $id );
		if ( ! empty( $session['ok'] ) ) {
			return true;
		}
	}

	return new WP_Error(
		'cp_conv_rest_auth',
		__( 'You are not allowed to view conversations.', 'mankai-crm' ),
		array( 'status' => 401 )
	);
}

/**
 * Whether a logged-in client may use this conversation over REST.
 *
 * Matches CSRF authorization so the page composer and the write route agree.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $user_id         WP user ID.
 * @return bool
 */
function mankai_conv_rest_logged_in_client_may_access( $conversation_id, $user_id ) {
	$conversation_id = absint( $conversation_id );
	$user_id         = absint( $user_id );
	if ( ! $conversation_id || ! $user_id ) {
		return false;
	}
	if ( mankai_conv_rest_participant_id_for_user( $conversation_id, $user_id ) ) {
		return true;
	}
	if ( function_exists( 'mankai_conv_logged_in_client_may_csrf' ) && mankai_conv_logged_in_client_may_csrf( $conversation_id, $user_id ) ) {
		return true;
	}
	return false;
}

/**
 * Live participant id for a WP user on a conversation, or 0.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $user_id         WP user ID.
 * @return int
 */
function mankai_conv_rest_participant_id_for_user( $conversation_id, $user_id ) {
	$conversation_id = absint( $conversation_id );
	$user_id         = absint( $user_id );
	if ( ! $conversation_id || ! $user_id ) {
		return 0;
	}
	if ( function_exists( 'mankai_conv_participant_id_for_wp_user' ) ) {
		return mankai_conv_participant_id_for_wp_user( $conversation_id, $user_id );
	}
	if ( ! function_exists( 'mankai_conv_get_participants' ) ) {
		return 0;
	}
	foreach ( mankai_conv_get_participants( $conversation_id ) as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		if ( absint( $row['user_id'] ?? 0 ) === $user_id && empty( $row['revoked_at'] ) ) {
			return absint( $row['id'] ?? 0 );
		}
	}
	return 0;
}

/**
 * Viewer context for a conversation the caller is already authorized to see.
 *
 * Portal pollers send surface=portal so staff previewing Client view still
 * read and write as the client on that thread.
 *
 * @param int                  $conversation_id Conversation ID.
 * @param WP_REST_Request|null $request         Optional current REST request.
 * @return array{participant_id:int,staff:bool,audience:string}
 */
function mankai_conv_rest_viewer( $conversation_id, $request = null ) {
	$conversation_id = absint( $conversation_id );
	$staff           = mankai_conv_rest_is_staff();
	$surface         = '';
	if ( $request instanceof WP_REST_Request ) {
		$surface = sanitize_key( (string) $request->get_param( 'surface' ) );
	}

	if ( function_exists( 'mankai_conv_session_from_cookie' ) ) {
		$session = mankai_conv_session_from_cookie( $conversation_id );
		if ( ! empty( $session['ok'] ) ) {
			$pid  = absint( $session['participant_id'] ?? 0 );
			$row  = ( $pid && function_exists( 'mankai_conv_get_participant' ) ) ? mankai_conv_get_participant( $pid ) : null;
			$role = mankai_conv_participant_is_staff( $row ) || $staff;
			if ( 'portal' === $surface && $pid && ! mankai_conv_participant_is_staff( $row ) ) {
				$role = false;
			}
			return array(
				'participant_id' => $pid,
				'staff'          => $role,
				'audience'       => $role ? 'staff' : 'client',
			);
		}
	}

	$uid = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	$pid = $uid ? mankai_conv_rest_participant_id_for_user( $conversation_id, $uid ) : 0;
	if ( 'portal' === $surface && $pid ) {
		$staff = false;
	}

	return array(
		'participant_id' => $pid,
		'staff'          => $staff,
		'audience'       => $staff ? 'staff' : 'client',
	);
}

/**
 * CSRF token from header or body.
 *
 * @param WP_REST_Request $request Request.
 * @return string
 */
function mankai_conv_rest_request_csrf( WP_REST_Request $request ) {
	$header = $request->get_header( 'X-CP-Conv-CSRF' );
	if ( is_string( $header ) && '' !== $header ) {
		return sanitize_text_field( $header );
	}
	return sanitize_text_field( (string) $request->get_param( 'csrf' ) );
}

/**
 * Refuse a mutating route without a valid conversation CSRF token.
 *
 * @param int             $conversation_id Conversation ID.
 * @param WP_REST_Request $request         Request.
 * @return true|WP_Error
 */
function mankai_conv_rest_require_csrf( $conversation_id, WP_REST_Request $request ) {
	$conversation_id = absint( $conversation_id );
	if ( function_exists( 'mankai_conv_request_origin_ok' ) && ! mankai_conv_request_origin_ok() ) {
		return new WP_Error(
			'mankai_conv_rest_csrf',
			__( 'This request could not be verified. Refresh and try again.', 'mankai-crm' ),
			array( 'status' => 403 )
		);
	}
	$submitted = mankai_conv_rest_request_csrf( $request );
	if ( function_exists( 'mankai_conv_verify_csrf' ) && mankai_conv_verify_csrf( $conversation_id, $submitted ) ) {
		return true;
	}
	return new WP_Error(
		'mankai_conv_rest_csrf',
		__( 'This request could not be verified. Refresh and try again.', 'mankai-crm' ),
		array( 'status' => 403 )
	);
}

/**
 * Rate-limit a conversation REST call.
 *
 * Writes (send, attach, card act) stay on a tight 30/60 budget. Polls and
 * presence (read cursor, leave beacons) used to share that bucket, so hopping
 * the portal or leaving the floating chat open burned it and Send returned
 * 429. Those now use their own budgets. Logged-in viewers skip poll/meta
 * limits entirely — Client view and a real client login both hop a lot.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $kind            write|poll|meta.
 * @return true|WP_Error
 */
function mankai_conv_rest_rate_limit( $conversation_id, $kind = 'write' ) {
	if ( ! function_exists( 'mankai_pi_rate_limit' ) || ! function_exists( 'mankai_pi_client_ip' ) ) {
		return true;
	}
	$kind = sanitize_key( (string) $kind );
	if ( ! in_array( $kind, array( 'write', 'poll', 'meta' ), true ) ) {
		$kind = 'write';
	}
	if ( 'write' !== $kind && function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
		return true;
	}

	$action = 'conv_rest';
	$max    = 30;
	if ( 'poll' === $kind ) {
		$action = 'conv_rest_poll';
		$max    = 90;
	} elseif ( 'meta' === $kind ) {
		$action = 'conv_rest_meta';
		$max    = 90;
	}

	$limited = mankai_pi_rate_limit(
		$action,
		array( mankai_pi_client_ip(), (string) absint( $conversation_id ) ),
		$max,
		60
	);
	if ( is_wp_error( $limited ) ) {
		return new WP_Error(
			'cp_conv_rest_rate',
			__( 'Too many requests. Please wait a moment and try again.', 'mankai-crm' ),
			array( 'status' => 429 )
		);
	}
	return true;
}

/**
 * Per-message trust for a REST write.
 *
 * @param int                                                  $conversation_id Conversation ID.
 * @param array{participant_id:int,staff:bool,audience:string} $viewer Viewer.
 * @return string session|token|staff|anonymous
 */
function mankai_conv_rest_message_ctx_auth( $conversation_id, array $viewer ) {
	if ( ! empty( $viewer['staff'] ) ) {
		return 'staff';
	}
	if ( function_exists( 'mankai_conv_session_from_cookie' ) ) {
		$session = mankai_conv_session_from_cookie( $conversation_id );
		if ( ! empty( $session['ok'] ) ) {
			return 'token';
		}
	}
	$uid = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	if ( $uid ) {
		return 'session';
	}
	return 'anonymous';
}

/**
 * Hold a claim response to MANKAI_CONV_TOKEN_MIN_RESPONSE_MS.
 *
 * @param float $started microtime(true) at entry.
 * @return void
 */
function mankai_conv_rest_claim_pad( $started ) {
	if ( function_exists( 'mankai_conv_token_pad_response' ) ) {
		mankai_conv_token_pad_response( $started );
		return;
	}
	$elapsed_ms = ( microtime( true ) - (float) $started ) * 1000;
	$floor_ms   = defined( 'MANKAI_CONV_TOKEN_MIN_RESPONSE_MS' ) ? (int) MANKAI_CONV_TOKEN_MIN_RESPONSE_MS : 120;
	if ( $elapsed_ms < $floor_ms ) {
		usleep( (int) ( ( $floor_ms - $elapsed_ms ) * 1000 ) );
	}
}

/**
 * POST /conversations/{id}/claim
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mankai_conv_rest_submit_claim( WP_REST_Request $request ) {
	$started = microtime( true );
	$id      = absint( $request->get_param( 'id' ) );

	$csrf = mankai_conv_rest_require_csrf( $id, $request );
	if ( is_wp_error( $csrf ) ) {
		mankai_conv_rest_claim_pad( $started );
		return $csrf;
	}

	if ( function_exists( 'mankai_pi_rate_limit' ) && function_exists( 'mankai_pi_client_ip' ) ) {
		$limited = mankai_pi_rate_limit( 'conv_claim_http', array( mankai_pi_client_ip(), (string) $id ), 5, 900 );
		if ( is_wp_error( $limited ) ) {
			mankai_conv_rest_claim_pad( $started );
			return new WP_Error(
				'cp_conv_rest_rate',
				__( 'Too many requests. Please wait a moment and try again.', 'mankai-crm' ),
				array( 'status' => 429 )
			);
		}
	}

	$email  = sanitize_email( (string) $request->get_param( 'email' ) );
	$result = function_exists( 'mankai_conv_submit_email_claim' )
		? mankai_conv_submit_email_claim( $id, $email )
		: new WP_Error( 'cp_conv_rest_write', __( 'Could not start verification. Please try again.', 'mankai-crm' ) );

	mankai_conv_rest_claim_pad( $started );

	if ( is_wp_error( $result ) ) {
		$code   = $result->get_error_code();
		$status = ( 'cp_pi_rate_limited' === $code || 'cp_conv_rest_rate' === $code ) ? 429 : 400;
		return new WP_Error( $code, $result->get_error_message(), array( 'status' => $status ) );
	}

	return new WP_REST_Response( $result, 200 );
}

/**
 * Public conversation payload — no secrets, no emails.
 *
 * @param array<string,mixed> $row Conversation row.
 * @return array<string,mixed>
 */
function mankai_conv_rest_public_conversation( array $row ) {
	return array(
		'id'              => absint( $row['id'] ?? 0 ),
		'status'          => sanitize_key( (string) ( $row['status'] ?? '' ) ),
		'subject'         => sanitize_text_field( (string) ( $row['subject'] ?? '' ) ),
		'last_seq'        => absint( $row['last_seq'] ?? 0 ),
		'identity_state'  => sanitize_key( (string) ( $row['identity_state'] ?? '' ) ),
		'origin'          => sanitize_key( (string) ( $row['origin'] ?? '' ) ),
		'last_message_at' => (string) ( $row['last_message_at'] ?? '' ),
		'updated_at'      => (string) ( $row['updated_at'] ?? '' ),
		'created_at'      => (string) ( $row['created_at'] ?? '' ),
	);
}

/**
 * Public participant payload — never another person's email.
 *
 * @param array<string,mixed> $row Participant row.
 * @return array<string,mixed>
 */
function mankai_conv_rest_public_participant( array $row ) {
	return array(
		'id'            => absint( $row['id'] ?? 0 ),
		'party_type'    => sanitize_key( (string) ( $row['party_type'] ?? '' ) ),
		'display_name'  => sanitize_text_field( (string) ( $row['display_name'] ?? '' ) ),
		'last_read_seq' => absint( $row['last_read_seq'] ?? 0 ),
		'last_seen_at'  => (string) ( $row['last_seen_at'] ?? '' ),
	);
}

/**
 * Public message payload. Notes are dropped for a client audience.
 *
 * @param array<string,mixed> $row      Message row.
 * @param string              $audience 'client' or 'staff'.
 * @return array<string,mixed>|null
 */
function mankai_conv_rest_public_message( array $row, $audience ) {
	if ( 'staff' !== $audience && 'note' === (string) ( $row['kind'] ?? '' ) ) {
		return null;
	}
	$out = array(
		'id'              => absint( $row['id'] ?? 0 ),
		'seq'             => absint( $row['seq'] ?? 0 ),
		'kind'            => sanitize_key( (string) ( $row['kind'] ?? '' ) ),
		'author_type'     => sanitize_key( (string) ( $row['author_type'] ?? '' ) ),
		'author_label'    => sanitize_text_field( (string) ( $row['author_label'] ?? '' ) ),
		'author_user_id'  => absint( $row['author_user_id'] ?? 0 ),
		'body_text'       => function_exists( 'mankai_portal_replace_em_dashes' ) ? mankai_portal_replace_em_dashes( mankai_conv_stored_message_text( $row ) ) : mankai_conv_stored_message_text( $row ), // An inquiry or task line stored in English reads in the language in force.
		'client_msg_uuid' => sanitize_text_field( (string) ( $row['client_msg_uuid'] ?? '' ) ),
		'created_at'      => (string) ( $row['created_at'] ?? '' ),
	);
	mankai_conv_rest_message_labels( $out, $audience );
	$uid = absint( $out['author_user_id'] );
	$url = ( $uid && function_exists( 'mankai_ui_person_photo_url' ) ) ? mankai_ui_person_photo_url( $uid ) : '';
	// The assistant is not a user: staff see the face the chat widget shows (the studio's picture, or the assistant's mark).
	$url = ( 'staff' === $audience && 'assistant' === $out['author_type'] && function_exists( 'mankai_gchat_assistant_avatar_url' ) ) ? mankai_gchat_assistant_avatar_url() : $url;
	if ( $url ) {
		$out['avatar_url'] = $url;
	}
	$html = $row['body_html'] ?? null;
	if ( 'staff' === $audience && null !== $html && 'client' !== $out['author_type'] ) {
		$out['body_html'] = (string) $html;
	}

	// Cards and log lines arrive as the same server markup a reload shows.
	$kind = (string) ( $out['kind'] ?? '' );
	if ( in_array( $kind, array( 'action_card', 'nudge' ), true ) && function_exists( 'mankai_conv_card_thread_markup' ) ) {
		$out['card_html'] = mankai_conv_card_thread_markup( $row, $audience );
	} elseif ( 'event' === $kind && function_exists( 'mankai_conv_log_line_html' ) ) {
		$out['log_html'] = mankai_conv_log_line_html( $row );
	}

	if ( function_exists( 'mankai_conv_context_public_fields' ) ) {
		$out['ctx'] = mankai_conv_context_public_fields( $row, $audience );
	}

	$cid = absint( $row['conversation_id'] ?? 0 );
	if ( $cid && function_exists( 'mankai_conv_public_message_attachments' ) ) {
		$viewer_pid = absint( mankai_conv_rest_viewer( $cid )['participant_id'] ?? 0 );
		$atts       = mankai_conv_public_message_attachments( $row, $cid, $viewer_pid, 'staff' === $audience );
		if ( $atts ) {
			$out['attachments'] = $atts;
		}
	}

	return $out;
}

/**
 * Look up a message by the client idempotency key.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $uuid            client_msg_uuid.
 * @return array<string,mixed>|null
 */
function mankai_conv_rest_message_by_uuid( $conversation_id, $uuid ) {
	global $wpdb;

	$conversation_id = absint( $conversation_id );
	$uuid            = (string) $uuid;
	if ( ! $conversation_id || '' === $uuid || ! function_exists( 'mankai_conv_messages_table' ) ) {
		return null;
	}
	$table = mankai_conv_messages_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$row = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT * FROM {$table} WHERE conversation_id = %d AND client_msg_uuid = %s AND deleted_at IS NULL LIMIT 1",
			$conversation_id,
			substr( $uuid, 0, 36 )
		),
		ARRAY_A
	);
	return is_array( $row ) ? $row : null;
}

/**
 * Drain the notification queue after the poll response is on the wire.
 *
 * @return void
 */
function mankai_conv_rest_schedule_tick() {
	// Flush the poll response first when the SAPI can; maybe_tick also
	// finishes the request before it drains, so the visitor never waits.
	if ( function_exists( 'fastcgi_finish_request' ) && function_exists( 'add_action' ) ) {
		add_action(
			'shutdown',
			static function () {
				fastcgi_finish_request();
				if ( function_exists( 'mankai_conv_maybe_tick' ) ) {
					mankai_conv_maybe_tick();
				}
			},
			20
		);
		return;
	}
	if ( function_exists( 'mankai_conv_maybe_tick' ) ) {
		mankai_conv_maybe_tick();
	}
}

/**
 * GET /conversations
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function mankai_conv_rest_list( WP_REST_Request $request ) {
	unset( $request );
	$rows = mankai_conv_rest_load_list();
	$out  = array();
	foreach ( $rows as $row ) {
		if ( is_array( $row ) ) {
			$out[] = mankai_conv_rest_public_conversation( $row );
		}
	}
	return new WP_REST_Response( array( 'conversations' => $out ), 200 );
}

/**
 * Conversations visible to the current viewer.
 *
 * @return array<int, array<string,mixed>>
 */
function mankai_conv_rest_load_list() {
	global $wpdb;

	if ( ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() || ! function_exists( 'mankai_conv_table' ) ) {
		return array();
	}

	$convs = mankai_conv_table();

	if ( mankai_conv_rest_is_staff() ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			"SELECT * FROM {$convs} WHERE merged_into_conversation_id = 0 AND deleted_at IS NULL ORDER BY last_message_at DESC, id DESC LIMIT 50",
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	$ids = function_exists( 'mankai_conv_client_visible_conversation_ids' )
		? mankai_conv_client_visible_conversation_ids()
		: mankai_conv_rest_cookie_conversation_ids();

	$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	if ( ! $ids ) {
		return array();
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT * FROM {$convs} WHERE id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') AND merged_into_conversation_id = 0 AND deleted_at IS NULL ORDER BY last_message_at DESC, id DESC LIMIT 50',
			$ids
		),
		ARRAY_A
	);
	return is_array( $rows ) ? $rows : array();
}

/**
 * GET /conversations/{id}
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mankai_conv_rest_one( WP_REST_Request $request ) {
	$id   = absint( $request->get_param( 'id' ) );
	$conv = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $id ) : null;
	if ( ! is_array( $conv ) ) {
		return new WP_Error(
			'cp_conv_rest_not_found',
			__( 'Conversation not found.', 'mankai-crm' ),
			array( 'status' => 404 )
		);
	}

	$participants = function_exists( 'mankai_conv_get_participants' ) ? mankai_conv_get_participants( $id ) : array();
	$public_parts = array();
	foreach ( $participants as $row ) {
		if ( is_array( $row ) ) {
			$public_parts[] = mankai_conv_rest_public_participant( $row );
		}
	}

	return new WP_REST_Response(
		array(
			'conversation' => mankai_conv_rest_public_conversation( $conv ),
			'participants' => $public_parts,
		),
		200
	);
}

/**
 * GET /conversations/{id}/messages
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mankai_conv_rest_get_messages( WP_REST_Request $request ) {
	$id   = absint( $request->get_param( 'id' ) );
	$rate = mankai_conv_rest_rate_limit( $id, 'poll' );
	if ( is_wp_error( $rate ) ) {
		return $rate;
	}
	$viewer = mankai_conv_rest_viewer( $id, $request );
	$since  = absint( $request->get_param( 'since_seq' ) );
	$limit  = absint( $request->get_param( 'limit' ) );
	$args   = array(
		'audience'  => $viewer['audience'],
		'after_seq' => $since,
	);
	if ( $limit ) {
		$args['limit'] = $limit;
	}

	$rows = function_exists( 'mankai_conv_get_messages' ) ? mankai_conv_get_messages( $id, $args ) : array();
	$out  = array();
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$public = mankai_conv_rest_public_message( $row, $viewer['audience'] );
		if ( null !== $public ) {
			$out[] = $public;
		}
	}

	// Presence piggybacks on the poll — no second request. Server throttle is 20s.
	// Hidden tabs send neither `presence` nor `touch`; do not infer anything.
	$raw_presence = sanitize_key( (string) $request->get_param( 'presence' ) );
	$touch        = (bool) absint( $request->get_param( 'touch' ) );
	if ( function_exists( 'mankai_conv_presence_from_heartbeat' ) ) {
		$presence = mankai_conv_presence_from_heartbeat( $raw_presence, $touch );
	} elseif ( in_array( $raw_presence, array( 'active', 'visible' ), true ) ) {
		$presence = $raw_presence;
	} elseif ( $touch && ! in_array( $raw_presence, array( 'hidden', 'gone' ), true ) ) {
		$presence = 'visible';
	} else {
		$presence = '';
	}
	if ( $presence && $viewer['participant_id'] && function_exists( 'mankai_conv_touch_presence' ) ) {
		mankai_conv_touch_presence( $viewer['participant_id'], $presence );
	}

	mankai_conv_rest_schedule_tick();

	return new WP_REST_Response( array( 'messages' => $out ), 200 );
}

/**
 * Attachment IDs from a send request.
 *
 * @param WP_REST_Request $request Request.
 * @return int[]
 */
function mankai_conv_rest_attachment_ids( WP_REST_Request $request ) {
	$raw = $request->get_param( 'attachments' );
	if ( is_string( $raw ) ) {
		$raw = preg_split( '/[,\s]+/', $raw );
	}
	if ( ! is_array( $raw ) ) {
		return array();
	}
	$out = array();
	foreach ( $raw as $item ) {
		$id = is_array( $item ) ? absint( $item['id'] ?? 0 ) : absint( $item );
		if ( $id && ! in_array( $id, $out, true ) ) {
			$out[] = $id;
		}
	}
	return $out;
}

/**
 * POST /conversations/{id}/attachments
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mankai_conv_rest_upload_attachment( WP_REST_Request $request ) {
	$id   = absint( $request->get_param( 'id' ) );
	$csrf = mankai_conv_rest_require_csrf( $id, $request );
	if ( is_wp_error( $csrf ) ) {
		return $csrf;
	}
	$rate = mankai_conv_rest_rate_limit( $id );
	if ( is_wp_error( $rate ) ) {
		return $rate;
	}

	// WordPress fills the request's file parameters from the upload itself, so nothing is read from $_FILES here.
	$files = $request->get_file_params();
	$file  = isset( $files['file'] ) && is_array( $files['file'] ) ? $files['file'] : array();
	if ( ! $file ) {
		return new WP_Error(
			'cp_conv_rest_empty',
			__( 'Choose a file to attach.', 'mankai-crm' ),
			array( 'status' => 400 )
		);
	}
	if ( ! function_exists( 'mankai_conv_guest_attachment_store' ) ) {
		return new WP_Error( 'cp_conv_rest_write', __( 'Attachments are not available right now.', 'mankai-crm' ), array( 'status' => 500 ) );
	}

	$stored = mankai_conv_guest_attachment_store( $id, $file );
	if ( empty( $stored['ok'] ) ) {
		$code = sanitize_key( (string) ( $stored['error_code'] ?? '' ) );
		if ( '' === $code ) {
			$code = 'cp_conv_rest_attachment';
		}
		return new WP_Error( $code, (string) ( $stored['error'] ?? '' ), array( 'status' => 400 ) );
	}

	return new WP_REST_Response(
		array(
			'ok'         => true,
			'id'         => (int) $stored['id'],
			'filename'   => (string) $stored['filename'],
			'type'       => (string) $stored['type'],
			'size'       => (int) $stored['size'],
			'size_label' => (string) $stored['size_label'],
		),
		201
	);
}

/**
 * DELETE /conversations/{id}/attachments/{att_id}
 *
 * Staff only. Bytes leave disk; the thread keeps an unavailable slot.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mankai_conv_rest_delete_attachment( WP_REST_Request $request ) {
	$id     = absint( $request->get_param( 'id' ) );
	$att_id = absint( $request->get_param( 'att_id' ) );
	$csrf   = mankai_conv_rest_require_csrf( $id, $request );
	if ( is_wp_error( $csrf ) ) {
		return $csrf;
	}
	$rate = mankai_conv_rest_rate_limit( $id );
	if ( is_wp_error( $rate ) ) {
		return $rate;
	}
	if ( ! function_exists( 'mankai_conv_attachment_delete' ) ) {
		return new WP_Error( 'cp_conv_rest_write', __( 'Attachments are not available right now.', 'mankai-crm' ), array( 'status' => 500 ) );
	}

	$deleted = mankai_conv_attachment_delete( $id, $att_id );
	if ( empty( $deleted['ok'] ) ) {
		$code = sanitize_key( (string) ( $deleted['error_code'] ?? '' ) );
		if ( '' === $code ) {
			$code = 'cp_conv_rest_not_found';
		}
		return new WP_Error( $code, (string) ( $deleted['error'] ?? '' ), array( 'status' => 404 ) );
	}

	return new WP_REST_Response(
		array(
			'ok'          => true,
			'id'          => $att_id,
			'unavailable' => true,
		),
		200
	);
}

/**
 * POST /conversations/{id}/cards/{card_id}/act
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mankai_conv_rest_card_act( WP_REST_Request $request ) {
	$id      = absint( $request->get_param( 'id' ) );
	$card_id = absint( $request->get_param( 'card_id' ) );
	$csrf    = mankai_conv_rest_require_csrf( $id, $request );
	if ( is_wp_error( $csrf ) ) {
		return $csrf;
	}
	$rate = mankai_conv_rest_rate_limit( $id );
	if ( is_wp_error( $rate ) ) {
		return $rate;
	}
	$card = function_exists( 'mankai_conv_card_get' ) ? mankai_conv_card_get( $card_id ) : null;
	if ( ! is_array( $card ) || absint( $card['conversation_id'] ?? 0 ) !== $id ) {
		return new WP_Error( 'cp_conv_card_missing', __( 'That action is no longer available.', 'mankai-crm' ), array( 'status' => 404 ) );
	}
	$user_id = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	if ( 'custom' === sanitize_key( (string) ( $card['action_type'] ?? '' ) )
		&& function_exists( 'mankai_conv_card_client_may_act' )
		&& ! mankai_conv_card_client_may_act( $card, $user_id ) ) {
		return new WP_Error( 'cp_conv_card_forbidden', __( 'You are not allowed to complete this task.', 'mankai-crm' ), array( 'status' => 403 ) );
	}
	if ( ! function_exists( 'mankai_conv_card_act' ) ) {
		return new WP_Error( 'cp_conv_card_unavailable', __( 'Actions are not available right now.', 'mankai-crm' ), array( 'status' => 500 ) );
	}
	$result = mankai_conv_card_act( $card_id, $user_id );
	if ( empty( $result['ok'] ) ) {
		return new WP_Error( 'mankai_conv_card_act', (string) ( $result['error'] ?? '' ), array( 'status' => 400 ) );
	}
	// Both copies of the card, so the thread swaps every one in place.
	$fresh = mankai_conv_card_refresh_payload( $card_id, mankai_conv_rest_viewer( $id )['audience'] );
	return new WP_REST_Response(
		array(
			'ok'            => true,
			'redirect'      => (string) ( $result['redirect'] ?? '' ),
			'card_html'     => $fresh['card_html'],
			'reminder_html' => $fresh['reminder_html'],
		),
		200
	);
}

/**
 * POST /conversations/{id}/messages
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mankai_conv_rest_post_message( WP_REST_Request $request ) {
	$id = absint( $request->get_param( 'id' ) );

	$csrf = mankai_conv_rest_require_csrf( $id, $request );
	if ( is_wp_error( $csrf ) ) {
		return $csrf;
	}
	$rate = mankai_conv_rest_rate_limit( $id );
	if ( is_wp_error( $rate ) ) {
		return $rate;
	}

	$viewer = mankai_conv_rest_post_viewer( $id, $request );
	$uuid   = sanitize_text_field( (string) $request->get_param( 'client_msg_uuid' ) );
	if ( '' === $uuid && function_exists( 'wp_generate_uuid4' ) ) {
		$uuid = wp_generate_uuid4();
	}

	if ( '' !== $uuid ) {
		$dup = mankai_conv_rest_existing_message_response( $id, $uuid, $viewer );
		if ( null !== $dup ) {
			return $dup;
		}
	}

	$body        = mankai_conv_rest_post_clean_body( $request );
	$att_payload = mankai_conv_rest_post_attachments( $id, $request );
	if ( is_wp_error( $att_payload ) ) {
		return $att_payload;
	}
	if ( '' === $body && ! $att_payload ) {
		return new WP_Error(
			'cp_conv_rest_empty',
			__( 'Message text is required.', 'mankai-crm' ),
			array( 'status' => 400 )
		);
	}

	$kind = mankai_conv_rest_post_kind( $request, $viewer );
	if ( is_wp_error( $kind ) ) {
		return $kind;
	}

	$uid   = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	$label = mankai_conv_rest_post_author_label( $uid );

	$ctx_args             = function_exists( 'mankai_conv_context_from_rest' )
		? mankai_conv_context_from_rest( $request->get_param( 'ctx' ), $viewer, $id )
		: array();
	$ctx_args['ctx_auth'] = mankai_conv_rest_message_ctx_auth( $id, $viewer );

	$mid = function_exists( 'mankai_conv_post_message' )
		? mankai_conv_post_message(
			$id,
			array_merge(
				array(
					'kind'                  => $kind,
					'author_type'           => mankai_conv_rest_author_type( $viewer ),
					'author_user_id'        => $uid,
					'author_participant_id' => $viewer['participant_id'],
					'author_label'          => $label,
					'body_text'             => $body,
					'client_msg_uuid'       => $uuid,
					'attachments'           => $att_payload,
				),
				$ctx_args
			)
		)
		: 0;

	return mankai_conv_rest_post_finish( $mid, $id, $viewer, $body, $uuid );
}

/**
 * Load one message by id.
 *
 * @param int $message_id Message ID.
 * @return array<string,mixed>|null
 */
function mankai_conv_rest_message_by_id( $message_id ) {
	global $wpdb;

	$message_id = absint( $message_id );
	if ( ! $message_id || ! function_exists( 'mankai_conv_messages_table' ) ) {
		return null;
	}
	$table = mankai_conv_messages_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$row = $wpdb->get_row(
		$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $message_id ),
		ARRAY_A
	);
	return is_array( $row ) ? $row : null;
}

/**
 * POST /conversations/{id}/read
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mankai_conv_rest_mark_read( WP_REST_Request $request ) {
	$id = absint( $request->get_param( 'id' ) );

	$csrf = mankai_conv_rest_require_csrf( $id, $request );
	if ( is_wp_error( $csrf ) ) {
		return $csrf;
	}
	$rate = mankai_conv_rest_rate_limit( $id, 'meta' );
	if ( is_wp_error( $rate ) ) {
		return $rate;
	}

	$viewer = mankai_conv_rest_viewer( $id, $request );
	$seq    = absint( $request->get_param( 'seq' ) );
	$moved  = false;
	if ( $viewer['participant_id'] && $seq && function_exists( 'mankai_conv_mark_read' ) ) {
		$moved = mankai_conv_mark_read( $viewer['participant_id'], $seq );
	}

	return new WP_REST_Response(
		array(
			'ok'    => true,
			'moved' => (bool) $moved,
		),
		200
	);
}

/**
 * POST /conversations/{id}/typing — presence heartbeat.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mankai_conv_rest_typing( WP_REST_Request $request ) {
	$id = absint( $request->get_param( 'id' ) );

	$csrf = mankai_conv_rest_require_csrf( $id, $request );
	if ( is_wp_error( $csrf ) ) {
		return $csrf;
	}
	$rate = mankai_conv_rest_rate_limit( $id, 'meta' );
	if ( is_wp_error( $rate ) ) {
		return $rate;
	}

	$viewer = mankai_conv_rest_viewer( $id, $request );
	$pid    = absint( $viewer['participant_id'] );

	if ( absint( $request->get_param( 'leave' ) ) ) {
		$cleared = false;
		if ( $pid && function_exists( 'mankai_conv_clear_presence' ) ) {
			$cleared = mankai_conv_clear_presence( $pid );
		}
		return new WP_REST_Response(
			array(
				'ok'      => true,
				'cleared' => (bool) $cleared,
			),
			200
		);
	}

	$touched  = false;
	$presence = function_exists( 'mankai_conv_presence_from_heartbeat' )
		? mankai_conv_presence_from_heartbeat( (string) $request->get_param( 'presence' ), true )
		: 'visible';
	if ( $pid && $presence && function_exists( 'mankai_conv_touch_presence' ) ) {
		$touched = mankai_conv_touch_presence( $pid, $presence );
	}

	return new WP_REST_Response(
		array(
			'ok'      => true,
			'touched' => (bool) $touched,
		),
		200
	);
}

/**
 * Enqueue the conversation poller for one conversation.
 *
 * Not hooked globally — staff and client thread pages (prompts 19 / 20) call this.
 *
 * @param int $conversation_id Conversation ID.
 * @return void
 */
function mankai_conv_enqueue_poll_script( $conversation_id, $surface = '' ) {
	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! defined( 'MANKAI_PORTAL_FILE' ) ) {
		return;
	}

	$rel = 'assets/js/cp-conversation-poll.js';
	$ver = defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : false;
	if ( function_exists( 'mankai_portal_get_asset_version' ) ) {
		$ver = mankai_portal_get_asset_version( $rel, is_string( $ver ) ? $ver : '' );
	}

	if ( function_exists( 'wp_dequeue_script' ) ) {
		wp_dequeue_script( 'mankai-conv-listener' );
	}

	wp_enqueue_script(
		'mankai-conversation-poll',
		plugins_url( $rel, MANKAI_PORTAL_FILE ),
		array( mankai_conv_thread_pops_handle() ),
		$ver,
		true
	);

	$csrf = function_exists( 'mankai_conv_csrf_token' ) ? mankai_conv_csrf_token( $conversation_id ) : '';

	// wp_localize_script appends. A second enqueue (page + drawer, or a
	// later thread bind) would leave two `var mankaiConversationPoll` assignments
	// and the first conversation's CSRF would win if the script printed early.
	if ( function_exists( 'wp_scripts' ) ) {
		$scripts = wp_scripts();
		if ( is_object( $scripts ) && method_exists( $scripts, 'add_data' ) ) {
			$scripts->add_data( 'mankai-conversation-poll', 'data', '' );
		}
	}

	wp_localize_script(
		'mankai-conversation-poll',
		'mankaiConversationPoll',
		array(
			'conversationId' => $conversation_id,
			'restRoot'       => esc_url_raw( rest_url( 'mankai-crm/v1/' ) ),
			'nonce'          => wp_create_nonce( 'wp_rest' ),
			'csrf'           => $csrf,
			'surface'        => sanitize_key( (string) $surface ),
		)
	);
}
