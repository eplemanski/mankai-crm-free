<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . DIRECTORY_SEPARATOR . 'assets-enqueue.php';

if ( ! function_exists( 'mankai_portal_get_asset_version' ) ) {
	/**
	 * Returns a cache-busting version for a plugin asset.
	 *
	 * @param string $relative_path    Path relative to the plugin directory.
	 * @param string $fallback_version Base version the file hash is appended to. Defaults to MANKAI_PORTAL_VERSION, or 1.0.0 when that is not defined.
	 * @return string Base version followed by a 12-character hash of the file; the modified time when hashing fails; the base version alone when the path is empty, the file is missing or the modified time cannot be read.
	 */
	function mankai_portal_get_asset_version( $relative_path, $fallback_version = '' ) {
		$relative_path = ltrim( str_replace( '\\', '/', (string) $relative_path ), '/' );
		$base_version  = '' !== (string) $fallback_version ? (string) $fallback_version : ( defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '1.0.0' );

		if ( '' === $relative_path ) {
			return $base_version;
		}

		$asset_path = trailingslashit( MANKAI_PORTAL_DIR ) . str_replace( '/', DIRECTORY_SEPARATOR, $relative_path );
		if ( ! file_exists( $asset_path ) ) {
			return $base_version;
		}

		$hash = @md5_file( $asset_path );
		if ( is_string( $hash ) && '' !== $hash ) {
			return $base_version . '.' . substr( strtolower( $hash ), 0, 12 );
		}

		$mtime = @filemtime( $asset_path );
		if ( ! $mtime ) {
			return $base_version;
		}

		return $base_version . '.' . (string) absint( $mtime );
	}
}

if ( ! function_exists( 'mankai_portal_get_build_fingerprint' ) ) {
	/**
	 * Builds release, version, and asset hashes for the portal build.
	 *
	 * @return array Release label, version, CSS version, CSS pack hash, and JS version.
	 */
	function mankai_portal_get_build_fingerprint() {
		$version = defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '';
		$release = defined( 'MANKAI_PORTAL_RELEASE_LABEL' ) ? (string) MANKAI_PORTAL_RELEASE_LABEL : '';

		$pack    = '';
		$css_dir = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/css';
		if ( is_dir( $css_dir ) ) {
			$files = glob( $css_dir . '/portal*.css' );
			if ( is_array( $files ) ) {
				sort( $files );
				foreach ( $files as $file ) {
					$hash  = @md5_file( $file );
					$pack .= is_string( $hash ) ? $hash : '';
				}
			}
		}

		return array(
			'release' => $release,
			'version' => $version,
			'css'     => mankai_portal_get_asset_version( 'assets/css/portal.css', $version ),
			'pack'    => '' !== $pack ? substr( md5( $pack ), 0, 12 ) : '',
			'js'      => mankai_portal_get_asset_version( 'assets/js/portal.js', $version ),
		);
	}
}

