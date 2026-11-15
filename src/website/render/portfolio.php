<?php
/**
 * Shared portfolio catalog renderer.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Catalog portfolio-index ids (DESIGN-CATALOG §Q).
 *
 * @return array<int,string>
 */
function mankai_website_design_portfolio_index_ids() {
	return array( 'grid-uniform', 'masonry-editorial', 'category-tabs', 'full-bleed-scroll', 'index-typographic' );
}

/**
 * Canonical portfolio layout id.
 *
 * @param string $raw Raw layout.
 * @return string
 */
function mankai_website_portfolio_canonical_layout( $raw ) {
	$raw = (string) $raw;
	if ( function_exists( 'mankai_website_design_resolve_layout' ) ) {
		$raw = mankai_website_design_resolve_layout( 'portfolio', $raw );
	}
	if ( in_array( $raw, array( 'slider', 'grid' ), true ) ) {
		return $raw;
	}
	if ( in_array( $raw, mankai_website_design_portfolio_index_ids(), true ) ) {
		return $raw;
	}
	return 'grid';
}

/**
 * Default card family id for a portfolio layout.
 *
 * @param string $layout Layout id.
 * @param string $card   Explicit card id.
 * @return string
 */
function mankai_website_portfolio_card_for_layout( $layout, $card = '' ) {
	$card = (string) $card;
	if ( '' !== $card ) {
		return $card;
	}
	$map    = array(
		'grid-uniform'      => 'uniform-square',
		'masonry-editorial' => 'masonry-flow',
		'category-tabs'     => 'masonry-flow',
		'full-bleed-scroll' => 'full-bleed-strip',
		'index-typographic' => 'index-list',
	);
	$layout = (string) $layout;
	return isset( $map[ $layout ] ) ? $map[ $layout ] : '';
}

/**
 * Whether category-tabs should emit the tab row.
 *
 * @param mixed $terms Term list.
 * @return bool
 */
function mankai_website_portfolio_should_show_category_tabs( $terms ) {
	return is_array( $terms ) && count( $terms ) > 1;
}

/**
 * Portfolio catalog (grid, slider, and index layouts).
 *
 * @param array<string,mixed> $args count, columns, featured, type, heading, layout.
 * @return string
 */
