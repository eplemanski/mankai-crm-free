<?php
/**
 * The chat visitor cookie (`mankai_conv_visitor`): writing it, minting it, and deciding which conversation it opens.
 *
 * The cookie is signed (mankai_conv_sign_session()) and names the visitor id, the conversation the widget is on and
 * that conversation's secret_version when it was written, so "Revoke access" (a secret_version bump) closes it like
 * every link and session cookie. On its own it opens only an anonymous chat it names itself. A thread that belongs to
 * a person (a contact, or an address several records share), or one reached by following a merge, opens only with
 * that conversation's own session cookie (mankai_conv_session_from_cookie()), which only the browser that proved the
 * address, or opened the thread's link, holds.
 *
 * A rating link gives the cookie a rating grant (rate_cid and its own token, rate_csrf): it lets that browser rate
 * that one closed conversation and nothing else.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The secret_version the cookie carries for its conversation: kept while it names the same conversation, so a
 * revoked thread stays revoked, and read fresh when it names a new one.
 *
 * @param array<string,mixed> $payload Cookie fields.
 * @param int                 $cid     Conversation the cookie will name.
 * @return int
 */
function mankai_conv_public_cookie_secret_version( array $payload, $cid ) {
	$cid = absint( $cid );
	if ( ! $cid ) {
		return 0;
	}
	if ( isset( $payload['secret_version'] ) && absint( $payload['version_of'] ?? 0 ) === $cid ) {
		return absint( $payload['secret_version'] );
	}
	$conv = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $cid ) : null;
	return is_array( $conv ) ? max( 1, absint( $conv['secret_version'] ?? 1 ) ) : 0;
}

/**
 * Write the visitor cookie (uuid + conversation pointer). No database rows.
 *
 * @param array<string,mixed> $payload Cookie fields.
 * @return void
 */
function mankai_conv_public_write_visitor_cookie( array $payload ) {
	$uuid = substr( sanitize_text_field( (string) ( $payload['visitor_uuid'] ?? '' ) ), 0, 36 );
	if ( '' === $uuid ) {
		return;
	}
	$now  = time();
	$cid  = absint( $payload['conversation_id'] ?? 0 );
	$body = array(
		'visitor_uuid'    => $uuid,
		'conversation_id' => $cid,
		'secret_version'  => mankai_conv_public_cookie_secret_version( $payload, $cid ),
		'version_of'      => $cid,
		'issued_at'       => absint( $payload['issued_at'] ?? $now ),
		'last_seen'       => $now,
		'boot_at'         => absint( $payload['boot_at'] ?? 0 ),
		'token_id'        => absint( $payload['token_id'] ?? 0 ),
	);
	if ( absint( $payload['rate_cid'] ?? 0 ) && '' !== (string) ( $payload['rate_csrf'] ?? '' ) ) {
		$body['rate_cid']  = absint( $payload['rate_cid'] );
		$body['rate_csrf'] = substr( sanitize_key( (string) $payload['rate_csrf'] ), 0, 64 );
	}
	$value = function_exists( 'mankai_conv_sign_session' ) ? mankai_conv_sign_session( $body ) : $uuid;
	$abs   = defined( 'MANKAI_CONV_COOKIE_ABSOLUTE' ) ? MANKAI_CONV_COOKIE_ABSOLUTE : ( 30 * DAY_IN_SECONDS );
	if ( ! headers_sent() ) {
		setcookie(
			'mankai_conv_visitor',
			$value,
			array(
				'expires'  => $now + $abs,
				'path'     => '/',
				'secure'   => function_exists( 'is_ssl' ) && is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}
	$_COOKIE['mankai_conv_visitor'] = $value;
}

/**
 * The signed visitor cookie, minting a new visitor id into it (no database rows) when there is none. An unsigned
 * cookie from an older version is replaced, never adopted: its id opens nothing.
 *
 * @return array<string,mixed>
 */
function mankai_conv_public_ensure_visitor() {
	$payload = mankai_conv_public_visitor_payload();
	if ( is_array( $payload ) && ! empty( $payload['visitor_uuid'] ) && empty( $payload['unsigned'] ) ) {
		if ( ! empty( $payload['_idle'] ) ) {
			unset( $payload['_idle'] );
			mankai_conv_public_write_visitor_cookie( $payload );
		}
		return $payload;
	}
	$uuid    = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'vis-', true );
	$now     = time();
	$payload = array(
		'visitor_uuid'    => substr( (string) $uuid, 0, 36 ),
		'conversation_id' => 0,
		'issued_at'       => $now,
		'last_seen'       => $now,
		'boot_at'         => 0,
		'token_id'        => 0,
	);
	mankai_conv_public_write_visitor_cookie( $payload );
	return $payload;
}

/**
 * Whether the visitor cookie may open a conversation.
 *
 * @param array<string,mixed> $payload Visitor cookie.
 * @param int                 $named   Conversation the cookie (or its visitor id) points at.
 * @param int                 $live    That conversation, after following any merge.
 * @return bool
 */
function mankai_conv_public_cookie_may_open( array $payload, $named, $live ) {
	$named = absint( $named );
	$live  = absint( $live );
	if ( function_exists( 'mankai_conv_session_from_cookie' ) ) {
		$session = mankai_conv_session_from_cookie( $live );
		if ( ! empty( $session['ok'] ) ) {
			return true;
		}
	}
	$conv = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $live ) : null;
	if ( ! is_array( $conv ) ) {
		return false;
	}
	if ( mankai_conv_public_viewer_is_contact( $conv ) ) {
		return true;
	}
	if ( $named !== $live || absint( $conv['contact_id'] ?? 0 ) || 'ambiguous' === (string) ( $conv['identity_state'] ?? '' ) ) {
		return false;
	}
	$version = absint( $payload['conversation_id'] ?? 0 ) === $live ? absint( $payload['secret_version'] ?? 1 ) : 1;
	return max( 1, $version ) === max( 1, absint( $conv['secret_version'] ?? 1 ) );
}

