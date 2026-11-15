<?php
/**
 * Card slider: a row of choice cards shown a few at a time (two, or one on a narrow screen), moved by
 * dragging with the mouse, swiping on a touch screen, the small arrow buttons or the dots under it.
 *
 * The markup is a scroll strip with snap points, so it works with the keyboard and without script;
 * assets/js/card-slider.js adds the mouse drag, the arrows and the dots, and keeps a focused card in view.
 * Styles: components/card-slider.css. Used by the chat assistant's voices (Settings and the setup wizard).
 *
 * Loaded from shell/loader.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Opens a slider: its frame and its strip. Each card printed after this gets the class cp-card-slider__slide;
 * a card that should show first (the one in use) also gets data-cp-slide-current.
 *
 * @param array{label:string,class?:string,track_attrs?:array<string,string>} $args The slider's name for screen
 *        readers, extra classes on the frame, and extra attributes on the strip (e.g. a radiogroup role).
 * @return void
 */
function mankai_admin_portal_card_slider_open( array $args ) {
	$label = (string) ( $args['label'] ?? '' );
	$attrs = '';
	foreach ( (array) ( $args['track_attrs'] ?? array() ) as $name => $value ) {
		$attrs .= ' ' . esc_attr( (string) $name ) . '="' . esc_attr( (string) $value ) . '"';
	}
	/* translators: 1: page number, 2: number of pages. */
	$page = __( 'Page %1$s of %2$s', 'mankai-crm' );
	echo '<div class="cp-card-slider ' . esc_attr( (string) ( $args['class'] ?? '' ) ) . '" data-cp-card-slider role="region" aria-roledescription="' . esc_attr__( 'carousel', 'mankai-crm' ) . '" aria-label="' . esc_attr( $label ) . '" data-page-label="' . esc_attr( $page ) . '">';
	echo '<div class="cp-card-slider__track" data-cp-card-slider-track' . $attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes escaped above.
}

/**
 * Closes a slider: the strip, then the arrows and the dots (hidden until the script shows them, and only
 * when there is more than one page).
 *
 * @return void
 */
function mankai_admin_portal_card_slider_close() {
	$prev = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M15 18l-6-6 6-6"/></svg>';
	$next = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M9 18l6-6-6-6"/></svg>';
	echo '</div>';
	echo '<div class="cp-card-slider__nav" data-cp-card-slider-nav hidden>';
	echo '<button type="button" class="cp-card-slider__arrow" data-cp-card-slider-prev aria-label="' . esc_attr__( 'Previous', 'mankai-crm' ) . '">' . $prev . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup.
	echo '<span class="cp-card-slider__dots" data-cp-card-slider-dots></span>';
	echo '<button type="button" class="cp-card-slider__arrow" data-cp-card-slider-next aria-label="' . esc_attr__( 'Next', 'mankai-crm' ) . '">' . $next . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup.
	echo '</div></div>';
}
