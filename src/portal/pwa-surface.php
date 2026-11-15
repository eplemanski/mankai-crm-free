<?php
/**
 * Client portal PWA surface (Ava). Separate from staff /mkportal mobile.
 *
 * Cookie name is mankai_portal_surface (pwa|desktop). Do not reuse the staff
 * admin-surface cookie or the staff mobile-surface helper.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cookie / query key for the client PWA viewport.
 *
 * @return string
 */
function mankai_portal_pwa_surface_cookie_name() {
	return 'mankai_portal_surface';
}

/**
 * HTML class applied to the client wrap and body on the PWA surface.
 *
 * @return string
 */
function mankai_portal_pwa_surface_class() {
	return 'cp-portal--pwa-surface';
}

/**
 * Clear the per-request surface cache (tests).
 *
 * @return void
 */
function mankai_portal_pwa_reset_surface_state() {
	unset( $GLOBALS['mankai_portal_pwa_is_surface'] );
}

/**
 * Whether this request is an embed (staff preview / iframe) wrap.
 *
 * @return bool
 */
function mankai_portal_pwa_is_embed_request() {
	return function_exists( 'mankai_portal_is_embed_mode' ) && mankai_portal_is_embed_mode();
}

/**
 * Whether this request is a public token page (no PWA chrome).
 *
 * @return bool
 */
function mankai_portal_pwa_is_public_token_request() {
	if ( mankai_request_get_filled( 'cp_gallery_token' ) || mankai_request_get_filled( 'cp_questionnaire_token' ) ) {
		return true;
	}
	return false;
}

/**
 * Guest Messages: conversation cookie, no login.
 *
 * @return bool
 */
function mankai_portal_pwa_is_guest_messages_request() {
	if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
		return false;
	}
	if ( function_exists( 'mankai_conv_rest_cookie_conversation_ids' ) ) {
		$ids = mankai_conv_rest_cookie_conversation_ids();
		if ( ! empty( $ids ) ) {
			return true;
		}
	}
	foreach ( array_keys( (array) $_COOKIE ) as $name ) {
		if ( preg_match( '/^mankai_conv_(\d+)$/', (string) $name, $m ) && (int) $m[1] > 0 ) {
			return true;
		}
	}
	return false;
}

/**
 * Public marketing / purchase pages that must stay out of the PWA shell.
 *
 * @return bool
 */
function mankai_portal_pwa_is_public_form_request() {
	if ( function_exists( 'mankai_gc_purchase_request_has_shortcode' ) && mankai_gc_purchase_request_has_shortcode() ) {
		return true;
	}
	if ( function_exists( 'mankai_fb_public_shortcodes_need_portal_css' ) && mankai_fb_public_shortcodes_need_portal_css() ) {
		return true;
	}
	return false;
}

/**
 * Whether this request must not get the client dock or back bar.
 *
 * @param string $route_key Current portal route when known.
 * @return bool
 */
function mankai_portal_pwa_should_skip_client_chrome( $route_key = '' ) {
	$route_key = sanitize_key( (string) $route_key );
	if ( mankai_portal_pwa_is_public_token_request() ) {
		return true;
	}
	if ( mankai_portal_pwa_is_public_form_request() ) {
		return true;
	}
	if ( ! mankai_portal_pwa_is_guest_messages_request() ) {
		return false;
	}
	$route_key = sanitize_key( (string) $route_key );
	return ( '' === $route_key || 'messages' === $route_key );
}

/**
 * Whether this request is a wrapped client portal page (not staff, not embed).
 *
 * @return bool
 */
function mankai_portal_pwa_is_client_wrap_request() {
	if ( function_exists( 'is_admin' ) && is_admin() ) {
		return false;
	}
	if ( mankai_portal_pwa_is_embed_request() ) {
		return false;
	}
	if ( mankai_portal_pwa_should_skip_client_chrome() ) {
		return false;
	}
	// Wrap bypass only prevents a second shell; the request is still a client page.
	// Home (and other inner renderers) run while bypass is on — do not cache a
	// false surface from that window or featured cards stay on the desktop path.
	if ( function_exists( 'mankai_portal_should_enqueue_frontend_assets' ) ) {
		return (bool) mankai_portal_should_enqueue_frontend_assets();
	}
	return false;
}

