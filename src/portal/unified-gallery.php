<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/gallery-page-parts.php';
require_once __DIR__ . '/gallery-protection.php';
require_once __DIR__ . '/gallery-upsell.php';
require_once __DIR__ . '/unified-gallery-data.php';
require_once __DIR__ . '/unified-gallery-sections.php';

/**
 * Whether the unified gallery should flatten for the PWA surface.
 *
 * @return bool
 */
function mankai_portal_ug_is_pwa_surface() {
	return function_exists( 'mankai_portal_pwa_is_surface' ) && mankai_portal_pwa_is_surface();
}

/**
 * The client gallery page (Pixieset-inspired): picking, the photo viewer, downloads and print
 * ordering in one place. Public share links get the same page, view only.
 *
 * @return string HTML.
 */
function mankai_portal_render_unified_gallery_page() {
	if ( function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'portal/gallery-view.php' );
	}
	$req = mankai_portal_ug_resolve_request();
	if ( array_key_exists( 'end', $req ) ) {
		return $req['end'];
	}
	$gate = mankai_portal_ug_gate( $req );
	if ( array_key_exists( 'end', $gate ) ) {
		return $gate['end'];
	}
	$page = mankai_portal_ug_page_data( $req, $gate );

	// ── Build HTML ───────────────────────────────────────────
	$html = mankai_portal_ug_print_confirm_html();

	$html .= mankai_portal_gallery_extras_paid_toast( $page['gallery_id'], $page['total_count'] ) . mankai_portal_gallery_view_only_notice( $page['gallery'], $page['expired'], $page['is_public_access'] );

	// The page's CSS is assets/css/portal-gallery.css (mankai_portal_unified_gallery_enqueue_style()).
	$html .= 'on' === $page['protect'] ? mankai_portal_gallery_protect_print_note() : ''; // First, so a printout starts with it.

	$html .= mankai_portal_ug_hero_html( $page );
	$html .= mankai_portal_ug_cmdbar_html( $page );
	$html .= mankai_portal_ug_panel_html( $page );
	$html .= mankai_portal_ug_overlays_html( $page );

	mankai_portal_ug_enqueue( $page );

	return mankai_portal_ug_finish( $html, $page );
}

// Removed (audit A6-48): cp_portal_unified_deliverables_section(), cp_portal_unified_orders_section() - no references.

// ─────────────────────────────────────────────────────────────
// Helper: Cart drawer HTML
// ─────────────────────────────────────────────────────────────
/**
 * The print cart drawer: the prints added, the shipping address and checkout.
 *
 * @param string $protect Photo protection for this viewer (mankai_portal_gallery_protection_for_viewer()).
 * @return string
 */
