<?php
/**
 * The filters panel's content for the card-grid lists (galleries, website lists): a "Filters"
 * head with Clear, then sections of options. A list section is one option per row with its
 * count; a pill section (sort) is a row of pills. Options are links, so the chosen one lives in
 * the address. The status tabs above the cards already split the list by status, so pages put
 * other things here (session type, mode, category, sort).
 *
 * Only useful options show: an option with no cards is left out (unless it's chosen), and a list
 * section whose every option holds all the cards can't narrow anything, so it's left out too. A
 * long list section shows its first three options and "Show N more" for the rest
 * (assets/js/filter-menu.js). Its links load in place on a list that filters in place
 * (src/shell/live-list.php; give the menu a 'region' so it's redrawn too). Used by the Filters
 * popups and the column filters (column-filter.php). Styles: components/filter-menu.css.
 *
 * Loaded from shell/loader.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The panel content, escaped.
 *
 * @param array<int,array<string,mixed>> $sections Each: label (string), layout ('list', 'pills' or
 *                                                 'html'), total (cards the section splits, for 'list'),
 *                                                 always (bool: show it even when no option narrows the
 *                                                 list, as a column's choices do), limit (options shown
 *                                                 before "Show N more", default 3, for 'list'), dots
 *                                                 (bool: a colour dot before each option), options: each
 *                                                 label, url, active (bool), count (int, or null for no
 *                                                 count) and color (hex, with dots); for 'html', html
 *                                                 (escaped markup, e.g. a small GET form of date fields).
 * @param array<string,mixed>            $args     {
 *     The head.
 *
 *     @type string $title     Head title (default "Filters").
 *     @type string $clear_url Where Clear goes; Clear shows when $active.
 *     @type bool   $active    Whether any option is chosen.
 *     @type string $empty     What to say when no section has anything to offer.
 *     @type string $region    Redraw the menu with the list when it filters in place (a key).
 *     @type string $variant   'column' for a column filter's panel (column-filter.php): the head stays while a
 *                             body scrolls, rows get the column look, and a long list gets a find box.
 *     @type string $tail      Escaped markup after the sections, in the column look's body (a search box, a date range).
 *     @type int    $find_min  Rows a column's list needs before it gets a find box (default 10).
 *     @type string $find_placeholder What the find box says.
 * }
 * @return string
 */
function mankai_admin_portal_filter_menu_html( array $sections, array $args = array() ) {
	$body = '';
	foreach ( $sections as $section ) {
		$body .= mankai_admin_portal_filter_menu_section_html( $section );
	}
	$tail   = (string) ( $args['tail'] ?? '' );
	$column = 'column' === ( $args['variant'] ?? '' );
	$region = (string) ( $args['region'] ?? '' );
	$html   = '<div class="cp-filter-menu' . ( $column ? ' cp-filter-menu--column' : '' ) . '" data-cp-live-links' . ( '' !== $region ? mankai_admin_portal_live_region_attrs( $region ) : '' ) . '>';
	$html  .= '<div class="cp-filter-menu__head">';
	$html  .= '<span class="cp-filter-menu__title">' . esc_html( (string) ( $args['title'] ?? __( 'Filters', 'mankai-crm' ) ) ) . '</span>';
	if ( ! empty( $args['active'] ) && ! empty( $args['clear_url'] ) ) {
		$html .= '<a class="cp-filter-menu__clear" href="' . esc_url( (string) $args['clear_url'] ) . '">' . esc_html__( 'Clear', 'mankai-crm' ) . '</a>';
	}
	$html .= '</div>';
	if ( '' === $body && '' === $tail ) {
		$body = '<p class="cp-filter-menu__empty">' . esc_html( (string) ( $args['empty'] ?? __( 'Nothing to filter by yet.', 'mankai-crm' ) ) ) . '</p>';
	}
	if ( ! $column ) {
		return $html . $body . '</div>';
	}
	// A column's menu keeps its head in view while the choices scroll, and finds a choice in a long list.
	$find = mankai_admin_portal_filter_menu_find_html( $body, $args );
	$none = '' !== $find ? '<p class="cp-filter-menu__none" role="status" hidden>' . esc_html__( 'No matches. Try a different spelling.', 'mankai-crm' ) . '</p>' : '';
	return $html . '<div class="cp-filter-menu__body">' . $find . $body . $none . $tail . '</div></div>';
}

/**
 * The find box over a column's long list of choices: typing narrows the rows in place
 * (assets/js/column-filter.js). '' when the list is short, or has a "Show N more" of its own.
 *
 * @param string              $body Escaped sections of the menu.
 * @param array<string,mixed> $args The menu's arguments: find_min (rows a list needs before it gets the
 *                                  box, default 10) and find_placeholder.
 * @return string Escaped markup.
 */
function mankai_admin_portal_filter_menu_find_html( $body, array $args ) {
	$rows = substr_count( $body, '<a class="cp-filter-menu__option' );
	if ( $rows < max( 2, (int) ( $args['find_min'] ?? 10 ) ) || false !== strpos( $body, 'data-cp-filter-more' ) ) {
		return '';
	}
	$placeholder = (string) ( $args['find_placeholder'] ?? __( 'Search…', 'mankai-crm' ) );
	$html        = '<div class="cp-filter-menu__find">';
	$html       .= '<svg class="cp-filter-menu__find-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2"/></svg>';
	$html       .= '<input type="search" class="crm-field__input cp-filter-menu__find-input" data-cp-filter-find autocomplete="off" spellcheck="false" placeholder="' . esc_attr( $placeholder ) . '" aria-label="' . esc_attr( $placeholder ) . '" />';
	return $html . '</div>';
}

