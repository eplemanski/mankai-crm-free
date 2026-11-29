<?php
/**
 * Shared website renderer helpers. Framework-neutral. Never echo.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HTML-escape a string.
 *
 * @param mixed $text Text.
 * @return string
 */
function mankai_website_render_esc_html( $text ) {
	$text = (string) $text;
	if ( function_exists( 'esc_html' ) ) {
		return (string) esc_html( $text );
	}
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}

/**
 * Attribute-escape a string.
 *
 * @param mixed $text Text.
 * @return string
 */
function mankai_website_render_esc_attr( $text ) {
	$text = (string) $text;
	if ( function_exists( 'esc_attr' ) ) {
		return (string) esc_attr( $text );
	}
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}

/**
 * URL-escape a string.
 *
 * @param mixed $url URL.
 * @return string
 */
function mankai_website_render_esc_url( $url ) {
	$url = (string) $url;
	if ( function_exists( 'esc_url' ) ) {
		return (string) esc_url( $url );
	}
	return htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' );
}

/**
 * Class that hosts the `--mk-*` tokens: a widget dropped onto any page carries
 * its own token scope.
 *
 * @return string
 */
function mankai_website_scope_class() {
	return 'mk-scope';
}


/**
 * Button and edge kit classes that travel with `.mk-scope`.
 *
 * @return array<int,string>
 */
function mankai_website_scope_kit_classes() {
	$btn  = 'pill-solid';
	$edge = 'rising-curve';
	if ( function_exists( 'mankai_website_design_get_kit' ) ) {
		$kit = mankai_website_design_get_kit();
		if ( isset( $kit['buttons'] ) && '' !== (string) $kit['buttons'] ) {
			$btn = (string) $kit['buttons'];
		}
		if ( isset( $kit['edges'] ) && '' !== (string) $kit['edges'] ) {
			$edge = (string) $kit['edges'];
		}
	}
	if ( function_exists( 'sanitize_html_class' ) ) {
		$btn  = sanitize_html_class( $btn );
		$edge = sanitize_html_class( $edge );
	}
	$classes = array();
	if ( '' !== $btn ) {
		$classes[] = 'mk-buttons--' . $btn;
	}
	if ( '' !== $edge ) {
		$classes[] = 'mk-edges--' . $edge;
	}
	return $classes;
}


/**
 * Space-separated `.mk-scope` class list including the kit's button and edge classes.
 *
 * @return string
 */
function mankai_website_scope_class_list() {
	$classes = array( mankai_website_scope_class() );
	foreach ( mankai_website_scope_kit_classes() as $class ) {
		if ( '' !== $class ) {
			$classes[] = $class;
		}
	}
	return implode( ' ', array_unique( $classes ) );
}


/**
 * Title-sanitize a slug.
 *
 * @param mixed $title Title.
 * @return string
 */
function mankai_website_render_sanitize_title( $title ) {
	$title = (string) $title;
	if ( function_exists( 'sanitize_title' ) ) {
		return (string) sanitize_title( $title );
	}
	$title = strtolower( $title );
	return (string) preg_replace( '/[^a-z0-9_\-]/', '', str_replace( ' ', '-', $title ) );
}

/**
 * Bool from Gutenberg, widget toggles, or loose scalars.
 *
 * @param mixed $value   Raw value.
 * @param bool  $default Default when the value is empty/unknown.
 * @return bool
 */
function mankai_website_render_bool( $value, $default = false ) {
	if ( is_bool( $value ) ) {
		return $value;
	}
	if ( null === $value ) {
		return (bool) $default;
	}
	if ( is_int( $value ) || is_float( $value ) ) {
		return (int) $value > 0;
	}
	if ( is_string( $value ) ) {
		$v = strtolower( trim( $value ) );
		if ( in_array( $v, array( 'yes', '1', 'true', 'on' ), true ) ) {
			return true;
		}
		if ( in_array( $v, array( 'no', '0', 'false', 'off', '' ), true ) ) {
			return false;
		}
	}
	return (bool) $default;
}

