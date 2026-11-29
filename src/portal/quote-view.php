<?php
/**
 * Client portal quotes: the quotes list shortcode and one quote (route
 * quote_view, [mankai_quote_view]).
 *
 * The page is the quote itself, the same sheet as its PDF
 * (features/quotes/sheet-html.php), joined to a panel beside it (under it on
 * a phone): where the quote stands, its total, the add-ons to tick, and the
 * client's answer: accept, ask for changes, or decline
 * (quote-view-answer.php, quote-view-parts.php, assets/js/quote-portal.js).
 * Ticking an add-on stores the choice and sends back the redrawn sheet and
 * totals (quote-view-ajax.php). The frame is the client document page
 * (sheet-page.php). Styles: assets/css/portal-quote.css.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/shared/ui-markup.php';

/**
 * The quote page's stylesheet, after the portal's own (portal.css, and the
 * phone app's portal-pwa.css) that it builds on. The `cp-portal-` prefix
 * keeps it (and the page script) through mankai_portal_strip_theme_assets().
 *
 * @return void
 */
function mankai_quote_portal_enqueue_style() {
	if ( ! function_exists( 'mankai_portal_should_enqueue_frontend_assets' ) || ! mankai_portal_should_enqueue_frontend_assets() ) {
		return;
	}
	$rel  = 'assets/css/portal-quote.css';
	$deps = array();
	foreach ( array( 'mankai-portal-frontend-style', 'mankai-portal-home', 'mankai-portal-pwa' ) as $handle ) {
		if ( wp_style_is( $handle, 'enqueued' ) ) {
			$deps[] = $handle;
		}
	}
	wp_enqueue_style( 'mankai-portal-quote', trailingslashit( MANKAI_PORTAL_URL ) . $rel, $deps, mankai_portal_get_asset_version( $rel, MANKAI_PORTAL_VERSION ) );
}
add_action( 'wp_enqueue_scripts', 'mankai_quote_portal_enqueue_style', 1000 );

/**
 * Enqueue the page script (in the footer) with its data
 * (window.mankaiQuotePortal). The page renders before wp_head(), ahead of
 * wp_enqueue_scripts, so the script is registered here, not on that hook.
 *
 * @return void
 */
function mankai_quote_portal_enqueue_script() {
	$js = 'assets/js/quote-portal.js';
	wp_enqueue_script( 'mankai-portal-quote', trailingslashit( MANKAI_PORTAL_URL ) . $js, array(), mankai_portal_get_asset_version( $js, MANKAI_PORTAL_VERSION ), true );
	wp_localize_script(
		'mankai-portal-quote',
		'mankaiQuotePortal',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'mankai_quote_portal' ),
			'i18n'    => array(
				'genericError'  => __( 'Something went wrong. Please try again.', 'mankai-crm' ),
				'accepting'     => __( 'Accepting…', 'mankai-crm' ),
				'submitting'    => __( 'Submitting…', 'mankai-crm' ),
				'accepted'      => __( 'Quote accepted. Taking you to your session…', 'mankai-crm' ),
				'acceptFailed'  => __( 'The quote could not be accepted.', 'mankai-crm' ),
				'yesAccept'     => __( 'Yes, accept quote', 'mankai-crm' ),
				'declined'      => __( 'Quote declined.', 'mankai-crm' ),
				'declineFailed' => __( 'Could not decline the quote.', 'mankai-crm' ),
				'yesDecline'    => __( 'Yes, decline quote', 'mankai-crm' ),
				'describe'      => __( 'Please describe the changes you need.', 'mankai-crm' ),
				'requestSent'   => __( 'Your request has been sent.', 'mankai-crm' ),
				'updateNote'    => __( 'Please send me an updated quote.', 'mankai-crm' ),
				'requestFailed' => __( 'Request failed.', 'mankai-crm' ),
				'submitRequest' => __( 'Send request', 'mankai-crm' ),
				'updating'      => __( 'Updating your total…', 'mankai-crm' ),
				/* translators: %s: the new total */
				'updated'       => __( 'Total updated: %s', 'mankai-crm' ),
				'chooseFailed'  => __( 'Your choice could not be saved. Please try again.', 'mankai-crm' ),
			),
		)
	);
}

/**
 * Whether quote view should flatten for the PWA surface.
 *
 * @return bool
 */
function mankai_portal_qv_is_pwa_surface() {
	return function_exists( 'mankai_portal_pwa_is_surface' ) && mankai_portal_pwa_is_surface();
}

/**
 * Portal URL + label for the job created from an approved quote.
 * Uses converted post type (resolved kind), not quote_mode.
 *
 * @param array<string,mixed>|null $quote     Quote row.
 * @param int                      $entity_id Converted session/project ID.
 * @return array{url:string,label:string,kind:string}
 */
