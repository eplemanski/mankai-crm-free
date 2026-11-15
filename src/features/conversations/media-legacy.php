<?php
/**
 * Conversation attachments from before the private vault: move them out of public uploads.
 *
 * Older installs kept originals in uploads/cp-conv/{conversation}/. That folder is on the
 * website, its guard only stopped scripts, and nginx ignores it, so anyone with a file's
 * address could download it. Each file now moves into the vault the first time it is read,
 * a staff admin page load moves a small batch until none are left, and until then the old
 * folder's guard refuses every direct request.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Highest attachment ID the batch move has checked; `done` once nothing legacy is left. */
const MANKAI_CONV_LEGACY_PROGRESS_OPTION = 'mankai_conv_legacy_vault_progress';

/**
 * The old public folder, uploads/cp-conv, normalized with no trailing slash.
 *
 * @return string '' when uploads is unknown.
 */
function mankai_conv_legacy_dir() {
	$uploads = function_exists( 'wp_upload_dir' ) ? wp_upload_dir() : array();
	$base    = isset( $uploads['basedir'] ) ? (string) $uploads['basedir'] : '';
	if ( '' === $base ) {
		return '';
	}
	return mankai_conv_fs_path( rtrim( $base, '/\\' ) . '/cp-conv' );
}

/**
 * Real path of a legacy attachment, confined to uploads/cp-conv.
 *
 * @param array{kind:string,id:int,name:string,rel:string} $parsed From mankai_conv_attachment_parse_rel().
 * @return string '' when missing or outside the folder.
 */
function mankai_conv_legacy_real_path( array $parsed ) {
	$dir  = mankai_conv_legacy_dir();
	$root = '' !== $dir ? realpath( $dir ) : false;
	$real = '' !== $dir ? realpath( dirname( $dir ) . '/' . $parsed['rel'] ) : false;
	if ( false === $real || false === $root ) {
		return '';
	}
	$real = mankai_conv_fs_path( $real );
	if ( 0 !== strpos( $real, rtrim( mankai_conv_fs_path( $root ), '/' ) . '/' ) || ! is_file( $real ) ) {
		return '';
	}
	return $real;
}

/**
 * Move one legacy attachment into the private vault and point its records there.
 *
 * When the move cannot happen (vault unavailable, rename refused) the old file is still served
 * through the signed handler, as before, and the next read tries again.
 *
 * @param int                                              $attachment_id Attachment ID.
 * @param array{kind:string,id:int,name:string,rel:string} $parsed        From mankai_conv_attachment_parse_rel().
 * @return string Absolute path to serve, or '' when the file is gone.
 */
function mankai_conv_legacy_move_to_vault( $attachment_id, array $parsed ) {
	$src = mankai_conv_legacy_real_path( $parsed );
	if ( '' === $src ) {
		return '';
	}
	$dir = mankai_conv_conversation_dir( $parsed['id'] );
	if ( '' === $dir || ! mankai_conv_ensure_dir( $dir ) ) {
		return $src;
	}
	$name  = file_exists( $dir . '/' . $parsed['name'] ) ? wp_unique_filename( $dir, $parsed['name'] ) : $parsed['name'];
	$dest  = mankai_conv_fs_path( $dir . '/' . $name );
	$moved = mankai_conv_path_is_safe( $dest ) && @rename( $src, $dest ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged -- a move between two local folders the plugin owns; failure is handled below.
	if ( ! $moved ) {
		return $src;
	}

	if ( function_exists( 'mankai_private_media_set_attached_file' ) ) {
		mankai_private_media_set_attached_file( (int) $attachment_id, $dest );
	} else {
		update_post_meta( (int) $attachment_id, '_wp_attached_file', $dest );
	}
	update_post_meta( (int) $attachment_id, '_mankai_conv_relpath', 'conversations/' . (int) $parsed['id'] . '/' . $name );
	return $dest;
}

/**
 * Make the old folder refuse every direct request while files are still in it.
 *
 * Replaces the earlier script-only guard this plugin wrote; leaves any other .htaccess alone.
 *
 * @return void
 */
function mankai_conv_legacy_lock_dir() {
	$dir = mankai_conv_legacy_dir();
	if ( '' === $dir || ! is_dir( $dir ) ) {
		return;
	}
	$htaccess = $dir . '/.htaccess';
	$current  = file_exists( $htaccess ) ? (string) file_get_contents( $htaccess ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local guard file.
	if ( '' === $current || 0 === strpos( $current, '# Conversation attachments' ) ) {
		$rules = "# Mankai conversation attachments (old folder): no direct access.\n"
			. "# Files are moved to private storage and served by the signed cp_conv_media handler.\n"
			. "Options -Indexes\n"
			. "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n"
			. "<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\n";
		file_put_contents( $htaccess, $rules ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- small guard file.
	}
	if ( ! file_exists( $dir . '/web.config' ) ) {
		$config = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n";
		file_put_contents( $dir . '/web.config', $config ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- small guard file.
	}
}

/**
 * Move the next few legacy attachments into the vault.
 *
 * Walks attachment IDs upward from the saved position, so a file that is missing on disk is
 * passed over once rather than retried forever.
 *
 * @param int $limit Attachments per batch.
 * @return int How many legacy attachments this batch checked.
 */
function mankai_conv_legacy_migrate_batch( $limit = 25 ) {
	global $wpdb;
	$after = get_option( MANKAI_CONV_LEGACY_PROGRESS_OPTION, 0 );
	if ( 'done' === $after ) {
		return 0;
	}
	mankai_conv_legacy_lock_dir();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off migration scan.
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ( '_mankai_conv_relpath', '_wp_attached_file' ) AND meta_value LIKE %s AND post_id > %d ORDER BY post_id ASC LIMIT %d",
			$wpdb->esc_like( 'cp-conv/' ) . '%',
			absint( $after ),
			max( 1, absint( $limit ) )
		)
	);
	if ( empty( $ids ) ) {
		update_option( MANKAI_CONV_LEGACY_PROGRESS_OPTION, 'done', false );
		return 0;
	}
	foreach ( $ids as $id ) {
		mankai_conv_attachment_path( (int) $id );
	}
	update_option( MANKAI_CONV_LEGACY_PROGRESS_OPTION, (int) max( $ids ), false );
	return count( $ids );
}

/**
 * Run one batch on a staff admin page load, at most once a minute.
 *
 * @return void
 */
function mankai_conv_legacy_migrate_on_admin() {
	if ( 'done' === get_option( MANKAI_CONV_LEGACY_PROGRESS_OPTION, 0 ) || ! current_user_can( 'manage_options' ) || get_transient( 'mankai_conv_legacy_vault_lock' ) ) {
		return;
	}
	set_transient( 'mankai_conv_legacy_vault_lock', 1, MINUTE_IN_SECONDS );
	mankai_conv_legacy_migrate_batch();
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'admin_init', 'mankai_conv_legacy_migrate_on_admin' );
}
