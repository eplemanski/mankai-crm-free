<?php
/**
 * Whether the public booking page offers a session type's add-ons.
 *
 * A type can carry a stored add-on catalog, but a client can pick add-ons only when the add-ons module
 * is present (it draws the step and validates the selection). Without it the booking flows exactly as
 * for a type with no add-ons: no step, no add-on price list, no payment step forced by add-on prices.
 *
 * @package Mankai_CRM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether a module is present that draws the add-ons step on the booking page.
 *
 * Same test the staff panel uses for its add-ons editor.
 *
 * @return bool
 */
function mankai_portal_booking_addons_module_present() {
	return (bool) has_action( 'mankai_bf_render_addons_step' );
}

/**
 * The type's add-on catalog as a client may see it: the stored list when the module is present, else nothing.
 *
 * @param mixed $session_type_data Session type row as booking reads it.
 * @return array<int,mixed>
 */
function mankai_portal_booking_offered_addon_items( $session_type_data ) {
	if ( ! mankai_portal_booking_addons_module_present() || ! is_array( $session_type_data ) ) {
		return array();
	}
	$items = $session_type_data['addon_items'] ?? array();
	return ( is_array( $items ) && $items ) ? array_values( $items ) : array();
}

/**
 * Whether the type has priced add-ons a client can actually pick (so the booking owes a payment step for them).
 *
 * @param mixed $session_type_data Session type row as booking reads it.
 * @return bool
 */
function mankai_portal_booking_offers_priced_addons( $session_type_data ) {
	return mankai_portal_booking_addons_module_present() && mankai_portal_session_type_has_priced_addons( $session_type_data );
}
