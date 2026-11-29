<?php
/**
 * Abilities that change a session: `sessions.add-note`.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the session write abilities.
 *
 * @return void
 */
function mankai_api_register_session_write_abilities() {
	mankai_register_ability(
		'sessions.add-note',
		array(
			'label'               => __( 'Add a note to a session', 'mankai-crm' ),
			'description'         => __( 'Adds a paragraph to the session\'s private notes, with the date and the app\'s name in front. The notes already there stay as they are. Clients never see these notes.', 'mankai-crm' ),
			'scope'               => 'sessions.write',
			'risk'                => 'write',
			'permission_callback' => 'mankai_api_session_allowed',
			'input_schema'        => array(
				'required'   => array( 'session_id', 'note' ),
				'properties' => array(
					'session_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'note'       => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 2000,
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'required'   => array( 'session_id', 'summary' ),
				'properties' => array(
					'session_id' => array( 'type' => 'integer' ),
					'summary'    => array( 'type' => 'string' ),
				),
			),
			'execute_callback'    => 'mankai_api_sessions_add_note',
			'dry_run_callback'    => 'mankai_api_sessions_add_note_dry',
			'editable'            => array( 'note' ),
			'stability'           => 'preview',
		)
	);
}
add_action( 'mankai_api_init', 'mankai_api_register_session_write_abilities', 5 );

/**
 * The session asked for, or why not.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return WP_Post|WP_Error
 */
function mankai_api_session_to_change( array $input, array $context ) {
	$post = get_post( (int) $input['session_id'] );
	if ( ! $post instanceof WP_Post || MANKAI_PORTAL_SESSION_CPT !== $post->post_type || 'trash' === $post->post_status ) {
		return new WP_Error( 'mankai_api_not_found', __( 'There is no session with this id.', 'mankai-crm' ), array( 'status' => 404 ) );
	}
	$hidden = mankai_api_record_hidden_from_ai( mankai_portal_get_project_owner( (int) $post->ID ), $context );
	return $hidden ? $hidden : $post;
}

/**
 * The paragraph added: "<p><strong>2026-11-27, Claude:</strong> The note.</p>".
 *
 * @param string              $note    The note.
 * @param array<string,mixed> $context The call's context.
 * @return string
 */
function mankai_api_session_note_html( $note, array $context ) {
	$lines = array_map( 'esc_html', preg_split( '/\R/', sanitize_textarea_field( (string) $note ) ) );
	return '<p><strong>' . esc_html( wp_date( 'Y-m-d' ) . ', ' . mankai_api_change_author( $context ) ) . ':</strong> ' . implode( '<br>', $lines ) . '</p>';
}

/**
 * `sessions.add-note`: what it would add.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_sessions_add_note_dry( array $input, array $context = array() ) {
	$post = mankai_api_session_to_change( $input, $context );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	return array(
		/* translators: %s: the session's title. */
		'summary' => sprintf( __( 'Would add a private note to the session "%s".', 'mankai-crm' ), html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ) ),
		'changes' => array( wp_date( 'Y-m-d' ) . ', ' . mankai_api_change_author( $context ) . ': ' . sanitize_textarea_field( (string) $input['note'] ) ),
	);
}

/**
 * `sessions.add-note`.
 *
 * @param array<string,mixed> $input   Clean input.
 * @param array<string,mixed> $context The call's context.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_sessions_add_note( array $input, array $context = array() ) {
	$post = mankai_api_session_to_change( $input, $context );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	$id  = (int) $post->ID;
	$now = (string) get_post_meta( $id, 'mankai_session_notes', true );
	if ( '' === $now ) {
		$now = (string) get_post_meta( $id, 'mankai_internal_notes', true );
	}
	$html = trim( $now ) . mankai_api_session_note_html( (string) $input['note'], $context );
	$html = function_exists( 'mankai_portal_sanitize_admin_meta_field' ) ? mankai_portal_sanitize_admin_meta_field( 'session_notes', $html, 'html' ) : wp_kses_post( $html );
	update_post_meta( $id, 'mankai_session_notes', wp_slash( $html ) );
	return array(
		'session_id' => $id,
		/* translators: %s: the session's title. */
		'summary'    => sprintf( __( 'Added a private note to the session "%s".', 'mankai-crm' ), html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ) ),
	);
}
