<?php
/**
 * Moves a site's records to the plugin's prefixed names, once (November 2026; core/stored-names.php has the names).
 *
 * On a site that had the plugin before, it runs in batches from the first requests after the update until it has
 * moved everything, then latches:
 *  1. the posts of the three renamed post types get their new post type;
 *  2. on the plugin's own records only (its post types, old and new names), each generic meta key K becomes
 *     mankai_K (_K becomes _mankai_K). Rows another plugin keeps under the same generic name, on its own posts,
 *     are never touched. When a record already has the new key (written after the update), the old row is the
 *     older value and is dropped;
 *  3. each of the plugin's clients gets mankai_phone from billing_phone or phone. Those two stay where they are:
 *     WooCommerce and other plugins keep their own data under the same names.
 * Then WordPress rebuilds its rewrite rules. A new install has nothing to move and is marked done at once.
 *
 * Until it is done, reads keep working on records it has not reached yet (src/core/stored-names-fallback.php).
 * What it did is listed under System health.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option holding the migration's state and what it did. */
if ( ! defined( 'MANKAI_PORTAL_STORED_NAMES_OPTION' ) ) {
	define( 'MANKAI_PORTAL_STORED_NAMES_OPTION', 'mankai_stored_names' );
}

/**
 * The migration's state and report.
 *
 * @return array{site:string,legacy_shortcodes:bool,state:string,phase:string,key:string,cursor:int,posts:int,meta:int,meta_dropped:int,phones:int,started:string,finished:string}
 */
function mankai_portal_stored_names_state() {
	$raw = get_option( MANKAI_PORTAL_STORED_NAMES_OPTION, array() );
	return array_merge(
		array(
			'site'              => '',
			'legacy_shortcodes' => false,
			'state'             => '',
			'phase'             => 'post_types',
			'key'               => '',
			'cursor'            => 0,
			'posts'             => 0,
			'meta'              => 0,
			'meta_dropped'      => 0,
			'phones'            => 0,
			'started'           => '',
			'finished'          => '',
		),
		is_array( $raw ) ? $raw : array()
	);
}

/**
 * Whether the move is finished (or there was nothing to move).
 *
 * @return bool
 */
function mankai_portal_stored_names_done() {
	return 'done' === mankai_portal_stored_names_state()['state'];
}

/**
 * Save the state.
 *
 * @param array<string,mixed> $state State.
 * @return void
 */
function mankai_portal_stored_names_save( array $state ) {
	update_option( MANKAI_PORTAL_STORED_NAMES_OPTION, $state, true );
}

/**
 * Decide, once, whether this site had the plugin before (and has records to move, and pages that may use the old
 * shortcode tags) or is a new install. Runs before anything on the request can make a new site look old: on
 * plugins_loaded ahead of everything else and first thing on activation.
 *
 * @return void
 */
function mankai_portal_stored_names_decide() {
	if ( ( function_exists( 'wp_installing' ) && wp_installing() ) || '' !== mankai_portal_stored_names_state()['site'] ) {
		return;
	}
	$existing = ( function_exists( 'mankai_portal_install_is_existing' ) && mankai_portal_install_is_existing() ) || mankai_portal_stored_names_has_legacy_posts();
	$state    = mankai_portal_stored_names_state();

	$state['site']              = $existing ? 'existing' : 'fresh';
	$state['legacy_shortcodes'] = $existing;
	$state['state']             = $existing ? 'running' : 'done';
	$state['phase']             = $existing ? 'post_types' : 'done';
	$state['started']           = current_time( 'mysql' );
	$state['finished']          = $existing ? '' : $state['started'];
	mankai_portal_stored_names_save( $state );
}
add_action( 'plugins_loaded', 'mankai_portal_stored_names_decide', 0 );

/**
 * Whether any post still has one of the renamed post types' old names.
 *
 * @return bool
 */
