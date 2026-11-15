<?php
/**
 * Tokenized conversation URLs.
 *
 * Notification mail already sends `/ {base} /c/{selector}/{verifier}` and
 * `/ {base} /verify/{selector}/{verifier}` (see `mankai_conv_token_url()`). Those
 * extra segments cannot be a managed portal route: routing.php matches
 * `relative_path` by exact equality, so a route of `c` never matches
 * `c/{selector}/{verifier}`.
 *
 * This file is the HTTP entry point. It validates the token once, exchanges it
 * for a session cookie, and hands off to a URL with no secret in it (SEC-3).
 * The handoff is a same-origin HTML replace (not an immediate 303) so a
 * SameSite=Lax cookie set from an email click is sent to Messages.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/route-exchange.php';

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names only.

/**
 * Candidate request paths, preserving verifier case.
 *
 * Must not run the whole path through `strtolower()`: the verifier is a
 * case-sensitive secret.
 *
 * @param string $path Normalized path, slashes trimmed.
 * @return string[]
 */
function mankai_conv_token_route_path_candidates( $path ) {
	$path = trim( (string) $path, '/' );
	$out  = array();
	if ( '' !== $path ) {
		$out[] = $path;
	}
	if ( 0 === stripos( $path, 'index.php/' ) ) {
		$out[] = (string) substr( $path, strlen( 'index.php/' ) );
	}
	if ( preg_match( '/^[a-z]{2}(?:-[a-z]{2})?\//i', $path ) ) {
		$stripped = (string) preg_replace( '/^[a-z]{2}(?:-[a-z]{2})?\//i', '', $path, 1 );
		if ( '' !== $stripped ) {
			$out[] = $stripped;
		}
	}
	return array_values( array_unique( array_filter( $out ) ) );
}

/**
 * Match one path against the two tokenized shapes.
 *
 * @param string $path      Path with slashes trimmed. Case of selector/verifier preserved.
 * @param string $base_slug Portal base slug (not hardcoded to `account`).
 * @return array{purpose:string,selector:string,verifier:string}|null
 */
function mankai_conv_match_token_route_path( $path, $base_slug ) {
	$path      = trim( (string) $path, '/' );
	$base_slug = trim( (string) $base_slug, '/' );
	if ( '' === $path || '' === $base_slug ) {
		return null;
	}

	$segments = explode( '/', $path );
	if ( 4 !== count( $segments ) ) {
		return null;
	}

	if ( strtolower( $segments[0] ) !== strtolower( $base_slug ) ) {
		return null;
	}

	$kind = strtolower( $segments[1] );
	if ( 'c' === $kind ) {
		$purpose = 'access';
	} elseif ( 'verify' === $kind ) {
		$purpose = 'verify_email';
	} elseif ( 'rate' === $kind ) {
		$purpose = 'csat';
	} else {
		return null;
	}

	$selector = rawurldecode( $segments[2] );
	$verifier = rawurldecode( $segments[3] );
	if ( '' === $selector || '' === $verifier ) {
		return null;
	}

	return array(
		'purpose'  => $purpose,
		'selector' => $selector,
		'verifier' => $verifier,
	);
}

/**
 * Match `/c/{selector}/{verifier}` when the dashboard permalink is the front page.
 *
 * Older emails built from `mankai_portal_get_dashboard_url()` used this shape.
 *
 * @param string $path Path with slashes trimmed. Case of selector/verifier preserved.
 * @return array{purpose:string,selector:string,verifier:string}|null
 */
function mankai_conv_match_bare_token_route_path( $path ) {
	$path     = trim( (string) $path, '/' );
	$segments = explode( '/', $path );
	if ( 3 !== count( $segments ) ) {
		return null;
	}

	$kind = strtolower( $segments[0] );
	if ( 'c' === $kind ) {
		$purpose = 'access';
	} elseif ( 'verify' === $kind ) {
		$purpose = 'verify_email';
	} else {
		return null;
	}

	$selector = rawurldecode( $segments[1] );
	$verifier = rawurldecode( $segments[2] );
	if ( '' === $selector || '' === $verifier ) {
		return null;
	}

	return array(
		'purpose'  => $purpose,
		'selector' => $selector,
		'verifier' => $verifier,
	);
}

/**
 * Portal prefixes that may appear in a tokenized conversation URL.
 *
 * @param string $base_slug Preferred portal base.
 * @return string[]
 */