/**
 * Clamp a catalog count to 1–24 (default 6).
 *
 * @param mixed $count   Requested count.
 * @param int   $default Default when empty/invalid.
 * @return int
 */
function mankai_website_render_clamp_count( $count, $default = 6 ) {
	if ( function_exists( 'mankai_website_public_clamp_count' ) ) {
		return (int) mankai_website_public_clamp_count( $count );
	}
	if ( is_numeric( $count ) && (int) $count < 1 ) {
		return (int) $default;
	}
	$n = function_exists( 'absint' ) ? absint( $count ) : abs( (int) $count );
	if ( $n < 1 ) {
		$n = (int) $default;
	}
	if ( $n > 24 ) {
		$n = 24;
	}
	return $n;
}

/**
 * Clamp a column count.
 *
 * @param mixed $columns Requested columns.
 * @param int   $default Default.
 * @param int   $min     Minimum.
 * @param int   $max     Maximum.
 * @return int
 */
function mankai_website_render_clamp_columns( $columns, $default = 3, $min = 1, $max = 4 ) {
	$default = (int) $default;
	$min     = (int) $min;
	$max     = (int) $max;
	if ( $min < 1 ) {
		$min = 1;
	}
	if ( $max < $min ) {
		$max = $min;
	}
	$n = function_exists( 'absint' ) ? absint( $columns ) : abs( (int) $columns );
	if ( $n < 1 ) {
		$n = $default;
	} elseif ( $n > $max ) {
		$n = $max;
	} elseif ( $n < $min ) {
		$n = $min;
	}
	return $n;
}

/**
 * Desktop / tablet / mobile column counts.
 *
 * @param array<string,mixed> $args    Renderer args.
 * @param int                 $default Desktop default.
 * @param int                 $max     Maximum columns.
 * @return array{0:int,1:int,2:int}
 */
function mankai_website_render_grid_dims( $args, $default = 3, $max = 4 ) {
	$args    = is_array( $args ) ? $args : array();
	$desktop = mankai_website_render_clamp_columns( $args['columns'] ?? $default, $default, 1, $max );
	$tablet  = isset( $args['columns_tablet'] ) ? mankai_website_render_clamp_columns( $args['columns_tablet'], 0, 1, $max ) : 0;
	$mobile  = isset( $args['columns_mobile'] ) ? mankai_website_render_clamp_columns( $args['columns_mobile'], 0, 1, $max ) : 0;
	if ( $tablet < 1 ) {
		$tablet = ( 1 === $desktop ) ? 1 : min( 2, $desktop );
	}
	if ( $mobile < 1 ) {
		$mobile = 1;
	}
	return array( $desktop, $tablet, $mobile );
}

/**
 * Inline CSS variables for the 3 / 2 / 1 grid.
 *
 * @param int $desktop Desktop columns.
 * @param int $tablet  Tablet columns.
 * @param int $mobile  Mobile columns.
 * @return string
 */
function mankai_website_render_grid_style( $desktop, $tablet, $mobile ) {
	$desktop = abs( (int) $desktop );
	$tablet  = abs( (int) $tablet );
	$mobile  = abs( (int) $mobile );
	return '--mk-cols:' . $desktop . ';--mk-cols-tab:' . $tablet . ';--mk-cols-mob:' . $mobile;
}

/**
 * Collect posts from a catalog query object.
 *
 * @param mixed $query Query.
 * @return array<int,mixed>
 */
function mankai_website_render_collect_posts( $query ) {
	if ( ! is_object( $query ) ) {
		return array();
	}
	$posts = ( isset( $query->posts ) && is_array( $query->posts ) ) ? $query->posts : array();
	if ( ! $posts && method_exists( $query, 'have_posts' ) && $query->have_posts() ) {
		while ( $query->have_posts() ) {
			$query->the_post();
			if ( function_exists( 'get_post' ) ) {
				$posts[] = get_post();
			}
		}
		if ( function_exists( 'wp_reset_postdata' ) ) {
			wp_reset_postdata();
		}
	}
	return is_array( $posts ) ? $posts : array();
}

