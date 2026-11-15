<?php
/**
 * The Chat assistant page of the `settings` resource (resources/settings.php). The page is its own form with its own
 * handler on the PHP page (mankai_conv_handle_save_widget_settings()), so a save here does not go through the shared
 * settings form's mankai_admin_portal_settings_save_posted(): it calls the function that handler calls
 * (mankai_conv_save_widget_settings()), after the door's nonce and manage_options checks.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Saves the Chat assistant page's posted fields as its PHP page's handler saves them, and answers with the page as it
 * now is (`meta.saved`; nothing around the page changed, so no reload).
 *
 * @param array<string,mixed> $post The page's fields as `$_POST` would hold them (mankai_app_form_post()).
 * @return array<string,mixed>
 */
function mankai_app_settings_chat_save( array $post ) {
	mankai_conv_save_widget_settings( $post );
	mankai_app_settings_nodes( 'comm-chat', true );
	$shape = mankai_app_shape_settings_page( 'comm-chat' );
	return mankai_app_ok(
		$shape['data'],
		array_merge(
			$shape['meta'],
			array(
				'saved'  => true,
				'reload' => '',
			)
		)
	);
}
