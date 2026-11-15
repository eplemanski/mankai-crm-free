<?php
/**
 * Workflow custom post type registration.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', 'mankai_portal_register_workflow_cpt', 5 );

/**
 * Registers the private workflow post type and its meta keys.
 *
 * @return void
 */
function mankai_portal_register_workflow_cpt() {
	$post_type = defined( 'MANKAI_PORTAL_WF_POST_TYPE' ) ? MANKAI_PORTAL_WF_POST_TYPE : 'mankai_crm_workflow';

	if ( post_type_exists( $post_type ) ) {
		return;
	}

	register_post_type(
		$post_type,
		array(
			'labels'          => array(
				'name'          => _x( 'Workflows', 'post type general name', 'mankai-crm' ),
				'singular_name' => _x( 'Workflow', 'post type singular name', 'mankai-crm' ),
			),
			'public'          => false,
			'show_ui'         => false,
			'show_in_rest'    => false,
			'has_archive'     => false,
			'rewrite'         => false,
			'query_var'       => false,
			'supports'        => array( 'title' ),
			'map_meta_cap'    => true,
			'capability_type' => 'post',
		)
	);

	register_post_meta(
		$post_type,
		'_mankai_wf_nodes',
		array(
			'type'         => 'string',
			'single'       => true,
			'show_in_rest' => false,
		)
	);

	register_post_meta(
		$post_type,
		'_mankai_wf_edges',
		array(
			'type'         => 'string',
			'single'       => true,
			'show_in_rest' => false,
		)
	);

	register_post_meta(
		$post_type,
		'_mankai_wf_settings',
		array(
			'type'         => 'string',
			'single'       => true,
			'show_in_rest' => false,
		)
	);

	register_post_meta(
		$post_type,
		'_mankai_wf_legacy_id',
		array(
			'type'              => 'string',
			'single'            => true,
			'sanitize_callback' => 'sanitize_key',
			'show_in_rest'      => false,
		)
	);
}

/**
 * Generate a unique node ID.
 *
 * @return string e.g. "node_a1b2c3d4e5"
 */
function mankai_portal_wf_generate_node_id() {
	return 'node_' . substr( md5( wp_generate_password( 16, true, true ) . microtime( true ) ), 0, 10 );
}

/**
 * Generate a unique edge ID.
 *
 * @return string e.g. "edge_a1b2c3d4e5"
 */
function mankai_portal_wf_generate_edge_id() {
	return 'edge_' . substr( md5( wp_generate_password( 16, true, true ) . microtime( true ) ), 0, 10 );
}
