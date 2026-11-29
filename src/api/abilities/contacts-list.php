<?php
/**
 * Ability: everyone the studio can email, slim (`contacts.list`), for an app that builds audiences in the browser.
 *
 * One row per address: each client (a client account that is not a booking's held placeholder), each lead whose
 * address is not a client's (the newest lead of an address; a lead linked to a client goes with the client), and each
 * address known only from the consent log (`subscriber`: someone who signed up through an app's form, or was
 * imported). Leads automated mail made are left out. Clients come first, then leads (newest first), then subscribers.
 *
 * `version` is the time the list was read (UTC): sent back as `since`, only the rows changed since then come, where
 * changed means made, a lead touched, a consent change, the address stopped, or (a client) a session made, cancelled
 * or brought back, given another service, moved to or from them, trashed or restored (src/api/bookings-changed.php).
 *
 * `booked_services` (the session type keys of a client's sessions, newest first, cancelled ones left out) and
 * `last_booking_at` (when the newest of them was made, ISO UTC) come from the one query for the page's sessions;
 * `inquiry_at` (when the person first inquired: the oldest of the leads that go with the row, ISO UTC) from the leads
 * already read for the list. A lead's and a subscriber's bookings are empty (a booking makes a client account), and a
 * subscriber has no inquiry. The number of queries does not grow with the page.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register `contacts.list`.
 *
 * @return void
 */
function mankai_api_register_contacts_list_ability() {
	mankai_register_ability(
		'contacts.list',
		array(
			'label'            => __( 'Everyone the studio can email', 'mankai-crm' ),
			'description'      => __( 'Clients, leads and sign-up subscribers, one row per address, a page at a time (up to 2,000), slim: for building an audience. Each with tags, language, country, consent, whether email to it is stopped, session dates, the services they booked and when they last booked (`booked_services`, `last_booking_at`), and when they first inquired (`inquiry_at`). No notes, money or postal addresses. Send back the answer\'s `version` as `since` to get only those changed since. It changes nothing.', 'mankai-crm' ),
			'scope'            => 'clients.read',
			'input_schema'     => array(
				'properties' => array_merge(
					array(
						'since' => array(
							'type'    => 'string',
							'pattern' => mankai_api_iso_pattern(),
						),
					),
					mankai_api_paging_schema( 2000, 500 )
				),
			),
			'output_schema'    => array(
				'type'       => 'object',
				'required'   => array( 'version', 'total', 'page', 'contacts' ),
				'properties' => array(
					'version'  => array( 'type' => 'string' ),
					'total'    => array( 'type' => 'integer' ),
					'page'     => array( 'type' => 'integer' ),
					'contacts' => array(
						'type'  => 'array',
						'items' => mankai_api_contact_schema(),
					),
				),
			),
			'execute_callback' => 'mankai_api_contacts_list',
			'since'            => '1.1',
			'stability'        => 'preview',
		)
	);
}
add_action( 'mankai_api_init', 'mankai_api_register_contacts_list_ability', 5 );

/**
 * A contact, as `contacts.list` answers it.
 *
 * @return array<string,mixed>
 */
function mankai_api_contact_schema() {
	$text = array( 'type' => 'string' );
	$int  = array( 'type' => 'integer' );
	return array(
		'type'       => 'object',
		'required'   => array( 'key', 'kind', 'id', 'client_id', 'lead_id', 'email', 'status', 'consent', 'suppressed' ),
		'properties' => array(
			'key'               => $text,
			'kind'              => array(
				'type' => 'string',
				'enum' => array( 'client', 'lead', 'subscriber' ),
			),
			'id'                => $int,
			'client_id'         => $int,
			'lead_id'           => $int,
			'email'             => $text,
			'first_name'        => $text,
			'name'              => $text,
			'status'            => $text,
			'tags'              => mankai_api_string_list_schema(),
			'language'          => $text,
			'country'           => $text,
			'consent'           => array(
				'type' => 'string',
				'enum' => mankai_api_consent_values(),
			),
			'consent_basis'     => $text,
			'consent_at'        => $text,
			'suppressed'        => array( 'type' => 'boolean' ),
			'created'           => $text,
			'last_activity'     => $text,
			'sessions_total'    => $int,
			'last_session_date' => $text,
			'next_session_date' => $text,
			'booked_services'   => mankai_api_string_list_schema(),
			'last_booking_at'   => $text,
			'inquiry_at'        => $text,
		),
	);
}

