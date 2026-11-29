<?php
/**
 * Route registration for the public (visitor) conversation REST routes.
 *
 * `mankai_conv_public_rest_register()` (public-rest.php) calls these in a fixed
 * order, so the routes register in the same sequence they always have. Only the
 * two routes a visitor reaches before they hold anything are open (`__return_true`):
 * bootstrap and the first message, which mint the signed visitor cookie. Each has
 * a comment saying how the handler checks the caller itself (rate limits, the
 * honeypot, the first-message timing). Every other route needs that signed cookie
 * (mankai_conv_public_rest_visitor_permission()), and its handler then checks the
 * CSRF token and origin on writes and opens only the conversation the cookie names.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the visitor session routes: bootstrap, message, messages, identify, resume, confirm and resend.
 *
 * @return void
 */
function mankai_conv_public_rest_register_session_routes() {
	register_rest_route(
		'mankai-crm/v1',
		'/public/conversation/bootstrap',
		array(
			'methods'             => 'GET',
			'callback'            => 'mankai_conv_public_rest_bootstrap',
			// Public route: it only reads the chat settings, rate limits each address and visitor id (mankai_conv_public_rate_limit()), and opens a thread only from a validly signed visitor cookie.
			'permission_callback' => '__return_true',
		)
	);

	register_rest_route(
		'mankai-crm/v1',
		'/public/conversation/message',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_public_rest_message',
			// Public route: the handler rate limits each address and visitor id, drops honeypot hits, holds a first-message minimum time, caps messages per hour, and continues only the conversation named by the signed visitor cookie.
			'permission_callback' => '__return_true',
			'args'                => array(
				'ctx' => array(
					'required' => false,
				),
			),
		)
	);

	register_rest_route(
		'mankai-crm/v1',
		'/public/conversation/messages',
		array(
			'methods'             => 'GET',
			'callback'            => 'mankai_conv_public_rest_messages',
			// Needs the signed visitor cookie (mankai_conv_public_rest_visitor_permission()); the handler then answers only for the conversation that cookie names and rate limits each address and visitor id.
			'permission_callback' => 'mankai_conv_public_rest_visitor_permission',
			'args'                => array(
				'since_seq' => array(
					'type'              => 'integer',
					'required'          => false,
					'sanitize_callback' => 'absint',
				),
			),
		)
	);

	register_rest_route(
		'mankai-crm/v1',
		'/public/conversation/identify',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_public_rest_identify',
			// Needs the signed visitor cookie (mankai_conv_public_rest_visitor_permission()); the handler rate limits each address and visitor id (5 per 15 minutes), needs the visitor's CSRF token, and answers the same whether or not the address is known.
			'permission_callback' => 'mankai_conv_public_rest_visitor_permission',
		)
	);

	register_rest_route(
		'mankai-crm/v1',
		'/public/conversation/resume',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_public_rest_resume',
			// Needs the signed visitor cookie (mankai_conv_public_rest_visitor_permission()); the handler resumes only the conversation that cookie names and rate limits each address and visitor id.
			'permission_callback' => 'mankai_conv_public_rest_visitor_permission',
		)
	);

	// The emailed code that proves the visitor's address, and a new one (public-rest-identify.php).
	register_rest_route(
		'mankai-crm/v1',
		'/public/conversation/confirm',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_public_rest_confirm',
			// Needs the signed visitor cookie (mankai_conv_public_rest_visitor_permission()); the handler rate limits each address and visitor id, needs the visitor's CSRF token, and accepts only the one-time emailed code (mankai_conv_public_code_request()).
			'permission_callback' => 'mankai_conv_public_rest_visitor_permission',
		)
	);

	register_rest_route(
		'mankai-crm/v1',
		'/public/conversation/resend',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_public_rest_resend',
			// Needs the signed visitor cookie (mankai_conv_public_rest_visitor_permission()); the handler rate limits each address and visitor id and needs the visitor's CSRF token (mankai_conv_public_code_request()).
			'permission_callback' => 'mankai_conv_public_rest_visitor_permission',
		)
	);
}

