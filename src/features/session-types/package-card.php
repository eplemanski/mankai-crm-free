<?php
/**
 * Shared, session-type-keyed package card.
 *
 * One card, one stylesheet (assets/css/mk-package-cards.css), no website
 * module. The offering single renders through this and so does the `/book/`
 * services page, so a card looks the same wherever it is printed and the
 * markup only ever changes in one place.
 *
 * Nothing here may call a public widget kit function (src/website/) without a
 * function_exists() guard: this card also renders where the kit is not loaded.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HTML-escape.
 *
 * @param mixed $text Text.
 * @return string
 */
function mankai_package_esc_html( $text ) {
	$text = (string) $text;
	return function_exists( 'esc_html' ) ? (string) esc_html( $text ) : htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}

/**
 * Attribute-escape.
 *
 * @param mixed $text Text.
 * @return string
 */
function mankai_package_esc_attr( $text ) {
	$text = (string) $text;
	return function_exists( 'esc_attr' ) ? (string) esc_attr( $text ) : htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}

/**
 * URL-escape.
 *
 * @param mixed $url URL.
 * @return string
 */
function mankai_package_esc_url( $url ) {
	$url = (string) $url;
	return function_exists( 'esc_url' ) ? (string) esc_url( $url ) : htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' );
}

/**
 * Sentence-case a package list line.
 *
 * @param string $line Line.
 * @return string
 */
function mankai_package_line_label( $line ) {
	$line = trim( (string) $line );
	if ( '' === $line ) {
		return '';
	}
	if ( function_exists( 'mb_substr' ) && function_exists( 'mb_strtoupper' ) ) {
		return mb_strtoupper( mb_substr( $line, 0, 1 ) ) . mb_substr( $line, 1 );
	}
	return strtoupper( $line[0] ) . substr( $line, 1 );
}

/**
 * Split stored package copy into list lines.
 *
 * @param mixed $text Raw textarea or sentence.
 * @return array<int,string>
 */
function mankai_package_text_lines( $text ) {
	$text = trim( (string) $text );
	if ( '' === $text ) {
		return array();
	}
	$has_nl = ( false !== strpos( $text, "\n" ) || false !== strpos( $text, "\r" ) );
	if ( $has_nl ) {
		$raw   = preg_split( '/\r\n|\r|\n/', $text );
		$lines = array();
		foreach ( (array) $raw as $part ) {
			$part = trim( (string) $part );
			if ( '' !== $part ) {
				$lines[] = mankai_package_line_label( rtrim( $part, '.' ) );
			}
		}
		return array_values( $lines );
	}

	$stripped = rtrim( $text, '.' );
	if ( substr_count( $stripped, ' and ' ) >= 1 ) {
		$parts     = preg_split( '/\s+and\s+/', $stripped );
		$and_lines = array();
		foreach ( (array) $parts as $part ) {
			$part = trim( (string) $part );
			if ( '' !== $part ) {
				$and_lines[] = mankai_package_line_label( $part );
			}
		}
		if ( count( $and_lines ) > 1 && substr_count( $stripped, ',' ) < 2 ) {
			return array_values( $and_lines );
		}
	}
	if ( substr_count( $stripped, ',' ) >= 2 ) {
		$parts = preg_split( '/,\s+(?:and\s+)?|\s+and\s+/', $stripped );
		$lines = array();
		foreach ( (array) $parts as $part ) {
			$part = trim( (string) $part );
			if ( '' !== $part ) {
				$lines[] = mankai_package_line_label( $part );
			}
		}
		if ( count( $lines ) > 1 ) {
			return array_values( $lines );
		}
	}

	$parts = preg_split( '/\.\s+/', $text );
	$lines = array();
	if ( is_array( $parts ) ) {
		foreach ( $parts as $part ) {
			$part = trim( (string) $part );
			if ( '' !== $part ) {
				$lines[] = mankai_package_line_label( rtrim( $part, '.' ) );
			}
		}
	}
	if ( count( $lines ) <= 1 && strlen( $text ) > 100 ) {
		return array( $text );
	}
	return array_values( $lines );
}

/**
 * Normalise a list value that may arrive as an authored textarea or as lines.
 *
 * @param mixed $value Textarea string or array of lines.
 * @return array<int,string>
 */
