<?php
/**
 * Booking app FAQ drawer: session type settings turned into readable sections.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * FAQ drawer sections for a session type.
 *
 * Takes a session type row as stored in portal foundation settings - the shape
 * mankai_portal_get_session_types_list() returns and the same one booking-form.php
 * carries as $session_type_data (mankai_bf_session_type_for_booking() only blanks
 * license-gated values, it never renames a key).
 *
 * A section whose source fields are all empty is omitted rather than rendered
 * blank, so a sparsely configured session type produces a short drawer instead
 * of a list of empty headings.
 *
 * @param array<string,mixed> $session_type Session type row.
 * @return array<int,array{title:string,body_html:string}>
 */
function mankai_fb_booking_app_faq_sections( array $session_type ): array {
	$sections = array();

	$about   = '';
	$tagline = trim( (string) ( $session_type['tagline'] ?? '' ) );
	if ( '' !== $tagline ) {
		$about .= '<p class="cp-fb-faq__lede">' . esc_html( $tagline ) . '</p>';
	}
	$about .= mankai_fb_booking_app_faq_rich_block( (string) ( $session_type['description'] ?? '' ) );
	if ( '' !== $about ) {
		$sections[] = array(
			'title'     => __( 'About this session', 'mankai-crm' ),
			'body_html' => $about,
		);
	}

	$expect = mankai_fb_booking_app_faq_text_block( (string) ( $session_type['what_to_expect'] ?? '' ) );
	if ( '' !== $expect ) {
		$sections[] = array(
			'title'     => __( 'What to expect', 'mankai-crm' ),
			'body_html' => $expect,
		);
	}

	$prep = mankai_fb_booking_app_faq_text_block( (string) ( $session_type['preparation_notes'] ?? '' ) );
	if ( '' !== $prep ) {
		$sections[] = array(
			'title'     => __( 'How to prepare', 'mankai-crm' ),
			'body_html' => $prep,
		);
	}

	$where     = '';
	$loc_type  = sanitize_key( (string) ( $session_type['location_type'] ?? '' ) );
	$loc_label = mankai_fb_booking_app_faq_location_label( $loc_type );
	if ( '' !== $loc_label ) {
		$where .= '<p><strong>' . esc_html( $loc_label ) . '</strong></p>';
	}
	$where .= mankai_fb_booking_app_faq_text_block( (string) ( $session_type['location_notes'] ?? '' ) );
	if ( '' !== $where ) {
		$sections[] = array(
			'title'     => __( 'Where we shoot', 'mankai-crm' ),
			'body_html' => $where,
		);
	}

	$get   = mankai_fb_booking_app_faq_text_block( (string) ( $session_type['deliverables_included'] ?? '' ) );
	$facts = array();

	$included_images = function_exists( 'mankai_portal_session_type_included_images' )
		? (int) mankai_portal_session_type_included_images( $session_type )
		: absint( $session_type['included_images'] ?? 0 );
	if ( $included_images > 0 ) {
		$facts[] = sprintf(
			/* translators: %d: number of edited images included in the package. */
			_n( '%d edited image included', '%d edited images included', $included_images, 'mankai-crm' ),
			$included_images
		);
	}

	$turnaround = absint( $session_type['turnaround_days'] ?? 0 );
	if ( $turnaround > 0 ) {
		$facts[] = sprintf(
			/* translators: %s: human duration such as "2 weeks". */
			__( 'Delivered within %s', 'mankai-crm' ),
			mankai_fb_booking_app_faq_duration_label( $turnaround )
		);
	}

	$access = absint( $session_type['gallery_access_days'] ?? 0 );
	if ( $access > 0 ) {
		$facts[] = sprintf(
			/* translators: %s: human duration such as "30 days". */
			__( 'Your online gallery stays open for %s', 'mankai-crm' ),
			mankai_fb_booking_app_faq_duration_label( $access )
		);
	}

	$get .= mankai_fb_booking_app_faq_fact_list( $facts );
	if ( '' !== $get ) {
		$sections[] = array(
			'title'     => __( 'What you get', 'mankai-crm' ),
			'body_html' => $get,
		);
	}

	$addons  = mankai_fb_booking_app_faq_addon_list( $session_type['addon_items'] ?? array() );
	$addons .= mankai_fb_booking_app_faq_text_block( (string) ( $session_type['add_ons'] ?? '' ) );
	if ( '' !== $addons ) {
		$sections[] = array(
			'title'     => __( 'Add-ons', 'mankai-crm' ),
			'body_html' => $addons,
		);
	}

	$booking = '';
	$notice  = absint( $session_type['booking_notice_days'] ?? 0 );
	if ( $notice > 0 ) {
		$booking .= '<p>' . esc_html(
			sprintf(
				/* translators: %s: human duration such as "3 days". */
				__( 'Please book at least %s ahead.', 'mankai-crm' ),
				mankai_fb_booking_app_faq_duration_label( $notice )
			)
		) . '</p>';
	}
	$booking .= mankai_fb_booking_app_faq_text_block( (string) ( $session_type['cancellation_policy'] ?? '' ) );
	if ( '' !== $booking ) {
		$sections[] = array(
			'title'     => __( 'Booking & cancellation', 'mankai-crm' ),
			'body_html' => $booking,
		);
	}

	return $sections;
}

