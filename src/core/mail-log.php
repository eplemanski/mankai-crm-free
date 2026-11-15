<?php
/**
 * The delivery log table (`mankai_mail_log`): one row per email the site sends.
 *
 * Rows are written by the observer (src/core/mail-observer.php), which watches
 * every wp_mail() call, whoever makes it. A row keeps who it went to (hashed and
 * masked), the subject, what kind of email it was and what caused it, the From
 * PHPMailer really used, how it went out and the result. Never the body: it can
 * hold sign-in and reset links.
 *
 * Rows older than MANKAI_MAIL_LOG_RETENTION_DAYS are removed once a day.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_MAIL_LOG_RETENTION_DAYS' ) ) {
	define( 'MANKAI_MAIL_LOG_RETENTION_DAYS', 90 );
}

/**
 * Fully-qualified delivery log table name.
 *
 * @return string
 */
function mankai_mail_log_table() {
	global $wpdb;
	return $wpdb->prefix . 'mankai_mail_log';
}

/**
 * Create/upgrade the delivery log. Verifies PHYSICAL existence, not just the
 * version option, so clones and partial restores self-heal (DATA-003).
 *
 * Version 2 added the kind's caller, what triggered the send, the real From and
 * a readable transport, and widened `transport` past 'smtp'/'wp_mail'.
 *
 * @return bool True when the table exists after the call.
 */
function mankai_mail_log_install() {
	global $wpdb;

	$table  = mankai_mail_log_table();
	$ok_key = 'mankai_schema_ok_' . md5( $table . '|' . MANKAI_MAIL_DB_VERSION );
	if ( get_transient( $ok_key ) ) {
		return true;
	}

	if ( get_option( 'mankai_mail_log_db_version' ) === MANKAI_MAIL_DB_VERSION
		&& $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		set_transient( $ok_key, 1, 12 * HOUR_IN_SECONDS );
		return true;
	}

	$charset_collate = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE {$table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		to_hash CHAR(64) NOT NULL,
		to_display VARCHAR(191) NOT NULL DEFAULT '',
		recipients SMALLINT UNSIGNED NOT NULL DEFAULT 1,
		subject VARCHAR(255) NOT NULL DEFAULT '',
		event_key VARCHAR(64) NOT NULL DEFAULT '',
		caller VARCHAR(191) NOT NULL DEFAULT '',
		trigger_type VARCHAR(12) NOT NULL DEFAULT '',
		user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		context_type VARCHAR(32) NOT NULL DEFAULT '',
		context_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		conversation_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		status VARCHAR(12) NOT NULL DEFAULT 'sent',
		transport VARCHAR(20) NOT NULL DEFAULT 'wp_mail',
		transport_detail VARCHAR(191) NOT NULL DEFAULT '',
		from_address VARCHAR(191) NOT NULL DEFAULT '',
		error TEXT,
		attempts TINYINT UNSIGNED NOT NULL DEFAULT 1,
		created_at DATETIME NOT NULL,
		sent_at DATETIME DEFAULT NULL,
		PRIMARY KEY  (id),
		KEY status_created (status, created_at),
		KEY conv (conversation_id),
		KEY event (event_key, created_at),
		KEY to_hash (to_hash, created_at),
		KEY created (created_at)
	) {$charset_collate};";

	if ( ! function_exists( 'dbDelta' ) ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	}
	dbDelta( $sql );

	$exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( $exists ) {
		update_option( 'mankai_mail_log_db_version', MANKAI_MAIL_DB_VERSION, false );
		set_transient( $ok_key, 1, 12 * HOUR_IN_SECONDS );
	}
	return $exists;
}

/**
 * Cheap once-per-request physical self-heal guard.
 *
 * @return bool Table usable.
 */
function mankai_mail_log_ready() {
	static $ready = null;
	if ( null !== $ready ) {
		return $ready;
	}
	global $wpdb;
	$table  = mankai_mail_log_table();
	$ok_key = 'mankai_schema_ok_' . md5( $table . '|' . MANKAI_MAIL_DB_VERSION );
	if ( get_transient( $ok_key ) ) {
		$ready = true;
		return $ready;
	}
	$ready = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( ! $ready || get_option( 'mankai_mail_log_db_version' ) !== MANKAI_MAIL_DB_VERSION ) {
		$ready = mankai_mail_log_install();
	} else {
		set_transient( $ok_key, 1, 12 * HOUR_IN_SECONDS );
	}
	return $ready;
}

