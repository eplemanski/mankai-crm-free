<?php
/**
 * Push subscription table.
 *
 * One row per browser endpoint. Saving the same endpoint again updates that
 * row and can move it to another user. A user keeps at most ten devices.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_PUSH_DB_VERSION' ) ) {
	define( 'MANKAI_PORTAL_PUSH_DB_VERSION', '1' );
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- every query
// interpolates only {$table} = $wpdb->prefix . 'mankai_portal_push_subscriptions';
// all values go through $wpdb->prepare() placeholders.

/**
 * Fully-qualified subscriptions table name.
 *
 * @return string
 */
function mankai_portal_pro_push_table() {
	global $wpdb;
	return $wpdb->prefix . 'mankai_portal_push_subscriptions';
}

/**
 * Transient key for a verified schema.
 *
 * @return string
 */
function mankai_portal_pro_push_schema_key() {
	return 'mankai_schema_ok_' . md5( mankai_portal_pro_push_table() . '|' . MANKAI_PORTAL_PUSH_DB_VERSION );
}

/**
 * UTC timestamp for subscription rows.
 *
 * @return string
 */
function mankai_portal_pro_push_db_now() {
	return gmdate( 'Y-m-d H:i:s' );
}

/**
 * Create the subscriptions table. Verifies physical existence, not just the
 * version option, so a missing table is created again.
 *
 * @return bool True when the table exists after the call.
 */
function mankai_portal_pro_push_install() {
	global $wpdb;

	$table  = mankai_portal_pro_push_table();
	$ok_key = mankai_portal_pro_push_schema_key();
	if ( get_transient( $ok_key ) ) {
		return true;
	}

	$version_ok = get_option( 'mankai_portal_push_db_version' ) === MANKAI_PORTAL_PUSH_DB_VERSION;
	$present    = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( $version_ok && $present ) {
		set_transient( $ok_key, 1, 12 * HOUR_IN_SECONDS );
		return true;
	}

	$charset_collate = $wpdb->get_charset_collate();
	$sql             = "CREATE TABLE {$table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		user_id BIGINT UNSIGNED NOT NULL,
		endpoint TEXT NOT NULL,
		endpoint_hash CHAR(64) NOT NULL,
		p256dh VARCHAR(100) NOT NULL,
		auth VARCHAR(40) NOT NULL,
		label VARCHAR(100) NOT NULL DEFAULT '',
		created_at DATETIME NOT NULL,
		last_seen_at DATETIME NOT NULL,
		last_success_at DATETIME NULL,
		fail_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY  (id),
		UNIQUE KEY endpoint_hash (endpoint_hash),
		KEY user_id (user_id)
	) {$charset_collate};";

	if ( ! function_exists( 'dbDelta' ) ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	}
	dbDelta( $sql );

	$exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( $exists ) {
		update_option( 'mankai_portal_push_db_version', MANKAI_PORTAL_PUSH_DB_VERSION, false );
		set_transient( $ok_key, 1, 12 * HOUR_IN_SECONDS );
	}
	return $exists;
}

/**
 * Cheap once-per-request physical self-heal guard.
 *
 * @return bool Table usable.
 */
function mankai_portal_pro_push_ready() {
	static $ready = null;
	if ( null !== $ready ) {
		return $ready;
	}
	global $wpdb;

	$table  = mankai_portal_pro_push_table();
	$ok_key = mankai_portal_pro_push_schema_key();
	if ( get_transient( $ok_key ) ) {
		$ready = true;
		return $ready;
	}
	$ready = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( ! $ready ) {
		$ready = mankai_portal_pro_push_install();
	} else {
		set_transient( $ok_key, 1, 12 * HOUR_IN_SECONDS );
	}
	return $ready;
}

/**
 * Extra exact hosts from the mankai_portal_push_endpoint_hosts filter.
 *
 * @return string[]
 */
function mankai_portal_pro_push_extra_hosts() {
	$extra = function_exists( 'apply_filters' ) ? apply_filters( 'mankai_portal_push_endpoint_hosts', array() ) : array();
	if ( ! is_array( $extra ) ) {
		return array();
	}
	$hosts = array();
	foreach ( $extra as $host ) {
		$hosts[] = strtolower( (string) $host );
	}
	return $hosts;
}

