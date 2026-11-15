<?php
/**
 * Client List Importer (System Settings → Import).
 *
 * Bulk-import clients from a CSV with column mapping and a one-time email
 * choice:
 *   - none      : create accounts silently (no email at all)
 *   - normal    : the standard "account created / set your password" email
 *   - migration : a one-off "we switched systems" notice with a set-password
 *                 link. This is a HIDDEN workflow - it is only ever triggered
 *                 by this importer, never by the normal automated flow. Its
 *                 template is still editable under the email customizer.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MANKAI_IMPORT_MIGRATION_EVENT = 'client_migration_notice';
const MANKAI_IMPORT_CHUNK_SIZE      = 25;

/*
=======================================================================
 * 1. Register the one-off "we switched systems" email as an editable event.
 *    No automatic trigger is wired anywhere - only the importer sends it.
 * ====================================================================
 */
add_filter(
	'mankai_portal_email_events_definitions',
	function ( $defs ) {
		if ( ! is_array( $defs ) ) {
			return $defs;
		}
		$defs[ MANKAI_IMPORT_MIGRATION_EVENT ] = array(
			'label'              => __( 'Client Import: “We Switched Systems” Notice', 'mankai-crm' ),
			'subject_default'    => __( 'We’ve moved to a new system - set your password', 'mankai-crm' ),
			'greeting_default'   => __( 'Hi {{client_name}},', 'mankai-crm' ),
			'body_default'       => __( 'We recently moved to a new system to manage your account, and your details have been transferred to <strong>{{site_name}}</strong>. Your account is ready - set a password below to log in. Nothing else changes on your end.', 'mankai-crm' ),
			'data_rows_default'  => '',
			'next_steps_default' => '',
			'cta_label_default'  => __( 'Set your password', 'mankai-crm' ),
			'cta_url_default'    => '{{set_password_url}}',
			'closing_default'    => __( 'If you have any questions, just reply to this email and we’ll help. - {{site_name}}', 'mankai-crm' ),
			'merge_tags'         => array( 'site_name', 'site_url', 'client_name', 'user_email', 'user_login', 'set_password_url', 'reset_url', 'login_url', 'support_email' ),
		);
		return $defs;
	}
);

/**
 * Built-in copy for the migration email, used as a fallback when the event
 * config has not been customized (or the event registry is unavailable).
 *
 * @return array<string,mixed>
 */
function mankai_import_migration_email_default_cfg() {
	return array(
		'enabled'      => 1,
		'subject'      => __( 'We’ve moved to a new system - set your password', 'mankai-crm' ),
		'greeting'     => __( 'Hi {{client_name}},', 'mankai-crm' ),
		'body_text'    => __( 'We recently moved to a new system to manage your account, and your details have been transferred to <strong>{{site_name}}</strong>. Your account is ready - set a password below to log in. Nothing else changes on your end.', 'mankai-crm' ),
		'data_rows'    => '',
		'next_steps'   => '',
		'cta_label'    => __( 'Set your password', 'mankai-crm' ),
		'cta_url'      => '{{set_password_url}}',
		'closing_text' => __( 'If you have any questions, just reply to this email and we’ll help. - {{site_name}}', 'mankai-crm' ),
		'content_type' => 'text/html',
	);
}

/**
 * Send the one-off migration / "we switched systems" email to a user, with a
 * freshly minted set-password link. Reuses the branded email wrapper and the
 * editable template, but passes its own merge data so the password link is
 * guaranteed to render.
 *
 * @param int $user_id WP user ID.
 * @return bool True if mail handed off to wp_mail.
 */