/**
 * Numeric post ID from a post object or scalar.
 *
 * @param mixed $post Post.
 * @return int
 */
function mankai_website_render_post_id( $post ) {
	if ( is_object( $post ) && isset( $post->ID ) ) {
		return function_exists( 'absint' ) ? absint( $post->ID ) : abs( (int) $post->ID );
	}
	return function_exists( 'absint' ) ? absint( $post ) : abs( (int) $post );
}


/**
 * Styled empty state. Always uses .mk-empty.
 *
 * @param string $title Title sentence.
 * @param string $lede  Optional lede.
 * @return string
 */
function mankai_website_render_empty( $title, $lede = '' ) {
	$title = is_string( $title ) ? trim( $title ) : '';
	$lede  = is_string( $lede ) ? trim( $lede ) : '';
	if ( '' === $title && '' === $lede ) {
		$title = __( 'Nothing to show yet.', 'mankai-crm' );
	}
	$html = '<div class="mk-empty">';
	if ( '' !== $title ) {
		$html .= '<p class="mk-empty__title mk-index-empty">' . mankai_website_render_esc_html( $title ) . '</p>';
	}
	if ( '' !== $lede ) {
		$html .= '<p class="mk-empty__lede">' . mankai_website_render_esc_html( $lede ) . '</p>';
	}
	$html .= '</div>';
	return $html;
}

/**
 * Optional section header.
 *
 * @param string $eyebrow Eyebrow.
 * @param string $title   h2 title.
 * @param string $lede    Lede.
 * @param bool   $center  Centered variant.
 * @return string
 */
function mankai_website_render_sechead( $eyebrow, $title, $lede, $center = false ) {
	$eyebrow = is_string( $eyebrow ) ? trim( $eyebrow ) : '';
	$title   = is_string( $title ) ? trim( $title ) : '';
	$lede    = is_string( $lede ) ? trim( $lede ) : '';
	if ( '' === $eyebrow && '' === $title && '' === $lede ) {
		return '';
	}
	$html = '<div class="mk-sechead' . ( $center ? ' mk-sechead--center' : '' ) . '">';
	if ( '' !== $eyebrow ) {
		$html .= '<p class="mk-sechead__eyebrow">' . mankai_website_render_esc_html( $eyebrow ) . '</p>';
	}
	if ( '' !== $title ) {
		$html .= '<h2 class="mk-sechead__title">' . mankai_website_render_esc_html( $title ) . '</h2>';
	}
	if ( '' !== $lede ) {
		$html .= '<p class="mk-sechead__lede">' . mankai_website_render_esc_html( $lede ) . '</p>';
	}
	$html .= '</div>';
	return $html;
}

/**
 * Slider prev/next buttons and the dots host. JS in website/nav.js fills the dots.
 *
 * @return array{prev:string,next:string,dots:string}
 */
function mankai_website_render_slider_parts() {
	$prev  = '<button type="button" class="mk-slider__btn mk-slider__btn--prev" aria-label="' . esc_attr__( 'Previous', 'mankai-crm' ) . '">';
	$prev .= '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5L8 12l7 7"/></svg>';
	$prev .= '</button>';
	$next  = '<button type="button" class="mk-slider__btn mk-slider__btn--next" aria-label="' . esc_attr__( 'Next', 'mankai-crm' ) . '">';
	$next .= '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg>';
	$next .= '</button>';

	return array(
		'prev' => $prev,
		'next' => $next,
		'dots' => '<div class="mk-slider__dots"></div>',
	);
}

/**
 * Slider arrows + dots host. JS in website/nav.js fills the dots.
 *
 * @param string $mode stacked (default) or pager (prev, dots, next in one row).
 * @return string
 */
