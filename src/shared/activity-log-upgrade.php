<?php
/**
 * Activity log, version 2: gives a table from before it the new columns and keys, then fills
 * them in for the rows it already holds, a small batch at a time on cron.
 *
 * The backfill reads newest first, so the feeds fill from today backwards. It can stop at any
 * row and carry on from there, and a row it has done is never done twice: only rows whose kind
 * is still empty are read, and its place is kept after every batch.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_ACTIVITY_BACKFILL_BATCH' ) ) {
	define( 'MANKAI_PORTAL_ACTIVITY_BACKFILL_BATCH', 500 );
}

/**
 * Add what an existing table lacks, in two statements: every missing column in one, every
 * missing key in the other. dbDelta would run one statement for each (nine table passes on a
 * server that rebuilds for a new column); after this it finds nothing left to alter.
 *
 * @return array{columns:int,keys:int} What was added. Zeros when there is no table yet, or nothing is missing.
 */
function mankai_portal_activity_log_widen() {
	global $wpdb;

	$added = array(
		'columns' => 0,
		'keys'    => 0,
	);
	$table = mankai_portal_activity_log_table_name();
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $added;
	}

	$columns = array(
		'client_user_id' => 'bigint(20) unsigned NOT NULL DEFAULT 0',
		'object_type'    => "varchar(20) NOT NULL DEFAULT ''",
		'object_id'      => 'bigint(20) unsigned NOT NULL DEFAULT 0',
		'kind'           => "varchar(16) NOT NULL DEFAULT ''",
		'level'          => 'tinyint(3) unsigned NOT NULL DEFAULT 0',
	);
	$keys    = array(
		'created_id'     => '(created_at, id)',
		'level_created'  => '(level, created_at, id)',
		'client_created' => '(client_user_id, created_at)',
		'object_created' => '(object_type, object_id, created_at)',
	);

	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema statements on the plugin's own table, built from the fixed names and definitions above.
	$have = array_map( 'strtolower', (array) $wpdb->get_col( "SHOW COLUMNS FROM {$table}" ) );
	$add  = array();
	foreach ( $columns as $name => $definition ) {
		if ( ! in_array( $name, $have, true ) ) {
			$add[] = "ADD COLUMN {$name} {$definition}";
		}
	}
	if ( $add && false !== $wpdb->query( "ALTER TABLE {$table} " . implode( ', ', $add ) ) ) {
		$added['columns'] = count( $add );
	}

	$have = array_map( 'strtolower', (array) $wpdb->get_col( "SHOW INDEX FROM {$table}", 2 ) );
	$add  = array();
	foreach ( $keys as $name => $on ) {
		if ( ! in_array( $name, $have, true ) ) {
			$add[] = "ADD KEY {$name} {$on}";
		}
	}
	if ( $add && false !== $wpdb->query( "ALTER TABLE {$table} " . implode( ', ', $add ) ) ) {
		$added['keys'] = count( $add );
	}
	// phpcs:enable

	return $added;
}

/**
 * Where the backfill is.
 *
 * @return array{done:int,cursor:int,rows:int,views:int} cursor is the lowest row id done so far (0 before the first batch).
 */
function mankai_portal_activity_backfill_state() {
	$state = get_option( 'mankai_portal_activity_log_backfill', array() );
	$state = is_array( $state ) ? $state : array();
	return array(
		'done'   => (int) ( $state['done'] ?? 0 ),
		'cursor' => (int) ( $state['cursor'] ?? 0 ),
		'rows'   => (int) ( $state['rows'] ?? 0 ),
		'views'  => (int) ( $state['views'] ?? 0 ),
	);
}

/**
 * Start the backfill, or pick it up again: after the table reaches the current version, and on
 * the three-hourly maintenance tick in case a run was lost.
 *
 * @return void
 */
function mankai_portal_activity_backfill_start() {
	if ( ! mankai_portal_activity_log_schema_ready() ) {
		return;
	}
	if ( doing_action( 'mankai_portal_activity_log_installed' ) ) {
		// Installed again (an upgrade, a reactivation, a repaired table): look at every row once more.
		update_option( 'mankai_portal_activity_log_backfill', array( 'done' => 0 ), false );
	}
	$state = mankai_portal_activity_backfill_state();
	if ( $state['done'] || wp_next_scheduled( 'mankai_portal_activity_log_backfill' ) ) {
		return;
	}
	wp_schedule_single_event( time(), 'mankai_portal_activity_log_backfill' );
}

/**
 * One cron run: a few batches, then the next run if rows remain.
 *
 * @return void
 */
function mankai_portal_activity_backfill_cron() {
	$result = mankai_portal_activity_backfill_run( 15 );
	if ( ! $result['done'] && ! wp_next_scheduled( 'mankai_portal_activity_log_backfill' ) ) {
		wp_schedule_single_event( time() + 30, 'mankai_portal_activity_log_backfill' );
	}
}

