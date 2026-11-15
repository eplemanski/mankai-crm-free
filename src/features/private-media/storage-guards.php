<?php
/**
 * The plugin's folder in uploads, and the files that keep the web server out of it.
 *
 * Private files live in <uploads>/mankai-crm/mankai-vault-<24 hex>/mankai-private/. Apache reads
 * the .htaccess, IIS the web.config, and an index.php in each folder hides the listing; servers such as nginx
 * ignore all three, and there the random folder name is what keeps a stored file's address from being
 * guessed. Files are only ever sent by PHP, after the access checks.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MANKAI_PRIVATE_MEDIA_UPLOADS_SLUG = 'mankai-crm';

/**
 * The uploads folder on this server, or '' when it can't hold private files: WordPress reports an
 * error for it, or it lives on remote storage (a stream wrapper such as s3:// or gs://), where a
 * stored file may be public.
 *
 * @return string Normalized absolute path without a trailing slash.
 */
function mankai_private_media_uploads_base() {
	if ( ! function_exists( 'wp_upload_dir' ) ) {
		return '';
	}
	$upload = wp_upload_dir( null, false );
	if ( ! is_array( $upload ) || ! empty( $upload['error'] ) || empty( $upload['basedir'] ) || mankai_private_media_uploads_is_remote( (string) $upload['basedir'] ) ) {
		return '';
	}
	return rtrim( wp_normalize_path( (string) $upload['basedir'] ), '/' );
}

/**
 * Whether a path is a stream-wrapper address (s3://bucket/uploads) rather than a local folder.
 *
 * @param string $path Path.
 * @return bool
 */
function mankai_private_media_uploads_is_remote( $path ) {
	return (bool) preg_match( '#^[a-z][a-z0-9+.-]*://#i', (string) $path );
}

/**
 * The reason the uploads folder can't hold private files, for System Health and the move panel.
 *
 * @return string '' when it can.
 */
function mankai_private_media_uploads_problem() {
	if ( ! function_exists( 'wp_upload_dir' ) ) {
		return '';
	}
	$upload = wp_upload_dir( null, false );
	if ( ! empty( $upload['error'] ) ) {
		return (string) $upload['error'];
	}
	if ( ! empty( $upload['basedir'] ) && mankai_private_media_uploads_is_remote( (string) $upload['basedir'] ) ) {
		return __( 'The uploads folder is on remote storage, where client files could be public. Ask your host to keep uploads on this server, or to set the mankai_private_media_storage_root filter to a private local folder.', 'mankai-crm' );
	}
	return '';
}

/**
 * The plugin's own folder in uploads (<uploads>/mankai-crm).
 *
 * @return string '' when uploads can't hold private files.
 */
function mankai_private_media_uploads_home() {
	$base = mankai_private_media_uploads_base();
	return '' === $base ? '' : $base . '/' . MANKAI_PRIVATE_MEDIA_UPLOADS_SLUG;
}

/**
 * A new vault folder under the plugin's uploads folder, with a fresh unguessable name.
 *
 * @return string '' when uploads can't hold private files.
 */
function mankai_private_media_new_uploads_root() {
	$home = mankai_private_media_uploads_home();
	if ( '' === $home ) {
		return '';
	}
	return $home . '/' . MANKAI_PRIVATE_MEDIA_VAULT_PREFIX . bin2hex( random_bytes( 12 ) ) . '/' . MANKAI_PRIVATE_MEDIA_STORAGE_SLUG;
}

/**
 * Whether a vault folder sits in the plugin's uploads folder (the place the review requires).
 *
 * @param string $root Absolute folder.
 * @return bool
 */
function mankai_private_media_root_in_uploads( $root ) {
	return '' !== mankai_private_media_uploads_relative( $root );
}

/**
 * A vault folder's path relative to the uploads folder ('mankai-crm/mankai-vault-…/mankai-private').
 *
 * @param string $root Absolute folder.
 * @return string '' when the folder isn't inside the plugin's uploads folder.
 */
function mankai_private_media_uploads_relative( $root ) {
	$base = mankai_private_media_uploads_base();
	$root = rtrim( wp_normalize_path( (string) $root ), '/' );
	if ( '' === $base || '' === $root || mankai_private_media_path_contains_dotdot( $root ) ) {
		return '';
	}
	$nocase = '\\' === DIRECTORY_SEPARATOR;
	$prefix = $base . '/' . MANKAI_PRIVATE_MEDIA_UPLOADS_SLUG . '/';
	if ( 0 !== ( $nocase ? stripos( $root, $prefix ) : strpos( $root, $prefix ) ) ) {
		return '';
	}
	return substr( $root, strlen( $base ) + 1 );
}

