<?php
/**
 * Extra photos on a session type. The featured image stays the primary photo.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extra attachment IDs, not including the primary featured image.
 *
 * @param array<string, mixed> $raw Stored row or editor input.
 * @return int[]
 */
function mankai_portal_session_type_extra_image_ids( $raw ) {
	$raw     = is_array( $raw ) ? $raw : array();
	$primary = absint( $raw['featured_image'] ?? 0 );
	$extra   = $raw['featured_images'] ?? array();
	if ( is_string( $extra ) ) {
		$extra = explode( ',', $extra );
	}
	if ( ! is_array( $extra ) ) {
		return array();
	}
	$ids = array();
	foreach ( $extra as $id ) {
		$id = absint( $id );
		if ( $id && $id !== $primary && ! in_array( $id, $ids, true ) ) {
			$ids[] = $id;
		}
	}
	if ( count( $ids ) > 8 ) {
		$ids = array_slice( $ids, 0, 8 );
	}
	return $ids;
}

/**
 * A session type's photo fields, ready to spread into a saved row.
 *
 * @param array<string, mixed> $raw Stored row or editor input.
 * @return array{featured_image:int, featured_images:int[]}
 */
function mankai_portal_session_type_image_fields( $raw ) {
	$raw = is_array( $raw ) ? $raw : array();
	return array(
		'featured_image'  => absint( $raw['featured_image'] ?? 0 ),
		'featured_images' => mankai_portal_session_type_extra_image_ids( $raw ),
	);
}

/**
 * Optional extra photos under the featured image.
 *
 * @param string $n   Form field prefix.
 * @param int[]  $ids Saved extra attachment IDs.
 */
function mankai_portal_admin_session_type_extra_images_field( $n, $ids ) {
	$ids = is_array( $ids ) ? $ids : array();
	echo '<div class="cp-st-extras" id="cp-st-extra-images" data-name="' . esc_attr( $n ) . '[featured_images][]">';
	echo '<span class="cp-st-featured__label">' . esc_html__( 'More images', 'mankai-crm' ) . '</span>';
	echo '<p class="cp-ste-help">' . esc_html__( 'Optional. One featured image is enough. Add more when this session should show a stack of photos.', 'mankai-crm' ) . '</p>';
	echo '<div class="cp-st-extras__list" data-extra-list>';
	foreach ( $ids as $id ) {
		$url = wp_get_attachment_image_url( absint( $id ), 'thumbnail' );
		if ( ! $url ) {
			continue;
		}
		echo '<div class="cp-st-extras__item" data-id="' . esc_attr( (string) $id ) . '">';
		echo '<img src="' . esc_url( $url ) . '" alt="" />';
		echo '<input type="hidden" name="' . esc_attr( $n ) . '[featured_images][]" value="' . esc_attr( (string) $id ) . '" />';
		echo '<button type="button" class="cp-st-extras__remove" data-extra-remove aria-label="' . esc_attr__( 'Remove image', 'mankai-crm' ) . '">&times;</button>';
		echo '</div>';
	}
	echo '</div>';
	echo '<button type="button" class="button" data-extra-add>' . esc_html__( 'Add images', 'mankai-crm' ) . '</button>';
	echo '</div>';
}
