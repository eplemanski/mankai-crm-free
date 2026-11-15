<?php
/**
 * Settings > Client Access > Login page: a live preview of the sign-in screen
 * and three panels to change it (look, screen text, background photos).
 *
 * The on/off switch for the whole page is in the command bar
 * (mankai_admin_portal_settings_register_command_bar()). Allow registration lives
 * on Client portal; the registration wording here follows it. The preview is
 * kept live by assets/js/settings-login.js.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The login page's layouts: name and the line under it.
 *
 * @return array<string,array{0:string,1:string}>
 */
function mankai_admin_portal_settings_login_layouts() {
	return array(
		'classic'  => array( __( 'Classic', 'mankai-crm' ), __( 'Form left, photos right', 'mankai-crm' ) ),
		'reversed' => array( __( 'Reversed', 'mankai-crm' ), __( 'Photos left, form right', 'mankai-crm' ) ),
		'centered' => array( __( 'Centered', 'mankai-crm' ), __( 'Form over the photos', 'mankai-crm' ) ),
		'stacked'  => array( __( 'Stacked', 'mankai-crm' ), __( 'Photos on top, form below', 'mankai-crm' ) ),
		'minimal'  => array( __( 'Minimal', 'mankai-crm' ), __( 'Just the form', 'mankai-crm' ) ),
	);
}

/**
 * Login page.
 *
 * @return void
 */
function mankai_admin_portal_settings_render_login() {
	mankai_settings_print( mankai_admin_portal_settings_login_nodes() );
	$args = mankai_admin_portal_settings_login_script_args();
	mankai_admin_portal_settings_print_login_script( $args[0], $args[1], $args[2] );
}

/**
 * What the login page's script is given: the summary's words for an empty heading, whether clients can create their
 * own account, and the word for Create account while that is off.
 *
 * @return array{0:string,1:bool,2:string}
 */
function mankai_admin_portal_settings_login_script_args() {
	$cfg = function_exists( 'mankai_portal_login_get_settings' ) ? mankai_portal_login_get_settings() : array();
	return array( __( 'Not set', 'mankai-crm' ), ! empty( $cfg['registration_enabled'] ), __( 'Off', 'mankai-crm' ) );
}

/**
 * The Custom login page switch in the command bar, left of Save: its words and whether it is on. The bar is printed
 * outside the page's form, so the switch posts with form="cp-portal-settings-form".
 *
 * @return array{label:string,checked:bool}
 */
function mankai_admin_portal_settings_login_bar_switch() {
	$cfg = function_exists( 'mankai_portal_login_get_settings' ) ? mankai_portal_login_get_settings() : array();
	return array(
		'label'   => __( 'Custom login page', 'mankai-crm' ),
		'checked' => ! empty( $cfg['enabled'] ),
	);
}

/**
 * Login page, as nodes: the card (address, sign-in codes, the live preview and the rows that open the panels), then the
 * panels' root holding the Look panel and what a module adds after it (login-nodes.php).
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_login_nodes() {
	$cfg     = function_exists( 'mankai_portal_login_get_settings' ) ? mankai_portal_login_get_settings() : array();
	$layouts = mankai_admin_portal_settings_login_layouts();
	$layout  = isset( $layouts[ $cfg['layout_style'] ?? '' ] ) ? (string) $cfg['layout_style'] : 'classic';
	$slides  = array();
	foreach ( (array) ( $cfg['slides'] ?? array() ) as $slide ) {
		$url = trim( (string) ( $slide['image_url'] ?? '' ) );
		if ( '' !== $url ) {
			$slides[] = $url;
		}
	}
	$slug    = sanitize_title( (string) ( $cfg['login_slug'] ?? '' ) );
	$address = '' !== $slug ? home_url( '/' . $slug . '/' ) : wp_login_url();
	$context = array(
		'layout'          => $layout,
		'layout_label'    => $layouts[ $layout ][0],
		'slides'          => $slides,
		'registration_on' => ! empty( $cfg['registration_enabled'] ),
		'not_set'         => __( 'Not set', 'mankai-crm' ),
	);

	return array(
		mankai_settings_n_card(
			'cps-sec-login-page',
			__( 'Login page', 'mankai-crm' ),
			array(
				'desc' => __( 'What clients see when they sign in. Turn it on or off with the switch at the top.', 'mankai-crm' ),
				'icon' => 'lock',
				'tone' => 'violet',
			),
			array(
				mankai_settings_n_row(
					array(
						'label' => __( 'Address', 'mankai-crm' ),
						'hint'  => __( 'Change it on Links & embeds.', 'mankai-crm' ),
						'for'   => 'cps-login-address',
						'stack' => true,
					),
					array(
						mankai_settings_n_copy(
							array(
								'id'          => 'cps-login-address',
								'value'       => $address,
								'describedby' => 'cps-login-address-hint',
							)
						),
					)
				),
				mankai_settings_n_switch_row(
					'cps[login_email_codes]',
					! array_key_exists( 'email_codes', $cfg ) || ! empty( $cfg['email_codes'] ),
					__( 'Sign-in codes by email', 'mankai-crm' ),
					__( 'Clients can ask for a 6-digit code instead of typing a password. Staff always sign in with a password.', 'mankai-crm' )
				),
				mankai_admin_portal_settings_login_preview_node( $cfg, $layout, $slides, $context ),
			)
		),
		// The panels sit beside the card, not in it: they slide in over the whole page.
		mankai_admin_portal_settings_login_drawers_node( $cfg, $layout, $context ),
	);
}

/**
 * The logo the login page shows: the one chosen for it, else the main logo from General, as the page
 * itself does (src/features/login-customizer/page-shell.php). Empty when there is neither.
 *
 * @param array<string,mixed> $cfg Login settings.
 * @return string
 */
function mankai_admin_portal_settings_login_logo( array $cfg ) {
	$own = (string) ( $cfg['logo_url'] ?? '' );
	if ( '' !== $own || ! function_exists( 'mankai_portal_get_client_logo_url' ) ) {
		return $own;
	}
	return (string) mankai_portal_get_client_logo_url( 'light' );
}