if ( ! function_exists( 'mankai_portal_page_contains_portal_shortcode' ) ) {
	/**
	 * Checks whether a page contains a client portal shortcode.
	 *
	 * @param mixed $post Page object, page ID, or null.
	 * @return bool True when the page content or Elementor data contains a portal shortcode.
	 */
	function mankai_portal_page_contains_portal_shortcode( $post = null ) {
		if ( is_numeric( $post ) ) {
			$post = get_post( absint( $post ) );
		}

		if ( ! ( $post instanceof WP_Post ) || 'page' !== $post->post_type ) {
			return false;
		}

		$content = (string) $post->post_content;

		$tags = array(
			'mankai_dashboard',
			'mankai_all_updates',
			'mankai_bill_pay',
			'mankai_all_transactions',
			'mankai_appointments_page',
			'mankai_sessions_list',
			'mankai_settings_page',
			'mankai_support_page',
			'mankai_portal_router',
			'mankai_route_router',
			'mankai_portal_route_router',
		);

		if ( '' !== $content ) {
			foreach ( mankai_portal_shortcode_tag_list( $tags ) as $tag ) { // An older site's pages hold the old tags.
				if ( function_exists( 'has_shortcode' ) && has_shortcode( $content, $tag ) ) {
					return true;
				}
				if ( mankai_portal_text_has_shortcode_call( $content, $tag ) ) {
					return true;
				}
			}
		}

		/*
		 * Audit A2-10. This used to be `stripos( $elementor_data, $tag )` - the
		 * BARE tag name anywhere in the serialised JSON. An image filename, a CSS
		 * class, a text widget or a settings key containing the literal
		 * "mankai_dashboard" was enough to trigger a full portal takeover and strip
		 * the host theme's stylesheets. Elementor stores a shortcode widget's
		 * value in bracket form, so requiring the bracket-plus-delimiter shape
		 * matches every real use and none of those.
		 */
		$elementor_data = get_post_meta( absint( $post->ID ), '_elementor_data', true );
		if ( is_string( $elementor_data ) && '' !== $elementor_data ) {
			foreach ( $tags as $tag ) {
				if ( mankai_portal_text_has_shortcode_call( $elementor_data, $tag ) ) {
					return true;
				}
			}
		}

		return false;
	}
}

if ( ! function_exists( 'mankai_portal_should_enqueue_frontend_assets' ) ) {
	/**
	 * Checks whether the current front request should load portal assets.
	 *
	 * @return bool True for a template takeover, a managed route, or a page with a portal shortcode.
	 */
	function mankai_portal_should_enqueue_frontend_assets() {
		if ( is_admin() ) {
			return false;
		}

		if ( function_exists( 'mankai_portal_is_template_takeover_request' ) && mankai_portal_is_template_takeover_request() ) {
			return true;
		}

		if ( function_exists( 'mankai_portal_get_current_managed_route_context' ) ) {
			$context = mankai_portal_get_current_managed_route_context();
			if ( '' !== sanitize_key( (string) ( $context['route_key'] ?? '' ) ) ) {
				return true;
			}
		}

		if ( is_page() ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post && mankai_portal_page_contains_portal_shortcode( $post ) ) {
				return true;
			}
		}

		return false;
	}
}
add_action( 'wp_head', 'mankai_portal_ensure_viewport_meta', 1 );
/**
 * Prints a viewport meta tag when portal assets load.
 *
 * @return void
 */
function mankai_portal_ensure_viewport_meta() {
	if ( ! mankai_portal_should_enqueue_frontend_assets() ) {
		return;
	}
	echo '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />' . "\n";
}

add_action( 'wp_head', 'mankai_portal_dialog_fallback_inline', 2 );
/**
 * Prints the dialog fallback script on portal front requests.
 *
 * @return void
 */
function mankai_portal_dialog_fallback_inline() {
	/*
	 * Audit A2-02. This was unguarded, so the inline script printed into wp_head
	 * on EVERY public request - blog index, single posts, search, archives, 404 -
	 * landing as the first script in the document, ahead of the theme's own
	 * stylesheets, and installing document-level click and submit listeners on
	 * pages this plugin is not allowed to touch. Its sibling
	 * mankai_portal_ensure_viewport_meta (priority 1, just above) already gates on
	 * this exact predicate; this one simply never got the same treatment.
	 *
	 * The gate is safe for the fallback's actual job: every emitter of
	 * data-cp-confirm is a staff or portal surface (leads,
	 * doc-templates, email-customizer, form-builder, galleries, payment-records,
	 * workflows, the mobile partials, settings), and wp-admin is served
	 * separately by mankai_portal_dialog_fallback_inline_admin on admin_head.
	 */
	if ( function_exists( 'mankai_portal_should_enqueue_frontend_assets' ) && ! mankai_portal_should_enqueue_frontend_assets() ) {
		return;
	}
	mankai_portal_print_script_file( 'mankai-portal-dialog-fallback', 'assets/js/portal-dialog-fallback.js', array( 'mankaiDialogFallbackLabels' => mankai_portal_dialog_fallback_labels() ) );
}

