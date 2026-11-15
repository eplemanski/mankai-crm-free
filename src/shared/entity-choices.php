<?php
/**
 * The post types a session-linked form or picker attaches to: sessions, while
 * the Sessions module is on.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the sessions module flag for session-linked forms.
 *
 * @param array{sessions?:bool}|null $mods Optional override for tests.
 * @return array{sessions:bool}
 */
function mankai_portal_action_work_modules( $mods = null ) {
	if ( ! is_array( $mods ) ) {
		$mods = function_exists( 'mankai_portal_module_enabled' )
			? array( 'sessions' => (bool) mankai_portal_module_enabled( 'sessions' ) )
			: array( 'sessions' => false );
	}

	return array( 'sessions' => ! empty( $mods['sessions'] ) );
}

/**
 * CPT slugs a session-linked form may attach to.
 *
 * @param array{sessions?:bool}|null $mods Optional override for tests.
 * @return string[]
 */
function mankai_portal_action_entity_post_types( $mods = null ) {
	$mods = mankai_portal_action_work_modules( $mods );
	if ( ! $mods['sessions'] ) {
		return array();
	}
	return array( defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session' );
}
