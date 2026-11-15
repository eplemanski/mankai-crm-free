<?php
/**
 * "Delete all CRM data too": the Media Library rows of the plugin's private files.
 *
 * Expense receipts, message attachments and the files clients upload in forms are Media Library
 * attachments whose files live in the private folder (src/features/private-media/). The wipe removes that
 * folder, so their rows were left behind pointing at nothing, still carrying the plugin's marks. They go
 * too. The studio's own uploads (its logos, photos it added to the Media Library) carry no private mark
 * and stay.
 *
 * Loaded by src/core/lifecycle.php, which must stay standalone-loadable: functions only.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wipe step 1b: every attachment the plugin made private (marked `_mankai_private_media`, or a message
 * attachment marked `_mankai_conv_relpath`), with its meta, in batches until none is left.
 *
 * @return void
 */
function mankai_portal_uninstall_wipe_private_attachments() {
	global $wpdb;
	$mankai_uninstall_after = 0;
	do {
		$mankai_uninstall_ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE p.post_type = 'attachment' AND m.meta_key IN ( '_mankai_private_media', '_mankai_conv_relpath' ) AND p.ID > %d ORDER BY p.ID ASC LIMIT 200",
				$mankai_uninstall_after
			)
		);
		foreach ( (array) $mankai_uninstall_ids as $mankai_uninstall_id ) {
			wp_delete_attachment( (int) $mankai_uninstall_id, true );
			$mankai_uninstall_after = max( $mankai_uninstall_after, (int) $mankai_uninstall_id );
		}
	} while ( ! empty( $mankai_uninstall_ids ) );
}
