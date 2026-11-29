<?php
/**
 * Payment plan presets (portal foundation settings) map onto existing post meta:
 * payment_mode, deposit_percent, plan_months, finance_charge_percent.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Presets from portal foundation settings (sanitized).
 *
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_get_payment_plan_presets() {
	if ( ! function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		return function_exists( 'mankai_portal_get_default_payment_plan_presets' )
			? array_values( mankai_portal_get_default_payment_plan_presets() )
			: array();
	}
	$settings = mankai_portal_get_portal_foundation_settings();
	$presets  = isset( $settings['payment_plan_presets'] ) && is_array( $settings['payment_plan_presets'] )
		? $settings['payment_plan_presets']
		: array();
	foreach ( $presets as $i => $preset ) {
		if ( is_array( $preset ) && isset( $preset['key'], $preset['label'] ) ) {
			$presets[ $i ]['label'] = mankai_portal_plan_label_for_client( (string) $preset['key'], (string) $preset['label'] );
		}
	}
	return array_values( $presets );
}

/**
 * Returns one payment plan preset matching a key.
 *
 * @param string $key Preset key.
 * @return array<string, mixed>|null
 */
function mankai_portal_get_payment_plan_preset_by_key( $key ) {
	$key = sanitize_key( (string) $key );
	if ( '' === $key ) {
		return null;
	}
	foreach ( mankai_portal_get_payment_plan_presets() as $p ) {
		if ( ! is_array( $p ) ) {
			continue;
		}
		if ( sanitize_key( (string) ( $p['key'] ?? '' ) ) === $key ) {
			return $p;
		}
	}
	return null;
}

/**
 * Apply a preset to a session post (updates canonical meta keys only).
 *
 * @param int    $post_id Session post ID.
 * @param string $preset_key Preset key from portal foundation settings.
 * @return bool True if meta was updated.
 */
function mankai_portal_apply_payment_plan_preset_to_post( $post_id, $preset_key ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return false;
	}
	$preset = mankai_portal_get_payment_plan_preset_by_key( $preset_key );
	if ( ! $preset ) {
		return false;
	}

	$mode = sanitize_key( (string) ( $preset['payment_mode'] ?? 'pay_in_full' ) );
	if ( ! in_array( $mode, array( 'pay_in_full', 'deposit_and_plan' ), true ) ) {
		$mode = 'pay_in_full';
	}

	update_post_meta( $post_id, 'mankai_payment_mode', $mode );

	if ( 'pay_in_full' === $mode ) {
		update_post_meta( $post_id, 'mankai_deposit_percent', '0' );
		update_post_meta( $post_id, 'mankai_plan_months', 0 );
		update_post_meta( $post_id, 'mankai_finance_charge_percent', '0' );
		return true;
	}

	$dep    = function_exists( 'mankai_portal_sanitize_decimal' )
		? mankai_portal_sanitize_decimal( $preset['deposit_percent'] ?? '0' )
		: '0';
	$fin    = function_exists( 'mankai_portal_sanitize_decimal' )
		? mankai_portal_sanitize_decimal( $preset['finance_charge_percent'] ?? '0' )
		: '0';
	$months = isset( $preset['plan_months'] ) ? max( 0, absint( $preset['plan_months'] ) ) : 0;

	update_post_meta( $post_id, 'mankai_deposit_percent', $dep );
	update_post_meta( $post_id, 'mankai_plan_months', $months );
	update_post_meta( $post_id, 'mankai_finance_charge_percent', $fin );

	return true;
}

/**
 * On new session creation: if session type defines default_payment_plan_preset and payment_mode is unset, apply preset.
 *
 * @param int $post_id Session post ID.
 */
function mankai_portal_apply_session_type_default_payment_plan( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return;
	}
	// Photography-shaped billing (Sessions on): retainer + total only; do not auto-apply installment presets.
	$mod_sessions = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );
	if ( $mod_sessions ) {
		return;
	}
	$ptype = sanitize_key( (string) get_post_meta( $post_id, 'mankai_session_type', true ) );
	if ( '' === $ptype ) {
		return;
	}
	$existing_mode = get_post_meta( $post_id, 'mankai_payment_mode', true );
	if ( '' !== (string) $existing_mode ) {
		return;
	}

	if ( ! function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		return;
	}
	$settings      = mankai_portal_get_portal_foundation_settings();
	$session_types = isset( $settings['session_types'] ) && is_array( $settings['session_types'] ) ? $settings['session_types'] : array();
	foreach ( $session_types as $st ) {
		if ( ! is_array( $st ) ) {
			continue;
		}
		if ( sanitize_key( (string) ( $st['key'] ?? '' ) ) !== $ptype ) {
			continue;
		}
		if ( mankai_portal_session_type_uses_phase_billing( $st ) ) {
			return;
		}
		if ( 'milestones' === sanitize_key( (string) get_post_meta( $post_id, 'mankai_project_billing_mode', true ) ) ) {
			return;
		}
		$preset_key = sanitize_key( (string) ( $st['default_payment_plan_preset'] ?? '' ) );
		if ( '' === $preset_key ) {
			return;
		}
		mankai_portal_apply_payment_plan_preset_to_post( $post_id, $preset_key );
		return;
	}
}

add_action(
	'mankai_portal_session_created',
	function ( $post_id, $source = '' ) {
		if ( function_exists( 'mankai_portal_apply_session_type_default_payment_plan' ) ) {
			mankai_portal_apply_session_type_default_payment_plan( $post_id );
		}
	},
	35,
	2
);
