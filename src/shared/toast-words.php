<?php
/**
 * The words a toast may show when its text arrives in the address bar (?cp_toast=...).
 *
 * A redirect after a save carries the toast's title and message in the address; assets/js/cp-portal-toast.js shows
 * them only when the pair is one of the pairs below (translated here, so a link someone crafts cannot put its own
 * wording on the screen). Anything else shows a plain message.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What a lead's appointment save may say went wrong, in the site's language.
 *
 * @return string[] The messages.
 */
function mankai_portal_appointment_error_words() {
	return array(
		__( 'A valid date and client email are required.', 'mankai-crm' ),
		'Lead not found.', // Raised untranslated by mankai_fb_update_lead().
		__( 'Lead not found.', 'mankai-crm' ),
		__( 'A valid client email is required for appointments.', 'mankai-crm' ),
		__( 'This email address cannot be used for client accounts.', 'mankai-crm' ),
		__( 'Client account helper is not available.', 'mankai-crm' ),
	);
}

/**
 * The appointment error to show for one that came in the address: the message when it is one of ours, else a plain one.
 *
 * @param string $message The message from the address.
 * @return string
 */
function mankai_portal_appointment_error_text( $message ) {
	$message = (string) $message;
	return in_array( $message, mankai_portal_appointment_error_words(), true ) ? $message : __( 'Could not create appointment.', 'mankai-crm' );
}

/**
 * The (variant, title, message) triples a redirect may ask a toast to show, in the site's language.
 *
 * @return array<int, string[]>
 */
function mankai_portal_redirect_toast_words() {
	return array(
		array( 'success', __( 'Converted', 'mankai-crm' ), __( 'Lead converted to session.', 'mankai-crm' ) ),
		array( 'destructive', __( 'Deleted', 'mankai-crm' ), __( 'Lead deleted.', 'mankai-crm' ) ),
		array( 'error', __( 'Not saved', 'mankai-crm' ), __( 'This page was out of date, so the status was not saved. It is up to date now. Please try again.', 'mankai-crm' ) ),
		array( 'error', __( 'Not saved', 'mankai-crm' ), __( 'This page was out of date, so the notes were not saved. It is up to date now. Please try again.', 'mankai-crm' ) ),
		array( 'error', __( 'Not converted', 'mankai-crm' ), __( 'This page was out of date, so the lead was not converted. It is up to date now. Please try again.', 'mankai-crm' ) ),
		array( 'error', __( 'Not converted', 'mankai-crm' ), 'Lead not found.' ), // Raised untranslated by mankai_fb_convert_lead_to_session().
		array( 'error', __( 'Not converted', 'mankai-crm' ), 'This lead has already been converted to a session.' ), // Same.
		array( 'success', __( 'Saved', 'mankai-crm' ), __( 'To-do template added.', 'mankai-crm' ) ),
		array( 'success', __( 'Saved', 'mankai-crm' ), __( 'To-do template saved.', 'mankai-crm' ) ),
		array( 'destructive', __( 'Deleted', 'mankai-crm' ), __( 'To-do template deleted. Session types that used it keep their steps.', 'mankai-crm' ) ),
		array( 'error', __( 'Not saved', 'mankai-crm' ), __( 'Give the template a name.', 'mankai-crm' ) ),
		array( 'error', __( 'Not saved', 'mankai-crm' ), __( 'Add at least one step to the template.', 'mankai-crm' ) ),
		array( 'error', __( 'Not saved', 'mankai-crm' ), __( 'You have 50 templates. Delete one first.', 'mankai-crm' ) ),
		array( 'error', __( 'Not found', 'mankai-crm' ), __( 'That template was deleted meanwhile.', 'mankai-crm' ) ),
	);
}

/**
 * Hands the toast script its words (the script only looks them up). Runs for the staff pages and the client portal.
 *
 * @return void
 */
function mankai_portal_localize_toast_words() {
	static $done = false;
	if ( $done || ! wp_script_is( 'mankai-portal-toast', 'enqueued' ) ) {
		return;
	}
	$done = true;
	wp_localize_script(
		'mankai-portal-toast',
		'mankaiToastWords',
		array(
			'redirect'   => mankai_portal_redirect_toast_words(),
			'apptErrors' => mankai_portal_appointment_error_words(),
			'plainError' => __( 'Something went wrong. Please try again.', 'mankai-crm' ),
			'apptPlain'  => __( 'Could not create appointment.', 'mankai-crm' ),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'mankai_portal_localize_toast_words', 99 );
add_action( 'wp_enqueue_scripts', 'mankai_portal_localize_toast_words', 99 );
