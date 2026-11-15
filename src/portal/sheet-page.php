<?php
/**
 * The client's document page: the document itself, exactly as its PDF (the
 * invoice or quote sheet, src/shared/document-sheet.php, in an iframe), and
 * what the client can do with it: pay an invoice (invoice-view-page.php) or
 * answer a quote (quote-view.php).
 *
 * On a wide screen the sheet and the panel are one piece: side by side under
 * one rounded outline, the panel as tall as the sheet, and a line under both
 * (questions, payment history). On a phone they stack, app-like: the sheet
 * edge to edge, that line after it, and the panel last, full width to the
 * bottom of the page; a bar pinned to the bottom of the screen carries the
 * main action down to it (assets/js/portal-sheet-page.js).
 *
 * The frame script (assets/js/invoice-sheet-frame.js) fits the 816px sheet to
 * its column, and on a phone lays it out at the column's width so the
 * sheet's own phone rules stack it (document-sheet.css). Styles:
 * assets/css/portal-sheet-page.css.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The page's stylesheet and scripts. The route renders before wp_head()
 * (managed-route-template.php), ahead of wp_enqueue_scripts, so they are
 * registered here; the `mankai-portal-` prefix keeps them through
 * mankai_portal_strip_theme_assets().
 *
 * @return void
 */
function mankai_portal_sheet_page_enqueue() {
	$css = 'assets/css/portal-sheet-page.css';
	wp_enqueue_style( 'mankai-portal-sheet-page', trailingslashit( MANKAI_PORTAL_URL ) . $css, array(), mankai_portal_get_asset_version( $css, MANKAI_PORTAL_VERSION ) );
	foreach ( array(
		'mankai-portal-sheet-frame' => 'assets/js/invoice-sheet-frame.js',
		'mankai-portal-sheet-page'  => 'assets/js/portal-sheet-page.js',
	) as $handle => $js ) {
		wp_enqueue_script( $handle, trailingslashit( MANKAI_PORTAL_URL ) . $js, array(), mankai_portal_get_asset_version( $js, MANKAI_PORTAL_VERSION ), true );
	}
}

/**
 * The sheet in its frame. srcdoc holds a whole HTML document, so it is encoded
 * once more: esc_attr() alone keeps the entities the sheet already has.
 *
 * @param string $sheet A complete sheet document (mankai_portal_invoice_sheet_html() or mankai_quote_sheet_html(), 'embed').
 * @param string $title The frame's accessible name.
 * @return string
 */
function mankai_portal_sheet_page_frame_html( $sheet, $title ) {
	return '<div class="cp-sheet-page__stage"><div class="cp-sheet-page__paper">'
		. '<iframe class="cp-sheet-page__frame" data-cp-invoice-sheet-frame data-cp-sheet-fluid="600" title="' . esc_attr( $title ) . '" sandbox="allow-same-origin" srcdoc="'
		. esc_attr( htmlspecialchars( (string) $sheet, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) ) . '"></iframe>'
		. '</div></div>';
}

/**
 * The page: the sheet and the panel joined, the foot line under them, and
 * the phone bar.
 *
 * @param array<string,string> $args class (extra class on the page), attrs (extra attributes, already
 *                                  escaped), top (safe HTML above everything, e.g. a payment notice), sheet
 *                                  (mankai_portal_sheet_page_frame_html()), panel (safe HTML), foot (safe HTML
 *                                  for the line under both, '' for none), bar (mankai_portal_sheet_page_bar_html(),
 *                                  or '' for none).
 * @return string
 */
function mankai_portal_sheet_page_html( array $args ) {
	$args  = array_merge(
		array(
			'class' => '',
			'attrs' => '',
			'top'   => '',
			'sheet' => '',
			'panel' => '',
			'foot'  => '',
			'bar'   => '',
		),
		$args
	);
	$class = trim( 'cp-sheet-page ' . $args['class'] );

	return '<div class="' . esc_attr( $class ) . '"' . $args['attrs'] . '>'
		. $args['top']
		. '<div class="cp-sheet-page__cols">'
		. '<div class="cp-sheet-page__doc">' . $args['sheet'] . '</div>'
		. '<div class="cp-sheet-page__side" id="cp-sheet-page-side" tabindex="-1">' . $args['panel'] . '</div>'
		. '</div>'
		. ( '' !== $args['foot'] ? '<div class="cp-sheet-page__foot">' . $args['foot'] . '</div>' : '' )
		. $args['bar']
		. '</div>';
}

/**
 * The bar pinned to the bottom of a phone's screen: what the document asks
 * for and the button that takes the client to the panel. Hidden while the
 * panel is on screen, and on a wide screen, where the panel sits beside the sheet.
 *
 * @param string $label  "Still due", "Quote total".
 * @param string $amount Formatted amount.
 * @param string $button "Pay now", "Review and accept".
 * @return string
 */
function mankai_portal_sheet_page_bar_html( $label, $amount, $button ) {
	return '<div class="cp-sheet-page__bar" data-cp-sheet-page-bar hidden>'
		. '<span class="cp-sheet-page__bar-sum"><span class="cp-sheet-page__bar-label">' . esc_html( $label ) . '</span>'
		. '<span class="cp-sheet-page__bar-amount">' . esc_html( $amount ) . '</span></span>'
		. '<button type="button" class="cp-sheet-page__bar-btn" data-cp-sheet-page-go>' . esc_html( $button ) . '</button>'
		. '</div>';
}
