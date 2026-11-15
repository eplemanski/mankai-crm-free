<?php
/**
 * Detach payments and the other cleanup when a session, invoice or gallery is
 * permanently deleted. The before_delete_post hook stays in all.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Detach payments from a deleted session or invoice: clear linkage meta, preserve audit trail.
 *
 * @param int    $entity_id Deleted post ID.
 * @param string $payment_cpt Payment CPT slug.
 * @param bool   $also_match_session_meta When true (session delete), include payments linked via `session_id`.
 */
/**
 * Detach every payment linked to a deleted entity through a given meta key, batching
 * until the set is exhausted.
 *
 * DATA-004: the previous single `posts_per_page => 200` query silently left orphan
 * financial records on high-volume accounts. Each processed payment has its linkage
 * meta cleared, so re-querying the same meta key drains the set; a hard iteration cap
 * (defensive, not a truncation) prevents a pathological infinite loop while still
 * covering realistic volumes. The pass is idempotent and safe to resume.
 *
 * @param int    $entity_id   Deleted entity post ID.
 * @param string $payment_cpt Payment CPT slug.
 * @param string $meta_key    Linkage meta key to match (`project_id` or `session_id`).
 * @return int Number of payments detached for this key.
 */
function mankai_portal_detach_payments_by_meta_key( $entity_id, $payment_cpt, $meta_key ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id || '' === $payment_cpt || '' === $meta_key ) {
		return 0;
	}

	$batch_size  = 200;
	$max_batches = 100000; // Defensive ceiling: 20M records; realistically never reached.
	$total       = 0;

	for ( $batch = 0; $batch < $max_batches; $batch++ ) {
		$ids = get_posts(
			array(
				'post_type'              => $payment_cpt,
				'posts_per_page'         => $batch_size,
				'meta_key'               => mankai_portal_meta_key( $meta_key ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'             => $entity_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		$ids = array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
		if ( empty( $ids ) ) {
			break;
		}

		foreach ( $ids as $pid ) {
			update_post_meta( $pid, '_mankai_orphaned_from', $entity_id );
			delete_post_meta( $pid, 'mankai_project_id' );
			delete_post_meta( $pid, 'mankai_session_id' );
			++$total;
		}

		// Fewer than a full batch means the query is drained.
		if ( count( $ids ) < $batch_size ) {
			break;
		}
	}

	return $total;
}

/**
 * Detach every payment linked to a deleted session or invoice.
 *
 * @param int    $entity_id               Deleted post ID.
 * @param string $payment_cpt             Payment CPT slug.
 * @param bool   $also_match_session_meta When true, also match payments linked via session_id.
 * @return void
 */
function mankai_portal_orphan_payments_for_deleted_entity( $entity_id, $payment_cpt, $also_match_session_meta = false ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id || '' === $payment_cpt ) {
		return;
	}

	mankai_portal_detach_payments_by_meta_key( $entity_id, $payment_cpt, 'project_id' );

	if ( $also_match_session_meta ) {
		mankai_portal_detach_payments_by_meta_key( $entity_id, $payment_cpt, 'session_id' );
	}
}

/**
 * Detach linked records when a session, invoice or gallery is permanently deleted.
 *
 * @param int $post_id Deleted post ID.
 * @return void
 */
function mankai_portal_cascade_cleanup_on_delete( $post_id ) {
	$post_type = get_post_type( $post_id );
	if ( ! $post_type ) {
		return;
	}

	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	$invoice_cpt = defined( 'MANKAI_PORTAL_INVOICE_CPT' ) ? MANKAI_PORTAL_INVOICE_CPT : 'mankai_crm_invoice';
	$payment_cpt = defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ? MANKAI_PORTAL_PAYMENT_CPT : 'mankai_crm_payment';
	$gallery_cpt = defined( 'MANKAI_PORTAL_GALLERY_CPT' ) ? MANKAI_PORTAL_GALLERY_CPT : 'mankai_crm_gallery';

	if ( $session_cpt === $post_type ) {
		if ( function_exists( 'mankai_portal_cascade_galleries_for_deleted_session' ) ) {
			mankai_portal_cascade_galleries_for_deleted_session( $post_id );
		}

		mankai_portal_orphan_payments_for_deleted_entity( $post_id, $payment_cpt, true );

		if ( function_exists( 'mankai_conv_orphan_context_for_deleted_entity' ) ) {
			mankai_conv_orphan_context_for_deleted_entity( 'session', (int) $post_id );
		}
	} elseif ( $invoice_cpt === $post_type ) {
		mankai_portal_orphan_payments_for_deleted_entity( $post_id, $payment_cpt, false );

		if ( function_exists( 'mankai_conv_orphan_context_for_deleted_entity' ) ) {
			mankai_conv_orphan_context_for_deleted_entity( 'project', (int) $post_id );
		}
	} elseif ( $gallery_cpt === $post_type ) {
		// B5-19: the gallery blob tree and its mankai_gallery_blobs /
		// mankai_gallery_images rows used to be reclaimed only by
		// mankai_portal_delete_gallery(), reachable only from the Galleries admin
		// button. Every other deletion path — the WordPress posts screen,
		// `wp post delete --force`, another plugin, the 30-day trash purge —
		// left private files on disk with no orphan report and no way to
		// reclaim them. before_delete_post is the one hook all of those share.
		if ( function_exists( 'mankai_portal_gallery_purge_for_deleted_post' ) ) {
			mankai_portal_gallery_purge_for_deleted_post( (int) $post_id );
		}
	}

	if ( function_exists( 'mankai_portal_automation_remove_queue_items_for_entity' ) ) {
		mankai_portal_automation_remove_queue_items_for_entity( (int) $post_id );
	}

	if ( function_exists( 'mankai_minibrain_invalidate_cache' ) ) {
		mankai_minibrain_invalidate_cache();
	}
}
