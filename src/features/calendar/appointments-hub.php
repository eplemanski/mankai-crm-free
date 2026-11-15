<?php
/**
 * Appointments hub (/mkportal/appointments) — redirect-only leftover.
 *
 * Staff URLs fold into Sessions (Prompt 36). The route stays registered so
 * bookmarks do not 404.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the route.
 *
 * @param array $routes Route map.
 * @return array
 */
function mankai_appointments_hub_register_route( $routes ) {
	if ( ! isset( $routes['appointments'] ) ) {
		$routes['appointments'] = array(
			'callback' => 'mankai_portal_admin_appointments_page',
			'title'    => __( 'Appointments', 'mankai-crm' ),
		);
	}
	return $routes;
}
add_filter( 'mankai_admin_portal_route_map', 'mankai_appointments_hub_register_route' );

/**
 * Redirect leftover Appointments hub URLs to Sessions.
 */
function mankai_portal_admin_appointments_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( function_exists( 'mankai_admin_portal_maybe_redirect_appointment_staff_route' ) ) {
		mankai_admin_portal_maybe_redirect_appointment_staff_route( 'appointments' );
	}
}