function mankai_import_send_migration_email( $user_id ) {
	$user = get_user_by( 'id', (int) $user_id );
	if ( ! $user || ! is_email( $user->user_email ) ) {
		return false;
	}

	// Fresh set-password link (reset key doubles as a first-time password set).
	$set_url = wp_lostpassword_url();
	if ( function_exists( 'get_password_reset_key' ) ) {
		$key = get_password_reset_key( $user );
		if ( ! is_wp_error( $key ) && function_exists( 'mankai_portal_wp_email_events_get_password_reset_url' ) ) {
			$set_url = mankai_portal_wp_email_events_get_password_reset_url( $key, $user->user_login );
		}
	}

	// Branding + editable template (fall back to built-in copy for blanks).
	$global = array();
	$cfg    = array();
	if ( function_exists( 'mankai_portal_email_events_get_config' ) ) {
		$config = mankai_portal_email_events_get_config();
		$global = isset( $config['global'] ) && is_array( $config['global'] ) ? $config['global'] : array();
	}
	if ( function_exists( 'mankai_portal_email_events_get_event_config' ) ) {
		$stored = mankai_portal_email_events_get_event_config( MANKAI_IMPORT_MIGRATION_EVENT );
		if ( is_array( $stored ) ) {
			$cfg = array_filter(
				$stored,
				static function ( $v ) {
					return '' !== $v && null !== $v;
				}
			);
		}
	}
	$cfg = array_merge( mankai_import_migration_email_default_cfg(), $cfg );

	$first   = get_user_meta( $user_id, 'first_name', true );
	$name    = $first ?: ( $user->display_name ?: $user->user_email );
	$support = '';
	if ( ! empty( $global['support_email'] ) ) {
		$support = sanitize_email( (string) $global['support_email'] );
	}
	if ( ! $support ) {
		$support = (string) get_option( 'admin_email' );
	}

	$merge = array(
		'site_name'        => function_exists( 'mankai_portal_email_events_studio_site_name' ) ? mankai_portal_email_events_studio_site_name() : get_bloginfo( 'name' ),
		'site_url'         => home_url( '/' ),
		'client_name'      => $name,
		'user_email'       => $user->user_email,
		'user_login'       => $user->user_login,
		'set_password_url' => $set_url,
		'reset_url'        => $set_url,
		'login_url'        => wp_login_url(),
		'support_email'    => $support,
	);

	$subject = $cfg['subject'];
	$body    = '';
	if ( function_exists( 'mankai_portal_email_events_replace_merge_tags' ) ) {
		$subject = mankai_portal_email_events_replace_merge_tags( $cfg['subject'], $merge );
	}
	if ( function_exists( 'mankai_portal_email_build_html' ) ) {
		$body = mankai_portal_email_build_html( $cfg, $global, $merge );
	}
	if ( '' === trim( (string) $body ) ) {
		// Minimal safe fallback if the branded wrapper is unavailable.
		$body = '<p>' . esc_html( $name ) . ',</p><p>' . esc_html__( 'Your account has been moved to our new system. Set your password using the link below.', 'mankai-crm' ) . '</p><p><a href="' . esc_url( $set_url ) . '">' . esc_html__( 'Set your password', 'mankai-crm' ) . '</a></p>';
	}

	$headers = array( 'Content-Type: text/html; charset=UTF-8' );
	if ( function_exists( 'mankai_portal_email_events_resolve_sender' ) ) {
		$sender = mankai_portal_email_events_resolve_sender( $cfg, $global );
		if ( ! empty( $sender['from_email'] ) && is_email( $sender['from_email'] ) ) {
			$from_name = trim( str_replace( array( "\r", "\n" ), '', (string) ( $sender['from_name'] ?? '' ) ) );
			$headers[] = 'From: ' . $from_name . ' <' . sanitize_email( $sender['from_email'] ) . '>';
		}
		if ( ! empty( $sender['reply_to'] ) && is_email( $sender['reply_to'] ) ) {
			$headers[] = 'Reply-To: ' . sanitize_email( $sender['reply_to'] );
		}
	}
	if ( function_exists( 'mankai_portal_wp_email_events_log_header' ) ) {
		// Sent by wp_mail(), not mankai_mail(): this header puts it in the delivery log (subject and masked recipient only).
		$headers[] = mankai_portal_wp_email_events_log_header( 'client_migration_notice' );
	}

	return (bool) wp_mail( $user->user_email, $subject, $body, $headers );
}

/*
=======================================================================
 * 2. CSV helpers
 * ====================================================================
 */

/**
 * Parse CSV text into rows. Strips a UTF-8 BOM.
 *
 * Audit A6-11: this used to explode() the text on newlines and hand one line
 * at a time to str_getcsv(). RFC 4180 lets a quoted field contain literal
 * newlines - a multi-line note or address exported from another CRM is the
 * normal case - so splitting first tore one logical row in two before the
 * parser ever saw it. The quoted field was truncated and every following
 * "row" was parsed with shifted columns. Nothing threw: it silently imported
 * wrong data, and this importer creates real WordPress user accounts.
 *
 * fgetcsv() over a stream is the fix, not more regex: it carries quote state
 * across line boundaries, so embedded newlines, commas and doubled quotes
 * ("") inside a quoted field all survive intact.
 *
 * fgetcsv() already handles LF and CRLF terminators. Classic Mac CR-only text
 * is normalised first because fgetcsv() does not split on a bare CR; that is
 * only done when the text contains no LF at all, so a CRLF file's quoted
 * fields can never lose a newline they legitimately own.
 *
 * @param string $text Raw CSV text.
 * @return array<int,array<int,string>>
 */
