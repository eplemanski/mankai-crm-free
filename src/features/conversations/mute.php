<?php
/**
 * Tokenized mute endpoint.
 *
 * Reached from the `List-Unsubscribe` header and the secondary link in every
 * notification. The link puts its token in the query string, where server logs, Referer
 * headers and mail scanners see it, so it carries a 'mute' token that can only mute or
 * unmute, never open the thread. Access tokens from older emails still mute until they
 * expire. Both live in the conversation tokens table, so revocation and rate limiting apply.
 *
 * Two clients share this URL (RFC 8058 §3.2):
 *
 * - Humans, prefetchers and link scanners hit it with GET. GET only renders a
 *   confirmation form; it never mutates. The form POSTs with a WordPress nonce.
 * - Mailbox providers (Gmail, Yahoo) that honor RFC 8058 send POST with body
 *   `List-Unsubscribe=One-Click` (and the companion header
 *   `List-Unsubscribe-Post: List-Unsubscribe=One-Click` on the original email).
 *   That POST applies the mute immediately — one-click must not ask again.
 *
 * `List-Unsubscribe` itself stays the GET URL so a prefetch cannot mute anyone.
 *
 * Registered on `template_redirect` at priority 0, before any output.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** How long a mute lasts. */
if ( ! defined( 'MANKAI_CONV_MUTE_DURATION' ) ) {
	define( 'MANKAI_CONV_MUTE_DURATION', 30 * DAY_IN_SECONDS );
}

/**
 * Whether this request is the mute endpoint.
 *
 * @return bool
 */
function mankai_conv_is_mute_request() {
	$fields = mankai_conv_mute_request_fields();
	return $fields['present'];
}

/**
 * Everything the mute endpoint reads from the request, read in one place.
 *
 * The confirmation page's form posts a WordPress nonce, which is checked here. A mailbox provider's
 * one-click POST (RFC 8058) carries none: the signed token in the address is its credential, and
 * nothing is changed without that token being valid (mankai_conv_mute_apply()).
 *
 * The query key is in links already emailed: it keeps its name.
 *
 * @return array{present:bool,conversation_id:int,selector:string,verifier:string,one_click:bool,nonce_ok:bool,action:string}
 */
function mankai_conv_mute_request_fields() {
	$fields = array(
		'present'         => false,
		'conversation_id' => 0,
		'selector'        => '',
		'verifier'        => '',
		'one_click'       => false,
		'nonce_ok'        => false,
		'action'          => 'mute',
	);

	$is_post = 'POST' === mankai_request_method();
	if ( $is_post && isset( $_POST['cp_conv_mute_nonce'] ) ) {
		$fields['nonce_ok'] = (bool) wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cp_conv_mute_nonce'] ) ), 'mankai_conv_mute' );
	}

	$from_get  = mankai_request_get_text( 'cp_conv_mute' );
	$from_post = isset( $_POST['cp_conv_mute'] ) ? sanitize_text_field( wp_unslash( $_POST['cp_conv_mute'] ) ) : '';
	$empty     = array( '', '0' );

	$fields['present']         = ! in_array( $from_get, $empty, true ) || ! in_array( $from_post, $empty, true );
	$fields['conversation_id'] = absint( mankai_request_has_get( 'cp_conv_mute' ) ? $from_get : $from_post );
	$fields['selector']        = mankai_request_get_text( 's' );
	$fields['verifier']        = mankai_request_get_text( 'v' );
	if ( '' === $fields['selector'] && isset( $_POST['s'] ) ) {
		$fields['selector'] = sanitize_text_field( wp_unslash( $_POST['s'] ) );
	}
	if ( '' === $fields['verifier'] && isset( $_POST['v'] ) ) {
		$fields['verifier'] = sanitize_text_field( wp_unslash( $_POST['v'] ) );
	}

	if ( ! $is_post ) {
		return $fields;
	}

	$fields['one_click'] = isset( $_POST['List-Unsubscribe'] ) && 'One-Click' === sanitize_text_field( wp_unslash( $_POST['List-Unsubscribe'] ) );
	if ( $fields['one_click'] ) {
		// The one-click body is never a form post: its nonce (if any) and action do not count.
		$fields['nonce_ok'] = false;
		return $fields;
	}

	$action = isset( $_POST['cp_conv_mute_action'] ) ? sanitize_key( wp_unslash( $_POST['cp_conv_mute_action'] ) ) : 'mute';
	if ( in_array( $action, array( 'mute', 'unmute' ), true ) ) {
		$fields['action'] = $action;
	}
	return $fields;
}

