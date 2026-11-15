<?php
/**
 * Offering and portfolio card families — one renderer each.
 *
 * Variants resolve explicit, then site default, then family fallback. No
 * renderer may add a query. Offering cards read mankai_website_offering_card_data();
 * portfolio cards read the post they are given.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Catalog offering-card ids (Phase 12 §H).
 *
 * @return array<int,string>
 */
function mankai_website_design_offering_card_ids() {
	return array( 'editorial-grid', 'stacked-rows', 'overlay-caption', 'price-forward', 'bordered-index' );
}

/**
 * Catalog portfolio-card ids (Phase 12 §I).
 *
 * @return array<int,string>
 */
function mankai_website_design_portfolio_card_ids() {
	return array( 'masonry-flow', 'uniform-square', 'editorial-pairs', 'full-bleed-strip', 'index-list' );
}

/**
 * Family fallback when nothing else resolves.
 *
 * @param string $family Family id.
 * @return string
 */
function mankai_website_card_family_fallback( $family ) {
	$map    = array(
		'offering-card'  => 'editorial-grid',
		'portfolio-card' => 'masonry-flow',
	);
	$family = (string) $family;
	return isset( $map[ $family ] ) ? $map[ $family ] : '';
}

/**
 * Known ids for a card family, including the older session-card names.
 *
 * @param string $family Family id.
 * @return array<int,string>
 */
function mankai_website_card_known_ids( $family ) {
	$family = (string) $family;
	if ( 'offering-card' === $family ) {
		return array_merge( mankai_website_design_offering_card_ids(), array( 'card', 'wide', 'panel' ) );
	}
	if ( 'portfolio-card' === $family ) {
		return mankai_website_design_portfolio_card_ids();
	}
	return array();
}

/**
 * Canonical visual id (aliases fold into catalog ids).
 *
 * @param string $family  Family id.
 * @param string $variant Raw or resolved id.
 * @return string
 */
function mankai_website_card_canonical_id( $family, $variant ) {
	$variant = (string) $variant;
	if ( function_exists( 'mankai_website_design_resolve_layout' ) ) {
		$variant = mankai_website_design_resolve_layout( $family, $variant );
	}
	if ( 'offering-card' === $family && in_array( $variant, array( 'card', 'wide', 'panel' ), true ) ) {
		return 'editorial-grid';
	}
	return $variant;
}

/**
 * AD8 resolve: explicit → site default → family fallback.
 *
 * @param string              $family  Family id.
 * @param string              $variant Candidate.
 * @param array<string,mixed> $args    Optional layout / variant keys.
 * @return string
 */
function mankai_website_card_resolve_variant( $family, $variant, $args = array() ) {
	$family  = (string) $family;
	$variant = is_string( $variant ) ? trim( $variant ) : '';
	$args    = is_array( $args ) ? $args : array();
	$known   = mankai_website_card_known_ids( $family );

	if ( '' === $variant && isset( $args['variant'] ) && is_string( $args['variant'] ) ) {
		$variant = trim( $args['variant'] );
	}
	if ( '' === $variant && isset( $args['layout'] ) && is_string( $args['layout'] ) ) {
		$layout = trim( $args['layout'] );
		if ( in_array( $layout, $known, true ) ) {
			$variant = $layout;
		}
	}

	if ( '' !== $variant ) {
		if ( function_exists( 'mankai_website_design_resolve_layout' ) ) {
			$variant = mankai_website_design_resolve_layout( $family, $variant );
		}
		if ( in_array( $variant, $known, true ) ) {
			return $variant;
		}
		if ( function_exists( 'mankai_website_design_variant_exists' ) && mankai_website_design_variant_exists( $family, $variant ) ) {
			return $variant;
		}
	}

	if ( function_exists( 'mankai_website_design_site_default' ) ) {
		$site = (string) mankai_website_design_site_default( $family );
		if ( '' !== $site ) {
			if ( function_exists( 'mankai_website_design_resolve_layout' ) ) {
				$site = mankai_website_design_resolve_layout( $family, $site );
			}
			if ( '' !== $site ) {
				return $site;
			}
		}
	}

	if ( function_exists( 'mankai_website_design_default' ) ) {
		$fallback = (string) mankai_website_design_default( $family );
		if ( '' !== $fallback ) {
			return $fallback;
		}
	}

	return mankai_website_card_family_fallback( $family );
}