function mankai_website_render_portfolio( $args = array() ) { // phpcs:ignore Squiz.Functions.MultiLineFunctionDeclaration.ContentAfterBrace -- rules-allow: function-size moved unchanged from the removed Canvas module; splitting it is a separate step.
	$args = is_array( $args ) ? $args : array();

	$count        = mankai_website_render_clamp_count( $args['count'] ?? 6 );
	$featured     = mankai_website_render_bool( $args['featured'] ?? false, false );
	$type         = isset( $args['type'] ) ? mankai_website_render_sanitize_title( $args['type'] ) : '';
	$show_count   = array_key_exists( 'show_count', $args ) ? mankai_website_render_bool( $args['show_count'], true ) : true;
	$raw_layout   = isset( $args['layout'] ) ? (string) $args['layout'] : '';
	$layout       = mankai_website_portfolio_canonical_layout( $raw_layout );
	$show_filters = mankai_website_render_bool( $args['show_filters'] ?? false, false );
	if ( 'category-tabs' === $layout ) {
		$show_filters = true;
	}
	$heading = isset( $args['heading'] ) ? (string) $args['heading'] : '';
	$eyebrow = isset( $args['eyebrow'] ) ? (string) $args['eyebrow'] : '';
	$lede    = isset( $args['lede'] ) ? (string) $args['lede'] : '';
	$card    = mankai_website_portfolio_card_for_layout( $layout, isset( $args['card'] ) ? (string) $args['card'] : '' );

	list( $columns, $cols_tab, $cols_mob ) = mankai_website_render_grid_dims( $args, 3, 4 );
	if ( 'full-bleed-scroll' === $layout || 'index-typographic' === $layout ) {
		$columns  = 1;
		$cols_tab = 1;
		$cols_mob = 1;
	}

	$posts = array();
	if ( function_exists( 'mankai_website_query_portfolio' ) ) {
		$query = mankai_website_query_portfolio(
			array(
				'count'    => $count,
				'featured' => $featured,
				'type'     => $type,
			)
		);
		$posts = mankai_website_render_collect_posts( $query );
	}

	$html  = '<div class="mk-portfolio mk-portfolio--' . mankai_website_render_esc_attr( $layout ) . '" data-mk-variant="' . mankai_website_render_esc_attr( $layout ) . '">';
	$html .= mankai_website_render_sechead( $eyebrow, $heading, $lede, false );

	$filter_args = array(
		'hide_singleton' => ( 'category-tabs' === $layout ),
	);
	if ( isset( $args['terms'] ) && is_array( $args['terms'] ) ) {
		$filter_args['terms'] = $args['terms'];
		if ( 'category-tabs' === $layout && ! mankai_website_portfolio_should_show_category_tabs( $args['terms'] ) ) {
			$show_filters = false;
		}
	}

	if ( $show_filters ) {
		$html .= mankai_website_render_filter_bar(
			'mk-portfolio-filters',
			__( 'Filter galleries', 'mankai-crm' ),
			'mankai_session_type',
			$filter_args
		);
	}

	$slider = ( 'slider' === $layout );
	$wide   = $slider || ( 1 === $columns ) || ( 'full-bleed-scroll' === $layout );

	if ( $slider ) {
		$html .= '<div class="mk-portfolio-slider mk-slider" data-mk-slider data-autoplay="6000">';
		$html .= '<div class="mk-slider__track">';
	} elseif ( 'masonry-editorial' === $layout ) {
		$html .= '<div class="mk-portfolio-masonry">';
	} elseif ( 'full-bleed-scroll' === $layout ) {
		$html .= '<div class="mk-portfolio-stack mk-portfolio-stack--bleed">';
	} elseif ( 'index-typographic' === $layout ) {
		$html .= '<ol class="mk-portfolio-type-index">';
	} else {
		$html .= '<div class="mk-portfolio-grid mk-index-grid mk-portfolio-grid--cols-' . mankai_website_render_esc_attr( (string) $columns ) . '" style="' . mankai_website_render_esc_attr( mankai_website_render_grid_style( $columns, $cols_tab, $cols_mob ) ) . '">';
	}

	if ( ! $posts ) {
		$html .= mankai_website_render_empty( __( 'No galleries to show yet.', 'mankai-crm' ) );
	}

	foreach ( $posts as $index => $post ) {
		$id = mankai_website_render_post_id( $post );
		if ( $id < 1 ) {
			continue;
		}
		if ( 'index-typographic' === $layout ) {
			$row = mankai_website_render_portfolio_type_index_row(
				$post,
				(int) $index,
				array(
					'show_count' => $show_count,
					'type_slugs' => mankai_website_offering_type_slugs( $id ),
				)
			);
			if ( '' !== $row ) {
				$html .= $row;
			}
			continue;
		}
		$card_html = mankai_website_render_portfolio_card(
			$post,
			$card,
			array(
				'index'      => (int) $index,
				'layout'     => $card,
				'show_count' => $show_count,
				'type_slugs' => mankai_website_offering_type_slugs( $id ),
				'variant'    => $card,
				'wide'       => $wide,
			)
		);
		if ( '' === $card_html ) {
			continue;
		}
		if ( $slider ) {
			$html .= '<div class="mk-slider__slide">' . $card_html . '</div>';
		} else {
			$html .= $card_html;
		}
	}

	$html .= ( 'index-typographic' === $layout ) ? '</ol>' : '</div>';
	if ( $slider && count( $posts ) > 1 ) {
		$html .= mankai_website_render_slider_chrome();
		$html .= mankai_website_render_enhance_script();
	}
	$html .= '</div>';
	return $html;
}