/**
 * Persist pwa|desktop on mankai_portal_surface.
 *
 * @param string $surface pwa or desktop.
 * @return void
 */
function mankai_portal_pwa_sync_surface_cookie( $surface ) {
	$surface = sanitize_key( (string) $surface );
	if ( 'pwa' !== $surface && 'desktop' !== $surface ) {
		return;
	}

	$name    = mankai_portal_pwa_surface_cookie_name();
	$current = '';
	if ( isset( $_COOKIE[ $name ] ) ) {
		$current = sanitize_key( (string) wp_unslash( $_COOKIE[ $name ] ) );
	}
	if ( $current === $surface ) {
		return;
	}

	$path   = defined( 'COOKIEPATH' ) ? (string) COOKIEPATH : '/';
	$domain = defined( 'COOKIE_DOMAIN' ) ? (string) COOKIE_DOMAIN : '';
	$ttl    = defined( 'DAY_IN_SECONDS' ) ? time() + (int) DAY_IN_SECONDS : time() + 86400;

	if ( function_exists( 'headers_sent' ) && ! headers_sent() ) {
		mankai_portal_set_display_cookie( $name, $surface, $ttl, $path, $domain );
	}
	$_COOKIE[ $name ] = $surface;
}

/**
 * Read an allowed surface from the query or cookie.
 *
 * @return string pwa, desktop, or empty.
 */
function mankai_portal_pwa_read_requested_surface() {
	$name = mankai_portal_pwa_surface_cookie_name();

	if ( mankai_request_has_get( $name ) ) {
		$surface = mankai_request_get_key( $name );
		if ( 'pwa' === $surface || 'desktop' === $surface ) {
			return $surface;
		}
	}

	if ( isset( $_COOKIE[ $name ] ) ) {
		$surface = sanitize_key( (string) wp_unslash( $_COOKIE[ $name ] ) );
		if ( 'pwa' === $surface || 'desktop' === $surface ) {
			return $surface;
		}
	}

	return '';
}

/**
 * Whether the viewport should use the PWA chrome (≤1024).
 *
 * Query and cookie win. First paint without a cookie falls back to wp_is_mobile().
 * JS in {@see mankai_portal_pwa_get_surface_script()} keeps the cookie aligned to 1024px.
 *
 * @return bool
 */
function mankai_portal_pwa_viewport_wants_pwa() {
	$requested = mankai_portal_pwa_read_requested_surface();
	if ( '' !== $requested ) {
		if ( mankai_request_has_get( mankai_portal_pwa_surface_cookie_name() ) ) {
			mankai_portal_pwa_sync_surface_cookie( $requested );
		}
		return ( 'pwa' === $requested );
	}

	$from_ua = function_exists( 'wp_is_mobile' ) && wp_is_mobile();
	mankai_portal_pwa_sync_surface_cookie( $from_ua ? 'pwa' : 'desktop' );
	return $from_ua;
}

/**
 * Whether the client PWA surface class should be applied.
 *
 * True only on a wrapped client portal page when the viewport is PWA (≤1024).
 *
 * @return bool
 */
function mankai_portal_pwa_is_surface() {
	if ( array_key_exists( 'mankai_portal_pwa_is_surface', $GLOBALS ) ) {
		return (bool) $GLOBALS['mankai_portal_pwa_is_surface'];
	}

	$result = false;
	if ( mankai_portal_pwa_is_client_wrap_request() && mankai_portal_pwa_viewport_wants_pwa() ) {
		$result = true;
	}

	$GLOBALS['mankai_portal_pwa_is_surface'] = $result;
	return $result;
}

/**
 * Class suffix for the wrap root (leading space when active).
 *
 * @return string
 */
function mankai_portal_pwa_wrap_class_suffix() {
	if ( ! mankai_portal_pwa_is_surface() ) {
		return '';
	}
	return ' ' . mankai_portal_pwa_surface_class();
}

/**
 * Cookie + mismatch-reload script so tablets at 768–1024 get a stable first paint.
 *
 * @return string
 */
