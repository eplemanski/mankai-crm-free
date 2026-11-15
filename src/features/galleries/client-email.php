<?php
/**
 * What the emails to a gallery's client know about the gallery, built in one place: the
 * photos-ready email (proofs-ready.php) and the closing-date emails (expiry-hooks.php,
 * expiry-cron.php) all start from mankai_portal_gallery_client_email_context().
 *
 * The delivery email is sent from here too (mankai_portal_send_delivery_notification(), moved out of
 * domain.php). It keeps the context it has always had, and names its record for the repeat check
 * (email-events/request-dedup.php), so a workflow that sends the same email in the same request is not a second email.
 *
 * Loaded from expiry-hooks.php and proofs-ready.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The email event context for a gallery's client: who to write to, the gallery, its session, and
 * the gallery's own page (the emails' button).
 *
 * Titles are the plain post titles: get_the_title() turns " - " into "&#8211;", which an email
 * subject shows as it is (the body escapes plain text itself).
 *
 * @param int $gallery_id Gallery post ID.
 * @return array<string,mixed> Empty when the gallery has no client with an email address.
 */
function mankai_portal_gallery_client_email_context( $gallery_id ) {
	$gallery_id = absint( $gallery_id );
	$user_id    = absint( get_post_meta( $gallery_id, 'mankai_client_user_id', true ) );
	$user       = $user_id ? get_userdata( $user_id ) : false;
	if ( ! ( $user instanceof WP_User ) || ! is_email( $user->user_email ) ) {
		return array();
	}
	$session_id = absint( get_post_meta( $gallery_id, 'mankai_session_id', true ) );
	return array(
		'_override_recipient' => $user->user_email,
		'client_name'         => $user->first_name ? $user->first_name : $user->display_name,
		'client_email'        => $user->user_email,
		'gallery_id'          => $gallery_id,
		'session_id'          => $session_id,
		'entity_type'         => 'gallery',
		'entity_id'           => $gallery_id,
		'gallery_title'       => (string) get_post_field( 'post_title', $gallery_id, 'raw' ),
		'session_name'        => (string) get_post_field( 'post_title', $session_id ? $session_id : $gallery_id, 'raw' ),
		'galleries_url'       => function_exists( 'mankai_portal_get_view_gallery_url' ) ? mankai_portal_get_view_gallery_url( $gallery_id ) : '',
	);
}

/**
 * Email the client that their gallery was delivered (gallery_delivered), with the photographer's
 * note when the Deliver dialog was given one (send-note.php). Its button opens the gallery.
 * mankai_portal_deliver_gallery() calls it before any listener runs.
 *
 * @param int    $gallery_id Gallery post ID.
 * @param int    $session_id Its session.
 * @param int    $user_id    Its client.
 * @param string $note       A note for the top of the email, already cleaned; '' for none.
 * @return void
 */
function mankai_portal_send_delivery_notification( $gallery_id, $session_id, $user_id, $note = '' ) {
	if ( ! $user_id ) {
		return;
	}
	$user = get_user_by( 'id', $user_id );
	if ( ! $user || ! $user->user_email ) {
		return;
	}

	$gallery_title = (string) get_the_title( $gallery_id );
	$session_title = $session_id ? (string) get_the_title( $session_id ) : '';
	$gallery_title = $gallery_title ? $gallery_title : __( 'Your gallery', 'mankai-crm' );
	$context       = array(
		'_override_recipient' => $user->user_email,
		'client_name'         => $user->display_name ? $user->display_name : $user->user_login,
		'client_email'        => $user->user_email,
		'gallery_title'       => $gallery_title,
		'session_name'        => '' !== $session_title ? $session_title : $gallery_title,
		// The button opens this gallery, as the photos-ready email's does.
		'galleries_url'       => function_exists( 'mankai_portal_get_view_gallery_url' ) ? mankai_portal_get_view_gallery_url( $gallery_id ) : '',
		'print_shop_url'      => function_exists( 'mankai_portal_get_view_gallery_url' ) ? mankai_portal_get_view_gallery_url( $gallery_id ) : '', // Prints are ordered on the gallery.
		// What this email is about, as a workflow listening for this delivery names it: its session, else the gallery
		// (workflows/engine.php). A studio's own "Send email: Gallery Delivered" step in this request is then seen
		// as a repeat of this email and does not send a second copy (email-events/request-dedup.php).
		'_dedup_key'          => (string) ( $session_id ? $session_id : $gallery_id ),
	);
	if ( '' !== (string) $note ) {
		$context['studio_note'] = (string) $note; // Shown near the top of the email (src/features/email-layout/note.php).
	}

	// The email events module loads before the gallery files (src/bootstrap.php), so there is no plain-text fallback.
	$result = mankai_portal_email_events_send_event( 'gallery_delivered', $context );
	if ( ! empty( $result['ok'] ) && function_exists( 'mankai_gallery_sent_emails_now' ) ) {
		// For what this request says right after: the editor's message and the activity line.
		mankai_gallery_sent_emails_now(
			$gallery_id,
			array(
				'event' => 'gallery_delivered',
				'to'    => (string) $user->user_email,
				'note'  => (string) $note,
			)
		);
	}
}
