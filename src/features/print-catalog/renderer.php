<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PI_LOADED' ) && is_readable( dirname( __DIR__ ) . '/payment-integrity/loader.php' ) ) {
	require_once dirname( __DIR__ ) . '/payment-integrity/loader.php';
}

// Print Catalog - product types, sizes, variations, pricing. Checkout records and cart lines live next door.
require_once __DIR__ . '/checkout-records.php';
require_once __DIR__ . '/cart-lines.php';

if ( ! defined( 'MANKAI_PORTAL_OPT_PRINT_CATALOG' ) ) {
	define( 'MANKAI_PORTAL_OPT_PRINT_CATALOG', 'mankai_portal_print_catalog' );
}
if ( ! defined( 'MANKAI_PORTAL_OPT_PRINT_SHOPS' ) ) {
	define( 'MANKAI_PORTAL_OPT_PRINT_SHOPS', 'mankai_portal_print_shops' );
}

/**
 * Option latched to '1' once every stored catalog price carries a currency.
 *
 * {@see mankai_portal_print_catalog_backfill_price_currency()} - one small direct
 * write, not the paged cron machinery core/currency-backfill.php needs for
 * potentially-large CPT tables, because this is a single plugin option.
 */
if ( ! defined( 'MANKAI_PORTAL_OPT_PRINT_CATALOG_CURRENCY_BACKFILL' ) ) {
	define( 'MANKAI_PORTAL_OPT_PRINT_CATALOG_CURRENCY_BACKFILL', 'mankai_portal_print_catalog_currency_v1' );
}

/**
 * Normalize a stored ISO currency code, or '' when there is nothing usable.
 *
 * @param mixed $code Raw stored value.
 * @return string Uppercase 3-letter code, or ''.
 */
function mankai_portal_print_catalog_normalize_currency( $code ) {
	if ( ! is_scalar( $code ) ) {
		return '';
	}
	$code = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $code ) );
	return 3 === strlen( $code ) ? $code : '';
}

/**
 * Currency a catalog price typed in right now is denominated in.
 *
 * {@see mankai_portal_get_default_currency()} already honours the launch locks in
 * core/constants.php (USD while MANKAI_PORTAL_LAUNCH_USD_ONLY is on), so this is the
 * effective default rather than the raw stored setting - no extra flag checks.
 *
 * @return string Uppercase ISO code.
 */
function mankai_portal_print_catalog_entry_currency() {
	$code = function_exists( 'mankai_portal_get_default_currency' )
		? mankai_portal_print_catalog_normalize_currency( mankai_portal_get_default_currency() )
		: '';
	return '' !== $code ? $code : 'USD';
}

/**
 * Bucket for variation groups in the print catalog admin UI (frame vs finish).
 *
 * @param array $vg Variation group row.
 * @return string 'frame'|'finish'
 */
function mankai_portal_infer_variation_group_kind( $vg ) {
	if ( ! is_array( $vg ) ) {
		return 'frame';
	}
	$k = isset( $vg['key'] ) ? strtolower( (string) $vg['key'] ) : '';
	if ( false !== strpos( $k, 'finish' ) ) {
		return 'finish';
	}
	if ( false !== strpos( $k, 'frame' ) ) {
		return 'frame';
	}
	return 'frame';
}

/**
 * Returns the built-in print catalog of product types, sizes, variations, and pricing.
 *
 * @return array Catalog definition.
 */
function mankai_portal_get_default_print_catalog() {
	return array(
		'product_types'    => array(
			array(
				'key'     => 'print',
				'label'   => _x( 'Print', 'a product type in the print shop', 'mankai-crm' ),
				'enabled' => true,
			),
			array(
				'key'     => 'canvas',
				'label'   => __( 'Canvas', 'mankai-crm' ),
				'enabled' => true,
			),
			array(
				'key'     => 'framed_print',
				'label'   => __( 'Framed Print', 'mankai-crm' ),
				'enabled' => true,
			),
		),
		'sizes'            => array(
			array(
				'key'     => '8x10',
				'label'   => '8×10',
				'width'   => 8,
				'height'  => 10,
				'enabled' => true,
			),
			array(
				'key'     => '11x14',
				'label'   => '11×14',
				'width'   => 11,
				'height'  => 14,
				'enabled' => true,
			),
			array(
				'key'     => '16x20',
				'label'   => '16×20',
				'width'   => 16,
				'height'  => 20,
				'enabled' => true,
			),
			array(
				'key'     => '18x24',
				'label'   => '18×24',
				'width'   => 18,
				'height'  => 24,
				'enabled' => true,
			),
			array(
				'key'     => '24x36',
				'label'   => '24×36',
				'width'   => 24,
				'height'  => 36,
				'enabled' => true,
			),
		),
		'variation_groups' => array(
			array(
				'key'        => 'frame_type',
				'label'      => __( 'Frame Type', 'mankai-crm' ),
				'group_kind' => 'frame',
				'applies_to' => array( 'framed_print' ),
				'options'    => array(
					array(
						'key'          => 'wood',
						'label'        => __( 'Wood', 'mankai-crm' ),
						'border_color' => '#8B6914',
						'border_width' => 8,
					),
					array(
						'key'          => 'metal',
						'label'        => __( 'Metal', 'mankai-crm' ),
						'border_color' => '#A8A8A8',
						'border_width' => 4,
					),
					array(
						'key'          => 'black',
						'label'        => __( 'Black', 'mankai-crm' ),
						'border_color' => '#1a1a1a',
						'border_width' => 6,
					),
					array(
						'key'          => 'white',
						'label'        => __( 'White', 'mankai-crm' ),
						'border_color' => '#f5f5f5',
						'border_width' => 6,
					),
				),
			),
			array(
				'key'        => 'finish',
				'label'      => __( 'Finish', 'mankai-crm' ),
				'group_kind' => 'finish',
				'applies_to' => array( 'print', 'canvas', 'framed_print' ),
				'options'    => array(
					array(
						'key'   => 'matte',
						'label' => __( 'Matte', 'mankai-crm' ),
					),
					array(
						'key'   => 'glossy',
						'label' => __( 'Glossy', 'mankai-crm' ),
					),
				),
			),
		),
		'pricing'          => array(),
	);
}

/**
 * Returns the saved print catalog, filled from defaults, with a currency for each price.
 *
 * @return array Catalog definition.
 */
function mankai_portal_get_print_catalog() {
	$saved = get_option( MANKAI_PORTAL_OPT_PRINT_CATALOG, array() );
	if ( ! is_array( $saved ) || empty( $saved ) ) {
		return mankai_portal_get_default_print_catalog();
	}
	$defaults = mankai_portal_get_default_print_catalog();
	$catalog  = array(
		'product_types'    => ! empty( $saved['product_types'] ) && is_array( $saved['product_types'] ) ? $saved['product_types'] : $defaults['product_types'],
		'sizes'            => ! empty( $saved['sizes'] ) && is_array( $saved['sizes'] ) ? $saved['sizes'] : $defaults['sizes'],
		'variation_groups' => isset( $saved['variation_groups'] ) && is_array( $saved['variation_groups'] ) ? $saved['variation_groups'] : $defaults['variation_groups'],
		'pricing'          => isset( $saved['pricing'] ) && is_array( $saved['pricing'] ) ? $saved['pricing'] : array(),
		'pricing_currency' => array(),
	);

	// Every price reports the currency it was entered in. A price stored before
	// this key existed is read as the effective default, which is exactly what
	// mankai_portal_print_catalog_backfill_price_currency() then writes once - so the
	// answer does not change when the migration lands, and a later change to the
	// site default shows up as a real mismatch instead of a silent re-pricing.
	$stored_cur = isset( $saved['pricing_currency'] ) && is_array( $saved['pricing_currency'] ) ? $saved['pricing_currency'] : array();
	$entry_cur  = mankai_portal_print_catalog_entry_currency();
	foreach ( array_keys( $catalog['pricing'] ) as $price_key ) {
		$code                                      = isset( $stored_cur[ $price_key ] ) ? mankai_portal_print_catalog_normalize_currency( $stored_cur[ $price_key ] ) : '';
		$catalog['pricing_currency'][ $price_key ] = '' !== $code ? $code : $entry_cur;
	}

	foreach ( $catalog['variation_groups'] as $i => $vg ) {
		if ( ! is_array( $vg ) ) {
			continue;
		}
		$gk = isset( $vg['group_kind'] ) ? sanitize_key( (string) $vg['group_kind'] ) : '';
		if ( 'finish' !== $gk && 'frame' !== $gk ) {
			$gk = mankai_portal_infer_variation_group_kind( $vg );
		}
		$catalog['variation_groups'][ $i ]['group_kind'] = $gk;
	}
	return mankai_portal_print_catalog_follow_stock( $catalog );
}

