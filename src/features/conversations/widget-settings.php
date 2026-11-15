<?php
/**
 * Live-chat widget settings UI.
 *
 * The mankai_conv_settings option has been read by the widget since it shipped but
 * nothing ever wrote it, so every value was stuck on its default and "turn the
 * chat off" was not expressible. This is that missing form.
 *
 * It posts to its own admin-post handler rather than joining the main settings
 * form in src/shell/settings.php, so the chat settings stay next to the feature
 * they configure. The page is nodes (widget-settings-nodes.php), printed here and drawn by the browser.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where to send the operator back to after a save.
 *
 * @return string
 */
function mankai_conv_widget_settings_return_url() {
	if ( function_exists( 'mankai_admin_portal_get_settings_tab_url' ) ) {
		$url = mankai_admin_portal_get_settings_tab_url( 'comm-chat' );
		if ( $url ) {
			return $url;
		}
	}
	return admin_url( 'admin.php?page=cp-ledger-portal-settings' );
}

/**
 * Render the chat page (Settings > Communications > Chat assistant): the nodes of
 * mankai_conv_widget_settings_nodes(), then the scripts they need.
 *
 * @param array<string, mixed> $args {
 *     Optional form arguments.
 *
 *     @type bool $hide_inline_save Hide the form's own Save (the command bar submits it).
 * }
 * @return void
 */
function mankai_conv_render_widget_settings_form( array $args = array() ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	mankai_settings_print(
		mankai_conv_widget_settings_nodes(
			array(
				'nonce'   => wp_create_nonce( 'mankai_conv_save_widget_settings' ),
				'referer' => wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- printed escaped as an attribute value, as wp_referer_field() does.
			),
			! empty( $args['hide_inline_save'] )
		)
	);
	mankai_gchat_print_settings_scripts();
}

/**
 * Saves the chat page's form: the live-chat bubble's options, then the chat assistant's (settings and wording). Both
 * the admin-post handler below and the browser-drawn page's `settings.save` call it, after their own nonce and
 * manage_options checks.
 *
 * Only the keys this form owns are touched; everything else in the option (notification_sound,
 * staff_presence_suppression, ...) is left alone.
 *
 * @param array<string,mixed> $form Unslashed form values, as the page posts them (the fields of the bubble, `gchat`,
 *                                  `gchat_wording`).
 * @return void
 */
function mankai_conv_save_widget_settings( array $form ) {
	$stored = get_option( 'mankai_conv_settings', array() );
	if ( ! is_array( $stored ) ) {
		$stored = array();
	}

	$delay = isset( $form['nudge_delay'] ) ? absint( $form['nudge_delay'] ) : 12;
	$delay = max( 3, min( 600, $delay ) );

	$stored['widget_enabled']  = isset( $form['widget_enabled'] );
	$stored['widget_greeting'] = sanitize_text_field( $form['widget_greeting'] ?? '' );
	$stored['widget_color']    = mankai_conv_widget_color_clean( $form['widget_color'] ?? '' );
	$stored['away_enabled']    = isset( $form['away_enabled'] );
	$stored['away_message']    = sanitize_textarea_field( $form['away_message'] ?? '' );
	$stored['nudge_enabled']   = isset( $form['nudge_enabled'] );
	$stored['nudge_message']   = sanitize_text_field( $form['nudge_message'] ?? '' );
	$stored['nudge_delay']     = $delay;

	update_option( 'mankai_conv_settings', $stored, false );
	if ( function_exists( 'mankai_gchat_save_from_input' ) ) {
		mankai_gchat_save_from_input( $form );
	}
}

/**
 * Admin-post handler: persist the live-chat settings.
 *
 * @return void
 */
function mankai_conv_handle_save_widget_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permission denied.', 'mankai-crm' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'mankai_conv_save_widget_settings' );

	mankai_conv_save_widget_settings( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the nonce was checked above; every value is cleaned where it is stored.

	wp_safe_redirect( add_query_arg( 'cp_conv_saved', 1, mankai_conv_widget_settings_return_url() ) );
	exit;
}
add_action( 'admin_post_mankai_conv_save_widget_settings', 'mankai_conv_handle_save_widget_settings' );
