<?php
/**
 * Canonical markup wrapper for mobile context / overflow action sheets (PS-06).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Open the shared action sheet chrome (backdrop, panel, header, scrollable body start).
 *
 * Element IDs are fixed for shell inline scripts (`#cp-ap-action-sheet`, `#cp-ap-action-sheet-panel`).
 *
 * @param array{shell_context?: string, title?: string} $args shell_context → data-cp-shell-context (e.g. user-profile, view, session-view).
 */
function mankai_context_action_sheet_open( array $args = array() ) {
	$args = wp_parse_args(
		$args,
		array(
			'shell_context' => '',
			'title'         => '',
		)
	);

	$title         = '' !== $args['title'] ? (string) $args['title'] : __( 'Actions', 'mankai-crm' );
	$shell_context = (string) $args['shell_context'];

	echo '<div class="cp-ap-action-sheet" id="cp-ap-action-sheet" hidden data-cp-shell-mobile-sheet="1" data-cp-shell-context="' . esc_attr( $shell_context ) . '">';
	echo '<div class="cp-ap-action-sheet__backdrop" tabindex="-1" aria-hidden="true"></div>';
	echo '<div id="cp-ap-action-sheet-panel" class="cp-ap-action-sheet__panel" role="dialog" aria-modal="true" aria-labelledby="cp-ap-action-sheet-title" tabindex="-1">';
	echo '<div class="cp-ap-action-sheet__header">';
	echo '<h2 id="cp-ap-action-sheet-title" class="cp-ap-action-sheet__title">' . esc_html( $title ) . '</h2>';
	echo '<button type="button" class="cp-ap-action-sheet__close" aria-label="' . esc_attr__( 'Close', 'mankai-crm' ) . '">';
	echo '<span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>';
	echo '</div>';
	echo '<div class="cp-ap-action-sheet__body">';
}

/**
 * Close body, panel, and root (call after sheet rows / sections).
 */
function mankai_context_action_sheet_close() {
	echo '</div></div></div>';
}

if ( ! function_exists( 'mankai_portal_admin_print_project_shell_mobile_action_sheet_script' ) ) {
	/**
	 * Inline script: open/close entity view action sheet (bottom sheet on narrow viewports, slide-in drawer on wide).
	 * Requires matching `data-cp-shell-context` on `#cp-ap-context-command-bar` and `#cp-ap-action-sheet` (project-view, session-view, user-profile, lead-profile, …).
	 */
	function mankai_portal_admin_print_project_shell_mobile_action_sheet_script() {
		mankai_portal_print_script_file( 'mankai-shell-action-sheet', 'assets/js/shell-action-sheet.js' );
	}
}
