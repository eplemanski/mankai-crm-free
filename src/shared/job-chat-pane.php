<?php
/**
 * A session client's canonical conversation, never a job filter.
 *
 * Moved out of src/features/projects/ in Phase 11. The Session view's
 * "Message client" button (via mankai_workspace_sessions_conversation_id()) is its
 * only caller, so the function names still read "project_view_flat" while the
 * surface they serve is Sessions. The session chat pane that used to live here
 * is gone (SV1): Sessions link to the conversation on the Messages page instead.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a live table is present. Avoids sticky schema_ready() caches and
 * project-scoped conversation lookups.
 *
 * @param string $table Table name.
 * @return bool
 */
function mankai_portal_admin_project_view_flat_table_exists( $table ) {
	global $wpdb;

	$table = (string) $table;
	if ( '' === $table || ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) || ! method_exists( $wpdb, 'prepare' ) ) {
		return false;
	}
	$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	return $found === $table;
}

/**
 * Canonical contact for the project's client, or 0.
 *
 * @param int $project_id Project post ID.
 * @return int
 */
function mankai_portal_admin_project_view_flat_contact_id( $project_id ) {
	$project_id = absint( $project_id );
	if ( $project_id < 1 ) {
		return 0;
	}

	$wp_user_id = function_exists( 'get_post_meta' ) ? absint( get_post_meta( $project_id, 'mankai_client_user_id', true ) ) : 0;
	$email      = '';
	$name       = '';
	// A booking that waits under a placeholder has no Messages contact: nobody is written to until the client confirms.
	if ( $wp_user_id > 0 && mankai_portal_user_is_unconfirmed_placeholder( $wp_user_id ) ) {
		return 0;
	}

	$client = null;
	if ( $wp_user_id > 0 && function_exists( 'get_user_by' ) ) {
		$got    = get_user_by( 'id', $wp_user_id );
		$client = ( $got && is_object( $got ) ) ? $got : null;
	}
	if ( ! $client && $wp_user_id > 0 && function_exists( 'get_userdata' ) ) {
		$got    = get_userdata( $wp_user_id );
		$client = ( $got && is_object( $got ) ) ? $got : null;
	}
	if ( $client ) {
		$raw = trim( (string) ( $client->user_email ?? '' ) );
		if ( $raw && ( ! function_exists( 'is_email' ) || is_email( $raw ) ) ) {
			$email = $raw;
		}
		$name = trim( (string) ( $client->display_name ?? '' ) );
	}
	if ( '' === $email && function_exists( 'get_post_meta' ) ) {
		$raw = trim( (string) get_post_meta( $project_id, 'mankai_client_email', true ) );
		if ( $raw && ( ! function_exists( 'is_email' ) || is_email( $raw ) ) ) {
			$email = $raw;
		}
	}

	$contacts_ok = function_exists( 'mankai_contacts_table' )
		&& mankai_portal_admin_project_view_flat_table_exists( mankai_contacts_table() );

	if ( $contacts_ok && $wp_user_id > 0 && function_exists( 'mankai_contact_for_wp_user' ) ) {
		$found = absint( mankai_contact_for_wp_user( $wp_user_id ) );
		if ( $found > 0 ) {
			return $found;
		}
	}
	if ( $contacts_ok && '' !== $email && function_exists( 'mankai_contact_ids_by_email' ) ) {
		$ids = mankai_contact_ids_by_email( $email, true );
		if ( is_array( $ids ) && 1 === count( $ids ) ) {
			return absint( $ids[0] );
		}
	}
	if ( $contacts_ok && function_exists( 'mankai_contact_get_or_create' ) && ( $wp_user_id > 0 || '' !== $email ) ) {
		return absint(
			mankai_contact_get_or_create(
				array(
					'wp_user_id'   => $wp_user_id,
					'email'        => $email,
					'display_name' => $name,
				)
			)
		);
	}

	return 0;
}

/**
 * Conversation id for a project: the client's canonical thread, never a job filter.
 *
 * @param int $project_id Project post ID.
 * @return int
 */
function mankai_portal_admin_project_view_flat_conversation_id( $project_id ) {
	$project_id = absint( $project_id );
	if ( $project_id < 1 ) {
		return 0;
	}

	$contact_id = mankai_portal_admin_project_view_flat_contact_id( $project_id );
	if ( $contact_id < 1 ) {
		return 0;
	}

	$conv_ok = function_exists( 'mankai_conv_table' )
		&& mankai_portal_admin_project_view_flat_table_exists( mankai_conv_table() );
	if ( ! $conv_ok ) {
		return 0;
	}

	if ( function_exists( 'mankai_conv_get_for_contact' ) ) {
		$found = absint( mankai_conv_get_for_contact( $contact_id ) );
		if ( $found > 0 ) {
			return $found;
		}
	}
	if ( function_exists( 'mankai_conv_get_or_create_for_contact' ) ) {
		return absint( mankai_conv_get_or_create_for_contact( $contact_id ) );
	}

	return 0;
}

/**
 * Canonical conversation for a client email, or 0.
 *
 * @param string $email Client email.
 * @return int
 */
function mankai_portal_admin_project_view_flat_conversation_id_for_email( $email ) {
	$email = trim( (string) $email );
	if ( '' === $email || ( function_exists( 'is_email' ) && ! is_email( $email ) ) ) {
		return 0;
	}
	$contacts_ok = function_exists( 'mankai_contacts_table' )
		&& mankai_portal_admin_project_view_flat_table_exists( mankai_contacts_table() );
	$conv_ok     = function_exists( 'mankai_conv_table' )
		&& mankai_portal_admin_project_view_flat_table_exists( mankai_conv_table() );
	if ( ! $contacts_ok || ! $conv_ok ) {
		return 0;
	}

	$contact_id = 0;
	if ( function_exists( 'mankai_contact_ids_by_email' ) ) {
		$ids = mankai_contact_ids_by_email( $email, true );
		if ( is_array( $ids ) && 1 === count( $ids ) ) {
			$contact_id = absint( $ids[0] );
		}
	}
	if ( $contact_id < 1 && function_exists( 'mankai_contact_get_or_create' ) ) {
		$contact_id = absint( mankai_contact_get_or_create( array( 'email' => $email ) ) );
	}
	if ( $contact_id < 1 ) {
		return 0;
	}
	if ( function_exists( 'mankai_conv_get_for_contact' ) ) {
		$found = absint( mankai_conv_get_for_contact( $contact_id ) );
		if ( $found > 0 ) {
			return $found;
		}
	}
	if ( function_exists( 'mankai_conv_get_or_create_for_contact' ) ) {
		return absint( mankai_conv_get_or_create_for_contact( $contact_id ) );
	}
	return 0;
}