function mankai_conv_token_route_base_slugs( $base_slug = '' ) {
	$bases     = array();
	$base_slug = trim( (string) $base_slug, '/' );
	if ( '' !== $base_slug ) {
		$bases[] = $base_slug;
	}
	if ( function_exists( 'mankai_portal_get_portal_base_slug' ) ) {
		$setting = trim( (string) mankai_portal_get_portal_base_slug(), '/' );
		if ( '' !== $setting ) {
			$bases[] = $setting;
		}
	}
	if ( function_exists( 'mankai_conv_token_portal_base_slug' ) ) {
		$canonical = trim( (string) mankai_conv_token_portal_base_slug(), '/' );
		if ( '' !== $canonical ) {
			$bases[] = $canonical;
		}
	}
	if ( function_exists( 'mankai_portal_get_dashboard_url' ) ) {
		$dash = wp_parse_url( (string) mankai_portal_get_dashboard_url(), PHP_URL_PATH );
		$dash = is_string( $dash ) ? trim( $dash, '/' ) : '';
		if ( '' !== $dash ) {
			$bases[] = $dash;
		}
	}
	if ( empty( $bases ) ) {
		$bases[] = 'account';
	}
	return array_values( array_unique( $bases ) );
}

/**
 * Parse a request path as a tokenized conversation URL.
 *
 * @param string $path      Optional path (leading/trailing slashes ignored). Empty reads the request.
 * @param string $base_slug Optional portal base. Empty reads `mankai_portal_get_portal_base_slug()`.
 * @return array{purpose:string,selector:string,verifier:string}|null
 */
function mankai_conv_parse_token_route_path( $path = '', $base_slug = '' ) {
	if ( '' === $path ) {
		if ( function_exists( 'mankai_portal_get_normalized_request_path' ) ) {
			$path = mankai_portal_get_normalized_request_path();
		} else {
			// The address carries the token: only its path is shape-matched below and mankai_conv_token_validate() checks the token.
			$parsed = wp_parse_url( mankai_request_server_uri(), PHP_URL_PATH );
			$path   = is_string( $parsed ) ? rawurldecode( $parsed ) : '';
		}
	}

	$bases = mankai_conv_token_route_base_slugs( $base_slug );

	foreach ( mankai_conv_token_route_path_candidates( (string) $path ) as $candidate ) {
		foreach ( $bases as $slug ) {
			$match = mankai_conv_match_token_route_path( $candidate, $slug );
			if ( null !== $match ) {
				return $match;
			}
		}
		$bare = mankai_conv_match_bare_token_route_path( $candidate );
		if ( null !== $bare ) {
			return $bare;
		}
	}

	return null;
}

/**
 * Same-origin handoff after the session cookie is set.
 *
 * An immediate 303 from an email click is still a cross-site redirect chain.
 * SameSite=Lax cookies set on that response are often missing on the next
 * hop, so Messages bounces the guest to Client Access. A same-origin
 * `location.replace` (and a meta refresh for no-JS) is a first-party GET.
 *
 * @param string $location Clean destination with no verifier.
 * @return void
 */
function mankai_conv_token_route_echo_handoff_page( $location ) {
	$location = (string) $location;
	$title    = __( 'Opening conversation', 'mankai-crm' );
	$continue = __( 'Continue to conversation', 'mankai-crm' );

	echo '<!doctype html><html><head><meta charset="utf-8">';
	echo '<meta name="viewport" content="width=device-width,initial-scale=1">';
	echo '<meta name="robots" content="noindex,nofollow">';
	echo '<meta http-equiv="refresh" content="0;url=' . esc_url( $location ) . '">';
	echo '<title>' . esc_html( $title ) . '</title></head>';
	echo '<body class="cp-conv-handoff" style="font-family:system-ui,-apple-system,Segoe UI,sans-serif;max-width:34rem;margin:12vh auto;padding:0 1.25rem;color:#222;line-height:1.55;">';
	echo '<p><a href="' . esc_url( $location ) . '">' . esc_html( $continue ) . '</a></p>';
	mankai_portal_print_script_file( 'mankai-conv-handoff', 'assets/js/conv-handoff.js', array( 'mankaiConvHandoff' => array( 'to' => $location ) ) );
	echo '</body></html>';
}

/**
 * Clean destination after a successful token exchange.
 *
 * Both `access` and `verify_email` land on the client messages surface. The
 * handoff strips the verifier from the URL either way (SEC-3).
 *
 * verify_email used to fall through to the portal dashboard (audit A3-01).
 * That is /account/, and src/portal/routing.php only waives the login gate for
 * gallery_view, questionnaire_fill and messages - so a guest who had just
 * proved ownership of their address was redirected straight to wp-login, which
 * is the reported "must log in to reply" bug. messages is the one route that
 * recognises the conversation cookie the token exchange has just set.
 *
 * @param string $purpose         `access`, `verify_email` or `csat`.
 * @param int    $conversation_id Conversation to open, or 0 for the list.
 * @return string
 */
