<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Portal URL routing and access guards.

// The query string and server variables, read in one place (every file that reads a link's arguments uses it).
require_once dirname( __DIR__ ) . '/core/request-input.php';
require_once __DIR__ . '/ui-markup.php';

/**
 * Resolves a page path to a permalink, falling back to a home URL.
 *
 * @param string|array $path Page path, or a list of paths to try in order.
 * @return string Permalink of the first page that exists, else home_url() with the first path appended, else the site home URL when no usable path is given.
 */
function mankai_portal_get_page_url_by_path( $path ) {
	$paths = array();

	if ( is_array( $path ) ) {
		$paths = $path;
	} else {
		$paths = array( $path );
	}

	$clean = array();
	foreach ( $paths as $p ) {
		$p = is_string( $p ) ? trim( $p, "/ \t\n\r\0\x0B" ) : '';
		if ( '' !== $p ) {
			$clean[] = $p;
		}
	}

	if ( empty( $clean ) ) {
		return home_url( '/' );
	}

	foreach ( $clean as $p ) {
		$page = get_page_by_path( $p );
		if ( $page instanceof WP_Post ) {
			return get_permalink( $page );
		}
	}

	// Fallback if the page doesn't exist yet.
	return home_url( '/' . trim( $clean[0], '/' ) . '/' );
}

/**
 * Returns the client dashboard URL.
 *
 * @return string Dashboard URL.
 */
function mankai_portal_get_dashboard_url() {
	if ( function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		return mankai_portal_get_portal_route_url( 'dashboard' );
	}
	return mankai_portal_get_page_url_by_path( array( MANKAI_PORTAL_PATH_DASHBOARD, MANKAI_PORTAL_SLUG_DASHBOARD ) );
}

/**
 * Where a caller asking for "the projects page" is sent.
 *
 * There is no Projects page. Callers that still ask get Sessions, which is
 * where the /account/projects redirect lands them anyway.
 *
 * @return string
 */
function mankai_portal_get_projects_page_url() {
	if ( function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		return mankai_portal_get_portal_route_url( 'sessions' );
	}
	return mankai_portal_get_page_url_by_path( array( 'account/sessions', 'sessions' ) );
}

/**
 * Returns the client messages page URL.
 *
 * @return string Messages page URL.
 */
function mankai_portal_get_support_page_url() {
	if ( function_exists( 'mankai_conv_portal_messages_url' ) ) {
		return mankai_conv_portal_messages_url();
	}
	if ( function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		return mankai_portal_get_portal_route_url( 'messages' );
	}
	return home_url( '/account/messages/' );
}

/**
 * Login-screen mailto when the portal itself is unreachable.
 *
 * @return string mailto: URL or ''.
 */
function mankai_portal_support_mailto_url() {
	$email = '';
	if ( function_exists( 'mankai_portal_get_support_page_settings' ) ) {
		$sp    = mankai_portal_get_support_page_settings();
		$email = sanitize_email( (string) ( $sp['support_email'] ?? '' ) );
	}
	if ( ! is_email( $email ) && function_exists( 'get_option' ) ) {
		$email = sanitize_email( (string) get_option( 'admin_email', '' ) );
	}
	return is_email( $email ) ? ( 'mailto:' . $email ) : '';
}

/**
 * Returns the client transactions page URL.
 *
 * @return string Transactions page URL.
 */
function mankai_portal_get_transactions_page_url() {
	if ( function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		return mankai_portal_get_portal_route_url( 'transactions' );
	}
	return mankai_portal_get_page_url_by_path( array( 'account/transactions', 'transactions' ) );
}


/**
 * Returns the client billing page URL.
 *
 * @return string Billing page URL.
 */
function mankai_portal_get_bill_pay_page_url() {
	if ( function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		return mankai_portal_get_portal_route_url( 'billing' );
	}
	return mankai_portal_get_page_url_by_path( array( MANKAI_PORTAL_PATH_BILL_PAY, MANKAI_PORTAL_SLUG_BILL_PAY ) );
}

/**
 * Client-facing URL for the post stored as a "project" on payments, emails and
 * action items. This is the carrier of {{project_url}} in nine email templates.
 *
 * Each post type goes where it can actually be rendered: a session to its hub
 * slide, a stand-alone invoice to the billing route. Anything else, rows left
 * by the retired client projects included, gets the portal home rather than a
 * query string no route reads (A4-10).
 *
 * @param int $project_id Session or invoice post ID.
 * @return string Absolute URL.
 */