function mankai_website_render_slider_chrome( $mode = '' ) {
	$parts = mankai_website_render_slider_parts();
	$prev  = $parts['prev'];
	$next  = $parts['next'];
	$dots  = $parts['dots'];

	if ( 'pager' === $mode ) {
		$html  = '<div class="mk-slider__bar mk-slider__bar--pager">';
		$html .= $prev . $dots . $next;
		$html .= '</div>';
		return $html;
	}

	$html  = '<div class="mk-slider__bar">';
	$html .= '<div class="mk-slider__controls">';
	$html .= $prev . $next;
	$html .= '</div>';
	$html .= $dots;
	$html .= '</div>';
	return $html;
}

/**
 * Keep filter aria-pressed in sync with the existing is-active toggle.
 *
 * @return string
 */
function mankai_website_render_enhance_script() {
	ob_start(); // The handle prints once per request, so later calls return ''.
	/* translators: %d: slide number. */
	mankai_portal_print_script_file( 'mankai-website-enhance', 'assets/js/website/enhance.js', array( 'mankaiWebsiteEnhance' => array( 'goToSlide' => __( 'Go to slide %d', 'mankai-crm' ) ) ) );
	$html = ob_get_clean();
	return (string) $html;
}

/**
 * Filter toolbar markup.
 *
 * @param string $class      Filters class.
 * @param string $aria_label Toolbar label.
 * @param string $taxonomy   Taxonomy.
 * @param array  $args       Optional terms list and hide_singleton flag.
 * @return string
 */
function mankai_website_render_filter_bar( $class, $aria_label, $taxonomy = 'mankai_session_type', $args = array() ) {
	$args = is_array( $args ) ? $args : array();
	if ( isset( $args['terms'] ) && is_array( $args['terms'] ) ) {
		$terms = $args['terms'];
	} elseif ( function_exists( 'get_terms' ) ) {
		$terms = get_terms(
			array(
				'taxonomy'   => (string) $taxonomy,
				'hide_empty' => true,
			)
		);
	} else {
		return '';
	}
	if ( ( function_exists( 'is_wp_error' ) && is_wp_error( $terms ) ) || ! is_array( $terms ) || ! $terms ) {
		return '';
	}
	if ( ! empty( $args['hide_singleton'] ) && count( $terms ) <= 1 ) {
		return '';
	}
	$html  = '<div class="' . mankai_website_render_esc_attr( $class ) . '" role="toolbar" aria-label="' . mankai_website_render_esc_attr( $aria_label ) . '">';
	$html .= '<button type="button" class="' . mankai_website_render_esc_attr( $class ) . '__btn is-active" data-mk-filter="all" aria-pressed="true">';
	$html .= mankai_website_render_esc_html( _x( 'All', 'filter on the public site: every category', 'mankai-crm' ) );
	$html .= '</button>';
	foreach ( $terms as $term ) {
		if ( ! is_object( $term ) || empty( $term->slug ) ) {
			continue;
		}
		$html .= '<button type="button" class="' . mankai_website_render_esc_attr( $class ) . '__btn" data-mk-filter="' . mankai_website_render_esc_attr( (string) $term->slug ) . '" aria-pressed="false">';
		$html .= mankai_website_render_esc_html( (string) $term->name );
		$html .= '</button>';
	}
	$html .= '</div>';
	$html .= mankai_website_render_enhance_script();
	return $html;
}

/**
 * Type slugs for data-type filter attributes.
 *
 * @param int $post_id Offering or portfolio ID.
 * @return array<int,string>
 */
function mankai_website_offering_type_slugs( $post_id ) {
	$slugs = array();
	if ( ! function_exists( 'get_the_terms' ) ) {
		return $slugs;
	}
	$terms = get_the_terms( function_exists( 'absint' ) ? absint( $post_id ) : abs( (int) $post_id ), 'mankai_session_type' );
	if ( ( function_exists( 'is_wp_error' ) && is_wp_error( $terms ) ) || ! is_array( $terms ) ) {
		return $slugs;
	}
	foreach ( $terms as $term ) {
		if ( is_object( $term ) && isset( $term->slug ) && '' !== (string) $term->slug ) {
			$slugs[] = mankai_website_render_sanitize_title( (string) $term->slug );
		}
	}
	return $slugs;
}