/**
 * Whether a push endpoint is an https address on an allowed push service.
 *
 * @param string $endpoint Push service URL.
 * @return bool
 */
function mankai_portal_pro_push_endpoint_allowed( $endpoint ) {
	if ( ! is_string( $endpoint ) || '' === $endpoint || ! function_exists( 'wp_parse_url' ) ) {
		return false;
	}
	$parts = wp_parse_url( $endpoint );
	if ( ! is_array( $parts ) ) {
		return false;
	}
	$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
	if ( 'https' !== $scheme ) {
		return false;
	}
	if ( array_key_exists( 'user', $parts ) || array_key_exists( 'pass', $parts ) ) {
		return false;
	}
	if ( isset( $parts['port'] ) && 443 !== (int) $parts['port'] ) {
		return false;
	}
	$host = strtolower( (string) ( $parts['host'] ?? '' ) );
	if ( '' === $host ) {
		return false;
	}
	$allowed = array_merge(
		array(
			'fcm.googleapis.com',
			'updates.push.services.mozilla.com',
			'web.push.apple.com',
		),
		mankai_portal_pro_push_extra_hosts()
	);
	if ( in_array( $host, $allowed, true ) ) {
		return true;
	}
	return str_ends_with( $host, '.push.apple.com' ) || str_ends_with( $host, '.notify.windows.com' );
}

/**
 * Reject a subscription that cannot be stored.
 *
 * @param int    $user_id  User ID.
 * @param string $endpoint Push service URL.
 * @param string $p256dh   Client public key.
 * @param string $auth     Client auth secret.
 * @return true|WP_Error
 */
function mankai_portal_pro_push_validate_subscription( $user_id, $endpoint, $p256dh, $auth ) {
	if ( 1 > (int) $user_id ) {
		return new WP_Error( 'cp_push_user', __( 'A staff member is required.', 'mankai-crm' ) );
	}
	if ( ! is_string( $endpoint ) || '' === $endpoint ) {
		return new WP_Error( 'cp_push_endpoint', __( 'A push address is required.', 'mankai-crm' ) );
	}
	if ( ! mankai_portal_pro_push_endpoint_allowed( $endpoint ) ) {
		return new WP_Error( 'cp_push_endpoint', __( 'That push address is not allowed.', 'mankai-crm' ) );
	}
	if ( ! is_string( $p256dh ) || '' === $p256dh || 100 < strlen( $p256dh ) ) {
		return new WP_Error( 'cp_push_key', __( 'The subscription key is not valid.', 'mankai-crm' ) );
	}
	if ( ! is_string( $auth ) || '' === $auth || 40 < strlen( $auth ) ) {
		return new WP_Error( 'cp_push_auth', __( 'The authentication secret is not valid.', 'mankai-crm' ) );
	}
	return true;
}

/**
 * Device label, at most 100 characters.
 *
 * @param mixed $label Label from the caller.
 * @return string
 */
function mankai_portal_pro_push_label( $label ) {
	if ( ! is_string( $label ) ) {
		$label = is_scalar( $label ) ? (string) $label : '';
	}
	return substr( sanitize_text_field( $label ), 0, 100 );
}

/**
 * Hex sha256 of an endpoint.
 *
 * @param string $endpoint Push service URL.
 * @return string
 */
function mankai_portal_pro_push_endpoint_hash( $endpoint ) {
	return hash( 'sha256', (string) $endpoint );
}

/**
 * Insert or update the row for an endpoint hash.
 *
 * @param int    $user_id  User ID.
 * @param string $endpoint Push service URL.
 * @param string $p256dh   Client public key.
 * @param string $auth     Client auth secret.
 * @param string $label    Device label.
 * @return int|WP_Error
 */
