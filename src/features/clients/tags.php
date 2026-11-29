<?php
/**
 * Client tags: short labels the studio puts on a client ("wedding 2027", "VIP", "referral"), shown on the client's
 * screen and used to filter the Clients list. A connected app can add and remove them too (`clients.tag`).
 *
 * Kept as the client's user meta `mankai_client_tags`: a list of at most 20 tags, each 1 to 40 characters, kept in the
 * case first typed, and never two that differ only in case.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The meta key tags are kept in.
 *
 * @return string
 */
function mankai_client_tags_meta() {
	return 'mankai_client_tags';
}

/**
 * The most tags one client keeps.
 *
 * @return int
 */
function mankai_client_tags_max() {
	return 20;
}

/**
 * One tag as kept: plain text, single spaces, at most 40 characters, or ''.
 *
 * @param mixed $tag As given.
 * @return string
 */
function mankai_client_tag_clean( $tag ) {
	if ( ! is_scalar( $tag ) ) {
		return '';
	}
	$tag = trim( preg_replace( '/\s+/u', ' ', sanitize_text_field( (string) $tag ) ) );
	$tag = trim( $tag, " ,\t" );
	return function_exists( 'mb_substr' ) ? mb_substr( $tag, 0, 40 ) : substr( $tag, 0, 40 );
}

/**
 * The key two tags are compared by: lowercase.
 *
 * @param string $tag A clean tag.
 * @return string
 */
function mankai_client_tag_key( $tag ) {
	return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $tag ) : strtolower( (string) $tag );
}

/**
 * A list of tags as kept: clean, each once, at most 20.
 *
 * @param mixed $tags As given.
 * @return string[]
 */
function mankai_client_tags_clean( $tags ) {
	$out = array();
	foreach ( is_array( $tags ) ? $tags : array() as $tag ) {
		$tag = mankai_client_tag_clean( $tag );
		$key = mankai_client_tag_key( $tag );
		if ( '' !== $tag && ! isset( $out[ $key ] ) ) {
			$out[ $key ] = $tag;
		}
	}
	return array_slice( array_values( $out ), 0, mankai_client_tags_max() );
}

/**
 * A client's tags.
 *
 * @param int $client_id The client's user id.
 * @return string[]
 */
function mankai_client_tags( $client_id ) {
	return mankai_client_tags_clean( get_user_meta( (int) $client_id, mankai_client_tags_meta(), true ) );
}

/**
 * Add and remove a client's tags. A tag already there, or not there, is passed over; removing ignores case.
 *
 * @param int      $client_id The client's user id.
 * @param string[] $add       Tags to add.
 * @param string[] $remove    Tags to remove.
 * @return string[] The client's tags now.
 */
function mankai_client_tags_change( $client_id, array $add, array $remove = array() ) {
	$gone = array();
	foreach ( mankai_client_tags_clean( $remove ) as $tag ) {
		$gone[ mankai_client_tag_key( $tag ) ] = true;
	}
	$keep = array();
	foreach ( mankai_client_tags( $client_id ) as $tag ) {
		if ( ! isset( $gone[ mankai_client_tag_key( $tag ) ] ) ) {
			$keep[] = $tag;
		}
	}
	return mankai_client_tags_set( $client_id, array_merge( $keep, $add ) );
}

/**
 * Replace a client's tags.
 *
 * @param int   $client_id The client's user id.
 * @param mixed $tags      The tags.
 * @return string[] The tags as kept.
 */
function mankai_client_tags_set( $client_id, $tags ) {
	$tags = mankai_client_tags_clean( $tags );
	if ( array() === $tags ) {
		delete_user_meta( (int) $client_id, mankai_client_tags_meta() );
	} else {
		update_user_meta( (int) $client_id, mankai_client_tags_meta(), $tags );
	}
	mankai_client_tags_by_client( true );
	if ( function_exists( 'mankai_workspace_clients_invalidate_snapshot' ) ) {
		mankai_workspace_clients_invalidate_snapshot();
	}
	return $tags;
}

/**
 * Every tagged client's tags, read once a request (the Clients list's tag filter).
 *
 * @param bool $forget Forget what was read (after a change): the next call reads again.
 * @return array<int,string[]> Client id => tags.
 */
function mankai_client_tags_by_client( $forget = false ) {
	static $map = null;
	if ( $forget ) {
		$map = null;
		return array();
	}
	if ( null !== $map ) {
		return $map;
	}
	$map   = array();
	$found = get_users(
		array(
			'meta_key' => mankai_client_tags_meta(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only the tagged clients, read once a request when the list is filtered or its tags listed.
			'fields'   => 'all_with_meta',
			'number'   => 5000,
		)
	);
	foreach ( (array) $found as $user ) {
		$tags = is_object( $user ) ? mankai_client_tags( (int) $user->ID ) : array();
		if ( $tags ) {
			$map[ (int) $user->ID ] = $tags;
		}
	}
	return $map;
}

/**
 * Whether a client has a tag (case ignored).
 *
 * @param int    $client_id The client's user id.
 * @param string $tag       A clean tag.
 * @return bool
 */
function mankai_client_has_tag( $client_id, $tag ) {
	$key = mankai_client_tag_key( $tag );
	foreach ( mankai_client_tags_by_client()[ (int) $client_id ] ?? array() as $have ) {
		if ( mankai_client_tag_key( $have ) === $key ) {
			return true;
		}
	}
	return false;
}

/**
 * The studio's tags in use, A to Z, each in the case first met and with how many clients have it.
 *
 * @return array<int,array{tag:string,count:int}>
 */
function mankai_client_tags_in_use() {
	$all = array();
	foreach ( mankai_client_tags_by_client() as $tags ) {
		foreach ( $tags as $tag ) {
			$key = mankai_client_tag_key( $tag );
			if ( ! isset( $all[ $key ] ) ) {
				$all[ $key ] = array(
					'tag'   => $tag,
					'count' => 0,
				);
			}
			++$all[ $key ]['count'];
		}
	}
	ksort( $all, SORT_STRING );
	return array_values( $all );
}

/**
 * What a tag change would do, without doing it.
 *
 * @param int      $client_id The client's user id.
 * @param string[] $add       Tags to add.
 * @param string[] $remove    Tags to remove.
 * @return array{added:string[],removed:string[],tags:string[]}
 */
function mankai_client_tags_preview( $client_id, array $add, array $remove = array() ) {
	$before = mankai_client_tags( $client_id );
	$keys   = array_map( 'mankai_client_tag_key', $before );
	$gone   = array_map( 'mankai_client_tag_key', mankai_client_tags_clean( $remove ) );
	$after  = array();
	foreach ( $before as $tag ) {
		if ( ! in_array( mankai_client_tag_key( $tag ), $gone, true ) ) {
			$after[] = $tag;
		}
	}
	$after   = mankai_client_tags_clean( array_merge( $after, $add ) );
	$after_k = array_map( 'mankai_client_tag_key', $after );
	return array(
		'added'   => array_values(
			array_filter(
				$after,
				static function ( $tag ) use ( $keys ) {
					return ! in_array( mankai_client_tag_key( $tag ), $keys, true );
				}
			)
		),
		'removed' => array_values(
			array_filter(
				$before,
				static function ( $tag ) use ( $after_k ) {
					return ! in_array( mankai_client_tag_key( $tag ), $after_k, true );
				}
			)
		),
		'tags'    => $after,
	);
}
