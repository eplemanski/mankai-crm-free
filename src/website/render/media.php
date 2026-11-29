<?php
/**
 * Images for the widgets: listing sizes, print-ready <img> tags with srcset and
 * one LCP slot per request, and the lightbox wrapper.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Register listing image sizes (card 640w, avatar 96 crop).
 *
 * @return void
 */
function mankai_website_index_register_image_sizes() {
	static $done = false;
	if ( $done || ! function_exists( 'add_image_size' ) ) {
		return;
	}
	$done = true;
	if ( function_exists( 'has_image_size' ) && ! has_image_size( 'mankai-card' ) ) {
		add_image_size( 'mankai-card', 640, 9999, false );
	} elseif ( ! function_exists( 'has_image_size' ) ) {
		add_image_size( 'mankai-card', 640, 9999, false );
	}
	if ( function_exists( 'has_image_size' ) && ! has_image_size( 'mankai-avatar' ) ) {
		add_image_size( 'mankai-avatar', 96, 96, true );
	} elseif ( ! function_exists( 'has_image_size' ) ) {
		add_image_size( 'mankai-avatar', 96, 96, true );
	}
}

/**
 * The name an attachment's listing size is stored under. Images made before the sizes were renamed keep their
 * old-named files (mk-card, mk-avatar): those are used as they are, so nothing is regenerated for them; only an
 * attachment with neither gets the new name.
 *
 * @param array<string,mixed> $sizes Attachment metadata 'sizes'.
 * @param string              $name  mankai-card or mankai-avatar.
 * @return string
 */
function mankai_website_index_size_name( $sizes, $name ) {
	$old = array(
		'mankai-card'   => 'mk-card',
		'mankai-avatar' => 'mk-avatar',
	);
	if ( isset( $old[ $name ] ) && is_array( $sizes ) && ! isset( $sizes[ $name ] ) && isset( $sizes[ $old[ $name ] ] ) ) {
		return $old[ $name ];
	}
	return $name;
}

/**
 * Whether stock-import metadata still points every size at the original file.
 *
 * @param int $attachment_id Attachment ID.
 * @return bool
 */
