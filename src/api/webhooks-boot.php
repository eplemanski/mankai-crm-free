<?php
/**
 * The webhook hooks, added on every request only while some connected app has a web address (webhooks.php). With none,
 * this adds nothing, so events are not even built.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An event happened: read the API and queue its deliveries.
 *
 * @param string              $name    Event name.
 * @param array<string,mixed> $payload Its payload.
 * @return void
 */
function mankai_api_webhooks_heard( $name, $payload ) {
	mankai_api_load();
	mankai_api_webhooks_on_event( (string) $name, is_array( $payload ) ? $payload : array() );
}

/**
 * Mankai's cron ran: send the deliveries that are due.
 *
 * @return void
 */
function mankai_api_webhooks_cron_hook() {
	mankai_api_load();
	mankai_api_webhooks_cron();
}

/**
 * Report the webhook queue to Mankai's job tools.
 *
 * @param string[] $queues Queue names.
 * @return string[]
 */
function mankai_api_webhooks_queues_hook( $queues ) {
	$queues   = is_array( $queues ) ? $queues : array();
	$queues[] = 'api_webhook';
	return $queues;
}

/**
 * Whether some connected app has a web address. The option is kept (and autoloaded) from the first request on: an
 * option WordPress cannot find costs a database query on every request, so a site that never used webhooks makes it
 * once as 0.
 *
 * @return bool
 */
function mankai_api_webhooks_listening() {
	$on = get_option( 'mankai_api_webhooks_on', null );
	if ( null === $on ) {
		if ( ! function_exists( 'wp_installing' ) || ! wp_installing() ) {
			add_option( 'mankai_api_webhooks_on', 0, '', true );
		}
		return false;
	}
	return (bool) $on;
}

if ( function_exists( 'get_option' ) && function_exists( 'add_option' ) && mankai_api_webhooks_listening() ) {
	add_action( 'mankai/event', 'mankai_api_webhooks_heard', 10, 2 ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- the event hook events.php fires.
	add_action( 'mankai_portal_automation_cron', 'mankai_api_webhooks_cron_hook', 40 );
	add_filter( 'mankai_portal_jobs_queues', 'mankai_api_webhooks_queues_hook' );
}
