<?php
/**
 * Unauthenticated public conversation REST under `mankai-crm/v1/public/conversation`.
 *
 * Bootstrap is read-only. The first substantive message creates exactly one
 * conversation. Identify is Phase 02's claim path — it never binds a contact.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/public-rest-routes.php';
require_once __DIR__ . '/public-rest-message.php';
require_once __DIR__ . '/public-rest-identify.php';
require_once __DIR__ . '/public-visitor.php';

if ( ! defined( 'MANKAI_CONV_PUBLIC_BODY_MAX' ) ) {
	define( 'MANKAI_CONV_PUBLIC_BODY_MAX', 4000 );
}
if ( ! defined( 'MANKAI_CONV_PUBLIC_MSGS_PER_HOUR' ) ) {
	define( 'MANKAI_CONV_PUBLIC_MSGS_PER_HOUR', 40 );
}
// New chats one IP address may start per day. It was 3, which a single person
// testing "Start a new chat" (or a household, office, or phone carrier sharing
// one address) used up almost at once. The per-minute limiter, honeypot and
// first-message timing still stop scripted abuse.
if ( ! defined( 'MANKAI_CONV_PUBLIC_CONVOS_PER_DAY' ) ) {
	define( 'MANKAI_CONV_PUBLIC_CONVOS_PER_DAY', 20 );
}
if ( ! defined( 'MANKAI_CONV_PUBLIC_MIN_FIRST_MS' ) ) {
	define( 'MANKAI_CONV_PUBLIC_MIN_FIRST_MS', 2000 );
}

/**
 * Register the five public conversation routes.
 *
 * @return void
 */
function mankai_conv_public_rest_register() {
	mankai_conv_public_rest_register_session_routes();
	mankai_conv_public_rest_register_thread_routes();
}

/**
 * Rate-limit a public conversation route (IP + visitor uuid).
 *
 * @param string $action Budget name.
 * @param string $uuid   Visitor uuid.
 * @param int    $max    Hits per window.
 * @param int    $window Window seconds.
 * @return true|WP_Error
 */
function mankai_conv_public_rate_limit( $action, $uuid, $max, $window ) {
	if ( ! function_exists( 'mankai_pi_rate_limit' ) || ! function_exists( 'mankai_pi_client_ip' ) ) {
		return true;
	}
	$limited = mankai_pi_rate_limit(
		$action,
		array( mankai_pi_client_ip(), (string) $uuid ),
		(int) $max,
		(int) $window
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
 * The visitor id of a valid signed chat cookie, or ''. An unsigned cookie from an older version names nobody.
 *
 * @return string
 */
function mankai_conv_public_visitor_uuid() {
	$payload = mankai_conv_public_visitor_payload();
	return is_array( $payload ) && empty( $payload['unsigned'] ) ? substr( sanitize_text_field( (string) ( $payload['visitor_uuid'] ?? '' ) ), 0, 36 ) : '';
}

/**
 * Decode the signed visitor cookie, or null when missing/forged/expired.
 *
 * @return array<string,mixed>|null
 */
function mankai_conv_public_visitor_payload() {
	if ( empty( $_COOKIE['mankai_conv_visitor'] ) ) {
		return null;
	}
	$raw = sanitize_text_field( wp_unslash( (string) $_COOKIE['mankai_conv_visitor'] ) );
	if ( '' === $raw || false === strpos( $raw, '.' ) || ! function_exists( 'mankai_conv_parse_session' ) ) {
		$uuid = substr( $raw, 0, 36 );
		if ( '' === $uuid ) {
			return null;
		}
		// A cookie without a signature carries no conversation and no boot time, and is marked so that it opens
		// nothing and is replaced, never adopted. The `mankai_conv_pre_visitor_payload` filter may stand in for a
		// signed cookie (test suite only: MANKAI_PHPUNIT_SEAMS).
		$unsigned = array(
			'visitor_uuid'    => $uuid,
			'conversation_id' => 0,
			'issued_at'       => time(),
			'last_seen'       => time(),
			'boot_at'         => 0,
			'token_id'        => 0,
		);
		return defined( 'MANKAI_PHPUNIT_SEAMS' ) ? (array) apply_filters( 'mankai_conv_pre_visitor_payload', $unsigned, $uuid ) : $unsigned + array( 'unsigned' => true );
	}
	$payload = mankai_conv_parse_session( $raw );
	if ( ! is_array( $payload ) || empty( $payload['visitor_uuid'] ) ) {
		return null;
	}
	$issued = absint( $payload['issued_at'] ?? 0 );
	$seen   = absint( $payload['last_seen'] ?? $issued );
	$now    = time();
	$idle   = defined( 'MANKAI_CONV_COOKIE_IDLE' ) ? MANKAI_CONV_COOKIE_IDLE : ( 12 * HOUR_IN_SECONDS );
	$abs    = defined( 'MANKAI_CONV_COOKIE_ABSOLUTE' ) ? MANKAI_CONV_COOKIE_ABSOLUTE : ( 30 * DAY_IN_SECONDS );
	if ( ! $issued || ( $now - $issued ) > $abs ) {
		return null;
	}
	if ( ( $now - $seen ) > $idle ) {
		$payload['_idle'] = true;
	}
	// A cookie written before cookies carried the thread's secret_version was written under version 1: it keeps
	// that, so a thread revoked since (version 2 or later) stays closed to it, and no rewrite can re-stamp it.
	if ( absint( $payload['conversation_id'] ?? 0 ) && ! isset( $payload['secret_version'] ) ) {
		$payload['secret_version'] = 1;
		$payload['version_of']     = absint( $payload['conversation_id'] );
	}
	return $payload;
}

/**
 * Widget config. Read-only.
 *
 * @return array<string,mixed>
 */
function mankai_conv_public_widget_config() {
	$settings = function_exists( 'mankai_conv_get_settings' ) ? mankai_conv_get_settings() : array();
	$enabled  = array_key_exists( 'widget_enabled', $settings ) ? ! empty( $settings['widget_enabled'] ) : true;
	$greeting = isset( $settings['widget_greeting'] ) ? sanitize_text_field( (string) $settings['widget_greeting'] ) : '';
	if ( '' === $greeting ) {
		$greeting = __( 'Hi. Send a message and we will get back to you.', 'mankai-crm' );
	}
	$away = function_exists( 'mankai_conv_availability_widget_state' )
		? mankai_conv_availability_widget_state()
		: array(
			'away'    => false,
			'message' => ''
		);

	$nudge_enabled = array_key_exists( 'nudge_enabled', $settings ) ? ! empty( $settings['nudge_enabled'] ) : true;
	$nudge_message = isset( $settings['nudge_message'] ) ? sanitize_text_field( (string) $settings['nudge_message'] ) : '';
	if ( '' === $nudge_message ) {
		$nudge_message = __( 'Need help? Ask us anything.', 'mankai-crm' );
	}
	$nudge_delay = isset( $settings['nudge_delay'] ) ? absint( $settings['nudge_delay'] ) : 12;
	$nudge_delay = max( 3, min( 600, $nudge_delay ) );

	return array(
		'enabled'         => (bool) $enabled,
		'greeting'        => $greeting,
		'staff_available' => $enabled && mankai_conv_public_staff_available(),
		'away'            => (bool) $away['away'],
		'away_message'    => (string) $away['message'],
		'nudge_enabled'   => (bool) ( $enabled && $nudge_enabled ),
		'nudge_message'   => $nudge_message,
		'nudge_delay'     => $nudge_delay,
	);
}

/**
 * Whether any staff has been seen recently. Read-only.
 *
 * @return bool
 */
function mankai_conv_public_staff_available() {
	global $wpdb;
	if ( ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() || ! function_exists( 'mankai_conv_participants_table' ) ) {
		return false;
	}
	$table = mankai_conv_participants_table();
	$since = gmdate( 'Y-m-d H:i:s', time() - 900 );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$hit = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT id FROM %i WHERE party_type = 'staff' AND revoked_at IS NULL AND last_seen_at >= %s LIMIT 1",
			array( $table, $since )
		)
	);
	return (bool) $hit;
}

