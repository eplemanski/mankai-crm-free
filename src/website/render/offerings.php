<?php
/**
 * Shared offerings catalog renderer.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Catalog offerings-index ids (DESIGN-CATALOG §N).
 *
 * @return array<int,string>
 */
function mankai_website_design_offerings_index_ids() {
	return array( 'grid-editorial', 'sectioned-by-type', 'comparison-table', 'story-led', 'compact-index' );
}

/**
 * Canonical offerings layout id.
 *
 * @param string $raw Raw layout.
 * @return string
 */
function mankai_website_offerings_canonical_layout( $raw ) {
	$raw = (string) $raw;
	if ( function_exists( 'mankai_website_design_resolve_layout' ) ) {
		$raw = mankai_website_design_resolve_layout( 'offerings', $raw );
	}
	if ( in_array( $raw, array( 'grid', '' ), true ) ) {
		return 'grid-editorial';
	}
	if ( in_array( $raw, mankai_website_design_offerings_index_ids(), true ) ) {
		return $raw;
	}
	if ( in_array( $raw, array( 'slider', 'list', 'stacked-rows' ), true ) ) {
		return $raw;
	}
	return 'grid-editorial';
}

/**
 * Query published offerings for the catalog block.
 *
 * @param array<string,mixed> $args Query args.
 * @return array<int,object>
 */
function mankai_website_offerings_collect_posts( $args ) {
	$args = is_array( $args ) ? $args : array();
	if ( ! function_exists( 'mankai_website_query_offerings' ) ) {
		return array();
	}
	$query = mankai_website_query_offerings(
		array(
			'count'           => isset( $args['count'] ) ? $args['count'] : 6,
			'featured'        => ! empty( $args['featured'] ),
			'type'            => isset( $args['type'] ) ? $args['type'] : '',
			'exclude_current' => ! empty( $args['exclude_current'] ),
		)
	);
	$posts = function_exists( 'mankai_website_render_collect_posts' ) ? mankai_website_render_collect_posts( $query ) : array();
	if ( ! function_exists( 'mankai_website_offering_is_publicly_listed' ) ) {
		return $posts;
	}
	$out = array();
	foreach ( $posts as $post ) {
		$id = function_exists( 'mankai_website_render_post_id' ) ? mankai_website_render_post_id( $post ) : 0;
		if ( $id > 0 && ! mankai_website_offering_is_publicly_listed( $id ) ) {
			continue;
		}
		$out[] = $post;
	}
	return $out;
}

/**
 * Distinct marketing-type term count across a post list.
 *
 * @param array<int,object> $posts Posts.
 * @return int
 */
function mankai_website_offerings_term_count( $posts ) {
	$seen = array();
	foreach ( $posts as $post ) {
		$id = function_exists( 'mankai_website_render_post_id' ) ? mankai_website_render_post_id( $post ) : 0;
		if ( $id < 1 ) {
			continue;
		}
		foreach ( mankai_website_offering_type_slugs( $id ) as $slug ) {
			$seen[ $slug ] = true;
		}
	}
	return count( $seen );
}

/**
 * First package book URL for an offering, or empty when inquiry-only.
 *
 * @param int $post_id Offering ID.
 * @return string
 */
function mankai_website_offerings_first_package_book_url( $post_id ) {
	$post_id = function_exists( 'absint' ) ? absint( $post_id ) : abs( (int) $post_id );
	if ( $post_id < 1 || ! function_exists( 'mankai_website_offering_package_card_rows' ) ) {
		return '';
	}
	foreach ( mankai_website_offering_package_card_rows( $post_id ) as $card ) {
		if ( ! empty( $card['url'] ) ) {
			return (string) $card['url'];
		}
	}
	return '';
}

/**
 * Render one offering card through the shared family.
 *
 * @param int                 $id     Post ID.
 * @param string              $card   Card variant.
 * @param array<string,mixed> $args   Extra card args.
 * @return string
 */
function mankai_website_offerings_card_html( $id, $card, $args = array() ) {
	$args = is_array( $args ) ? $args : array();
	return mankai_website_render_offering_card(
		$id,
		$card,
		array_merge(
			array(
				'layout'     => $card,
				'show_price' => ! isset( $args['show_price'] ) || ! empty( $args['show_price'] ),
				'type_slugs' => mankai_website_offering_type_slugs( $id ),
				'variant'    => $card,
				'wide'       => ! empty( $args['wide'] ),
			),
			$args
		)
	);
}

/**
 * Grid editorial (current page).
 *
 * @param array<int,object>   $posts Posts.
 * @param array<string,mixed> $args  Render args.
 * @return string
 */
