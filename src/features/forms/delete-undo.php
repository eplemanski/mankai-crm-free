<?php
/**
 * Deleting an intake form, and taking it back (src/shared/undo-delete.php).
 *
 * The form moves to the WordPress trash, which keeps its post and its saved fields exactly as they were. From that
 * moment the form is gone to everything that opens one: mankai_fb_get_intake_form() returns nothing for a trashed
 * form, so the public booking page, the booking and contact form submissions, the upload questions and the
 * questionnaire shown for a session or lead no longer find it (a visitor gets "Form not found", as after a
 * delete), and the Forms hub lists published forms only. Nothing is sent to anyone by a form delete.
 *
 * The permanent delete the form always had happens when the Undo window closes with nobody having taken it back.
 * Undo untrashes the form with the status it had, and it accepts submissions again. The contact form is a system
 * form and is never deleted (the callers refuse it before they get here).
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

add_filter( 'mankai_undo_kinds', 'mankai_fb_delete_undo_kinds' );

/**
 * Add the intake form delete kind to the kinds Undo can restore.
 *
 * @param array<string,array<string,mixed>> $kinds Registered kinds.
 * @return array<string,array<string,mixed>>
 */
function mankai_fb_delete_undo_kinds( $kinds ) {
	if ( ! defined( 'MANKAI_PORTAL_INTAKE_FORM_CPT' ) ) {
		return $kinds;
	}
	$kinds['form_delete'] = mankai_undo_post_kind(
		array(
			'post_types' => array( MANKAI_PORTAL_INTAKE_FORM_CPT ),
			'purge'      => true,
			'url'        => 'mankai_fb_delete_undo_url',
			'message'    => __( 'Form restored.', 'mankai-crm' ),
		)
	);
	return $kinds;
}

/**
 * Delete an intake form for staff: to the trash with an Undo offer where the site keeps a trash, for good where it does not.
 *
 * @param int $form_post_id Intake form post ID (not the contact form: the caller refuses that).
 * @return array<string,string> Query arguments for the redirect: the Undo offer, or none when the form is gone for good.
 */
function mankai_fb_delete_with_undo( $form_post_id ) {
	$form_post_id = absint( $form_post_id );
	$post         = get_post( $form_post_id );
	if ( ! $post || MANKAI_PORTAL_INTAKE_FORM_CPT !== $post->post_type ) {
		return array();
	}
	if ( mankai_undo_available() && 'trash' !== $post->post_status ) {
		wp_trash_post( $form_post_id );
		$undo = 'trash' === get_post_status( $form_post_id ) ? mankai_undo_register_trashed_posts( 'form_delete', array( $form_post_id ), __( 'Form deleted', 'mankai-crm' ) ) : null;
		if ( null !== $undo ) {
			return mankai_undo_url_args( $undo );
		}
	}
	// Nothing can finish it later: finish it now, as the old delete did.
	mankai_fb_delete_intake_form( $form_post_id );
	return array();
}

/**
 * Where staff land after Undo: the Forms hub, with the form back in it.
 *
 * @param int[] $ids The form (one).
 * @return string
 */
function mankai_fb_delete_undo_url( array $ids ) {
	unset( $ids );
	return function_exists( 'mankai_admin_portal_url' ) ? (string) mankai_admin_portal_url( 'forms' ) : '';
}
