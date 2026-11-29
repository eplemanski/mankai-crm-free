<?php
/**
 * Saving Settings > AI and apps and Settings > Approvals.
 *
 * The Settings save checked the form's nonce and that the person may manage the site before it runs these.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Save AI and apps: the pause switch, the emails, the areas and the actions. An action the page did not show keeps
 * its setting.
 *
 * @param array<string,mixed> $extra The page's fields outside `cps` (`mankai_api_perm`), unslashed.
 * @return void
 */
function mankai_api_ai_save( array $extra ) {
	$posted = is_array( $extra['mankai_api_perm'] ?? null ) ? $extra['mankai_api_perm'] : array();
	if ( ! current_user_can( 'manage_options' ) || empty( $posted['present'] ) ) {
		return;
	}
	$now   = mankai_api_permissions();
	$areas = array();
	foreach ( array_keys( mankai_api_scope_areas() ) as $area ) {
		$areas[ $area ] = sanitize_key( (string) ( $posted['areas'][ $area ] ?? '' ) );
	}
	$abilities = $now['abilities'];
	foreach ( mankai_api_abilities() as $name => $ability ) {
		if ( 'read' === $ability['risk'] || ! isset( $posted['abilities'] ) || ! is_array( $posted['abilities'] ) ) {
			continue;
		}
		$abilities[ $name ] = sanitize_key( (string) ( $posted['abilities'][ $name ] ?? '' ) );
	}
	mankai_api_permissions_save(
		array(
			'paused'    => ! empty( $posted['paused'] ),
			'emails'    => ! empty( $posted['emails'] ),
			'areas'     => $areas,
			'abilities' => $abilities,
		)
	);
}

/**
 * Save Approvals: send or decline each draft given a choice, with the studio's edits.
 *
 * @param array<string,mixed> $extra The page's fields outside `cps` (`mankai_api_decide`), unslashed.
 * @return array<string,array<string,mixed>|WP_Error> What happened to each draft decided, by id.
 */
function mankai_api_approvals_save_page( array $extra ) {
	$posted = is_array( $extra['mankai_api_decide'] ?? null ) ? $extra['mankai_api_decide'] : array();
	$done   = array();
	if ( ! current_user_can( 'manage_options' ) ) {
		return $done;
	}
	foreach ( $posted as $id => $fields ) {
		$id       = sanitize_key( (string) $id );
		$decision = is_array( $fields ) ? sanitize_key( (string) ( $fields['decision'] ?? '' ) ) : '';
		if ( '' === $id || ! in_array( $decision, array( 'send', 'decline' ), true ) ) {
			continue;
		}
		$edits = array();
		foreach ( is_array( $fields['edits'] ?? null ) ? $fields['edits'] : array() as $field => $value ) {
			if ( is_scalar( $value ) ) {
				$edits[ sanitize_key( (string) $field ) ] = sanitize_textarea_field( (string) $value );
			}
		}
		$done[ $id ] = mankai_api_approval_decide( $id, $decision, $edits );
	}
	return $done;
}
