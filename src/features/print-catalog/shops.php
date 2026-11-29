<?php
/**
 * Print shops option, migration from the legacy catalog, and compiled line price.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_OPT_PRINT_SHOPS' ) ) {
	define( 'MANKAI_PORTAL_OPT_PRINT_SHOPS', 'mankai_portal_print_shops' );
}

/**
 * Build shop rows from a legacy catalog array. Pure: no option writes.
 *
 * @param array<string,mixed> $catalog Catalog blob.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_print_shops_build_from_catalog( $catalog ) {
	if ( ! is_array( $catalog ) ) {
		return array();
	}

	$types   = isset( $catalog['product_types'] ) && is_array( $catalog['product_types'] ) ? $catalog['product_types'] : array();
	$sizes   = isset( $catalog['sizes'] ) && is_array( $catalog['sizes'] ) ? $catalog['sizes'] : array();
	$groups  = isset( $catalog['variation_groups'] ) && is_array( $catalog['variation_groups'] ) ? $catalog['variation_groups'] : array();
	$pricing = isset( $catalog['pricing'] ) && is_array( $catalog['pricing'] ) ? $catalog['pricing'] : array();
	$pcurr   = isset( $catalog['pricing_currency'] ) && is_array( $catalog['pricing_currency'] ) ? $catalog['pricing_currency'] : array();

	$size_keys = array();
	foreach ( $sizes as $sz ) {
		if ( ! is_array( $sz ) ) {
			continue;
		}
		$key = isset( $sz['key'] ) ? (string) $sz['key'] : '';
		if ( '' !== $key ) {
			$size_keys[ $key ] = true;
		}
	}

	$shops = array();
	foreach ( $types as $type ) {
		if ( ! is_array( $type ) || empty( $type['enabled'] ) ) {
			continue;
		}
		$type_key = isset( $type['key'] ) ? (string) $type['key'] : '';
		if ( '' === $type_key ) {
			continue;
		}

		$has_positive = false;
		foreach ( $sizes as $sz ) {
			if ( ! is_array( $sz ) ) {
				continue;
			}
			$sk = isset( $sz['key'] ) ? (string) $sz['key'] : '';
			if ( '' === $sk ) {
				continue;
			}
			$pk = $type_key . '__' . $sk;
			if ( isset( $pricing[ $pk ] ) && (float) $pricing[ $pk ] > 0 ) {
				$has_positive = true;
				break;
			}
		}
		if ( ! $has_positive ) {
			continue;
		}

		$seen_keys  = array();
		$seen_wh    = array();
		$shop_sizes = array();
		$pos_curs   = array();

		foreach ( $sizes as $sz ) {
			if ( ! is_array( $sz ) ) {
				continue;
			}
			$sk = isset( $sz['key'] ) ? (string) $sz['key'] : '';
			if ( '' === $sk ) {
				continue;
			}
			if ( isset( $seen_keys[ $sk ] ) ) {
				continue;
			}
			$seen_keys[ $sk ] = true;

			$w  = isset( $sz['width'] ) ? (int) $sz['width'] : 0;
			$h  = isset( $sz['height'] ) ? (int) $sz['height'] : 0;
			$wh = $w . 'x' . $h;
			if ( isset( $seen_wh[ $wh ] ) ) {
				continue;
			}

			$pk    = $type_key . '__' . $sk;
			$price = isset( $pricing[ $pk ] ) ? (float) $pricing[ $pk ] : 0.0;
			if ( $price <= 0 ) {
				continue;
			}

			$seen_wh[ $wh ] = true;
			$label          = isset( $sz['label'] ) ? (string) $sz['label'] : ( $w . 'x' . $h );
			$shop_sizes[]   = array(
				'id'      => $sk,
				'w'       => $w,
				'h'       => $h,
				'price'   => $price,
				'enabled' => ! empty( $sz['enabled'] ),
				'label'   => $label,
			);
			$code           = isset( $pcurr[ $pk ] ) ? strtoupper( (string) $pcurr[ $pk ] ) : '';
			if ( '' !== $code ) {
				$pos_curs[] = $code;
			}
		}

		$site_cur = function_exists( 'mankai_portal_print_catalog_entry_currency' )
			? (string) mankai_portal_print_catalog_entry_currency()
			: 'USD';
		$unique   = array_values( array_unique( $pos_curs ) );
		if ( 1 === count( $unique ) ) {
			$currency = $unique[0];
		} else {
			$currency = $site_cur;
			foreach ( $shop_sizes as $i => $row ) {
				$pk   = $type_key . '__' . $row['id'];
				$code = isset( $pcurr[ $pk ] ) ? strtoupper( (string) $pcurr[ $pk ] ) : '';
				if ( '' !== $code && $code !== $currency ) {
					$shop_sizes[ $i ]['enabled'] = false;
				}
			}
		}

		$finishes = array();
		$frames   = array();
		foreach ( $groups as $vg ) {
			if ( ! is_array( $vg ) ) {
				continue;
			}
			$kind    = isset( $vg['group_kind'] ) ? (string) $vg['group_kind'] : '';
			$applies = isset( $vg['applies_to'] ) && is_array( $vg['applies_to'] ) ? $vg['applies_to'] : array();
			if ( ! in_array( $type_key, $applies, true ) ) {
				continue;
			}
			$options = isset( $vg['options'] ) && is_array( $vg['options'] ) ? $vg['options'] : array();
			foreach ( $options as $opt ) {
				if ( ! is_array( $opt ) ) {
					continue;
				}
				$ok = isset( $opt['key'] ) ? (string) $opt['key'] : '';
				if ( '' === $ok ) {
					continue;
				}
				$name = isset( $opt['label'] ) ? (string) $opt['label'] : $ok;
				if ( 'finish' === $kind ) {
					$finishes[] = array(
						'id'    => $ok,
						'name'  => $name,
						'extra' => 0.0,
					);
				} elseif ( 'frame' === $kind ) {
					$color    = isset( $opt['border_color'] ) ? (string) $opt['border_color'] : '';
					$width    = isset( $opt['border_width'] ) ? (int) $opt['border_width'] : 0;
					$frames[] = array(
						'id'    => $ok,
						'name'  => $name,
						'extra' => 0.0,
						'color' => $color,
						'width' => $width,
					);
				}
			}
		}

		$shops[] = array(
			'id'          => 'shop_' . $type_key,
			'name'        => isset( $type['label'] ) ? (string) $type['label'] : $type_key,
			'logo'        => '',
			'eta'         => '',
			'base'        => 0.0,
			'note'        => '',
			'enabled'     => true,
			'currency'    => $currency,
			'legacy_type' => $type_key,
			'sizes'       => $shop_sizes,
			'finishes'    => $finishes,
			'frames'      => $frames,
		);
	}

	return $shops;
}

/**
 * Stored shops payload, migrating once when the option is missing.
 *
 * @return array<string,mixed>
 */