/**
 * Backfill for up to a number of seconds, a batch at a time. Safe to run again at any point.
 *
 * @param int $seconds How long to keep taking batches.
 * @return array{done:bool,rows:int,batches:int,views:int,seconds:float} rows and batches are this run's.
 */
function mankai_portal_activity_backfill_run( $seconds = 15 ) {
	$out = array(
		'done'    => false,
		'rows'    => 0,
		'batches' => 0,
		'views'   => 0,
		'seconds' => 0.0,
	);
	if ( ! mankai_portal_activity_log_schema_ready() ) {
		return $out;
	}
	if ( function_exists( 'mankai_portal_lock_acquire' ) && ! mankai_portal_lock_acquire( 'mankai_portal_activity_backfill', 120 ) ) {
		return $out; // Another run has it.
	}

	$started = microtime( true );
	$state   = mankai_portal_activity_backfill_state();
	while ( ! $state['done'] && ( microtime( true ) - $started ) < max( 1, (int) $seconds ) ) {
		$before = $state['rows'];
		$state  = mankai_portal_activity_backfill_batch( $state );
		++$out['batches'];
		$out['rows'] += $state['rows'] - $before;
	}
	if ( function_exists( 'mankai_portal_lock_release' ) ) {
		mankai_portal_lock_release( 'mankai_portal_activity_backfill' );
	}

	$out['done']    = (bool) $state['done'];
	$out['views']   = $state['views'];
	$out['seconds'] = round( microtime( true ) - $started, 3 );
	return $out;
}

/**
 * One batch: the newest rows not yet filled in. When none are left, the quote views that
 * were never logged get their rows, and the backfill is done.
 *
 * @param array<string,int> $state mankai_portal_activity_backfill_state() result.
 * @return array<string,int> The state after the batch, already saved.
 */
function mankai_portal_activity_backfill_batch( array $state ) {
	global $wpdb;

	$table = mankai_portal_activity_log_table_name();
	$size  = max( 1, (int) MANKAI_PORTAL_ACTIVITY_BACKFILL_BATCH );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table, read once.
	$rows = $state['cursor'] > 0
		? $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE kind = '' AND id < %d ORDER BY id DESC LIMIT %d", $table, $state['cursor'], $size ), ARRAY_A )
		: $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE kind = '' ORDER BY id DESC LIMIT %d", $table, $size ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- as above.

	if ( empty( $rows ) ) {
		$state['views'] = mankai_portal_activity_backfill_quote_views();
		$state['done']  = 1;
	} else {
		if ( function_exists( 'mankai_portal_activity_feed_prime' ) ) {
			mankai_portal_activity_feed_prime( array_map( 'mankai_portal_activity_log_normalize_row', $rows ) );
		}
		foreach ( $rows as $row ) {
			mankai_portal_activity_backfill_row( $row );
			$state['cursor'] = (int) $row['id'];
			++$state['rows'];
		}
	}
	update_option( 'mankai_portal_activity_log_backfill', $state, false );
	return $state;
}

/**
 * Fill in one old row: who it is about, the record, its kind and level; and put right what
 * the old writers got wrong (a slug in the headline, an address in the details, a converted
 * lead's session in the wrong column, a client's own act logged as the system's).
 *
 * @param array<string,mixed> $row Raw row.
 * @return void
 */
