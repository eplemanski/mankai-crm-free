<?php
/**
 * Sending queued webhook deliveries (webhooks.php), signing them, and the delivery log on each app's card.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How long to wait before the next try, by the number of tries made so far (about 15 hours over 5 retries).
 *
 * @param int $tries Tries made.
 * @return int Seconds.
 */
function mankai_api_webhook_retry_delay( $tries ) {
	$delays = array( 60, 300, 1800, 7200, 43200 );
	return $delays[ min( count( $delays ) - 1, max( 0, (int) $tries - 1 ) ) ];
}

/**
 * The signature header for a body.
 *
 * @param string $body   The body, exactly as sent.
 * @param string $secret The app's secret.
 * @param int    $time   Unix time.
 * @return string `t=<time>,v1=<hex>`.
 */
function mankai_api_webhook_signature( $body, $secret, $time ) {
	return 't=' . (int) $time . ',v1=' . hash_hmac( 'sha256', (int) $time . '.' . $body, (string) $secret );
}

/**
 * Send one delivery.
 *
 * @param array<string,mixed> $connection The connection.
 * @param string              $delivery   The delivery's id.
 * @param array<string,mixed> $payload    The event's payload.
 * @return array{ok:bool,code:string,retry:bool} `code`: the HTTP status, or why it was not sent.
 */
function mankai_api_webhook_send( array $connection, $delivery, array $payload ) {
	if ( '' === $connection['webhook_url'] || '' === $connection['webhook_secret'] || 'active' !== $connection['status'] ) {
		return array(
			'ok'    => false,
			'code'  => 'not_sending',
			'retry' => false,
		);
	}
	if ( '' !== mankai_api_webhook_url_problem( $connection['webhook_url'] ) ) {
		return array(
			'ok'    => false,
			'code'  => 'unsafe_address',
			'retry' => false,
		);
	}
	$body     = (string) wp_json_encode( array( 'delivery' => (string) $delivery ) + $payload );
	$response = wp_safe_remote_post(
		$connection['webhook_url'],
		array(
			'timeout'     => 5,
			'redirection' => 0,
			'body'        => $body,
			'headers'     => array(
				'Content-Type'     => 'application/json',
				'Mankai-Event'     => (string) ( $payload['event'] ?? '' ),
				'Mankai-Delivery'  => (string) $delivery,
				'Mankai-Signature' => mankai_api_webhook_signature( $body, $connection['webhook_secret'], time() ),
			),
		)
	);
	$status   = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
	return array(
		'ok'    => $status >= 200 && $status < 300,
		'code'  => $status > 0 ? (string) $status : 'no_answer',
		'retry' => true,
	);
}

/**
 * Send what is due in the queue (on Mankai's every-few-minutes cron, while webhooks are on).
 *
 * @return int How many were tried.
 */
function mankai_api_webhooks_cron() {
	if ( ! function_exists( 'mankai_portal_jobs_claim' ) || ! mankai_portal_jobs_ready() ) {
		return 0;
	}
	mankai_api_load();
	// Every app paused: the queue is held, not claimed, so no delivery is dropped or spends a try while paused.
	if ( mankai_api_all_paused() ) {
		return 0;
	}
	$jobs = mankai_portal_jobs_claim( mankai_api_webhook_queue(), 20 );
	foreach ( $jobs as $job ) {
		mankai_api_webhook_run_job( $job );
	}
	return count( $jobs );
}

/**
 * Run one claimed job: send it, then complete it, or have the queue try again later.
 *
 * @param array<string,mixed> $job The claimed job.
 * @return void
 */
function mankai_api_webhook_run_job( array $job ) {
	$payload    = is_array( $job['payload'] ?? null ) ? $job['payload'] : array();
	$token      = (string) ( $job['claim_token'] ?? '' );
	$connection = mankai_api_connection( (string) ( $payload['connection'] ?? '' ) );
	$delivery   = (string) ( $payload['delivery'] ?? '' );
	$event      = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : array();
	if ( null === $connection || '' === $delivery || mankai_api_all_paused() || ! mankai_api_webhook_still_wanted( $connection, $event ) ) {
		mankai_portal_jobs_complete( (int) $job['id'], $token );
		return;
	}
	$sent  = mankai_api_webhook_send( $connection, $delivery, $event );
	$tries = (int) ( $job['attempts'] ?? 1 );
	$last  = $tries >= (int) ( $job['max_attempts'] ?? 6 );
	if ( $sent['ok'] || ! $sent['retry'] ) {
		mankai_portal_jobs_complete( (int) $job['id'], $token );
	} else {
		mankai_portal_jobs_fail( (int) $job['id'], 'webhook answered ' . $sent['code'], mankai_api_webhook_retry_delay( $tries ), true, $token );
	}
	$outcome = $sent['ok'] ? 'delivered' : ( $sent['retry'] && ! $last ? 'retrying' : 'failed' );
	mankai_api_webhook_log_add( $connection['id'], (string) ( $event['event'] ?? '' ), $delivery, $outcome, $sent['code'] );
}

/**
 * The delivery log: connection id => its last 20 deliveries, newest first.
 *
 * @return array<string,array<int,array<string,mixed>>>
 */
function mankai_api_webhook_log() {
	$log = get_option( 'mankai_api_webhook_log', array() );
	return is_array( $log ) ? $log : array();
}

/**
 * Write one try to the delivery log.
 *
 * @param string $connection_id The connection's id.
 * @param string $event         Event name.
 * @param string $delivery      The delivery's id.
 * @param string $outcome       `delivered`, `retrying` or `failed`.
 * @param string $code          The HTTP status, or why it was not sent.
 * @return void
 */
function mankai_api_webhook_log_add( $connection_id, $event, $delivery, $outcome, $code ) {
	$log  = mankai_api_webhook_log();
	$rows = is_array( $log[ $connection_id ] ?? null ) ? $log[ $connection_id ] : array();
	$rows = array_values(
		array_filter(
			$rows,
			static function ( $row ) use ( $delivery ) {
				return ( $row['delivery'] ?? '' ) !== $delivery;
			}
		)
	);
	array_unshift(
		$rows,
		array(
			'at'       => time(),
			'event'    => sanitize_text_field( $event ),
			'delivery' => sanitize_key( $delivery ),
			'outcome'  => sanitize_key( $outcome ),
			'code'     => sanitize_key( $code ),
		)
	);
	$log[ $connection_id ] = array_slice( $rows, 0, 20 );
	update_option( 'mankai_api_webhook_log', $log, false );
}