/**
 * `contacts.list`.
 *
 * @param array<string,mixed> $input Clean input.
 * @return array<string,mixed>
 */
function mankai_api_contacts_list( array $input ) {
	$version = gmdate( 'Y-m-d\TH:i:s\Z' );
	$since   = (string) ( $input['since'] ?? '' );
	$rows    = mankai_api_contact_rows();
	if ( '' !== $since ) {
		$rows = mankai_api_contact_rows_since( $rows, mankai_api_since_time( $since ), $since );
	}
	return array(
		'version'  => $version,
		'total'    => count( $rows ),
		'page'     => (int) $input['page'],
		'contacts' => mankai_api_contact_cards( mankai_api_page_of( $rows, $input ) ),
	);
}

/**
 * A UTC `Y-m-d H:i:s` as a Unix time, 0 when none.
 *
 * @param mixed $gmt The time.
 * @return int
 */
function mankai_api_gmt_timestamp( $gmt ) {
	$iso = mankai_api_utc_time( is_string( $gmt ) ? $gmt : '' );
	return '' !== $iso ? (int) strtotime( $iso ) : 0;
}

/**
 * Every contact, as rows: `kind`, `id`, `email`, `lead_id`, `changed` and `inquired` (Unix times, 0 for none), and for
 * a subscriber its `first_name` and `created`.
 *
 * @return array<int,array<string,mixed>>
 */
function mankai_api_contact_rows() {
	$rows      = array();
	$by_email  = array();
	$by_client = array();
	foreach ( mankai_api_contact_clients() as $user ) {
		$email = strtolower( (string) $user->user_email );
		if ( '' === $email || isset( $by_email[ $email ] ) ) {
			continue;
		}
		$by_email[ $email ]           = count( $rows );
		$by_client[ (int) $user->ID ] = count( $rows );
		$rows[]                       = array(
			'kind'     => 'client',
			'id'       => (int) $user->ID,
			'email'    => (string) $user->user_email,
			'lead_id'  => 0,
			'changed'  => mankai_api_gmt_timestamp( (string) $user->user_registered ),
			'inquired' => 0,
		);
	}
	foreach ( mankai_api_contact_leads() as $lead ) {
		$at = $by_client[ $lead['client_id'] ] ?? $by_email[ strtolower( $lead['email'] ) ] ?? null;
		if ( null !== $at ) {
			$rows[ $at ]['lead_id']  = $rows[ $at ]['lead_id'] ? $rows[ $at ]['lead_id'] : $lead['id'];
			$rows[ $at ]['changed']  = max( $rows[ $at ]['changed'], $lead['changed'] );
			$rows[ $at ]['inquired'] = mankai_api_earliest( $rows[ $at ]['inquired'], $lead['created'] );
			continue;
		}
		if ( '' === $lead['email'] ) {
			continue;
		}
		$by_email[ strtolower( $lead['email'] ) ] = count( $rows );
		$rows[]                                   = array(
			'kind'     => 'lead',
			'id'       => $lead['id'],
			'email'    => $lead['email'],
			'lead_id'  => $lead['id'],
			'changed'  => $lead['changed'],
			'inquired' => $lead['created'],
		);
	}
	return mankai_api_contact_rows_add_subscribers( $rows, $by_email );
}

/**
 * The earlier of two Unix times, where 0 is none.
 *
 * @param int $a A time, or 0.
 * @param int $b A time, or 0.
 * @return int
 */
function mankai_api_earliest( $a, $b ) {
	$a = (int) $a;
	$b = (int) $b;
	return $a && $b ? min( $a, $b ) : max( $a, $b );
}

/**
 * The rows with the consent log's addresses: a change of consent counts for a client or lead with the address, and an
 * address nobody else has is a subscriber.
 *
 * @param array<int,array<string,mixed>> $rows     The client and lead rows.
 * @param array<string,int>              $by_email Lower-cased address => its row.
 * @return array<int,array<string,mixed>>
 */
function mankai_api_contact_rows_add_subscribers( array $rows, array $by_email ) {
	foreach ( mankai_api_consent_addresses() as $email => $known ) {
		if ( isset( $by_email[ $email ] ) ) {
			$rows[ $by_email[ $email ] ]['changed'] = max( $rows[ $by_email[ $email ] ]['changed'], $known['last_at'] );
			continue;
		}
		$rows[] = array(
			'kind'       => 'subscriber',
			'id'         => 0,
			'email'      => $known['email'],
			'lead_id'    => 0,
			'changed'    => $known['last_at'],
			'first_name' => $known['first_name'],
			'created'    => $known['first_at'],
		);
	}
	return $rows;
}