/**
 * Linked heading, or a plain heading when the URL is empty.
 *
 * @param string $title Title.
 * @param string $url   Permalink.
 * @return string
 */
function mankai_website_card_title_html( $title, $url ) {
	$title = (string) $title;
	$url   = (string) $url;
	if ( '' === $title ) {
		return '';
	}
	if ( '' !== $url ) {
		return '<h3 class="mk-card__title"><a href="' . mankai_website_render_esc_url( $url ) . '">' . mankai_website_render_esc_html( $title ) . '</a></h3>';
	}
	return '<h3 class="mk-card__title">' . mankai_website_render_esc_html( $title ) . '</h3>';
}

/**
 * Media link. Omitted entirely when there is no image — never an empty box.
 *
 * @param int    $thumb_id Attachment id.
 * @param string $url      Permalink.
 * @param string $class    Extra class on the anchor.
 * @param bool   $wide     Use the wide image size.
 * @param string $sizes    Optional sizes override.
 * @return string
 */
function mankai_website_card_media_html( $thumb_id, $url, $class, $wide, $sizes = '' ) {
	$thumb_id = function_exists( 'absint' ) ? absint( $thumb_id ) : abs( (int) $thumb_id );
	$url      = (string) $url;
	if ( $thumb_id < 1 ) {
		return '';
	}
	$img_size  = $wide ? 'medium_large' : 'mankai-card';
	$img_sizes = '' !== $sizes ? $sizes : ( $wide ? mankai_website_index_wide_sizes() : mankai_website_index_card_sizes() );
	$img       = function_exists( 'mankai_website_index_attachment_image' )
		? mankai_website_index_attachment_image(
			$thumb_id,
			$img_size,
			array(
				'lcp' => false,
			),
			$img_sizes
		)
		: '';
	if ( '' === $img ) {
		return '';
	}
	$class = trim( 'mk-card__media ' . (string) $class );
	$open  = '' !== $url
		? '<a class="' . mankai_website_render_esc_attr( $class ) . '" href="' . mankai_website_render_esc_url( $url ) . '">'
		: '<div class="' . mankai_website_render_esc_attr( $class ) . '">';
	$close = '' !== $url ? '</a>' : '</div>';
	return $open . $img . $close;
}

/**
 * Offering "from" price line. Empty price is omitted.
 *
 * @param string $price      Formatted price.
 * @param bool   $show_price Whether to print it.
 * @return string
 */
function mankai_website_card_offering_price_html( $price, $show_price ) {
	$price = trim( (string) $price );
	if ( ! $show_price || '' === $price ) {
		return '';
	}
	$line = $price;
	if ( false === stripos( $price, 'starting' ) ) {
		/* translators: %s: starting price */
		$line = sprintf( __( 'Starting at %s', 'mankai-crm' ), $price );
	}
	return '<p class="mk-card__meta price mk-offering-card__price">' . mankai_website_render_esc_html( $line ) . '</p>';
}

/**
 * Offering card from a post id, a data row, or (legacy) data + args.
 *
 * @param int|array<string,mixed>    $post_id Post id or mankai_website_offering_card_data() row.
 * @param string|array<string,mixed> $variant Variant id, or legacy args.
 * @param array<string,mixed>        $args    show_price, type_slugs, wide, button_*, extra_*.
 * @return string
 */
