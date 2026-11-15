<?php
/**
 * Staff push for the guided chat: a visitor asks to chat live.
 *
 * The free guided chat (src/features/guided-chat/) fires `mankai_gchat_live_requested` when a visitor asks for a
 * person. This listener tells the people who get chat requests ("Who gets chat requests" in the chat settings;
 * everyone who answers Messages when nobody is ticked there) and who kept "Chat requests" on under Notifications. The
 * request waits about a minute, so the notice lives no longer than the request does. A conversation only exists once
 * somebody accepts, so the notice opens Messages on the request itself: the phone app shows it in a sheet with Accept
 * and Not now (src/mobile/chat-request.php), the desktop CRM as its card. Android phones and computers also show the
 * two answers as buttons on the notice. Accept opens the CRM with that answer, and the CRM sends it as the person
 * (their sign-in, the REST nonce and the "who gets chat requests" check); the worker never answers by itself. Not now
 * only closes the notice.
 *
 * Those same people count as reachable while no CRM screen of theirs is open (`mankai_gchat_live_reachable_staff`),
 * so a visitor can ask for a person while the studio is away from the desk with a phone in a pocket.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where a notice about one request opens: Messages on that request, and with an answer for its Accept button.
 *
 * @param string $id     Request id.
 * @param string $answer `accept`, or empty for the notice itself.
 * @return string
 */
function mankai_portal_pro_push_chat_request_url( $id, $answer = '' ) {
	$query = array( 'gchat_request' => sanitize_key( (string) $id ) );
	if ( '' !== $answer ) {
		$query['gchat_answer'] = sanitize_key( (string) $answer );
		// The page answers on opening only with this key (mankai_gchat_live_accept_key()).
		if ( function_exists( 'mankai_gchat_live_accept_key' ) ) {
			$query['gchat_key'] = mankai_gchat_live_accept_key( $id );
		}
	}
	return mankai_portal_pro_push_events_url( 'communications', $query );
}

/**
 * The people who get chat requests (the free chat's own list, the one its answer route checks).
 *
 * @return int[]
 */
function mankai_portal_pro_push_chat_request_staff() {
	return function_exists( 'mankai_gchat_live_staff_ids' ) ? array_values( array_map( 'absint', (array) mankai_gchat_live_staff_ids() ) ) : array();
}

/**
 * A visitor asked to chat live.
 *
 * @param array<string,mixed> $request The request (id, name, summary, expires).
 * @return void
 */
function mankai_portal_pro_push_on_live_request( $request ) {
	mankai_portal_pro_push_events_guard(
		static function () use ( $request ) {
			$request = is_array( $request ) ? $request : array();
			$name    = trim( (string) ( $request['name'] ?? '' ) );
			$summary = trim( (string) ( $request['summary'] ?? '' ) );
			$id      = sanitize_key( (string) ( $request['id'] ?? '' ) );
			$staff   = mankai_portal_pro_push_chat_request_staff();
			if ( '' === $id || ! $staff ) {
				mankai_portal_pro_push_chat_request_log( $id, $staff, array() );
				return;
			}
			$body = '' !== $name ? $name : __( 'A visitor on your website', 'mankai-crm' );
			if ( '' !== $summary ) {
				$body .= '. ' . $summary;
			}
			$jobs = mankai_portal_pro_push_events_send(
				'chat.request',
				__( 'Someone wants to chat live', 'mankai-crm' ),
				$body,
				__( 'A visitor wants to chat live.', 'mankai-crm' ),
				array(
					'url'           => mankai_portal_pro_push_chat_request_url( $id ),
					'tag'           => 'gchat-live-' . $id,
					'urgency'       => 'high',
					'ttl'           => max( 10, min( 120, (int) ( $request['expires'] ?? 0 ) - time() ) ),
					'collapse_key'  => 'gchat-live-' . $id,
					'recipients'    => $staff,
					// The visitor is never the one being told, even when signed in.
					'include_actor' => true,
					'actions'       => array(
						array(
							'action' => 'accept',
							'title'  => __( 'Accept', 'mankai-crm' ),
							'url'    => mankai_portal_pro_push_chat_request_url( $id, 'accept' ),
						),
						array(
							'action' => 'decline',
							'title'  => __( 'Not now', 'mankai-crm' ),
							'url'    => '',
						),
					),
				)
			);
			// The request waits about a minute: its notices go out when the visitor's own request ends, not on WP-Cron.
			if ( $jobs ) {
				mankai_portal_pro_push_send_after_response();
			}
			mankai_portal_pro_push_chat_request_log( $id, $staff, $jobs );
		}
	);
}
add_action( 'mankai_gchat_live_requested', 'mankai_portal_pro_push_on_live_request' );

/**
 * One line in the plugin's debug log (src/core/log.php, off unless MANKAI_DEBUG_LOG or the WordPress debug log is on)
 * per chat request: who gets chat requests, and how many notices were queued for them (none: no device, or
 * "Chat requests" turned off).
 *
 * @param string    $id    Request id.
 * @param int[]     $staff People who get chat requests.
 * @param int[]|int $jobs  Notices queued.
 * @return void
 */
function mankai_portal_pro_push_chat_request_log( $id, array $staff, $jobs ) {
	if ( function_exists( 'mankai_log' ) ) {
		mankai_log( sprintf( 'Push: chat request %s, people who get chat requests [%s], %d notice(s) queued and sent when the request ends.', $id, implode( ',', $staff ), count( (array) $jobs ) ), 'debug' );
	}
}

/**
 * Adds the people a chat request notice would reach: they get chat requests, have a device with notifications on,
 * and kept "Chat requests" on.
 *
 * @param mixed $reachable Staff already reachable another way.
 * @param mixed $staff     Staff who get live chat requests.
 * @return int[]
 */
function mankai_portal_pro_push_chat_reachable( $reachable, $staff ) {
	$out = is_array( $reachable ) ? array_map( 'absint', $reachable ) : array();
	foreach ( is_array( $staff ) ? $staff : array() as $user_id ) {
		if ( function_exists( 'mankai_portal_pro_push_user_can_receive' ) && mankai_portal_pro_push_user_can_receive( absint( $user_id ), 'chat_requests', true, 0 ) ) {
			$out[] = absint( $user_id );
		}
	}
	return array_values( array_unique( $out ) );
}
add_filter( 'mankai_gchat_live_reachable_staff', 'mankai_portal_pro_push_chat_reachable', 10, 2 );