function mankai_website_offerings_present_grid_editorial( $posts, $args ) {
	list( $columns, $cols_tab, $cols_mob ) = mankai_website_render_grid_dims( $args, 3, 4 );
	// Empty, not 'editorial-grid': an empty id lets mankai_website_card_resolve_variant()
	// run its explicit -> site default -> family fallback chain, and that family
	// fallback IS 'editorial-grid'. Pinning the literal here skipped the site
	// default, which left the Offering card picker in Page designs with no
	// effect on the offerings index — the one page it is meant to style. Output
	// is unchanged for any site that never chose a card design.
	$card = isset( $args['card'] ) ? (string) $args['card'] : '';
	$html = '<div class="mk-offerings-grid mk-index-grid mk-offerings-grid--cols-' . mankai_website_render_esc_attr( (string) $columns ) . '" style="' . mankai_website_render_esc_attr( mankai_website_render_grid_style( $columns, $cols_tab, $cols_mob ) ) . '">';
	foreach ( $posts as $post ) {
		$id = mankai_website_render_post_id( $post );
		if ( $id < 1 ) {
			continue;
		}
		$html .= mankai_website_offerings_card_html( $id, $card, $args );
	}
	$html .= '</div>';
	return $html;
}

/**
 * Grouped by mankai_session_type.
 *
 * @param array<int,object>   $posts Posts.
 * @param array<string,mixed> $args  Render args.
 * @return string
 */
function mankai_website_offerings_present_sectioned_by_type( $posts, $args ) {
	// Falls through to the site default the same way grid-editorial does; the
	// family fallback is 'editorial-grid', so nothing moves by default.
	$card   = isset( $args['card'] ) ? (string) $args['card'] : '';
	$groups = array();
	$none   = __( 'Sessions', 'mankai-crm' );
	foreach ( $posts as $post ) {
		$id = mankai_website_render_post_id( $post );
		if ( $id < 1 ) {
			continue;
		}
		$names = array();
		if ( function_exists( 'mankai_website_public_term_names' ) ) {
			$names = mankai_website_public_term_names( $id, 'mankai_session_type' );
		}
		$label              = ( is_array( $names ) && $names ) ? (string) reset( $names ) : $none;
		$groups[ $label ][] = $id;
	}
	$html = '<div class="mk-offerings-sections">';
	foreach ( $groups as $label => $ids ) {
		$n     = count( $ids );
		$html .= '<section class="mk-offerings-section mk-offerings-section--count-' . mankai_website_render_esc_attr( (string) $n ) . '">';
		$html .= '<h3 class="mk-offerings-section__title">' . mankai_website_render_esc_html( $label ) . '</h3>';
		$html .= '<div class="mk-offerings-section__row">';
		foreach ( $ids as $id ) {
			$html .= mankai_website_offerings_card_html( (int) $id, $card, $args );
		}
		$html .= '</div></section>';
	}
	$html .= '</div>';
	return $html;
}

/**
 * Comparison table. Book actions come from the shared helper only.
 *
 * @param array<int,object>   $posts Posts.
 * @param array<string,mixed> $args  Render args.
 * @return string
 */
