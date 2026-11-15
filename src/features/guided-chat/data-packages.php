<?php
/**
 * Guided chat data layer: the session types a visitor can book, as packages.
 *
 * The same rows the booking page lists: archived and switched-off types are never shown, a type whose offering
 * window has ended is not shown, and the studio's currency formats every price. Nothing is copied into the chat;
 * add a session type and it appears.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A session type's display name.
 *
 * @param array<string,mixed> $st Session type row.
 * @return string
 */
function mankai_gchat_type_name( array $st ) {
	$name = trim( (string) ( $st['label'] ?? '' ) );
	if ( '' === $name ) {
		$name = ucwords( str_replace( '_', ' ', (string) ( $st['key'] ?? '' ) ) );
	}
	return $name;
}

/**
 * Whether the type's offering window has ended (a seasonal or limited-time type after its last day).
 *
 * @param array<string,mixed> $st    Session type row.
 * @param string              $today Y-m-d.
 * @return bool
 */
function mankai_gchat_type_window_ended( array $st, $today ) {
	$as_booked = function_exists( 'mankai_bf_session_type_for_booking' ) ? mankai_bf_session_type_for_booking( $st ) : $st;
	$end       = (string) ( $as_booked['offering_end'] ?? '' );
	return '' !== $end && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end ) && strcmp( $end, $today ) < 0;
}

/**
 * The session types a visitor can book right now, in the studio's order, as booking reads them.
 *
 * @return array<int,array<string,mixed>> Session type rows with a non-empty `key`.
 */
function mankai_gchat_bookable_types() {
	mankai_gchat_load_booking_engine();
	$types = function_exists( 'mankai_portal_get_session_types_list' ) ? mankai_portal_get_session_types_list() : array();
	$today = mankai_gchat_today();
	$out   = array();
	foreach ( (array) $types as $st ) {
		if ( ! is_array( $st ) ) {
			continue;
		}
		$key = sanitize_key( (string) ( $st['key'] ?? '' ) );
		if ( '' === $key || ! function_exists( 'mankai_bf_session_type_is_active' ) || ! mankai_bf_session_type_is_active( $st ) ) {
			continue;
		}
		if ( mankai_gchat_type_window_ended( $st, $today ) ) {
			continue;
		}
		$st['key'] = $key;
		$out[]     = $st;
	}
	return $out;
}

/**
 * One bookable session type by key, or null when it is archived, switched off or unknown.
 *
 * @param string $key Session type key.
 * @return array<string,mixed>|null
 */
function mankai_gchat_bookable_type( $key ) {
	$key = sanitize_key( (string) $key );
	foreach ( mankai_gchat_bookable_types() as $st ) {
		if ( $st['key'] === $key ) {
			return $st;
		}
	}
	return null;
}

/**
 * The studio's session categories that hold a bookable type, sorted the way the booking page sorts them, so a visitor
 * can choose a category first and then a type in it.
 *
 * Types with no category (or a category that is switched off) sit under a plain "Other" choice, which only shows
 * beside real categories. With fewer than two choices there is nothing to choose first: the groups come back empty and
 * the chat goes straight to the types.
 *
 * @param array<int,array<string,mixed>> $types Bookable session type rows (mankai_gchat_bookable_types()).
 * @return array{groups:array<int,array{key:string,label:string}>,of:array<string,string>} `of` maps a type key to its group key ('' is Other).
 */
function mankai_gchat_type_groups( array $types ) {
	$none = array(
		'groups' => array(),
		'of'     => array(),
	);
	if ( ! function_exists( 'mankai_session_type_categories' ) || ! function_exists( 'mankai_session_type_group_rows' ) ) {
		return $none;
	}
	$sorted = mankai_session_type_group_rows( $types, mankai_session_type_categories( true ), true );
	$out    = $none;
	foreach ( $sorted['rows'] as $row ) {
		$key = (string) $row['category']['key'];
		foreach ( $row['types'] as $st ) {
			$out['of'][ (string) $st['key'] ] = $key;
		}
		if ( $row['types'] ) {
			$out['groups'][] = array(
				'key'   => $key,
				'label' => sanitize_text_field( (string) $row['category']['name'] ),
			);
		}
	}
	if ( $out['groups'] && $sorted['uncategorised'] ) {
		$out['groups'][] = array(
			'key'   => '',
			'label' => __( 'Other', 'mankai-crm' ),
		);
	}
	return count( $out['groups'] ) > 1 ? $out : $none;
}

/**
 * The bookable session types as choices, each with the group it sits in, and the groups to choose from first.
 *
 * @return array{types:array<int,array{key:string,label:string,group:string}>,groups:array<int,array{key:string,label:string}>}
 */
