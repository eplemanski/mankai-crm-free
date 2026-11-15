<?php
/**
 * Booking app shell: the full-screen chrome assembled around the wizard.
 *
 * Pairs with assets/js/portal-booking-app.js and assets/css/portal-booking-app.css.
 * The JS is a pure observer of this markup - every class name and data attribute
 * below is part of that contract, documented in the script's header block.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/done-again.php';

/**
 * Studio form accent, resolved the way mankai_fb_render_form() resolves it when no
 * per-form style is in play. Used by the shell states that never render a form.
 *
 * @return string
 */
function mankai_fb_booking_app_studio_accent(): string {
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' )
		? mankai_portal_get_portal_foundation_settings()
		: array();
	$styles   = is_array( $settings['form_styles'] ?? null ) ? $settings['form_styles'] : array();

	$accent = trim( (string) ( $styles['accent_color'] ?? '' ) );

	return '' !== $accent ? $accent : '#0a0a0a';
}

/**
 * Studio form radius, same fallback chain as mankai_fb_render_form().
 *
 * @return int
 */
function mankai_fb_booking_app_studio_radius(): int {
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' )
		? mankai_portal_get_portal_foundation_settings()
		: array();
	$styles   = is_array( $settings['form_styles'] ?? null ) ? $settings['form_styles'] : array();
	$radius   = absint( $styles['border_radius'] ?? 0 );

	return $radius > 0 ? $radius : 8;
}

/**
 * Whether the studio's chat launcher will actually be on this page.
 *
 * Because mankai_conv_widget_should_render() answers "may the widget still be placed", it
 * flips to false the moment the launcher is enqueued (wp_enqueue_scripts:40) -
 * the already-placed flag is the affirmative half of the same signal. Auto-inject
 * is what puts the launcher on a page nothing else placed it on.
 *
 * @return bool
 */
function mankai_fb_booking_app_chat_available(): bool {
	if ( ! empty( $GLOBALS['mankai_conv_widget_placed'] ) ) {
		return true;
	}
	if ( ! function_exists( 'mankai_conv_widget_should_render' ) || ! mankai_conv_widget_should_render() ) {
		return false;
	}

	return ! function_exists( 'mankai_conv_widget_auto_inject_enabled' ) || mankai_conv_widget_auto_inject_enabled();
}

/**
 * Inline icon for a shell control.
 *
 * @param string $name faq|chat|close.
 * @return string
 */
function mankai_fb_booking_app_icon( string $name ): string {
	$open = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">';

	if ( 'faq' === $name ) {
		return $open . '<circle cx="12" cy="12" r="9"></circle><path d="M9.6 9.2a2.5 2.5 0 1 1 3.2 2.9c-.6.2-.8.7-.8 1.3v.4"></path><path d="M12 17h.01"></path></svg>';
	}

	if ( 'chat' === $name ) {
		return $open . '<path d="M20.5 12.3a7.7 7.7 0 0 1-8.3 7.7 8.6 8.6 0 0 1-2.6-.5L4.5 21l1.3-4.2a7.5 7.5 0 0 1-1.3-4.2 7.7 7.7 0 0 1 8-7.6 7.7 7.7 0 0 1 8 7.3z"></path></svg>';
	}

	if ( 'sun' === $name ) {
		return $open . '<circle cx="12" cy="12" r="4"></circle>'
			. '<path d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"></path></svg>';
	}

	return $open . '<path d="M6 6l12 12"></path><path d="M18 6L6 18"></path></svg>';
}

/**
 * Studio brand link: logo and/or name, linking home.
 *
 * Lives at the left of the page-wide header bar, which is where the approved
 * mockup puts it. Always on white, so always the light-background logo variant.
 *
 * @param array<string,mixed> $brand From mankai_fb_booking_app_brand().
 * @return string
 */
function mankai_fb_render_booking_app_brand_link( array $brand ): string {
	$home = (string) ( $brand['home_url'] ?? home_url( '/' ) );
	$name = (string) ( $brand['name'] ?? '' );
	$logo = (string) ( $brand['logo_url'] ?? '' );

	$out = '<a class="mk-ba__brand" href="' . esc_url( $home ) . '">';
	if ( '' !== $logo ) {
		$out .= '<img class="mk-ba__logo" src="' . esc_url( $logo ) . '" alt="" />';
	}
	$out .= '<span class="mk-ba__brand-text">' . esc_html( $name ) . '</span>';

	return $out . '</a>';
}

/**
 * The page-wide header row: brand left, the "saved" note centre, actions right.
 *
 * The centre used to repeat the step name, which the pill row right below
 * already says. It now carries the one thing nothing else on screen says: when
 * the answers on this device were last saved, plus the way to throw them away.
 * The wizard builds that as a full-width bar at the top of the form
 * (.cp-bf-draft-note); assets/js/portal-booking-app.js mirrors it into the slot
 * below and the stylesheet hides the original. Empty - and hidden - until the
 * script finds a draft, which is most of the time.
 *
 * The "Step 2 of 4" counter and the step name stay in the markup as a screen
 * reader live region, since removing the visible copy would otherwise drop the
 * announcement with it.
 *
 * @param array<string,mixed> $brand      From mankai_fb_booking_app_brand( 'light' ).
 * @param string              $step_n     Initial "Step 1 of 5" text ('' for the chrome-only states).
 * @param string              $step_label Initial step label.
 * @param bool                $with_faq   Render the FAQ toggle.
 * @param bool                $with_chat  Render the chat button (the floating launcher is hidden on this route).
 * @return string
 */
