<?php
/**
 * The `/book/` services page (PLAN §3) and the helpers the booking route shares
 * with it.
 *
 * Opening the booking URL without naming a session type renders a services page
 * inside the host theme's header and footer: a studio-authored heading, optional
 * intro, category pill filters and one row of package cards per category. There
 * is no second, flat "picker" any more: the grid and its card markup were
 * retired on 2026-09-16 when the services page stopped carving out legacy theme
 * mode. Only the empty state survives from it, class names included.
 *
 * Pure render helpers - no query, no routing, no enqueue. The booking route owns
 * the chrome and assets/css/booking-app-picker.css.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a session-type row is offered for public booking.
 *
 * Matches mankai_bf_session_type_is_active(): a row with no `active` key at all is
 * active (legacy rows predate the flag).
 *
 * @param mixed $st Session type row.
 * @return bool
 */
function mankai_fb_booking_picker_type_is_active( $st ) {
	// Archived types never reach the picker (features/session-types/archive.php).
	if ( is_array( $st ) && ! empty( $st['archived'] ) ) {
		return false;
	}
	if ( function_exists( 'mankai_bf_session_type_is_active' ) ) {
		return (bool) mankai_bf_session_type_is_active( $st );
	}
	if ( function_exists( 'mankai_website_portal_session_type_is_active' ) ) {
		return (bool) mankai_website_portal_session_type_is_active( $st );
	}
	return is_array( $st ) && ( ! isset( $st['active'] ) || ! empty( $st['active'] ) );
}

/**
 * Card price label for an amount in the site currency.
 *
 * Trailing minor units are dropped only on a whole amount in a 2-decimal
 * currency, so "$450" stays "$450" while "$450.50" keeps its cents and a
 * zero-decimal currency is never reformatted.
 *
 * @param mixed $amount Raw base_price (decimal string or number).
 * @return string Empty for a non-positive price.
 */
function mankai_fb_booking_picker_price_label( $amount ) {
	$value = is_numeric( $amount ) ? (float) $amount : (float) preg_replace( '/[^0-9.\-]/', '', (string) $amount );
	if ( $value <= 0 ) {
		return '';
	}
	$currency = mankai_portal_get_default_currency();
	$decimals = (int) mankai_portal_get_currency_decimals( $currency );

	$label = mankai_portal_format_money_plain( $value, $currency );

	if ( 2 === $decimals ) {
		$label = (string) preg_replace( '/\.00$/', '', $label );
	}
	return $label;
}

/**
 * Booking URL for one session type key.
 *
 * @param string $key Session type key.
 * @return string
 */
function mankai_fb_booking_picker_url( $key ) {
	$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $key ) : (string) $key;
	if ( '' === $key ) {
		return '';
	}
	if ( function_exists( 'mankai_fb_get_booking_url' ) ) {
		return (string) mankai_fb_get_booking_url( $key );
	}
	$base = function_exists( 'home_url' ) ? home_url( '/book/' ) : '/book/';
	return function_exists( 'add_query_arg' ) ? (string) add_query_arg( 'form', $key, $base ) : $base . '?form=' . rawurlencode( $key );
}

/**
 * Publicly bookable session types, in stored order.
 *
 * The services page groups types into category rows itself, so this is only the
 * flat "is there anything to book, and how many" list the route's picker /
 * wizard / empty decision turns on.
 *
 * @return array<int,array{key:string,name:string,url:string}>
 */
function mankai_fb_booking_picker_get_cards(): array {
	$types = mankai_portal_get_session_types_list();
	if ( ! is_array( $types ) ) {
		return array();
	}

	$cards = array();
	foreach ( $types as $st ) {
		if ( ! is_array( $st ) || ! mankai_fb_booking_picker_type_is_active( $st ) ) {
			continue;
		}
		$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) ( $st['key'] ?? '' ) ) : (string) ( $st['key'] ?? '' );
		if ( '' === $key ) {
			continue;
		}
		$url = mankai_fb_booking_picker_url( $key );
		if ( '' === $url ) {
			continue;
		}

		$name = trim( (string) ( $st['label'] ?? '' ) );
		if ( '' === $name ) {
			$name = ucwords( str_replace( '_', ' ', $key ) );
		}

		$cards[] = array(
			'key'  => $key,
			'name' => $name,
			'url'  => $url,
		);
	}

	return $cards;
}

