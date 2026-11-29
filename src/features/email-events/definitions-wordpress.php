<?php
/**
 * The WordPress account emails the studio can restyle: new user, password reset, password changed
 * and email changed.
 *
 * The two groups are joined in this order by mankai_portal_wp_email_events_get_event_definitions()
 * (mankai-crm-email-events.php), which adds the recipient note to each and applies the filter.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The new user (admin and client) and password reset request emails.
 *
 * @return array<string, array<string, mixed>> Event definitions keyed by event key.
 */
function mankai_portal_wp_email_events_account_definitions() {
	return array(
		'wp_new_user_notification_email_admin' => array(
			'label'             => __( 'WP Default: New User (Admin Notification)', 'mankai-crm' ),
			/* translators: {{site_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'   => __( '[{{site_name}}] New user registration', 'mankai-crm' ),
			'greeting_default'  => __( 'Hello,', 'mankai-crm' ),
			/* translators: {{site_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'      => __( 'A new user account was registered on <strong>{{site_name}}</strong>.', 'mankai-crm' ),
			'data_rows_default' => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Username', 'mankai-crm' ),
						'value' => '{{user_login}}',
					),
					array(
						'label' => __( 'Email', 'mankai-crm' ),
						'value' => '{{user_email}}',
					),
					array(
						'label' => __( 'Name', 'mankai-crm' ),
						'value' => '{{user_display_name}}',
					),
					array(
						'label' => __( 'Registered', 'mankai-crm' ),
						'value' => '{{user_registered}}',
					),
				)
			),
			'cta_label_default' => __( 'Site admin', 'mankai-crm' ),
			'cta_url_default'   => '{{login_url}}',
			'closing_default'   => '',
			'merge_tags'        => array( 'site_name', 'site_url', 'admin_email', 'user_login', 'user_email', 'user_display_name', 'user_registered', 'login_url', 'support_email' ),
		),
		'wp_new_user_notification_email'       => array(
			'label'             => __( 'WP Default: New User (Client Welcome)', 'mankai-crm' ),
			/* translators: {{site_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'   => __( 'Welcome to {{site_name}}', 'mankai-crm' ),
			/* translators: {{user_display_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'  => __( 'Hi {{user_display_name}},', 'mankai-crm' ),
			/* translators: {{site_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'      => __( 'Your account has been created on <strong>{{site_name}}</strong>. Set your password to get started.', 'mankai-crm' ),
			'data_rows_default' => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Username', 'mankai-crm' ),
						'value' => '{{user_login}}',
					),
					array(
						'label' => __( 'Email', 'mankai-crm' ),
						'value' => '{{user_email}}',
					),
				)
			),
			'cta_label_default' => __( 'Set your password', 'mankai-crm' ),
			'cta_url_default'   => '{{set_password_url}}',
			'closing_default'   => __( 'If you did not expect this email, please contact us right away.', 'mankai-crm' ),
			'merge_tags'        => array( 'site_name', 'site_url', 'user_login', 'user_email', 'user_display_name', 'set_password_url', 'login_url', 'support_email' ),
		),
		'wp_retrieve_password'                 => array(
			'label'             => __( 'WP Default: Password Reset Request', 'mankai-crm' ),
			/* translators: {{site_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'   => __( 'Password reset request for {{site_name}}', 'mankai-crm' ),
			/* translators: {{user_display_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'  => __( 'Hi {{user_display_name}},', 'mankai-crm' ),
			/* translators: {{site_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'      => __( 'A password reset was requested for your account on <strong>{{site_name}}</strong>. If this was you, use the button below to reset your password.', 'mankai-crm' ),
			'data_rows_default' => '',
			'cta_label_default' => __( 'Reset your password', 'mankai-crm' ),
			'cta_url_default'   => '{{reset_url}}',
			'closing_default'   => __( 'If you did not request this, you can safely ignore this email.', 'mankai-crm' ),
			'merge_tags'        => array( 'site_name', 'site_url', 'user_login', 'user_email', 'user_display_name', 'reset_url', 'login_url', 'support_email' ),
		),
	);
}

/**
 * The password changed and email address changed notices.
 *
 * @return array<string, array<string, mixed>> Event definitions keyed by event key.
 */
function mankai_portal_wp_email_events_account_notice_definitions() {
	return array(
		'wp_password_change_email' => array(
			'label'             => __( 'WP Default: Password Changed Notice', 'mankai-crm' ),
			/* translators: {{site_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'   => __( 'Your password was changed on {{site_name}}', 'mankai-crm' ),
			/* translators: {{user_display_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'  => __( 'Hi {{user_display_name}},', 'mankai-crm' ),
			/* translators: {{site_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'      => __( 'This is a confirmation that your password was changed for your account on <strong>{{site_name}}</strong>.', 'mankai-crm' ),
			'data_rows_default' => '',
			'cta_label_default' => __( 'Reset password if needed', 'mankai-crm' ),
			'cta_url_default'   => '{{lost_password_url}}',
			'closing_default'   => __( 'If you did not make this change, reset your password immediately.', 'mankai-crm' ),
			'merge_tags'        => array( 'site_name', 'site_url', 'user_login', 'user_email', 'user_display_name', 'lost_password_url', 'login_url', 'support_email' ),
		),
		'wp_email_change_email'    => array(
			'label'             => __( 'WP Default: Email Address Changed Notice', 'mankai-crm' ),
			/* translators: {{site_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'subject_default'   => __( 'Your email address was updated on {{site_name}}', 'mankai-crm' ),
			/* translators: {{user_display_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'greeting_default'  => __( 'Hi {{user_display_name}},', 'mankai-crm' ),
			/* translators: {{site_name}} are merge tags the email fills in when it is sent; keep them exactly as written. */
			'body_default'      => __( 'This is a confirmation that your account email was updated on <strong>{{site_name}}</strong>.', 'mankai-crm' ),
			'data_rows_default' => mankai_portal_ee_rows(
				array(
					array(
						'label' => __( 'Previous email', 'mankai-crm' ),
						'value' => '{{previous_email}}',
					),
					array(
						'label' => __( 'New email', 'mankai-crm' ),
						'value' => '{{new_email}}',
					),
				)
			),
			'cta_label_default' => '',
			'cta_url_default'   => '',
			'closing_default'   => __( 'If you did not make this change, please contact us immediately.', 'mankai-crm' ),
			'merge_tags'        => array( 'site_name', 'site_url', 'user_login', 'user_email', 'user_display_name', 'previous_email', 'new_email', 'support_email' ),
		),
	);
}
