<?php
/**
 * Sending an upload into a private folder through WordPress's own upload handler, and proving it
 * landed there.
 *
 * WordPress picks an upload's folder through the upload_dir filter. The plugin points that filter at
 * a private folder for the one call, but another plugin (an offload or media-folder plugin) can still
 * change the folder or move the written file afterwards through the wp_handle_upload and
 * wp_handle_sideload filters. So the redirect runs last, and the result is checked: a file that is not
 * in the private folder asked for is deleted wherever it was written, and the upload is refused. A file that
 * is in that folder under another name (a plugin that renames uploads through the wp_unique_filename filter)
 * is put back under the name asked for, which the callers look it up by, and accepted.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Store an upload in a private folder under a fixed name through wp_handle_upload() or
 * wp_handle_sideload(), refusing it when the file ends up anywhere else.
 *
 * @param array<string,mixed> $file      The $_FILES element, or name and tmp_name for a sideload.
 * @param string              $dir       Private folder, absolute.
 * @param string              $basename  File name to store under.
 * @param array<string,mixed> $overrides Overrides for the handler (test_form, test_upload, mimes).
 * @param string              $handler   upload|sideload.
 * @return string|WP_Error The stored path, or an error when the file is not where it was sent.
 */
function mankai_private_media_place_upload( array $file, $dir, $basename, array $overrides = array(), $handler = 'upload' ) {
	$dir      = rtrim( str_replace( '\\', '/', (string) $dir ), '/' );
	$basename = (string) $basename;
	$intended = $dir . '/' . $basename;
	if ( ! function_exists( 'wp_handle_upload' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	$dir_filter = static function ( $dirs ) use ( $dir ) {
		$dirs['path']    = $dir;
		$dirs['url']     = '';
		$dirs['subdir']  = '';
		$dirs['basedir'] = $dir;
		$dirs['baseurl'] = '';
		return $dirs;
	};

	$overrides['unique_filename_callback'] = static function () use ( $basename ) {
		return $basename;
	};
	add_filter( 'upload_dir', $dir_filter, PHP_INT_MAX );
	$result = 'sideload' === $handler ? wp_handle_sideload( $file, $overrides ) : wp_handle_upload( $file, $overrides );
	remove_filter( 'upload_dir', $dir_filter, PHP_INT_MAX );

	$written = is_array( $result ) && ! empty( $result['file'] ) ? (string) $result['file'] : '';
	if ( '' !== $written && empty( $result['error'] ) && mankai_private_media_is_in_folder( $written, $dir ) ) {
		// WordPress runs the wp_unique_filename filter on the name asked for, so another plugin may have renamed the
		// file inside this same folder. It is where it belongs: give it back the name asked for.
		if ( basename( $written ) === $basename || mankai_private_media_rename_in_place( $written, $intended ) ) {
			return $intended;
		}
	}
	mankai_private_media_discard_misplaced_upload( $written, $intended );
	return new WP_Error( 'mankai_private_upload_misplaced', __( 'That file could not be stored privately.', 'mankai-crm' ) );
}

/**
 * Whether a path is an existing file directly inside a folder (symbolic links resolved on both sides).
 *
 * @param string $path File.
 * @param string $dir  Folder.
 * @return bool
 */
function mankai_private_media_is_in_folder( $path, $dir ) {
	$real_file = realpath( (string) $path );
	$real_dir  = realpath( (string) $dir );
	if ( false === $real_file || false === $real_dir || ! is_file( $real_file ) ) {
		return false;
	}
	$real_file = str_replace( '\\', '/', dirname( $real_file ) );
	$real_dir  = str_replace( '\\', '/', $real_dir );
	return '\\' === DIRECTORY_SEPARATOR ? 0 === strcasecmp( $real_file, $real_dir ) : $real_file === $real_dir;
}

/**
 * Renames a file inside its folder to a name nothing else has.
 *
 * @param string $from Existing file.
 * @param string $to   New path, in the same folder.
 * @return bool Whether the file is at the new path afterwards.
 */
function mankai_private_media_rename_in_place( $from, $to ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- a rename inside the plugin's own private folder, no core function for it.
	return ! file_exists( $to ) && rename( $from, $to ) && is_file( $to );
}

/**
 * Delete what a refused upload wrote: the file where the handler says it went, and anything left at
 * the private path.
 *
 * @param string $written  Path the handler reported ('' when none).
 * @param string $intended Private path the file was sent to.
 * @return void
 */
function mankai_private_media_discard_misplaced_upload( $written, $intended ) {
	foreach ( array( (string) $written, (string) $intended ) as $path ) {
		if ( '' !== $path && is_file( $path ) ) {
			wp_delete_file( $path );
		}
	}
}
