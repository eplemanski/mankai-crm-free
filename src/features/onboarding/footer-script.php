<?php
/**
 * Onboarding widget (mankai_portal_onboarding_render_footer()): the config its script reads, and the call that
 * prints the script. The script itself is assets/js/onboarding-widget.js.
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The script's config (window.mankaiOnboarding): the AJAX URL and nonce, the tasks that completed on this scan (for their
 * toasts), whether every task is handled and the finale was already shown, and the script's text.
 *
 * @param array<int,array<string,mixed>> $newly_out Tasks that completed on this scan, id and title.
 * @param bool                           $all_done  Whether every visible task is done or skipped.
 * @param array<string,mixed>            $payload   Payload from mankai_portal_onboarding_payload().
 * @return array<string,mixed>
 */
function mankai_portal_onboarding_footer_config( $newly_out, $all_done, array $payload ) {
	$cfg = array(
		'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
		'nonce'      => wp_create_nonce( 'mankai_portal_onboarding' ),
		'newly'      => $newly_out,
		'allDone'    => $all_done,
		'celebrated' => ! empty( $payload['celebrated'] ),
		'i18n'       => array(
			'taskDone'  => __( 'Task complete', 'mankai-crm' ),
			'hideTitle' => __( 'Hide setup guide?', 'mankai-crm' ),
			'hideMsg'   => __( 'You can keep using everything - this only removes the progress widget. It will not come back.', 'mankai-crm' ),
			'hideOk'    => __( 'Hide forever', 'mankai-crm' ),
			'cancel'    => __( 'Cancel', 'mankai-crm' ),
			'skip'      => __( 'Skip', 'mankai-crm' ),
			'undo'      => __( 'Undo', 'mankai-crm' ),
			'ready'     => __( 'Your CRM is ready.', 'mankai-crm' ),
			'readyMsg'  => __( 'Every setup task is complete.', 'mankai-crm' ),
		),
	);
	return $cfg;
}

/**
 * Print the widget's script where the call is, right after the widget's markup, with its config set first as
 * window.mankaiOnboarding. The file prints once per request.
 *
 * @param array<string,mixed> $cfg Config from mankai_portal_onboarding_footer_config().
 * @return void
 */
function mankai_portal_onboarding_print_footer_script( array $cfg ) {
	mankai_portal_print_script_file( 'mankai-onboarding-widget', 'assets/js/onboarding-widget.js', array( 'mankaiOnboarding' => $cfg ) );
}