function mankai_gchat_type_choices() {
	$types  = mankai_gchat_bookable_types();
	$groups = mankai_gchat_type_groups( $types );
	$out    = array();
	foreach ( $types as $st ) {
		$out[] = array(
			'key'   => (string) $st['key'],
			'label' => sanitize_text_field( mankai_gchat_type_name( $st ) ),
			'group' => $groups['of'][ (string) $st['key'] ] ?? '',
		);
	}
	return array(
		'types'  => $out,
		'groups' => $groups['groups'],
	);
}

/**
 * The booking page link for a session type, with the day (and time) the visitor chose and the hold token.
 *
 * @param string $type_key Session type key (empty for the booking page's own picker).
 * @param string $date     Y-m-d, or empty.
 * @param string $time     H:i, or empty.
 * @param string $hold     Signed hold token (hold.php), or empty.
 * @return string
 */
function mankai_gchat_book_url( $type_key = '', $date = '', $time = '', $hold = '' ) {
	$url  = function_exists( 'mankai_fb_get_booking_url' ) ? (string) mankai_fb_get_booking_url( sanitize_key( (string) $type_key ) ) : home_url( '/book/' );
	$args = array();
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $date ) ) {
		$args['date'] = $date;
		if ( preg_match( '/^\d{1,2}:\d{2}$/', (string) $time ) ) {
			$args['time'] = $time;
		}
	}
	if ( '' !== (string) $hold ) {
		$args['hold'] = (string) $hold;
	}
	return $args ? add_query_arg( $args, $url ) : $url;
}

/**
 * The lines of what a package includes, short enough for a card.
 *
 * @param array<string,mixed> $st Session type row.
 * @return string[]
 */
function mankai_gchat_package_lines( array $st ) {
	$lines  = function_exists( 'mankai_package_text_lines' ) ? mankai_package_text_lines( (string) ( $st['deliverables_included'] ?? '' ) ) : array();
	$images = function_exists( 'mankai_portal_session_type_included_images' ) ? (int) mankai_portal_session_type_included_images( $st ) : 0;
	// The studio often writes the count into its own list too; say it once.
	$counted = (bool) preg_grep( '/' . $images . '.*images?/i', $lines );
	if ( $images > 0 && ! $counted ) {
		/* translators: %d: number of edited images included in the package. */
		array_unshift( $lines, sprintf( _n( '%d edited image', '%d edited images', $images, 'mankai-crm' ), $images ) );
	}
	return array_slice( array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $lines ) ) ) ), 0, 6 );
}

/**
 * The add-ons a package offers, with prices.
 *
 * Reads the type as booking reads it, so add-ons a studio's plan does not include stay out.
 *
 * @param array<string,mixed> $st Session type row.
 * @return string[] "Label (price)" strings.
 */
function mankai_gchat_package_addons( array $st ) {
	$as_booked = function_exists( 'mankai_bf_session_type_for_booking' ) ? mankai_bf_session_type_for_booking( $st ) : $st;
	$out       = array();
	foreach ( (array) ( $as_booked['addon_items'] ?? array() ) as $addon ) {
		$label = is_array( $addon ) ? trim( (string) ( $addon['label'] ?? '' ) ) : '';
		if ( '' === $label ) {
			continue;
		}
		$price = function_exists( 'mankai_fb_booking_picker_price_label' ) ? mankai_fb_booking_picker_price_label( $addon['price'] ?? 0 ) : '';
		$out[] = '' !== $price ? sanitize_text_field( $label ) . ' (' . $price . ')' : sanitize_text_field( $label );
	}
	return array_slice( $out, 0, 8 );
}

/**
 * The packages a visitor can book, ready to show.
 *
 * @return array<int,array{key:string,name:string,tagline:string,price:string,duration:string,lines:string[],addons:string[],url:string}>
 */
function mankai_gchat_packages() {
	$out = array();
	foreach ( mankai_gchat_bookable_types() as $st ) {
		$minutes = (int) ( $st['default_duration'] ?? 0 );
		$out[]   = array(
			'key'      => (string) $st['key'],
			'name'     => sanitize_text_field( mankai_gchat_type_name( $st ) ),
			'tagline'  => sanitize_text_field( (string) ( $st['tagline'] ?? '' ) ),
			'price'    => function_exists( 'mankai_fb_booking_picker_price_label' ) ? mankai_fb_booking_picker_price_label( $st['base_price'] ?? 0 ) : '',
			'duration' => ( $minutes > 0 && function_exists( 'mankai_portal_duration_words' ) ) ? mankai_portal_duration_words( $minutes ) : '',
			'lines'    => mankai_gchat_package_lines( $st ),
			'addons'   => mankai_gchat_package_addons( $st ),
			'url'      => mankai_gchat_book_url( (string) $st['key'] ),
		);
	}
	return $out;
}

/**
 * Loads the booking engine (the public booking page's slot check and session type rules), which is loaded on demand.
 *
 * Safe to call again and again.
 *
 * @return void
 */
function mankai_gchat_load_booking_engine() {
	if ( ! function_exists( 'mankai_bf_validate_booking_slot' ) && function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'portal/booking-form.php' );
	}
}
