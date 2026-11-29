<?php
/**
 * Admin.php door: page=mankai body-only callback + admin_init boot.
 *
 * Do not print a full document or exit from the menu callback (S5 / S24).
 * Leftover front HTML is 301-only. This file paints page=mankai only.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/foreign-admin-assets.php';

add_action( 'admin_init', 'mankai_admin_portal_admin_init', 0 );
add_filter( 'admin_body_class', 'mankai_admin_portal_admin_body_class' );
add_action( 'admin_enqueue_scripts', 'mankai_admin_portal_admin_enqueue_scripts' );
add_action( 'admin_enqueue_scripts', 'mankai_admin_portal_dequeue_foreign_admin_assets', 99999 );
add_action( 'admin_print_styles', 'mankai_admin_portal_dequeue_foreign_admin_assets', 0 );
add_action( 'admin_print_scripts', 'mankai_admin_portal_dequeue_foreign_admin_assets', 0 );
add_action( 'admin_bar_menu', 'mankai_admin_portal_dequeue_foreign_admin_assets', 10000 );
add_action( 'admin_enqueue_scripts', 'mankai_admin_portal_dequeue_pwa_locked_wp_chrome', 100000 );
add_action( 'admin_print_styles', 'mankai_admin_portal_dequeue_pwa_locked_wp_chrome', 1 );
add_action( 'wp_ajax_mankai_set_chrome', 'mankai_admin_portal_handle_set_chrome' );
add_action( 'admin_post_mankai_set_chrome', 'mankai_admin_portal_handle_set_chrome' );
add_action( 'admin_footer', 'mankai_admin_portal_print_speculation_rules', 99 );

/**
 * True when this request is admin.php?page=mankai.
 *
 * @return bool
 */
function mankai_admin_portal_is_mankai_admin_request() {
	if ( ! function_exists( 'is_admin' ) || ! is_admin() ) {
		return false;
	}
	if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
		return false;
	}
	return 'mankai' === mankai_admin_portal_request_page_slug();
}

/**
 * Chrome/Edge Speculation Rules: prerender a top-nav link as it is pressed.
 *
 * Eagerness is "conservative" (pointer down), never on hover: a prerender is a whole staff page (the PHP
 * request, every script and stylesheet, its own AJAX calls), so prerendering on hover made a sweep of the
 * mouse across the menu load several pages at once, which small hosts answer with 502s.
 *
 * Printed once in admin_footer. Firefox/Safari ignore the block.
 * Selector is sidebar/top-nav only. Never mobile, ajax, or non-staff.
 *
 * @return void
 */
function mankai_admin_portal_print_speculation_rules() {
	if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
		return;
	}
	if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
		return;
	}
	$script = isset( $_SERVER['SCRIPT_FILENAME'] ) ? str_replace( '\\', '/', sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_FILENAME'] ) ) ) : '';
	if ( $script && false !== strpos( $script, '/admin-ajax.php' ) ) {
		return;
	}
	$script_name = isset( $_SERVER['SCRIPT_NAME'] ) ? str_replace( '\\', '/', sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) ) : '';
	if ( $script_name && false !== strpos( $script_name, 'admin-ajax.php' ) ) {
		return;
	}
	if ( ! function_exists( 'mankai_admin_portal_is_mankai_admin_request' ) || ! mankai_admin_portal_is_mankai_admin_request() ) {
		return;
	}
	if ( function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface() ) {
		return;
	}
	if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}

	echo '<script type="speculationrules">' . "\n";
	echo '{"prerender":[{"where":{"and":[' . "\n";
	echo '     {"selector_matches":".cp-admin-portal-sidebar a[href]"},' . "\n";
	echo '     {"not":{"href_matches":{"search":"*(action|nonce|delete|logout|export|download|cp_ai|cp_native_notice)*"}}}' . "\n";
	echo '   ]},"eagerness":"conservative"}]}' . "\n";
	echo '</script>' . "\n";
}

/**
 * Query `mankai_pwa=1` (isset). Never a cookie. Used only on page=mankai.
 *
 * @param array<string, mixed>|null $query Query bag or null for $_GET.
 * @return bool
 */
function mankai_admin_portal_request_has_pwa_lock_query( $query = null ) {
	if ( null === $query ) {
		$query = mankai_request_get_source(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display lock flag.
	}
	if ( ! is_array( $query ) || ! isset( $query['mankai_pwa'] ) || is_array( $query['mankai_pwa'] ) ) {
		return false;
	}
	$raw = $query['mankai_pwa'];
	if ( function_exists( 'wp_unslash' ) ) {
		$raw = wp_unslash( $raw );
	}
	return '1' === (string) $raw;
}

/**
 * Installed-app / `?mankai_pwa=1` chrome lock. page=mankai only. No cookie.
 *
 * @return bool
 */
function mankai_admin_portal_is_pwa_locked_request() {
	if ( 'mankai' !== mankai_admin_portal_request_page_slug() ) {
		return false;
	}
	if ( function_exists( 'is_admin' ) && ! is_admin() ) {
		return false;
	}
	if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
		return false;
	}
	return mankai_admin_portal_request_has_pwa_lock_query();
}

/**
 * Parse `route` query. Nested slashes kept. Do not sanitize_key the full string.
 *
 * @param mixed $raw Raw route or null to read $_GET['route'].
 * @return string
 */