/**
 * Shown when nothing is bookable. Offers the studio email when one is set and
 * links nowhere else - no page on this site is guaranteed to exist.
 *
 * The one piece of the retired flat picker that survives, markup and class
 * names included, so a studio mid-setup sees exactly what it saw before.
 *
 * @return string
 */
function mankai_fb_render_booking_picker_empty(): string {
	$out  = '<div class="cp-bk-picker cp-bk-picker--empty">';
	$out .= '<div class="cp-bk-empty">';
	$out .= '<p class="cp-bk-empty__title">' . esc_html__( 'Online booking isn\'t open yet.', 'mankai-crm' ) . '</p>';

	$email = '';
	if ( function_exists( 'mankai_website_get_identity' ) ) {
		$identity = mankai_website_get_identity();
		$raw      = is_array( $identity ) ? (string) ( $identity['email'] ?? '' ) : '';
		$email    = function_exists( 'sanitize_email' ) ? sanitize_email( $raw ) : trim( $raw );
		if ( '' !== $email && function_exists( 'is_email' ) && ! is_email( $email ) ) {
			$email = '';
		}
	}

	if ( '' !== $email ) {
		$out .= '<p class="cp-bk-empty__note">' . esc_html__( 'Send us a note and we will get you on the calendar.', 'mankai-crm' ) . '</p>';
		$out .= '<a class="cp-bk-empty__link" href="' . esc_url( 'mailto:' . $email ) . '">' . esc_html( $email ) . '</a>';
	}

	$out .= '</div></div>';
	return $out;
}

/*
─────────────────────────────────────────────────────────────────────────
 * Services page (PLAN §3). On a host theme the bare booking slug renders as
 * a marketing page inside the theme's header and footer: a studio-authored
 * heading, optional intro, category pill filters and one row of package cards
 * per category. Only the wizard stays chrome-free (D13).
 *
 * The `.cp-bk-*` picker above is the legacy-theme-mode rendering and is left
 * exactly as it was; it retires with that mode.
 * ─────────────────────────────────────────────────────────────────────────
 */

/**
 * Booking settings row, without forcing the staff stack.
 *
 * @return array<string,mixed>
 */
function mankai_fb_booking_services_settings(): array {
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' )
		? mankai_portal_get_portal_foundation_settings()
		: array();
	$booking  = is_array( $settings ) && is_array( $settings['booking'] ?? null ) ? $settings['booking'] : array();
	return $booking;
}

/**
 * Services page heading. Never empty - an empty h1 reads as a broken site.
 *
 * @return string
 */
function mankai_fb_booking_services_title(): string {
	$booking = mankai_fb_booking_services_settings();
	$title   = trim( (string) ( $booking['services_title'] ?? '' ) );
	if ( function_exists( 'sanitize_text_field' ) ) {
		$title = trim( (string) sanitize_text_field( $title ) );
	}
	return '' !== $title ? mankai_portal_follow_shipped_word(
		$title,
		static function () {
			return __( 'Book a session', 'mankai-crm' );
		}
	) : __( 'Book a session', 'mankai-crm' );
}

/**
 * Optional intro paragraph under the heading.
 *
 * @return string
 */
function mankai_fb_booking_services_intro(): string {
	$booking = mankai_fb_booking_services_settings();
	$intro   = (string) ( $booking['services_intro'] ?? '' );
	if ( function_exists( 'sanitize_textarea_field' ) ) {
		$intro = (string) sanitize_textarea_field( $intro );
	}
	return trim( $intro );
}

/**
 * Category key named by the request, kept only when a row actually carries it.
 *
 * @param array<string,mixed>|null       $source Raw query. Null reads $_GET.
 * @param array<int,array<string,mixed>> $rows   Rendered rows, for validation.
 * @return string Category key, or '' for "All".
 */
function mankai_fb_booking_services_selected_category( $source = null, array $rows = array() ): string {
	if ( null === $source ) {
		$source = mankai_request_get_source();
	}
	if ( ! is_array( $source ) || ! isset( $source['category'] ) || ! is_scalar( $source['category'] ) ) {
		return '';
	}

	$raw = (string) $source['category'];
	if ( function_exists( 'wp_unslash' ) ) {
		$raw = (string) wp_unslash( $raw );
	}
	$key = function_exists( 'mankai_session_type_category_slug' )
		? mankai_session_type_category_slug( $raw )
		: trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( trim( $raw ) ) ), '-' );
	if ( '' === $key ) {
		return '';
	}

	foreach ( $rows as $row ) {
		if ( is_array( $row ) && (string) ( $row['key'] ?? '' ) === $key ) {
			return $key;
		}
	}
	return '';
}