function mankai_portal_pwa_get_surface_script() {
	ob_start();
	mankai_portal_print_script_file(
		'mankai-portal-surface',
		'assets/js/portal-surface.js',
		array(
			'cpPortalSurface' => array(
				'cookie'   => mankai_portal_pwa_surface_cookie_name(),
				'pwaClass' => mankai_portal_pwa_surface_class(),
			),
		)
	);
	return (string) ob_get_clean();
}

/**
 * Whether this request looks like a logged-in wrap (not a public token).
 *
 * @return bool
 */
function mankai_portal_pwa_is_logged_in_record_request() {
	if ( mankai_portal_pwa_is_public_token_request() ) {
		return false;
	}
	if ( function_exists( 'is_user_logged_in' ) ) {
		return (bool) is_user_logged_in();
	}
	return true;
}

/**
 * Invoice / pay record on the billing route.
 *
 * @return bool
 */
function mankai_portal_pwa_has_billing_entity_query() {
	foreach ( array( 'cp_bill_project', 'project_id', 'session_id', 'cp_pp_project', 'cp_stripe_project' ) as $key ) {
		if ( mankai_request_get_int( $key ) > 0 ) {
			return true;
		}
	}
	return false;
}

/**
 * Print-order record on the print shop route.
 *
 * @return bool
 */
function mankai_portal_pwa_has_print_order_query() {
	return mankai_request_has_get( 'cp_print_order' ) && mankai_request_get_int( 'cp_print_order' ) > 0;
}

/**
 * Document signing query (not the leftover archive).
 *
 * @return bool
 */
function mankai_portal_pwa_has_document_sign_query() {
	$project  = mankai_request_get_int( 'cp_doc_project' );
	$instance = mankai_request_get_key( 'cp_doc_instance' );
	return ( $project > 0 && '' !== $instance );
}

/**
 * Signing parent: the session that owns the document, else Documents.
 *
 * @return array{route:string,url:string,label:string}|array{}
 */
function mankai_portal_pwa_document_sign_parent() {
	if ( ! mankai_portal_pwa_has_document_sign_query() ) {
		return array();
	}

	$entity_id = 0;
	if ( mankai_request_has_get( 'cp_doc_project' ) ) {
		$entity_id = mankai_request_get_int( 'cp_doc_project' );
	}
	if ( $entity_id < 1 ) {
		return array();
	}

	$pt = '';
	if ( function_exists( 'get_post_type' ) ) {
		$raw = get_post_type( $entity_id );
		$pt  = is_string( $raw ) ? $raw : '';
	}

	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $pt && function_exists( 'mankai_portal_hub_return_url' ) ) {
		$url = (string) mankai_portal_hub_return_url( 'documents', $entity_id );
		if ( '' !== $url ) {
			return array(
				'route' => 'dashboard',
				'url'   => $url,
				'label' => __( 'Overview', 'mankai-crm' ),
			);
		}
	}

	$url = '';
	if ( function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$url = (string) mankai_portal_get_portal_route_url( 'dashboard' );
	}
	if ( '' === $url ) {
		return array();
	}

	return array(
		'route' => 'dashboard',
		'url'   => $url,
		'label' => __( 'Overview', 'mankai-crm' ),
	);
}

/**
 * Gallery parent: the linked session when present, else Galleries.
 *
 * @return array{route:string,url:string,label:string}|array{}
 */
function mankai_portal_pwa_gallery_view_parent() {
	$gallery_id = 0;
	if ( mankai_request_has_get( 'gallery_id' ) ) {
		$gallery_id = mankai_request_get_int( 'gallery_id' );
	}
	if ( $gallery_id < 1 ) {
		return array();
	}

	$session_id = 0;
	if ( function_exists( 'mankai_portal_get_gallery' ) ) {
		$gallery    = mankai_portal_get_gallery( $gallery_id );
		$session_id = absint( is_array( $gallery ) ? ( $gallery['session_id'] ?? 0 ) : 0 );
	} elseif ( function_exists( 'get_post_meta' ) ) {
		$session_id = absint( get_post_meta( $gallery_id, 'mankai_session_id', true ) );
	}

	if ( $session_id > 0 && function_exists( 'mankai_portal_hub_return_url' ) ) {
		$url = (string) mankai_portal_hub_return_url( 'gallery_view', $session_id );
		if ( '' !== $url ) {
			return array(
				'route' => 'dashboard',
				'url'   => $url,
				'label' => __( 'Overview', 'mankai-crm' ),
			);
		}
	}

	$url = '';
	if ( function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$url = (string) mankai_portal_get_portal_route_url( 'galleries' );
	}
	if ( '' === $url ) {
		return array();
	}

	return array(
		'route' => 'galleries',
		'url'   => $url,
		'label' => __( 'Galleries', 'mankai-crm' ),
	);
}

