<?php
/**
 * The shared dialog's default words, translated.
 *
 * The script assets/js/cp-portal-dialog.js (the confirm, alert, prompt and copy-link dialogs of the staff CRM and
 * the client portal) falls back to these when a caller names no label of its own. It reads them from
 * window.mankaiPortalDialogLabels, printed just before it on every page that enqueues it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The default words of the shared dialog, by the key the script asks for.
 *
 * @return array<string, string>
 */
function mankai_portal_dialog_labels() {
	return array(
		'cancel'          => __( 'Cancel', 'mankai-crm' ),
		'confirm'         => __( 'Confirm', 'mankai-crm' ),
		'continue'        => __( 'Continue', 'mankai-crm' ),
		'delete'          => __( 'Delete', 'mankai-crm' ),
		'ok'              => _x( 'OK', 'button: close the message', 'mankai-crm' ),
		'save'            => __( 'Save', 'mankai-crm' ),
		'close'           => __( 'Close', 'mankai-crm' ),
		'copy'            => __( 'Copy', 'mankai-crm' ),
		'copied'          => __( 'Copied', 'mankai-crm' ),
		'copiedMsg'       => __( 'Link copied to clipboard.', 'mankai-crm' ),
		'copyLink'        => __( 'Copy link', 'mankai-crm' ),
		'copyHint'        => __( 'Select the text below or use Copy.', 'mankai-crm' ),
		'copyManually'    => __( 'Copy manually', 'mankai-crm' ),
		'copyManuallyMsg' => __( 'Select the link and copy with Ctrl+C / ⌘C.', 'mankai-crm' ),
	);
}

/**
 * Hand the words to the script just before the page prints it (any page that enqueues cp-portal-dialog).
 *
 * @return void
 */
function mankai_portal_dialog_print_labels() {
	if ( ! wp_script_is( 'mankai-portal-dialog', 'enqueued' ) ) {
		return;
	}
	wp_localize_script( 'mankai-portal-dialog', 'mankaiPortalDialogLabels', mankai_portal_dialog_labels() );
}

add_action( 'wp_print_scripts', 'mankai_portal_dialog_print_labels', 1 );
add_action( 'admin_print_scripts', 'mankai_portal_dialog_print_labels', 1 );
