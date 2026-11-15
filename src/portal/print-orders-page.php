<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Live client-portal Print orders list (flat Sessions language).
 * Row click opens an order modal. No separate view route.
 */

/**
 * Whether Print orders should flatten for the PWA surface.
 *
 * @return bool
 */
function mankai_portal_prints_is_pwa_surface() {
	return function_exists( 'mankai_portal_pwa_is_surface' ) && mankai_portal_pwa_is_surface();
}

/**
 * Requested print-order record id (`?cp_print_order=`).
 *
 * @return int
 */
function mankai_portal_prints_requested_id() {
	if ( ! mankai_request_has_get( 'cp_print_order' ) ) {
		return 0;
	}
	return mankai_request_get_int( 'cp_print_order' );
}

/**
 * The client's latest print order from one gallery: what that gallery's Track your print order opens.
 *
 * @param int $user_id    Client user ID.
 * @param int $gallery_id Gallery post ID.
 * @return int Payment post ID, 0 when they have none.
 */
function mankai_portal_prints_latest_order_for_gallery( $user_id, $gallery_id ) {
	global $wpdb;
	$user_id    = absint( $user_id );
	$gallery_id = absint( $gallery_id );
	if ( ! $user_id || ! $gallery_id || ! isset( $wpdb ) || ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return 0;
	}
	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT p.ID
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} mc ON (mc.post_id = p.ID AND mc.meta_key = 'mankai_client_user_id' AND mc.meta_value = %s)
			INNER JOIN {$wpdb->postmeta} mcat ON (mcat.post_id = p.ID AND mcat.meta_key = 'mankai_payment_category' AND mcat.meta_value = 'print_order')
			INNER JOIN {$wpdb->postmeta} mg ON (mg.post_id = p.ID AND mg.meta_key = 'mankai_print_order_gallery_id' AND mg.meta_value = %s)
			WHERE p.post_type = %s AND p.post_status = 'publish'
			ORDER BY p.post_date DESC
			LIMIT 1",
			(string) $user_id,
			(string) $gallery_id,
			MANKAI_PORTAL_PAYMENT_CPT
		)
	);
}

/**
 * Returns published print-order payment IDs for a client user.
 *
 * @param int $user_id Client user ID.
 * @return int[] Payment post IDs, newest first, or an empty array when none match.
 */
function mankai_portal_prints_order_ids_for_user( $user_id ) {
	global $wpdb;

	$user_id = absint( $user_id );
	if ( ! $user_id || ! isset( $wpdb ) || ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return array();
	}

	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT p.ID
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} mc ON (mc.post_id = p.ID AND mc.meta_key = 'mankai_client_user_id' AND mc.meta_value = %s)
			INNER JOIN {$wpdb->postmeta} mcat ON (mcat.post_id = p.ID AND mcat.meta_key = 'mankai_payment_category' AND mcat.meta_value = 'print_order')
			WHERE p.post_type = %s AND p.post_status = 'publish'
			ORDER BY p.post_date DESC
			LIMIT 50",
			(string) $user_id,
			MANKAI_PORTAL_PAYMENT_CPT
		)
	);

	return array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
}

/**
 * Maps a print order status slug to the client-facing slug.
 *
 * @param string $slug Raw status slug.
 * @return string Client-facing status slug.
 */
function mankai_portal_prints_client_status( $slug ) {
	$slug = sanitize_key( (string) $slug );
	if ( function_exists( 'mankai_get_print_order_client_status' ) ) {
		$slug = sanitize_key( (string) mankai_get_print_order_client_status( $slug ) );
	}
	if ( 'canceled' === $slug ) {
		return 'cancelled';
	}
	return $slug ? $slug : 'paid';
}

/**
 * Returns the translated label for a print order status.
 *
 * @param string $status Status slug.
 * @return string Translated status label.
 */
function mankai_portal_prints_status_label( $status ) {
	$status = mankai_portal_prints_client_status( $status );
	if ( function_exists( 'mankai_get_print_order_status_label' ) ) {
		return (string) mankai_get_print_order_status_label( $status );
	}
	$map = array(
		'pending'    => __( 'Pending', 'mankai-crm' ),
		'paid'       => __( 'Paid', 'mankai-crm' ),
		'processing' => __( 'Processing', 'mankai-crm' ),
		'shipped'    => __( 'Shipped', 'mankai-crm' ),
		'delivered'  => __( 'Delivered', 'mankai-crm' ),
		'cancelled'  => __( 'Cancelled', 'mankai-crm' ),
	);
	return $map[ $status ] ?? ucfirst( $status );
}

/**
 * Returns the status pill CSS class for a print order status.
 *
 * @param string $status Status slug.
 * @return string CSS class for the pill.
 */