/**
 * One-time write pinning a currency onto catalog prices stored without one.
 *
 * Deliberately a single direct write rather than the paged cron walk in
 * core/currency-backfill.php: the whole catalog is one plugin option, so there is
 * no table to page through. It stamps the effective default at the moment it
 * runs, which is the same value {@see mankai_portal_get_print_catalog()} already
 * reports for an untagged price - so this makes today's answer durable and can
 * never change what any price is worth. Idempotent: a stored code is never
 * rewritten, and the latch stops it re-running.
 *
 * Run this BEFORE changing the site currency; afterwards, untagged legacy prices
 * are indistinguishable from prices genuinely entered in the new currency.
 *
 * @return int Number of prices stamped.
 */
function mankai_portal_print_catalog_backfill_price_currency() {
	if ( '1' === (string) get_option( MANKAI_PORTAL_OPT_PRINT_CATALOG_CURRENCY_BACKFILL, '' ) ) {
		return 0;
	}

	$saved = get_option( MANKAI_PORTAL_OPT_PRINT_CATALOG, array() );
	if ( ! is_array( $saved ) || empty( $saved['pricing'] ) || ! is_array( $saved['pricing'] ) ) {
		// Nothing priced yet (fresh install): later saves tag themselves.
		update_option( MANKAI_PORTAL_OPT_PRINT_CATALOG_CURRENCY_BACKFILL, '1', true );
		return 0;
	}

	$stored_cur = isset( $saved['pricing_currency'] ) && is_array( $saved['pricing_currency'] ) ? $saved['pricing_currency'] : array();
	$entry_cur  = mankai_portal_print_catalog_entry_currency();
	$written    = 0;
	foreach ( array_keys( $saved['pricing'] ) as $price_key ) {
		$code = isset( $stored_cur[ $price_key ] ) ? mankai_portal_print_catalog_normalize_currency( $stored_cur[ $price_key ] ) : '';
		if ( '' !== $code ) {
			continue; // Already denominated; a stored currency is never rewritten.
		}
		$stored_cur[ $price_key ] = $entry_cur;
		++$written;
	}

	if ( $written > 0 ) {
		$saved['pricing_currency'] = $stored_cur;
		update_option( MANKAI_PORTAL_OPT_PRINT_CATALOG, $saved, false );
	}
	// Autoloaded: the admin_init trigger below reads this on every admin request,
	// and a non-autoloaded 1-byte flag would cost an uncached query each time.
	update_option( MANKAI_PORTAL_OPT_PRINT_CATALOG_CURRENCY_BACKFILL, '1', true );

	return $written;
}
// Whichever comes first on a given site: the automation cron, or the next time
// an admin opens any admin screen. Catalog pricing is admin-owned data, so the
// admin request is the natural trigger and needs no cron to be healthy.
add_action( 'mankai_portal_automation_cron', 'mankai_portal_print_catalog_backfill_price_currency', 46 );
add_action( 'admin_init', 'mankai_portal_print_catalog_backfill_price_currency', 20 );

/**
 * Unified print cart: whether the user may read or mutate cart state for this gallery.
 * Client only (gallery client_user_id). Staff may preview the gallery but cannot order as the client.
 * Orphan galleries (client_user_id 0) fail closed.
 *
 * @param int                 $user_id WordPress user ID.
 * @param array<string,mixed> $gallery Row from mankai_portal_get_gallery().
 * @return bool
 */
function mankai_portal_unified_cart_user_can_access_gallery( $user_id, $gallery ) {
	$user_id = absint( $user_id );
	if ( ! $user_id || ! is_array( $gallery ) || empty( $gallery['ID'] ) ) {
		return false;
	}
	if ( function_exists( 'mankai_portal_gallery_user_is_staff' ) && mankai_portal_gallery_user_is_staff( $user_id ) ) {
		return false;
	}
	if ( function_exists( 'user_can' ) && user_can( $user_id, 'manage_options' ) ) {
		return false;
	}
	$owner = (int) ( $gallery['client_user_id'] ?? 0 );
	if ( 0 === $owner ) {
		return false;
	}
	return $owner === $user_id;
}

// ── AJAX: Add to unified cart ────────────────────────────────
add_action( 'wp_ajax_mankai_unified_cart_add', 'mankai_portal_ajax_unified_cart_add' );
/**
 * Adds a print line to the current user's gallery cart and returns the totals as JSON.
 *
 * @return void
 */
function mankai_portal_ajax_unified_cart_add() {
	check_ajax_referer( 'mankai_gallery_frontend', 'nonce' );
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( __( 'Not logged in.', 'mankai-crm' ) );
	}

	$user_id       = get_current_user_id();
	$gallery_id    = absint( $_POST['gallery_id'] ?? 0 );
	$attachment_id = absint( $_POST['attachment_id'] ?? 0 );
	$blob_id       = absint( $_POST['blob_id'] ?? 0 );
	$shop_id       = sanitize_key( wp_unslash( $_POST['shop_id'] ?? '' ) );
	$size_key      = sanitize_key( wp_unslash( $_POST['size_key'] ?? '' ) );
	$variations    = array();
	if ( isset( $_POST['variations'] ) ) {
		$raw_vars = map_deep( wp_unslash( $_POST['variations'] ), 'sanitize_text_field' );
		if ( is_array( $raw_vars ) ) {
			$variations = $raw_vars;
		} else {
			$decoded    = mankai_request_sanitize_decoded( json_decode( (string) $raw_vars, true ) );
			$variations = is_array( $decoded ) ? $decoded : array();
		}
	}
	$qty = max( 1, absint( $_POST['qty'] ?? 1 ) );

	if ( ! $gallery_id || ( ! $attachment_id && ! $blob_id ) || ! $shop_id || ! $size_key ) {
		wp_send_json_error( __( 'Missing required fields.', 'mankai-crm' ) );
	}

	$gallery = function_exists( 'mankai_portal_get_gallery' ) ? mankai_portal_get_gallery( $gallery_id ) : false;
	$guard   = mankai_portal_gallery_print_order_guard( $gallery, $user_id );
	if ( true !== $guard ) {
		wp_send_json_error( $guard );
	}
	if ( function_exists( 'mankai_portal_gallery_validate_print_cart_attachments' )
		&& ! mankai_portal_gallery_validate_print_cart_attachments(
			$gallery_id,
			array(
				array(
					'attachment_id' => $attachment_id,
					'blob_id'       => $blob_id,
				),
			),
			true
		) ) {
		wp_send_json_error( __( 'That photo is not in this gallery.', 'mankai-crm' ) );
	}

	$finish_id = isset( $variations['finish'] ) ? sanitize_key( (string) $variations['finish'] ) : '';
	$frame_id  = isset( $variations['frame_type'] ) ? sanitize_key( (string) $variations['frame_type'] ) : '';
	$compiled  = function_exists( 'mankai_portal_print_shop_compile_cart_line' )
		? mankai_portal_print_shop_compile_cart_line( $shop_id, $size_key, $finish_id, $frame_id, $qty )
		: array(
			'ok'    => false,
			'error' => __( 'No price configured for this combination.', 'mankai-crm' ),
		);
	if ( empty( $compiled['ok'] ) ) {
		wp_send_json_error( isset( $compiled['error'] ) ? $compiled['error'] : __( 'No price configured for this combination.', 'mankai-crm' ) );
	}
	$price            = (float) $compiled['unit_price'];
	$shop             = $compiled['shop'];
	$type_label       = (string) ( $shop['name'] ?? '' );
	$legacy           = trim( (string) ( $shop['legacy_type'] ?? '' ) );
	$product_type     = '' !== $legacy ? sanitize_key( $legacy ) : 'print';
	$oriented         = mankai_portal_ucart_oriented_size( (float) $compiled['size_w'], (float) $compiled['size_h'], sanitize_key( wp_unslash( $_POST['orientation'] ?? '' ) ) );
	$size_label       = mankai_portal_ucart_size_label( $oriented[0], $oriented[1], (string) $compiled['size_label'] );
	$clean_variations = array(
		'finish'     => (string) $compiled['finish_id'],
		'frame_type' => (string) $compiled['frame_id'],
	);

	$crop_x = isset( $_POST['crop_x'] ) ? max( 0.0, min( 1.0, (float) $_POST['crop_x'] ) ) : 0.5;
	$crop_y = isset( $_POST['crop_y'] ) ? max( 0.0, min( 1.0, (float) $_POST['crop_y'] ) ) : 0.5;

	$item = array(
		'id'            => wp_generate_uuid4(),
		'gallery_id'    => $gallery_id,
		'attachment_id' => $attachment_id,
		'blob_id'       => $blob_id,
		'thumb_url'     => mankai_portal_ucart_thumb_url( $gallery_id, $attachment_id, $blob_id, $user_id ),
		'shop_id'       => (string) ( $shop['id'] ?? $shop_id ),
		'shop_name'     => (string) ( $shop['name'] ?? '' ),
		'product_type'  => $product_type,
		'type_label'    => $type_label,
		'size_key'      => $size_key,
		'size_label'    => $size_label,
		'size_w'        => $oriented[0],
		'size_h'        => $oriented[1],
		'variations'    => $clean_variations,
		'options_label' => mankai_portal_print_shop_options_label( (string) ( $shop['id'] ?? $shop_id ), $clean_variations['finish'], $clean_variations['frame_type'] ),
		'crop_x'        => round( $crop_x, 4 ),
		'crop_y'        => round( $crop_y, 4 ),
		'qty'           => $qty,
		'unit_price'    => $price,
		'line_total'    => round( $price * $qty, 2 ),
	);

	// The same print added again adds to its line's quantity (cart-lines.php).
	list( $cart, $item ) = mankai_portal_ucart_add_line( 'mankai_ucart_' . $user_id . '_' . $gallery_id, $item );

	wp_send_json_success(
		array(
			'item'       => $item,
			'cart_count' => count( $cart ),
			'cart_total' => array_sum( array_column( $cart, 'line_total' ) ),
		)
	);
}

