<?php
/**
 * Website content routes owned by the CRM (offerings, portfolio, blog, testimonials).
 *
 * Engine (`website`) and `theme-wp-admin` stay theme-owned. Testimonials, Blog,
 * Portfolio, and Offerings list/edit live in their feature files.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register Website catalog routes (priority 5, before the theme’s 15).
 *
 * @param array<string, array<string, mixed>> $routes          Existing map.
 * @param bool                                $is_photographer Unused historical arg.
 * @return array<string, array<string, mixed>>
 */
function mankai_website_register_content_routes( $routes, $is_photographer = false ) {
	unset( $is_photographer );

	$routes['website-session-offerings']            = array(
		'callback' => 'mankai_website_render_offerings_page',
		'title'    => __( 'Session groups', 'mankai-crm' ),
	);
	$routes['website-public-galleries']             = array(
		'callback' => 'mankai_website_render_portfolio_page',
		'title'    => __( 'Portfolio', 'mankai-crm' ),
	);
	$routes['website-testimonials']                 = array(
		'callback' => 'mankai_app_retired_page',
		'title'    => __( 'Testimonials', 'mankai-crm' ),
	);
	$routes['website-testimonial-incentives']       = array(
		'callback' => 'mankai_website_render_testimonial_incentives_page',
		'title'    => __( 'Testimonial incentives', 'mankai-crm' ),
	);
	$routes['website-blog']                         = array(
		'callback' => 'mankai_website_render_blog_page',
		'title'    => __( 'Blog posts', 'mankai-crm' ),
	);
	$routes['website-blog-categories']              = array(
		'callback' => 'mankai_app_retired_page',
		'title'    => __( 'Blog categories', 'mankai-crm' ),
	);
	$routes['website-session-offerings-categories'] = array(
		'callback' => 'mankai_app_retired_page',
		'title'    => __( 'Session group categories', 'mankai-crm' ),
	);
	$routes['website-public-galleries-categories']  = array(
		'callback' => 'mankai_app_retired_page',
		'title'    => __( 'Portfolio categories', 'mankai-crm' ),
	);
	/* Archives: deleted items, kept rather than purged (features/website/archives.php). */
	$routes['website-blog-archives']              = array(
		'callback' => 'mankai_app_retired_page',
		'title'    => __( 'Blog archives', 'mankai-crm' ),
	);
	$routes['website-session-offerings-archives'] = array(
		'callback' => 'mankai_app_retired_page',
		'title'    => __( 'Session group archives', 'mankai-crm' ),
	);
	$routes['website-public-galleries-archives']  = array(
		'callback' => 'mankai_app_retired_page',
		'title'    => __( 'Portfolio archives', 'mankai-crm' ),
	);
	/* Retired hub: bookmark-safe redirect only (not in Website nav). */
	$routes['website-session-types'] = array(
		'callback' => 'mankai_website_redirect_retired_session_types_page',
		'title'    => __( 'Session types', 'mankai-crm' ),
		'redirect' => true,
	);

	return $routes;
}
add_filter( 'mankai_admin_portal_route_map', 'mankai_website_register_content_routes', 5, 2 );

/**
 * Put CRM catalog editors back after the Photography Theme's route map.
 *
 * The theme registers the same slugs at priority 15 when it thinks it still
 * owns marketing CPTs (a theme loaded before that flag is true). That swap is what a themed install shows: the
 * theme's old Booking Collections / Portfolio editors, with a fragment
 * preview instead of the live page. Priority 5 is too early to win that
 * fight. Run again after the theme so the CRM editors stay the ones that
 * open, on a local site and on a photography-theme install.
 *
 * @param array<string, array<string, mixed>> $routes          Existing map.
 * @param bool                                $is_photographer Unused historical arg.
 * @return array<string, array<string, mixed>>
 */
function mankai_website_reclaim_content_routes( $routes, $is_photographer = false ) {
	return mankai_website_register_content_routes( $routes, $is_photographer );
}
add_filter( 'mankai_admin_portal_route_map', 'mankai_website_reclaim_content_routes', 40, 2 );

/**
 * Retired Theme Session Types hub — bookmark-safe redirect to offerings.
 */
function mankai_website_redirect_retired_session_types_page() {
	$target = function_exists( 'mankai_admin_portal_url' )
		? mankai_admin_portal_url( 'website-session-offerings' )
		: home_url( '/' );
	wp_safe_redirect( $target );
	exit;
}

/**
 * Replace the theme leftover iframe on the staff host (R18).
 *
 * Nested wp-admin inside page=mankai double-chromes. Open the resolved
 * core URL instead, or show a leftover empty state when there is no path.
 *
 * @param array<string, array<string, mixed>> $routes          Existing map.
 * @param bool                                $is_photographer Unused.
 * @return array<string, array<string, mixed>>
 */