/**
 * Handle `?cp_conv_mute=<id>&s=<selector>&v=<verifier>`.
 *
 * Every outcome for a given request shape is byte-identical whether or not the
 * token was valid, so this cannot be used as an oracle for which conversations
 * exist.
 *
 * @return void
 */
function mankai_conv_handle_mute_request() {
	if ( ! mankai_conv_is_mute_request() ) {
		return;
	}

	mankai_conv_serve_mute_request();
	exit;
}
add_action( 'template_redirect', 'mankai_conv_handle_mute_request', 0 );

/**
 * RFC 8058 companion header so mailbox providers POST instead of GET.
 *
 * @param array<string,mixed> $atts wp_mail attributes.
 * @return array<string,mixed>
 */
function mankai_conv_mail_add_list_unsubscribe_post( $atts ) {
	if ( ! is_array( $atts ) ) {
		return $atts;
	}
	$headers = $atts['headers'] ?? array();
	if ( is_string( $headers ) ) {
		$headers = preg_split( '/\r\n|\n|\r/', $headers ) ?: array();
	}
	if ( ! is_array( $headers ) ) {
		return $atts;
	}

	$has_unsub = false;
	$has_post  = false;
	foreach ( $headers as $header ) {
		$line = strtolower( ltrim( (string) $header ) );
		if ( 0 === strpos( $line, 'list-unsubscribe:' ) ) {
			$has_unsub = true;
		}
		if ( 0 === strpos( $line, 'list-unsubscribe-post:' ) ) {
			$has_post = true;
		}
	}
	if ( $has_unsub && ! $has_post ) {
		$headers[]       = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
		$atts['headers'] = $headers;
	}
	return $atts;
}
add_filter( 'wp_mail', 'mankai_conv_mail_add_list_unsubscribe_post' );

/**
 * Serve the mute endpoint: print the page for this request.
 *
 * @return void
 */
function mankai_conv_serve_mute_request() {
	$fields = mankai_conv_mute_request_fields();
	$params = array(
		'conversation_id' => $fields['conversation_id'],
		'selector'        => $fields['selector'],
		'verifier'        => $fields['verifier'],
	);

	if ( function_exists( 'mankai_conv_send_privacy_headers' ) ) {
		mankai_conv_send_privacy_headers();
	}

	$limited = function_exists( 'mankai_pi_rate_limit' ) && function_exists( 'mankai_pi_client_ip' )
		&& is_wp_error( mankai_pi_rate_limit( 'conv_mute', array( mankai_pi_client_ip() ), 10, 900 ) );

	$method   = mankai_request_method() ? mankai_request_method() : 'GET';
	$is_rfc   = $fields['one_click'];
	$nonce_ok = $fields['nonce_ok'];
	$action   = $fields['action'];

	if ( ! $limited && ( $is_rfc || $nonce_ok ) ) {
		mankai_conv_mute_apply( $params, $is_rfc ? 'mute' : $action );
	}

	if ( 'GET' === $method || ( 'POST' === $method && ! $is_rfc && ! $nonce_ok ) ) {
		mankai_conv_render_mute_confirm_page();
		return;
	}

	mankai_conv_render_mute_result_page( $is_rfc ? 'mute' : $action );
}

/**
 * Apply mute or unmute when the token authorizes this conversation.
 *
 * @param array{conversation_id:int,selector:string,verifier:string} $params Request params.
 * @param string                                                     $action 'mute' or 'unmute'.
 * @return bool
 */
function mankai_conv_mute_apply( array $params, $action ) {
	if ( ! function_exists( 'mankai_conv_token_validate' ) || ! function_exists( 'mankai_conv_mute' ) ) {
		return false;
	}

	$validated = mankai_conv_token_validate( $params['selector'], $params['verifier'] );
	if ( empty( $validated['ok'] )
		|| ! in_array( (string) ( $validated['purpose'] ?? '' ), array( 'mute', 'access' ), true )
		|| absint( $validated['conversation_id'] ?? 0 ) !== $params['conversation_id']
		|| absint( $validated['participant_id'] ?? 0 ) <= 0 ) {
		return false;
	}

	$participant_id  = absint( $validated['participant_id'] );
	$conversation_id = $params['conversation_id'];
	$until           = ( 'unmute' === $action )
		? null
		: gmdate( 'Y-m-d H:i:s', time() + MANKAI_CONV_MUTE_DURATION );

	$ok = mankai_conv_mute( $participant_id, $until );
	if ( ! $ok ) {
		return false;
	}

	if ( 'mute' === $action && function_exists( 'mankai_conv_notify_cancel' ) ) {
		mankai_conv_notify_cancel( $conversation_id, $participant_id );
	}

	if ( function_exists( 'mankai_conv_log_event' ) ) {
		mankai_conv_log_event(
			$conversation_id,
			'notify_suppressed',
			array(
				'participant_id' => $participant_id,
				'reason'         => ( 'unmute' === $action ) ? 'unmuted_by_recipient' : 'muted_by_recipient',
			),
			array( 'actor_type' => 'client' )
		);
	}

	return true;
}

