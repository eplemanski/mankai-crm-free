<?php
/**
 * The two ways into the dispatcher, the signed-out answer and the fresh nonce.
 *
 * - admin-ajax: `POST action=mankai_app`, `_nonce` (nonce action `mankai_app`), `ops` (a JSON string). The default,
 *   since it works wherever wp-admin works, also where a host or a security plugin blocks /wp-json.
 * - REST: `POST /wp-json/mankai-crm/v1/app`, body `{ "ops": [...] }`, the usual REST cookie nonce (`X-WP-Nonce`).
 *
 * Both answer the same envelope with the same status codes: 200 for an accepted request (each operation then says
 * how it went), 401 `signed_out`, 403 `bad_nonce`, 400 for a request that cannot be run (`invalid`, `too_many`).
 * Neither runs an operation for someone signed out or with a bad nonce.
 *
 * A page left open long gets fresh nonces through WordPress's own Heartbeat (mankai_app_refresh_nonces()); a request
 * that still answers `bad_nonce` is not retried, and the browser asks for a reload.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The REST namespace the plugin already uses.
 *
 * @return string
 */
function mankai_app_rest_namespace() {
	return 'mankai-crm/v1';
}

/**
 * A refusal of the whole request.
 *
 * @param string $code `signed_out`, `bad_nonce`, `forbidden`, `invalid`.
 * @return array<string,mixed>
 */
function mankai_app_refusal( $code ) {
	return mankai_app_fail( $code );
}

/**
 * The HTTP status an answer goes out with.
 *
 * @param array<string,mixed> $answer The envelope.
 * @return int
 */
function mankai_app_answer_status( array $answer ) {
	if ( ! empty( $answer['ok'] ) ) {
		return 200;
	}
	$statuses = array(
		'signed_out'  => 401,
		'bad_nonce'   => 403,
		'forbidden'   => 403,
		'stale_build' => 409,
	);
	$code     = (string) ( $answer['error']['code'] ?? '' );
	return $statuses[ $code ] ?? 400;
}

/**
 * Send an envelope from admin-ajax and stop.
 *
 * @param array<string,mixed> $answer The envelope.
 * @return void
 */
function mankai_app_send( array $answer ) {
	nocache_headers();
	wp_send_json( mankai_app_envelope( $answer ), mankai_app_answer_status( $answer ) );
}

/**
 * Every answer carries `app`, the plugin version, and `build`, the id of the app build, beside `ok`: a page printed by
 * another one tells the person Mankai was updated and reloads (assets/js/src/app/shell/updated.js).
 *
 * @param array<string,mixed> $answer The answer.
 * @return array<string,mixed>
 */
function mankai_app_envelope( array $answer ) {
	return array_merge(
		array(
			'ok'    => ! empty( $answer['ok'] ),
			'app'   => defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '',
			'build' => mankai_app_manifest()['build'],
		),
		$answer
	);
}

/**
 * A request's operations from its JSON text (the admin-ajax door), read as mankai_app_read_ops() reads them.
 * Registered with PHPCS as a sanitizing function (phpcs.xml.dist).
 *
 * @param string $json The unslashed `ops` text.
 * @return array<int,array<string,mixed>>|null Null when it is not a list.
 */
function mankai_app_ops_from_json( $json ) {
	return mankai_app_read_ops( json_decode( (string) $json, true ) );
}

/**
 * A request's operations as the dispatcher takes them, read where they come in: the list itself, each id as sent
 * (the dispatcher checks its pattern), `resource` and `op` through sanitize_key(), and `args` as an array, which the
 * operation's declared list then sanitizes value by value (mankai_app_sanitize_args()).
 *
 * @param mixed $decoded The decoded JSON.
 * @return array<int,array<string,mixed>>|null Null when it is not a list.
 */
function mankai_app_read_ops( $decoded ) {
	if ( ! is_array( $decoded ) || array_values( $decoded ) !== $decoded ) {
		return null;
	}
	$ops = array();
	foreach ( $decoded as $op ) {
		$op    = is_array( $op ) ? $op : array();
		$ops[] = array(
			'id'       => isset( $op['id'] ) && is_string( $op['id'] ) ? $op['id'] : '',
			'resource' => isset( $op['resource'] ) && is_string( $op['resource'] ) ? sanitize_key( $op['resource'] ) : '',
			'op'       => isset( $op['op'] ) && is_string( $op['op'] ) ? sanitize_key( $op['op'] ) : '',
			'args'     => isset( $op['args'] ) && is_array( $op['args'] ) ? $op['args'] : array(),
		);
	}
	return $ops;
}

