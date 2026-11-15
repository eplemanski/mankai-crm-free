<?php
/**
 * Durable background job queue (DATA-001).
 *
 * Replaces the serialized-option queues (automation delays + workflow email
 * retries) with an indexed custom table offering:
 *
 *  - Atomic claims:       UPDATE … SET claim_token WHERE status='pending'
 *                         ORDER BY … LIMIT n — concurrent workers get disjoint
 *                         sets; a lost race simply claims nothing.
 *  - Visibility timeout:  jobs stuck in 'processing' after a process death are
 *                         released back to 'pending' (or failed permanently
 *                         once attempts are exhausted).
 *  - Retries with backoff and a bounded attempt count.
 *  - Idempotency keys:    duplicate enqueues of the same logical job within a
 *                         queue collapse onto the existing pending row.
 *  - Observability:       terminal rows (done/failed/cancelled) are retained
 *                         with last_error until pruned, and counts are cheap.
 *
 * All SQL uses $wpdb->prepare; times are UTC (gmdate).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_JOBS_DB_VERSION' ) ) {
	define( 'MANKAI_PORTAL_JOBS_DB_VERSION', '1' );
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- every query
// interpolates only {$table} = $wpdb->prefix . 'mankai_portal_jobs'; all values go
// through $wpdb->prepare() placeholders.

/**
 * Fully-qualified jobs table name.
 *
 * @return string
 */
function mankai_portal_jobs_table() {
	global $wpdb;
	return $wpdb->prefix . 'mankai_portal_jobs';
}

/**
 * Create/upgrade the jobs table. Verifies PHYSICAL existence, not just the
 * version option, so clones and partial restores self-heal (DATA-003).
 *
 * @return bool True when the table exists after the call.
 */
function mankai_portal_jobs_install() {
	global $wpdb;

	$table  = mankai_portal_jobs_table();
	$ok_key = 'mankai_schema_ok_' . md5( $table . '|' . MANKAI_PORTAL_JOBS_DB_VERSION );
	if ( get_transient( $ok_key ) ) {
		return true;
	}

	if ( get_option( 'mankai_portal_jobs_db_version' ) === MANKAI_PORTAL_JOBS_DB_VERSION
		&& $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		set_transient( $ok_key, 1, 12 * HOUR_IN_SECONDS );
		return true;
	}

	$charset_collate = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE {$table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		queue VARCHAR(32) NOT NULL,
		idempotency_key VARCHAR(64) NOT NULL DEFAULT '',
		payload LONGTEXT NOT NULL,
		status VARCHAR(12) NOT NULL DEFAULT 'pending',
		attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		max_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 3,
		scheduled_at DATETIME NOT NULL,
		claimed_at DATETIME DEFAULT NULL,
		claim_token CHAR(32) NOT NULL DEFAULT '',
		entity_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		last_error TEXT,
		created_at DATETIME NOT NULL,
		updated_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		KEY queue_status_sched (queue, status, scheduled_at),
		KEY claim (claim_token),
		KEY entity (entity_id),
		KEY idem (queue, idempotency_key)
	) {$charset_collate};";

	if ( ! function_exists( 'dbDelta' ) ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	}
	dbDelta( $sql );

	$exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( $exists ) {
		update_option( 'mankai_portal_jobs_db_version', MANKAI_PORTAL_JOBS_DB_VERSION, false );
		set_transient( $ok_key, 1, 12 * HOUR_IN_SECONDS );
	}
	return $exists;
}

/**
 * Cheap once-per-request physical self-heal guard.
 *
 * @return bool Table usable.
 */
function mankai_portal_jobs_ready() {
	static $ready = null;
	if ( null !== $ready ) {
		return $ready;
	}
	global $wpdb;
	$table  = mankai_portal_jobs_table();
	$ok_key = 'mankai_schema_ok_' . md5( $table . '|' . MANKAI_PORTAL_JOBS_DB_VERSION );
	if ( get_transient( $ok_key ) ) {
		$ready = true;
		return $ready;
	}
	$ready = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( ! $ready ) {
		$ready = mankai_portal_jobs_install();
	} elseif ( $ready ) {
		set_transient( $ok_key, 1, 12 * HOUR_IN_SECONDS );
	}
	return $ready;
}

