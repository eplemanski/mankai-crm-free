<?php
/**
 * Phase 07 staff page registrars. Data only — calls mankai_portal_lazy_register.
 *
 * Architecture (SLS-07): fat bodies live in $mankai_portal_lazy_files (manifest /
 * ARCH-001). This file is eager in $mankai_portal_staff_files. Do not put fats
 * back in the eager foreach. System Health stays on renderer-register.php
 * (do not register it twice).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mankai_portal_lazy_register' ) ) {
	return;
}

mankai_portal_lazy_register(
	'features/sessions/sessions-page.php',
	array(
		'routes' => array( 'sessions' ),
		'ajax'   => array(
			'mankai_portal_session_quick_status'        => 'mankai_portal_ajax_session_quick_status',
			'mankai_portal_session_deliver_gallery'     => 'mankai_portal_ajax_session_deliver_gallery',
			'mankai_portal_send_questionnaire_reminder' => 'mankai_portal_ajax_send_questionnaire_reminder',
		),
		'hooks'  => array(
			array(
				'hook'       => 'admin_init',
				'callback'   => 'mankai_portal_admin_maybe_delete_session',
				'if_request' => array( 'cp_delete_session' ),
			),
			array(
				'hook'       => 'admin_init',
				'callback'   => 'mankai_portal_intercept_session_edit_screen',
				'priority'   => 1,
				'if_pagenow' => array( 'post.php' ),
				'if_request' => array( 'post' ),
			),
			array(
				'hook'    => 'admin_init',
				'if_page' => array( 'cp-ledger-portal-sessions' ),
			),
		),
	)
);

mankai_portal_lazy_register(
	'features/sessions/edit-panels.php',
	array(
		'routes' => array( 'sessions' ),
		'ajax'   => array(
			'mankai_portal_save_session_panel' => 'mankai_portal_ajax_save_session_panel',
		),
		'hooks'  => array(
			array(
				'hook'       => 'admin_init',
				'callback'   => 'mankai_portal_admin_session_redirect_edit_to_panels_early',
				'priority'   => 1,
				'if_request' => array( 'cp_edit_session' ),
			),
		),
	)
);

// Move to another client, in the session's Actions menu (the menu is printed over AJAX: the file loads when it fires).
mankai_portal_lazy_register(
	'features/sessions/reassign-client.php',
	array(
		'ajax'  => array(
			'mankai_session_reassign_client' => 'mankai_session_reassign_ajax',
		),
		'hooks' => array(
			array(
				'hook'     => 'mankai_portal_session_actions_menu',
				'callback' => 'mankai_session_reassign_menu_item',
			),
		),
	)
);

// Booking details rows on the session view (golden hour, session details + its panel).
mankai_portal_lazy_register(
	'features/sessions/golden-hour.php',
	array( 'routes' => array( 'sessions' ) )
);

mankai_portal_lazy_register(
	'features/sessions/details-panel.php',
	array( 'routes' => array( 'sessions' ) )
);

// The session view's Activity "View all" panel (full history timeline).
mankai_portal_lazy_register(
	'features/sessions/activity-panel.php',
	array( 'routes' => array( 'sessions' ) )
);

mankai_portal_lazy_register(
	'features/sessions/details-edit-panel.php',
	array(
		'routes' => array( 'sessions' ),
		// Its form saves through edit-panels.php's handler, which needs this file loaded first.
		'hooks'  => array(
			array(
				'hook'       => 'wp_ajax_mankai_portal_save_session_panel',
				'priority'   => 1,
				'if_request' => array( 'cp_session_package' ),
			),
		),
	)
);

// What clicking Balance due asks: send a payment reminder or record a payment.
mankai_portal_lazy_register(
	'features/sessions/balance-choice.php',
	array( 'routes' => array( 'sessions' ) )
);

// The Record payment side panel; its form posts to the handler in src/shell/actions.php.
// Old ?cp_session_payment= page links redirect to it before any output.
mankai_portal_lazy_register(
	'features/sessions/payment-panel.php',
	array(
		'routes' => array( 'sessions' ),
		'hooks'  => array(
			array(
				'hook'       => 'admin_init',
				'callback'   => 'mankai_portal_admin_session_payment_page_redirect',
				'priority'   => 1,
				'if_request' => array( 'cp_session_payment' ),
			),
		),
	)
);

// An old bare /invoices/account/ address goes to the list (admin_init at 1, once the route is known).
mankai_portal_lazy_register(
	'features/invoices/old-links.php',
	array( 'routes' => array( 'invoices' ) )
);

// The invoice Actions menu's admin-ajax handlers (cancel, reopen, delete).
mankai_portal_lazy_register(
	'features/invoices/workspace-ajax.php',
	array(
		'ajax' => array(
			'mankai_ws_invoice_cancel' => 'mankai_workspace_invoice_ajax_cancel',
			'mankai_ws_invoice_delete' => 'mankai_workspace_invoice_ajax_delete',
		),
	)
);

mankai_portal_lazy_register(
	'features/forms/form-builder-page.php',
	array(
		'routes' => array( 'forms' ),
		'ajax'   => array(
			'mankai_fb_save_form' => 'mankai_fb_ajax_save_form',
		),
		'hooks'  => array(
			array(
				'hook'     => 'admin_init',
				'callback' => 'mankai_portal_admin_intake_forms_early_actions',
				'if_page'  => array( 'cp-ledger-portal-intake-forms' ),
			),
			array(
				'hook'     => 'admin_init',
				'callback' => 'mankai_portal_admin_forms_early_actions',
				'gate'     => 'or',
				'if_page'  => array( 'cp-ledger-portal-forms' ),
				'if_route' => array( 'forms' ),
			),
		),
	)
);

mankai_portal_lazy_register(
	'features/galleries/renderer.php',
	array(
		'routes' => array( 'galleries' ),
		'hooks'  => array(
			array(
				'hook'       => 'admin_init',
				'callback'   => 'mankai_portal_maybe_export_gallery_selections_csv',
				'if_request' => array( 'cp_export_selections' ),
			),
			array(
				'hook'       => 'admin_init',
				'callback'   => 'mankai_portal_maybe_download_gallery_selections_zip',
				'if_request' => array( 'cp_download_selections_zip' ),
			),
			array(
				'hook'       => 'admin_init',
				'callback'   => 'mankai_portal_maybe_handle_gallery_create_redirect',
				'if_request' => array( 'cp_add_gallery', 'cp_deliver_gallery' ),
			),
			array(
				'hook'    => 'admin_init',
				'if_page' => array( 'cp-ledger-portal-galleries' ),
			),
		),
	)
);

mankai_portal_lazy_register(
	'features/clients/leads-page.php',
	array(
		'routes' => array( 'leads', 'users' ),
		'hooks'  => array(
			array(
				'hook'       => 'admin_init',
				'callback'   => 'mankai_portal_admin_handle_lead_notes_save',
				'if_request' => array( 'cp_lead_save_notes' ),
			),
			array(
				'hook'    => 'admin_init',
				'if_page' => array( 'cp-ledger-portal-leads' ),
			),
		),
	)
);

mankai_portal_lazy_register(
	'features/clients/users-page.php',
	array(
		'routes' => array( 'users' ),
		'ajax'   => array(
			'mankai_portal_add_client'          => 'mankai_portal_ajax_add_client',
			'mankai_portal_send_password_reset' => 'mankai_portal_ajax_send_password_reset',
			'mankai_portal_set_user_avatar'     => 'mankai_portal_ajax_set_user_avatar',
		),
		'hooks'  => array(
			array(
				'hook'    => 'admin_init',
				'if_page' => array( 'cp-ledger-portal-users' ),
			),
		),
	)
);

mankai_portal_lazy_register(
	'features/doc-templates/renderer.php',
	array(
		'routes'     => array( 'doc-templates' ),
		'admin_post' => array(
			'mankai_portal_save_doc_template'   => 'mankai_portal_handle_save_doc_template',
			'mankai_portal_delete_doc_template' => 'mankai_portal_handle_delete_doc_template',
		),
		'hooks'      => array(
			array(
				'hook'     => 'admin_enqueue_scripts',
				'callback' => 'mankai_portal_doc_templates_enqueue_tiptap_assets',
				'priority' => 5,
				'gate'     => 'or',
				'if_route' => array( 'doc-templates' ),
				'if_page'  => array( 'cp-ledger-portal-doc-templates' ),
			),
		),
	)
);

mankai_portal_lazy_register(
	'features/workflows/workflows-page.php',
	array(
		'routes'     => array( 'workflows' ),
		'ajax'       => array(
			'mankai_portal_wf_run_history' => 'mankai_portal_ajax_wf_run_history',
			'mankai_portal_apply_workflow' => 'mankai_portal_ajax_apply_workflow',
		),
		'admin_post' => array(
			'mankai_portal_wf_run_history_csv' => 'mankai_portal_admin_wf_run_history_csv_handler',
		),
		'hooks'      => array(
			array(
				'hook'    => 'admin_init',
				'if_page' => array( 'cp-ledger-portal-workflows' ),
			),
		),
	)
);

mankai_portal_lazy_register(
	'features/calendar/calendar-page.php',
	array(
		'routes' => array( 'calendar' ),
		'hooks'  => array(
			array(
				'hook'    => 'admin_init',
				'if_page' => array( 'cp-ledger-portal-calendar' ),
			),
		),
	)
);

mankai_portal_lazy_register(
	'features/comm-settings/renderer.php',
	array(
		'routes' => array( 'comm-settings' ),
		'ajax'   => array(
			'mankai_comm_send_test_email' => 'mankai_comm_handle_send_test_email',
		),
	)
);

mankai_portal_lazy_register(
	'features/quick-emails/renderer.php',
	array(
		'routes' => array( 'quick-emails' ),
		'ajax'   => array(
			'mankai_comm_save_quick_email'   => 'mankai_comm_ajax_save_quick_email',
			'mankai_comm_delete_quick_email' => 'mankai_comm_ajax_delete_quick_email',
		),
		'hooks'  => array(
			array(
				'hook'            => 'admin_init',
				'callback'        => 'mankai_comm_install_default_quick_emails',
				'if_option_empty' => 'mankai_comm_quick_emails',
			),
		),
	)
);

mankai_portal_lazy_register(
	'features/coupons/renderer.php',
	array(
		'routes' => array( 'coupons' ),
	)
);

mankai_portal_lazy_register(
	'features/gift-cards/renderer.php',
	array(
		'routes' => array( 'gift-cards' ),
	)
);

mankai_portal_lazy_register(
	'features/login-customizer/settings-renderer.php',
	array(
		'routes'     => array(),
		'admin_post' => array(
			'mankai_portal_save_login_settings' => 'mankai_portal_admin_save_login_settings',
		),
		'hooks'      => array(
			array(
				'hook'    => 'admin_init',
				'if_page' => array( 'cp-ledger-portal-login' ),
			),
			array(
				'hook'     => 'admin_enqueue_scripts',
				'callback' => 'mankai_portal_login_page_enqueue',
				'if_page'  => array( 'cp-ledger-portal-login' ),
			),
		),
	)
);

mankai_portal_lazy_register(
	'features/setup-wizard/renderer.php',
	array(
		'routes' => array(),
		'hooks'  => array(
			array(
				'hook'    => 'admin_init',
				'if_page' => array( 'cp-ledger-portal-setup' ),
			),
		),
	)
);

mankai_portal_lazy_register(
	'features/email-customizer/renderer.php',
	array(
		'routes' => array( 'email-customizer' ),
		// The editor's saves (mankai_ec_save, mankai_ec_delete, mankai_ec_layout_save, mankai_ec_image_check) are the Pro module's: src/pro/email-customizer/bootstrap.php.
		'ajax'   => array(
			'mankai_ec_toggle'    => 'mankai_admin_portal_ec_ajax_toggle',
			'mankai_ec_send_test' => 'mankai_admin_portal_ec_ajax_send_test',
		),
	)
);

mankai_portal_lazy_register(
	'../includes/admin/settings-page.php',
	array(
		'routes' => array( 'settings' ),
		'hooks'  => array(
			array(
				'hook'    => 'admin_init',
				'if_page' => array( 'cp-ledger-portal-portal-foundation' ),
			),
		),
	)
);

mankai_portal_lazy_register(
	'shell/settings.php',
	array(
		'routes' => array( 'settings' ),
		'ajax'   => array(
			'mankai_admin_portal_save_settings' => 'mankai_admin_portal_handle_save_settings',
		),
		'hooks'  => array(
			array(
				'hook'    => 'admin_init',
				'if_page' => array( 'cp-ledger-portal-portal-foundation' ),
			),
			array(
				'hook'     => 'admin_init',
				'if_route' => array( 'settings' ),
			),
		),
	)
);

// The Settings look (cards, rows, switches) and its scripts, also for the theme's Website pages.
mankai_portal_lazy_register(
	'shell/settings-kit.php',
	array( 'routes' => array( 'settings', 'website' ) )
);

mankai_portal_lazy_register(
	'shell/settings-scripts.php',
	array( 'routes' => array( 'settings', 'website' ) )
);

mankai_portal_lazy_register(
	'features/clients/list-hub.php',
	array(
		'routes' => array( 'users', 'leads' ),
		'ajax'   => array(
			'mankai_portal_client_hub_get'         => 'mankai_portal_ajax_client_hub_get',
			'mankai_portal_client_hub_save'        => 'mankai_portal_ajax_client_hub_save',
			'mankai_portal_client_hub_create'      => 'mankai_portal_ajax_client_hub_create',
			'mankai_portal_client_hub_grant_login' => 'mankai_portal_ajax_client_hub_grant_login',
		),
	)
);

// The personal-data tools in the Clients pane: export and erase through WordPress's privacy requests.
mankai_portal_lazy_register(
	'features/privacy/client-actions.php',
	array(
		'routes' => array( 'users', 'leads' ),
		'ajax'   => array(
			'mankai_privacy_client_status'      => 'mankai_privacy_ajax_client_status',
			'mankai_privacy_client_request'     => 'mankai_privacy_ajax_client_request',
			'mankai_privacy_client_resend'      => 'mankai_privacy_ajax_client_resend',
			'mankai_privacy_client_export_step' => 'mankai_privacy_ajax_client_export_step',
			'mankai_privacy_client_erase_step'  => 'mankai_privacy_ajax_client_erase_step',
		),
	)
);

mankai_portal_lazy_register(
	'features/print-orders/edit-panels.php',
	array(
		'routes' => array( 'print-orders' ),
		'ajax'   => array(
			'mankai_portal_save_print_order_panel' => 'mankai_portal_ajax_save_print_order_panel',
		),
		'hooks'  => array(
			array(
				'hook'       => 'admin_init',
				'callback'   => 'mankai_portal_admin_print_order_redirect_edit_to_panels_early',
				'priority'   => 1,
				'if_request' => array( 'cp_edit_print_order' ),
			),
		),
	)
);

mankai_portal_lazy_register(
	'features/print-orders/renderer.php',
	array(
		'routes' => array( 'print-orders' ),
		'ajax'   => array(
			'mankai_portal_update_print_order_status' => 'mankai_portal_ajax_update_print_order_status',
		),
		'hooks'  => array(
			array(
				'hook'       => 'admin_init',
				'callback'   => 'mankai_portal_handle_print_order_receipt_view',
				'priority'   => 4,
				'if_request' => array( 'cp_po_receipt' ),
			),
			array(
				'hook'       => 'admin_init',
				'callback'   => 'mankai_portal_handle_print_order_zip_download',
				'if_request' => array( 'cp_po_download' ),
			),
			array(
				'hook'    => 'admin_init',
				'if_page' => array( 'cp-ledger-portal-print-orders' ),
			),
		),
	)
);
