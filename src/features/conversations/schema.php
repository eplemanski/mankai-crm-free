<?php
/**
 * Conversation tables.
 *
 * Seven tables implementing `DATA_MODEL.md` §3–9. Conversations are the
 * communication source of truth (S5) — custom tables, not CPTs or postmeta.
 *
 * Two design points worth stating because they are easy to "fix" wrongly:
 *
 * 1. **No unique index on any email column.** `participants.email_hash` and
 *    `email_claims.email_hash` are indexed non-uniquely on purpose. Emails are
 *    shared between spouses, change hands, and exist on duplicate leads; a unique
 *    constraint would turn a legitimate duplicate into a fatal error and would
 *    push the code toward silently merging strangers (Correction 1).
 * 2. **`conversations.visitor_uuid` is `NULL`-able under a UNIQUE key.** MySQL
 *    permits many NULLs in a unique index, which is what lets every promoted
 *    conversation coexist. A promoted conversation must have its `visitor_uuid`
 *    set to `NULL`, not `''`, or the second promotion collides.
 *
 * "One conversation per contact" is enforced in application code, not by a unique
 * key — a duplicate has to be a reportable anomaly, never a fatal insert.
 *
 * Installer copies `src/core/jobs.php`: version option PLUS a physical
 * `SHOW TABLES LIKE` check so clones and partial restores self-heal (DATA-003).
 * All timestamps are UTC via `gmdate()` — never `current_time()`.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/schema-tables.php';

if ( ! defined( 'MANKAI_CONV_DB_VERSION' ) ) {
	// 9: conversations.ended_at; snooze retired; archive reserved for guest chats.
	define( 'MANKAI_CONV_DB_VERSION', '9' );
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- queries
// interpolate only table names built from $wpdb->prefix; values use prepare().

/**
 * Table-name helpers.
 *
 * @return string
 */
function mankai_conv_table() {
	global $wpdb;
	return $wpdb->prefix . 'mankai_conversations';
}

/**
 * @return string
 */
function mankai_conv_messages_table() {
	global $wpdb;
	return $wpdb->prefix . 'mankai_conversation_messages';
}

/**
 * @return string
 */
function mankai_conv_participants_table() {
	global $wpdb;
	return $wpdb->prefix . 'mankai_conversation_participants';
}

/**
 * @return string
 */
function mankai_conv_claims_table() {
	global $wpdb;
	return $wpdb->prefix . 'mankai_conversation_email_claims';
}

/**
 * @return string
 */
function mankai_conv_events_table() {
	global $wpdb;
	return $wpdb->prefix . 'mankai_conversation_events';
}

/**
 * @return string
 */
function mankai_conv_tokens_table() {
	global $wpdb;
	return $wpdb->prefix . 'mankai_conversation_tokens';
}

/**
 * @return string
 */
function mankai_conv_cards_table() {
	global $wpdb;
	return $wpdb->prefix . 'mankai_conversation_action_cards';
}

/**
 * Every conversation table, in dependency order.
 *
 * @return string[]
 */
function mankai_conv_all_tables() {
	return array(
		mankai_conv_table(),
		mankai_conv_messages_table(),
		mankai_conv_participants_table(),
		mankai_conv_claims_table(),
		mankai_conv_events_table(),
		mankai_conv_tokens_table(),
		mankai_conv_cards_table(),
	);
}

/**
 * Create/upgrade every conversation table.
 *
 * Idempotent: with the version option set and all conversation tables physically
 * present, this returns immediately without touching the schema.
 *
 * @return bool True when every conversation table exists after the call.
 */