function mankai_portal_print_shops_payload() {
	$stored = get_option( MANKAI_PORTAL_OPT_PRINT_SHOPS, false );
	if ( ! is_array( $stored ) ) {
		$catalog = function_exists( 'mankai_portal_get_print_catalog' ) ? mankai_portal_get_print_catalog() : array();
		$stored  = array(
			'schema'      => 2,
			'migrated_at' => time(),
			'shops'       => mankai_portal_print_shops_build_from_catalog( is_array( $catalog ) ? $catalog : array() ),
			'retired_ids' => array(),
		);
		update_option( MANKAI_PORTAL_OPT_PRINT_SHOPS, $stored, false );
	}
	if ( ! isset( $stored['shops'] ) || ! is_array( $stored['shops'] ) ) {
		$stored['shops'] = array();
	}
	if ( ! isset( $stored['retired_ids'] ) || ! is_array( $stored['retired_ids'] ) ) {
		$stored['retired_ids'] = array();
	}
	return $stored;
}

/**
 * All shops.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_print_shops() {
	$payload = mankai_portal_print_shops_payload();
	return array_values( $payload['shops'] );
}

/**
 * One shop or null.
 *
 * @param string $id Shop id.
 * @return array<string,mixed>|null
 */
function mankai_portal_print_shop( $id ) {
	$id = (string) $id;
	if ( '' === $id ) {
		return null;
	}
	foreach ( mankai_portal_print_shops() as $shop ) {
		if ( is_array( $shop ) && (string) ( $shop['id'] ?? '' ) === $id ) {
			return $shop;
		}
	}
	return null;
}

/**
 * Sizes offered to clients.
 *
 * @param array<string,mixed> $shop Shop.
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_print_shop_offered_sizes( $shop ) {
	if ( ! is_array( $shop ) || empty( $shop['sizes'] ) || ! is_array( $shop['sizes'] ) ) {
		return array();
	}
	$out = array();
	foreach ( $shop['sizes'] as $size ) {
		if ( ! is_array( $size ) ) {
			continue;
		}
		if ( ! empty( $size['enabled'] ) && (float) ( $size['price'] ?? 0 ) > 0 ) {
			$out[] = $size;
		}
	}
	return $out;
}

/**
 * Whether staff marked the shop Active. Missing key stays on so migrated shops stay live.
 *
 * @param array<string,mixed> $shop Shop.
 * @return bool
 */
