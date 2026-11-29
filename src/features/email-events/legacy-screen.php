<?php
/**
 * The legacy Email Events screen (admin.php?page=mankai-crm-menu-email-events): its notices, header, global
 * settings and the two panels of accordions.
 *
 * The screen function, mankai_portal_admin_email_events_page() (mankai-crm-email-events.php), calls these in
 * the order the screen has always printed them. The accordion itself is in legacy-screen-accordion.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prints the "saved" notice and the test-send notice a redirect asks for.
 *
 * @param array<string, array<string, mixed>> $defs    The portal email definitions.
 * @param array<string, array<string, mixed>> $wp_defs The WordPress email definitions.
 * @return void
 */
function mankai_portal_email_events_render_screen_notices( $defs, $wp_defs ) {
	if ( mankai_request_has_get( 'cp_email_saved' ) ) {
		echo '<div class="notice notice-success is-dismissible cp-ee-notice cp-ee-notice--success" role="status"><p>' . esc_html__( 'Email settings saved.', 'mankai-crm' ) . '</p></div>';
	}

	if ( mankai_request_has_get( 'cp_email_test' ) ) {
		$test_ok      = ( '1' === mankai_request_get_key( 'cp_email_test' ) );
		$test_scope   = mankai_portal_email_events_get_admin_scope( mankai_request_get_key( 'cp_email_test_scope', 'ledger' ) );
		$test_event   = mankai_request_get_key( 'cp_email_event' );
		$event_defs   = ( 'wordpress' === $test_scope ) ? $wp_defs : $defs;
		$event_label  = isset( $event_defs[ $test_event ]['label'] ) ? (string) $event_defs[ $test_event ]['label'] : __( 'Selected event', 'mankai-crm' );
		$message      = mankai_request_get_text( 'cp_email_msg' );
		$notice_class = $test_ok ? 'notice notice-success is-dismissible cp-ee-notice cp-ee-notice--success' : 'notice notice-error is-dismissible cp-ee-notice cp-ee-notice--error';
		if ( '' === $message ) {
			$message = $test_ok ? __( 'Test email sent.', 'mankai-crm' ) : __( 'Test email failed.', 'mankai-crm' );
		}
		echo '<div class="' . esc_attr( $notice_class ) . '" role="' . ( $test_ok ? 'status' : 'alert' ) . '"><p><strong>' . esc_html( $event_label ) . ':</strong> ' . esc_html( $message ) . '</p></div>';
	}
}

/**
 * Prints the page header, the library tabs and the opening of the form.
 *
 * @param string $scope The library shown: ledger or wordpress.
 * @return void
 */
function mankai_portal_email_events_render_screen_head( $scope ) {
	echo '<div class="wrap cp-admin-wrap cp-email-events-wrap admin-page-layout cp-ee-legacy-page">';
	echo '<div class="crm-page-head cp-ee-page-head">';
	echo '<h1 class="crm-page-head__title">' . esc_html__( 'Mankai CRM - Email events', 'mankai-crm' ) . '</h1>';
	// The content fields are the add-on email customizer's; without it the screen has the switch and the preview.
	$subtitle = has_action( 'mankai_portal_email_events_accordion_fields' )
		? __( 'Customize automated emails. Expand an event to edit content and see a live preview.', 'mankai-crm' )
		: __( 'Turn automated emails on or off. Expand an event to see a live preview.', 'mankai-crm' );
	echo '<p class="crm-page-head__subtitle">' . esc_html( $subtitle ) . '</p>';
	echo '</div>';
	echo '<p class="cp-ee-page-note">' . esc_html__( 'Duplicate protection: the same event and linked record (session, invoice, etc.) only send once per page load / request.', 'mankai-crm' ) . '</p>';

	// Tabs
	echo '<div class="cp-ee-tabs cp-admin-pill-tabs" role="tablist" aria-label="' . esc_attr__( 'Email template library', 'mankai-crm' ) . '">';
	echo '<button type="button" role="tab" class="cp-ee-tab cp-admin-pill-tab' . ( 'ledger' === $scope ? ' is-active' : '' ) . '" id="cp-ee-tab-ledger" data-cp-ee-tab="ledger" aria-selected="' . ( 'ledger' === $scope ? 'true' : 'false' ) . '">' . esc_html__( 'Portal emails', 'mankai-crm' ) . '</button>';
	echo '<button type="button" role="tab" class="cp-ee-tab cp-admin-pill-tab' . ( 'wordpress' === $scope ? ' is-active' : '' ) . '" id="cp-ee-tab-wordpress" data-cp-ee-tab="wordpress" aria-selected="' . ( 'wordpress' === $scope ? 'true' : 'false' ) . '">' . esc_html__( 'WordPress emails', 'mankai-crm' ) . '</button>';
	echo '</div>';

	// Shared form
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'mankai_portal_save_email_events', 'cp_portal_email_events_nonce' );
	echo '<input type="hidden" name="action" value="mankai_portal_save_email_events" />';
	echo '<input id="cp-ee-scope-input" type="hidden" name="cp_email_library" value="' . esc_attr( $scope ) . '" />';
}

