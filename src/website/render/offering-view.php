<?php
/**
 * Offering package data helpers shared by the index cards and the /book/
 * services page.
 *
 * D14 (2026-09-15): the offering single is retired, so the band renderers that
 * only it used (story, gallery, packages, meta, FAQ) are gone. What remains is
 * the data layer: package rows resolved against session types, plus the thin
 * aliases older callers still use around features/session-types/package-card.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Split stored package copy into list lines.
 *
 * @param mixed $text Raw textarea or sentence.
 * @return array<int,string>
 */
function mankai_website_package_text_lines( $text ) {
	return mankai_package_text_lines( $text );
}


/**
 * Optional add-on lines: structured catalog first, then the add_ons textarea.
 *
 * @param array<string,mixed>|null $st Session type.
 * @return array<int,string>
 */
function mankai_website_package_addon_lines( $st ) {
	return mankai_session_type_addon_lines( $st );
}


/**
 * Keys that may identify the same session type.
 *
 * @param string $key Session type key.
 * @return array<int,string>
 */
function mankai_website_session_type_key_aliases( $key ) {
	return mankai_session_type_key_aliases( $key );
}

/**
 * Authored package display rows keyed by session_type_key.
 *
 * @param int $post_id Offering ID.
 * @return array<string,array<string,string>>
 */
function mankai_website_offering_package_details( $post_id ) {
	$post_id = function_exists( 'absint' ) ? absint( $post_id ) : abs( (int) $post_id );
	$out     = array();
	if ( $post_id < 1 || ! function_exists( 'get_post_meta' ) ) {
		return $out;
	}
	$sources = array(
		get_post_meta( $post_id, '_mankai_package_details', true ),
		get_post_meta( $post_id, '_mankai_st_packages', true ),
	);
	foreach ( $sources as $raw ) {
		$rows = $raw ? ( function_exists( 'maybe_unserialize' ) ? maybe_unserialize( $raw ) : $raw ) : array();
		if ( ! is_array( $rows ) ) {
			continue;
		}
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) ( $row['session_type_key'] ?? '' ) ) : (string) ( $row['session_type_key'] ?? '' );
			if ( '' === $key ) {
				continue;
			}
			if ( ! isset( $out[ $key ] ) ) {
				$out[ $key ] = array(
					'name'     => '',
					'included' => '',
					'addons'   => '',
					'price'    => '',
					'desc'     => '',
				);
			}
			foreach ( array( 'name', 'included', 'addons', 'price', 'desc' ) as $field ) {
				$val = isset( $row[ $field ] ) ? trim( (string) $row[ $field ] ) : '';
				if ( '' !== $val && '' === $out[ $key ][ $field ] ) {
					$out[ $key ][ $field ] = $val;
				}
			}
		}
	}
	return $out;
}


/**
 * Add-on lines for one package card: authored copy first, then the catalog.
 *
 * The catalog half comes from the add-ons module, so without it the authored lines are all there is: never a
 * priced list a client cannot pick at booking.
 *
 * @param array<string,mixed>|null $detail Authored row for this session type.
 * @param array<string,mixed>|null $st     Session type.
 * @return array<int,string>
 */
function mankai_website_offering_package_addon_lines( $detail, $st ) {
	$detail = is_array( $detail ) ? $detail : array();
	if ( ! empty( $detail['addons'] ) ) {
		$lines = mankai_website_package_text_lines( $detail['addons'] );
		if ( $lines ) {
			return $lines;
		}
	}
	if ( function_exists( 'mankai_session_addons_offered' ) && ! mankai_session_addons_offered() ) {
		return array();
	}
	return mankai_website_package_addon_lines( $st );
}

/**
 * Package cards for one offering. URLs come only from mankai_website_view_package_book_url().
 *
 * @param int $post_id Offering ID.
 * @return array<int,array<string,mixed>>
 */
