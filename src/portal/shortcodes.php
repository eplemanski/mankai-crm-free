<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/messages.php';

// Shortcode registration.

add_action( 'init', 'mankai_portal_register_shortcodes' );
/**
 * Registers the client portal shortcodes.
 *
 * @return void No return value.
 */
function mankai_portal_register_shortcodes() {
	add_shortcode( 'mankai_sessions_list', 'mankai_portal_shortcode_sessions_list' );
	add_shortcode( 'mankai_session_view', 'mankai_portal_shortcode_session_view' );
	add_shortcode( 'mankai_dashboard', 'mankai_portal_shortcode_dashboard' );
	add_shortcode( 'mankai_all_updates', 'mankai_portal_shortcode_all_updates' );
	add_shortcode( 'mankai_all_transactions', 'mankai_portal_shortcode_all_transactions' );
	add_shortcode( 'mankai_all_documents', 'mankai_portal_shortcode_all_documents' );
	add_shortcode( 'mankai_appointments_page', 'mankai_portal_shortcode_appointments_page' );
	add_shortcode( 'mankai_bill_pay', 'mankai_portal_shortcode_bill_pay' );
	add_shortcode( 'mankai_settings_page', 'mankai_portal_shortcode_settings_page' );
	add_shortcode( 'mankai_settings_profile_notice', 'mankai_portal_shortcode_settings_profile_notice' );
	add_shortcode( 'mankai_support_page', 'mankai_portal_shortcode_support_page' );
	add_shortcode( 'mankai_support_form_guidance', 'mankai_portal_shortcode_support_form_guidance' );
	add_shortcode( 'mankai_support_form_help', 'mankai_portal_shortcode_support_form_guidance' );
	add_shortcode( 'mankai_portal_router', 'mankai_portal_shortcode_router' );
	add_shortcode( 'mankai_route_router', 'mankai_portal_shortcode_router' );
	add_shortcode( 'mankai_portal_route_router', 'mankai_portal_shortcode_router' );
	add_shortcode( 'mankai_galleries_list', 'mankai_portal_shortcode_galleries_list' );
	add_shortcode( 'mankai_gallery_view', 'mankai_portal_shortcode_gallery_view' );
	add_shortcode( 'mankai_print_shop', 'mankai_portal_shortcode_print_shop' );
	add_shortcode( 'mankai_gift_card', 'mankai_gc_shortcode_purchase_page' );
	add_shortcode( 'mankai_messages', 'mankai_portal_shortcode_messages' );

	mankai_portal_register_retired_shortcodes();
}

/**
 * Keep the retired Projects tags claimed so stale page bodies stay quiet.
 *
 * `account/sessions` (and the pages beside it) predate the removal and still
 * hold `[mankai_projects_list]` in `post_content` on every existing install. The
 * portal renders that route through its own routing rather than by expanding
 * the page body, so nothing looked broken — but `strip_shortcodes()` only
 * strips tags that are *registered*. Left unclaimed, the literal string
 * reached the meta description, the OpenGraph and Twitter descriptions and the
 * JSON-LD of a page that is served on every visit, putting the word "projects"
 * into search snippets and share previews for a product that no longer has it.
 *
 * Claiming the tags fixes that on every install without an upgrade routine
 * touching operator content. They point at Sessions because that is where the
 * retired routes redirect, so a hand-built page carrying one still resolves to
 * something coherent.
 *
 * The retired client Files tag is deliberately left unclaimed: PRM-12 removed
 * that surface outright, and `/account/assets/` redirects before its body is
 * ever served, so it has no page to leak from.
 *
 * @return void
 */
function mankai_portal_register_retired_shortcodes() {
	add_shortcode( 'mankai_projects_list', 'mankai_portal_shortcode_sessions_list' );
	add_shortcode( 'mankai_project_view', 'mankai_portal_shortcode_session_view' );
}

/**
 * Renders the client portal messages page.
 *
 * @return string Messages markup, or an empty string when the renderer is unavailable.
 */
function mankai_portal_shortcode_messages() {
	if ( function_exists( 'mankai_portal_set_active_route_hint' ) ) {
		mankai_portal_set_active_route_hint( 'messages' );
	}
	if ( function_exists( 'mankai_conv_portal_messages_shortcode' ) ) {
		return mankai_conv_portal_messages_shortcode();
	}
	return '';
}

/**
 * Renders the sessions list for a logged-in client.
 *
 * @return string Sessions markup, or an empty string.
 */
function mankai_portal_shortcode_sessions_list() {
	if ( function_exists( 'mankai_portal_set_active_route_hint' ) ) {
		mankai_portal_set_active_route_hint( 'sessions' );
	}
	if ( ! is_user_logged_in() ) {
		return '';
	}

	$user_id = get_current_user_id();
	if ( ! function_exists( 'mankai_portal_render_sessions_list' ) ) {
		return '';
	}

	$inner = mankai_portal_render_sessions_list( $user_id );
	return function_exists( 'mankai_portal_wrap_portal' ) ? mankai_portal_wrap_portal( $inner, 0, 'sessions' ) : $inner;
}

/**
 * Renders a portal route chosen from the shortcode, the query string, or the current request.
 *
 * @param array $atts Shortcode attributes, including an optional route key.
 * @return string Route markup, or an empty string when the route has no content.
 */