function mankai_package_lines_normalize( $value ) {
	if ( is_array( $value ) ) {
		$out = array();
		foreach ( $value as $line ) {
			if ( ! is_scalar( $line ) ) {
				continue;
			}
			$line = trim( (string) $line );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}
		return array_values( $out );
	}
	return mankai_package_text_lines( $value );
}

/**
 * Included deliverable lines for a session type.
 *
 * @param array<string,mixed>|null $st Session type.
 * @return array<int,string>
 */
function mankai_session_type_inclusion_lines( $st ) {
	if ( ! is_array( $st ) ) {
		return array();
	}
	return mankai_package_text_lines( $st['deliverables_included'] ?? '' );
}

/**
 * Optional add-on lines for a package card: the studio's own add_ons text, one line each. The add-on
 * lists the structured catalog first (filter `mankai_portal_session_type_addon_lines`).
 *
 * @param array<string,mixed>|null $st Session type.
 * @return array<int,string>
 */
function mankai_session_type_addon_lines( $st ) {
	$lines = apply_filters( 'mankai_portal_session_type_addon_lines', is_array( $st ) ? mankai_package_text_lines( $st['add_ons'] ?? '' ) : array(), $st );
	return is_array( $lines ) ? $lines : array();
}

/**
 * Format a session type's own `base_price` for display.
 *
 * Routed through the booking app's money label so a card, the wizard's session
 * summary and a copied booking link all say "$2,500" rather than one of them
 * saying "$2500": that helper is the only thing that knows the site currency,
 * its symbol and its decimal count. Falls back to the authored-string formatter
 * when the booking module is not loaded (the offering renderer can print a card
 * with nothing else of Mankai in the request).
 *
 * @param mixed $amount Raw base_price (decimal string or number).
 * @return string Empty for a non-positive or missing price.
 */
function mankai_session_type_price_label( $amount ) {
	if ( function_exists( 'mankai_fb_booking_picker_price_label' ) ) {
		return (string) mankai_fb_booking_picker_price_label( $amount );
	}
	return mankai_package_format_price( $amount );
}

/**
 * Format an AUTHORED package price for display.
 *
 * An offering row may carry a price the studio typed ("from $400", "POA"), so
 * this only normalises what it is given; it never re-derives a currency.
 *
 * @param mixed $price Raw price.
 * @return string
 */
function mankai_package_format_price( $price ) {
	$price = is_scalar( $price ) ? trim( (string) $price ) : '';
	if ( '' === $price ) {
		return '';
	}
	if ( function_exists( 'mankai_website_session_format_price_from' ) ) {
		$price = (string) mankai_website_session_format_price_from( $price );
	}
	return is_string( $price ) ? (string) preg_replace( '/\.00$/', '', $price ) : '';
}

/**
 * Check or plus icon for package lists.
 *
 * @param string $kind check|plus.
 * @return string
 */
function mankai_package_list_icon( $kind ) {
	if ( 'plus' === $kind ) {
		return '<svg class="mk-package-card__icon mk-package-card__icon--plus" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>';
	}
	return '<svg class="mk-package-card__icon mk-package-card__icon--check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>';
}

/**
 * Keys that may identify the same session type.
 *
 * @param string $key Session type key.
 * @return array<int,string>
 */
function mankai_session_type_key_aliases( $key ) {
	$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $key ) : (string) $key;
	$out = array( $key );
	$map = array(
		'portrait'         => 'portrait_session',
		'portrait-session' => 'portrait_session',
		'portrait_session' => 'portrait',
	);
	if ( isset( $map[ $key ] ) ) {
		$out[] = $map[ $key ];
	}
	return array_values( array_unique( array_filter( $out ) ) );
}

/**
 * Human label for a session-type key. Never returns a raw lowercase slug.
 *
 * @param string $key Session type key.
 * @return string
 */