/**
 * Enqueue a job.
 *
 * @param string $queue   Queue name (sanitized key, <=32 chars).
 * @param array  $payload JSON-serializable job data.
 * @param array  $args    Optional settings: delay_seconds (int, default 0),
 *                        idempotency_key (string, collapses duplicate pending
 *                        jobs), max_attempts (int, default 3), entity_id (int,
 *                        for bulk cancellation), replace_pending (bool,
 *                        default true).
 * @return int Job ID (existing row ID when deduplicated), 0 on failure.
 */
function mankai_portal_jobs_enqueue( $queue, $payload, $args = array() ) {
	global $wpdb;

	if ( ! mankai_portal_jobs_ready() ) {
		return 0;
	}

	$queue = substr( sanitize_key( (string) $queue ), 0, 32 );
	if ( '' === $queue ) {
		return 0;
	}

	$delay     = max( 0, (int) ( $args['delay_seconds'] ?? 0 ) );
	$idem      = substr( sanitize_text_field( (string) ( $args['idempotency_key'] ?? '' ) ), 0, 64 );
	$max       = max( 1, (int) ( $args['max_attempts'] ?? 3 ) );
	$entity_id = absint( $args['entity_id'] ?? 0 );
	$replace   = array_key_exists( 'replace_pending', $args ) ? (bool) $args['replace_pending'] : true;
	$now       = gmdate( 'Y-m-d H:i:s' );
	$scheduled = gmdate( 'Y-m-d H:i:s', time() + $delay );
	$table     = mankai_portal_jobs_table();

	if ( '' !== $idem ) {
		$existing = $wpdb->get_var(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				"SELECT id FROM {$table} WHERE queue = %s AND idempotency_key = %s AND status = 'pending' LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$queue,
				$idem
			)
		);
		if ( $existing ) {
			if ( ! $replace ) {
				return (int) $existing;
			}
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$table,
				array(
					'payload'      => wp_json_encode( $payload ),
					'scheduled_at' => $scheduled,
					'max_attempts' => $max,
					'entity_id'    => $entity_id,
					'updated_at'   => $now,
				),
				array( 'id' => (int) $existing ),
				array( '%s', '%s', '%d', '%d', '%s' ),
				array( '%d' )
			);
			return (int) $existing;
		}
	}

	$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$table,
		array(
			'queue'           => $queue,
			'idempotency_key' => $idem,
			'payload'         => wp_json_encode( $payload ),
			'status'          => 'pending',
			'attempts'        => 0,
			'max_attempts'    => $max,
			'scheduled_at'    => $scheduled,
			'entity_id'       => $entity_id,
			'created_at'      => $now,
			'updated_at'      => $now,
		),
		array( '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%d', '%s', '%s' )
	);

	return $ok ? (int) $wpdb->insert_id : 0;
}

/**
 * Release process-death orphans: 'processing' rows whose claim is older than
 * the visibility timeout go back to 'pending' (or 'failed' once attempts are
 * exhausted). Called automatically at the start of every claim.
 *
 * @param string $queue Queue name.
 */
function mankai_portal_jobs_release_orphans( $queue ) {
	global $wpdb;

	$table   = mankai_portal_jobs_table();
	$timeout = max( 60, (int) apply_filters( 'mankai_portal_jobs_visibility_timeout', 10 * MINUTE_IN_SECONDS ) );
	$cutoff  = gmdate( 'Y-m-d H:i:s', time() - $timeout );
	$now     = gmdate( 'Y-m-d H:i:s' );

	// Attempts already incremented at claim time, so exhausted rows fail here.
	$wpdb->query(
		$wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"UPDATE {$table} SET status = 'failed', claim_token = '', last_error = 'visibility timeout after process death', updated_at = %s
		 WHERE queue = %s AND status = 'processing' AND claimed_at < %s AND attempts >= max_attempts", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$now,
			$queue,
			$cutoff
		)
	);
	$wpdb->query(
		$wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"UPDATE {$table} SET status = 'pending', claim_token = '', updated_at = %s
		 WHERE queue = %s AND status = 'processing' AND claimed_at < %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$now,
			$queue,
			$cutoff
		)
	);
}

/**
 * Atomically claim up to $limit due jobs.
 *
 * @param string $queue Queue name.
 * @param int    $limit Batch size.
 * @return array<int, array<string,mixed>> Claimed rows (payload decoded).
 */