function mankai_quote_portal_converted_job_link( $quote, $entity_id = 0 ) {
	$entity_id = absint( $entity_id );
	if ( $entity_id < 1 && is_array( $quote ) ) {
		$entity_id = absint( $quote['converted_to'] ?? 0 );
	}
	$kind = function_exists( 'mankai_quote_conversion_resolved_kind' )
		? (string) mankai_quote_conversion_resolved_kind( is_array( $quote ) ? $quote : null, $entity_id )
		: '';
	$out  = array(
		'url'   => '',
		'label' => '',
		'kind'  => $kind,
	);
	if ( $entity_id < 1 || ! function_exists( 'mankai_portal_get_portal_route_url' ) ) {
		return $out;
	}
	if ( 'session' === $kind ) {
		$base         = (string) mankai_portal_get_portal_route_url( 'session_view' );
		$out['url']   = $base ? (string) add_query_arg( 'session_id', $entity_id, $base ) : '';
		$out['label'] = __( 'Open Session', 'mankai-crm' );
		return $out;
	}
	// A quote converted to a Project before the removal keeps its record, but
	// the portal route it used to open no longer exists, so it offers no CTA.
	return $out;
}

add_shortcode( 'mankai_quotes_list', 'mankai_quote_portal_list_shortcode' );

/**
 * [mankai_quotes_list]: the client's quotes, in the documents hub.
 *
 * @return string
 */
function mankai_quote_portal_list_shortcode() {
	mankai_portal_set_active_route_hint( 'quotes' );
	if ( ! is_user_logged_in() ) {
		return '';
	}
	if ( ! function_exists( 'mankai_portal_render_unified_documents_hub' ) ) {
		return '';
	}
	return mankai_portal_render_unified_documents_hub( 'quotes' );
}

add_shortcode( 'mankai_quote_view', 'mankai_quote_portal_view_shortcode' );

/**
 * [mankai_quote_view]: one quote, for the client it was sent to (or staff
 * previewing it). Opening it counts as the client's view.
 *
 * @return string
 */
function mankai_quote_portal_view_shortcode() {
	mankai_portal_set_active_route_hint( 'quote_view' );
	if ( ! is_user_logged_in() ) {
		return '';
	}

	$quote_id = mankai_request_get_int( 'quote_id' ); // A page view; who may see the quote is checked below.
	$quote    = $quote_id && function_exists( 'mankai_quote_get' ) ? mankai_quote_get( $quote_id ) : null;
	$problem  = mankai_quote_portal_view_problem( $quote_id, $quote );
	if ( '' !== $problem ) {
		return mankai_portal_wrap_portal( '<div class="cp-quote-view-page"><p class="cp-quote-view-page__lead cp-muted">' . esc_html( $problem ) . '</p></div>', 0, 'quote_view' );
	}

	if ( mankai_quote_record_view( $quote_id, get_current_user_id() ) ) {
		$quote = mankai_quote_get( $quote_id );
	}
	mankai_quote_portal_enqueue_script();
	if ( function_exists( 'mankai_portal_sheet_page_enqueue' ) ) {
		mankai_portal_sheet_page_enqueue();
	}

	ob_start();
	mankai_quote_portal_echo_page( mankai_quote_portal_context( $quote ) );
	$inner = (string) ob_get_clean();
	return mankai_portal_wrap_portal( $inner, $quote_id, 'quote_view' );
}

/**
 * Why the quote can't be shown, in words; '' when it can. A draft, or a quote
 * a newer one replaced, is never shown to the client.
 *
 * @param int                      $quote_id Requested quote ID.
 * @param array<string,mixed>|null $quote    mankai_quote_get() row.
 * @return string
 */
function mankai_quote_portal_view_problem( $quote_id, $quote ) {
	if ( ! $quote_id ) {
		return __( 'No quote was selected. Choose a quote from your list to view it here.', 'mankai-crm' );
	}
	if ( ! $quote ) {
		return __( 'We could not find that quote. It may have been removed.', 'mankai-crm' );
	}
	if ( ! mankai_portal_user_can_view_quote( $quote_id ) ) {
		return absint( $quote['client_user_id'] ?? 0 ) === get_current_user_id()
			? __( 'This quote is no longer available. The studio may have sent you a newer one.', 'mankai-crm' )
			: __( 'You do not have access to this quote. Please contact support.', 'mankai-crm' );
	}
	return '';
}

/**
 * What the quote page shows, worked out once.
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @return array<string,mixed>
 */
function mankai_quote_portal_context( array $quote ) {
	$status    = mankai_quote_display_status( $quote );
	$is_client = mankai_quote_client_may_answer( $quote, get_current_user_id() );
	$is_pwa    = mankai_portal_qv_is_pwa_surface();

	return array(
		'quote'      => $quote,
		'id'         => (int) $quote['id'],
		'status'     => $status,
		'business'   => mankai_quote_portal_studio_name(),
		'is_pwa'     => $is_pwa,
		'totals'     => mankai_quote_totals( $quote ),
		'currency'   => mankai_quote_currency( $quote ),
		'is_client'  => $is_client,
		'can_choose' => $is_client && in_array( $status, array( 'sent', 'viewed' ), true ),
		'act_state'  => mankai_quote_portal_act_state( $status ),
	);
}

