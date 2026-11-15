<?php
/**
 * While a site is still moving its records to the prefixed names, reads keep finding the records the move has not
 * reached yet. Two moves use it: the generic names on the plugin's own records (core/stored-names-migration.php), and
 * the cp_/_cp_/_mk_ names and cp-* post types on any post (core/prefixed-names-migration.php).
 *
 * Active only until each move is done:
 *  - a read of a renamed key (get_post_meta() and friends) that finds nothing under the new name returns the value
 *    still stored under the old one, and a read of a whole record shows its old keys under the new names;
 *  - a write or delete of a renamed key first moves that record's old row to the new name, so the record never
 *    holds both, and an old value cannot come back after a newer one was saved or deleted;
 *  - a database read (SELECT) that names a new key or a new post type also matches the old name, so queries such as
 *    the payment ledger count every payment during the move.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hook the fallbacks in while the move is not finished.
 *
 * @return void
 */
function mankai_portal_stored_names_fallback_register() {
	if ( mankai_portal_stored_names_done() && mankai_portal_prefixed_names_settled() ) {
		return;
	}
	add_filter( 'get_post_metadata', 'mankai_portal_stored_names_read_fallback', 999, 4 );
	add_filter( 'add_post_metadata', 'mankai_portal_stored_names_touch_before_write', 1, 3 );
	add_filter( 'update_post_metadata', 'mankai_portal_stored_names_touch_before_write', 1, 3 );
	add_filter( 'delete_post_metadata', 'mankai_portal_stored_names_touch_before_write', 1, 3 );
	add_filter( 'query', 'mankai_portal_stored_names_widen_select', 1 );
}
add_action( 'plugins_loaded', 'mankai_portal_stored_names_fallback_register', 0 );

/**
 * Whether the move to the mankai_ prefix (src/core/prefixed-names-migration.php) has moved every post and its meta.
 *
 * @return bool
 */
function mankai_portal_prefixed_names_settled() {
	return ! function_exists( 'mankai_portal_prefixed_names_done' ) || mankai_portal_prefixed_names_done();
}

/**
 * The name a post meta key may still be stored under on this post: its cp_/_cp_/_mk_ name while that move runs, or
 * its generic name on one of the plugin's records while the first move runs. '' when there is none.
 *
 * @param string $meta_key  Key as the code asks for it.
 * @param int    $object_id Post ID.
 * @return string
 */
function mankai_portal_stored_names_old_key( $meta_key, $object_id ) {
	if ( ! mankai_portal_prefixed_names_settled() ) {
		$old = mankai_portal_prefixed_legacy_name( $meta_key );
		if ( '' !== $old ) {
			return $old;
		}
	}
	if ( mankai_portal_stored_names_done() ) {
		return '';
	}
	$old = mankai_portal_meta_legacy_key( $meta_key );
	return '' !== $old && mankai_portal_stored_names_is_record( $object_id ) ? $old : '';
}

/**
 * The key an old meta key is read under now ('' when it was never renamed).
 *
 * @param string $key       Stored key.
 * @param int    $object_id Post ID.
 * @return string
 */
function mankai_portal_stored_names_current_key( $key, $object_id ) {
	if ( ! mankai_portal_prefixed_names_settled() ) {
		$new = mankai_portal_prefixed_new_name( $key );
		if ( '' !== $new ) {
			return $new;
		}
	}
	if ( mankai_portal_stored_names_done() || ! mankai_portal_stored_names_is_record( $object_id ) ) {
		return '';
	}
	$new = mankai_portal_meta_key( $key );
	return $new !== $key ? $new : '';
}

/**
 * Whether a post is one of the plugin's records (under a current or an old post type name).
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function mankai_portal_stored_names_is_record( $post_id ) {
	static $types = null;
	if ( null === $types ) {
		$types = array_flip( mankai_portal_stored_names_post_types() );
	}
	$type = get_post_type( absint( $post_id ) );
	return is_string( $type ) && isset( $types[ $type ] );
}

/**
 * A post's meta as WordPress caches it (key => raw values).
 *
 * @param int $post_id Post ID.
 * @return array<string,array<int,string>>
 */
function mankai_portal_stored_names_meta_cache( $post_id ) {
	$cache = wp_cache_get( $post_id, 'post_meta' );
	if ( ! is_array( $cache ) ) {
		$all   = update_meta_cache( 'post', array( $post_id ) );
		$cache = $all[ $post_id ] ?? array();
	}
	return is_array( $cache ) ? $cache : array();
}

/**
 * The get_post_metadata filter: a renamed key's value from its old name, until the record is moved.
 *
 * @param mixed  $value     Short-circuit value (null to let WordPress read).
 * @param int    $object_id Post ID.
 * @param string $meta_key  Key ('' for all of the post's meta).
 * @param bool   $single    Single value wanted.
 * @return mixed
 */
