<?php
/**
 * One site per installation, until the CRM supports WordPress multisite.
 *
 * On a network the CRM runs on the main site only. Network activation and activation on any other site are refused
 * before the CRM writes anything, so the plugin stays inactive there with no tables, options or pages. A copy that is
 * active where it may not run anyway (network activated by an older version, or by a tool that skips the activation
 * hook) stays inert on the other sites and says so. A single-site install never notices any of this.
 *
 * Loaded by mankai-crm.php ahead of everything else of the plugin, so it relies on WordPress alone.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the CRM may run on a site, from plain facts (testable without WordPress).
 *
 * @param bool $multisite Whether this is a network.
 * @param bool $main_site Whether the current site is the network's main site.
 * @return bool
 */
function mankai_portal_single_site_may_run( $multisite, $main_site ) {
	return ! $multisite || $main_site;
}

/**
 * Why an activation must be refused: '' to let it through, 'network' for a network activation, 'subsite' for an
 * activation on a site that is not the main site.
 *
 * @param bool $multisite    Whether this is a network.
 * @param bool $main_site    Whether the current site is the network's main site.
 * @param bool $network_wide Whether the activation is for the whole network.
 * @return string
 */
function mankai_portal_single_site_activation_refusal( $multisite, $main_site, $network_wide ) {
	if ( ! $multisite ) {
		return '';
	}
	if ( $network_wide ) {
		return 'network';
	}
	return $main_site ? '' : 'subsite';
}

/**
 * Whether the CRM may run in this request.
 *
 * @return bool
 */
function mankai_portal_single_site_here() {
	return mankai_portal_single_site_may_run( is_multisite(), is_multisite() ? is_main_site() : true );
}

/**
 * Whether the plugin is active for the whole network.
 *
 * @return bool
 */
function mankai_portal_single_site_network_active() {
	if ( ! is_multisite() || ! defined( 'MANKAI_PORTAL_FILE' ) ) {
		return false;
	}
	$active = get_site_option( 'active_sitewide_plugins', array() );
	return is_array( $active ) && isset( $active[ plugin_basename( MANKAI_PORTAL_FILE ) ] );
}

/**
 * The main site's Plugins screen, where the CRM may be activated.
 *
 * @return string
 */
function mankai_portal_single_site_main_plugins_url() {
	return get_admin_url( get_main_site_id(), 'plugins.php' );
}

/**
 * The sentence that explains a refusal.
 *
 * @param string $why 'network' or 'subsite'.
 * @return string Plain text, translated, unescaped.
 */
function mankai_portal_single_site_refusal_message( $why ) {
	if ( 'network' === $why ) {
		return __( 'Mankai CRM was not activated. It runs on one site per installation for now, so it cannot be network activated. Activate it from the Plugins screen of the main site of this network.', 'mankai-crm' );
	}
	return __( 'Mankai CRM was not activated on this site. It runs on one site per installation for now: the main site of this network. Activate it from the Plugins screen of the main site.', 'mankai-crm' );
}

/**
 * Activation hook guard: stop a network activation, or an activation on a site other than the main site, before the
 * CRM writes anything. WordPress adds the plugin to the active list only after the activation hook returns, so it
 * stays inactive. WP-CLI prints the same sentence as an error.
 *
 * @param bool $network_wide Whether the activation is for the whole network (WordPress passes it to the hook).
 * @return void
 */
function mankai_portal_single_site_refuse_activation( $network_wide ) {
	$why = mankai_portal_single_site_activation_refusal( is_multisite(), is_multisite() && is_main_site(), (bool) $network_wide );
	if ( '' === $why ) {
		return;
	}
	// The plugin's own end-of-request work (the conversation tick, for one) must not run in a request that refused it.
	if ( ! defined( 'MANKAI_PORTAL_UNINSTALLING' ) ) {
		define( 'MANKAI_PORTAL_UNINSTALLING', true );
	}
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		wp_die( esc_html( mankai_portal_single_site_refusal_message( $why ) ) ); // WP-CLI prints it as the error line.
	}
	$message = '<p>' . esc_html( mankai_portal_single_site_refusal_message( $why ) ) . '</p>'
		. '<p><a href="' . esc_url( mankai_portal_single_site_main_plugins_url() ) . '">' . esc_html__( 'Open the Plugins screen of the main site', 'mankai-crm' ) . '</a></p>';
	wp_die(
		wp_kses_post( $message ),
		esc_html__( 'Mankai CRM was not activated', 'mankai-crm' ),
		array(
			'response'  => 403,
			'back_link' => true,
		)
	);
}

/**
 * Network Admin notice while the plugin is network active (only possible from an older version or a tool that skips
 * the activation hook): it runs on the main site alone, and how to put that right.
 *
 * @return void
 */
function mankai_portal_single_site_network_notice() {
	if ( ! current_user_can( 'manage_network_plugins' ) || ! mankai_portal_single_site_network_active() ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>';
	echo esc_html__( 'Mankai CRM is network active, but it runs on one site per installation for now: the main site. The other sites of this network get nothing from it. Network Deactivate it here, then activate it from the Plugins screen of the main site.', 'mankai-crm' );
	echo ' <a href="' . esc_url( mankai_portal_single_site_main_plugins_url() ) . '">' . esc_html__( 'Open the Plugins screen of the main site', 'mankai-crm' ) . '</a>';
	echo '</p></div>';
}

/**
 * Admin notice on a site other than the main site where the plugin is active anyway: it does nothing here.
 *
 * @return void
 */
function mankai_portal_single_site_inert_notice() {
	if ( ! current_user_can( 'activate_plugins' ) || mankai_portal_single_site_network_active() ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>';
	echo esc_html__( 'Mankai CRM runs on one site per installation for now: the main site of this network. It does nothing on this site. Deactivate it here.', 'mankai-crm' );
	echo '</p></div>';
}

/**
 * Keep the plugin inert on a site where it may not run: only the notice that explains it.
 *
 * @return void
 */
function mankai_portal_single_site_stand_down() {
	add_action( 'admin_notices', 'mankai_portal_single_site_inert_notice' );
}

/**
 * Whether another site of the network still has the CRM's tables (data from a time the plugin could run there). The
 * private files folder is shared by every site of a network, so a wipe on the main site must not delete it then.
 *
 * @param string[] $table_suffixes The CRM's table names without the site prefix (mankai_portal_lifecycle_tables()).
 * @return bool
 */
function mankai_portal_single_site_other_sites_have_tables( array $table_suffixes ) {
	global $wpdb;
	if ( ! is_multisite() || ! ( $wpdb instanceof wpdb ) ) {
		return false;
	}
	foreach ( $table_suffixes as $suffix ) {
		// Every site but the main one is named {base_prefix}{site id}_{table}: wp_2_mankai_portal_jobs.
		$like  = $wpdb->esc_like( $wpdb->base_prefix ) . '%' . $wpdb->esc_like( '_' . (string) $suffix );
		$found = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $found as $table ) {
			if ( (string) $table !== $wpdb->prefix . $suffix && preg_match( '/^' . preg_quote( $wpdb->base_prefix, '/' ) . '\d+_' . preg_quote( (string) $suffix, '/' ) . '$/', (string) $table ) ) {
				return true;
			}
		}
	}
	return false;
}

add_action( 'network_admin_notices', 'mankai_portal_single_site_network_notice' );