/**
 * Whether a request was made by a page of another build than this one: it names a plugin version or an app build that
 * is not the running one, or names neither while this server has a build (a page printed before pages named theirs is
 * an older release's page, and its first refused request is what tells it to reload). Without a built app (no build
 * to compare with) nothing is refused for being unnamed. Nothing is run for such a request, so a write from an old
 * page never reaches a resource that may read its arguments differently.
 *
 * @param mixed $app   The plugin version the page was printed with.
 * @param mixed $build The app build id it was printed with.
 * @return bool
 */
function mankai_app_client_is_stale( $app, $build ) {
	$app   = is_string( $app ) ? $app : '';
	$build = is_string( $build ) ? $build : '';
	$mine  = defined( 'MANKAI_PORTAL_VERSION' ) ? (string) MANKAI_PORTAL_VERSION : '';
	$built = mankai_app_manifest()['build'];
	if ( '' === $app && '' === $build ) {
		return '' !== $built;
	}
	return ( '' !== $app && $app !== $mine ) || ( '' !== $build && '' !== $built && $build !== $built );
}

/**
 * The admin-ajax door: `action=mankai_app`. The nonce, then staff permission, before anything is decoded; anything
 * printed while it runs (a notice, another plugin) is dropped so the answer stays JSON.
 *
 * @return void
 */
function mankai_app_ajax_door() {
	ob_start();
	$answer = mankai_app_ajax_answer();
	ob_end_clean();
	mankai_app_send( $answer );
}

/**
 * What the admin-ajax door answers.
 *
 * @return array<string,mixed>
 */