function mankai_website_render_offering_card( $post_id, $variant = '', $args = array() ) { // phpcs:ignore Squiz.Functions.MultiLineFunctionDeclaration.ContentAfterBrace -- rules-allow: function-size moved unchanged from the removed Canvas module; splitting it is a separate step.
	$data = null;
	if ( is_array( $post_id ) ) {
		$data = $post_id;
		if ( is_array( $variant ) && ( ! is_array( $args ) || array() === $args ) ) {
			$args    = $variant;
			$variant = isset( $args['variant'] ) ? (string) $args['variant'] : '';
		}
	} else {
		$id = function_exists( 'absint' ) ? absint( $post_id ) : abs( (int) $post_id );
		if ( $id < 1 || ! function_exists( 'mankai_website_offering_card_data' ) ) {
			return '';
		}
		$data = mankai_website_offering_card_data( $id );
	}

	if ( ! is_array( $data ) || empty( $data['id'] ) ) {
		return '';
	}

	$args         = is_array( $args ) ? $args : array();
	$variant      = mankai_website_card_resolve_variant( 'offering-card', is_string( $variant ) ? $variant : '', $args );
	$visual       = mankai_website_card_canonical_id( 'offering-card', $variant );
	$show_price   = ! array_key_exists( 'show_price', $args ) || ! empty( $args['show_price'] );
	$show_excerpt = ! array_key_exists( 'show_excerpt', $args ) || ! empty( $args['show_excerpt'] );
	$slugs        = isset( $args['type_slugs'] ) && is_array( $args['type_slugs'] ) ? $args['type_slugs'] : array();
	$title        = isset( $data['title'] ) ? (string) $data['title'] : '';
	$url          = isset( $data['url'] ) ? (string) $data['url'] : '';
	$excerpt      = isset( $data['excerpt'] ) ? (string) $data['excerpt'] : '';
	$price        = isset( $data['price_from'] ) ? (string) $data['price_from'] : '';
	$thumb_id     = isset( $data['thumb_id'] ) ? ( function_exists( 'absint' ) ? absint( $data['thumb_id'] ) : abs( (int) $data['thumb_id'] ) ) : 0;
	$wide         = ! empty( $args['wide'] ) || 'wide' === $variant;
	$duration     = isset( $args['duration'] ) ? trim( (string) $args['duration'] ) : ( isset( $data['duration'] ) ? trim( (string) $data['duration'] ) : '' );
	$pkg_count    = isset( $args['package_count'] ) ? (int) $args['package_count'] : ( isset( $data['package_count'] ) ? (int) $data['package_count'] : 0 );
	$btn_url      = isset( $args['button_url'] ) ? (string) $args['button_url'] : $url;
	$btn_label    = isset( $args['button_label'] ) ? (string) $args['button_label'] : __( 'Learn More', 'mankai-crm' );
	$btn_class    = isset( $args['button_class'] ) ? (string) $args['button_class'] : '';
	$extra_body   = isset( $args['extra_body'] ) ? (string) $args['extra_body'] : '';
	$extra_class  = isset( $args['extra_class'] ) ? trim( (string) $args['extra_class'] ) : '';

	if ( '' === $btn_class ) {
		$btn_class = ( 'price-forward' === $visual ) ? 'mk-btn' : 'mk-btn mk-btn--outline';
	}

	$slug_attr = implode( ' ', array_filter( array_map( 'mankai_website_render_sanitize_title', $slugs ) ) );
	$class     = trim( 'mk-card mk-offering-card mk-offering-card--' . $visual . ( '' !== $extra_class ? ' ' . $extra_class : '' ) );
	if ( in_array( $variant, array( 'card', 'wide', 'panel' ), true ) && false === strpos( $class, 'mk-session-card--' ) ) {
		$class .= ' mk-offering-card--' . $variant;
	}

	$html = '<article class="' . mankai_website_render_esc_attr( $class ) . '"';
	if ( '' !== $slug_attr ) {
		$html .= ' data-type="' . mankai_website_render_esc_attr( $slug_attr ) . '"';
	}
	$html .= ' data-mk-card-variant="' . mankai_website_render_esc_attr( $visual ) . '">';

	$category = '';
	if ( ! empty( $data['types'] ) && is_array( $data['types'] ) ) {
		$category = trim( (string) reset( $data['types'] ) );
	}

	$media = ( 'bordered-index' === $visual )
		? ''
		: mankai_website_card_media_html( $thumb_id, $url, 'mk-offering-card__media', $wide );

	$price_html   = mankai_website_card_offering_price_html( $price, $show_price );
	$title_html   = mankai_website_card_title_html( $title, $url );
	$excerpt_html = ( $show_excerpt && '' !== $excerpt )
		? '<p class="mk-card__excerpt excerpt">' . mankai_website_render_esc_html( $excerpt ) . '</p>'
		: '';
	$cat_html     = ( '' !== $category )
		? '<p class="mk-offering-card__category">' . mankai_website_render_esc_html( $category ) . '</p>'
		: '';
	$actions      = '';
	if ( '' !== $btn_url && '' !== $btn_label ) {
		$actions = '<p class="mk-offering-card__actions"><a class="' . mankai_website_render_esc_attr( $btn_class ) . '" href="' . mankai_website_render_esc_url( $btn_url ) . '">' . mankai_website_render_esc_html( $btn_label ) . '</a></p>';
	}

	if ( 'overlay-caption' === $visual ) {
		// Title and CTA stay unlinked inside the media <a> — nested anchors
		// get rewritten by the browser and leave an empty scrim.
		$title_plain = mankai_website_card_title_html( $title, '' );
		$cta_plain   = '';
		if ( '' !== $btn_label ) {
			$cta_plain = '<p class="mk-offering-card__actions"><span class="' . mankai_website_render_esc_attr( $btn_class ) . '">' . mankai_website_render_esc_html( $btn_label ) . '</span></p>';
		}
		if ( '' !== $media ) {
			$scrim  = '<span class="mk-offering-card__scrim">';
			$scrim .= $title_plain;
			$scrim .= $price_html;
			$scrim .= $cta_plain;
			$scrim .= '</span>';
			$html  .= ( str_ends_with( $media, '</a>' ) )
				? substr( $media, 0, -4 ) . $scrim . '</a>'
				: $media . $scrim;
		} else {
			$html .= '<div class="mk-offering-card__body">';
			$html .= $title_html . $price_html . $actions;
			$html .= '</div>';
		}
		$html .= $extra_body;
		$html .= '</article>';
		return $html;
	}

	if ( 'price-forward' === $visual ) {
		$html .= $media;
		$html .= '<div class="mk-card__body mk-offering-card__body">';
		if ( $show_price && '' !== $price ) {
			$html .= '<p class="mk-offering-card__price mk-offering-card__price--lead">' . mankai_website_render_esc_html( $price ) . '</p>';
		}
		if ( $pkg_count > 0 ) {
			$pkg_label = function_exists( '_n' )
				? sprintf( /* translators: %d: number of packages. */ _n( '%d package', '%d packages', $pkg_count, 'mankai-crm' ), $pkg_count )
				: (string) $pkg_count;
			$html     .= '<p class="mk-card__meta mk-offering-card__packages">' . mankai_website_render_esc_html( $pkg_label ) . '</p>';
		}
		$html .= $cat_html . $title_html . $excerpt_html . $extra_body . $actions;
		$html .= '</div></article>';
		return $html;
	}

	if ( 'bordered-index' === $visual ) {
		$html .= '<div class="mk-card__body mk-offering-card__body">';
		$html .= $title_html;
		if ( '' !== $duration ) {
			$html .= '<p class="mk-card__meta mk-offering-card__duration">' . mankai_website_render_esc_html( $duration ) . '</p>';
		}
		$html .= $price_html . $extra_body . $actions;
		$html .= '</div></article>';
		return $html;
	}

	$html .= $media;
	$html .= '<div class="mk-card__body mk-offering-card__body">';
	$html .= $cat_html . $title_html . $excerpt_html . $price_html . $extra_body . $actions;
	$html .= '</div></article>';
	return $html;
}