function mankai_portal_jobs_claim( $queue, $limit = 25 ) {
	global $wpdb;

	if ( ! mankai_portal_jobs_ready() ) {
		return array();
	}

	$queue = substr( sanitize_key( (string) $queue ), 0, 32 );
	$limit = max( 1, min( 500, (int) $limit ) );
	$table = mankai_portal_jobs_table();

	mankai_portal_jobs_release_orphans( $queue );

	$token = md5( uniqid( (string) wp_rand(), true ) );
	$now   = gmdate( 'Y-m-d H:i:s' );

	// Atomic claim: only one worker can flip a given pending row.
	$wpdb->query(
		$wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"UPDATE {$table}
		 SET status = 'processing', claim_token = %s, claimed_at = %s, attempts = attempts + 1, updated_at = %s
		 WHERE queue = %s AND status = 'pending' AND scheduled_at <= %s
		 ORDER BY scheduled_at ASC, id ASC
		 LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$token,
			$now,
			$now,
			$queue,
			$now,
			$limit
		)
	);

	$rows = $wpdb->get_results(
		$wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT * FROM {$table} WHERE claim_token = %s AND status = 'processing' ORDER BY scheduled_at ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$token
		),
		ARRAY_A
	);

	if ( ! is_array( $rows ) ) {
		return array();
	}

	foreach ( $rows as &$row ) {
		$decoded             = json_decode( (string) $row['payload'], true );
		$row['payload']      = is_array( $decoded ) ? $decoded : array();
		$row['id']           = (int) $row['id'];
		$row['attempts']     = (int) $row['attempts'];
		$row['max_attempts'] = (int) $row['max_attempts'];
		$row['entity_id']    = (int) $row['entity_id'];
	}
	unset( $row );

	return $rows;
}

/**
 * Mark a claimed job done.
 *
 * Audit A7-07: the claim is atomic, but the lease was not enforced on the way
 * out. mankai_portal_jobs_release_orphans() flips any processing row older than ten
 * minutes back to pending, and the next cron run legitimately re-claims it
 * while the original worker is still running. Updating by id alone let that
 * first worker finish and stamp 'done' over the second worker's row - including
 * over a genuine failure that should have retried.
 *
 * Passing the claim token the worker holds makes the write conditional on still
 * owning the lease. A false return means the lease was lost: the job now
 * belongs to another worker and this one must not touch it.
 *
 * @param int    $job_id      Job ID.
 * @param string $claim_token Token from the claimed row. '' skips the check.
 * @return bool True when this worker still owned the job and the write applied.
 */
function mankai_portal_jobs_complete( $job_id, $claim_token = '' ) {
	global $wpdb;

	$job_id = absint( $job_id );
	$table  = mankai_portal_jobs_table();
	$now    = gmdate( 'Y-m-d H:i:s' );

	if ( '' === (string) $claim_token ) {
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$table,
			array(
				'status'      => 'done',
				'claim_token' => '',
				'updated_at'  => $now,
			),
			array( 'id' => $job_id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);
		return true;
	}

	$updated = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"UPDATE {$table} SET status = 'done', claim_token = '', updated_at = %s WHERE id = %d AND claim_token = %s",
			$now,
			$job_id,
			(string) $claim_token
		)
	);

	return ( (int) $updated ) > 0;
}

/**
 * Mark a claimed job failed; reschedule when attempts remain.
 *
 * @param int    $job_id        Job ID.
 * @param string $error         Failure description (stored, never rendered).
 * @param int    $retry_delay_s Delay before the retry becomes due.
 * @param bool   $retryable     Allow retry at all (false = fail permanently).
 * @param string $claim_token   Token from the claimed row. '' skips the check.
 * @return string Resulting status: 'pending' (retry scheduled) or 'failed'.
 */
function mankai_portal_jobs_fail( $job_id, $error = '', $retry_delay_s = 300, $retryable = true, $claim_token = '' ) {
	global $wpdb;

	$job_id = absint( $job_id );
	$table  = mankai_portal_jobs_table();
	$row    = $wpdb->get_row( $wpdb->prepare( "SELECT attempts, max_attempts FROM {$table} WHERE id = %d", $job_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $row ) {
		return 'failed';
	}

	$now       = gmdate( 'Y-m-d H:i:s' );
	$exhausted = ( (int) $row['attempts'] >= (int) $row['max_attempts'] );
	$status    = ( $retryable && ! $exhausted ) ? 'pending' : 'failed';
	$scheduled = ( 'pending' === $status ) ? gmdate( 'Y-m-d H:i:s', time() + max( 1, (int) $retry_delay_s ) ) : $now;
	$last_err  = substr( sanitize_text_field( (string) $error ), 0, 1000 );

	// Audit A7-07: same lease check as complete(). Without it a worker whose
	// lease had already been reclaimed could reschedule or fail a job another
	// worker was mid-way through.
	if ( '' !== (string) $claim_token ) {
		$updated = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"UPDATE {$table} SET status = %s, claim_token = '', last_error = %s, scheduled_at = %s, updated_at = %s WHERE id = %d AND claim_token = %s",
				$status,
				$last_err,
				$scheduled,
				$now,
				$job_id,
				(string) $claim_token
			)
		);
		if ( ( (int) $updated ) < 1 ) {
			// Lease lost - the job belongs to another worker now.
			return 'lease_lost';
		}
		return $status;
	}

	$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$table,
		array(
			'status'       => $status,
			'claim_token'  => '',
			'last_error'   => $last_err,
			'scheduled_at' => $scheduled,
			'updated_at'   => $now,
		),
		array( 'id' => $job_id ),
		array( '%s', '%s', '%s', '%s', '%s' ),
		array( '%d' )
	);

	return $status;
}

