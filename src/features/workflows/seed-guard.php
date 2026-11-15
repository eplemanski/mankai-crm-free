<?php
/**
 * Keeps the system workflow seeding off ordinary admin requests.
 *
 * Seeding reads every workflow post (a 500-post query plus a meta read each) to find which
 * email events have no system workflow yet. That answer only changes when the list of email
 * events changes or a workflow is saved, trashed or deleted, so the result is remembered as a
 * hash of the event definitions and the check is skipped while the hash still matches.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The email event keys that already have a system workflow.
 *
 * @param string $post_type Workflow post type.
 * @return array<string, bool> Event keys, each mapped to true.
 */
function mankai_portal_wf_existing_system_event_keys( $post_type ) {
	$existing_q = new WP_Query(
		array(
			'post_type'      => $post_type,
			'post_status'    => array( 'publish', 'draft' ),
			'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- the studio's own workflows, ids only: a few dozen at most.
			'no_found_rows'  => true,
			'fields'         => 'ids',
		)
	);

	$existing_keys = array();
	foreach ( $existing_q->posts as $pid ) {
		$settings = json_decode( get_post_meta( (int) $pid, '_mankai_wf_settings', true ), true );
		if ( is_array( $settings ) && ! empty( $settings['_system'] ) && ! empty( $settings['_event_key'] ) ) {
			$existing_keys[ $settings['_event_key'] ] = true;
		}
	}
	return $existing_keys;
}

/**
 * A fingerprint of what seeding would create: the built-in event keys, labels and trigger map.
 *
 * @return string md5 hash, or an empty string when the event definitions are not loaded.
 */
function mankai_portal_wf_seed_signature() {
	if ( ! function_exists( 'mankai_portal_email_events_get_event_definitions' ) ) {
		return '';
	}

	$events = array();
	foreach ( mankai_portal_email_events_get_event_definitions() as $event_key => $def ) {
		if ( empty( $def['_custom'] ) ) {
			$events[ (string) $event_key ] = (string) ( $def['label'] ?? $event_key );
		}
	}
	ksort( $events );

	return md5( wp_json_encode( array( $events, mankai_portal_wf_get_system_trigger_map() ) ) );
}

/**
 * Admin hook: seeds missing system workflows unless the stored fingerprint still matches.
 *
 * @return void
 */
function mankai_portal_wf_maybe_seed_system_workflows() {
	$signature = mankai_portal_wf_seed_signature();
	if ( '' === $signature || get_option( 'mankai_portal_wf_seed_hash', '' ) === $signature ) {
		return;
	}

	if ( mankai_portal_wf_seed_system_workflows() ) {
		update_option( 'mankai_portal_wf_seed_hash', $signature, true );
	}
}

/**
 * Forgets the fingerprint when a workflow post changes, so the next admin request re-checks.
 *
 * @param int $post_id Workflow post ID.
 * @return void
 */
function mankai_portal_wf_forget_seed_hash( $post_id ) {
	$post_type = defined( 'MANKAI_PORTAL_WF_POST_TYPE' ) ? MANKAI_PORTAL_WF_POST_TYPE : 'mankai_crm_workflow';
	if ( get_post_type( (int) $post_id ) === $post_type ) {
		delete_option( 'mankai_portal_wf_seed_hash' );
	}
}

add_action( 'admin_init', 'mankai_portal_wf_maybe_seed_system_workflows' );
add_action( 'save_post', 'mankai_portal_wf_forget_seed_hash' );
add_action( 'trashed_post', 'mankai_portal_wf_forget_seed_hash' );
add_action( 'before_delete_post', 'mankai_portal_wf_forget_seed_hash' );
