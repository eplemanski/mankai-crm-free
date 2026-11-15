<?php
/**
 * Shared staff list pagination (Clients hub: “Showing x to y of z” + Previous / numbered pills / Next).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Page numbers (and null gaps) for a numbered pager window.
 *
 * @param int $paged     Current page.
 * @param int $max_pages Last page.
 * @return array<int, int|null>
 */
function mankai_ap_pagination_visible_pages( $paged, $max_pages ) {
	$paged     = max( 1, (int) $paged );
	$max_pages = max( 1, (int) $max_pages );
	if ( $max_pages <= 7 ) {
		return range( 1, $max_pages );
	}
	$pages = array( 1 );
	$start = max( 2, $paged - 1 );
	$end   = min( $max_pages - 1, $paged + 1 );
	if ( $start > 2 ) {
		$pages[] = null;
	} elseif ( 2 === $start ) {
		$start = 2;
	}
	for ( $i = $start; $i <= $end; $i++ ) {
		$pages[] = $i;
	}
	if ( $end < $max_pages - 1 ) {
		$pages[] = null;
	}
	$pages[] = $max_pages;
	return $pages;
}

/**
 * Build a 1-based page => URL map. Page 1 omits the page query arg.
 *
 * @param string $base_url  List URL with filters already applied (page arg stripped).
 * @param string $page_arg  Query arg name (e.g. cp_cl_page).
 * @param int    $max_pages Last page.
 * @return array<int, string>
 */
function mankai_ap_list_page_urls( $base_url, $page_arg, $max_pages ) {
	$urls      = array();
	$page_arg  = sanitize_key( (string) $page_arg );
	$clean     = '' !== $page_arg ? remove_query_arg( $page_arg, (string) $base_url ) : (string) $base_url;
	$max_pages = max( 1, (int) $max_pages );
	for ( $i = 1; $i <= $max_pages; $i++ ) {
		$urls[ $i ] = ( $i > 1 && '' !== $page_arg ) ? add_query_arg( $page_arg, $i, $clean ) : $clean;
	}
	return $urls;
}

/**
 * Slice an array for the current request page.
 *
 * @param array<int|string, mixed> $items    Full filtered list.
 * @param string                   $page_arg Query arg name.
 * @param int                      $per_page Rows per page.
 * @param int|null                 $asked    The page asked for, when the caller read it itself (the browser-drawn
 *                                           lists, from their operation's arguments); null reads the request's.
 * @return array{items: array<int, mixed>, paged: int, per_page: int, total: int, max_pages: int, page_arg: string}
 */
function mankai_ap_paginate_items( array $items, $page_arg = 'cp_list_page', $per_page = 20, $asked = null ) {
	$items     = array_values( $items );
	$total     = count( $items );
	$per_page  = max( 1, (int) $per_page );
	$page_arg  = sanitize_key( (string) $page_arg );
	$max_pages = max( 1, (int) ceil( $total / $per_page ) );
	$paged     = 1;
	if ( null !== $asked ) {
		$paged = max( 1, absint( $asked ) );
	} elseif ( '' !== $page_arg && mankai_request_has_get( $page_arg ) ) {
		$paged = max( 1, mankai_request_get_int( $page_arg ) );
	}
	if ( $paged > $max_pages ) {
		$paged = $max_pages;
	}
	return array(
		'items'     => array_slice( $items, ( $paged - 1 ) * $per_page, $per_page ),
		'paged'     => $paged,
		'per_page'  => $per_page,
		'total'     => $total,
		'max_pages' => $max_pages,
		'page_arg'  => $page_arg,
	);
}

/**
 * Echo the Clients-style bar from a mankai_ap_paginate_items() result.
 *
 * @param array<string, mixed> $page     Result from mankai_ap_paginate_items().
 * @param string               $base_url List URL with filters (no page arg).
 * @param array<string, mixed> $opts     aria_label, item_label, page_arg.
 * @return void
 */
