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
			'label'             => 'WP Default: New User (Admin Notification)',
			'subject_default'   => '[{{site_name}}] New user registration',
			'greeting_default'  => 'Hello,',
			'body_default'      => 'A new user account was registered on <strong>{{site_name}}</strong>.',
			'data_rows_default' => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Username',
						'value' => '{{user_login}}',
					),
					array(
						'label' => 'Email',
						'value' => '{{user_email}}',
					),
					array(
						'label' => 'Name',
						'value' => '{{user_display_name}}',
					),
					array(
						'label' => 'Registered',
						'value' => '{{user_registered}}',
					),
				)
			),
			'cta_label_default' => 'Site admin',
			'cta_url_default'   => '{{login_url}}',
			'closing_default'   => '',
			'merge_tags'        => array( 'site_name', 'site_url', 'admin_email', 'user_login', 'user_email', 'user_display_name', 'user_registered', 'login_url', 'support_email' ),
		),
		'wp_new_user_notification_email'       => array(
			'label'             => 'WP Default: New User (Client Welcome)',
			'subject_default'   => 'Welcome to {{site_name}}',
			'greeting_default'  => 'Hi {{user_display_name}},',
			'body_default'      => 'Your account has been created on <strong>{{site_name}}</strong>. Set your password to get started.',
			'data_rows_default' => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Username',
						'value' => '{{user_login}}',
					),
					array(
						'label' => 'Email',
						'value' => '{{user_email}}',
					),
				)
			),
			'cta_label_default' => 'Set your password',
			'cta_url_default'   => '{{set_password_url}}',
			'closing_default'   => 'If you did not expect this email, please contact us right away.',
			'merge_tags'        => array( 'site_name', 'site_url', 'user_login', 'user_email', 'user_display_name', 'set_password_url', 'login_url', 'support_email' ),
		),
		'wp_retrieve_password'                 => array(
			'label'             => 'WP Default: Password Reset Request',
			'subject_default'   => 'Password reset request for {{site_name}}',
			'greeting_default'  => 'Hi {{user_display_name}},',
			'body_default'      => 'A password reset was requested for your account on <strong>{{site_name}}</strong>. If this was you, use the button below to reset your password.',
			'data_rows_default' => '',
			'cta_label_default' => 'Reset your password',
			'cta_url_default'   => '{{reset_url}}',
			'closing_default'   => 'If you did not request this, you can safely ignore this email.',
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
			'label'             => 'WP Default: Password Changed Notice',
			'subject_default'   => 'Your password was changed on {{site_name}}',
			'greeting_default'  => 'Hi {{user_display_name}},',
			'body_default'      => 'This is a confirmation that your password was changed for your account on <strong>{{site_name}}</strong>.',
			'data_rows_default' => '',
			'cta_label_default' => 'Reset password if needed',
			'cta_url_default'   => '{{lost_password_url}}',
			'closing_default'   => 'If you did not make this change, reset your password immediately.',
			'merge_tags'        => array( 'site_name', 'site_url', 'user_login', 'user_email', 'user_display_name', 'lost_password_url', 'login_url', 'support_email' ),
		),
		'wp_email_change_email'    => array(
			'label'             => 'WP Default: Email Address Changed Notice',
			'subject_default'   => 'Your email address was updated on {{site_name}}',
			'greeting_default'  => 'Hi {{user_display_name}},',
			'body_default'      => 'This is a confirmation that your account email was updated on <strong>{{site_name}}</strong>.',
			'data_rows_default' => mankai_portal_ee_rows(
				array(
					array(
						'label' => 'Previous email',
						'value' => '{{previous_email}}',
					),
					array(
						'label' => 'New email',
						'value' => '{{new_email}}',
					),
				)
			),
			'cta_label_default' => '',
			'cta_url_default'   => '',
			'closing_default'   => 'If you did not make this change, please contact us immediately.',
			'merge_tags'        => array( 'site_name', 'site_url', 'user_login', 'user_email', 'user_display_name', 'previous_email', 'new_email', 'support_email' ),
		),
	);
}