function mankai_website_index_attachment_needs_rebuild( $attachment_id ) {
	if ( ! function_exists( 'wp_get_attachment_metadata' ) ) {
		return false;
	}
	$meta = wp_get_attachment_metadata( $attachment_id );
	if ( ! is_array( $meta ) ) {
		return true;
	}
	$full_w     = isset( $meta['width'] ) ? (int) $meta['width'] : 0;
	$sizes      = isset( $meta['sizes'] ) && is_array( $meta['sizes'] ) ? $meta['sizes'] : array();
	$card_key   = mankai_website_index_size_name( $sizes, 'mankai-card' );
	$avatar_key = mankai_website_index_size_name( $sizes, 'mankai-avatar' );
	if ( ! isset( $sizes[ $card_key ] ) || ! isset( $sizes[ $avatar_key ] ) ) {
		return true;
	}
	$card_w = isset( $sizes[ $card_key ]['width'] ) ? (int) $sizes[ $card_key ]['width'] : 0;
	if ( $full_w > 640 && $card_w > 640 ) {
		return true;
	}
	$file = function_exists( 'get_attached_file' ) ? get_attached_file( $attachment_id ) : '';
	if ( ! is_string( $file ) || '' === $file ) {
		return true;
	}
	$dir = dirname( $file );
	foreach ( array( $card_key, $avatar_key ) as $key ) {
		$name = isset( $sizes[ $key ]['file'] ) ? (string) $sizes[ $key ]['file'] : '';
		if ( '' === $name || ! file_exists( $dir . '/' . $name ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Generate real intermediates for a listing attachment (once per request).
 *
 * @param int $attachment_id Attachment ID.
 * @return void
 */
function mankai_website_index_prepare_attachment( $attachment_id ) {
	static $done   = array();
	$attachment_id = function_exists( 'absint' ) ? absint( $attachment_id ) : abs( (int) $attachment_id );
	if ( $attachment_id < 1 || isset( $done[ $attachment_id ] ) ) {
		return;
	}
	$done[ $attachment_id ] = true;
	mankai_website_index_register_image_sizes();
	if ( ! mankai_website_index_attachment_needs_rebuild( $attachment_id ) ) {
		return;
	}
	if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}
	if ( ! function_exists( 'wp_generate_attachment_metadata' ) || ! function_exists( 'get_attached_file' ) ) {
		return;
	}
	$file = get_attached_file( $attachment_id );
	if ( ! is_string( $file ) || ! file_exists( $file ) ) {
		return;
	}

	$current = function_exists( 'wp_get_attachment_metadata' ) ? wp_get_attachment_metadata( $attachment_id ) : array();
	if ( is_array( $current ) && ! empty( $current['sizes'] ) && is_array( $current['sizes'] ) ) {
		$full_w   = isset( $current['width'] ) ? (int) $current['width'] : 0;
		$expected = array(
			'thumbnail'     => 150,
			'medium'        => 300,
			'medium_large'  => 768,
			'large'         => 1024,
			'mankai-card'   => 640,
			'mankai-avatar' => 96,
			'mk-card'       => 640,
			'mk-avatar'     => 96,
		);
		$changed  = false;
		foreach ( $expected as $name => $max_w ) {
			if ( ! isset( $current['sizes'][ $name ] ) ) {
				continue;
			}
			$w = isset( $current['sizes'][ $name ]['width'] ) ? (int) $current['sizes'][ $name ]['width'] : 0;
			if ( $full_w > $max_w && $w > $max_w ) {
				unset( $current['sizes'][ $name ] );
				$changed = true;
			}
		}
		if ( $changed && function_exists( 'wp_update_attachment_metadata' ) ) {
			wp_update_attachment_metadata( $attachment_id, $current );
		}
	}

	$meta = wp_generate_attachment_metadata( $attachment_id, $file );
	if ( is_array( $meta ) && $meta && function_exists( 'wp_update_attachment_metadata' ) ) {
		wp_update_attachment_metadata( $attachment_id, $meta );
	}
}

/**
 * Default sizes attribute for a 3 → 2 → 1 card grid.
 *
 * @return string
 */
function mankai_website_index_card_sizes() {
	return '(max-width: 600px) calc(100vw - 2rem), (max-width: 980px) calc(50vw - 2.5rem), 365px';
}

/**
 * Sizes attribute for a 1-column or featured card.
 *
 * @return string
 */
function mankai_website_index_wide_sizes() {
	return '(max-width: 700px) calc(100vw - 2rem), min(1200px, 92vw)';
}

	/**
	 * Consume or reset the single LCP slot for this request.
	 *
	 * @param bool $reset When true, free the slot and return false.
	 * @return bool
	 */
function mankai_website_attachment_image_take_lcp( $reset = false ) {
	static $used = false;
	if ( $reset ) {
		$used = false;
		return false;
	}
	if ( $used ) {
		return false;
	}
	$used = true;
	return true;
}

	/**
	 * Whether a full-size file is already small enough to emit as `full`.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool
	 */
function mankai_website_attachment_is_small( $attachment_id ) {
	if ( ! function_exists( 'wp_get_attachment_metadata' ) ) {
		return false;
	}
	$meta = wp_get_attachment_metadata( $attachment_id );
	if ( ! is_array( $meta ) ) {
		return false;
	}
	$width  = isset( $meta['width'] ) ? (int) $meta['width'] : 0;
	$height = isset( $meta['height'] ) ? (int) $meta['height'] : 0;
	if ( $width < 1 || $height < 1 ) {
		return false;
	}
	return $width <= 1600 && $height <= 1600;
}

	/**
	 * Print-ready attachment <img> with srcset and one LCP slot per request.
	 *
	 * @param int                 $attachment_id Attachment ID.
	 * @param string|int[]        $size          Registered size. Default medium_large.
	 * @param array<string,mixed> $args          Optional. `alt`, `class`, `lcp`.
	 * @return string
	 */
function mankai_website_attachment_image( $attachment_id, $size = 'medium_large', $args = array() ) {
	$attachment_id = function_exists( 'absint' ) ? absint( $attachment_id ) : abs( (int) $attachment_id );
	if ( $attachment_id < 1 || ! function_exists( 'wp_get_attachment_image' ) ) {
		return '';
	}
	if ( ! is_array( $args ) ) {
		$args = array();
	}
	if ( is_string( $size ) && '' === $size ) {
		$size = 'medium_large';
	} elseif ( ! is_string( $size ) && ! is_array( $size ) ) {
		$size = 'medium_large';
	}
	if ( is_string( $size ) && 'full' === $size && ! mankai_website_attachment_is_small( $attachment_id ) ) {
		$size = 'large';
	}

	$stored_alt = '';
	if ( function_exists( 'get_post_meta' ) ) {
		$stored_alt = (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
	}
	if ( '' !== $stored_alt ) {
		$alt = $stored_alt;
	} elseif ( array_key_exists( 'alt', $args ) ) {
		$alt = (string) $args['alt'];
	} else {
		$alt = '';
	}

	$explicit_lcp = null;
	if ( array_key_exists( 'lcp', $args ) ) {
		$explicit_lcp = (bool) $args['lcp'];
	}

	$decorative = array_key_exists( 'alt', $args ) && '' === (string) $args['alt'] && true !== $explicit_lcp;
	$auto_lcp   = false;
	if ( null === $explicit_lcp && ! $decorative ) {
		$singular = function_exists( 'is_singular' ) && is_singular();
		$front    = function_exists( 'is_front_page' ) && is_front_page();
		$auto_lcp = $singular || $front;
	}

	$is_lcp = false;
	if ( false !== $explicit_lcp && ( true === $explicit_lcp || $auto_lcp ) ) {
		$is_lcp = mankai_website_attachment_image_take_lcp();
	}

	$attr = array(
		'alt'      => $alt,
		'decoding' => 'async',
	);
	if ( $is_lcp ) {
		$attr['loading']       = 'eager';
		$attr['fetchpriority'] = 'high';
	} else {
		$attr['loading'] = 'lazy';
	}
	if ( isset( $args['class'] ) && is_string( $args['class'] ) && '' !== $args['class'] ) {
		$attr['class'] = $args['class'];
	}

	return wp_get_attachment_image( $attachment_id, $size, false, $attr );
}

/**
 * Print-ready listing <img> with a slot-matched size and sizes attribute.
 *
 * @param int                 $attachment_id Attachment ID.
 * @param string              $size          Registered size.
 * @param array<string,mixed> $args          Helper args.
 * @param string              $sizes         Sizes attribute.
 * @return string
 */
function mankai_website_index_attachment_image( $attachment_id, $size, $args, $sizes ) {
	$attachment_id = function_exists( 'absint' ) ? absint( $attachment_id ) : abs( (int) $attachment_id );
	if ( $attachment_id < 1 ) {
		return '';
	}
	mankai_website_index_prepare_attachment( $attachment_id );
	if ( ! is_string( $size ) || '' === $size ) {
		$size = 'mankai-card';
	}
	$meta = function_exists( 'wp_get_attachment_metadata' ) ? wp_get_attachment_metadata( $attachment_id ) : array();
	$size = mankai_website_index_size_name( is_array( $meta ) && isset( $meta['sizes'] ) ? $meta['sizes'] : array(), $size );
	if ( ! is_array( $args ) ) {
		$args = array();
	}
	$sizes = is_string( $sizes ) ? $sizes : '';

	$html = '';
	if ( function_exists( 'mankai_website_attachment_image' ) ) {
		$filter = static function () use ( $sizes ) {
			return $sizes;
		};
		if ( '' !== $sizes && function_exists( 'add_filter' ) ) {
			add_filter( 'wp_calculate_image_sizes', $filter, 99 );
		}
		$html = mankai_website_attachment_image( $attachment_id, $size, $args );
		if ( '' !== $sizes && function_exists( 'remove_filter' ) ) {
			remove_filter( 'wp_calculate_image_sizes', $filter, 99 );
		}
	}
	if ( '' === $html || '' === $sizes ) {
		return $html;
	}
	$safe = mankai_website_render_esc_attr( mankai_website_sizes_value( $html, $sizes ) );
	if ( preg_match( '/\ssizes="/', $html ) ) {
		$html = preg_replace( '/\ssizes="[^"]*"/', ' sizes="' . $safe . '"', $html, 1 );
	} else {
		$html = preg_replace( '/<img\s/', '<img sizes="' . $safe . '" ', $html, 1 );
	}
	return is_string( $html ) ? $html : '';
}

/**
 * The sizes value a printed image gets: the slot widths given, led by `auto` when the image loads lazily, as
 * WordPress itself does (since 6.7) for the images it prints. A browser that knows the width it laid a lazy image out
 * at (Chrome, Edge) then picks the copy for that width, a 222px card on a desktop taking the 300px copy instead of
 * the 768px one the widest layout needs; the others read the list after it.
 *
 * @param string $html  The <img> markup.
 * @param string $sizes The slot widths.
 * @return string
 */
function mankai_website_sizes_value( $html, $sizes ) {
	$sizes = trim( (string) $sizes );
	if ( '' === $sizes || 0 === stripos( $sizes, 'auto' ) || ! preg_match( '/\sloading=(["\'])lazy\1/i', (string) $html ) ) {
		return $sizes;
	}
	return 'auto, ' . $sizes;
}

/**
 * Attachment <img> plus an explicit sizes attribute so srcset can pick down.
 *
 * @param int                 $attachment_id Attachment ID.
 * @param string|int[]        $size          Registered size.
 * @param array<string,mixed> $args          Helper args.
 * @param string              $sizes         sizes attribute.
 * @return string
 */
function mankai_website_view_sized_image( $attachment_id, $size, $args, $sizes ) {
	if ( ! function_exists( 'mankai_website_attachment_image' ) ) {
		return '';
	}
	$html = mankai_website_attachment_image( $attachment_id, $size, $args );
	if ( '' === $html ) {
		return '';
	}
	$sizes = (string) $sizes;
	if ( '' !== $sizes ) {
		$attr = mankai_website_render_esc_attr( mankai_website_sizes_value( $html, $sizes ) );
		if ( preg_match( '/\ssizes="/i', $html ) ) {
			$html = preg_replace( '/\ssizes="[^"]*"/i', ' sizes="' . $attr . '"', $html, 1 );
		} else {
			$html = preg_replace( '/<img\s/i', '<img sizes="' . $attr . '" ', $html, 1 );
		}
	}
	return is_string( $html ) ? $html : '';
}

/**
 * Fullest public URL for a photograph opened in the website lightbox.
 *
 * @param int $attachment_id Attachment ID.
 * @return string
 */
function mankai_website_lightbox_src_url( $attachment_id ) {
	$attachment_id = function_exists( 'absint' ) ? absint( $attachment_id ) : abs( (int) $attachment_id );
	if ( $attachment_id < 1 || ! function_exists( 'wp_get_attachment_image_url' ) ) {
		return '';
	}
	foreach ( array( 'full', 'large', 'medium_large' ) as $size ) {
		$url = wp_get_attachment_image_url( $attachment_id, $size );
		if ( is_string( $url ) && '' !== $url ) {
			return $url;
		}
	}
	return '';
}

/**
 * Wrap a printed photograph so the public lightbox can open it.
 *
 * Logos, banners, and other callers that should stay inert simply do not
 * call this. Already-wrapped markup is returned unchanged.
 *
 * @param string $inner          Photograph markup.
 * @param int    $attachment_id  Attachment ID, when known.
 * @param string $caption        Caption already read from the attachment.
 * @param string $href           Optional explicit full URL.
 * @return string
 */
function mankai_website_lightbox_wrap( $inner, $attachment_id = 0, $caption = '', $href = '' ) {
	$inner = (string) $inner;
	if ( '' === trim( $inner ) ) {
		return '';
	}
	if ( false !== stripos( $inner, 'data-lightbox' ) ) {
		return $inner;
	}
	$href          = trim( (string) $href );
	$attachment_id = function_exists( 'absint' ) ? absint( $attachment_id ) : abs( (int) $attachment_id );
	if ( '' === $href && $attachment_id > 0 ) {
		$href = mankai_website_lightbox_src_url( $attachment_id );
	}
	if ( '' === $href && preg_match( '/\ssrc=["\']([^"\']+)["\']/i', $inner, $m ) ) {
		$href = (string) $m[1];
	}
	if ( '' === $href ) {
		return $inner;
	}
	$attr    = '';
	$caption = trim( (string) $caption );
	if ( '' !== $caption ) {
		$attr = ' data-lightbox-caption="' . mankai_website_render_esc_attr( $caption ) . '"';
	}
	return '<a href="' . mankai_website_render_esc_url( $href ) . '" data-lightbox' . $attr . '>' . $inner . '</a>';
}
