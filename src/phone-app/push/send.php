<?php
/**
 * Queue a web push for each staff member and deliver it.
 *
 * One job per person on the cp_push queue. The drain encrypts a small JSON
 * body for each device and posts it to the push service.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Staff app address for a notification: the route and its query, plus mankai_pwa=1, the installed-app flag the
 * phone's sign-in reads. It never names a surface: the device that opens it asks for its own (a phone gets the
 * phone app, a computer the desktop CRM), and a computer's copy also loses the flag
 * (mankai_portal_pro_push_payload_for_computer()).
 *
 * @param string $route Route slug.
 * @param array  $query Extra query arguments.
 * @return string
 */
function mankai_portal_pro_push_app_url( $route, $query = array() ) {
	if ( ! is_array( $query ) ) {
		$query = array();
	}
	$query['mankai_pwa'] = '1';
	if ( ! function_exists( 'mankai_admin_portal_url' ) ) {
		return '';
	}
	return mankai_admin_portal_url( $route, $query );
}

/**
 * Capability that marks a staff member.
 *
 * @return string
 */
function mankai_portal_pro_push_staff_cap() {
	if ( function_exists( 'mankai_conv_staff_capability' ) ) {
		return mankai_conv_staff_capability();
	}
	return 'manage_options';
}

/**
 * Cut text to a character limit, with no ellipsis.
 *
 * @param string $text  Source text.
 * @param int    $limit Maximum characters.
 * @return string
 */
function mankai_portal_pro_push_limit_text( $text, $limit ) {
	$text  = (string) $text;
	$limit = (int) $limit;
	if ( 1 > $limit ) {
		return '';
	}
	if ( mb_strlen( $text ) <= $limit ) {
		return $text;
	}
	return mb_substr( $text, 0, $limit );
}

/**
 * Cut text to a character limit. A cut result ends with one ellipsis.
 *
 * @param string $text  Source text.
 * @param int    $limit Maximum characters, including the ellipsis.
 * @return string
 */
function mankai_portal_pro_push_clip_body( $text, $limit ) {
	$text  = (string) $text;
	$limit = (int) $limit;
	if ( 1 > $limit ) {
		return '';
	}
	if ( mb_strlen( $text ) <= $limit ) {
		return $text;
	}
	$mark = "\u{2026}";
	if ( 1 === $limit ) {
		return $mark;
	}
	return mb_substr( $text, 0, $limit - 1 ) . $mark;
}

/**
 * Urgency header value. Anything outside the three levels is normal.
 *
 * @param mixed $urgency Requested urgency.
 * @return string
 */
function mankai_portal_pro_push_urgency( $urgency ) {
	$urgency = (string) $urgency;
	if ( in_array( $urgency, array( 'high', 'normal', 'low' ), true ) ) {
		return $urgency;
	}
	return 'normal';
}

/**
 * Staff user ids when the caller did not pass a recipient list.
 *
 * The lookup window is wider than 50 so people with no device do not use up
 * the delivery cap. Recipients are cut to 50 after that check.
 *
 * @return int[]
 */
function mankai_portal_pro_push_staff_directory() {
	if ( ! function_exists( 'get_users' ) ) {
		return array();
	}
	$found = get_users(
		array(
			'capability' => mankai_portal_pro_push_staff_cap(),
			'fields'     => 'ID',
			'number'     => 500,
		)
	);
	if ( ! is_array( $found ) ) {
		return array();
	}
	$ids = array();
	foreach ( $found as $id ) {
		if ( is_object( $id ) && isset( $id->ID ) ) {
			$id = $id->ID;
		}
		$ids[] = (int) $id;
	}
	return $ids;
}

/**
 * Candidate user ids, before staff, device, and preference checks.
 *
 * @param array $args Notify arguments.
 * @return int[]
 */
function mankai_portal_pro_push_candidate_ids( array $args ) {
	if ( ! array_key_exists( 'recipients', $args ) ) {
		return mankai_portal_pro_push_staff_directory();
	}
	if ( ! is_array( $args['recipients'] ) ) {
		return array();
	}
	$ids = array();
	foreach ( $args['recipients'] as $id ) {
		$ids[] = (int) $id;
	}
	return $ids;
}