/**
 * Cancel pending/processing jobs targeting an entity (entity deleted).
 *
 * @param int         $entity_id Post ID.
 * @param string|null $queue     Restrict to one queue, or null for all.
 * @return int Rows cancelled.
 */
function mankai_portal_jobs_cancel_for_entity( $entity_id, $queue = null ) {
	global $wpdb;

	if ( ! mankai_portal_jobs_ready() ) {
		return 0;
	}

	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return 0;
	}
	$table = mankai_portal_jobs_table();
	$now   = gmdate( 'Y-m-d H:i:s' );

	if ( null !== $queue ) {
		return (int) $wpdb->query(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				"UPDATE {$table} SET status = 'cancelled', claim_token = '', updated_at = %s
			 WHERE entity_id = %d AND queue = %s AND status IN ('pending','processing')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$now,
				$entity_id,
				sanitize_key( (string) $queue )
			)
		);
	}

	return (int) $wpdb->query(
		$wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"UPDATE {$table} SET status = 'cancelled', claim_token = '', updated_at = %s
		 WHERE entity_id = %d AND status IN ('pending','processing')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$now,
			$entity_id
		)
	);
}

/**
 * Retention: delete terminal rows past their retention window, and retire
 * stale pending rows into a terminal row instead of destroying them.
 *
 * Audit A6-42: the stale-pending sweep used to DELETE. The done/cancelled and
 * failed sweeps reclaim rows whose work is over; that one destroyed work that
 * had never run - no terminal row, no last_error, nothing left for an operator
 * to find - which contradicts this file's "terminal rows are retained with
 * last_error until pruned" contract. A queue whose worker was disabled for a
 * month silently lost its whole backlog.
 *
 * Pruning now never deletes unprocessed work. A pending row past the stale
 * cutoff is marked 'failed' with an explicit last_error, so it stays counted
 * by mankai_portal_jobs_counts(), stays visible in the System Health queue check,
 * and only then enters the ordinary failed-row retention window. Retiring it
 * to a terminal status is what makes it safe: a month-late job must not simply
 * fire, but losing the record of it is worse than keeping it.
 *
 * 'processing' rows are deliberately untouched - the visibility timeout in
 * mankai_portal_jobs_claim() owns those.
 *
 * @return int Rows affected (terminal rows deleted plus pending rows retired).
 */
function mankai_portal_jobs_prune() {
	global $wpdb;

	if ( ! mankai_portal_jobs_ready() ) {
		return 0;
	}

	$table       = mankai_portal_jobs_table();
	$done_days   = max( 1, (int) apply_filters( 'mankai_portal_jobs_done_retention_days', 7 ) );
	$failed_days = max( 1, (int) apply_filters( 'mankai_portal_jobs_failed_retention_days', 30 ) );
	$stale_days  = max( 1, (int) apply_filters( 'mankai_portal_jobs_pending_stale_days', 30 ) );

	$affected  = (int) $wpdb->query(
		$wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"DELETE FROM {$table} WHERE status IN ('done','cancelled') AND updated_at < %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			gmdate( 'Y-m-d H:i:s', time() - $done_days * DAY_IN_SECONDS )
		)
	);
	$affected += (int) $wpdb->query(
		$wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"DELETE FROM {$table} WHERE status = 'failed' AND updated_at < %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			gmdate( 'Y-m-d H:i:s', time() - $failed_days * DAY_IN_SECONDS )
		)
	);

	/**
	 * Filter whether stale pending jobs are retired to a terminal 'failed' row.
	 *
	 * Returning false leaves never-claimed work pending indefinitely. Nothing
	 * here ever deletes a pending row either way.
	 *
	 * @param bool $expire Whether to retire stale pending rows. Default true.
	 */
	if ( (bool) apply_filters( 'mankai_portal_jobs_expire_stale_pending', true ) ) {
		$affected += (int) $wpdb->query(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				"UPDATE {$table} SET status = 'failed', claim_token = '', last_error = %s, updated_at = %s
			 WHERE status = 'pending' AND scheduled_at < %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'expired: still pending past the stale cutoff and never claimed',
				gmdate( 'Y-m-d H:i:s' ),
				gmdate( 'Y-m-d H:i:s', time() - $stale_days * DAY_IN_SECONDS )
			)
		);
	}

	return $affected;
}

