<?php
/**
 * Shared testimonials renderer — five catalog presentations.
 *
 * Variants resolve through the AD8 order. Items come from the caller or
 * `mankai_website_query_testimonials()`. No variant adds a second query.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Catalog testimonial ids (Phase 13 §K).
 *
 * @return array<int,string>
 */
function mankai_website_design_testimonial_ids() {
	return array( 'quote-grid', 'single-slider', 'marquee-strip', 'stacked-editorial', 'card-with-portrait' );
}

/**
 * Known ids including legacy slider / quotes / grid.
 *
 * @return array<int,string>
 */
function mankai_website_testimonial_known_ids() {
	return array_merge( mankai_website_design_testimonial_ids(), array( 'slider', 'quotes', 'grid' ) );
}

/**
 * Slider catalog ids (plus the legacy 3-across slider).
 *
 * @return array<int,string>
 */
function mankai_website_testimonial_slider_ids() {
	return array( 'single-slider', 'marquee-strip', 'slider' );
}

/**
 * Canonical visual id (aliases fold into catalog or legacy slider).
 *
 * @param string $variant Raw or resolved id.
 * @return string
 */
function mankai_website_testimonial_canonical_id( $variant ) {
	$variant = (string) $variant;
	if ( function_exists( 'mankai_website_design_resolve_layout' ) ) {
		$variant = mankai_website_design_resolve_layout( 'testimonials', $variant );
	}
	if ( in_array( $variant, array( 'quotes', 'grid' ), true ) ) {
		return 'quote-grid';
	}
	return $variant;
}

/**
 * AD8 resolve: explicit → site default → family fallback.
 *
 * @param string              $variant Candidate.
 * @param array<string,mixed> $args    Optional layout / variant keys.
 * @return string
 */
function mankai_website_testimonial_resolve_variant( $variant, $args = array() ) {
	$variant = is_string( $variant ) ? trim( $variant ) : '';
	$args    = is_array( $args ) ? $args : array();
	$known   = mankai_website_testimonial_known_ids();

	if ( '' === $variant && isset( $args['variant'] ) && is_string( $args['variant'] ) ) {
		$variant = trim( $args['variant'] );
	}
	if ( '' === $variant && isset( $args['layout'] ) && is_string( $args['layout'] ) ) {
		$variant = trim( $args['layout'] );
	}

	if ( '' !== $variant ) {
		$variant = mankai_website_testimonial_canonical_id( $variant );
		if ( in_array( $variant, $known, true ) ) {
			return $variant;
		}
		if ( function_exists( 'mankai_website_design_variant_exists' ) && mankai_website_design_variant_exists( 'testimonials', $variant ) ) {
			return $variant;
		}
	}

	if ( function_exists( 'mankai_website_design_site_default' ) ) {
		$site = mankai_website_testimonial_canonical_id( (string) mankai_website_design_site_default( 'testimonials' ) );
		if ( '' !== $site && in_array( $site, $known, true ) ) {
			return $site;
		}
	}

	if ( function_exists( 'mankai_website_design_default' ) ) {
		$fallback = mankai_website_testimonial_canonical_id( (string) mankai_website_design_default( 'testimonials' ) );
		if ( '' !== $fallback ) {
			return $fallback;
		}
	}

	return 'slider';
}

/**
 * Normalize one testimonial row. Missing fields stay empty.
 *
 * @param array<string,mixed> $item Raw item.
 * @return array<string,mixed>
 */