/**
 * Only the rows changed since a time: made or touched since, their address stopped since, or (a client) their bookings
 * changed since; every client when the bookings list cannot tell.
 *
 * @param array<int,array<string,mixed>> $rows      Every row.
 * @param int                            $since     The time, Unix.
 * @param string                         $since_iso The time as asked.
 * @return array<int,array<string,mixed>>
 */
function mankai_api_contact_rows_since( array $rows, $since, $since_iso ) {
	$stopped = mankai_api_addresses_stopped_since( $since_iso );
	$booked  = mankai_api_clients_booked_since( (int) $since );
	$moved   = function_exists( 'mankai_api_bookings_changed_since' ) ? mankai_api_bookings_changed_since( (int) $since ) : array();
	$out     = array();
	foreach ( $rows as $row ) {
		$booking = 'client' === $row['kind'] && ( null === $moved || isset( $booked[ (int) $row['id'] ] ) || isset( $moved[ (int) $row['id'] ] ) );
		if ( (int) $row['changed'] >= (int) $since || $booking || isset( $stopped[ strtolower( (string) $row['email'] ) ] ) ) {
			$out[] = $row;
		}
	}
	return $out;
}

/**
 * The clients with a session made since a time (their `booked_services` and `last_booking_at` may have changed), in
 * one query: client id => true.
 *
 * @param int $since The time, Unix.
 * @return array<int,true>
 */
function mankai_api_clients_booked_since( $since ) {
	$out = array();
	if ( $since < 1 || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
		return $out;
	}
	$sessions = get_posts(
		array(
			'post_type'              => MANKAI_PORTAL_SESSION_CPT,
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'date_query'             => array(
				array(
					'column'    => 'post_date_gmt',
					'after'     => gmdate( 'Y-m-d H:i:s', (int) $since ),
					'inclusive' => true,
				),
			),
		)
	);
	foreach ( (array) $sessions as $post ) {
		$client = $post instanceof WP_Post ? absint( get_post_meta( $post->ID, 'mankai_client_user_id', true ) ) : 0;
		if ( $client ) {
			$out[ $client ] = true;
		}
	}
	return $out;
}

/**
 * The addresses stopped since a time: lower-cased address => true.
 *
 * @param string $since_iso The time, ISO 8601.
 * @return array<string,true>
 */
function mankai_api_addresses_stopped_since( $since_iso ) {
	$out = array();
	if ( ! function_exists( 'mankai_suppression_rows' ) ) {
		return $out;
	}
	for ( $page = 1; $page <= 20; $page++ ) {
		$got  = mankai_suppression_rows(
			array(
				'since'    => (string) $since_iso,
				'page'     => $page,
				'per_page' => 1000,
			)
		);
		$rows = (array) ( $got['rows'] ?? array() );
		foreach ( $rows as $row ) {
			$out[ strtolower( (string) ( $row['email'] ?? '' ) ) ] = true;
		}
		if ( count( $rows ) < 1000 ) {
			break;
		}
	}
	return $out;
}

/**
 * The client accounts that are contacts, oldest first: client roles, never staff, never a booking's held placeholder.
 *
 * @return array<int,object> Each with `ID`, `user_email` and `user_registered`.
 */
function mankai_api_contact_clients() {
	$users = get_users(
		array(
			'role__in'           => mankai_api_client_roles(),
			'capability__not_in' => array( 'manage_options' ),
			'fields'             => array( 'ID', 'user_email', 'user_registered' ),
			'orderby'            => 'ID',
			'order'              => 'ASC',
			'number'             => -1,
			'meta_query'         => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- leaves out held placeholder accounts, one query for the whole list.
				array(
					'key'     => '_mankai_claim',
					'compare' => 'NOT EXISTS',
				),
			),
		)
	);
	return is_array( $users ) ? $users : array();
}

/**
 * Whether automated mail made a lead (an auto-reply or a mailer that wrote in): not a person to email.
 *
 * @param int $lead_id The lead.
 * @return bool
 */