/**
 * Visitor-facing identity, never the staff vocabulary.
 *
 * @param array<string,mixed> $conv Conversation row.
 * @return string anonymous|pending|verified
 */
function mankai_conv_public_visitor_facing_state( array $conv ) {
	$raw = sanitize_key( (string) ( $conv['identity_state'] ?? 'anonymous' ) );
	if ( in_array( $raw, array( 'verified', 'staff_linked' ), true ) ) {
		return 'verified';
	}
	if ( in_array( $raw, array( 'asserted', 'claim_pending', 'ambiguous' ), true ) ) {
		return 'pending';
	}
	return 'anonymous';
}

/**
 * Conversation fields the widget may see. Never raw identity_state.
 *
 * @param array<string,mixed> $conv Conversation row.
 * @return array<string,mixed>
 */
function mankai_conv_public_conversation_meta( array $conv ) {
	$visitor_state = mankai_conv_public_visitor_facing_state( $conv );
	$meta          = array(
		'status'        => sanitize_key( (string) ( $conv['status'] ?? 'open' ) ),
		'visitor_state' => $visitor_state,
		'last_seq'      => absint( $conv['last_seq'] ?? 0 ),
		// Rides every bootstrap AND every poll, so the prompt appears as soon as
		// staff close the thread without the widget needing its own endpoint.
		'csat_state'    => function_exists( 'mankai_conv_csat_state' ) ? mankai_conv_csat_state( $conv ) : 'none',
	);

	// While a code is outstanding, echo back the address this visitor typed so
	// the code box can name it after a reload. It is the cookie holder's own
	// input, never a looked-up contact address, and only the pending state pays
	// for the query.
	if ( 'pending' === $visitor_state && function_exists( 'mankai_conv_claim_latest' ) ) {
		$claim = mankai_conv_claim_latest( absint( $conv['id'] ?? 0 ) );
		if ( is_array( $claim ) && 'pending' === (string) ( $claim['state'] ?? '' ) ) {
			$pending_email = sanitize_email( (string) ( $claim['email'] ?? '' ) );
			if ( '' !== $pending_email ) {
				$meta['pending_email'] = $pending_email;
			}
		}
	}

	return $meta;
}