function mankai_ap_echo_list_pagination( array $page, $base_url, array $opts = array() ) {
	if ( ! function_exists( 'mankai_ap_render_list_pagination_bar' ) ) {
		return;
	}
	$total = (int) ( $page['total'] ?? 0 );
	if ( $total < 1 ) {
		return;
	}
	$page_arg  = isset( $opts['page_arg'] ) ? sanitize_key( (string) $opts['page_arg'] ) : sanitize_key( (string) ( $page['page_arg'] ?? 'cp_list_page' ) );
	$paged     = max( 1, (int) ( $page['paged'] ?? 1 ) );
	$max_pages = max( 1, (int) ( $page['max_pages'] ?? 1 ) );
	$urls      = mankai_ap_list_page_urls( $base_url, $page_arg, $max_pages );
	mankai_ap_render_list_pagination_bar(
		array(
			'paged'            => $paged,
			'per_page'         => max( 1, (int) ( $page['per_page'] ?? 20 ) ),
			'total_items'      => $total,
			'max_pages'        => $max_pages,
			'aria_label'       => isset( $opts['aria_label'] ) ? (string) $opts['aria_label'] : __( 'List pagination', 'mankai-crm' ),
			'prev_url'         => $paged > 1 ? (string) ( $urls[ $paged - 1 ] ?? '' ) : '',
			'next_url'         => $paged < $max_pages ? (string) ( $urls[ $paged + 1 ] ?? '' ) : '',
			'prev_label'       => __( 'Previous', 'mankai-crm' ),
			'next_label'       => __( 'Next', 'mankai-crm' ),
			'page_urls'        => $urls,
			'show_when_single' => true,
			'item_label'       => isset( $opts['item_label'] ) ? (string) $opts['item_label'] : '',
		)
	);
}

/**
 * Echo the standard CRM list pagination bar.
 *
 * @param array<string, mixed> $args { Settings for the pagination bar.
 *     @type int    $paged         Current page (1-based).
 *     @type int    $per_page      Items per page.
 *     @type int    $total_items   Total row count.
 *     @type int    $max_pages     Total pages.
 *     @type string $aria_label    Nav aria-label.
 *     @type string $prev_url      Previous page URL; empty to omit button.
 *     @type string $next_url      Next page URL; empty to omit button.
 *     @type string $prev_label    Optional. Default Previous when numbered, else « Previous.
 *     @type string $next_label    Optional. Default Next when numbered, else Next ».
 *     @type bool   $show_when_single Optional. Show meta when only one page.
 *     @type string $item_label    Optional noun after total (e.g. "invoices").
 *     @type array  $page_urls     Optional. 1-based page => URL map. Renders numbered pages.
 *     @type string $list_url      Optional. With page_arg, auto-builds page_urls.
 *     @type string $page_arg      Optional. Query arg used with list_url.
 * }
 */