/**
 * The words of the dialog fallback script, translated.
 *
 * @return array<string, string>
 */
function mankai_portal_dialog_fallback_labels() {
	return array(
		'continueQuestion' => __( 'Continue?', 'mankai-crm' ),
		'copyThisLink'     => __( 'Copy this link:', 'mankai-crm' ),
	);
}

/**
 * Returns the dialog fallback script markup.
 *
 * @return string Script tag HTML from the dialog fallback file.
 */
function mankai_portal_dialog_fallback_script_tag() {
	ob_start();
	mankai_portal_print_script_file( 'mankai-portal-dialog-fallback', 'assets/js/portal-dialog-fallback.js', array( 'mankaiDialogFallbackLabels' => mankai_portal_dialog_fallback_labels() ) );
	return (string) ob_get_clean();
}

add_action( 'wp_enqueue_scripts', 'mankai_portal_strip_theme_assets', 9999 );

/**
 * True when the plugin draws this whole front-end page itself: a client portal route or a plugin-owned record page.
 *
 * Only then are the theme's and other plugins' front-end styles and scripts dropped (see
 * {@see mankai_portal_strip_theme_assets()}). A studio page that merely carries a portal shortcode inside the theme's
 * own template keeps everything it queued, and so does every other front-end page of the site.
 *
 * @return bool
 */
function mankai_portal_front_page_is_plugin_owned() {
	if ( function_exists( 'mankai_portal_is_template_takeover_request' ) && mankai_portal_is_template_takeover_request() ) {
		return true;
	}
	if ( function_exists( 'mankai_portal_get_current_managed_route_context' ) ) {
		$context = mankai_portal_get_current_managed_route_context();
		return '' !== sanitize_key( (string) ( $context['route_key'] ?? '' ) );
	}
	return false;
}

/**
 * Dequeues styles and scripts that are not part of the portal, on the plugin's own client pages only.
 *
 * WHY: the client portal is a self-contained app (its own header, cards, dialogs and CSS variables). Theme and
 * third-party stylesheets and scripts written for the theme's chrome restyle or collide with it, so they are not
 * printed on those pages. Nothing is deregistered: it is a dequeue on that one request.
 *
 * SCOPE: pages the plugin renders itself ({@see mankai_portal_front_page_is_plugin_owned()}). Never wp-admin, never the
 * rest of the site's front end.
 *
 * OPT-OUT: `mankai_portal_strip_theme_assets` (bool, default true on those pages) switches it off, and
 * `mankai_portal_keep_frontend_asset` (bool, handle, 'style'|'script') keeps one handle.
 *
 * @return void
 */