/**
 * Strict public message fields. No kind, html, cards, emails, or tokens.
 *
 * @param array<string,mixed> $row Message row.
 * @return array<string,mixed>
 */
function mankai_conv_public_message_payload( array $row ) {
	return array(
		'id'              => absint( $row['id'] ?? 0 ),
		'seq'             => absint( $row['seq'] ?? 0 ),
		'author_type'     => sanitize_key( (string) ( $row['author_type'] ?? '' ) ),
		'author_label'    => sanitize_text_field( (string) ( $row['author_label'] ?? '' ) ),
		'body_text'       => function_exists( 'mankai_portal_replace_em_dashes' )
			? mankai_portal_replace_em_dashes( (string) ( $row['body_text'] ?? '' ) )
			: (string) ( $row['body_text'] ?? '' ),
		'created_at'      => (string) ( $row['created_at'] ?? '' ),
		'client_msg_uuid' => sanitize_text_field( (string) ( $row['client_msg_uuid'] ?? '' ) ),
	);
}

/**
 * Public message payload plus any files on it, for the widget.
 *
 * Files a studio sends in the chat never reached the visitor: the strict payload
 * above carries text only. Attachments ride along here as signed, participant-
 * bound URLs (the same ones the client portal uses), and only when the message
 * actually has files, so a text message keeps exactly the strict shape.
 *
 * @param array<string,mixed> $row             Message row.
 * @param int                 $conversation_id Conversation ID.
 * @param int                 $participant_id  The visitor's client participant.
 * @return array<string,mixed>
 */
function mankai_conv_public_message_view( array $row, $conversation_id, $participant_id ) {
	$out = mankai_conv_public_message_payload( $row );

	// Studio replies, and a live chat's "joined"/"left" lines, say who (name + photo); the visitor's own messages don't.
	$author_type = sanitize_key( (string) ( $row['author_type'] ?? '' ) );
	$out         = function_exists( 'mankai_gchat_public_event' ) ? mankai_gchat_public_event( $out, $row ) : $out;
	if ( in_array( $author_type, array( 'staff', 'assistant' ), true ) || isset( $out['event'] ) ) {
		$uid  = absint( $row['author_user_id'] ?? 0 );
		$name = '';
		if ( $uid && function_exists( 'get_userdata' ) ) {
			$user = get_userdata( $uid );
			if ( $user ) {
				$name = mankai_i18n_full_name( (string) $user->first_name, (string) $user->last_name );
				if ( '' === $name ) {
					$name = (string) $user->display_name;
				}
			}
		}
		if ( '' === $name ) {
			$name = (string) ( $row['author_label'] ?? '' );
		}
		$name = sanitize_text_field( $name );
		if ( '' !== $name ) {
			$out['author_name'] = $name;
		}
		$photo = ( $uid && function_exists( 'mankai_ui_person_photo_url' ) ) ? (string) mankai_ui_person_photo_url( $uid ) : '';
		if ( '' !== $photo && function_exists( 'esc_url_raw' ) ) {
			$photo = esc_url_raw( $photo );
		}
		if ( '' !== $photo ) {
			$out['author_avatar'] = $photo;
		}
	}

	if ( ! function_exists( 'mankai_conv_public_message_attachments' ) ) {
		return $out;
	}
	$atts = array();
	foreach ( mankai_conv_public_message_attachments( $row, absint( $conversation_id ), absint( $participant_id ) ) as $att ) {
		$atts[] = array(
			'id'          => absint( $att['id'] ?? 0 ),
			'filename'    => sanitize_text_field( (string) ( $att['filename'] ?? '' ) ),
			'type'        => sanitize_key( (string) ( $att['type'] ?? '' ) ),
			'size_label'  => sanitize_text_field( (string) ( $att['size_label'] ?? '' ) ),
			'is_image'    => ! empty( $att['is_image'] ),
			'unavailable' => ! empty( $att['unavailable'] ),
			'url'         => (string) ( $att['url'] ?? '' ),
			'preview_url' => (string) ( $att['preview_url'] ?? '' ),
		);
	}
	if ( $atts ) {
		$out['attachments'] = $atts;
	}
	return $out;
}

/**
 * Wrap a public REST payload and send privacy headers.
 *
 * @param array<string,mixed> $data   Body.
 * @param int                 $status HTTP status.
 * @return WP_REST_Response
 */
function mankai_conv_public_rest_ok( array $data, $status = 200 ) {
	if ( function_exists( 'mankai_conv_send_privacy_headers' ) ) {
		mankai_conv_send_privacy_headers();
	}
	return new WP_REST_Response( $data, (int) $status );
}

/**
 * Privacy-headered error.
 *
 * @param WP_Error $error Error.
 * @return WP_Error
 */
function mankai_conv_public_rest_err( $error ) {
	if ( function_exists( 'mankai_conv_send_privacy_headers' ) ) {
		mankai_conv_send_privacy_headers();
	}
	return $error;
}

/**
 * Success-shaped decoy for honeypot / min-time failures.
 *
 * @param string $body Sanitized body.
 * @param string $uuid Client message uuid.
 * @return WP_REST_Response
 */