/**
 * Integer post id from an id, object, or legacy card-data row.
 *
 * @param mixed $post Post id, object, or data row.
 * @return int
 */
function mankai_website_card_post_id( $post ) {
	if ( is_array( $post ) && isset( $post['id'] ) ) {
		return function_exists( 'absint' ) ? absint( $post['id'] ) : abs( (int) $post['id'] );
	}
	if ( is_object( $post ) && isset( $post->ID ) ) {
		return function_exists( 'absint' ) ? absint( $post->ID ) : abs( (int) $post->ID );
	}
	return function_exists( 'absint' ) ? absint( $post ) : abs( (int) $post );
}

/**
 * Post object from an id or object. Reads the given post; does not query a set.
 *
 * @param mixed $post Post id or object.
 * @return object|null
 */
function mankai_website_card_post_object( $post ) {
	if ( is_object( $post ) && isset( $post->ID ) ) {
		return $post;
	}
	$id = mankai_website_card_post_id( $post );
	if ( $id < 1 || ! function_exists( 'get_post' ) ) {
		return null;
	}
	$obj = get_post( $id );
	return is_object( $obj ) ? $obj : null;
}

/**
 * Fields for a portfolio card from a post or a legacy data row.
 *
 * @param mixed               $post Post id, object, or data row.
 * @param array<string,mixed> $args Caller args.
 * @return array<string,mixed>
 */
