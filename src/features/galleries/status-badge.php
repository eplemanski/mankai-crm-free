<?php
/**
 * A gallery's status pill (Draft, Published, Delivered, Archived) as the galleries list's cards print it, and the
 * data it is drawn from, which the browser-drawn list sends (src/app/resources/galleries.php).
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Map a gallery status slug to a Desktop V2 status-pill variant.
 *
 * Variant names align with the V2 design system catalogued in
 * docs/V2-EXEC-DESIGN-SYSTEM.md §2 and the soft/solid token families
 * in assets/css/desktop/_foundation.css §5. Renderers append the
 * returned variant as a second class on the pill so the legacy raw
 * class stays available for backward compatibility per the markup-
 * ownership rule (A3).
 *
 * Gallery statuses: draft | published | delivered | archived.
 *
 * @param string $status Raw gallery status slug.
 * @return string Variant: success | warning | danger | info | neutral.
 */
function mankai_gallery_status_to_v2_variant( $status ) {
	$map = array(
		'draft'     => 'neutral',  // not shared yet
		'published' => 'info',     // the client can view it
		'delivered' => 'success',  // handed over
		'archived'  => 'neutral',  // closed / inactive
	);
	$key = sanitize_key( (string) $status );
	return isset( $map[ $key ] ) ? $map[ $key ] : 'neutral';
}

/**
 * What a gallery status pill shows: its status slug, its V2 variant (A3: appended as
 * `cp-admin-status--{variant}`, plus `--solid` for hub-list emphasis on success, danger and info,
 * alongside the legacy raw `cp-admin-status--{slug}` class) and its word.
 *
 * @param string $status Status slug: draft, published, delivered or archived.
 * @return array{slug:string,variant:string,solid:bool,label:string}
 */
function mankai_portal_gallery_status_badge_parts( $status ) {
	$slug = sanitize_key( (string) $status );
	if ( '' === $slug ) {
		$slug = 'draft';
	}
	$labels  = array(
		'draft'     => __( 'Draft', 'mankai-crm' ),
		'published' => __( 'Published', 'mankai-crm' ),
		'delivered' => __( 'Delivered', 'mankai-crm' ),
		'archived'  => __( 'Archived', 'mankai-crm' ),
	);
	$variant = mankai_gallery_status_to_v2_variant( $slug );
	return array(
		'slug'    => $slug,
		'variant' => $variant,
		'solid'   => in_array( $variant, array( 'success', 'danger', 'info' ), true ),
		'label'   => $labels[ $slug ] ?? ucfirst( $slug ),
	);
}