function mankai_conv_public_message_decoy( $body, $uuid ) {
	return mankai_conv_public_rest_ok(
		array(
			'ok'              => true,
			'conversation_id' => 0,
			'message'         => mankai_conv_public_message_payload(
				array(
					'id'              => 0,
					'seq'             => 1,
					'author_type'     => 'client',
					'author_label'    => '',
					'body_text'       => $body,
					'created_at'      => gmdate( 'Y-m-d H:i:s' ),
					'client_msg_uuid' => $uuid,
				)
			),
		)
	);
}

/**
 * Whether the honeypot was filled.
 *
 * @param mixed $value REST param.
 * @return bool
 */
function mankai_conv_public_honeypot_tripped( $value ) {
	if ( is_string( $value ) && '' !== trim( $value ) ) {
		return true;
	}
	return function_exists( 'mankai_pi_honeypot_tripped' ) && mankai_pi_honeypot_tripped( 'website' );
}

/**
 * Read a REST or array param.
 *
 * @param mixed  $request Request object or array.
 * @param string $key     Param name.
 * @param mixed  $default Default.
 * @return mixed
 */
function mankai_conv_public_param( $request, $key, $default = null ) {
	if ( is_array( $request ) ) {
		return array_key_exists( $key, $request ) ? $request[ $key ] : $default;
	}
	if ( is_object( $request ) && method_exists( $request, 'get_param' ) ) {
		$val = $request->get_param( $key );
		return null === $val ? $default : $val;
	}
	return $default;
}

/**
 * GET /public/conversation/bootstrap
 *
 * @param WP_REST_Request|array<string,mixed> $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mankai_conv_public_rest_bootstrap( $request ) {
	unset( $request );
	$presented = ! empty( $_COOKIE['mankai_conv_visitor'] );
	$prior     = $presented ? mankai_conv_public_visitor_payload() : null;
	$visitor   = is_array( $prior ) && empty( $prior['unsigned'] ) ? $prior : mankai_conv_public_ensure_visitor();
	$uuid      = (string) ( $visitor['visitor_uuid'] ?? '' );
	$rate      = mankai_conv_public_rate_limit( 'conv_public_bootstrap', $uuid, 30, 60 );
	if ( is_wp_error( $rate ) ) {
		return mankai_conv_public_rest_err( $rate );
	}

	// Resume only when the caller presented a still-valid cookie.
	$cid = ( $presented && is_array( $prior ) ) ? mankai_conv_public_resume_conversation_id( $prior ) : 0;
	if ( empty( $visitor['boot_at'] ) ) {
		$visitor['boot_at'] = time();
	}
	// The cookie is re-issued pointing at what this request could open, never at a thread it could not (revoked,
	// someone else's, a merge it may not follow).
	$visitor['conversation_id'] = $cid;
	mankai_conv_public_write_visitor_cookie( $visitor );

	$config = mankai_conv_public_widget_config();
	$out    = array(
		'ok'              => true,
		'enabled'         => ! empty( $config['enabled'] ),
		'greeting'        => (string) $config['greeting'],
		'staff_available' => ! empty( $config['staff_available'] ),
		'away'            => ! empty( $config['away'] ),
		'away_message'    => (string) ( $config['away_message'] ?? '' ),
		'nudge_enabled'   => ! empty( $config['nudge_enabled'] ),
		'nudge_message'   => (string) ( $config['nudge_message'] ?? '' ),
		'nudge_delay'     => absint( $config['nudge_delay'] ?? 12 ),
	);

	$grant = ( ! $cid && is_array( $prior ) ) ? mankai_conv_public_rate_grant( $prior ) : null;
	if ( $cid && function_exists( 'mankai_conv_get' ) ) {
		$conv = mankai_conv_get( $cid );
		if ( is_array( $conv ) ) {
			$out['conversation_id'] = $cid;
			$out                    = array_merge( $out, mankai_conv_public_conversation_meta( $conv ) );
			if ( function_exists( 'mankai_conv_csrf_token' ) ) {
				$out['csrf'] = mankai_conv_csrf_token( $cid );
			}
		}
	} elseif ( $grant && function_exists( 'mankai_conv_csat_state' ) ) {
		// A rating link: the rating prompt for that closed chat, and nothing of the chat itself.
		$conv              = (array) mankai_conv_get( $grant['conversation_id'] );
		$out['status']     = sanitize_key( (string) ( $conv['status'] ?? 'closed' ) );
		$out['csat_state'] = mankai_conv_csat_state( $conv );
		$out['csrf']       = $grant['csrf'];
	}

	return mankai_conv_public_rest_ok( $out );
}

/**
 * Sanitize a public message body. Empty after this is not substantive.
 *
 * @param string $body Raw body.
 * @return string
 */
function mankai_conv_public_sanitize_body( $body ) {
	$body = (string) $body;
	$body = (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $body );
	$body = wp_strip_all_tags( $body );
	$body = function_exists( 'sanitize_textarea_field' ) ? sanitize_textarea_field( $body ) : trim( $body );
	if ( strlen( $body ) > MANKAI_CONV_PUBLIC_BODY_MAX ) {
		$body = substr( $body, 0, MANKAI_CONV_PUBLIC_BODY_MAX );
	}
	if ( function_exists( 'mankai_portal_replace_em_dashes' ) ) {
		$body = mankai_portal_replace_em_dashes( $body );
	}
	return trim( $body );
}