function mankai_portal_print_shop_is_enabled( $shop ) {
	if ( ! is_array( $shop ) ) {
		return false;
	}
	if ( ! array_key_exists( 'enabled', $shop ) ) {
		return true;
	}
	return ! empty( $shop['enabled'] );
}

/**
 * Whether the shop currency matches the site catalog currency.
 *
 * @param array<string,mixed> $shop Shop.
 * @return bool
 */
function mankai_portal_print_shop_currency_ok( $shop ) {
	if ( ! is_array( $shop ) ) {
		return false;
	}
	$site = function_exists( 'mankai_portal_print_catalog_entry_currency' )
		? (string) mankai_portal_print_catalog_entry_currency()
		: 'USD';
	return strtoupper( (string) ( $shop['currency'] ?? '' ) ) === $site;
}

/**
 * Shops a client may order from.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_portal_print_offered_shops() {
	$out = array();
	foreach ( mankai_portal_print_shops() as $shop ) {
		if ( ! is_array( $shop ) ) {
			continue;
		}
		if ( ! mankai_portal_print_shop_is_enabled( $shop ) ) {
			continue;
		}
		if ( count( mankai_portal_print_shop_offered_sizes( $shop ) ) < 1 ) {
			continue;
		}
		if ( ! mankai_portal_print_shop_currency_ok( $shop ) ) {
			continue;
		}
		$out[] = $shop;
	}
	return $out;
}

/**
 * Human validation messages. Empty list means the shop may be saved.
 *
 * @param array<string,mixed> $shop Shop.
 * @return array<int,string>
 */
function mankai_portal_print_shop_validate( $shop ) {
	$messages = array();
	if ( ! is_array( $shop ) ) {
		return array( __( 'Name is required', 'mankai-crm' ) );
	}
	$name = trim( (string) ( $shop['name'] ?? '' ) );
	if ( '' === $name ) {
		$messages[] = __( 'Name is required', 'mankai-crm' );
	}
	if ( (float) ( $shop['base'] ?? 0 ) < 0 ) {
		$messages[] = __( 'Base must be 0 or more', 'mankai-crm' );
	}

	$seen_wh = array();
	$sizes   = isset( $shop['sizes'] ) && is_array( $shop['sizes'] ) ? $shop['sizes'] : array();
	foreach ( $sizes as $size ) {
		if ( ! is_array( $size ) ) {
			continue;
		}
		$w = isset( $size['w'] ) ? $size['w'] : ( $size['width'] ?? 0 );
		$h = isset( $size['h'] ) ? $size['h'] : ( $size['height'] ?? 0 );
		if ( ! is_numeric( $w ) || ! is_numeric( $h ) || (int) $w < 1 || (int) $h < 1 || (int) $w != $w || (int) $h != $h ) {
			$messages[] = __( 'A size must have width and height of at least 1', 'mankai-crm' );
			continue;
		}
		$w     = (int) $w;
		$h     = (int) $h;
		$label = $w . 'x' . $h;
		$wh    = $label;
		if ( isset( $seen_wh[ $wh ] ) ) {
			$messages[] = sprintf( /* translators: %s: a print size such as 8x10 */ __( '%s is a duplicate size', 'mankai-crm' ), $label );
		}
		$seen_wh[ $wh ] = true;
		$price          = (float) ( $size['price'] ?? 0 );
		if ( $price < 0 ) {
			$messages[] = sprintf( /* translators: %s: a print size such as 8x10 */ __( 'Price for %s must be 0 or more', 'mankai-crm' ), $label );
		}
		if ( ! empty( $size['enabled'] ) && $price <= 0 ) {
			$messages[] = sprintf( /* translators: %s: a print size such as 8x10 */ __( '%s is on but has no price', 'mankai-crm' ), $label );
		}
	}

	$finishes = isset( $shop['finishes'] ) && is_array( $shop['finishes'] ) ? $shop['finishes'] : array();
	foreach ( $finishes as $finish ) {
		if ( ! is_array( $finish ) ) {
			continue;
		}
		$fname = trim( (string) ( $finish['name'] ?? '' ) );
		if ( (float) ( $finish['extra'] ?? 0 ) < 0 ) {
			$messages[] = sprintf( /* translators: %s: the name of a print finish */ __( '%s extra must be 0 or more', 'mankai-crm' ), '' !== $fname ? $fname : __( 'Finish', 'mankai-crm' ) );
		}
	}

	$frames = isset( $shop['frames'] ) && is_array( $shop['frames'] ) ? $shop['frames'] : array();
	foreach ( $frames as $frame ) {
		if ( ! is_array( $frame ) ) {
			continue;
		}
		$fname = trim( (string) ( $frame['name'] ?? '' ) );
		$who   = '' !== $fname ? $fname : __( 'Frame', 'mankai-crm' );
		if ( (float) ( $frame['extra'] ?? 0 ) < 0 ) {
			$messages[] = sprintf( /* translators: %s: the name of a print frame */ __( '%s extra must be 0 or more', 'mankai-crm' ), $who );
		}
		$color = (string) ( $frame['color'] ?? '' );
		if ( ! preg_match( '/^#[0-9a-fA-F]{6}$/', $color ) ) {
			$messages[] = sprintf( /* translators: %s: the name of a print frame */ __( '%s color must be #rrggbb', 'mankai-crm' ), $who );
		}
		$width = $frame['width'] ?? 0;
		if ( ! is_numeric( $width ) || (int) $width < 0 || (int) $width > 20 || (int) $width != $width ) {
			$messages[] = sprintf( /* translators: %s: the name of a print frame */ __( '%s border width must be 0-20', 'mankai-crm' ), $who );
		}
	}

	return $messages;
}

