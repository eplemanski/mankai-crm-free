<?php
/**
 * Forms: the old new-form and delete links go to the Forms hub the browser draws, before anything is printed.
 *
 * `cp_new_form` always opened the hub (a link never creates a form; the builder creates one when it saves). `cp_delete_form`
 * without its nonce deleted nothing and showed the hub. A delete link with a nonce is still answered first by
 * mankai_portal_admin_forms_early_actions() (src/features/forms/form-builder-page.php: it deletes with an Undo offer and
 * redirects to the hub), so it is not taken here.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_init', 'mankai_app_old_link_forms', 6 );

/**
 * Early action: the old new-form link, and a delete link with no nonce, go to the Forms hub.
 *
 * @return void
 */
function mankai_app_old_link_forms() {
	if ( 'forms' !== mankai_app_old_link_route() ) {
		return;
	}
	$delete_without_nonce = mankai_request_has_get( 'cp_delete_form' ) && ! mankai_request_has_get( '_wpnonce' );
	if ( ( mankai_request_has_get( 'cp_new_form' ) || $delete_without_nonce ) && mankai_app_old_link_goes_to( 'forms' ) ) {
		mankai_app_old_link_go( 'forms' );
	}
}