/**
 * Queue observability: row counts per status.
 *
 * @param string $queue Queue name.
 * @return array<string,int>
 */
function mankai_portal_jobs_counts( $queue ) {
	global $wpdb;

	if ( ! mankai_portal_jobs_ready() ) {
		return array();
	}

	$table = mankai_portal_jobs_table();
	$rows  = $wpdb->get_results(
		$wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT status, COUNT(*) AS n FROM {$table} WHERE queue = %s GROUP BY status", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			sanitize_key( (string) $queue )
		),
		ARRAY_A
	);

	$counts = array(
		'pending'    => 0,
		'processing' => 0,
		'done'       => 0,
		'failed'     => 0,
		'cancelled'  => 0,
	);
	foreach ( (array) $rows as $row ) {
		$counts[ (string) $row['status'] ] = (int) $row['n'];
	}
	return $counts;
}

/**
 * Canonical list of the queues this plugin actually uses.
 *
 * Audit A6-30: `wp mankai jobs-status` and the System Health queue check each
 * carried their own hardcoded list. Both included email_receipt_retry, a
 * queue left behind by a removed email-events module that nothing enqueues or
 * claims any more, and the CLI list stopped after three names - hiding
 * mail_retry and every conversation queue, which are exactly the ones that
 * back up when email delivery or conversation notification breaks, from the
 * one command you would reach for to diagnose that. One list, used by both,
 * so a new queue is reported by adding it here.
 *
 * @return string[] Queue names.
 */
function mankai_portal_jobs_queues() {
	$queues = array(
		'automation',       // Workflow step delays          - features/workflows/engine.php.
		'email_retry',      // Workflow email retries        - features/workflows/engine.php.
		'mail_retry',       // mankai_mail() send retries        - core/mail.php.
		'conv_notify',      // Conversation message notices  - features/conversations/notify.php.
		'conv_card_notify', // Action-card notices           - features/conversations/notify.php.
		'conv_csat_notify', // Rating requests               - features/conversations/csat.php.
		'conv_maint',       // Conversation maintenance      - features/conversations/notify.php.
	);

	/**
	 * Filter the queue names reported by observability tools.
	 *
	 * @param string[] $queues Queue names.
	 */
	$queues = (array) apply_filters( 'mankai_portal_jobs_queues', $queues );

	return array_values( array_unique( array_map( 'strval', $queues ) ) );
}

/**
 * Whether a failed job of this queue may be re-queued by hand (audit B5-24).
 *
 * A retry re-runs the queue's own handler against the untouched payload, so it
 * is offered only where that handler cannot repeat a side effect the job may
 * already have caused. A failed row does not prove nothing happened: a row
 * failed by the visibility timeout belonged to a worker that died mid-job,
 * possibly after its email went out. Each verdict names what makes the handler
 * safe or unsafe to re-run - re-read the handler before changing one. None of
 * these queues captures, charges or refunds a payment.
 *
 * Deliberately not filterable: "retryable" is a code-reviewed claim about a
 * handler, not a site setting. Nothing retries automatically.
 *
 * @param string              $queue   Queue name.
 * @param array<string,mixed> $payload Decoded payload (conv_maint is decided per job kind).
 * @return array{retryable:bool,reason:string}
 */