/**
 * Package card rows for a list of session types.
 *
 * Filters exactly as the picker does - a type with no key or no bookable URL
 * is not a card - and hands the wizard URL in as an override so `?form=` stays
 * the one place a booking link is built (D13).
 *
 * @param mixed $types Session type rows.
 * @return array<int,array<string,mixed>>
 */
function mankai_fb_booking_services_cards( $types ): array {
	if ( ! is_array( $types ) || ! function_exists( 'mankai_session_type_package_card_data' ) ) {
		return array();
	}

	$cards = array();
	foreach ( $types as $st ) {
		if ( ! is_array( $st ) || ! mankai_fb_booking_picker_type_is_active( $st ) ) {
			continue;
		}
		$key = function_exists( 'sanitize_key' ) ? sanitize_key( (string) ( $st['key'] ?? '' ) ) : (string) ( $st['key'] ?? '' );
		if ( '' === $key ) {
			continue;
		}
		$url = mankai_fb_booking_picker_url( $key );
		if ( '' === $url ) {
			continue;
		}
		$cards[] = mankai_session_type_package_card_data( $st, array( 'url' => $url ) );
	}

	return $cards;
}

/**
 * Services page rows: one per active category that has active types, then the
 * uncategorised remainder.
 *
 * A category with nothing bookable in it produces no row and therefore no pill;
 * an empty heading on a public page is worse than a missing one.
 *
 * @return array<int,array{key:string,name:string,cards:array<int,array<string,mixed>>}>
 */
function mankai_fb_booking_services_rows(): array {
	if ( ! function_exists( 'mankai_session_types_grouped_by_category' ) ) {
		$flat = mankai_fb_booking_services_cards(
			mankai_portal_get_session_types_list()
		);
		return $flat ? array(
			array(
				'key'   => '',
				'name'  => __( 'More sessions', 'mankai-crm' ),
				'cards' => $flat,
			),
		) : array();
	}

	$grouped = mankai_session_types_grouped_by_category( true );
	$rows    = array();

	foreach ( (array) ( $grouped['rows'] ?? array() ) as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$cards = mankai_fb_booking_services_cards( $row['types'] ?? array() );
		if ( ! $cards ) {
			continue;
		}
		$category = is_array( $row['category'] ?? null ) ? $row['category'] : array();
		$rows[]   = array(
			'key'   => (string) ( $category['key'] ?? '' ),
			'name'  => mankai_portal_category_name_for_client( (string) ( $category['key'] ?? '' ), (string) ( $category['name'] ?? '' ) ),
			'cards' => $cards,
		);
	}

	$loose = mankai_fb_booking_services_cards( $grouped['uncategorised'] ?? array() );
	if ( $loose ) {
		$rows[] = array(
			'key'   => '',
			'name'  => __( 'More sessions', 'mankai-crm' ),
			'cards' => $loose,
		);
	}

	return $rows;
}

/**
 * Whether the rows carry at least one real category.
 *
 * With no categories at all the page is one flat grid: no pills, no row labels.
 *
 * @param array<int,array<string,mixed>> $rows Rows.
 * @return bool
 */
