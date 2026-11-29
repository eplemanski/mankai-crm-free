<?php
/**
 * Connected apps: every add-on, outside service and AI assistant that uses the API, what it may touch, and who is
 * calling right now.
 *
 * A connection (one row of the `mankai_api_connections` option, never autoloaded):
 * - `id`: `addon-<slug>` for an add-on on this site, `app-<12 hex>` for one that signs in with a key.
 * - `kind`: `addon`, `service` or `assistant` (an AI assistant).
 * - `name`, `user_id` (the staff member it acts as: it never gets more than they have).
 * - `key`: the WordPress application password's id (uuid) it signs in with, for a service or an assistant.
 * - `status`: `pending` (asked, not approved: every call refused), `active`, `paused` (every call refused).
 * - `scopes` (granted), `requested` (what it asked for), `send_without_asking` (its messages to clients run
 *   without asking: permissions.php), `modes` (its own Automatic, Ask first or Off per area or ability),
 *   `limits` (its own limits: limits.php).
 * - `webhook_url` (https, where events go: webhooks.php) and `webhook_secret` (what they are signed with).
 * - `created`, `approved`, `last_used` (Unix times).
 *
 * Keys are WordPress's own application passwords: shown once, revocable, and also listed on the person's profile.
 * One a staff member created there and used before the studio approved it shows up here as asking to connect, with
 * nothing granted; anyone else's is refused.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The option the connections are kept in.
 *
 * @return string
 */
function mankai_api_connections_option() {
	return 'mankai_api_connections';
}

/**
 * Every connection, by id.
 *
 * @return array<string,array<string,mixed>>
 */
function mankai_api_connections() {
	$stored = get_option( mankai_api_connections_option(), array() );
	$out    = array();
	foreach ( is_array( $stored ) ? $stored : array() as $id => $row ) {
		if ( is_array( $row ) && is_string( $id ) && '' !== $id ) {
			$out[ $id ] = mankai_api_connection_shape( $id, $row );
		}
	}
	return $out;
}

/**
 * A stored connection with every field present and of its type.
 *
 * @param string              $id  Its id.
 * @param array<string,mixed> $row As stored.
 * @return array<string,mixed>
 */
function mankai_api_connection_shape( $id, array $row ) {
	$kind   = in_array( $row['kind'] ?? '', array( 'addon', 'service', 'assistant' ), true ) ? (string) $row['kind'] : 'service';
	$status = in_array( $row['status'] ?? '', array( 'pending', 'active', 'paused' ), true ) ? (string) $row['status'] : 'pending';
	return array(
		'id'                  => (string) $id,
		'kind'                => $kind,
		'name'                => sanitize_text_field( (string) ( $row['name'] ?? '' ) ),
		'user_id'             => absint( $row['user_id'] ?? 0 ),
		'key'                 => (string) ( $row['key'] ?? '' ),
		'status'              => $status,
		'scopes'              => mankai_api_clean_scopes( $row['scopes'] ?? array() ),
		'requested'           => mankai_api_clean_scopes( $row['requested'] ?? array() ),
		'send_without_asking' => ! empty( $row['send_without_asking'] ),
		'modes'               => function_exists( 'mankai_api_clean_modes' ) ? mankai_api_clean_modes( $row['modes'] ?? array() ) : array(),
		'limits'              => is_array( $row['limits'] ?? null ) ? array_map( 'absint', $row['limits'] ) : array(),
		'webhook_url'         => esc_url_raw( (string) ( $row['webhook_url'] ?? '' ), array( 'https' ) ),
		'webhook_secret'      => preg_replace( '/[^a-f0-9]/', '', (string) ( $row['webhook_secret'] ?? '' ) ),
		'created'             => absint( $row['created'] ?? 0 ),
		'approved'            => absint( $row['approved'] ?? 0 ),
		'last_used'           => absint( $row['last_used'] ?? 0 ),
	);
}

/**
 * One connection, or null.
 *
 * @param string $id Its id.
 * @return array<string,mixed>|null
 */
function mankai_api_connection( $id ) {
	return mankai_api_connections()[ (string) $id ] ?? null;
}

/**
 * Save a connection (added or changed).
 *
 * @param array<string,mixed> $connection The connection, with its id.
 * @return array<string,mixed> As saved.
 */
function mankai_api_connection_save( array $connection ) {
	$id         = (string) ( $connection['id'] ?? '' );
	$all        = mankai_api_connections();
	$is_new     = ! isset( $all[ $id ] );
	$all[ $id ] = mankai_api_connection_shape( $id, $connection );
	update_option( mankai_api_connections_option(), $all, false );
	if ( function_exists( 'mankai_api_webhooks_flag_refresh' ) ) {
		mankai_api_webhooks_flag_refresh( $all );
	}
	if ( $is_new && 'pending' === $all[ $id ]['status'] ) {
		/**
		 * Fires when an app nobody approved yet asks to connect (a key used for the first time, or an add-on that is
		 * not verified). It is listed under Settings > Connected apps, waiting.
		 *
		 * @param array<string,mixed> $connection The connection, pending.
		 */
		do_action( 'mankai_api_connection_asked', $all[ $id ] );
	}
	return $all[ $id ];
}