function mankai_portal_activity_backfill_row( array $row ) {
	global $wpdb;

	$type    = sanitize_key( (string) ( $row['activity_type'] ?? '' ) );
	$session = absint( $row['session_id'] ?? 0 );
	$project = absint( $row['project_id'] ?? 0 );
	$stored  = json_decode( (string) ( $row['metadata'] ?? '' ), true );
	$stored  = is_array( $stored ) ? $stored : array();
	$meta    = mankai_portal_activity_scrub_metadata( $stored );
	$set     = array();

	if ( 'lead_converted' === $type && ! $session && $project && defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === get_post_type( $project ) ) {
		$session           = $project;
		$project           = 0;
		$set['session_id'] = $session;
		$set['project_id'] = 0;
	}
	if ( 'conversation_message_received' === $type && ! isset( $meta['author'] ) && function_exists( 'mankai_portal_activity_message_facts' ) ) {
		$facts = mankai_portal_activity_message_facts( absint( $meta['message_id'] ?? 0 ) );
		$meta  = array_filter(
			$meta + array(
				'author' => (string) ( $facts['author'] ?? '' ),
				'burst'  => absint( $facts['burst'] ?? 0 ),
				'note'   => 'note' === ( $facts['kind'] ?? '' ) ? 1 : 0,
			)
		);
	}
	if ( $meta !== $stored ) {
		$set['metadata'] = $meta ? wp_json_encode( $meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : null;
	}
	$was   = (string) ( $row['title'] ?? '' );
	$title = mankai_portal_activity_backfill_title( $type, $was, $meta, $session );
	if ( $title !== $was ) {
		$set['title'] = $title;
	}

	$refs  = mankai_portal_activity_refs( $type, $session, $project, $meta );
	$actor = sanitize_key( (string) ( $row['actor_type'] ?? 'system' ) );
	$wrote = sanitize_key( (string) ( $meta['author'] ?? '' ) );
	// A client's own act, whoever the request ran as: a gateway's payment, a visitor's booking or message.
	if ( 'system' === $actor && ( 'client' === $wrote || ( $refs['client_user_id'] && in_array( $type, mankai_portal_activity_client_types(), true ) ) ) ) {
		$actor                = 'client';
		$set['actor_type']    = 'client';
		$set['actor_user_id'] = (int) $refs['client_user_id'];
	}
	$info = mankai_portal_activity_type_info( $type, $meta, $actor );

	$set += array(
		'client_user_id' => (int) $refs['client_user_id'],
		'object_type'    => (string) $refs['object_type'],
		'object_id'      => (int) $refs['object_id'],
		'kind'           => '' !== $info['kind'] ? $info['kind'] : 'other',
		'level'          => (int) $info['level'],
	);
	$wpdb->update( mankai_portal_activity_log_table_name(), $set, array( 'id' => absint( $row['id'] ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
}

/**
 * An old row's headline with its raw slug or id replaced by words. Only a headline that still
 * ends in that slug is touched, so it matches whatever language it was first written in.
 *
 * @param string              $type       Activity type slug.
 * @param string              $title      Stored headline.
 * @param array<string,mixed> $meta       The row's details.
 * @param int                 $session_id The row's session.
 * @return string The headline to keep.
 */
function mankai_portal_activity_backfill_title( $type, $title, array $meta, $session_id ) {
	$slugs = array(
		'session_status_changed'      => 'status',
		'session_created'             => 'source',
		'refund_recorded'             => 'gateway',
		'document_signed'             => 'instance_id',
		'conversation_status_changed' => 'status',
		// Types nothing writes any more: their slugs become plain words.
		'project_status_changed'      => 'status',
		'project_created'             => 'source',
		'action_item_status_changed'  => 'status',
	);
	$slug  = isset( $slugs[ $type ] ) ? (string) ( $meta[ $slugs[ $type ] ] ?? '' ) : '';
	if ( '' === $slug || ! preg_match( '/[:(]\s*' . preg_quote( $slug, '/' ) . '\)?$/', $title, $found, PREG_OFFSET_CAPTURE ) ) {
		return $title;
	}
	$fresh = function_exists( 'mankai_portal_activity_stored_title' ) ? mankai_portal_activity_stored_title( $type, $meta, $session_id ) : '';
	if ( '' !== $fresh ) {
		return $fresh;
	}
	// "Project status: in_review" keeps its own wording, with the slug spelled out.
	$words = ucfirst( str_replace( array( '_', '-' ), ' ', $slug ) );
	return substr( $title, 0, (int) $found[0][1] ) . str_replace( $slug, $words, $found[0][0] );
}

/**
 * Quotes a client opened before views were logged: one row each, dated when they first
 * opened it. A quote that already has its row is skipped, so this can run again.
 *
 * @return int Rows added.
 */
function mankai_portal_activity_backfill_quote_views() {
	global $wpdb;
	if ( ! defined( 'MANKAI_QUOTE_CPT' ) ) {
		return 0;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table, read once.
	$logged = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT object_id FROM %i WHERE activity_type = 'quote_viewed' AND object_type = 'quote'", mankai_portal_activity_log_table_name() ) ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- every quote with a first view, in one read.
	$viewed = $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = 'mankai_viewed_at' AND m.meta_value <> '' AND p.post_type = %s", MANKAI_QUOTE_CPT ), ARRAY_A );
	$added  = 0;
	foreach ( (array) $viewed as $view ) {
		$quote_id = absint( $view['post_id'] );
		if ( ! $quote_id || in_array( $quote_id, $logged, true ) ) {
			continue;
		}
		$client   = absint( get_post_meta( $quote_id, 'mankai_client_user_id', true ) );
		$added   += mankai_portal_log_activity(
			array(
				'type'                        => 'quote_viewed',
				'title'                       => __( 'Quote opened by the client', 'mankai-crm' ),
				'metadata'                    => array( 'quote_id' => $quote_id ),
				'actor_type'                  => 'client',
				'actor_user_id'               => $client,
				'created_at'                  => (string) $view['meta_value'],
				'skip_activity_logged_action' => true,
			)
		) ? 1 : 0;
		$logged[] = $quote_id;
	}
	return $added;
}

add_action( 'mankai_portal_activity_log_installed', 'mankai_portal_activity_backfill_start' );
add_action( 'mankai_portal_webhook_cron', 'mankai_portal_activity_backfill_start' );
add_action( 'mankai_portal_activity_log_backfill', 'mankai_portal_activity_backfill_cron' );