function mankai_website_card_portfolio_fields( $post, $args ) {
	$args = is_array( $args ) ? $args : array();
	if ( is_array( $post ) && isset( $post['id'] ) ) {
		return array(
			'id'          => mankai_website_card_post_id( $post ),
			'title'       => isset( $post['title'] ) ? (string) $post['title'] : '',
			'url'         => isset( $post['url'] ) ? (string) $post['url'] : '',
			'thumb_id'    => isset( $post['thumb_id'] ) ? (int) $post['thumb_id'] : 0,
			'image_count' => isset( $post['image_count'] ) ? (int) $post['image_count'] : 0,
			'excerpt'     => isset( $post['excerpt'] ) ? (string) $post['excerpt'] : '',
			'year'        => isset( $post['year'] ) ? (string) $post['year'] : ( isset( $args['year'] ) ? (string) $args['year'] : '' ),
			'location'    => isset( $post['location'] ) ? (string) $post['location'] : ( isset( $args['location'] ) ? (string) $args['location'] : '' ),
			'types'       => isset( $post['types'] ) && is_array( $post['types'] ) ? $post['types'] : array(),
		);
	}

	$obj = mankai_website_card_post_object( $post );
	$id  = $obj ? (int) $obj->ID : mankai_website_card_post_id( $post );
	if ( $id < 1 ) {
		return array(
			'id' => 0,
		);
	}

	$title = '';
	if ( $obj && isset( $obj->post_title ) ) {
		$title = (string) $obj->post_title;
	} elseif ( function_exists( 'get_the_title' ) ) {
		$title = (string) get_the_title( $id );
	}

	$url = function_exists( 'get_permalink' ) ? (string) get_permalink( $id ) : '';

	$thumb = 0;
	$ids   = array();
	if ( function_exists( 'get_post_thumbnail_id' ) ) {
		$thumb = function_exists( 'absint' ) ? absint( get_post_thumbnail_id( $id ) ) : abs( (int) get_post_thumbnail_id( $id ) );
	}
	if ( function_exists( 'get_post_meta' ) ) {
		$csv = (string) get_post_meta( $id, '_mankai_gallery_images', true );
		$ids = array_values( array_filter( array_map( 'absint', explode( ',', $csv ) ) ) );
	}
	if ( $thumb < 1 && $ids ) {
		$thumb = (int) $ids[0];
	}
	$count = count( $ids );

	$excerpt = '';
	if ( $obj && isset( $obj->post_excerpt ) ) {
		$excerpt = (string) $obj->post_excerpt;
	}

	$year = '';
	if ( $obj && ! empty( $obj->post_date ) ) {
		$year = (string) substr( (string) $obj->post_date, 0, 4 );
	} elseif ( function_exists( 'get_the_date' ) ) {
		$year = (string) get_the_date( 'Y', $id );
	}

	$location = isset( $args['location'] ) ? (string) $args['location'] : '';

	return array(
		'id'          => $id,
		'title'       => $title,
		'url'         => $url,
		'thumb_id'    => $thumb,
		'image_count' => $count,
		'excerpt'     => $excerpt,
		'year'        => $year,
		'location'    => $location,
		'types'       => array(),
	);
}

/**
 * Portfolio card. Reads the given post (or a legacy data row). No listing query.
 *
 * @param mixed                      $post    Post id, object, or data row.
 * @param string|array<string,mixed> $variant Variant id, or legacy args.
 * @param array<string,mixed>        $args    show_count, type_slugs, wide, index.
 * @return string
 */