function mankai_conv_token_route_clean_url( $purpose, $conversation_id = 0 ) {
	$purpose         = is_string( $purpose ) ? strtolower( trim( $purpose ) ) : '';
	$conversation_id = absint( $conversation_id );

	/*
	 * A rating link must NOT land in the portal: mankai_conv_widget_should_render()
	 * suppresses the chat widget on /{portal_base}/…, and the rating UI lives
	 * only in that widget. Send it to the front page instead, flagged so the
	 * launcher opens itself on arrival.
	 */
	if ( 'csat' === $purpose ) {
		$home = function_exists( 'home_url' ) ? home_url( '/' ) : '/';
		return function_exists( 'add_query_arg' ) ? add_query_arg( 'cp_conv_rate', 1, $home ) : $home;
	}

	$to_messages = ( 'access' === $purpose || 'verify_email' === $purpose );

	if ( $to_messages && function_exists( 'mankai_conv_portal_messages_url' ) ) {
		$url = (string) mankai_conv_portal_messages_url( $conversation_id );
		if ( '' !== $url ) {
			return $url;
		}
	}

	if ( $to_messages && function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$url = (string) mankai_portal_get_portal_route_url( 'messages' );
		if ( '' !== $url ) {
			if ( $conversation_id && function_exists( 'add_query_arg' ) ) {
				$url = add_query_arg( 'c', $conversation_id, $url );
			}
			return $url;
		}
	}

	if ( function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$url = (string) mankai_portal_get_portal_route_url( 'dashboard' );
		if ( '' !== $url ) {
			return $url;
		}
	}
	if ( function_exists( 'mankai_portal_get_dashboard_url' ) ) {
		return (string) mankai_portal_get_dashboard_url();
	}

	$base = function_exists( 'mankai_portal_get_portal_base_slug' ) ? mankai_portal_get_portal_base_slug() : 'account';
	$base = trim( (string) $base, '/' );
	return home_url( '/' . ( '' !== $base ? $base . '/' : '' ) );
}

/**
 * Conversation id for a selector, or 0 when unknown.
 *
 * Used only by the "request a new link" form. The HTTP response never
 * distinguishes 0 from a real id.
 *
 * @param string $selector Public selector.
 * @return int
 */
function mankai_conv_token_route_conversation_id_for_selector( $selector ) {
	global $wpdb;

	$selector = trim( (string) $selector );
	if ( '' === $selector
		|| ! function_exists( 'mankai_conv_tokens_table' )
		|| ! function_exists( 'mankai_conv_schema_ready' )
		|| ! mankai_conv_schema_ready() ) {
		return 0;
	}

	$table = mankai_conv_tokens_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$id = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT conversation_id FROM {$table} WHERE selector = %s LIMIT 1",
			$selector
		)
	);

	return absint( $id );
}

/**
 * Print the generic failure page. Identical for unknown selector, wrong verifier, expired.
 *
 * @return void
 */
function mankai_conv_token_route_echo_failure_page() {
	$title   = __( 'This link is no longer valid', 'mankai-crm' );
	$message = __( 'If that link was still valid you would already be in the conversation. Request a new link below if you still need access.', 'mankai-crm' );
	$hint    = __( 'If that email matches this conversation, a new link is on its way.', 'mankai-crm' );

	mankai_conv_token_route_echo_page_open( $title, $message );
	echo '<form method="post" action="' . esc_url( '' ) . '" style="margin-top:1.5rem;">';
	wp_nonce_field( 'mankai_conv_new_link', 'mankai_conv_new_link_nonce', false, true );
	echo '<label for="cp-conv-new-link-email" style="display:block;margin:0 0 .35rem;">' . esc_html__( 'Email address', 'mankai-crm' ) . '</label>';
	echo '<input id="cp-conv-new-link-email" type="email" name="cp_conv_new_link_email" required autocomplete="email" style="width:100%;max-width:22rem;padding:.45rem .6rem;">';
	echo '<p style="margin:.75rem 0 0;"><button type="submit">' . esc_html__( 'Request a new link', 'mankai-crm' ) . '</button></p>';
	echo '<p style="margin:.75rem 0 0;color:#555;font-size:.95rem;">' . esc_html( $hint ) . '</p>';
	echo '</form>';
	echo '</body></html>';
}

/**
 * Print the start of a plain page about a conversation link: its title and one message, up to the open body.
 *
 * @param string $title   Page title and heading.
 * @param string $message What happened and what to do.
 * @return void
 */
function mankai_conv_token_route_echo_page_open( $title, $message ) {
	echo '<!doctype html><html><head><meta charset="utf-8">';
	echo '<meta name="viewport" content="width=device-width,initial-scale=1">';
	echo '<meta name="robots" content="noindex,nofollow">';
	echo '<title>' . esc_html( $title ) . '</title></head>';
	echo '<body class="expired-link" style="font-family:system-ui,-apple-system,Segoe UI,sans-serif;max-width:34rem;margin:12vh auto;padding:0 1.25rem;color:#222;line-height:1.55;">';
	echo '<h1 class="expired-link" style="font-size:1.35rem;margin:0 0 .75rem;">' . esc_html( $title ) . '</h1>';
	echo '<p>' . esc_html( $message ) . '</p>';
}

