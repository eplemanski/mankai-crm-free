<?php
/**
 * Webhooks: Mankai tells a connected app that something happened, by sending the event to the web address the app or
 * the studio set (plan section 4.2, phase 5).
 *
 * - Only events the app's scopes cover go to it, and nothing while it, or every app, is paused, or while the event's
 *   area is off for it. An AI assistant hears nothing about a client kept away from AI (privacy.php).
 * - The body is the event's payload: ids and plain facts, never a client's words or contact details.
 * - It is signed with the app's secret, shown once: `Mankai-Signature: t=<unix time>,v1=<hex HMAC-SHA256 of
 *   "<t>.<body>">`. `Mankai-Event` names the event, `Mankai-Delivery` the delivery (the same on every retry).
 * - Only https addresses on the public internet: never a private, local or reserved address, checked when the address
 *   is set and again before every send, with redirects off.
 * - Sent from the jobs queue (`api_webhook`), never while the page that caused it is loading. A delivery that does not
 *   get a 2xx answer is tried again up to 5 times, over about 15 hours. The last 20 deliveries per app are on its card.
 * - Nothing listens, and nothing is built or queued, while no app has a web address (`mankai_api_webhooks_on`).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The jobs queue deliveries wait in.
 *
 * @return string
 */
function mankai_api_webhook_queue() {
	return 'api_webhook';
}

/**
 * What is wrong with a web address for webhooks, or ''.
 *
 * @param string $url The address.
 * @return string
 */
function mankai_api_webhook_url_problem( $url ) {
	$url = trim( (string) $url );
	if ( 'https' !== strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ) ) {
		return __( 'The address has to start with https://.', 'mankai-crm' );
	}
	if ( strlen( $url ) > 500 || false === wp_http_validate_url( $url ) ) {
		return __( 'Mankai only sends to public web addresses, never to one inside your own network.', 'mankai-crm' );
	}
	return '';
}

/**
 * A new signing secret.
 *
 * @return string 64 hex characters.
 */
function mankai_api_webhook_new_secret() {
	return bin2hex( random_bytes( 32 ) );
}

/**
 * Set or clear a connection's web address. A new address gets a new secret.
 *
 * @param array<string,mixed> $connection The connection.
 * @param string              $url        The address, or '' to stop sending.
 * @return array{connection:array<string,mixed>,secret:string}|WP_Error The connection as saved, and the new secret
 *                                                                       ('' when there is none to show).
 */
function mankai_api_webhook_set( array $connection, $url ) {
	$url = trim( (string) $url );
	if ( '' === $url ) {
		$connection['webhook_url']    = '';
		$connection['webhook_secret'] = '';
		return array(
			'connection' => mankai_api_connection_save( $connection ),
			'secret'     => '',
		);
	}
	$problem = mankai_api_webhook_url_problem( $url );
	if ( '' !== $problem ) {
		return new WP_Error( 'mankai_api_invalid', $problem, array( 'status' => 400 ) );
	}
	$secret = '';
	if ( $url !== $connection['webhook_url'] || '' === $connection['webhook_secret'] ) {
		$secret                       = mankai_api_webhook_new_secret();
		$connection['webhook_secret'] = $secret;
	}
	$connection['webhook_url'] = $url;
	return array(
		'connection' => mankai_api_connection_save( $connection ),
		'secret'     => $secret,
	);
}

/**
 * Whether an event goes to a connection.
 *
 * @param array<string,mixed> $connection The connection.
 * @param array<string,mixed> $event      The event's definition.
 * @param array<string,mixed> $payload    The payload.
 * @return bool
 */
function mankai_api_webhook_wants( array $connection, array $event, array $payload ) {
	if ( '' === $connection['webhook_url'] || 'active' !== $connection['status'] || 'addon' === $connection['kind'] ) {
		return false;
	}
	if ( ! mankai_api_scopes_cover( $connection['scopes'], (string) $event['scope'] ) ) {
		return false;
	}
	$area = array(
		'name'  => '',
		'scope' => (string) $event['scope'],
		'risk'  => 'read',
	);
	if ( 'off' === mankai_api_mode_for( $area, $connection ) ) {
		return false;
	}
	return 'assistant' !== $connection['kind'] || ! mankai_api_event_names_kept_client( is_array( $payload['data'] ?? null ) ? $payload['data'] : array() );
}