/**
 * Masked recipient for the mail log.
 *
 * Audit A7-09: the log stored the full plaintext address in to_display right
 * beside the SHA-256 in to_hash, so the hashing bought nothing. A masked form is
 * kept so a person can still recognise the row; searching by a full address
 * matches to_hash instead.
 *
 * @param string $to Recipient address.
 * @return string e.g. "j***@example.com", or '' when there is no address.
 */
function mankai_mail_to_mask( $to ) {
	$to = sanitize_email( strtolower( trim( (string) $to ) ) );
	if ( '' === $to || false === strpos( $to, '@' ) ) {
		return '';
	}
	list( $local, $domain ) = explode( '@', $to, 2 );
	$local                  = (string) $local;
	$head                   = ( '' !== $local ) ? substr( $local, 0, 1 ) : '';
	return substr( $head . '***@' . $domain, 0, 191 );
}

/**
 * Canonical recipient hash for the delivery log.
 *
 * @param string $to Recipient address.
 * @return string 64-char hex digest, or '' for an empty address.
 */
function mankai_mail_to_hash( $to ) {
	$to = strtolower( trim( (string) $to ) );
	if ( '' === $to ) {
		return '';
	}
	return hash( 'sha256', $to );
}

/**
 * Strip anything secret-shaped out of an error string before it is stored.
 *
 * PHPMailer happily puts the SMTP username, and occasionally the server's echo
 * of a credential, into exception text. `mankai_mail_log` is operator-readable, so
 * nothing sensitive may reach it.
 *
 * @param string $message Raw error text.
 * @return string Sanitised, truncated to 500 chars.
 */
function mankai_mail_sanitize_error( $message ) {
	$message = (string) $message;
	if ( '' === $message ) {
		return '';
	}

	$settings = function_exists( 'mankai_mail_get_settings' ) ? mankai_mail_get_settings() : array();
	foreach ( array( 'smtp_password', 'smtp_username' ) as $key ) {
		$secret = (string) ( $settings[ $key ] ?? '' );
		if ( '' !== $secret ) {
			$message = str_ireplace( $secret, '[redacted]', $message );
		}
	}

	// Full URLs can carry tokens; keep the host only.
	$message = (string) preg_replace( '#https?://\S+#i', '[url]', $message );
	// Long opaque strings are token-shaped.
	$message = (string) preg_replace( '/\b[A-Za-z0-9_\-]{40,}\b/', '[redacted]', $message );

	$message = trim( wp_strip_all_tags( $message ) );
	return function_exists( 'mb_substr' ) ? mb_substr( $message, 0, 500 ) : substr( $message, 0, 500 );
}

/**
 * Statuses a row can hold. `handed_off`: a mail plugin took the message and
 * never said whether it went (mankai_mail_observer_flush()).
 *
 * @return string[]
 */
function mankai_mail_log_statuses() {
	return array( 'sent', 'failed', 'retrying', 'handed_off' );
}

/**
 * How a message went out, as stored in `transport`.
 *
 * @return string[]
 */
function mankai_mail_log_transports() {
	return array( 'smtp', 'plugin', 'other_smtp', 'php_mail', 'sendmail', 'wp_mail' );
}

/**
 * The columns a row's how-it-went part is written to, cleaned.
 *
 * @param array<string,mixed> $row status, transport, transport_detail, from_address, error, attempts.
 * @return array<string,mixed>
 */