/**
 * Questionnaire parent: the session when `id` is a session CPT, else Home.
 *
 * @return array{route:string,url:string,label:string}|array{}
 */
function mankai_portal_pwa_questionnaire_parent() {
	$session_id = 0;
	if ( mankai_request_has_get( 'id' ) ) {
		$session_id = mankai_request_get_int( 'id' );
	}
	if ( $session_id < 1 && mankai_request_has_get( 'session_id' ) ) {
		$session_id = mankai_request_get_int( 'session_id' );
	}
	if ( $session_id < 1 ) {
		return array();
	}

	$pt = '';
	if ( function_exists( 'get_post_type' ) ) {
		$raw = get_post_type( $session_id );
		$pt  = is_string( $raw ) ? $raw : '';
	}

	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $pt && function_exists( 'mankai_portal_hub_return_url' ) ) {
		$url = (string) mankai_portal_hub_return_url( 'questionnaire_fill', $session_id );
		if ( '' !== $url ) {
			return array(
				'route' => 'dashboard',
				'url'   => $url,
				'label' => __( 'Overview', 'mankai-crm' ),
			);
		}
	}

	$url = '';
	if ( function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$url = (string) mankai_portal_get_portal_route_url( 'dashboard' );
	}
	if ( '' === $url ) {
		return array();
	}

	return array(
		'route' => 'dashboard',
		'url'   => $url,
		'label' => __( 'Overview', 'mankai-crm' ),
	);
}

/**
 * Client Messages is a single studio chat, never a record that hides the dock.
 *
 * Clients only message the studio. Opening Messages shows that thread as a
 * hub so Home and Sessions stay reachable.
 *
 * @return bool
 */
function mankai_portal_pwa_is_messages_thread_view() {
	return false;
}

/**
 * Whether this route should hide the dock and show the back bar.
 *
 * @param string $route_key Current portal route.
 * @return bool
 */
function mankai_portal_pwa_is_record_route( $route_key ) {
	$route_key = sanitize_key( (string) $route_key );
	if ( in_array( $route_key, array( 'session_view', 'quote_view' ), true ) ) {
		return true;
	}
	if ( 'gallery_view' === $route_key || 'questionnaire_fill' === $route_key ) {
		return mankai_portal_pwa_is_logged_in_record_request();
	}
	if ( 'billing' === $route_key ) {
		return mankai_portal_pwa_has_billing_entity_query();
	}
	if ( 'print_shop' === $route_key ) {
		return mankai_portal_pwa_has_print_order_query();
	}
	if ( 'documents' === $route_key ) {
		return mankai_portal_pwa_has_document_sign_query();
	}
	if ( 'messages' === $route_key ) {
		return mankai_portal_pwa_is_messages_thread_view();
	}
	return false;
}

/**
 * Default parent for a record route.
 *
 * Every record goes back to the hub. Messages keeps its own thread list,
 * which is a conversation, not an object list.
 *
 * @param string $route_key Record route.
 * @return string
 */
function mankai_portal_pwa_default_parent_route( $route_key ) {
	$map       = array(
		'session_view'       => 'dashboard',
		'quote_view'         => 'dashboard',
		'gallery_view'       => 'dashboard',
		'questionnaire_fill' => 'dashboard',
		'billing'            => 'dashboard',
		'print_shop'         => 'dashboard',
		'documents'          => 'dashboard',
		'messages'           => 'messages',
	);
	$route_key = sanitize_key( (string) $route_key );
	return isset( $map[ $route_key ] ) ? $map[ $route_key ] : 'dashboard';
}

