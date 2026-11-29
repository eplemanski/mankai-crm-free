<?php
/**
 * Abilities: sessions (`sessions.upcoming`, `sessions.get`, `sessions.recent`).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the session abilities.
 *
 * @return void
 */
function mankai_api_register_session_abilities() {
	mankai_register_ability(
		'sessions.upcoming',
		array(
			'label'            => __( 'Upcoming sessions', 'mankai-crm' ),
			'description'      => __( 'The studio\'s sessions in the next days, soonest first, without cancelled ones and those already shot. Use it to prepare the week or to answer "what is on tomorrow". Dates and times are the studio\'s own clock. It changes nothing.', 'mankai-crm' ),
			'scope'            => 'sessions.read',
			'input_schema'     => array(
				'properties' => array(
					'days'  => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 60,
						'default'     => 7,
						'description' => __( 'How many days ahead, today included.', 'mankai-crm' ),
					),
					'limit' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
						'default' => 20,
					),
				),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'from', 'to', 'total', 'sessions' ),
				'properties' => array(
					'from'     => array( 'type' => 'string' ),
					'to'       => array( 'type' => 'string' ),
					'total'    => array( 'type' => 'integer' ),
					'sessions' => array(
						'type'  => 'array',
						'items' => mankai_api_session_schema(),
					),
				),
			),
			'execute_callback' => 'mankai_api_sessions_upcoming',
			'stability'        => 'stable',
		)
	);
	mankai_register_ability(
		'sessions.get',
		array(
			'label'               => __( 'One session', 'mankai-crm' ),
			'description'         => __( 'One session by its id: when, where, what kind, its status and its client. Money is not in it. It changes nothing.', 'mankai-crm' ),
			'scope'               => 'sessions.read',
			'permission_callback' => 'mankai_api_session_allowed',
			'input_schema'        => array(
				'required'   => array( 'session_id' ),
				'properties' => array(
					'session_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
			),
			'output_schema'       => mankai_api_session_schema(),
			'execute_callback'    => 'mankai_api_sessions_get',
			'stability'           => 'stable',
		)
	);
}
add_action( 'mankai_api_init', 'mankai_api_register_session_abilities', 5 );

/**
 * A session as the API shows it.
 *
 * @return array<string,mixed>
 */
function mankai_api_session_schema() {
	$text = array( 'type' => 'string' );
	return array(
		'type'       => 'object',
		'required'   => array( 'id', 'title', 'date', 'time', 'status' ),
		'properties' => array(
			'id'               => array( 'type' => 'integer' ),
			'title'            => $text,
			'date'             => $text,
			'time'             => $text,
			'duration_minutes' => array( 'type' => 'integer' ),
			'status'           => $text,
			'status_label'     => $text,
			'type'             => $text,
			'type_label'       => $text,
			'location'         => $text,
			'client_id'        => array( 'type' => 'integer' ),
			'client_name'      => $text,
		),
	);
}

/**
 * Whether the person may open this session, and it is one (sessions.get's record check).
 *
 * @param array<string,mixed> $input Clean input.
 * @return bool
 */
function mankai_api_session_allowed( array $input ) {
	$id = (int) ( $input['session_id'] ?? 0 );
	if ( $id < 1 || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $id ) ) {
		return true; // Not one: sessions.get answers that it is not found.
	}
	return mankai_portal_user_can_staff_access_entity( get_current_user_id(), $id );
}

/**
 * A session post as the API shows it.
 *
 * @param WP_Post $post The session.
 * @return array<string,mixed>
 */
function mankai_api_session_card( WP_Post $post ) {
	$id        = (int) $post->ID;
	$date_raw  = get_post_meta( $id, 'mankai_session_date', true );
	$status    = sanitize_key( (string) get_post_meta( $id, 'mankai_session_status', true ) );
	$type      = sanitize_key( (string) get_post_meta( $id, 'mankai_session_type', true ) );
	$client_id = mankai_portal_get_project_owner( $id );
	return array(
		'id'               => $id,
		'title'            => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
		'date'             => mankai_portal_normalize_stored_civil_ymd( $date_raw ),
		'time'             => mankai_portal_normalize_stored_civil_hi( $date_raw, get_post_meta( $id, 'mankai_session_time', true ) ),
		'duration_minutes' => absint( get_post_meta( $id, 'mankai_session_duration', true ) ),
		'status'           => '' !== $status ? $status : 'booked',
		'status_label'     => '' !== $status ? mankai_get_session_status_label( $status ) : __( 'Booked', 'mankai-crm' ),
		'type'             => $type,
		'type_label'       => '' !== $type ? mankai_get_session_type_label( $type ) : '',
		'location'         => sanitize_text_field( (string) get_post_meta( $id, 'mankai_session_location', true ) ),
		'client_id'        => $client_id,
		'client_name'      => $client_id ? mankai_api_client_name( $client_id ) : '',
	);
}

/**
 * A client's name as the studio sees it, or ''.
 *
 * @param int $user_id The client's user id.
 * @return string
 */
