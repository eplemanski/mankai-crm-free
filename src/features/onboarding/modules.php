<?php
/**
 * Onboarding checklist and first-run wizard seed from module dimmers.
 *
 * Photography typical setup: Sessions + Galleries + Print.
 * First-run wizard may write those flags. Re-run / migrated sites must not
 * reset shell.menu_items or call apply_defaults.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Module dimmers that gate onboarding tasks.
 *
 * @param array{sessions?:bool,galleries?:bool,print?:bool}|null $mods Optional override for tests.
 * @return array{sessions:bool,galleries:bool,print:bool}
 */
function mankai_onboarding_work_modules( $mods = null ) {
	if ( ! is_array( $mods ) ) {
		if ( function_exists( 'mankai_portal_module_enabled' ) ) {
			$mods = array(
				'sessions'  => (bool) mankai_portal_module_enabled( 'sessions' ),
				'galleries' => (bool) mankai_portal_module_enabled( 'galleries' ),
				'print'     => (bool) mankai_portal_module_enabled( 'print' ),
			);
		} else {
			$mods = array(
				'sessions'  => true,
				'galleries' => true,
				'print'     => true,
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
 * Work-group label from modules.
 *
 * @param array{sessions?:bool,galleries?:bool,print?:bool}|null $mods Optional override for tests.
 * @return string
 */
function mankai_onboarding_work_group_label( $mods = null ) {
	$mods = mankai_onboarding_work_modules( $mods );
	return $mods['sessions'] ? __( 'Sessions', 'mankai-crm' ) : __( 'Work', 'mankai-crm' );
}

/**
 * Posted flags for photography typical setup (Sessions + Galleries + Print).
 *
 * @return array{sessions:string,galleries:string,print:string}
 */
function mankai_onboarding_typical_posted_flags() {
	return array(
		'sessions'  => '1',
		'galleries' => '1',
		'print'     => '1',
	);
}

/**
 * Read wizard / settings-shaped module checkboxes from a posted array.
 *
 * @param array<string,mixed> $posted Posted fields.
 * @return array{sessions:string,galleries:string,print:string}
 */
function mankai_onboarding_posted_module_flags( array $posted ) {
	$raw = array();
	if ( isset( $posted['cp_setup_modules'] ) && is_array( $posted['cp_setup_modules'] ) ) {
		$raw = $posted['cp_setup_modules'];
	} elseif ( isset( $posted['cp_modules'] ) && is_array( $posted['cp_modules'] ) ) {
		$raw = $posted['cp_modules'];
	}

	$out = array();
	foreach ( array( 'sessions', 'galleries', 'print' ) as $key ) {
		$val         = $raw[ $key ] ?? '';
		$out[ $key ] = ( '1' === (string) $val || 'on' === (string) $val ) ? '1' : '0';
	}

	return $out;
}

/**
 * True when the posted blob includes a modules checkbox set.
 *
 * @param array<string,mixed> $posted Posted fields.
 * @return bool
 */
function mankai_onboarding_posted_has_module_fields( array $posted ) {
	return ( isset( $posted['cp_setup_modules'] ) && is_array( $posted['cp_setup_modules'] ) )
		|| ( isset( $posted['cp_modules'] ) && is_array( $posted['cp_modules'] ) );
}

/**
 * Overlay module flags onto existing features. Never resets menu items.
 *
 * First run with no checkboxes (or Sessions off) seeds photography typical.
 * Re-run without checkboxes leaves features unchanged.
 *
 * @param array<string,mixed> $existing_features Foundation features.
 * @param array<string,mixed> $posted            Posted fields.
 * @param bool                $first_run         Wizard has not completed yet.
 * @return array{ok:bool,code:string,features:array<string,mixed>,seeded:bool}
 */
function mankai_onboarding_merge_wizard_features( array $existing_features, array $posted, $first_run ) {
	$first_run = (bool) $first_run;
	$has_post  = mankai_onboarding_posted_has_module_fields( $posted );
	$seeded    = false;

	if ( ! $has_post ) {
		if ( ! $first_run ) {
			return array(
				'ok'       => true,
				'code'     => '',
				'features' => $existing_features,
				'seeded'   => false,
			);
		}
		$flags  = mankai_onboarding_typical_posted_flags();
		$seeded = true;
	} else {
		$flags = mankai_onboarding_posted_module_flags( $posted );
	}

	if ( ! function_exists( 'mankai_portal_modules_prepare_feature_update' ) ) {
		return array(
			'ok'       => false,
			'code'     => 'no_helper',
			'features' => $existing_features,
			'seeded'   => false,
		);
	}

	$prepared = mankai_portal_modules_prepare_feature_update( $existing_features, $flags );
	if ( empty( $prepared['ok'] ) && $first_run ) {
		$prepared = mankai_portal_modules_prepare_feature_update( $existing_features, mankai_onboarding_typical_posted_flags() );
		$seeded   = true;
	}

	return array(
		'ok'       => ! empty( $prepared['ok'] ),
		'code'     => (string) ( $prepared['code'] ?? '' ),
		'features' => is_array( $prepared['features'] ?? null ) ? $prepared['features'] : $existing_features,
		'seeded'   => $seeded,
	);
}

/**
 * Whether a task should show for these modules (theme/feature still applied by caller).
 *
 * @param array<string,mixed>                                    $task Task row.
 * @param array{sessions?:bool,galleries?:bool,print?:bool}|null $mods Optional override for tests.
 * @return bool
 */
function mankai_onboarding_task_matches_modules( array $task, $mods = null ) {
	$mods = mankai_onboarding_work_modules( $mods );
	$need = isset( $task['module'] ) ? sanitize_key( (string) $task['module'] ) : '';
	if ( '' === $need ) {
		return true;
	}
	if ( ! isset( $mods[ $need ] ) ) {
		return false;
	}
	return ! empty( $mods[ $need ] );
}
