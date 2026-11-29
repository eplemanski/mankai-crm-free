<?php
/**
 * Public booking route (DECISIONS D13).
 *
 * Booking answers `/{booking slug}/` as a plugin-owned, full-screen page with no
 * theme header or footer - the one documented exception to the "never hide the
 * theme chrome" rule. There is no WordPress page behind it: this handler matches
 * the path itself and renders src/portal/booking-app-template.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Canonical booking slug (studio-configurable, never empty).
 *
 * @return string
 */
function mankai_fb_booking_route_canonical_slug() {
	$slug = function_exists( 'mankai_fb_get_booking_base_slug' ) ? (string) mankai_fb_get_booking_base_slug() : 'book';

	return strtolower( trim( $slug, '/' ) );
}

/**
 * Legacy booking slugs kept as 301 aliases, minus whichever one is canonical.
 *
 * @return array<int,string>
 */
function mankai_fb_booking_route_alias_slugs() {
	$canonical = mankai_fb_booking_route_canonical_slug();
	$aliases   = array();

	foreach ( array( 'booking', 'book' ) as $slug ) {
		if ( $slug !== $canonical ) {
			$aliases[] = $slug;
		}
	}

	return $aliases;
}

/**
 * Request path variants to test, via the portal's own subdirectory /
 * index.php / locale-prefix normalisation.
 *
 * @param string|null $request_path Explicit path, null to read the request.
 * @return array<int,string>
 */
function mankai_fb_booking_route_path_variants( $request_path = null ) {
	if ( ! function_exists( 'mankai_portal_get_request_path_variants' ) ) {
		return array();
	}

	return mankai_portal_get_request_path_variants( null === $request_path ? '' : (string) $request_path );
}

/**
 * Legacy slug the request matched, if any.
 *
 * @param string|null $request_path Explicit path, null to read the request.
 * @return string
 */
function mankai_fb_booking_route_matched_alias( $request_path = null ) {
	$variants = mankai_fb_booking_route_path_variants( $request_path );
	if ( empty( $variants ) ) {
		return '';
	}

	foreach ( mankai_fb_booking_route_alias_slugs() as $alias ) {
		if ( in_array( $alias, $variants, true ) ) {
			return $alias;
		}
	}

	return '';
}

/**
 * How this request relates to the booking route.
 *
 * @param string|null $request_path Explicit path, null to read the request.
 * @return string '' | canonical | alias
 */
function mankai_fb_booking_route_match( $request_path = null ) {
	$variants = mankai_fb_booking_route_path_variants( $request_path );
	if ( empty( $variants ) ) {
		return '';
	}

	$canonical = mankai_fb_booking_route_canonical_slug();
	if ( '' !== $canonical && in_array( $canonical, $variants, true ) ) {
		return 'canonical';
	}

	return '' !== mankai_fb_booking_route_matched_alias( $request_path ) ? 'alias' : '';
}

/**
 * Canonical booking URL carrying the incoming query, for a legacy-slug 301.
 *
 * @param array<string,mixed>|null $source Raw query. Null reads $_GET.
 * @return string
 */
function mankai_fb_booking_route_alias_redirect_url( $source = null ) {
	$base = function_exists( 'mankai_fb_get_booking_page_permalink' )
		? mankai_fb_get_booking_page_permalink()
		: home_url( '/' . mankai_fb_booking_route_canonical_slug() . '/' );

	if ( null === $source ) {
		$source = mankai_request_get_source();
	}
	if ( ! is_array( $source ) ) {
		return $base;
	}

	$args = array();
	foreach ( $source as $key => $value ) {
		$key = sanitize_key( (string) $key );
		if ( '' === $key || ! is_scalar( $value ) ) {
			continue;
		}
		$args[ $key ] = sanitize_text_field( (string) wp_unslash( $value ) );
	}

	return $args ? (string) add_query_arg( $args, $base ) : $base;
}

/**
 * Query keys mankai_fb_resolve_booking_request() reads to name a form.
 *
 * @return array<int,string>
 */