function mankai_portal_get_view_project_url( $project_id ) {
	$project_id = absint( $project_id );
	$post_type  = ( $project_id && function_exists( 'get_post_type' ) ) ? (string) get_post_type( $project_id ) : '';

	if ( $project_id
		&& defined( 'MANKAI_PORTAL_SESSION_CPT' )
		&& MANKAI_PORTAL_SESSION_CPT === $post_type
		&& function_exists( 'mankai_portal_get_view_session_url' ) ) {
		return mankai_portal_get_view_session_url( $project_id );
	}

	// A stand-alone invoice renders on the billing route, which reads
	// cp_bill_project (see mankai_portal_hub_absorbed_list_routes()).
	if ( $project_id
		&& defined( 'MANKAI_PORTAL_INVOICE_CPT' )
		&& MANKAI_PORTAL_INVOICE_CPT === $post_type ) {
		$bill = mankai_portal_get_bill_pay_page_url();
		if ( $bill ) {
			return add_query_arg( array( 'cp_bill_project' => $project_id ), $bill );
		}
	}

	// Anything else has no client-facing record page. Send the client to the
	// portal home without inventing a query parameter that no route consumes.
	return mankai_portal_get_dashboard_url();
}

/**
 * Client URL for a session: its slide on the hub.
 *
 * The stand-alone session record page is gone. `/account/?session_id=` is the
 * canonical destination, and the old view-session path 302s here anyway.
 *
 * @param int $session_id Session post ID.
 * @return string
 */
function mankai_portal_get_view_session_url( $session_id ) {
	$session_id = absint( $session_id );
	$base       = function_exists( 'mankai_portal_get_portal_route_url' ) ? mankai_portal_get_portal_route_url( 'dashboard' ) : mankai_portal_get_page_url_by_path( array( 'account' ) );
	return add_query_arg( array( 'session_id' => $session_id ), $base );
}

/**
 * Back-compat alias: older code references mankai_portal_get_project_view_url().
 * Keep routing logic centralized in mankai_portal_get_view_project_url().
 */
if ( ! function_exists( 'mankai_portal_get_project_view_url' ) ) {
	/**
	 * Returns the client view URL for a session or invoice post.
	 *
	 * @param int $project_id Session or invoice post ID.
	 * @return string Absolute URL.
	 */
	function mankai_portal_get_project_view_url( $project_id ) {
		return mankai_portal_get_view_project_url( $project_id );
	}
}


//
// ====== ACCESS CONTROL (portal shortcodes/pages only) ======
//

add_action( 'template_redirect', 'mankai_portal_require_login_for_portal_pages', 1 );
/**
 * Whether this request carries non-login portal access (a token or a guest cookie).
 *
 * Audit A3-02. mankai_portal_render_managed_route_template() already had exactly
 * this allowlist inline, but it is only reachable once a managed ROUTE KEY has
 * resolved. Two paths skip it and fall through to
 * mankai_portal_require_login_for_portal_pages() at template_redirect priority 1,
 * which tested is_user_logged_in() and nothing else:
 *
 *   1. An account-tree page that carries a [cp_...] shortcode but is not a
 *      managed route - the route-key guard returns before the allowlist.
 *   2. A managed route whose template file is missing - the renderer returns
 *      after the allowlist without exiting.
 *
 * In both, a visitor holding a valid gallery or questionnaire token, or a guest
 * conversation cookie, was bounced to wp-login instead of their own content.
 * It fails CLOSED, so this is a usability defect rather than a hole - but it
 * defeats the entire point of issuing the token.
 *
 * Extracted here so the two gates cannot drift apart. NOTE this deliberately
 * tests for the PRESENCE of a token, not its validity - which is exactly what
 * the original inline allowlist did. Presence only decides "do not bounce to
 * wp-login"; the page itself still validates the token before showing anything,
 * so this widens no access. Validating here as well would duplicate that check
 * in a second place and could disagree with it.
 *
 * @param string $route_key Managed route key, or '' to ask about any surface.
 * @return bool
 */
function mankai_portal_request_has_token_access( $route_key = '' ) {
	$route_key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $route_key ) : (string) $route_key;
	$any       = ( '' === $route_key );

	// Presence of a bearer token, not a form action.
	if ( ( $any || 'gallery_view' === $route_key ) && mankai_request_get_filled( 'cp_gallery_token' ) ) {
		return true;
	}
	if ( ( $any || 'questionnaire_fill' === $route_key ) && mankai_request_get_filled( 'cp_questionnaire_token' ) ) {
		return true;
	}

	if ( $any || 'messages' === $route_key ) {
		if ( function_exists( 'mankai_conv_request_has_handoff' ) && mankai_conv_request_has_handoff() ) {
			return true;
		}
		if ( function_exists( 'mankai_conv_rest_cookie_conversation_ids' ) && mankai_conv_rest_cookie_conversation_ids() ) {
			return true;
		}
		if ( function_exists( 'mankai_portal_pwa_is_guest_messages_request' ) && mankai_portal_pwa_is_guest_messages_request() ) {
			return true;
		}
	}

	return false;
}