// ── AJAX: Get cart ───────────────────────────────────────────
add_action( 'wp_ajax_mankai_unified_cart_get', 'mankai_portal_ajax_unified_cart_get' );
/**
 * Returns the current user's gallery cart, with thumb URLs and tax totals, as JSON.
 *
 * @return void
 */
function mankai_portal_ajax_unified_cart_get() {
	check_ajax_referer( 'mankai_gallery_frontend', 'nonce' );
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( __( 'Not logged in.', 'mankai-crm' ) );
	}

	$gallery_id = absint( $_POST['gallery_id'] ?? 0 );
	$user_id    = get_current_user_id();
	$cart_key   = $gallery_id ? 'mankai_ucart_' . $user_id . '_' . $gallery_id : 'mankai_ucart_' . $user_id;
	$cart       = get_transient( $cart_key );
	if ( ! is_array( $cart ) ) {
		$cart = array();
	}

	foreach ( $cart as &$cart_item ) {
		if ( ! is_array( $cart_item ) ) {
			continue;
		}
		$aid = absint( $cart_item['attachment_id'] ?? 0 );
		if ( $aid && empty( $cart_item['thumb_url'] ) ) {
			if ( function_exists( 'mankai_private_media_delivery_url' ) ) {
				$tu = (string) mankai_private_media_delivery_url( $aid );
			} else {
				$tu = (string) wp_get_attachment_image_url( $aid, 'thumbnail' );
				if ( ! $tu ) {
					$tu = (string) wp_get_attachment_image_url( $aid, 'medium' );
				}
				if ( ! $tu ) {
					$tu = (string) wp_get_attachment_image_url( $aid, 'medium_large' );
				}
			}
			$cart_item['thumb_url'] = $tu ? $tu : '';
		} elseif ( $aid && function_exists( 'mankai_private_media_is_private' ) && mankai_private_media_is_private( $aid )
			&& function_exists( 'mankai_private_media_delivery_url' ) ) {
			// Rewrite any previously stored permanent upload path.
			$cart_item['thumb_url'] = (string) mankai_private_media_delivery_url( $aid );
		}
	}
	unset( $cart_item );

	$subtotal = array_sum( array_column( $cart, 'line_total' ) );
	$tax_info = array(
		'subtotal_pre_tax' => $subtotal,
		'tax_total'        => 0.0,
		'grand_total'      => $subtotal,
	);
	if ( ! empty( $cart ) ) {
		$order_items = mankai_portal_print_order_cart_to_order_items( $cart );
		$tax_info    = mankai_portal_print_order_order_items_tax_totals( $order_items );
	}

	wp_send_json_success(
		array(
			'items'      => $cart,
			'cart_count' => count( $cart ),
			'cart_total' => $tax_info['grand_total'],
			'subtotal'   => $tax_info['subtotal_pre_tax'],
			'tax_total'  => $tax_info['tax_total'],
		)
	);
}

// ── AJAX: Remove from cart ───────────────────────────────────
add_action( 'wp_ajax_mankai_unified_cart_remove', 'mankai_portal_ajax_unified_cart_remove' );
/**
 * Removes one line from the current user's gallery cart and returns the totals as JSON.
 *
 * @return void
 */
function mankai_portal_ajax_unified_cart_remove() {
	check_ajax_referer( 'mankai_gallery_frontend', 'nonce' );
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( __( 'Not logged in.', 'mankai-crm' ) );
	}

	$item_id = sanitize_text_field( wp_unslash( $_POST['item_id'] ?? '' ) );
	if ( ! $item_id ) {
		wp_send_json_error( __( 'Missing item ID.', 'mankai-crm' ) );
	}

	$user_id    = get_current_user_id();
	$gallery_id = absint( $_POST['gallery_id'] ?? 0 );
	if ( $gallery_id > 0 ) {
		$gallery = function_exists( 'mankai_portal_get_gallery' ) ? mankai_portal_get_gallery( $gallery_id ) : false;
		if ( ! $gallery ) {
			wp_send_json_error( __( 'Gallery not found.', 'mankai-crm' ) );
		}
		if ( ! mankai_portal_unified_cart_user_can_access_gallery( $user_id, $gallery ) ) {
			wp_send_json_error( __( 'You do not have access to this gallery.', 'mankai-crm' ) );
		}
	}
	$cart_key = $gallery_id ? 'mankai_ucart_' . $user_id . '_' . $gallery_id : 'mankai_ucart_' . $user_id;
	$cart     = get_transient( $cart_key );
	if ( ! is_array( $cart ) ) {
		$cart = array();
	}

	$cart = array_values(
		array_filter(
			$cart,
			function ( $item ) use ( $item_id ) {
				return ( $item['id'] ?? '' ) !== $item_id;
			}
		)
	);

	set_transient( $cart_key, $cart, 2 * HOUR_IN_SECONDS );

	wp_send_json_success(
		array(
			'cart_count' => count( $cart ),
			'cart_total' => array_sum( array_column( $cart, 'line_total' ) ),
		)
	);
}

// ── AJAX: Update cart item qty ───────────────────────────────
add_action( 'wp_ajax_mankai_unified_cart_update', 'mankai_portal_ajax_unified_cart_update' );
/**
 * Updates one cart line's quantity and returns the totals as JSON.
 *
 * @return void
 */
function mankai_portal_ajax_unified_cart_update() {
	check_ajax_referer( 'mankai_gallery_frontend', 'nonce' );
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( __( 'Not logged in.', 'mankai-crm' ) );
	}

	$item_id = sanitize_text_field( wp_unslash( $_POST['item_id'] ?? '' ) );
	$new_qty = max( 1, absint( $_POST['qty'] ?? 1 ) );

	if ( ! $item_id ) {
		wp_send_json_error( __( 'Missing item ID.', 'mankai-crm' ) );
	}

	$user_id    = get_current_user_id();
	$gallery_id = absint( $_POST['gallery_id'] ?? 0 );
	if ( $gallery_id > 0 ) {
		$gallery = function_exists( 'mankai_portal_get_gallery' ) ? mankai_portal_get_gallery( $gallery_id ) : false;
		if ( ! $gallery ) {
			wp_send_json_error( __( 'Gallery not found.', 'mankai-crm' ) );
		}
		if ( ! mankai_portal_unified_cart_user_can_access_gallery( $user_id, $gallery ) ) {
			wp_send_json_error( __( 'You do not have access to this gallery.', 'mankai-crm' ) );
		}
	}
	$cart_key = $gallery_id ? 'mankai_ucart_' . $user_id . '_' . $gallery_id : 'mankai_ucart_' . $user_id;
	$cart     = get_transient( $cart_key );
	if ( ! is_array( $cart ) ) {
		$cart = array();
	}

	foreach ( $cart as &$item ) {
		if ( ( $item['id'] ?? '' ) === $item_id ) {
			$item['qty']        = $new_qty;
			$item['line_total'] = round( $item['unit_price'] * $new_qty, 2 );
			break;
		}
	}
	unset( $item );

	set_transient( $cart_key, $cart, 2 * HOUR_IN_SECONDS );

	wp_send_json_success(
		array(
			'cart_count' => count( $cart ),
			'cart_total' => array_sum( array_column( $cart, 'line_total' ) ),
		)
	);
}