function mankai_fb_render_booking_app_bar( array $brand, string $step_n, string $step_label, bool $with_faq, bool $with_chat = false ): string {
	$out  = '<header class="mk-ba__bar"><div class="mk-ba__bar-inner">';
	$out .= mankai_fb_render_booking_app_brand_link( $brand );

	$out .= '<div class="mk-ba__center">';
	$out .= '<p class="mk-ba__step" aria-live="polite">';
	$out .= '<span class="mk-ba__step-n">' . esc_html( $step_n ) . '</span>';
	$out .= '<span class="mk-ba__step-label">' . esc_html( $step_label ) . '</span>';
	$out .= '</p>';
	$out .= '<div class="mk-ba__saved" data-mk-ba-saved hidden>';
	$out .= '<span class="mk-ba__saved-text" data-mk-ba-saved-text></span>';
	$out .= '<span class="mk-ba__saved-sep" aria-hidden="true">&middot;</span>';
	$out .= '<button type="button" class="mk-ba__saved-action" data-mk-ba-startover>'
		. esc_html__( 'Start over', 'mankai-crm' ) . '</button>';
	$out .= '</div>';
	$out .= '</div>';

	$out .= '<div class="mk-ba__bar-actions">';
	$out .= '<span class="mk-ba__hold" hidden data-mk-ba-hold></span>';
	if ( $with_chat ) {
		$out .= '<button type="button" class="mk-ba__icon" data-mk-ba-chat-open aria-label="'
			. esc_attr__( 'Message the studio', 'mankai-crm' ) . '">' . mankai_fb_booking_app_icon( 'chat' ) . '</button>';
	}
	if ( $with_faq ) {
		$out .= '<button type="button" class="mk-ba__icon" data-mk-ba-faq aria-expanded="false" aria-controls="mk-ba-faq" aria-label="'
			. esc_attr__( 'Good to know', 'mankai-crm' ) . '">' . mankai_fb_booking_app_icon( 'faq' ) . '</button>';
	}
	$out .= '<button type="button" class="mk-ba__icon mk-ba__close" data-mk-ba-close aria-label="'
		. esc_attr__( 'Close booking', 'mankai-crm' ) . '">' . mankai_fb_booking_app_icon( 'close' ) . '</button>';
	$out .= '</div>';

	return $out . '</div></header>';
}

/**
 * Media for the rail: the session type's photo, else a tasteful stand-in.
 *
 * Same call the picker grid makes in cp_fb_render_booking_picker_media(): a
 * session type with no featured image gets the studio accent at low opacity
 * with its initial on it, never an empty hole where a photo should be.
 *
 * @param array<string,mixed> $summary From mankai_fb_render_form()'s 'summary'.
 * @param string              $title   Session type name.
 * @return string
 */
function mankai_fb_render_booking_app_rail_media( array $summary, string $title ): string {
	$image_id = absint( $summary['featured_image'] ?? 0 );
	if ( $image_id > 0 && function_exists( 'wp_get_attachment_image' ) ) {
		$img = (string) wp_get_attachment_image(
			$image_id,
			'medium_large',
			false,
			array(
				'class'    => 'mk-ba__rail-thumb',
				'alt'      => '',
				'loading'  => 'lazy',
				'decoding' => 'async',
			)
		);
		if ( '' !== $img ) {
			return $img;
		}
	}

	$initial = function_exists( 'mb_substr' ) ? mb_substr( $title, 0, 1 ) : substr( $title, 0, 1 );
	$initial = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $initial, 'UTF-8' ) : strtoupper( $initial );

	return '<div class="mk-ba__rail-thumb mk-ba__rail-thumb--tile" aria-hidden="true">'
		. '<span class="mk-ba__rail-monogram">' . esc_html( $initial ) . '</span></div>';
}

/**
 * The session column: photo, session name, then the running booking summary.
 *
 * Runs from directly under the header bar to the bottom of the window, divided
 * from the wizard by a single hairline, and scrolls only if its own content
 * outgrows it.
 *
 * The date / time / add-on rows ship hidden: assets/js/portal-booking-app.js
 * reveals and fills them from the wizard's own fields as the client moves. The
 * Duration row ships with the session type's base length and is re-rendered by
 * the same script from the wizard's own recomputed number when an add-on makes
 * the session longer.
 *
 * @param array<string,mixed> $summary From mankai_fb_render_form()'s 'summary'.
 * @return string Empty when there is nothing to summarise.
 */