function mankai_conv_schema_install() {
	global $wpdb;

	if ( get_option( 'mankai_conversations_db_version' ) === MANKAI_CONV_DB_VERSION && mankai_conv_tables_exist() ) {
		return true;
	}

	$charset_collate = $wpdb->get_charset_collate();

	$sql_conversations = mankai_conv_schema_sql_conversations( $charset_collate );
	$sql_messages      = mankai_conv_schema_sql_messages( $charset_collate );
	$sql_participants  = mankai_conv_schema_sql_participants( $charset_collate );
	$sql_claims        = mankai_conv_schema_sql_claims( $charset_collate );
	$sql_events        = mankai_conv_schema_sql_events( $charset_collate );
	$sql_tokens        = mankai_conv_schema_sql_tokens( $charset_collate );
	$sql_cards         = mankai_conv_schema_sql_cards( $charset_collate );

	if ( ! function_exists( 'dbDelta' ) ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	}

	dbDelta( $sql_conversations );
	dbDelta( $sql_messages );
	dbDelta( $sql_participants );
	dbDelta( $sql_claims );
	dbDelta( $sql_events );
	dbDelta( $sql_tokens );
	dbDelta( $sql_cards );

	$exists = mankai_conv_tables_exist();
	if ( $exists ) {
		if ( function_exists( 'mankai_conv_schema_migrate_identity_states' ) ) {
			mankai_conv_schema_migrate_identity_states();
		}
		if ( function_exists( 'mankai_conv_schema_migrate_lifecycle' ) ) {
			mankai_conv_schema_migrate_lifecycle();
		}
		update_option( 'mankai_conversations_db_version', MANKAI_CONV_DB_VERSION, false );
	}
	return $exists;
}

/**
 * Bring existing rows onto the close/archive lifecycle (DB version 9).
 *
 * Snooze is gone, so snoozed threads become open again. Archive now means
 * "ended guest chat" and close means "ended identified thread", so legacy rows
 * sitting on the wrong side are moved across. Merge tombstones also carry
 * status 'archived' and are left exactly as they are. ended_at is backfilled
 * from updated_at for rows that had already ended.
 *
 * Idempotent: each statement only matches rows still in the old shape.
 *
 * @return int Rows touched.
 */
function mankai_conv_schema_migrate_lifecycle() {
	global $wpdb;

	if ( ! function_exists( 'mankai_conv_tables_exist' ) || ! mankai_conv_tables_exist() ) {
		return 0;
	}

	$table   = mankai_conv_table();
	$touched = 0;

	$touched += (int) $wpdb->query( "UPDATE {$table} SET status = 'open', snooze_until = NULL WHERE status = 'snoozed'" );
	$touched += (int) $wpdb->query( "UPDATE {$table} SET status = 'archived' WHERE status = 'closed' AND identity_state = 'anonymous' AND merged_into_conversation_id = 0" );
	$touched += (int) $wpdb->query( "UPDATE {$table} SET status = 'closed' WHERE status = 'archived' AND identity_state <> 'anonymous' AND merged_into_conversation_id = 0" );
	$touched += (int) $wpdb->query( "UPDATE {$table} SET ended_at = updated_at WHERE status IN ('closed','archived') AND ended_at IS NULL" );

	return $touched;
}

/**
 * Retire undeclared `identified` in favour of `verified` (CONTRACTS.md §1.2).
 *
 * @return int Rows updated, or 0.
 */
function mankai_conv_schema_migrate_identity_states() {
	global $wpdb;

	if ( ! function_exists( 'mankai_conv_tables_exist' ) || ! mankai_conv_tables_exist() ) {
		return 0;
	}

	$table = mankai_conv_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$updated = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$table} SET identity_state = %s WHERE identity_state = %s",
			'verified',
			'identified'
		)
	);

	return false === $updated ? 0 : (int) $updated;
}

/**
 * Physical existence check for every conversation table.
 *
 * A yes is remembered for the rest of the request (the portal and staff pages ask seven times, one SHOW TABLES per
 * table each time); a no is asked again every time, so a table created a moment ago is seen at once. Nothing but a
 * DROP removes a table, so code that drops one passes $recheck to forget the yes.
 *
 * @param bool $recheck True to forget the remembered yes and ask the database again.
 * @return bool
 */
function mankai_conv_tables_exist( $recheck = false ) {
	global $wpdb;
	static $known = array();

	$key = (string) $wpdb->prefix;
	if ( $recheck ) {
		unset( $known[ $key ] );
	}
	if ( ! empty( $known[ $key ] ) ) {
		return true;
	}

	foreach ( mankai_conv_all_tables() as $table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return false;
		}
	}
	$known[ $key ] = true;
	return true;
}

/**
 * Cheap once-per-request self-heal guard.
 *
 * @return bool Tables usable.
 */
function mankai_conv_schema_ready() {
	static $ready = null;
	if ( null !== $ready ) {
		return $ready;
	}
	$ready = mankai_conv_tables_exist()
		&& get_option( 'mankai_conversations_db_version' ) === MANKAI_CONV_DB_VERSION;
	if ( ! $ready ) {
		$ready = mankai_conv_schema_install();
	}
	return $ready;
}