/**
 * Build print order line rows from unified cart (shared by checkout math, payment meta, and invoices).
 *
 * @param array<int, array<string, mixed>> $cart Cart rows.
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_print_order_cart_to_order_items( $cart ) {
	if ( ! is_array( $cart ) || empty( $cart ) ) {
		return array();
	}

	$catalog       = mankai_portal_get_print_catalog();
	$var_label_map = array();
	foreach ( $catalog['variation_groups'] as $vg ) {
		foreach ( $vg['options'] as $opt ) {
			$var_label_map[ $vg['key'] . ':' . $opt['key'] ] = $opt['label'];
		}
	}

	$order_items = array();
	foreach ( $cart as $ci ) {
		if ( ! is_array( $ci ) ) {
			continue;
		}
		$var_desc = '';
		if ( ! empty( $ci['shop_id'] ) && function_exists( 'mankai_portal_print_shop_variation_label' ) ) {
			$var_labels = array();
			$finish_id  = isset( $ci['variations']['finish'] ) ? (string) $ci['variations']['finish'] : '';
			$frame_id   = isset( $ci['variations']['frame_type'] ) ? (string) $ci['variations']['frame_type'] : '';
			if ( '' !== $finish_id ) {
				$fl = mankai_portal_print_shop_variation_label( (string) $ci['shop_id'], 'finish', $finish_id );
				if ( '' !== $fl ) {
					$var_labels[] = $fl;
				}
			}
			if ( '' !== $frame_id ) {
				$fr = mankai_portal_print_shop_variation_label( (string) $ci['shop_id'], 'frame', $frame_id );
				if ( '' !== $fr ) {
					$var_labels[] = $fr;
				}
			}
			$var_desc = implode( ', ', $var_labels );
		} elseif ( ! empty( $ci['variations'] ) ) {
			$var_labels = array();
			foreach ( $ci['variations'] as $vk => $vv ) {
				$lookup       = $vk . ':' . $vv;
				$var_labels[] = isset( $var_label_map[ $lookup ] ) ? $var_label_map[ $lookup ] : ucfirst( (string) $vv );
			}
			$var_desc = implode( ', ', $var_labels );
		}
		$product_name = trim( ( $ci['type_label'] ?? '' ) . ' ' . ( $ci['size_label'] ?? '' ) . ( $var_desc ? ' - ' . $var_desc : '' ) );
		if ( ! empty( $ci['attachment_id'] ) ) {
			$att_title = get_the_title( (int) $ci['attachment_id'] );
			if ( is_string( $att_title ) && '' !== trim( $att_title ) ) {
				$product_name = trim( $product_name . ( $product_name ? ': ' : '' ) . $att_title );
			}
		}
		$order_items[] = array(
			'product_type'  => $ci['product_type'] ?? '',
			'product_name'  => $product_name,
			'size'          => $ci['size_key'] ?? '',
			'size_label'    => $ci['size_label'] ?? '',
			'size_w'        => $ci['size_w'] ?? 0,
			'size_h'        => $ci['size_h'] ?? 0,
			'variations'    => $ci['variations'] ?? array(),
			'crop_x'        => $ci['crop_x'] ?? 0.5,
			'crop_y'        => $ci['crop_y'] ?? 0.5,
			'qty'           => $ci['qty'] ?? 1,
			'unit_price'    => $ci['unit_price'] ?? 0,
			'price'         => $ci['line_total'] ?? 0,
			'attachment_id' => $ci['attachment_id'] ?? 0,
			'thumb_url'     => ! empty( $ci['attachment_id'] )
				? ( function_exists( 'mankai_private_media_delivery_url' )
					? (string) mankai_private_media_delivery_url( (int) $ci['attachment_id'] )
					: (string) wp_get_attachment_image_url( (int) $ci['attachment_id'], 'thumbnail' ) )
				: '',
		);
		if ( ! empty( $ci['shop_id'] ) ) {
			$last                              = count( $order_items ) - 1;
			$order_items[ $last ]['shop_id']   = (string) $ci['shop_id'];
			$order_items[ $last ]['shop_name'] = (string) ( $ci['shop_name'] ?? '' );
		}
	}

	return $order_items;
}

/**
 * Subtotal, tax, and grand total for print order lines using the same per-line tax rounding as invoices.
 *
 * @param array<int, array<string, mixed>> $order_items Rows from mankai_portal_print_order_cart_to_order_items().
 * @return array{subtotal_pre_tax:float,tax_total:float,grand_total:float}
 */
function mankai_portal_print_order_order_items_tax_totals( $order_items ) {
	$line_rows = array();
	foreach ( $order_items as $idx => $oi ) {
		if ( ! is_array( $oi ) ) {
			continue;
		}
		$line_rows[] = array(
			'id'          => 'print_' . (int) $idx,
			'label'       => trim( (string) ( $oi['product_name'] ?? '' ) ),
			'amount'      => (float) ( $oi['price'] ?? 0 ),
			'group'       => 'print_orders',
			'group_label' => __( 'Prints', 'mankai-crm' ),
		);
	}

	$norm = function_exists( 'mankai_portal_normalize_invoice_line_items_list' )
		? mankai_portal_normalize_invoice_line_items_list( $line_rows )
		: array();

	$pct = function_exists( 'mankai_portal_get_sales_tax_rate_percent' ) ? (float) mankai_portal_get_sales_tax_rate_percent() : 0.0;

	$entity_on = function_exists( 'mankai_portal_invoice_tax_math_rate_decimal_from_percent' )
		? mankai_portal_invoice_tax_math_rate_decimal_from_percent( $pct ) > 0.0
		: ( $pct > 0.0 );

	if ( ! function_exists( 'mankai_portal_invoice_tax_math_totals' ) ) {
		$sub = 0.0;
		foreach ( $norm as $r ) {
			$sub += isset( $r['amount'] ) ? (float) $r['amount'] : 0.0;
		}
		$sub = function_exists( 'mankai_portal_round_money' ) ? mankai_portal_round_money( $sub ) : round( $sub, 2 );
		return array(
			'subtotal_pre_tax' => $sub,
			'tax_total'        => 0.0,
			'grand_total'      => $sub,
		);
	}

	return mankai_portal_invoice_tax_math_totals( $norm, $pct, $entity_on );
}

/**
 * Stripe Checkout line items for the unified print cart, in the cart's currency.
 *
 * Amounts go through {@see mankai_portal_stripe_amount_to_minor_units()} instead of a
 * hardcoded "x 100". A zero-decimal currency (JPY, HUF, TWD, KRW) has no minor
 * unit at all, so scaling by 100 charges the client 100x the catalog price while
 * the `currency` field on the very same line item says otherwise. The code this
 * receives is the one the caller already resolved for the gallery, so the label
 * and the scale can no longer disagree.
 *
 * @param array  $cart        Unified cart rows (`unit_price`, `qty`, labels).
 * @param array  $order_items Normalized order items, for the display name.
 * @param array  $tax_tot     Totals from mankai_portal_print_order_order_items_tax_totals().
 * @param string $currency    ISO code the charge is denominated in.
 * @return array<int,array<string,mixed>> One flat Stripe param map per line item.
 */
function mankai_portal_print_cart_stripe_line_items( $cart, $order_items, $tax_tot, $currency ) {
	$cart        = is_array( $cart ) ? $cart : array();
	$order_items = is_array( $order_items ) ? $order_items : array();
	$tax_tot     = is_array( $tax_tot ) ? $tax_tot : array();
	$stripe_cur  = function_exists( 'mankai_portal_gateway_stripe_currency_lower' )
		? mankai_portal_gateway_stripe_currency_lower( $currency )
		: strtolower( (string) $currency );

	$line_items = array();
	$line_idx   = 0;
	foreach ( $cart as $ci ) {
		$li_name = isset( $order_items[ $line_idx ]['product_name'] ) ? trim( (string) $order_items[ $line_idx ]['product_name'] ) : '';
		if ( '' === $li_name ) {
			$li_name = trim( ( $ci['type_label'] ?? '' ) . ' ' . ( $ci['size_label'] ?? '' ) );
		}
		$line_items[] = array(
			"line_items[{$line_idx}][price_data][currency]" => $stripe_cur,
			"line_items[{$line_idx}][price_data][product_data][name]" => $li_name,
			"line_items[{$line_idx}][price_data][unit_amount]" => mankai_portal_stripe_amount_to_minor_units( $ci['unit_price'] ?? 0, $currency ),
			"line_items[{$line_idx}][quantity]" => $ci['qty'],
		);
		++$line_idx;
	}

	$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? MANKAI_PORTAL_TOLERANCE : 0.01;
	if ( (float) ( $tax_tot['tax_total'] ?? 0 ) > $tol ) {
		$tax_lbl      = function_exists( 'mankai_portal_get_sales_tax_label' ) ? mankai_portal_get_sales_tax_label() : __( 'Sales tax', 'mankai-crm' );
		$line_items[] = array(
			"line_items[{$line_idx}][price_data][currency]" => $stripe_cur,
			"line_items[{$line_idx}][price_data][product_data][name]" => $tax_lbl,
			"line_items[{$line_idx}][price_data][unit_amount]" => mankai_portal_stripe_amount_to_minor_units( $tax_tot['tax_total'] ?? 0, $currency ),
			"line_items[{$line_idx}][quantity]" => 1,
		);
	}

	return $line_items;
}

