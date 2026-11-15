<?php
/**
 * The capabilities the plugin adds to roles and users carry the plugin's prefix (November 2026): a site that held the
 * old names (MANKAI_PORTAL_PREFIXED_OLD_CAPABILITIES) has them copied once. Whoever held an old capability is granted
 * the new one with the same value (allowed or denied). It can run again without changing anything.
 *
 * The old names stay on every role and user for this release (2026-11-12), so a site that has to go back to 1.1.6,
 * which checks only the old names, keeps its staff's access. A later release removes them (docs/BACKLOG.md).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option set once every role and user that held an old name holds the new one too. */
if ( ! defined( 'MANKAI_PORTAL_CAPABILITIES_MOVED_OPTION' ) ) {
	define( 'MANKAI_PORTAL_CAPABILITIES_MOVED_OPTION', 'mankai_capability_names_moved' );
}

/**
 * Give every role that holds an old capability name the new one too.
 *
 * @return int Roles changed.
 */
function mankai_portal_prefixed_capabilities_move_roles() {
	$changed = 0;
	foreach ( wp_roles()->role_objects as $role ) {
		$touched = false;
		foreach ( MANKAI_PORTAL_PREFIXED_OLD_CAPABILITIES as $old => $new ) {
			if ( ! isset( $role->capabilities[ $old ] ) ) {
				continue;
			}
			if ( ! isset( $role->capabilities[ $new ] ) ) {
				$role->add_cap( $new, (bool) $role->capabilities[ $old ] ); // A value already saved under the new name is newer and stays.
				$touched = true;
			}
			// The old name stays for this release (2026-11-12) so going back to 1.1.6 keeps access; removed in a later one.
		}
		$changed += $touched ? 1 : 0;
	}
	return $changed;
}

/**
 * Give the users that hold an old capability name themselves (outside a role) the new one too.
 *
 * @return int Users changed.
 */
function mankai_portal_prefixed_capabilities_move_users() {
	global $wpdb;
	$changed = 0;
	foreach ( MANKAI_PORTAL_PREFIXED_OLD_CAPABILITIES as $old => $new ) {
		$ids = get_users(
			array(
				'meta_key'     => $wpdb->get_blog_prefix() . 'capabilities', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-time move, only users holding the old name.
				'meta_value'   => '"' . $old . '"', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
				'meta_compare' => 'LIKE',
				'fields'       => 'ID',
			)
		);
		foreach ( $ids as $id ) {
			$user = new WP_User( (int) $id );
			if ( ! isset( $user->caps[ $old ] ) ) {
				continue;
			}
			if ( isset( $user->caps[ $new ] ) ) {
				continue; // Already copied; the old name stays for this release, as on the roles.
			}
			$user->add_cap( $new, (bool) $user->caps[ $old ] );
			++$changed;
		}
	}
	return $changed;
}

/**
 * Run the move once per site (a site that never held an old name just records that it is done).
 *
 * @return void
 */
function mankai_portal_prefixed_capabilities_move() {
	if ( get_option( MANKAI_PORTAL_CAPABILITIES_MOVED_OPTION ) ) {
		return;
	}
	mankai_portal_prefixed_capabilities_move_roles();
	mankai_portal_prefixed_capabilities_move_users();
	update_option( MANKAI_PORTAL_CAPABILITIES_MOVED_OPTION, '1', true );
}
add_action( 'init', 'mankai_portal_prefixed_capabilities_move', 1 );
