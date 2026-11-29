<?php
/**
 * Clients kept away from AI: a client the studio switched to "Keep away from AI" is never shown to an AI assistant,
 * whatever its permissions, and an assistant can change nothing about them.
 *
 * Kept as the client's user meta `mankai_keep_from_ai` ('1'). For an AI assistant, mankai_api_run():
 * - refuses a call whose input names such a client (`client_id`, or `id` in a `clients.*` ability) as not found;
 * - drops from what an ability answers every item that names such a client, at any depth, and answers a single
 *   record about one as not found.
 * Webhooks to an assistant leave out events about them (webhooks.php). Other apps, add-ons and staff are not affected.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The meta key the switch is kept in.
 *
 * @return string
 */
function mankai_api_keep_from_ai_meta() {
	return 'mankai_keep_from_ai';
}

/**
 * The ids of every client kept away from AI (read once a request).
 *
 * @param bool $fresh Read again (after a change).
 * @return array<int,true>
 */
function mankai_api_clients_kept_from_ai( $fresh = false ) {
	static $ids = null;
	if ( null !== $ids && ! $fresh ) {
		return $ids;
	}
	$ids   = array();
	$found = function_exists( 'get_users' ) ? get_users(
		array(
			'meta_key'   => mankai_api_keep_from_ai_meta(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a short list, read only when an AI assistant calls.
			'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
			'fields'     => 'ID',
			'number'     => 2000,
		)
	) : array();
	foreach ( (array) $found as $id ) {
		$ids[ (int) $id ] = true;
	}
	return $ids;
}

/**
 * Whether a client is kept away from AI.
 *
 * @param int $client_id The client's user id.
 * @return bool
 */
function mankai_api_client_kept_from_ai( $client_id ) {
	return isset( mankai_api_clients_kept_from_ai()[ (int) $client_id ] );
}

/**
 * Keep a client away from AI, or stop.
 *
 * @param int  $client_id The client's user id.
 * @param bool $keep      Keep away.
 * @return void
 */
function mankai_api_set_client_kept_from_ai( $client_id, $keep ) {
	if ( $keep ) {
		update_user_meta( (int) $client_id, mankai_api_keep_from_ai_meta(), '1' );
	} else {
		delete_user_meta( (int) $client_id, mankai_api_keep_from_ai_meta() );
	}
	mankai_api_clients_kept_from_ai( true );
}

/**
 * The client ids an ability's input or one answer item names.
 *
 * @param array<string,mixed> $item     Input or an answer item.
 * @param bool                $id_is_client Whether `id` is a client's id (a `clients.*` ability).
 * @return int[]
 */
function mankai_api_client_ids_named( array $item, $id_is_client ) {
	$ids = array();
	foreach ( array( 'client_id', 'user_id' ) as $key ) {
		if ( isset( $item[ $key ] ) && is_numeric( $item[ $key ] ) ) {
			$ids[] = (int) $item[ $key ];
		}
	}
	if ( $id_is_client && isset( $item['id'] ) && is_numeric( $item['id'] ) ) {
		$ids[] = (int) $item['id'];
	}
	return $ids;
}

/**
 * Whether an input or item names a client kept away from AI.
 *
 * @param array<string,mixed> $item         Input or an answer item.
 * @param bool                $id_is_client Whether `id` is a client's id.
 * @return bool
 */
function mankai_api_names_kept_client( array $item, $id_is_client ) {
	if ( array() === mankai_api_clients_kept_from_ai() ) {
		return false;
	}
	foreach ( mankai_api_client_ids_named( $item, $id_is_client ) as $id ) {
		if ( mankai_api_client_kept_from_ai( $id ) ) {
			return true;
		}
	}
	return false;
}

/**
 * An answer with every item about a kept client dropped, at any depth.
 *
 * @param mixed $value        The answer, or part of it.
 * @param bool  $id_is_client Whether `id` is a client's id.
 * @return mixed
 */
function mankai_api_scrub_kept_clients( $value, $id_is_client ) {
	if ( ! is_array( $value ) ) {
		return $value;
	}
	$list = array_keys( $value ) === range( 0, count( $value ) - 1 );
	$out  = array();
	foreach ( $value as $key => $item ) {
		if ( $list && is_array( $item ) && mankai_api_names_kept_client( $item, $id_is_client ) ) {
			continue;
		}
		$out[ $key ] = mankai_api_scrub_kept_clients( $item, $id_is_client );
	}
	return $list ? array_values( $out ) : $out;
}

/**
 * For an AI assistant: refuse a call about a kept client, or the answer with kept clients left out.
 *
 * @param array<string,mixed> $ability The ability.
 * @param array<string,mixed> $input   Clean input.
 * @param mixed               $result  What it answered, or null before it runs.
 * @return mixed|WP_Error
 */
function mankai_api_ai_privacy( array $ability, array $input, $result = null ) {
	$id_is_client = 0 === strpos( (string) $ability['name'], 'clients.' );
	$hidden       = new WP_Error( 'mankai_api_not_found', __( 'The record asked for is not there.', 'mankai-crm' ), array( 'status' => 404 ) );
	if ( null === $result ) {
		return mankai_api_names_kept_client( $input, $id_is_client ) ? $hidden : null;
	}
	if ( is_wp_error( $result ) || array() === mankai_api_clients_kept_from_ai() ) {
		return $result;
	}
	if ( is_array( $result ) && mankai_api_names_kept_client( $result, $id_is_client ) ) {
		return $hidden;
	}
	return mankai_api_scrub_kept_clients( $result, $id_is_client );
}

/**
 * The client a record belongs to, for a record named only by its kind and id (an Overview row, an event): a client
 * itself, a session, gallery or invoice (a gallery without one of its own goes by its session), a quote, or a
 * conversation. 0 when it has none or the kind is not one of these.
 *
 * @param string $type `client`, `session`, `gallery`, `invoice`, `quote` or `conversation`.
 * @param int    $id   The record's id.
 * @return int
 */
function mankai_api_record_client_id( $type, $id ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return 0;
	}
	switch ( (string) $type ) {
		case 'client':
			return $id;
		case 'session':
		case 'gallery':
		case 'invoice':
		case 'quote':
			// Read from the post itself, so it holds wherever the API runs (a queued webhook too), with the quotes
			// feature loaded or not.
			$owner = absint( get_post_meta( $id, 'mankai_client_user_id', true ) );
			return $owner || 'gallery' !== $type ? $owner : absint( get_post_meta( absint( get_post_meta( $id, 'mankai_session_id', true ) ), 'mankai_client_user_id', true ) );
		case 'conversation':
			$conversation = function_exists( 'mankai_conv_get' ) ? mankai_conv_get( $id ) : null;
			$contact      = is_array( $conversation ) && function_exists( 'mankai_contact_get' ) ? mankai_contact_get( absint( $conversation['contact_id'] ?? 0 ) ) : null;
			return is_array( $contact ) ? absint( $contact['wp_user_id'] ?? 0 ) : 0;
	}
	return 0;
}