/**
 * Remove a connection, and the key it signs in with.
 *
 * @param string $id Its id.
 * @return bool Whether there was one.
 */
function mankai_api_connection_remove( $id ) {
	$all = mankai_api_connections();
	if ( ! isset( $all[ (string) $id ] ) ) {
		return false;
	}
	$row = $all[ (string) $id ];
	unset( $all[ (string) $id ] );
	update_option( mankai_api_connections_option(), $all, false );
	if ( function_exists( 'mankai_api_webhooks_flag_refresh' ) ) {
		mankai_api_webhooks_flag_refresh( $all );
	}
	if ( '' !== $row['key'] && $row['user_id'] && class_exists( 'WP_Application_Passwords' ) ) {
		WP_Application_Passwords::delete_application_password( $row['user_id'], $row['key'] );
	}
	return true;
}

/**
 * The connection a key signs in with, or null.
 *
 * @param string $key The application password's uuid.
 * @return array<string,mixed>|null
 */
function mankai_api_connection_by_key( $key ) {
	if ( '' === (string) $key ) {
		return null;
	}
	foreach ( mankai_api_connections() as $row ) {
		if ( $row['key'] === (string) $key ) {
			return $row;
		}
	}
	return null;
}

/**
 * A new connection that signs in with a key: the key is made now and returned once, never stored readable.
 *
 * @param string   $name    What the studio calls it.
 * @param string   $kind    `service` or `assistant`.
 * @param string[] $scopes  What it may touch.
 * @param int      $user_id The staff member it acts as.
 * @return array{connection:array<string,mixed>,password:string}|WP_Error
 */
function mankai_api_connection_create( $name, $kind, array $scopes, $user_id ) {
	if ( ! class_exists( 'WP_Application_Passwords' ) || ( function_exists( 'wp_is_application_passwords_available_for_user' ) && ! wp_is_application_passwords_available_for_user( get_userdata( (int) $user_id ) ) ) ) {
		return new WP_Error( 'mankai_api_keys_unavailable', __( 'This site cannot make keys: WordPress turns application passwords off on sites without HTTPS.', 'mankai-crm' ) );
	}
	$name = sanitize_text_field( (string) $name );
	/* translators: %s: the name the studio gave the connected app. */
	$made = WP_Application_Passwords::create_new_application_password( (int) $user_id, array( 'name' => sprintf( __( 'Mankai: %s', 'mankai-crm' ), $name ) ) );
	if ( is_wp_error( $made ) ) {
		return $made;
	}
	$now        = time();
	$connection = mankai_api_connection_save(
		array(
			'id'        => 'app-' . substr( md5( (string) $made[1]['uuid'] ), 0, 12 ),
			'kind'      => 'assistant' === $kind ? 'assistant' : 'service',
			'name'      => $name,
			'user_id'   => (int) $user_id,
			'key'       => (string) $made[1]['uuid'],
			'status'    => 'active',
			'scopes'    => $scopes,
			'requested' => $scopes,
			'created'   => $now,
			'approved'  => $now,
		)
	);
	return array(
		'connection' => $connection,
		'password'   => (string) $made[0],
	);
}

/**
 * The key this request signed in with: the application password's uuid, or ''.
 *
 * @return string
 */
function mankai_api_request_key() {
	/**
	 * Filters the key a request signed in with before WordPress is asked: a string answers, null asks WordPress.
	 *
	 * @param string|null $key Null.
	 */
	$key = apply_filters( 'mankai_api_pre_request_key', null );
	if ( is_string( $key ) ) {
		return $key;
	}
	return function_exists( 'rest_get_authenticated_app_password' ) ? (string) rest_get_authenticated_app_password() : '';
}

/**
 * Who is calling: Mankai's own code or a signed-in person (`site`), an add-on, or something that signed in with a
 * key. A key nobody approved is written down as asking to connect (so it shows on Connected apps) and refused.
 *
 * An add-on that declared itself on this request (mankai_api_register_addon(), addons.php) and calls mankai_api() from
 * PHP with its active connection acts as itself (`acts_as_itself`): it is the add-on's own code on the site (a
 * visitor's inquiry, the hourly tick), so its scopes decide and the person signed in, if anyone, is not asked
 * (run.php). Calls over REST, MCP or the Abilities bridge never do, and neither does a connection Mankai's own code
 * made without declaring an add-on (Pro's Workflows steps run as the staff member they act for, as before).
 *
 * @param array<string,mixed> $context The call's context (`connection`, `channel`).
 * @return array<string,mixed>|WP_Error `kind`, `connection` (or null), `scopes` (null: whatever the person may do),
 *                                      and `acts_as_itself` for an add-on's own call.
 */
