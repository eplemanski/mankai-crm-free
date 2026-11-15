<?php
/**
 * Quote PDFs out of the public uploads folder (2026-11).
 *
 * Older versions kept the copy attached to a "Quote sent" email in uploads/quote-pdfs. That folder is on
 * the website, and its deny files do nothing on nginx or PHP's own server, so anyone with a file's address
 * could download a client's quote. Each copy now moves into the private folder (pdf.php), then the old
 * folder and its guard files go. A copy that can't be moved is deleted instead: it is only the email's
 * copy, and the quote renders its PDF again whenever someone who may see it asks. This runs on a staff
 * admin page load until the old folder is gone, then latches.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Set to `done` once uploads/quote-pdfs is gone. */
const MANKAI_QUOTE_PDF_MOVE_OPTION = 'mankai_portal_quote_pdfs_moved';

/**
 * The old public folder, uploads/quote-pdfs.
 *
 * @return string '' when uploads is unknown.
 */
function mankai_quote_pdf_legacy_dir() {
	$uploads = function_exists( 'wp_upload_dir' ) ? wp_upload_dir( null, false ) : array();
	$base    = isset( $uploads['basedir'] ) ? (string) $uploads['basedir'] : '';
	return '' === $base ? '' : rtrim( str_replace( '\\', '/', $base ), '/' ) . '/quote-pdfs';
}

/**
 * Move each quote PDF from the old folder into the private one (or delete it when it can't go there), remove
 * the guard files this plugin wrote, then the folder. A file the plugin did not write stays, and so does the
 * folder around it.
 *
 * @param string $from The old public folder.
 * @param string $to   The private folder, or '' when it can't be used.
 * @return array{moved:int,deleted:int,left:bool} What happened; left is true while the old folder is still there.
 */
function mankai_quote_pdf_move_out( $from, $to ) {
	$done = array(
		'moved'   => 0,
		'deleted' => 0,
		'left'    => false,
	);
	if ( '' === (string) $from || ! is_dir( $from ) ) {
		return $done;
	}
	$guards = array( 'index.php', 'README.txt', '.htaccess', 'web.config' );
	foreach ( (array) scandir( $from ) as $name ) {
		$path = $from . '/' . $name;
		if ( in_array( $name, $guards, true ) && is_file( $path ) ) {
			wp_delete_file( $path );
			continue;
		}
		if ( ! is_file( $path ) || ! preg_match( '/^quote-\d+-[0-9a-f]{8,32}\.pdf$/', (string) $name ) ) {
			continue;
		}
		$dest = '' !== (string) $to ? $to . '/' . $name : '';
		if ( '' !== $dest && ! file_exists( $dest ) && @rename( $path, $dest ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged -- a move between two folders the plugin owns; a failure deletes the copy below.
			++$done['moved'];
			continue;
		}
		wp_delete_file( $path );
		++$done['deleted'];
	}
	@rmdir( $from ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- only removes the folder once it is empty.
	$done['left'] = is_dir( $from );
	return $done;
}

/**
 * Run the move on a staff admin page load, at most once a minute, until the old folder is gone.
 *
 * @return void
 */
function mankai_quote_pdf_move_on_admin() {
	if ( 'done' === get_option( MANKAI_QUOTE_PDF_MOVE_OPTION, '' ) || ! current_user_can( 'manage_options' ) || get_transient( 'mankai_portal_quote_pdf_move_lock' ) ) {
		return;
	}
	set_transient( 'mankai_portal_quote_pdf_move_lock', 1, MINUTE_IN_SECONDS );
	$result = mankai_quote_pdf_move_out( mankai_quote_pdf_legacy_dir(), function_exists( 'mankai_quote_get_pdf_dir' ) ? mankai_quote_get_pdf_dir() : '' );
	if ( ! $result['left'] ) {
		update_option( MANKAI_QUOTE_PDF_MOVE_OPTION, 'done', false );
	}
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'admin_init', 'mankai_quote_pdf_move_on_admin' );
}
