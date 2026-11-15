<?php
/**
 * Where staff land after signing in.
 *
 * Anyone who can run the CRM (manage_options, the check the staff shell uses) lands in the staff CRM, on a
 * phone and on a desktop. That includes a sign-in that started in the client portal or the installed client
 * app: a signed-out visitor at /account/ is sent to the sign-in screen with that page as the destination, and
 * a client wants it back after signing in. The studio owner, who also has client records of their own, was
 * dropped into the client side instead of the CRM.
 *
 * Kept as they were: a destination that names a specific staff screen (the CRM on a route, the staff phone
 * app's start address, any other wp-admin page) and a public page of the site. A signed-in staff member who
 * opens the client portal on purpose never goes through sign-in, so previewing it is unchanged. Clients are
 * sent to their portal by mankai_portal_login_redirect_to_portal() (domain.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'login_redirect', 'mankai_portal_login_redirect_staff_to_crm', 11, 3 );
/**
 * Staff land in the CRM after signing in, unless they asked for a specific staff screen or a public page.
 *
 * Runs after the client redirect (10) and the leftover staff front-path mapping (9), so it sees the
 * destination they settled on.
 *
 * @param string           $redirect_to           Destination so far.
 * @param string           $requested_redirect_to Destination the sign-in asked for.
 * @param WP_User|WP_Error $user                  Authenticating user.
 * @return string
 */
function mankai_portal_login_redirect_staff_to_crm( $redirect_to, $requested_redirect_to, $user ) {
	unset( $requested_redirect_to );
	if ( ! ( $user instanceof WP_User ) || ! user_can( $user, 'manage_options' ) ) {
		return $redirect_to;
	}
	if ( ! mankai_portal_login_staff_target_goes_to_crm( (string) $redirect_to, home_url( '/' ), admin_url(), mankai_portal_login_portal_slugs() ) ) {
		return $redirect_to;
	}
	return function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url() : admin_url( 'admin.php?page=mankai' );
}

/**
 * The paths the client portal lives under: its base slug, and the original /account/ that keeps resolving
 * to the portal home after the slug is changed (old bookmarks and installed client apps start there).
 *
 * @return string[] Lowercase, without slashes.
 */
function mankai_portal_login_portal_slugs() {
	$found = array( defined( 'MANKAI_PORTAL_PATH_DASHBOARD' ) ? (string) MANKAI_PORTAL_PATH_DASHBOARD : 'account' );
	if ( function_exists( 'mankai_portal_get_portal_base_slug' ) ) {
		$found[] = (string) mankai_portal_get_portal_base_slug();
	}
	$slugs = array();
	foreach ( $found as $slug ) {
		$slug = strtolower( trim( $slug, '/' ) );
		if ( '' !== $slug ) {
			$slugs[] = $slug;
		}
	}
	return array_values( array_unique( $slugs ) );
}

/**
 * Whether a staff member's sign-in ends in the CRM instead of at the destination it carried.
 *
 * Yes for no destination, the plain WordPress dashboard, any page of the client portal, and an address that is
 * not on this site or that cannot be read safely (WordPress would refuse most of those anyway). No for a
 * specific wp-admin screen and for the site's public pages.
 *
 * @param string   $target       Destination so far: absolute, or a path.
 * @param string   $home         home_url( '/' ).
 * @param string   $admin        admin_url().
 * @param string[] $portal_slugs Paths the client portal lives under, lowercase.
 * @return bool
 */
function mankai_portal_login_staff_target_goes_to_crm( $target, $home, $admin, array $portal_slugs ) {
	$target = trim( (string) $target );
	if ( '' === $target || false !== strpos( $target, '\\' ) ) {
		return true;
	}
	$parts = wp_parse_url( $target );
	if ( ! is_array( $parts ) || ! mankai_portal_login_target_is_on_site( $parts, $home, $admin ) ) {
		return true;
	}
	$path       = trim( rawurldecode( isset( $parts['path'] ) ? (string) $parts['path'] : '' ), '/' );
	$admin_path = trim( (string) wp_parse_url( $admin, PHP_URL_PATH ), '/' );
	if ( '' !== $admin_path && ( $path === $admin_path || 0 === strpos( $path, $admin_path . '/' ) ) ) {
		// A wp-admin screen. Only the plain dashboard, which is what a sign-in with no destination gets, is not a choice.
		$has_query = isset( $parts['query'] ) && '' !== $parts['query'];
		return ! $has_query && in_array( $path, array( $admin_path, $admin_path . '/index.php' ), true );
	}
	return mankai_portal_login_path_is_portal( $path, (string) wp_parse_url( $home, PHP_URL_PATH ), $portal_slugs );
}

/**
 * Whether a parsed destination is an address on this site: a path with no scheme or host, or the site's own host.
 *
 * @param array<string,mixed> $parts Parsed destination.
 * @param string              $home  home_url( '/' ).
 * @param string              $admin admin_url().
 * @return bool
 */
function mankai_portal_login_target_is_on_site( array $parts, $home, $admin ) {
	if ( ! isset( $parts['host'] ) || '' === (string) $parts['host'] ) {
		return ! isset( $parts['scheme'] );
	}
	$ours = array( strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) ), strtolower( (string) wp_parse_url( $admin, PHP_URL_HOST ) ) );
	return in_array( strtolower( (string) $parts['host'] ), $ours, true );
}

/**
 * Whether a path on this site is the client portal or one of its pages.
 *
 * Read the way the portal reads its own requests (mankai_portal_get_request_path_variants()): the home path is
 * taken off first, and an index.php/ or two-letter language prefix does not hide the portal.
 *
 * @param string   $path         Path without slashes at either end.
 * @param string   $home_path    Path of home_url( '/' ).
 * @param string[] $portal_slugs Paths the client portal lives under, lowercase.
 * @return bool
 */
function mankai_portal_login_path_is_portal( $path, $home_path, array $portal_slugs ) {
	$home_path = trim( $home_path, '/' );
	if ( '' !== $home_path && 0 === strpos( $path . '/', $home_path . '/' ) ) {
		$path = trim( (string) substr( $path, strlen( $home_path ) ), '/' );
	}
	if ( '' === $path ) {
		return false;
	}
	$variants = function_exists( 'mankai_portal_get_request_path_variants' ) ? mankai_portal_get_request_path_variants( $path ) : array( strtolower( $path ) );
	foreach ( $variants as $variant ) {
		foreach ( $portal_slugs as $slug ) {
			if ( $variant === $slug || 0 === strpos( $variant, $slug . '/' ) ) {
				return true;
			}
		}
	}
	return false;
}
