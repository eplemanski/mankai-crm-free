<?php
/**
 * The "Run custom workflow" picker's script (assets/js/workflows-run-picker.js): search and selection for
 * every picker mankai_portal_render_workflow_run_picker() prints.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prints the picker script once per page, where the first picker renders (its listeners sit on the
 * document, so later pickers need nothing more).
 *
 * @return void
 */
function mankai_portal_print_workflow_run_picker_script() {
	mankai_portal_print_script_file( 'mankai-workflows-run-picker', 'assets/js/workflows-run-picker.js' );
}