function mankai_website_fold_theme_wp_admin_route( $routes, $is_photographer = false ) {
	unset( $is_photographer );
	if ( isset( $routes['theme-wp-admin'] ) && is_array( $routes['theme-wp-admin'] ) ) {
		$routes['theme-wp-admin']['callback'] = 'mankai_website_render_theme_wp_admin_unfullscreen';
	}
	return $routes;
}
add_filter( 'mankai_admin_portal_route_map', 'mankai_website_fold_theme_wp_admin_route', 20, 2 );

/**
 * Keep the theme Website hub registered even if theme support is missing.
 *
 * Local theme builds sometimes omit add_theme_support( 'mankai-crm-website' ),
 * which makes the theme skip the `website` route and 404 the settings hub.
 *
 * @param array<string, array<string, mixed>> $routes          Existing map.
 * @param bool                                $is_photographer Unused.
 * @return array<string, array<string, mixed>>
 */
function mankai_website_ensure_engine_hub_route( $routes, $is_photographer = false ) {
	unset( $is_photographer );
	if ( isset( $routes['website'] ) ) {
		return $routes;
	}
	if ( function_exists( 'mankai_crm_website_mkportal_dispatch' ) ) {
		$routes['website'] = array(
			'callback' => 'mankai_crm_website_mkportal_dispatch',
			'title'    => __( 'Settings', 'mankai-crm' ),
		);
	}
	return $routes;
}
add_filter( 'mankai_admin_portal_route_map', 'mankai_website_ensure_engine_hub_route', 25, 2 );

/**
 * Core wp-admin URL the leftover iframe would have loaded, or empty.
 *
 * @return string
 */
function mankai_website_theme_wp_admin_core_url() {
	if ( ! function_exists( 'mankai_crm_website_mkportal_wp_admin_src' ) ) {
		return '';
	}
	$src = mankai_crm_website_mkportal_wp_admin_src();
	return is_string( $src ) ? $src : '';
}

/**
 * Leave page=mankai for a leftover iframe path before the admin footer prints.
 *
 * The route callback cannot 302 (headers already sent). admin_init can.
 */
function mankai_website_redirect_theme_wp_admin_on_staff_screen() {
	if ( ! function_exists( 'mankai_admin_portal_is_mankai_admin_request' ) || ! mankai_admin_portal_is_mankai_admin_request() ) {
		return;
	}
	$route = function_exists( 'mankai_admin_portal_parse_admin_route_query' )
		? mankai_admin_portal_parse_admin_route_query()
		: '';
	if ( 'theme-wp-admin' !== $route ) {
		return;
	}
	$src = mankai_website_theme_wp_admin_core_url();
	if ( '' === $src ) {
		return;
	}
	wp_safe_redirect( $src );
	exit;
}
add_action( 'admin_init', 'mankai_website_redirect_theme_wp_admin_on_staff_screen', 1 );

/**
 * First segment of the current staff route (`website`, `website-blog`, …).
 *
 * @return string
 */