function mankai_fb_render_booking_app_rail( array $summary ): string {
	$title = trim( (string) ( $summary['context_label'] ?? '' ) );
	if ( '' === $title ) {
		return '';
	}

	$out  = '<aside class="mk-ba__rail" data-mk-ba-rail>';
	$out .= mankai_fb_render_booking_app_rail_media( $summary, $title );

	$out .= '<div class="mk-ba__rail-body">';
	$out .= '<div class="mk-ba__rail-head">';
	$out .= '<p class="mk-ba__rail-eyebrow">' . esc_html__( 'Your session', 'mankai-crm' ) . '</p>';
	$out .= '<h2 class="mk-ba__rail-title">' . esc_html( $title ) . '</h2>';
	$out .= '</div>';

	$out .= '<dl class="mk-ba__rail-list">';

	$price = function_exists( 'mankai_fb_booking_picker_price_label' )
		? (string) mankai_fb_booking_picker_price_label( $summary['base_price'] ?? 0 )
		: '';
	// Same numeric parse mankai_fb_booking_picker_price_label() does internally, kept
	// as a plain number (never the formatted, possibly-trailing-zero-stripped
	// label) so assets/js/portal-booking-app.js can add the Add-ons total to it
	// without re-parsing rendered text.
	$base_raw = is_numeric( $summary['base_price'] ?? null )
		? (float) $summary['base_price']
		: (float) preg_replace( '/[^0-9.\-]/', '', (string) ( $summary['base_price'] ?? 0 ) );
	if ( '' !== $price ) {
		$out .= '<div class="mk-ba__rail-row"><dt>' . esc_html__( 'Starting at', 'mankai-crm' )
			. '</dt><dd class="mk-ba__num" data-mk-ba-base="' . esc_attr( number_format( $base_raw, 2, '.', '' ) ) . '">'
			. esc_html( $price ) . '</dd></div>';
	}

	$minutes = absint( $summary['default_duration'] ?? 0 );
	if ( $minutes > 0 ) {
		// The shell script rewrites it in the same words (assets/js/duration-words.js) when an add-on adds time.
		$duration = mankai_portal_duration_words( $minutes );
		$out     .= '<div class="mk-ba__rail-row" data-mk-ba-row="duration"><dt>' . esc_html__( 'Duration', 'mankai-crm' )
			. '</dt><dd data-mk-ba-duration>' . esc_html( $duration ) . '</dd></div>';
	}

	$out .= '<div class="mk-ba__rail-row" data-mk-ba-row="date" hidden><dt>' . esc_html__( 'Date', 'mankai-crm' )
		. '</dt><dd data-mk-ba-date></dd></div>';
	$out .= '<div class="mk-ba__rail-row" data-mk-ba-row="time" hidden><dt>' . esc_html__( 'Time', 'mankai-crm' )
		. '</dt><dd data-mk-ba-time></dd></div>';
	$out .= '<div class="mk-ba__rail-row mk-ba__rail-row--total" data-mk-ba-row="addons" hidden><dt>'
		. esc_html__( 'Add-ons', 'mankai-crm' ) . '</dt><dd class="mk-ba__num" data-mk-ba-addons></dd></div>';
	// Base price + Add-ons, kept in the same dl as both so it reads as their sum.
	// Only rendered when a base price exists to add to - assets/js/portal-booking-app.js
	// fills it in immediately on boot (base alone, before any add-on is picked) and
	// again on every add-on change, so it is never the stale server-rendered figure.
	if ( '' !== $price ) {
		$out .= '<div class="mk-ba__rail-row mk-ba__rail-row--subtotal" data-mk-ba-row="subtotal"><dt>'
			. esc_html__( 'Subtotal', 'mankai-crm' ) . '</dt><dd class="mk-ba__num" data-mk-ba-subtotal></dd></div>';
	}
	$out .= '</dl>';

	/*
	 * The same facts again, laid out for the phone: the rail is a strip across
	 * the top there, and five label/value pairs wrapping inside it read as a
	 * jumble. This is one muted line of middot-separated values and one money
	 * line, with no label words at all. Exactly one of the two blocks is on
	 * screen at any width (see the media query in
	 * assets/css/portal-booking-app.css) and the shell script writes into both,
	 * so whichever is showing is current.
	 *
	 * Order matters: the leading middots are drawn by CSS from each item's
	 * position, and the `[hidden] +` chain that suppresses them assumes
	 * date, then time, then duration.
	 */
	$out .= '<p class="mk-ba__rail-facts">';
	$out .= '<span class="mk-ba__fact" data-mk-ba-row="date" hidden data-mk-ba-date></span>';
	$out .= '<span class="mk-ba__fact" data-mk-ba-row="time" hidden data-mk-ba-time></span>';
	if ( $minutes > 0 ) {
		$out .= '<span class="mk-ba__fact" data-mk-ba-row="duration" data-mk-ba-duration>'
			. esc_html( $duration ) . '</span>';
	}
	$out .= '<span class="mk-ba__fact mk-ba__fact--gold" data-mk-ba-golden hidden>'
		. '<span class="mk-ba__rail-golden-icon" aria-hidden="true">' . mankai_fb_booking_app_icon( 'sun' ) . '</span>'
		. esc_html__( 'Golden hour', 'mankai-crm' ) . '</span>';
	$out .= '</p>';

	$out .= '<p class="mk-ba__rail-money">';
	if ( '' !== $price ) {
		$out .= '<span>' . sprintf(
			/* translators: %s: formatted starting price, e.g. $450. */
			esc_html__( 'From %s', 'mankai-crm' ),
			'<span class="mk-ba__num">' . esc_html( $price ) . '</span>'
		) . '</span>';
	}
	$out .= '<span class="mk-ba__fact" data-mk-ba-row="addons" hidden>+ <span class="mk-ba__num" data-mk-ba-addons></span> '
		. esc_html__( 'add-ons', 'mankai-crm' ) . '</span>';
	$out .= '</p>';

	/*
	 * Shown only once the client has picked a time that falls inside the day's
	 * golden-hour window. The wizard decides that - it already fetches the window
	 * to label the time cards - and publishes it on #cp-bf-root; the shell script
	 * just reveals this. Nothing here computes sun times.
	 */
	$out .= '<p class="mk-ba__rail-golden" data-mk-ba-golden hidden>'
		. '<span class="mk-ba__rail-golden-icon" aria-hidden="true">' . mankai_fb_booking_app_icon( 'sun' ) . '</span>'
		. '<span>' . esc_html__( 'Booked in golden hour - the softest light of the day.', 'mankai-crm' ) . '</span></p>';

	$note = trim( (string) ( $summary['tagline'] ?? '' ) );
	if ( '' !== $note ) {
		$out .= '<p class="mk-ba__rail-note">' . esc_html( $note ) . '</p>';
	}

	return $out . '</div></aside>';
}

