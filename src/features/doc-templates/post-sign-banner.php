<?php
/**
 * The one-time banner staff see on a session's view after a client signs: its data (the sentence and the next step it
 * offers, mankai_portal_doc_consume_post_sign_banner_payload()) and its markup. The session view asks for it as a part
 * (src/features/sessions/view-focused-body.php), so a screen that draws the view itself gets the data.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The banner's data, once: the PHP page forgets the sign flash it reads (mankai_portal_doc_post_sign_banner_shown()).
 * Null when there is no flash or the banner has no next step to offer.
 *
 * @param int $entity_id Session post ID.
 * @return array{text:string,cta_url:string,cta_label:string}|null
 */
function mankai_portal_doc_post_sign_banner_data( $entity_id ) {
	$payload = mankai_portal_doc_consume_post_sign_banner_payload( $entity_id );
	return ( $payload && ! empty( $payload['cta_url'] ) ) ? $payload : null;
}

/**
 * The page has the banner: the sign flash is forgotten, so it shows once. While the app reads the view
 * (`sessions.pane`, which the shell's warm-up or a prefetch may run without drawing it) the flash is left stored: a read
 * never forgets, and the screen forgets it with its own `notices_seen` write after drawing the banner
 * (docs/implementation/browser-app/CONTRACT.md section 3, one-time notices; src/app/resources/sessions-writes.php).
 *
 * @param int $entity_id Session post ID.
 * @return void
 */
function mankai_portal_doc_post_sign_banner_shown( $entity_id ) {
	if ( empty( $GLOBALS['mankai_app_sessions_reading'] ) ) {
		mankai_portal_doc_post_sign_banner_forget( $entity_id );
	}
}

/**
 * Forgets the session's sign flash (mankai_portal_doc_flash_staff_signed_banner()).
 *
 * @param int $entity_id Session post ID.
 * @return void
 */
function mankai_portal_doc_post_sign_banner_forget( $entity_id ) {
	delete_transient( 'mankai_portal_doc_staff_signed_' . absint( $entity_id ) );
}

/**
 * The banner's markup, from its data.
 *
 * @param array{text:string,cta_url:string,cta_label:string} $payload mankai_portal_doc_post_sign_banner_data().
 * @return string Escaped markup.
 */
function mankai_portal_doc_post_sign_banner_markup( array $payload ) {
	$html  = '<div class="cp-portal-doc-sign-banner">';
	$html .= '<p class="cp-portal-doc-sign-banner__text">' . esc_html( $payload['text'] ) . '</p>';
	$html .= '<a href="' . esc_url( $payload['cta_url'] ) . '" class="crm-btn crm-btn--primary crm-btn--sm">' . esc_html( $payload['cta_label'] ) . '</a>';
	return $html . '</div>';
}
