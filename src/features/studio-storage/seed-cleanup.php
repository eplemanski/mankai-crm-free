<?php
/**
 * Files: taking back what an old test helper wrote.
 *
 * Until 2026-10-11 the storage page, on a site's first visit, made a folder galleries/1842/ in private storage
 * and put three dummy files in it (unknown_01.jpg to unknown_03.jpg, each holding the words
 * "sst-leftover-seed-" and a digit) so the page had a leftover to show. That helper is gone. This removes
 * exactly what it wrote, once, and nothing else: only those three names with exactly those contents, and the
 * folder only if that leaves it empty. A real gallery 1842, or a real leftover folder 1842 with other files in
 * it, is left alone.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Remove the seeded folder if this site has one, then forget the marker. Does nothing after the first time.
 *
 * @return void
 */
function mankai_portal_storage_remove_seeded_leftover() {
	if ( ! function_exists( 'get_option' ) || false === get_option( 'mankai_studio_storage_seeded_1842', false ) ) {
		return;
	}
	$dir = function_exists( 'mankai_gallery_gallery_dir' ) ? (string) mankai_gallery_gallery_dir( 1842 ) : '';
	if ( '' !== $dir && ! mankai_studio_storage_is_gallery_post( 1842 ) && ( ! function_exists( 'mankai_gallery_path_is_strictly_vaulted' ) || mankai_gallery_path_is_strictly_vaulted( $dir ) ) ) {
		mankai_portal_storage_remove_seed_files( $dir );
	}
	delete_option( 'mankai_studio_storage_seeded_1842' );
}

/**
 * Run the removal once for this site, from any staff request (the Files page used to do it on a visit, which a Files
 * screen drawn by the browser never makes). Safe to run again: the removal does nothing without its marker and takes
 * back only what the old helper wrote, so a second run, or two requests racing before the stamp lands, change nothing.
 * It waits (and is not stamped) while the gallery folder functions it needs are not loaded.
 *
 * @return void
 */
function mankai_portal_storage_seed_cleanup_once() {
	if ( ! function_exists( 'get_option' ) || false !== get_option( 'mankai_studio_storage_seed_cleanup_done', false ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( ! function_exists( 'mankai_gallery_gallery_dir' ) || ! function_exists( 'mankai_gallery_path_is_strictly_vaulted' ) ) {
		return;
	}
	mankai_portal_storage_remove_seeded_leftover();
	update_option( 'mankai_studio_storage_seed_cleanup_done', '1' );
}

add_action( 'admin_init', 'mankai_portal_storage_seed_cleanup_once' );

/**
 * Delete the three seed files from a folder when they are exactly what the helper wrote, and the folder when
 * nothing else is in it.
 *
 * @param string $dir Absolute folder.
 * @return int How many files were removed.
 */
function mankai_portal_storage_remove_seed_files( $dir ) {
	$dir = rtrim( str_replace( '\\', '/', (string) $dir ), '/' );
	if ( '' === $dir || ! is_dir( $dir ) || is_link( $dir ) ) {
		return 0;
	}
	$removed = 0;
	foreach ( array( 'unknown_01.jpg', 'unknown_02.jpg', 'unknown_03.jpg' ) as $i => $name ) {
		$path = $dir . '/' . $name;
		if ( ! is_file( $path ) || is_link( $path ) || filesize( $path ) > 64 ) {
			continue;
		}
		$wrote = 'sst-leftover-seed-' . $i;
		$holds = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file of a few bytes on the local disk.
		if ( $holds !== $wrote ) {
			continue;
		}
		wp_delete_file( $path );
		if ( ! file_exists( $path ) ) {
			++$removed;
		}
	}
	$rest = array_diff( (array) scandir( $dir ), array( '.', '..' ) );
	if ( $removed && ! $rest ) {
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- an empty folder this plugin made.
	}
	return $removed;
}