/**
 * Whether the signed-in WordPress user is this thread's own verified client. Signing in proved who they are, so their
 * own thread opens in the chat bubble without a chat session (a client who used the contact form while signed in
 * before chat sessions were required has none). Only WordPress's own sign-in counts: on a REST request that is the
 * REST nonce check, so the user is never taken from the request itself. Studio accounts are never a client.
 *
 * @param array<string,mixed> $conv Conversation row.
 * @return bool
 */
function mankai_conv_public_viewer_is_contact( array $conv ) {
	$user    = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	$contact = absint( $conv['contact_id'] ?? 0 );
	if ( ! $user || ! $contact || ! in_array( (string) ( $conv['identity_state'] ?? '' ), array( 'verified', 'staff_linked' ), true ) || ! function_exists( 'mankai_contact_for_wp_user' ) ) {
		return false;
	}
	if ( function_exists( 'mankai_portal_user_is_studio_account' ) && mankai_portal_user_is_studio_account( $user ) ) {
		return false;
	}
	return absint( mankai_contact_for_wp_user( $user ) ) === $contact;
}

/**
 * Conversation the visitor cookie may resume, or 0.
 *
 * @param array<string,mixed> $payload Visitor cookie.
 * @return int
 */
function mankai_conv_public_resume_conversation_id( array $payload ) {
	if ( ! empty( $payload['unsigned'] ) ) {
		return 0;
	}
	$cid = absint( $payload['conversation_id'] ?? 0 );
	if ( $cid ) {
		$live = function_exists( 'mankai_conv_resolve_live_conversation_id' ) ? absint( mankai_conv_resolve_live_conversation_id( $cid ) ) : $cid;
		if ( $live && mankai_conv_public_cookie_may_open( $payload, $cid, $live ) ) {
			return $live;
		}
	}
	$uuid  = (string) ( $payload['visitor_uuid'] ?? '' );
	$found = ( '' !== $uuid && function_exists( 'mankai_conv_get_for_visitor' ) ) ? absint( mankai_conv_get_for_visitor( $uuid ) ) : 0;
	return ( $found && mankai_conv_public_cookie_may_open( $payload, $found, $found ) ) ? $found : 0;
}

/**
 * The closed conversation a rating link let this browser rate, with the token its rating must carry, or null.
 *
 * @param array<string,mixed> $payload Visitor cookie.
 * @return array{conversation_id:int,csrf:string}|null
 */
function mankai_conv_public_rate_grant( array $payload ) {
	$cid  = absint( $payload['rate_cid'] ?? 0 );
	$csrf = (string) ( $payload['rate_csrf'] ?? '' );
	if ( ! $cid || '' === $csrf || ! empty( $payload['unsigned'] ) || ! function_exists( 'mankai_conv_get' ) || ! is_array( mankai_conv_get( $cid ) ) ) {
		return null;
	}
	return array(
		'conversation_id' => $cid,
		'csrf'            => $csrf,
	);
}

/**
 * Whether a write to the visitor's thread is same-site and carries the thread's CSRF token.
 *
 * @param int                                 $conversation_id Thread the visitor cookie resumes.
 * @param WP_REST_Request|array<string,mixed> $request         Request.
 * @return bool
 */
function mankai_conv_public_write_request_ok( $conversation_id, $request ) {
	if ( function_exists( 'mankai_conv_request_origin_ok' ) && ! mankai_conv_request_origin_ok() ) {
		return false;
	}
	$csrf = (string) mankai_conv_public_param( $request, 'csrf', '' );
	return '' !== $csrf && function_exists( 'mankai_conv_verify_csrf' ) && mankai_conv_verify_csrf( absint( $conversation_id ), $csrf );
}

/**
 * The refusal a write without a valid CSRF token or from another site gets.
 *
 * @return WP_Error
 */
function mankai_conv_public_csrf_refusal() {
	return mankai_conv_public_rest_err( new WP_Error( 'mankai_conv_rest_csrf', __( 'Security check failed.', 'mankai-crm' ), array( 'status' => 403 ) ) );
}

/**
 * Issue an access token and exchange it for the existing session cookie.
 *
 * @param int $conversation_id Conversation ID.
 * @param int $participant_id  Client participant.
 * @return int Token id, or 0.
 */
function mankai_conv_public_issue_access( $conversation_id, $participant_id ) {
	if ( ! function_exists( 'mankai_conv_token_issue' ) ) {
		return 0;
	}
	$token = mankai_conv_token_issue( $conversation_id, $participant_id, 'access' );
	if ( is_wp_error( $token ) || ! is_array( $token ) ) {
		return 0;
	}
	if ( function_exists( 'mankai_conv_start_session' ) ) {
		mankai_conv_start_session(
			array(
				'ok'              => true,
				'conversation_id' => $conversation_id,
				'participant_id'  => $participant_id,
				'token_id'        => absint( $token['id'] ?? 0 ),
			)
		);
	}
	return absint( $token['id'] ?? 0 );
}
