<?php
/**
 * Column filters: a table column's header as a button (its name and a chevron, a solid blue pill with the
 * chosen value while the column is filtered) that opens one tidy panel under it. The panel is the shared
 * filter menu (src/shell/filter-menu.php) in its column look: a head with the column's name and a red
 * Clear, then the column's choices.
 *
 * The three kinds of panel, one method:
 * - list (default): a short list of choices, one per row with its count, the chosen one solid with a
 *   check. A long list gets a find box.
 * - search: a long list of people (or records): a search box over the shared client picker
 *   (src/shell/client-picker.php), rows fetched as the person types (column-filter-search.php).
 * - dates: a date range: quick choices, From and To, a month calendar and Apply (date-range.php).
 *
 * The choices are links to the list's own addresses, so a filter lives in the address as ever; on a list
 * that filters in place (src/shell/live-list.php) choosing one redraws the list without leaving the page.
 *
 * The panel opens over the page (position: fixed, placed by assets/js/column-filter.js): it flips above
 * its header when there is more room there, stays inside the window, scrolls inside itself, and never
 * moves the page. One opens at a time; a click outside or Esc closes it. Styles: components/column-filter.css
 * and the filter menu's column variant (components/filter-menu.css).
 *
 * Loaded from shell/loader.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A column header's filter, escaped.
 *
 * @param array<string,mixed> $args {
 *     The column and its choices.
 *
 *     @type string $key              The column's key (unique on the page).
 *     @type string $label            The column's name ("Status"), also the panel's title.
 *     @type string $display          What the header shows, if not the name (e.g. the chosen value).
 *     @type bool   $active           Whether the column is filtered.
 *     @type string $kind             'list' (default), 'search' or 'dates'.
 *     @type array  $sections         Filter menu sections (mankai_admin_portal_filter_menu_html()); for a
 *                                    'search' column, what goes above the search box.
 *     @type array  $search           For 'search': see mankai_admin_portal_column_filter_search_html().
 *     @type array  $dates            For 'dates': see mankai_admin_portal_date_range_filter_html().
 *     @type string $find_placeholder What the find box of a long list says. Optional.
 *     @type string $clear_url        The list without this column's filter.
 * }
 * @return string
 */
function mankai_admin_portal_column_filter_html( array $args ) {
	$key    = sanitize_key( (string) ( $args['key'] ?? '' ) );
	$label  = (string) ( $args['label'] ?? '' );
	$kind   = in_array( (string) ( $args['kind'] ?? '' ), array( 'search', 'dates' ), true ) ? (string) $args['kind'] : 'list';
	$active = ! empty( $args['active'] );
	$panel  = 'cp-col-filter-' . $key;
	mankai_admin_portal_column_filter_enqueue( $kind );

	$display = (string) ( $args['display'] ?? $label );
	$shown   = mankai_admin_portal_column_filter_clip( $display );

	$html  = '<div class="cp-col-filter' . ( $active ? ' is-active' : '' ) . '" data-cp-col-filter="' . esc_attr( $key ) . '"' . ( 'list' !== $kind ? ' data-cp-col-kind="' . esc_attr( $kind ) . '"' : '' ) . '>';
	$html .= '<button type="button" class="cp-col-filter__btn" aria-expanded="false" aria-controls="' . esc_attr( $panel ) . '" aria-haspopup="dialog"' . ( $shown !== $display ? ' title="' . esc_attr( $display ) . '"' : '' ) . '>';
	$html .= '<span class="cp-col-filter__label">' . esc_html( $shown ) . '</span>';
	$html .= mankai_admin_portal_bar_icon( 'chevron', 'cp-col-filter__chevron' ) . '</button>';
	$html .= '<div class="cp-col-filter__panel' . ( 'list' !== $kind ? ' cp-col-filter__panel--' . esc_attr( $kind ) : '' ) . '" id="' . esc_attr( $panel ) . '" role="dialog" aria-label="' . esc_attr( $label ) . '" hidden>';
	$html .= mankai_admin_portal_filter_menu_html(
		array_map(
			static function ( $section ) {
				return (array) $section + array( 'always' => true );
			},
			(array) ( $args['sections'] ?? array() )
		),
		array(
			'title'            => $label,
			'active'           => $active,
			'clear_url'        => (string) ( $args['clear_url'] ?? '' ),
			'variant'          => 'column',
			'tail'             => mankai_admin_portal_column_filter_tail_html( $kind, $key, $args ),
			'find_placeholder' => (string) ( $args['find_placeholder'] ?? __( 'Search…', 'mankai-crm' ) ),
		)
	);
	return $html . '</div></div>';
}

/**
 * A header's words cut short when they run past a line of words, so a long chosen value (a client's
 * whole name, a date range) never makes its column wider than the rest of the header.
 *
 * @param string $text What the header says.
 * @return string The same words, or the first 28 characters and an ellipsis.
 */
function mankai_admin_portal_column_filter_clip( $text ) {
	$text = (string) $text;
	if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
		return mb_strlen( $text ) > 28 ? rtrim( mb_substr( $text, 0, 27 ) ) . '…' : $text;
	}
	return strlen( $text ) > 28 ? rtrim( substr( $text, 0, 27 ) ) . '…' : $text;
}

/**
 * What a kind of panel holds after its list sections: nothing for a list, the search box for a search,
 * the date form for a date range.
 *
 * @param string              $kind 'list', 'search' or 'dates'.
 * @param string              $key  The column's key.
 * @param array<string,mixed> $args The column filter's arguments.
 * @return string Escaped markup.
 */
function mankai_admin_portal_column_filter_tail_html( $kind, $key, array $args ) {
	if ( 'search' === $kind && function_exists( 'mankai_admin_portal_column_filter_search_html' ) ) {
		return mankai_admin_portal_column_filter_search_html( $key, (array) ( $args['search'] ?? array() ) );
	}
	if ( 'dates' === $kind && function_exists( 'mankai_admin_portal_date_range_form_html' ) ) {
		return mankai_admin_portal_date_range_form_html( (array) ( $args['dates'] ?? array() ) );
	}
	return '';
}

/**
 * Load the script that opens and places the panels (once per page), and the one a kind of panel needs.
 *
 * @param string $kind 'search' or 'dates' for the script of that kind too, 'all' for both (a list that
 *                     redraws in place can bring in either, src/shell/live-list.php), else just the panel's.
 * @return void
 */
function mankai_admin_portal_column_filter_enqueue( $kind = 'list' ) {
	if ( ! defined( 'MANKAI_PORTAL_URL' ) || ! function_exists( 'wp_enqueue_script' ) ) {
		return;
	}
	$js = 'assets/js/column-filter.js';
	wp_enqueue_script( 'mankai-column-filter', trailingslashit( MANKAI_PORTAL_URL ) . $js, array(), mankai_portal_get_asset_version( $js ), true );
	if ( in_array( $kind, array( 'search', 'all' ), true ) && function_exists( 'mankai_admin_portal_column_filter_search_enqueue' ) ) {
		mankai_admin_portal_column_filter_search_enqueue();
	}
	if ( in_array( $kind, array( 'dates', 'all' ), true ) && function_exists( 'mankai_admin_portal_date_range_enqueue' ) ) {
		mankai_admin_portal_date_range_enqueue();
	}
}