/**
 * Messages sent in this conversation in the last hour.
 *
 * @param int $conversation_id Conversation ID.
 * @return int
 */
function mankai_conv_public_messages_last_hour( $conversation_id ) {
	global $wpdb;
	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id || ! function_exists( 'mankai_conv_messages_table' ) ) {
		return 0;
	}
	$table = mankai_conv_messages_table();
	$since = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM %i WHERE conversation_id = %d AND author_type = 'client' AND deleted_at IS NULL AND created_at >= %s",
			array( $table, $conversation_id, $since )
		)
	);
}

/**
 * Conversations created from this IP today.
 *
 * @return int
 */
function mankai_conv_public_convos_today() {
	$ip = function_exists( 'mankai_pi_client_ip' ) ? mankai_pi_client_ip() : '';
	if ( '' === $ip ) {
		return 0;
	}
	$key = 'mankai_conv_pub_convos_' . md5( strtolower( $ip ) );
	return absint( get_transient( $key ) );
}

/**
 * Increment the per-IP daily conversation counter.
 *
 * @return void
 */
function mankai_conv_public_convos_today_bump() {
	$ip = function_exists( 'mankai_pi_client_ip' ) ? mankai_pi_client_ip() : '';
	if ( '' === $ip ) {
		return;
	}
	$key = 'mankai_conv_pub_convos_' . md5( strtolower( $ip ) );
	set_transient( $key, mankai_conv_public_convos_today() + 1, DAY_IN_SECONDS );
}