function mankai_portal_shortcode_router( $atts = array() ) {
	$atts = shortcode_atts(
		array(
			'route' => '',
		),
		(array) $atts,
		'mankai_portal_router'
	);

	$route_key = sanitize_key( (string) ( $atts['route'] ?? '' ) );
	if ( '' === $route_key ) {
		$query_keys = array( 'cp_route', 'route', 'portal_route' );
		foreach ( $query_keys as $query_key ) {
			if ( ! mankai_request_has_get( $query_key ) ) {
				continue;
			}
			$route_key = mankai_request_get_key( $query_key );
			if ( '' !== $route_key ) {
				break;
			}
		}
	}
	if ( '' === $route_key && function_exists( 'mankai_portal_get_route_key_from_page' ) ) {
		$route_key = sanitize_key( (string) mankai_portal_get_route_key_from_page( get_post() ) );
	}
	if ( '' === $route_key && function_exists( 'mankai_portal_get_route_key_from_request_path' ) ) {
		$route_key = sanitize_key( (string) mankai_portal_get_route_key_from_request_path() );
	}
	if ( '' === $route_key && function_exists( 'mankai_portal_get_current_portal_route_key' ) ) {
		$route_key = sanitize_key( (string) mankai_portal_get_current_portal_route_key() );
	}
	if ( '' === $route_key ) {
		$route_key = 'dashboard';
	}

	$set_embed_mode = function_exists( 'mankai_portal_set_embed_mode' );
	if ( $set_embed_mode ) {
		mankai_portal_set_embed_mode( true );
	}

	try {
		if ( function_exists( 'mankai_portal_render_managed_route_content' ) ) {
			$inner = (string) mankai_portal_render_managed_route_content( $route_key );
			if ( '' === $inner ) {
				return '';
			}
			return '<div class="cp-portal-router" data-cp-portal-router="1" role="region" aria-label="' . esc_attr( __( 'Portal content', 'mankai-crm' ) ) . '">' . $inner . '</div>';
		}
	} finally {
		if ( $set_embed_mode ) {
			mankai_portal_set_embed_mode( false );
		}
	}

	return '';
}

/**
 * Renders the galleries list for a logged-in client.
 *
 * @return string Galleries markup, or an empty string.
 */
function mankai_portal_shortcode_galleries_list() {
	if ( ! is_user_logged_in() ) {
		return '';
	}
	if ( ! function_exists( 'mankai_portal_render_galleries_list_page' ) ) {
		return '';
	}
	return mankai_portal_render_galleries_list_page();
}

/**
 * Renders a gallery for a logged-in client or a visitor with a public token.
 *
 * @return string Gallery markup, or an empty string.
 */
function mankai_portal_shortcode_gallery_view() {
	$has_public_token = mankai_request_get_filled( 'cp_gallery_token' );
	if ( ! is_user_logged_in() && ! $has_public_token ) {
		return '';
	}
	if ( ! function_exists( 'mankai_portal_render_unified_gallery_page' ) ) {
		return '';
	}
	return mankai_portal_render_unified_gallery_page();
}

/**
 * The client's Galleries page: every gallery they may open (gallery-list.php). The old Deliverables
 * address redirects here (retired-deliverables.php).
 *
 * @return string
 */
function mankai_portal_get_galleries_list_url() {
	if ( function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$url = (string) mankai_portal_get_portal_route_url( 'galleries' );
		if ( '' !== $url ) {
			return $url;
		}
	}

	return home_url( '/account/galleries/' );
}

/**
 * Back destination from a gallery: its session's slide, else Galleries.
 *
 * @param array<string, mixed> $gallery Gallery record.
 * @return string
 */
function mankai_portal_get_gallery_back_url( $gallery = array() ) {
	$session_id = absint( is_array( $gallery ) ? ( $gallery['session_id'] ?? 0 ) : 0 );
	if ( $session_id && function_exists( 'mankai_portal_hub_return_url' ) ) {
		$slide_url = (string) mankai_portal_hub_return_url( 'gallery_view', $session_id );
		if ( '' !== $slide_url ) {
			return $slide_url;
		}
	}

	return mankai_portal_get_galleries_list_url();
}

/**
 * Return the URL for a specific gallery view.
 *
 * @param int $gallery_id Gallery ID added to the view URL.
 */
function mankai_portal_get_view_gallery_url( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	$base       = function_exists( 'mankai_portal_get_portal_route_url' )
		? mankai_portal_get_portal_route_url( 'gallery_view' )
		: home_url( '/galleries/view/' );
	return add_query_arg( 'gallery_id', $gallery_id, $base );
}

/**
 * One print order on the client's Print orders page (?cp_print_order=). The page has no list of its own:
 * its bare address goes to the Overview.
 *
 * @param int $order_id Print order (payment) post ID.
 * @return string '' without an order.
 */
function mankai_portal_get_print_order_url( $order_id ) {
	$order_id = absint( $order_id );
	return $order_id ? (string) add_query_arg( 'cp_print_order', $order_id, mankai_portal_get_print_shop_url() ) : '';
}

/**
 * Returns the portal URL for the print shop page.
 *
 * @return string Print shop page URL.
 */
function mankai_portal_get_print_shop_url() {
	return function_exists( 'mankai_portal_get_portal_route_url' )
		? mankai_portal_get_portal_route_url( 'print_shop' )
		: home_url( '/account/print-shop/' );
}