function mankai_api_lead_is_automated( $lead_id ) {
	$why = get_post_meta( (int) $lead_id, '_mankai_automated_sender', true );
	return is_scalar( $why ) && '' !== (string) $why && '0' !== (string) $why;
}

/**
 * The leads that can be contacts, newest first: `id`, `email`, `client_id`, `changed` and `created` (Unix times).
 *
 * @return array<int,array{id:int,email:string,client_id:int,changed:int,created:int}>
 */
function mankai_api_contact_leads() {
	if ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) ) {
		return array();
	}
	$posts = get_posts(
		array(
			'post_type'              => MANKAI_PORTAL_LEAD_CPT,
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'orderby'                => 'ID',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		)
	);
	$out   = array();
	foreach ( (array) $posts as $post ) {
		if ( ! $post instanceof WP_Post || mankai_api_lead_is_automated( (int) $post->ID ) ) {
			continue;
		}
		$email  = sanitize_email( (string) get_post_meta( $post->ID, 'mankai_client_email', true ) );
		$client = absint( get_post_meta( $post->ID, 'mankai_client_user_id', true ) );
		if ( '' === $email && ! $client ) {
			continue;
		}
		$out[] = array(
			'id'        => (int) $post->ID,
			'email'     => $email,
			'client_id' => $client,
			'changed'   => mankai_api_gmt_timestamp( (string) ( $post->post_modified_gmt ?? '' ) ),
			'created'   => mankai_api_gmt_timestamp( (string) ( $post->post_date_gmt ?? '' ) ),
		);
	}
	return $out;
}

/**
 * The addresses in the consent log: lower-cased address => `email`, `first_name` (the name given on a sign-up form),
 * `first_at` and `last_at` (Unix times of its first and latest change).
 *
 * @return array<string,array{email:string,first_name:string,first_at:int,last_at:int}>
 */
function mankai_api_consent_addresses() {
	global $wpdb;
	if ( ! function_exists( 'mankai_consent_state' ) || ! is_object( $wpdb ) ) {
		return array();
	}
	$table = function_exists( 'mankai_consent_table' ) ? (string) mankai_consent_table() : $wpdb->prefix . 'mankai_consent';
	$ready = function_exists( 'mankai_consent_schema_ready' ) ? mankai_consent_schema_ready() : $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table; // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- is the consent log there yet.
	if ( ! $ready ) {
		return array();
	}
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT MAX(email) AS email, MAX(first_name) AS first_name, MIN(created_at) AS first_at, MAX(created_at) AS last_at FROM %i WHERE email <> %s GROUP BY email_hash', $table, '' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the consent log's addresses, for one page asked for.
	$out  = array();
	foreach ( (array) $rows as $row ) {
		$email = sanitize_email( (string) ( $row['email'] ?? '' ) );
		if ( '' === $email ) {
			continue;
		}
		$out[ strtolower( $email ) ] = array(
			'email'      => $email,
			'first_name' => sanitize_text_field( (string) ( $row['first_name'] ?? '' ) ),
			'first_at'   => mankai_api_gmt_timestamp( (string) ( $row['first_at'] ?? '' ) ),
			'last_at'    => mankai_api_gmt_timestamp( (string) ( $row['last_at'] ?? '' ) ),
		);
	}
	return $out;
}

/**
 * Sessions of some clients: client id => `total`, `last` (the latest day before today) and `next` (the first day from
 * today on that is still coming), the studio's days, `types` (session type key => when the newest of that type was
 * made, Unix) and `booked` (when the newest was made, Unix). Cancelled sessions count in the total only.
 *
 * @param int[] $client_ids The clients.
 * @return array<int,array{total:int,last:string,next:string,types:array<string,int>,booked:int}>
 */
function mankai_api_client_session_stats( array $client_ids ) {
	$out = array();
	if ( ! $client_ids || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
		return $out;
	}
	$today    = current_time( 'Y-m-d' );
	$sessions = get_posts(
		array(
			'post_type'              => MANKAI_PORTAL_SESSION_CPT,
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the sessions of one page of clients.
				array(
					'key'     => 'mankai_client_user_id',
					'value'   => array_values( array_map( 'intval', $client_ids ) ),
					'compare' => 'IN',
				),
			),
		)
	);
	foreach ( (array) $sessions as $post ) {
		$client = $post instanceof WP_Post ? absint( get_post_meta( $post->ID, 'mankai_client_user_id', true ) ) : 0;
		if ( ! $client ) {
			continue;
		}
		$out[ $client ] = mankai_api_session_stats_add( $out[ $client ] ?? array(), $post, $today );
	}
	return $out;
}

