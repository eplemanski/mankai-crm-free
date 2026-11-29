<?php
/**
 * The REST door, `/wp-json/mankai-crm/v2/`: the ability catalog for outside services and AI tools, on WordPress 6.4
 * and up (the Abilities bridge needs 6.9; this does not).
 *
 * - `GET  /`                  the API's version and what this caller can reach.
 * - `GET  /abilities`         the abilities this caller may run, as their definitions (no callbacks).
 * - `GET  /abilities/<name>`  one ability's definition.
 * - `POST /abilities/<name>`  run it. Body: `input` (object), `dry_run` (bool), `idempotency_key` (string; the
 *                             `Idempotency-Key` header works too). Answers `{ "result": ... }`, or
 *                             `{ "code", "message", "fields"?, "scope"? }` with the error's HTTP status.
 * - `GET  /events`            the events this caller may hear, with their payload schemas.
 *
 * Signing in: WordPress's own ways. An outside service uses an application password (a key from Connected apps);
 * a browser uses the cookie and the REST nonce WordPress already asks for. Each route's permission_callback decides
 * before anything runs: someone signed in, through a connection that may call now, and, for one ability, the
 * ability's own check for that caller (its scope, what AI assistants may do, and the WordPress capability it needs:
 * mankai_api_refusal()); the events list needs a site manager. mankai_api_run() checks all of it again, with the
 * record the input names, the same as for every other door.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The REST door's namespace.
 *
 * @return string
 */
function mankai_api_rest_namespace() {
	return 'mankai-crm/v2';
}

/**
 * Register the routes.
 *
 * @return void
 */
function mankai_api_rest_register() {
	$ns   = mankai_api_rest_namespace();
	$auth = 'mankai_api_rest_permission';
	register_rest_route(
		$ns,
		'/',
		array(
			'methods'             => 'GET',
			'callback'            => 'mankai_api_rest_index',
			'permission_callback' => $auth,
		)
	);
	register_rest_route(
		$ns,
		'/abilities',
		array(
			'methods'             => 'GET',
			'callback'            => 'mankai_api_rest_list',
			'permission_callback' => $auth,
		)
	);
	register_rest_route(
		$ns,
		'/abilities/(?P<name>[a-z0-9][a-z0-9./-]{2,110})',
		array(
			array(
				'methods'             => 'GET',
				'callback'            => 'mankai_api_rest_show',
				'permission_callback' => 'mankai_api_rest_ability_permission',
			),
			array(
				'methods'             => 'POST',
				'callback'            => 'mankai_api_rest_run',
				'permission_callback' => 'mankai_api_rest_ability_permission',
			),
		)
	);
	register_rest_route(
		$ns,
		'/events',
		array(
			'methods'             => 'GET',
			'callback'            => 'mankai_api_rest_events',
			'permission_callback' => 'mankai_api_rest_events_permission',
		)
	);
}

/**
 * Every route needs someone signed in (by cookie and REST nonce, or by application password).
 *
 * @return true|WP_Error
 */
function mankai_api_rest_signed_in() {
	if ( is_user_logged_in() ) {
		return true;
	}
	return new WP_Error( 'mankai_api_signed_out', __( 'Sign in with a key from Settings > Connected apps.', 'mankai-crm' ), array( 'status' => 401 ) );
}

/**
 * The index and the abilities list: someone signed in, through a connection that may call now (a key the studio has
 * not approved, or has paused, is refused here). What the list holds is then only what this caller may run.
 *
 * @return true|WP_Error
 */
function mankai_api_rest_permission() {
	$signed_in = mankai_api_rest_signed_in();
	if ( true !== $signed_in ) {
		return $signed_in;
	}
	$caller = mankai_api_rest_caller();
	return is_wp_error( $caller ) ? $caller : true;
}

/**
 * One ability, to see or to run: the caller may call now, and the ability's own check for that caller passes (its
 * scope, what AI assistants may do, and the WordPress capability it needs). A signed-in client never reaches an
 * ability meant for staff. The check of the record the input names follows in mankai_api_run().
 *
 * @param WP_REST_Request $request The request.
 * @return true|WP_Error
 */
function mankai_api_rest_ability_permission( $request ) {
	$signed_in = mankai_api_rest_signed_in();
	if ( true !== $signed_in ) {
		return $signed_in;
	}
	$caller = mankai_api_rest_caller();
	if ( is_wp_error( $caller ) ) {
		return $caller;
	}
	$ability = mankai_api_ability( (string) $request['name'] );
	if ( null === $ability ) {
		return new WP_Error( 'mankai_api_unknown_ability', __( 'There is no ability with this name.', 'mankai-crm' ), array( 'status' => 404 ) );
	}
	$refusal = mankai_api_refusal( $ability, $caller );
	return is_wp_error( $refusal ) ? $refusal : true;
}

/**
 * The events list: the caller may call now and manages the site.
 *
 * @return true|WP_Error
 */
function mankai_api_rest_events_permission() {
	$allowed = mankai_api_rest_permission();
	if ( true !== $allowed ) {
		return $allowed;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return new WP_Error( 'mankai_api_forbidden', __( 'You may not do this.', 'mankai-crm' ), array( 'status' => 403 ) );
	}
	return true;
}