function mankai_website_testimonial_normalize_item( $item ) {
	$item  = is_array( $item ) ? $item : array();
	$id    = isset( $item['id'] ) ? (int) $item['id'] : 0;
	$photo = 0;
	if ( isset( $item['photo'] ) ) {
		$photo = function_exists( 'absint' ) ? absint( $item['photo'] ) : abs( (int) $item['photo'] );
	} elseif ( isset( $item['photo_id'] ) ) {
		$photo = function_exists( 'absint' ) ? absint( $item['photo_id'] ) : abs( (int) $item['photo_id'] );
	}

	$rating = isset( $item['rating'] ) ? (int) $item['rating'] : 5;
	if ( $rating < 1 || $rating > 5 ) {
		$rating = 5;
	}

	$incentivized = ! empty( $item['incentivized'] );
	$disclosure   = isset( $item['disclosure'] ) ? (string) $item['disclosure'] : '';

	return array(
		'id'           => $id,
		'client'       => isset( $item['client'] ) ? (string) $item['client'] : '',
		'subtitle'     => isset( $item['subtitle'] ) ? (string) $item['subtitle'] : '',
		'source'       => isset( $item['source'] ) ? (string) $item['source'] : '',
		'rating'       => $rating,
		'quote'        => isset( $item['quote'] ) ? (string) $item['quote'] : '',
		'photo'        => $photo,
		'incentivized' => $incentivized,
		'disclosure'   => $disclosure,
	);
}

/**
 * Read one testimonial from a post id. Empty array when the id is unusable.
 *
 * @param int $post_id Testimonial ID.
 * @return array<string,mixed>
 */
function mankai_website_testimonial_item_from_post( $post_id ) {
	$post_id = function_exists( 'absint' ) ? absint( $post_id ) : abs( (int) $post_id );
	if ( $post_id < 1 ) {
		return array();
	}

	$meta = static function ( $key ) use ( $post_id ) {
		return function_exists( 'get_post_meta' ) ? (string) get_post_meta( $post_id, $key, true ) : '';
	};

	$photo = function_exists( 'get_post_meta' )
		? ( function_exists( 'absint' ) ? absint( get_post_meta( $post_id, '_mankai_client_photo', true ) ) : abs( (int) get_post_meta( $post_id, '_mankai_client_photo', true ) ) )
		: 0;

	$quote = $meta( '_mankai_quote_text' );
	if ( '' === $quote && function_exists( 'get_post_field' ) ) {
		$quote = (string) get_post_field( 'post_content', $post_id );
	}

	$client = $meta( '_mankai_client_name' );
	if ( '' === $client && function_exists( 'get_the_title' ) ) {
		$client = (string) get_the_title( $post_id );
	}

	$rating     = function_exists( 'get_post_meta' ) ? (int) get_post_meta( $post_id, '_mankai_rating', true ) : 5;
	$flag       = function_exists( 'get_post_meta' ) ? get_post_meta( $post_id, '_mankai_incentivized', true ) : '';
	$disclosure = '';
	if ( $flag && function_exists( 'mankai_website_testimonial_disclosure_text' ) ) {
		$disclosure = (string) mankai_website_testimonial_disclosure_text( $post_id );
	}

	return mankai_website_testimonial_normalize_item(
		array(
			'id'           => $post_id,
			'client'       => $client,
			'subtitle'     => $meta( '_mankai_subtitle' ),
			'source'       => $meta( '_mankai_source' ),
			'rating'       => $rating,
			'quote'        => $quote,
			'photo'        => $photo,
			'incentivized' => ! empty( $flag ) && '0' !== (string) $flag,
			'disclosure'   => $disclosure,
		)
	);
}

/**
 * Items from args, then posts, then the catalog query. Never a second query
 * when the caller already passed rows.
 *
 * @param array<string,mixed> $args count, featured, items, posts.
 * @return array<int,array<string,mixed>>
 */