/**
 * Studio identity array.
 *
 * @return array<string,mixed>
 */
function mankai_website_render_identity_data() {
	if ( function_exists( 'mankai_website_get_identity' ) ) {
		$got = mankai_website_get_identity();
		return is_array( $got ) ? $got : array();
	}
	if ( function_exists( 'get_option' ) ) {
		$got = get_option( 'mankai_canvas_identity', array() );
		return is_array( $got ) ? $got : array();
	}
	return array();
}


if ( ! function_exists( 'mankai_website_booking_session_types' ) ) {
	/**
	 * Portal Foundation session types for booking widgets.
	 *
	 * @return array<int,mixed>
	 */
	function mankai_website_booking_session_types() {
		if ( function_exists( 'mankai_website_get_portal_session_types' ) ) {
			$types = mankai_website_get_portal_session_types();
			return is_array( $types ) ? $types : array();
		}
		if ( function_exists( 'mankai_fb_session_types_for_form_settings' ) ) {
			$types = mankai_fb_session_types_for_form_settings();
			return is_array( $types ) ? $types : array();
		}
		return array();
	}
}


if ( ! function_exists( 'mankai_website_booking_page_url' ) ) {
	/**
	 * Public booking route. Plugin-owned, so the CRM slug is the only source.
	 *
	 * @return string
	 */
	function mankai_website_booking_page_url() {
		if ( function_exists( 'mankai_fb_get_booking_page_permalink' ) ) {
			$url = trim( (string) mankai_fb_get_booking_page_permalink() );
			if ( '' !== $url ) {
				return $url;
			}
		}
		return function_exists( 'home_url' ) ? (string) home_url( '/book/' ) : '/book/';
	}
}

if ( ! function_exists( 'mankai_website_current_offering_session_type_key' ) ) {
	/**
	 * First package session-type key on the queried offering, or empty.
	 *
	 * @return string
	 */
	function mankai_website_current_offering_session_type_key() {
		$post = null;
		if ( function_exists( 'get_queried_object' ) ) {
			$obj = get_queried_object();
			if ( is_object( $obj ) && isset( $obj->post_type ) && 'mankai_session' === (string) $obj->post_type ) {
				$post = $obj;
			}
		}
		if ( ! $post || ! isset( $post->ID ) || ! function_exists( 'mankai_website_session_get_st_package_rows' ) ) {
			return '';
		}
		foreach ( (array) mankai_website_session_get_st_package_rows( (int) $post->ID ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) ( $row['session_type_key'] ?? '' ) ) : (string) ( $row['session_type_key'] ?? '' );
			if ( '' !== $key ) {
				return $key;
			}
		}
		return '';
	}
}

if ( ! function_exists( 'mankai_website_view_package_book_url' ) ) {
	/**
	 * Booking form URL for a package. Never the Identity / Offerings CTA.
	 *
	 * Package tier keys and portal session-type keys are separate namespaces
	 * that look alike, so an unvalidated tier key produces a booking URL the
	 * form cannot resolve. Only a key the booking form can actually render is
	 * carried through; anything else falls back to the bare booking page,
	 * which offers the session chooser instead of a dead end.
	 *
	 * @param string $type_key Session type key.
	 * @return string
	 */
	function mankai_website_view_package_book_url( $type_key ) {
		$type_key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $type_key ) : strtolower( (string) $type_key );
		if ( '' === $type_key ) {
			$type_key = mankai_website_current_offering_session_type_key();
		}
		$base = mankai_website_booking_page_url();
		if ( '' === $type_key ) {
			return $base;
		}
		if ( function_exists( 'mankai_website_bookable_portal_session_type_key' ) ) {
			$bookable = mankai_website_bookable_portal_session_type_key( $type_key );
			if ( '' === $bookable && function_exists( 'mankai_website_current_offering_session_type_key' ) ) {
				$bookable = mankai_website_bookable_portal_session_type_key( mankai_website_current_offering_session_type_key() );
			}
			if ( '' === $bookable ) {
				return $base;
			}
			$type_key = $bookable;
		}
		if ( function_exists( 'add_query_arg' ) ) {
			return (string) add_query_arg( array( 'type' => $type_key ), $base );
		}
		$join = ( false !== strpos( $base, '?' ) ) ? '&' : '?';
		return $base . $join . 'type=' . rawurlencode( $type_key );
	}
}

