<?php
/**
 * The Session types list's rows (route session-types): what each row of the table shows, worked out once for the
 * PHP page (renderer.php) and for the browser-drawn list (src/app/resources/session-types.php), so the two print the
 * same words from the same function.
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The list's view from the two address values it reads: the Offering filter (a known window, or none) and the search.
 *
 * @param string $window_raw The `cp_st_window` value, sanitized as a key.
 * @param string $search_raw The `cp_st_search` value, sanitized as text.
 * @return array{0:string,1:string} The offering window to filter by ('' for none) and the search.
 */
function mankai_portal_admin_session_types_known_filters( $window_raw, $search_raw ) {
	$window = in_array( (string) $window_raw, array( 'year_round', 'seasonal', 'limited_time' ), true ) ? (string) $window_raw : '';
	return array( $window, (string) $search_raw );
}

/**
 * The words for where a session happens.
 *
 * @return array<string,string> Location key => label.
 */
function mankai_portal_admin_session_types_location_labels() {
	return array(
		'studio'  => __( 'Studio', 'mankai-crm' ),
		'outdoor' => __( 'Outdoor', 'mankai-crm' ),
		'on_site' => __( 'On-site / Client\'s Location', 'mankai-crm' ),
		'both'    => __( 'Studio + Outdoor', 'mankai-crm' ),
		'any'     => __( 'Flexible / Any', 'mankai-crm' ),
		'virtual' => __( 'Virtual / Remote', 'mankai-crm' ),
	);
}

/**
 * The currency symbol the list's price captions start with.
 *
 * Session-type prices live in the portal foundation settings next to the site currency setting itself, so they are
 * denominated in the site default currency: a type carries no currency of its own and there is no entity here to
 * resolve one from. The captions keep their deliberate 0-decimal compact form.
 *
 * @return string The symbol, with a space after it where the currency writes one.
 */
function mankai_portal_admin_session_types_currency_prefix() {
	$code = function_exists( 'mankai_portal_get_default_currency' ) ? (string) mankai_portal_get_default_currency() : 'USD';
	$raw  = function_exists( 'mankai_portal_get_currency_symbol' ) ? (string) mankai_portal_get_currency_symbol( $code ) : '$';
	return $raw . (
		( function_exists( 'mankai_portal_currency_symbol_needs_space' ) && mankai_portal_currency_symbol_needs_space( $raw ) )
			? ' '
			: ''
	);
}

/**
 * What the table's rows share: the currency prefix and the words for colors, locations and offerings.
 *
 * @return array<string,mixed> cur_sym, colors, locations, windows.
 */
function mankai_portal_admin_session_types_row_context() {
	return array(
		'cur_sym'   => mankai_portal_admin_session_types_currency_prefix(),
		'colors'    => function_exists( 'mankai_portal_session_type_color_options' ) ? mankai_portal_session_type_color_options() : array(),
		'locations' => mankai_portal_admin_session_types_location_labels(),
		'windows'   => mankai_portal_session_type_offering_window_labels(),
	);
}

/**
 * The price a row shows: the base price, or the first phase's amount where the type bills in phases.
 *
 * @param array<string,mixed> $st Session type row.
 * @return string A decimal string.
 */
function mankai_portal_admin_session_types_listed_price( array $st ) {
	$price = (string) ( $st['base_price'] ?? '0' );
	if ( function_exists( 'mankai_portal_session_type_uses_phase_billing' ) && mankai_portal_session_type_uses_phase_billing( $st ) && function_exists( 'mankai_portal_session_type_first_phase_amount' ) ) {
		$first = mankai_portal_session_type_first_phase_amount( $st );
		if ( $first > 0 ) {
			$price = function_exists( 'mankai_portal_sanitize_decimal' ) ? mankai_portal_sanitize_decimal( (string) $first ) : (string) $first;
		}
	}
	return $price;
}

/**
 * The line under a row's price: phase billing, pay in full, or the deposit.
 *
 * @param array<string,mixed> $st      Session type row.
 * @param string              $cur_sym The currency prefix.
 * @return string
 */
function mankai_portal_admin_session_types_price_caption( array $st, $cur_sym ) {
	$phases  = function_exists( 'mankai_portal_session_type_uses_phase_billing' ) && mankai_portal_session_type_uses_phase_billing( $st );
	$deposit = function_exists( 'mankai_portal_session_type_get_deposit_at_booking' ) ? mankai_portal_session_type_get_deposit_at_booking( $st ) : (float) ( $st['retainer_amount'] ?? 0 );
	$parts   = array();
	if ( $phases ) {
		$parts[] = __( 'Phase billing', 'mankai-crm' );
	} elseif ( $deposit < 0 ) {
		$parts[] = __( 'Pay in full at booking', 'mankai-crm' );
	} elseif ( ! empty( $st['retainer_required'] ) && $deposit > 0 ) {
		$parts[] = sprintf( /* translators: %s: the deposit amount with its currency symbol */ __( '%s deposit', 'mankai-crm' ), $cur_sym . number_format( $deposit, 0 ) );
	}
	return implode( __( ' · ', 'mankai-crm' ), $parts );
}

