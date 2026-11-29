<?php
/**
 * The English event lines a conversation's timeline stored ("Session reminder emailed", "Elijah joined the chat",
 * "Payment recorded"), as formats the stored-text reader (src/shared/stored-text.php) matches at display: English
 * format => its words in the language in force. The stored line itself never changes.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Event types whose stored line is read through mankai_conv_log_event_formats().
 *
 * @return string[]
 */
function mankai_conv_log_stored_event_types() {
	return array( 'emailed', 'gchat_joined', 'gchat_left', 'paid', 'booked', 'approved', 'signed' );
}

/**
 * English line => array( the line in the language in force ), for every event line a writer stores.
 *
 * @return array<string,array{0:string}>
 */
function mankai_conv_log_event_formats() {
	static $cache = array();
	$locale = function_exists( 'mankai_i18n_wanted_locale' ) ? (string) mankai_i18n_wanted_locale() : '';
	if ( isset( $cache[ $locale ] ) ) {
		return $cache[ $locale ];
	}
	$formats = array(
		'Payment recorded' => array( __( 'Payment recorded', 'mankai-crm' ) ),
		'Session booked'   => array( __( 'Session booked', 'mankai-crm' ) ),
		'Quote approved'   => array( __( 'Quote approved', 'mankai-crm' ) ),
		'Contract signed'  => array( __( 'Contract signed', 'mankai-crm' ) ),
		/* translators: %s: first name of the person from the studio who joined or left the chat. */
		'%s joined the chat' => array( __( '%s joined the chat', 'mankai-crm' ) ),
		/* translators: %s: first name of the person from the studio who joined or left the chat. */
		'%s left the chat'   => array( __( '%s left the chat', 'mankai-crm' ) ),
	);
	$english = static function ( callable $run ) {
		return function_exists( 'mankai_i18n_in_english' ) ? mankai_i18n_in_english( $run ) : $run();
	};
	// The emails a conversation logs, by the email log's own wording.
	if ( function_exists( 'mankai_conv_email_log_labels' ) ) {
		$now = mankai_conv_email_log_labels();
		foreach ( (array) $english( 'mankai_conv_email_log_labels' ) as $key => $line ) {
			if ( isset( $now[ $key ] ) && '' !== (string) $line ) {
				$formats[ (string) $line ] = array( (string) $now[ $key ] );
			}
		}
	}
	// The chat's own "joined" and "left" lines, unless the studio reworded them (then both versions are its words).
	if ( function_exists( 'mankai_gchat_say' ) ) {
		foreach ( array( 'live_joined', 'live_left' ) as $key ) {
			$line = static fn() => mankai_gchat_say( $key, array( 'staff' => '%s' ) );
			$from = (string) $english( $line );
			if ( '' !== $from && false !== strpos( $from, '%s' ) ) {
				$formats[ $from ] = array( (string) $line() );
			}
		}
	}
	$cache[ $locale ] = $formats;
	return $formats;
}
