<?php
/**
 * Resource `files`: the Files screens (route `studio-storage`, src/features/studio-storage/) as data.
 *
 * Every screen reads the index of what private storage holds (index-query.php), as the PHP pages do, and says what
 * it found in the pages' own words and figures: sizes, counts, dates and "time ago" are formatted here. The home
 * (files-home.php) is the only screen that asks the index to catch up with the disk first, as the home page does.
 * Counting ("Count again") and the hosting plan's size are the two writes of the home; each calls the function the
 * PHP page's own AJAX handler calls (mankai_portal_storage_scan_step(), mankai_portal_storage_plan_save()).
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/files-home.php';
require_once __DIR__ . '/files-folders.php';
require_once __DIR__ . '/files-all.php';
require_once __DIR__ . '/files-clean.php';

/**
 * Permission for every operation here: the page's and its handlers', whoever manages the site.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_files_may_manage( array $args ) {
	unset( $args );
	return mankai_app_is_staff();
}

/**
 * The Files code the pages load (the index, the cards, the pages), read once.
 *
 * @return void
 */
function mankai_app_files_load() {
	require_once dirname( __DIR__, 2 ) . '/features/studio-storage/page.php';
}

/**
 * `count`: begin a whole count ("Count again") or carry the running one on a short step, and say how far it is.
 *
 * @param array<string,mixed> $args `start`: begin a whole count first.
 * @return array<string,mixed>
 */
function mankai_app_files_op_count( array $args ) {
	mankai_app_files_load();
	$progress = mankai_portal_storage_scan_step( ! empty( $args['start'] ) );
	return mankai_app_ok( mankai_app_shape_files_progress( $progress ) );
}

/**
 * `plan`: the size of the studio's hosting plan, as typed (0 takes it away).
 *
 * @param array<string,mixed> $args `size`: what was typed.
 * @return array<string,mixed>
 */
function mankai_app_files_op_plan( array $args ) {
	mankai_app_files_load();
	$saved = mankai_portal_storage_plan_save( (string) ( $args['size'] ?? '' ) );
	if ( ! $saved['ok'] ) {
		return mankai_app_fail( 'invalid', $saved['message'], array( 'size' => $saved['message'] ) );
	}
	return mankai_app_ok( array( 'plan' => $saved['plan'] ) );
}

/**
 * The words of the Files screens, by key.
 *
 * @return array<string,string>
 */
