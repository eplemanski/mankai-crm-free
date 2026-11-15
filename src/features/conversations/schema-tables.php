<?php
/**
 * CREATE TABLE statements for the seven conversation tables.
 *
 * `mankai_conv_schema_install()` (schema.php) passes each statement to dbDelta() in
 * dependency order. The design notes in schema.php (no unique index on any
 * email column, `visitor_uuid` NULL-able under a UNIQUE key) apply to every
 * statement here. Keep every index name backticked: `purge` is a reserved word
 * in MySQL 8.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- statements
// interpolate only table names built from $wpdb->prefix; there are no values.

/**
 * Returns the CREATE TABLE statement for the conversations table.
 *
 * @param string $charset_collate Charset and collation clause.
 * @return string
 */
function mankai_conv_schema_sql_conversations( $charset_collate ) {
	$conversations = mankai_conv_table();

	// `visitor` is UNIQUE over a NULL-able column so many promoted conversations
	// can coexist; `contact_activity` is deliberately NON-unique.
	$sql_conversations = "CREATE TABLE {$conversations} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		contact_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		visitor_uuid CHAR(36) DEFAULT NULL,
		identity_state VARCHAR(20) NOT NULL DEFAULT 'anonymous',
		status VARCHAR(16) NOT NULL DEFAULT 'open',
		snooze_until DATETIME DEFAULT NULL,
		handling VARCHAR(28) NOT NULL DEFAULT 'human',
		lead_fields LONGTEXT DEFAULT NULL,
		subject VARCHAR(255) NOT NULL DEFAULT '',
		last_seq BIGINT UNSIGNED NOT NULL DEFAULT 0,
		cards_version INT UNSIGNED NOT NULL DEFAULT 0,
		last_message_at DATETIME DEFAULT NULL,
		last_client_at DATETIME DEFAULT NULL,
		last_staff_at DATETIME DEFAULT NULL,
		origin VARCHAR(24) NOT NULL DEFAULT 'widget',
		secret_version INT UNSIGNED NOT NULL DEFAULT 1,
		merged_into_conversation_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		composing_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
		composing_at DATETIME DEFAULT NULL,
		purge_after DATETIME DEFAULT NULL,
		csat_score TINYINT UNSIGNED DEFAULT NULL,
		csat_comment VARCHAR(500) DEFAULT NULL,
		csat_at DATETIME DEFAULT NULL,
		ended_at DATETIME DEFAULT NULL,
		created_at DATETIME NOT NULL,
		updated_at DATETIME NOT NULL,
		deleted_at DATETIME DEFAULT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY `visitor` (visitor_uuid),
		KEY `contact_activity` (contact_id, last_message_at),
		KEY `status_activity` (status, last_message_at),
		KEY `identity` (identity_state, last_message_at),
		KEY `snooze` (status, snooze_until),
		KEY `purge` (purge_after),
		KEY `merged` (merged_into_conversation_id),
		KEY `list_activity` (merged_into_conversation_id, deleted_at, last_message_at, id)
	) {$charset_collate};";

	return $sql_conversations;
}

/**
 * Returns the CREATE TABLE statement for the messages table.
 *
 * @param string $charset_collate Charset and collation clause.
 * @return string
 */