function mankai_website_offerings_present_comparison_table( $posts, $args ) {
	$show_price = ! isset( $args['show_price'] ) || ! empty( $args['show_price'] );
	$html       = '<div class="mk-offerings-table-wrap"><table class="mk-offerings-table">';
	$html      .= '<thead><tr>';
	$html      .= '<th>' . mankai_website_render_esc_html( __( 'Session', 'mankai-crm' ) ) . '</th>';
	$html      .= '<th>' . mankai_website_render_esc_html( __( 'Type', 'mankai-crm' ) ) . '</th>';
	$html      .= '<th>' . mankai_website_render_esc_html( __( 'Included', 'mankai-crm' ) ) . '</th>';
	$html      .= '<th>' . mankai_website_render_esc_html( __( 'From', 'mankai-crm' ) ) . '</th>';
	$html      .= '<th>' . mankai_website_render_esc_html( __( 'Next', 'mankai-crm' ) ) . '</th>';
	$html      .= '</tr></thead><tbody>';
	foreach ( $posts as $post ) {
		$id = mankai_website_render_post_id( $post );
		if ( $id < 1 || ! function_exists( 'mankai_website_offering_card_data' ) ) {
			continue;
		}
		$data  = mankai_website_offering_card_data( $id );
		$title = isset( $data['title'] ) ? (string) $data['title'] : '';
		$url   = isset( $data['url'] ) ? (string) $data['url'] : '';
		$price = $show_price && ! empty( $data['price_from'] ) ? (string) $data['price_from'] : '';
		$type  = ( ! empty( $data['types'] ) && is_array( $data['types'] ) ) ? (string) reset( $data['types'] ) : '';
		$inc   = isset( $data['excerpt'] ) ? (string) $data['excerpt'] : '';
		if ( function_exists( 'wp_trim_words' ) && function_exists( 'wp_strip_all_tags' ) && '' !== $inc ) {
			$inc = (string) wp_trim_words( wp_strip_all_tags( $inc ), 12, '…' );
		}
		$book  = mankai_website_offerings_first_package_book_url( $id );
		$html .= '<tr class="mk-offerings-table__row">';
		$html .= '<th scope="row" data-label="' . mankai_website_render_esc_attr( __( 'Session', 'mankai-crm' ) ) . '">';
		if ( '' !== $url ) {
			$html .= '<a href="' . mankai_website_render_esc_url( $url ) . '">' . mankai_website_render_esc_html( $title ) . '</a>';
		} else {
			$html .= mankai_website_render_esc_html( $title );
		}
		$html .= '</th>';
		$html .= '<td data-label="' . mankai_website_render_esc_attr( __( 'Type', 'mankai-crm' ) ) . '">' . mankai_website_render_esc_html( $type ) . '</td>';
		$html .= '<td data-label="' . mankai_website_render_esc_attr( __( 'Included', 'mankai-crm' ) ) . '">' . mankai_website_render_esc_html( $inc ) . '</td>';
		$html .= '<td data-label="' . mankai_website_render_esc_attr( __( 'From', 'mankai-crm' ) ) . '">' . mankai_website_render_esc_html( $price ) . '</td>';
		$html .= '<td data-label="' . mankai_website_render_esc_attr( __( 'Next', 'mankai-crm' ) ) . '">';
		if ( '' !== $book ) {
			$html .= '<a class="mk-btn mk-btn--quiet" href="' . mankai_website_render_esc_url( $book ) . '">' . mankai_website_render_esc_html( __( 'Book', 'mankai-crm' ) ) . '</a>';
		} elseif ( '' !== $url ) {
			$html .= '<a class="mk-btn mk-btn--quiet" href="' . mankai_website_render_esc_url( $url ) . '">' . mankai_website_render_esc_html( __( 'Learn more', 'mankai-crm' ) ) . '</a>';
		}
		$html .= '</td></tr>';
	}
	$html .= '</tbody></table></div>';
	return $html;
}

/**
 * Full-width alternating story bands.
 *
 * @param array<int,object>   $posts Posts.
 * @param array<string,mixed> $args  Render args.
 * @return string
 */
function mankai_website_offerings_present_story_led( $posts, $args ) {
	$show_price = ! isset( $args['show_price'] ) || ! empty( $args['show_price'] );
	$html       = '<div class="mk-offerings-story">';
	foreach ( $posts as $i => $post ) {
		$id = mankai_website_render_post_id( $post );
		if ( $id < 1 || ! function_exists( 'mankai_website_offering_card_data' ) ) {
			continue;
		}
		$data  = mankai_website_offering_card_data( $id );
		$title = isset( $data['title'] ) ? (string) $data['title'] : '';
		$url   = isset( $data['url'] ) ? (string) $data['url'] : '';
		$ex    = isset( $data['excerpt'] ) ? (string) $data['excerpt'] : '';
		$price = $show_price && ! empty( $data['price_from'] ) ? (string) $data['price_from'] : '';
		$type  = ( ! empty( $data['types'] ) && is_array( $data['types'] ) ) ? (string) reset( $data['types'] ) : '';
		$thumb = isset( $data['thumb_id'] ) ? (int) $data['thumb_id'] : 0;
		$mod   = ( 0 === ( (int) $i % 2 ) ) ? 'mk-offerings-story__band--odd' : 'mk-offerings-story__band--even';
		$html .= '<article class="mk-offerings-story__band ' . mankai_website_render_esc_attr( $mod ) . '">';
		$html .= '<div class="mk-offerings-story__copy">';
		if ( '' !== $type ) {
			$html .= '<p class="mk-eyebrow mk-offerings-story__type">' . mankai_website_render_esc_html( $type ) . '</p>';
		}
		if ( '' !== $title ) {
			$html .= '<h3 class="mk-offerings-story__title">';
			if ( '' !== $url ) {
				$html .= '<a href="' . mankai_website_render_esc_url( $url ) . '">' . mankai_website_render_esc_html( $title ) . '</a>';
			} else {
				$html .= mankai_website_render_esc_html( $title );
			}
			$html .= '</h3>';
		}
		if ( '' !== $ex ) {
			$html .= '<p class="mk-offerings-story__excerpt">' . mankai_website_render_esc_html( $ex ) . '</p>';
		}
		if ( '' !== $price ) {
			$html .= '<p class="mk-offerings-story__price">' . mankai_website_render_esc_html( $price ) . '</p>';
		}
		if ( '' !== $url ) {
			$html .= '<p class="mk-offerings-story__actions"><a class="mk-btn mk-btn--outline" href="' . mankai_website_render_esc_url( $url ) . '">' . mankai_website_render_esc_html( __( 'Learn more', 'mankai-crm' ) ) . '</a></p>';
		}
		$html .= '</div>';
		$html .= '<figure class="mk-offerings-story__photo">';
		if ( $thumb > 0 && function_exists( 'mankai_website_view_sized_image' ) ) {
			$photo = mankai_website_view_sized_image(
				$thumb,
				'medium_large',
				array(
					'alt'   => $title,
					'class' => 'mk-offerings-story__img',
				),
				'(max-width: 700px) 92vw, 48vw'
			);
			if ( function_exists( 'mankai_website_lightbox_wrap' ) ) {
				$photo = mankai_website_lightbox_wrap( $photo, $thumb, $title );
			}
			$html .= $photo;
		}
		$html .= '</figure></article>';
	}
	$html .= '</div>';
	return $html;
}

