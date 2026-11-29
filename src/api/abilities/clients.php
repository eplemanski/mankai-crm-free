<?php
/**
 * Abilities: clients (`clients.find`, `clients.get`).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the client abilities.
 *
 * @return void
 */
function mankai_api_register_client_abilities() {
	mankai_register_ability(
		'clients.find',
		array(
			'label'            => __( 'Find clients', 'mankai-crm' ),
			'description'      => __( 'Clients whose name or email holds every word searched, best match first. Use it to turn a name the studio says ("Sarah", "the Johnsons") into a client id. It changes nothing.', 'mankai-crm' ),
			'scope'            => 'clients.read',
			'input_schema'     => array(
				'required'   => array( 'query' ),
				'properties' => array(
					'query' => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 100,
					),
					'limit' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 50,
						'default' => 10,
					),
				),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'clients' ),
				'properties' => array(
					'clients' => array(
						'type'  => 'array',
						'items' => mankai_api_client_schema(),
					),
				),
			),
			'execute_callback' => 'mankai_api_clients_find',
			'examples'         => array(
				array(
					'input'  => array( 'query' => 'sarah' ),
					'output' => array(
						'clients' => array(
							array(
								'id'    => 12,
								'name'  => 'Sarah Lee',
								'email' => 'sarah@example.com',
								'phone' => '',
							),
						),
					),
				),
			),
			'stability'        => 'stable',
		)
	);
	mankai_register_ability(
		'clients.get',
		array(
			'label'            => __( 'One client', 'mankai-crm' ),
			'description'      => __( 'One client by id: name, contact details, when they joined, their latest sessions, their tags, the language Mankai writes to them in, and their marketing email consent (subscribed, unsubscribed or none). Money is not in it. It changes nothing.', 'mankai-crm' ),
			'scope'            => 'clients.read',
			'input_schema'     => array(
				'required'   => array( 'client_id' ),
				'properties' => array(
					'client_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'id', 'name', 'email', 'sessions', 'sessions_total' ),
				'properties' => array_merge(
					mankai_api_client_schema()['properties'],
					array(
						'first_name'     => array( 'type' => 'string' ),
						'last_name'      => array( 'type' => 'string' ),
						'joined'         => array( 'type' => 'string' ),
						'sessions_total' => array( 'type' => 'integer' ),
						'sessions'       => array(
							'type'  => 'array',
							'items' => mankai_api_session_schema(),
						),
						'tags'           => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
						'language'       => array( 'type' => 'string' ),
						'consent'        => array(
							'type' => 'string',
							'enum' => array( 'subscribed', 'unsubscribed', 'none' ),
						),
					)
				),
			),
			'execute_callback' => 'mankai_api_clients_get',
			'stability'        => 'stable',
		)
	);
}
add_action( 'mankai_api_init', 'mankai_api_register_client_abilities', 5 );

/**
 * A client in a list.
 *
 * @return array<string,mixed>
 */
function mankai_api_client_schema() {
	return array(
		'type'       => 'object',
		'required'   => array( 'id', 'name', 'email' ),
		'properties' => array(
			'id'    => array( 'type' => 'integer' ),
			'name'  => array( 'type' => 'string' ),
			'email' => array( 'type' => 'string' ),
			'phone' => array( 'type' => 'string' ),
		),
	);
}

/**
 * The roles a client account has (the Clients directory's).
 *
 * @return string[]
 */
function mankai_api_client_roles() {
	if ( ! function_exists( 'mankai_admin_portal_get_client_directory_roles' ) && function_exists( 'mankai_portal_lazy_require' ) ) {
		mankai_portal_lazy_require( 'features/clients/users-page.php' );
	}
	if ( function_exists( 'mankai_admin_portal_get_client_directory_roles' ) ) {
		return mankai_admin_portal_get_client_directory_roles();
	}
	return array( 'subscriber', 'customer', 'client' );
}

/**
 * Whether a user is a client: one of the client roles, and not staff.
 *
 * @param WP_User $user The user.
 * @return bool
 */
function mankai_api_is_client( WP_User $user ) {
	return ! user_can( $user, 'manage_options' ) && (bool) array_intersect( (array) $user->roles, mankai_api_client_roles() );
}

