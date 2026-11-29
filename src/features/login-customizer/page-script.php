<?php
/**
 * What the custom login page's script (assets/js/login-page.js) reads.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The login page script's data (window.mankaiLoginPage): the photo slides that have an image, the layout,
 * the field placeholders, the busy-button label and the photo credit's "Photo by".
 *
 * @param array  $cfg    Login customizer settings.
 * @param string $layout Layout key (sanitized).
 * @return array
 */
function mankai_portal_login_page_script_data( $cfg, $layout ) {
	$slides = array();
	if ( ! empty( $cfg['slides'] ) && is_array( $cfg['slides'] ) ) {
		foreach ( $cfg['slides'] as $s ) {
			if ( empty( $s['image_url'] ) ) {
				continue;
			}
			// esc_url_raw(): this is JSON for a script, not HTML, so an & stays an & (esc_url() would print &#038;).
			$slides[] = array(
				'url'         => esc_url_raw( $s['image_url'] ),
				'credit_text' => sanitize_text_field( $s['credit_text'] ?? '' ),
				'credit_url'  => esc_url_raw( $s['credit_url'] ?? '' ),
			);
		}
	}
	return array(
		'slides' => $slides,
		'layout' => (string) $layout,
		'i18n'   => array(
			'user'            => __( 'Email or username', 'mankai-crm' ),
			'password'        => __( 'Password', 'mankai-crm' ),
			'newPassword'     => __( 'New password', 'mankai-crm' ),
			'confirmPassword' => __( 'Confirm new password', 'mankai-crm' ),
			'username'        => __( 'Choose a username', 'mankai-crm' ),
			'email'           => __( 'name@example.com', 'mankai-crm' ),
			'signingIn'       => __( 'Signing in…', 'mankai-crm' ),
			'sending'         => __( 'Sending…', 'mankai-crm' ),
			'photoBy'         => __( 'Photo by', 'mankai-crm' ),
		),
	);
}