function mankai_portal_pro_push_upsert( $user_id, $endpoint, $p256dh, $auth, $label ) {
	global $wpdb;

	$table = mankai_portal_pro_push_table();
	$hash  = mankai_portal_pro_push_endpoint_hash( $endpoint );
	$now   = mankai_portal_pro_push_db_now();

	for ( $attempt = 0; $attempt < 2; $attempt++ ) {
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM {$table} WHERE endpoint_hash = %s LIMIT 1", $hash ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( is_array( $row ) && ! empty( $row['id'] ) ) {
			$id      = (int) $row['id'];
			$updated = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$table,
				array(
					'user_id'      => $user_id,
					'endpoint'     => $endpoint,
					'p256dh'       => $p256dh,
					'auth'         => $auth,
					'label'        => $label,
					'last_seen_at' => $now,
					'fail_count'   => 0,
				),
				array( 'id' => $id ),
				array( '%d', '%s', '%s', '%s', '%s', '%s', '%d' ),
				array( '%d' )
			);
			if ( false === $updated ) {
				return new WP_Error( 'cp_push_save', __( 'The subscription could not be saved.', 'mankai-crm' ) );
			}
			return $id;
		}

		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$table,
			array(
				'user_id'       => $user_id,
				'endpoint'      => $endpoint,
				'endpoint_hash' => $hash,
				'p256dh'        => $p256dh,
				'auth'          => $auth,
				'label'         => $label,
				'created_at'    => $now,
				'last_seen_at'  => $now,
				'fail_count'    => 0,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d' )
		);
		if ( false !== $ok ) {
			return (int) $wpdb->insert_id;
		}
	}
	return new WP_Error( 'cp_push_save', __( 'The subscription could not be saved.', 'mankai-crm' ) );
}

/**
 * Delete the oldest devices once a user has more than ten.
 *
 * @param int $user_id User ID.
 * @return void
 */
