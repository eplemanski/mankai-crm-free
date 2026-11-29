<?php
/**
 * Moves an older site's data to the plugin's prefixed names, once (src/core/prefixed-names.php has the names).
 *
 * The quick part runs on the first request after the update, as the plugin's main file loads and before anything can
 * read or write a renamed name: the custom tables are renamed, then the options and transients, user and term meta,
 * the cron events and their schedules, and the folder taxonomy. A second request that arrives meanwhile waits for it
 * (a few seconds at most). The posts and their meta, which can be many, follow in batches on the next requests; until
 * they are done, reads keep finding what is still under an old name (src/core/stored-names-fallback.php).
 *
 * Where a renamed value was already written under its new name, the new one is newer and stays; the old one is
 * dropped. A table that exists under both names keeps its old copy beside the new one, untouched, and System health
 * says so. A new install has nothing to move and is marked done at once.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The quick part runs as the main file loads, before src/bootstrap.php: the batch claim it takes for the late keys
// (mankai_portal_prefixed_names_batch_lock_take()) has to be defined by then.
require_once __DIR__ . '/prefixed-names-batches.php';

/** Lock row while the quick part runs (an option, so add_option() makes taking it atomic). */
if ( ! defined( 'MANKAI_PORTAL_PREFIXED_NAMES_LOCK' ) ) {
	define( 'MANKAI_PORTAL_PREFIXED_NAMES_LOCK', 'mankai_prefixed_names_lock' );
}

/**
 * The move's state and report.
 *
 * @return array<string,mixed>
 */
function mankai_portal_prefixed_names_state() {
	$raw = get_option( MANKAI_PORTAL_PREFIXED_NAMES_OPTION, array() );
	return array_merge(
		array(
			'site'        => '',
			'state'       => '',
			'phase'       => 'quick',
			'key'         => '',
			'tables'      => 0,
			'tables_kept' => array(),
			'options'     => 0,
			'user_meta'   => 0,
			'term_meta'   => 0,
			'cron'        => 0,
			'terms'       => 0,
			'posts'       => 0,
			'post_meta'   => 0,
			'dropped'     => 0,
			'late'        => 0,
			'started'     => '',
			'finished'    => '',
		),
		is_array( $raw ) ? $raw : array()
	);
}

/**
 * Save the state.
 *
 * @param array<string,mixed> $state State.
 * @return void
 */
function mankai_portal_prefixed_names_save( array $state ) {
	update_option( MANKAI_PORTAL_PREFIXED_NAMES_OPTION, $state, true );
}

/**
 * Whether everything is moved (or there was nothing to move).
 *
 * @return bool
 */
function mankai_portal_prefixed_names_done() {
	return 'done' === mankai_portal_prefixed_names_state()['state'];
}

/**
 * Whether the quick part is behind us (options, tables and the rest already carry the new names).
 *
 * @return bool
 */
function mankai_portal_prefixed_names_quick_done() {
	$state = mankai_portal_prefixed_names_state();
	return 'done' === $state['state'] || 'quick' !== $state['phase'];
}

/**
 * The quick part, as the plugin loads: once per site, one runner at a time.
 *
 * @return void
 */
