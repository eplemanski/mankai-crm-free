<?php
/**
 * Mobile PWA dashboard dispatch and calendar create from module dimmers.
 *
 * Dashboard deep-links open the session renderer when Sessions is on.
 * Calendar create is a session, not an appointment-only leftover.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether mobile work surfaces should treat Sessions as on.
 *
 * @param array{sessions?:bool}|null $mods Optional override for tests.
 * @return array{sessions:bool}
 */
function mankai_mobile_work_modules( $mods = null ) {
	if ( ! is_array( $mods ) ) {
		$mods = array(
			'sessions' => function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' ),
		);
	}

	return array(
		'sessions' => ! empty( $mods['sessions'] ),
	);
}

/**
 * Whether the request carries session dashboard deep-link args.
 *
 * @param array<string, mixed>|null $get Optional GET override.
 * @return bool
 */
function mankai_mobile_dashboard_has_session_args( $get = null ) {
	$get = is_array( $get ) ? $get : mankai_mobile_view_query_args();

	return ! empty( $get['cp_edit_session'] )
		|| ! empty( $get['cp_session_id'] )
		|| ! empty( $get['cp_add_session'] )
		|| ! empty( $get['cp_quick_session'] );
}

/**
 * Which work renderer the mobile dashboard should dispatch to.
 *
 * Session args are ignored when Sessions is off.
 *
 * @param array<string, mixed>|null  $get  Optional GET override.
 * @param array{sessions?:bool}|null $mods Optional override for tests.
 * @return string ''|'sessions'
 */
function mankai_mobile_dashboard_dispatch_target( $get = null, $mods = null ) {
	$mods = mankai_mobile_work_modules( $mods );

	return ( $mods['sessions'] && mankai_mobile_dashboard_has_session_args( $get ) ) ? 'sessions' : '';
}

/**
 * Calendar create uses the session sheet, not the leftover appointment sheet.
 *
 * @param array{sessions?:bool}|null $mods Optional override for tests.
 * @return bool
 */
function mankai_mobile_calendar_create_uses_session( $mods = null ) {
	$mods = mankai_mobile_work_modules( $mods );

	return $mods['sessions'];
}