function mankai_portal_prints_pill_class( $status ) {
	$status = mankai_portal_prints_client_status( $status );
	if ( in_array( $status, array( 'cancelled' ), true ) ) {
		return 'cp-home-pill--muted';
	}
	if ( in_array( $status, array( 'delivered' ), true ) ) {
		return 'cp-home-pill--ok';
	}
	if ( in_array( $status, array( 'processing', 'pending' ), true ) ) {
		return 'cp-home-pill--wait';
	}
	return 'cp-home-pill--info';
}

/**
 * Returns the list filter bucket for a print order status.
 *
 * @param string $status Status slug.
 * @return string One of open, shipped, or delivered.
 */
function mankai_portal_prints_bucket( $status ) {
	$status = mankai_portal_prints_client_status( $status );
	if ( in_array( $status, array( 'delivered', 'cancelled' ), true ) ) {
		return 'delivered';
	}
	if ( 'shipped' === $status ) {
		return 'shipped';
	}
	return 'open';
}

/**
 * Builds the date chip face for a print order relative to today.
 *
 * @param int $date_ts     Order date as a Unix timestamp.
 * @param int $today_start Start of today as a Unix timestamp.
 * @return array Tone, month label, day number, and ISO date.
 */
function mankai_portal_prints_date_face( $date_ts, $today_start ) {
	$date_ts     = (int) $date_ts;
	$today_start = (int) $today_start;
	if ( ! $date_ts ) {
		return array(
			'tone'  => '',
			'month' => '',
			'day'   => '',
			'iso'   => '',
		);
	}

	if ( function_exists( 'mankai_portal_sess_list_date_face' ) ) {
		$face = mankai_portal_sess_list_date_face( $date_ts, $today_start );
	} else {
		$face = array(
			'tone'  => '',
			'month' => function_exists( 'date_i18n' ) ? date_i18n( 'M', $date_ts ) : gmdate( 'M', $date_ts ),
			'day'   => function_exists( 'date_i18n' ) ? date_i18n( 'j', $date_ts ) : gmdate( 'j', $date_ts ),
			'iso'   => function_exists( 'wp_date' ) ? wp_date( 'Y-m-d', $date_ts ) : gmdate( 'Y-m-d', $date_ts ),
		);
	}

	$day_len = defined( 'DAY_IN_SECONDS' ) ? (int) DAY_IN_SECONDS : 86400;
	$diff    = (int) floor( ( $date_ts - $today_start ) / $day_len );
	$month   = function_exists( 'date_i18n' ) ? date_i18n( 'M', $date_ts ) : gmdate( 'M', $date_ts );
	$same_mo = ( function_exists( 'date_i18n' ) ? date_i18n( 'Y-n', $date_ts ) : gmdate( 'Y-n', $date_ts ) )
		=== ( function_exists( 'date_i18n' ) ? date_i18n( 'Y-n', $today_start ) : gmdate( 'Y-n', $today_start ) );

	if ( $diff <= 6 && $diff >= -6 ) {
		$tone = 'soon';
	} elseif ( $diff < 0 && ! $same_mo ) {
		$tone = 'past';
	} else {
		$tone = '';
	}

	$face['month'] = $month;
	$face['tone']  = $tone;
	return $face;
}

/**
 * Formats a print order amount as display money.
 *
 * @param float  $amount   Amount to format.
 * @param string $currency Currency code.
 * @return string Formatted money text.
 */
function mankai_portal_prints_money( $amount, $currency ) {
	if ( function_exists( 'mankai_portal_home_money' ) ) {
		return (string) mankai_portal_home_money( $amount, $currency );
	}
	if ( function_exists( 'mankai_portal_format_money_plain' ) ) {
		return (string) mankai_portal_format_money_plain( (float) $amount, (string) $currency );
	}
	return number_format( (float) $amount, 2 );
}

/**
 * Returns the print order display total, preferring the line-item sum over the stored net amount.
 *
 * @param int   $payment_id Payment post ID.
 * @param array $items      Print order line items.
 * @return float Display total.
 */
function mankai_portal_prints_display_total( $payment_id, $items ) {
	$payment_id = absint( $payment_id );
	$items      = is_array( $items ) ? $items : array();
	$line_total = 0.0;
	foreach ( $items as $it ) {
		if ( is_array( $it ) ) {
			$line_total += (float) ( $it['price'] ?? 0 );
		}
	}

	// One helper, not an inline re-derivation: gross (canonical `amount`, with
	// the legacy `payment_amount` mirror as the only fallback) minus gateway
	// refunds. This branch used to subtract the refund totals itself, a second
	// copy of mankai_portal_payment_get_net_applied_amount()'s arithmetic that could
	// drift from the ledger without anything failing (audit A6-31).
	$stored = function_exists( 'mankai_portal_payment_get_display_net_amount' )
		? (float) mankai_portal_payment_get_display_net_amount( $payment_id )
		: ( $payment_id ? (float) get_post_meta( $payment_id, 'mankai_amount', true ) : 0.0 );

	return $line_total > 0 ? $line_total : (float) $stored;
}