function mankai_portal_prefixed_names_quick() {
	if ( function_exists( 'wp_installing' ) && wp_installing() ) {
		return;
	}
	if ( mankai_portal_prefixed_names_quick_done() ) {
		mankai_portal_prefixed_names_late_keys();
		return;
	}
	if ( ! mankai_portal_prefixed_names_lock() ) {
		if ( get_option( MANKAI_PORTAL_PREFIXED_NAMES_LOCK ) ) {
			mankai_portal_prefixed_names_wait(); // Another request is moving the data right now.
		}
		return;
	}
	$GLOBALS['mankai_portal_stored_names_migrating'] = true;
	$state            = mankai_portal_prefixed_names_state();
	$state['started'] = current_time( 'mysql' );
	mankai_portal_prefixed_names_step_tables( $state );
	mankai_portal_prefixed_names_drop_old_licence_rows(); // Before the options move: these are removed, not renamed.
	$state['options']   += mankai_portal_prefixed_names_step_options();
	$state['user_meta'] += mankai_portal_prefixed_names_step_meta_table( 'usermeta', 'user_id', 'umeta_id' );
	$state['term_meta'] += mankai_portal_prefixed_names_step_meta_table( 'termmeta', 'term_id', 'meta_id' );
	$state['cron']      += mankai_portal_prefixed_names_step_cron();
	$state['terms']     += mankai_portal_prefixed_names_step_taxonomies();
	$moved               = $state['tables'] + $state['options'] + $state['user_meta'] + $state['term_meta'] + $state['cron'] + $state['terms'];
	$existing            = $moved > 0 || mankai_portal_prefixed_names_has_old_posts() || ( function_exists( 'mankai_portal_stored_names_state' ) && 'existing' === mankai_portal_stored_names_state()['site'] );
	$state['site']       = $existing ? 'existing' : 'fresh';
	$state['phase']      = $existing ? 'posts' : 'done';
	$state['state']      = $existing ? 'running' : 'done';
	$state['finished']   = $existing ? '' : current_time( 'mysql' );
	mankai_portal_prefixed_names_save( $state );
	delete_option( 'rewrite_rules' ); // The query variables changed: WordPress rebuilds the rules on this request.
	$GLOBALS['mankai_portal_stored_names_migrating'] = false;
	delete_option( MANKAI_PORTAL_PREFIXED_NAMES_LOCK );
}

/**
 * After the move has finished: the post meta keys added to it since (MANKAI_PORTAL_PREFIXED_LATE_POST_META) move
 * once, the same way as the rest. A post that already has a value under the new key keeps it. A site with very many
 * rows goes on with them on the next request.
 *
 * @return void
 */
function mankai_portal_prefixed_names_late_keys() {
	$state = mankai_portal_prefixed_names_state();
	$last  = max( array_keys( MANKAI_PORTAL_PREFIXED_LATE_POST_META ) );
	if ( 'done' !== $state['state'] || (int) $state['late'] >= $last || ! mankai_portal_prefixed_names_batch_lock_take() ) {
		return; // Nothing new, the move is still running (it takes the new keys with the rest), or another request is on it.
	}
	global $wpdb;
	$batches = 20;
	foreach ( MANKAI_PORTAL_PREFIXED_LATE_POST_META as $version => $keys ) {
		if ( $version <= (int) $state['late'] ) {
			continue;
		}
		foreach ( $keys as $old ) {
			do {
				$did                 = mankai_portal_prefixed_names_rename_meta_key( $wpdb->postmeta, 'post_id', 'meta_id', $old, 1000 );
				$state['post_meta'] += $did['renamed'];
				$state['dropped']   += $did['dropped'];
			} while ( $did['rows'] >= 1000 && --$batches > 0 );
			if ( $did['rows'] >= 1000 ) {
				mankai_portal_prefixed_names_save( $state ); // More rows than one request takes: the next one goes on.
				mankai_portal_prefixed_names_batch_lock_release();
				return;
			}
		}
		$state['late'] = $version;
	}
	mankai_portal_prefixed_names_save( $state );
	mankai_portal_prefixed_names_batch_lock_release();
}

/**
 * Take the lock (or take over one older than a minute, left by a request that died).
 *
 * @return bool
 */
function mankai_portal_prefixed_names_lock() {
	if ( add_option( MANKAI_PORTAL_PREFIXED_NAMES_LOCK, time(), '', false ) ) {
		return true;
	}
	$held = (int) get_option( MANKAI_PORTAL_PREFIXED_NAMES_LOCK, 0 );
	if ( $held > 0 && time() - $held > MINUTE_IN_SECONDS ) {
		update_option( MANKAI_PORTAL_PREFIXED_NAMES_LOCK, time(), false );
		return true;
	}
	return false;
}

/**
 * Another request is running the quick part: wait for it, a few seconds at most.
 *
 * @return void
 */
