<?php
/**
 * Form builder: saving a form, and the version a stored form has. The save is one function (the builder's admin-ajax
 * handler and the browser-drawn builder's `save` operation both call it), so what is stored does not depend on which
 * of them sent it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Saves the builder's form: an intake or contact form by post ID, a new developer-mode intake form, or a session
 * type's questionnaire by key. Refuses unknown field types before anything is written.
 *
 * @param array  $form             The form definition as the builder holds it (decoded, not yet sanitized).
 * @param int    $post_id          Intake form post ID, or 0.
 * @param string $session_type_key Session type key (ignored with a post ID).
 * @return array{message:string,post_id?:int}|\WP_Error The words to show (and the new post's ID for a created form), or why not.
 */
function mankai_fb_save_builder_form( array $form, $post_id, $session_type_key ) {
	$mode             = sanitize_key( $form['mode'] ?? 'photographer' );
	$post_id          = absint( $post_id );
	$session_type_key = sanitize_key( $session_type_key );

	// Pre-check field types vs the stored form so a refusal never reaches a partial write.
	$previous = null;
	if ( $post_id && function_exists( 'mankai_fb_get_intake_form' ) ) {
		$loaded   = mankai_fb_get_intake_form( $post_id );
		$previous = is_array( $loaded ) ? $loaded : null;
	} elseif ( 'developer' !== $mode && $session_type_key && function_exists( 'mankai_fb_get_session_type_form' ) ) {
		$loaded   = mankai_fb_get_session_type_form( $session_type_key );
		$previous = is_array( $loaded ) ? $loaded : null;
	}

	if ( function_exists( 'mankai_fb_validate_form_known_field_types' ) ) {
		$types_check = mankai_fb_validate_form_known_field_types( $form, $previous );
		if ( is_wp_error( $types_check ) ) {
			return $types_check;
		}
	}

	// Intake form CPT (contact form in photographer mode, developer custom forms): always save by post ID.
	// Photographer contact forms still use mode "photographer" in JSON but must not require session_type_key.
	if ( $post_id ) {
		$result = mankai_fb_save_intake_form( $post_id, $form );
	} elseif ( 'developer' === $mode ) {
		$result = mankai_fb_create_intake_form( $form );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return array(
			'message' => __( 'Intake form created.', 'mankai-crm' ),
			'post_id' => (int) $result,
		);
	} else {
		if ( ! $session_type_key ) {
			return new WP_Error( 'cp_fb_missing_key', __( 'Missing session type key.', 'mankai-crm' ) );
		}
		$result = mankai_fb_save_session_type_form( $session_type_key, $form );
	}

	if ( is_wp_error( $result ) ) {
		return $result;
	}

	return array( 'message' => __( 'Form saved.', 'mankai-crm' ) );
}

/**
 * The form a stored record holds, as stored, for the version: the intake form's post title and meta, or the session
 * type's questionnaire (null when the type has none yet, which a new questionnaire is until its first save).
 *
 * @param int    $post_id          Intake form post ID, or 0.
 * @param string $session_type_key Session type key.
 * @return array<string,mixed>|null
 */
function mankai_fb_builder_stored_form( $post_id, $session_type_key ) {
	$post_id = absint( $post_id );
	if ( $post_id ) {
		$post = get_post( $post_id );
		$meta = get_post_meta( $post_id, '_mankai_form_data', true );
		return $post ? array(
			'title' => (string) $post->post_title,
			'data'  => is_array( $meta ) ? $meta : null,
		) : null;
	}
	// Read again, not from the reader's copy: a save earlier in this request may have changed it.
	$settings = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings( true ) : array();
	foreach ( is_array( $settings['session_types'] ?? null ) ? $settings['session_types'] : array() as $type ) {
		if ( ( $type['key'] ?? '' ) === sanitize_key( $session_type_key ) ) {
			return array( 'data' => is_array( $type['questionnaire_form'] ?? null ) ? $type['questionnaire_form'] : null );
		}
	}
	return null;
}

/**
 * The version of the stored form (opaque; it changes when the stored form does). A save carries the version of the form
 * it was opened from, so a tab that was left open over another tab's save is refused instead of overwriting it.
 *
 * @param int    $post_id          Intake form post ID, or 0.
 * @param string $session_type_key Session type key.
 * @return string 16 hex characters.
 */
function mankai_fb_builder_form_version( $post_id, $session_type_key ) {
	return substr( md5( (string) wp_json_encode( mankai_fb_builder_stored_form( $post_id, $session_type_key ) ) ), 0, 16 );
}
