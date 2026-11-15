<?php
/**
 * The batched part of the move to prefixed names (src/core/prefixed-names-migration.php): the posts of the renamed
 * post types get their new post type, then every post's renamed meta keys get their new names, a share on each
 * request until done. What it did is listed under System health.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Give up to $limit posts of a renamed post type their new post type.
 *
 * @param array<string,mixed> $state State (updated).
 * @param int                 $limit Posts per batch.
 * @return bool True when no post is left under an old post type.
 */
function mankai_portal_prefixed_names_step_posts( array &$state, $limit ) {
	global $wpdb;
	foreach ( mankai_portal_prefixed_post_types() as $old => $new ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a one-time batched move.
		$ids = array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s ORDER BY ID LIMIT %d", $old, $limit ) ) );
		if ( ! $ids ) {
			continue;
		}
		$in = implode( ', ', $ids );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is absint() post IDs.
		$state['posts'] += (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_type = %s WHERE post_type = %s AND ID IN ({$in})", $new, $old ) );
		foreach ( $ids as $id ) {
			clean_post_cache( $id );
		}
		return false;
	}
	return true;
}

/**
 * Rename one batch of post meta rows still under an old key, on any post.
 *
 * @param array<string,mixed> $state State (updated).
 * @param int                 $limit Rows per batch.
 * @return bool True when no old key is left.
 */
function mankai_portal_prefixed_names_step_post_meta( array &$state, $limit ) {
	global $wpdb;
	// The keys still to move are looked up once (one scan of the meta table), then taken one at a time.
	if ( ! isset( $state['keys'] ) || ! is_array( $state['keys'] ) ) {
		$state['keys'] = mankai_portal_prefixed_names_keys_present( $wpdb->postmeta );
	}
	if ( ! $state['keys'] ) {
		$state['key'] = '';
		unset( $state['keys'] );
		return true;
	}
	$state['key']        = (string) reset( $state['keys'] );
	$did                 = mankai_portal_prefixed_names_rename_meta_key( $wpdb->postmeta, 'post_id', 'meta_id', $state['key'], $limit );
	$state['post_meta'] += $did['renamed'];
	$state['dropped']   += $did['dropped'];
	if ( $did['rows'] < $limit ) {
		array_shift( $state['keys'] ); // This key is done.
	}
	return false;
}

/**
 * Run batches until the move is done or $seconds have passed.
 *
 * @param float $seconds Time budget.
 * @return array<string,mixed> The state after the run.
 */
function mankai_portal_prefixed_names_run( $seconds ) {
	$state = mankai_portal_prefixed_names_state();
	$until = microtime( true ) + (float) $seconds;
	$GLOBALS['mankai_portal_stored_names_migrating'] = true;
	while ( 'running' === $state['state'] && microtime( true ) < $until ) {
		if ( 'posts' === $state['phase'] && mankai_portal_prefixed_names_step_posts( $state, 500 ) ) {
			$state['phase'] = 'post_meta';
		} elseif ( 'post_meta' === $state['phase'] && mankai_portal_prefixed_names_step_post_meta( $state, 1000 ) ) {
			$state['phase']    = 'done';
			$state['state']    = 'done';
			$state['finished'] = current_time( 'mysql' );
			if ( function_exists( 'mankai_portal_delete_plugin_transients' ) ) {
				mankai_portal_delete_plugin_transients(); // Counts and lists cached while the move ran.
			}
		}
		mankai_portal_prefixed_names_save( $state );
	}
	if ( function_exists( 'wp_cache_set_last_changed' ) ) {
		wp_cache_set_last_changed( 'posts' ); // Post queries a persistent object cache holds were asked of the old rows.
	}
	$GLOBALS['mankai_portal_stored_names_migrating'] = false;
	return $state;
}

/**
 * Take the one-runner-at-a-time claim on the move's batches (atomic when the shared lock is loaded).
 *
 * @return bool True when this request may run a batch.
 */
function mankai_portal_prefixed_names_batch_lock_take() {
	if ( function_exists( 'mankai_portal_lock_acquire' ) ) {
		return mankai_portal_lock_acquire( 'mankai_prefixed_names_batch', MINUTE_IN_SECONDS );
	}
	if ( get_transient( 'mankai_prefixed_names_batch_lock' ) ) {
		return false;
	}
	set_transient( 'mankai_prefixed_names_batch_lock', 1, MINUTE_IN_SECONDS );
	return true;
}

/**
 * Give the batch claim back.
 *
 * @return void
 */
function mankai_portal_prefixed_names_batch_lock_release() {
	if ( function_exists( 'mankai_portal_lock_release' ) ) {
		mankai_portal_lock_release( 'mankai_prefixed_names_batch' );
		return;
	}
	delete_transient( 'mankai_prefixed_names_batch_lock' );
}

/**
 * Move a share of the posts on this request: up to 20 seconds in cron and WP-CLI (and for a signed-in site owner,
 * see mankai_portal_prefixed_names_run_for_staff()), 3 elsewhere, one runner at a time.
 *
 * @param bool|null $long Whether this request may use the long budget; null decides from cron and WP-CLI.
 * @return void
 */
function mankai_portal_prefixed_names_maybe_run( $long = null ) {
	if ( 'running' !== mankai_portal_prefixed_names_state()['state'] || ( function_exists( 'wp_installing' ) && wp_installing() ) || ! mankai_portal_prefixed_names_batch_lock_take() ) {
		return;
	}
	if ( ! is_bool( $long ) ) {
		$long = ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) || ( defined( 'WP_CLI' ) && WP_CLI );
	}
	mankai_portal_prefixed_names_run( $long ? 20 : 3 );
	mankai_portal_prefixed_names_batch_lock_release();
}
add_action( 'plugins_loaded', 'mankai_portal_prefixed_names_maybe_run', 0 );

