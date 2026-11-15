<?php
/**
 * The Settings pages the browser draws (route `settings/<page>`, and `settings` for General) and the `settings`
 * resource they read and save through: a page as nodes (src/shell/settings-nodes.php), its words, and its save,
 * which calls the save function the Settings form's own handler calls. The callbacks are in
 * ../resources/settings.php, read only when one of its operations is asked for.
 *
 * Only the pages listed in mankai_app_settings_pages() are registered; every other rail row is a PHP page, which
 * the rail opens with a page load.
 *
 * Listed in ../screens.php. See CONTRACT.md section 4, "How to add a screen".
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_app_screens', 'mankai_app_screen_settings' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_settings' );
add_filter( 'mankai_app_resources', 'mankai_app_resource_import' );
add_filter( 'mankai_app_route_query', 'mankai_app_settings_route_query', 10, 2 );

/**
 * The Settings pages the browser draws, by page slug (`cps_tab`).
 *
 * @return string[]
 */
function mankai_app_settings_pages() {
	$pages = array( 'general', 'portal', 'routing', 'gallery-protection', 'gallery-upsell', 'gallery-shipping', 'invoicing-invoices', 'invoicing-payment-plans', 'invoicing-tax', 'cal-availability', 'cal-location', 'comm-chat', 'testimonials-incentives', 'testimonials-google', 'data-management', 'payments', 'comm-smtp', 'gallery-uploads', 'booking-page', 'login', 'import' );
	return array_merge( $pages, array_keys( mankai_app_settings_module_pages() ) );
}

/**
 * The Settings pages a module adds that the browser draws: page slug => the function that builds the page's nodes
 * (the one its PHP page prints). A page is kept only when it is also one of the pages modules add to the Settings
 * rail (mankai_admin_portal_settings_module_pages()), is not a built-in page, and its builder can be called. With the
 * module absent or unlicensed nothing answers the filter, so the page is a PHP page or no page, as before.
 *
 * @return array<string,callable>
 */
function mankai_app_settings_module_pages() {
	/**
	 * Filters the module Settings pages the browser draws.
	 *
	 * @param array<string,callable> $pages Page slug => nodes builder.
	 */
	$pages = apply_filters( 'mankai_app_settings_module_pages', array() );
	$out   = array();
	foreach ( is_array( $pages ) ? $pages : array() as $slug => $builder ) {
		$slug = sanitize_key( (string) $slug );
		if ( '' !== $slug && is_callable( $builder ) && ! isset( mankai_app_settings_module_page_taken()[ $slug ] ) ) {
			$out[ $slug ] = $builder;
		}
	}
	return $out;
}

/**
 * Built-in page slugs a module page may not take.
 *
 * @return array<string,bool>
 */
function mankai_app_settings_module_page_taken() {
	return array_fill_keys( array( 'general', 'portal', 'login', 'routing', 'booking-page', 'cal-availability', 'cal-location', 'invoicing-invoices', 'invoicing-payment-plans', 'invoicing-tax', 'payments', 'gallery-protection', 'gallery-upsell', 'gallery-shipping', 'gallery-uploads', 'comm-smtp', 'comm-log', 'comm-chat', 'testimonials-incentives', 'testimonials-google', 'import', 'data-management' ), true );
}

/**
 * The page a Settings route opens: `settings` is General, `settings/<page>` that page.
 *
 * @param string $route Route name.
 * @return string Page slug, '' when the route is not a Settings page the browser draws.
 */
function mankai_app_settings_page_of_route( $route ) {
	$parts = explode( '/', (string) $route );
	if ( 'settings' !== $parts[0] || count( $parts ) > 2 ) {
		return '';
	}
	$page = $parts[1] ?? 'general';
	return in_array( $page, mankai_app_settings_pages(), true ) ? $page : '';
}

/**
 * A Settings route's page, as its page load has it in the query (src/shell/router.php sets `cps_tab` from the
 * path), so its shell is drawn with its rail row lit.
 *
 * @param array<string,string> $query Query arguments so far.
 * @param string               $route Route name.
 * @return array<string,string>
 */
function mankai_app_settings_route_query( $query, $route ) {
	$query = is_array( $query ) ? $query : array();
	$parts = explode( '/', (string) $route );
	if ( 'settings' === $parts[0] && 2 === count( $parts ) && '' !== mankai_app_settings_page_of_route( $route ) ) {
		$query['cps_tab'] = $parts[1];
	}
	return $query;
}

/**
 * The Settings screens: one per page the browser draws, all one chunk and the Settings stylesheet bundle.
 *
 * @param array<string,array<string,mixed>> $screens Screens so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_screen_settings( $screens ) {
	return array_merge( is_array( $screens ) ? $screens : array(), mankai_app_settings_routes() );
}

/**
 * The Settings routes this file registers (a family: one module for several routes), each with its screen.
 *
 * @return array<string,array<string,mixed>> Route => screen.
 */
function mankai_app_settings_routes() {
	$screen = array(
		'chunk'     => 'settings',
		'css_route' => 'settings',
		'scripts'   => array( 'settings' ),
		'first'     => array(
			array(
				'id'       => 'page',
				'resource' => 'settings',
				'op'       => 'page',
			),
			array(
				'id'       => 'strings',
				'resource' => 'settings',
				'op'       => 'strings',
			),
		),
	);
	$routes = array( 'settings' => $screen );
	foreach ( mankai_app_settings_pages() as $page ) {
		$routes[ 'settings/' . $page ] = $screen;
	}
	return $routes;
}

/**
 * The `settings` resource: a page, the pages' words, and a page's save.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_settings( $resources ) {
	$resources             = is_array( $resources ) ? $resources : array();
	$manage                = 'mankai_app_settings_may_manage';
	$resources['settings'] = array(
		'file' => dirname( __DIR__ ) . '/resources/settings.php',
		'ops'  => array(
			'page'    => array(
				'callback'   => 'mankai_app_settings_op_page',
				'permission' => $manage,
				'args'       => array( 'cps_tab' => 'key' ),
			),
			'strings' => array(
				'callback'   => 'mankai_app_settings_op_strings',
				'permission' => $manage,
			),
			'save'    => array(
				'callback'   => 'mankai_app_settings_op_save',
				'permission' => $manage,
				'write'      => true,
				'args'       => array(
					'cps_tab' => 'key',
					'fields'  => 'form',
					'version' => 'key',
				),
			),
		),
	);
	return $resources;
}

/**
 * The `import` resource: the clients CSV import's `preview` and `run`, both writes (a request id each), staff only.
 * The callbacks are in ../resources/import.php, read only when one is asked for.
 *
 * @param array<string,array<string,mixed>> $resources Resources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_app_resource_import( $resources ) {
	$resources           = is_array( $resources ) ? $resources : array();
	$manage              = 'mankai_app_import_may_manage';
	$resources['import'] = array(
		'file' => dirname( __DIR__ ) . '/resources/import.php',
		'ops'  => array(
			'preview' => array(
				'callback'   => 'mankai_app_import_op_preview',
				'permission' => $manage,
				'write'      => true,
				'args'       => array( 'csv_text' => 'json' ),
			),
			'run'     => array(
				'callback'   => 'mankai_app_import_op_run',
				'permission' => $manage,
				'write'      => true,
				'args'       => array(
					'token'      => 'text',
					'mapping'    => 'json',
					'email_mode' => 'key',
					'offset'     => 'int',
				),
			),
		),
	);
	return $resources;
}