function mankai_ap_render_list_pagination_bar( array $args ) {
	$paged            = max( 1, (int) ( $args['paged'] ?? 1 ) );
	$per_page         = max( 1, (int) ( $args['per_page'] ?? 20 ) );
	$total_items      = (int) ( $args['total_items'] ?? 0 );
	$max_pages        = max( 1, (int) ( $args['max_pages'] ?? 1 ) );
	$aria_label       = isset( $args['aria_label'] ) ? (string) $args['aria_label'] : __( 'List pagination', 'mankai-crm' );
	$prev_url         = isset( $args['prev_url'] ) ? (string) $args['prev_url'] : '';
	$next_url         = isset( $args['next_url'] ) ? (string) $args['next_url'] : '';
	$show_when_single = ! empty( $args['show_when_single'] );
	$item_label       = isset( $args['item_label'] ) ? trim( (string) $args['item_label'] ) : '';
	$page_urls        = ( isset( $args['page_urls'] ) && is_array( $args['page_urls'] ) ) ? $args['page_urls'] : array();
	$list_url         = isset( $args['list_url'] ) ? (string) $args['list_url'] : '';
	$page_arg         = isset( $args['page_arg'] ) ? sanitize_key( (string) $args['page_arg'] ) : '';

	if ( empty( $page_urls ) && '' !== $list_url && '' !== $page_arg ) {
		$page_urls = mankai_ap_list_page_urls( $list_url, $page_arg, $max_pages );
	}
	$numbered = ! empty( $page_urls );

	if ( $numbered ) {
		if ( '' === $prev_url && $paged > 1 && isset( $page_urls[ $paged - 1 ] ) ) {
			$prev_url = (string) $page_urls[ $paged - 1 ];
		}
		if ( '' === $next_url && $paged < $max_pages && isset( $page_urls[ $paged + 1 ] ) ) {
			$next_url = (string) $page_urls[ $paged + 1 ];
		}
	}

	$prev_label = array_key_exists( 'prev_label', $args )
		? (string) $args['prev_label']
		: ( $numbered ? __( 'Previous', 'mankai-crm' ) : __( '« Previous', 'mankai-crm' ) );
	$next_label = array_key_exists( 'next_label', $args )
		? (string) $args['next_label']
		: ( $numbered ? __( 'Next', 'mankai-crm' ) : __( 'Next »', 'mankai-crm' ) );

	if ( $max_pages <= 1 && ! $show_when_single ) {
		return;
	}

	$from = $total_items > 0 ? ( ( $paged - 1 ) * $per_page ) + 1 : 0;
	$to   = $total_items > 0 ? min( $total_items, $paged * $per_page ) : 0;

	$nav_class = 'cp-ap-pagination' . ( $numbered ? ' cp-ap-pagination--numbered' : '' );
	echo '<nav class="' . esc_attr( $nav_class ) . '" aria-label="' . esc_attr( $aria_label ) . '">';
	echo '<div class="cp-ap-pagination__bar">';
	echo '<span class="cp-ap-pagination__meta">';
	if ( $total_items > 0 ) {
		if ( '' !== $item_label ) {
			printf(
				/* translators: 1: First item # on page, 2: Last item # on page, 3: Total items, 4: Item noun. */
				esc_html__( 'Showing %1$s to %2$s of %3$s %4$s', 'mankai-crm' ),
				esc_html( number_format_i18n( $from ) ),
				esc_html( number_format_i18n( $to ) ),
				esc_html( number_format_i18n( $total_items ) ),
				esc_html( $item_label )
			);
		} else {
			printf(
				/* translators: 1: First item # on page, 2: Last item # on page, 3: Total items. */
				esc_html__( 'Showing %1$s-%2$s of %3$s', 'mankai-crm' ),
				esc_html( number_format_i18n( $from ) ),
				esc_html( number_format_i18n( $to ) ),
				esc_html( number_format_i18n( $total_items ) )
			);
		}
	}
	echo '</span>';
	echo '<div class="cp-ap-pagination__pages">';
	$dir_class = $numbered ? 'cp-ap-pagination__dir' : 'crm-btn crm-btn--secondary crm-btn--sm';
	if ( $max_pages > 1 ) {
		if ( $paged > 1 && '' !== $prev_url ) {
			echo '<a class="' . esc_attr( $dir_class ) . ' cp-ap-pagination__prev" href="' . esc_url( $prev_url ) . '">' . esc_html( $prev_label ) . '</a>';
		}
		if ( $numbered ) {
			echo '<div class="cp-ap-pagination__nums" role="list">';
			foreach ( mankai_ap_pagination_visible_pages( $paged, $max_pages ) as $n ) {
				if ( null === $n ) {
					echo '<span class="cp-ap-pagination__gap" aria-hidden="true">&hellip;</span>';
					continue;
				}
				$n   = (int) $n;
				$url = isset( $page_urls[ $n ] ) ? (string) $page_urls[ $n ] : '';
				if ( $n === $paged ) {
					echo '<span class="cp-ap-pagination__page is-current" aria-current="page">' . esc_html( (string) $n ) . '</span>';
				} elseif ( '' !== $url ) {
					echo '<a class="cp-ap-pagination__page" href="' . esc_url( $url ) . '">' . esc_html( (string) $n ) . '</a>';
				}
			}
			echo '</div>';
		} else {
			echo '<span class="cp-ap-pagination__num">' . esc_html( (string) $paged . ' / ' . (string) $max_pages ) . '</span>';
		}
		if ( $paged < $max_pages && '' !== $next_url ) {
			echo '<a class="' . esc_attr( $dir_class ) . ' cp-ap-pagination__next" href="' . esc_url( $next_url ) . '">' . esc_html( $next_label ) . '</a>';
		}
	}
	echo '</div></div></nav>';
}