/**
 * Display label for a parent route (Overview, not Home / Dashboard).
 *
 * @param string $parent_route Parent route key.
 * @param string $fallback     Trail / definition title.
 * @return string
 */
function mankai_portal_pwa_parent_display_label( $parent_route, $fallback = '' ) {
	$parent_route = sanitize_key( (string) $parent_route );
	if ( 'dashboard' === $parent_route ) {
		return __( 'Overview', 'mankai-crm' );
	}
	$fallback = sanitize_text_field( (string) $fallback );
	if ( '' !== $fallback ) {
		return $fallback;
	}
	if ( function_exists( 'mankai_portal_get_portal_route_definition' ) ) {
		$def = mankai_portal_get_portal_route_definition( $parent_route );
		if ( is_array( $def ) && ! empty( $def['title'] ) ) {
			return sanitize_text_field( (string) $def['title'] );
		}
	}
	return ucfirst( str_replace( '_', ' ', $parent_route ) );
}

/**
 * Same-host list referrer, if it is a portal hub path.
 *
 * @param string      $current_route Current record route.
 * @param string|null $referrer      Raw referrer (tests).
 * @return array{route:string,url:string,label:string}|array{}
 */
function mankai_portal_pwa_referrer_parent_override( $current_route, $referrer = null ) {
	$current_route = sanitize_key( (string) $current_route );
	if ( null === $referrer ) {
		$referrer = mankai_request_server_url( 'HTTP_REFERER' );
	}
	$referrer = function_exists( 'esc_url_raw' ) ? esc_url_raw( (string) $referrer ) : (string) $referrer;
	if ( '' === $referrer || ! function_exists( 'wp_parse_url' ) || ! function_exists( 'home_url' ) ) {
		return array();
	}

	$home_host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
	$ref_host  = wp_parse_url( $referrer, PHP_URL_HOST );
	$ref_path  = wp_parse_url( $referrer, PHP_URL_PATH );
	if ( ! is_string( $home_host ) || ! is_string( $ref_host ) || $home_host !== $ref_host || ! is_string( $ref_path ) ) {
		return array();
	}
	$ref_path = untrailingslashit( $ref_path );

	$distinct = in_array( $current_route, array( 'session_view', 'quote_view', 'gallery_view', 'questionnaire_fill' ), true );
	if ( $distinct && function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$self      = (string) mankai_portal_get_portal_route_url( $current_route );
		$self_path = wp_parse_url( $self, PHP_URL_PATH );
		if ( is_string( $self_path ) && untrailingslashit( $self_path ) === $ref_path ) {
			return array();
		}
	}

	// Only surfaces that still render a list of their own. Coming from the hub
	// falls through to the slide-aware default parent instead.
	$hubs     = array( 'messages', 'notifications', 'settings', 'transactions', 'galleries' );
	$best     = array();
	$best_len = 0;
	foreach ( $hubs as $hub ) {
		if ( ! function_exists( 'mankai_portal_get_portal_route_url' ) ) {
			continue;
		}
		$url = (string) mankai_portal_get_portal_route_url( $hub );
		if ( '' === $url ) {
			continue;
		}
		$list_path = wp_parse_url( $url, PHP_URL_PATH );
		if ( ! is_string( $list_path ) ) {
			continue;
		}
		$list_path = untrailingslashit( $list_path );
		if ( $ref_path !== $list_path ) {
			continue;
		}
		$len = strlen( $list_path );
		if ( $len < $best_len ) {
			continue;
		}
		$best_len = $len;
		$best     = array(
			'route' => $hub,
			'url'   => $url,
			'label' => mankai_portal_pwa_parent_display_label( $hub ),
		);
	}

	return $best;
}

/**
 * Back-bar destination: optional same-host list referrer, else trail / default parent.
 *
 * @param string $route_key  Current route.
 * @param int    $project_id Entity id.
 * @return array{parent_route:string,parent_url:string,parent_label:string}
 */