function mankai_portal_stored_names_read_fallback( $value, $object_id, $meta_key, $single ) {
	if ( null !== $value || ! $object_id ) {
		return $value;
	}
	$meta_key = (string) $meta_key;
	$old      = '' === $meta_key ? '' : mankai_portal_stored_names_old_key( $meta_key, (int) $object_id );
	if ( '' !== $meta_key && '' === $old ) {
		return $value;
	}
	$cache = mankai_portal_stored_names_meta_cache( (int) $object_id );
	if ( '' !== $meta_key ) {
		if ( isset( $cache[ $meta_key ] ) || ! isset( $cache[ $old ] ) ) {
			return $value;
		}
		$values = array_map( 'maybe_unserialize', $cache[ $old ] );
		return $single ? array( $values[0] ) : $values;
	}
	$changed = false;
	foreach ( array_keys( $cache ) as $key ) {
		$new = mankai_portal_stored_names_current_key( (string) $key, (int) $object_id );
		if ( '' === $new ) {
			continue;
		}
		if ( ! isset( $cache[ $new ] ) ) {
			$cache[ $new ] = $cache[ $key ];
		}
		unset( $cache[ $key ] );
		$changed = true;
	}
	return $changed ? $cache : $value;
}

/**
 * Before a renamed key is written or deleted on a record, move that record's old row to the new name (or drop it,
 * when the record already has the new key). Never short-circuits the write itself.
 *
 * @param mixed  $check     Short-circuit value, passed through.
 * @param int    $object_id Post ID (0 for a delete across all posts).
 * @param string $meta_key  Key being written.
 * @return mixed
 */
function mankai_portal_stored_names_touch_before_write( $check, $object_id, $meta_key ) {
	$meta_key = (string) $meta_key;
	if ( null !== $check || ! $object_id || ! empty( $GLOBALS['mankai_portal_stored_names_migrating'] ) ) {
		return $check;
	}
	$old = mankai_portal_stored_names_old_key( $meta_key, (int) $object_id );
	if ( '' === $old ) {
		return $check;
	}
	$cache = mankai_portal_stored_names_meta_cache( (int) $object_id );
	if ( ! isset( $cache[ $old ] ) ) {
		return $check;
	}
	global $wpdb;
	$where = array(
		'post_id'  => (int) $object_id,
		'meta_key' => $old, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one record's row, by its primary lookup.
	);
	if ( isset( $cache[ $meta_key ] ) ) {
		$wpdb->delete( $wpdb->postmeta, $where ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- moving the record's own row; the cache is cleared below.
	} else {
		$wpdb->update( $wpdb->postmeta, array( 'meta_key' => $meta_key ), $where ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- moving the record's own row; the cache is cleared below.
	}
	wp_cache_delete( (int) $object_id, 'post_meta' );
	return $check;
}

/**
 * The query filter: a SELECT that names a new meta key or post type also matches the old name.
 *
 * @param string $query SQL.
 * @return string
 */
function mankai_portal_stored_names_widen_select( $query ) {
	if ( ! empty( $GLOBALS['mankai_portal_stored_names_migrating'] ) || false === strpos( $query, 'mankai_' ) || 0 !== stripos( ltrim( $query ), 'SELECT' ) ) {
		return $query;
	}
	$old_types = array();
	if ( ! mankai_portal_stored_names_done() ) {
		$old_types = array_flip( mankai_portal_renamed_post_types() );
	}
	if ( ! mankai_portal_prefixed_names_settled() ) {
		$old_types += array_flip( mankai_portal_prefixed_post_types() );
	}
	$widen = static function ( $name ) use ( $old_types ) {
		if ( isset( $old_types[ $name ] ) ) {
			return $old_types[ $name ];
		}
		$old = mankai_portal_prefixed_names_settled() ? '' : mankai_portal_prefixed_legacy_name( $name );
		if ( '' === $old && ! mankai_portal_stored_names_done() ) {
			$old = mankai_portal_meta_legacy_key( $name );
		}
		return $old;
	};
	// col = 'new'  ->  col IN ('new', 'old').
	$query = preg_replace_callback(
		"/([\\w.`]*(?:meta_key|post_type)`?)\\s*=\\s*'([a-z0-9_]+)'/i",
		static function ( $m ) use ( $widen ) {
			$old = $widen( $m[2] );
			return '' === $old ? $m[0] : $m[1] . " IN ('" . $m[2] . "', '" . $old . "')";
		},
		$query
	);
	// col IN ('a', 'new')  ->  col IN ('a', 'new', 'old').
	return preg_replace_callback(
		'/([\w.`]*(?:meta_key|post_type)`?\s+IN\s*\()([^)]*)\)/i',
		static function ( $m ) use ( $widen ) {
			$extra = array();
			if ( preg_match_all( "/'([a-z0-9_]+)'/i", $m[2], $names ) ) {
				foreach ( $names[1] as $name ) {
					$old = $widen( $name );
					if ( '' !== $old && false === strpos( $m[2], "'" . $old . "'" ) ) {
						$extra[] = "'" . $old . "'";
					}
				}
			}
			return $m[1] . $m[2] . ( $extra ? ', ' . implode( ', ', array_unique( $extra ) ) : '' ) . ')';
		},
		$query
	);
}