/**
 * Prints the global email settings section.
 *
 * @param array<string, mixed> $global The saved global settings.
 * @return void
 */
function mankai_portal_email_events_render_global_section( $global ) {
	// ─── Global Email Settings ───
	echo '<section class="cp-ee-section cp-ee-section--global cp-ee-global-fields" aria-labelledby="cp-ee-global-heading">';
	echo '<div class="cp-ee-section__head">';
	echo '<h2 id="cp-ee-global-heading" class="cp-ee-section__title">' . esc_html__( 'Global email settings', 'mankai-crm' ) . '</h2>';
	echo '<p class="cp-ee-section__desc">' . esc_html__( 'Default sender, branding, and test inbox. These apply across portal and WordPress email templates below.', 'mankai-crm' ) . '</p>';
	echo '</div>';
	echo '<div class="cp-ee-section__body">';

	echo '<p class="cp-ee-inline-section-title cp-ee-inline-section-title--flush">' . esc_html__( 'Sender', 'mankai-crm' ) . '</p>';
	echo '<table class="form-table cp-admin-form-table" role="presentation">';
	echo '<tr><th scope="row"><label for="cp-email-admin-test">' . esc_html__( 'Admin Test Email', 'mankai-crm' ) . '</label></th><td><input id="cp-email-admin-test" type="email" class="regular-text" name="cp_email_events[global][admin_test_email]" value="' . esc_attr( (string) ( $global['admin_test_email'] ?? '' ) ) . '" /><p class="description">' . esc_html__( 'All test sends go to this email only.', 'mankai-crm' ) . '</p></td></tr>';
	echo '<tr><th scope="row"><label for="cp-email-from-name">' . esc_html__( 'Default From Name', 'mankai-crm' ) . '</label></th><td><input id="cp-email-from-name" type="text" class="regular-text" name="cp_email_events[global][default_from_name]" value="' . esc_attr( (string) ( $global['default_from_name'] ?? '' ) ) . '" /></td></tr>';
	echo '<tr><th scope="row"><label for="cp-email-from-email">' . esc_html__( 'Default From Email', 'mankai-crm' ) . '</label></th><td><input id="cp-email-from-email" type="email" class="regular-text" name="cp_email_events[global][default_from_email]" value="' . esc_attr( (string) ( $global['default_from_email'] ?? '' ) ) . '" /><p class="description">' . esc_html__( 'Fallback sender for all email events.', 'mankai-crm' ) . '</p></td></tr>';
	echo '<tr><th scope="row"><label for="cp-email-reply-to">' . esc_html__( 'Default Reply-To', 'mankai-crm' ) . '</label></th><td><input id="cp-email-reply-to" type="email" class="regular-text" name="cp_email_events[global][default_reply_to]" value="' . esc_attr( (string) ( $global['default_reply_to'] ?? '' ) ) . '" /></td></tr>';
	echo '<tr><th scope="row">' . esc_html__( 'Content Type', 'mankai-crm' ) . '</th><td><strong>HTML</strong><input type="hidden" name="cp_email_events[global][default_content_type]" value="text/html" /></td></tr>';
	echo '</table>';

	echo '<p class="cp-ee-inline-section-title">' . esc_html__( 'Branding', 'mankai-crm' ) . '</p>';
	echo '<table class="form-table cp-admin-form-table" role="presentation">';
	echo '<tr><th scope="row"><label for="cp-email-logo-url">' . esc_html__( 'Logo URL', 'mankai-crm' ) . '</label></th><td><input id="cp-email-logo-url" type="url" class="regular-text" name="cp_email_events[global][email_logo_url]" value="' . esc_attr( (string) ( $global['email_logo_url'] ?? '' ) ) . '" placeholder="https://example.com/logo.png" /><p class="description">' . esc_html__( 'Displayed at the top of every email. Leave blank to show the business name as text.', 'mankai-crm' ) . '</p></td></tr>';
	echo '<tr><th scope="row"><label for="cp-email-accent-color">' . esc_html__( 'Accent Color', 'mankai-crm' ) . '</label></th><td><input id="cp-email-accent-color" type="color" name="cp_email_events[global][email_accent_color]" value="' . esc_attr( (string) ( $global['email_accent_color'] ?? '#262626' ) ) . '" /> <input type="text" class="small-text" id="cp-email-accent-hex" value="' . esc_attr( (string) ( $global['email_accent_color'] ?? '#262626' ) ) . '" style="width:90px;" /><p class="description">' . esc_html__( 'Used for the top stripe, CTA button, and accent highlights.', 'mankai-crm' ) . '</p></td></tr>';
	echo '<tr><th scope="row"><label for="cp-email-business-name">' . esc_html__( 'Business Name', 'mankai-crm' ) . '</label></th><td><input id="cp-email-business-name" type="text" class="regular-text" name="cp_email_events[global][email_business_name]" value="' . esc_attr( (string) ( $global['email_business_name'] ?? get_bloginfo( 'name' ) ) ) . '" /><p class="description">' . esc_html__( 'Shown in the header when no logo is set and in the footer.', 'mankai-crm' ) . '</p></td></tr>';
	echo '<tr><th scope="row"><label for="cp-email-footer-text">' . esc_html__( 'Footer Text', 'mankai-crm' ) . '</label></th><td><input id="cp-email-footer-text" type="text" class="regular-text" name="cp_email_events[global][email_footer_text]" value="' . esc_attr( (string) ( $global['email_footer_text'] ?? '' ) ) . '" placeholder="' . esc_attr__( 'Questions? Reply to this email.', 'mankai-crm' ) . '" /></td></tr>';
	echo '<tr><th scope="row"><label for="cp-email-support-email">' . esc_html__( 'Support Email', 'mankai-crm' ) . '</label></th><td><input id="cp-email-support-email" type="email" class="regular-text" name="cp_email_events[global][support_email]" value="' . esc_attr( (string) ( $global['support_email'] ?? '' ) ) . '" /><p class="description">' . esc_html__( 'Shown in the footer and available as the {{support_email}} merge tag.', 'mankai-crm' ) . '</p></td></tr>';
	echo '</table>';
	echo '</div></section>';
}