/**
 * FAQ drawer content for the `?form=<intake_id>` path, which has no session type.
 *
 * @return array<int,array{title:string,body_html:string}>
 */
function mankai_fb_booking_app_faq_sections_for_intake(): array {
	$body = '<p>' . esc_html__( 'Not sure about something? Send the studio a message and you will get an answer before you book.', 'mankai-crm' ) . '</p>';

	$email = mankai_fb_booking_app_studio_email();
	if ( '' !== $email ) {
		$body .= '<p><a href="' . esc_url( 'mailto:' . $email ) . '">' . esc_html( $email ) . '</a></p>';
	}

	return array(
		array(
			'title'     => __( 'Questions?', 'mankai-crm' ),
			'body_html' => $body,
		),
	);
}

/**
 * Best available studio contact address, or empty when none is configured.
 *
 * @return string
 */
function mankai_fb_booking_app_studio_email(): string {
	$candidates = array();

	if ( function_exists( 'mankai_portal_wp_email_events_get_support_email' ) ) {
		$candidates[] = (string) mankai_portal_wp_email_events_get_support_email();
	}
	if ( function_exists( 'mankai_portal_email_events_get_config' ) ) {
		$config       = mankai_portal_email_events_get_config();
		$global       = is_array( $config['global'] ?? null ) ? $config['global'] : array();
		$candidates[] = (string) ( $global['default_reply_to'] ?? '' );
		$candidates[] = (string) ( $global['default_from_email'] ?? '' );
	}
	if ( function_exists( 'mankai_website_get_identity' ) ) {
		$identity     = mankai_website_get_identity();
		$candidates[] = (string) ( $identity['email'] ?? '' );
	}

	foreach ( $candidates as $candidate ) {
		$email = sanitize_email( trim( $candidate ) );
		if ( '' === $email ) {
			continue;
		}
		$valid = function_exists( 'is_email' )
			? (bool) is_email( $email )
			: (bool) filter_var( $email, FILTER_VALIDATE_EMAIL );
		if ( $valid ) {
			return $email;
		}
	}

	return '';
}

/**
 * Paragraphs from a plain-text settings field (stored via sanitize_textarea_field).
 *
 * @param string $text Raw field value.
 * @return string
 */
function mankai_fb_booking_app_faq_text_block( string $text ): string {
	$text = trim( $text );
	if ( '' === $text ) {
		return '';
	}

	$html = '';
	foreach ( preg_split( '/\R\s*\R/', $text ) as $paragraph ) {
		$paragraph = trim( (string) $paragraph );
		if ( '' === $paragraph ) {
			continue;
		}
		$html .= '<p>' . nl2br( esc_html( $paragraph ) ) . '</p>';
	}

	return $html;
}

/**
 * Paragraphs from `description`, which is stored through wp_kses_post().
 *
 * Studios type plain prose into this field far more often than markup, and bare
 * text run through wp_kses_post() keeps its newlines but loses every line break
 * on render. So untagged input takes the plain-text path and only genuinely
 * marked-up input is passed through as HTML.
 *
 * @param string $raw Raw field value.
 * @return string
 */
function mankai_fb_booking_app_faq_rich_block( string $raw ): string {
	$raw = trim( $raw );
	if ( '' === $raw ) {
		return '';
	}

	if ( $raw === wp_strip_all_tags( $raw ) ) {
		return mankai_fb_booking_app_faq_text_block( $raw );
	}

	return wp_kses_post( $raw );
}