/**
 * New prefixed id that is not already used or retired.
 *
 * @param string             $prefix Prefix including trailing underscore.
 * @param array<string,true> $used   Used ids.
 * @return string
 */
function mankai_portal_print_shop_fresh_id( $prefix, array $used ) {
	do {
		$id = $prefix . bin2hex( random_bytes( 4 ) );
	} while ( isset( $used[ $id ] ) );
	return $id;
}

/**
 * Collect ids that must not be issued again.
 *
 * @param array<string,mixed> $payload Option payload.
 * @return array<string,true>
 */
function mankai_portal_print_shop_reserved_ids( $payload ) {
	$used = array();
	foreach ( (array) ( $payload['retired_ids'] ?? array() ) as $id ) {
		$used[ (string) $id ] = true;
	}
	foreach ( (array) ( $payload['shops'] ?? array() ) as $shop ) {
		if ( ! is_array( $shop ) ) {
			continue;
		}
		$used[ (string) ( $shop['id'] ?? '' ) ] = true;
		foreach ( array( 'sizes', 'finishes', 'frames' ) as $list ) {
			if ( empty( $shop[ $list ] ) || ! is_array( $shop[ $list ] ) ) {
				continue;
			}
			foreach ( $shop[ $list ] as $row ) {
				if ( is_array( $row ) && isset( $row['id'] ) && '' !== (string) $row['id'] ) {
					$used[ (string) $row['id'] ] = true;
				}
			}
		}
	}
	unset( $used[''] );
	return $used;
}

/**
 * Normalise a posted shop. New shops never keep a client-sent id.
 *
 * @param array<string,mixed> $raw Posted shop.
 * @return array<string,mixed>
 */