function mankai_fb_booking_route_identifier_keys() {
	return array( 'form', 'type', 'session', 'session_type', 'session_type_key' );
}

/**
 * Whether the request already names what to book.
 *
 * @param array<string,mixed>|null $source Raw query. Null reads $_GET.
 * @return bool
 */
function mankai_fb_booking_route_has_identifier( $source = null ) {
	if ( null === $source ) {
		$source = mankai_request_get_source();
	}
	if ( ! is_array( $source ) ) {
		return false;
	}

	foreach ( mankai_fb_booking_route_identifier_keys() as $key ) {
		if ( ! isset( $source[ $key ] ) || ! is_scalar( $source[ $key ] ) ) {
			continue;
		}
		if ( '' !== trim( (string) $source[ $key ] ) ) {
			return true;
		}
	}

	// A Stripe round trip can come back without ?form=; the resolver recovers the
	// session type from the stored checkout row, so this must never fall through
	// to the picker and strand a payment.
	$stripe_return = ! empty( $source['cp_stripe_booking_success'] ) || ! empty( $source['cp_stripe_booking_cancelled'] );

	return $stripe_return && ! empty( $source['cp_stripe_token'] );
}

/**
 * Bookable intake forms, counted the way mankai_fb_resolve_booking_request() counts
 * them for its sole-intake fallback (contact forms are not booking forms).
 *
 * @return int
 */
function mankai_fb_booking_route_intake_form_count() {
	if ( ! function_exists( 'mankai_fb_list_intake_forms' ) ) {
		return 0;
	}

	$ids = array();
	foreach ( mankai_fb_list_intake_forms() as $row ) {
		$post_id = is_array( $row ) ? absint( $row['_post_id'] ?? 0 ) : 0;
		if ( ! $post_id ) {
			continue;
		}
		if ( function_exists( 'mankai_fb_is_contact_form' ) && mankai_fb_is_contact_form( $post_id ) ) {
			continue;
		}
		$ids[ $post_id ] = true;
	}

	return count( $ids );
}

/**
 * What the booking route should render.
 *
 * Identifier parsing is not repeated here: naming anything at all hands the
 * request to mankai_fb_resolve_booking_request(), which owns every accepted key,
 * the numeric-vs-key rule and the developer-mode intake path.
 *
 * @param array<string,mixed>|null $source Raw query. Null reads $_GET.
 * @return string picker|wizard|empty
 */
function mankai_fb_booking_route_decide( $source = null ) {
	if ( mankai_fb_booking_route_has_identifier( $source ) ) {
		return 'wizard';
	}

	$cards = function_exists( 'mankai_fb_booking_picker_get_cards' ) ? mankai_fb_booking_picker_get_cards() : array();
	$count = is_array( $cards ) ? count( $cards ) : 0;

	if ( $count > 1 ) {
		return 'picker';
	}
	if ( 1 === $count ) {
		// The resolver auto-selects a sole active type, exactly as the bare
		// [booking_form] shortcode always has.
		return 'wizard';
	}

	return mankai_fb_booking_route_intake_form_count() > 0 ? 'wizard' : 'empty';
}

/**
 * Assets for the booking route. Content-sniffing is pointless here - this
 * request IS the booking app.
 *
 * @return void
 */