function mankai_website_testimonial_collect_items( $args ) {
	$args = is_array( $args ) ? $args : array();

	if ( isset( $args['items'] ) && is_array( $args['items'] ) ) {
		$out = array();
		foreach ( $args['items'] as $item ) {
			$row = mankai_website_testimonial_normalize_item( is_array( $item ) ? $item : array() );
			if ( '' === $row['quote'] && '' === $row['client'] ) {
				continue;
			}
			$out[] = $row;
		}
		return $out;
	}

	$posts = array();
	if ( isset( $args['posts'] ) && is_array( $args['posts'] ) ) {
		$posts = $args['posts'];
	} elseif ( function_exists( 'mankai_website_query_testimonials' ) ) {
		$count    = function_exists( 'mankai_website_render_clamp_count' ) ? mankai_website_render_clamp_count( $args['count'] ?? 6 ) : abs( (int) ( $args['count'] ?? 6 ) );
		$featured = function_exists( 'mankai_website_render_bool' ) ? mankai_website_render_bool( $args['featured'] ?? false, false ) : ! empty( $args['featured'] );
		$query    = mankai_website_query_testimonials(
			array(
				'count'    => $count,
				'featured' => $featured,
			)
		);
		$posts    = function_exists( 'mankai_website_render_collect_posts' ) ? mankai_website_render_collect_posts( $query ) : array();
	}

	$out = array();
	foreach ( $posts as $post ) {
		$id = function_exists( 'mankai_website_render_post_id' ) ? mankai_website_render_post_id( $post ) : 0;
		if ( $id < 1 ) {
			continue;
		}
		$row = mankai_website_testimonial_item_from_post( $id );
		if ( $row ) {
			$out[] = $row;
		}
	}
	return $out;
}

/**
 * Quote markup from a normalized item.
 *
 * @param array<string,mixed> $item Item.
 * @param array<string,mixed> $args show_avatar, compact, variant, extra_class.
 * @return string
 */
