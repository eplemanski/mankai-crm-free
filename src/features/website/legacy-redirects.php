<?php
/**
 * 301s for the retired session group and portfolio public URLs (D14).
 *
 * Any-theme mode only. The CRM no longer renders `mankai_session` or
 * `mankai_portfolio` singles, their archives, or `mankai_session_type` term
 * pages, so the old URLs would answer 404 on sites that once published them.
 * Session groups send visitors to the booking surface they actually wanted;
 * everything else goes home.
 *
 * Legacy theme mode (the companion Photography Theme) never redirects: the
 * theme still owns those templates. D15 adds a second stand-down: while builder
 * exposure is on, the types are public again and the studio's page builder owns
 * those templates, so the URLs must answer rather than move.
 *
 * KEEP FOR TWO RELEASES. Once no install links to the old paths (Phase D of
 * docs/implementation/services-page-sunset/PLAN.md), delete this file and its
 * entry in src/bootstrap.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalise a request path to a bare `a/b` form: no host, query, or slashes.
 *
 * @param string $path Raw path or full URL.
 * @return string
 */
function mankai_website_legacy_redirect_normalise_path( $path ) {
	$path = (string) $path;
	if ( false !== strpos( $path, '://' ) ) {
		$parsed = function_exists( 'wp_parse_url' )
			? wp_parse_url( $path, PHP_URL_PATH )
			: parse_url( $path, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- test context without WP.
		$path   = is_string( $parsed ) ? $parsed : '';
	}
	$hash = strpos( $path, '#' );
	if ( false !== $hash ) {
		$path = substr( $path, 0, $hash );
	}
	$query = strpos( $path, '?' );
	if ( false !== $query ) {
		$path = substr( $path, 0, $query );
	}
	$path = rawurldecode( $path );

	// A site installed in a subdirectory carries that prefix on every request.
	$base = '';
	if ( function_exists( 'wp_parse_url' ) && function_exists( 'home_url' ) ) {
		$parsed = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$base   = is_string( $parsed ) ? trim( $parsed, '/' ) : '';
	}
	$path = trim( $path, '/' );
	if ( '' !== $base && ( $path === $base || 0 === strpos( $path, $base . '/' ) ) ) {
		$path = trim( substr( $path, strlen( $base ) ), '/' );
	}
	return $path;
}

/**
 * Booking URL for a retired session group post.
 *
 * The first `_mankai_st_packages` row names the session type the session group sold, so
 * `/book/?form=<key>` lands on that wizard. Session groups that never had packages
 * fall back to the bare services page.
 *
 * @param int $post_id Session group post ID.
 * @return string
 */
function mankai_website_legacy_redirect_booking_url( $post_id ) {
	$base = function_exists( 'mankai_fb_get_booking_page_permalink' )
		? trim( (string) mankai_fb_get_booking_page_permalink() )
		: '';
	if ( '' === $base ) {
		$base = function_exists( 'home_url' ) ? (string) home_url( '/book/' ) : '/book/';
	}

	$post_id = function_exists( 'absint' ) ? absint( $post_id ) : abs( (int) $post_id );
	if ( $post_id < 1 || ! function_exists( 'mankai_website_session_get_st_package_rows' ) ) {
		return $base;
	}
	$rows = mankai_website_session_get_st_package_rows( $post_id );
	if ( ! is_array( $rows ) ) {
		return $base;
	}
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$key = isset( $row['session_type_key'] ) ? (string) $row['session_type_key'] : '';
		$key = function_exists( 'sanitize_key' ) ? sanitize_key( $key ) : strtolower( $key );
		if ( '' === $key ) {
			continue;
		}
		return function_exists( 'add_query_arg' )
			? (string) add_query_arg( 'form', $key, $base )
			: $base . ( false === strpos( $base, '?' ) ? '?' : '&' ) . 'form=' . rawurlencode( $key );
	}
	return $base;
}

/**
 * Where a retired session group/portfolio path should send a visitor.
 *
 * Pure: takes a path, returns an absolute URL or '' when nothing matches. The
 * request handler below is the only caller in production; tests drive it
 * directly.
 *
 * @param string $path Request path (query string tolerated and ignored).
 * @return string Absolute redirect target, or '' for "no redirect".
 */
