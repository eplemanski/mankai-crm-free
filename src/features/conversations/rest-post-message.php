<?php
/**
 * Steps of the conversation send route (`POST /conversations/{id}/messages`).
 *
 * `mankai_conv_rest_post_message()` (rest.php) runs the CSRF and rate checks and
 * then calls these in order. Each helper returns what its step produced, or the
 * WP_Error / WP_REST_Response that ends the request, exactly as the inline
 * code did.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Who a sent message is from. A staff member previewing the client portal reads the thread as the
 * client sees it (mankai_conv_rest_viewer() hands back a client viewer for surface=portal), but what they
 * send is still theirs, so a Messages staff caller always posts as staff, never in the client's name.
 *
 * @param array<string,mixed> $viewer Viewer from mankai_conv_rest_viewer().
 * @return string 'staff' or 'client'.
 */
function mankai_conv_rest_author_type( array $viewer ) {
	return ( ! empty( $viewer['staff'] ) || mankai_conv_rest_is_staff() ) ? 'staff' : 'client';
}

/**
 * Resolves the viewer for a send request, binding a logged-in client to the thread when they have no participant row yet.
 *
 * @param int             $id      Conversation ID.
 * @param WP_REST_Request $request Request.
 * @return array{participant_id:int,staff:bool,audience:string}
 */
function mankai_conv_rest_post_viewer( $id, WP_REST_Request $request ) {
	$viewer = mankai_conv_rest_viewer( $id, $request );
	$uid    = function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0;
	if ( ! $viewer['staff'] && $uid && ! absint( $viewer['participant_id'] ?? 0 ) ) {
		$contact_id = function_exists( 'mankai_contact_for_wp_user' ) ? absint( mankai_contact_for_wp_user( $uid ) ) : 0;
		if ( function_exists( 'mankai_conv_portal_attach_client_user' ) ) {
			$viewer['participant_id'] = absint( mankai_conv_portal_attach_client_user( $id, $uid, $contact_id ) );
		} elseif ( function_exists( 'mankai_conv_bind_wp_user_to_client_participant' ) ) {
			$viewer['participant_id'] = absint( mankai_conv_bind_wp_user_to_client_participant( $id, $uid ) );
		}
	}
	return $viewer;
}

/**
 * Returns the duplicate-send response when the client message uuid already exists on the thread, else null.
 *
 * @param int                                                  $id     Conversation ID.
 * @param string                                               $uuid   Client message uuid.
 * @param array{participant_id:int,staff:bool,audience:string} $viewer Viewer.
 * @return WP_REST_Response|null
 */
function mankai_conv_rest_existing_message_response( $id, $uuid, array $viewer ) {
	$existing = mankai_conv_rest_message_by_uuid( $id, $uuid );
	if ( is_array( $existing ) ) {
		$public = mankai_conv_rest_public_message( $existing, $viewer['audience'] );
		return new WP_REST_Response(
			array(
				'message' => $public,
				'dup'     => true,
			),
			200
		);
	}
	return null;
}

/**
 * A message body with scripts, tags and em dashes removed: the one cleaning every staff send goes through (the
 * thread, and the quick reply on Today's Tasks).
 *
 * @param mixed $raw The text as typed.
 * @return string
 */
function mankai_conv_clean_body_text( $raw ) {
	$body = sanitize_textarea_field( (string) $raw );
	$body = (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $body );
	$body = trim( wp_strip_all_tags( $body ) );
	if ( function_exists( 'mankai_portal_replace_em_dashes' ) ) {
		$body = mankai_portal_replace_em_dashes( $body );
	}
	return $body;
}

/**
 * Returns the message body of a send request with scripts, tags and em dashes removed.
 *
 * @param WP_REST_Request $request Request.
 * @return string
 */
function mankai_conv_rest_post_clean_body( WP_REST_Request $request ) {
	return mankai_conv_clean_body_text( $request->get_param( 'body_text' ) );
}