function mankai_fb_booking_route_enqueue() {
	if ( function_exists( 'mankai_fb_enqueue_portal_css_for_public_forms' ) ) {
		mankai_fb_enqueue_portal_css_for_public_forms( true );
	}

	$base     = trailingslashit( MANKAI_PORTAL_URL );
	$fallback = defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0.0';
	$version  = static function ( $rel ) use ( $fallback ) {
		return function_exists( 'mankai_portal_get_asset_version' )
			? mankai_portal_get_asset_version( $rel, $fallback )
			: $fallback;
	};

	$shell_css  = 'assets/css/portal-booking-app.css';
	$picker_css = 'assets/css/booking-app-picker.css';
	$pay_css    = 'assets/css/portal-booking-app-payment.css';
	$claim_css  = 'assets/css/portal-booking-app-claim.css';
	$shell_js   = 'assets/js/portal-booking-app.js';

	$shell_deps = ( function_exists( 'wp_style_is' ) && wp_style_is( 'mankai-portal-frontend-style', 'registered' ) )
		? array( 'mankai-portal-frontend-style' )
		: array();

	wp_enqueue_style( 'mankai-booking-app', $base . $shell_css, $shell_deps, $version( $shell_css ) );
	wp_enqueue_style( 'mankai-booking-app-picker', $base . $picker_css, array( 'mankai-booking-app' ), $version( $picker_css ) );
	wp_enqueue_style( 'mankai-booking-app-payment', $base . $pay_css, array( 'mankai-booking-app' ), $version( $pay_css ) );
	wp_enqueue_style( 'mankai-booking-app-claim', $base . $claim_css, array( 'mankai-booking-app' ), $version( $claim_css ) );
	// After the plain-words length script it rewrites the Duration row with.
	wp_enqueue_script( 'mankai-booking-app', $base . $shell_js, array( mankai_portal_duration_words_script() ), $version( $shell_js ), true );

	if ( function_exists( 'mankai_gchat_booking_link_enqueue' ) ) {
		mankai_gchat_booking_link_enqueue();
	}

	if ( function_exists( 'mankai_fb_booking_app_enqueue_fonts' ) ) {
		mankai_fb_booking_app_enqueue_fonts();
	}
}

/**
 * Assets for the services page.
 *
 * Deliberately not the booking-app shell: that stylesheet and its script exist
 * to paint a chrome-free full-screen document, and the services page is an
 * ordinary page inside the host theme's header and footer. It needs the layout
 * sheet, the shared package card sheet, and the filter script - nothing else.
 *
 * @return void
 */