function mankai_fb_booking_services_has_categories( array $rows ): bool {
	foreach ( $rows as $row ) {
		if ( is_array( $row ) && '' !== (string) ( $row['key'] ?? '' ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Pill filter bar. Empty string when there is nothing to filter.
 *
 * Solid fills only: the selected pill is the inverse surface, the rest are the
 * card surface with a hairline border. Every var() carries a hard fallback
 * because no host theme is guaranteed to host the widget kit's tokens.
 *
 * @param array<int,array<string,mixed>> $rows     Rows.
 * @param string                         $selected Selected category key, '' for All.
 * @return string
 */
function mankai_fb_render_booking_services_filters( array $rows, string $selected = '' ): string {
	if ( ! mankai_fb_booking_services_has_categories( $rows ) ) {
		return '';
	}

	$out  = '<div class="mk-services__filters" data-mk-services-filters role="group" aria-label="' . esc_attr__( 'Filter sessions by category', 'mankai-crm' ) . '">';
	$out .= mankai_fb_render_booking_services_pill( '', _x( 'All', 'filter on the booking page: every category', 'mankai-crm' ), '' === $selected );

	foreach ( $rows as $row ) {
		$key = is_array( $row ) ? (string) ( $row['key'] ?? '' ) : '';
		if ( '' === $key ) {
			continue;
		}
		$out .= mankai_fb_render_booking_services_pill( $key, (string) ( $row['name'] ?? $key ), $key === $selected );
	}

	$out .= '</div>';
	return $out;
}

/**
 * One filter pill.
 *
 * @param string $key      Category key, '' for All.
 * @param string $label    Pill label.
 * @param bool   $selected Whether this pill is the current filter.
 * @return string
 */
function mankai_fb_render_booking_services_pill( string $key, string $label, bool $selected ): string {
	$class = 'mk-services__pill' . ( $selected ? ' is-selected' : '' );
	return '<button type="button" class="' . esc_attr( $class ) . '"'
		. ' data-mk-services-pill="' . esc_attr( $key ) . '"'
		. ' aria-pressed="' . ( $selected ? 'true' : 'false' ) . '">'
		. esc_html( $label )
		. '</button>';
}

/**
 * The services page content: heading, intro, pills and rows.
 *
 * Returns markup only - the route owns the theme chrome and the wrapper.
 *
 * @param array<string,mixed>|null $query Raw query. Null reads $_GET.
 * @return string
 */
function mankai_fb_render_booking_services( $query = null ): string {
	$rows = mankai_fb_booking_services_rows();
	if ( ! $rows || ! function_exists( 'mankai_render_package_cards' ) ) {
		return mankai_fb_render_booking_picker_empty();
	}

	$labelled = mankai_fb_booking_services_has_categories( $rows );
	$selected = $labelled ? mankai_fb_booking_services_selected_category( $query, $rows ) : '';

	$out   = '<div class="mk-services__head">';
	$out  .= '<h1 class="mk-services__title">' . esc_html( mankai_fb_booking_services_title() ) . '</h1>';
	$intro = mankai_fb_booking_services_intro();
	if ( '' !== $intro ) {
		$out .= '<p class="mk-services__intro">' . esc_html( $intro ) . '</p>';
	}
	$out .= '</div>';

	$out .= mankai_fb_render_booking_services_filters( $rows, $selected );

	$out .= '<div class="mk-services__rows" data-mk-services-rows data-mk-services-selected="' . esc_attr( $selected ) . '">';
	foreach ( $rows as $row ) {
		$key    = (string) ( $row['key'] ?? '' );
		$hidden = ( '' !== $selected && $key !== $selected );

		$out .= '<section class="mk-services__row' . ( $hidden ? ' is-hidden' : '' ) . '"'
			. ' data-mk-services-row="' . esc_attr( $key ) . '"'
			. ( $hidden ? ' hidden' : '' ) . '>';

		if ( $labelled ) {
			// A filtered view is already titled by its pill, so the row label is
			// redundant there and only pushes the cards down.
			$label_hidden = ( '' !== $selected );
			$out         .= '<h2 class="mk-services__row-label' . ( $label_hidden ? ' is-hidden' : '' ) . '"'
				. ' data-mk-services-row-label' . ( $label_hidden ? ' hidden' : '' ) . '>'
				. esc_html( (string) ( $row['name'] ?? '' ) ) . '</h2>';
		}

		$out .= mankai_render_package_cards(
			(array) ( $row['cards'] ?? array() ),
			array(
				'label'         => __( 'Book now', 'mankai-crm' ),
				'heading_level' => 'h3',
			)
		);
		$out .= '</section>';
	}
	$out .= '</div>';

	return $out;
}

/**
 * Prints the scheme probe where the call is, right after the services container.
 *
 * The page paints no background of its own, so nothing server-side knows whether the ink around it is black or white.
 * assets/js/booking-services-scheme.js measures it in the browser before first paint and stamps `mk-services--dark` /
 * `mk-services--light` on the container (the dark token block in booking-app-picker.css keys on it). A plain
 * synchronous script on purpose: a deferred one would flash a white card on a black page. It parks its function on
 * `window` so booking-services.js re-runs the same check when the viewport, colour scheme or a theme toggle changes.
 *
 * @return void
 */
function mankai_fb_print_booking_services_scheme_script(): void {
	mankai_portal_print_script_file_tag( 'mankai-booking-services-scheme', 'assets/js/booking-services-scheme.js' );
}