/**
 * POST /public/conversation/message
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mankai_conv_public_rest_message( $request ) {
	$visitor = mankai_conv_public_ensure_visitor();
	$intake  = mankai_conv_public_message_intake( $request, $visitor );
	if ( is_object( $intake ) ) {
		return $intake;
	}
	$uuid     = $intake['uuid'];
	$body     = $intake['body'];
	$msg_uuid = $intake['msg_uuid'];

	$existing = mankai_conv_public_message_gate( $visitor, $body, $msg_uuid );
	if ( is_object( $existing ) ) {
		return $existing;
	}

	$created_now = false;
	if ( ! $existing ) {
		$existing = mankai_conv_public_message_start_conversation( $uuid );
		if ( is_object( $existing ) ) {
			return $existing;
		}
		$created_now = true;
	}

	$pid = function_exists( 'mankai_conv_claim_client_participant_id' )
		? mankai_conv_claim_client_participant_id( $existing )
		: 0;

	$dup = mankai_conv_public_message_dup_response( $existing, $msg_uuid, $pid );
	if ( null !== $dup ) {
		return $dup;
	}

	$mid = mankai_conv_public_message_store( $request, $existing, $pid, $body, $msg_uuid, $uuid );
	if ( ! $mid ) {
		return mankai_conv_public_rest_err(
			new WP_Error( 'cp_conv_rest_write', __( 'Could not send that message.', 'mankai-crm' ), array( 'status' => 400 ) )
		);
	}

	if ( $created_now || empty( $visitor['token_id'] ) ) {
		$visitor['token_id']        = mankai_conv_public_issue_access( $existing, $pid );
		$visitor['conversation_id'] = $existing;
	}
	$visitor['conversation_id'] = $existing;
	mankai_conv_public_write_visitor_cookie( $visitor );

	$row = mankai_conv_public_message_response_row( $existing, $mid, $body, $msg_uuid );

	$out = array(
		'ok'              => true,
		'conversation_id' => $existing,
		'message'         => mankai_conv_public_message_view( $row, $existing, $pid ),
	);
	if ( function_exists( 'mankai_conv_csrf_token' ) ) {
		$out['csrf'] = mankai_conv_csrf_token( $existing );
	}
	return mankai_conv_public_rest_ok( $out );
}

/**
 * GET /public/conversation/messages
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mankai_conv_public_rest_messages( $request ) {
	$payload = mankai_conv_public_visitor_payload();
	$uuid    = is_array( $payload ) ? (string) ( $payload['visitor_uuid'] ?? '' ) : '';
	$rate    = mankai_conv_public_rate_limit( 'conv_public_poll', $uuid, 90, 60 );
	if ( is_wp_error( $rate ) ) {
		return mankai_conv_public_rest_err( $rate );
	}

	$cid = is_array( $payload ) ? mankai_conv_public_resume_conversation_id( $payload ) : 0;
	if ( ! $cid ) {
		return mankai_conv_public_rest_err(
			new WP_Error( 'cp_conv_rest_forbidden', __( 'No conversation to load.', 'mankai-crm' ), array( 'status' => 403 ) )
		);
	}

	$since = absint( mankai_conv_public_param( $request, 'since_seq', 0 ) );
	$rows  = function_exists( 'mankai_conv_get_messages' )
		? mankai_conv_get_messages(
			$cid,
			array(
				'audience'  => 'client',
				'after_seq' => $since,
				'limit'     => 50,
			)
		)
		: array();
	// Signed file links are bound to the visitor's own client participant.
	$pid = function_exists( 'mankai_conv_claim_client_participant_id' )
		? mankai_conv_claim_client_participant_id( $cid )
		: 0;
	$out = array();
	foreach ( $rows as $row ) {
		if ( is_array( $row ) ) {
			$out[] = mankai_conv_public_message_view( $row, $cid, $pid );
		}
	}
	$payload_out = array(
		'ok'              => true,
		'conversation_id' => $cid,
		'messages'        => $out,
	);
	$conv        = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $cid ) : null;
	if ( is_array( $conv ) ) {
		$payload_out = array_merge( $payload_out, mankai_conv_public_conversation_meta( $conv ) );
	}
	return mankai_conv_public_rest_ok( $payload_out );
}

/**
 * GET /public/conversation/transcript
 *
 * The visitor's own copy of their own thread, as plain text in a JSON envelope.
 * Same audience rule as the staff export: internal notes are never included.
 *
 * @param WP_REST_Request|array<string,mixed> $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mankai_conv_public_rest_transcript( $request ) {
	unset( $request );

	$payload = mankai_conv_public_visitor_payload();
	$uuid    = is_array( $payload ) ? (string) ( $payload['visitor_uuid'] ?? '' ) : '';
	$rate    = mankai_conv_public_rate_limit( 'conv_public_transcript', $uuid, 6, 600 );
	if ( is_wp_error( $rate ) ) {
		return mankai_conv_public_rest_err( $rate );
	}

	$cid = is_array( $payload ) ? mankai_conv_public_resume_conversation_id( $payload ) : 0;
	if ( ! $cid ) {
		return mankai_conv_public_rest_err(
			new WP_Error( 'cp_conv_rest_forbidden', __( 'No conversation to download.', 'mankai-crm' ), array( 'status' => 403 ) )
		);
	}

	$conv = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $cid ) : null;
	if ( ! is_array( $conv ) || ! function_exists( 'mankai_conv_transcript_build_text' ) ) {
		return mankai_conv_public_rest_err(
			new WP_Error( 'cp_conv_rest_write', __( 'That transcript could not be built.', 'mankai-crm' ), array( 'status' => 400 ) )
		);
	}

	$messages = mankai_conv_transcript_messages( $cid );

	return mankai_conv_public_rest_ok(
		array(
			'ok'       => true,
			'filename' => mankai_conv_transcript_filename( $cid ) . '.txt',
			'body'     => mankai_conv_transcript_build_text( $conv, $messages ),
		)
	);
}

/**
 * POST /public/conversation/close
 *
 * Lets the visitor end their own chat. A guest chat is archived and can never
 * be reopened; a lead's or client's is closed, and Start a new chat reopens it.
 *
 * @param WP_REST_Request|array<string,mixed> $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mankai_conv_public_rest_close( $request ) {
	$payload = mankai_conv_public_visitor_payload();
	$uuid    = is_array( $payload ) ? (string) ( $payload['visitor_uuid'] ?? '' ) : '';
	$rate    = mankai_conv_public_rate_limit( 'conv_public_close', $uuid, 10, 600 );
	if ( is_wp_error( $rate ) ) {
		return mankai_conv_public_rest_err( $rate );
	}

	$cid = is_array( $payload ) ? mankai_conv_public_resume_conversation_id( $payload ) : 0;
	if ( ! $cid ) {
		return mankai_conv_public_rest_err(
			new WP_Error( 'cp_conv_rest_forbidden', __( 'No conversation to close.', 'mankai-crm' ), array( 'status' => 403 ) )
		);
	}
	if ( ! mankai_conv_public_write_request_ok( $cid, $request ) ) {
		return mankai_conv_public_csrf_refusal();
	}

	// Identity-aware: a guest chat is archived, a lead's or client's is closed.
	$ended = function_exists( 'mankai_conv_end' ) ? mankai_conv_end( $cid, 'client', 0 ) : '';
	$conv  = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $cid ) : null;

	// Already ended counts as success, so a double-tap is harmless.
	if ( '' === $ended && ( ! is_array( $conv ) || 'open' === (string) ( $conv['status'] ?? '' ) ) ) {
		return mankai_conv_public_rest_err(
			new WP_Error( 'cp_conv_rest_write', __( 'That chat could not be ended.', 'mankai-crm' ), array( 'status' => 400 ) )
		);
	}

	$out = array(
		'ok'              => true,
		'conversation_id' => $cid,
	);
	if ( is_array( $conv ) ) {
		$out = array_merge( $out, mankai_conv_public_conversation_meta( $conv ) );
	}

	return mankai_conv_public_rest_ok( $out );
}

/**
 * POST /public/conversation/new
 *
 * "Start a new chat" after one ended. A guest's archived thread keeps its
 * history but gives up the visitor id, so their next message opens a fresh
 * thread. A lead or client keeps one thread per person, so theirs is reopened.
 *
 * @param WP_REST_Request|array<string,mixed> $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mankai_conv_public_rest_new( $request ) {
	$payload = mankai_conv_public_visitor_payload();
	$uuid    = is_array( $payload ) ? (string) ( $payload['visitor_uuid'] ?? '' ) : '';
	$rate    = mankai_conv_public_rate_limit( 'conv_public_new', $uuid, 10, 600 );
	if ( is_wp_error( $rate ) ) {
		return mankai_conv_public_rest_err( $rate );
	}

	$cid = is_array( $payload ) ? mankai_conv_public_resume_conversation_id( $payload ) : 0;
	if ( ! $cid ) {
		// Nothing to restart: the widget is already on a clean slate.
		return mankai_conv_public_rest_ok(
			array(
				'ok'              => true,
				'conversation_id' => 0,
				'started'         => 'new'
			)
		);
	}

	if ( ! mankai_conv_public_write_request_ok( $cid, $request ) ) {
		return mankai_conv_public_csrf_refusal();
	}

	$conv   = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $cid ) : null;
	$status = is_array( $conv ) ? (string) ( $conv['status'] ?? '' ) : '';

	// "Start a new chat" always starts fresh for a guest: whatever state the old
	// chat is in, including one left 'closed' by older code, it is archived first.
	if ( 'archived' !== $status && function_exists( 'mankai_conv_is_guest_chat' ) && mankai_conv_is_guest_chat( $conv ) && function_exists( 'mankai_conv_end' ) ) {
		mankai_conv_end( $cid, 'client', 0 );
		$conv   = mankai_conv_get( $cid );
		$status = is_array( $conv ) ? (string) ( $conv['status'] ?? '' ) : '';
	}

	if ( 'archived' === $status ) {
		if ( function_exists( 'mankai_conv_release_visitor' ) ) {
			mankai_conv_release_visitor( $cid );
		}
		// Point the cookie away from the finished chat; the next message makes a new one.
		$payload['conversation_id'] = 0;
		$payload['token_id']        = 0;
		mankai_conv_public_write_visitor_cookie( $payload );
		return mankai_conv_public_rest_ok(
			array(
				'ok'              => true,
				'conversation_id' => 0,
				'started'         => 'new'
			)
		);
	}

	if ( 'closed' === $status && function_exists( 'mankai_conv_reopen' ) ) {
		mankai_conv_reopen( $cid, 'client', 0 );
		$conv = mankai_conv_get( $cid );
	}

	$out = array(
		'ok'              => true,
		'conversation_id' => $cid,
		'started'         => 'reopened',
	);
	if ( is_array( $conv ) ) {
		$out = array_merge( $out, mankai_conv_public_conversation_meta( $conv ) );
	}

	return mankai_conv_public_rest_ok( $out );
}

/**
 * POST /public/conversation/csat
 *
 * Rates the visitor's own closed conversation, or the one a rating link let
 * this browser rate (mankai_conv_public_rate_grant()). Either way the request
 * must come from this site with the matching token: the thread's CSRF token,
 * or the rating grant's own.
 *
 * @param WP_REST_Request|array<string,mixed> $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mankai_conv_public_rest_csat( $request ) {
	$payload = mankai_conv_public_visitor_payload();
	$uuid    = is_array( $payload ) ? (string) ( $payload['visitor_uuid'] ?? '' ) : '';
	$rate    = mankai_conv_public_rate_limit( 'conv_public_csat', $uuid, 10, 600 );
	if ( is_wp_error( $rate ) ) {
		return mankai_conv_public_rest_err( $rate );
	}

	$cid   = is_array( $payload ) ? mankai_conv_public_resume_conversation_id( $payload ) : 0;
	$grant = ( ! $cid && is_array( $payload ) ) ? mankai_conv_public_rate_grant( $payload ) : null;
	if ( ! $cid && ! $grant ) {
		return mankai_conv_public_rest_err(
			new WP_Error( 'cp_conv_rest_forbidden', __( 'No conversation to rate.', 'mankai-crm' ), array( 'status' => 403 ) )
		);
	}
	$submitted = (string) mankai_conv_public_param( $request, 'csrf', '' );
	$granted   = $grant && '' !== $submitted && hash_equals( $grant['csrf'], $submitted ) && ( ! function_exists( 'mankai_conv_request_origin_ok' ) || mankai_conv_request_origin_ok() );
	if ( $cid ? ! mankai_conv_public_write_request_ok( $cid, $request ) : ! $granted ) {
		return mankai_conv_public_csrf_refusal();
	}

	$target  = $cid ? $cid : $grant['conversation_id'];
	$score   = absint( mankai_conv_public_param( $request, 'score', 0 ) );
	$comment = (string) mankai_conv_public_param( $request, 'comment', '' );

	if ( ! function_exists( 'mankai_conv_csat_save' ) || ! mankai_conv_csat_save( $target, $score, $comment ) ) {
		return mankai_conv_public_rest_err(
			new WP_Error( 'cp_conv_rest_write', __( 'That rating could not be saved.', 'mankai-crm' ), array( 'status' => 400 ) )
		);
	}

	$out  = array(
		'ok'              => true,
		'conversation_id' => $cid,
	);
	$conv = ( $cid && function_exists( 'mankai_conv_get' ) ) ? mankai_conv_get( $cid ) : null;
	if ( is_array( $conv ) ) {
		$out = array_merge( $out, mankai_conv_public_conversation_meta( $conv ) );
	} else {
		$out['csat_state'] = 'done';
	}

	return mankai_conv_public_rest_ok( $out );
}

/**
 * Apply identify side effects that must not appear in the response.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $email           Claimed email.
 * @param string $name            Claimed name.
 * @return void
 */