/**
 * The client an ability's input is about: its `client_id`, else the client of the invoice, session or gallery it
 * names. 0 when it names none.
 *
 * @param array<string,mixed> $input Clean input.
 * @return int
 */
function mankai_api_input_client_id( array $input ) {
	if ( isset( $input['client_id'] ) && is_numeric( $input['client_id'] ) ) {
		return (int) $input['client_id'];
	}
	foreach ( array( 'invoice', 'session', 'gallery' ) as $type ) {
		if ( isset( $input[ $type . '_id' ] ) && is_numeric( $input[ $type . '_id' ] ) ) {
			return mankai_api_record_client_id( $type, (int) $input[ $type . '_id' ] );
		}
	}
	return 0;
}

/**
 * For an ability whose input names a record rather than a client (a session, an invoice): refuse an AI assistant when
 * the record's client is kept away from AI.
 *
 * @param int                 $client_id The record's client.
 * @param array<string,mixed> $context   The call's context.
 * @return WP_Error|null
 */
function mankai_api_record_hidden_from_ai( $client_id, array $context ) {
	if ( 'assistant' !== ( $context['caller']['kind'] ?? '' ) || ! mankai_api_client_kept_from_ai( (int) $client_id ) ) {
		return null;
	}
	return new WP_Error( 'mankai_api_not_found', __( 'The record asked for is not there.', 'mankai-crm' ), array( 'status' => 404 ) );
}
