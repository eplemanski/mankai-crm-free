<?php
/**
 * Documents: an editor address that opens no editor goes to the list the browser draws, before anything is printed.
 *
 * `edit=<id>` of a template that is not there, `edit=` with nothing, and `new=` with nothing are the Documents route's
 * editor addresses (the template editor screen takes the route for them), yet the page resolved each of them to the list.
 * The list has no PHP page any more, so they go to it, with the list's own keys (search, category, session, page).
 * A real `edit`, `new`, and a module's own surface (`library`, `starter_preview`) are not taken here.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_init', 'mankai_app_old_link_doc_templates', 6 );

/**
 * Whether this address names an editor key yet resolves to the list, as the PHP page decided it.
 *
 * @return bool
 */
function mankai_app_old_link_doc_templates_is_list() {
	if ( ! mankai_request_has_get( 'edit' ) && ! mankai_request_has_get( 'new' ) ) {
		return false;
	}
	mankai_portal_lazy_require( 'features/doc-templates/renderer.php' );
	$edit = mankai_request_get_key( 'edit' );
	$has  = '' !== $edit && null !== mankai_portal_doc_get_template( $edit );
	return 'hub' === mankai_portal_doc_templates_resolve_surface( mankai_request_get_source(), $has );
}

/**
 * Early action: an editor address that opens no editor goes to the Documents list.
 *
 * @return void
 */
function mankai_app_old_link_doc_templates() {
	if ( 'doc-templates' !== mankai_app_old_link_route() ) {
		return;
	}
	// Not mankai_app_old_link_goes_to(): the address names an editor key, so the route draws the editor screen (which is off here) and says nothing of the list; the list is retired and always on, and where it cannot draw it prints the retired card.
	if ( mankai_app_is_staff() && mankai_app_old_link_doc_templates_is_list() ) {
		mankai_app_old_link_go( 'doc-templates', mankai_app_old_link_carry( array( 'cp_doc_search', 'cp_doc_cat', 'cp_doc_entity', 'cp_dt_page' ) ) );
	}
}