/**
 * One section, escaped, or '' when it has nothing useful to offer. Options past the list limit
 * start hidden behind "Show N more"; when the chosen one is among them, they all show.
 *
 * @param array<string,mixed> $section See mankai_admin_portal_filter_menu_html().
 * @return string
 */
function mankai_admin_portal_filter_menu_section_html( array $section ) {
	if ( 'html' === ( $section['layout'] ?? 'list' ) ) {
		return '' === (string) ( $section['html'] ?? '' ) ? '' : '<div class="cp-filter-menu__section cp-filter-menu__section--html"><p class="cp-filter-menu__label">' . esc_html( (string) ( $section['label'] ?? '' ) ) . '</p>' . $section['html'] . '</div>';
	}
	$pills   = 'pills' === ( $section['layout'] ?? 'list' );
	$total   = (int) ( $section['total'] ?? 0 );
	$options = array();
	$narrows = false;
	foreach ( (array) ( $section['options'] ?? array() ) as $option ) {
		$count  = isset( $option['count'] ) ? (int) $option['count'] : null;
		$active = ! empty( $option['active'] );
		if ( null !== $count && $count < 1 && ! $active ) {
			continue;
		}
		$narrows   = $narrows || $active || null === $count || $count < $total;
		$options[] = array( $option, $count, $active );
	}
	if ( ! $options || ( ! $pills && ! $narrows && empty( $section['always'] ) ) ) {
		return '';
	}
	$limit = $pills ? count( $options ) : max( 1, (int) ( $section['limit'] ?? 3 ) );
	$more  = max( 0, count( $options ) - $limit );
	if ( $more && in_array( true, array_column( array_slice( $options, $limit ), 2 ), true ) ) {
		$more = 0;
	}

	$html  = '<div class="cp-filter-menu__section' . ( $pills ? ' cp-filter-menu__section--pills' : '' ) . '">';
	$html .= '' !== (string) ( $section['label'] ?? '' ) ? '<p class="cp-filter-menu__label">' . esc_html( (string) $section['label'] ) . '</p>' : '';
	$html .= '<ul class="cp-filter-menu__options" role="list">';
	foreach ( $options as $i => list( $option, $count, $active ) ) {
		$html .= ( $more && $i >= $limit ) ? '<li hidden data-cp-filter-extra>' : '<li>';
		$html .= mankai_admin_portal_filter_menu_option_html( $option, $count, $active, ! empty( $section['dots'] ), ! $pills ) . '</li>';
	}
	$html .= '</ul>';
	if ( $more ) {
		/* translators: %d: how many more options the button shows */
		$html .= '<button type="button" class="cp-filter-menu__more" data-cp-filter-more>' . esc_html( sprintf( _n( 'Show %d more', 'Show %d more', $more, 'mankai-crm' ), $more ) ) . '</button>';
		mankai_admin_portal_filter_menu_enqueue();
	}
	return $html . '</div>';
}

/**
 * One option link, escaped: its colour dot (grey without a colour), name and count.
 *
 * @param array<string,mixed> $option Label, url and color.
 * @param int|null            $count  Cards it holds, or null for none shown.
 * @param bool                $active Whether it's chosen.
 * @param bool                $dot    Whether the section shows colour dots.
 * @param bool                $row    Whether it is a row of a list (a pill of a sort is not): the column look styles rows.
 * @return string
 */
function mankai_admin_portal_filter_menu_option_html( array $option, $count, $active, $dot, $row = false ) {
	$html = '<a class="cp-filter-menu__option' . ( $row ? ' cp-filter-menu__option--row' : '' ) . ( $active ? ' is-active' : '' ) . '" href="' . esc_url( (string) ( $option['url'] ?? '' ) ) . '"' . ( $active ? ' aria-current="true"' : '' ) . '>';
	if ( $dot ) {
		$color = (string) sanitize_hex_color( (string) ( $option['color'] ?? '' ) );
		$html .= '<span class="cp-filter-menu__dot"' . ( '' !== $color ? ' style="--cp-filter-dot:' . esc_attr( $color ) . '"' : '' ) . ' aria-hidden="true"></span>';
	}
	$html .= '<span class="cp-filter-menu__name">' . esc_html( (string) ( $option['label'] ?? '' ) ) . '</span>';
	if ( null !== $count ) {
		$html .= '<span class="cp-filter-menu__count">' . esc_html( number_format_i18n( $count ) ) . '</span>';
	}
	return $html . '</a>';
}

/**
 * Load the script behind "Show N more" (once per page).
 *
 * @return void
 */
function mankai_admin_portal_filter_menu_enqueue() {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || ! function_exists( 'wp_enqueue_script' ) ) {
		return;
	}
	$js = 'assets/js/filter-menu.js';
	wp_enqueue_script( 'mankai-filter-menu', trailingslashit( MANKAI_PORTAL_URL ) . $js, array(), mankai_portal_get_asset_version( $js ), true );
}