function mankai_conv_schema_sql_messages( $charset_collate ) {
	$messages = mankai_conv_messages_table();

	// `conv_uuid` is UNIQUE with DEFAULT '' — which means only ONE row per
	// conversation may carry an empty uuid. System/event/nudge rows therefore get
	// a server-generated uuid; see mankai_conv_post_message().
	$sql_messages = "CREATE TABLE {$messages} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		conversation_id BIGINT UNSIGNED NOT NULL,
		seq BIGINT UNSIGNED NOT NULL,
		kind VARCHAR(16) NOT NULL DEFAULT 'message',
		author_type VARCHAR(16) NOT NULL DEFAULT 'client',
		author_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		author_participant_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		author_label VARCHAR(64) NOT NULL DEFAULT '',
		body_text LONGTEXT,
		body_html LONGTEXT,
		event_type VARCHAR(48) NOT NULL DEFAULT '',
		event_ref_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		action_card_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		client_msg_uuid CHAR(36) NOT NULL DEFAULT '',
		attachment_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
		ctx_surface VARCHAR(32) NOT NULL DEFAULT '',
		ctx_object_type VARCHAR(32) NOT NULL DEFAULT '',
		ctx_object_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		ctx_project_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		ctx_session_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		ctx_route VARCHAR(64) NOT NULL DEFAULT '',
		ctx_path VARCHAR(255) NOT NULL DEFAULT '',
		ctx_title VARCHAR(255) NOT NULL DEFAULT '',
		ctx_referrer_host VARCHAR(191) NOT NULL DEFAULT '',
		ctx_entry VARCHAR(16) NOT NULL DEFAULT '',
		ctx_auth VARCHAR(16) NOT NULL DEFAULT '',
		ctx_visitor_uuid CHAR(36) NOT NULL DEFAULT '',
		ctx_extra LONGTEXT,
		origin_conversation_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		origin_seq BIGINT UNSIGNED NOT NULL DEFAULT 0,
		ip_hash CHAR(64) NOT NULL DEFAULT '',
		ua_hash CHAR(64) NOT NULL DEFAULT '',
		created_at DATETIME NOT NULL,
		edited_at DATETIME DEFAULT NULL,
		deleted_at DATETIME DEFAULT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY `conv_seq` (conversation_id, seq),
		UNIQUE KEY `conv_uuid` (conversation_id, client_msg_uuid),
		KEY `conv_id` (conversation_id, id),
		KEY `ctx_obj` (ctx_object_type, ctx_object_id),
		KEY `conv_obj` (conversation_id, ctx_object_type, ctx_object_id),
		KEY `conv_proj` (conversation_id, ctx_project_id),
		KEY `card` (action_card_id),
		KEY `created` (created_at),
		FULLTEXT KEY `body` (body_text)
	) {$charset_collate};";

	return $sql_messages;
}

/**
 * Returns the CREATE TABLE statement for the participants table.
 *
 * @param string $charset_collate Charset and collation clause.
 * @return string
 */
function mankai_conv_schema_sql_participants( $charset_collate ) {
	$participants = mankai_conv_participants_table();

	// `email_hash` here is part of a composite identity key, never unique alone.
	$sql_participants = "CREATE TABLE {$participants} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		conversation_id BIGINT UNSIGNED NOT NULL,
		party_type VARCHAR(8) NOT NULL,
		user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		contact_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		contact_email VARCHAR(191) NOT NULL DEFAULT '',
		email_hash CHAR(64) NOT NULL DEFAULT '',
		display_name VARCHAR(191) NOT NULL DEFAULT '',
		last_read_seq BIGINT UNSIGNED NOT NULL DEFAULT 0,
		last_read_at DATETIME DEFAULT NULL,
		last_seen_at DATETIME DEFAULT NULL,
		presence_state VARCHAR(16) NOT NULL DEFAULT '',
		timezone VARCHAR(64) NOT NULL DEFAULT '',
		notify_pref VARCHAR(12) NOT NULL DEFAULT 'all',
		muted_until DATETIME DEFAULT NULL,
		last_notified_at DATETIME DEFAULT NULL,
		last_notified_seq BIGINT UNSIGNED NOT NULL DEFAULT 0,
		notify_count_window TINYINT UNSIGNED NOT NULL DEFAULT 0,
		notify_window_start DATETIME DEFAULT NULL,
		delivery_state VARCHAR(16) NOT NULL DEFAULT 'ok',
		escalation_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
		last_escalated_at DATETIME DEFAULT NULL,
		created_at DATETIME NOT NULL,
		revoked_at DATETIME DEFAULT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY `conv_party` (conversation_id, party_type, email_hash, user_id),
		KEY `presence` (conversation_id, last_seen_at),
		KEY `user` (user_id, conversation_id),
		KEY `contact` (contact_id),
		KEY `escalation` (last_notified_at, escalation_count)
	) {$charset_collate};";

	return $sql_participants;
}

/**
 * Returns the CREATE TABLE statement for the email claims table.
 *
 * @param string $charset_collate Charset and collation clause.
 * @return string
 */
function mankai_conv_schema_sql_claims( $charset_collate ) {
	$claims = mankai_conv_claims_table();

	$sql_claims = "CREATE TABLE {$claims} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		conversation_id BIGINT UNSIGNED NOT NULL,
		email VARCHAR(191) NOT NULL,
		email_hash CHAR(64) NOT NULL,
		claimed_name VARCHAR(191) NOT NULL DEFAULT '',
		state VARCHAR(16) NOT NULL DEFAULT 'pending',
		match_kind VARCHAR(16) NOT NULL DEFAULT 'none',
		matched_contact_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		candidate_ids TEXT,
		token_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		resolved_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
		created_at DATETIME NOT NULL,
		verified_at DATETIME DEFAULT NULL,
		PRIMARY KEY  (id),
		KEY `conv` (conversation_id, state),
		KEY `email` (email_hash, state),
		KEY `state` (state, created_at)
	) {$charset_collate};";

	return $sql_claims;
}