function mankai_portal_unified_cart_html( $protect = '' ) {
	$_gw        = function_exists( 'mankai_portal_get_active_gateway' ) ? mankai_portal_get_active_gateway() : 'paypal';
	$_gw_lbl    = 'stripe' === $_gw ? __( 'Checkout with Card', 'mankai-crm' ) : __( 'Checkout with PayPal', 'mankai-crm' );
	$_gw_cls    = 'stripe' === $_gw ? ' cp-ug-cart-checkout--stripe' : '';
	$_tax_label = function_exists( 'mankai_portal_get_sales_tax_label' ) ? mankai_portal_get_sales_tax_label() : __( 'Sales tax', 'mankai-crm' );

	$user_id = get_current_user_id();
	$addr    = is_array( get_user_meta( $user_id, '_mankai_portal_shipping_address', true ) ) ? get_user_meta( $user_id, '_mankai_portal_shipping_address', true ) : array();

	$ship_settings = get_option( 'mankai_portal_print_shipping', array() );
	$ship_mode     = isset( $ship_settings['mode'] ) ? sanitize_key( $ship_settings['mode'] ) : 'direct';
	$ship_note     = isset( $ship_settings['client_note'] ) ? (string) $ship_settings['client_note'] : '';

	if ( ! $ship_note ) {
		$ship_note = ( 'intercept' === $ship_mode )
			? __( 'Your prints will be quality-checked by your photographer before being shipped to you.', 'mankai-crm' )
			: __( 'Your prints will be shipped directly to the address below.', 'mankai-crm' );
	}

	$html  = '<div class="cp-ug-cart-backdrop" id="cp-ug-cart-backdrop" hidden></div>';
	$html .= '<div class="cp-ug-cart-drawer is-empty" id="cp-ug-cart-drawer"' . mankai_portal_gallery_protect_attr( $protect ) . ' hidden>';
	$html .= '<div class="cp-ug-cart-hd"><div><p class="cp-ug-cart-title">' . esc_html__( 'Your cart', 'mankai-crm' ) . '</p><p class="cp-ug-cart-note">' . esc_html__( 'Review your print selections.', 'mankai-crm' ) . '</p></div>';
	$html .= '<button class="cp-ug-cart-close" id="cp-ug-cart-close-btn" type="button" aria-label="' . esc_attr__( 'Close', 'mankai-crm' ) . '"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button></div>';
	$html .= '<template id="cp-ug-cart-empty-tpl"><div class="cp-ug-cart-empty"><p class="cp-ug-cart-empty__title">' . esc_html__( 'Nothing in your cart', 'mankai-crm' ) . '</p><p class="cp-ug-cart-empty__hint">' . esc_html__( 'Prints you add will show up here.', 'mankai-crm' ) . '</p></div></template>';
	$html .= '<div class="cp-ug-cart-items" id="cp-ug-cart-items"></div>';

	$html .= '<div class="cp-ug-cart-shipping" id="cp-ug-cart-shipping">';
	$html .= '<div class="cp-ug-cart-ship-note">';
	$html .= '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>';
	$html .= '<span>' . esc_html( $ship_note ) . '</span></div>';
	$html .= '<div class="cp-ug-cart-ship-label">' . esc_html__( 'Shipping address', 'mankai-crm' ) . ' <span class="cp-ug-required" aria-hidden="true">*</span></div>';
	// A11Y-004: placeholders are not programmatic labels. Every field carries an explicit
	// aria-label and an autocomplete token so screen readers and browser autofill work.
	$html .= '<input type="text" class="cp-ug-ship-input" id="cp-ug-ship-line1" name="ship_line1" autocomplete="address-line1" aria-label="' . esc_attr__( 'Address line 1', 'mankai-crm' ) . '" placeholder="' . esc_attr__( 'Address line 1', 'mankai-crm' ) . '" value="' . esc_attr( $addr['line1'] ?? '' ) . '" required />';
	$html .= '<input type="text" class="cp-ug-ship-input" id="cp-ug-ship-line2" name="ship_line2" autocomplete="address-line2" aria-label="' . esc_attr__( 'Apartment or suite (optional)', 'mankai-crm' ) . '" placeholder="' . esc_attr__( 'Apt, suite (optional)', 'mankai-crm' ) . '" value="' . esc_attr( $addr['line2'] ?? '' ) . '" />';
	$html .= '<div class="cp-ug-ship-grid">';
	$html .= '<input type="text" class="cp-ug-ship-input" id="cp-ug-ship-city" name="ship_city" autocomplete="address-level2" aria-label="' . esc_attr__( 'City', 'mankai-crm' ) . '" placeholder="' . esc_attr__( 'City', 'mankai-crm' ) . '" value="' . esc_attr( $addr['city'] ?? '' ) . '" required />';
	$html .= '<input type="text" class="cp-ug-ship-input" id="cp-ug-ship-state" name="ship_state" autocomplete="address-level1" aria-label="' . esc_attr__( 'State or province', 'mankai-crm' ) . '" placeholder="' . esc_attr__( 'State', 'mankai-crm' ) . '" value="' . esc_attr( $addr['state'] ?? '' ) . '" required />';
	$html .= '</div>';
	$html .= '<div class="cp-ug-ship-grid">';
	$html .= '<input type="text" class="cp-ug-ship-input" id="cp-ug-ship-zip" name="ship_zip" autocomplete="postal-code" aria-label="' . esc_attr__( 'ZIP or postal code', 'mankai-crm' ) . '" placeholder="' . esc_attr__( 'ZIP code', 'mankai-crm' ) . '" value="' . esc_attr( $addr['zip'] ?? '' ) . '" required />';
	$html .= '<input type="text" class="cp-ug-ship-input" id="cp-ug-ship-country" name="ship_country" autocomplete="country-name" aria-label="' . esc_attr__( 'Country', 'mankai-crm' ) . '" placeholder="' . esc_attr__( 'Country', 'mankai-crm' ) . '" value="' . esc_attr( $addr['country'] ?? '' ) . '" required />';
	$html .= '</div>';
	$html .= '<div class="cp-ug-ship-error" id="cp-ug-ship-error" hidden>' . esc_html__( 'Please fill in all required shipping fields before checkout.', 'mankai-crm' ) . '</div>';
	$html .= '</div>';

	$_cart_sym = function_exists( 'mankai_portal_get_currency_symbol' ) ? mankai_portal_get_currency_symbol() : '$';
	$html     .= '<div class="cp-ug-cart-footer">';
	$html     .= '<div class="cp-ug-cart-subtotal-row" id="cp-ug-cart-subtotal-row"><span>' . esc_html__( 'Subtotal', 'mankai-crm' ) . '</span><span id="cp-ug-cart-subtotal">' . esc_html( $_cart_sym ) . '0.00</span></div>';
	$html     .= '<div class="cp-ug-cart-tax-row" id="cp-ug-cart-tax-row" hidden><span id="cp-ug-cart-tax-label">' . esc_html( $_tax_label ) . '</span><span id="cp-ug-cart-tax">' . esc_html( $_cart_sym ) . '0.00</span></div>';
	$html     .= '<div class="cp-ug-cart-total-row"><span>' . esc_html__( 'Order total', 'mankai-crm' ) . '</span>';
	$html     .= '<span class="cp-ug-cart-total" id="cp-ug-cart-total">' . esc_html( $_cart_sym ) . '0.00</span></div>';
	$html     .= '<button class="cp-ug-cart-checkout' . $_gw_cls . '" id="cp-ug-cart-checkout" type="button"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg> ' . esc_html( $_gw_lbl ) . '</button>';
	$html     .= '</div></div>';
	$html     .= '<button class="cp-ug-cart-fab" id="cp-ug-cart-fab" hidden type="button" aria-label="' . esc_attr__( 'Cart', 'mankai-crm' ) . '"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg><span id="cp-ug-cart-fab-count">0</span></button>';

	return $html;
}