function mankai_portal_print_shop_sanitize( $raw ) {
	if ( ! is_array( $raw ) ) {
		$raw = array();
	}
	$payload  = function_exists( 'get_option' ) ? mankai_portal_print_shops_payload() : array(
		'shops'       => array(),
		'retired_ids' => array(),
	);
	$used     = mankai_portal_print_shop_reserved_ids( $payload );
	$incoming = isset( $raw['id'] ) ? (string) $raw['id'] : '';
	$existing = ( '' !== $incoming ) ? mankai_portal_print_shop( $incoming ) : null;
	$is_new   = ! is_array( $existing );

	if ( $is_new ) {
		$id = mankai_portal_print_shop_fresh_id( 'shop_', $used );
	} else {
		$id = (string) $existing['id'];
	}
	$used[ $id ] = true;

	$keep_size   = array();
	$keep_finish = array();
	$keep_frame  = array();
	if ( is_array( $existing ) ) {
		foreach ( (array) ( $existing['sizes'] ?? array() ) as $row ) {
			if ( is_array( $row ) && isset( $row['id'] ) ) {
				$keep_size[ (string) $row['id'] ] = true;
			}
		}
		foreach ( (array) ( $existing['finishes'] ?? array() ) as $row ) {
			if ( is_array( $row ) && isset( $row['id'] ) ) {
				$keep_finish[ (string) $row['id'] ] = true;
			}
		}
		foreach ( (array) ( $existing['frames'] ?? array() ) as $row ) {
			if ( is_array( $row ) && isset( $row['id'] ) ) {
				$keep_frame[ (string) $row['id'] ] = true;
			}
		}
	}

	$sizes = array();
	foreach ( isset( $raw['sizes'] ) && is_array( $raw['sizes'] ) ? $raw['sizes'] : array() as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$sid = isset( $row['id'] ) ? (string) $row['id'] : '';
		if ( '' === $sid || ! isset( $keep_size[ $sid ] ) ) {
			$sid = mankai_portal_print_shop_fresh_id( 's_', $used );
		}
		$used[ $sid ] = true;
		$w            = isset( $row['w'] ) ? $row['w'] : ( $row['width'] ?? 0 );
		$h            = isset( $row['h'] ) ? $row['h'] : ( $row['height'] ?? 0 );
		$w            = is_numeric( $w ) ? (int) $w : 0;
		$h            = is_numeric( $h ) ? (int) $h : 0;
		$label        = isset( $row['label'] ) ? sanitize_text_field( (string) $row['label'] ) : '';
		if ( '' === $label ) {
			$label = ( $w > 0 && $h > 0 ) ? ( $w . 'x' . $h ) : '';
		}
		$sizes[] = array(
			'id'      => $sid,
			'w'       => $w,
			'h'       => $h,
			'price'   => round( (float) ( $row['price'] ?? 0 ), 2 ),
			'enabled' => ! empty( $row['enabled'] ),
			'label'   => $label,
		);
	}

	$finishes = array();
	foreach ( isset( $raw['finishes'] ) && is_array( $raw['finishes'] ) ? $raw['finishes'] : array() as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$fid = isset( $row['id'] ) ? (string) $row['id'] : '';
		if ( '' === $fid || ! isset( $keep_finish[ $fid ] ) ) {
			$fid = mankai_portal_print_shop_fresh_id( 'f_', $used );
		}
		$used[ $fid ] = true;
		$finishes[]   = array(
			'id'    => $fid,
			'name'  => sanitize_text_field( (string) ( $row['name'] ?? '' ) ),
			'extra' => round( (float) ( $row['extra'] ?? 0 ), 2 ),
		);
	}

	$frames = array();
	foreach ( isset( $raw['frames'] ) && is_array( $raw['frames'] ) ? $raw['frames'] : array() as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$rid = isset( $row['id'] ) ? (string) $row['id'] : '';
		if ( '' === $rid || ! isset( $keep_frame[ $rid ] ) ) {
			$rid = mankai_portal_print_shop_fresh_id( 'r_', $used );
		}
		$used[ $rid ] = true;
		$color        = strtolower( trim( (string) ( $row['color'] ?? '' ) ) );
		$frames[]     = array(
			'id'    => $rid,
			'name'  => sanitize_text_field( (string) ( $row['name'] ?? '' ) ),
			'extra' => round( (float) ( $row['extra'] ?? 0 ), 2 ),
			'color' => $color,
			'width' => is_numeric( $row['width'] ?? null ) ? (int) $row['width'] : 0,
		);
	}

	$logo = $raw['logo'] ?? '';
	if ( is_numeric( $logo ) && (int) $logo > 0 ) {
		$logo = (int) $logo;
	} else {
		$logo = '';
	}

	if ( array_key_exists( 'enabled', $raw ) ) {
		$enabled = ! empty( $raw['enabled'] ) && '0' !== (string) $raw['enabled'] && 'false' !== (string) $raw['enabled'];
	} elseif ( is_array( $existing ) && array_key_exists( 'enabled', $existing ) ) {
		$enabled = ! empty( $existing['enabled'] );
	} else {
		$enabled = true;
	}

	return array(
		'id'          => $id,
		'name'        => sanitize_text_field( (string) ( $raw['name'] ?? '' ) ),
		'logo'        => $logo,
		'eta'         => sanitize_text_field( (string) ( $raw['eta'] ?? '' ) ),
		'base'        => round( (float) ( $raw['base'] ?? 0 ), 2 ),
		'note'        => sanitize_textarea_field( (string) ( $raw['note'] ?? '' ) ),
		'enabled'     => $enabled,
		'currency'    => strtoupper( trim( (string) ( $raw['currency'] ?? ( is_array( $existing ) ? (string) ( $existing['currency'] ?? '' ) : '' ) ) ) ),
		'legacy_type' => is_array( $existing ) ? (string) ( $existing['legacy_type'] ?? '' ) : '',
		'sizes'       => $sizes,
		'finishes'    => $finishes,
		'frames'      => $frames,
	);
}

/**
 * Whether any money field changed (triggers currency restamp).
 *
 * @param array<string,mixed>|null $old Previous shop.
 * @param array<string,mixed>      $new Sanitized shop.
 * @return bool
 */