/**
 * One typography-led index row. Title is the design; thumbnail reveals on hover.
 *
 * @param mixed               $post  Post object or data row.
 * @param int                 $index Zero-based index.
 * @param array<string,mixed> $args  show_count, type_slugs.
 * @return string
 */
function mankai_website_render_portfolio_type_index_row( $post, $index, $args = array() ) {
	$args   = is_array( $args ) ? $args : array();
	$fields = function_exists( 'mankai_website_card_portfolio_fields' )
		? mankai_website_card_portfolio_fields( $post, $args )
		: array();
	if ( empty( $fields['id'] ) ) {
		return '';
	}

	$title = (string) ( $fields['title'] ?? '' );
	if ( '' === $title ) {
		return '';
	}

	$url      = (string) ( $fields['url'] ?? '' );
	$thumb_id = (int) ( $fields['thumb_id'] ?? 0 );
	$count    = (int) ( $fields['image_count'] ?? 0 );
	$year     = (string) ( $fields['year'] ?? '' );
	$location = (string) ( $fields['location'] ?? '' );
	if ( '' === $location && ! empty( $fields['types'] ) && is_array( $fields['types'] ) ) {
		$location = trim( (string) reset( $fields['types'] ) );
	}
	$slugs      = isset( $args['type_slugs'] ) && is_array( $args['type_slugs'] ) ? $args['type_slugs'] : array();
	$slug_attr  = implode( ' ', array_filter( array_map( 'mankai_website_render_sanitize_title', $slugs ) ) );
	$show_count = ! array_key_exists( 'show_count', $args ) || ! empty( $args['show_count'] );

	$meta = array_filter( array( $year, $location ) );
	if ( $show_count && $count > 0 ) {
		$label  = function_exists( '_n' ) /* translators: %d: image count. */
			? sprintf( _n( '%d image', '%d images', $count, 'mankai-crm' ), $count )
			: (string) $count;
		$meta[] = $label;
	}

	$media = '';
	if ( $thumb_id > 0 && function_exists( 'mankai_website_card_media_html' ) ) {
		$media = mankai_website_card_media_html( $thumb_id, '', 'mk-portfolio-type-index__media', false, '5rem' );
	}

	$num  = function_exists( 'absint' ) ? absint( $index ) + 1 : (int) $index + 1;
	$esc  = function_exists( 'mankai_website_render_esc_html' ) ? 'mankai_website_render_esc_html' : 'htmlspecialchars';
	$attr = function_exists( 'mankai_website_render_esc_attr' ) ? 'mankai_website_render_esc_attr' : static function ( $v ) {
		return htmlspecialchars( (string) $v, ENT_QUOTES, 'UTF-8' );
	};

	$html = '<li class="mk-portfolio-type-index__row" tabindex="0"';
	if ( '' !== $slug_attr ) {
		$html .= ' data-type="' . $attr( $slug_attr ) . '"';
	}
	$html .= '>';
	if ( '' !== $url ) {
		$html .= '<a class="mk-portfolio-type-index__link" href="' . ( function_exists( 'mankai_website_render_esc_url' ) ? mankai_website_render_esc_url( $url ) : $attr( $url ) ) . '">';
	} else {
		$html .= '<div class="mk-portfolio-type-index__link">';
	}
	$html .= '<span class="mk-portfolio-type-index__num">' . $esc( sprintf( '%02d', $num ) ) . '</span>';
	$html .= '<span class="mk-portfolio-type-index__copy">';
	$html .= '<span class="mk-portfolio-type-index__title">' . $esc( $title ) . '</span>';
	if ( $meta ) {
		$html .= '<span class="mk-portfolio-type-index__meta">' . $esc( implode( ' · ', $meta ) ) . '</span>';
	}
	$html .= '</span>';
	$html .= ( '' !== $url ) ? '</a>' : '</div>';
	if ( '' !== $media ) {
		$html .= '<div class="mk-portfolio-type-index__thumb">' . $media . '</div>';
	}
	$html .= '</li>';
	return $html;
}