function mankai_website_offering_package_card_rows( $post_id ) {
	$post_id = function_exists( 'absint' ) ? absint( $post_id ) : abs( (int) $post_id );
	if ( $post_id < 1 || ! function_exists( 'mankai_website_session_get_st_package_rows' ) ) {
		return array();
	}
	$rows = mankai_website_session_get_st_package_rows( $post_id );
	if ( ! $rows ) {
		return array();
	}

	$by_key = array();
	if ( function_exists( 'mankai_website_get_portal_session_types' ) ) {
		foreach ( mankai_website_get_portal_session_types() as $st ) {
			if ( ! is_array( $st ) ) {
				continue;
			}
			$k = function_exists( 'sanitize_key' ) ? sanitize_key( $st['key'] ?? '' ) : (string) ( $st['key'] ?? '' );
			if ( '' !== $k ) {
				$by_key[ $k ] = $st;
			}
		}
	}

	$details = mankai_website_offering_package_details( $post_id );
	$cards   = array();
	foreach ( $rows as $row ) {
		$key = function_exists( 'sanitize_key' ) ? sanitize_key( $row['session_type_key'] ?? '' ) : (string) ( $row['session_type_key'] ?? '' );
		if ( '' === $key ) {
			continue;
		}
		$st = array();
		foreach ( mankai_website_session_type_key_aliases( $key ) as $alias ) {
			if ( isset( $by_key[ $alias ] ) && is_array( $by_key[ $alias ] ) ) {
				$st = $by_key[ $alias ];
				break;
			}
		}
		if ( $st && function_exists( 'mankai_website_portal_session_type_is_active' ) && ! mankai_website_portal_session_type_is_active( $st ) ) {
			continue;
		}
		if ( $st && isset( $st['active'] ) && empty( $st['active'] ) ) {
			continue;
		}
		if ( $st && ! empty( $st['archived'] ) ) {
			continue;
		}
		$detail = isset( $details[ $key ] ) && is_array( $details[ $key ] ) ? $details[ $key ] : array();

		$book_key = $key;
		if ( function_exists( 'mankai_website_get_portal_session_types' ) ) {
			foreach ( mankai_website_session_type_key_aliases( $key ) as $alias ) {
				if ( isset( $by_key[ $alias ] ) ) {
					$book_key = $alias;
					break;
				}
			}
		}

		$image_id = function_exists( 'mankai_website_session_type_image_id' ) ? mankai_website_session_type_image_id( $st ) : 0;
		if ( $image_id < 1 && function_exists( 'mankai_website_session_type_offering_image_id' ) ) {
			$image_id = mankai_website_session_type_offering_image_id( $key );
		}
		if ( $image_id < 1 && function_exists( 'get_post_thumbnail_id' ) ) {
			$image_id = function_exists( 'absint' ) ? absint( get_post_thumbnail_id( $post_id ) ) : (int) get_post_thumbnail_id( $post_id );
		}

		// The offering's own precedence rules and its own booking-link shape ride
		// in as overrides; everything else is the shared session-type card.
		$overrides = array(
			'url'       => function_exists( 'mankai_website_view_package_book_url' )
				? (string) mankai_website_view_package_book_url( $book_key )
				: '',
			'image_id'  => $image_id,
			'addons'    => mankai_website_offering_package_addon_lines( $detail, $st ),
			'highlight' => ! empty( $row['highlight'] ),
		);
		foreach ( array( 'name', 'price', 'desc' ) as $field ) {
			$authored = isset( $detail[ $field ] ) ? trim( (string) $detail[ $field ] ) : '';
			if ( '' !== $authored ) {
				$overrides[ $field ] = $authored;
			}
		}
		if ( ! empty( $detail['included'] ) ) {
			$authored_included = mankai_website_package_text_lines( $detail['included'] );
			if ( $authored_included ) {
				$overrides['included'] = $authored_included;
			}
		}

		// The row's key wins over the session type's: an alias row still books
		// and labels itself under the key the offering authored.
		$type_row        = is_array( $st ) ? $st : array();
		$type_row['key'] = $key;

		$cards[] = mankai_session_type_package_card_data( $type_row, $overrides );
	}

	return $cards;
}
