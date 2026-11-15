<?php
/**
 * Appointment types: the old staff route. Appointment types became session types
 * (src/core/appt-type-migrate.php), so the route sends staff to Session types; the stored rows are
 * still read through features/appointment-types/domain.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Route callback for appointment-types (src/shell/router.php): redirects to Session types
 * ({@see mankai_admin_portal_maybe_redirect_appointment_staff_route()}, which exits).
 *
 * @return void
 */
function mankai_portal_admin_appointment_types_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( function_exists( 'mankai_admin_portal_maybe_redirect_appointment_staff_route' ) ) {
		mankai_admin_portal_maybe_redirect_appointment_staff_route( 'appointment-types' );
	}
}