/**
 * "What happens next" lines for the confirmation receipt.
 *
 * Static prose plus whatever the session type actually says about changing a
 * booking - the studio's own cancellation policy when it wrote one, else the
 * notice period it books by, else nothing rather than an invented promise.
 *
 * @param array<string,mixed> $session_type Session type row.
 * @param string              $studio       Studio name ('' when unknown).
 * @return array<int,string> Plain text, unescaped.
 */
function mankai_fb_booking_app_receipt_next_steps( array $session_type, string $studio ): array {
	$out = array( __( 'A confirmation email is on its way to you.', 'mankai-crm' ) );

	// No payment processor connected: this booking had no Payment step, so say plainly that nothing was charged.
	$pay_later = function_exists( 'mankai_bf_pay_later_client_note_for_type' ) ? mankai_bf_pay_later_client_note_for_type( $session_type, $studio ) : '';
	if ( '' !== $pay_later ) {
		$out[] = $pay_later;
	}

	$out[] = '' !== $studio
		/* translators: %s: studio name. */
		? sprintf( __( '%s will be in touch with everything you need before the session.', 'mankai-crm' ), $studio )
		: __( 'The studio will be in touch with everything you need before the session.', 'mankai-crm' );

	$policy = trim( (string) ( $session_type['cancellation_policy'] ?? '' ) );
	if ( '' !== $policy ) {
		$out[] = $policy;

		return $out;
	}

	$notice = absint( $session_type['booking_notice_days'] ?? 0 );
	if ( $notice > 0 && function_exists( 'mankai_fb_booking_app_faq_duration_label' ) ) {
		$out[] = sprintf(
			/* translators: %s: human duration such as "3 days". */
			__( 'Need to move the date? Please give us at least %s notice.', 'mankai-crm' ),
			mankai_fb_booking_app_faq_duration_label( $notice )
		);
	}

	return $out;
}

/**
 * The confirmation receipt: what they booked, what they paid, what happens next.
 *
 * Pre-rendered hidden inside the stage and revealed by
 * assets/js/portal-booking-app.js when the wizard reaches its done state, which
 * is also when the shell hides the rail, the pills and the Back/Continue bar.
 * Everything static comes from the session type here; the dynamic cells carry
 * the same data-mk-ba-* hooks the rail does, and the script writes to both.
 *
 * @param array<string,mixed> $summary      mankai_fb_render_form()'s 'summary'.
 * @param array<string,mixed> $session_type Session type row ('' keys tolerated).
 * @param array<string,mixed> $brand        mankai_fb_booking_app_brand() result.
 * @param bool                $with_chat    Offer the chat link.
 * @return string
 */
