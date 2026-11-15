<?php
/**
 * Workflows: the old run-history links go to the Workflows list the browser draws, with the history open, before
 * anything is printed.
 *
 * `cp_wf_activity=<id>` (and `wf_id=<id>` with no builder key beside it) was the page of a workflow's run history; the PHP page
 * sent it to the list with the history popup, which the screen opens for `cp_wf_hist=<id>`. The builder's addresses
 * (`cp_wf_edit`, `cp_wf_new`) are not here, apart from one thing the PHP page did first: with no builder attached, a custom
 * workflow the studio's mode does not use (mankai_app_workflows_scope_redirects()) goes back to the list.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_init', 'mankai_app_old_link_workflows', 6 );

/**
 * The workflow an old run-history link names, as the PHP page read it.
 *
 * @return string The workflow's id; '' when the address is not an old history link (or names none).
 */
function mankai_app_old_link_workflows_history() {
	if ( mankai_request_has_get( 'cp_wf_activity' ) ) {
		return mankai_request_get_key( 'cp_wf_activity' );
	}
	if ( mankai_request_has_get( 'wf_id' ) && ! mankai_request_has_get( 'cp_wf_edit' ) && ! mankai_request_has_get( 'cp_wf_new' ) ) {
		return mankai_request_get_key( 'wf_id' );
	}
	return '';
}

/**
 * Early action: an old run-history link goes to the list with that workflow's history open.
 *
 * @return void
 */
function mankai_app_old_link_workflows() {
	if ( 'workflows' !== mankai_app_old_link_route() ) {
		return;
	}
	$id = mankai_app_old_link_workflows_history();
	if ( '' !== $id && mankai_app_old_link_goes_to( 'workflows' ) ) {
		mankai_app_old_link_go( 'workflows', array( 'cp_wf_hist' => $id ) );
	}
	$edit = mankai_request_get_key( 'cp_wf_edit' );
	if ( '' !== $edit && ! has_filter( 'mankai_portal_wf_render_builder' ) && mankai_app_workflows_scope_redirects( $edit ) && mankai_app_old_link_goes_to( 'workflows' ) ) {
		mankai_app_old_link_go( 'workflows' );
	}
}
