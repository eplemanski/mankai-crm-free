<?php
/**
 * Session type editor (route session-types, ?cp_edit_st=): its script (assets/js/session-types-editor.js)
 * and the script's data.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/extra-images.php';

/**
 * How many billing phases a session type may have.
 *
 * @return int
 */
function mankai_portal_session_type_milestones_max() {
	$max = defined( 'MANKAI_PORTAL_PROJECT_MILESTONES_MAX' ) ? (int) MANKAI_PORTAL_PROJECT_MILESTONES_MAX : 30;
	return $max < 1 ? 30 : $max;
}

/**
 * Registers the editor's value rules (assets/js/session-type-editor-rules.js, window.mankaiStEditorRules), which the page's
 * script and the browser-drawn editor share, and returns its handle for a script's dependency list.
 *
 * @return string Script handle.
 */
function mankai_portal_session_type_editor_rules_script() {
	$handle = 'mankai-session-type-editor-rules';
	if ( ! wp_script_is( $handle, 'registered' ) ) {
		$rel  = 'assets/js/session-type-editor-rules.js';
		$path = trailingslashit( MANKAI_PORTAL_DIR ) . $rel;
		wp_register_script( $handle, trailingslashit( MANKAI_PORTAL_URL ) . $rel, array(), file_exists( $path ) ? (string) filemtime( $path ) : false, true );
	}
	return $handle;
}

/**
 * The phase cards' limits and labels (window.mankaiStMsCfg).
 *
 * @return array
 */
function mankai_portal_session_type_milestones_ui_strings() {
	return array(
		'max'          => mankai_portal_session_type_milestones_max(),
		'phTitle'      => __( 'e.g. Booking · Gallery', 'mankai-crm' ),
		'phDesc'       => __( 'Extra detail on the invoice', 'mankai-crm' ),
		'lblTitle'     => __( 'Title', 'mankai-crm' ),
		'lblTitleAria' => __( 'Phase title', 'mankai-crm' ),
		'lblAmount'    => __( 'Amount', 'mankai-crm' ),
		'lblDesc'      => __( 'Description', 'mankai-crm' ),
		'strUp'        => __( 'Move up', 'mankai-crm' ),
		'strDown'      => __( 'Move down', 'mankai-crm' ),
		'strRemove'    => __( 'Remove phase', 'mankai-crm' ),
		'strToolbar'   => __( 'Reorder phase', 'mankai-crm' ),
		'seed1'        => __( 'Booking', 'mankai-crm' ),
		'seed2'        => __( 'Gallery', 'mankai-crm' ),
	);
}

/**
 * The rest of the editor script's data (window.mankaiStEditor).
 *
 * @param array $strings The live summary's strings and settings.
 * @return array
 */
function mankai_portal_session_type_editor_script_data( array $strings ) {
	return array(
		'strings'             => $strings,
		'featuredAdd'         => __( 'Add image', 'mankai-crm' ),
		'featuredChange'      => __( 'Change image', 'mankai-crm' ),
		'featuredFrameTitle'  => __( 'Select featured image', 'mankai-crm' ),
		'featuredFrameButton' => __( 'Use image', 'mankai-crm' ),
		'archiveTitle'        => __( 'Archive session type', 'mankai-crm' ),
		'archiveMessage'      => __( 'Moves it to the archive. Existing sessions keep it.', 'mankai-crm' ),
		'archiveConfirm'      => _x( 'Archive', 'button: archive it', 'mankai-crm' ),
		'archiveCancel'       => __( 'Cancel', 'mankai-crm' ),
	);
}