/**
 * Who is calling through this door, or why they may not call now.
 *
 * @return array<string,mixed>|WP_Error
 */
function mankai_api_rest_caller() {
	mankai_api_load();
	return mankai_api_caller( array( 'channel' => 'rest' ) );
}

/**
 * An error as this door answers it.
 *
 * @param WP_Error $error The error.
 * @return WP_REST_Response
 */
function mankai_api_rest_error( WP_Error $error ) {
	return new WP_REST_Response( mankai_api_error_shape( $error ), mankai_api_error_status( $error ) );
}

/**
 * The abilities a caller may run, by name.
 *
 * @param array<string,mixed> $caller The caller.
 * @return array<string,array<string,mixed>>
 */
function mankai_api_rest_visible( array $caller ) {
	$out = array();
	foreach ( mankai_api_abilities() as $name => $ability ) {
		if ( null === mankai_api_refusal( $ability, $caller ) ) {
			$out[ $name ] = mankai_api_ability_public( $ability );
		}
	}
	return $out;
}

/**
 * `GET /`.
 *
 * @return WP_REST_Response
 */
function mankai_api_rest_index() {
	$caller = mankai_api_rest_caller();
	if ( is_wp_error( $caller ) ) {
		return mankai_api_rest_error( $caller );
	}
	return new WP_REST_Response(
		array(
			'name'       => 'Mankai API',
			'version'    => mankai_api_version(),
			'connection' => is_array( $caller['connection'] ) ? $caller['connection']['name'] : '',
			'abilities'  => count( mankai_api_rest_visible( $caller ) ),
			'events'     => count( mankai_api_rest_visible_events( $caller ) ),
		),
		200
	);
}

/**
 * `GET /abilities`.
 *
 * @return WP_REST_Response
 */
function mankai_api_rest_list() {
	$caller = mankai_api_rest_caller();
	if ( is_wp_error( $caller ) ) {
		return mankai_api_rest_error( $caller );
	}
	return new WP_REST_Response( array_values( mankai_api_rest_visible( $caller ) ), 200 );
}

/**
 * `GET /abilities/<name>`.
 *
 * @param WP_REST_Request $request The request.
 * @return WP_REST_Response
 */
function mankai_api_rest_show( WP_REST_Request $request ) {
	$caller = mankai_api_rest_caller();
	if ( is_wp_error( $caller ) ) {
		return mankai_api_rest_error( $caller );
	}
	$ability = mankai_api_ability( (string) $request['name'] );
	if ( null === $ability ) {
		return mankai_api_rest_error( new WP_Error( 'mankai_api_unknown_ability', __( 'There is no ability with this name.', 'mankai-crm' ), array( 'status' => 404 ) ) );
	}
	$refusal = mankai_api_refusal( $ability, $caller );
	if ( is_wp_error( $refusal ) ) {
		return mankai_api_rest_error( $refusal );
	}
	return new WP_REST_Response( mankai_api_ability_public( $ability ), 200 );
}

/**
 * `POST /abilities/<name>`.
 *
 * @param WP_REST_Request $request The request.
 * @return WP_REST_Response
 */
function mankai_api_rest_run( WP_REST_Request $request ) {
	$body  = $request->get_json_params();
	$body  = is_array( $body ) ? $body : $request->get_body_params();
	$input = is_array( $body['input'] ?? null ) ? $body['input'] : array();
	$key   = (string) ( $body['idempotency_key'] ?? $request->get_header( 'idempotency_key' ) ?? '' );
	$out   = mankai_api(
		(string) $request['name'],
		$input,
		array(
			'channel'         => 'rest',
			'dry_run'         => ! empty( $body['dry_run'] ),
			'idempotency_key' => sanitize_text_field( $key ),
		)
	);
	if ( is_wp_error( $out ) ) {
		return mankai_api_rest_error( $out );
	}
	return new WP_REST_Response( array( 'result' => $out ), 200 );
}

/**
 * The events a caller may hear.
 *
 * @param array<string,mixed> $caller The caller.
 * @return array<string,array<string,mixed>>
 */
function mankai_api_rest_visible_events( array $caller ) {
	$out = array();
	foreach ( mankai_api_events() as $name => $event ) {
		if ( ! is_array( $caller['scopes'] ) || mankai_api_scopes_cover( $caller['scopes'], $event['scope'] ) ) {
			$out[ $name ] = $event;
		}
	}
	return $out;
}

/**
 * `GET /events`.
 *
 * @return WP_REST_Response
 */
function mankai_api_rest_events() {
	$caller = mankai_api_rest_caller();
	if ( is_wp_error( $caller ) ) {
		return mankai_api_rest_error( $caller );
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return mankai_api_rest_error( new WP_Error( 'mankai_api_forbidden', __( 'You may not do this.', 'mankai-crm' ), array( 'status' => 403 ) ) );
	}
	return new WP_REST_Response( array_values( mankai_api_rest_visible_events( $caller ) ), 200 );
}