/**
 * The currency a gallery's print cart is charged in.
 *
 * One reader for both sides of the flow - the checkout that creates the
 * Session/PayPal order below, and the return verification that has to recognise
 * what came back - so the two can never drift. They used to be written out
 * separately, which is how the return handler came to verify the amount against
 * whatever currency Stripe reported instead of the one the cart was priced in.
 *
 * Returns '' only when nothing usable could be resolved; callers treat that as
 * "do not charge / do not fulfill" rather than guessing a code.
 *
 * @param int $session_id Session post ID behind the gallery (0 when unknown).
 * @return string Three-letter upper-case ISO code, or '' when unresolvable.
 */
function mankai_portal_print_cart_currency( $session_id ) {
	$currency = function_exists( 'mankai_portal_get_currency' ) ? mankai_portal_get_currency( (int) $session_id ) : mankai_portal_get_default_currency();
	$currency = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $currency ) );
	$currency = substr( $currency, 0, 3 );
	if ( function_exists( 'mankai_portal_gateway_paypal_currency_code' ) ) {
		$currency = mankai_portal_gateway_paypal_currency_code( $currency );
	}
	return 3 === strlen( (string) $currency ) ? (string) $currency : '';
}

/**
 * Whether a returned Checkout Session actually charged the expected print total
 * in the expected currency.
 *
 * The unified-cart return compared `amount_total` and nothing else. Minor units
 * carry no scale of their own, so the conversion back to major units took its
 * scale from whatever currency Stripe reported - which meant a Session that
 * charged the right NUMBER in the wrong money verified clean: 29,800 MXN was
 * accepted for a 29,800 JPY cart, then recorded, fulfilled and invoiced at the
 * JPY figure. The currency must now be the one the cart was priced in, and
 * anything missing fails closed rather than defaulting to the expected value.
 * Same gate integrations/stripe.php already applies to the pre-unified print
 * return, and src/portal/gallery-view.php to the selection-extras return.
 *
 * @param array  $session_resp      Checkout Session as returned by the Stripe API.
 * @param float  $expected_total    Expected charge in major units.
 * @param string $expected_currency Expected ISO code, from mankai_portal_print_cart_currency().
 * @return bool True only when the charge matches; false means do not fulfill.
 */
function mankai_portal_print_cart_stripe_amount_matches( $session_resp, $expected_total, $expected_currency ) {
	if ( ! is_array( $session_resp ) || ! isset( $session_resp['amount_total'] ) ) {
		return false;
	}
	$expected_total    = (float) $expected_total;
	$expected_currency = strtoupper( sanitize_text_field( (string) $expected_currency ) );
	$got_currency      = strtoupper( sanitize_text_field( (string) ( $session_resp['currency'] ?? '' ) ) );
	if ( $expected_total <= 0 || '' === $expected_currency || '' === $got_currency || $got_currency !== $expected_currency ) {
		return false;
	}
	$got_amount = mankai_portal_stripe_minor_units_to_amount( (int) $session_resp['amount_total'], $got_currency );
	// Tolerance scaled to the currency's minor unit: the raw 0.01 constant is one
	// cent, which against a zero-decimal currency is 1/100 of the smallest unit it
	// can express, so a one-unit rounding difference failed this gate.
	if ( function_exists( 'mankai_portal_amounts_match' ) ) {
		return mankai_portal_amounts_match( $got_amount, $expected_total, $got_currency );
	}
	$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.02;
	return abs( (float) $got_amount - $expected_total ) <= $tol;
}

// ── AJAX: Checkout unified cart ──────────────────────────────
add_action( 'wp_ajax_mankai_unified_cart_checkout', 'mankai_portal_ajax_unified_cart_checkout' );
/**
 * Starts Stripe or PayPal checkout for the current user's gallery cart and returns the URL as JSON.
 *
 * @return void
 */