/**
 * Whether this user should receive the event.
 *
 * @param int    $user_id       User ID.
 * @param string $group         Preference group, or empty for the test event.
 * @param bool   $include_actor Include the current user.
 * @param int    $actor_id      Current user ID.
 * @return bool
 */
function mankai_portal_pro_push_user_can_receive( $user_id, $group, $include_actor, $actor_id ) {
	$user_id = (int) $user_id;
	if ( 1 > $user_id ) {
		return false;
	}
	if ( ! $include_actor && 0 < (int) $actor_id && $user_id === (int) $actor_id ) {
		return false;
	}
	if ( ! function_exists( 'user_can' ) || ! user_can( $user_id, mankai_portal_pro_push_staff_cap() ) ) {
		return false;
	}
	if ( ! function_exists( 'mankai_portal_pro_push_user_subscriptions' ) ) {
		return false;
	}
	$rows = mankai_portal_pro_push_user_subscriptions( $user_id );
	if ( ! is_array( $rows ) || array() === $rows ) {
		return false;
	}
	if ( '' === (string) $group ) {
		return true;
	}
	if ( ! function_exists( 'mankai_portal_pro_push_get_prefs' ) ) {
		return false;
	}
	$prefs = mankai_portal_pro_push_get_prefs( $user_id );
	return is_array( $prefs ) && ! empty( $prefs[ $group ] );
}

/**
 * Up to 50 users who should get this notice.
 *
 * @param array  $args          Notify arguments.
 * @param string $group         Preference group.
 * @param bool   $include_actor Include the current user.
 * @param int    $actor_id      Current user ID.
 * @return int[]
 */
function mankai_portal_pro_push_recipients( array $args, $group, $include_actor, $actor_id ) {
	$chosen = array();
	foreach ( mankai_portal_pro_push_candidate_ids( $args ) as $user_id ) {
		if ( isset( $chosen[ $user_id ] ) ) {
			continue;
		}
		if ( ! mankai_portal_pro_push_user_can_receive( $user_id, $group, $include_actor, $actor_id ) ) {
			continue;
		}
		$chosen[ $user_id ] = $user_id;
		if ( 50 <= count( $chosen ) ) {
			break;
		}
	}
	return array_values( $chosen );
}

/**
 * Fields shared by every recipient of one notify call.
 *
 * @param string $event Event name.
 * @param array  $args  Notify arguments.
 * @return array<string,mixed>
 */
function mankai_portal_pro_push_base_payload( $event, array $args ) {
	$ttl = array_key_exists( 'ttl', $args ) ? (int) $args['ttl'] : 86400;
	$ttl = max( 0, min( 2419200, $ttl ) );
	return array(
		'event'        => (string) $event,
		'title'        => mankai_portal_pro_push_limit_text( (string) ( $args['title'] ?? '' ), 60 ),
		'body'         => (string) ( $args['body'] ?? '' ),
		'body_private' => (string) ( $args['body_private'] ?? '' ),
		'url'          => (string) ( $args['url'] ?? '' ),
		'tag'          => (string) ( $args['tag'] ?? '' ),
		'urgency'      => mankai_portal_pro_push_urgency( $args['urgency'] ?? 'normal' ),
		'ttl'          => $ttl,
	);
}

/**
 * Up to two buttons on the notice (Android phones and computers show them; an iPhone does not): the words on each,
 * the name the worker gets back when it is tapped, and the address it opens. A button with no address only closes
 * the notice. The worker never answers anything itself: an address opens the CRM, which asks as the person.
 *
 * @param mixed $actions Buttons as given.
 * @return array<int,array{action:string,title:string,url:string}>
 */
function mankai_portal_pro_push_actions( $actions ) {
	$out = array();
	foreach ( is_array( $actions ) ? $actions : array() as $action ) {
		$action = is_array( $action ) ? $action : array();
		$name   = sanitize_key( (string) ( $action['action'] ?? '' ) );
		$title  = mankai_portal_pro_push_limit_text( (string) ( $action['title'] ?? '' ), 24 );
		if ( '' === $name || '' === $title ) {
			continue;
		}
		$out[] = array(
			'action' => $name,
			'title'  => $title,
			'url'    => (string) ( $action['url'] ?? '' ),
		);
		if ( 2 <= count( $out ) ) {
			break;
		}
	}
	return $out;
}