function mankai_mail_log_delivery_fields( array $row ) {
	$transport = (string) ( $row['transport'] ?? '' );
	return array(
		'status'           => in_array( $row['status'] ?? '', mankai_mail_log_statuses(), true ) ? (string) $row['status'] : 'sent',
		'transport'        => in_array( $transport, mankai_mail_log_transports(), true ) ? $transport : 'wp_mail',
		'transport_detail' => substr( sanitize_text_field( (string) ( $row['transport_detail'] ?? '' ) ), 0, 191 ),
		// Not sanitize_text_field(): it strips "<address>" as a tag. Escaped on output.
		'from_address'     => substr( trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', (string) ( $row['from_address'] ?? '' ) ) ), 0, 191 ),
		'error'            => mankai_mail_sanitize_error( (string) ( $row['error'] ?? '' ) ),
		'attempts'         => max( 1, min( 255, absint( $row['attempts'] ?? 1 ) ) ),
	);
}

/**
 * Write one delivery-log row.
 *
 * Subject and metadata only — never the body, a token, or a full URL.
 *
 * @param array<string,mixed> $row to (first recipient), recipients (count), subject,
 *                                 event_key, caller, trigger_type, user_id, context_type,
 *                                 context_id, conversation_id, plus the delivery fields.
 * @return int Inserted row ID, or 0.
 */
function mankai_mail_log_insert( array $row ) {
	global $wpdb;

	if ( ! mankai_mail_log_ready() ) {
		return 0;
	}

	$now  = gmdate( 'Y-m-d H:i:s' );
	$data = array_merge(
		array(
			'to_hash'         => mankai_mail_to_hash( (string) ( $row['to'] ?? '' ) ),
			'to_display'      => mankai_mail_to_mask( (string) ( $row['to'] ?? '' ) ),
			'recipients'      => max( 1, min( 65535, absint( $row['recipients'] ?? 1 ) ) ),
			'subject'         => substr( sanitize_text_field( (string) ( $row['subject'] ?? '' ) ), 0, 255 ),
			'event_key'       => substr( sanitize_key( (string) ( $row['event_key'] ?? '' ) ), 0, 64 ),
			'caller'          => substr( sanitize_text_field( (string) ( $row['caller'] ?? '' ) ), 0, 191 ),
			'trigger_type'    => substr( sanitize_key( (string) ( $row['trigger_type'] ?? '' ) ), 0, 12 ),
			'user_id'         => absint( $row['user_id'] ?? 0 ),
			'context_type'    => substr( sanitize_key( (string) ( $row['context_type'] ?? '' ) ), 0, 32 ),
			'context_id'      => absint( $row['context_id'] ?? 0 ),
			'conversation_id' => absint( $row['conversation_id'] ?? 0 ),
		),
		mankai_mail_log_delivery_fields( $row )
	);

	$data['created_at'] = $now;
	$data['sent_at']    = 'sent' === $data['status'] ? $now : null;

	$ok = $wpdb->insert( mankai_mail_log_table(), $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery

	return $ok ? (int) $wpdb->insert_id : 0;
}

/**
 * Update an existing delivery-log row after a retry.
 *
 * @param int                 $log_id Row ID.
 * @param array<string,mixed> $row    The delivery fields (mankai_mail_log_delivery_fields()).
 * @return bool
 */
function mankai_mail_log_update( $log_id, array $row ) {
	global $wpdb;

	$log_id = absint( $log_id );
	if ( ! $log_id || ! mankai_mail_log_ready() ) {
		return false;
	}

	$row['status'] = in_array( $row['status'] ?? '', mankai_mail_log_statuses(), true ) ? $row['status'] : 'retrying';
	$data          = mankai_mail_log_delivery_fields( $row );
	if ( '' === $data['transport_detail'] ) {
		unset( $data['transport_detail'], $data['from_address'] );
	}
	if ( 'sent' === $data['status'] ) {
		$data['sent_at'] = gmdate( 'Y-m-d H:i:s' );
	}

	return false !== $wpdb->update( mankai_mail_log_table(), $data, array( 'id' => $log_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
}

/**
 * Delete rows older than the retention window, a batch at a time.
 *
 * @param int $now Unix time (tests pass one).
 * @return int Rows deleted.
 */
function mankai_mail_log_prune( $now = 0 ) {
	global $wpdb;
	if ( ! mankai_mail_log_ready() ) {
		return 0;
	}
	/**
	 * Filter how many days the delivery log keeps a row.
	 *
	 * @param int $days Days (default MANKAI_MAIL_LOG_RETENTION_DAYS).
	 */
	$days   = max( 1, (int) apply_filters( 'mankai_mail_log_retention_days', MANKAI_MAIL_LOG_RETENTION_DAYS ) );
	$cutoff = gmdate( 'Y-m-d H:i:s', ( $now ? (int) $now : time() ) - $days * DAY_IN_SECONDS );
	$total  = 0;
	for ( $i = 0; $i < 20; $i++ ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$gone   = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s LIMIT 2000', mankai_mail_log_table(), $cutoff ) );
		$total += $gone;
		if ( $gone < 2000 ) {
			break;
		}
	}
	return $total;
}

/**
 * Run the cleanup at most once a day, from the plugin's three-hourly cron.
 *
 * @return void
 */
function mankai_mail_log_daily_prune() {
	if ( get_transient( 'mankai_mail_log_pruned' ) ) {
		return;
	}
	set_transient( 'mankai_mail_log_pruned', 1, DAY_IN_SECONDS );
	mankai_mail_log_prune();
}
add_action( 'mankai_portal_webhook_cron', 'mankai_mail_log_daily_prune', 60 );