/**
 * Returns a tracking URL when the raw value is a web address.
 *
 * @param string $raw Raw tracking value.
 * @return string Tracking URL, or an empty string when the value is not a URL.
 */
function mankai_portal_prints_tracking_href( $raw ) {
	$tref = trim( (string) $raw );
	if ( '' === $tref ) {
		return '';
	}
	if ( function_exists( 'wp_http_validate_url' ) && wp_http_validate_url( $tref ) ) {
		return $tref;
	}
	if ( preg_match( '#\Ahttps?://#i', $tref ) ) {
		return $tref;
	}
	if ( preg_match( '#\Awww\.#i', $tref ) ) {
		return 'https://' . $tref;
	}
	return '';
}

/**
 * Builds the shipping address text for a print order, including the intercept note when that mode is set.
 *
 * @param array  $addr Shipping address fields.
 * @param string $mode Shipping mode slug.
 * @return string Shipping address text, or an empty string when line 1 is missing.
 */
function mankai_portal_prints_ship_text( $addr, $mode ) {
	$addr  = is_array( $addr ) ? $addr : array();
	$line1 = trim( (string) ( $addr['line1'] ?? '' ) );
	if ( '' === $line1 ) {
		return '';
	}
	if ( ! empty( $addr['line2'] ) ) {
		$line1 .= ', ' . trim( (string) $addr['line2'] );
	}

	$lines   = array( $line1 );
	$city    = trim( (string) ( $addr['city'] ?? '' ) );
	$state   = trim( (string) ( $addr['state'] ?? '' ) );
	$zip     = trim( (string) ( $addr['zip'] ?? '' ) );
	$city_ln = trim( $city . ( $city && ( $state || $zip ) ? ', ' : '' ) . trim( $state . ' ' . $zip ) );
	if ( $city_ln ) {
		$lines[] = $city_ln;
	}
	if ( ! empty( $addr['country'] ) ) {
		$lines[] = trim( (string) $addr['country'] );
	}
	if ( 'intercept' === sanitize_key( (string) $mode ) ) {
		$lines[] = __( 'Prints will be quality-checked by your photographer before shipping.', 'mankai-crm' );
	}

	return implode( "\n", $lines );
}

/**
 * Builds the display fields for one print order.
 *
 * @param int $payment_id  Payment post ID.
 * @param int $today_start Start of today as a Unix timestamp.
 * @return array Order fields, or an empty array when the payment ID is empty.
 */
