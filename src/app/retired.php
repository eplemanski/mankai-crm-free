<?php
/**
 * Retired routes: staff pages whose old PHP page is deleted, so the browser-drawn screen is the only page they have.
 *
 * A retired route is always on. Nothing turns it back to a PHP page: not `mankai_app=0` in the address, not the stored
 * list `mankai_app_routes`, not the site's off switch, not a callback on the `mankai_app_route_is_on` filter
 * (mankai_app_retired_keep_on() answers that filter last). Its entry in the route map names
 * mankai_app_retired_page() instead of the deleted callback, so the only times the door still calls the route's
 * callback, it prints a card that says why the page cannot be shown and offers a Reload:
 *  - the person is not staff (the screen is for staff only, as the PHP page was);
 *  - the build is not on disk (a zip without assets/js/dist/app/, an update that did not finish).
 * In the browser, a screen that cannot start (its chunk does not load, its first answer fails and it draws nothing)
 * shows the same card (assets/js/src/app/shell/fallback.js) instead of reloading to the PHP page, and the
 * `<noscript>` of the mount says JavaScript is needed instead of linking to the PHP page.
 *
 * The card is the "Page not found" card's markup and classes (mankai_admin_portal_not_found_content()).
 *
 * A route joins mankai_app_retired_routes() in the batch that deletes its old page, never before.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The screens whose old PHP page is gone, by screen name (as mankai_app_screens() keys them).
 *
 * The `mankai_app_retired_routes` filter can add names (the tests' made-up screens); it cannot take away the code's own.
 *
 * @return string[]
 */
function mankai_app_retired_routes() {
	$code  = array(
		'activity',
		'calendar',
		'conversations',
		'coupons',
		'doc-templates',
		'email-customizer',
		'expenses',
		'forms',
		'galleries',
		'gift-cards',
		'invoices',
		'money-review',
		'payment-records',
		'print-orders',
		'print-products',
		'quick-emails',
		'quotes',
		'session-type-archive',
		'session-type-categories',
		'session-types',
		'tasks',
		'website-analytics',
		'website-blog',
		'website-blog-archives',
		'website-blog-categories',
		'website-public-galleries',
		'website-public-galleries-archives',
		'website-public-galleries-categories',
		'website-session-offerings',
		'website-session-offerings-archives',
		'website-session-offerings-categories',
		'website-testimonials',
		'workflows',
	);
	$added = apply_filters( 'mankai_app_retired_routes', array() );
	$names = array();
	foreach ( array_merge( $code, is_array( $added ) ? $added : array() ) as $name ) {
		$name = mankai_app_route_name( $name );
		if ( '' !== $name ) {
			$names[ $name ] = true;
		}
	}
	return array_keys( $names );
}

/**
 * Whether a route of the shell (or a screen name) is retired: its screen is in mankai_app_retired_routes().
 *
 * @param string $route Route slug or screen name.
 * @return bool
 */
function mankai_app_route_retired( $route ) {
	$screen = mankai_app_screen_of_route( $route );
	return '' !== $screen && in_array( $screen, mankai_app_retired_routes(), true );
}

/**
 * The `mankai_app_route_is_on` filter's last answer: a retired route with a registered screen is on, whatever was
 * asked before.
 *
 * @param bool   $on    The answer so far.
 * @param string $route Route name.
 * @return bool
 */
function mankai_app_retired_keep_on( $on, $route ) {
	if ( in_array( mankai_app_route_name( $route ), mankai_app_retired_routes(), true ) && isset( mankai_app_screens()[ mankai_app_route_name( $route ) ] ) ) {
		return true;
	}
	return (bool) $on;
}
add_filter( 'mankai_app_route_is_on', 'mankai_app_retired_keep_on', PHP_INT_MAX, 2 );

/**
 * Why the browser cannot draw a retired route for this request, in the person's words.
 *
 * @return array{title:string,text:string,button:string,href:string}
 */
function mankai_app_retired_reason() {
	if ( ! mankai_app_is_staff() ) {
		return array(
			'title'  => __( 'You cannot open this page', 'mankai-crm' ),
			'text'   => __( 'This page is for the people who manage the studio. Ask the site owner if you need it.', 'mankai-crm' ),
			'button' => __( 'Go to dashboard', 'mankai-crm' ),
			'href'   => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( '' ) : admin_url( 'admin.php?page=mankai' ),
		);
	}
	return array(
		'title'  => __( 'This page could not be loaded.', 'mankai-crm' ),
		'text'   => __( 'Some of Mankai\'s files are missing. Update or reinstall the plugin, then reload this page.', 'mankai-crm' ),
		'button' => __( 'Reload', 'mankai-crm' ),
		'href'   => remove_query_arg( 'mankai_app', mankai_request_server_uri() ),
	);
}

/**
 * A card in the "Page not found" card's markup and classes: a title, a plain reason, and one button.
 *
 * @param string $title  Title.
 * @param string $text   The reason.
 * @param string $button The button's words ('' for none).
 * @param string $href   Where the button goes.
 * @return string Escaped markup.
 */
function mankai_app_fallback_card( $title, $text, $button = '', $href = '' ) {
	$html  = '<div class="cp-ap-portal-404 cp-app-fallback"><div class="crm-page-head crm-page-head--stack">';
	$html .= '<h1 class="crm-page-head__title">' . esc_html( $title ) . '</h1></div>';
	$html .= '<div class="crm-empty cp-ap-portal-404__empty" role="alert"><p class="crm-empty__text">' . esc_html( $text ) . '</p>';
	if ( '' !== $button ) {
		$html .= '<a class="crm-btn crm-btn--primary cp-ap-portal-404__cta" href="' . esc_url( $href ) . '">' . esc_html( $button ) . '</a>';
	}
	return $html . '</div></div>';
}

/**
 * The route map's callback for a retired route: the door calls it only when the browser cannot draw the route for
 * this request (mankai_app_route_draws() said no), so it prints why.
 *
 * @return void
 */
function mankai_app_retired_page() {
	$why = mankai_app_retired_reason();
	echo mankai_app_fallback_card( $why['title'], $why['text'], $why['button'], $why['href'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part is escaped in mankai_app_fallback_card().
}

/**
 * The `<noscript>` card of a retired route's mount: the page needs JavaScript; there is no other page to link to.
 *
 * @return string Escaped markup.
 */
function mankai_app_retired_noscript() {
	return '<noscript>' . mankai_app_fallback_card(
		__( 'This page needs JavaScript', 'mankai-crm' ),
		__( 'Turn on JavaScript in your browser, then reload this page.', 'mankai-crm' )
	) . '</noscript>';
}
