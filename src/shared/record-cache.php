<?php
/**
 * Warm WordPress's object cache for a batch of records in one go, so a loop over them reads
 * every post and meta value from memory instead of asking the database once per record.
 *
 * Priming never changes what a read returns, only how many queries it takes.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mankai_portal_prime_records' ) ) {
	/**
	 * Load these posts and all their meta into the cache, plus the posts they point at.
	 *
	 * @param int[]    $ids       Post IDs about to be read in a loop.
	 * @param string[] $link_keys Meta keys on those posts whose values are other post IDs (a payment's session, say).
	 * @return int[] The linked post IDs that were primed too.
	 */
	function mankai_portal_prime_records( array $ids, array $link_keys = array() ) {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( ! $ids || ! function_exists( '_prime_post_caches' ) ) {
			return array();
		}
		_prime_post_caches( $ids, false, true );

		$linked = array();
		foreach ( $link_keys as $key ) {
			foreach ( $ids as $id ) {
				$target = absint( get_post_meta( $id, (string) $key, true ) );
				if ( $target ) {
					$linked[ $target ] = $target;
				}
			}
		}
		$linked = array_values( array_diff( $linked, $ids ) );
		if ( $linked ) {
			_prime_post_caches( $linked, false, true );
		}
		return $linked;
	}
}

if ( ! function_exists( 'mankai_portal_prime_users' ) ) {
	/**
	 * Load these users and their meta into the cache.
	 *
	 * @param int[] $user_ids User IDs about to be read in a loop.
	 * @return void
	 */
	function mankai_portal_prime_users( array $user_ids ) {
		$user_ids = array_values( array_unique( array_filter( array_map( 'absint', $user_ids ) ) ) );
		if ( ! $user_ids ) {
			return;
		}
		if ( function_exists( 'cache_users' ) && function_exists( 'update_meta_cache' ) ) {
			cache_users( $user_ids );
			update_meta_cache( 'user', $user_ids );
		}
	}
}