if ( ! function_exists( 'mankai_website_view_book_label' ) ) {
	/**
	 * Identity CTA label for book buttons.
	 *
	 * @return string
	 */
	function mankai_website_view_book_label() {
		if ( function_exists( 'mankai_website_get_identity' ) ) {
			$got = mankai_website_get_identity();
			if ( is_array( $got ) && ! empty( $got['primary_cta_label'] ) ) {
				return (string) $got['primary_cta_label'];
			}
		} elseif ( function_exists( 'get_option' ) ) {
			$got = get_option( 'mankai_canvas_identity', array() );
			if ( is_array( $got ) && ! empty( $got['primary_cta_label'] ) ) {
				return (string) $got['primary_cta_label'];
			}
		}
		return function_exists( '__' ) ? (string) __( 'Book', 'mankai-crm' ) : 'Book';
	}
}


if ( ! function_exists( 'mankai_website_portal_session_type_key_aliases' ) ) {
	/**
	 * Keys that may identify the same portal session type.
	 *
	 * Package-tier marketing keys (afternoon-hour, growing-year) are a
	 * different namespace and are not aliases.
	 *
	 * @param string $key Candidate key.
	 * @return array<int,string>
	 */
	function mankai_website_portal_session_type_key_aliases( $key ) {
		if ( function_exists( 'mankai_website_session_type_key_aliases' ) ) {
			$got = mankai_website_session_type_key_aliases( $key );
			if ( is_array( $got ) ) {
				return array_values( array_filter( array_map( 'strval', $got ) ) );
			}
		}
		$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $key ) : strtolower( (string) $key );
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
}

if ( ! function_exists( 'mankai_website_portal_session_type_intake_form' ) ) {
	/**
	 * Intake form used to decide whether [booking_form] can render.
	 *
	 * Mirrors booking-form.php: mankai_fb_get_session_type_form() then non-empty steps.
	 *
	 * @param string $catalog_key Exact portal session-type key.
	 * @return array<string,mixed>|null
	 */
	function mankai_website_portal_session_type_intake_form( $catalog_key ) {
		$catalog_key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $catalog_key ) : strtolower( (string) $catalog_key );
		if ( '' === $catalog_key ) {
			return null;
		}
		if ( function_exists( 'mankai_fb_get_session_type_form' ) ) {
			$form = mankai_fb_get_session_type_form( $catalog_key );
			return is_array( $form ) ? $form : null;
		}
		return null;
	}
}

if ( ! function_exists( 'mankai_website_catalog_session_type_row_for_key' ) ) {
	/**
	 * Catalog row whose key matches $candidate or a known alias.
	 *
	 * @param string                $candidate     Proposed portal session-type key.
	 * @param array<int,mixed>|null $session_types Catalog rows.
	 * @return array<string,mixed>|null
	 */
	function mankai_website_catalog_session_type_row_for_key( $candidate, $session_types = null ) {
		$want = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $candidate ) : strtolower( (string) $candidate );
		if ( '' === $want ) {
			return null;
		}
		$aliases = mankai_website_portal_session_type_key_aliases( $want );
		$types   = is_array( $session_types ) ? $session_types : ( function_exists( 'mankai_website_booking_session_types' ) ? mankai_website_booking_session_types() : array() );
		foreach ( $types as $st ) {
			if ( ! is_array( $st ) ) {
				continue;
			}
			$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) ( $st['key'] ?? '' ) ) : strtolower( (string) ( $st['key'] ?? '' ) );
			if ( '' === $key ) {
				continue;
			}
			$row_aliases = mankai_website_portal_session_type_key_aliases( $key );
			if ( in_array( $want, $row_aliases, true ) || in_array( $key, $aliases, true ) ) {
				return $st;
			}
		}
		return null;
	}
}