/**
 * The studio's name as the quote sheet prints it (its "Quote from" line), so
 * the panel and the sheet beside it never name the studio differently; the
 * portal's brand name, then the site title, when the sheet has none.
 *
 * @return string
 */
function mankai_quote_portal_studio_name() {
	$issuer = function_exists( 'mankai_portal_invoice_document_get_issuer' ) ? (array) mankai_portal_invoice_document_get_issuer() : array();
	$name   = trim( (string) ( $issuer['name'] ?? '' ) );
	if ( '' !== $name ) {
		return $name;
	}
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$shell    = is_array( $settings['shell'] ?? null ) ? $settings['shell'] : array();
	return function_exists( 'mankai_portal_get_resolved_shell_brand_text' ) ? mankai_portal_get_resolved_shell_brand_text( $shell ) : (string) get_bloginfo( 'name' );
}

/**
 * The quote sheet, the same document as the PDF, for the page's frame. Its
 * note under the add-ons fits a page where they are ticked right beside it,
 * and, once the quote is answered or has run out, only says they aren't in
 * the total.
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @return string
 */
function mankai_quote_portal_sheet_html( array $quote ) {
	$open                  = in_array( mankai_quote_display_status( $quote ), array( 'draft', 'sent', 'viewed' ), true );
	$model                 = mankai_quote_sheet_model_from_quote( $quote, false );
	$model['options_note'] = $open ? __( 'Not in the total. Add any you’d like before you accept.', 'mankai-crm' ) : __( 'Not in the total.', 'mankai-crm' );
	return mankai_quote_sheet_html( $model, 'embed' );
}

/**
 * Which answer card the quote gets, from its shown status.
 *
 * @param string $status mankai_quote_display_status().
 * @return string reply|expired|approved|changes|declined, or '' (a draft or replaced quote staff are previewing).
 */
function mankai_quote_portal_act_state( $status ) {
	$map = array(
		'sent'              => 'reply',
		'viewed'            => 'reply',
		'expired'           => 'expired',
		'approved'          => 'approved',
		'changes_requested' => 'changes',
		'declined'          => 'declined',
	);
	return $map[ $status ] ?? '';
}

/**
 * The page: the quote sheet (the PDF's own document) joined to the panel
 * (quote-view-answer.php) in the client document frame (sheet-page.php), the
 * questions line under both, and the bar that carries the answer down on a phone.
 *
 * @param array<string,mixed> $ctx mankai_quote_portal_context().
 * @return void
 */
function mankai_quote_portal_echo_page( array $ctx ) {
	$title = trim( (string) ( $ctx['quote']['title'] ?? '' ) );
	/* translators: %s: the quote's title */
	$name = '' !== $title ? sprintf( __( 'Quote: %s', 'mankai-crm' ), $title ) : __( 'Your quote', 'mankai-crm' );

	ob_start();
	mankai_quote_portal_echo_panel( $ctx );
	$panel = ob_get_clean();

	mankai_portal_print_ui_markup(
		mankai_portal_sheet_page_html(
			array(
				'class' => 'cp-quote-view-page' . ( $ctx['is_pwa'] ? ' cp-quote-view-page--pwa' : '' ),
				// The version of the terms drawn here goes back with Accept (quote-view-ajax.php).
				'attrs' => ' data-cp-quote-id="' . esc_attr( (string) $ctx['id'] ) . '" data-cpq-version="' . esc_attr( mankai_quote_client_version( $ctx['quote'] ) ) . '"',
				'top'   => mankai_quote_portal_back_html( $ctx ) . '<h1 class="screen-reader-text">' . esc_html( $name ) . '</h1>',
				'sheet' => mankai_portal_sheet_page_frame_html( mankai_quote_portal_sheet_html( $ctx['quote'] ), $name ),
				'panel' => $panel,
				'foot'  => mankai_quote_portal_foot_html( $ctx ),
				'bar'   => mankai_quote_portal_bar_html( $ctx ),
			)
		)
	);
}

/**
 * Back to the quotes list (hidden under the Close header and in the phone app).
 *
 * @param array<string,mixed> $ctx mankai_quote_portal_context().
 * @return string
 */
function mankai_quote_portal_back_html( array $ctx ) {
	$back_url = function_exists( 'mankai_portal_hub_return_url' ) ? mankai_portal_hub_return_url( 'quote_view', $ctx['id'] ) : '';
	if ( '' === $back_url || ! function_exists( 'mankai_portal_render_back_link' ) ) {
		return '';
	}
	return '<div class="cp-quote-view-page-back">'
		. mankai_portal_render_back_link(
			esc_html__( '← Back to Quotes', 'mankai-crm' ),
			$back_url,
			array(
				'wrap'   => false,
				'return' => true,
			)
		)
		. '</div>';
}
