<?php
/**
 * A few more words assets/js/cp-workspace.js shows, added to the boot words of the workspace page.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The words of the edit title and of the missing media picker, by the key the script asks for.
 *
 * @return array<string, string>
 */
function mankai_workspace_edit_script_strings() {
	return array(
		/* translators: %s: the name of the record being edited */
		'editingTitle'     => __( 'Editing: %s', 'mankai-crm' ),
		'mediaUnavailable' => __( 'Media picker is not available. Please refresh and try again.', 'mankai-crm' ),
	);
}