function mankai_portal_pwa_get_backbar_context( $route_key, $project_id = 0 ) {
	$route_key = sanitize_key( (string) $route_key );

	if ( 'documents' === $route_key ) {
		$from_doc = mankai_portal_pwa_document_sign_parent();
		if ( ! empty( $from_doc['url'] ) ) {
			return array(
				'parent_route' => sanitize_key( (string) ( $from_doc['route'] ?? '' ) ),
				'parent_url'   => (string) $from_doc['url'],
				'parent_label' => sanitize_text_field( (string) ( $from_doc['label'] ?? '' ) ),
			);
		}
	}

	if ( 'gallery_view' === $route_key ) {
		$from_gal = mankai_portal_pwa_gallery_view_parent();
		if ( ! empty( $from_gal['url'] ) ) {
			return array(
				'parent_route' => sanitize_key( (string) ( $from_gal['route'] ?? '' ) ),
				'parent_url'   => (string) $from_gal['url'],
				'parent_label' => sanitize_text_field( (string) ( $from_gal['label'] ?? '' ) ),
			);
		}
	}

	if ( 'questionnaire_fill' === $route_key ) {
		$from_qf = mankai_portal_pwa_questionnaire_parent();
		if ( ! empty( $from_qf['url'] ) ) {
			return array(
				'parent_route' => sanitize_key( (string) ( $from_qf['route'] ?? '' ) ),
				'parent_url'   => (string) $from_qf['url'],
				'parent_label' => sanitize_text_field( (string) ( $from_qf['label'] ?? '' ) ),
			);
		}
	}

	$from_ref = mankai_portal_pwa_referrer_parent_override( $route_key );
	if ( ! empty( $from_ref['url'] ) ) {
		return array(
			'parent_route' => sanitize_key( (string) ( $from_ref['route'] ?? '' ) ),
			'parent_url'   => (string) $from_ref['url'],
			'parent_label' => sanitize_text_field( (string) ( $from_ref['label'] ?? '' ) ),
		);
	}

	$trail        = function_exists( 'mankai_portal_get_shell_trail_context' )
		? mankai_portal_get_shell_trail_context( $route_key, $project_id )
		: array();
	$parent_route = sanitize_key( (string) ( $trail['parent_route'] ?? '' ) );
	$parent_url   = (string) ( $trail['parent_url'] ?? '' );
	$parent_label = (string) ( $trail['parent_label'] ?? '' );

	if ( '' === $parent_route ) {
		$parent_route = mankai_portal_pwa_default_parent_route( $route_key );
	}
	if ( '' === $parent_url && function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$parent_url = (string) mankai_portal_get_portal_route_url( $parent_route );
	}
	$parent_label = mankai_portal_pwa_parent_display_label( $parent_route, $parent_label );

	return array(
		'parent_route' => $parent_route,
		'parent_url'   => $parent_url,
		'parent_label' => $parent_label,
	);
}

/**
 * Attribute data-pwa-mode="record" when the PWA wrap is a record.
 *
 * @param string $route_key Current route.
 * @return string Leading-space attribute or empty.
 */
function mankai_portal_pwa_mode_attr( $route_key ) {
	if ( ! mankai_portal_pwa_is_surface() || ! mankai_portal_pwa_is_record_route( $route_key ) ) {
		return '';
	}
	return ' data-pwa-mode="record"';
}

/**
 * Lucide-style SVG for a PWA session row mark.
 *
 * @param string $tone pay|form|doc|ok|file.
 * @return string
 */
function mankai_portal_pwa_row_mark_svg( $tone ) {
	$tone = sanitize_key( (string) $tone );
	$map  = array(
		'pay'  => 'dollar',
		'form' => 'form',
		'doc'  => 'doc',
		'ok'   => 'check',
		'file' => 'doc',
	);
	$name = $map[ $tone ] ?? 'doc';
	if ( function_exists( 'mankai_portal_home_svg' ) ) {
		return (string) mankai_portal_home_svg( $name );
	}

	$s = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">';
	$e = '</svg>';
	if ( 'dollar' === $name ) {
		return $s . '<path d="M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>' . $e;
	}
	if ( 'form' === $name ) {
		return $s . '<path d="M9 11h6M9 15h4"/><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/>' . $e;
	}
	if ( 'check' === $name ) {
		return $s . '<polyline points="20 6 9 17 4 12"/>' . $e;
	}
	return $s . '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M8 13h8M8 17h5"/>' . $e;
}