/**
 * Registers the visitor thread routes: transcript, close, new and csat.
 *
 * @return void
 */
function mankai_conv_public_rest_register_thread_routes() {
	register_rest_route(
		'mankai-crm/v1',
		'/public/conversation/transcript',
		array(
			'methods'             => 'GET',
			'callback'            => 'mankai_conv_public_rest_transcript',
			// Needs the signed visitor cookie (mankai_conv_public_rest_visitor_permission()); the handler answers only for the conversation that cookie names and rate limits each address and visitor id (6 per 10 minutes).
			'permission_callback' => 'mankai_conv_public_rest_visitor_permission',
		)
	);

	register_rest_route(
		'mankai-crm/v1',
		'/public/conversation/close',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_public_rest_close',
			// Needs the signed visitor cookie (mankai_conv_public_rest_visitor_permission()); the handler rate limits each address and visitor id, needs the visitor's CSRF token, and closes only that cookie's conversation.
			'permission_callback' => 'mankai_conv_public_rest_visitor_permission',
		)
	);

	register_rest_route(
		'mankai-crm/v1',
		'/public/conversation/new',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_public_rest_new',
			// Needs the signed visitor cookie (mankai_conv_public_rest_visitor_permission()); the handler rate limits each address and visitor id, needs the visitor's CSRF token, and starts a thread only for that visitor.
			'permission_callback' => 'mankai_conv_public_rest_visitor_permission',
		)
	);

	register_rest_route(
		'mankai-crm/v1',
		'/public/conversation/csat',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_public_rest_csat',
			// Needs the signed visitor cookie (mankai_conv_public_rest_visitor_permission()); the handler rate limits each address and visitor id, and needs the visitor's CSRF token (or the rating link's grant) and a same-site origin.
			'permission_callback' => 'mankai_conv_public_rest_visitor_permission',
			'args'                => array(
				'score' => array(
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
			),
		)
	);
}

/**
 * Permission callback for the visitor routes that act on the visitor's own chat. The request must carry a validly
 * signed, unexpired visitor cookie (mankai_conv_public_visitor_payload()): a missing, forged, expired or unsigned
 * cookie is refused before the handler runs. The handler then opens only the conversation that cookie names, and a
 * write also needs the thread's CSRF token from this site.
 *
 * @return true|WP_Error
 */
function mankai_conv_public_rest_visitor_permission() {
	if ( function_exists( 'mankai_conv_public_visitor_uuid' ) && '' !== mankai_conv_public_visitor_uuid() ) {
		return true;
	}
	return new WP_Error(
		'cp_conv_rest_forbidden',
		__( 'This chat has timed out. Please reload the page to carry on.', 'mankai-crm' ),
		array( 'status' => 403 )
	);
}

/**
 * A stale REST nonce on a public chat route counts as no sign-in instead of failing the request. The chat bubble sends
 * a signed-in client's REST nonce so their own thread opens (public-visitor.php); a page left open past the nonce's
 * life must keep working, as a guest. The user is set to nobody, so a stale or forged nonce never signs anyone in.
 *
 * @param WP_Error|true|null $result Authentication result so far.
 * @return WP_Error|true|null
 */
function mankai_conv_public_rest_stale_nonce( $result ) {
	if ( ! is_wp_error( $result ) || 'rest_cookie_invalid_nonce' !== $result->get_error_code() ) {
		return $result;
	}
	$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
	if ( ! preg_match( '#^/(?:mankai-crm|cp-portal)/v1/public/(?:conversation|guided)/#', $route ) ) {
		return $result;
	}
	wp_set_current_user( 0 );
	return true;
}
if ( function_exists( 'add_filter' ) ) {
	add_filter( 'rest_authentication_errors', 'mankai_conv_public_rest_stale_nonce', 101 );
}