function mankai_portal_jobs_retry_policy( $queue, $payload = array() ) {
	$payload = is_array( $payload ) ? $payload : array();
	$refuse  = static function ( $reason ) {
		return array(
			'retryable' => false,
			'reason'    => (string) $reason,
		);
	};

	switch ( sanitize_key( (string) $queue ) ) {
		case 'conv_maint':
			// features/conversations/notify.php: mankai_conv_escalation_handle() re-checks
			// read / pref / mute / undeliverable / 24h cap, then escalation_count
			// against MANKAI_CONV_ESCALATION_MAX and last_escalated_at against 24 hours,
			// before mankai_conv_escalation_send(), which advances both through
			// mankai_conv_escalation_record_send() as soon as mankai_mail() succeeds. A digest
			// that already went out re-runs as 'too_soon' and completes without
			// mailing; a no-op never touches delivery state.
			if ( 'escalation' === (string) ( $payload['kind'] ?? '' ) ) {
				return array(
					'retryable' => true,
					'reason'    => __( 'Escalation digests re-check read state, mute and the 24-hour spacing before sending and record each send at once, so a digest that already went out is not sent again.', 'mankai-crm' ),
				);
			}
			// Every other kind is handed to do_action( 'mankai_conversation_maintenance_due' ).
			return $refuse( __( 'This maintenance job is handled by extension code whose side effects cannot be checked.', 'mankai-crm' ) );

		case 'automation':
			// features/workflows/engine.php: mankai_portal_automation_execute() resumes at
			// resume_node_id and runs every later action. Nothing marks an action as
			// already run, and a job fails by throwing part-way through a run.
			return $refuse( __( 'A retry resumes the workflow and repeats every action after the delay (client emails, questionnaires, documents, webhooks). Nothing records which of them already ran.', 'mankai-crm' ) );

		case 'email_retry':
			// mankai_portal_email_events_send_event() dedupes within one PHP request only.
			return $refuse( __( 'The email event sender keeps no record of what it already sent, so a job interrupted after sending would email the client again.', 'mankai-crm' ) );

		case 'mail_retry':
			// core/mail.php: mankai_mail_process_retry_queue() calls wp_mail() without
			// reading the mankai_mail_log row it updates, and its idempotency key
			// (recipient + subject hash) only collapses pending rows.
			return $refuse( __( 'The mail retry worker sends without checking the delivery log for an earlier successful send, so it could deliver a duplicate.', 'mankai-crm' ) );

		case 'conv_notify':
			// features/conversations/notify.php: mankai_conv_notify_send() mails only
			// messages past max( last_notified_seq, last_read_seq ) and advances
			// last_notified_seq through mankai_conv_notify_record_send() as soon as the
			// send succeeds. A notice that already went out re-runs as nothing to
			// send (null), which mankai_conv_notify_worker() completes without touching
			// delivery state.
			return array(
				'retryable' => true,
				'reason'    => __( 'Message notices email only messages newer than the last notice and record each send at once, so a notice that already went out is not sent again.', 'mankai-crm' ),
			);

		case 'conv_card_notify':
			// mankai_conv_card_notify_worker() completes a job once its email went (or there
			// was nothing to send) and lets a failed send retry on its own, but
			// mankai_conv_card_notify_send() keeps no per-card sent marker.
			return $refuse( __( 'Action-card emails keep no sent marker, so an interrupted job would email the same request again.', 'mankai-crm' ) );

		case 'conv_csat_notify':
			// mankai_conv_csat_notify_send() only re-checks that the thread is unrated.
			return $refuse( __( 'Rating requests keep no sent marker, so the client could be asked twice.', 'mankai-crm' ) );
	}

	return $refuse( __( 'No retry policy is declared for this queue.', 'mankai-crm' ) );
}

/**
 * Another live (pending or processing) row doing the same logical work.
 *
 * Enqueue collapses duplicates onto the one pending row per idempotency key.
 * Re-queuing a failed row beside a newer live row would break that and run the
 * work twice, so a retry is refused while one exists.
 *
 * @param string $queue           Queue name.
 * @param string $idempotency_key Key of the failed row ('' never matches).
 * @param int    $exclude_id      The failed row itself.
 * @return int Live job ID, or 0.
 */
function mankai_portal_jobs_live_duplicate( $queue, $idempotency_key, $exclude_id ) {
	global $wpdb;

	$idempotency_key = (string) $idempotency_key;
	if ( '' === $idempotency_key ) {
		return 0;
	}
	$table = mankai_portal_jobs_table();
	$id    = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"SELECT id FROM {$table} WHERE queue = %s AND idempotency_key = %s AND status IN ('pending','processing') AND id <> %d ORDER BY id ASC LIMIT 1",
			sanitize_key( (string) $queue ),
			$idempotency_key,
			absint( $exclude_id )
		)
	);
	return $id ? (int) $id : 0;
}

/**
 * Can this job row be re-queued right now, and if not, why.
 *
 * The single gate used by the System Health list, the admin-post handler and
 * WP-CLI, so none of them can offer what another would refuse.
 *
 * @param array<string,mixed> $row Job row (payload raw JSON or decoded).
 * @return array{retryable:bool,code:string,reason:string}
 */
