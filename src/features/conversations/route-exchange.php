<?php
/**
 * Steps of the tokenized conversation URL route (see route.php).
 *
 * `mankai_conv_process_token_route()` validates the token once and hands a
 * validated result to the exchange here. Every cause of failure returns the
 * same result, so a bad selector, a wrong verifier and an expired link cannot be
 * told apart.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Counts a failed token attempt against the rate limit and returns the generic failure result, identical for every cause.
 *
 * @param string $selector Selector from the URL.
 * @return array{kind:string,status:int,page:string}
 */
function mankai_conv_token_route_failure_result( $selector ) {
	if ( function_exists( 'mankai_pi_rate_limit' ) && function_exists( 'mankai_pi_client_ip' ) ) {
		mankai_pi_rate_limit( 'conv_token_route', array( mankai_pi_client_ip(), $selector ), 10, 600 );
	}
	return array(
		'kind'   => 'failure',
		'status' => 200,
		'page'   => 'failure',
	);
}

/**
 * A rating link lets this browser rate that one conversation and nothing else: no session, no thread in the chat
 * cookie, only a rating grant with its own token (mankai_conv_public_rate_grant()). Rating links last a month and can
 * be forwarded, so they must not open the conversation.
 *
 * @param array<string,mixed> $validated mankai_conv_token_validate() result for a `csat` token.
 * @return array{kind:string,status:int,location:string}
 */
function mankai_conv_token_route_rate_grant( array $validated ) {
	$cid = absint( $validated['conversation_id'] ?? 0 );
	if ( $cid && function_exists( 'mankai_conv_public_ensure_visitor' ) && function_exists( 'mankai_conv_public_write_visitor_cookie' ) ) {
		$visitor              = mankai_conv_public_ensure_visitor();
		$visitor['rate_cid']  = $cid;
		$visitor['rate_csrf'] = bin2hex( random_bytes( 16 ) );
		mankai_conv_public_write_visitor_cookie( $visitor );
	}
	return array(
		'kind'     => 'redirect',
		'status'   => 303,
		'location' => mankai_conv_token_route_clean_url( 'csat', $cid ),
	);
}

/**
 * Exchanges a validated token for a session and returns the redirect result. A rating link only gets its rating grant.
 *
 * @param array<string,mixed> $validated mankai_conv_token_validate() result that matched the URL purpose.
 * @param string              $purpose   Purpose named in the URL.
 * @return array{kind:string,status:int,location?:string,html?:string}
 */
function mankai_conv_token_route_exchange( array $validated, $purpose ) {
	if ( 'csat' === (string) ( $validated['purpose'] ?? '' ) ) {
		return mankai_conv_token_route_rate_grant( $validated );
	}
	if ( function_exists( 'mankai_conv_start_session' ) ) {
		mankai_conv_start_session( $validated );
	}

	$exchanged_cid = absint( $validated['conversation_id'] ?? 0 );
	$location      = mankai_conv_token_route_clean_url( $purpose, $exchanged_cid );

	/*
	 * Cookie set on the email-click response is often missing on the next
	 * hop. A one-time first-party ticket lets Messages start the session
	 * even when Safari/Chrome dropped the Lax cookie. Never put the
	 * verifier back on the clean URL (SEC-3).
	 */
	if ( $exchanged_cid && function_exists( 'mankai_conv_handoff_issue' ) && function_exists( 'add_query_arg' ) ) {
		$ticket = mankai_conv_handoff_issue(
			$exchanged_cid,
			absint( $validated['participant_id'] ?? 0 ),
			absint( $validated['token_id'] ?? 0 )
		);
		if ( is_string( $ticket ) && '' !== $ticket ) {
			$location = add_query_arg( 'cp_conv_handoff', $ticket, $location );
		}
	}

	return array(
		'kind'     => 'redirect',
		'status'   => 303,
		'location' => $location,
	);
}