function mankai_api_caller( array $context ) {
	$channel = (string) ( $context['channel'] ?? 'php' );
	if ( isset( $context['connection'] ) && '' !== (string) $context['connection'] ) {
		$caller = mankai_api_caller_from_connection( mankai_api_connection( 'addon-' . sanitize_key( (string) $context['connection'] ) ) );
		if ( is_array( $caller ) && 'addon' === $caller['kind'] && 'php' === $channel && mankai_api_addon_declared( (string) $context['connection'] ) ) {
			$caller['acts_as_itself'] = true;
		}
		return $caller;
	}
	$key = in_array( $channel, array( 'rest', 'wp-abilities', 'mcp' ), true ) ? mankai_api_request_key() : '';
	if ( '' !== $key ) {
		$found = mankai_api_connection_by_key( $key );
		if ( ! $found && ! current_user_can( 'manage_options' ) ) {
			// A connection acts as a staff member: anyone else's key could never be approved, and written down it
			// would only fill Connected apps and the studio's inbox (a client can make as many keys as they like).
			return mankai_api_caller_from_connection( null );
		}
		return mankai_api_caller_from_connection( $found ? $found : mankai_api_connection_ask( $key, $channel ) );
	}
	// Through WordPress's Abilities API without a key: an AI assistant run as the signed-in person (the MCP adapter
	// over WP-CLI). It may do what they may, with an assistant's limits.
	return array(
		'kind'       => in_array( $channel, array( 'wp-abilities', 'mcp' ), true ) ? 'assistant' : 'site',
		'connection' => null,
		'scopes'     => null,
	);
}

/**
 * The caller a connection makes, or the refusal when it may not call now.
 *
 * @param array<string,mixed>|null $connection The connection, or null when there is none.
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_caller_from_connection( $connection ) {
	if ( ! is_array( $connection ) ) {
		return new WP_Error( 'mankai_api_unknown_connection', __( 'This app is not connected to Mankai.', 'mankai-crm' ), array( 'status' => 403 ) );
	}
	if ( 'pending' === $connection['status'] ) {
		return new WP_Error( 'mankai_api_not_approved', __( 'The studio has not approved this app yet. It is listed under Settings > Connected apps.', 'mankai-crm' ), array( 'status' => 403 ) );
	}
	if ( 'paused' === $connection['status'] ) {
		return new WP_Error( 'mankai_api_paused', __( 'The studio has paused this app.', 'mankai-crm' ), array( 'status' => 403 ) );
	}
	if ( $connection['user_id'] && (int) get_current_user_id() !== $connection['user_id'] && 'addon' !== $connection['kind'] ) {
		return new WP_Error( 'mankai_api_wrong_user', __( 'This key belongs to another person.', 'mankai-crm' ), array( 'status' => 403 ) );
	}
	return array(
		'kind'       => $connection['kind'],
		'connection' => $connection,
		'scopes'     => $connection['scopes'],
	);
}

/**
 * A key nobody approved asked to connect: written down, with nothing granted, so the studio sees it.
 *
 * @param string $key     The application password's uuid.
 * @param string $channel The door it came through.
 * @return array<string,mixed>
 */
function mankai_api_connection_ask( $key, $channel ) {
	$user = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
	$name = '';
	if ( $user && class_exists( 'WP_Application_Passwords' ) ) {
		$item = WP_Application_Passwords::get_user_application_password( (int) $user->ID, $key );
		$name = is_array( $item ) ? (string) ( $item['name'] ?? '' ) : '';
	}
	return mankai_api_connection_save(
		array(
			'id'      => 'app-' . substr( md5( (string) $key ), 0, 12 ),
			'kind'    => in_array( $channel, array( 'wp-abilities', 'mcp' ), true ) ? 'assistant' : 'service',
			'name'    => '' !== $name ? $name : __( 'Unnamed app', 'mankai-crm' ),
			'user_id' => (int) get_current_user_id(),
			'key'     => (string) $key,
			'status'  => 'pending',
			'created' => time(),
		)
	);
}

/**
 * Note that a connection was used, at most every five minutes (each note is a write to the options table).
 *
 * @param array<string,mixed>|null $connection The connection, or null.
 * @return void
 */
function mankai_api_connection_touch( $connection ) {
	if ( ! is_array( $connection ) || time() - (int) $connection['last_used'] < 300 ) {
		return;
	}
	$connection['last_used'] = time();
	mankai_api_connection_save( $connection );
}