/**
 * Prints the two panels of accordions, the portal emails and the WordPress emails.
 *
 * @param string                              $scope   The library shown: ledger or wordpress.
 * @param array<string, array<string, mixed>> $defs    The portal email definitions.
 * @param array<string, array<string, mixed>> $wp_defs The WordPress email definitions.
 * @param array<string, mixed>                $config  The saved portal email config.
 * @param array<string, mixed>                $wp_cfg  The saved WordPress email config.
 * @return void
 */
function mankai_portal_email_events_render_panels( $scope, $defs, $wp_defs, $config, $wp_cfg ) {
	// ─── Panel: Portal Emails ───
	echo '<div class="cp-ee-panel' . ( 'ledger' === $scope ? ' cp-ee-panel--active' : '' ) . '" data-cp-ee-panel="ledger" role="tabpanel" id="cp-ee-panel-ledger" aria-labelledby="cp-ee-tab-ledger"' . ( 'ledger' !== $scope ? ' hidden' : '' ) . '>';
	foreach ( $defs as $event_key => $def ) {
		$event_cfg = mankai_portal_email_events_get_event_config( $event_key, $config );
		mankai_portal_email_events_render_accordion( $event_key, $def, $event_cfg, 'cp_email_events[events]', false );
	}
	echo '</div>';

	// ─── Panel: WordPress Emails ───
	echo '<div class="cp-ee-panel' . ( 'wordpress' === $scope ? ' cp-ee-panel--active' : '' ) . '" data-cp-ee-panel="wordpress" role="tabpanel" id="cp-ee-panel-wordpress" aria-labelledby="cp-ee-tab-wordpress"' . ( 'wordpress' !== $scope ? ' hidden' : '' ) . '>';
	foreach ( $wp_defs as $event_key => $def ) {
		$event_cfg = mankai_portal_wp_email_events_get_event_config( $event_key, $wp_cfg );
		mankai_portal_email_events_render_accordion( $event_key, $def, $event_cfg, 'cp_wp_email_events[events]', true );
	}
	echo '</div>';
}