function mankai_portal_prints_order_data( $payment_id, $today_start ) {
	$payment_id = absint( $payment_id );
	if ( ! $payment_id ) {
		return array();
	}

	$currency = strtoupper( (string) ( get_post_meta( $payment_id, 'mankai_currency', true ) ? get_post_meta( $payment_id, 'mankai_currency', true ) : ( function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : 'USD' ) ) );
	$status   = mankai_portal_prints_client_status( (string) ( get_post_meta( $payment_id, 'mankai_print_order_status', true ) ? get_post_meta( $payment_id, 'mankai_print_order_status', true ) : 'paid' ) );
	$items_in = (array) get_post_meta( $payment_id, 'mankai_print_order_items', true );
	$gal_id   = (int) get_post_meta( $payment_id, 'mankai_print_order_gallery_id', true );
	$title    = $gal_id ? sanitize_text_field( (string) get_the_title( $gal_id ) ) : '';
	if ( '' === $title ) {
		$title = sprintf(
			/* translators: %d: print order id */
			__( 'Print order #%d', 'mankai-crm' ),
			$payment_id
		);
	}

	$print_count = 0;
	$thumb       = '';
	$lines       = array();
	foreach ( $items_in as $idx => $it ) {
		if ( ! is_array( $it ) ) {
			continue;
		}
		$qty   = max( 1, absint( $it['qty'] ?? 1 ) );
		$name  = sanitize_text_field( (string) ( $it['product_name'] ?? __( 'Product', 'mankai-crm' ) ) );
		$price = (float) ( $it['price'] ?? 0 );
		$img   = ( function_exists( 'mankai_print_item_card_url' ) )
			? esc_url_raw( (string) mankai_print_item_card_url( $payment_id, $it, (int) $idx ) )
			: '';
		if ( '' === $img ) {
			$img = esc_url_raw( (string) ( $it['thumb_url'] ?? '' ) );
		}
		$print_count += $qty;
		if ( '' === $thumb && $img ) {
			$thumb = $img;
		}
		$detail = $qty > 1
			? sprintf(
				/* translators: %d: quantity */
				__( 'Qty %d', 'mankai-crm' ),
				$qty
			)
			: '';
		$lines[] = array(
			'name'   => $name,
			'detail' => $detail,
			'price'  => mankai_portal_prints_money( $price, $currency ),
			'thumb'  => $img,
		);
	}

	$sub = $print_count
		? sprintf(
			/* translators: %d: number of prints */
			_n( '%d print from your gallery', '%d prints from your gallery', $print_count, 'mankai-crm' ),
			$print_count
		)
		: __( 'Prints from your gallery', 'mankai-crm' );

	$date_ts     = (int) get_post_time( 'U', false, $payment_id );
	$face        = mankai_portal_prints_date_face( $date_ts, $today_start );
	$total       = mankai_portal_prints_display_total( $payment_id, $items_in );
	$money       = mankai_portal_prints_money( $total, $currency );
	$placed      = $date_ts
		? ( function_exists( 'date_i18n' ) ? date_i18n( 'M j', $date_ts ) : gmdate( 'M j', $date_ts ) )
		: '';
	$placed_full = $date_ts
		? ( function_exists( 'date_i18n' ) ? date_i18n( 'F j, Y', $date_ts ) : gmdate( 'F j, Y', $date_ts ) )
		: '';
	$meta        = $placed
		? sprintf(
			/* translators: 1: order id, 2: placed date */
			__( 'Order #%1$d · placed %2$s', 'mankai-crm' ),
			$payment_id,
			$placed
		)
		: sprintf(
			/* translators: %d: order id */
			__( 'Order #%d', 'mankai-crm' ),
			$payment_id
		);

	$track     = function_exists( 'mankai_portal_print_order_get_tracking' )
		? mankai_portal_print_order_get_tracking( $payment_id )
		: array(
			'url'  => '',
			'note' => '',
		);
	$track_raw = trim( (string) ( $track['url'] ?? '' ) );
	$ship      = mankai_portal_prints_ship_text(
		(array) get_post_meta( $payment_id, 'mankai_print_order_shipping_address', true ),
		(string) get_post_meta( $payment_id, 'mankai_print_order_shipping_mode', true )
	);

	return array(
		'id'          => $payment_id,
		'title'       => $title,
		'sub'         => $sub,
		'status'      => $status,
		'label'       => mankai_portal_prints_status_label( $status ),
		'pill'        => mankai_portal_prints_pill_class( $status ),
		'bucket'      => mankai_portal_prints_bucket( $status ),
		'total'       => $money,
		'show_amt'    => 'cancelled' !== $status,
		'month'       => (string) ( $face['month'] ?? '' ),
		'day'         => (string) ( $face['day'] ?? '' ),
		'tone'        => (string) ( $face['tone'] ?? '' ),
		'iso'         => (string) ( $face['iso'] ?? '' ),
		'month_chip'  => $date_ts ? ( function_exists( 'date_i18n' ) ? date_i18n( 'M', $date_ts ) : gmdate( 'M', $date_ts ) ) : '',
		'image'       => $thumb,
		'meta'        => $meta,
		'placed_full' => $placed_full,
		'items'       => $lines,
		'ship'        => $ship,
		'track'       => mankai_portal_prints_tracking_href( $track_raw ),
		'track_ref'   => $track_raw && ! mankai_portal_prints_tracking_href( $track_raw ) ? $track_raw : '',
		'track_note'  => sanitize_text_field( (string) ( $track['note'] ?? '' ) ),
	);
}

/**
 * Builds the order sheet payload from a print order row.
 *
 * @param array $row Print order row.
 * @return array Modal fields for the order sheet.
 */
function mankai_portal_prints_modal_payload( $row ) {
	$row = is_array( $row ) ? $row : array();
	return array(
		'title'     => (string) ( $row['title'] ?? '' ),
		'meta'      => (string) ( $row['meta'] ?? '' ),
		'status'    => (string) ( $row['status'] ?? 'paid' ),
		'total'     => (string) ( $row['total'] ?? '' ),
		'items'     => array_values( (array) ( $row['items'] ?? array() ) ),
		'ship'      => (string) ( $row['ship'] ?? '' ),
		'track'     => (string) ( $row['track'] ?? '' ),
		'trackRef'  => (string) ( $row['track_ref'] ?? '' ),
		'trackNote' => (string) ( $row['track_note'] ?? '' ),
	);
}

/**
 * Renders one print order list row.
 *
 * @param array $row Print order row.
 * @return string Row markup, or an empty string when the order has no id.
 */
