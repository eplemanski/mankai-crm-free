<?php
/**
 * The gallery editor's status: the status pill on the Published switch (top of the status card),
 * and above the photos, beside their count, where the gallery is and what to do next
 * (mankai_portal_gallery_staff_stage(), staff-stage.php), so "Deliver" missing from the header is
 * never a mystery.
 *
 * The switch saves without a reload (the editor script in renderer.php), so both sides of it are
 * printed: the stage as it is and the stage on the other side of the switch. The page's CSS
 * shows the one that matches the switch.
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the gallery holds and the space it takes: "24 photos and 2 videos · 5.3 GB".
 *
 * @param array<int,array<string,mixed>> $images Its photos (and videos).
 * @return string
 */
function mankai_portal_gallery_editor_count_text( array $images ) {
	$facts = function_exists( 'mankai_gallery_blob_zip_facts' ) ? mankai_gallery_blob_zip_facts( array_column( $images, 'blob_id' ) ) : array();
	$bytes = array_sum( array_column( $facts, 'bytes' ) );
	return mankai_gallery_media_count_text( $images ) . ( $bytes > 0 ? ' · ' . mankai_gallery_size_text( $bytes ) : '' );
}