/**
 * A client as a list shows them.
 *
 * @param WP_User $user The client.
 * @return array<string,mixed>
 */
function mankai_api_client_card( WP_User $user ) {
	return array(
		'id'    => (int) $user->ID,
		'name'  => mankai_api_client_name( (int) $user->ID ),
		'email' => (string) $user->user_email,
		'phone' => function_exists( 'mankai_portal_user_phone' ) ? (string) mankai_portal_user_phone( (int) $user->ID ) : '',
	);
}

/**
 * `clients.find`.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>
 */
function mankai_api_clients_find( array $input ) {
	$words = array_values( array_filter( preg_split( '/\s+/', strtolower( (string) $input['query'] ) ) ) );
	if ( ! $words ) {
		return array( 'clients' => array() );
	}
	$base  = array(
		'number'   => 100,
		'role__in' => mankai_api_client_roles(),
		'orderby'  => 'display_name',
	);
	$found = array_merge(
		get_users(
			$base + array(
				'search'         => '*' . $words[0] . '*',
				'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
			)
		),
		get_users(
			$base + array(
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one word the person typed, 100 users at most.
					'relation' => 'OR',
					array(
						'key'     => 'first_name',
						'value'   => $words[0],
						'compare' => 'LIKE',
					),
					array(
						'key'     => 'last_name',
						'value'   => $words[0],
						'compare' => 'LIKE',
					),
				),
			)
		)
	);
	return array( 'clients' => array_slice( mankai_api_rank_clients( $found, $words ), 0, (int) $input['limit'] ) );
}

/**
 * Keep the clients that hold every word, each once, those whose name starts with the first word first.
 *
 * @param WP_User[] $users Candidates.
 * @param string[]  $words The words searched.
 * @return array<int,array<string,mixed>>
 */
function mankai_api_rank_clients( array $users, array $words ) {
	$out = array();
	foreach ( $users as $user ) {
		if ( ! $user instanceof WP_User || isset( $out[ $user->ID ] ) || ! mankai_api_is_client( $user ) ) {
			continue;
		}
		$card = mankai_api_client_card( $user );
		$hay  = strtolower( $card['name'] . ' ' . $card['email'] . ' ' . $user->display_name );
		foreach ( $words as $word ) {
			if ( false === strpos( $hay, $word ) ) {
				continue 2;
			}
		}
		$card['_rank']    = 0 === strpos( strtolower( $card['name'] ), $words[0] ) ? 0 : 1;
		$out[ $user->ID ] = $card;
	}
	usort(
		$out,
		static function ( $a, $b ) {
			return array( $a['_rank'], $a['name'] ) <=> array( $b['_rank'], $b['name'] );
		}
	);
	return array_map(
		static function ( $card ) {
			unset( $card['_rank'] );
			return $card;
		},
		$out
	);
}

/**
 * `clients.get`.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_clients_get( array $input ) {
	$user = get_userdata( (int) $input['client_id'] );
	if ( ! $user instanceof WP_User || ! mankai_api_is_client( $user ) ) {
		return new WP_Error( 'mankai_api_not_found', __( 'There is no client with this id.', 'mankai-crm' ), array( 'status' => 404 ) );
	}
	$query    = new WP_Query(
		array(
			'post_type'      => MANKAI_PORTAL_SESSION_CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 10,
			'meta_key'       => 'mankai_client_user_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the client's sessions, ten at most.
			'meta_value'     => (int) $user->ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);
	$sessions = array();
	foreach ( $query->posts as $post ) {
		if ( $post instanceof WP_Post ) {
			$sessions[] = mankai_api_session_card( $post );
		}
	}
	return array_merge(
		mankai_api_client_card( $user ),
		array(
			'first_name'     => (string) $user->first_name,
			'last_name'      => (string) $user->last_name,
			'joined'         => substr( (string) $user->user_registered, 0, 10 ),
			'sessions_total' => (int) $query->found_posts,
			'sessions'       => $sessions,
			'tags'           => mankai_api_client_tag_list( (int) $user->ID ),
			'language'       => mankai_api_language_of( (int) $user->ID, mankai_api_lead_by_email( (string) $user->user_email ) )['locale'],
			'consent'        => mankai_api_consent_brief( (string) $user->user_email )['consent'],
		)
	);
}
