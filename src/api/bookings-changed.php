<?php
/**
 * Which clients' bookings changed when, for `contacts.list` with `since` (abilities/contacts-list.php).
 *
 * A client's `booked_services` and `last_booking_at` change when a session of theirs is made, cancelled or brought
 * back, changes service, moves to another client, or is trashed or restored. Only the first gives the session a new
 * date; the others change its meta. So every such change stamps the client (both of them when a session moves) in
 * one option, `mankai_api_bookings_changed` (autoload off): `clients` (client id => Unix time of the latest change)
 * and `floor` (the newest change dropped to keep the list short: a `since` at or before it cannot be answered from
 * the list, so every client counts as changed).
 *
 * Read on every request: only hooks and small functions.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** How many clients the list keeps; the oldest changes are dropped past it. */
if ( ! defined( 'MANKAI_API_BOOKINGS_CHANGED_MAX' ) ) {
	define( 'MANKAI_API_BOOKINGS_CHANGED_MAX', 5000 );
}

/**
 * The stored list.
 *
 * @return array{floor:int,clients:array<int,int>}
 */
function mankai_api_bookings_changed() {
	$stored = get_option( 'mankai_api_bookings_changed', array() );
	$stored = is_array( $stored ) ? $stored : array();
	return array(
		'floor'   => (int) ( $stored['floor'] ?? 0 ),
		'clients' => is_array( $stored['clients'] ?? null ) ? array_map( 'intval', $stored['clients'] ) : array(),
	);
}

/**
 * Stamp a client's bookings as changed now.
 *
 * @param int $client_id Client account.
 * @return void
 */
function mankai_api_bookings_changed_mark( $client_id ) {
	$client_id = absint( $client_id );
	if ( ! $client_id ) {
		return;
	}
	$list                          = mankai_api_bookings_changed();
	$list['clients'][ $client_id ] = time();
	if ( count( $list['clients'] ) > (int) MANKAI_API_BOOKINGS_CHANGED_MAX ) {
		asort( $list['clients'] );
		$dropped         = array_slice( $list['clients'], 0, count( $list['clients'] ) - (int) MANKAI_API_BOOKINGS_CHANGED_MAX, true );
		$list['floor']   = max( $list['floor'], (int) max( $dropped ) );
		$list['clients'] = array_diff_key( $list['clients'], $dropped );
	}
	update_option( 'mankai_api_bookings_changed', $list, false );
}

/**
 * The clients whose bookings changed at or after a time: client id => true, or null when the list cannot tell (the
 * time is at or before a change it dropped).
 *
 * @param int $since Unix time.
 * @return array<int,true>|null
 */
function mankai_api_bookings_changed_since( $since ) {
	$list = mankai_api_bookings_changed();
	if ( $list['floor'] > 0 && (int) $since <= $list['floor'] ) {
		return null;
	}
	$out = array();
	foreach ( $list['clients'] as $client_id => $at ) {
		if ( (int) $at >= (int) $since ) {
			$out[ (int) $client_id ] = true;
		}
	}
	return $out;
}

/**
 * Whether a post is a session.
 *
 * @param int $post_id Post.
 * @return bool
 */
function mankai_api_bookings_is_session( $post_id ) {
	return defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === get_post_type( (int) $post_id );
}

/**
 * Before a session's client is changed or removed: the client it leaves (update_post_meta, delete_post_meta).
 *
 * @param mixed  $meta_id   Meta id(s).
 * @param int    $object_id Post.
 * @param string $meta_key  Meta key.
 * @return void
 */
function mankai_api_bookings_meta_before( $meta_id, $object_id, $meta_key ) {
	if ( 'mankai_client_user_id' === $meta_key && mankai_api_bookings_is_session( $object_id ) ) {
		mankai_api_bookings_changed_mark( (int) get_post_meta( (int) $object_id, 'mankai_client_user_id', true ) );
	}
}

/**
 * After a session's client, status or service is set or removed: its client now (added_, updated_, deleted_post_meta).
 *
 * @param mixed  $meta_id   Meta id(s).
 * @param int    $object_id Post.
 * @param string $meta_key  Meta key.
 * @return void
 */
function mankai_api_bookings_meta_after( $meta_id, $object_id, $meta_key ) {
	if ( in_array( $meta_key, array( 'mankai_client_user_id', 'mankai_session_status', 'mankai_session_type' ), true ) && mankai_api_bookings_is_session( $object_id ) ) {
		mankai_api_bookings_changed_mark( (int) get_post_meta( (int) $object_id, 'mankai_client_user_id', true ) );
	}
}

/**
 * A session trashed, restored or published: its client (transition_post_status).
 *
 * @param string $new_status New status.
 * @param string $old_status Old status.
 * @param mixed  $post       The post.
 * @return void
 */
function mankai_api_bookings_post_moved( $new_status, $old_status, $post ) {
	$id = is_object( $post ) && isset( $post->ID ) ? (int) $post->ID : 0;
	if ( $id && $new_status !== $old_status && ( 'publish' === $new_status || 'publish' === $old_status ) && mankai_api_bookings_is_session( $id ) ) {
		mankai_api_bookings_changed_mark( (int) get_post_meta( $id, 'mankai_client_user_id', true ) );
	}
}

add_action( 'update_post_meta', 'mankai_api_bookings_meta_before', 10, 3 );
add_action( 'delete_post_meta', 'mankai_api_bookings_meta_before', 10, 3 );
add_action( 'added_post_meta', 'mankai_api_bookings_meta_after', 10, 3 );
add_action( 'updated_post_meta', 'mankai_api_bookings_meta_after', 10, 3 );
add_action( 'deleted_post_meta', 'mankai_api_bookings_meta_after', 10, 3 );
add_action( 'transition_post_status', 'mankai_api_bookings_post_moved', 10, 3 );