/**
 * Job payload for one user. Badge is resolved now. Refresh and buttons are stored as given.
 *
 * @param string $event   Event name.
 * @param array  $args    Notify arguments.
 * @param int    $user_id User ID.
 * @return array<string,mixed>
 */
function mankai_portal_pro_push_user_payload( $event, array $args, $user_id ) {
	$payload            = mankai_portal_pro_push_base_payload( $event, $args );
	$payload['user_id'] = (int) $user_id;
	if ( array_key_exists( 'badge', $args ) ) {
		$badge = $args['badge'];
		if ( is_callable( $badge ) ) {
			$badge = $badge( (int) $user_id );
		}
		$payload['badge'] = (int) $badge;
	}
	if ( array_key_exists( 'refresh', $args ) ) {
		$payload['refresh'] = $args['refresh'];
	}
	if ( array_key_exists( 'actions', $args ) ) {
		$payload['actions'] = mankai_portal_pro_push_actions( $args['actions'] );
	}
	return $payload;
}

/**
 * Stable idempotency key for a delayed, collapsible notice.
 *
 * @param int    $user_id  User ID.
 * @param string $collapse Collapse key.
 * @return string
 */
function mankai_portal_pro_push_idempotency_key( $user_id, $collapse ) {
	$key = 'push-' . (int) $user_id . '-' . (string) $collapse;
	return substr( sanitize_text_field( $key ), 0, 64 );
}

/**
 * Enqueue one user's job and schedule a drain.
 *
 * @param int    $user_id  User ID.
 * @param array  $payload  Job payload.
 * @param int    $delay    Delay in seconds.
 * @param string $collapse Collapse key.
 * @return int Job ID, or 0 when the queue did not accept it.
 */
function mankai_portal_pro_push_queue_user( $user_id, array $payload, $delay, $collapse ) {
	if ( ! function_exists( 'mankai_portal_jobs_enqueue' ) ) {
		return 0;
	}
	$delay = max( 0, (int) $delay );
	$args  = array(
		'delay_seconds' => $delay,
		'max_attempts'  => 3,
	);
	if ( 0 < $delay && '' !== (string) $collapse ) {
		$args['idempotency_key'] = mankai_portal_pro_push_idempotency_key( $user_id, $collapse );
		$args['replace_pending'] = true;
	}
	$job_id = (int) mankai_portal_jobs_enqueue( 'cp_push', $payload, $args );
	if ( 1 > $job_id ) {
		return 0;
	}
	if ( function_exists( 'wp_schedule_single_event' ) ) {
		wp_schedule_single_event( time() + $delay, 'mankai_portal_pro_push_drain', array( $job_id ) );
	}
	if ( 0 === $delay && function_exists( 'spawn_cron' ) ) {
		spawn_cron();
	}
	return $job_id;
}

/**
 * Queue one push job per staff member who can receive the event.
 *
 * An unknown event returns an empty list and enqueues nothing.
 *
 * @param string $event Event name.
 * @param array  $args  title, body, body_private, url, tag, urgency, ttl,
 *                      recipients, include_actor, delay, collapse_key, badge, refresh.
 * @return int[] Job IDs.
 */
function mankai_portal_pro_push_notify( $event, array $args ) {
	if ( ! function_exists( 'mankai_portal_pro_push_event_group' ) ) {
		return array();
	}
	$group = mankai_portal_pro_push_event_group( $event );
	if ( null === $group ) {
		return array();
	}
	$include  = ! empty( $args['include_actor'] );
	$actor    = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
	$delay    = max( 0, (int) ( $args['delay'] ?? 0 ) );
	$collapse = (string) ( $args['collapse_key'] ?? '' );
	$jobs     = array();
	foreach ( mankai_portal_pro_push_recipients( $args, $group, $include, $actor ) as $user_id ) {
		$job_id = mankai_portal_pro_push_queue_user( $user_id, mankai_portal_pro_push_user_payload( $event, $args, $user_id ), $delay, $collapse );
		if ( 0 < $job_id ) {
			$jobs[] = $job_id;
		}
	}
	return $jobs;
}

/**
 * Host of a push endpoint, lowercased, with nothing else.
 *
 * @param string $endpoint Push service URL.
 * @return string
 */