function mankai_import_parse_csv_text( $text ) {
	$text = (string) $text;
	// Strip UTF-8 BOM.
	if ( 0 === strpos( $text, "\xEF\xBB\xBF" ) ) {
		$text = substr( $text, 3 );
	}
	if ( '' === $text ) {
		return array();
	}
	if ( false === strpos( $text, "\n" ) ) {
		$text = str_replace( "\r", "\n", $text );
	}

	$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- in-memory stream so fgetcsv() can read the pasted text; no file is touched.
	if ( false === $handle ) {
		return array();
	}
	fwrite( $handle, $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- writes to the in-memory stream.
	rewind( $handle );

	$rows = array();
	// The escape character is passed explicitly to keep the historical
	// str_getcsv() semantics and to avoid PHP 8.4's deprecation of the
	// implicit default.
	while ( false !== ( $row = fgetcsv( $handle, 0, ',', '"', '\\' ) ) ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		// A blank line comes back as array( null ); a whitespace-only line as
		// a single blank cell. Both were skipped before and still are. A row
		// of several empty columns ( ",,," ) is real data and is kept.
		if ( 1 === count( $row ) && '' === trim( (string) ( $row[0] ?? '' ) ) ) {
			continue;
		}
		$rows[] = array_map( 'strval', $row );
	}
	fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the in-memory stream.

	return $rows;
}

/**
 * Transient key for a per-user import upload token.
 *
 * @param string $token Upload token that identifies the stashed CSV.
 * @return string Transient key for this user and token.
 */
function mankai_import_transient_key( $token ) {
	return 'mankai_import_csv_' . get_current_user_id() . '_' . preg_replace( '/[^a-z0-9]/i', '', (string) $token );
}

/*
=======================================================================
 * 3. Preview (parse headers + sample, stash CSV under a token)
 * ====================================================================
 */
add_action( 'wp_ajax_mankai_import_clients_preview', 'mankai_import_ajax_preview' );
/**
 * Parses an uploaded CSV, stores it under a token, and returns headers plus a sample (the AJAX handler).
 *
 * @return void
 */
function mankai_import_ajax_preview() {
	check_ajax_referer( 'mankai_import_clients', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to import.', 'mankai-crm' ) ), 403 );
	}

	$text = isset( $_POST['csv_text'] ) ? (string) wp_unslash( $_POST['csv_text'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- CSV text: parsed into cells, and every cell is sanitised where the import uses it.
	$out  = mankai_import_preview( $text );
	if ( is_wp_error( $out ) ) {
		wp_send_json_error( array( 'message' => $out->get_error_message() ) );
	}
	wp_send_json_success( $out );
}

/**
 * Parses a CSV the person chose, keeps it under a token for the run, and says what is in it. What the handler and
 * the browser-drawn page's `import.preview` both call (the caller checked the permission).
 *
 * @param string $text The CSV text, unslashed.
 * @return array<string,mixed>|WP_Error token, headers, sample, total, guess; or why not.
 */
function mankai_import_preview( $text ) {
	$text = (string) $text;
	if ( '' === trim( $text ) ) {
		return new WP_Error( 'empty', __( 'No CSV content was received. Choose a .csv file and try again.', 'mankai-crm' ) );
	}

	$rows = mankai_import_parse_csv_text( $text );
	if ( count( $rows ) < 2 ) {
		return new WP_Error( 'short', __( 'That file needs a header row and at least one data row.', 'mankai-crm' ) );
	}

	$headers = array_map( 'strval', $rows[0] );
	$data    = array_slice( $rows, 1 );
	$token   = wp_generate_password( 16, false );
	set_transient( mankai_import_transient_key( $token ), $text, HOUR_IN_SECONDS );

	return array(
		'token'   => $token,
		'headers' => $headers,
		'sample'  => array_slice( $data, 0, 5 ),
		'total'   => count( $data ),
		'guess'   => mankai_import_guess_mapping( $headers ),
	);
}

/**
 * Best-guess field mapping from header labels.
 *
 * @param string[] $headers CSV column header labels.
 * @return array<int,string> index => field
 */
function mankai_import_guess_mapping( $headers ) {
	$map = array();
	foreach ( $headers as $i => $h ) {
		$k     = strtolower( trim( (string) $h ) );
		$field = '';
		if ( false !== strpos( $k, 'email' ) || false !== strpos( $k, 'e-mail' ) ) {
			$field = 'email';
		} elseif ( false !== strpos( $k, 'first' ) ) {
			$field = 'first_name';
		} elseif ( false !== strpos( $k, 'last' ) || false !== strpos( $k, 'surname' ) ) {
			$field = 'last_name';
		} elseif ( false !== strpos( $k, 'phone' ) || false !== strpos( $k, 'mobile' ) || false !== strpos( $k, 'cell' ) || false !== strpos( $k, 'tel' ) ) {
			$field = 'phone';
		} elseif ( 'name' === $k || false !== strpos( $k, 'full name' ) || 'client' === $k || 'client name' === $k ) {
			$field = 'full_name';
		}
		$map[ $i ] = $field;
	}
	return $map;
}

/*
=======================================================================
 * 4. Run a chunk
 * ====================================================================
 */
add_action( 'wp_ajax_mankai_import_clients_run', 'mankai_import_ajax_run' );
/**
 * Imports one chunk of the stashed CSV as client accounts (the AJAX handler).
 *
 * @return void
 */
function mankai_import_ajax_run() {
	check_ajax_referer( 'mankai_import_clients', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to import.', 'mankai-crm' ) ), 403 );
	}

	$token       = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
	$email_mode  = isset( $_POST['email_mode'] ) ? sanitize_key( wp_unslash( $_POST['email_mode'] ) ) : 'none';
	$offset      = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
	$mapping_raw = isset( $_POST['mapping'] ) ? (string) wp_unslash( $_POST['mapping'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON of column index => field; fields go through sanitize_key() and indices through (int) in mankai_import_run_chunk().
	$out         = mankai_import_run_chunk( $token, $mapping_raw, $email_mode, $offset );
	if ( is_wp_error( $out ) ) {
		wp_send_json_error( array( 'message' => $out->get_error_message() ) );
	}
	wp_send_json_success( $out );
}

/**
 * The columns the mapping gives each field: index by field name, null for a field with no column.
 *
 * @param array<int|string,mixed> $mapping Column index => field.
 * @return array<string,int|null>
 */
function mankai_import_mapped_columns( array $mapping ) {
	$col = array(
		'email'      => null,
		'first_name' => null,
		'last_name'  => null,
		'phone'      => null,
		'full_name'  => null,
	);
	foreach ( $mapping as $idx => $field ) {
		$field = sanitize_key( (string) $field );
		if ( array_key_exists( $field, $col ) && null === $col[ $field ] ) {
			$col[ $field ] = (int) $idx;
		}
	}
	return $col;
}

/**
 * One row of the file as a client account: skipped when it has no valid email or is already a client, else created
 * (with the phone, and the email the person chose).
 *
 * @param array<int,string>   $row        The row.
 * @param array<string,mixed> $col        mankai_import_mapped_columns().
 * @param string              $email_mode none, normal or migration.
 * @return string created, skipped_existing, skipped_invalid or failed.
 */
function mankai_import_row( array $row, array $col, $email_mode ) {
	$get = static function ( $key ) use ( $row, $col ) {
		$i = $col[ $key ];
		return null === $i || ! isset( $row[ $i ] ) ? '' : trim( (string) $row[ $i ] );
	};

	$email = sanitize_email( $get( 'email' ) );
	if ( ! is_email( $email ) ) {
		return 'skipped_invalid';
	}

	$first = $get( 'first_name' );
	$last  = $get( 'last_name' );
	if ( '' === $first && '' === $last && null !== $col['full_name'] ) {
		$parts = preg_split( '/\s+/', $get( 'full_name' ), 2 );
		$first = $parts[0] ?? '';
		$last  = $parts[1] ?? '';
	}
	$phone = $get( 'phone' );

	if ( email_exists( $email ) ) {
		return 'skipped_existing';
	}

	$uid = mankai_portal_create_new_client_user( $email, $first, $last, array( 'send_notification' => ( 'normal' === $email_mode ) ) );
	if ( is_wp_error( $uid ) ) {
		return 'exists' === $uid->get_error_code() ? 'skipped_existing' : 'failed';
	}
	if ( '' !== $phone ) {
		mankai_portal_set_user_phone( (int) $uid, sanitize_text_field( $phone ) );
	}
	if ( 'migration' === $email_mode ) {
		mankai_import_send_migration_email( (int) $uid );
	}
	return 'created';
}

/**
 * Imports one chunk of the stashed CSV as client accounts. What the handler and the browser-drawn page's
 * `import.run` both call (the caller checked the permission).
 *
 * @param string $token       The upload token `preview` gave.
 * @param string $mapping_raw JSON of column index => field.
 * @param string $email_mode  none, normal or migration (anything else is none).
 * @param int    $offset      Where this chunk starts.
 * @return array<string,mixed>|WP_Error The counts and where the next chunk starts; or why not.
 */
function mankai_import_run_chunk( $token, $mapping_raw, $email_mode, $offset ) {
	$token = sanitize_text_field( (string) $token );
	$text  = get_transient( mankai_import_transient_key( $token ) );
	if ( false === $text ) {
		return new WP_Error( 'expired', __( 'Your upload expired. Please re-upload the CSV.', 'mankai-crm' ) );
	}
	$email_mode = sanitize_key( (string) $email_mode );
	$email_mode = in_array( $email_mode, array( 'none', 'normal', 'migration' ), true ) ? $email_mode : 'none';
	$offset     = max( 0, (int) $offset );

	$mapping = json_decode( (string) $mapping_raw, true );
	if ( ! is_array( $mapping ) ) {
		return new WP_Error( 'mapping', __( 'Column mapping was missing or invalid.', 'mankai-crm' ) );
	}
	$col = mankai_import_mapped_columns( $mapping );
	if ( null === $col['email'] ) {
		return new WP_Error( 'email', __( 'You must map one column to Email.', 'mankai-crm' ) );
	}

	$data   = array_slice( mankai_import_parse_csv_text( $text ), 1 );
	$total  = count( $data );
	$chunk  = array_slice( $data, $offset, MANKAI_IMPORT_CHUNK_SIZE );
	$counts = array(
		'created'          => 0,
		'skipped_existing' => 0,
		'skipped_invalid'  => 0,
		'failed'           => 0,
	);
	foreach ( $chunk as $row ) {
		++$counts[ mankai_import_row( $row, $col, $email_mode ) ];
	}

	$next_offset = $offset + count( $chunk );
	$done        = ( $next_offset >= $total ) || empty( $chunk );
	if ( $done ) {
		delete_transient( mankai_import_transient_key( $token ) );
	}

	return $counts + array(
		'processed'   => count( $chunk ),
		'next_offset' => $next_offset,
		'total'       => $total,
		'done'        => $done,
	);
}

/*
=======================================================================
 * 5. Import tab UI (rendered by System Settings, and drawn by the browser as nodes)
 * ====================================================================
 */
/**
 * The words of the Import page, and the fields a column can be imported as: what the page's script (the PHP page's
 * assets/js/clients-import.js, the browser-drawn page's screens/settings/import.js) reads.
 *
 * @return array<string,mixed> i18n and fields.
 */
function mankai_import_words() {
	return array(
		'i18n'   => array(
			'noFile'          => __( 'Choose a .csv file first.', 'mankai-crm' ),
			'reading'         => __( 'Reading the file…', 'mankai-crm' ),
			'dropTitle'       => __( 'Choose a CSV file', 'mankai-crm' ),
			'dropHint'        => __( 'Drag it here, or click to browse', 'mankai-crm' ),
			'dropTypes'       => __( 'CSV files only', 'mankai-crm' ),
			'changeFile'      => __( 'Choose another file', 'mankai-crm' ),
			'needEmail'       => __( 'Match one column to Email before you import.', 'mankai-crm' ),
			'importing'       => __( 'Importing…', 'mankai-crm' ),
			'doneMsg'         => __( 'Import complete.', 'mankai-crm' ),
			'confirm'         => __( 'Import these clients now? This creates their accounts.', 'mankai-crm' ),
			'confirmTitle'    => __( 'Import clients', 'mankai-crm' ),
			'confirmOk'       => __( 'Import', 'mankai-crm' ),
			'error'           => __( 'Something went wrong. Try again.', 'mankai-crm' ),
			'uploadFailed'    => __( 'The file couldn’t be read. Try again.', 'mankai-crm' ),
			'midway'          => __( 'The import stopped partway. Some clients may already be added.', 'mankai-crm' ),
			/* translators: %d: column number in the file. */
			'column'          => __( 'Column %d', 'mankai-crm' ),
			/* translators: %s: column name from the file. */
			'importAs'        => __( 'Import %s as', 'mankai-crm' ),
			'oneRow'          => __( '1 row found.', 'mankai-crm' ),
			/* translators: %d: number of rows in the file. */
			'rows'            => __( '%d rows found.', 'mankai-crm' ),
			/* translators: %d: number of clients. */
			'created'         => __( 'New clients: %d', 'mankai-crm' ),
			/* translators: %d: number of rows. */
			'skippedExisting' => __( 'Already clients, skipped: %d', 'mankai-crm' ),
			/* translators: %d: number of rows. */
			'skippedInvalid'  => __( 'No valid email, skipped: %d', 'mankai-crm' ),
			/* translators: %d: number of rows. */
			'failed'          => __( 'Couldn’t be added: %d', 'mankai-crm' ),
		),
		'fields' => array(
			''           => __( 'Don’t import', 'mankai-crm' ),
			'email'      => __( 'Email (required)', 'mankai-crm' ),
			'first_name' => __( 'First name', 'mankai-crm' ),
			'last_name'  => __( 'Last name', 'mankai-crm' ),
			'full_name'  => __( 'Full name (split in two)', 'mankai-crm' ),
			'phone'      => __( 'Phone', 'mankai-crm' ),
		),
	);
}

/**
 * Renders the client import tab for System Settings.
 *
 * @return void
 */
function mankai_import_render_clients_tab() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	mankai_settings_print( mankai_import_clients_nodes() );

	mankai_portal_print_script_file(
		'mankai-clients-import',
		'assets/js/clients-import.js',
		array(
			'cpClientsImport' => array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'mankai_import_clients' ),
				'chunk'   => MANKAI_IMPORT_CHUNK_SIZE,
			) + mankai_import_words(),
		)
	);
}

/**
 * The Import page's steps, as nodes: choosing the file, then matching the columns and importing.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_import_clients_nodes() {
	return array(
		mankai_settings_n_el(
			'div',
			array(
				'class' => 'cps-import',
				'id'    => 'cp-import-app',
			),
			array( mankai_import_upload_node(), mankai_import_map_node() )
		),
	);
}

/**
 * Import step 1: choose the CSV file.
 *
 * @return array<string,mixed> The card.
 */
function mankai_import_upload_node() {
	return mankai_settings_n_card(
		'cps-sec-import-upload',
		__( 'Bring in your clients', 'mankai-crm' ),
		array(
			'desc'  => __( 'Import a client list from another system as a CSV file. The first row should name the columns. Email is the only one you need.', 'mankai-crm' ),
			'icon'  => 'upload',
			'tone'  => 'slate',
			'class' => 'cps-import__step',
		),
		array(
			mankai_import_picker_node(),
		)
	);
}

/**
 * Import step 2: match the columns, choose the email, import.
 *
 * @return array<string,mixed> The card.
 */
function mankai_import_map_node() {
	return mankai_settings_n_card(
		'cps-sec-import-map',
		__( 'Match and import', 'mankai-crm' ),
		array(
			'icon'   => 'list',
			'tone'   => 'slate',
			'class'  => 'cps-import__step',
			'hidden' => true,
		),
		array(
			...mankai_import_map_table_nodes(),
			mankai_settings_n_row(
				array(
					'label' => __( 'Email to new clients', 'mankai-crm' ),
					'hint'  => __( 'What, if anything, clients get when their account is created.', 'mankai-crm' ),
					'stack' => true,
				),
				array(
					mankai_settings_n_options(
						'cpimp_email_mode',
						'none',
						array(
							'none'      => array(
								'title' => __( 'Nothing', 'mankai-crm' ),
								'desc'  => __( 'Accounts are created quietly. Best for a move from another system.', 'mankai-crm' ),
							),
							'migration' => array(
								'title' => __( 'A “we’ve moved” note', 'mankai-crm' ),
								'desc'  => __( 'A one-time note that their account is here now, with a link to set a password.', 'mankai-crm' ),
							),
							'normal'    => array(
								'title' => __( 'The usual welcome email', 'mankai-crm' ),
								'desc'  => __( 'The standard “your account is ready, set a password” email.', 'mankai-crm' ),
							),
						),
						array(
							'id'      => 'cpimp-mode',
							'label'   => __( 'Email to new clients', 'mankai-crm' ),
							'columns' => 3,
						)
					),
				)
			),
			...mankai_import_actions_nodes(),
		)
	);
}