/**
 * A signed-in site owner opening the admin gets the long budget (a visitor, or anyone logged out, never does).
 *
 * @return void
 */
function mankai_portal_prefixed_names_run_for_staff() {
	if ( current_user_can( 'manage_options' ) ) {
		mankai_portal_prefixed_names_maybe_run( true );
	}
}
add_action( 'admin_init', 'mankai_portal_prefixed_names_run_for_staff', 0 );

/**
 * The move's row under System health.
 *
 * @param array<int,array<string,string>> $checks Health check rows.
 * @return array<int,array<string,string>>
 */
function mankai_portal_prefixed_names_health_row( $checks ) {
	$state = mankai_portal_prefixed_names_state();
	if ( 'fresh' === $state['site'] ) {
		$value = __( 'nothing to move: the plugin was installed with its own prefix on every name', 'mankai-crm' );
	} else {
		$value = sprintf(
			/* translators: 1: tables renamed, 2: options and transients renamed, 3: user, term and post meta values renamed, 4: records given a new post type, 5: date it finished or "still moving" */
			__( '%1$d tables, %2$d options, %3$d stored values and %4$d records moved to the prefixed names; %5$s', 'mankai-crm' ),
			absint( $state['tables'] ),
			absint( $state['options'] ),
			absint( $state['user_meta'] ) + absint( $state['term_meta'] ) + absint( $state['post_meta'] ),
			absint( $state['posts'] ),
			'done' === $state['state'] ? sprintf( /* translators: %s: date and time */ __( 'finished %s', 'mankai-crm' ), $state['finished'] ) : __( 'still moving', 'mankai-crm' )
		);
	}
	$detail = sprintf(
		/* translators: 1: cron events renamed, 2: older duplicate values dropped */
		__( 'Every option, table, cron event, cookie and shortcode of the plugin now begins with mankai_ (%1$d scheduled events renamed; %2$d older duplicate values dropped where a newer one was saved under the new name).', 'mankai-crm' ),
		absint( $state['cron'] ),
		absint( $state['dropped'] )
	);
	if ( ! empty( $state['tables_kept'] ) ) {
		$detail .= ' ' . sprintf(
			/* translators: %s: table names */
			__( 'These tables already existed under their new name with rows in them, so the old copy was left beside them, untouched: %s.', 'mankai-crm' ),
			implode( ', ', array_map( 'sanitize_key', (array) $state['tables_kept'] ) )
		);
	}
	$checks[] = array(
		'id'     => 'prefixed_names',
		'label'  => __( 'Prefixed stored names', 'mankai-crm' ),
		'status' => 'done' === $state['state'] && empty( $state['tables_kept'] ) ? 'ok' : 'warn',
		'value'  => $value,
		'detail' => $detail,
		'group'  => 'database',
	);
	return $checks;
}
add_filter( 'mankai_portal_health_checks', 'mankai_portal_prefixed_names_health_row' );