function mankai_app_files_op_strings() {
	$help = mankai_app_files_help_lines();
	return mankai_app_ok(
		array(
			'title'           => __( 'Files', 'mankai-crm' ),
			'count_again'     => __( 'Count again', 'mankai-crm' ),
			'all_files'       => __( 'All files', 'mankai-crm' ),
			'help_title'      => __( 'How Files works', 'mankai-crm' ),
			'close'           => __( 'Close', 'mankai-crm' ),
			'search'          => __( 'Search', 'mankai-crm' ),
			'clear_search'    => __( 'Clear the search', 'mankai-crm' ),
			'layout'          => __( 'Layout', 'mankai-crm' ),
			'view_list'       => __( 'List', 'mankai-crm' ),
			'view_grid'       => __( 'Grid', 'mankai-crm' ),
			'no_client'       => __( 'No client', 'mankai-crm' ),
			'tray_label'      => __( 'What is ticked', 'mankai-crm' ),
			'untick_all'      => __( 'Untick all', 'mankai-crm' ),
			'delete_dots'     => __( 'Delete…', 'mankai-crm' ),
			'delete_confirm'  => __( 'Delete', 'mankai-crm' ),
			'cancel'          => __( 'Cancel', 'mankai-crm' ),
			'clean_done'      => __( 'Clean out', 'mankai-crm' ),
			'not_removed'     => __( 'Not removed:', 'mankai-crm' ),
			'deleting'        => __( 'Deleting…', 'mankai-crm' ),
			'delete_failed'   => __( 'The delete did not go through. Nothing was removed; reload the page and try again.', 'mankai-crm' ),
			'picker_empty'    => __( 'No clients yet. Add them on the Clients page.', 'mankai-crm' ),
			'picker_no_match' => __( 'No matches. Try a different spelling.', 'mankai-crm' ),
			/* translators: %d: how many more clients match */
			'picker_more'     => __( '%d more. Keep typing to narrow.', 'mankai-crm' ),
			'picker_change'   => __( 'Change', 'mankai-crm' ),
			'picker_clear'    => __( 'Choose someone else', 'mankai-crm' ),
			/* translators: {percent} is replaced by how far the count of the files is; keep it as it is */
			'counting'        => __( 'Counting your files… {percent}%', 'mankai-crm' ),
			'counting_say'    => __( 'The figures below fill in as it goes. You can leave this page; the count carries on.', 'mankai-crm' ),
			'plan_size'       => __( 'Plan size', 'mankai-crm' ),
			'plan_change'     => __( 'Change', 'mankai-crm' ),
			'count_failed'    => __( 'The count stopped. Reload the page to carry on.', 'mankai-crm' ),
			'space_goes'      => __( 'Where the space goes', 'mankai-crm' ),
			'storage'         => __( 'Storage', 'mankai-crm' ),
			'used'            => __( 'used', 'mankai-crm' ),
			'plan_hint'       => __( 'Your hosting plan\'s size', 'mankai-crm' ),
			'plan_message'    => __( 'Type how much storage your hosting plan includes, in GB, and the Storage tile shows what is left after the files the CRM stores (the rest of your website is not counted). Type 0 to stop showing it.', 'mankai-crm' ),
			'plan_example'    => __( 'For example 50', 'mankai-crm' ),
			'plan_save'       => __( 'Save', 'mankai-crm' ),
			'plan_cancel'     => __( 'Cancel', 'mankai-crm' ),
			'plan_failed'     => __( 'The size was not saved. Reload the page and try again.', 'mankai-crm' ),
			'review'          => __( 'Review', 'mankai-crm' ),
			'clean_title'     => __( 'Time to clean out?', 'mankai-crm' ),
			'clean_none'      => __( 'Nothing to clean out', 'mankai-crm' ),
			'clean_none_say'  => __( 'Your files match your records. Nothing is left over.', 'mankai-crm' ),
			'recent_title'    => __( 'Recent files', 'mankai-crm' ),
			'recent_desc'     => __( 'What was added lately, one line per upload', 'mankai-crm' ),
			'recent_empty'    => __( 'Nothing yet. Photos you add to a gallery, files sent in messages and uploads show up here.', 'mankai-crm' ),
			'col_file'        => __( 'File', 'mankai-crm' ),
			'col_files'       => __( 'Files', 'mankai-crm' ),
			'col_in'          => __( 'In', 'mankai-crm' ),
			'col_size'        => __( 'Size', 'mankai-crm' ),
			'col_added'       => __( 'Added', 'mankai-crm' ),
			'folders_title'   => __( 'Folders', 'mankai-crm' ),
			'folders_desc'    => __( 'One for every gallery, order and chat', 'mankai-crm' ),
			'biggest'         => __( 'Biggest right now', 'mankai-crm' ),
			'see_clean'       => __( 'See Clean out', 'mankai-crm' ),
			'help_1'          => $help[0],
			'help_2'          => $help[1],
			'help_3'          => $help[2],
			'help_4'          => $help[3],
			'help_5'          => $help[4],
			'help_6'          => $help[5],
		),
		array( 'writes' => mankai_app_resource_writes( 'files' ) )
	);
}

/**
 * What Files is and is not, for the "?" (the page's own lines).
 *
 * @return string[]
 */
function mankai_app_files_help_lines() {
	mankai_app_files_load();
	return mankai_portal_storage_help_lines();
}

/**
 * How far a count is, as the home's header and strip say it.
 *
 * @param array<string,mixed> $progress From mankai_portal_storage_scan_progress().
 * @return array{running:bool,percent:int,words:string}
 */
function mankai_app_shape_files_progress( array $progress ) {
	return array(
		'running' => ! empty( $progress['running'] ),
		'percent' => (int) ( $progress['percent'] ?? 0 ),
		'words'   => mankai_portal_storage_counted_words( $progress ),
	);
}