function mankai_portal_pro_push_host( $endpoint ) {
	if ( ! is_string( $endpoint ) || ! function_exists( 'wp_parse_url' ) ) {
		return '';
	}
	$parts = wp_parse_url( $endpoint );
	if ( ! is_array( $parts ) || ! isset( $parts['host'] ) ) {
		return '';
	}
	return strtolower( (string) $parts['host'] );
}

/**
 * Body text for one device, private when names are hidden.
 *
 * @param array $payload Job payload.
 * @return string
 */
function mankai_portal_pro_push_plain_body( array $payload ) {
	$show = true;
	if ( function_exists( 'mankai_portal_pro_push_get_prefs' ) ) {
		$prefs = mankai_portal_pro_push_get_prefs( (int) ( $payload['user_id'] ?? 0 ) );
		if ( is_array( $prefs ) && array_key_exists( 'show_names', $prefs ) ) {
			$show = (bool) $prefs['show_names'];
		}
	}
	if ( $show ) {
		return (string) ( $payload['body'] ?? '' );
	}
	return (string) ( $payload['body_private'] ?? '' );
}

/**
 * Device JSON object, before the size limit.
 *
 * @param array  $payload      Job payload.
 * @param string $body         Device body.
 * @param bool   $with_refresh Include refresh when the payload has it.
 * @return string
 */
function mankai_portal_pro_push_notice_json( array $payload, $body, $with_refresh ) {
	$data = array(
		'v'     => 1,
		'event' => (string) ( $payload['event'] ?? '' ),
		'title' => (string) ( $payload['title'] ?? '' ),
		'body'  => (string) $body,
		'url'   => (string) ( $payload['url'] ?? '' ),
		'tag'   => (string) ( $payload['tag'] ?? '' ),
		'ts'    => time(),
	);
	if ( array_key_exists( 'badge', $payload ) ) {
		$data['badge'] = (int) $payload['badge'];
	}
	if ( ! empty( $payload['actions'] ) && is_array( $payload['actions'] ) ) {
		$data['actions'] = array_values( $payload['actions'] );
	}
	if ( $with_refresh && array_key_exists( 'refresh', $payload ) ) {
		$data['refresh'] = $payload['refresh'];
	}
	$json = wp_json_encode( $data );
	return is_string( $json ) ? $json : '{}';
}

/**
 * Device JSON at most 3000 bytes. Refresh is dropped first, then the body.
 *
 * @param array $payload Job payload.
 * @return string
 */
function mankai_portal_pro_push_device_json( array $payload ) {
	$raw          = mankai_portal_pro_push_plain_body( $payload );
	$body         = mankai_portal_pro_push_clip_body( $raw, 180 );
	$with_refresh = array_key_exists( 'refresh', $payload );
	$json         = mankai_portal_pro_push_notice_json( $payload, $body, $with_refresh );
	if ( 3000 >= strlen( $json ) ) {
		return $json;
	}
	$json  = mankai_portal_pro_push_notice_json( $payload, $body, false );
	$limit = 179;
	$size  = strlen( $json );
	while ( 3000 < $size && '' !== $body ) {
		$next = ( 1 > $limit ) ? '' : mankai_portal_pro_push_clip_body( $raw, $limit );
		if ( $next === $body ) {
			$next = '';
		}
		$body = $next;
		--$limit;
		$json = mankai_portal_pro_push_notice_json( $payload, $body, false );
		$size = strlen( $json );
	}
	if ( 3000 >= $size ) {
		return $json;
	}
	// Body and refresh are already gone. Drop the long fields so the JSON stays under 3000 bytes.
	$payload['url']   = '';
	$payload['tag']   = '';
	$payload['title'] = '';
	$payload['event'] = '';
	unset( $payload['badge'], $payload['actions'] );
	return mankai_portal_pro_push_notice_json( $payload, '', false );
}

/**
 * Whether a stored device is a computer: its browser said so when it turned notifications on (device.php
 * posts "This computer"). Every other device is a phone, as every device was before computers could subscribe.
 *
 * @param array $row Subscription row.
 * @return bool
 */
function mankai_portal_pro_push_row_is_computer( array $row ) {
	return 'This computer' === (string) ( $row['label'] ?? '' );
}