function mankai_fb_render_booking_app_receipt( array $summary, array $session_type, array $brand, bool $with_chat ): string {
	$title = trim( (string) ( $summary['context_label'] ?? '' ) );

	$close_url = function_exists( 'mankai_fb_get_booking_page_permalink' )
		? mankai_fb_get_booking_page_permalink()
		: home_url( '/' );

	$out  = '<div class="mk-ba__receipt" data-mk-ba-receipt hidden>';
	$out .= '<div class="mk-ba__receipt-card">';
	$out .= '<span class="mk-ba__receipt-check" aria-hidden="true">'
		. '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" focusable="false">'
		. '<polyline points="20 6 9 17 4 12"></polyline></svg></span>';
	$out .= '<h2 class="mk-ba__receipt-title">' . esc_html__( 'You\'re all set!', 'mankai-crm' ) . '</h2>';
	$out .= '<p class="mk-ba__receipt-lede" data-mk-ba-receipt-lede hidden></p>';

	$out .= '<dl class="mk-ba__receipt-rows">';
	if ( '' !== $title ) {
		$out .= '<div class="mk-ba__receipt-row"><dt>' . esc_html__( 'Session', 'mankai-crm' )
			. '</dt><dd>' . esc_html( $title ) . '</dd></div>';
	}
	$out .= '<div class="mk-ba__receipt-row" data-mk-ba-row="date" hidden><dt>' . esc_html__( 'Date', 'mankai-crm' )
		. '</dt><dd data-mk-ba-date></dd></div>';
	$out .= '<div class="mk-ba__receipt-row" data-mk-ba-row="time" hidden><dt>' . esc_html__( 'Time', 'mankai-crm' )
		. '</dt><dd data-mk-ba-time></dd></div>';

	$minutes = absint( $summary['default_duration'] ?? 0 );
	if ( $minutes > 0 ) {
		$out .= '<div class="mk-ba__receipt-row" data-mk-ba-row="duration"><dt>' . esc_html__( 'Duration', 'mankai-crm' )
			. '</dt><dd data-mk-ba-duration>' . esc_html( mankai_portal_duration_words( $minutes ) ) . '</dd></div>';
	}

	$location = '';
	if ( function_exists( 'mankai_fb_booking_app_faq_location_label' ) ) {
		$location = (string) mankai_fb_booking_app_faq_location_label( sanitize_key( (string) ( $session_type['location_type'] ?? '' ) ) );
	}
	$location_notes = trim( (string) ( $session_type['location_notes'] ?? '' ) );
	if ( '' === $location && '' !== $location_notes ) {
		$location = $location_notes;
	}
	if ( '' !== $location ) {
		$out .= '<div class="mk-ba__receipt-row"><dt>' . esc_html__( 'Location', 'mankai-crm' )
			. '</dt><dd>' . esc_html( $location ) . '</dd></div>';
	}

	$out .= '<div class="mk-ba__receipt-row" data-mk-ba-row="addons" hidden><dt>' . esc_html__( 'Add-ons', 'mankai-crm' )
		. '</dt><dd class="mk-ba__num" data-mk-ba-addons></dd></div>';
	$out .= '</dl>';

	// Filled from the payment step's own totals; stays hidden on a free booking.
	$out .= '<dl class="mk-ba__receipt-rows mk-ba__receipt-rows--money" data-mk-ba-receipt-money hidden>';
	$out .= '<div class="mk-ba__receipt-row" data-mk-ba-receipt-paid-row hidden><dt>' . esc_html__( 'Paid today', 'mankai-crm' )
		. '</dt><dd class="mk-ba__num" data-mk-ba-receipt-paid></dd></div>';
	$out .= '<div class="mk-ba__receipt-row" data-mk-ba-receipt-due-row hidden><dt>' . esc_html__( 'Due before session', 'mankai-crm' )
		. '</dt><dd class="mk-ba__num" data-mk-ba-receipt-due></dd></div>';
	$out .= '</dl>';
	$out .= '<p class="mk-ba__receipt-hint" data-mk-ba-receipt-hint hidden>'
		. esc_html__( 'This remaining balance is not charged today.', 'mankai-crm' ) . '</p>';

	$steps = mankai_fb_booking_app_receipt_next_steps( $session_type, (string) ( $brand['name'] ?? '' ) );
	if ( $steps ) {
		$out .= '<div class="mk-ba__receipt-next">';
		$out .= '<p class="mk-ba__receipt-eyebrow">' . esc_html__( 'What happens next', 'mankai-crm' ) . '</p>';
		$out .= '<ul>';
		foreach ( $steps as $step ) {
			$out .= '<li>' . esc_html( $step ) . '</li>';
		}
		$out .= '</ul></div>';
	}

	$out .= '<div class="mk-ba__receipt-actions">';
	$out .= '<a class="mk-ba__receipt-done" href="' . esc_url( $close_url ) . '">' . esc_html__( 'Done', 'mankai-crm' ) . '</a>';
	if ( $with_chat ) {
		$out .= '<button type="button" class="mk-ba__receipt-chat" data-mk-ba-chat-open>'
			. esc_html__( 'Message the studio', 'mankai-crm' ) . '</button>';
	}
	$out .= '</div>';

	return $out . '</div></div>';
}

/**
 * "Message the studio" block for the bottom of the FAQ drawer. With the chat on, the link opens it like
 * the header's chat button (data-mk-ba-chat-open, assets/js/portal-booking-app.js); otherwise, or
 * before the script runs, it is a mailto link.
 *
 * @return string
 */
function mankai_fb_render_booking_app_faq_contact(): string {
	$email = function_exists( 'mankai_fb_booking_app_studio_email' ) ? mankai_fb_booking_app_studio_email() : '';
	$chat  = mankai_fb_booking_app_chat_available();

	if ( ! $chat && '' === $email ) {
		return '';
	}

	$href = '' !== $email ? 'mailto:' . $email : '#';
	return '<div class="mk-ba__faq-answer mk-ba__faq-contact"><p>'
		. esc_html__( 'Still have a question?', 'mankai-crm' ) . ' '
		. '<a href="' . esc_url( $href ) . '"' . ( $chat ? ' data-mk-ba-chat-open' : '' ) . '>'
		. esc_html__( 'Message the studio', 'mankai-crm' ) . '</a></p></div>';
}

