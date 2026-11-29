<?php
/**
 * More sentences for activity rows (activity-line-sentences.php has the rest): a booking waiting for its client, and what a
 * row says when the record it is about is gone, from what the row itself keeps (who did it, whose it is).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The sentence for a row of a type the main sentences do not cover.
 *
 * @param array<string,mixed> $c Line context.
 * @return array<string,mixed>|null
 */
function mankai_portal_activity_sentence_more( array $c ) {
	switch ( $c['type'] ) {
		case 'booking_claim_pending':
			/* translators: %s: client name */
			return $c['has_client'] ? mankai_portal_activity_said( __( 'A booking is waiting for %s to confirm', 'mankai-crm' ), array( $c['client'] ), 'client' )
				: mankai_portal_activity_said( __( 'A booking is waiting for the client to confirm', 'mankai-crm' ), array(), '' );
		case 'booking_claimed':
			/* translators: %s: client name */
			return $c['has_client'] ? mankai_portal_activity_said( __( 'A booking was added to the account of %s', 'mankai-crm' ), array( $c['client'] ), 'client' )
				: mankai_portal_activity_said( __( 'A booking was added to the client’s account', 'mankai-crm' ), array(), '' );
	}
	return null;
}

/**
 * The sentence for a row whose record is gone: only who did it, never the record's name.
 *
 * @param array<string,mixed> $c Line context.
 * @return array<string,mixed>|null Null when the stored headline reads as well.
 */
function mankai_portal_activity_sentence_gone( array $c ) {
	$info = mankai_portal_activity_type_info( $c['type'] );
	if ( ! $info['known'] ) {
		return null;
	}
	$staff = 'staff' === $c['by_kind'];
	$by    = $c['by'];
	switch ( $c['type'] ) {
		case 'lead_created':
			/* translators: %s: staff name */
			return $staff ? mankai_portal_activity_said( __( '%s added a lead', 'mankai-crm' ), array( $by ) ) : mankai_portal_activity_said( __( 'A new lead came in', 'mankai-crm' ), array(), '' );
		case 'lead_converted':
			/* translators: %s: staff name */
			return $staff ? mankai_portal_activity_said( __( '%s turned a lead into a session', 'mankai-crm' ), array( $by ) ) : mankai_portal_activity_said( __( 'A lead became a session', 'mankai-crm' ), array(), '' );
		case 'intake_submitted':
			return mankai_portal_activity_said( __( 'An inquiry came in', 'mankai-crm' ), array(), '' );
		case 'contact_form_submitted':
			return mankai_portal_activity_said( __( 'A message came in through the contact form', 'mankai-crm' ), array(), '' );
		case 'gallery_viewed':
			/* translators: %s: client name */
			return mankai_portal_activity_said( __( '%s opened a gallery for the first time', 'mankai-crm' ), array( $by ) );
		case 'gallery_selections_submitted':
			/* translators: %s: client name */
			return mankai_portal_activity_said( __( '%s sent in their photo picks', 'mankai-crm' ), array( $by ) );
	}
	return mankai_portal_activity_sentence_gone_gallery( $c, $staff );
}

/**
 * A gallery created, published or delivered, whose gallery is gone.
 *
 * @param array<string,mixed> $c     Line context.
 * @param bool                $staff Whether a staff member did it.
 * @return array<string,mixed>|null
 */
function mankai_portal_activity_sentence_gone_gallery( array $c, $staff ) {
	$by = $c['by'];
	switch ( $c['type'] ) {
		case 'gallery_created':
			/* translators: %s: staff name */
			return $staff ? mankai_portal_activity_said( __( '%s created a gallery', 'mankai-crm' ), array( $by ) ) : mankai_portal_activity_said( __( 'A gallery was created', 'mankai-crm' ), array(), '' );
		case 'gallery_published':
			/* translators: %s: staff name */
			return $staff ? mankai_portal_activity_said( __( '%s published a gallery', 'mankai-crm' ), array( $by ) ) : mankai_portal_activity_said( __( 'A gallery was published', 'mankai-crm' ), array(), '' );
		case 'gallery_delivered':
			/* translators: %s: staff name */
			return $staff ? mankai_portal_activity_said( __( '%s delivered a gallery', 'mankai-crm' ), array( $by ) ) : mankai_portal_activity_said( __( 'A gallery was delivered', 'mankai-crm' ), array(), '' );
	}
	return null;
}