function mankai_website_render_testimonial_item( $item, $args = array() ) { // phpcs:ignore Squiz.Functions.MultiLineFunctionDeclaration.ContentAfterBrace -- rules-allow: function-size moved unchanged from the removed Canvas module; splitting it is a separate step.
	$item        = mankai_website_testimonial_normalize_item( $item );
	$args        = is_array( $args ) ? $args : array();
	$show_avatar = array_key_exists( 'show_avatar', $args ) ? (bool) $args['show_avatar'] : true;
	$compact     = ! empty( $args['compact'] );
	$variant     = isset( $args['variant'] ) ? (string) $args['variant'] : '';
	$extra       = isset( $args['extra_class'] ) ? trim( (string) $args['extra_class'] ) : '';
	$mark        = ! empty( $args['quote_mark'] );

	if ( 'stacked-editorial' === $variant ) {
		$show_avatar = false;
	}

	$client = $item['client'];
	$sub    = $item['subtitle'];
	$source = $item['source'];
	$rating = $item['rating'];
	$quote  = $item['quote'];
	$photo  = $item['photo'];

	$stars_label = function_exists( 'sprintf' )
		? sprintf(
			/* translators: %d: star rating from 1 to 5 */
			__( '%d out of 5 stars', 'mankai-crm' ),
			$rating
		)
		: ( (string) $rating . ' / 5' );

	$classes = 'mk-quote mk-testimonial-card';
	if ( '' !== $variant ) {
		$classes .= ' mk-quote--' . $variant;
	}
	if ( $extra ) {
		$classes .= ' ' . $extra;
	}
	if ( $show_avatar && $photo > 0 ) {
		$classes .= ' has-avatar';
	} else {
		$classes .= ' has-no-avatar';
	}

	$html = '<figure class="' . mankai_website_render_esc_attr( $classes ) . '">';

	$portrait = '';
	if ( $show_avatar && $photo > 0 ) {
		$avatar   = mankai_website_index_attachment_image(
			$photo,
			'mankai-avatar',
			array(
				'alt'   => $client,
				'class' => 'mk-quote__photo mk-testimonial-card__avatar',
				'lcp'   => false,
			),
			'48px'
		);
		$portrait = str_replace( 'loading="lazy"', 'loading="eager"', $avatar );
	}

	$split_portrait = ( 'card-with-portrait' === $variant && '' !== $portrait );
	if ( $split_portrait ) {
		$html .= '<div class="mk-quote__portrait">' . $portrait . '</div>';
		$html .= '<div class="mk-quote__body">';
	}

	if ( $mark ) {
		$html .= '<span class="mk-quote__mark" aria-hidden="true">&ldquo;</span>';
	}
	if ( 'stacked-editorial' !== $variant ) {
		$html .= '<div class="mk-quote__stars mk-testimonial-card__stars" aria-label="' . mankai_website_render_esc_attr( $stars_label ) . '">';
		for ( $i = 1; $i <= 5; $i++ ) {
			$html .= '<span class="mk-testimonial-card__star' . ( $i <= $rating ? ' mk-testimonial-card__star--filled' : '' ) . '" aria-hidden="true">&#9733;</span>';
		}
		$html .= '</div>';
	}

	if ( $compact ) {
		$plain = trim( wp_strip_all_tags( $quote ) );
		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) && mb_strlen( $plain ) > 200 ) {
			$plain = rtrim( mb_substr( $plain, 0, 200 ) ) . '...';
		} elseif ( strlen( $plain ) > 200 ) {
			$plain = rtrim( substr( $plain, 0, 200 ) ) . '...';
		}
		$quote_html = '<p>' . mankai_website_render_esc_html( $plain ) . '</p>';
	} else {
		$quote_html = $quote;
		if ( function_exists( 'wpautop' ) ) {
			$quote_html = wpautop( $quote );
		} else {
			$quote_html = '<p>' . mankai_website_render_esc_html( $quote ) . '</p>';
		}
		if ( function_exists( 'wp_kses_post' ) ) {
			$quote_html = wp_kses_post( $quote_html );
		}
	}

	$html .= '<blockquote class="mk-quote__text mk-testimonial-card__quote">';
	$html .= $quote_html;
	$html .= '</blockquote>';

	$html .= '<figcaption class="mk-quote__who mk-testimonial-card__footer">';
	if ( ! $split_portrait && '' !== $portrait ) {
		$html .= $portrait;
	}
	$html .= '<span class="mk-quote__by">';
	if ( '' !== $client ) {
		$html .= '<cite class="mk-quote__name mk-testimonial-card__client mk-testimonial-card__name">' . mankai_website_render_esc_html( $client ) . '</cite>';
	}
	if ( '' !== $sub ) {
		$html .= '<span class="mk-quote__meta mk-testimonial-card__subtitle">' . mankai_website_render_esc_html( $sub ) . '</span>';
	}
	if ( '' !== $source && 'manual' !== $source ) {
		$source_label = function_exists( 'mankai_website_testimonial_source_label' )
			? mankai_website_testimonial_source_label( $source )
			: ucfirst( $source );
		$html        .= '<span class="mk-testimonial-card__source mk-testimonial-card__source--' . mankai_website_render_esc_attr( $source ) . '">' . mankai_website_render_esc_html( $source_label ) . '</span>';
	}
	$disclosure = isset( $item['disclosure'] ) ? (string) $item['disclosure'] : '';
	if ( '' === $disclosure && ! empty( $item['incentivized'] ) && $item['id'] && function_exists( 'mankai_website_testimonial_disclosure_text' ) ) {
		$disclosure = (string) mankai_website_testimonial_disclosure_text( (int) $item['id'] );
	}
	if ( '' !== $disclosure ) {
		$html .= '<span class="mk-testimonial-card__disclosure">' . mankai_website_render_esc_html( $disclosure ) . '</span>';
	}
	$html .= '</span>';
	$html .= '</figcaption>';
	if ( $split_portrait ) {
		$html .= '</div>';
	}
	$html .= '</figure>';
	return $html;
}

/**
 * The slider's visually hidden live region.
 *
 * @return string
 */
function mankai_website_testimonial_slider_live() {
	return '<div class="mk-slider__live" aria-live="polite" aria-atomic="true"></div>';
}

/**
 * The pause control.
 *
 * Printed after the dots rather than above the cards: it is the last thing in
 * the slider's chrome, not a banner over the quotes. website/nav.js finds it
 * with a descendant query, so the move changes nothing about the behaviour,
 * and website/index.css styles it explicitly so it can never fall back to a
 * host theme's button skin.
 *
 * @param bool $autoplay Whether the slider autoplays at all.
 * @return string Empty when it does not.
 */
function mankai_website_testimonial_slider_pause( $autoplay = true ) {
	if ( ! $autoplay ) {
		return '';
	}
	$label = __( 'Pause slideshow', 'mankai-crm' );
	return '<button type="button" class="mk-slider__pause" data-mk-slider-pause aria-pressed="false">' . mankai_website_render_esc_html( $label ) . '</button>';
}

