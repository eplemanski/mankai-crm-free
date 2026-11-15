<?php
/**
 * The `import` resource (registered in ../screens/settings.php): the clients CSV import's two steps, through the
 * door. `preview` reads the CSV the person chose and stashes it under a token; `run` imports one chunk of it. Each
 * calls the function the old admin-ajax handler calls (src/features/import/clients-import.php), after the same
 * permission (manage_options), so both leave the same accounts and send the same email. Both are writes: the
 * dispatcher keeps each request id's answer, so a chunk sent twice imports once (src/app/writes.php).
 *
 * The CSV text and the mapping are `json` arguments, kept as typed (CONTRACT.md 5f): the one sanitizer is
 * mankai_import_parse_csv_text() and, per cell, sanitize_email(), sanitize_text_field() and the account function.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/settings.php'; // mankai_app_settings_load(): the Import page's code.

/**
 * Both operations: manage_options, as the handlers (mankai_app_is_staff()).
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_import_may_manage( array $args ) {
	unset( $args );
	return mankai_app_is_staff();
}

/**
 * A refusal from the import functions, with their words.
 *
 * @param WP_Error $error The error.
 * @return array<string,mixed>
 */
function mankai_app_import_refusal( WP_Error $error ) {
	return mankai_app_fail( 'invalid', $error->get_error_message() );
}

/**
 * `preview` (a write: it keeps the file for the run): the headers, a sample and the best guess of the columns.
 *
 * @param array<string,mixed> $args `csv_text`.
 * @return array<string,mixed>
 */
function mankai_app_import_op_preview( array $args ) {
	mankai_app_settings_load();
	$out = mankai_import_preview( (string) ( $args['csv_text'] ?? '' ) );
	return is_wp_error( $out ) ? mankai_app_import_refusal( $out ) : mankai_app_ok( $out );
}

/**
 * `run` (a write): one chunk of the stashed file, as the old handler imports it.
 *
 * @param array<string,mixed> $args `token`, `mapping`, `email_mode`, `offset`.
 * @return array<string,mixed>
 */
function mankai_app_import_op_run( array $args ) {
	mankai_app_settings_load();
	// The onboarding checklist's "Import your existing clients" step, ticked before the run as the old handler's hook
	// at priority 0 ticks it (src/features/onboarding/onboarding.php).
	if ( function_exists( 'mankai_portal_onboarding_flag_import' ) ) {
		mankai_portal_onboarding_flag_import();
	}
	$out = mankai_import_run_chunk( (string) ( $args['token'] ?? '' ), (string) ( $args['mapping'] ?? '' ), (string) ( $args['email_mode'] ?? 'none' ), (int) ( $args['offset'] ?? 0 ) );
	return is_wp_error( $out ) ? mankai_app_import_refusal( $out ) : mankai_app_ok( $out );
}
