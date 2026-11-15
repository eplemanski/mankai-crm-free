<?php
/**
 * Markup the client Messages page builds itself. The conversation components' markup is printed through
 * mankai_portal_print_ui_markup() with the Messages list, mankai_conv_allowed_html() (the shared base in
 * src/shared/ui-markup.php); the composer prints itself (mankai_conv_portal_echo_composer()).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/shared/ui-markup.php';
require_once dirname( __DIR__ ) . '/features/conversations/allowed-html.php';

/**
 * Compact identity bar for a client thread: studio name plus logo when set.
 *
 * Guest magic-link pages skip the portal chrome, so this is what tells the
 * client who they are writing to.
 *
 * @param string $studio Studio display name.
 * @return string
 */
function mankai_conv_portal_thread_header_markup( $studio = '' ) {
	$studio = sanitize_text_field( (string) $studio );
	if ( '' === $studio && function_exists( 'mankai_conv_portal_studio_name' ) ) {
		$studio = mankai_conv_portal_studio_name();
	}
	if ( '' === $studio ) {
		$studio = function_exists( 'get_bloginfo' ) ? sanitize_text_field( (string) get_bloginfo( 'name' ) ) : '';
	}
	if ( '' === $studio ) {
		$studio = __( 'Studio', 'mankai-crm' );
	}
	if ( function_exists( 'wp_specialchars_decode' ) ) {
		$studio = wp_specialchars_decode( $studio, ENT_QUOTES );
	}

	$logo = '';
	if ( function_exists( 'mankai_portal_get_client_logo_url' ) ) {
		$logo = (string) mankai_portal_get_client_logo_url( 'light' );
	}

	$html  = '<header class="cp-msg-thread-head">';
	$html .= '<div class="cp-msg-thread-head__brand">';
	if ( '' !== $logo ) {
		$html .= '<span class="cp-msg-thread-head__logo-wrap">';
		$html .= '<img class="cp-msg-thread-head__logo" src="' . esc_url( $logo ) . '" alt="" width="36" height="36" style="width:36px;height:36px;max-width:36px;max-height:36px;object-fit:contain;" />';
		$html .= '</span>';
	} elseif ( function_exists( 'mankai_conv_ui_avatar_html' ) ) {
		$html .= '<span class="cp-msg-thread-head__avatar">'
			. mankai_conv_ui_avatar_html( $studio, 'studio:' . $studio, 'lg', 'cp-msg-thread-head__av' )
			. '</span>';
	}
	$html .= '<div class="cp-msg-thread-head__copy">';
	$html .= '<p class="cp-msg-thread-head__name">' . esc_html( $studio ) . '</p>';
	$html .= '</div></div></header>';
	return $html;
}