function mankai_session_type_human_label( $key ) {
	$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $key ) : strtolower( (string) preg_replace( '/[^a-z0-9_\-]/', '', (string) $key ) );
	if ( '' === $key ) {
		return '';
	}

	if ( function_exists( 'mankai_website_get_portal_session_types' ) ) {
		$aliases = mankai_session_type_key_aliases( $key );
		foreach ( mankai_website_get_portal_session_types() as $st ) {
			if ( ! is_array( $st ) ) {
				continue;
			}
			$k = function_exists( 'sanitize_key' ) ? sanitize_key( $st['key'] ?? '' ) : (string) ( $st['key'] ?? '' );
			if ( '' === $k || ! in_array( $k, $aliases, true ) ) {
				continue;
			}
			$label = trim( (string) ( $st['label'] ?? '' ) );
			if ( '' !== $label ) {
				return $label;
			}
		}
	}

	if ( function_exists( 'get_term_by' ) ) {
		$term = get_term_by( 'slug', $key, 'mankai_session_type' );
		if ( is_object( $term ) && ! empty( $term->name ) ) {
			return (string) $term->name;
		}
	}

	$map = array(
		'portrait'         => __( 'Portrait', 'mankai-crm' ),
		'portrait_session' => __( 'Portrait Session', 'mankai-crm' ),
		'portrait-session' => __( 'Portrait Session', 'mankai-crm' ),
		'wedding'          => __( 'Wedding', 'mankai-crm' ),
		'headshot'         => __( 'Headshot', 'mankai-crm' ),
		'family'           => __( 'Family', 'mankai-crm' ),
		'newborn'          => __( 'Newborn', 'mankai-crm' ),
		'maternity'        => __( 'Maternity', 'mankai-crm' ),
		'milestone'        => __( 'Milestone', 'mankai-crm' ),
		'senior'           => __( 'Senior', 'mankai-crm' ),
		'branding'         => __( 'Branding', 'mankai-crm' ),
	);
	if ( isset( $map[ $key ] ) ) {
		return $map[ $key ];
	}

	$human = str_replace( array( '-', '_' ), ' ', $key );
	if ( function_exists( 'mb_convert_case' ) ) {
		return mb_convert_case( $human, MB_CASE_TITLE, 'UTF-8' );
	}
	return ucwords( $human );
}

/**
 * Wizard URL for one session type. Empty when the type has no key.
 *
 * The `?form=<key>` shape is the canonical booking link (D13); the offering
 * single passes its own `?type=` alias through $overrides.
 *
 * @param string $key Session type key.
 * @return string
 */
function mankai_session_type_booking_url( $key ) {
	$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $key ) : (string) $key;
	if ( '' === $key || ! function_exists( 'mankai_fb_get_booking_url' ) ) {
		return '';
	}
	return (string) mankai_fb_get_booking_url( $key );
}

/**
 * "See portfolio" link for one session type row.
 *
 * D15 (§2.4): a chosen `portfolio_post_id` wins, but only while the portfolio
 * post type is exposed to a page builder — otherwise its permalink 301s back to
 * the booking page and the card would carry a link that bounces. Order is
 * post ID → stored `portfolio_url` → nothing.
 *
 * @param array<string,mixed> $st Session type row.
 * @return string URL or ''.
 */
function mankai_session_type_card_portfolio_url( array $st ) {
	$fallback = trim( (string) ( $st['portfolio_url'] ?? '' ) );

	$post_id = function_exists( 'absint' ) ? absint( $st['portfolio_post_id'] ?? 0 ) : abs( (int) ( $st['portfolio_post_id'] ?? 0 ) );
	if ( $post_id < 1 ) {
		return $fallback;
	}
	if ( ! function_exists( 'mankai_website_builder_exposure_enabled' ) || ! mankai_website_builder_exposure_enabled() ) {
		return $fallback;
	}
	if ( ! function_exists( 'get_post_type' ) || 'mankai_portfolio' !== get_post_type( $post_id ) ) {
		return $fallback;
	}
	if ( ! function_exists( 'get_post_status' ) || 'publish' !== get_post_status( $post_id ) ) {
		return $fallback;
	}
	if ( ! function_exists( 'get_permalink' ) ) {
		return $fallback;
	}
	$link = trim( (string) get_permalink( $post_id ) );
	return ( '' !== $link ) ? $link : $fallback;
}

/**
 * One package card's data, keyed by session type.
 *
 * Inactive types are the caller's problem: this never filters, so a preview
 * screen can print a type the public list hides.
 *
 * @param array<string,mixed> $st        Session type row.
 * @param array<string,mixed> $overrides Values that replace the derived ones.
 * @return array<string,mixed>
 */