/**
 * Scrim + FAQ drawer.
 *
 * @param array<int,array{title:string,body_html:string}> $sections From src/features/booking-app/faq.php.
 * @return string Empty when there is nothing to put in the drawer.
 */
function mankai_fb_render_booking_app_faq( array $sections ): string {
	$items = '';
	foreach ( $sections as $section ) {
		$title = trim( (string) ( $section['title'] ?? '' ) );
		$body  = trim( (string) ( $section['body_html'] ?? '' ) );
		if ( '' === $title || '' === $body ) {
			continue;
		}
		$items .= '<details class="mk-ba__faq-item"><summary>' . esc_html( $title ) . '</summary>'
			. '<div class="mk-ba__faq-answer">' . wp_kses_post( $body ) . '</div></details>';
	}

	$contact = mankai_fb_render_booking_app_faq_contact();
	if ( '' === $items && '' === $contact ) {
		return '';
	}

	$out  = '<div class="mk-ba__scrim" data-mk-ba-scrim hidden></div>';
	$out .= '<aside class="mk-ba__faq" id="mk-ba-faq" role="dialog" aria-modal="true" aria-labelledby="mk-ba-faq-h" hidden>';
	$out .= '<div class="mk-ba__faq-head">';
	$out .= '<h2 class="mk-ba__faq-title" id="mk-ba-faq-h" tabindex="-1">' . esc_html__( 'Good to know', 'mankai-crm' ) . '</h2>';
	$out .= '<button type="button" class="mk-ba__icon" data-mk-ba-faq-close aria-label="' . esc_attr__( 'Close', 'mankai-crm' ) . '">'
		. mankai_fb_booking_app_icon( 'close' ) . '</button>';
	$out .= '</div>';
	$out .= '<div class="mk-ba__faq-body">' . $items . $contact . '</div>';

	return $out . '</aside>';
}

/**
 * The relocated progress markup with the wizard's fill bar dropped.
 *
 * The numbered pills are the shell's single progress indicator; a fill bar on
 * top of them says the same thing twice. Removed here rather than in
 * mankai_fb_render_form() because the inline [booking_form] shortcode still wants
 * both. The wizard's own updateProgress() looks the bar up by id and no-ops
 * when it is absent, so nothing downstream needs the element.
 *
 * @param string $progress_html mankai_fb_render_form()'s 'progress_html'.
 * @return string
 */
function mankai_fb_booking_app_progress_pills( string $progress_html ): string {
	$stripped = preg_replace(
		'~(?:<!--\s*Progress bar\s*-->\s*)?<div[^>]*\bid="cp-bf-progress"[^>]*>\s*<div[^>]*\bid="cp-bf-progress-bar"[^>]*>\s*</div>\s*</div>~',
		'',
		$progress_html
	);

	return null === $stripped ? $progress_html : $stripped;
}

/**
 * Drop the studio's typography choices from the shell's inline token set.
 *
 * The function mankai_portal_get_shell_style_attr() prints --cp-font-body / --cp-font-heading /
 * --cp-font-button from the studio's portal theme, and portal.css resolves
 * .cp-bf's own font-family through exactly those. A studio that set a condensed
 * display face for its portal headings would get it inside the booking wizard
 * too. This app has one type system - Montserrat, defined on .mk-ba in
 * assets/css/portal-booking-app.css - so the inline overrides are removed here
 * rather than fought with !important in the stylesheet.
 *
 * @param string $style_attr Inline declarations from mankai_portal_get_shell_style_attr().
 * @return string
 */
function mankai_fb_booking_app_strip_font_vars( string $style_attr ): string {
	$stripped = preg_replace( '/--cp-font-(?:body|heading|button)\s*:[^;]*;?/i', '', $style_attr );

	return null === $stripped ? $style_attr : $stripped;
}

/**
 * Wrap assembled shell parts in the .mk-ba root the script binds to.
 *
 * The approved layout, and the reason for every nesting level:
 *
 *   header.mk-ba__bar   page-wide, never scrolls
 *   .mk-ba__body        fills the rest of the viewport, two columns
 *     aside.mk-ba__rail   header to floor, hairline down its right edge
 *     .mk-ba__main        flex column
 *       .mk-ba__progress    the step pills - inside the form column, not above
 *                           the rail, and fixed
 *       main.mk-ba__stage   flex:1, the ONE scroll container on the page
 *
 * The pills sit in .mk-ba__main rather than across the top so the rail can run
 * to the header, and .mk-ba__stage is the only overflow in the document (the
 * root is height:100dvh;overflow:hidden) so a phone never scrolls the chrome
 * away from under the client's thumb.
 *
 * @param array<string,mixed> $parts {
 *     Assembled shell parts for the booking app document.
 *
 *     @type array  $brand    mankai_fb_booking_app_brand() result.
 *     @type string $accent   Accent resolved by the wizard. Drives every accent surface.
 *     @type int    $radius   Radius resolved by the wizard.
 *     @type string $bar      Header bar markup.
 *     @type string $progress Relocated stepper markup ('' for the chrome-only states).
 *     @type string $rail     Session column markup ('' when there is nothing to summarise).
 *     @type string $stage    Card content (the wizard, or a notice).
 *     @type string $faq      Scrim + drawer markup.
 * }
 * @return string
 */