/**
 * Returns the resolved attachment rows of a send request, or the error that stops the send.
 *
 * @param int             $id      Conversation ID.
 * @param WP_REST_Request $request Request.
 * @return array<int,mixed>|WP_Error
 */
function mankai_conv_rest_post_attachments( $id, WP_REST_Request $request ) {
	$att_ids     = mankai_conv_rest_attachment_ids( $request );
	$att_payload = array();
	if ( $att_ids ) {
		if ( ! function_exists( 'mankai_conv_attachment_rows_from_ids' ) ) {
			return new WP_Error( 'cp_conv_rest_write', __( 'Attachments are not available right now.', 'mankai-crm' ), array( 'status' => 500 ) );
		}
		$resolved = mankai_conv_attachment_rows_from_ids( $id, $att_ids );
		if ( empty( $resolved['ok'] ) ) {
			return new WP_Error(
				'cp_conv_rest_attachment',
				(string) ( $resolved['error'] ?? __( 'Those files could not be attached.', 'mankai-crm' ) ),
				array( 'status' => 400 )
			);
		}
		$att_payload = $resolved['items'];
	}
	return $att_payload;
}

/**
 * Returns the message kind of a send request (`note` for staff only, otherwise `message`), or a 403 for a client note.
 *
 * @param WP_REST_Request                                      $request Request.
 * @param array{participant_id:int,staff:bool,audience:string} $viewer  Viewer.
 * @return string|WP_Error
 */
function mankai_conv_rest_post_kind( WP_REST_Request $request, array $viewer ) {
	$kind = sanitize_key( (string) $request->get_param( 'kind' ) );
	if ( 'note' === $kind && ! $viewer['staff'] ) {
		return new WP_Error(
			'cp_conv_rest_forbidden',
			__( 'You are not allowed to post an internal note.', 'mankai-crm' ),
			array( 'status' => 403 )
		);
	}
	if ( 'note' !== $kind ) {
		$kind = 'message';
	}
	return $kind;
}

/**
 * Returns the display name stored as the author label for a WordPress user, or an empty string.
 *
 * @param int $uid WordPress user ID, 0 for a guest.
 * @return string
 */
function mankai_conv_rest_post_author_label( $uid ) {
	$label = '';
	if ( $uid && function_exists( 'get_userdata' ) ) {
		$user = get_userdata( $uid );
		if ( $user && isset( $user->display_name ) ) {
			$label = sanitize_text_field( (string) $user->display_name );
		}
	}
	return $label;
}

/**
 * Builds the response for a send once mankai_conv_post_message() has answered: a duplicate, a failure or the created message.
 *
 * @param int                                                  $mid    New message ID, 0 when the write failed.
 * @param int                                                  $id     Conversation ID.
 * @param array{participant_id:int,staff:bool,audience:string} $viewer Viewer.
 * @param string                                               $body   Cleaned message body.
 * @param string                                               $uuid   Client message uuid.
 * @return WP_REST_Response|WP_Error
 */
function mankai_conv_rest_post_finish( $mid, $id, array $viewer, $body, $uuid ) {
	if ( ! $mid && '' !== $uuid ) {
		$dup = mankai_conv_rest_existing_message_response( $id, $uuid, $viewer );
		if ( null !== $dup ) {
			return $dup;
		}
	}

	if ( ! $mid ) {
		return new WP_Error(
			'cp_conv_rest_write',
			__( 'Could not send that message. Please try again.', 'mankai-crm' ),
			array( 'status' => 400 )
		);
	}

	$row = mankai_conv_rest_message_by_id( $mid );
	if ( ! is_array( $row ) ) {
		$row = array(
			'id'              => $mid,
			'seq'             => 0,
			'kind'            => 'message',
			'author_type'     => mankai_conv_rest_author_type( $viewer ),
			'author_label'    => '',
			'body_text'       => $body,
			'client_msg_uuid' => $uuid,
			'created_at'      => '',
		);
	}

	return new WP_REST_Response(
		array(
			'message' => mankai_conv_rest_public_message( $row, $viewer['audience'] ),
			'dup'     => false,
		),
		201
	);
}