/**
 * One row of the table, as the page prints it.
 *
 * @param array<string,mixed> $st  Session type row.
 * @param array<string,mixed> $ctx mankai_portal_admin_session_types_row_context().
 * @return array<string,mixed> key, label, tagline, active, edit_url, color (key, hex, label), offering (key, label, tone),
 *                             price (main, sub), duration (text, '-' for none), location, booking_url, status.
 */
function mankai_portal_admin_session_types_row_parts( array $st, array $ctx ) {
	$key       = sanitize_key( (string) ( $st['key'] ?? '' ) );
	$label     = sanitize_text_field( (string) ( $st['label'] ?? $key ) );
	$duration  = (int) ( $st['default_duration'] ?? 0 );
	$location  = sanitize_key( (string) ( $st['location_type'] ?? 'any' ) );
	$window    = mankai_portal_session_type_normalize_offering_window( $st['offering_window'] ?? '' );
	$color_key = function_exists( 'mankai_portal_sanitize_session_type_color' ) ? mankai_portal_sanitize_session_type_color( $st['color'] ?? '' ) : sanitize_key( (string) ( $st['color'] ?? '' ) );
	$known     = '' !== $color_key && isset( $ctx['colors'][ $color_key ] );
	return array(
		'key'         => $key,
		'label'       => $label,
		'tagline'     => sanitize_text_field( (string) ( $st['tagline'] ?? '' ) ),
		'active'      => ! isset( $st['active'] ) || ! empty( $st['active'] ),
		'edit_url'    => mankai_admin_portal_url( 'session-types', array( 'cp_edit_st' => $key ) ),
		'color'       => array(
			'key'   => $color_key,
			'hex'   => $known ? (string) $ctx['colors'][ $color_key ]['hex'] : '',
			'label' => $known ? (string) $ctx['colors'][ $color_key ]['label'] : '',
		),
		'offering'    => array(
			'key'   => $window,
			'label' => $ctx['windows'][ $window ] ?? $ctx['windows']['year_round'],
			'tone'  => 'seasonal' === $window ? 'warning' : ( 'limited_time' === $window ? 'accent' : 'success' ),
		),
		'price'       => array(
			'main' => $ctx['cur_sym'] . number_format( (float) mankai_portal_admin_session_types_listed_price( $st ), 0 ),
			'sub'  => mankai_portal_admin_session_types_price_caption( $st, $ctx['cur_sym'] ),
		),
		'duration'    => $duration ? mankai_portal_st_duration_label( $duration ) : '-',
		'location'    => $ctx['locations'][ $location ] ?? ucwords( str_replace( '_', ' ', $location ) ),
		'booking_url' => ( '' !== $key && function_exists( 'mankai_fb_get_booking_url' ) ) ? (string) mankai_fb_get_booking_url( $key ) : '',
	);
}

/**
 * The notice the list shows after a save, an archive or a delete (its `cp_st_saved` address flag).
 *
 * @param string $flag The flag: archived, deleted, or anything else for "saved".
 * @return string
 */
function mankai_portal_admin_session_types_saved_message( $flag ) {
	if ( 'archived' === $flag ) {
		return __( 'Session type archived. Existing sessions keep it; find it under Session Types → Archive.', 'mankai-crm' );
	}
	if ( 'deleted' === $flag ) {
		return __( 'Session type deleted.', 'mankai-crm' );
	}
	return __( 'Session type saved.', 'mankai-crm' );
}

/**
 * The More menu's links, in menu order: Archives, Categories, and what modules add through the filter.
 *
 * @return array<int,array{url:string,label:string,icon?:string}>
 */
function mankai_session_types_list_more_links() {
	$links = array(
		array(
			'url'   => mankai_session_type_archive_admin_url(),
			'label' => __( 'Archives', 'mankai-crm' ),
			'icon'  => 'archive',
		),
		array(
			'url'   => mankai_session_type_categories_admin_url(),
			'label' => __( 'Categories', 'mankai-crm' ),
			'icon'  => 'categories',
		),
	);
	/**
	 * The Session types page's More menu links (the To-do checklists module adds To-do templates).
	 *
	 * @param array<int,array{url:string,label:string,icon?:string}> $links Links, in menu order.
	 */
	$links = apply_filters( 'mankai_session_types_list_more_links', $links );
	return is_array( $links ) ? $links : array();
}
