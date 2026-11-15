<?php
/**
 * Today's Tasks on the phone: the swipe deck as its own full-screen page (route `tasks`) and the round button in
 * the page headers that opens it.
 *
 * The deck itself is the same script the desktop overlay runs (assets/js/todays-tasks-deck*.js); on this page it
 * finds the host printed here and starts at once, asking the server for the phone's list (only the work the phone
 * can finish: sessions to report, replies, inquiries, sessions to prepare, payments, the checklist's steps). The
 * list, its confirms and its actions are the server's (src/shell/minibrain-*.php), so the phone says exactly what
 * the computer says.
 *
 * Plugs in through mankai_admin_portal_mobile_renderers. Loaded from bootstrap.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_admin_portal_mobile_renderers', 'mankai_mobile_tasks_deck_renderer' );

/**
 * Add the Today's tasks phone page.
 *
 * @param array<string,array<string,string>> $renderers Route => data_prep, render.
 * @return array<string,array<string,string>>
 */
function mankai_mobile_tasks_deck_renderer( $renderers ) {
	$renderers          = is_array( $renderers ) ? $renderers : array();
	$renderers['tasks'] = array(
		'data_prep' => 'mankai_mobile_data_tasks',
		'render'    => 'mankai_mobile_render_tasks',
	);
	return $renderers;
}

/**
 * The page's data: where Close goes, and whether the viewer may use the page at all.
 *
 * @param string $route_slug   Raw route.
 * @param array  $route_config Resolved route config.
 * @return array<string,mixed>
 */
function mankai_mobile_data_tasks( $route_slug, $route_config ) {
	unset( $route_slug, $route_config );
	return array(
		'allowed'   => current_user_can( 'manage_options' ),
		'close_url' => mankai_admin_portal_url( '', array( 'cp_surface' => 'mobile' ) ),
		'route'     => 'tasks',
	);
}

/**
 * The page.
 *
 * @param string $route_slug Raw route.
 * @param array  $data       From mankai_mobile_data_tasks().
 * @return void
 */
function mankai_mobile_render_tasks( $route_slug, $data ) {
	unset( $route_slug );
	if ( empty( $data['allowed'] ) ) {
		mankai_mobile_partial( 'shared/desktop-redirect', array( 'back_url' => (string) ( $data['close_url'] ?? '' ) ) );
		return;
	}
	mankai_mobile_partial( 'tasks/deck', $data );
}

/**
 * The round button in a page header that opens Today's tasks: three stacked cards, 32px like the account pill beside
 * it, with a small solid red count of what the phone can finish. Nothing for someone who does not manage the studio.
 *
 * @return void
 */
function mankai_mobile_header_tasks_button() {
	if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) || ! function_exists( 'mankai_minibrain_phone_count' ) ) {
		return;
	}
	$count = (int) mankai_minibrain_phone_count();
	$url   = mankai_admin_portal_url( 'tasks', array( 'cp_surface' => 'mobile' ) );
	$label = $count > 0
		/* translators: %d: how many tasks are open */
		? sprintf( _n( 'Today’s Tasks, %d open', 'Today’s Tasks, %d open', $count, 'mankai-crm' ), $count )
		: __( 'Today’s Tasks', 'mankai-crm' );
	echo '<a class="cpm-mobile-header__tasks" href="' . esc_url( $url ) . '" aria-label="' . esc_attr( $label ) . '">';
	mankai_mobile_print_icon( 'cards', 20 );
	if ( $count > 0 ) {
		echo '<span class="cpm-mobile-header__tasks-badge" aria-hidden="true">' . esc_html( $count > 99 ? '99+' : (string) $count ) . '</span>';
	}
	echo '</a>';
}