function mankai_website_render_portfolio_card( $post, $variant = '', $args = array() ) { // phpcs:ignore Squiz.Functions.MultiLineFunctionDeclaration.ContentAfterBrace -- rules-allow: function-size moved unchanged from the removed Canvas module; splitting it is a separate step.
	if ( is_array( $variant ) && ( ! is_array( $args ) || array() === $args ) ) {
		$args    = $variant;
		$variant = isset( $args['variant'] ) ? (string) $args['variant'] : '';
	}
	$args   = is_array( $args ) ? $args : array();
	$fields = mankai_website_card_portfolio_fields( $post, $args );
	if ( empty( $fields['id'] ) ) {
		return '';
	}

	$variant    = mankai_website_card_resolve_variant( 'portfolio-card', is_string( $variant ) ? $variant : '', $args );
	$visual     = mankai_website_card_canonical_id( 'portfolio-card', $variant );
	$show_count = ! array_key_exists( 'show_count', $args ) || ! empty( $args['show_count'] );
	$slugs      = isset( $args['type_slugs'] ) && is_array( $args['type_slugs'] ) ? $args['type_slugs'] : array();
	$wide       = ! empty( $args['wide'] );
	$index      = isset( $args['index'] ) ? (int) $args['index'] : 0;
	$title      = (string) $fields['title'];
	$url        = (string) $fields['url'];
	$thumb_id   = (int) $fields['thumb_id'];
	$count      = (int) $fields['image_count'];
	$excerpt    = (string) $fields['excerpt'];
	$year       = (string) $fields['year'];
	$location   = (string) $fields['location'];
	if ( '' === $location && ! empty( $fields['types'] ) && is_array( $fields['types'] ) ) {
		$location = trim( (string) reset( $fields['types'] ) );
	}

	$slug_attr  = implode( ' ', array_filter( array_map( 'mankai_website_render_sanitize_title', $slugs ) ) );
	$title_html = mankai_website_card_title_html( $title, $url );
	$media      = mankai_website_card_media_html( $thumb_id, $url, 'mk-portfolio-card__media', $wide );
	$class      = 'mk-card mk-portfolio-card mk-portfolio-card--' . $visual;
	if ( 0 === ( $index % 2 ) ) {
		$class .= ' is-alt';
	}
	if ( '' === $media ) {
		$class .= ' is-text-only';
	}

	$reveal = in_array( $visual, array( 'uniform-square', 'index-list' ), true );

	$html = '<article class="' . mankai_website_render_esc_attr( $class ) . '"';
	if ( '' !== $slug_attr ) {
		$html .= ' data-type="' . mankai_website_render_esc_attr( $slug_attr ) . '"';
	}
	$html .= ' data-mk-card-variant="' . mankai_website_render_esc_attr( $visual ) . '"';
	if ( $reveal ) {
		$html .= ' tabindex="0"';
	}
	$html .= '>';

	$count_html = '';
	if ( $show_count && $count > 0 ) {
		$label      = function_exists( '_n' )
			? sprintf( /* translators: %d: number of images. */ _n( '%d image', '%d images', $count, 'mankai-crm' ), $count )
			: (string) $count;
		$count_html = '<p class="mk-card__meta count">' . mankai_website_render_esc_html( $label ) . '</p>';
	}

	if ( 'index-list' === $visual ) {
		$html .= '<div class="mk-portfolio-card__row">';
		$html .= '<div class="mk-portfolio-card__copy">';
		$html .= $title_html;
		$meta  = array_filter( array( $year, $location ) );
		if ( $meta ) {
			$html .= '<p class="mk-card__meta mk-portfolio-card__meta">' . mankai_website_render_esc_html( implode( ' · ', $meta ) ) . '</p>';
		}
		$html .= $count_html;
		$html .= '</div>';
		if ( '' !== $media ) {
			$html .= '<div class="mk-portfolio-card__thumb">' . $media . '</div>';
		}
		$html .= '</div></article>';
		return $html;
	}

	if ( 'full-bleed-strip' === $visual ) {
		if ( '' !== $media ) {
			$overlay = '<span class="mk-portfolio-card__scrim">' . mankai_website_card_title_html( $title, '' ) . '</span>';
			$html   .= ( str_ends_with( $media, '</a>' ) )
				? substr( $media, 0, -4 ) . $overlay . '</a>'
				: $media . $overlay;
		} else {
			$html .= '<div class="mk-portfolio-card__body">' . $title_html . '</div>';
		}
		$html .= '</article>';
		return $html;
	}

	$html .= $media;
	$html .= '<div class="mk-card__body mk-portfolio-card__body">';
	$html .= $title_html;
	if ( 'editorial-pairs' === $visual && '' !== $excerpt ) {
		$html .= '<p class="mk-card__excerpt">' . mankai_website_render_esc_html( $excerpt ) . '</p>';
	}
	if ( ( 'editorial-pairs' === $visual || 'index-list' === $visual ) && ( '' !== $year || '' !== $location ) ) {
		$meta  = array_filter( array( $year, $location ) );
		$html .= '<p class="mk-card__meta">' . mankai_website_render_esc_html( implode( ' · ', $meta ) ) . '</p>';
	}
	$html .= $count_html;
	$html .= '</div></article>';
	return $html;
}