/**
 * One session counted into a client's stats.
 *
 * @param array<string,mixed> $stats The stats so far (empty at first).
 * @param WP_Post             $post  The session.
 * @param string              $today Today, the studio's day.
 * @return array{total:int,last:string,next:string,types:array<string,int>,booked:int}
 */
function mankai_api_session_stats_add( array $stats, $post, $today ) {
	$stats      = $stats + array(
		'total'  => 0,
		'last'   => '',
		'next'   => '',
		'types'  => array(),
		'booked' => 0,
	);
	$session_id = (int) $post->ID;
	$date       = substr( (string) get_post_meta( $session_id, 'mankai_session_date', true ), 0, 10 );
	$status     = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_status', true ) );
	++$stats['total'];
	if ( 'cancelled' === $status ) {
		return $stats;
	}
	$type            = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_type', true ) );
	$made            = mankai_api_gmt_timestamp( (string) ( $post->post_date_gmt ?? '' ) );
	$stats['booked'] = max( (int) $stats['booked'], $made );
	if ( '' !== $type ) {
		$stats['types'][ $type ] = max( (int) ( $stats['types'][ $type ] ?? 0 ), $made );
	}
	if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return $stats;
	}
	if ( $date < $today && $date > $stats['last'] ) {
		$stats['last'] = $date;
	}
	$coming = function_exists( 'mankai_portal_session_status_is_not_upcoming' ) ? ! mankai_portal_session_status_is_not_upcoming( $status ) : 'completed' !== $status;
	if ( $coming && $date >= $today && ( '' === $stats['next'] || $date < $stats['next'] ) ) {
		$stats['next'] = $date;
	}
	return $stats;
}

/**
 * One page of rows as contacts.
 *
 * @param array<int,array<string,mixed>> $rows The page's rows.
 * @return array<int,array<string,mixed>>
 */
function mankai_api_contact_cards( array $rows ) {
	$briefs  = mankai_api_consent_briefs( array_column( $rows, 'email' ) );
	$clients = array();
	foreach ( $rows as $row ) {
		if ( 'client' === $row['kind'] ) {
			$clients[] = (int) $row['id'];
		}
	}
	if ( $clients && function_exists( 'cache_users' ) ) {
		cache_users( $clients ); // The page's accounts and their meta (tags, language) in two queries.
	}
	$stats = mankai_api_client_session_stats( $clients );
	$cards = array();
	foreach ( $rows as $row ) {
		$brief = $briefs[ strtolower( (string) $row['email'] ) ] ?? mankai_api_consent_brief_of_state( array() );
		$card  = mankai_api_contact_card( $row, $brief, $stats );
		if ( null !== $card ) {
			$cards[] = $card;
		}
	}
	return $cards;
}

/**
 * One row as a contact, or null when its record went in the meantime.
 *
 * @param array<string,mixed>                                                         $row   The row.
 * @param array{consent:string,basis:string,at:string,country:string,suppressed:bool} $brief Its consent.
 * @param array<int,array{total:int,last:string,next:string}>                         $stats Sessions of the page's clients.
 * @return array<string,mixed>|null
 */
function mankai_api_contact_card( array $row, array $brief, array $stats ) {
	$base = array(
		'key'               => '',
		'kind'              => (string) $row['kind'],
		'id'                => (int) $row['id'],
		'client_id'         => 0,
		'lead_id'           => (int) $row['lead_id'],
		'email'             => (string) $row['email'],
		'first_name'        => '',
		'name'              => '',
		'status'            => '',
		'tags'              => array(),
		'language'          => '',
		'country'           => $brief['country'],
		'consent'           => $brief['consent'],
		'consent_basis'     => $brief['basis'],
		'consent_at'        => $brief['at'],
		'suppressed'        => $brief['suppressed'],
		'created'           => '',
		'last_activity'     => mankai_api_utc_time( (int) $row['changed'] ),
		'sessions_total'    => 0,
		'last_session_date' => '',
		'next_session_date' => '',
		'booked_services'   => array(),
		'last_booking_at'   => '',
		'inquiry_at'        => mankai_api_utc_time( (int) ( $row['inquired'] ?? 0 ) ),
	);
	if ( 'client' === $row['kind'] ) {
		$part = mankai_api_contact_client_part( $row, $stats[ (int) $row['id'] ] ?? array() );
	} elseif ( 'lead' === $row['kind'] ) {
		$part = mankai_api_contact_lead_part( $row );
	} else {
		$part = mankai_api_contact_subscriber_part( $row );
	}
	return null === $part ? null : array_merge( $base, $part );
}

