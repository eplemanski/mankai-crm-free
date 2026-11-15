<?php
/**
 * Files (Studio › Files, route studio-storage): which screen an address shows.
 *
 * The screens:
 *   studio-storage                         the home (home-page.php, home-cards.php; the hosting plan's size the
 *                                          Storage tile can be given is plan-size.php)
 *   studio-storage/folders&in=gallery      a top folder: the galleries, print orders, conversations or uploads
 *                                          (folders-page.php)
 *   studio-storage/folders&folder=g-3785   one folder's files (folder-files-page.php)
 *   studio-storage/all                     All files (all-files-page.php, with its request and columns files)
 *   studio-storage/clean                   Clean out (clean-page.php; what it deletes, and under which rules,
 *                                          is clean-delete.php)
 * All of them read the index (index-table.php, index-scan.php, index-query.php); none walks the disk. The home
 * has the page header; every screen under it has the full-page header with Close (page-frame.php).
 *
 * Files replaced a two-pane page of folders. An address of that page still opens the right screen here:
 * folder=g-3785 on any Files address is that folder's files.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Reading the disk, for the count only.
require_once __DIR__ . '/reader.php';
// The count of private storage: the tables, the disk read into rows, the count itself, and reading it back.
require_once __DIR__ . '/index-table.php';
require_once __DIR__ . '/index-rows.php';
require_once __DIR__ . '/index-rows-uploads.php';
require_once __DIR__ . '/index-scan.php';
require_once __DIR__ . '/index-query.php';
require_once __DIR__ . '/index-identity.php';
require_once __DIR__ . '/index-clean.php';
require_once __DIR__ . '/thumbs.php';
// The screens.
require_once __DIR__ . '/page-frame.php';
require_once __DIR__ . '/home-page.php';
require_once __DIR__ . '/home-cards.php';
require_once __DIR__ . '/plan-size.php';
require_once __DIR__ . '/folders-page.php';
require_once __DIR__ . '/folder-files-page.php';
require_once __DIR__ . '/all-files-request.php';
require_once __DIR__ . '/all-files-columns.php';
require_once __DIR__ . '/all-files-page.php';
require_once __DIR__ . '/clean-page.php';
require_once __DIR__ . '/clean-delete.php';
require_once __DIR__ . '/held.php';
require_once __DIR__ . '/seed-cleanup.php';

/**
 * Studio › Files: the screen the address asks for.
 *
 * @return void
 */
function mankai_admin_portal_studio_storage_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$screens = array(
		'folders' => 'mankai_portal_storage_folders_page',
		'clean'   => 'mankai_portal_storage_clean_page',
		'all'     => 'mankai_portal_storage_all_files_page',
	);
	$view    = mankai_portal_storage_current_view();
	if ( isset( $screens[ $view ] ) && function_exists( $screens[ $view ] ) ) {
		call_user_func( $screens[ $view ] );
		return;
	}
	// An address of the page Files replaced (studio-storage/browse&folder=g-3785, or folder= on the bare route).
	if ( isset( $_GET['folder'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen to show; changes nothing.
		mankai_portal_storage_folder_files_page();
		return;
	}
	if ( 'browse' === $view ) {
		mankai_portal_storage_folders_page();
		return;
	}
	mankai_portal_storage_home_page();
}
