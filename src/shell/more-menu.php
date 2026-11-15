<?php
/**
 * The command bar's More menu: one pill that opens a small list of a hub's side pages (Archives,
 * Categories), so the bar keeps to a few buttons. A hub with a single side page (Settings,
 * Incentives) gets that page as its own pill instead. Every pill and link wears a line icon from
 * the shared set (bar-icons.php). In the command bar it sits between Select and the "+ New" button.
 *
 * The menu is a <details>, so it opens and closes without script; assets/js/more-menu.js closes
 * it on an outside click or Esc and keeps one open at a time. Styles: components/more-menu.css.
 *
 * Loaded from shell/loader.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Load the script that closes the menu on an outside click or Esc (once per page).
 *
 * @return void
 */
function mankai_admin_portal_more_menu_enqueue() {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || ! function_exists( 'wp_enqueue_script' ) ) {
		return;
	}
	$js = 'assets/js/more-menu.js';
	wp_enqueue_script( 'mankai-more-menu', trailingslashit( MANKAI_PORTAL_URL ) . $js, array(), mankai_portal_get_asset_version( $js ), true );
}