/**
 * Redirects anonymous visitors on portal pages to the login screen.
 *
 * @return void
 */
function mankai_portal_require_login_for_portal_pages() {
	if ( is_admin() || wp_doing_ajax() ) {
		return;
	}

	if ( ! is_page() ) {
		return;
	}

	if ( ! mankai_portal_page_contains_cp_shortcodes() ) {
		return;
	}

	if ( is_user_logged_in() ) {
		return;
	}

	// Audit A3-02: a token holder is not an anonymous visitor.
	if ( mankai_portal_request_has_token_access() ) {
		return;
	}

	mankai_portal_redirect_to_login();
}

/**
 * Sends a signed-out visitor to the sign-in screen, to come back to the address they asked for.
 *
 * The return address is the request as asked for, host and path: home_url() of the request path
 * doubled a sub-folder install's folder (/blog/blog/account/), a 404 after signing in. The redirect
 * is marked uncacheable, as WordPress's own auth_redirect() does, so a page cache that ignores cookies
 * never serves it to a client who has signed in, which would send them round in a circle.
 *
 * @return void
 */
function mankai_portal_redirect_to_login() {
	$redirect_to = esc_url_raw( ( is_ssl() ? 'https://' : 'http://' ) . wp_unslash( $_SERVER['HTTP_HOST'] ?? '' ) . wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ) );
	nocache_headers();
	wp_safe_redirect( wp_login_url( wp_validate_redirect( $redirect_to, home_url( '/' ) ) ) );
	exit;
}


/**
 * Detect if current page is part of the portal and contains our shortcodes.
 * Supports Elementor by checking _elementor_data as well.
 */
function mankai_portal_page_contains_cp_shortcodes() {
	$post_id = get_queried_object_id();
	if ( ! $post_id ) {
		return false;
	}

	$page = get_post( $post_id );
	if ( ! ( $page instanceof WP_Post ) ) {
		return false;
	}

	// Only enforce on managed portal pages.
	if ( ! mankai_portal_is_account_tree_page( $page ) ) {
		return false;
	}

	if ( function_exists( 'mankai_portal_is_managed_portal_page' ) && mankai_portal_is_managed_portal_page( $page ) ) {
		return true;
	}

	$content = (string) $page->post_content;
	if ( false !== strpos( $content, '[mankai_' ) || false !== strpos( $content, '[cp_' ) ) { // [cp_ ...]: an older site's pages.
		return true;
	}

	// Elementor content is stored in JSON in meta; do a quick substring scan (cheap).
	$el_data = (string) get_post_meta( $post_id, '_elementor_data', true );
	if ( $el_data && false !== strpos( $el_data, 'cp_' ) ) {
		return true;
	}

	return false;
}

/**
 * Checks whether a page sits in the client account tree.
 *
 * @param WP_Post $page Page to test.
 * @return bool Whether the page is a portal account page.
 */
function mankai_portal_is_account_tree_page( WP_Post $page ) {
	if ( function_exists( 'mankai_portal_is_managed_portal_page' ) && mankai_portal_is_managed_portal_page( $page ) ) {
		return true;
	}

	$uri       = trim( (string) get_page_uri( $page ), '/' );
	$base_slug = function_exists( 'mankai_portal_get_portal_base_slug' ) ? mankai_portal_get_portal_base_slug() : mankai_portal_get_portal_base_slug_setting();
	$base_slug = sanitize_title( (string) $base_slug );
	if ( '' === $base_slug ) {
		$base_slug = 'account';
	}

	if ( $uri === $base_slug || 0 === strpos( $uri, $base_slug . '/' ) ) {
		return true;
	}

	// Legacy pages.
	$slug = $page->post_name;
	return in_array( $slug, array( MANKAI_PORTAL_SLUG_DASHBOARD, MANKAI_PORTAL_SLUG_PROJECTS, MANKAI_PORTAL_SLUG_VIEW_PROJECT, MANKAI_PORTAL_SLUG_SUPPORT, MANKAI_PORTAL_SLUG_BILL_PAY ), true );
}

//
// ====== UTILITY: OWNERSHIP ======
//
