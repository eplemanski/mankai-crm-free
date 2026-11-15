<?php
/**
 * A list's pages under its table, as data for the kit's pager (assets/js/src/app/kit/pager.js): built from a
 * mankai_ap_paginate_items() page with the same window, addresses and words mankai_ap_echo_list_pagination() prints
 * (src/shared/crm-list-pagination.php), so the browser formats and works out nothing.
 *
 * Read by the resources that draw a paged list (coupons, gift cards), only when one of their operations is asked for.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The pager's shape, or null when the list is empty (the PHP pages print none then).
 *
 * @param array<string,mixed> $page       From mankai_ap_paginate_items().
 * @param string              $list_url   The list's address with its filters, without a page number.
 * @param string              $aria_label The pager's name.
 * @param string              $item_label The noun after the total ("coupons").
 * @return array<string,mixed>|null { aria_label, meta, prev: {label,url}|null, next, pages: [ {gap, n, url, current} ] }.
 */
function mankai_app_shape_list_pager( array $page, $list_url, $aria_label, $item_label ) {
	$total = (int) ( $page['total'] ?? 0 );
	if ( $total < 1 ) {
		return null;
	}
	$paged = max( 1, (int) $page['paged'] );
	$per   = max( 1, (int) $page['per_page'] );
	$max   = max( 1, (int) $page['max_pages'] );
	$urls  = mankai_ap_list_page_urls( (string) $list_url, (string) $page['page_arg'], $max );
	$link  = static function ( $n, $label ) use ( $urls ) {
		return array(
			'label' => $label,
			'url'   => mankai_app_url( (string) ( $urls[ $n ] ?? '' ) ),
		);
	};
	$pages = array();
	foreach ( $max > 1 ? mankai_ap_pagination_visible_pages( $paged, $max ) : array() as $n ) {
		$pages[] = null === $n ? array( 'gap' => true ) : array(
			'gap'     => false,
			'n'       => (int) $n,
			'url'     => mankai_app_url( (string) ( $urls[ $n ] ?? '' ) ),
			'current' => (int) $n === $paged,
		);
	}
	return array(
		'aria_label' => (string) $aria_label,
		'meta'       => sprintf(
			/* translators: 1: First item # on page, 2: Last item # on page, 3: Total items, 4: Item noun. */
			__( 'Showing %1$s to %2$s of %3$s %4$s', 'mankai-crm' ),
			number_format_i18n( ( ( $paged - 1 ) * $per ) + 1 ),
			number_format_i18n( min( $total, $paged * $per ) ),
			number_format_i18n( $total ),
			(string) $item_label
		),
		'prev'       => $max > 1 && $paged > 1 ? $link( $paged - 1, __( 'Previous', 'mankai-crm' ) ) : null,
		'next'       => $max > 1 && $paged < $max ? $link( $paged + 1, __( 'Next', 'mankai-crm' ) ) : null,
		'pages'      => $pages,
	);
}

/**
 * Stored text as a PHP page shows it through esc_html(): an entity already in it (WordPress keeps a display name's
 * `&` as `&amp;`) shows as its character, anything else as written.
 *
 * @param string $text Stored text.
 * @return string
 */
function mankai_app_shown_text( $text ) {
	return mankai_app_html_text( esc_html( (string) $text ) );
}

/**
 * A column filter's arguments (the ones mankai_admin_portal_column_filter_html() takes, src/shell/column-filter.php)
 * as data for the kit's column filter and filter menu: addresses as data, and each count as PHP prints it.
 *
 * @param array<string,mixed> $args key, label, display, active, kind, sections, search, clear_url.
 * @return array<string,mixed>
 */
function mankai_app_shape_column_filter_args( array $args ) {
	$sections = array();
	foreach ( (array) ( $args['sections'] ?? array() ) as $section ) {
		$options = array();
		foreach ( (array) ( $section['options'] ?? array() ) as $o ) {
			$count     = isset( $o['count'] ) ? (int) $o['count'] : null;
			$options[] = array(
				'label'      => (string) $o['label'],
				'count'      => $count,
				'count_text' => null === $count ? '' : (string) number_format_i18n( $count ),
				'active'     => ! empty( $o['active'] ),
				'url'        => mankai_app_url( (string) $o['url'] ),
			);
		}
		$sections[] = array(
			'label'   => (string) ( $section['label'] ?? '' ),
			'layout'  => (string) ( $section['layout'] ?? '' ),
			'limit'   => (int) ( $section['limit'] ?? 3 ),
			'options' => $options,
		);
	}
	return array(
		'key'       => sanitize_key( (string) $args['key'] ),
		'label'     => (string) $args['label'],
		'display'   => mankai_app_shown_text( $args['display'] ),
		'active'    => ! empty( $args['active'] ),
		'kind'      => (string) ( $args['kind'] ?? 'list' ),
		'sections'  => $sections,
		'clear_url' => mankai_app_url( (string) ( $args['clear_url'] ?? '' ) ),
	);
}
