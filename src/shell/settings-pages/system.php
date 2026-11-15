<?php
/**
 * Settings > System Health > Data management: whether deleting the plugin
 * also deletes its data (`cps[wipe_on_uninstall]`, option
 * mankai_portal_wipe_on_uninstall, read on uninstall by src/core/lifecycle.php).
 *
 * The old "Diagnostics banner" switch is gone: nothing reads its setting
 * since the banner itself was removed.
 *
 * Built as nodes (settings-nodes.php): the PHP page prints them, and the browser-drawn page draws the same list.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Data management page.
 *
 * @return void
 */
function mankai_admin_portal_settings_render_data_management() {
	mankai_settings_print( mankai_admin_portal_settings_data_management_nodes() );
}

/**
 * Data management page, as nodes.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_admin_portal_settings_data_management_nodes() {
	return array(
		mankai_settings_n_card(
			'cps-sec-data',
			__( 'Deleting the plugin', 'mankai-crm' ),
			array(
				'desc'  => __( 'What happens to your data if Mankai CRM is deleted from WordPress. Turning the plugin off never deletes anything.', 'mankai-crm' ),
				'icon'  => 'alert',
				'tone'  => 'red',
				'class' => 'cps-card--danger',
			),
			array(
				mankai_settings_n_switch_row(
					'cps[wipe_on_uninstall]',
					(bool) get_option( 'mankai_portal_wipe_on_uninstall', false ),
					__( 'Delete all CRM data too', 'mankai-crm' ),
					__( 'When you delete the plugin, everything Mankai CRM keeps is erased for good: clients\' sessions, invoices, payments, quotes, conversations, galleries and their photos, documents, forms and answers, leads, expenses, gift cards, coupons, the email log, every private file (receipts, attachments, uploads) and all settings, and the client portal pages it made go to the Trash. What stays: your clients\' WordPress user accounts (delete them under Users if you want them gone), your own Media Library uploads and the site\'s time zone. Leave it off if you might reinstall.', 'mankai-crm' ),
					array(
						'id'   => 'cps-wipe-on-uninstall',
						'tone' => 'danger',
					)
				),
			)
		),
	);
}