function mankai_portal_stored_names_has_legacy_posts() {
	global $wpdb;
	$old = array_keys( mankai_portal_renamed_post_types() );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one check, once per site.
	return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN (" . implode( ', ', array_fill( 0, count( $old ), '%s' ) ) . ') LIMIT 1', $old ) );
}

/**
 * Phase 1: give up to $limit posts of the renamed post types their new post type.
 *
 * @param array<string,mixed> $state State (updated).
 * @param int                 $limit Posts per batch.
 * @return bool True when the phase is finished.
 */
function mankai_portal_stored_names_step_post_types( array &$state, $limit ) {
	global $wpdb;
	foreach ( mankai_portal_renamed_post_types() as $old => $new ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a one-time batched move.
		$ids = array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s ORDER BY ID LIMIT %d", $old, $limit ) ) );
		if ( ! $ids ) {
			continue;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a one-time batched move.
		$moved           = (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_type = %s WHERE post_type = %s AND ID IN (" . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( $new, $old ), $ids ) ) );
		$state['posts'] += $moved;
		foreach ( $ids as $id ) {
			clean_post_cache( $id );
		}
		return false;
	}
	return true;
}

/**
 * The renamed meta keys that are still on the plugin's records, in a stable order.
 *
 * @return string[]
 */
function mankai_portal_stored_names_keys_left() {
	global $wpdb;
	$keys  = mankai_portal_renamed_meta_keys();
	$types = mankai_portal_stored_names_post_types();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one placeholder per key and per post type.
	$left = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT pm.meta_key FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key IN (" . implode( ', ', array_fill( 0, count( $keys ), '%s' ) ) . ') AND p.post_type IN (' . implode( ', ', array_fill( 0, count( $types ), '%s' ) ) . ')', array_merge( $keys, $types ) ) );
	sort( $left );
	return array_values( array_map( 'strval', $left ) );
}

/**
 * Rename up to $limit rows of one old meta key on the plugin's records. A record that already has the new key keeps
 * it: its old row is the older value and is dropped.
 *
 * @param string $old   Old generic key.
 * @param int    $limit Rows per batch.
 * @return array{renamed:int,dropped:int,rows:int}
 */
function mankai_portal_stored_names_rename_key_batch( $old, $limit ) {
	global $wpdb;
	$new   = mankai_portal_meta_key( $old );
	$types = mankai_portal_stored_names_post_types();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one placeholder per post type.
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT pm.meta_id, pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_type IN (" . implode( ', ', array_fill( 0, count( $types ), '%s' ) ) . ') ORDER BY pm.meta_id LIMIT %d', array_merge( array( $old ), $types, array( $limit ) ) ), ARRAY_A );
	$out  = array(
		'renamed' => 0,
		'dropped' => 0,
		'rows'    => count( $rows ),
	);
	if ( ! $rows ) {
		return $out;
	}
	$posts = array_values( array_unique( array_map( 'absint', array_column( $rows, 'post_id' ) ) ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one placeholder per post.
	$has_new = array_flip( array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN (" . implode( ', ', array_fill( 0, count( $posts ), '%d' ) ) . ')', array_merge( array( $new ), $posts ) ) ) ) );
	$rename  = array();
	$drop    = array();
	foreach ( $rows as $row ) {
		if ( isset( $has_new[ absint( $row['post_id'] ) ] ) ) {
			$drop[] = absint( $row['meta_id'] );
		} else {
			$rename[] = absint( $row['meta_id'] );
		}
	}
	if ( $drop ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one placeholder per row.
		$out['dropped'] = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_id IN (" . implode( ', ', array_fill( 0, count( $drop ), '%d' ) ) . ')', array_merge( array( $old ), $drop ) ) );
	}
	if ( $rename ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one placeholder per row.
		$out['renamed'] = (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_key = %s WHERE meta_key = %s AND meta_id IN (" . implode( ', ', array_fill( 0, count( $rename ), '%d' ) ) . ')', array_merge( array( $new, $old ), $rename ) ) );
	}
	foreach ( $posts as $post_id ) {
		wp_cache_delete( $post_id, 'post_meta' );
	}
	return $out;
}

/**
 * Phase 2: rename one batch of meta rows on the plugin's records.
 *
 * @param array<string,mixed> $state State (updated).
 * @param int                 $limit Rows per batch.
 * @return bool True when the phase is finished.
 */
function mankai_portal_stored_names_step_post_meta( array &$state, $limit ) {
	$left = mankai_portal_stored_names_keys_left();
	if ( ! $left ) {
		$state['key'] = '';
		return true;
	}
	$state['key']           = $left[0];
	$did                    = mankai_portal_stored_names_rename_key_batch( $left[0], $limit );
	$state['meta']         += $did['renamed'];
	$state['meta_dropped'] += $did['dropped'];
	return false;
}

/**
 * Phase 3: give the next clients (by user ID) mankai_phone from the number they had under a legacy key.
 *
 * A client is anyone a plugin record names as its client, or whom the Clients list has marked as one.
 *
 * @param array<string,mixed> $state State (updated).
 * @param int                 $limit Users per batch.
 * @return bool True when the phase is finished.
 */
function mankai_portal_stored_names_step_phones( array &$state, $limit ) {
	global $wpdb;
	$types = mankai_portal_stored_names_post_types();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one placeholder per post type.
	$users = array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare( "SELECT u.ID FROM {$wpdb->users} u WHERE u.ID > %d AND ( EXISTS ( SELECT 1 FROM {$wpdb->usermeta} um WHERE um.user_id = u.ID AND um.meta_key = 'mankai_portal_client_type' ) OR EXISTS ( SELECT 1 FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key IN ('mankai_client_user_id', 'client_user_id') AND pm.meta_value = u.ID AND p.post_type IN (" . implode( ', ', array_fill( 0, count( $types ), '%s' ) ) . ') ) ) ORDER BY u.ID LIMIT %d', array_merge( array( absint( $state['cursor'] ) ), $types, array( $limit ) ) ) ) );
	foreach ( $users as $user_id ) {
		$state['cursor'] = $user_id;
		if ( metadata_exists( 'user', $user_id, MANKAI_PORTAL_USER_PHONE_META ) ) {
			continue;
		}
		$phone = mankai_portal_user_phone( $user_id );
		if ( '' !== $phone ) {
			add_user_meta( $user_id, MANKAI_PORTAL_USER_PHONE_META, wp_slash( $phone ), true );
			++$state['phones'];
		}
	}
	return count( $users ) < $limit;
}

/**
 * Run batches until the move is done or $seconds have passed.
 *
 * @param float $seconds Time budget.
 * @return array<string,mixed> The state after the run.
 */
function mankai_portal_stored_names_run( $seconds ) {
	$state = mankai_portal_stored_names_state();
	$until = microtime( true ) + (float) $seconds;
	$GLOBALS['mankai_portal_stored_names_migrating'] = true;
	while ( 'done' !== $state['state'] && microtime( true ) < $until ) {
		if ( 'post_types' === $state['phase'] && mankai_portal_stored_names_step_post_types( $state, 500 ) ) {
			$state['phase'] = 'post_meta';
		} elseif ( 'post_meta' === $state['phase'] && mankai_portal_stored_names_step_post_meta( $state, 1000 ) ) {
			$state['phase']  = 'phones';
			$state['cursor'] = 0;
		} elseif ( 'phones' === $state['phase'] && mankai_portal_stored_names_step_phones( $state, 200 ) ) {
			$state['phase']    = 'done';
			$state['state']    = 'done';
			$state['finished'] = current_time( 'mysql' );
			delete_option( 'rewrite_rules' ); // WordPress rebuilds the rules on the next request.
			if ( function_exists( 'mankai_portal_delete_plugin_transients' ) ) {
				mankai_portal_delete_plugin_transients(); // Counts and lists cached while the move ran.
			}
		}
		mankai_portal_stored_names_save( $state );
	}
	if ( function_exists( 'wp_cache_set_last_changed' ) ) {
		wp_cache_set_last_changed( 'posts' ); // Post queries a persistent object cache holds were asked of the old rows.
	}
	$GLOBALS['mankai_portal_stored_names_migrating'] = false;
	return $state;
}

/**
 * Move a share of the records on this request: up to 20 seconds in cron, WP-CLI and the admin, 3 elsewhere, one
 * runner at a time.
 *
 * @return void
 */
function mankai_portal_stored_names_maybe_run() {
	if ( mankai_portal_stored_names_done() || ( function_exists( 'wp_installing' ) && wp_installing() ) || get_transient( 'mankai_stored_names_lock' ) ) {
		return;
	}
	set_transient( 'mankai_stored_names_lock', 1, MINUTE_IN_SECONDS );
	$long = ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) || ( defined( 'WP_CLI' ) && WP_CLI ) || is_admin();
	mankai_portal_stored_names_run( $long ? 20 : 3 );
	delete_transient( 'mankai_stored_names_lock' );
}
add_action( 'plugins_loaded', 'mankai_portal_stored_names_maybe_run', 0 );

/**
 * The move's row under System health.
 *
 * @param array<int,array<string,string>> $checks Health check rows.
 * @return array<int,array<string,string>>
 */
function mankai_portal_stored_names_health_row( $checks ) {
	$state = mankai_portal_stored_names_state();
	if ( 'fresh' === $state['site'] ) {
		$value = __( 'nothing to move: the plugin was installed with the new names', 'mankai-crm' );
	} else {
		$value = sprintf(
			/* translators: 1: records given a new post type, 2: meta values renamed, 3: client phone numbers copied, 4: date it finished or "still moving" */
			__( '%1$d records moved to the new post types, %2$d values renamed, %3$d client phone numbers copied; %4$s', 'mankai-crm' ),
			absint( $state['posts'] ),
			absint( $state['meta'] ),
			absint( $state['phones'] ),
			'done' === $state['state'] ? sprintf( /* translators: %s: date and time */ __( 'finished %s', 'mankai-crm' ), $state['finished'] ) : __( 'still moving', 'mankai-crm' )
		);
	}
	$checks[] = array(
		'id'     => 'stored_names',
		'label'  => __( 'Prefixed record names', 'mankai-crm' ),
		'status' => 'done' === $state['state'] ? 'ok' : 'warn',
		'value'  => $value,
		'detail' => sprintf(
			/* translators: 1: old value rows dropped because the record already had the new key, 2: the post type names */
			__( 'Session, payment and gallery records are now stored as %2$s, and the fields of every Mankai record carry the mankai_ prefix. %1$d old duplicate values were dropped because the record already had a newer one.', 'mankai-crm' ),
			absint( $state['meta_dropped'] ),
			implode( ', ', array_values( mankai_portal_renamed_post_types() ) )
		),
		'group'  => 'database',
	);
	return $checks;
}
add_filter( 'mankai_portal_health_checks', 'mankai_portal_stored_names_health_row' );