function mankai_conv_public_identify_side_effects( $conversation_id, $email, $name ) {
	$conversation_id = absint( $conversation_id );
	if ( ! $conversation_id ) {
		return;
	}

	// The name they typed becomes how staff see this chat (list, header, Details).
	// Every staff surface reads it from the client participant's display_name.
	// mankai_conv_add_participant() hands back the visitor's existing anonymous row
	// untouched, so the name used to be dropped; write it onto that row instead.
	if ( $name && function_exists( 'mankai_conv_claim_client_participant_id' ) ) {
		$client_pid = absint( mankai_conv_claim_client_participant_id( $conversation_id ) );
		if ( $client_pid && function_exists( 'mankai_conv_participants_table' ) && function_exists( 'mankai_conv_schema_ready' ) && mankai_conv_schema_ready() ) {
			global $wpdb;
			$wpdb->update(
				mankai_conv_participants_table(),
				array( 'display_name' => substr( sanitize_text_field( $name ), 0, 191 ) ),
				array( 'id' => $client_pid ),
				array( '%s' ),
				array( '%d' )
			);
		} elseif ( ! $client_pid && function_exists( 'mankai_conv_add_participant' ) ) {
			mankai_conv_add_participant(
				$conversation_id,
				array(
					'party_type'   => 'client',
					'display_name' => $name,
				)
			);
		}
	}

	$resolved = function_exists( 'mankai_conv_claim_resolve_email' )
		? mankai_conv_claim_resolve_email( $email )
		: array( 'kind' => 'none' );
	$kind     = (string) ( $resolved['kind'] ?? 'none' );

	if ( 'none' === $kind ) {
		$lead_args = array(
			'client_email' => $email,
			'client_name'  => $name,
		);
		// The `mankai_conv_pre_create_lead` filter may create the lead in place of the contacts code (test suite only: MANKAI_PHPUNIT_SEAMS).
		if ( null === ( defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_conv_pre_create_lead', null, $lead_args ) : null ) && function_exists( 'mankai_contact_safe_create_lead' ) ) {
			mankai_contact_safe_create_lead( $lead_args );
		}
	}

	$state = 'claim_pending';
	if ( 'ambiguous' === $kind ) {
		$state = 'ambiguous';
	} elseif ( in_array( $kind, array( 'single_lead', 'single_user' ), true ) ) {
		$state = 'asserted';
	}

	if ( function_exists( 'mankai_conv_schema_ready' ) && mankai_conv_schema_ready() ) {
		global $wpdb;
		$wpdb->update(
			mankai_conv_table(),
			array(
				'identity_state' => $state,
				'updated_at'     => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => $conversation_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}
}

/**
 * POST /public/conversation/resume
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function mankai_conv_public_rest_resume( $request ) {
	unset( $request );
	$payload = mankai_conv_public_visitor_payload();
	$uuid    = is_array( $payload ) ? (string) ( $payload['visitor_uuid'] ?? '' ) : '';
	$rate    = mankai_conv_public_rate_limit( 'conv_public_resume', $uuid, 20, 60 );
	if ( is_wp_error( $rate ) ) {
		return mankai_conv_public_rest_err( $rate );
	}

	if ( ! is_array( $payload ) ) {
		return mankai_conv_public_rest_err(
			new WP_Error( 'cp_conv_rest_forbidden', __( 'Could not resume that conversation.', 'mankai-crm' ), array( 'status' => 403 ) )
		);
	}

	$cid = mankai_conv_public_resume_conversation_id( $payload );
	if ( ! $cid ) {
		return mankai_conv_public_rest_err(
			new WP_Error( 'cp_conv_rest_forbidden', __( 'Could not resume that conversation.', 'mankai-crm' ), array( 'status' => 403 ) )
		);
	}

	$pid = function_exists( 'mankai_conv_claim_client_participant_id' )
		? mankai_conv_claim_client_participant_id( $cid )
		: 0;
	if ( $pid && empty( $payload['token_id'] ) ) {
		$payload['token_id'] = mankai_conv_public_issue_access( $cid, $pid );
	}
	$payload['conversation_id'] = $cid;
	mankai_conv_public_write_visitor_cookie( $payload );

	$conv = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $cid ) : null;
	$out  = array(
		'ok'              => true,
		'conversation_id' => $cid,
	);
	if ( is_array( $conv ) ) {
		$out = array_merge( $out, mankai_conv_public_conversation_meta( $conv ) );
	} else {
		$out['last_seq'] = 0;
	}
	if ( function_exists( 'mankai_conv_csrf_token' ) ) {
		$out['csrf'] = mankai_conv_csrf_token( $cid );
	}
	return mankai_conv_public_rest_ok( $out );
}