/**
 * Slider chrome settings, with each renderer's own historical default.
 *
 * A caller that passes nothing gets exactly what the renderer printed before
 * these keys existed: the legacy three-across slider autoplays at 6000ms with
 * a pause control, the single slider does not autoplay, and both show their
 * arrows and dots.
 *
 * @param array<string,mixed> $args             Render args.
 * @param bool                $autoplay_default Variant's own autoplay default.
 * @return array{autoplay:bool,autoplay_ms:int,arrows:bool,dots:bool}
 */
function mankai_website_testimonial_slider_chrome( $args, $autoplay_default = false ) {
	$args = is_array( $args ) ? $args : array();

	$autoplay = array_key_exists( 'autoplay', $args )
		? mankai_website_render_bool( $args['autoplay'], $autoplay_default )
		: (bool) $autoplay_default;

	$ms = isset( $args['autoplay_ms'] ) ? (int) $args['autoplay_ms'] : 6000;
	if ( $ms < 1500 ) {
		$ms = 1500;
	}
	if ( $ms > 20000 ) {
		$ms = 20000;
	}

	return array(
		'autoplay'    => $autoplay,
		'autoplay_ms' => $ms,
		'arrows'      => array_key_exists( 'show_arrows', $args ) ? mankai_website_render_bool( $args['show_arrows'], true ) : true,
		'dots'        => array_key_exists( 'show_dots', $args ) ? mankai_website_render_bool( $args['show_dots'], true ) : true,
	);
}

/**
 * Testimonials (quotes, slider, marquee, editorial, portrait cards).
 *
 * @param array<string,mixed> $args count, columns, featured, heading, layout, show_avatar, items.
 * @return string
 */
function mankai_website_render_testimonials( $args = array() ) {
	$args = is_array( $args ) ? $args : array();

	$variant = mankai_website_testimonial_resolve_variant(
		isset( $args['layout'] ) ? (string) $args['layout'] : '',
		$args
	);

	$show_avatar = array_key_exists( 'show_avatar', $args ) ? mankai_website_render_bool( $args['show_avatar'], true ) : true;
	if ( 'stacked-editorial' === $variant ) {
		$show_avatar = false;
	}

	$heading = isset( $args['heading'] ) ? (string) $args['heading'] : '';
	$eyebrow = isset( $args['eyebrow'] ) ? (string) $args['eyebrow'] : '';
	$lede    = isset( $args['lede'] ) ? (string) $args['lede'] : '';

	list( $columns, $cols_tab, $cols_mob ) = mankai_website_render_grid_dims( $args, 3, 4 );

	$items = mankai_website_testimonial_collect_items( $args );
	$count = count( $items );

	if ( '' === trim( $eyebrow ) && '' === trim( $heading ) && ( in_array( $variant, mankai_website_testimonial_slider_ids(), true ) || $count > 1 ) ) {
		$eyebrow = __( 'Kind words', 'mankai-crm' );
		$heading = __( 'From the people in the frame', 'mankai-crm' );
	}

	$mod = ' mk-quotes--' . $variant . ' mk-testimonials--' . $variant;
	if ( 'slider' === $variant ) {
		$mod .= ' mk-quotes--slider';
	}
	if ( 'quote-grid' === $variant ) {
		$mod .= ' mk-quotes--quotes';
	}

	$html  = '<section class="mk-quotes mk-testimonials' . $mod . '" data-mk-variant="' . mankai_website_render_esc_attr( $variant ) . '">';
	$html .= '<div class="mk-quotes__inner">';
	$html .= mankai_website_render_sechead( $eyebrow, $heading, $lede, true );

	if ( ! $items ) {
		$html .= mankai_website_render_empty( __( 'No testimonials to show yet.', 'mankai-crm' ) );
		$html .= '</div></section>';
		return $html;
	}

	$quote_args = array(
		'show_avatar' => $show_avatar,
		'variant'     => $variant,
		'quote_mark'  => in_array( $variant, array( 'quote-grid', 'card-with-portrait' ), true ),
		'compact'     => ( 'slider' === $variant && $count > 1 ),
	);

	if ( 'single-slider' === $variant && $count > 1 ) {
		$html .= mankai_website_testimonial_render_single_slider( $items, $quote_args, mankai_website_testimonial_slider_chrome( $args, false ) );
	} elseif ( 'marquee-strip' === $variant && $count > 1 ) {
		$html .= mankai_website_testimonial_render_marquee( $items, $quote_args );
	} elseif ( 'slider' === $variant && $count > 1 ) {
		$html .= mankai_website_testimonial_render_legacy_slider( $items, $quote_args, mankai_website_testimonial_slider_chrome( $args, true ) );
	} elseif ( 'stacked-editorial' === $variant ) {
		$html .= '<div class="mk-quotes__stack">';
		foreach ( $items as $item ) {
			$html .= mankai_website_render_testimonial_item( $item, $quote_args );
		}
		$html .= '</div>';
	} elseif ( 'card-with-portrait' === $variant ) {
		$html .= '<div class="mk-quotes__portraits">';
		foreach ( $items as $item ) {
			$html .= mankai_website_render_testimonial_item( $item, $quote_args );
		}
		$html .= '</div>';
	} elseif ( in_array( $variant, array( 'single-slider', 'marquee-strip' ), true ) ) {
		$html .= '<div class="mk-quotes__single">';
		foreach ( $items as $item ) {
			$html .= mankai_website_render_testimonial_item( $item, $quote_args );
		}
		$html .= '</div>';
	} else {
		$html .= '<div class="mk-testimonials-grid mk-index-grid mk-testimonials-grid--cols-' . mankai_website_render_esc_attr( (string) $columns ) . '" style="' . mankai_website_render_esc_attr( mankai_website_render_grid_style( $columns, $cols_tab, $cols_mob ) ) . '">';
		foreach ( $items as $item ) {
			$html .= mankai_website_render_testimonial_item( $item, $quote_args );
		}
		$html .= '</div>';
	}

	$html .= '</div></section>';
	return $html;
}