function mankai_website_legacy_redirect_target( string $path ): string {
	// Legacy theme mode first, then D15 builder exposure: in either state these
	// URLs are live and somebody else renders them, so nothing may 301.
	$legacy  = function_exists( 'mankai_website_legacy_theme_mode' ) && mankai_website_legacy_theme_mode();
	$exposed = function_exists( 'mankai_website_builder_exposure_enabled' ) && mankai_website_builder_exposure_enabled();
	if ( $legacy || $exposed ) {
		return '';
	}

	$path = mankai_website_legacy_redirect_normalise_path( $path );
	if ( '' === $path ) {
		return '';
	}

	$home = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '/';

	$session   = function_exists( 'mankai_website_marketing_rewrite_slug' )
		? (string) mankai_website_marketing_rewrite_slug( 'session', 'mk-session' )
		: 'session';
	$portfolio = function_exists( 'mankai_website_marketing_rewrite_slug' )
		? (string) mankai_website_marketing_rewrite_slug( 'gallery', 'mk-gallery' )
		: 'gallery';
	$term      = function_exists( 'mankai_website_marketing_rewrite_slug' )
		? (string) mankai_website_marketing_rewrite_slug( 'session-type', 'mk-session-type' )
		: 'session-type';

	$segments = explode( '/', $path );
	$root     = (string) array_shift( $segments );
	$rest     = implode( '/', $segments );

	// Old session group archive and old portfolio archive: nothing replaces them.
	if ( '' === $rest ) {
		if ( $root === $session || $root === $portfolio || $root === $term ) {
			return $home;
		}
		return '';
	}

	// `/session-type/<term>/` and any nested term path.
	if ( $root === $term ) {
		return $home;
	}

	// Single URLs are one segment deep. Anything deeper was never ours.
	if ( false !== strpos( $rest, '/' ) ) {
		return '';
	}

	if ( $root === $portfolio ) {
		return mankai_website_legacy_redirect_post_exists( $rest, 'mankai_portfolio' ) ? $home : '';
	}

	if ( $root === $session ) {
		$post_id = mankai_website_legacy_redirect_post_id( $rest, 'mankai_session' );
		if ( $post_id < 1 ) {
			return '';
		}
		return mankai_website_legacy_redirect_booking_url( $post_id );
	}

	return '';
}

/**
 * Look up a retired post by slug. Non-public types are still findable by path.
 *
 * @param string $name Post name (slug).
 * @param string $type Post type.
 * @return int Post ID or 0.
 */
function mankai_website_legacy_redirect_post_id( $name, $type ) {
	$name = (string) $name;
	if ( '' === $name || ! function_exists( 'get_page_by_path' ) ) {
		return 0;
	}
	$output = defined( 'OBJECT' ) ? OBJECT : 'OBJECT';
	$post   = get_page_by_path( $name, $output, (string) $type );
	return ( is_object( $post ) && isset( $post->ID ) ) ? (int) $post->ID : 0;
}

/**
 * Whether a retired post exists at this slug.
 *
 * @param string $name Post name (slug).
 * @param string $type Post type.
 * @return bool
 */
function mankai_website_legacy_redirect_post_exists( $name, $type ) {
	return mankai_website_legacy_redirect_post_id( $name, $type ) > 0;
}

/**
 * `template_redirect` handler: 301 the retired paths, leave everything else.
 *
 * Priority 1 so the redirect happens before any template work.
 *
 * @return void
 */
function mankai_website_legacy_redirect_request() {
	if ( function_exists( 'is_admin' ) && is_admin() ) {
		return;
	}
	if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
		return;
	}
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return;
	}
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- path only, parsed below.
	if ( '' === $uri ) {
		return;
	}
	$target = mankai_website_legacy_redirect_target( $uri );
	if ( '' === $target ) {
		return;
	}
	if ( function_exists( 'wp_safe_redirect' ) ) {
		wp_safe_redirect( $target, 301 );
		exit;
	}
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'template_redirect', 'mankai_website_legacy_redirect_request', 1 );
}