function mankai_session_type_package_card_data( array $st, array $overrides = array() ) {
	$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) ( $st['key'] ?? '' ) ) : (string) ( $st['key'] ?? '' );

	$desc = trim( (string) ( $st['tagline'] ?? '' ) );
	if ( '' === $desc ) {
		$desc = trim( (string) ( $st['description'] ?? '' ) );
	}
	if ( '' === $desc ) {
		$desc = trim( (string) ( $st['blurb'] ?? '' ) );
	}

	$addons = mankai_session_type_addon_lines( $st );

	$image_id = function_exists( 'absint' ) ? absint( $st['featured_image'] ?? 0 ) : abs( (int) ( $st['featured_image'] ?? 0 ) );

	$card = array(
		'key'           => $key,
		'name'          => trim( (string) ( $st['label'] ?? '' ) ),
		'price'         => isset( $st['base_price'] ) ? (string) $st['base_price'] : '',
		'desc'          => $desc,
		'included'      => mankai_session_type_inclusion_lines( $st ),
		'addons'        => $addons,
		'image_id'      => $image_id,
		'url'           => mankai_session_type_booking_url( $key ),
		'portfolio_url' => mankai_session_type_card_portfolio_url( $st ),
		'highlight'     => ! empty( $st['highlight'] ),
	);

	// Price is the one field whose formatting depends on where the value came
	// from: a stored base_price is an amount in the site currency, an authored
	// override is a string the studio typed.
	$price_authored = array_key_exists( 'price', $overrides );

	foreach ( $overrides as $field => $value ) {
		$card[ $field ] = $value;
	}

	// Normalise after the merge so an authored override goes through exactly the
	// same humanising and line splitting as a derived value.
	$name = trim( (string) $card['name'] );
	if ( '' === $name || $name === $key || strtolower( $key ) === $name ) {
		$name = mankai_session_type_human_label( $key );
	}
	$card['name'] = $name;

	$card['price'] = $price_authored
		? mankai_package_format_price( $card['price'] )
		: mankai_session_type_price_label( $card['price'] );

	$card['desc'] = trim( (string) $card['desc'] );
	if ( '' !== $card['desc'] && function_exists( 'wp_strip_all_tags' ) ) {
		$card['desc'] = trim( (string) wp_strip_all_tags( $card['desc'] ) );
	}

	$card['included']      = mankai_package_lines_normalize( $card['included'] );
	$card['addons']        = mankai_package_lines_normalize( $card['addons'] );
	$card['image_id']      = function_exists( 'absint' ) ? absint( $card['image_id'] ) : abs( (int) $card['image_id'] );
	$card['url']           = trim( (string) $card['url'] );
	$card['portfolio_url'] = trim( (string) $card['portfolio_url'] );
	$card['highlight']     = ! empty( $card['highlight'] );

	return $card;
}

/**
 * Cards for a hand-picked list of session-type keys, in the order given.
 *
 * The one place a caller with keys but no rows turns them into cards: the
 * Elementor Packages widget and `mankai_website_offering_package_cards()` both come
 * through here, so the booking link keeps its single source (`?form=<key>`,
 * D13) and an unknown key produces no card rather than a nameless, priceless
 * one. Duplicate keys collapse to the first mention.
 *
 * @param array<int,string>   $keys       Session type keys.
 * @param array<string,mixed> $highlights Keyed by session type key; truthy marks the card.
 * @return array<int,array<string,mixed>>
 */
function mankai_session_type_cards_for_keys( array $keys, array $highlights = array() ) {
	$rows = function_exists( 'mankai_portal_get_session_types_list' ) ? mankai_portal_get_session_types_list() : array();
	if ( ! is_array( $rows ) || ! $rows ) {
		return array();
	}

	$by_key = array();
	foreach ( $rows as $st ) {
		if ( ! is_array( $st ) ) {
			continue;
		}
		// Archived types produce no card: this builds public package cards from
		// hand-picked keys, and a retired offering must simply disappear from
		// them (features/session-types/archive.php).
		if ( ! empty( $st['archived'] ) ) {
			continue;
		}
		$row_key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) ( $st['key'] ?? '' ) ) : (string) ( $st['key'] ?? '' );
		if ( '' === $row_key || isset( $by_key[ $row_key ] ) ) {
			continue;
		}
		$by_key[ $row_key ] = $st;
	}

	$cards = array();
	$seen  = array();
	foreach ( $keys as $key ) {
		$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $key ) : (string) $key;
		if ( '' === $key || isset( $seen[ $key ] ) || ! isset( $by_key[ $key ] ) ) {
			continue;
		}
		$seen[ $key ] = true;

		$overrides = array();
		if ( array_key_exists( $key, $highlights ) ) {
			$overrides['highlight'] = ! empty( $highlights[ $key ] );
		}
		$cards[] = mankai_session_type_package_card_data( $by_key[ $key ], $overrides );
	}

	return $cards;
}