/**
 * Whether a queued delivery may still go, asked again just before each try: a delivery waits, and retries for hours,
 * while the studio may take a scope away, turn the area off or keep the client away from AI. An event outside the
 * catalog (a workflow's own step) is checked for the kept client only.
 *
 * @param array<string,mixed> $connection The connection.
 * @param array<string,mixed> $payload    The payload as queued.
 * @return bool
 */
function mankai_api_webhook_still_wanted( array $connection, array $payload ) {
	$event = mankai_api_event( (string) ( $payload['event'] ?? '' ) );
	if ( null !== $event ) {
		return mankai_api_webhook_wants( $connection, $event, $payload );
	}
	return 'assistant' !== $connection['kind'] || ! mankai_api_event_names_kept_client( is_array( $payload['data'] ?? null ) ? $payload['data'] : array() );
}

/**
 * Whether an event's data is about a client kept away from AI: by the client's id, the person who viewed, or the
 * session, gallery, quote or conversation it is on.
 *
 * @param array<string,mixed> $data The event's data.
 * @return bool
 */
function mankai_api_event_names_kept_client( array $data ) {
	if ( array() === mankai_api_clients_kept_from_ai() ) {
		return false;
	}
	$clients = array( (int) ( $data['client_id'] ?? 0 ), (int) ( $data['viewer_id'] ?? 0 ) );
	foreach ( array( 'session', 'gallery', 'quote', 'conversation' ) as $type ) {
		if ( isset( $data[ $type . '_id' ] ) && is_numeric( $data[ $type . '_id' ] ) ) {
			$clients[] = mankai_api_record_client_id( $type, (int) $data[ $type . '_id' ] );
		}
	}
	foreach ( $clients as $client ) {
		if ( $client > 0 && mankai_api_client_kept_from_ai( $client ) ) {
			return true;
		}
	}
	return false;
}

/**
 * An event happened (`mankai/event`, added only while some app has a web address): queue a delivery for each app it
 * goes to.
 *
 * @param string              $name    Event name.
 * @param array<string,mixed> $payload Its payload.
 * @return int How many were queued.
 */
function mankai_api_webhooks_on_event( $name, $payload ) {
	$event = mankai_api_event( (string) $name );
	if ( null === $event || ! is_array( $payload ) || mankai_api_all_paused() || ! function_exists( 'mankai_portal_jobs_enqueue' ) ) {
		return 0;
	}
	$queued = 0;
	foreach ( mankai_api_connections() as $connection ) {
		if ( ! mankai_api_webhook_wants( $connection, $event, $payload ) ) {
			continue;
		}
		$delivery = 'wh-' . strtolower( wp_generate_password( 16, false, false ) );
		$job      = mankai_portal_jobs_enqueue(
			mankai_api_webhook_queue(),
			array(
				'connection' => $connection['id'],
				'delivery'   => $delivery,
				'payload'    => $payload,
			),
			array(
				'idempotency_key' => $delivery,
				'max_attempts'    => 6,
				'replace_pending' => false,
			)
		);
		$queued  += $job ? 1 : 0;
	}
	return $queued;
}

/**
 * Turn the listener on or off: on while any connection has a web address. Called whenever connections are saved.
 *
 * @param array<string,array<string,mixed>> $connections Every connection.
 * @return void
 */
function mankai_api_webhooks_flag_refresh( array $connections ) {
	$on = false;
	foreach ( $connections as $connection ) {
		$on = $on || '' !== (string) ( $connection['webhook_url'] ?? '' );
	}
	if ( (bool) get_option( 'mankai_api_webhooks_on', false ) !== $on ) {
		update_option( 'mankai_api_webhooks_on', $on ? 1 : 0, true );
	}
}

require_once __DIR__ . '/webhooks-send.php';