/**
 * A text with the random part of any vault folder name replaced by dots (mankai-vault-...). On a server that
 * ignores the deny files that name is the only thing keeping the files from being fetched directly, so no screen,
 * copied report or log line may carry it.
 *
 * @param string $text Any text that may hold a folder path.
 * @return string
 */
function mankai_private_media_mask_text( $text ) {
	$prefix = defined( 'MANKAI_PRIVATE_MEDIA_VAULT_PREFIX' ) ? (string) MANKAI_PRIVATE_MEDIA_VAULT_PREFIX : 'mankai-vault-';
	return (string) preg_replace( '#(' . preg_quote( $prefix, '#' ) . ')[0-9a-f]{8,}#i', '$1...', (string) $text );
}

/**
 * A folder path for showing: the path up to the uploads folder, then the plugin's folder with the random part
 * of the vault's name as dots. A folder outside the uploads folder shows from the plugin's own folder name
 * on, behind dots, so no screen prints where the server keeps client files.
 *
 * @param string $path Absolute path.
 * @return string
 */
function mankai_private_media_masked_path( $path ) {
	$path = mankai_private_media_mask_text( function_exists( 'wp_normalize_path' ) ? wp_normalize_path( (string) $path ) : str_replace( '\\', '/', (string) $path ) );
	if ( '' === trim( $path, '/' ) ) {
		return '';
	}
	$base   = mankai_private_media_uploads_base();
	$prefix = defined( 'MANKAI_PRIVATE_MEDIA_VAULT_PREFIX' ) ? (string) MANKAI_PRIVATE_MEDIA_VAULT_PREFIX : 'mankai-vault-';
	if ( false !== strpos( $path, $prefix ) || ( '' !== $base && 0 === strpos( $path, $base . '/' ) ) ) {
		return $path;
	}
	$at = strpos( $path, '/' . MANKAI_PRIVATE_MEDIA_STORAGE_SLUG );
	return false !== $at ? '...' . substr( $path, $at ) : '.../' . basename( $path );
}

/**
 * The vault folder (…/mankai-vault-<token>/mankai-private) that contains a folder, found by its names.
 *
 * @param string $dir Absolute folder.
 * @return string '' when it is not inside one.
 */
function mankai_private_media_vault_root_of( $dir ) {
	$dir    = rtrim( wp_normalize_path( (string) $dir ), '/' );
	$prefix = defined( 'MANKAI_PRIVATE_MEDIA_VAULT_PREFIX' ) ? (string) MANKAI_PRIVATE_MEDIA_VAULT_PREFIX : 'mankai-vault-';
	for ( $depth = 0; $depth < 12 && '' !== $dir && '.' !== $dir && '/' !== $dir; $depth++ ) {
		if ( MANKAI_PRIVATE_MEDIA_STORAGE_SLUG === basename( $dir ) && 0 === strpos( basename( dirname( $dir ) ), $prefix ) ) {
			return $dir;
		}
		$dir = dirname( $dir );
	}
	return '';
}

/**
 * Writes the three guard files into a folder, keeping any that are already there and say what they should: a guard
 * another tool emptied or replaced is written again (the deny rules are added to a .htaccess that has other lines).
 *
 * @param string $dir Absolute folder (must exist).
 * @return bool Whether every guard is in place afterwards.
 */
function mankai_private_media_write_guards( $dir ) {
	$dir = rtrim( (string) $dir, '/\\' );
	if ( '' === $dir || ! is_dir( $dir ) ) {
		return false;
	}
	$deny  = "# Mankai CRM: private files. Nothing in this folder is served by the web server.\n"
		. "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n"
		. "<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\n";
	$iis   = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n\t<system.webServer>\n\t\t<authorization>\n\t\t\t<deny users=\"*\" />\n\t\t</authorization>\n\t</system.webServer>\n</configuration>\n";
	$files = array(
		'index.php'  => array( "<?php\n// Silence is golden.\n", '<?php' ),
		'.htaccess'  => array( $deny, 'Require all denied' ),
		'web.config' => array( $iis, '<deny users="*" />' ),
	);
	$ok    = true;
	foreach ( $files as $name => $guard ) {
		$path = $dir . '/' . $name;
		if ( ! mankai_private_media_guard_is_sound( $path, $guard[1] ) && ! is_dir( $path ) ) {
			// An .htaccess with other lines keeps them and gains the deny rules; any other guard is written whole.
			$append = '.htaccess' === $name && is_file( $path ) && filesize( $path ) > 0;
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a small fixed guard file in the plugin's own folder.
			file_put_contents( $path, ( $append ? "\n" : '' ) . $guard[0], $append ? FILE_APPEND : 0 );
		}
		$ok = $ok && mankai_private_media_guard_is_sound( $path, $guard[1] );
	}
	return $ok;
}

/**
 * Whether a guard file exists and still holds what makes it a guard (an emptied file does not).
 *
 * @param string $path   Guard file.
 * @param string $marker Text a working guard contains.
 * @return bool
 */