function mankai_portal_pro_push_trim_devices( $user_id ) {
	global $wpdb;

	$user_id = (int) $user_id;
	if ( 1 > $user_id ) {
		return;
	}
	$table = mankai_portal_pro_push_table();
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id FROM {$table} WHERE user_id = %d ORDER BY last_seen_at ASC, id ASC", $user_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! is_array( $rows ) || 10 >= count( $rows ) ) {
		return;
	}
	$extra = count( $rows ) - 10;
	for ( $i = 0; $i < $extra; $i++ ) {
		$id = (int) ( $rows[ $i ]['id'] ?? 0 );
		if ( 1 > $id ) {
			continue;
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}

/**
 * Save a subscription. Returns the row id, or an error when it is rejected.
 *
 * @param int    $user_id  User ID.
 * @param string $endpoint Push service URL.
 * @param string $p256dh   Client public key.
 * @param string $auth     Client auth secret.
 * @param string $label    Device label.
 * @return int|WP_Error
 */
function mankai_portal_pro_push_save_subscription( $user_id, $endpoint, $p256dh, $auth, $label ) {
	if ( ! mankai_portal_pro_push_ready() ) {
		return new WP_Error( 'cp_push_store', __( 'Push storage is not ready.', 'mankai-crm' ) );
	}
	$checked = mankai_portal_pro_push_validate_subscription( $user_id, $endpoint, $p256dh, $auth );
	if ( $checked instanceof WP_Error ) {
		return $checked;
	}
	$saved = mankai_portal_pro_push_upsert( (int) $user_id, $endpoint, $p256dh, $auth, mankai_portal_pro_push_label( $label ) );
	if ( $saved instanceof WP_Error ) {
		return $saved;
	}
	mankai_portal_pro_push_trim_devices( (int) $user_id );
	return $saved;
}

/**
 * Delete one user's subscription for an endpoint.
 *
 * @param int    $user_id  User ID.
 * @param string $endpoint Push service URL.
 * @return void
 */
function mankai_portal_pro_push_delete_subscription( $user_id, $endpoint ) {
	global $wpdb;

	$user_id = (int) $user_id;
	if ( 1 > $user_id || ! is_string( $endpoint ) || '' === $endpoint || ! is_object( $wpdb ) || ! mankai_portal_pro_push_ready() ) {
		return;
	}
	$table = mankai_portal_pro_push_table();
	$hash  = mankai_portal_pro_push_endpoint_hash( $endpoint );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE user_id = %d AND endpoint_hash = %s", $user_id, $hash ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * Delete every subscription one user has except the one for an endpoint: the devices they signed out of from
 * another one stop getting notifications, and this device keeps its own.
 *
 * The endpoint only picks which of this user's own rows stay (by its hash); it is never looked up on its own, so
 * it cannot reach a row of another person. An empty or non-string endpoint keeps nothing: this device has no
 * subscription (notifications are off here), so every row of the user is "another device".
 *
 * @param int    $user_id       User ID.
 * @param string $keep_endpoint Push service URL of the device that stays subscribed, or '' for none.
 * @return int|null Rows deleted, or null when the table could not be used (nothing is known to be deleted).
 */
function mankai_portal_pro_push_delete_other_subscriptions( $user_id, $keep_endpoint ) {
	global $wpdb;

	$user_id = (int) $user_id;
	if ( 1 > $user_id || ! is_object( $wpdb ) || ! mankai_portal_pro_push_ready() ) {
		return null;
	}
	$table = mankai_portal_pro_push_table();
	if ( is_string( $keep_endpoint ) && '' !== $keep_endpoint ) {
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE user_id = %d AND endpoint_hash <> %s", $user_id, mankai_portal_pro_push_endpoint_hash( $keep_endpoint ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	} else {
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE user_id = %d", $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	return false === $deleted ? null : (int) $deleted;
}

/**
 * Whether one user has a subscription for an endpoint. Null when the table cannot be read, so a failed lookup is
 * not taken for "the server has forgotten this device". The endpoint is only hashed and compared with this user's
 * own rows.
 *
 * @param int    $user_id  User ID.
 * @param string $endpoint Push service URL.
 * @return bool|null
 */
function mankai_portal_pro_push_has_subscription( $user_id, $endpoint ) {
	global $wpdb;

	$user_id = (int) $user_id;
	if ( 1 > $user_id || ! is_string( $endpoint ) || '' === $endpoint || ! is_object( $wpdb ) || ! mankai_portal_pro_push_ready() ) {
		return null;
	}
	$table = mankai_portal_pro_push_table();
	$found = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE user_id = %d AND endpoint_hash = %s LIMIT 1", $user_id, mankai_portal_pro_push_endpoint_hash( $endpoint ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( null === $found && ! empty( $wpdb->last_error ) ) {
		return null;
	}

	return null !== $found;
}

/**
 * Subscription rows for one user. Null when the table cannot be read, so a
 * failed lookup is not treated as "this person has no devices".
 *
 * @param int $user_id User ID.
 * @return array<int,array<string,mixed>>|null
 */
function mankai_portal_pro_push_user_subscriptions( $user_id ) {
	global $wpdb;

	$user_id = (int) $user_id;
	if ( 1 > $user_id || ! is_object( $wpdb ) || ! mankai_portal_pro_push_ready() ) {
		return null;
	}
	$table = mankai_portal_pro_push_table();
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d", $user_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return is_array( $rows ) ? $rows : null;
}

/**
 * Record a successful send, or count a failure and drop the row at five.
 *
 * @param int    $id     Subscription row ID.
 * @param string $result Either success or fail.
 * @return void
 */
function mankai_portal_pro_push_touch_subscription( $id, $result ) {
	global $wpdb;

	$id = absint( $id );
	if ( 1 > $id || ! is_object( $wpdb ) || ! mankai_portal_pro_push_ready() ) {
		return;
	}
	$table = mankai_portal_pro_push_table();
	$now   = mankai_portal_pro_push_db_now();
	if ( 'success' === $result ) {
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$table,
			array(
				'last_success_at' => $now,
				'last_seen_at'    => $now,
				'fail_count'      => 0,
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%d' ),
			array( '%d' )
		);
		return;
	}
	if ( 'fail' !== $result ) {
		return;
	}
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT fail_count FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! is_array( $row ) ) {
		return;
	}
	$count = (int) $row['fail_count'] + 1;
	if ( 5 <= $count ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return;
	}
	$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$table,
		array( 'fail_count' => $count ),
		array( 'id' => $id ),
		array( '%d' ),
		array( '%d' )
	);
}
