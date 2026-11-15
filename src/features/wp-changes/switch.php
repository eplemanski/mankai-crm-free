<?php
/**
 * The WordPress changes switch: whether Mankai changes how the rest of WordPress looks and behaves.
 *
 * One setting (Settings > General > WordPress admin, option mankai_portal_wp_changes) covers the ways the plugin
 * reaches beyond its own screens:
 *
 *  - Posts: the Posts menu is hidden, and the Posts, New Post and Categories screens open the CRM's
 *    Website > Blog (src/features/website/admin-redirects.php).
 *  - The way in: signing in and the plain WordPress Dashboard land in the CRM (the two hooks withdrawn
 *    below, which the login page module registers).
 *  - Mankai's logo in WordPress's own menu and admin bar (src/shell/admin-bar.php, the admin menu).
 *  - The Pages screen: the notice about the reserved staff and client addresses and the "Mankai CRM System"
 *    view of the system pages (src/shell/system-pages.php). Off, stock screens carry only the menu entry, the
 *    Plugins row and the one toolbar link.
 *  - Long dashes: an em or en dash in a post, a page or a title is rewritten to a hyphen (src/shared/formatting.php).
 *  - Who gets into wp-admin: with the switch on every account that is not an administrator is sent to the client
 *    portal and has no toolbar; with it off only clients are, and editors, authors and contributors use WordPress
 *    as they normally do (mankai_portal_wp_admin_is_closed_to() below).
 *  (Not here on purpose, security that stays on: the sign-in lockout and the lost-password form giving an
 *  unknown account the same "check your email" page as a real one, src/features/login-customizer/login-guard.php.)
 *
 * Not part of this switch: the "Powered by Mankai CRM" line on the studio's own login page. A credit on a public
 * page needs its own explicit choice, off on every site (Settings > General > "Powered by" credit, option
 * mankai_portal_login_credit, mankai_portal_login_credit_enabled() below).
 *
 * Off for a site that gets the plugin from now on, on for a site that already had it (the decision is made once,
 * src/core/install-defaults.php), so an update never changes a studio's WordPress.
 *
 * Not behind the switch, because the CRM needs them: its own screens and their leftover addresses (the
 * /mkportal staff address, the retired Sessions and offering URLs, the Sessions, Portfolio and Testimonials
 * editors), the client portal's sign-in landing and keeping clients out of wp-admin, the sign-in code screen,
 * the setup wizard, the sign-in lockout (five failed attempts in 15 minutes, a security measure), and the custom
 * login address, which the studio turns on itself under Settings > Login page.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_OPT_WP_CHANGES' ) ) {
	/** '1' when Mankai changes WordPress's own screens, '0' when it leaves them alone. */
	define( 'MANKAI_PORTAL_OPT_WP_CHANGES', 'mankai_portal_wp_changes' );
}

/**
 * Whether Mankai changes WordPress's own screens on this site.
 *
 * Before the one-time install decision has been stored this answers what the decision will be, so a request
 * that asks early reads the same value as the ones after it.
 *
 * @return bool
 */
function mankai_portal_wp_changes_enabled() {
	$stored = get_option( MANKAI_PORTAL_OPT_WP_CHANGES, false );
	$on     = false === $stored ? 'existing' === mankai_portal_install_kind() : '1' === (string) $stored;

	/**
	 * Filters whether Mankai changes WordPress's own screens (Posts, the way in, the Mankai logo).
	 *
	 * @param bool $on The stored setting.
	 */
	return (bool) apply_filters( 'mankai_portal_wp_changes_enabled', $on );
}

/**
 * Write the switch for a site's install kind: on for a site that had the plugin before, off for a new one.
 *
 * A site that already holds the setting keeps it: add_option() never replaces a stored value.
 *
 * @param bool $existing True when the plugin was installed on this site before.
 * @return void
 */