/**
 * The notice as a computer gets it. Its address, and each button's, is the plain CRM page (the installed-app flag
 * would lock the chrome in a browser tab), and the pages to save for offline are dropped: a computer saves nothing, so its
 * notice must not say it did, and the worker has nothing to fetch.
 *
 * @param array $payload Job payload.
 * @return array
 */
function mankai_portal_pro_push_payload_for_computer( array $payload ) {
	unset( $payload['refresh'] );
	$url = (string) ( $payload['url'] ?? '' );
	if ( '' !== $url ) {
		$payload['url'] = remove_query_arg( array( 'mankai_pwa', 'cp_surface' ), $url );
	}
	foreach ( (array) ( $payload['actions'] ?? array() ) as $i => $action ) {
		if ( is_array( $action ) && '' !== (string) ( $action['url'] ?? '' ) ) {
			$payload['actions'][ $i ]['url'] = remove_query_arg( array( 'mankai_pwa', 'cp_surface' ), (string) $action['url'] );
		}
	}
	return $payload;
}

/**
 * The encrypted-body JSON for one device, made once per kind of device (phone or computer) for a job.
 *
 * @param array $payload Job payload.
 * @param array $row     Subscription row.
 * @param array $made    JSON made so far, keyed by kind. Filled here.
 * @return string
 */
function mankai_portal_pro_push_json_for_row( array $payload, array $row, array &$made ) {
	$computer = mankai_portal_pro_push_row_is_computer( $row );
	$kind     = $computer ? 'computer' : 'phone';
	if ( ! isset( $made[ $kind ] ) ) {
		$made[ $kind ] = mankai_portal_pro_push_device_json( $computer ? mankai_portal_pro_push_payload_for_computer( $payload ) : $payload );
	}
	return $made[ $kind ];
}

/**
 * One delivery outcome.
 *
 * @param string $kind  ok, gone, skip, fail, or retry.
 * @param string $error Log text, status and host only.
 * @param int    $delay Retry-After seconds, or 0 for the default delay.
 * @return array{kind:string,error:string,delay:int}
 */
function mankai_portal_pro_push_delivery_result( $kind, $error = '', $delay = 0 ) {
	return array(
		'kind'  => (string) $kind,
		'error' => (string) $error,
		'delay' => (int) $delay,
	);
}

/**
 * Retry-After in seconds, capped at one hour. Anything else is 0.
 *
 * @param mixed $resp HTTP response.
 * @return int
 */
function mankai_portal_pro_push_retry_after( $resp ) {
	if ( ! function_exists( 'wp_remote_retrieve_header' ) ) {
		return 0;
	}
	$raw = wp_remote_retrieve_header( $resp, 'retry-after' );
	if ( is_numeric( $raw ) ) {
		$seconds = (int) $raw;
		return ( 1 > $seconds ) ? 0 : min( 3600, $seconds );
	}
	$when = strtotime( (string) $raw );
	if ( false === $when ) {
		return 0;
	}
	$seconds = $when - time();
	return ( 1 > $seconds ) ? 0 : min( 3600, $seconds );
}

/**
 * VAPID Authorization header, or an error.
 *
 * @param string $endpoint Push service URL.
 * @return string|WP_Error
 */
function mankai_portal_pro_push_authorization( $endpoint ) {
	$email = function_exists( 'mankai_portal_studio_email' ) ? (string) mankai_portal_studio_email() : '';
	if ( ! function_exists( 'mankai_portal_pro_push_vapid_header' ) ) {
		return new WP_Error( 'cp_push_vapid', __( 'The server could not sign the push token.', 'mankai-crm' ) );
	}
	return mankai_portal_pro_push_vapid_header( $endpoint, 'mailto:' . $email );
}

/**
 * POST one encrypted body.
 *
 * @param string $endpoint Push service URL.
 * @param string $header   Authorization header.
 * @param string $cipher   Raw ciphertext.
 * @param array  $payload  Job payload.
 * @return mixed
 */
