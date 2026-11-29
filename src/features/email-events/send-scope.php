<?php
/**
 * Email events: every email is written in the language of the person it is for.
 *
 * Sending an event is mankai_portal_email_events_send_event_unscoped() (mankai-crm-email-events.php). This is the
 * function everything calls: it runs that one with the plugin's words in the language of the client it is for (their own,
 * else the language saved with the lead it is about, else the studio's "Language for clients"), or in the "CRM
 * language" for the notices that go to the studio itself, whoever's request triggered the send (language/scope.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Who an email event is written for.
 *
 * @param string $event_key Event key.
 * @return string 'staff' for a notice to the studio, else 'client'.
 */
function mankai_portal_email_events_audience( $event_key ) {
	$studio = function_exists( 'mankai_portal_email_events_studio_event_keys' ) ? mankai_portal_email_events_studio_event_keys() : array();
	return in_array( sanitize_key( (string) $event_key ), $studio, true ) ? 'staff' : 'client';
}

/**
 * The client a live email is for, found the way its recipient is (mankai_portal_email_events_find_live_recipient()): the
 * address an override names, the owner of the session, the client user, the client's email. Their language is the one the
 * email is written in.
 *
 * @param array<string,mixed> $context Send context.
 * @return int A WordPress user ID, or 0 when the context names no client with an account (a lead, a guest).
 */
function mankai_portal_email_events_client_user_id( $context ) {
	$context = is_array( $context ) ? $context : array();
	if ( ! empty( $context['_override_recipient'] ) && is_email( (string) $context['_override_recipient'] ) ) {
		$user = get_user_by( 'email', (string) $context['_override_recipient'] );
		return $user ? (int) $user->ID : 0;
	}
	$project_id = max( 0, (int) ( $context['project_id'] ?? 0 ) );
	$owner      = $project_id && function_exists( 'mankai_portal_get_project_owner' ) ? mankai_portal_get_project_owner( $project_id ) : 0;
	if ( $owner ) {
		return (int) $owner;
	}
	if ( ! empty( $context['client_user_id'] ) ) {
		return max( 0, (int) $context['client_user_id'] );
	}
	$email = (string) ( $context['client_email'] ?? '' );
	$user  = '' !== $email && is_email( $email ) ? get_user_by( 'email', $email ) : false;
	return $user ? (int) $user->ID : 0;
}

/**
 * The language saved with the lead an email is about (mankai_lead_locale(): the language its form was shown in, or the one
 * staff set), for a recipient with no WordPress account.
 *
 * @param array<string,mixed> $context Send context.
 * @return string A locale, or '' when the context names no lead or the lead has no language saved.
 */
function mankai_portal_email_events_lead_locale( $context ) {
	$lead_id = is_array( $context ) ? max( 0, (int) ( $context['lead_id'] ?? 0 ) ) : 0;
	return $lead_id && function_exists( 'mankai_lead_locale' ) ? (string) mankai_lead_locale( $lead_id ) : '';
}

/**
 * Send one email event, in the right language: the studio's for a notice to the studio, a client's own language for mail
 * to a client, else the language saved with the lead the email is about when the recipient has no account, else the
 * studio's language for clients. A test send goes to the studio's test address in the studio's language. An email an
 * add-on has taken over (takeover.php) is not sent: the answer says skipped and names the add-on.
 *
 * @param string              $event_key Event key.
 * @param array<string,mixed> $context   Send context.
 * @param array<string,mixed> $args      is_test, force.
 * @return array<string,mixed> The send result.
 */
function mankai_portal_email_events_send_event( $event_key, $context = array(), $args = array() ) {
	// An email an add-on sends now in Mankai's place goes no further (takeover.php).
	$taken = function_exists( 'mankai_email_takeover_skip' ) ? mankai_email_takeover_skip( $event_key, (array) $args ) : null;
	if ( null !== $taken ) {
		return $taken;
	}
	$audience = mankai_portal_email_events_audience( $event_key );
	$to_one   = 'client' === $audience && empty( $args['is_test'] );
	$client   = $to_one ? mankai_portal_email_events_client_user_id( $context ) : 0;
	$send     = static function () use ( $event_key, $context, $args ) {
		// The mail leaves the browser: its images stay the JPEG copies even when a page is being drawn (src/features/light-images/webp-serve.php).
		return function_exists( 'mankai_light_images_without_webp' )
			? mankai_light_images_without_webp(
				static function () use ( $event_key, $context, $args ) {
					return mankai_portal_email_events_send_event_unscoped( $event_key, $context, $args );
				}
			)
			: mankai_portal_email_events_send_event_unscoped( $event_key, $context, $args );
	};
	$lead     = $to_one && ! $client ? mankai_portal_email_events_lead_locale( $context ) : '';
	if ( '' !== $lead && function_exists( 'mankai_i18n_with_locale' ) ) {
		return mankai_i18n_with_locale( $lead, $send );
	}
	return mankai_i18n_with( $audience, $send, $client );
}