function mankai_portal_print_shop_money_changed( $old, $new ) {
	if ( ! is_array( $old ) ) {
		return true;
	}
	if ( round( (float) ( $old['base'] ?? 0 ), 2 ) !== round( (float) ( $new['base'] ?? 0 ), 2 ) ) {
		return true;
	}
	$maps = array(
		'sizes'    => 'price',
		'finishes' => 'extra',
		'frames'   => 'extra',
	);
	foreach ( $maps as $list => $field ) {
		$old_map = array();
		foreach ( (array) ( $old[ $list ] ?? array() ) as $row ) {
			if ( is_array( $row ) && isset( $row['id'] ) ) {
				$old_map[ (string) $row['id'] ] = round( (float) ( $row[ $field ] ?? 0 ), 2 );
			}
		}
		$new_map = array();
		foreach ( (array) ( $new[ $list ] ?? array() ) as $row ) {
			if ( is_array( $row ) && isset( $row['id'] ) ) {
				$new_map[ (string) $row['id'] ] = round( (float) ( $row[ $field ] ?? 0 ), 2 );
			}
		}
		if ( $old_map !== $new_map ) {
			return true;
		}
	}
	return false;
}

/**
 * Sanitize, validate, stamp currency, persist.
 *
 * @param array<string,mixed> $shop Posted shop.
 * @return array<string,mixed>|WP_Error
 */
function mankai_portal_print_shop_save( $shop ) {
	$clean    = mankai_portal_print_shop_sanitize( $shop );
	$messages = mankai_portal_print_shop_validate( $clean );
	if ( $messages ) {
		return new WP_Error( 'cp_print_shop_invalid', implode( "\n", $messages ), $messages );
	}

	$previous = mankai_portal_print_shop( $clean['id'] );
	$had_cur  = is_array( $previous ) && '' !== trim( (string) ( $previous['currency'] ?? '' ) );
	if ( ! $had_cur || mankai_portal_print_shop_money_changed( $previous, $clean ) ) {
		$clean['currency'] = function_exists( 'mankai_portal_print_catalog_entry_currency' )
			? (string) mankai_portal_print_catalog_entry_currency()
			: 'USD';
	} else {
		$clean['currency'] = strtoupper( (string) $previous['currency'] );
	}

	$payload  = mankai_portal_print_shops_payload();
	$replaced = false;
	foreach ( $payload['shops'] as $i => $row ) {
		if ( is_array( $row ) && (string) ( $row['id'] ?? '' ) === $clean['id'] ) {
			$payload['shops'][ $i ] = $clean;
			$replaced               = true;
			break;
		}
	}
	if ( ! $replaced ) {
		$payload['shops'][] = $clean;
	}
	update_option( MANKAI_PORTAL_OPT_PRINT_SHOPS, $payload, false );
	return $clean;
}

/**
 * Remove a shop. Its id is retired and never reused.
 *
 * @param string $id Shop id.
 * @return bool
 */
function mankai_portal_print_shop_delete( $id ) {
	$id      = (string) $id;
	$payload = mankai_portal_print_shops_payload();
	$kept    = array();
	$found   = false;
	foreach ( $payload['shops'] as $row ) {
		if ( is_array( $row ) && (string) ( $row['id'] ?? '' ) === $id ) {
			$found = true;
			continue;
		}
		$kept[] = $row;
	}
	if ( ! $found ) {
		return false;
	}
	$payload['shops'] = $kept;
	if ( ! in_array( $id, $payload['retired_ids'], true ) ) {
		$payload['retired_ids'][] = $id;
	}
	update_option( MANKAI_PORTAL_OPT_PRINT_SHOPS, $payload, false );
	return true;
}

/**
 * Compiled unit price, or 0.0 when the line is invalid. Does not check currency.
 *
 * @param string $shop_id   Shop id.
 * @param string $size_id   Size id.
 * @param string $finish_id Finish id.
 * @param string $frame_id  Frame id or empty.
 * @return float
 */