if ( ! function_exists( 'mankai_website_bookable_portal_session_type_key' ) ) {
	/**
	 * Portal catalog key that [booking_form] can render, or empty.
	 *
	 * Package-tier marketing keys (afternoon-hour) must not pass unless that
	 * same string is also an active catalog key with a stepped form.
	 *
	 * @param string                $candidate     Proposed session-type key.
	 * @param array<int,mixed>|null $session_types Catalog rows.
	 * @return string
	 */
	function mankai_website_bookable_portal_session_type_key( $candidate, $session_types = null ) {
		$st = mankai_website_catalog_session_type_row_for_key( $candidate, $session_types );
		if ( ! is_array( $st ) ) {
			return '';
		}
		// Archived types are not bookable (features/session-types/archive.php);
		// the row itself still resolves above, for existing bookings.
		if ( ! empty( $st['archived'] ) ) {
			return '';
		}
		if ( isset( $st['active'] ) && empty( $st['active'] ) ) {
			return '';
		}
		$catalog_key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) ( $st['key'] ?? '' ) ) : strtolower( (string) ( $st['key'] ?? '' ) );
		if ( '' === $catalog_key ) {
			return '';
		}
		$form = mankai_website_portal_session_type_intake_form( $catalog_key );
		if ( ! $form || empty( $form['steps'] ) ) {
			return '';
		}
		return $catalog_key;
	}
}


if ( ! function_exists( 'mankai_website_session_type_image_id' ) ) {
	/**
	 * Attachment ID from a session type row.
	 *
	 * @param array<string,mixed>|null $st Session type.
	 * @return int
	 */
	function mankai_website_session_type_image_id( $st ) {
		if ( ! is_array( $st ) ) {
			return 0;
		}
		return function_exists( 'absint' ) ? absint( $st['featured_image'] ?? 0 ) : abs( (int) ( $st['featured_image'] ?? 0 ) );
	}
}

if ( ! function_exists( 'mankai_website_session_type_offering_image_id' ) ) {
	/**
	 * Featured image from a published offering that sells this session type.
	 *
	 * @param string $type_key Session type key.
	 * @return int
	 */
	function mankai_website_session_type_offering_image_id( $type_key ) {
		$type_key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $type_key ) : (string) $type_key;
		if ( '' === $type_key || ! function_exists( 'get_posts' ) || ! function_exists( 'mankai_website_session_get_st_package_rows' ) ) {
			return 0;
		}
		$posts = get_posts(
			array(
				'post_type'              => 'mankai_session',
				'post_status'            => 'publish',
				'posts_per_page'         => 24,
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);
		foreach ( (array) $posts as $post ) {
			if ( ! is_object( $post ) || empty( $post->ID ) ) {
				continue;
			}
			foreach ( (array) mankai_website_session_get_st_package_rows( $post->ID ) as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$row_key = function_exists( 'sanitize_key' )
					? sanitize_key( (string) ( $row['session_type_key'] ?? '' ) )
					: (string) ( $row['session_type_key'] ?? '' );
				if ( $row_key !== $type_key || ! function_exists( 'get_post_thumbnail_id' ) ) {
					continue;
				}
				$thumb = function_exists( 'absint' )
					? absint( get_post_thumbnail_id( $post->ID ) )
					: (int) get_post_thumbnail_id( $post->ID );
				if ( $thumb > 0 ) {
					return $thumb;
				}
			}
		}
		return 0;
	}
}
