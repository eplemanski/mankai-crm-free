<?php
/**
 * Lists that filter in place: choosing a filter, an order or searching redraws the list without
 * leaving the page. The server still does the filtering; assets/js/live-list.js fetches the new
 * address, swaps the parts of the page the list marks, and keeps the address in step (Back and a
 * reload land on the same view). Anything unexpected falls back to an ordinary visit.
 *
 * How a page uses it:
 *   1. Give each part a filter change redraws mankai_admin_portal_live_region_attrs( $key ): the
 *      tabs, the cards or rows, the "nothing here" line, the pagination, the filter menu (its
 *      'region' argument). Every page load prints the same keys, so a load that doesn't (an
 *      empty state that replaces the list) is an ordinary visit instead.
 *   2. Links inside [data-cp-live-links] load in place: the filter menu and column filters carry
 *      it already.
 *   3. The search form gets mankai_admin_portal_live_form_attrs( $key ): it submits in place and its
 *      hidden inputs (the filters it carries) follow each load.
 *   4. Elements that stay but show the filters' state (the filters button's "on" look) get
 *      mankai_admin_portal_live_sync_attrs( $key ): their classes follow each load, and a link's
 *      address too (a list's Export CSV, which carries the filters shown).
 * Styles: components/live-list.css.
 *
 * Loaded from shell/loader.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A part of the page a filter change redraws.
 *
 * @param string $key Its name, the same on every load of the page.
 * @return string Escaped attribute with a leading space.
 */
function mankai_admin_portal_live_region_attrs( $key ) {
	mankai_admin_portal_live_enqueue();
	return ' data-cp-live-region="' . esc_attr( (string) $key ) . '"';
}

/**
 * A GET form (search) that submits in place; its hidden inputs follow each load.
 *
 * @param string $key Its name, the same on every load of the page.
 * @return string Escaped attribute with a leading space.
 */
function mankai_admin_portal_live_form_attrs( $key ) {
	mankai_admin_portal_live_enqueue();
	return ' data-cp-live-form="' . esc_attr( (string) $key ) . '"';
}

/**
 * An element that stays in place but whose classes follow each load (the filters button); a link also takes its
 * new address (a list's Export CSV).
 *
 * @param string $key Its name, the same on every load of the page.
 * @return string Escaped attribute with a leading space.
 */
function mankai_admin_portal_live_sync_attrs( $key ) {
	mankai_admin_portal_live_enqueue();
	return ' data-cp-live-sync="' . esc_attr( (string) $key ) . '"';
}

/**
 * Load the in-place loader (once per page), with the scripts behind column filters (the panel, its
 * people search and its date calendar) and "Show N more": a redraw can bring in any of them when the
 * first load had none (a list that came up empty).
 *
 * @return void
 */
function mankai_admin_portal_live_enqueue() {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || ! function_exists( 'wp_enqueue_script' ) ) {
		return;
	}
	$js = 'assets/js/live-list.js';
	wp_enqueue_script( 'mankai-live-list', trailingslashit( MANKAI_PORTAL_URL ) . $js, array(), mankai_portal_get_asset_version( $js ), true );
	if ( function_exists( 'mankai_admin_portal_column_filter_enqueue' ) ) {
		mankai_admin_portal_column_filter_enqueue( 'all' );
	}
	if ( function_exists( 'mankai_admin_portal_filter_menu_enqueue' ) ) {
		mankai_admin_portal_filter_menu_enqueue();
	}
}