function mankai_portal_prints_render_row( $row ) {
	$row = is_array( $row ) ? $row : array();
	$id  = absint( $row['id'] ?? 0 );
	if ( ! $id ) {
		return '';
	}

	$nodate    = empty( $row['month'] ) || empty( $row['day'] );
	$bucket    = sanitize_key( (string) ( $row['bucket'] ?? 'open' ) );
	$has_image = ! empty( $row['image'] );
	$is_pwa    = mankai_portal_prints_is_pwa_surface();
	$rec_url   = '';
	if ( $is_pwa && function_exists( 'mankai_portal_get_print_shop_url' ) ) {
		$rec_url = add_query_arg( 'cp_print_order', $id, (string) mankai_portal_get_print_shop_url() );
	} elseif ( $is_pwa && function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		$rec_url = add_query_arg( 'cp_print_order', $id, (string) mankai_portal_get_portal_route_url( 'print_shop' ) );
	}
	if ( $is_pwa && '' !== $rec_url ) {
		$html = '<a class="cp-prints-row' . ( $nodate ? ' cp-prints-row--nodate' : '' ) . '" href="' . esc_url( $rec_url ) . '" data-cp-prints-stage="' . esc_attr( $bucket ) . '">';
	} else {
		$html = '<button type="button" class="cp-prints-row' . ( $nodate ? ' cp-prints-row--nodate' : '' ) . '" data-cp-prints-stage="' . esc_attr( $bucket ) . '" data-cp-prints-open="' . esc_attr( (string) $id ) . '">';
	}
	$html .= '<figure class="cp-prints-thumb' . ( $has_image ? '' : ' cp-prints-thumb--none' ) . '">';
	if ( $has_image ) {
		$html .= '<img src="' . esc_url( (string) $row['image'] ) . '" alt="" loading="lazy" decoding="async" />';
	} else {
		$html .= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg>';
	}
	$html .= '</figure>';
	if ( ! $nodate ) {
		$tone = sanitize_key( (string) ( $row['tone'] ?? '' ) );
		$cls  = '';
		if ( 'soon' === $tone ) {
			$cls = ' is-soon';
		} elseif ( 'past' === $tone ) {
			$cls = ' is-past';
		}
		$iso   = (string) ( $row['iso'] ?? '' );
		$month = (string) $row['month'];
		if ( $is_pwa && ! empty( $row['month_chip'] ) ) {
			$month = (string) $row['month_chip'];
		}
		$html .= '<time class="cp-prints-date' . $cls . '"' . ( $iso ? ' datetime="' . esc_attr( $iso ) . '"' : '' ) . '>';
		$html .= '<em>' . esc_html( $month ) . '</em>';
		$html .= '<span class="cp-prints-date-when">';
		$html .= '<strong>' . esc_html( (string) $row['day'] ) . '</strong>';
		$html .= '</span>';
		$html .= '</time>';
	}
	$html .= '<div class="cp-prints-copy">';
	$html .= '<strong>' . esc_html( (string) ( $row['title'] ?? '' ) ) . '</strong>';
	if ( ! empty( $row['sub'] ) ) {
		$html .= '<span class="cp-prints-lede">' . esc_html( (string) $row['sub'] ) . '</span>';
	}
	$html .= '<div class="cp-prints-side">';
	$html .= '<span class="cp-home-pill ' . esc_attr( (string) ( $row['pill'] ?? 'cp-home-pill--info' ) ) . '">' . esc_html( (string) ( $row['label'] ?? '' ) ) . '</span>';
	if ( ! empty( $row['show_amt'] ) && ! empty( $row['total'] ) ) {
		$html .= '<span class="cp-prints-amt">' . esc_html( (string) $row['total'] ) . '</span>';
	}
	$html .= '<span class="cp-prints-open">' . esc_html__( 'Open', 'mankai-crm' ) . '</span>';
	$html .= '</div></div>';
	$html .= ( $is_pwa && '' !== $rec_url ) ? '</a>' : '</button>';
	return $html;
}

/**
 * Full-page print order record. Same flat list as invoices / questionnaires.
 *
 * @param array<string, mixed> $row Order row.
 * @return string
 */