function mankai_app_ajax_answer() {
	if ( false === check_ajax_referer( 'mankai_app', '_nonce', false ) ) {
		return mankai_app_refusal( 'bad_nonce' );
	}
	if ( ! mankai_app_is_staff() ) {
		return mankai_app_refusal( 'forbidden' );
	}
	$app   = isset( $_POST['_app'] ) ? sanitize_text_field( wp_unslash( $_POST['_app'] ) ) : '';
	$build = isset( $_POST['_build'] ) ? sanitize_text_field( wp_unslash( $_POST['_build'] ) ) : '';
	if ( mankai_app_client_is_stale( $app, $build ) ) {
		return mankai_app_refusal( 'stale_build' );
	}
	// Unslashed and decoded, then the structure read part by part (mankai_app_ops_from_json()); each argument is then
	// sanitized by its operation's declared type. Never a text sanitizer over the JSON itself: it strips `%41`.
	$ops = isset( $_POST['ops'] ) && is_string( $_POST['ops'] ) ? mankai_app_ops_from_json( wp_unslash( $_POST['ops'] ) ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON text: decoded and read part by part, each argument sanitized by its operation's declared type; a text sanitizer over the JSON would break it.
	return mankai_app_dispatch( $ops );
}

/**
 * The admin-ajax answer to someone signed out (`nopriv`): says only that.
 *
 * @return void
 */
function mankai_app_ajax_signed_out() {
	mankai_app_send( mankai_app_refusal( 'signed_out' ) );
}

/**
 * Fresh nonces for a page that has been open long, through WordPress's own Heartbeat: its `wp_refresh_nonces` filter
 * runs once the page's nonces are past the first half of their life (12 of 24 hours), and from then on each beat
 * (every two minutes on CRM screens, mankai_admin_portal_slow_heartbeat()) brings the app's nonce, the REST nonce and
 * the person's id. The browser takes them on `heartbeat-tick`; when the id is not the page's `mankaiApp.user`, it
 * reloads instead of carrying on as someone else. A page whose Heartbeat nonce has died too (a computer asleep for a
 * day) gets none: its next request answers `bad_nonce`, and the browser asks for a reload.
 *
 * A tab on another build gets the stale marker instead (src/app/heartbeat.php).
 *
 * @param array<string,mixed> $response The Heartbeat answer.
 * @param mixed               $data     What the page sent with the beat.
 * @return array<string,mixed>
 */
function mankai_app_refresh_nonces( $response, $data = array() ) {
	$response = is_array( $response ) ? $response : array();
	if ( mankai_app_heartbeat_is_stale( $data ) ) {
		return mankai_app_heartbeat_stale( $response );
	}
	if ( mankai_app_is_staff() ) {
		$response['mankai_app'] = array(
			'nonce'     => wp_create_nonce( 'mankai_app' ),
			'restNonce' => wp_create_nonce( 'wp_rest' ),
			'user'      => get_current_user_id(),
		);
	}
	return $response;
}

/**
 * Register the REST door.
 *
 * @return void
 */
function mankai_app_rest_register() {
	register_rest_route(
		mankai_app_rest_namespace(),
		'/app',
		array(
			'methods'             => 'POST',
			'callback'            => 'mankai_app_rest_door',
			'permission_callback' => 'mankai_app_rest_permission',
		)
	);
}

/**
 * REST permission: signed-in staff (WordPress has already checked the cookie nonce, and treats a request without one
 * as signed out). Each operation then checks its own permission.
 *
 * @return true|WP_Error
 */
function mankai_app_rest_permission() {
	if ( ! is_user_logged_in() ) {
		return new WP_Error( 'mankai_app_signed_out', mankai_app_error_messages()['signed_out'], array( 'status' => 401 ) );
	}
	if ( ! mankai_app_is_staff() ) {
		return new WP_Error( 'mankai_app_forbidden', mankai_app_error_messages()['forbidden'], array( 'status' => 403 ) );
	}
	return true;
}

/**
 * REST door.
 *
 * @param WP_REST_Request $request The request.
 * @return WP_REST_Response
 */
function mankai_app_rest_door( $request ) {
	ob_start(); // As the admin-ajax door: stray output never reaches the JSON.
	$body = $request->get_json_params();
	if ( is_array( $body ) && mankai_app_client_is_stale( $body['app'] ?? '', $body['build'] ?? '' ) ) {
		ob_end_clean();
		$stale = mankai_app_refusal( 'stale_build' );
		return new WP_REST_Response( mankai_app_envelope( $stale ), mankai_app_answer_status( $stale ) );
	}
	$answer = mankai_app_dispatch( mankai_app_read_ops( is_array( $body ) ? ( $body['ops'] ?? null ) : null ) );
	ob_end_clean();
	return new WP_REST_Response( mankai_app_envelope( $answer ), mankai_app_answer_status( $answer ) );
}

/**
 * The REST door's refusals in the app's envelope: WordPress refuses a bad cookie nonce, and the permission
 * callback someone signed out or not staff, before the door runs, each in WordPress's own error shape.
 *
 * @param WP_HTTP_Response|mixed $result  The response about to be sent.
 * @param WP_REST_Server|mixed   $server  The server.
 * @param WP_REST_Request|mixed  $request The request.
 * @return WP_HTTP_Response|mixed
 */
function mankai_app_rest_envelope( $result, $server, $request ) {
	unset( $server );
	if ( ! ( $result instanceof WP_REST_Response ) || ! is_object( $request ) || ! method_exists( $request, 'get_route' ) ) {
		return $result;
	}
	if ( '/' . mankai_app_rest_namespace() . '/app' !== untrailingslashit( (string) $request->get_route() ) || $result->get_status() < 400 ) {
		return $result;
	}
	$data  = $result->get_data();
	$codes = array(
		'rest_cookie_invalid_nonce' => 'bad_nonce',
		'mankai_app_signed_out'     => 'signed_out',
		'mankai_app_forbidden'      => 'forbidden',
		'rest_not_logged_in'        => 'signed_out',
	);
	$code  = is_array( $data ) && isset( $data['code'] ) && is_string( $data['code'] ) ? $data['code'] : '';
	if ( ! isset( $codes[ $code ] ) ) {
		return $result;
	}
	$answer = mankai_app_refusal( $codes[ $code ] );
	return new WP_REST_Response( mankai_app_envelope( $answer ), mankai_app_answer_status( $answer ) );
}

add_action( 'wp_ajax_mankai_app', 'mankai_app_ajax_door' );
add_action( 'wp_ajax_nopriv_mankai_app', 'mankai_app_ajax_signed_out' );
add_filter( 'wp_refresh_nonces', 'mankai_app_refresh_nonces', 10, 2 );
add_action( 'rest_api_init', 'mankai_app_rest_register' );
add_filter( 'rest_post_dispatch', 'mankai_app_rest_envelope', 10, 3 );