/**
 * Bordered-index cards with a sticky summary rail.
 *
 * @param array<int,object>   $posts Posts.
 * @param array<string,mixed> $args  Render args.
 * @return string
 */
function mankai_website_offerings_present_compact_index( $posts, $args ) {
	$card  = isset( $args['card'] ) && '' !== (string) $args['card'] ? (string) $args['card'] : 'bordered-index';
	$count = count( $posts );
	$rail  = '<aside class="mk-offerings-rail">';
	$rail .= '<p class="mk-offerings-rail__count">' . mankai_website_render_esc_html( (string) $count ) . '</p>';
	$rail .= '<p class="mk-offerings-rail__label">' . mankai_website_render_esc_html( __( 'Sessions', 'mankai-crm' ) ) . '</p>';
	$rail .= '<ol class="mk-offerings-rail__list">';
	foreach ( $posts as $post ) {
		$id = mankai_website_render_post_id( $post );
		if ( $id < 1 || ! function_exists( 'mankai_website_offering_card_data' ) ) {
			continue;
		}
		$data  = mankai_website_offering_card_data( $id );
		$title = isset( $data['title'] ) ? (string) $data['title'] : '';
		$url   = isset( $data['url'] ) ? (string) $data['url'] : '';
		$price = ! empty( $data['price_from'] ) ? (string) $data['price_from'] : '';
		$rail .= '<li class="mk-offerings-rail__item">';
		if ( '' !== $url ) {
			$rail .= '<a href="' . mankai_website_render_esc_url( $url ) . '">' . mankai_website_render_esc_html( $title ) . '</a>';
		} else {
			$rail .= mankai_website_render_esc_html( $title );
		}
		if ( '' !== $price ) {
			$rail .= '<span class="mk-offerings-rail__price">' . mankai_website_render_esc_html( $price ) . '</span>';
		}
		$rail .= '</li>';
	}
	$rail .= '</ol></aside>';
	$list  = '<div class="mk-offerings-compact">';
	foreach ( $posts as $post ) {
		$id = mankai_website_render_post_id( $post );
		if ( $id < 1 ) {
			continue;
		}
		$list .= mankai_website_offerings_card_html( $id, $card, $args );
	}
	$list .= '</div>';
	return '<div class="mk-offerings-compact-wrap">' . $list . $rail . '</div>';
}

/**
 * Slider / stacked-rows (legacy presentations).
 *
 * @param array<int,object>   $posts  Posts.
 * @param array<string,mixed> $args   Render args.
 * @param string              $layout slider|list|stacked-rows.
 * @return string
 */