function mankai_portal_get_shop_line_price( $shop_id, $size_id, $finish_id, $frame_id ) {
	$shop = mankai_portal_print_shop( $shop_id );
	if ( ! is_array( $shop ) ) {
		return 0.0;
	}

	$size = null;
	foreach ( mankai_portal_print_shop_offered_sizes( $shop ) as $row ) {
		if ( (string) ( $row['id'] ?? '' ) === (string) $size_id ) {
			$size = $row;
			break;
		}
	}
	if ( ! is_array( $size ) ) {
		return 0.0;
	}

	$finishes = isset( $shop['finishes'] ) && is_array( $shop['finishes'] ) ? $shop['finishes'] : array();
	$finish   = null;
	if ( $finishes ) {
		foreach ( $finishes as $row ) {
			if ( is_array( $row ) && (string) ( $row['id'] ?? '' ) === (string) $finish_id ) {
				$finish = $row;
				break;
			}
		}
		if ( ! is_array( $finish ) ) {
			return 0.0;
		}
	} elseif ( '' !== (string) $finish_id ) {
		return 0.0;
	}

	$frames = isset( $shop['frames'] ) && is_array( $shop['frames'] ) ? $shop['frames'] : array();
	$frame  = null;
	if ( '' !== (string) $frame_id ) {
		foreach ( $frames as $row ) {
			if ( is_array( $row ) && (string) ( $row['id'] ?? '' ) === (string) $frame_id ) {
				$frame = $row;
				break;
			}
		}
		if ( ! is_array( $frame ) ) {
			return 0.0;
		}
	}

	$unit  = (float) ( $shop['base'] ?? 0 );
	$unit += (float) ( $size['price'] ?? 0 );
	$unit += is_array( $finish ) ? (float) ( $finish['extra'] ?? 0 ) : 0.0;
	$unit += is_array( $frame ) ? (float) ( $frame['extra'] ?? 0 ) : 0.0;
	return round( $unit, 2 );
}

/**
 * Validate a shop cart line and compile the server price. Ignores any client price.
 *
 * @param string $shop_id   Shop id.
 * @param string $size_id   Size id (POST size_key).
 * @param string $finish_id Finish id or empty.
 * @param string $frame_id  Frame id or empty.
 * @param int    $qty       Quantity (>= 1).
 * @return array<string,mixed>
 */
function mankai_portal_print_shop_compile_cart_line( $shop_id, $size_id, $finish_id, $frame_id, $qty ) {
	$shop_id   = sanitize_key( (string) $shop_id );
	$size_id   = sanitize_key( (string) $size_id );
	$finish_id = sanitize_key( (string) $finish_id );
	$frame_id  = sanitize_key( (string) $frame_id );
	$qty       = max( 1, absint( $qty ) );

	$fail = array(
		'ok'    => false,
		'error' => __( 'No price configured for this combination.', 'mankai-crm' ),
	);

	$shop = function_exists( 'mankai_portal_print_shop' ) ? mankai_portal_print_shop( $shop_id ) : null;
	if ( ! is_array( $shop ) || ! mankai_portal_print_shop_is_enabled( $shop ) ) {
		return $fail;
	}

	$size = null;
	foreach ( mankai_portal_print_shop_offered_sizes( $shop ) as $row ) {
		if ( (string) ( $row['id'] ?? '' ) === $size_id ) {
			$size = $row;
			break;
		}
	}
	if ( ! is_array( $size ) ) {
		return $fail;
	}

	$finishes = isset( $shop['finishes'] ) && is_array( $shop['finishes'] ) ? $shop['finishes'] : array();
	if ( $finishes ) {
		$found = false;
		foreach ( $finishes as $row ) {
			if ( is_array( $row ) && (string) ( $row['id'] ?? '' ) === $finish_id ) {
				$found = true;
				break;
			}
		}
		if ( ! $found ) {
			return $fail;
		}
	} elseif ( '' !== $finish_id ) {
		return $fail;
	}

	if ( '' !== $frame_id ) {
		$frames = isset( $shop['frames'] ) && is_array( $shop['frames'] ) ? $shop['frames'] : array();
		$found  = false;
		foreach ( $frames as $row ) {
			if ( is_array( $row ) && (string) ( $row['id'] ?? '' ) === $frame_id ) {
				$found = true;
				break;
			}
		}
		if ( ! $found ) {
			return $fail;
		}
	}

	if ( ! mankai_portal_print_shop_currency_ok( $shop ) ) {
		return array(
			'ok'    => false,
			'error' => __( 'Pricing for this option is being updated. Please check back shortly.', 'mankai-crm' ),
		);
	}

	$unit = mankai_portal_get_shop_line_price( $shop_id, $size_id, $finish_id, $frame_id );
	if ( $unit <= 0 ) {
		return $fail;
	}

	$w     = (float) ( $size['w'] ?? 0 );
	$h     = (float) ( $size['h'] ?? 0 );
	$label = isset( $size['label'] ) && '' !== (string) $size['label'] ? (string) $size['label'] : ( (int) $w . 'x' . (int) $h );

	return array(
		'ok'         => true,
		'shop'       => $shop,
		'size'       => $size,
		'finish_id'  => $finish_id,
		'frame_id'   => $frame_id,
		'unit_price' => $unit,
		'line_total' => round( $unit * $qty, 2 ),
		'size_label' => $label,
		'size_w'     => $w,
		'size_h'     => $h,
	);
}

