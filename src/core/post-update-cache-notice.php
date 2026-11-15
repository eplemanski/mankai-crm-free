<?php
/**
 * The notice an administrator sees after the plugin is updated (purge a host or CDN cache once), and its Dismiss.
 *
 * Moved out of core/settings.php when its Dismiss link stopped carrying the page's address.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_init', 'mankai_portal_handle_dismiss_post_update_cache_notice', 0 );
add_action( 'admin_post_mankai_portal_dismiss_cache_notice', 'mankai_portal_handle_dismiss_post_update_cache_notice' );
/**
 * Dismisses the post-update cache notice and goes back to the page it was dismissed on.
 *
 * The notice's link is the same on every page (admin-post.php, below): it carries no page address, so a page the
 * browser draws in place keeps a correct link. An older link (the page address with the flag, from a cached page)
 * still works.
 *
 * @return void Nothing is returned.
 */
function mankai_portal_handle_dismiss_post_update_cache_notice() {
	$posted = 'mankai_portal_dismiss_cache_notice' === ( isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '' );
	if ( ! $posted && ! isset( $_GET['mankai_portal_dismiss_cache_notice'] ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	check_admin_referer( 'mankai_portal_dismiss_cache_notice' );
	delete_option( 'mankai_portal_cache_notice_pending' );
	$back = $posted ? wp_get_referer() : remove_query_arg( array( 'mankai_portal_dismiss_cache_notice', '_wpnonce' ) );
	wp_safe_redirect( $back ? $back : admin_url( 'admin.php?page=mankai' ) );
	exit;
}

add_action( 'admin_notices', 'mankai_portal_render_post_update_cache_notice' );
/**
 * Prints the post-update cache notice for administrators.
 *
 * @return void Nothing is returned.
 */
function mankai_portal_render_post_update_cache_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( '1' !== (string) get_option( 'mankai_portal_cache_notice_pending', '' ) ) {
		return;
	}

	// The same link on every page: no page address in it (the handler goes back to the page it came from).
	$dismiss = wp_nonce_url(
		admin_url( 'admin-post.php?action=mankai_portal_dismiss_cache_notice' ),
		'mankai_portal_dismiss_cache_notice'
	);

	echo '<div class="notice notice-info"><p>';
	echo esc_html__( 'Mankai CRM was just updated. If staff (admin.php?page=mankai) or CRM Settings forms misbehave, purge your host or CDN full-page cache once, then reload. Saving Settings → Permalinks can also refresh rewrite rules.', 'mankai-crm' );
	echo ' ';
	echo '<a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss', 'mankai-crm' ) . '</a>';
	echo '</p></div>';
}