function mankai_fb_booking_app_document( array $parts ): string {
	$brand  = is_array( $parts['brand'] ?? null ) ? $parts['brand'] : array();
	$accent = (string) ( $parts['accent'] ?? '' );
	$radius = absint( $parts['radius'] ?? 0 );
	$rail   = (string) ( $parts['rail'] ?? '' );

	/*
	 * No --mk-ba-accent here any more, and no gate that swaps a dark accent for
	 * amber: this shell has no ink left for an accent to vanish on. The bar,
	 * the pill row and the card are all white. The studio's own --bf-accent paints
	 * the active pill, the selected day and the primary button directly, so a
	 * near-black accent stays near-black instead of being swapped for amber.
	 */
	$vars  = mankai_fb_booking_app_strip_font_vars( (string) ( $brand['style_attr'] ?? '' ) );
	$vars .= '--bf-accent:' . $accent . ';--bf-radius:' . $radius . 'px;';

	$close_url = function_exists( 'mankai_fb_get_booking_page_permalink' )
		? mankai_fb_get_booking_page_permalink()
		: home_url( '/' );

	$classes = 'mk-ba';
	if ( '' === $rail ) {
		$classes .= ' mk-ba--no-rail';
	}
	// The chrome-only states (an error, or the Stripe return landing on an
	// already-created booking) get the same centred card treatment the
	// confirmation receipt uses, so a card payment does not come back to a
	// differently-shaped page.
	if ( 'notice' === (string) ( $parts['variant'] ?? '' ) ) {
		$classes .= ' mk-ba--notice';
	}

	$out  = '<div class="' . esc_attr( $classes ) . '" data-mk-ba';
	$out .= ' data-mk-ba-close-url="' . esc_url( $close_url ) . '"';
	/* translators: {n} and {total} are literal placeholders filled in by the browser. */
	$out .= ' data-mk-ba-step-tpl="' . esc_attr__( 'Step {n} of {total}', 'mankai-crm' ) . '"';
	$out .= ' data-mk-ba-done-text="' . esc_attr__( 'Complete', 'mankai-crm' ) . '"';
	$out .= ' data-mk-ba-done-label="' . esc_attr__( 'All set', 'mankai-crm' ) . '"';
	/* translators: {time} is a literal placeholder filled in by the browser. */
	$out .= ' data-mk-ba-hold-tpl="' . esc_attr__( 'Slot held {time}', 'mankai-crm' ) . '"';
	$out .= ' data-mk-ba-leave-confirm="' . esc_attr__( 'Leave booking? Your place in this form will not be held.', 'mankai-crm' ) . '"';
	/* translators: {when} is a literal placeholder filled in by the browser with a short date and time. */
	$out .= ' data-mk-ba-saved-tpl="' . esc_attr__( 'Saved {when}', 'mankai-crm' ) . '"';
	$out .= ' data-mk-ba-saved-fallback="' . esc_attr__( 'Answers restored', 'mankai-crm' ) . '"';
	$out .= ' style="' . esc_attr( $vars ) . '">';

	$out .= (string) ( $parts['bar'] ?? '' );

	$out .= '<div class="mk-ba__body">';
	$out .= $rail;
	$out .= '<div class="mk-ba__main">';

	// The pills belong to the form column, above the step and below nothing but
	// the header - the rail passes them on its way to the floor.
	$progress = trim( (string) ( $parts['progress'] ?? '' ) );
	if ( '' !== $progress ) {
		// --bf-accent / --bf-radius are inline custom properties on #cp-bf-root, so
		// the relocated stepper renders unaccented unless this wrapper repeats them.
		$out .= '<div class="mk-ba__progress" data-mk-ba-progress style="'
			. esc_attr( '--bf-accent:' . $accent . ';--bf-radius:' . $radius . 'px;' ) . '">' . $progress . '</div>';
	}

	// The only scroll container in the document. The wizard's own Back /
	// Continue row is sticky against its floor - see the .cp-bf-nav rules in
	// assets/css/portal-booking-app.css.
	$out .= '<main class="mk-ba__stage" tabindex="-1" data-mk-ba-stage>';
	$out .= (string) ( $parts['stage'] ?? '' );
	$out .= (string) ( $parts['receipt'] ?? '' );
	$out .= '</main>';

	$out .= '</div></div>';

	$out .= (string) ( $parts['faq'] ?? '' );

	return $out . '</div>';
}

/**
 * Chrome-only shell: brand + close over a white page, nothing else.
 *
 * One column in the card instead of two; the bar and the card are unchanged, so
 * an error or a paid-confirmation screen still reads as the same app.
 *
 * @param string $stage_html Card contents (already escaped).
 * @return string
 */
function mankai_fb_render_booking_app_notice( string $stage_html ): string {
	$brand = function_exists( 'mankai_fb_booking_app_brand' ) ? mankai_fb_booking_app_brand( 'light' ) : array();
	$chat  = mankai_fb_booking_app_chat_available();

	return mankai_fb_booking_app_document(
		array(
			'brand'   => $brand,
			'accent'  => mankai_fb_booking_app_studio_accent(),
			'radius'  => mankai_fb_booking_app_studio_radius(),
			'variant' => 'notice',
			'bar'     => mankai_fb_render_booking_app_bar( $brand, '', '', false, $chat ),
			'rail'    => '',
			'stage'   => '<div class="standalone-form-layout cp-bf">' . $stage_html . '</div>',
		)
	);
}

