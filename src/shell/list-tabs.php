<?php
/**
 * List tabs: the row of pill tabs with counts above a card grid (All, then one tab per status or
 * stage), first used by the galleries list.
 *
 * How a page uses them:
 *   1. Render every card inside one container (an id) and give each card
 *      mankai_admin_portal_list_tabs_item_attrs( $tab_key, $active ): its data-cp-tab, plus hidden when
 *      it's outside the chosen tab.
 *   2. Print mankai_admin_portal_list_tabs_html() above the container, and the element that says a
 *      tab is empty (its id in 'empty', hidden unless the chosen tab has no cards).
 * The tabs are plain links (?<param>=<key>), so they work without script; assets/js/list-tabs.js
 * switches them in place and keeps the address in step. Styles: components/list-tabs.css.
 * A table that loads each tab from the server instead (the Mileage page's years) leaves 'target'
 * empty, passes 'all' => false, and puts the row inside [data-cp-live-links] and a live region
 * (src/shell/live-list.php): the live list loads the chosen tab in place.
 *
 * Loaded from shell/loader.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The tab row, escaped: All, then each tab that has cards (and the chosen one), in the order given.
 * Each count wears its tab's status-pill colour.
 *
 * @param array<string,array{label:string,tone?:string}> $tabs   Tab key => label and status-pill tone
 *                                                              ('warning', 'accent', ...; none for a white count).
 * @param array<string,int>                              $counts Cards per tab key.
 * @param array<string,string>                           $args   {
 *     Where the tabs point and what they filter.
 *
 *     @type string $param     URL parameter holding the tab key.
 *     @type string $active    The chosen tab key, '' for All.
 *     @type string $base_url  The list's URL without the parameter.
 *     @type string $target    Id of the element holding the cards.
 *     @type string $empty     Id of the "nothing here" element, if the page has one.
 *     @type string $label     What the row is, for screen readers ("Galleries by stage").
 *     @type string $all_label Label of the first tab (default "All").
 *     @type bool   $all       Whether the row starts with All (default true; false for a list
 *                             that only ever shows one tab, like the Mileage page's years).
 * }
 * @return string
 */
function mankai_admin_portal_list_tabs_html( array $tabs, array $counts, array $args ) {
	$param  = sanitize_key( (string) ( $args['param'] ?? '' ) );
	$active = (string) ( $args['active'] ?? '' );
	$base   = (string) ( $args['base_url'] ?? '' );
	$all    = false === ( $args['all'] ?? true ) ? array() : array(
		'' => array(
			'label' => (string) ( $args['all_label'] ?? __( 'All', 'mankai-crm' ) ),
			'tone'  => '',
		),
	);

	mankai_admin_portal_list_tabs_enqueue();

	$html  = '<nav class="cp-list-tabs" data-cp-list-tabs data-param="' . esc_attr( $param ) . '" data-target="' . esc_attr( (string) ( $args['target'] ?? '' ) ) . '" data-empty="' . esc_attr( (string) ( $args['empty'] ?? '' ) ) . '" aria-label="' . esc_attr( (string) ( $args['label'] ?? '' ) ) . '">';
	$html .= '<ul class="cp-list-tabs__list">';
	foreach ( $all + $tabs as $key => $tab ) {
		$key   = (string) $key;
		$count = '' === $key ? array_sum( array_map( 'intval', $counts ) ) : (int) ( $counts[ $key ] ?? 0 );
		if ( '' !== $key && $count < 1 && $key !== $active ) {
			continue;
		}
		$on    = ( $key === $active );
		$tone  = sanitize_html_class( (string) ( $tab['tone'] ?? '' ) );
		$url   = '' === $key ? remove_query_arg( $param, $base ) : add_query_arg( $param, $key, $base );
		$html .= '<li><a class="cp-list-tabs__tab' . ( $on ? ' is-active' : '' ) . '" href="' . esc_url( $url ) . '" data-tab="' . esc_attr( $key ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>';
		$html .= '<span class="cp-list-tabs__label">' . esc_html( (string) $tab['label'] ) . '</span>';
		$html .= '<span class="cp-list-tabs__count' . ( '' !== $tone ? ' cp-admin-status cp-admin-status--' . esc_attr( $tone ) : '' ) . '">' . esc_html( number_format_i18n( $count ) ) . '</span>';
		$html .= '</a></li>';
	}
	return $html . '</ul></nav>';
}

/**
 * Load the script that switches tabs in place (once per page).
 *
 * @return void
 */
function mankai_admin_portal_list_tabs_enqueue() {
	if ( ! defined( 'MANKAI_PORTAL_FILE' ) || ! function_exists( 'wp_enqueue_script' ) ) {
		return;
	}
	$rel  = 'assets/js/list-tabs.js';
	$path = trailingslashit( dirname( MANKAI_PORTAL_FILE ) ) . $rel;
	$ver  = file_exists( $path ) ? (string) filemtime( $path ) : ( defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0' );
	wp_enqueue_script( 'mankai-list-tabs', plugins_url( $rel, MANKAI_PORTAL_FILE ), array(), $ver, true );
}
