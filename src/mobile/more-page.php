<?php
/**
 * The phone app's More page (route `more`, the bar's fifth place): who is signed in and the studio, then
 * the pages the bar does not hold, then the account and the way out. The rows are the bar's own list
 * (mankai_mobile_more_items(), src/mobile/dock.php), so a module's page appears here through the
 * mankai_mobile_more_items filter and nowhere else.
 *
 * The route exists on the phone surface only (mankai_admin_portal_mobile_more_route(),
 * src/shell/mobile-surface.php, adds it: a request's route is looked up before this file loads).
 * Markup: partials/more/index.php. Look: assets/css/mobile/mobile-07-entity-profile.css, "MORE PAGE".
 *
 * Plugs in through mankai_admin_portal_mobile_renderers. Loaded from bootstrap.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_admin_portal_mobile_renderers', 'mankai_mobile_more_page_renderer' );

/**
 * Add the More phone page.
 *
 * @param array<string,array<string,string>> $renderers Route => data_prep, render.
 * @return array<string,array<string,string>>
 */
function mankai_mobile_more_page_renderer( $renderers ) {
	$renderers                               = is_array( $renderers ) ? $renderers : array();
	$renderers[ mankai_mobile_more_route() ] = array(
		'data_prep' => 'mankai_mobile_data_more',
		'render'    => 'mankai_mobile_render_more',
	);
	return $renderers;
}

/**
 * The first letters of a name's first two words, for a mark where there is no picture.
 *
 * @param string $name A name.
 * @return string One or two capital letters, or ''.
 */
function mankai_mobile_more_initials( $name ) {
	$words = preg_split( '/[^\p{L}\p{N}]+/u', (string) $name, -1, PREG_SPLIT_NO_EMPTY );
	$out   = '';
	foreach ( array_slice( is_array( $words ) ? $words : array(), 0, 2 ) as $word ) {
		$out .= function_exists( 'mb_substr' ) ? mb_substr( $word, 0, 1 ) : substr( $word, 0, 1 );
	}
	return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $out ) : strtoupper( $out );
}

/**
 * The page's data: the person, the studio, the rows, the account page and the way out.
 *
 * @param string $route_slug   Raw route.
 * @param array  $route_config Resolved route config.
 * @return array<string,mixed>
 */
function mankai_mobile_data_more( $route_slug, $route_config ) {
	unset( $route_slug, $route_config );
	$user       = wp_get_current_user();
	$mods       = function_exists( 'mankai_mobile_work_modules' ) ? mankai_mobile_work_modules() : array( 'sessions' => false );
	$dock_items = function_exists( 'mankai_admin_portal_get_dock_nav_items' ) ? (array) mankai_admin_portal_get_dock_nav_items( ! empty( $mods['sessions'] ) ) : array();
	$home       = mankai_admin_portal_url( '', array( 'cp_surface' => 'mobile' ) );
	$studio     = function_exists( 'mankai_portal_get_studio_name' ) ? trim( (string) mankai_portal_get_studio_name() ) : '';
	$studio     = '' !== $studio ? $studio : trim( (string) get_bloginfo( 'name' ) );
	return array(
		'route_slug'  => mankai_mobile_more_route(),
		'user'        => $user,
		'name'        => trim( (string) $user->display_name ),
		'email'       => (string) $user->user_email,
		'studio'      => $studio,
		'studio_mark' => mankai_mobile_more_initials( $studio ),
		'site'        => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
		'items'       => mankai_mobile_more_items( $dock_items ),
		'account_url' => mankai_admin_portal_url( 'account-settings', array( 'cp_surface' => 'mobile' ) ),
		'logout_url'  => wp_logout_url( $home ),
	);
}

/**
 * The page.
 *
 * @param string $route_slug Raw route.
 * @param array  $data       From mankai_mobile_data_more().
 * @return void
 */
function mankai_mobile_render_more( $route_slug, $data ) {
	unset( $route_slug );
	mankai_mobile_partial( 'more/index', is_array( $data ) ? $data : array() );
}

/**
 * One row of the More page's list: a solid color tile with the icon, the name, a count when there is one,
 * a chevron.
 *
 * @param array<string,mixed> $item A row from mankai_mobile_more_items().
 * @return void
 */
function mankai_mobile_more_row( array $item ) {
	echo '<li class="cpm-more__row">';
	echo '<a class="cpm-more__item" href="' . esc_url( (string) $item['url'] ) . '">';
	echo '<span class="cpm-more__tile cpm-more__tile--' . esc_attr( (string) $item['tone'] ) . '" aria-hidden="true">';
	mankai_mobile_print_icon( (string) $item['icon'], 20 );
	echo '</span>';
	echo '<span class="cpm-more__label">' . esc_html( (string) $item['label'] ) . '</span>';
	if ( (int) $item['badge'] > 0 ) {
		echo '<span class="cpm-more__badge">' . esc_html( (int) $item['badge'] > 99 ? '99+' : (string) (int) $item['badge'] ) . '</span>';
	}
	echo '<span class="cpm-more__go" aria-hidden="true">';
	mankai_mobile_print_icon( 'chevron-right', 18 );
	echo '</span></a></li>';
}
