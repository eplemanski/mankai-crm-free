<?php
/**
 * The plugin's own folder in uploads: every file the plugin writes goes under <uploads>/mankai-crm/, found at run time
 * with wp_upload_dir(), never in the plugin's folder, wp-content or anywhere else.
 *
 * The folder itself turns web requests away (private-media/storage-guards.php writes its .htaccess and web.config
 * when the private folder is made). The one folder in it whose file a browser asks the web server for directly carries
 * an .htaccess of its own that lets only that file type through:
 *
 *     mankai-crm/beacon/   the small text file that tells a staff screen a chat request changed (request-beacon.php)
 *
 * The plugin never writes code (PHP, JavaScript or CSS) into uploads.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A folder inside the plugin's folder in uploads, and its address.
 *
 * @param string $name Folder name inside mankai-crm/ (lower-case letters, digits and dashes).
 * @return array{dir?:string,url?:string} Empty when uploads can't be used.
 */
function mankai_portal_uploads_folder( $name ) {
	$uploads = function_exists( 'wp_get_upload_dir' ) ? wp_get_upload_dir() : array();
	$name    = (string) preg_replace( '/[^a-z0-9-]+/', '', strtolower( (string) $name ) );
	if ( '' === $name || ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) || empty( $uploads['baseurl'] ) ) {
		return array();
	}
	return array(
		'dir' => rtrim( str_replace( chr( 92 ), '/', (string) $uploads['basedir'] ), '/' ) . '/mankai-crm/' . $name,
		'url' => rtrim( (string) $uploads['baseurl'], '/' ) . '/mankai-crm/' . $name,
	);
}

/**
 * The file types a browser may fetch from each public folder in mankai-crm/.
 *
 * @return array<string,string> Folder name => extensions (a regular expression alternation).
 */
function mankai_portal_uploads_public_folders() {
	return array(
		'beacon' => 'txt',
	);
}

/**
 * Writes the .htaccess of the public folder a file is going into (once): requests for its own file types are served,
 * everything else stays turned away like the rest of mankai-crm/.
 *
 * @param string $file Absolute path of a file about to be written.
 * @return void
 */
function mankai_portal_uploads_open_public_folder( $file ) {
	$file = str_replace( chr( 92 ), '/', (string) $file );
	foreach ( mankai_portal_uploads_public_folders() as $name => $types ) {
		$folder = mankai_portal_uploads_folder( $name );
		if ( empty( $folder['dir'] ) || 0 !== strpos( $file, $folder['dir'] . '/' ) || ! is_dir( $folder['dir'] ) ) {
			continue;
		}
		$path = $folder['dir'] . '/.htaccess';
		if ( is_file( $path ) ) {
			return;
		}
		$rules = "# Mankai CRM: only these files are served from this folder.\n"
			. "<IfModule mod_authz_core.c>\n\tRequire all denied\n\t<FilesMatch \"\\.({$types})$\">\n\t\tRequire all granted\n\t</FilesMatch>\n</IfModule>\n"
			. "<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n\t<FilesMatch \"\\.({$types})$\">\n\t\tAllow from all\n\t</FilesMatch>\n</IfModule>\n";
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a small fixed rules file in the plugin's own uploads folder.
		file_put_contents( $path, $rules );
		return;
	}
}

/**
 * Writes a file in the plugin's folder in uploads under a temporary name and renames it into place, so no request ever
 * reads half of it. A file going into a public folder (mankai_portal_uploads_public_folders()) opens that folder to
 * its own file type first.
 *
 * @param string $target  File path, inside the plugin's folder in uploads.
 * @param string $content File content.
 * @return bool Whether the file is in place.
 */
function mankai_portal_uploads_put( $target, $content ) {
	if ( ! wp_mkdir_p( dirname( $target ) ) ) {
		return false;
	}
	mankai_portal_uploads_open_public_folder( $target );
	$tmp     = $target . '.' . str_replace( '.', '', uniqid( '', true ) ) . '.tmp';
	$written = file_put_contents( $tmp, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a small file in the plugin's uploads folder, written whole before the rename below.
	// The rename is what makes the write atomic. WP_Filesystem::move() is this same rename, but only after the global
	// filesystem is set up (which may pick FTP and want credentials on a public page), and with overwrite it deletes
	// the file first: the gap in which a reader could find no file.
	// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- see above; a small file in the plugin's uploads folder.
	if ( strlen( $content ) !== $written || ! @rename( $tmp, $target ) ) {
		wp_delete_file( $tmp );
	}
	return is_file( $target );
}

/**
 * The path part of an address, ending in a slash ('' when it has none), for scripts that match request paths.
 *
 * @param string $url Absolute address.
 * @return string
 */
function mankai_portal_url_path( $url ) {
	$path = wp_parse_url( (string) $url, PHP_URL_PATH );
	return is_string( $path ) && '' !== $path ? rtrim( $path, '/' ) . '/' : '';
}