/**
 * Shared slider shell: live region, optional arrows and dots, pause last.
 *
 * @param array<int,array<string,mixed>> $items      Items.
 * @param array<string,mixed>            $quote_args Quote args.
 * @param array<string,mixed>            $chrome     Slider chrome settings.
 * @param string                         $extra      Extra root class.
 * @return string
 */
function mankai_website_testimonial_render_slider_shell( $items, $quote_args, $chrome, $extra = '' ) {
	$parts  = function_exists( 'mankai_website_render_slider_parts' ) ? mankai_website_render_slider_parts() : array(
		'prev' => '',
		'next' => '',
		'dots' => '<div class="mk-slider__dots"></div>',
	);
	$chrome = is_array( $chrome ) ? $chrome : array();
	$auto   = ! empty( $chrome['autoplay'] );
	$ms     = isset( $chrome['autoplay_ms'] ) ? (int) $chrome['autoplay_ms'] : 6000;
	$arrows = ! array_key_exists( 'arrows', $chrome ) || ! empty( $chrome['arrows'] );
	$dots   = ! array_key_exists( 'dots', $chrome ) || ! empty( $chrome['dots'] );

	$class = 'mk-testimonials-slider mk-quotes__slider mk-slider';
	if ( '' !== trim( (string) $extra ) ) {
		$class .= ' ' . trim( (string) $extra );
	}

	$total = count( $items );
	$html  = '<div class="' . mankai_website_render_esc_attr( $class ) . '" data-mk-slider';
	$html .= $auto ? ' data-autoplay="' . mankai_website_render_esc_attr( (string) $ms ) . '"' : '';
	$html .= ' data-mk-reduced-fallback="stack" role="region" aria-roledescription="carousel" aria-label="' . mankai_website_render_esc_attr( __( 'Testimonials', 'mankai-crm' ) ) . '">';
	$html .= mankai_website_testimonial_slider_live();
	$html .= '<div class="mk-slider__row">';
	$html .= $arrows ? $parts['prev'] : '';
	$html .= '<div class="mk-slider__viewport"><div class="mk-slider__track">';
	$n     = 0;
	foreach ( $items as $item ) {
		++$n;
		$html .= '<div class="mk-slider__slide" data-mk-slide="' . (string) $n . '" data-mk-slide-total="' . (string) $total . '">';
		$html .= mankai_website_render_testimonial_item( $item, $quote_args );
		$html .= '</div>';
	}
	$html .= '</div></div>';
	$html .= $arrows ? $parts['next'] : '';
	$html .= '</div>';
	$html .= $dots ? $parts['dots'] : '';
	// Last in the chrome, under the dots — never a banner above the quotes.
	$html .= mankai_website_testimonial_slider_pause( $auto );
	$html .= function_exists( 'mankai_website_render_enhance_script' ) ? mankai_website_render_enhance_script() : '';
	$html .= '</div>';
	return $html;
}