/**
 * What a client row adds to its contact, or null when the account is gone.
 *
 * @param array<string,mixed> $row   The row.
 * @param array<string,mixed> $stats Its sessions (mankai_api_session_stats_add()), or empty.
 * @return array<string,mixed>|null
 */
function mankai_api_contact_client_part( array $row, array $stats ) {
	$user = get_userdata( (int) $row['id'] );
	if ( ! $user instanceof WP_User ) {
		return null;
	}
	$name  = mankai_api_client_name( (int) $user->ID );
	$first = sanitize_text_field( (string) $user->first_name );
	return array(
		'key'               => 'c' . (int) $user->ID,
		'client_id'         => (int) $user->ID,
		'first_name'        => '' !== $first ? $first : mankai_api_name_parts( $name )[0],
		'name'              => $name,
		'status'            => 'client',
		'tags'              => mankai_api_client_tag_list( (int) $user->ID ),
		'language'          => mankai_api_language_of( (int) $user->ID, (int) $row['lead_id'] )['locale'],
		'created'           => mankai_api_utc_time( (string) $user->user_registered ),
		'sessions_total'    => (int) ( $stats['total'] ?? 0 ),
		'last_session_date' => (string) ( $stats['last'] ?? '' ),
		'next_session_date' => (string) ( $stats['next'] ?? '' ),
		'booked_services'   => mankai_api_booked_services( (array) ( $stats['types'] ?? array() ) ),
		'last_booking_at'   => mankai_api_utc_time( (int) ( $stats['booked'] ?? 0 ) ),
	);
}

/**
 * The services a client booked, newest booking first.
 *
 * @param array<string,int> $types Session type key => when the newest of that type was made (Unix).
 * @return string[]
 */
function mankai_api_booked_services( array $types ) {
	arsort( $types );
	return array_values( array_map( 'strval', array_keys( $types ) ) );
}

/**
 * What a lead row adds to its contact, or null when the lead is gone.
 *
 * @param array<string,mixed> $row The row.
 * @return array<string,mixed>|null
 */
function mankai_api_contact_lead_part( array $row ) {
	$lead = function_exists( 'mankai_fb_get_lead' ) ? mankai_fb_get_lead( (int) $row['id'] ) : null;
	$post = get_post( (int) $row['id'] );
	if ( ! is_array( $lead ) || ! $post instanceof WP_Post ) {
		return null;
	}
	$name   = sanitize_text_field( (string) ( $lead['client_name'] ?? '' ) );
	$name   = '' !== $name ? $name : sanitize_text_field( (string) $post->post_title );
	$status = sanitize_key( (string) ( $lead['lead_status'] ?? '' ) );
	return array(
		'key'        => 'l' . (int) $row['id'],
		'first_name' => mankai_api_name_parts( $name )[0],
		'name'       => $name,
		'status'     => '' !== $status ? $status : 'new',
		'language'   => mankai_api_language_of( 0, (int) $row['id'] )['locale'],
		'created'    => mankai_api_utc_time( (string) ( $post->post_date_gmt ?? '' ) ),
	);
}

/**
 * What a subscriber row (an address known only from the consent log) adds to its contact.
 *
 * @param array<string,mixed> $row The row.
 * @return array<string,mixed>
 */
function mankai_api_contact_subscriber_part( array $row ) {
	$email = (string) $row['email'];
	$hash  = function_exists( 'mankai_consent_email_hash' ) ? (string) mankai_consent_email_hash( $email ) : hash( 'sha256', strtolower( trim( $email ) ) );
	return array(
		'key'        => 's' . substr( $hash, 0, 12 ),
		'first_name' => (string) ( $row['first_name'] ?? '' ),
		'name'       => (string) ( $row['first_name'] ?? '' ),
		'status'     => 'subscriber',
		'language'   => mankai_api_language_of( 0, 0 )['locale'],
		'created'    => mankai_api_utc_time( (int) ( $row['created'] ?? 0 ) ),
	);
}