/**
 * Card action link. Empty URL prints nothing, never a dead button.
 *
 * No `mk-btn` classes: this is a quiet text link, and carrying the button
 * classes would drag the site's button kit (pill fills, shadows) onto it and
 * leave the card sheet fighting them.
 *
 * @param array<string,mixed> $card  Card row.
 * @param string              $label Link label.
 * @param string              $class Class list.
 * @return string
 */
function mankai_package_card_action_html( $card, $label, $class = 'mk-session-plan__cta mk-package-card__cta' ) {
	$card = is_array( $card ) ? $card : array();
	$url  = isset( $card['url'] ) ? (string) $card['url'] : '';
	if ( '' === $url ) {
		return '';
	}
	return '<a class="' . mankai_package_esc_attr( $class ) . '" href="' . mankai_package_esc_url( $url ) . '">' . mankai_package_esc_html( $label ) . '</a>';
}

/**
 * Card photograph, 4:3 and flush to the card's top edges.
 *
 * Uses the widget kit's image helper when it happens to be loaded so
 * offering pages keep byte-identical markup; falls back to core otherwise.
 *
 * A card is never wider than 420px, so its choices stop at the 1024px copy:
 * enough for a phone that draws three pixels per point, where the 1536px copy
 * it picked before weighed twice as much for nothing it could show.
 *
 * @param int    $image_id Attachment ID.
 * @param string $alt      Alt text.
 * @return string
 */
function mankai_package_card_media_html( $image_id, $alt ) {
	$image_id = function_exists( 'absint' ) ? absint( $image_id ) : abs( (int) $image_id );
	if ( $image_id < 1 ) {
		return '';
	}
	$sizes = '(max-width: 700px) 92vw, (max-width: 1100px) 46vw, 420px';
	$class = 'mk-session-plan__media-img mk-package-card__media-img';
	$html  = '';
	$cap   = static function () {
		return 1024;
	};
	if ( function_exists( 'add_filter' ) ) {
		add_filter( 'max_srcset_image_width', $cap, 99 );
	}
	if ( function_exists( 'mankai_website_view_sized_image' ) ) {
		$html = (string) mankai_website_view_sized_image(
			$image_id,
			'medium_large',
			array(
				'alt'   => (string) $alt,
				'class' => $class,
			),
			$sizes
		);
	} elseif ( function_exists( 'wp_get_attachment_image' ) ) {
		$html = (string) wp_get_attachment_image(
			$image_id,
			'medium_large',
			false,
			array(
				'alt'   => (string) $alt,
				'class' => $class,
				'sizes' => $sizes,
			)
		);
	}
	if ( function_exists( 'remove_filter' ) ) {
		remove_filter( 'max_srcset_image_width', $cap, 99 );
	}
	if ( '' === trim( $html ) ) {
		return '';
	}
	if ( function_exists( 'mankai_website_lightbox_wrap' ) ) {
		$html = (string) mankai_website_lightbox_wrap( $html, $image_id, (string) $alt );
	}
	return '<div class="mk-session-plan__media mk-package-card__media">' . $html . '</div>';
}

/**
 * Stand-in for a card with no photograph: the same 4:3 block, a solid sunken
 * fill and the name's initial, so a row of cards keeps an even top edge instead
 * of one card starting its text 200px higher than its neighbours.
 *
 * @param string $name Card name.
 * @return string
 */
function mankai_package_card_tile_html( $name ) {
	$name    = trim( (string) $name );
	$initial = '';
	if ( '' !== $name ) {
		$initial = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 1 ) : substr( $name, 0, 1 );
		$initial = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $initial, 'UTF-8' ) : strtoupper( $initial );
	}

	return '<div class="mk-session-plan__media mk-package-card__media mk-package-card__media--tile" aria-hidden="true">'
		. '<span class="mk-package-card__monogram">' . mankai_package_esc_html( $initial ) . '</span>'
		. '</div>';
}

