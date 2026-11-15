<?php
/**
 * Emails that go out even when switched off in the Email customizer.
 *
 * A chat visitor who gives their email is told a confirm-your-email link is on its way, and can't go
 * on with the conversation without it, so that email is never held back by its on/off switch. The
 * list shows its switch locked on, the switch handler refuses to turn it off, and the conversation
 * mailer sends it whatever the saved setting says.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether an email is always sent, whatever its on/off switch says.
 *
 * @param string $event_key Email key.
 * @return bool
 */
function mankai_portal_email_event_always_sent( $event_key ) {
	return in_array( (string) $event_key, array( 'conversation_identify_verify' ), true );
}
