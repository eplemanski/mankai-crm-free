<?php
/**
 * Filebase - studio-wide media library data layer.
 *
 * Filebase is the normal WordPress media library (attachment posts) surfaced
 * inside /mkportal with simple folder organization. It is intentionally
 * separate from session files (asset_submissions post meta per session).
 *
 * Organization model: a hierarchical `mankai_file_folder` taxonomy on attachments.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MANKAI_FILEBASE_TAXONOMY', 'mankai_file_folder' );

/**
 * Register the folder taxonomy on attachments.
 */
function mankai_filebase_register_taxonomy() {
	register_taxonomy(
		MANKAI_FILEBASE_TAXONOMY,
		array( 'attachment' ),
		array(
			'labels'                => array(
				'name'          => __( 'Folders', 'mankai-crm' ),
				'singular_name' => __( 'Folder', 'mankai-crm' ),
				'menu_name'     => __( 'Folders', 'mankai-crm' ),
				'all_items'     => __( 'All Folders', 'mankai-crm' ),
				'edit_item'     => __( 'Edit Folder', 'mankai-crm' ),
				'add_new_item'  => __( 'Add Folder', 'mankai-crm' ),
				'new_item_name' => __( 'New Folder Name', 'mankai-crm' ),
				'search_items'  => __( 'Search Folders', 'mankai-crm' ),
			),
			'public'                => false,
			'hierarchical'          => true,
			'show_ui'               => true,
			'show_admin_column'     => true,
			'show_in_rest'          => false, // Folder names and counts (private files included) are staff-only.
			'show_in_menu'          => false,
			'query_var'             => false,
			'rewrite'               => false,
			'update_count_callback' => 'mankai_filebase_update_folder_term_count',
			'capabilities'          => array(
				'manage_terms' => 'upload_files',
				'edit_terms'   => 'upload_files',
				'delete_terms' => 'upload_files',
				'assign_terms' => 'upload_files',
			),
		)
	);
}
add_action( 'init', 'mankai_filebase_register_taxonomy', 6 );
add_action( 'init', 'mankai_filebase_maybe_recount_folders', 20 );

/**
 * One-time repair for attachment folder counts (inherit status is excluded by
 * default). v2: rerun with the custom count callback so sidebar counts read
 * straight from term counts are accurate.
 */
function mankai_filebase_maybe_recount_folders() {
	if ( get_option( 'mankai_filebase_recounted_v3' ) ) {
		return;
	}

	$term_ids = wp_list_pluck( mankai_filebase_get_folders(), 'term_id' );
	if ( ! empty( $term_ids ) ) {
		mankai_filebase_update_folder_term_count( array_map( 'intval', $term_ids ), MANKAI_FILEBASE_TAXONOMY );
	}

	update_option( 'mankai_filebase_recounted_v3', 1, false );
}

/**
 * Count attachments assigned to folder terms (inherit status, not publish).
 *
 * Core invokes update_count_callback with term-taxonomy IDs and a WP_Taxonomy
 * object; internal callers may pass term IDs. Both resolve to the same
 * term_taxonomy row here because the taxonomy is looked up explicitly.
 *
 * @param int[]              $tt_ids   Term taxonomy IDs (or term IDs from internal callers).
 * @param string|WP_Taxonomy $taxonomy Taxonomy slug or object.
 */
function mankai_filebase_update_folder_term_count( $tt_ids, $taxonomy ) {
	global $wpdb;

	$slug = is_object( $taxonomy ) ? (string) $taxonomy->name : (string) $taxonomy;
	if ( MANKAI_FILEBASE_TAXONOMY !== $slug ) {
		return;
	}

	foreach ( (array) $tt_ids as $id ) {
		$id = (int) $id;
		if ( $id < 1 ) {
			continue;
		}

		// Accept either id type: prefer a term_taxonomy row match, then term_id.
		$tt_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id = %d AND taxonomy = %s",
				$id,
				MANKAI_FILEBASE_TAXONOMY
			)
		);
		if ( ! $tt_id ) {
			$tt_id = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d AND taxonomy = %s",
					$id,
					MANKAI_FILEBASE_TAXONOMY
				)
			);
		}
		if ( ! $tt_id ) {
			continue;
		}

		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
				WHERE tr.term_taxonomy_id = %d
				AND p.post_type = 'attachment'
				AND p.post_status = 'inherit'",
				$tt_id
			)
		);

		$wpdb->update(
			$wpdb->term_taxonomy,
			array( 'count' => $count ),
			array( 'term_taxonomy_id' => $tt_id ),
			array( '%d' ),
			array( '%d' )
		);
	}

	clean_taxonomy_cache( $slug );
}

/**
 * Filebase browse URL on WordPress Media (`upload.php`).
 *
 * Folder / type / search query args may ride along. Dead takeover flags
 * (`cp_fb`, `cp_fb_upload`) are stripped — they no longer change Media.
 *
 * @param array<string,mixed> $args Optional query args.
 * @return string
 */
function mankai_filebase_url( $args = array() ) {
	$args = is_array( $args ) ? $args : array();
	unset( $args['page'], $args['route'], $args['mankai_admin_portal'], $args['mankai_admin_route'], $args['cp_fb'], $args['cp_fb_upload'] );
	$base = function_exists( 'admin_url' ) ? admin_url( 'upload.php' ) : 'upload.php';
	return empty( $args ) ? $base : add_query_arg( $args, $base );
}

/**
 * Browse query args to keep when hopping leftover CRM URLs to upload.php.
 *
 * @param array<string,mixed>|null $query Query bag or null for $_GET.
 * @return array<string,string>
 */
function mankai_filebase_redirect_args_from_request( $query = null ) {
	if ( null === $query ) {
		$query = isset( $_GET ) && is_array( $_GET ) ? wp_unslash( $_GET ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
	if ( ! is_array( $query ) ) {
		return array();
	}
	$args = array();
	foreach ( array( 'folder', 'type', 'fb_search', 'fb_view', 'fb_show', 'fb_paged' ) as $key ) {
		if ( ! isset( $query[ $key ] ) || is_array( $query[ $key ] ) ) {
			continue;
		}
		$val = sanitize_text_field( (string) $query[ $key ] );
		if ( '' !== $val ) {
			$args[ $key ] = $val;
		}
	}
	return $args;
}

/**
 * All folders as flat term objects (ordered by name).
 *
 * @return WP_Term[]
 */
function mankai_filebase_get_folders() {
	$terms = get_terms(
		array(
			'taxonomy'   => MANKAI_FILEBASE_TAXONOMY,
			'hide_empty' => false,
			'orderby'    => 'name',
			'order'      => 'ASC',
		)
	);
	return is_wp_error( $terms ) ? array() : $terms;
}