function mankai_portal_prints_render_record( $row ) {
	$row = is_array( $row ) ? $row : array();
	if ( empty( $row['id'] ) ) {
		return '';
	}

	$can_chat    = function_exists( 'mankai_conv_portal_drawer_should_render' ) && mankai_conv_portal_drawer_should_render();
	$support_url = '';
	if ( ! $can_chat && function_exists( 'mankai_portal_get_support_page_url' ) ) {
		$support_url = (string) mankai_portal_get_support_page_url();
	}

	$title = (string) ( $row['title'] ?? '' );
	if ( '' === $title ) {
		$title = __( 'Print order', 'mankai-crm' );
	}

	$html  = '<div class="cp-prints cp-prints--record">';
	$html .= '<header class="cp-prints-intro">';
	$html .= '<h1 class="cp-prints-title">' . esc_html( $title ) . '</h1>';
	$html .= '<p class="cp-prints-lead">';
	$html .= '<span class="cp-prints-kicker">' . esc_html__( 'Print order', 'mankai-crm' ) . '</span>';
	if ( ! empty( $row['label'] ) ) {
		$html .= '<span class="cp-prints-lead__dot" aria-hidden="true">&middot;</span>';
		$html .= '<span class="cp-home-pill ' . esc_attr( (string) ( $row['pill'] ?? 'cp-home-pill--info' ) ) . '">' . esc_html( (string) $row['label'] ) . '</span>';
	}
	if ( ! empty( $row['placed_full'] ) ) {
		$html .= '<span class="cp-prints-lead__dot" aria-hidden="true">&middot;</span>';
		$html .= '<span>' . esc_html( sprintf( /* translators: %s: placed date */ __( 'Placed %s', 'mankai-crm' ), (string) $row['placed_full'] ) ) . '</span>';
	}
	$html .= '</p></header>';

	$emit = static function ( $label, $value = '', $extra = array() ) {
		$thumb  = (string) ( $extra['thumb'] ?? '' );
		$amount = (string) ( $extra['amount'] ?? '' );
		$href   = (string) ( $extra['href'] ?? '' );
		$tag    = $href ? 'a' : 'div';
		$out    = '<' . $tag . ' class="cp-prints-item"';
		if ( $href ) {
			$out .= ' href="' . esc_url( $href ) . '"';
		}
		$out .= '>';
		if ( $thumb ) {
			$out .= '<img class="cp-prints-item__thumb" src="' . esc_url( $thumb ) . '" alt="" loading="lazy" decoding="async" />';
		}
		$out .= '<div class="cp-prints-item__copy">';
		if ( '' !== $label ) {
			$out .= '<div class="cp-prints-item__label">' . esc_html( $label ) . '</div>';
		}
		if ( '' !== $value ) {
			$out .= '<div class="cp-prints-item__value">' . $value . '</div>';
		}
		$out .= '</div>';
		if ( '' !== $amount ) {
			$out .= '<b class="cp-prints-item__amt">' . esc_html( $amount ) . '</b>';
		}
		$out .= '</' . $tag . '>';
		return $out;
	};

	$html .= '<div class="cp-prints-list">';
	$items = is_array( $row['items'] ?? null ) ? $row['items'] : array();
	foreach ( $items as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$name = (string) ( $item['name'] ?? '' );
		if ( '' === $name ) {
			continue;
		}
		$html .= $emit(
			! empty( $item['detail'] ) ? (string) $item['detail'] : '',
			esc_html( $name ),
			array(
				'thumb'  => (string) ( $item['thumb'] ?? '' ),
				'amount' => (string) ( $item['price'] ?? '' ),
			)
		);
	}

	if ( ! empty( $row['total'] ) ) {
		$html .= $emit( __( 'Total', 'mankai-crm' ), '', array( 'amount' => (string) $row['total'] ) );
	}
	$html .= '</div>';

	$nest_row = static function ( $label, $value, $href = '' ) {
		if ( '' === $label && '' === $value ) {
			return '';
		}
		$out = '<div class="cp-prints-nest__row">';
		if ( '' !== $label ) {
			$out .= '<div class="cp-prints-nest__label">' . esc_html( $label ) . '</div>';
		}
		if ( '' !== $value ) {
			$tag  = $href ? 'a' : 'div';
			$out .= '<' . $tag . ' class="cp-prints-nest__value"';
			if ( $href ) {
				$out .= ' href="' . esc_url( $href ) . '"';
			}
			$out .= '>' . $value . '</' . $tag . '>';
		}
		$out .= '</div>';
		return $out;
	};

	$nest = '';
	if ( ! empty( $row['ship'] ) ) {
		$ship_face = implode(
			', ',
			array_values(
				array_filter(
					array_map( 'trim', preg_split( '/\r\n|\n|\r/', (string) $row['ship'] ) )
				)
			)
		);
		$nest     .= $nest_row( __( 'Ship to', 'mankai-crm' ), esc_html( $ship_face ) );
	}
	if ( ! empty( $row['track'] ) ) {
		$nest .= $nest_row( __( 'Tracking', 'mankai-crm' ), esc_html__( 'Open tracking', 'mankai-crm' ), (string) $row['track'] );
	} elseif ( ! empty( $row['track_ref'] ) ) {
		$nest .= $nest_row( __( 'Tracking', 'mankai-crm' ), esc_html( (string) $row['track_ref'] ) );
	} elseif ( ! empty( $row['track_note'] ) ) {
		$nest .= $nest_row( __( 'Tracking', 'mankai-crm' ), esc_html( (string) $row['track_note'] ) );
	} elseif ( 'cancelled' === ( $row['status'] ?? '' ) ) {
		$nest .= $nest_row( '', esc_html__( 'This order was cancelled.', 'mankai-crm' ) );
	} else {
		$nest .= $nest_row( __( 'Tracking', 'mankai-crm' ), esc_html__( 'Your tracking number will show up here once your prints ship, and we\'ll email it to you too.', 'mankai-crm' ) );
	}
	if ( '' !== $nest ) {
		$html .= '<div class="cp-prints-nest">' . $nest . '</div>';
	}

	if ( ! empty( $row['track'] ) || $can_chat || $support_url ) {
		$html .= '<p class="cp-prints-foot">';
		$bits  = array();
		if ( ! empty( $row['track'] ) ) {
			$bits[] = '<a class="cp-prints-msg" href="' . esc_url( (string) $row['track'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Track this order', 'mankai-crm' ) . '</a>';
		}
		if ( $can_chat ) {
			$bits[] = '<button type="button" class="cp-prints-msg" data-cp-conv-drawer-launch="1">' . esc_html__( 'Message the studio', 'mankai-crm' ) . '</button>';
		} elseif ( $support_url ) {
			$bits[] = '<a class="cp-prints-msg" href="' . esc_url( $support_url ) . '">' . esc_html__( 'Message the studio', 'mankai-crm' ) . '</a>';
		}
		$html .= implode( '<span class="cp-prints-lead__dot" aria-hidden="true">&middot;</span>', $bits );
		$html .= '</p>';
	}

	$html .= '</div>';
	return $html;
}

/**
 * Returns the print orders page script with order data and labels.
 *
 * @param array $orders Order payloads for the page script.
 * @return string Script markup.
 */
function mankai_portal_prints_page_script( $orders ) {
	ob_start();
	mankai_portal_print_script_file(
		'mankai-portal-print-orders-page',
		'assets/js/portal-print-orders.js',
		array(
			'cpPrintOrders' => array(
				'orders' => is_array( $orders ) ? $orders : array(),
				'i18n'   => array(
					'total'      => __( 'Total', 'mankai-crm' ),
					'ship'       => __( 'Ship to', 'mankai-crm' ),
					'tracking'   => __( 'Tracking', 'mankai-crm' ),
					'trackWait'  => __( 'Your tracking number will show up here once your prints ship, and we\'ll email it to you too.', 'mankai-crm' ),
					'cancelled'  => __( 'This order was cancelled.', 'mankai-crm' ),
					'paid'       => __( 'Paid', 'mankai-crm' ),
					'processing' => __( 'Processing', 'mankai-crm' ),
					'shipped'    => __( 'Shipped', 'mankai-crm' ),
					'delivered'  => __( 'Delivered', 'mankai-crm' ),
					'one'        => __( '1 order', 'mankai-crm' ),
					/* translators: %d: number of visible orders */
					'many'       => __( '%d orders', 'mankai-crm' ),
				),
			),
		)
	);
	return (string) ob_get_clean();
}

/**
 * Renders the client print orders list, or one order record when that order was requested.
 *
 * @param int $user_id Client user ID.
 * @return string Page markup.
 */
function mankai_portal_render_print_orders_page( $user_id ) {
	$user_id = absint( $user_id );
	$today   = function_exists( 'mankai_portal_sess_list_today_start' )
		? mankai_portal_sess_list_today_start()
		: (int) strtotime( 'today' );
	$ids     = $user_id ? mankai_portal_prints_order_ids_for_user( $user_id ) : array();
	if ( ! empty( $ids ) ) {
		update_meta_cache( 'post', $ids );
	}

	$rows    = array();
	$payload = array();
	foreach ( $ids as $pid ) {
		$row = mankai_portal_prints_order_data( $pid, $today );
		if ( empty( $row ) ) {
			continue;
		}
		$rows[]                   = $row;
		$payload[ (string) $pid ] = mankai_portal_prints_modal_payload( $row );
	}

	$want = mankai_portal_prints_requested_id();
	if ( $want ) {
		foreach ( $rows as $row ) {
			if ( (int) ( $row['id'] ?? 0 ) === $want ) {
				return mankai_portal_prints_render_record( $row );
			}
		}
	}

	$html  = '<div class="cp-prints">';
	$html .= '<div class="cp-prints-page">';

	$confirm = function_exists( 'mankai_portal_get_print_order_confirmation' ) ? mankai_portal_get_print_order_confirmation() : null;
	if ( is_array( $confirm ) ) {
		$conf_amount = isset( $confirm['amount'] )
			? mankai_portal_prints_money( (float) $confirm['amount'], $confirm['currency'] ?? ( function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : 'USD' ) )
			: '';
		$html       .= '<div class="cp-prints-note" role="status">';
		if ( $conf_amount ) {
			$html .= esc_html(
				sprintf(
					/* translators: %s: order total */
					__( 'Order placed. Your order for %s is being processed.', 'mankai-crm' ),
					$conf_amount
				)
			);
		} else {
			$html .= esc_html__( 'Order placed. It is being processed.', 'mankai-crm' );
		}
		$html .= '</div>';
	}

	$html .= '<header class="cp-prints-intro">';
	$html .= '<h1 id="cp-prints-title" class="cp-prints-title">' . esc_html__( 'Print orders', 'mankai-crm' ) . '</h1>';
	$html .= '<p class="cp-prints-lead">' . esc_html__( 'What you ordered, where it is, and how to track it.', 'mankai-crm' ) . '</p>';
	$html .= '</header>';

	if ( empty( $rows ) ) {
		$html .= '<section class="cp-prints-block cp-prints-block--empty">';
		$html .= '<div class="cp-prints-empty">';
		if ( function_exists( 'mankai_illust_markup' ) ) {
			$html .= mankai_illust_markup( 'print-order', array( 'placement' => 'empty' ) );
		}
		$html .= '<p>' . esc_html__( 'No print orders yet.', 'mankai-crm' ) . '</p>';
		$html .= '<p>' . esc_html__( 'When you order prints from a delivered gallery, they will show up here.', 'mankai-crm' ) . '</p>';
		$html .= '</div></section></div></div>';
		return $html;
	}

	$filters = array(
		'all'       => __( 'All', 'mankai-crm' ),
		'open'      => __( 'Open', 'mankai-crm' ),
		'shipped'   => __( 'Shipped', 'mankai-crm' ),
		'delivered' => __( 'Delivered', 'mankai-crm' ),
	);

	$html .= '<section class="cp-prints-block" data-cp-prints-list aria-labelledby="cp-prints-title">';
	$html .= '<div class="cp-prints-legend">';
	$html .= '<div class="cp-prints-filters" role="group" aria-label="' . esc_attr__( 'Filter print orders', 'mankai-crm' ) . '">';
	foreach ( $filters as $key => $label ) {
		$on    = 'all' === $key;
		$html .= '<button type="button" class="cp-prints-filter' . ( $on ? ' is-on' : '' ) . '" data-cp-prints-filter="' . esc_attr( $key ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '">' . esc_html( $label ) . '</button>';
	}
	$html .= '</div></div>';
	$html .= '<p class="screen-reader-text" role="status" aria-live="polite" data-cp-prints-announce></p>';
	$html .= '<div class="cp-prints-rows">';
	foreach ( $rows as $row ) {
		$html .= mankai_portal_prints_render_row( $row );
	}
	$html .= '</div>';
	$html .= '<div class="cp-prints-empty" data-cp-prints-empty hidden>';
	$html .= '<strong>' . esc_html__( 'Nothing in this view.', 'mankai-crm' ) . '</strong>';
	$html .= '<p>' . esc_html__( 'Try All.', 'mankai-crm' ) . '</p>';
	$html .= '</div>';

	$support_url = function_exists( 'mankai_portal_get_support_page_url' ) ? (string) mankai_portal_get_support_page_url() : '';
	$html       .= '<p class="cp-prints-foot">';
	if ( $support_url ) {
		$html .= sprintf(
			/* translators: %s: message the studio link */
			__( 'Prints are ordered from a delivered gallery. Questions? %s.', 'mankai-crm' ),
			'<a href="' . esc_url( $support_url ) . '">' . esc_html__( 'Message the studio', 'mankai-crm' ) . '</a>'
		);
	} else {
		$html .= esc_html__( 'Prints are ordered from a delivered gallery. Questions? Message the studio.', 'mankai-crm' );
	}
	$html .= '</p>';
	$html .= '</section></div></div>';

	$html .= '<div class="cp-prints-sheet-back" data-cp-prints-sheet hidden>';
	$html .= '<div class="cp-prints-sheet" role="dialog" aria-modal="true" aria-labelledby="cp-prints-sheet-title" tabindex="-1" data-cp-prints-dialog>';
	$html .= '<div class="cp-prints-sheet-handle" aria-hidden="true"></div>';
	$html .= '<div class="cp-prints-sheet-head">';
	$html .= '<div>';
	$html .= '<h2 id="cp-prints-sheet-title">' . esc_html__( 'Order', 'mankai-crm' ) . '</h2>';
	$html .= '<p data-cp-prints-meta></p>';
	$html .= '</div>';
	$html .= '<button class="cp-prints-sheet-x" type="button" data-cp-prints-close aria-label="' . esc_attr__( 'Close', 'mankai-crm' ) . '">';
	$html .= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>';
	$html .= '</button></div>';
	$html .= '<div class="cp-prints-sheet-body">';
	$html .= '<div class="cp-prints-stepper" data-cp-prints-steps aria-label="' . esc_attr__( 'Order status', 'mankai-crm' ) . '"></div>';
	$html .= '<div class="cp-prints-lines" data-cp-prints-lines></div>';
	$html .= '<dl class="cp-prints-bill" data-cp-prints-bill></dl>';
	$html .= '<div class="cp-prints-meta" data-cp-prints-blocks></div>';
	$html .= '<div class="cp-prints-sheet-act">';
	if ( $support_url ) {
		$html .= '<a href="' . esc_url( $support_url ) . '">' . esc_html__( 'Message the studio', 'mankai-crm' ) . '</a>';
	}
	$html .= '</div></div></div></div>';
	$html .= mankai_portal_prints_page_script( $payload );

	return $html;
}