function mankai_portal_wp_changes_on_install_defaults( $existing ) {
	add_option( MANKAI_PORTAL_OPT_WP_CHANGES, $existing ? '1' : '0', '', true );
}
add_action( 'mankai_portal_install_defaults', 'mankai_portal_wp_changes_on_install_defaults' );

/**
 * Whether the studio's login page carries a "Powered by Mankai CRM" line.
 *
 * Its own choice, separate from the WordPress changes switch, and off on every site, a new one and one that
 * already used the plugin, until the studio ticks "Show 'Powered by Mankai CRM' on my login page". Only the
 * stored value '1' turns it on.
 *
 * @return bool
 */
function mankai_portal_login_credit_enabled() {
	return '1' === (string) get_option( 'mankai_portal_login_credit', '0' );
}

/**
 * Store the credit choice as off on a site that has none yet. add_option() never replaces a choice already made.
 *
 * @return void
 */
function mankai_portal_login_credit_on_install_defaults() {
	add_option( 'mankai_portal_login_credit', '0', '', true );
}
add_action( 'mankai_portal_install_defaults', 'mankai_portal_login_credit_on_install_defaults' );

/**
 * The role slugs that make an account a client of the studio.
 *
 * The CRM's own client directory list, which lives in a file only staff screens load; the sign-in page and the
 * front end read the same list here.
 *
 * @return string[]
 */
function mankai_portal_wp_changes_client_roles() {
	if ( function_exists( 'mankai_admin_portal_get_client_directory_roles' ) ) {
		return mankai_admin_portal_get_client_directory_roles();
	}
	$roles = apply_filters( 'mankai_portal_client_directory_roles', array( 'subscriber', 'customer', 'client' ) );
	return array_values( array_filter( array_map( 'sanitize_key', (array) $roles ) ) );
}

/**
 * Whether an account is a client: it is not an administrator and every role it holds is a client role.
 *
 * An editor who also has a client record is not a client here; the account is staff first.
 *
 * @param WP_User|mixed $user The account.
 * @return bool
 */
function mankai_portal_user_is_client_account( $user ) {
	if ( ! ( $user instanceof WP_User ) || ! $user->exists() || user_can( $user, 'manage_options' ) ) {
		return false;
	}
	$roles = array_values( (array) $user->roles );
	return array() !== $roles && array() === array_diff( $roles, mankai_portal_wp_changes_client_roles() );
}

/**
 * Whether wp-admin, the toolbar and the sign-in landing are closed to an account: sent to the client portal.
 *
 * Administrators are never closed out. With the switch on every other account is, as before. With it off
 * only clients are; the Mankai client portal does not work through wp-admin, so that part is the CRM's own
 * behaviour, not a change to WordPress.
 *
 * @param WP_User|null $user The account; the signed-in user when omitted.
 * @return bool
 */
function mankai_portal_wp_admin_is_closed_to( $user = null ) {
	$user = null === $user ? wp_get_current_user() : $user;
	if ( $user instanceof WP_User && user_can( $user, 'manage_options' ) ) {
		return false;
	}
	return mankai_portal_wp_changes_enabled() || mankai_portal_user_is_client_account( $user );
}

/**
 * With the switch off, take the sign-in and Dashboard redirects out.
 *
 * Both are registered by the login page module (src/features/login-customizer/), which stays as it is for
 * now; they are withdrawn here, before either can run (init fires before admin_init and before a sign-in).
 * Once that module is free to edit, each should check mankai_portal_wp_changes_enabled() itself and this goes.
 *
 * @return void
 */
function mankai_portal_wp_changes_withdraw_hooks() {
	if ( mankai_portal_wp_changes_enabled() ) {
		return;
	}
	remove_action( 'admin_init', 'mankai_portal_maybe_redirect_dashboard_to_mankai', 25 );
	remove_filter( 'login_redirect', 'mankai_portal_login_redirect_staff_to_crm', 11 );
}
add_action( 'init', 'mankai_portal_wp_changes_withdraw_hooks', 0 );