function mankai_portal_ajax_unified_cart_checkout() {
	check_ajax_referer( 'mankai_gallery_frontend', 'nonce' );
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( __( 'Not logged in.', 'mankai-crm' ) );
	}

	$user_id    = get_current_user_id();
	$gallery_id = absint( $_POST['gallery_id'] ?? 0 );
	if ( ! $gallery_id ) {
		wp_send_json_error( array( 'message' => __( 'Gallery ID is missing.', 'mankai-crm' ) ) );
	}

	$cart_key = 'mankai_ucart_' . $user_id . '_' . $gallery_id;
	$cart     = get_transient( $cart_key );

	if ( ! is_array( $cart ) || empty( $cart ) ) {
		wp_send_json_error( array( 'message' => __( 'Your cart is empty.', 'mankai-crm' ) ) );
	}

	$gallery = function_exists( 'mankai_portal_get_gallery' ) ? mankai_portal_get_gallery( $gallery_id ) : false;
	$guard   = mankai_portal_gallery_print_order_guard( $gallery, $user_id );
	if ( true !== $guard ) {
		wp_send_json_error( array( 'message' => $guard ) );
	}
	$cart = mankai_portal_ucart_reprice_or_stop( $cart_key, $cart );

	$order_items  = mankai_portal_print_order_cart_to_order_items( $cart );
	$tax_tot      = mankai_portal_print_order_order_items_tax_totals( $order_items );
	$charge_total = $tax_tot['grand_total'];

	if ( $charge_total <= 0 ) {
		wp_send_json_error( array( 'message' => __( 'Cart total is invalid.', 'mankai-crm' ) ) );
	}

	$session_id = (int) ( $gallery['session_id'] ?? 0 );
	$currency   = mankai_portal_print_cart_currency( $session_id );
	if ( '' === $currency ) {
		wp_send_json_error( array( 'message' => __( 'Currency is not configured for this gallery.', 'mankai-crm' ) ) );
	}
	$active_gw = function_exists( 'mankai_portal_get_active_gateway' ) ? mankai_portal_get_active_gateway() : 'paypal';

	if ( function_exists( 'mankai_portal_gateway_is_ready' ) && ! mankai_portal_gateway_is_ready() ) {
		wp_send_json_error( array( 'message' => __( 'Payment gateway is not configured. Please contact the photographer.', 'mankai-crm' ) ) );
	}

	$gallery_url = function_exists( 'mankai_portal_get_view_gallery_url' )
		? mankai_portal_get_view_gallery_url( $gallery_id )
		: home_url();

	$shipping_address = mankai_portal_ucart_posted_shipping_address();
	if ( null === $shipping_address ) {
		wp_send_json_error( array( 'message' => __( 'Shipping address is required.', 'mankai-crm' ) ) );
	}

	update_user_meta( $user_id, '_mankai_portal_shipping_address', $shipping_address );

	$desc = sprintf( /* translators: %s: the gallery's title */ __( 'Print order - %s', 'mankai-crm' ), get_the_title( $gallery_id ) );

	// Only the older PayPal API path (no order context) reads these; every other payment keeps its own cart.
	$ucart_ttl = function_exists( 'mankai_portal_stripe_checkout_ttl' ) ? mankai_portal_stripe_checkout_ttl() : 259200;
	set_transient( 'mankai_ucart_pending_' . $user_id . '_' . $gallery_id, $cart, $ucart_ttl );
	set_transient( 'mankai_ucart_ship_' . $user_id . '_' . $gallery_id, $shipping_address, $ucart_ttl );

	if ( 'stripe' === $active_gw && function_exists( 'mankai_portal_stripe_is_configured' ) && mankai_portal_stripe_is_configured() ) {
		$return_url = add_query_arg(
			array(
				'cp_uc_stripe_capture' => '1',
				'cp_uc_gallery'        => $gallery_id,
				'cp_stripe_session'    => '{CHECKOUT_SESSION_ID}',
			),
			$gallery_url
		);
		$return_url = str_replace( '%7BCHECKOUT_SESSION_ID%7D', '{CHECKOUT_SESSION_ID}', $return_url );

		$line_items = mankai_portal_print_cart_stripe_line_items( $cart, $order_items, $tax_tot, $currency );

		$stripe_data = array(
			'mode'                 => 'payment',
			'success_url'          => $return_url,
			'cancel_url'           => $gallery_url,
			'metadata[gallery_id]' => $gallery_id,
			'metadata[user_id]'    => $user_id,
			'metadata[type]'       => 'unified_print_order',
		);
		foreach ( $line_items as $li ) {
			$stripe_data = array_merge( $stripe_data, $li );
		}

		$user = get_userdata( $user_id );
		if ( $user && $user->user_email ) {
			$stripe_data['customer_email'] = $user->user_email;
		}

		$result = mankai_portal_stripe_api_request( 'checkout/sessions', $stripe_data );
		if ( ! is_wp_error( $result ) && ! empty( $result['url'] ) && ! empty( $result['id'] ) ) {
			// The session's own cart: what its return records, whatever the client does next.
			mankai_portal_ucart_remember_checkout( mankai_portal_ucart_payment_token( 'stripe', (string) $result['id'] ), $cart, $shipping_address, $user_id, $gallery_id, (string) $result['id'] );
			wp_send_json_success( array( 'checkout_url' => $result['url'] ) );
		}
		$stripe_msg = is_wp_error( $result ) ? $result->get_error_message() : '';
		wp_send_json_error(
			array(
				'message' => $stripe_msg
					? __( 'Could not initiate Stripe checkout: ', 'mankai-crm' ) . $stripe_msg
					: __( 'Could not initiate Stripe checkout.', 'mankai-crm' ),
			)
		);
	}

	// PayPal fallback.
	$return_url = add_query_arg(
		array(
			'cp_uc_pp_capture'  => '1',
			'cp_uc_print_order' => '1',
			'cp_uc_gallery'     => $gallery_id,
			'cp_uc_user'        => $user_id,
		),
		$gallery_url
	);

	if ( function_exists( 'mankai_pi_paypal_create_bound_order' ) ) {
		// The order context keeps this order's own cart and address (read back by its return).
		$paypal_bound = mankai_pi_paypal_create_bound_order(
			function_exists( 'mankai_portal_round_money' ) ? mankai_portal_round_money( $charge_total ) : round( (float) $charge_total, 2 ),
			$currency,
			$desc,
			array(
				'purpose'    => 'unified_print_order',
				'gallery_id' => $gallery_id,
				'user_id'    => $user_id,
				'cart'       => $cart,
				'shipping'   => $shipping_address,
			),
			array(
				'return_url' => $return_url,
				'cancel_url' => $gallery_url,
			)
		);
		if ( ! is_wp_error( $paypal_bound ) && ! empty( $paypal_bound['approve_url'] ) ) {
			wp_send_json_success( array( 'checkout_url' => $paypal_bound['approve_url'] ) );
		}
		if ( is_wp_error( $paypal_bound ) ) {
			wp_send_json_error( array( 'message' => $paypal_bound->get_error_message() ) );
		}
	}

	if ( function_exists( 'mankai_portal_paypal_create_order_api' ) ) {
		// PayPal validates a money `value` against the currency it is denominated
		// in and rejects a decimal part outright for HUF, JPY and TWD - a set that
		// is NOT Stripe's zero-decimal set, so the shared currency table alone gets
		// HUF and TWD wrong here. mankai_portal_paypal_create_order_api() formats
		// nothing of its own, so a hardcoded 2 made this legacy fallback unusable
		// in those currencies (Phase 3 fixed the same literal in the three PayPal
		// amount sites in features/payment-integrity/paypal.php).
		$pp_decimals   = function_exists( 'mankai_pi_paypal_currency_decimals' )
			? (int) mankai_pi_paypal_currency_decimals( $currency )
			: 2;
		$paypal_result = mankai_portal_paypal_create_order_api(
			number_format( $charge_total, $pp_decimals, '.', '' ),
			$currency,
			$desc,
			$return_url,
			$gallery_url
		);

		if ( is_array( $paypal_result ) && ! empty( $paypal_result['approve_url'] ) ) {
			wp_send_json_success( array( 'checkout_url' => $paypal_result['approve_url'] ) );
		}
		if ( is_array( $paypal_result ) && ! empty( $paypal_result['error'] ) ) {
			wp_send_json_error( array( 'message' => $paypal_result['error'] ) );
		}
	}

	wp_send_json_error( array( 'message' => __( 'Could not initiate payment.', 'mankai-crm' ) ) );
}

// ── Capture: Stripe return for unified cart ──────────────────
add_action( 'init', 'mankai_portal_maybe_capture_unified_stripe_return', 4 );
/**
 * Records a paid Stripe Checkout return for a unified print cart, then redirects.
 *
 * @return void
 */