/**
 * The booking wizard inside its full-screen shell.
 *
 * @param array<string,mixed> $args {
 *     Booking wizard arguments.
 *
 *     @type string $session_type_key Session type key, '' to read the request.
 *     @type int    $form_post_id     Intake form post ID, 0 to read the request.
 *     @type bool   $read_query_args  Passed through to mankai_fb_resolve_booking_request().
 * }
 * @return string
 */
function mankai_fb_render_booking_app_shell( array $args = array() ): string {
	if ( ! function_exists( 'mankai_fb_resolve_booking_request' ) || ! function_exists( 'mankai_fb_render_form' ) ) {
		return mankai_fb_render_booking_app_notice(
			'<div class="cp-bf-error"><p>' . esc_html__( 'This booking link is not set up yet. Please contact us for help.', 'mankai-crm' ) . '</p></div>'
		);
	}

	$resolve_args     = array();
	$session_type_key = sanitize_key( (string) ( $args['session_type_key'] ?? '' ) );
	$form_post_id     = absint( $args['form_post_id'] ?? 0 );

	if ( '' !== $session_type_key ) {
		$resolve_args['type'] = $session_type_key;
	} elseif ( $form_post_id > 0 ) {
		$resolve_args['form'] = (string) $form_post_id;
	}
	if ( isset( $args['read_query_args'] ) ) {
		$resolve_args['read_query_args'] = ! empty( $args['read_query_args'] );
	}

	// A booking already made (the Stripe return, or a reload after booking) shows that booking, not the form again.
	$done = mankai_fb_booking_app_done_notice();
	if ( '' !== $done ) {
		return $done;
	}

	$resolved = mankai_fb_resolve_booking_request( $resolve_args );
	if ( is_wp_error( $resolved ) ) {
		return mankai_fb_render_booking_app_notice(
			'<div class="cp-bf-error"><p>' . esc_html( $resolved->get_error_message() ) . '</p></div>'
		);
	}

	$form    = is_array( $resolved['form'] ?? null ) ? $resolved['form'] : array();
	$context = is_array( $resolved['context'] ?? null ) ? $resolved['context'] : array();

	$rendered = mankai_fb_render_form(
		$form,
		$context,
		array(
			'with_context_header' => false,
			'with_progress'       => false,
		)
	);

	$steps_meta = is_array( $rendered['steps_meta'] ?? null ) ? $rendered['steps_meta'] : array();
	$total      = count( $steps_meta );
	$step_n     = '';
	$step_label = '';
	if ( $total > 0 ) {
		/* translators: {n} and {total} are literal placeholders filled in by the browser. */
		$step_n     = str_replace( array( '{n}', '{total}' ), array( '1', (string) $total ), __( 'Step {n} of {total}', 'mankai-crm' ) );
		$step_label = (string) ( $steps_meta[0]['label'] ?? '' );
	}

	$session_type = is_array( $context['session_type_data'] ?? null ) ? $context['session_type_data'] : array();
	$sections     = array();
	if ( $session_type && function_exists( 'mankai_fb_booking_app_faq_sections' ) ) {
		$sections = mankai_fb_booking_app_faq_sections( $session_type );
	} elseif ( function_exists( 'mankai_fb_booking_app_faq_sections_for_intake' ) ) {
		$sections = mankai_fb_booking_app_faq_sections_for_intake();
	}

	// The brand now always sits in the white header bar, so it always wants the
	// light-background logo variant - there is no dark surface left to serve.
	$brand = function_exists( 'mankai_fb_booking_app_brand' ) ? mankai_fb_booking_app_brand( 'light' ) : array();
	$faq   = mankai_fb_render_booking_app_faq( $sections );

	$rail = $session_type
		? mankai_fb_render_booking_app_rail( is_array( $rendered['summary'] ?? null ) ? $rendered['summary'] : array() )
		: '';

	// The studio's floating launcher is suppressed on this route (it lands on top
	// of Continue, worst on a phone), so the header carries the chat instead.
	$chat = mankai_fb_booking_app_chat_available();

	$summary = is_array( $rendered['summary'] ?? null ) ? $rendered['summary'] : array();

	return mankai_fb_booking_app_document(
		array(
			'brand'    => $brand,
			'accent'   => (string) ( $rendered['accent'] ?? '' ),
			'radius'   => absint( $rendered['radius'] ?? 0 ),
			'bar'      => mankai_fb_render_booking_app_bar( $brand, $step_n, $step_label, '' !== $faq, $chat ),
			'progress' => mankai_fb_booking_app_progress_pills( (string) ( $rendered['progress_html'] ?? '' ) ),
			'rail'     => $rail,
			'stage'    => (string) ( $rendered['html'] ?? '' ),
			'receipt'  => mankai_fb_render_booking_app_receipt( $summary, $session_type, $brand, $chat ),
			'faq'      => $faq,
		)
	);
}