function mankai_api_client_name( $user_id ) {
	$user = get_userdata( (int) $user_id );
	if ( ! $user ) {
		return '';
	}
	$name = function_exists( 'mankai_i18n_full_name' ) ? trim( (string) mankai_i18n_full_name( (string) $user->first_name, (string) $user->last_name ) ) : trim( $user->first_name . ' ' . $user->last_name );
	return '' !== $name ? $name : (string) $user->display_name;
}

/**
 * `sessions.upcoming`.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>
 */
function mankai_api_sessions_upcoming( array $input ) {
	$from  = current_time( 'Y-m-d' );
	$to    = gmdate( 'Y-m-d', (int) strtotime( $from . ' +' . ( (int) $input['days'] - 1 ) . ' days' ) );
	$cards = array();
	foreach ( mankai_cal_query_session_posts_for_range( $from, $to ) as $post ) {
		if ( ! $post instanceof WP_Post || ! mankai_portal_user_can_staff_access_entity( get_current_user_id(), (int) $post->ID ) ) {
			continue;
		}
		$card = mankai_api_session_card( $post );
		if ( '' === $card['date'] || $card['date'] < $from || $card['date'] > $to || mankai_portal_session_status_is_not_upcoming( $card['status'] ) ) {
			continue;
		}
		$cards[] = $card;
	}
	usort(
		$cards,
		static function ( $a, $b ) {
			return array( $a['date'], $a['time'], $a['id'] ) <=> array( $b['date'], $b['time'], $b['id'] );
		}
	);
	return array(
		'from'     => $from,
		'to'       => $to,
		'total'    => count( $cards ),
		'sessions' => array_slice( $cards, 0, (int) $input['limit'] ),
	);
}

/**
 * `sessions.get`.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_sessions_get( array $input ) {
	$post = get_post( (int) $input['session_id'] );
	if ( ! $post instanceof WP_Post || MANKAI_PORTAL_SESSION_CPT !== $post->post_type || 'trash' === $post->post_status ) {
		return new WP_Error( 'mankai_api_not_found', __( 'There is no session with this id.', 'mankai-crm' ), array( 'status' => 404 ) );
	}
	return mankai_api_session_card( $post );
}

/**
 * Register `sessions.recent`.
 *
 * @return void
 */
function mankai_api_register_recent_sessions_ability() {
	mankai_register_ability(
		'sessions.recent',
		array(
			'label'            => __( 'Recent sessions', 'mankai-crm' ),
			'description'      => __( 'The studio\'s sessions of the last days that took place, newest first, without cancelled ones and no-shows. Use it to follow up after a shoot or to find clients to ask for a review: `delivered_only` keeps those whose photos were delivered. Dates are the studio\'s own clock. It changes nothing.', 'mankai-crm' ),
			'scope'            => 'sessions.read',
			'input_schema'     => array(
				'properties' => array(
					'days'           => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 180,
						'default'     => 30,
						'description' => __( 'How many days back, today included.', 'mankai-crm' ),
					),
					'delivered_only' => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'limit'          => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
						'default' => 20,
					),
				),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'from', 'to', 'total', 'sessions' ),
				'properties' => array(
					'from'     => array( 'type' => 'string' ),
					'to'       => array( 'type' => 'string' ),
					'total'    => array( 'type' => 'integer' ),
					'sessions' => array(
						'type'  => 'array',
						'items' => mankai_api_session_schema(),
					),
				),
			),
			'execute_callback' => 'mankai_api_sessions_recent',
			'stability'        => 'preview',
		)
	);
}
add_action( 'mankai_api_init', 'mankai_api_register_recent_sessions_ability', 5 );

/**
 * `sessions.recent`.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>
 */
function mankai_api_sessions_recent( array $input ) {
	$to    = current_time( 'Y-m-d' );
	$from  = gmdate( 'Y-m-d', (int) strtotime( $to . ' -' . ( (int) $input['days'] - 1 ) . ' days' ) );
	$cards = array();
	foreach ( mankai_cal_query_session_posts_for_range( $from, $to ) as $post ) {
		if ( ! $post instanceof WP_Post || ! mankai_portal_user_can_staff_access_entity( get_current_user_id(), (int) $post->ID ) ) {
			continue;
		}
		$card   = mankai_api_session_card( $post );
		$status = mankai_portal_session_status_display_slug( $card['status'] );
		$closed = in_array( $status, array( 'cancelled', 'canceled', 'no_show' ), true )
			|| ( $card['date'] === $to && ! mankai_portal_session_status_is_not_upcoming( $status ) ); // Still ahead today.
		if ( '' === $card['date'] || $card['date'] < $from || $card['date'] > $to || $closed || ( ! empty( $input['delivered_only'] ) && 'delivered' !== $status ) ) {
			continue;
		}
		$cards[] = $card;
	}
	usort(
		$cards,
		static function ( $a, $b ) {
			return array( $b['date'], $b['time'], $b['id'] ) <=> array( $a['date'], $a['time'], $a['id'] );
		}
	);
	return array(
		'from'     => $from,
		'to'       => $to,
		'total'    => count( $cards ),
		'sessions' => array_slice( $cards, 0, (int) $input['limit'] ),
	);
}
