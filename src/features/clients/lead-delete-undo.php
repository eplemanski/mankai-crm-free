<?php
/**
 * Deleting a lead, and taking it back (src/shared/undo-delete.php).
 *
 * The lead moves to the WordPress trash, which keeps its post and every field exactly as they were. Everything that
 * lists or looks up a lead reads published leads only (the Clients list and its counts, the calendar, the lead search
 * by email, the new-inquiry cards), so the trashed lead leaves them at once. The permanent delete the lead always had
 * (and the cleanup that goes with it: queued automations for it, cached summaries) happens when the Undo window closes
 * with nobody having taken it back. Nothing is sent to anyone by a lead delete.
 *
 * Only a lead that holds no calendar time is deleted this way. A lead whose appointment is still ahead and counts as
 * busy time (mankai_bf_lead_appointment_holds_slot()) keeps the question and the permanent delete: while it sat in the
 * trash its slot would be free for someone else to book, and Undo would then double-book it.
 *
 * Needs the permission the delete needed (manage_options).
 *
 * Loaded on every admin request (the Undo request needs the kind).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_undo_kinds', 'mankai_lead_delete_undo_kinds' );

/**
 * Add the lead delete kind to the kinds Undo can restore.
 *
 * @param array<string,array<string,mixed>> $kinds Registered kinds.
 * @return array<string,array<string,mixed>>
 */
function mankai_lead_delete_undo_kinds( $kinds ) {
	if ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) ) {
		return $kinds;
	}
	$kinds['lead_delete'] = mankai_undo_post_kind(
		array(
			'post_types' => array( MANKAI_PORTAL_LEAD_CPT ),
			'purge'      => true,
			'after'      => 'mankai_lead_delete_undo_after',
			'url'        => 'mankai_lead_delete_undo_url',
			'message'    => __( 'Lead restored.', 'mankai-crm' ),
		)
	);
	return $kinds;
}

/**
 * Whether this lead has an appointment ahead that counts as busy time on the calendar.
 *
 * @param int $lead_id Lead post ID.
 * @return bool
 */
function mankai_lead_delete_holds_a_slot( $lead_id ) {
	$date = substr( trim( (string) get_post_meta( $lead_id, 'mankai_appointment_date', true ) ), 0, 10 );
	if ( '' === $date || $date < wp_date( 'Y-m-d' ) ) {
		return false;
	}
	return ! function_exists( 'mankai_bf_lead_appointment_holds_slot' )
		|| mankai_bf_lead_appointment_holds_slot( get_post_meta( $lead_id, 'mankai_lead_status', true ), get_post_meta( $lead_id, 'mankai_appointment_status', true ) );
}

/**
 * Whether this lead's delete can be taken back: the site keeps a trash and the lead holds no calendar time.
 *
 * @param int $lead_id Lead post ID.
 * @return bool
 */
function mankai_lead_delete_undo_eligible( $lead_id ) {
	$lead_id = absint( $lead_id );
	return $lead_id > 0 && mankai_undo_available() && ! mankai_lead_delete_holds_a_slot( $lead_id );
}

/**
 * The attributes that make the Delete lead link ask first: only where the delete cannot be taken back.
 *
 * @param int $lead_id Lead post ID.
 * @return string Escaped attributes, with a leading space (or empty).
 */
function mankai_lead_delete_confirm_attrs( $lead_id ) {
	if ( mankai_lead_delete_undo_eligible( $lead_id ) ) {
		return '';
	}
	return ' data-cp-confirm="' . esc_attr__( 'Permanently delete this lead? This cannot be undone.', 'mankai-crm' ) . '" data-cp-confirm-title="' . esc_attr__( 'Delete lead', 'mankai-crm' ) . '" data-cp-confirm-danger="1" data-cp-confirm-ok="' . esc_attr__( 'Delete', 'mankai-crm' ) . '"';
}

/**
 * Delete a lead for staff: to the trash with an Undo offer where that is safe, for good as it always was where it is not.
 *
 * @param int $lead_id Lead post ID.
 * @return array<string,string> Query arguments for the redirect: the Undo offer, or the old "Lead deleted." toast.
 */
function mankai_lead_delete_with_undo( $lead_id ) {
	$lead_id = absint( $lead_id );
	if ( mankai_lead_delete_undo_eligible( $lead_id ) && 'trash' !== get_post_status( $lead_id ) ) {
		wp_trash_post( $lead_id );
		$undo = 'trash' === get_post_status( $lead_id ) ? mankai_undo_register_trashed_posts( 'lead_delete', array( $lead_id ), __( 'Lead deleted', 'mankai-crm' ) ) : null;
		if ( null !== $undo ) {
			return mankai_undo_url_args( $undo );
		}
	}
	// Nothing can finish it later: finish it now, as the old delete did.
	wp_delete_post( $lead_id, true );
	return mankai_portal_admin_lead_toast_args( 'destructive', __( 'Deleted', 'mankai-crm' ), __( 'Lead deleted.', 'mankai-crm' ) );
}

/**
 * After a lead is back: the Clients counts and list read it again.
 *
 * @param int $lead_id Lead post ID.
 * @return void
 */
function mankai_lead_delete_undo_after( $lead_id ) {
	clean_post_cache( (int) $lead_id );
	if ( function_exists( 'mankai_workspace_invalidate_counts' ) ) {
		mankai_workspace_invalidate_counts( 'client' );
	}
}

/**
 * Where staff land after Undo: the lead that came back.
 *
 * @param int[] $ids The lead (one).
 * @return string
 */
function mankai_lead_delete_undo_url( array $ids ) {
	return function_exists( 'mankai_admin_portal_url' ) ? (string) mankai_admin_portal_url( 'users', array( 'cp_view_lead' => (int) reset( $ids ) ) ) : '';
}