function mankai_portal_jobs_retry_check( $row ) {
	$row     = is_array( $row ) ? $row : array();
	$payload = $row['payload'] ?? array();
	if ( is_string( $payload ) ) {
		$decoded = json_decode( $payload, true );
		$payload = is_array( $decoded ) ? $decoded : array();
	}

	if ( 'failed' !== (string) ( $row['status'] ?? '' ) ) {
		return array(
			'retryable' => false,
			'code'      => 'not_failed',
			'reason'    => __( 'Only a failed job can be retried.', 'mankai-crm' ),
		);
	}

	$policy = mankai_portal_jobs_retry_policy( (string) ( $row['queue'] ?? '' ), $payload );
	if ( empty( $policy['retryable'] ) ) {
		return array(
			'retryable' => false,
			'code'      => 'not_retryable',
			'reason'    => (string) $policy['reason'],
		);
	}

	$live = mankai_portal_jobs_live_duplicate( (string) ( $row['queue'] ?? '' ), (string) ( $row['idempotency_key'] ?? '' ), (int) ( $row['id'] ?? 0 ) );
	if ( $live ) {
		return array(
			'retryable' => false,
			'code'      => 'duplicate_live',
			'reason'    => sprintf(
				/* translators: %d: job ID */
				__( 'Not retryable right now: job #%d for the same work is already queued.', 'mankai-crm' ),
				$live
			),
		);
	}

	return array(
		'retryable' => true,
		'code'      => 'ok',
		'reason'    => (string) $policy['reason'],
	);
}

/**
 * Newest permanently failed jobs, payload decoded.
 *
 * Read-only. Callers must not render the payload: it can hold a recipient
 * address or a whole email body.
 *
 * @param int    $limit Max rows (1-100).
 * @param string $queue Optional queue filter.
 * @return array<int, array<string,mixed>>
 */
function mankai_portal_jobs_recent_failed( $limit = 10, $queue = '' ) {
	global $wpdb;

	if ( ! mankai_portal_jobs_ready() ) {
		return array();
	}

	$table = mankai_portal_jobs_table();
	$limit = max( 1, min( 100, (int) $limit ) );
	$queue = sanitize_key( (string) $queue );
	$cols  = 'id, queue, idempotency_key, payload, status, attempts, max_attempts, entity_id, last_error, created_at, updated_at';

	if ( '' !== $queue ) {
		$sql = $wpdb->prepare( "SELECT {$cols} FROM {$table} WHERE status = 'failed' AND queue = %s ORDER BY updated_at DESC, id DESC LIMIT %d", $queue, $limit );
	} else {
		$sql = $wpdb->prepare( "SELECT {$cols} FROM {$table} WHERE status = 'failed' ORDER BY updated_at DESC, id DESC LIMIT %d", $limit );
	}
	$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared

	$out = array();
	foreach ( (array) $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$decoded             = json_decode( (string) ( $row['payload'] ?? '' ), true );
		$row['payload']      = is_array( $decoded ) ? $decoded : array();
		$row['id']           = (int) $row['id'];
		$row['attempts']     = (int) $row['attempts'];
		$row['max_attempts'] = (int) $row['max_attempts'];
		$row['entity_id']    = (int) $row['entity_id'];
		$out[]               = $row;
	}
	return $out;
}

/**
 * Re-queue ONE failed job by hand (audit B5-24).
 *
 * The row goes back to 'pending', due now, with attempts reset to 0: every
 * queue counts attempts from a fresh enqueue against the max_attempts it was
 * given, so the retry gets that queue's own full budget and backoff ladder.
 * max_attempts, payload, idempotency_key, entity_id and last_error are left
 * as they were (last_error is overwritten by the next attempt).
 *
 * Idempotent: the write is conditional on status = 'failed', so a second call,
 * a double submit or a stale form re-queues nothing and logs nothing. Refused
 * for a queue whose handler could repeat a side effect
 * ({@see mankai_portal_jobs_retry_policy()}) and while a live duplicate exists.
 * Every successful retry is written to the activity log with who asked.
 *
 * @param int                 $job_id Job ID.
 * @param array<string,mixed> $args   actor_user_id (default current user), source (system_health|wp_cli).
 * @return array{ok:bool,code:string,changed:bool,job_id:int,queue:string,message:string}
 */