/**
 * One-at-a-time slider with keyboard controls, live region, reduced-motion fallback.
 *
 * @param array<int,array<string,mixed>> $items Items.
 * @param array<string,mixed>            $quote_args Quote args.
 * @param array<string,mixed>            $chrome Slider chrome settings.
 * @return string
 */
function mankai_website_testimonial_render_single_slider( $items, $quote_args, $chrome = array() ) {
	if ( ! is_array( $chrome ) || ! $chrome ) {
		$chrome = mankai_website_testimonial_slider_chrome( array(), false );
	}
	return mankai_website_testimonial_render_slider_shell( $items, $quote_args, $chrome, 'mk-slider--single' );
}

/**
 * Legacy 3-across slider. Keeps current home voices presentation.
 *
 * @param array<int,array<string,mixed>> $items Items.
 * @param array<string,mixed>            $quote_args Quote args.
 * @param array<string,mixed>            $chrome Slider chrome settings.
 * @return string
 */
function mankai_website_testimonial_render_legacy_slider( $items, $quote_args, $chrome = array() ) {
	if ( ! is_array( $chrome ) || ! $chrome ) {
		$chrome = mankai_website_testimonial_slider_chrome( array(), true );
	}
	return mankai_website_testimonial_render_slider_shell( $items, $quote_args, $chrome );
}

/**
 * Horizontally scrolling strip. Pauses on hover, focus, and the pause control.
 *
 * @param array<int,array<string,mixed>> $items Items.
 * @param array<string,mixed>            $quote_args Quote args.
 * @return string
 */
function mankai_website_testimonial_render_marquee( $items, $quote_args ) {
	$pause_label = __( 'Pause scrolling testimonials', 'mankai-crm' );
	$html        = '<div class="mk-quotes__marquee" data-mk-marquee data-mk-reduced-fallback="static" role="region" aria-label="' . mankai_website_render_esc_attr( __( 'Testimonials', 'mankai-crm' ) ) . '">';
	$html       .= '<div class="mk-slider__live" aria-live="polite" aria-atomic="true">' . mankai_website_render_esc_html( __( 'Scrolling testimonials', 'mankai-crm' ) ) . '</div>';
	$html       .= '<button type="button" class="mk-quotes__marquee-pause" data-mk-marquee-pause aria-pressed="false">' . mankai_website_render_esc_html( $pause_label ) . '</button>';
	$html       .= '<div class="mk-quotes__marquee-viewport">';
	$html       .= '<div class="mk-quotes__marquee-track">';
	$html       .= '<div class="mk-quotes__marquee-set">';
	foreach ( $items as $item ) {
		$html .= mankai_website_render_testimonial_item( $item, $quote_args );
	}
	$html .= '</div>';
	$html .= '<div class="mk-quotes__marquee-set mk-quotes__marquee-clone" aria-hidden="true">';
	foreach ( $items as $item ) {
		$html .= mankai_website_render_testimonial_item( $item, $quote_args );
	}
	$html .= '</div></div></div></div>';
	return $html;
}