function mankai_portal_pro_push_remote_post( $endpoint, $header, $cipher, array $payload ) {
	$ttl     = isset( $payload['ttl'] ) ? (int) $payload['ttl'] : 86400;
	$urgency = mankai_portal_pro_push_urgency( $payload['urgency'] ?? 'normal' );
	$tag     = (string) ( $payload['tag'] ?? '' );
	$headers = array(
		'TTL'              => (string) $ttl,
		'Urgency'          => $urgency,
		'Content-Type'     => 'application/octet-stream',
		'Content-Encoding' => 'aes128gcm',
		'Authorization'    => $header,
	);
	// A push service replaces an undelivered message that has the same Topic, so untagged notices get none.
	if ( '' !== $tag ) {
		$headers['Topic'] = substr( hash( 'sha256', $tag ), 0, 32 );
	}
	return wp_remote_post(
		$endpoint,
		array(
			'timeout'     => 10,
			// The allowlist is checked once, before this post. Do not follow a redirect onto another host.
			'redirection' => 0,
			'headers'     => $headers,
			'body'        => $cipher,
		)
	);
}

/**
 * Map an HTTP result onto a delivery outcome.
 *
 * @param mixed  $resp     HTTP response or error.
 * @param string $host     Push service host.
 * @param int    $user_id  User ID.
 * @param string $endpoint Push service URL.
 * @param int    $row_id   Subscription row ID.
 * @return array{kind:string,error:string,delay:int}
 */
function mankai_portal_pro_push_read_response( $resp, $host, $user_id, $endpoint, $row_id ) {
	if ( $resp instanceof WP_Error || ! is_array( $resp ) ) {
		return mankai_portal_pro_push_delivery_result( 'retry', 'wp_error ' . $host, 0 );
	}
	$code = function_exists( 'wp_remote_retrieve_response_code' ) ? (int) wp_remote_retrieve_response_code( $resp ) : 0;
	if ( in_array( $code, array( 200, 201, 202 ), true ) ) {
		if ( function_exists( 'mankai_portal_pro_push_touch_subscription' ) ) {
			mankai_portal_pro_push_touch_subscription( $row_id, 'success' );
		}
		return mankai_portal_pro_push_delivery_result( 'ok' );
	}
	if ( in_array( $code, array( 404, 410 ), true ) ) {
		if ( function_exists( 'mankai_portal_pro_push_delete_subscription' ) ) {
			mankai_portal_pro_push_delete_subscription( $user_id, $endpoint );
		}
		return mankai_portal_pro_push_delivery_result( 'gone' );
	}
	if ( 413 === $code ) {
		mankai_log( 'push ' . $code . ' ' . $host );
		return mankai_portal_pro_push_delivery_result( 'skip', $code . ' ' . $host );
	}
	if ( 429 === $code || ( 500 <= $code && 599 >= $code ) ) {
		return mankai_portal_pro_push_delivery_result( 'retry', $code . ' ' . $host, mankai_portal_pro_push_retry_after( $resp ) );
	}
	if ( in_array( $code, array( 400, 401, 403 ), true ) && function_exists( 'mankai_portal_pro_push_touch_subscription' ) ) {
		mankai_portal_pro_push_touch_subscription( $row_id, 'fail' );
	}
	return mankai_portal_pro_push_delivery_result( 'fail', $code . ' ' . $host, 0 );
}

/**
 * Encrypt and post one device, or record why it could not be sent.
 *
 * @param array  $row      Subscription row.
 * @param string $json     Device JSON.
 * @param array  $payload  Job payload.
 * @param int    $user_id  User ID.
 * @return array{kind:string,error:string,delay:int}
 */
function mankai_portal_pro_push_deliver_device( array $row, $json, array $payload, $user_id ) {
	$endpoint = (string) ( $row['endpoint'] ?? '' );
	$host     = mankai_portal_pro_push_host( $endpoint );
	$user_id  = (int) $user_id;
	$row_id   = (int) ( $row['id'] ?? 0 );
	if ( ! function_exists( 'mankai_portal_pro_push_endpoint_allowed' ) || ! mankai_portal_pro_push_endpoint_allowed( $endpoint ) ) {
		return mankai_portal_pro_push_delivery_result( 'skip', 'blocked ' . $host );
	}
	$header = mankai_portal_pro_push_authorization( $endpoint );
	if ( $header instanceof WP_Error ) {
		return mankai_portal_pro_push_delivery_result( 'retry', 'vapid ' . $host, 0 );
	}
	if ( ! function_exists( 'mankai_portal_pro_push_encrypt' ) || ! function_exists( 'wp_remote_post' ) ) {
		return mankai_portal_pro_push_delivery_result( 'retry', 'encrypt ' . $host, 0 );
	}
	$cipher = mankai_portal_pro_push_encrypt( $json, (string) ( $row['p256dh'] ?? '' ), (string) ( $row['auth'] ?? '' ) );
	if ( $cipher instanceof WP_Error || ! is_string( $cipher ) ) {
		return mankai_portal_pro_push_delivery_result( 'retry', 'encrypt ' . $host, 0 );
	}
	$resp = mankai_portal_pro_push_remote_post( $endpoint, $header, $cipher, $payload );
	return mankai_portal_pro_push_read_response( $resp, $host, $user_id, $endpoint, $row_id );
}

