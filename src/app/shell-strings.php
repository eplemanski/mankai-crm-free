<?php
/**
 * The browser shell's own words (`window.mankaiApp.strings`), by the keys the shell reads (CONTRACT.md section 5c):
 * `error_<code>` for every error code, the signed-out prompt, the unsaved-changes question, the loading and retry
 * words, and the `kit_*` words of the shared parts, each the same call the PHP part makes.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The shell's own words, by key.
 *
 * @return array<string,string|string[]>
 */
function mankai_app_shell_strings() {
	$strings = array(
		'loading'           => __( 'Loading…', 'mankai-crm' ),
		'load_failed'       => __( 'This page could not be loaded.', 'mankai-crm' ),
		'load_failed_text'  => __( 'Check your internet connection, then reload this page. If it keeps happening, update the plugin.', 'mankai-crm' ),
		'retry'             => __( 'Try again', 'mankai-crm' ),
		'reload'            => __( 'Reload', 'mankai-crm' ),
		'sign_in'           => __( 'Sign in', 'mankai-crm' ),
		'offline'           => __( 'No connection. Check your internet and try again.', 'mankai-crm' ),
		'signed_out_title'  => __( 'You are signed out', 'mankai-crm' ),
		'signed_out_text'   => __( 'Sign in again to carry on. What you have not saved stays on this page.', 'mankai-crm' ),
		'copied'            => __( 'Copied!', 'mankai-crm' ),
		'getting_ready'     => __( 'Mankai is getting ready. You can carry on.', 'mankai-crm' ),
		'updated_title'     => __( 'Mankai was updated', 'mankai-crm' ),
		'updated_reloading' => __( 'Reloading this page to get the new version.', 'mankai-crm' ),
		'updated_keep'      => __( 'What you have not saved is still on this page. Reload when you are ready.', 'mankai-crm' ),
		'updated_unsaved'   => __( 'Your last change was not saved, because Mankai was updated. It is still on this page. Reload when you are ready, then make it again.', 'mankai-crm' ),
		'updated_manual'    => __( 'Reload this page to get the new version.', 'mankai-crm' ),
	);
	// Leaving with unsaved changes asks in the words of the CRM's own guard (cp-portal-unsaved-guard.js), so a
	// browser-drawn page asks exactly what the PHP page asks.
	$guard   = mankai_app_unsaved_words();
	$strings = array_merge(
		$strings,
		array(
			'unsaved_title' => $guard['title'],
			'unsaved_text'  => $guard['message'],
			'unsaved_leave' => $guard['confirm'],
			'unsaved_stay'  => $guard['cancel'],
		)
	);
	foreach ( mankai_app_error_messages() as $code => $message ) {
		$strings[ 'error_' . $code ] = $message;
	}
	return array_merge( $strings, mankai_app_kit_strings() );
}

/**
 * The words the shared parts print (filter menus, column filters, the date range, the pages, a notice), keyed
 * `kit_<name>`. A word with a count is the list of its forms.
 *
 * @return array<string,string|string[]>
 */
function mankai_app_kit_strings() {
	$strings = array(
		'kit_filter_title'   => __( 'Filters', 'mankai-crm' ),
		'kit_filter_clear'   => __( 'Clear', 'mankai-crm' ),
		'kit_filter_empty'   => __( 'Nothing to filter by yet.', 'mankai-crm' ),
		'kit_filter_none'    => __( 'No matches. Try a different spelling.', 'mankai-crm' ),
		'kit_column_find'    => __( 'Search…', 'mankai-crm' ),
		'kit_column_people'  => __( 'People', 'mankai-crm' ),
		'kit_column_search'  => __( 'Search by name or email…', 'mankai-crm' ),
		'kit_dates_quick'    => __( 'Quick choices', 'mankai-crm' ),
		'kit_dates_apply'    => __( 'Apply', 'mankai-crm' ),
		'kit_dates_from'     => __( 'From', 'mankai-crm' ),
		'kit_dates_to'       => _x( 'To', 'end of a date range', 'mankai-crm' ),
		'kit_dates_start'    => __( 'Start date', 'mankai-crm' ),
		'kit_dates_end'      => __( 'End date', 'mankai-crm' ),
		'kit_dates_hint'     => __( 'Use a date like Oct 1, 2026.', 'mankai-crm' ),
		'kit_dates_prev'     => __( 'Previous month', 'mankai-crm' ),
		'kit_dates_next'     => __( 'Next month', 'mankai-crm' ),
		'kit_pager_previous' => __( 'Previous', 'mankai-crm' ),
		'kit_pager_next'     => __( 'Next', 'mankai-crm' ),
		'kit_pager_label'    => __( 'List pagination', 'mankai-crm' ),
		'kit_notice_dismiss' => __( 'Dismiss this notice.', 'mankai-crm' ),
		// The workspace list and its record pane (cp-workspace.js's words, mankaiWorkspaceBoot.i18n).
		'kit_ws_load_more'   => __( 'Load more', 'mankai-crm' ),
		'kit_ws_loading'     => __( 'Loading…', 'mankai-crm' ),
		/* translators: %s: title of the record being loaded. */
		'kit_ws_loading_one' => __( 'Loading %s…', 'mankai-crm' ),
		'kit_ws_loaded'      => __( 'Loaded', 'mankai-crm' ),
		'kit_ws_load_failed' => __( 'Couldn’t load this record.', 'mankai-crm' ),
		'kit_ws_try_again'   => __( 'Try again', 'mankai-crm' ),
		'kit_ws_network'     => __( 'Network error. Please try again.', 'mankai-crm' ),
		'kit_ws_error'       => __( 'Error', 'mankai-crm' ),
	);
	if ( function_exists( 'mankai_admin_portal_column_filter_search_strings' ) ) {
		foreach ( (array) mankai_admin_portal_column_filter_search_strings() as $key => $text ) {
			$strings[ 'kit_people_' . strtolower( (string) preg_replace( '/([a-z])([A-Z])/', '$1_$2', (string) $key ) ) ] = (string) $text;
		}
	}
	// A word the browser counts: its forms, for tn() with mankaiApp.pluralForms (the filter menu's "Show N more").
	$strings['kit_filter_more'] = mankai_app_forms( 'Show %d more', 'Show %d more' );
	return $strings;
}

/**
 * The unsaved-changes guard's words (mankai_portal_unsaved_guard_labels(), src/shared/unsaved-guard.php): title,
 * message, confirm and cancel.
 *
 * @return array{title:string,message:string,confirm:string,cancel:string}
 */
function mankai_app_unsaved_words() {
	if ( ! function_exists( 'mankai_portal_unsaved_guard_labels' ) ) {
		require_once dirname( __DIR__ ) . '/shared/unsaved-guard.php';
	}
	return mankai_portal_unsaved_guard_labels();
}