function mankai_portal_strip_theme_assets() {
	// Leftover front staff HTML no longer paints CRM (301 only). The CLIENT
	// portal stripper below keeps only portal.css + dashicons. If isolate_assets
	// is set, skip so a staff document cannot lose its admin CSS bundle.
	if ( ! empty( $GLOBALS['mankai_admin_portal_isolate_assets'] ) ) {
		return;
	}
	if ( ! mankai_portal_should_enqueue_frontend_assets() || ! mankai_portal_front_page_is_plugin_owned() ) {
		return;
	}

	/**
	 * Filters whether the theme's and other plugins' front-end assets are dequeued on a client portal page.
	 *
	 * @param bool $strip Default true.
	 */
	if ( ! apply_filters( 'mankai_portal_strip_theme_assets', true ) ) {
		return;
	}

	// 'wp-emoji-styles' is WordPress's own rule that keeps an emoji image at text size; without it the emoji script's img.emoji swaps render at full image size.
	$keep_styles = array(
		'dashicons',
		'admin-bar',
		'wp-emoji-styles',
	);

	$keep_style_prefixes = array(
		'wp-block-library',
		'mankai-portal-',
		'mankai-popups-',
		'mankai-wp-',
		'mankai-conv-',
		'mankai-person-',
		'mankai-google-font-',
	);

	global $wp_styles;
	if ( $wp_styles instanceof WP_Styles ) {
		foreach ( array_keys( $wp_styles->registered ) as $handle ) {
			if ( in_array( $handle, $keep_styles, true ) ) {
				continue;
			}
			$keep = false;
			foreach ( $keep_style_prefixes as $prefix ) {
				if ( 0 === strpos( $handle, $prefix ) ) {
					$keep = true;
					break;
				}
			}
			if ( ! apply_filters( 'mankai_portal_keep_frontend_asset', $keep, $handle, 'style' ) ) {
				wp_dequeue_style( $handle );
			}
		}
	}

	$keep_scripts = array(
		'jquery',
		'jquery-core',
		'jquery-migrate',
		'admin-bar',
		'wp-hooks',
	);

	$keep_script_prefixes = array(
		'jet-plugins',
		'mankai-portal-',
		'mankai-conv-',
		'mankai-conversation-',
		'mankai-nav-',
	);

	global $wp_scripts;
	if ( $wp_scripts instanceof WP_Scripts ) {
		foreach ( array_keys( $wp_scripts->registered ) as $handle ) {
			if ( in_array( $handle, $keep_scripts, true ) ) {
				continue;
			}
			$keep = false;
			foreach ( $keep_script_prefixes as $prefix ) {
				if ( 0 === strpos( $handle, $prefix ) ) {
					$keep = true;
					break;
				}
			}
			if ( ! apply_filters( 'mankai_portal_keep_frontend_asset', $keep, $handle, 'script' ) ) {
				wp_dequeue_script( $handle );
			}
		}
	}
}

add_action( 'wp_enqueue_scripts', 'mankai_portal_enqueue_assets', 999 );
/**
 * Enqueues portal styles and scripts on the front.
 *
 * @return void
 */
function mankai_portal_enqueue_assets() {
	if ( ! mankai_portal_should_enqueue_frontend_assets() ) {
		return;
	}
	$style_handle = 'mankai-portal-frontend-style';
	mankai_portal_enqueue_frontend_style( $style_handle );
	mankai_portal_enqueue_home_pwa_assets( $style_handle );
	mankai_portal_enqueue_record_page_styles( $style_handle );
	mankai_portal_enqueue_account_page_styles( $style_handle );
	mankai_portal_enqueue_dialog_toast_assets( $style_handle );
	mankai_portal_enqueue_frontend_script();

	if ( function_exists( 'mankai_portal_enqueue_nav_back_script' ) ) {
		mankai_portal_enqueue_nav_back_script();
	}
}

add_action( 'wp_enqueue_scripts', 'mankai_portal_enqueue_lock_css', 10001 );
/**
 * Enqueues the portal lock stylesheet after the other portal styles.
 *
 * Runs after the theme stripper at priority 10001, so the lock sheet is the last portal stylesheet and cannot be dropped from the keep list.
 *
 * @return void
 */
function mankai_portal_enqueue_lock_css() {
	if ( ! function_exists( 'mankai_portal_should_enqueue_frontend_assets' ) || ! mankai_portal_should_enqueue_frontend_assets() ) {
		return;
	}

	$rel  = 'assets/css/portal-lock.css';
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
	if ( ! file_exists( $path ) ) {
		return;
	}

	$deps = array( 'mankai-portal-frontend-style' );
	if ( function_exists( 'wp_style_is' ) ) {
		if ( wp_style_is( 'mankai-portal-home', 'registered' ) || wp_style_is( 'mankai-portal-home', 'enqueued' ) ) {
			$deps[] = 'mankai-portal-home';
		}
		if ( wp_style_is( 'mankai-portal-pwa', 'registered' ) || wp_style_is( 'mankai-portal-pwa', 'enqueued' ) ) {
			$deps[] = 'mankai-portal-pwa';
		}
	}

	wp_enqueue_style(
		'mankai-portal-lock',
		trailingslashit( MANKAI_PORTAL_URL ) . $rel,
		$deps,
		mankai_portal_get_asset_version( $rel, defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '' )
	);
}