/**
 * The gallery page's stylesheet (assets/css/portal-gallery.css), on the gallery_view route only.
 * It used to be printed inline by this file.
 *
 * @return void
 */
function mankai_portal_unified_gallery_enqueue_style() {
	$context = function_exists( 'mankai_portal_get_current_managed_route_context' ) ? mankai_portal_get_current_managed_route_context() : array();
	if ( 'gallery_view' !== sanitize_key( (string) ( $context['route_key'] ?? '' ) ) ) {
		return;
	}
	$rel = 'assets/css/portal-gallery.css';
	wp_enqueue_style(
		'mankai-portal-gallery',
		trailingslashit( MANKAI_PORTAL_URL ) . $rel,
		wp_style_is( 'mankai-portal-frontend-style', 'registered' ) ? array( 'mankai-portal-frontend-style' ) : array(),
		function_exists( 'mankai_portal_get_asset_version' ) ? mankai_portal_get_asset_version( $rel, MANKAI_PORTAL_VERSION ) : MANKAI_PORTAL_VERSION
	);
}
add_action( 'wp_enqueue_scripts', 'mankai_portal_unified_gallery_enqueue_style', 1000 );

/*
 * Removed (2026-10): cp_portal_unified_gallery_watermark_style() and the .cp-gv-wm-overlay element
 * it styled. The page drew the mark over the photo in CSS whether or not the file under it was
 * stamped, so a clean file looked protected. The mark is now in every file a client is sent
 * (galleries/watermark-serve.php). Its only callers were this page's tiles and viewer.
 */