/**
 * One package card. Returns markup; never echoes.
 *
 * @param array<string,mixed> $card Card row from mankai_session_type_package_card_data().
 * @param array<string,mixed> $args label, show_portfolio, heading_level.
 * @return string
 */
function mankai_render_package_card( array $card, array $args = array() ) {
	$label          = isset( $args['label'] ) && '' !== trim( (string) $args['label'] )
		? (string) $args['label']
		: __( 'Book now', 'mankai-crm' );
	$show_portfolio = ! array_key_exists( 'show_portfolio', $args ) || ! empty( $args['show_portfolio'] );
	$heading        = isset( $args['heading_level'] ) ? strtolower( (string) $args['heading_level'] ) : 'h3';
	if ( ! in_array( $heading, array( 'h2', 'h3', 'h4', 'h5', 'p' ), true ) ) {
		$heading = 'h3';
	}

	$name      = isset( $card['name'] ) ? (string) $card['name'] : '';
	$price     = isset( $card['price'] ) ? (string) $card['price'] : '';
	$desc      = isset( $card['desc'] ) ? (string) $card['desc'] : '';
	$included  = isset( $card['included'] ) && is_array( $card['included'] ) ? $card['included'] : array();
	$addons    = isset( $card['addons'] ) && is_array( $card['addons'] ) ? $card['addons'] : array();
	$image_id  = isset( $card['image_id'] ) ? (int) $card['image_id'] : 0;
	$highlight = ! empty( $card['highlight'] );

	$media = mankai_package_card_media_html( $image_id, $name );
	if ( '' === $media ) {
		$media = mankai_package_card_tile_html( $name );
	}

	$class = 'mk-session-plan mk-package-card';
	if ( $highlight ) {
		$class .= ' mk-session-plan--featured mk-package-card--highlight';
	}
	if ( $image_id > 0 ) {
		$class .= ' mk-session-plan--has-media mk-package-card--has-media';
	}

	$out  = '<article class="' . mankai_package_esc_attr( $class ) . '">';
	$out .= $media;
	if ( $highlight ) {
		$out .= '<span class="mk-session-plan__badge mk-package-card__highlight">' . mankai_package_esc_html( __( 'Most popular', 'mankai-crm' ) ) . '</span>';
	}
	$out .= '<div class="mk-package-card__body">';
	$out .= '<div class="mk-session-plan__top mk-package-card__top">';
	if ( '' !== $name ) {
		$out .= '<' . $heading . ' class="mk-session-plan__name mk-package-card__name">' . mankai_package_esc_html( $name ) . '</' . $heading . '>';
	}
	if ( '' !== $price ) {
		$out .= '<p class="mk-session-plan__price mk-package-card__price">' . mankai_package_esc_html( $price ) . '</p>';
	}
	$out .= '</div>';
	if ( '' !== $desc ) {
		$out .= '<p class="mk-session-plan__desc mk-package-card__desc">' . mankai_package_esc_html( $desc ) . '</p>';
	}
	if ( $included ) {
		$out .= '<div class="mk-session-plan__features mk-package-card__features">';
		$out .= '<p class="mk-session-plan__features-label mk-package-card__features-label mk-package-card__list-label">' . mankai_package_esc_html( __( 'Included', 'mankai-crm' ) ) . '</p>';
		$out .= '<ul class="mk-session-plan__list mk-package-card__list mk-package-card__inclusions">';
		foreach ( $included as $item ) {
			$out .= '<li class="mk-package-card__inclusion">' . mankai_package_list_icon( 'check' ) . '<span>' . mankai_package_esc_html( (string) $item ) . '</span></li>';
		}
		$out .= '</ul></div>';
	}
	if ( $addons ) {
		$out .= '<div class="mk-session-plan__features mk-session-plan__features--optional mk-package-card__features mk-package-card__features--optional">';
		$out .= '<p class="mk-session-plan__features-label mk-package-card__features-label mk-package-card__list-label">' . mankai_package_esc_html( __( 'Optional add-ons', 'mankai-crm' ) ) . '</p>';
		$out .= '<ul class="mk-session-plan__list mk-package-card__list mk-package-card__inclusions">';
		foreach ( $addons as $item ) {
			$out .= '<li class="mk-package-card__inclusion">' . mankai_package_list_icon( 'plus' ) . '<span>' . mankai_package_esc_html( (string) $item ) . '</span></li>';
		}
		$out .= '</ul></div>';
	}

	/*
	 * One row, never a stack: the booking link sits at the left and the optional
	 * portfolio link at the right, both quiet text links. The arrows are drawn in
	 * CSS so the labels stay translatable and greppable.
	 */
	$action         = mankai_package_card_action_html( $card, $label );
	$portfolio      = isset( $card['portfolio_url'] ) ? trim( (string) $card['portfolio_url'] ) : '';
	$portfolio_html = ( $show_portfolio && '' !== $portfolio )
		? '<a class="mk-package-card__portfolio" href="' . mankai_package_esc_url( $portfolio ) . '">' . mankai_package_esc_html( __( 'See portfolio', 'mankai-crm' ) ) . '</a>'
		: '';

	if ( '' !== $action || '' !== $portfolio_html ) {
		$out .= '<div class="mk-package-card__actions">' . $action . $portfolio_html . '</div>';
	}

	$out .= '</div></article>';
	return $out;
}