function mankai_website_request_route_base() {
	if ( ! empty( $GLOBALS['mankai_admin_portal_current_route'] ) ) {
		$route = (string) $GLOBALS['mankai_admin_portal_current_route'];
	} elseif ( isset( $_GET['route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- route identity.
		$route = sanitize_text_field( wp_unslash( $_GET['route'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- route identity.
	} elseif ( function_exists( 'get_query_var' ) ) {
		$route = (string) get_query_var( 'mankai_admin_route' );
	} else {
		$route = '';
	}
	$route = strtolower( trim( $route, '/' ) );
	$slash = strpos( $route, '/' );
	return false === $slash ? $route : substr( $route, 0, $slash );
}

/**
 * Whether this request is the theme Website Settings hub (not catalog lists).
 *
 * The hub used to load `admin-crm-website.css` only on `page=mankai-crm-website`
 * or frontend /mkportal/. Staff UI is `page=mankai&route=website`, so the
 * form chrome never attached.
 *
 * @return bool
 */
function mankai_website_is_engine_hub_request() {
	/*
	 * Audit A2-17. The route-base branch below reads $_GET['route'] with no
	 * context gate, so ANY public URL carrying ?route=website satisfied this and
	 * triggered a staff-hub stylesheet enqueue on the front end - query-string-
	 * controlled asset loading on public pages. Narrow in practice, because the
	 * sheet is a theme file a third-party theme does not ship, but wrong in kind.
	 *
	 * wp-admin keeps its existing behaviour (the page=mankai-crm-website branch
	 * lives there, and mankai_admin_portal_is_staff_screen() is deliberately false on
	 * admin screens other than page=mankai). On the front end the request must be
	 * the MkPortal staff shell, which is what the mankai_admin_portal query var means.
	 */
	$in_admin    = function_exists( 'is_admin' ) && is_admin();
	$staff_shell = function_exists( 'mankai_admin_portal_is_staff_screen' ) && mankai_admin_portal_is_staff_screen();
	if ( ! $in_admin && ! $staff_shell ) {
		return false;
	}

	$page = '';
	if ( isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- screen identity.
		$raw  = wp_unslash( $_GET['page'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- screen identity; sanitize_key() (or its non-WP fallback) runs on it just below.
		$page = function_exists( 'sanitize_key' )
			? sanitize_key( $raw )
			: strtolower( (string) preg_replace( '/[^a-z0-9_\-]/', '', (string) $raw ) );
	}
	if ( 'mankai-crm-website' === $page ) {
		return true;
	}
	return 'website' === mankai_website_request_route_base();
}

/**
 * Load the theme Website Settings stylesheet on the staff hub.
 *
 * Theme enqueue still only fires for the retired `mankai-crm-website` page
 * (and frontend mkportal). Staff `page=mankai&route=website` needs this glue.
 */
function mankai_website_enqueue_engine_hub_styles() {
	if ( ! mankai_website_is_engine_hub_request() ) {
		return;
	}
	if ( function_exists( 'wp_style_is' ) && wp_style_is( 'mankai-crm-website', 'enqueued' ) ) {
		return;
	}

	$rel  = 'assets/css/admin-crm-website.css';
	$path = '';
	$url  = '';
	if ( function_exists( 'get_theme_file_path' ) ) {
		$path = (string) get_theme_file_path( $rel );
	}
	if ( ( '' === $path || ! file_exists( $path ) ) && defined( 'MANKAI_DIR' ) ) {
		$path = trailingslashit( MANKAI_DIR ) . $rel;
	}
	if ( '' === $path || ! file_exists( $path ) ) {
		return;
	}
	if ( function_exists( 'get_theme_file_uri' ) ) {
		$url = (string) get_theme_file_uri( $rel );
	}
	if ( '' === $url && defined( 'MANKAI_URI' ) ) {
		$url = trailingslashit( MANKAI_URI ) . $rel;
	}
	if ( '' === $url ) {
		return;
	}

	$deps = array();
	foreach ( array( 'mankai-admin', 'mankai-staff-overlays', 'mankai-staff-route', 'mankai-admin-portal-shell', 'mankai-portal-admin' ) as $handle ) {
		if ( function_exists( 'wp_style_is' ) && ( wp_style_is( $handle, 'registered' ) || wp_style_is( $handle, 'enqueued' ) ) ) {
			$deps[] = $handle;
		}
	}

	$ver = function_exists( 'mankai_asset_version' )
		? mankai_asset_version( $rel )
		: (string) filemtime( $path );

	if ( function_exists( 'wp_enqueue_style' ) ) {
		wp_enqueue_style( 'mankai-crm-website', $url, $deps, $ver );
	}
}
add_action( 'admin_enqueue_scripts', 'mankai_website_enqueue_engine_hub_styles', 40 );
add_action( 'wp_enqueue_scripts', 'mankai_website_enqueue_engine_hub_styles', 40 );

/**
 * Leftover theme-wp-admin: 302 to core wp-admin when headers are free, else a 200 empty state.
 *
 * Does not iframe. A leftover All Posts path 302s to edit.php; core Posts then
 * bounce into website-blog. Pages stay on wp-admin.
 */
function mankai_website_render_theme_wp_admin_unfullscreen() {
	$src = mankai_website_theme_wp_admin_core_url();
	if ( '' !== $src && ! headers_sent() ) {
		wp_safe_redirect( $src );
		exit;
	}

	$hub   = function_exists( 'mankai_admin_portal_url' )
		? mankai_admin_portal_url( 'website' )
		: admin_url( 'admin.php?page=mankai&route=website' );
	$posts = '' !== $src ? $src : admin_url( 'edit.php' );

	echo '<div class="wrap admin-page-layout cp-admin-wrap cp-website-catalog-wrap cp-website-catalog-wrap--theme-wp-admin">';
	echo '<div class="crm-empty crm-empty--ap-list" role="status">';
	echo '<p class="crm-empty__title">' . esc_html__( 'WordPress screens open outside the CRM chrome', 'mankai-crm' ) . '</p>';
	echo '<p class="crm-empty__text">' . esc_html__( 'This leftover used to embed wp-admin inside the CRM. Use the link below for All Posts, or go back to Website.', 'mankai-crm' ) . '</p>';
	echo '<p><a class="crm-btn crm-btn--secondary" href="' . esc_url( $posts ) . '">' . esc_html__( 'Open All Posts', 'mankai-crm' ) . '</a> ';
	echo '<a class="crm-link-action" href="' . esc_url( $hub ) . '">' . esc_html__( 'Back to Website', 'mankai-crm' ) . '</a></p>';
	echo '</div></div>';
}

/**
 * Create a draft post for Website hub "Add" flows.
 *
 * @param string $post_type Post type slug.
 * @param string $title     Default title.
 * @return int Post ID or 0.
 */
function mankai_website_insert_website_draft_post( $post_type, $title ) {
	$post_type = sanitize_key( (string) $post_type );
	$title     = (string) $title;
	$pto       = get_post_type_object( $post_type );
	if ( ! $pto || ! current_user_can( $pto->cap->create_posts ) ) {
		return 0;
	}
	$new_id = wp_insert_post(
		array(
			'post_type'   => $post_type,
			'post_status' => 'draft',
			'post_title'  => $title,
		),
		true
	);
	if ( is_wp_error( $new_id ) || ! $new_id ) {
		return 0;
	}
	return (int) $new_id;
}

/**
 * Handle mk_new (and legacy testimonial mk_post) before admin page output.
 *
 * Render callbacks run after wp-admin enqueues styles; redirecting there triggers
 * "headers already sent" from script-loader.php.
 *
 * @return void
 */
function mankai_website_handle_website_hub_early_redirects() {
	if ( ! function_exists( 'mankai_admin_portal_is_mankai_admin_request' ) || ! mankai_admin_portal_is_mankai_admin_request() ) {
		return;
	}
	if ( headers_sent() ) {
		return;
	}

	$route = function_exists( 'mankai_admin_portal_parse_admin_route_query' )
		? trim( (string) mankai_admin_portal_parse_admin_route_query(), '/' )
		: '';
	$base  = strtolower( (string) ( explode( '/', $route )[0] ?? '' ) );

	if ( isset( $_GET['mk_new'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['mk_new'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		switch ( $base ) {
			case 'website-session-offerings':
				if ( ! current_user_can( 'edit_posts' ) ) {
					return;
				}
				$new_id = mankai_website_insert_website_draft_post( 'mankai_session', __( 'New Session group page', 'mankai-crm' ) );
				if ( $new_id && function_exists( 'mankai_website_session_offerings_url' ) ) {
					wp_safe_redirect( mankai_website_session_offerings_url( array( 'mk_post' => $new_id ) ) );
					exit;
				}
				return;

			case 'website-public-galleries':
				if ( ! current_user_can( 'manage_options' ) ) {
					return;
				}
				$new_id = mankai_website_insert_website_draft_post( 'mankai_portfolio', __( 'New gallery', 'mankai-crm' ) );
				if ( $new_id && function_exists( 'mankai_website_public_galleries_url' ) ) {
					wp_safe_redirect( mankai_website_public_galleries_url( array( 'mk_post' => $new_id ) ) );
					exit;
				}
				return;

			case 'website-blog':
				if ( ! current_user_can( 'edit_posts' ) ) {
					return;
				}
				$new_id = mankai_website_insert_website_draft_post( 'post', __( 'New post', 'mankai-crm' ) );
				if ( $new_id && function_exists( 'mankai_website_blog_posts_url' ) ) {
					wp_safe_redirect( mankai_website_blog_posts_url( array( 'mk_post' => $new_id ) ) );
					exit;
				}
				return;

			case 'website-testimonials':
				if ( ! current_user_can( 'edit_posts' ) || ! function_exists( 'mankai_website_testimonials_url' ) ) {
					return;
				}
				$list_query = function_exists( 'mankai_website_cpt_list_context_query' ) && function_exists( 'mankai_website_cpt_list_get_filter_state' )
					? mankai_website_cpt_list_context_query( mankai_website_cpt_list_get_filter_state() )
					: array();
				wp_safe_redirect( mankai_website_testimonials_url( array_merge( $list_query, array( 'mk_panel' => 'new' ) ) ) );
				exit;
		}
		return;
	}

	if ( 'website-testimonials' === $base && isset( $_GET['mk_post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$mk_post = absint( wp_unslash( $_GET['mk_post'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $mk_post > 0 && function_exists( 'mankai_website_testimonials_url' ) ) {
			$post = get_post( $mk_post );
			if ( $post && 'mankai_testimonial' === $post->post_type && current_user_can( 'edit_post', $mk_post ) ) {
				$list_query = function_exists( 'mankai_website_cpt_list_context_query' ) && function_exists( 'mankai_website_cpt_list_get_filter_state' )
					? mankai_website_cpt_list_context_query( mankai_website_cpt_list_get_filter_state() )
					: array();
				wp_safe_redirect( mankai_website_testimonials_url( array_merge( $list_query, array( 'mk_panel' => (string) $mk_post ) ) ) );
				exit;
			}
		}
	}
}
add_action( 'admin_init', 'mankai_website_handle_website_hub_early_redirects', 0 );