function mankai_website_offerings_present_legacy( $posts, $args, $layout ) {
	$slider = ( 'slider' === $layout );
	$list   = in_array( $layout, array( 'list', 'stacked-rows' ), true );
	$card   = isset( $args['card'] ) ? (string) $args['card'] : '';
	if ( $list ) {
		$args['columns']        = 1;
		$args['columns_tablet'] = 1;
		$args['columns_mobile'] = 1;
	}
	list( $columns, $cols_tab, $cols_mob ) = mankai_website_render_grid_dims( $args, 3, 4 );
	$wide                                  = $slider || $list || ( 1 === $columns );
	if ( $slider ) {
		$html  = '<div class="mk-sessions-slider mk-slider" data-mk-slider data-autoplay="6000">';
		$html .= '<div class="mk-slider__track">';
	} else {
		$html = '<div class="mk-offerings-grid mk-index-grid mk-offerings-grid--cols-' . mankai_website_render_esc_attr( (string) $columns ) . '" style="' . mankai_website_render_esc_attr( mankai_website_render_grid_style( $columns, $cols_tab, $cols_mob ) ) . '">';
	}
	foreach ( $posts as $post ) {
		$id = mankai_website_render_post_id( $post );
		if ( $id < 1 ) {
			continue;
		}
		$card_html = mankai_website_offerings_card_html(
			$id,
			$card,
			array_merge( $args, array( 'wide' => $wide ) )
		);
		if ( '' === $card_html ) {
			continue;
		}
		$html .= $slider ? ( '<div class="mk-slider__slide">' . $card_html . '</div>' ) : $card_html;
	}
	$html .= '</div>';
	if ( $slider && count( $posts ) > 1 ) {
		$html .= mankai_website_render_slider_chrome();
		$html .= mankai_website_render_enhance_script();
	}
	return $html;
}

/**
 * Offerings catalog (index layouts + legacy slider/list).
 *
 * @param array<string,mixed> $args count, columns, featured, type, show_price,
 *                                  show_filters, exclude_current, heading, layout.
 * @return string
 */
function mankai_website_render_offerings( $args = array() ) {
	$args = is_array( $args ) ? $args : array();

	$count           = mankai_website_render_clamp_count( $args['count'] ?? 12 );
	$featured        = mankai_website_render_bool( $args['featured'] ?? false, false );
	$type            = isset( $args['type'] ) ? mankai_website_render_sanitize_title( $args['type'] ) : '';
	$show_price      = array_key_exists( 'show_price', $args ) ? mankai_website_render_bool( $args['show_price'], true ) : true;
	$show_filters    = mankai_website_render_bool( $args['show_filters'] ?? false, false );
	$exclude_current = mankai_website_render_bool( $args['exclude_current'] ?? false, false );
	$raw_layout      = isset( $args['layout'] ) ? (string) $args['layout'] : 'grid';
	$layout          = mankai_website_offerings_canonical_layout( $raw_layout );
	$heading         = isset( $args['heading'] ) ? (string) $args['heading'] : '';
	$eyebrow         = isset( $args['eyebrow'] ) ? (string) $args['eyebrow'] : '';
	$lede            = isset( $args['lede'] ) ? (string) $args['lede'] : '';
	$card            = isset( $args['card'] ) ? (string) $args['card'] : '';

	$args['count']           = $count;
	$args['featured']        = $featured;
	$args['type']            = $type;
	$args['show_price']      = $show_price;
	$args['exclude_current'] = $exclude_current;
	$args['card']            = $card;

	$posts = mankai_website_offerings_collect_posts( $args );
	if ( $show_filters && mankai_website_offerings_term_count( $posts ) < 2 ) {
		$show_filters = false;
	}

	$html  = '<div class="mk-offerings mk-offerings--' . mankai_website_render_esc_attr( $layout ) . '" data-mk-variant="' . mankai_website_render_esc_attr( $layout ) . '">';
	$html .= mankai_website_render_sechead( $eyebrow, $heading, $lede, false );

	if ( $show_filters ) {
		$html .= mankai_website_render_filter_bar(
			'mk-offering-filters',
			__( 'Filter sessions', 'mankai-crm' ),
			'mankai_session_type'
		);
	}

	if ( ! $posts ) {
		$html .= mankai_website_render_empty( __( 'No sessions to show yet.', 'mankai-crm' ) );
		$html .= '</div>';
		return $html;
	}

	if ( 'sectioned-by-type' === $layout ) {
		$html .= mankai_website_offerings_present_sectioned_by_type( $posts, $args );
	} elseif ( 'comparison-table' === $layout ) {
		$html .= mankai_website_offerings_present_comparison_table( $posts, $args );
	} elseif ( 'story-led' === $layout ) {
		$html .= mankai_website_offerings_present_story_led( $posts, $args );
	} elseif ( 'compact-index' === $layout ) {
		$html .= mankai_website_offerings_present_compact_index( $posts, $args );
	} elseif ( in_array( $layout, array( 'slider', 'list', 'stacked-rows' ), true ) ) {
		$html .= mankai_website_offerings_present_legacy( $posts, $args, $layout );
	} else {
		$html .= mankai_website_offerings_present_grid_editorial( $posts, $args );
	}

	$html .= '</div>';
	return $html;
}