/**
 * Complete the job, or fail it when nothing was accepted and devices remain.
 *
 * @param int    $job_id   Job ID.
 * @param string $token    Claim token.
 * @param int    $user_id  User ID.
 * @param bool   $accepted At least one device accepted the push.
 * @param bool   $retry    At least one device asked for a retry.
 * @param string $error    Status and host.
 * @param int    $delay    Explicit retry delay, or 0 for the default.
 * @param int    $attempts Attempts already used.
 * @return void
 */
function mankai_portal_pro_push_finish_job( $job_id, $token, $user_id, $accepted, $retry, $error, $delay, $attempts ) {
	$left  = function_exists( 'mankai_portal_pro_push_user_subscriptions' ) ? mankai_portal_pro_push_user_subscriptions( (int) $user_id ) : null;
	$token = (string) $token;
	if ( ! is_array( $left ) ) {
		if ( function_exists( 'mankai_portal_jobs_fail' ) ) {
			$wait = 1 >= (int) $attempts ? 60 : 300;
			mankai_portal_jobs_fail( (int) $job_id, 'store unavailable', $wait, true, $token );
		}
		return;
	}
	if ( $accepted || array() === $left ) {
		if ( function_exists( 'mankai_portal_jobs_complete' ) ) {
			mankai_portal_jobs_complete( (int) $job_id, $token );
		}
		return;
	}
	if ( ! function_exists( 'mankai_portal_jobs_fail' ) ) {
		return;
	}
	if ( $retry ) {
		$wait = 0 < (int) $delay ? (int) $delay : ( 1 >= (int) $attempts ? 60 : 300 );
		mankai_portal_jobs_fail( (int) $job_id, $error, $wait, true, $token );
		return;
	}
	mankai_portal_jobs_fail( (int) $job_id, $error, 60, false, $token );
}

/**
 * Fold one device result into the job totals.
 *
 * @param array  $result   Delivery outcome.
 * @param bool   $accepted Accepted so far.
 * @param bool   $retry    Retry requested so far.
 * @param string $error   First retry error.
 * @param int    $delay    Longest explicit delay.
 * @return void
 */
function mankai_portal_pro_push_note_result( array $result, &$accepted, &$retry, &$error, &$delay ) {
	if ( 'ok' === $result['kind'] ) {
		$accepted = true;
	}
	if ( 'retry' === $result['kind'] ) {
		$retry = true;
		$error = (string) $result['error'];
		if ( (int) $result['delay'] > (int) $delay ) {
			$delay = (int) $result['delay'];
		}
		return;
	}
	if ( '' === (string) $error && '' !== (string) $result['error'] ) {
		$error = (string) $result['error'];
	}
}

/**
 * Send every device for one claimed job.
 *
 * @param array $job Claimed job row.
 * @return void
 */
function mankai_portal_pro_push_send_claimed( array $job ) {
	$payload = ( isset( $job['payload'] ) && is_array( $job['payload'] ) ) ? $job['payload'] : array();
	$user_id = (int) ( $payload['user_id'] ?? 0 );
	if ( ! mankai_portal_pro_push_still_staff( $user_id ) ) {
		if ( function_exists( 'mankai_portal_jobs_complete' ) ) {
			mankai_portal_jobs_complete( (int) ( $job['id'] ?? 0 ), (string) ( $job['claim_token'] ?? '' ) );
		}
		return;
	}
	$rows     = function_exists( 'mankai_portal_pro_push_user_subscriptions' ) ? mankai_portal_pro_push_user_subscriptions( $user_id ) : array();
	$accepted = false;
	$retry    = false;
	$error    = '';
	$delay    = 0;
	if ( is_array( $rows ) ) {
		$made = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$json   = mankai_portal_pro_push_json_for_row( $payload, $row, $made );
			$result = mankai_portal_pro_push_deliver_device( $row, $json, $payload, $user_id );
			mankai_portal_pro_push_note_result( $result, $accepted, $retry, $error, $delay );
		}
	}
	mankai_portal_pro_push_finish_job(
		(int) ( $job['id'] ?? 0 ),
		(string) ( $job['claim_token'] ?? '' ),
		$user_id,
		$accepted,
		$retry,
		$error,
		$delay,
		(int) ( $job['attempts'] ?? 1 )
	);
}