function mankai_portal_prefixed_names_wait() {
	$until = microtime( true ) + 8;
	while ( microtime( true ) < $until ) {
		usleep( 200000 );
		wp_cache_delete( MANKAI_PORTAL_PREFIXED_NAMES_OPTION, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		if ( mankai_portal_prefixed_names_quick_done() ) {
			return;
		}
	}
}

/**
 * Whether any post still has an old post type name.
 *
 * @return bool
 */
function mankai_portal_prefixed_names_has_old_posts() {
	global $wpdb;
	foreach ( array_keys( mankai_portal_prefixed_post_types() ) as $old ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one check per old type, once per site.
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s LIMIT 1", $old ) ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether a table exists.
 *
 * @param string $table Full table name.
 * @return bool
 */
function mankai_portal_prefixed_names_table_exists( $table ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check during the one-time move.
	return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
}

/**
 * Rename the custom tables. A new table that already exists empty (made by a request that ran ahead) gives way; one
 * that already holds rows keeps them, and the old table stays beside it, untouched.
 *
 * @param array<string,mixed> $state State (updated).
 * @return void
 */
function mankai_portal_prefixed_names_step_tables( array &$state ) {
	global $wpdb;
	foreach ( mankai_portal_prefixed_tables() as $old => $new ) {
		$from = $wpdb->prefix . $old;
		$to   = $wpdb->prefix . $new;
		if ( ! mankai_portal_prefixed_names_table_exists( $from ) ) {
			continue;
		}
		if ( mankai_portal_prefixed_names_table_exists( $to ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- counting the plugin's own table once.
			if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $to ) ) > 0 ) {
				$state['tables_kept'][] = $old;
				continue;
			}
			$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $to ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- an empty copy made ahead of the move.
		}
		if ( false !== $wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $from, $to ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- the one-time rename of the plugin's own table.
			++$state['tables'];
		}
	}
}

/**
 * Delete what an older release kept about a licence and about dismissed upsell cards, under the old names. They are
 * not moved to new names: the old licence layer stored them, and whatever still needs one writes it afresh.
 *
 * @return void
 */
function mankai_portal_prefixed_names_drop_old_licence_rows() {
	foreach ( array( 'cp_portal_license', 'cp_portal_license_key', 'cp_portal_license_grace_started', 'cp_portal_license_seen_valid', 'cp_portal_freemius_legacy_license_cleaned', 'cp_portal_dismissed_upsells' ) as $name ) {
		delete_option( $name );
	}
	delete_transient( 'cp_portal_lic_admin_check' );
	delete_site_transient( 'cp_portal_lic_admin_check' );
	delete_metadata( 'user', 0, 'cp_portal_dismissed_upsells', '', true );
}

/**
 * The new name of a stored option row ('' when it is not a renamed name).
 *
 * @param string $name Stored option name.
 * @return string
 */
function mankai_portal_prefixed_names_option_new( $name ) {
	foreach ( array( '_site_transient_timeout_', '_site_transient_', '_transient_timeout_', '_transient_', '' ) as $prefix ) {
		if ( '' === $prefix || 0 === strpos( $name, $prefix ) ) {
			$new = mankai_portal_prefixed_new_name( substr( $name, strlen( $prefix ) ) );
			if ( '' !== $new ) {
				return $prefix . $new;
			}
		}
	}
	return '';
}

/**
 * Rename the options and transients (site transients too). Returns how many rows changed name.
 *
 * @return int
 */
function mankai_portal_prefixed_names_step_options() {
	global $wpdb;
	// Every row that could hold an old name (cp_ or mk_ anywhere, since transients carry a prefix); the list decides.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the one-time move reads the options table once.
	$rows  = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", '%' . $wpdb->esc_like( 'cp_' ) . '%', '%' . $wpdb->esc_like( 'mk_' ) . '%' ) );
	$moved = 0;
	foreach ( $rows as $name ) {
		$name = (string) $name;
		$new  = mankai_portal_prefixed_names_option_new( $name );
		if ( '' === $new || $new === $name ) {
			continue;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time move of the plugin's own rows.
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $new ) ) ) {
			$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the old copy of a value already saved under the new name.
		} elseif ( $wpdb->update( $wpdb->options, array( 'option_name' => $new ), array( 'option_name' => $name ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the one-time rename.
			++$moved;
		}
		wp_cache_delete( $name, 'options' );
		wp_cache_delete( $new, 'options' );
	}
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );
	return $moved;
}