/**
 * Returns the CREATE TABLE statement for the events table.
 *
 * @param string $charset_collate Charset and collation clause.
 * @return string
 */
function mankai_conv_schema_sql_events( $charset_collate ) {
	$events = mankai_conv_events_table();

	$sql_events = "CREATE TABLE {$events} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		conversation_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		event VARCHAR(48) NOT NULL,
		actor_type VARCHAR(16) NOT NULL DEFAULT 'system',
		actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		ip_hash CHAR(64) NOT NULL DEFAULT '',
		meta LONGTEXT,
		created_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		KEY `conv` (conversation_id, created_at),
		KEY `event` (event, created_at)
	) {$charset_collate};";

	return $sql_events;
}

/**
 * Returns the CREATE TABLE statement for the access tokens table.
 *
 * @param string $charset_collate Charset and collation clause.
 * @return string
 */
function mankai_conv_schema_sql_tokens( $charset_collate ) {
	// SEC-1: only `verifier_hash` is ever stored. `selector` is UNIQUE so validation
	// is a single indexed lookup, which is also what makes the constant-time
	// comparison meaningful — one row, one hash_equals(), no enumeration signal.
	$tokens     = mankai_conv_tokens_table();
	$sql_tokens = "CREATE TABLE {$tokens} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		conversation_id BIGINT UNSIGNED NOT NULL,
		participant_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		claim_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		purpose VARCHAR(16) NOT NULL DEFAULT 'access',
		selector CHAR(16) NOT NULL,
		verifier_hash CHAR(64) NOT NULL,
		bound_email_hash CHAR(64) NOT NULL DEFAULT '',
		secret_version INT UNSIGNED NOT NULL DEFAULT 1,
		expires_at DATETIME NOT NULL,
		last_used_at DATETIME DEFAULT NULL,
		use_count INT UNSIGNED NOT NULL DEFAULT 0,
		distinct_ip_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		revoked_at DATETIME DEFAULT NULL,
		superseded_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
		created_at DATETIME NOT NULL,
		created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY  (id),
		UNIQUE KEY `selector` (selector),
		KEY `conv` (conversation_id, revoked_at),
		KEY `expiry` (expires_at),
		KEY `claim` (claim_id)
	) {$charset_collate};";

	return $sql_tokens;
}

/**
 * Returns the CREATE TABLE statement for the action cards table.
 *
 * @param string $charset_collate Charset and collation clause.
 * @return string
 */
function mankai_conv_schema_sql_cards( $charset_collate ) {
	// No unique key on `dedup`: a completed card plus a new pending card for the
	// same object is legal. Open-card reuse is enforced in mankai_conv_card_create().
	$cards     = mankai_conv_cards_table();
	$sql_cards = "CREATE TABLE {$cards} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		conversation_id BIGINT UNSIGNED NOT NULL,
		message_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		contact_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		action_type VARCHAR(32) NOT NULL,
		object_type VARCHAR(32) NOT NULL DEFAULT '',
		object_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		project_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		session_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		title VARCHAR(255) NOT NULL DEFAULT '',
		body TEXT,
		cta_label VARCHAR(64) NOT NULL DEFAULT '',
		cta_url_builder VARCHAR(64) NOT NULL DEFAULT '',
		cta_url VARCHAR(512) NOT NULL DEFAULT '',
		auth_required VARCHAR(12) NOT NULL DEFAULT 'wp_login',
		state VARCHAR(16) NOT NULL DEFAULT 'pending',
		created_by_type VARCHAR(16) NOT NULL DEFAULT 'staff',
		created_by_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		notify TINYINT(1) NOT NULL DEFAULT 1,
		due_at DATETIME DEFAULT NULL,
		expires_at DATETIME DEFAULT NULL,
		created_at DATETIME NOT NULL,
		viewed_at DATETIME DEFAULT NULL,
		completed_at DATETIME DEFAULT NULL,
		cancelled_at DATETIME DEFAULT NULL,
		completion_source VARCHAR(48) NOT NULL DEFAULT '',
		nudge_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
		last_nudged_at DATETIME DEFAULT NULL,
		last_reconciled_at DATETIME DEFAULT NULL,
		meta LONGTEXT,
		PRIMARY KEY  (id),
		KEY `conv_state` (conversation_id, state),
		KEY `obj_state` (object_type, object_id, state),
		KEY `dedup` (conversation_id, action_type, object_type, object_id),
		KEY `due` (state, due_at),
		KEY `type_state` (action_type, state),
		KEY `project` (project_id),
		KEY `reconcile` (state, last_reconciled_at)
	) {$charset_collate};";

	return $sql_cards;
}
