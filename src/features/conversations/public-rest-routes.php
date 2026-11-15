<?php
/**
 * Route registration for the public (visitor) conversation REST routes.
 *
 * `mankai_conv_public_rest_register()` (public-rest.php) calls these in a fixed
 * order, so the routes register in the same sequence they always have. Every
 * route is open (`__return_true`), each with a comment above it saying how the
 * handler checks the caller itself: the signed visitor cookie, rate limits, the
 * CSRF token and origin check, and the honeypot.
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
			// Public route: it answers only for the conversation named by the signed visitor cookie (mankai_conv_public_visitor_payload()) and rate limits each address and visitor id.
			'permission_callback' => '__return_true',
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
			// Public route: the handler rate limits each address and visitor id (5 per 15 minutes), needs the signed visitor cookie and the visitor's CSRF token, and answers the same whether or not the address is known.
			'permission_callback' => '__return_true',
		)
	);

	register_rest_route(
		'mankai-crm/v1',
		'/public/conversation/resume',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_public_rest_resume',
			// Public route: it resumes only the conversation named by the signed visitor cookie and rate limits each address and visitor id.
			'permission_callback' => '__return_true',
		)
	);

	// The emailed code that proves the visitor's address, and a new one (public-rest-identify.php).
	register_rest_route(
		'mankai-crm/v1',
		'/public/conversation/confirm',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_public_rest_confirm',
			// Public route: the handler rate limits each address and visitor id, needs the signed visitor cookie and the visitor's CSRF token, and accepts only the one-time emailed code (mankai_conv_public_code_request()).
			'permission_callback' => '__return_true',
		)
	);

	register_rest_route(
		'mankai-crm/v1',
		'/public/conversation/resend',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_public_rest_resend',
			// Public route: the handler rate limits each address and visitor id, and needs the signed visitor cookie and the visitor's CSRF token (mankai_conv_public_code_request()).
			'permission_callback' => '__return_true',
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
			// Public route: it answers only for the conversation named by the signed visitor cookie and rate limits each address and visitor id (6 per 10 minutes).
			'permission_callback' => '__return_true',
		)
	);

	register_rest_route(
		'mankai-crm/v1',
		'/public/conversation/close',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_public_rest_close',
			// Public route: the handler rate limits each address and visitor id, needs the signed visitor cookie and the visitor's CSRF token, and closes only that cookie's conversation.
			'permission_callback' => '__return_true',
		)
	);

	register_rest_route(
		'mankai-crm/v1',
		'/public/conversation/new',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_public_rest_new',
			// Public route: the handler rate limits each address and visitor id, needs the signed visitor cookie and the visitor's CSRF token, and starts a thread only for that visitor.
			'permission_callback' => '__return_true',
		)
	);

	register_rest_route(
		'mankai-crm/v1',
		'/public/conversation/csat',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_conv_public_rest_csat',
			// Public route: the handler rate limits each address and visitor id, and needs the signed visitor cookie, the visitor's CSRF token and a same-site origin.
			'permission_callback' => '__return_true',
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
