<?php
/**
 * The Questionnaire row of the session view's Booking details card: whether a form is attached and filled in, the form's
 * name while the client has it, and the follow-up the Actions overlay adds (a reminder button, an Open form link). The
 * row is a spec for the booking row (booking-row.php); the PHP page and a screen that draws the row itself both
 * start from it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The questionnaire form's name for the row: the form's own title, else "Questionnaire (ref)" for a form that has none,
 * else "Questionnaire".
 *
 * @param mixed $form_struct The attached form (mankai_fb_get_form_for_post()), or null.
 * @param mixed $form_ref    The attached form's id, '' or '0' for none.
 * @return string
 */
function mankai_portal_session_questionnaire_title( $form_struct, $form_ref ) {
	$title = ( is_array( $form_struct ) && ! empty( $form_struct['title'] ) ) ? (string) $form_struct['title'] : '';
	if ( '' === $title && mankai_portal_session_questionnaire_has_form( $form_ref ) ) {
		$title = sprintf(
			/* translators: %s: form reference */
			__( 'Questionnaire (%s)', 'mankai-crm' ),
			(string) $form_ref
		);
	}
	return '' !== $title ? $title : __( 'Questionnaire', 'mankai-crm' );
}

/**
 * Whether a questionnaire form is attached.
 *
 * @param mixed $form_ref The form's id as stored.
 * @return bool
 */
function mankai_portal_session_questionnaire_has_form( $form_ref ) {
	return '' !== (string) $form_ref && '0' !== (string) $form_ref;
}

/**
 * The Questionnaire row's spec.
 *
 * @param array{done:bool,form_ref:mixed,required:bool,answers:mixed,form:mixed} $q The session's questionnaire (view state).
 * @return array<string,mixed> Booking row spec.
 */
function mankai_portal_session_questionnaire_row_spec( array $q ) {
	$done     = ! empty( $q['done'] );
	$has_form = mankai_portal_session_questionnaire_has_form( $q['form_ref'] );
	if ( $done ) {
		$class = 'cp-admin-status--success';
		$label = __( 'Completed', 'mankai-crm' );
	} elseif ( $has_form ) {
		$class = 'cp-admin-status--warning';
		$label = __( 'Pending', 'mankai-crm' );
	} elseif ( ! empty( $q['required'] ) ) {
		$class = 'cp-admin-status--warning';
		$label = __( 'Not assigned', 'mankai-crm' );
	} else {
		$class = 'cp-admin-status--neutral';
		$label = __( 'Optional', 'mankai-crm' );
	}
	$sub = '';
	if ( ! $done && $has_form ) {
		$sub = mankai_portal_session_questionnaire_title( $q['form'], $q['form_ref'] );
	} elseif ( empty( $q['answers'] ) && ! $done && ! $has_form ) {
		$sub = __( 'Not linked', 'mankai-crm' );
	}
	return array(
		'icon'         => 'dashicons-clipboard',
		'icon_mod'     => 'cp-sv-bd-row__icon--questionnaire',
		'title'        => __( 'Questionnaire', 'mankai-crm' ),
		'sub'          => $sub,
		'status_class' => $class,
		'status_label' => $label,
		'panel'        => 'questionnaire',
		'panel_title'  => $has_form ? __( 'Questionnaire', 'mankai-crm' ) : __( 'Attach questionnaire', 'mankai-crm' ),
	);
}