/**
 * Whether the person a job was queued for still has staff access. A job can wait
 * (delay, retry) after that person was demoted or deleted.
 *
 * @param int $user_id User ID.
 * @return bool
 */
function mankai_portal_pro_push_still_staff( $user_id ) {
	return 0 < (int) $user_id && function_exists( 'user_can' ) && user_can( (int) $user_id, mankai_portal_pro_push_staff_cap() );
}

/**
 * List the push queue with the plugin's other job queues (System Health, wp mankai jobs-status).
 *
 * @param string[] $queues Queue names.
 * @return string[]
 */
function mankai_portal_pro_push_jobs_queue( $queues ) {
	$queues   = is_array( $queues ) ? $queues : array();
	$queues[] = 'cp_push';
	return $queues;
}

/**
 * Claim a batch of due push jobs and send them.
 *
 * The job id only makes each cron event unique. The drain still claims a batch.
 *
 * @param int $job_id Cron argument.
 * @return void
 */
function mankai_portal_pro_push_drain( $job_id = 0 ) {
	// The cron argument keeps each scheduled event unique. Claim a batch either way.
	$job_id = absint( $job_id );
	if ( ! function_exists( 'mankai_portal_jobs_claim' ) ) {
		return;
	}
	$claimed = mankai_portal_jobs_claim( 'cp_push', 25 );
	if ( ! is_array( $claimed ) ) {
		return;
	}
	foreach ( $claimed as $job ) {
		if ( is_array( $job ) ) {
			mankai_portal_pro_push_send_claimed( $job );
		}
	}
}

/**
 * Sends the due notices as soon as this request has answered, for a notice that is useless a minute later (a live chat
 * request). The queue otherwise goes out on WP-Cron, which runs only when someone loads a page, at most once a minute,
 * and not at all where the host turned it off: a chat request then reached nobody's phone while the visitor waited.
 * The cron event each job already has stays as the fallback and the retry.
 *
 * @param bool $arm False only asks whether this request will send them.
 * @return bool Whether the notices go out at the end of this request.
 */
function mankai_portal_pro_push_send_after_response( $arm = true ) {
	static $armed = false;
	if ( $arm && ! $armed && function_exists( 'add_action' ) ) {
		$armed = true;
		add_action( 'shutdown', 'mankai_portal_pro_push_drain_after_response', 20 );
	}
	return $armed;
}

/**
 * Shutdown: lets the visitor's answer go first where the server can, then sends the due notices.
 *
 * @return void
 */
function mankai_portal_pro_push_drain_after_response() {
	if ( function_exists( 'fastcgi_finish_request' ) ) {
		fastcgi_finish_request();
	} elseif ( function_exists( 'litespeed_finish_request' ) ) {
		litespeed_finish_request();
	}
	mankai_portal_pro_push_drain();
}

/**
 * Schedule the minute sweep once.
 *
 * @return void
 */
function mankai_portal_pro_push_schedule_sweep() {
	if ( function_exists( 'wp_next_scheduled' ) && wp_next_scheduled( 'mankai_portal_pro_push_sweep' ) ) {
		return;
	}
	if ( function_exists( 'wp_schedule_event' ) ) {
		wp_schedule_event( time() + 60, 'mankai_every_minute', 'mankai_portal_pro_push_sweep' );
	}
}

add_action( 'mankai_portal_pro_push_drain', 'mankai_portal_pro_push_drain', 10, 1 );
add_action( 'mankai_portal_pro_push_sweep', 'mankai_portal_pro_push_drain' );
add_action( 'init', 'mankai_portal_pro_push_schedule_sweep' );
add_filter( 'mankai_portal_jobs_queues', 'mankai_portal_pro_push_jobs_queue' );
