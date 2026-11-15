<?php
/**
 * The session view's action sheet (the Actions menu on narrow screens).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The session view's action sheet on narrow screens (the command bar's actions, as a list).
 *
 * @param array<string, mixed> $a Context URLs and flags.
 */
function mankai_portal_admin_render_session_shell_mobile_action_sheet( array $a ) {
	require_once __DIR__ . '/actions-menu-rows.php';

	mankai_context_action_sheet_open( array( 'shell_context' => 'session-view' ) );

	echo '<div class="cp-ap-action-sheet__body-stack">';

	// The grids come from their data (actions-menu-rows.php); a screen that draws them itself fills the placeholder.
	echo mankai_portal_session_view_part( 'session-sheet', array( 'sections' => mankai_portal_session_sheet_sections( $a ) ), 'mankai_portal_session_render_sheet_sections' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.

	echo '</div>';

	mankai_context_action_sheet_close();
}