function mankai_admin_portal_parse_admin_route_query( $raw = null ) {
	if ( null === $raw ) {
		$raw = isset( $_GET['route'] ) ? sanitize_text_field( wp_unslash( $_GET['route'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- route identity.
	} elseif ( function_exists( 'wp_unslash' ) ) {
		$raw = wp_unslash( $raw );
	}
	$route = strtolower( trim( (string) $raw, '/' ) );
	$route = (string) preg_replace( '/[^a-z0-9\-\/]/', '', $route );
	return trim( $route, '/' );
}

/**
 * Pure chrome-mode resolve. Missing / unknown meta is fullscreen (Phase 06).
 *
 * @param mixed $meta User meta `mankai_chrome` or empty.
 * @return string `fullscreen`|`wp_rail`
 */
function mankai_admin_portal_resolve_chrome_mode( $meta ) {
	$meta = is_string( $meta ) ? trim( $meta ) : '';
	return 'wp_rail' === $meta ? 'wp_rail' : 'fullscreen';
}

/**
 * Query flag present (isset semantics). Arrays are ignored.
 *
 * @param array<string, mixed> $query Query bag.
 * @param string               $key   Flag name.
 * @return bool
 */
function mankai_admin_portal_query_flag_present( $query, $key ) {
	return is_array( $query ) && array_key_exists( $key, $query ) && ! is_array( $query[ $key ] );
}

/**
 * First path segment of a staff route.
 *
 * @param string $route_slug Route (slashes ok).
 * @return string
 */
function mankai_admin_portal_route_first_segment( $route_slug ) {
	$route_slug = strtolower( trim( (string) $route_slug, '/' ) );
	$slash      = strpos( $route_slug, '/' );
	return false === $slash ? $route_slug : substr( $route_slug, 0, $slash );
}

/**
 * First route segment for an editor probe, defaulting to the live request.
 *
 * @param string|null $route_slug Route or null to read `route`.
 * @return string
 */
function mankai_admin_portal_resolve_editor_route_segment( $route_slug = null ) {
	if ( null === $route_slug ) {
		if ( ! empty( $GLOBALS['mankai_admin_portal_current_route'] ) ) {
			$route_slug = (string) $GLOBALS['mankai_admin_portal_current_route'];
		} else {
			$route_slug = isset( $_GET['route'] ) ? sanitize_text_field( wp_unslash( $_GET['route'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- route identity.
		}
	}
	if ( function_exists( 'mankai_admin_portal_parse_admin_route_query' ) ) {
		$route_slug = mankai_admin_portal_parse_admin_route_query( $route_slug );
	} else {
		$route_slug = strtolower( trim( (string) $route_slug, '/' ) );
		$route_slug = (string) preg_replace( '/[^a-z0-9\-\/]/', '', $route_slug );
		$route_slug = trim( $route_slug, '/' );
	}
	return mankai_admin_portal_route_first_segment( $route_slug );
}

/**
 * Query bag for an editor probe, defaulting to the live request.
 *
 * @param array<string, mixed>|null $query Query bag or null to read `$_GET`.
 * @return array<string, mixed>
 */
function mankai_admin_portal_resolve_editor_query( $query = null ) {
	if ( null === $query ) {
		$query = mankai_request_get_source(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing flags.
	}
	return is_array( $query ) ? $query : array();
}

/**
 * Full-bleed CRM editors run a builder desk instead of a scrolling page.
 * Marks layout only; see mankai_admin_portal_editor_forces_fullscreen() for
 * the editors that also override the staff chrome preference.
 *
 * @param string|null               $route_slug Route or null to read `route`.
 * @param array<string, mixed>|null $query Query bag or null to read `$_GET`.
 * @return bool
 */
function mankai_admin_portal_is_fullbleed_editor_request( $route_slug = null, $query = null ) {
	$first = mankai_admin_portal_resolve_editor_route_segment( $route_slug );
	$query = mankai_admin_portal_resolve_editor_query( $query );
	$flag  = static function ( $key ) use ( $query ) {
		return mankai_admin_portal_query_flag_present( $query, $key );
	};

	if ( 'forms' === $first && $flag( 'cp_edit_form' ) ) { // ?cp_new_form now opens the list (form-builder-page.php).
		return true;
	}
	if ( 'workflows' === $first && ( $flag( 'cp_wf_edit' ) || $flag( 'cp_wf_new' ) ) ) {
		return true;
	}
	if ( 'email-customizer' === $first && ( $flag( 'ec_edit' ) || $flag( 'ec_new' ) ) ) {
		return true;
	}
	if ( 'doc-templates' === $first && ( $flag( 'new' ) || $flag( 'edit' ) ) ) {
		return true;
	}
	if ( mankai_admin_portal_editor_forces_fullscreen( $first, $query ) ) {
		return true;
	}

	if ( function_exists( 'apply_filters' ) ) {
		return (bool) apply_filters( 'mankai_admin_portal_is_fullbleed_editor_request', false, $first, $query );
	}

	return false;
}

/**
 * Editors that pin themselves to the viewport and so override the staff
 * chrome preference for this request.
 *
 * Studio Tools builders (forms, workflows, documents, email) are laid out
 * against the shell content box, so they inherit whatever chrome the CRM is
 * already in. The website desks are not, and still force fullscreen.
 *
 * @param string|null               $route_slug Route or null to read `route`.
 * @param array<string, mixed>|null $query Query bag or null to read `$_GET`.
 * @return bool
 */
function mankai_admin_portal_editor_forces_fullscreen( $route_slug = null, $query = null ) {
	$first = mankai_admin_portal_resolve_editor_route_segment( $route_slug );
	$query = mankai_admin_portal_resolve_editor_query( $query );
	$flag  = static function ( $key ) use ( $query ) {
		return mankai_admin_portal_query_flag_present( $query, $key );
	};

	$website_desks = array( 'website-session-offerings', 'website-public-galleries', 'website-blog' );
	return in_array( $first, $website_desks, true ) && ( $flag( 'mk_post' ) || $flag( 'mk_new' ) );
}

/**
 * Effective chrome for this request. Viewport-pinned editors, the mobile
 * surface, and PWA lock stay fullscreen (D-19 / D-22 / D-31).
 * Does not persist a meta change.
 *
 * @param mixed $meta              User meta `mankai_chrome` or empty.
 * @param bool  $editor_forces_fs  Editor that overrides the chrome preference.
 * @param bool  $is_mobile_surface Staff mobile render layer.
 * @param bool  $is_pwa_locked     `mankai_pwa=1` on page=mankai.
 * @return string `fullscreen`|`wp_rail`
 */
function mankai_admin_portal_effective_chrome_mode( $meta, $editor_forces_fs = false, $is_mobile_surface = false, $is_pwa_locked = false ) {
	if ( $editor_forces_fs || $is_mobile_surface || $is_pwa_locked ) {
		return 'fullscreen';
	}
	return mankai_admin_portal_resolve_chrome_mode( $meta );
}

/**
 * Current staff chrome mode from user meta. Default fullscreen.
 * Viewport-pinned editor and mobile-surface requests force fullscreen for
 * this request only. User meta is not rewritten.
 *
 * @return string `fullscreen`|`wp_rail`
 */
function mankai_admin_portal_staff_chrome_mode() {
	$meta = '';
	if ( function_exists( 'get_current_user_id' ) && function_exists( 'get_user_meta' ) ) {
		$uid = (int) get_current_user_id();
		if ( $uid > 0 ) {
			$meta = get_user_meta( $uid, 'mankai_chrome', true );
		}
	}
	$editor_fs = mankai_admin_portal_editor_forces_fullscreen();
	$mobile    = function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface();
	$pwa       = mankai_admin_portal_is_pwa_locked_request();
	return mankai_admin_portal_effective_chrome_mode( $meta, $editor_fs, $mobile, $pwa );
}

/**
 * Resolve route config, set staff globals. Call after parse; may redirect first.
 *
 * @param string $route_slug Route slug (slashes ok).
 * @return array{0:string,1:?array,2:bool} slug, config, is_404.
 */
function mankai_admin_portal_bootstrap_staff_request( $route_slug ) {
	$route_slug                                   = (string) $route_slug;
	$GLOBALS['mankai_admin_portal_current_route'] = $route_slug;

	if ( function_exists( 'mankai_portal_lazy_require_for_route' ) ) {
		mankai_portal_lazy_require_for_route( $route_slug );
	}

	if ( function_exists( 'mankai_admin_portal_maybe_redirect_staff_route' ) ) {
		mankai_admin_portal_maybe_redirect_staff_route( $route_slug );
	}

	$route  = function_exists( 'mankai_admin_portal_resolve_route' ) ? mankai_admin_portal_resolve_route( $route_slug ) : null;
	$is_404 = false;
	if ( ! $route || ! is_callable( $route['callback'] ?? null ) ) {
		if ( '' !== $route_slug ) {
			$is_404 = true;
		}
		$route = function_exists( 'mankai_admin_portal_resolve_route' ) ? mankai_admin_portal_resolve_route( '' ) : null;
	}

	$GLOBALS['mankai_admin_portal_current_config'] = $route;
	$GLOBALS['mankai_admin_portal_is_404']         = $is_404;

	return array( $route_slug, $route, $is_404 );
}

/**
 * Mobile surface flags used by body classes and enqueue.
 *
 * @param string     $route_slug   Route.
 * @param array|null $route_config Resolved config.
 * @return array<string, mixed>
 */
function mankai_admin_portal_mobile_surface_context( $route_slug, $route_config ) {
	if ( function_exists( 'mankai_admin_portal_maybe_load_mobile_bootstrap' ) ) {
		mankai_admin_portal_maybe_load_mobile_bootstrap();
	}
	$is_mobile_surface   = function_exists( 'mankai_admin_portal_is_mobile_surface' )
		&& mankai_admin_portal_is_mobile_surface();
	$mobile_renderer     = $is_mobile_surface
		? ( function_exists( 'mankai_admin_portal_get_mobile_renderer_for' )
			? mankai_admin_portal_get_mobile_renderer_for( $route_slug )
			: null )
		: null;
	$mobile_interstitial = false;
	if ( $is_mobile_surface && ! $mobile_renderer && ( ! empty( $GLOBALS['mankai_admin_portal_is_404'] ) // A missing page gets the phone app's own "not found".
		|| ( function_exists( 'mankai_mobile_route_support' ) && 'desktop-interstitial' === mankai_mobile_route_support( $route_slug ) ) )
		&& function_exists( 'mankai_mobile_partial' )
	) {
		$mobile_interstitial = true;
	}
	unset( $route_config );
	return array(
		'is_mobile_surface'   => $is_mobile_surface,
		'mobile_renderer'     => $mobile_renderer,
		'mobile_interstitial' => $mobile_interstitial,
	);
}

/**
 * Body-only page: callback + rewrite + referer + wrap. No document chrome.
 *
 * @param string     $route_slug   Route.
 * @param array|null $route_config Resolved config.
 * @return array<string, mixed>
 */
function mankai_admin_portal_prepare_page_body( $route_slug, $route_config ) {
	$route_config        = is_array( $route_config ) ? $route_config : array();
	$callback            = $route_config['callback'] ?? null;
	$title               = empty( $GLOBALS['mankai_admin_portal_is_404'] ) ? ( $route_config['title'] ?? 'CRM' ) : __( 'Page not found', 'mankai-crm' );
	$ctx                 = mankai_admin_portal_mobile_surface_context( $route_slug, $route_config );
	$is_mobile_surface   = ! empty( $ctx['is_mobile_surface'] );
	$mobile_renderer     = $ctx['mobile_renderer'] ?? null;
	$mobile_interstitial = ! empty( $ctx['mobile_interstitial'] );

	if ( ! empty( $GLOBALS['mankai_admin_portal_is_404'] ) && ! $mobile_interstitial ) {
		$page_content = mankai_admin_portal_not_found_content( $route_slug );
	} else {
		$mankai_ob_level_before = ob_get_level();
		try {
			if ( $mobile_renderer && is_callable( $mobile_renderer['data_prep'] ) && is_callable( $mobile_renderer['render'] ) ) {
				$mobile_data = call_user_func( $mobile_renderer['data_prep'], $route_slug, $route_config );
				ob_start();
				call_user_func( $mobile_renderer['render'], $route_slug, $mobile_data );
				$page_content = ob_get_clean();
			} elseif ( $mobile_interstitial && function_exists( 'mankai_mobile_partial' ) ) {
				ob_start();
				mankai_mobile_partial(
					'shared/desktop-redirect',
					array( 'back_url' => mankai_admin_portal_url( '' ) )
				);
				$page_content = ob_get_clean();
			} elseif ( function_exists( 'mankai_app_route_draws' ) && mankai_app_route_draws( $route_slug ) ) {
				$page_content = mankai_app_page_content( $route_slug ); // The browser draws this route: its mount (src/app/page.php).
			} elseif ( function_exists( 'mankai_app_route_retired' ) && mankai_app_route_retired( $route_slug ) ) {
				ob_start();
				mankai_app_retired_page(); // Its PHP page is gone: why it cannot be shown (src/app/retired.php).
				$page_content = ob_get_clean();
			} elseif ( is_callable( $callback ) ) {
				ob_start();
				call_user_func( $callback );
				$page_content = ob_get_clean();
			} else {
				$page_content = '';
			}
		} catch ( \Throwable $mankai_render_e ) {
			while ( ob_get_level() > $mankai_ob_level_before ) {
				ob_end_clean();
			}
			$page_content = function_exists( 'mankai_admin_portal_render_error_card' )
				? mankai_admin_portal_render_error_card( $route_slug, $mankai_render_e )
				: '<div class="cp-admin-card"><p>' . esc_html__( 'This page is unavailable.', 'mankai-crm' ) . '</p></div>';
		}
	}

	if ( '' === trim( (string) $page_content ) ) {
		$page_content = '<div class="cp-admin-card"><p>' . esc_html__( 'This page is unavailable.', 'mankai-crm' ) . '</p></div>';
	}

	if ( function_exists( 'mankai_admin_portal_rewrite_admin_urls' ) ) {
		$page_content = mankai_admin_portal_rewrite_admin_urls( $page_content );
	}
	if ( function_exists( 'mankai_admin_portal_inject_form_referer' ) ) {
		$page_content = mankai_admin_portal_inject_form_referer( $page_content );
	}

	$banners = array(
		function_exists( 'mankai_admin_portal_plain_permalink_mkportal_alert_html' ) ? mankai_admin_portal_plain_permalink_mkportal_alert_html() : '',
		function_exists( 'mankai_portal_health_attention_notice_html' ) ? mankai_portal_health_attention_notice_html() : '',
	);
	// Banners above every CRM page; the shell hides other admin notices. HTML, top first.
	$page_content = implode( '', (array) apply_filters( 'mankai_admin_portal_top_banners', $banners ) ) . $page_content;

	$nav_route  = function_exists( 'mankai_admin_portal_base_nav_route_from_slug' )
		? mankai_admin_portal_base_nav_route_from_slug( $route_slug )
		: $route_slug;
	$shell_html = function_exists( 'mankai_admin_portal_wrap' )
		? mankai_admin_portal_wrap( $page_content, $nav_route )
		: $page_content;

	return array(
		'title'               => $title,
		'shell_html'          => $shell_html,
		'is_mobile_surface'   => $is_mobile_surface,
		'mobile_renderer'     => $mobile_renderer,
		'mobile_interstitial' => $mobile_interstitial,
	);
}

/**
 * The staff page for a path that has no page: "Page not found", or, for a page an add-on registers but cannot
 * show right now, the title and text the add-on gives through the mankai_admin_portal_unavailable_route filter, and
 * its button (to buy, renew or turn something on) in place of the one to the dashboard when it gives one.
 *
 * @param string $route_slug Route.
 * @return string
 */
function mankai_admin_portal_not_found_content( $route_slug ) {
	/**
	 * A page an add-on registers that is not available now: its title and what to do, or nothing.
	 *
	 * @param array<string,mixed> $hint       Empty, or title and text, and optionally action { label, url }.
	 * @param string              $route_slug Route.
	 */
	$hint     = (array) apply_filters( 'mankai_admin_portal_unavailable_route', array(), (string) $route_slug );
	$title    = isset( $hint['title'], $hint['text'] ) ? (string) $hint['title'] : __( 'Page not found', 'mankai-crm' );
	$subtitle = isset( $hint['title'], $hint['text'] ) ? (string) $hint['text'] : __( 'That link is not a valid page in your staff portal.', 'mankai-crm' );
	$html     = '<div class="cp-ap-portal-404"><div class="crm-page-head crm-page-head--stack">';
	$html    .= '<h1 class="crm-page-head__title">' . esc_html( $title ) . '</h1><p class="crm-page-head__subtitle">' . esc_html( $subtitle ) . '</p></div>';
	$html    .= '<div class="crm-empty cp-ap-portal-404__empty" role="status">';
	if ( ! isset( $hint['title'], $hint['text'] ) ) {
		$html .= '<span class="dashicons dashicons-no-alt cp-ap-portal-404__icon" aria-hidden="true"></span>';
		$html .= '<p class="crm-empty__text">' . esc_html__( 'No page is registered for this path:', 'mankai-crm' ) . ' <code class="cp-ap-portal-404__route">' . esc_html( $route_slug ) . '</code></p>';
	}
	$action = isset( $hint['title'], $hint['text'], $hint['action']['label'], $hint['action']['url'] ) ? (array) $hint['action'] : array(
		'label' => __( 'Go to dashboard', 'mankai-crm' ),
		'url'   => mankai_admin_portal_url( '' ),
	);
	$html  .= '<a class="crm-btn crm-btn--primary cp-ap-portal-404__cta" href="' . esc_url( (string) $action['url'] ) . '">' . esc_html( (string) $action['label'] ) . '</a>';
	return $html . '</div></div>';
}

/**
 * Staff body classes (front document + admin_body_class).
 *
 * @param string               $route_slug Route.
 * @param array<string, mixed> $ctx        prepare() flags plus in_wp_admin.
 * @return string[]
 */
function mankai_admin_portal_collect_staff_body_classes( $route_slug, $ctx = array() ) {
	$base = function_exists( 'mankai_admin_portal_base_nav_route_from_slug' )
		? mankai_admin_portal_base_nav_route_from_slug( $route_slug )
		: (string) $route_slug;
	if ( '' === $base ) {
		$base = 'dashboard';
	}
	$body_route_slug = $base;
	if ( is_string( $route_slug ) && 0 === strpos( strtolower( trim( $route_slug, '/' ) ), 'settings/' ) ) {
		$body_route_slug = 'settings';
	}
	if ( is_string( $route_slug ) && 0 === strpos( strtolower( trim( $route_slug, '/' ) ), 'conversations/' ) ) {
		$body_route_slug = 'conversations';
	}

	$classes = array(
		'cp-admin-portal',
		'cp-enhanced-nav',
		'cp-admin-portal--' . sanitize_html_class( $body_route_slug ),
	);
	if ( ! empty( $ctx['in_wp_admin'] ) ) {
		$classes[] = 'cp-mankai-in-wp-admin';
	}
	if ( function_exists( 'mankai_admin_portal_staff_chrome_mode' ) ) {
		$mode = mankai_admin_portal_staff_chrome_mode();
		if ( 'wp_rail' === $mode ) {
			$classes[] = 'cp-mankai-wp-rail';
		} else {
			$classes[] = 'cp-mankai-fullscreen';
		}
	}
	if ( 'mankai' === ( function_exists( 'mankai_admin_portal_request_page_slug' ) ? mankai_admin_portal_request_page_slug() : '' )
		&& mankai_admin_portal_request_has_pwa_lock_query() ) {
		$classes[] = 'cp-mankai-pwa';
	}
	if ( ! empty( $GLOBALS['mankai_admin_portal_is_404'] ) ) {
		$classes[] = 'cp-ap-portal-is-404';
	}
	$is_fullbleed_editor = mankai_admin_portal_is_fullbleed_editor_request( $route_slug );
	$is_builder_route    = function_exists( 'mankai_admin_portal_is_builder_route' ) && mankai_admin_portal_is_builder_route( $route_slug );
	if ( $is_builder_route || $is_fullbleed_editor ) {
		$classes[] = 'cp-portal-layout--builder';
	}
	if ( mankai_admin_portal_editor_forces_fullscreen( $route_slug ) ) {
		$classes[] = 'cp-mwa-editor-fullscreen';
	}
	if ( ! empty( $ctx['is_mobile_surface'] ) && ( ! empty( $ctx['mobile_renderer'] ) || ! empty( $ctx['mobile_interstitial'] ) ) ) {
		$classes[] = 'cp-admin-portal--mobile-surface';
	}
	return $classes;
}

/**
 * Runs on admin_init at priority 0: route global, redirects, early actions. Never the load-{slug} hook.
 *
 * @return void
 */
function mankai_admin_portal_admin_init() {
	if ( ! mankai_admin_portal_is_mankai_admin_request() ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	mankai_admin_portal_bootstrap_staff_request( mankai_admin_portal_parse_admin_route_query() );

	if ( function_exists( 'mankai_admin_portal_handle_early_actions' ) ) {
		mankai_admin_portal_handle_early_actions();
	}
}

/**
 * The add_menu_page callback: body only. No doctype, wp_head, wp_footer, or exit.
 *
 * @return void
 */
function mankai_admin_portal_render_wp_admin_page() {
	// A leftover wp-admin address (page=mankai-crm-menu-sessions and the like) names its route in the slug map; the
	// route's own page checks who may see it.
	$leftover_route = isset( $GLOBALS['mankai_admin_portal_current_route'] ) || ! function_exists( 'mankai_admin_portal_leftover_page_route' )
		? null
		: mankai_admin_portal_leftover_page_route();
	if ( null !== $leftover_route ) {
		mankai_admin_portal_render_leftover_route( $leftover_route );
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$route_slug = isset( $GLOBALS['mankai_admin_portal_current_route'] )
		? (string) $GLOBALS['mankai_admin_portal_current_route']
		: mankai_admin_portal_parse_admin_route_query();
	$route      = isset( $GLOBALS['mankai_admin_portal_current_config'] ) && is_array( $GLOBALS['mankai_admin_portal_current_config'] )
		? $GLOBALS['mankai_admin_portal_current_config']
		: ( function_exists( 'mankai_admin_portal_resolve_route' ) ? mankai_admin_portal_resolve_route( $route_slug ) : array() );

	$prepared = mankai_admin_portal_prepare_page_body( $route_slug, $route );
	echo $prepared['shell_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the staff page body from mankai_admin_portal_prepare_page_body(), whose renderers escape every value they print.
}

/**
 * Adds the staff CRM body classes to the WordPress admin body.
 *
 * @param string $classes Admin body classes.
 * @return string
 */
function mankai_admin_portal_admin_body_class( $classes ) {
	if ( ! mankai_admin_portal_is_mankai_admin_request() ) {
		return $classes;
	}
	$route_slug         = isset( $GLOBALS['mankai_admin_portal_current_route'] )
		? (string) $GLOBALS['mankai_admin_portal_current_route']
		: mankai_admin_portal_parse_admin_route_query();
	$ctx                = mankai_admin_portal_mobile_surface_context(
		$route_slug,
		isset( $GLOBALS['mankai_admin_portal_current_config'] ) && is_array( $GLOBALS['mankai_admin_portal_current_config'] )
			? $GLOBALS['mankai_admin_portal_current_config']
			: array()
	);
	$ctx['in_wp_admin'] = true;
	$extra              = mankai_admin_portal_collect_staff_body_classes( $route_slug, $ctx );
	return trim( (string) $classes . ' ' . implode( ' ', $extra ) );
}

/**
 * PWA lock: drop unused admin-bar assets. Keep jquery, media, editor (S30).
 *
 * @return void
 */
function mankai_admin_portal_dequeue_pwa_locked_wp_chrome() {
	if ( ! mankai_admin_portal_is_pwa_locked_request() ) {
		return;
	}
	if ( function_exists( 'wp_dequeue_style' ) ) {
		wp_dequeue_style( 'admin-bar' );
	}
	if ( function_exists( 'wp_dequeue_script' ) ) {
		wp_dequeue_script( 'admin-bar' );
	}
}

/**
 * Shell CSS/JS on page=mankai (admin_enqueue_scripts). Leftover front HTML does not enqueue.
 *
 * @return void
 */
function mankai_admin_portal_admin_enqueue_scripts() {
	if ( ! mankai_admin_portal_is_mankai_admin_request() ) {
		return;
	}
	if ( function_exists( 'mankai_admin_portal_is_staff_screen' ) && ! mankai_admin_portal_is_staff_screen() ) {
		return;
	}
	$route_slug = isset( $GLOBALS['mankai_admin_portal_current_route'] )
		? (string) $GLOBALS['mankai_admin_portal_current_route']
		: mankai_admin_portal_parse_admin_route_query();
	$ctx        = mankai_admin_portal_mobile_surface_context(
		$route_slug,
		isset( $GLOBALS['mankai_admin_portal_current_config'] ) && is_array( $GLOBALS['mankai_admin_portal_current_config'] )
			? $GLOBALS['mankai_admin_portal_current_config']
			: array()
	);
	if ( defined( 'MANKAI_PORTAL_DIR' ) && defined( 'MANKAI_PORTAL_URL' ) ) {
		// Audit B3-14: the mobile staff surface never runs the desktop cascade
		// (mankai_admin_portal_enqueue_shell_assets() skips
		// mankai_portal_enqueue_staff_desktop_styles() when is_mobile_surface), so
		// there is no declared position for this sheet to take there. It keeps
		// the early enqueue it has always had. The desktop enqueue moved to
		// after the shell pass; see the call below.
		if ( ! empty( $ctx['is_mobile_surface'] ) ) {
			mankai_admin_portal_enqueue_mankai_wp_admin_chrome_style();
		}
		$js_rel  = 'assets/js/shell/mankai-chrome-toggle.js';
		$js_path = trailingslashit( MANKAI_PORTAL_DIR ) . $js_rel;
		if ( file_exists( $js_path ) ) {
			$js_ver = ( defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1' ) . '.' . filemtime( $js_path );
			wp_enqueue_script(
				'mankai-chrome-toggle',
				trailingslashit( MANKAI_PORTAL_URL ) . $js_rel,
				array(),
				$js_ver,
				true
			);
			wp_localize_script(
				'mankai-chrome-toggle',
				'mankaiChrome',
				array(
					'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
					'mode'      => mankai_admin_portal_staff_chrome_mode(),
					'pwaLocked' => mankai_admin_portal_is_pwa_locked_request(),
				)
			);
		}
	}
	if ( function_exists( 'mankai_admin_portal_enqueue_shell_assets' ) ) {
		mankai_admin_portal_enqueue_shell_assets( $route_slug, $ctx );
	}
	if ( defined( 'MANKAI_PORTAL_DIR' ) && defined( 'MANKAI_PORTAL_URL' ) && empty( $ctx['is_mobile_surface'] ) ) {
		mankai_admin_portal_enqueue_mankai_wp_admin_chrome_style();
	}
}

/**
 * Enqueue assets/css/shell/mankai-wp-admin-chrome.css at its declared position.
 *
 * Audit B3-14. staff-css-bundles.json declares this sheet as overlay_handles[15]
 * of 16 — next to last in the staff cascade, so its 16.5 KB of wp-admin chrome
 * rules can override the shell sheets they are written against. It was instead
 * enqueued with empty deps at the very top of mankai_admin_portal_admin_enqueue_scripts(),
 * i.e. before that same callback reached the shell enqueue, and so printed first
 * of 139 in fallback mode. The bug was invisible in bundled mode only because a
 * second, correctly ordered copy arrives inside dist/staff-overlays.css.
 *
 * Called after mankai_admin_portal_enqueue_shell_assets() so all three branches can
 * be decided from what that pass actually put on the page:
 *
 *  - fallback (per-file) mode: the cascade loop in
 *    mankai_portal_enqueue_staff_desktop_styles() has already enqueued the handle at
 *    its map index (125 of 127). Nothing to do.
 *  - bundled mode: the same bytes already ship inside staff-overlays.css at that
 *    same declared position, so a standalone copy is a duplicate download whose
 *    every declaration the in-bundle copy supersedes. Skipped — removing it is a
 *    no-op on the rendered page and saves the request.
 *  - neither (route with no chunk and no per-file cascade run): enqueue it here,
 *    after the shell sheets, which is the position it was always meant to hold.
 *
 * @return void
 */
function mankai_admin_portal_enqueue_mankai_wp_admin_chrome_style() {
	$rel  = 'assets/css/shell/mankai-wp-admin-chrome.css';
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
	if ( ! file_exists( $path ) ) {
		return;
	}
	if ( function_exists( 'wp_style_is' ) && wp_style_is( 'mankai-shell-mankai-wp-admin-chrome', 'enqueued' ) ) {
		return;
	}
	if ( function_exists( 'mankai_portal_staff_css_route_chunk_handles' )
		&& in_array( 'mankai-shell-mankai-wp-admin-chrome', mankai_portal_staff_css_route_chunk_handles(), true ) ) {
		return;
	}
	$deps = array();
	if ( function_exists( 'wp_style_is' ) ) {
		foreach ( array( 'mankai-admin-portal-shell', 'mankai-portal-admin' ) as $candidate ) {
			if ( wp_style_is( $candidate, 'registered' ) || wp_style_is( $candidate, 'enqueued' ) ) {
				$deps[] = $candidate;
				break;
			}
		}
	}
	wp_enqueue_style(
		'mankai-shell-mankai-wp-admin-chrome',
		trailingslashit( MANKAI_PORTAL_URL ) . $rel,
		$deps,
		( defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1' ) . '.' . filemtime( $path )
	);
}

/**
 * Persist helper: only `fullscreen` | `wp_rail`.
 *
 * @param mixed $raw Posted mode.
 * @return string
 */
function mankai_admin_portal_sanitize_chrome_mode( $raw ) {
	return mankai_admin_portal_resolve_chrome_mode( $raw );
}

/**
 * Toggle + hamburger markup is admin-host only. Hidden on PWA lock (S30).
 *
 * @return bool
 */
function mankai_admin_portal_chrome_toggle_is_available() {
	if ( ! mankai_admin_portal_is_mankai_admin_request() ) {
		return false;
	}
	if ( mankai_admin_portal_is_pwa_locked_request() ) {
		return false;
	}
	if ( mankai_admin_portal_editor_forces_fullscreen() ) {
		return false;
	}
	if ( function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface() ) {
		return false;
	}
	return true;
}

/**
 * Accessible chrome-mode form. Instant class toggle + AJAX; admin-post reloads.
 *
 * @param string $variant `dock`|`bar`.
 * @return string
 */
function mankai_admin_portal_render_chrome_toggle_html( $variant = 'bar' ) {
	if ( ! mankai_admin_portal_chrome_toggle_is_available() ) {
		return '';
	}
	$variant  = in_array( $variant, array( 'dock', 'bar' ), true ) ? $variant : 'bar';
	$mode     = mankai_admin_portal_staff_chrome_mode();
	$next     = ( 'fullscreen' === $mode ) ? 'wp_rail' : 'fullscreen';
	$label_wp = __( 'WordPress menu', 'mankai-crm' );
	$label_fs = __( 'Mankai fullscreen', 'mankai-crm' );
	$aria_wp  = __( 'Show WordPress menu', 'mankai-crm' );
	$aria_fs  = __( 'Return to Mankai fullscreen', 'mankai-crm' );
	$label    = ( 'wp_rail' === $next ) ? $label_wp : $label_fs;
	$aria     = ( 'wp_rail' === $next ) ? $aria_wp : $aria_fs;
	$action   = admin_url( 'admin-post.php' );

	$html  = '<form class="cp-mwa-chrome-form cp-mwa-chrome-form--' . esc_attr( $variant ) . '" method="post" action="' . esc_url( $action ) . '" data-cp-mwa-chrome-form>';
	$html .= '<input type="hidden" name="action" value="mankai_set_chrome" />';
	$html .= '<input type="hidden" name="mode" value="' . esc_attr( $next ) . '" />';
	if ( function_exists( 'wp_nonce_field' ) ) {
		$nonce = wp_nonce_field( 'mankai_chrome', 'nonce', false, false );
		$nonce = str_replace(
			'id="nonce"',
			'id="cp-mwa-chrome-nonce-' . esc_attr( $variant ) . '"',
			$nonce
		);
		$html .= $nonce;
	}
	$html .= '<button type="submit" class="cp-mwa-chrome-toggle cp-mwa-chrome-toggle--' . esc_attr( $variant ) . '"';
	$html .= ' data-label-wp-rail="' . esc_attr( $label_wp ) . '"';
	$html .= ' data-label-fullscreen="' . esc_attr( $label_fs ) . '"';
	$html .= ' data-aria-wp-rail="' . esc_attr( $aria_wp ) . '"';
	$html .= ' data-aria-fullscreen="' . esc_attr( $aria_fs ) . '"';
	$html .= ' aria-label="' . esc_attr( $aria ) . '">';
	$html .= '<span class="cp-mwa-chrome-toggle__icon cp-mwa-chrome-toggle__icon--expand" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M15 4h5v5"/><path d="M9 20H4v-5"/><path d="M20 4l-6.4 6.4"/><path d="M4 20l6.4-6.4"/></svg></span>';
	$html .= '<span class="cp-mwa-chrome-toggle__icon cp-mwa-chrome-toggle__icon--shrink" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13h6v6"/><path d="M19 11h-6V5"/><path d="M13 11l6.4-6.4"/><path d="M4.6 19.4L11 13"/></svg></span>';
	$html .= '<span class="cp-mwa-chrome-toggle__label">' . esc_html( $label ) . '</span>';
	$html .= '</button>';
	$html .= '</form>';
	return $html;
}

/**
 * Compact Mankai bar for wp_rail: hamburger + return-to-fullscreen.
 *
 * @return string
 */
function mankai_admin_portal_render_wp_rail_bar_html() {
	if ( ! mankai_admin_portal_chrome_toggle_is_available() ) {
		return '';
	}
	$html  = '<div class="cp-mwa-wp-rail-bar" data-cp-mwa-wp-rail-bar>';
	$html .= '<button type="button" class="cp-mwa-nav-toggle" data-ap-nav-toggle aria-expanded="false" aria-controls="cp-admin-portal-sidebar" aria-label="' . esc_attr__( 'Open Mankai menu', 'mankai-crm' ) . '">';
	$html .= '<span class="cp-mwa-nav-toggle__icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="4" y1="7" x2="20" y2="7"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="17" x2="20" y2="17"/></svg></span>';
	$html .= '<span class="cp-mwa-nav-toggle__text">' . esc_html__( 'Mankai menu', 'mankai-crm' ) . '</span>';
	$html .= '</button>';
	$html .= mankai_admin_portal_render_chrome_toggle_html( 'bar' );
	$html .= '</div>';
	return $html;
}

/**
 * Save `mankai_chrome`. AJAX returns JSON; admin-post reloads the referer.
 *
 * @return void
 */
function mankai_admin_portal_handle_set_chrome() {
	$doing_ajax = function_exists( 'wp_doing_ajax' ) && wp_doing_ajax();
	if ( ! current_user_can( 'manage_options' ) ) {
		if ( $doing_ajax ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		wp_die(
			esc_html__( 'You are not allowed to change chrome.', 'mankai-crm' ),
			'',
			array( 'response' => 403 )
		);
	}
	if ( $doing_ajax ) {
		check_ajax_referer( 'mankai_chrome', 'nonce' );
	} else {
		check_admin_referer( 'mankai_chrome', 'nonce' );
	}
	$raw  = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
	$mode = mankai_admin_portal_sanitize_chrome_mode( $raw );
	$uid  = (int) get_current_user_id();
	if ( $uid > 0 ) {
		update_user_meta( $uid, 'mankai_chrome', $mode );
	}
	if ( $doing_ajax ) {
		wp_send_json_success( array( 'mode' => $mode ) );
	}
	$dest = wp_get_referer();
	if ( ! is_string( $dest ) || '' === $dest ) {
		$dest = admin_url( 'admin.php?page=mankai' );
	}
	wp_safe_redirect( $dest );
	exit;
}