/**
 * Confirmation page: never mutates. Same bytes for a valid or invalid token.
 *
 * @return void
 */
function mankai_conv_render_mute_confirm_page() {
	status_header( 200 );
	if ( function_exists( 'nocache_headers' ) ) {
		nocache_headers();
	}

	$title   = __( 'Confirm notification preference', 'mankai-crm' );
	$message = __( 'If this link is still valid, you can stop email about this conversation for 30 days, or undo a mute you just made. Nothing changes until you confirm.', 'mankai-crm' );

	mankai_conv_echo_mute_page_top( $title, $message );
	// Empty action posts back to this URL so the page never echoes the token.
	echo '<form method="post" action="">';
	wp_nonce_field( 'mankai_conv_mute', 'cp_conv_mute_nonce', false, true );
	echo '<input type="hidden" name="cp_conv_mute_action" value="mute">';
	echo '<p style="margin:1.5rem 0 0.75rem;"><button type="submit">' . esc_html__( 'Stop emails about this conversation', 'mankai-crm' ) . '</button></p>';
	echo '</form>';
	echo '<form method="post" action="">';
	wp_nonce_field( 'mankai_conv_mute', 'cp_conv_mute_nonce', false, true );
	echo '<input type="hidden" name="cp_conv_mute_action" value="unmute">';
	echo '<p><button type="submit">' . esc_html__( 'Undo mute and resume emails', 'mankai-crm' ) . '</button></p>';
	echo '</form>';
	mankai_conv_echo_mute_page_bottom();
}

/**
 * Print the top of a mute page: document head, title and message.
 *
 * @param string $title   Page title.
 * @param string $message Short explanation.
 * @return void
 */
function mankai_conv_echo_mute_page_top( $title, $message ) {
	echo '<!doctype html><html><head><meta charset="utf-8">';
	echo '<meta name="viewport" content="width=device-width,initial-scale=1">';
	echo '<meta name="robots" content="noindex,nofollow">';
	echo '<title>' . esc_html( $title ) . '</title></head>';
	echo '<body style="font-family:system-ui,-apple-system,Segoe UI,sans-serif;max-width:34rem;margin:12vh auto;padding:0 1.25rem;color:#222;line-height:1.55;">';
	echo '<h1 style="font-size:1.35rem;margin:0 0 .75rem;">' . esc_html( $title ) . '</h1>';
	echo '<p>' . esc_html( $message ) . '</p>';
}

/**
 * Print the bottom of a mute page: the way back to the site.
 *
 * @return void
 */
function mankai_conv_echo_mute_page_bottom() {
	echo '<p style="margin-top:2rem;"><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Return to the site', 'mankai-crm' ) . '</a></p>';
	echo '</body></html>';
}

/**
 * Result page after a mutating POST. Same bytes whether the token was valid.
 *
 * @param string $action 'mute' or 'unmute'.
 * @return void
 */
function mankai_conv_render_mute_result_page( $action ) {
	status_header( 200 );
	if ( function_exists( 'nocache_headers' ) ) {
		nocache_headers();
	}

	if ( 'unmute' === $action ) {
		$title   = __( 'Notification preference updated', 'mankai-crm' );
		$message = __( 'If that link was still valid, email about this conversation can resume. You can still open the conversation from a link you already have.', 'mankai-crm' );
	} else {
		$title   = __( 'Notifications muted', 'mankai-crm' );
		$message = __( 'If that link was still valid, you will not receive further email about this conversation for the next 30 days. You can still open it any time from a link you already have.', 'mankai-crm' );
	}

	mankai_conv_echo_mute_page_top( $title, $message );
	mankai_conv_echo_mute_page_bottom();
}
