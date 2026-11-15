<?php
/**
 * A booking held under a placeholder account is the guest's data too.
 *
 * A guest who books with an existing client's email waits under a placeholder account until that client confirms
 * (src/portal/booking-claim.php). Its session, payments, gift card and activity carry the placeholder's account number, not
 * the address the guest typed, so a WordPress export or erase request for that address would pass them by. The
 * placeholder keeps the typed address on its own key (_mankai_claim_email), so this finds it, and every Mankai
 * exporter and eraser then runs once more for the placeholder's own address (mankai_privacy_run()), as
 * for any client: its records are exported, or made anonymous the way a client's are.
 *
 * An erased placeholder stays a placeholder, with nothing in it about the guest or the client: it is still not listed,
 * not signed in and not mailed, and the studio's records of the booking still point at it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The placeholder accounts whose booking was made with this typed address.
 *
 * @param string $email Address on the request.
 * @return int[] Account ids.
 */
function mankai_privacy_held_placeholders( $email ) {
	mankai_privacy_load( 'subject.php' );
	$email = mankai_privacy_clean_email( $email );
	if ( '' === $email ) {
		return array();
	}
	$ids = (array) get_users(
		array(
			'meta_key'                    => '_mankai_claim_email', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the typed address is kept on its own key to be found by.
			'meta_value'                  => $email, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
			'fields'                      => 'ID',
			'number'                      => -1,
			'mankai_include_placeholders' => true,
		)
	);
	// A placeholder made before the typed address had its own key: read its claim once, and give it the key.
	$old = (array) get_users(
		array(
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- only the few placeholders that have no typed-address key yet.
			'meta_query'                  => array(
				'relation' => 'AND',
				array(
					'key'     => '_mankai_claim',
					'compare' => 'EXISTS',
				),
				array(
					'key'     => '_mankai_claim_email',
					'compare' => 'NOT EXISTS',
				),
			),
			'fields'                      => 'ID',
			'number'                      => -1,
			'mankai_include_placeholders' => true,
		)
	);
	foreach ( $old as $holder ) {
		$holder_id = is_object( $holder ) ? (int) $holder->ID : (int) $holder;
		$claim     = get_user_meta( $holder_id, '_mankai_claim', true );
		if ( ! is_array( $claim ) ) {
			continue;
		}
		$typed = mankai_privacy_clean_email( (string) ( $claim['email'] ?? '' ) );
		update_user_meta( $holder_id, '_mankai_claim_email', $typed );
		if ( $typed === $email ) {
			$ids[] = $holder_id;
		}
	}
	$ids = array_unique( array_map( static fn( $id ) => is_object( $id ) ? (int) $id->ID : (int) $id, $ids ) );
	// Whatever the user query handed back, only an account that holds this very address is this address's.
	return array_values(
		array_filter(
			$ids,
			static function ( $id ) use ( $email ) {
				return get_user_meta( $id, '_mankai_claim_email', true ) === $email;
			}
		)
	);
}

/**
 * The placeholder addresses to run the exporters and erasers for, besides the typed one.
 *
 * @param string $email Address on the request.
 * @return string[]
 */
function mankai_privacy_held_addresses( $email ) {
	$email = mankai_privacy_clean_email( $email );
	if ( '' === $email || mankai_privacy_is_placeholder_email( $email ) ) {
		return array();
	}
	$out = array();
	foreach ( mankai_privacy_held_placeholders( $email ) as $holder_id ) {
		$user = get_userdata( $holder_id );
		if ( $user && mankai_portal_user_is_unconfirmed_placeholder( $holder_id ) ) {
			$out[] = (string) $user->user_email;
		}
	}
	return $out;
}

/**
 * Put what an exporter or eraser answered for a placeholder with what it answered for the typed address.
 *
 * @param string              $kind Export or erase.
 * @param array<string,mixed> $base The answer for the typed address.
 * @param array<string,mixed> $more The answer for a placeholder's address.
 * @return array<string,mixed> Not done until both are; an export item both found is listed once.
 */
function mankai_privacy_merge_results( $kind, array $base, array $more ) {
	$base['done'] = ! empty( $base['done'] ) && ! empty( $more['done'] );
	if ( 'export' === $kind ) {
		$have = array();
		foreach ( (array) ( $base['data'] ?? array() ) as $item ) {
			$have[ (string) ( $item['group_id'] ?? '' ) . '|' . (string) ( $item['item_id'] ?? '' ) ] = true;
		}
		foreach ( (array) ( $more['data'] ?? array() ) as $item ) {
			$key = (string) ( $item['group_id'] ?? '' ) . '|' . (string) ( $item['item_id'] ?? '' );
			if ( empty( $have[ $key ] ) ) {
				$base['data'][] = $item;
				$have[ $key ]   = true;
			}
		}
		return $base;
	}
	$base['items_removed']  = ! empty( $base['items_removed'] ) || ! empty( $more['items_removed'] );
	$base['items_retained'] = ! empty( $base['items_retained'] ) || ! empty( $more['items_retained'] );
	$base['messages']       = array_values( array_unique( array_merge( (array) ( $base['messages'] ?? array() ), (array) ( $more['messages'] ?? array() ) ) ) );
	return $base;
}
