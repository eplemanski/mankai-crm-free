<?php
/**
 * Button treatments — shape and weight only.
 *
 * Colour is never stored here. Treatments set `--mk-btn-*` tokens; CSS reads
 * `--mk-surface-accent` / `--mk-on-accent` and the surface the button sits on.
 * Roles (primary, secondary, action) stay distinct in every treatment.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The eight states every treatment must style.
 *
 * @return array<int,string>
 */
function mankai_website_design_button_states() {
	return array(
		'default',
		'hover',
		'focus-visible',
		'active',
		'disabled',
		'error',
		'success',
		'loading',
	);
}

/**
 * Shared role maps: class plus a structural token set. No colours.
 *
 * @param string $primary_fill   Keyword for primary --mk-btn-fill.
 * @param string $secondary_fill Keyword for secondary --mk-btn-fill.
 * @param string $action_fill    Keyword for action --mk-btn-fill.
 * @return array<string,array{class:string,tokens:array<string,string>}>
 */
function mankai_website_design_button_role_map( $primary_fill, $secondary_fill, $action_fill ) {
	return array(
		'primary'   => array(
			'class'  => 'mk-btn--primary',
			'tokens' => array(
				'--mk-btn-fill'     => (string) $primary_fill,
				'--mk-btn-emphasis' => '1',
			),
		),
		'secondary' => array(
			'class'  => 'mk-btn--secondary',
			'tokens' => array(
				'--mk-btn-fill'     => (string) $secondary_fill,
				'--mk-btn-emphasis' => '0',
			),
		),
		'action'    => array(
			'class'  => 'mk-btn--action',
			'tokens' => array(
				'--mk-btn-fill'     => (string) $action_fill,
				'--mk-btn-emphasis' => '2',
			),
		),
	);
}

/**
 * All supplied button treatments, keyed by id.
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_website_design_buttons() {
	static $treatments = null;
	if ( is_array( $treatments ) ) {
		return $treatments;
	}

	$states = mankai_website_design_button_states();

	$treatments = array(
		'pill-solid'       => array(
			'id'     => 'pill-solid',
			'label'  => 'Pill solid',
			'tokens' => array(
				'--mk-btn-radius'       => '100px',
				'--mk-btn-pad-x'        => '1.2rem',
				'--mk-btn-pad-y'        => '0.55rem',
				'--mk-btn-weight'       => '600',
				'--mk-btn-tracking'     => '0.02em',
				'--mk-btn-transform'    => 'none',
				'--mk-btn-border-width' => '1.5px',
				'--mk-btn-fill'         => 'solid',
				'--mk-btn-emphasis'     => '1',
			),
			'states' => $states,
			'roles'  => mankai_website_design_button_role_map( 'solid', 'quiet', 'solid' ),
		),
		'square-solid'     => array(
			'id'     => 'square-solid',
			'label'  => 'Square solid',
			'tokens' => array(
				'--mk-btn-radius'       => '0',
				'--mk-btn-pad-x'        => '1.2rem',
				'--mk-btn-pad-y'        => '0.55rem',
				'--mk-btn-weight'       => '500',
				'--mk-btn-tracking'     => '0.01em',
				'--mk-btn-transform'    => 'none',
				'--mk-btn-border-width' => '1.5px',
				'--mk-btn-fill'         => 'solid',
				'--mk-btn-emphasis'     => '1',
			),
			'states' => $states,
			'roles'  => mankai_website_design_button_role_map( 'solid', 'quiet', 'solid' ),
		),
		'outline-hairline' => array(
			'id'     => 'outline-hairline',
			'label'  => 'Outline hairline',
			'tokens' => array(
				'--mk-btn-radius'       => '100px',
				'--mk-btn-pad-x'        => '1.2rem',
				'--mk-btn-pad-y'        => '0.55rem',
				'--mk-btn-weight'       => '600',
				'--mk-btn-tracking'     => '0.02em',
				'--mk-btn-transform'    => 'none',
				'--mk-btn-border-width' => '1px',
				'--mk-btn-fill'         => 'outline',
				'--mk-btn-emphasis'     => '1',
			),
			'states' => $states,
			'roles'  => mankai_website_design_button_role_map( 'outline', 'quiet', 'outline' ),
		),
		'underline-link'   => array(
			'id'     => 'underline-link',
			'label'  => 'Underline link',
			'tokens' => array(
				'--mk-btn-radius'       => '0',
				'--mk-btn-pad-x'        => '0',
				'--mk-btn-pad-y'        => '0.15rem',
				'--mk-btn-weight'       => '600',
				'--mk-btn-tracking'     => '0.01em',
				'--mk-btn-transform'    => 'none',
				'--mk-btn-border-width' => '0',
				'--mk-btn-fill'         => 'none',
				'--mk-btn-emphasis'     => '1',
			),
			'states' => $states,
			'roles'  => mankai_website_design_button_role_map( 'none', 'none', 'none' ),
		),
		'stacked-caps'     => array(
			'id'     => 'stacked-caps',
			'label'  => 'Stacked caps',
			'tokens' => array(
				'--mk-btn-radius'       => '0',
				'--mk-btn-pad-x'        => '0.2rem',
				'--mk-btn-pad-y'        => '0.85rem',
				'--mk-btn-weight'       => '600',
				'--mk-btn-tracking'     => '0.16em',
				'--mk-btn-transform'    => 'uppercase',
				'--mk-btn-border-width' => '0',
				'--mk-btn-fill'         => 'none',
				'--mk-btn-emphasis'     => '1',
			),
			'states' => $states,
			'roles'  => mankai_website_design_button_role_map( 'none', 'none', 'none' ),
		),
	);

	return $treatments;
}

/**
 * One button treatment, or null.
 *
 * @param string $id Treatment id.
 * @return array<string,mixed>|null
 */
function mankai_website_design_button( $id ) {
	$id         = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $id ) : strtolower( (string) $id );
	$treatments = mankai_website_design_buttons();
	return isset( $treatments[ $id ] ) && is_array( $treatments[ $id ] ) ? $treatments[ $id ] : null;
}