/**
 * Rename one meta table's renamed keys (user or term meta), for every object that has them. Returns rows renamed.
 *
 * @param string $table         usermeta or termmeta.
 * @param string $object_column Object ID column.
 * @param string $id_column     Row ID column.
 * @return int
 */
function mankai_portal_prefixed_names_step_meta_table( $table, $object_column, $id_column ) {
	global $wpdb;
	$moved = 0;
	foreach ( mankai_portal_prefixed_names_keys_present( $wpdb->$table ) as $old ) {
		$did    = mankai_portal_prefixed_names_rename_meta_key( $wpdb->$table, $object_column, $id_column, $old, PHP_INT_MAX );
		$moved += $did['renamed'];
	}
	return $moved;
}

/**
 * The old meta keys a meta table still holds.
 *
 * @param string $table Full table name.
 * @return string[]
 */
function mankai_portal_prefixed_names_keys_present( $table ) {
	global $wpdb;
	$like = array();
	foreach ( array( 'cp_', '_cp_', 'mk_', '_mk_' ) as $start ) {
		$like[] = $wpdb->esc_like( $start ) . '%';
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a core meta table, read once per move.
	$keys = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT meta_key FROM %i WHERE meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s', $table, $like[0], $like[1], $like[2], $like[3] ) );
	$keys = array_values(
		array_filter(
			array_map( 'strval', $keys ),
			static function ( $key ) {
				return '' !== mankai_portal_prefixed_new_name( $key );
			}
		)
	);
	sort( $keys );
	return $keys;
}

/**
 * Rename up to $limit rows of one old meta key. An object that already has the new key keeps it; its old row is the
 * older value and is dropped.
 *
 * @param string $table         Full meta table name.
 * @param string $object_column Object ID column.
 * @param string $id_column     Row ID column.
 * @param string $old           Old key.
 * @param int    $limit         Rows per batch.
 * @return array{renamed:int,dropped:int,rows:int}
 */
function mankai_portal_prefixed_names_rename_meta_key( $table, $object_column, $id_column, $old, $limit ) {
	global $wpdb;
	$new = mankai_portal_prefixed_new_name( $old );
	$out = array(
		'renamed' => 0,
		'dropped' => 0,
		'rows'    => 0,
	);
	if ( '' === $new ) {
		return $out;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a batch of the one-time move.
	$rows        = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT %i AS row_id, %i AS object_id FROM %i WHERE meta_key = %s ORDER BY %i LIMIT %d', $id_column, $object_column, $table, $old, $id_column, min( $limit, 100000 ) ), ARRAY_A );
	$out['rows'] = count( $rows );
	if ( ! $rows ) {
		return $out;
	}
	$objects = array_values( array_unique( array_map( 'absint', array_column( $rows, 'object_id' ) ) ) );
	$was     = ! empty( $GLOBALS['mankai_portal_stored_names_migrating'] );
	$GLOBALS['mankai_portal_stored_names_migrating'] = true; // This read must see the new key only, not the old one the reads made during the move also match.
	$has_new = array();
	foreach ( array_chunk( $objects, 500 ) as $chunk ) {
		$args = array_merge( array( $object_column, $table, $new, $object_column ), $chunk );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a batch of the one-time move.
		$found    = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT %i FROM %i WHERE meta_key = %s AND %i IN (' . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ')', $args ) );
		$has_new += array_flip( array_map( 'absint', $found ) );
	}
	$GLOBALS['mankai_portal_stored_names_migrating'] = $was;
	$rename = array();
	$drop   = array();
	foreach ( $rows as $row ) {
		if ( isset( $has_new[ absint( $row['object_id'] ) ] ) ) {
			$drop[] = absint( $row['row_id'] );
		} else {
			$rename[] = absint( $row['row_id'] );
		}
	}
	foreach ( array_chunk( $drop, 500 ) as $chunk ) {
		$args = array_merge( array( $table, $old, $id_column ), $chunk );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a batch of the one-time move.
		$out['dropped'] += (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key = %s AND %i IN (' . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ')', $args ) );
	}
	foreach ( array_chunk( $rename, 500 ) as $chunk ) {
		$args = array_merge( array( $table, $new, $old, $id_column ), $chunk );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a batch of the one-time move.
		$out['renamed'] += (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET meta_key = %s WHERE meta_key = %s AND %i IN (' . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ')', $args ) );
	}
	$group = array(
		'usermeta' => 'user_meta',
		'termmeta' => 'term_meta',
		'postmeta' => 'post_meta',
	);
	$short = substr( $table, strlen( $wpdb->prefix ) );
	foreach ( $objects as $object_id ) {
		wp_cache_delete( $object_id, $group[ $short ] ?? 'post_meta' );
	}
	return $out;
}

/**
 * Give the cron events with an old hook name, or an old schedule name, their new names. An event already scheduled
 * under the new hook with the same arguments keeps its place; the old one is dropped. Returns events changed.
 *
 * @return int
 */
function mankai_portal_prefixed_names_step_cron() {
	$crons = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();
	if ( ! is_array( $crons ) || ! $crons ) {
		return 0;
	}
	$names   = mankai_portal_prefixed_names();
	$changed = 0;
	$kept    = array();
	$id      = static function ( $time, $hook, $key, $event ) {
		// A repeating event is one per hook and arguments; a single event is one per time too.
		return ( is_array( $event ) && ! empty( $event['schedule'] ) ? '' : $time . '|' ) . $hook . '|' . $key;
	};
	foreach ( $crons as $time => $events ) {
		foreach ( (array) $events as $hook => $by_key ) {
			if ( ! isset( $names[ $hook ] ) ) {
				foreach ( (array) $by_key as $key => $event ) {
					$kept[ $id( $time, $hook, $key, $event ) ] = true;
				}
			}
		}
	}
	$out = array();
	foreach ( $crons as $time => $events ) {
		foreach ( (array) $events as $hook => $by_key ) {
			$new_hook = $names[ $hook ] ?? $hook;
			foreach ( (array) $by_key as $key => $event ) {
				if ( $new_hook !== $hook && isset( $kept[ $id( $time, $new_hook, $key, $event ) ] ) ) {
					++$changed;
					continue;
				}
				if ( is_array( $event ) && isset( $event['schedule'] ) && is_string( $event['schedule'] ) && isset( $names[ $event['schedule'] ] ) ) {
					$event['schedule'] = $names[ $event['schedule'] ];
					++$changed;
				} elseif ( $new_hook !== $hook ) {
					++$changed;
				}
				$kept[ $id( $time, $new_hook, $key, $event ) ] = true;
				$out[ $time ][ $new_hook ][ $key ]             = $event;
			}
		}
	}
	if ( $changed ) {
		ksort( $out );
		_set_cron_array( $out );
	}
	return $changed;
}

/**
 * Give the folder taxonomy's terms their new taxonomy name. Returns terms changed.
 *
 * @return int
 */
function mankai_portal_prefixed_names_step_taxonomies() {
	global $wpdb;
	$moved = 0;
	foreach ( mankai_portal_prefixed_taxonomies() as $old => $new ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the one-time rename of the plugin's own taxonomy.
		$terms = array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $old ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the one-time rename of the plugin's own taxonomy.
		$moved += (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->term_taxonomy} SET taxonomy = %s WHERE taxonomy = %s", $new, $old ) );
		if ( $terms && function_exists( 'clean_term_cache' ) ) {
			clean_term_cache( $terms, $new ); // A persistent object cache still holds the terms under the old taxonomy.
		}
	}
	if ( $moved && function_exists( 'wp_cache_set_last_changed' ) ) {
		wp_cache_set_last_changed( 'terms' );
	}
	return $moved;
}