function mankai_portal_jobs_retry( $job_id, $args = array() ) {
	global $wpdb;

	$job_id = absint( $job_id );
	$args   = is_array( $args ) ? $args : array();
	$result = array(
		'ok'      => false,
		'code'    => 'unavailable',
		'changed' => false,
		'job_id'  => $job_id,
		'queue'   => '',
		'message' => __( 'The jobs table is unavailable.', 'mankai-crm' ),
	);

	if ( ! mankai_portal_jobs_ready() ) {
		return $result;
	}

	$table = mankai_portal_jobs_table();
	$row   = $job_id
		? $wpdb->get_row( $wpdb->prepare( "SELECT id, queue, idempotency_key, payload, status, attempts, max_attempts, entity_id, last_error FROM {$table} WHERE id = %d", $job_id ), ARRAY_A ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		: null;

	if ( ! is_array( $row ) ) {
		$result['code']    = 'not_found';
		$result['message'] = __( 'That job no longer exists.', 'mankai-crm' );
		return $result;
	}

	$result['queue'] = sanitize_key( (string) $row['queue'] );
	$status          = (string) $row['status'];

	if ( 'pending' === $status || 'processing' === $status ) {
		$result['ok']      = true;
		$result['code']    = 'already_queued';
		$result['message'] = __( 'That job is already queued. Nothing was changed.', 'mankai-crm' );
		return $result;
	}

	$check = mankai_portal_jobs_retry_check( $row );
	if ( empty( $check['retryable'] ) ) {
		$result['code']    = (string) $check['code'];
		$result['message'] = (string) $check['reason'];
		return $result;
	}

	$now     = gmdate( 'Y-m-d H:i:s' );
	$updated = (int) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"UPDATE {$table} SET status = 'pending', attempts = 0, claim_token = '', claimed_at = NULL, scheduled_at = %s, updated_at = %s WHERE id = %d AND status = 'failed'",
			$now,
			$now,
			$job_id
		)
	);

	if ( $updated < 1 ) {
		// Lost a race with another retry (or the row moved on): report, never repeat.
		$now_status        = (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$table} WHERE id = %d", $job_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$queued            = in_array( $now_status, array( 'pending', 'processing' ), true );
		$result['ok']      = $queued;
		$result['code']    = $queued ? 'already_queued' : ( '' === $now_status ? 'not_found' : 'not_failed' );
		$result['message'] = $queued ? __( 'That job is already queued. Nothing was changed.', 'mankai-crm' ) : __( 'Only a failed job can be retried.', 'mankai-crm' );
		return $result;
	}

	$actor_id = array_key_exists( 'actor_user_id', $args )
		? absint( $args['actor_user_id'] )
		: ( function_exists( 'get_current_user_id' ) ? absint( get_current_user_id() ) : 0 );
	$source   = sanitize_key( (string) ( $args['source'] ?? 'unknown' ) );
	if ( $actor_id ) {
		/* translators: %d: user ID */
		$who = sprintf( __( 'user #%d', 'mankai-crm' ), $actor_id );
	} else {
		$who = ( 'wp_cli' === $source ) ? 'WP-CLI' : __( 'system', 'mankai-crm' );
	}
	$title = sprintf(
		/* translators: 1: job ID, 2: queue name, 3: who retried */
		__( 'Background job #%1$d (%2$s) re-queued by %3$s', 'mankai-crm' ),
		$job_id,
		$result['queue'],
		$who
	);

	$logged = false;
	if ( function_exists( 'mankai_portal_log_activity' ) ) {
		$logged = (bool) mankai_portal_log_activity(
			array(
				'type'          => 'job_retried',
				'title'         => $title,
				'description'   => (string) $row['last_error'],
				'actor_type'    => $actor_id ? 'user' : 'system',
				'actor_user_id' => $actor_id,
				'metadata'      => array(
					'job_id'            => $job_id,
					'queue'             => $result['queue'],
					'entity_id'         => (int) $row['entity_id'],
					'previous_attempts' => (int) $row['attempts'],
					'max_attempts'      => (int) $row['max_attempts'],
					'previous_error'    => (string) $row['last_error'],
					'source'            => $source,
				),
			)
		);
	}
	if ( ! $logged ) {
		mankai_log( 'Mankai CRM: ' . $title . ' [' . $source . ']' );
	}

	$result['ok']      = true;
	$result['code']    = 'queued';
	$result['changed'] = true;
	$result['message'] = __( 'Job re-queued. It runs on the next queue pass.', 'mankai-crm' );
	return $result;
}
