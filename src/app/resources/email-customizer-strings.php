<?php
/**
 * Resource `email-customizer`, its words: everything the Emails page and its script (assets/js/email-list-toggles.js,
 * whose words came from window.mankaiEmailList) print that is not in the data, each the same call the page makes.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `strings`.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_email_customizer_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		array(
			'title'              => __( 'Email customizer', 'mankai-crm' ),
			'subtitle'           => mankai_admin_portal_email_list_subtitle(),
			'search'             => __( 'Search', 'mankai-crm' ),
			'search_label'       => __( 'Search emails', 'mankai-crm' ),
			'search_placeholder' => __( 'Search emails…', 'mankai-crm' ),
			'design'             => __( 'Email design', 'mankai-crm' ),
			'new_long'           => __( 'New email template', 'mankai-crm' ),
			'new_short'          => __( '+ New', 'mankai-crm' ),
			'col_template'       => __( 'Template', 'mankai-crm' ),
			'col_subject'        => __( 'Subject', 'mankai-crm' ),
			'col_enabled'        => __( 'Enabled', 'mankai-crm' ),
			'col_actions'        => __( 'Actions', 'mankai-crm' ),
			'always_sent'        => __( 'Always sent', 'mankai-crm' ),
			'load_failed'        => __( 'The emails could not be loaded.', 'mankai-crm' ),
			'on'                 => __( 'Email turned on', 'mankai-crm' ),
			'off'                => __( 'Email turned off', 'mankai-crm' ),
			'still_on'           => __( 'This email is still on.', 'mankai-crm' ),
			'still_off'          => __( 'This email is still off.', 'mankai-crm' ),
			'error_title'        => __( 'Error', 'mankai-crm' ),
		)
	);
}