/**
 * Print the page a result names: `failure` (with the new-link form) or `retired`.
 *
 * @param string $page `failure` or `retired`.
 * @return void
 */
function mankai_conv_token_route_echo_page( $page ) {
	if ( 'retired' === $page ) {
		mankai_conv_token_route_echo_page_open(
			__( 'This link no longer works', 'mankai-crm' ),
			__( 'We now confirm emails with a 6-digit code. Go back to the chat on our website and choose Send a new code to get one.', 'mankai-crm' )
		);
		echo '</body></html>';
		return;
	}
	mankai_conv_token_route_echo_failure_page();
}

/**
 * What an old "Confirm your email" link shows: emails are now confirmed with a code typed into the chat, so the link
 * binds nothing, starts no session and checks no token. Same page for every such link, live or not.
 *
 * @return array{kind:string,status:int,page:string}
 */
function mankai_conv_token_route_verify_retired_result() {
	return array(
		'kind'   => 'failure',
		'status' => 200,
		'page'   => 'retired',
	);
}

/**
 * Process a matched token route without exiting.
 *
 * @param array{purpose:string,selector:string,verifier:string} $match Parsed path.
 * @return array{kind:string,status:int,location?:string,page?:string}
 */
function mankai_conv_process_token_route( array $match ) {
	if ( function_exists( 'mankai_conv_send_privacy_headers' ) ) {
		mankai_conv_send_privacy_headers();
	}
	if ( ! headers_sent() ) {
		header( 'X-Robots-Tag: noindex, nofollow' );
	}

	$selector = (string) ( $match['selector'] ?? '' );
	$verifier = (string) ( $match['verifier'] ?? '' );
	$purpose  = (string) ( $match['purpose'] ?? '' );

	// A link that confirmed an email on a click handed the chat to whoever had typed the address (or to whatever mail
	// scanner opened it first). Those links are retired: the code typed into the chat is the only confirmation.
	if ( 'verify_email' === $purpose ) {
		return mankai_conv_token_route_verify_retired_result();
	}

	// The replacement form is open to anyone with the link (rate-limited and non-enumerating) and carries a nonce.
	$email = '';
	if ( isset( $_POST['cp_conv_new_link_email'], $_POST['mankai_conv_new_link_nonce'] )
		&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mankai_conv_new_link_nonce'] ) ), 'mankai_conv_new_link' ) ) {
		$email = sanitize_email( wp_unslash( $_POST['cp_conv_new_link_email'] ) );
	}

	if ( '' !== $email && function_exists( 'mankai_conv_request_new_link' ) ) {
		mankai_conv_request_new_link( $email, mankai_conv_token_route_conversation_id_for_selector( $selector ) );
		return mankai_conv_token_route_failure_result( $selector );
	}

	$validated = function_exists( 'mankai_conv_token_validate' )
		? mankai_conv_token_validate( $selector, $verifier )
		: array( 'ok' => false );

	$token_purpose = (string) ( $validated['purpose'] ?? '' );
	$purpose_ok    = ! empty( $validated['ok'] ) && $token_purpose === $purpose;

	if ( $purpose_ok ) {
		return mankai_conv_token_route_exchange( $validated, $purpose );
	}

	return mankai_conv_token_route_failure_result( $selector );
}

/**
 * Handle `{base}/c/{selector}/{verifier}` and `{base}/verify/{selector}/{verifier}`.
 *
 * Anything else returns immediately so managed portal routes are untouched.
 *
 * @return void
 */
function mankai_conv_handle_token_route() {
	if ( function_exists( 'is_admin' ) && is_admin() ) {
		return;
	}
	if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
		return;
	}
	if ( function_exists( 'is_feed' ) && is_feed() ) {
		return;
	}
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return;
	}

	$match = mankai_conv_parse_token_route_path();
	if ( null === $match ) {
		return;
	}

	$result = mankai_conv_process_token_route( $match );

	if ( isset( $result['location'] ) && ( 303 === (int) $result['status'] || 'redirect' === (string) ( $result['kind'] ?? '' ) ) ) {
		if ( function_exists( 'status_header' ) ) {
			status_header( 200 );
		}
		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
		mankai_conv_token_route_echo_handoff_page( (string) $result['location'] );
		exit;
	}

	if ( function_exists( 'status_header' ) ) {
		status_header( (int) ( $result['status'] ?? 200 ) );
	}
	if ( function_exists( 'nocache_headers' ) ) {
		nocache_headers();
	}
	mankai_conv_token_route_echo_page( (string) ( $result['page'] ?? '' ) );
	exit;
}
add_action( 'template_redirect', 'mankai_conv_handle_token_route', -1 );