/**
 * Finish or frame name, or empty.
 *
 * @param string $shop_id Shop id.
 * @param string $kind    finish|frame.
 * @param string $id      Option id.
 * @return string
 */
function mankai_portal_print_shop_variation_label( $shop_id, $kind, $id ) {
	$shop = mankai_portal_print_shop( $shop_id );
	if ( ! is_array( $shop ) ) {
		return '';
	}
	$list = ( 'frame' === $kind ) ? 'frames' : 'finishes';
	if ( empty( $shop[ $list ] ) || ! is_array( $shop[ $list ] ) ) {
		return '';
	}
	foreach ( $shop[ $list ] as $row ) {
		if ( is_array( $row ) && (string) ( $row['id'] ?? '' ) === (string) $id ) {
			return (string) ( $row['name'] ?? '' );
		}
	}
	return '';
}

/**
 * The names of a cart line's finish and frame ("Glossy, Black"), for people: never the ids.
 *
 * @param string $shop_id   Shop id.
 * @param string $finish_id Finish id ('' for none).
 * @param string $frame_id  Frame id ('' for none).
 * @return string
 */
function mankai_portal_print_shop_options_label( $shop_id, $finish_id, $frame_id ) {
	$names = array();
	foreach ( array(
		'finish' => $finish_id,
		'frame'  => $frame_id,
	) as $kind => $id ) {
		$name = '' !== (string) $id ? mankai_portal_print_shop_variation_label( (string) $shop_id, $kind, (string) $id ) : '';
		if ( '' !== $name ) {
			$names[] = $name;
		}
	}
	return implode( ', ', $names );
}

/**
 * Client modal payload. Offered shops only. No note, base, or raw prices in shops[].
 *
 * @return array<string,mixed>
 */
function mankai_portal_print_shops_for_frontend() {
	$shops  = array();
	$prices = array();
	foreach ( mankai_portal_print_offered_shops() as $shop ) {
		$sizes_out = array();
		$size_map  = array();
		foreach ( mankai_portal_print_shop_offered_sizes( $shop ) as $size ) {
			$w           = (int) ( $size['w'] ?? 0 );
			$h           = (int) ( $size['h'] ?? 0 );
			$label       = isset( $size['label'] ) && '' !== (string) $size['label'] ? (string) $size['label'] : ( $w . 'x' . $h );
			$sizes_out[] = array(
				'id'    => (string) ( $size['id'] ?? '' ),
				'w'     => $w,
				'h'     => $h,
				'label' => $label,
			);
			$size_map[ (string) ( $size['id'] ?? '' ) ] = (float) ( $size['price'] ?? 0 );
		}

		$finishes_out = array();
		$finish_map   = array();
		foreach ( (array) ( $shop['finishes'] ?? array() ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$finishes_out[]                              = array(
				'id'   => (string) ( $row['id'] ?? '' ),
				'name' => (string) ( $row['name'] ?? '' ),
			);
			$finish_map[ (string) ( $row['id'] ?? '' ) ] = (float) ( $row['extra'] ?? 0 );
		}

		$frames_out = array();
		$frame_map  = array();
		foreach ( (array) ( $shop['frames'] ?? array() ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$frames_out[]                               = array(
				'id'    => (string) ( $row['id'] ?? '' ),
				'name'  => (string) ( $row['name'] ?? '' ),
				'color' => (string) ( $row['color'] ?? '' ),
				'width' => (int) ( $row['width'] ?? 0 ),
			);
			$frame_map[ (string) ( $row['id'] ?? '' ) ] = (float) ( $row['extra'] ?? 0 );
		}

		$logo_url = '';
		if ( ! empty( $shop['logo'] ) && function_exists( 'wp_get_attachment_url' ) ) {
			$logo_url = (string) wp_get_attachment_url( (int) $shop['logo'] );
		}

		$sid            = (string) ( $shop['id'] ?? '' );
		$shops[]        = array(
			'id'          => $sid,
			'name'        => (string) ( $shop['name'] ?? '' ),
			'eta'         => (string) ( $shop['eta'] ?? '' ),
			'logo_url'    => $logo_url,
			'currency_ok' => mankai_portal_print_shop_currency_ok( $shop ),
			'sizes'       => $sizes_out,
			'finishes'    => $finishes_out,
			'frames'      => $frames_out,
		);
		$prices[ $sid ] = array(
			'sizes'    => $size_map,
			'finishes' => $finish_map,
			'frames'   => $frame_map,
			'base'     => (float) ( $shop['base'] ?? 0 ),
		);
	}

	return array(
		'shops'  => $shops,
		'prices' => $prices,
	);
}