/**
 * Enqueue the card stylesheet if the front end is still printing styles.
 *
 * Registered on init, so a late render (a shortcode, a route that prints after
 * wp_head) still lands the sheet in the footer.
 *
 * @return void
 */
function mankai_package_cards_enqueue_style() {
	if ( function_exists( 'wp_style_is' ) && ! wp_style_is( 'mankai-package-cards', 'registered' ) ) {
		mankai_package_cards_register_style();
	}
	if ( function_exists( 'wp_enqueue_style' ) ) {
		wp_enqueue_style( 'mankai-package-cards' );
	}
}

/**
 * Register the card stylesheet handle.
 *
 * @return void
 */
function mankai_package_cards_register_style() {
	if ( ! function_exists( 'wp_register_style' ) ) {
		return;
	}
	if ( function_exists( 'wp_style_is' ) && wp_style_is( 'mankai-package-cards', 'registered' ) ) {
		return;
	}
	$rel  = 'assets/css/mk-package-cards.css';
	$dir  = defined( 'MANKAI_PORTAL_DIR' ) ? (string) MANKAI_PORTAL_DIR : dirname( __DIR__, 3 ) . '/';
	$url  = defined( 'MANKAI_PORTAL_URL' ) ? (string) MANKAI_PORTAL_URL : '';
	$path = rtrim( str_replace( '\\', '/', $dir ), '/' ) . '/' . $rel;
	if ( '' === $url || ! file_exists( $path ) ) {
		return;
	}
	$ver = function_exists( 'mankai_portal_get_asset_version' )
		? mankai_portal_get_asset_version( $rel, defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '' )
		: (string) filemtime( $path );
	wp_register_style( 'mankai-package-cards', rtrim( $url, '/' ) . '/' . $rel, array(), $ver );
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'init', 'mankai_package_cards_register_style', 5 );
}

/**
 * A grid of package cards. Returns markup; never echoes.
 *
 * @param array<int,array<string,mixed>> $cards Card rows.
 * @param array<string,mixed>            $args  label, show_portfolio, heading_level.
 * @return string
 */
function mankai_render_package_cards( array $cards, array $args = array() ) {
	$cards = array_values(
		array_filter(
			$cards,
			static function ( $card ) {
				return is_array( $card );
			}
		)
	);
	if ( ! $cards ) {
		return '';
	}
	if ( function_exists( 'wp_enqueue_style' ) ) {
		mankai_package_cards_enqueue_style();
	}

	$n    = mankai_package_esc_attr( (string) count( $cards ) );
	$out  = '<div class="mk-session-plans mk-session-plans--count-' . $n;
	$out .= ' mk-offering-packages mk-offering-packages--stacked-cards mk-offering-packages--count-' . $n;
	$out .= ' mk-packages__grid mk-packages__grid--count-' . $n . '" data-lightbox-group>';
	foreach ( $cards as $card ) {
		$out .= mankai_render_package_card( $card, $args );
	}
	$out .= '</div>';
	return $out;
}