/**
 * Bullet list of already-translated, unescaped fact strings.
 *
 * @param array<int,string> $facts Fact lines.
 * @return string
 */
function mankai_fb_booking_app_faq_fact_list( array $facts ): string {
	$items = '';
	foreach ( $facts as $fact ) {
		$fact = trim( (string) $fact );
		if ( '' === $fact ) {
			continue;
		}
		$items .= '<li>' . esc_html( $fact ) . '</li>';
	}

	return '' === $items ? '' : '<ul class="cp-fb-faq__facts">' . $items . '</ul>';
}

/**
 * Bullet list for the structured add-on catalog.
 *
 * @param mixed $addon_items Value of the session type's `addon_items`.
 * @return string
 */
function mankai_fb_booking_app_faq_addon_list( $addon_items ): string {
	if ( ! is_array( $addon_items ) ) {
		return '';
	}

	$items = '';
	foreach ( $addon_items as $addon ) {
		if ( ! is_array( $addon ) ) {
			continue;
		}
		$label = trim( (string) ( $addon['label'] ?? '' ) );
		if ( '' === $label ) {
			continue;
		}

		$line  = '<strong>' . esc_html( $label ) . '</strong>';
		$price = (float) ( $addon['price'] ?? 0 );
		if ( $price > 0 ) {
			$formatted = function_exists( 'mankai_portal_format_money_plain' )
				? mankai_portal_format_money_plain( $price )
				: number_format( $price, 2, '.', ',' );
			$line     .= ' <span class="cp-fb-faq__addon-price">' . esc_html( $formatted ) . '</span>';
		}

		$description = trim( (string) ( $addon['description'] ?? '' ) );
		if ( '' !== $description ) {
			$line .= '<br />' . esc_html( $description );
		}

		$items .= '<li>' . $line . '</li>';
	}

	return '' === $items ? '' : '<ul class="cp-fb-faq__addons">' . $items . '</ul>';
}

/**
 * Human duration for a day count - "2 weeks" rather than "14".
 *
 * @param int $days Day count.
 * @return string
 */
function mankai_fb_booking_app_faq_duration_label( int $days ): string {
	$days = absint( $days );
	if ( $days < 1 ) {
		return '';
	}

	// Coarsest exact unit first, so the 365-day gallery window the wedding
	// default ships with reads as "1 year" rather than "365 days".
	if ( 0 === $days % 365 ) {
		$years = (int) ( $days / 365 );
		return sprintf(
			/* translators: %d: number of years. */
			_n( '%d year', '%d years', $years, 'mankai-crm' ),
			$years
		);
	}

	if ( 0 === $days % 30 ) {
		$months = (int) ( $days / 30 );
		return sprintf(
			/* translators: %d: number of months. */
			_n( '%d month', '%d months', $months, 'mankai-crm' ),
			$months
		);
	}

	if ( 0 === $days % 7 ) {
		$weeks = (int) ( $days / 7 );
		return sprintf(
			/* translators: %d: number of weeks. */
			_n( '%d week', '%d weeks', $weeks, 'mankai-crm' ),
			$weeks
		);
	}

	return sprintf(
		/* translators: %d: number of days. */
		_n( '%d day', '%d days', $days, 'mankai-crm' ),
		$days
	);
}

/**
 * Client-facing label for a session type `location_type` key.
 *
 * Returns empty for `any`, which carries no information a client can act on.
 *
 * @param string $location_type Sanitized location key.
 * @return string
 */
function mankai_fb_booking_app_faq_location_label( string $location_type ): string {
	$location_type = sanitize_key( $location_type );
	if ( '' === $location_type || 'any' === $location_type ) {
		return '';
	}

	$labels = array(
		'studio'  => __( 'Studio', 'mankai-crm' ),
		'outdoor' => __( 'Outdoor', 'mankai-crm' ),
		'on_site' => __( 'On-site / your location', 'mankai-crm' ),
		'both'    => __( 'Studio + outdoor', 'mankai-crm' ),
		'virtual' => __( 'Virtual / remote', 'mankai-crm' ),
	);

	return $labels[ $location_type ] ?? ucwords( str_replace( '_', ' ', $location_type ) );
}