add_filter( 'language_attributes', 'mankai_portal_html_language_attributes' );
/**
 * Adds the portal class to the html language attributes.
 *
 * @param string $output Existing language attributes.
 * @return string Attributes with the portal class when portal assets load.
 */
function mankai_portal_html_language_attributes( $output ) {
	if ( ! function_exists( 'mankai_portal_should_enqueue_frontend_assets' ) || ! mankai_portal_should_enqueue_frontend_assets() ) {
		return $output;
	}

	$output = (string) $output;
	if ( false !== strpos( $output, 'cp-portal-html' ) ) {
		return $output;
	}

	if ( preg_match( '/\bclass=([\'"])([^\'"]*)\1/', $output, $m ) ) {
		$merged = trim( $m[2] . ' cp-portal-html' );
		return (string) preg_replace( '/\bclass=([\'"])([^\'"]*)\1/', 'class=' . $m[1] . $merged . $m[1], $output, 1 );
	}

	return trim( $output ) . ' class="cp-portal-html"';
}

add_filter( 'body_class', 'mankai_portal_body_classes' );
/**
 * Adds portal body classes for the current front request.
 *
 * @param array $classes Existing body classes.
 * @return array Classes plus account settings, managed route, and PWA classes when they apply.
 */
function mankai_portal_body_classes( $classes ) {
	if ( mankai_portal_is_account_settings_request() ) {
		$classes[] = 'cp-portal-forms';
	}

	if ( function_exists( 'mankai_portal_should_enqueue_frontend_assets' ) && mankai_portal_should_enqueue_frontend_assets() ) {
		$classes[] = 'cp-portal-managed-route';
		$route_key = '';
		if ( function_exists( 'mankai_portal_get_current_managed_route_context' ) ) {
			$context   = mankai_portal_get_current_managed_route_context();
			$route_key = sanitize_key( (string) ( $context['route_key'] ?? '' ) );
		}
		if ( '' !== $route_key ) {
			$classes[] = 'cp-portal-managed-route--' . sanitize_html_class( $route_key );
		}
		if ( function_exists( 'mankai_portal_pwa_is_surface' ) && mankai_portal_pwa_is_surface() ) {
			$classes[] = function_exists( 'mankai_portal_pwa_surface_class' )
				? mankai_portal_pwa_surface_class()
				: 'cp-portal--pwa-surface';
		}
	}

	return $classes;
}

/**
 * Checks whether the request path is the account settings page.
 *
 * @return bool True when the path is the portal settings route.
 */
function mankai_portal_is_account_settings_request() {
	if ( is_admin() ) {
		return false;
	}

	$uri = mankai_request_server_uri();
	if ( '' === $uri ) {
		return false;
	}

	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	$path = trim( $path, '/' );
	if ( '' === $path ) {
		return false;
	}

	$base_slug = function_exists( 'mankai_portal_get_portal_base_slug' ) ? mankai_portal_get_portal_base_slug() : mankai_portal_get_portal_base_slug_setting();
	$base_slug = sanitize_title( (string) $base_slug );
	if ( '' === $base_slug ) {
		$base_slug = 'account';
	}

	$settings_path = trim( $base_slug . '/settings', '/' );
	if ( $path === $settings_path ) {
		return true;
	}

	return (bool) preg_match( '#(?:^|/)account/settings/?$#i', $path );
}

/**
 * Returns the contents of the portal stylesheet.
 *
 * @return string File contents, or an empty string when the file cannot be read.
 */
function mankai_portal_get_css() {
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/css/portal.css';
	if ( file_exists( $path ) && is_readable( $path ) ) {
		return (string) file_get_contents( $path );
	}
	return '';
}

/**
 * Returns the contents of the portal script.
 *
 * @return string File contents, or an empty string when the file cannot be read.
 */
function mankai_portal_get_js() {
	$path = trailingslashit( MANKAI_PORTAL_DIR ) . 'assets/js/portal.js';
	if ( file_exists( $path ) && is_readable( $path ) ) {
		return (string) file_get_contents( $path );
	}
	return '';
}
