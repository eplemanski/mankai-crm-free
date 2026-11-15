<?php
/**
 * A gallery in the trash is gone for its client and for anyone holding its link.
 *
 * The gallery's own stage (published, delivered) is what every client screen, file request, download,
 * pick and print order reads, and each already answers "not available" when it is neither. A trashed
 * gallery keeps its stage, so a studio that restores it gets the client's access back unchanged; this
 * file reads that stage as "trash" for everyone except the studio, so those screens refuse it.
 *
 * Loaded from domain.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether this request may still see a gallery that is in the trash: the studio's own screens (an
 * administrator), and the studio's own background jobs (cron, WP-CLI), which keep working on it.
 *
 * @return bool
 */
function mankai_portal_gallery_trash_visible_here() {
	return current_user_can( 'manage_options' ) || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI );
}

/**
 * The gallery record as the person asking may see it: a trashed gallery reads as stage "trash"
 * (neither published nor delivered) to a client or a visitor with its link. Its saved stage is not touched.
 *
 * @param array<string,mixed> $gallery Gallery record from mankai_portal_get_gallery().
 * @return array<string,mixed>
 */
function mankai_portal_gallery_as_seen_by_viewer( array $gallery ) {
	if ( 'trash' === ( $gallery['post_status'] ?? '' ) && ! mankai_portal_gallery_trash_visible_here() ) {
		$gallery['gallery_status'] = 'trash';
	}
	return $gallery;
}