function mankai_portal_maybe_capture_unified_stripe_return() {
	if ( empty( $_GET['cp_uc_stripe_capture'] ) || empty( $_GET['cp_uc_gallery'] ) || empty( $_GET['cp_stripe_session'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Stripe return for a signed-in client: the Session is fetched from Stripe and must be paid and bound to this gallery and user.
		return;
	}
	if ( ! is_user_logged_in() || ! function_exists( 'mankai_portal_stripe_api_request' ) ) {
		return;
	}

	$gallery_id = absint( $_GET['cp_uc_gallery'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Stripe return for a signed-in client: the Session is fetched from Stripe and must be paid and bound to this gallery and user.
	$cs_id      = mankai_portal_stripe_checkout_session_id( sanitize_text_field( wp_unslash( (string) ( $_GET['cp_stripe_session'] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Stripe return for a signed-in client: the Session is fetched from Stripe and must be paid and bound to this gallery and user.
	$user_id    = get_current_user_id();
	$pay_token  = mankai_portal_ucart_payment_token( 'stripe', $cs_id );

	// Only this session counts: the same client may already have ordered from this gallery before.
	if ( '' === $pay_token || mankai_portal_ucart_payment_is_recorded( 'stripe', $cs_id ) ) {
		mankai_portal_ucart_return_redirect( $gallery_id );
		return;
	}

	$session_resp = mankai_portal_stripe_api_request( 'checkout/sessions/' . $cs_id, array(), 'GET' );
	if ( is_wp_error( $session_resp ) || ( $session_resp['payment_status'] ?? '' ) !== 'paid' || ! mankai_pi_stripe_session_is_for( $session_resp, $gallery_id, $user_id, 'unified_print_order' ) ) {
		return;
	}

	$pi_id   = function_exists( 'mankai_portal_stripe_normalize_payment_intent_id' )
		? mankai_portal_stripe_normalize_payment_intent_id( $session_resp['payment_intent'] ?? null )
		: sanitize_text_field( (string) ( $session_resp['payment_intent'] ?? '' ) );
	$payload = mankai_portal_ucart_checkout_payload( $pay_token, $user_id, $gallery_id );

	$existing_pay = ( $pi_id && function_exists( 'mankai_portal_find_payment_id_by_gateway_transaction_id' ) ) ? mankai_portal_find_payment_id_by_gateway_transaction_id( $pi_id ) : 0;
	if ( $existing_pay ) {
		mankai_portal_ucart_finish( 'stripe', $cs_id, $existing_pay, $user_id, $gallery_id, $payload['legacy'] );
		return;
	}

	$cart = $payload['cart'];
	if ( empty( $cart ) ) {
		return;
	}

	$order_items     = mankai_portal_print_order_cart_to_order_items( $cart );
	$tax_tot         = mankai_portal_print_order_order_items_tax_totals( $order_items );
	$amount_expected = function_exists( 'mankai_portal_round_money' ) ? mankai_portal_round_money( $tax_tot['grand_total'] ) : round( $tax_tot['grand_total'], 2 );

	// Verify the charge against the cart BEFORE anything records success
	// (invariant I1). Minor units carry no scale of their own: 5000 is $50.00 but
	// ¥5000, so this used to read amount_total at the scale of whatever currency
	// Stripe reported and compare only the number - which let the right figure in
	// the wrong money through. The expected currency comes from the same reader
	// the checkout priced the cart with, so the two cannot disagree.
	$expected_currency = mankai_portal_print_cart_currency( (int) get_post_meta( $gallery_id, 'mankai_session_id', true ) );
	if ( ! mankai_portal_print_cart_stripe_amount_matches( $session_resp, $amount_expected, $expected_currency ) ) {
		return;
	}

	// Paid: if this request dies before recording, the pending sweep finishes it.
	if ( function_exists( 'mankai_pi_stripe_pending_put' ) ) {
		mankai_pi_stripe_pending_put(
			'ucart',
			$payload['legacy'] ? mankai_portal_ucart_legacy_token( $user_id, $gallery_id ) : $pay_token,
			array(
				'status'     => 'paid',
				'cs_id'      => $cs_id,
				'cart'       => $cart,
				'user_id'    => $user_id,
				'gallery_id' => $gallery_id,
			)
		);
	}

	$recorded_id = mankai_portal_ucart_record_once( 'stripe', $cs_id, $pi_id, $gallery_id, $user_id, $cart, $amount_expected, $payload['shipping'] );
	if ( $recorded_id ) {
		mankai_portal_ucart_finish( 'stripe', $cs_id, $recorded_id, $user_id, $gallery_id, $payload['legacy'] );
	}
}

// ── Capture: PayPal return for unified cart ──────────────────
add_action( 'init', 'mankai_portal_maybe_capture_unified_paypal_return', 4 );
/**
 * Captures a PayPal return for a unified print cart and records the order.
 *
 * @return void
 */
function mankai_portal_maybe_capture_unified_paypal_return() {
	if ( empty( $_GET['cp_uc_pp_capture'] ) || empty( $_GET['cp_uc_print_order'] ) || empty( $_GET['token'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- PayPal return for a signed-in client: gallery ownership is checked and the order is captured and verified through PayPal.
		return;
	}
	if ( ! is_user_logged_in() ) {
		return;
	}

	$gallery_id = absint( $_GET['cp_uc_gallery'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- PayPal return for a signed-in client: gallery ownership is checked and the order is captured and verified through PayPal.
	$order_id   = sanitize_text_field( wp_unslash( (string) ( $_GET['token'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- PayPal return for a signed-in client: gallery ownership is checked and the order is captured and verified through PayPal.
	$user_id    = get_current_user_id();

	if ( ! $gallery_id || ! $order_id ) {
		return;
	}

	// Only this PayPal order counts: the same client may already have ordered from this gallery before.
	if ( mankai_portal_ucart_payment_is_recorded( 'paypal', $order_id ) ) {
		mankai_portal_ucart_return_redirect( $gallery_id );
		return;
	}

	$pp_ctx = function_exists( 'mankai_pi_paypal_order_ctx_get' ) ? mankai_pi_paypal_order_ctx_get( $order_id ) : null;
	if ( is_array( $pp_ctx ) && ( absint( $pp_ctx['gallery_id'] ?? 0 ) !== $gallery_id || absint( $pp_ctx['user_id'] ?? 0 ) !== $user_id ) ) {
		return;
	}
	$payload = mankai_portal_ucart_checkout_payload( mankai_portal_ucart_payment_token( 'paypal', $order_id ), $user_id, $gallery_id, $pp_ctx );
	$cart    = $payload['cart'];
	if ( empty( $cart ) ) {
		return;
	}

	$order_items     = mankai_portal_print_order_cart_to_order_items( $cart );
	$tax_tot         = mankai_portal_print_order_order_items_tax_totals( $order_items );
	$amount_expected = function_exists( 'mankai_portal_round_money' ) ? mankai_portal_round_money( $tax_tot['grand_total'] ) : round( $tax_tot['grand_total'], 2 );
	$currency        = function_exists( 'mankai_portal_get_currency' )
		? ( mankai_portal_get_currency( (int) get_post_meta( $gallery_id, 'mankai_session_id', true ) ) ? mankai_portal_get_currency( (int) get_post_meta( $gallery_id, 'mankai_session_id', true ) ) : mankai_portal_get_default_currency() )
		: mankai_portal_get_default_currency();
	if ( function_exists( 'mankai_portal_gateway_paypal_currency_code' ) ) {
		$currency = mankai_portal_gateway_paypal_currency_code( $currency );
	}

	$txn_id          = '';
	$captured_amount = 0.0;
	if ( function_exists( 'mankai_pi_paypal_capture_order_verified' ) ) {
		$cap = mankai_pi_paypal_capture_order_verified(
			$order_id,
			array(
				'currency' => $currency,
				'amount'   => $amount_expected,
				'purpose'  => 'unified_print_order',
			),
			true // Only an order this site created and bound may be captured as this gallery's print order.
		);
		if ( is_wp_error( $cap ) ) {
			return;
		}
		$txn_id          = (string) ( $cap['txn_id'] ?? '' );
		$captured_amount = (float) ( $cap['amount'] ?? 0 );
	} else {
		$client_id = mankai_portal_get_setting( MANKAI_PORTAL_OPT_PAYPAL_CLIENT_ID, '' );
		$secret    = mankai_portal_gateway_secret_get( MANKAI_PORTAL_OPT_PAYPAL_SECRET );
		$mode      = mankai_portal_get_setting( MANKAI_PORTAL_OPT_PAYPAL_MODE, 'sandbox' );
		$base_url  = ( 'live' === $mode ) ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';

		$token_resp = wp_remote_post(
			$base_url . '/v1/oauth2/token',
			array(
				'headers' => array(
					'Authorization' => 'Basic ' . base64_encode( $client_id . ':' . $secret ),
					'Content-Type'  => 'application/x-www-form-urlencoded',
				),
				'body'    => 'grant_type=client_credentials',
			)
		);
		if ( is_wp_error( $token_resp ) ) {
			return;
		}

		$token_body   = json_decode( wp_remote_retrieve_body( $token_resp ), true );
		$access_token = $token_body['access_token'] ?? '';
		if ( ! $access_token ) {
			return;
		}

		$capture_resp = wp_remote_post(
			$base_url . '/v2/checkout/orders/' . $order_id . '/capture',
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $access_token,
					'Content-Type'  => 'application/json',
				),
				'body'    => '{}',
			)
		);
		if ( is_wp_error( $capture_resp ) ) {
			return;
		}

		$cap_body = json_decode( wp_remote_retrieve_body( $capture_resp ), true );
		if ( 'COMPLETED' !== ( $cap_body['status'] ?? '' ) ) {
			return;
		}

		foreach ( (array) ( $cap_body['purchase_units'] ?? array() ) as $pu ) {
			foreach ( (array) ( $pu['payments']['captures'] ?? array() ) as $cap ) {
				$txn_id = $cap['id'] ?? '';
				if ( isset( $cap['amount']['value'] ) ) {
					$captured_amount = function_exists( 'mankai_portal_to_float' ) ? mankai_portal_to_float( (string) $cap['amount']['value'] ) : (float) $cap['amount']['value'];
				}
			}
		}

		$tol = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? MANKAI_PORTAL_TOLERANCE : 0.05;
		if ( $captured_amount <= 0 || abs( $captured_amount - $amount_expected ) > $tol ) {
			return;
		}
	}

	$recorded_id = mankai_portal_ucart_record_once( 'paypal', $order_id, $txn_id, $gallery_id, $user_id, $cart, $amount_expected, $payload['shipping'] );
	if ( $recorded_id ) {
		mankai_portal_ucart_finish( 'paypal', $order_id, $recorded_id, $user_id, $gallery_id, $payload['legacy'] );
	}
}

/**
 * Records a unified print order as a payment and an invoice.
 *
 * @param int    $gallery_id       Gallery post ID.
 * @param int    $user_id          Client user ID.
 * @param array  $cart             Cart line rows.
 * @param float  $amount           Order total.
 * @param string $gateway          Payment gateway slug.
 * @param string $txn_id           Gateway transaction ID.
 * @param array  $shipping_address Shipping address, or empty.
 * @return int Payment post ID, or 0 when the payment could not be created.
 */
function mankai_portal_record_unified_print_order( $gallery_id, $user_id, $cart, $amount, $gateway, $txn_id = '', $shipping_address = array() ) {
	$session_id = (int) get_post_meta( $gallery_id, 'mankai_session_id', true );
	$currency   = function_exists( 'mankai_portal_get_currency' ) && $session_id ? mankai_portal_get_currency( $session_id ) : mankai_portal_get_default_currency();

	$order_items = mankai_portal_ucart_order_items_with_details( mankai_portal_print_order_cart_to_order_items( $cart ), (array) $cart, $gallery_id );

	$payment_id = wp_insert_post(
		array(
			'post_type'   => defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ? MANKAI_PORTAL_PAYMENT_CPT : 'mankai_crm_payment',
			'post_status' => 'publish',
			'post_title'  => mankai_i18n_payment_title( 'print_order', get_the_title( $gallery_id ) ),
		),
		true
	);

	if ( is_wp_error( $payment_id ) || ! $payment_id ) {
		return 0;
	}

	update_post_meta( $payment_id, 'mankai_client_user_id', $user_id );
	update_post_meta( $payment_id, 'mankai_project_id', $session_id ? $session_id : 0 );
	update_post_meta( $payment_id, 'mankai_amount', $amount );
	update_post_meta( $payment_id, 'mankai_currency', $currency );
	update_post_meta( $payment_id, 'mankai_paid_at', current_time( 'mysql' ) );
	update_post_meta( $payment_id, 'mankai_payment_status', 'completed' );
	update_post_meta( $payment_id, 'mankai_payment_method', $gateway );
	update_post_meta( $payment_id, 'mankai_payment_type', 'print_order' );
	update_post_meta( $payment_id, 'mankai_payment_category', 'print_order' );
	update_post_meta( $payment_id, 'mankai_gateway_provider', $gateway );
	update_post_meta( $payment_id, 'mankai_applies_to_project_balance', 0 );
	if ( $txn_id ) {
		update_post_meta( $payment_id, 'mankai_gateway_transaction_id', $txn_id );
	}
	update_post_meta( $payment_id, 'mankai_print_order_gallery_id', $gallery_id );
	// Print file + card per line (fulfill.jpg / card.jpg), as the older order paths make.
	$copied = function_exists( 'mankai_print_copy_order_items' ) ? mankai_print_copy_order_items( (int) $payment_id, $gallery_id, $order_items ) : $order_items;
	if ( ! is_wp_error( $copied ) ) {
		$order_items = $copied;
	}
	update_post_meta( $payment_id, 'mankai_print_order_items', $order_items );
	update_post_meta( $payment_id, 'mankai_print_order_status', 'paid' );

	if ( ! empty( $shipping_address ) && is_array( $shipping_address ) ) {
		update_post_meta( $payment_id, 'mankai_print_order_shipping_address', $shipping_address );
	}

	$ship_settings = get_option( 'mankai_portal_print_shipping', array() );
	$ship_mode     = isset( $ship_settings['mode'] ) ? sanitize_key( $ship_settings['mode'] ) : 'direct';
	update_post_meta( $payment_id, 'mankai_print_order_shipping_mode', $ship_mode );

	do_action( 'mankai_portal_payment_recorded', $payment_id, $session_id ?: 0, $user_id );
	do_action( 'mankai_portal_print_order_placed', $payment_id, $gallery_id, $user_id, $order_items );

	mankai_portal_create_print_order_invoice( $payment_id, $gallery_id, $user_id, $order_items, $amount, $currency, $shipping_address );

	return $payment_id;
}

/**
 * Creates a paid print-order invoice and links it to the payment.
 *
 * @param int    $payment_id       Payment post ID.
 * @param int    $gallery_id       Gallery post ID.
 * @param int    $user_id          Client user ID.
 * @param array  $order_items      Print order line rows.
 * @param float  $amount           Invoice total.
 * @param string $currency         Currency code.
 * @param array  $shipping_address Shipping address, or empty.
 * @return int Invoice post ID, or 0 when the invoice could not be created.
 */
function mankai_portal_create_print_order_invoice( $payment_id, $gallery_id, $user_id, $order_items, $amount, $currency, $shipping_address = array() ) {
	if ( ! defined( 'MANKAI_PORTAL_INVOICE_CPT' ) ) {
		return 0;
	}

	$invoice_id = wp_insert_post(
		array(
			'post_type'   => MANKAI_PORTAL_INVOICE_CPT,
			'post_status' => 'publish',
			'post_title'  => __( 'Print order invoice', 'mankai-crm' ),
		),
		true
	);

	if ( is_wp_error( $invoice_id ) || ! $invoice_id ) {
		return 0;
	}

	wp_update_post(
		array(
			'ID'         => $invoice_id,
			'post_title' => sprintf(
				/* translators: %d: invoice post ID */
				__( 'Print Order Invoice #%d', 'mankai-crm' ),
				$invoice_id
			),
		)
	);

	$line_items = array();
	foreach ( $order_items as $idx => $oi ) {
		if ( ! is_array( $oi ) ) {
			continue;
		}
		$line_items[] = array(
			'id'            => 'print_' . (int) $idx,
			'label'         => trim( (string) ( $oi['product_name'] ?? '' ) ),
			'amount'        => (float) ( $oi['price'] ?? 0 ),
			'group'         => 'print_orders',
			'group_label'   => __( 'Prints', 'mankai-crm' ),
			'attachment_id' => ! empty( $oi['attachment_id'] ) ? absint( $oi['attachment_id'] ) : 0,
		);
	}

	$norm = function_exists( 'mankai_portal_normalize_invoice_line_items_list' )
		? mankai_portal_normalize_invoice_line_items_list( $line_items )
		: array();

	$subtotal = 0.0;
	foreach ( $norm as $row ) {
		$subtotal += isset( $row['amount'] ) ? (float) $row['amount'] : 0.0;
	}
	$subtotal = function_exists( 'mankai_portal_round_money' ) ? mankai_portal_round_money( $subtotal ) : round( $subtotal, 2 );

	$tax_key = defined( 'MANKAI_PORTAL_INVOICE_TAXES_ENABLED_META_KEY' ) ? MANKAI_PORTAL_INVOICE_TAXES_ENABLED_META_KEY : 'mankai_invoice_taxes_enabled';

	update_post_meta( $invoice_id, 'mankai_client_user_id', $user_id );
	update_post_meta( $invoice_id, 'mankai_invoice_status', 'paid' );
	update_post_meta( $invoice_id, 'mankai_invoice_total', function_exists( 'mankai_portal_round_money' ) ? mankai_portal_round_money( $amount ) : round( (float) $amount, 2 ) );
	update_post_meta( $invoice_id, 'mankai_currency', $currency );
	update_post_meta( $invoice_id, 'mankai_invoice_line_items', $norm );
	update_post_meta( $invoice_id, 'mankai_payment_id', $payment_id );
	update_post_meta( $invoice_id, 'mankai_gallery_id', $gallery_id );
	update_post_meta( $invoice_id, 'mankai_invoice_type', MANKAI_PORTAL_INVOICE_TYPE_PRINT_ORDER );
	update_post_meta( $invoice_id, 'mankai_issued_at', current_time( 'mysql' ) );
	update_post_meta( $invoice_id, 'mankai_paid_at', current_time( 'mysql' ) );
	update_post_meta( $invoice_id, 'mankai_payment_mode', 'pay_in_full' );
	update_post_meta( $invoice_id, 'mankai_finance_charge_percent', '0' );
	update_post_meta( $invoice_id, $tax_key, 1 );

	if ( function_exists( 'mankai_portal_sanitize_decimal' ) ) {
		update_post_meta( $invoice_id, 'mankai_total_amount', mankai_portal_sanitize_decimal( (string) $subtotal ) );
	} else {
		update_post_meta( $invoice_id, 'mankai_total_amount', $subtotal );
	}

	if ( ! empty( $shipping_address ) && is_array( $shipping_address ) ) {
		update_post_meta( $invoice_id, 'mankai_shipping_address', $shipping_address );
	}

	if ( function_exists( 'mankai_portal_snapshot_tax_rate_on_save' ) ) {
		mankai_portal_snapshot_tax_rate_on_save( $invoice_id );
	}

	update_post_meta( $payment_id, 'mankai_invoice_id', $invoice_id );
	update_post_meta( $payment_id, 'mankai_project_id', $invoice_id );
	update_post_meta( $payment_id, 'mankai_applies_to_project_balance', 1 );

	if ( function_exists( 'mankai_portal_invalidate_ledger_cache' ) ) {
		mankai_portal_invalidate_ledger_cache( $invoice_id );
	}

	return $invoice_id;
}

/**
 * Send the five retired catalog routes (print-product-sizes, -types, -frames, -finishes and -pricing)
 * to Products. They are no longer routes; an old bookmark to one still lands on Products because
 * this runs on admin_init, before the portal boots at priority 0.
 *
 * @return void
 */
function mankai_admin_portal_redirect_retired_print_product_routes() {
	if ( ! function_exists( 'mankai_admin_portal_is_mankai_admin_request' ) || ! mankai_admin_portal_is_mankai_admin_request() ) {
		return;
	}
	$route = isset( $_GET['route'] ) ? sanitize_key( (string) wp_unslash( $_GET['route'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! in_array( $route, array( 'print-product-sizes', 'print-product-types', 'print-product-frames', 'print-product-finishes', 'print-product-pricing' ), true ) ) {
		return;
	}
	if ( ! function_exists( 'mankai_admin_portal_url' ) ) {
		return;
	}
	wp_safe_redirect( mankai_admin_portal_url( 'print-products' ) );
	exit;
}
add_action( 'admin_init', 'mankai_admin_portal_redirect_retired_print_product_routes', -1 );
