<?php
/**
 * Work modules for the omnibar search, Today's Tasks and the command palette.
 *
 * Palette hides Appointments and shows Sessions / Print per modules.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Work modules for shell command surfaces (minibrain, omnibar, palette).
 *
 * @param array{sessions?:bool,galleries?:bool,print?:bool}|null $mods Optional override for tests.
 * @return array{sessions:bool,galleries:bool,print:bool}
 */
function mankai_shell_command_work_modules( $mods = null ) {
	if ( ! is_array( $mods ) ) {
		if ( function_exists( 'mankai_portal_module_enabled' ) ) {
			$mods = array(
				'sessions'  => (bool) mankai_portal_module_enabled( 'sessions' ),
				'galleries' => (bool) mankai_portal_module_enabled( 'galleries' ),
				'print'     => (bool) mankai_portal_module_enabled( 'print' ),
			);
		} else {
			$mods = array(
				'sessions'  => false,
				'galleries' => false,
				'print'     => false,
			);
		}
	}

	return array(
		'sessions'  => ! empty( $mods['sessions'] ),
		'galleries' => ! empty( $mods['galleries'] ),
		'print'     => ! empty( $mods['print'] ),
	);
}

/**
 * Route slugs the command palette must not list (folded appointments + off modules).
 *
 * @param array{sessions?:bool,galleries?:bool,print?:bool}|null $mods Optional override for tests.
 * @return array<int, string>
 */
function mankai_crm_ux_palette_skip_routes( $mods = null ) {
	$mods = mankai_shell_command_work_modules( $mods );
	$skip = array(
		'theme-wp-admin',
		'appointments',
		'appointment-types',
	);

	if ( empty( $mods['sessions'] ) ) {
		$skip[] = 'sessions';
		$skip[] = 'session-types';
	}
	if ( empty( $mods['galleries'] ) ) {
		$skip[] = 'galleries';
	}
	if ( empty( $mods['print'] ) ) {
		$skip[] = 'print-orders';
		$skip[] = 'print-products';
	}

	return $skip;
}