function mankai_private_media_guard_is_sound( $path, $marker ) {
	return is_file( $path ) && false !== strpos( (string) file_get_contents( $path ), $marker ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a small local guard file.
}

/**
 * Writes only an index.php into a folder (subfolders of the vault: the root's deny files cover them on
 * Apache and IIS; this hides a listing anywhere).
 *
 * @param string $dir Absolute folder (must exist).
 * @return void
 */
function mankai_private_media_write_index_guard( $dir ) {
	$path = rtrim( (string) $dir, '/\\' ) . '/index.php';
	if ( is_dir( dirname( $path ) ) && ! file_exists( $path ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a fixed guard file.
		file_put_contents( $path, "<?php\n// Silence is golden.\n" );
	}
}

/**
 * Makes a vault folder and puts the guards around it: the plugin's uploads folder and the vault root
 * get all three files, the vault's top-level folders an index.php.
 *
 * @param string $root Absolute vault folder.
 * @return bool Whether the folder exists afterwards.
 */
function mankai_private_media_protect_layout( $root ) {
	$root = rtrim( (string) $root, '/\\' );
	if ( '' === $root ) {
		return false;
	}
	if ( ! is_dir( $root ) && function_exists( 'wp_mkdir_p' ) ) {
		wp_mkdir_p( $root );
	}
	if ( ! is_dir( $root ) ) {
		return false;
	}
	$home = mankai_private_media_uploads_home();
	if ( '' !== $home && mankai_private_media_root_in_uploads( $root ) ) {
		mankai_private_media_write_guards( $home );
		mankai_private_media_write_index_guard( dirname( $root ) );
	}
	mankai_private_media_write_guards( $root );
	mankai_private_media_write_readme( $root );
	foreach ( array( 'galleries', 'conversations', 'print-orders', 'quote-pdfs', 'gallery-watermarks', 'legacy-action-items' ) as $sub ) {
		if ( is_dir( $root . '/' . $sub ) ) {
			mankai_private_media_write_index_guard( $root . '/' . $sub );
		}
	}
	return true;
}

/**
 * The README in the vault root, for whoever finds the folder on the server.
 *
 * @param string $root Absolute vault folder.
 * @return void
 */
function mankai_private_media_write_readme( $root ) {
	$path = rtrim( (string) $root, '/\\' ) . '/README.txt';
	if ( file_exists( $path ) ) {
		return;
	}
	$text = "Mankai CRM private files\n"
		. "========================\n"
		. "Client photos, attachments and documents. The web server must never serve this folder:\n"
		. "files are sent only by the plugin, after it checks who is asking.\n"
		. "Don't rename or move this folder by hand: use System Health > Private media vault.\n";
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a fixed text file.
	file_put_contents( $path, $text );
}

/**
 * Whether a stored file may be copied by the move: never anything a web server could run, nor a
 * server configuration file.
 *
 * @param string $name File name.
 * @return bool
 */
function mankai_private_media_name_is_copyable( $name ) {
	$name = strtolower( (string) $name );
	if ( '' === $name || preg_match( '/[\x00-\x1f]/', $name ) ) {
		return false;
	}
	if ( in_array( $name, array( '.htaccess', 'web.config', '.user.ini', 'php.ini' ), true ) ) {
		return false;
	}
	// WordPress already defuses a script extension in the middle of an uploaded name (photo.php_.jpg).
	return ! preg_match( '/\.(php\d?|phtml|phar|pht|phps|cgi|pl|py|sh|bash|asp|aspx|jsp|exe|shtml)$/', $name );
}

/**
 * Whether a file name is one of the guard files the plugin writes (rewritten, never copied).
 *
 * @param string $name File name.
 * @return bool
 */
function mankai_private_media_is_guard_file( $name ) {
	return in_array( (string) $name, array( 'index.php', '.htaccess', 'web.config', 'README.txt' ), true );
}

/**
 * The storage health check of a vault in uploads: writes back any guard file that went missing (index.php, .htaccess,
 * web.config). What protects the folder on this server is found by the test in access-check.php, not guessed.
 *
 * @param string $root Absolute vault folder.
 * @return array{guards:bool} Whether every guard is in place.
 */
function mankai_private_media_recheck_guards( $root ) {
	$laid_out = mankai_private_media_protect_layout( $root ) && mankai_private_media_write_guards( $root );
	mankai_private_media_guard_sweep( $root ); // Every level below the top ones, a bounded few hundred folders per run.
	$home = mankai_private_media_uploads_home();
	// The plugin's uploads folder hides the vault's secret name from a listing: its guards count too.
	$home_ok = '' === $home || ! mankai_private_media_root_in_uploads( $root ) || mankai_private_media_write_guards( $home );
	return array(
		'guards' => $laid_out && $home_ok,
	);
}