function mankai_fb_booking_services_enqueue() {
	$base     = trailingslashit( MANKAI_PORTAL_URL );
	$fallback = defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0.0';
	$version  = static function ( $rel ) use ( $fallback ) {
		return function_exists( 'mankai_portal_get_asset_version' )
			? mankai_portal_get_asset_version( $rel, $fallback )
			: $fallback;
	};

	$layout_css = 'assets/css/booking-app-picker.css';
	$filter_js  = 'assets/js/booking-services.js';

	wp_enqueue_style( 'mankai-booking-services', $base . $layout_css, array(), $version( $layout_css ) );
	if ( function_exists( 'mankai_package_cards_enqueue_style' ) ) {
		mankai_package_cards_enqueue_style();
	}
	wp_enqueue_script(
		'mankai-booking-services',
		$base . $filter_js,
		array(),
		$version( $filter_js ),
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
}

/**
 * Whether this request renders the services page rather than the bare
 * full-screen document.
 *
 * No legacy carve-out (2026-09-16): every bare `/book/` is the services page on
 * every theme. The companion Photography Theme has get_header()/get_footer()
 * like any classic theme, so the chrome helpers work there too; whether it keeps
 * rendering offerings and portfolio itself is a separate question this does not
 * touch. The only fallback left is a host where the website module is not
 * loaded at all and there is no chrome helper to call.
 *
 * @param string $mode picker|wizard|empty from mankai_fb_booking_route_decide().
 * @return bool
 */
function mankai_fb_booking_route_is_services_branch( $mode ) {
	if ( 'picker' !== $mode && 'empty' !== $mode ) {
		return false;
	}
	return function_exists( 'mankai_website_chrome_open' ) && function_exists( 'mankai_website_chrome_close' );
}

/**
 * Page-like WP_Post standing in for the services route.
 *
 * There is no WordPress page behind `/book/`, so the main query 404s and the
 * theme header would render "Not found". A real WP_Post of type `page` is the
 * robust normalisation: every `is_page()` / `get_queried_object()` /
 * `get_post()` caller downstream - core's own get_body_class() included - gets
 * an object of the shape it expects instead of null. ID 0 is deliberate: it
 * belongs to no post, and get_post( 0 ) falls back to $GLOBALS['post'], which
 * mankai_fb_booking_route_prepare_services_request() points at this same object.
 *
 * @return WP_Post|null Null when WP_Post is unavailable (unit tests).
 */
function mankai_fb_booking_route_services_stub_post() {
	if ( ! class_exists( 'WP_Post' ) ) {
		return null;
	}

	$now = function_exists( 'current_time' ) ? current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' );
	$gmt = function_exists( 'current_time' ) ? current_time( 'mysql', 1 ) : gmdate( 'Y-m-d H:i:s' );

	return new WP_Post(
		(object) array(
			'ID'                    => 0,
			'post_author'           => 0,
			'post_date'             => $now,
			'post_date_gmt'         => $gmt,
			'post_content'          => '',
			'post_title'            => mankai_fb_booking_services_title(),
			'post_excerpt'          => '',
			'post_status'           => 'publish',
			'comment_status'        => 'closed',
			'ping_status'           => 'closed',
			'post_password'         => '',
			'post_name'             => mankai_fb_booking_route_canonical_slug(),
			'to_ping'               => '',
			'pinged'                => '',
			'post_modified'         => $now,
			'post_modified_gmt'     => $gmt,
			'post_content_filtered' => '',
			'post_parent'           => 0,
			'guid'                  => mankai_fb_booking_route_alias_redirect_url( array() ),
			'menu_order'            => 0,
			'post_type'             => 'page',
			'post_mime_type'        => '',
			'comment_count'         => 0,
			'filter'                => 'raw',
		)
	);
}

/**
 * Query flags a 404 leaves set, and the page-like values that replace them.
 *
 * Listed rather than derived so the normalisation is readable and testable: a
 * flag that stays true here is a flag that makes a theme render the wrong
 * template.
 *
 * @return array<string,bool>
 */
function mankai_fb_booking_route_services_query_flags() {
	return array(
		'is_404'               => false,
		'is_home'              => false,
		'is_archive'           => false,
		'is_post_type_archive' => false,
		'is_posts_page'        => false,
		'is_search'            => false,
		'is_category'          => false,
		'is_tag'               => false,
		'is_tax'               => false,
		'is_author'            => false,
		'is_date'              => false,
		'is_year'              => false,
		'is_month'             => false,
		'is_day'               => false,
		'is_time'              => false,
		'is_single'            => false,
		'is_attachment'        => false,
		'is_feed'              => false,
		'is_comment_feed'      => false,
		'is_trackback'         => false,
		'is_embed'             => false,
		'is_paged'             => false,
		'is_robots'            => false,
		'is_privacy_policy'    => false,
		'is_page'              => true,
		'is_singular'          => true,
	);
}

/**
 * Document title for the services page.
 *
 * @param array<string,string> $parts Title parts.
 * @return array<string,string>
 */
function mankai_fb_booking_route_services_title_parts( $parts ) {
	$parts          = is_array( $parts ) ? $parts : array();
	$parts['title'] = wp_strip_all_tags( mankai_fb_booking_services_title() ); // wp_get_document_title() escapes the parts, so plain text.
	// The tagline only ever appears on the front page; on a 404-turned-page some
	// themes leak it in beside an empty title.
	unset( $parts['tagline'] );
	return $parts;
}

/**
 * Body classes for the services page.
 *
 * @param array<int,string> $classes Body classes.
 * @return array<int,string>
 */
function mankai_fb_booking_route_services_body_class( $classes ) {
	$classes   = is_array( $classes ) ? $classes : array();
	$classes   = array_values( array_diff( $classes, array( 'error404', 'search-no-results' ) ) );
	$classes[] = 'mk-services-page';
	// Earns `overflow-x: clip` from shell.css, so a wide card
	// row can never hand the host theme a horizontal scrollbar.
	$classes[] = 'mk-crm-region';
	return array_values( array_unique( $classes ) );
}

/**
 * Turn the 404 the router left behind into a page-like 200 request.
 *
 * Runs before any chrome opens: template_redirect is ahead of wp_head, so the
 * enqueue opt-in below still reaches `wp_enqueue_scripts`.
 *
 * @return void
 */
function mankai_fb_booking_route_prepare_services_request() {
	if ( ! headers_sent() ) {
		status_header( 200 );
		// handle_404() sent nocache headers with the 404. This is a public
		// marketing page; leaving them on would make it uncacheable everywhere.
		$nocache = function_exists( 'wp_get_nocache_headers' ) ? wp_get_nocache_headers() : array();
		foreach ( array_keys( (array) $nocache ) as $header ) {
			header_remove( (string) $header );
		}
	}

	global $wp_query;
	$stub = mankai_fb_booking_route_services_stub_post();

	if ( $wp_query instanceof WP_Query ) {
		foreach ( mankai_fb_booking_route_services_query_flags() as $flag => $value ) {
			$wp_query->$flag = $value;
		}
		if ( $stub ) {
			$wp_query->post              = $stub;
			$wp_query->posts             = array( $stub );
			$wp_query->queried_object    = $stub;
			$wp_query->queried_object_id = 0;
			$wp_query->post_count        = 1;
			$wp_query->found_posts       = 1;
			$wp_query->max_num_pages     = 1;
			$wp_query->current_post      = -1;
			$wp_query->in_the_loop       = false;
		}
	}
	if ( $stub ) {
		$GLOBALS['post'] = $stub;
	}

	/*
	 * A block theme's <title> and viewport meta are not hooked by core until
	 * locate_block_template() runs on `template_include`, and this route answers
	 * at `template_redirect` and exits - so without this the page ships with no
	 * title element at all. Same two lines core would have added.
	 */
	if ( function_exists( 'mankai_website_chrome_uses_block_theme' ) && mankai_website_chrome_uses_block_theme() ) {
		if ( function_exists( '_block_template_viewport_meta_tag' ) && ! has_action( 'wp_head', '_block_template_viewport_meta_tag' ) ) {
			add_action( 'wp_head', '_block_template_viewport_meta_tag', 0 );
		}
		if ( function_exists( '_block_template_render_title_tag' ) && ! has_action( 'wp_head', '_block_template_render_title_tag' ) ) {
			remove_action( 'wp_head', '_wp_render_title_tag', 1 );
			add_action( 'wp_head', '_block_template_render_title_tag', 1 );
		}

		/*
		 * Core prints a block theme's import map in the head because the block
		 * template is normally rendered before wp_head, so every script module
		 * is known by then. Here the header template part renders after wp_head,
		 * so the head map is always empty and the navigation block's module is
		 * left with no "@wordpress/interactivity" to resolve. Move the map to the
		 * footer - exactly the arrangement core uses for classic themes, whose
		 * render order this route shares.
		 */
		if ( function_exists( 'wp_script_modules' ) ) {
			$mankai_fb_modules = wp_script_modules();
			foreach ( array( 'print_import_map', 'print_script_module_preloads' ) as $mankai_fb_module_cb ) {
				if ( ! method_exists( $mankai_fb_modules, $mankai_fb_module_cb ) ) {
					continue;
				}
				remove_action( 'wp_head', array( $mankai_fb_modules, $mankai_fb_module_cb ) );
				add_action( 'wp_footer', array( $mankai_fb_modules, $mankai_fb_module_cb ), 9 );
			}
		}
	}

	add_filter( 'document_title_parts', 'mankai_fb_booking_route_services_title_parts' );
	add_filter( 'body_class', 'mankai_fb_booking_route_services_body_class' );
	// The widget kit's tokens, fonts and shell stylesheet load on a request that
	// opts in, and this route has no page to say so. Opting in here is what makes
	// `.mk-scope` mean anything on the host theme.
	add_filter( 'mankai_website_is_public_region_request', '__return_true', 99 );

	add_action( 'wp_enqueue_scripts', 'mankai_fb_booking_services_enqueue' );
}

/**
 * The services page: theme header, CRM content, theme footer.
 *
 * @return void
 */
function mankai_fb_render_booking_services_page() {
	mankai_fb_booking_route_prepare_services_request();

	mankai_website_chrome_open();

	$scope = function_exists( 'mankai_website_scope_class_list' ) ? trim( (string) mankai_website_scope_class_list() ) : 'mk-scope';
	if ( '' === $scope ) {
		$scope = 'mk-scope';
	}

	echo '<div class="' . esc_attr( $scope . ' mk-main mk-services' ) . '"><div class="mk-main__content">';
	echo mankai_fb_render_booking_services(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup built and escaped by the services renderers.
	echo '</div></div>';
	// Straight after the container, so it measures the host's real background
	// before the browser paints a single card.
	mankai_fb_print_booking_services_scheme_script();

	mankai_website_chrome_close();
}

/*
 * Priority 9 is load-bearing, not a style choice: src/integrations/stripe.php
 * handles the booking return at 8 and the checkout cancel at 7, so a completed
 * payment is recorded before this takes over rendering, and WordPress's own
 * template_include / redirect_canonical machinery runs at 10+.
 */
add_action( 'template_redirect', 'mankai_fb_handle_booking_route', 9 );

/**
 * Serve the booking app on the canonical slug; 301 the legacy ones onto it.
 *
 * @return void
 */
function mankai_fb_handle_booking_route() {
	if ( is_admin() || wp_doing_ajax() || is_feed() || is_preview() || is_embed() || is_trackback() ) {
		return;
	}

	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return;
	}

	$match = mankai_fb_booking_route_match();
	if ( '' === $match ) {
		return;
	}

	if ( 'alias' === $match ) {
		$alias = mankai_fb_booking_route_matched_alias();
		// A studio page really living on /booking/ keeps the path; only an
		// otherwise-dead legacy slug is forwarded.
		if ( '' === $alias || get_page_by_path( $alias ) instanceof WP_Post ) {
			return;
		}
		wp_safe_redirect( mankai_fb_booking_route_alias_redirect_url(), 301 );
		exit;
	}

	/*
	 * No $GLOBALS['mankai_portal_takeover_route_key'] here, deliberately. Setting it
	 * drags the whole account-portal asset chain in through
	 * mankai_portal_should_enqueue_frontend_assets(), and separately makes
	 * mankai_conv_widget_should_render() suppress the studio's chat widget - which is
	 * what the FAQ drawer's "message the studio" action opens.
	 */

	if ( function_exists( 'mankai_portal_lazy_require' ) ) {
		// booking-resolve.php loads with it (required at the top of that file).
		mankai_portal_lazy_require( 'portal/booking-form.php' );
	}

	// Decided before anything is sent: the services page is a cacheable public
	// page inside the theme's chrome, the wizard is a no-store full-screen app.
	$mankai_fb_booking_mode = mankai_fb_booking_route_decide();
	$mankai_fb_booking_args = array();

	if ( mankai_fb_booking_route_is_services_branch( $mankai_fb_booking_mode ) ) {
		mankai_fb_render_booking_services_page();
		exit;
	}

	if ( function_exists( 'mankai_fb_booking_page_nocache' ) ) {
		mankai_fb_booking_page_nocache();
	}

	// Nothing was queried, so body_class() and status_header() would otherwise
	// treat the route as a 404.
	global $wp_query;
	if ( $wp_query instanceof WP_Query ) {
		$wp_query->is_404 = false;
	}
	status_header( 200 );

	if ( current_user_can( 'manage_options' ) ) {
		show_admin_bar( false );
		remove_action( 'wp_head', '_admin_bar_bump_cb' );
	}

	add_action( 'wp_enqueue_scripts', 'mankai_fb_booking_route_enqueue' );

	include __DIR__ . DIRECTORY_SEPARATOR . 'booking-app-template.php';
	exit;
}
