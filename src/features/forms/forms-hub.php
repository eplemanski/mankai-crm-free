<?php
/**
 * The Forms hub's data (route forms): what the hub's card for a session type questionnaire or the contact form
 * says. The hub is drawn by the browser (assets/js/src/app/screens/forms/); src/app/resources/forms.php reads these.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The session types the hub has a card for: one per type, archived types left out (they are retired, so they get
 * no card, features/session-types/archive.php; their stored questionnaire is untouched and comes back with them on
 * restore).
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_fb_hub_session_types() {
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$types    = is_array( $settings['session_types'] ?? null ) ? $settings['session_types'] : array();
	return function_exists( 'mankai_session_types_exclude_archived' ) ? mankai_session_types_exclude_archived( $types ) : $types;
}

/**
 * The hub's session types split into the active ones (listed first) and the inactive ones (folded away); a type
 * with no key has no card.
 *
 * @param array<int,array<string,mixed>> $types From mankai_fb_hub_session_types().
 * @return array{active:array<int,array<string,mixed>>,inactive:array<int,array<string,mixed>>}
 */
function mankai_fb_hub_split_types( array $types ) {
	$split = array(
		'active'   => array(),
		'inactive' => array(),
	);
	foreach ( $types as $st ) {
		if ( ! sanitize_key( $st['key'] ?? '' ) ) {
			continue;
		}
		$split[ ! isset( $st['active'] ) || ! empty( $st['active'] ) ? 'active' : 'inactive' ][] = $st;
	}
	return $split;
}

/**
 * What a session type's card shows, as data (the card is printed from it, and the browser-drawn hub sends it).
 *
 * @param array<string,mixed> $st A session type from the portal foundation settings.
 * @return array<string,mixed> key, label (as stored), search (what the search matches), active, has_form, fields, steps, edit_url, photo, booking_url.
 */
function mankai_fb_hub_session_card_facts( array $st ) {
	$key      = sanitize_key( $st['key'] ?? '' );
	$label    = (string) ( $st['label'] ?? $key );
	$form     = $st['questionnaire_form'] ?? null;
	$has_form = is_array( $form ) && ! empty( $form['form_id'] );

	$featured_id  = absint( $st['featured_image'] ?? 0 );
	$featured_url = $featured_id ? (string) wp_get_attachment_image_url( $featured_id, 'thumbnail' ) : '';
	if ( ! $featured_url && $featured_id ) {
		$featured_url = (string) wp_get_attachment_image_url( $featured_id, 'medium' );
	}

	return array(
		'key'         => $key,
		'label'       => $label,
		'search'      => strtolower( esc_html( $label ) ),
		'active'      => ! isset( $st['active'] ) || ! empty( $st['active'] ),
		'has_form'    => $has_form,
		'fields'      => $has_form ? count( mankai_fb_flatten_form_fields( $form ) ) : 0,
		'steps'       => $has_form ? count( $form['steps'] ?? array() ) : 0,
		'edit_url'    => ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE ) ? mankai_admin_portal_url( 'forms', array( 'cp_edit_form' => $key ) ) : admin_url( 'admin.php?page=cp-ledger-portal-forms&cp_edit_form=' . $key ),
		'photo'       => $featured_url,
		'booking_url' => $has_form && function_exists( 'mankai_fb_get_booking_url' ) ? (string) mankai_fb_get_booking_url( $key, 0 ) : '',
	);
}

/**
 * What the contact form's card shows, as data.
 *
 * @param array<string,mixed> $f The form definition, with its post ID in _post_id.
 * @return array<string,mixed> id, is_contact, fields, steps, edit_url, search.
 */
function mankai_fb_hub_form_card_facts( array $f ) {
	$fid        = $f['_post_id'] ?? 0;
	$is_contact = function_exists( 'mankai_fb_is_contact_form' ) && mankai_fb_is_contact_form( $fid );
	return array(
		'id'         => $fid,
		'is_contact' => $is_contact,
		'fields'     => count( mankai_fb_flatten_form_fields( $f ) ),
		'steps'      => count( $f['steps'] ?? array() ),
		'edit_url'   => ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE ) ? mankai_admin_portal_url( 'forms', array( 'cp_edit_form' => $fid ) ) : admin_url( 'admin.php?page=cp-ledger-portal-forms&cp_edit_form=' . $fid ),
		'search'     => strtolower( $is_contact ? 'contact form' : ( $f['title'] ?? 'untitled' ) ),
	);
}
