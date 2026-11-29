<?php
/**
 * Guided chat wording: reading, filling and saving the editable lines.
 *
 * The assistant speaks through mankai_gchat_say( 'date_open', array( 'date' => 'Saturday, November 21' ) ). A line
 * the studio has not changed uses its default (wording-defaults.php); a line the studio edited uses the edit.
 * Either way the placeholders are filled from real data, so the same line works for every session type.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/wording-defaults.php';

/** Option that stores the lines a studio changed (line key => text). A line left at its default is not stored. */
if ( ! defined( 'MANKAI_GCHAT_WORDING_OPTION' ) ) {
	define( 'MANKAI_GCHAT_WORDING_OPTION', 'mankai_gchat_wording' );
}

/** Longest edited line, in characters. */
if ( ! defined( 'MANKAI_GCHAT_WORDING_MAX' ) ) {
	define( 'MANKAI_GCHAT_WORDING_MAX', 400 );
}

/**
 * The lines the studio changed.
 *
 * @return array<string,string> Line key => text, only for known keys with text.
 */
function mankai_gchat_wording_overrides() {
	$stored  = get_option( MANKAI_GCHAT_WORDING_OPTION, array() );
	$stored  = is_array( $stored ) ? $stored : array();
	$known   = mankai_gchat_wording_defaults();
	$retired = mankai_gchat_wording_retired();
	$out     = array();
	foreach ( $stored as $key => $text ) {
		$key = sanitize_key( (string) $key );
		if ( isset( $known[ $key ] ) && is_string( $text ) && '' !== trim( $text ) && ! in_array( trim( $text ), $retired[ $key ] ?? array(), true ) ) {
			$out[ $key ] = $text;
		}
	}
	return $out;
}

/**
 * Shipped wordings that describe something the chat no longer does, by line. The confirm line used to say a link
 * was sent; the email now carries a 6-digit code typed into the chat. A saved copy of one of these (the old default
 * or a preset the studio picked) gives way to the current wording; words the studio wrote themselves are kept, and
 * the code box shows under them either way.
 *
 * @return array<string,string[]>
 */
function mankai_gchat_wording_retired() {
	return array(
		'message_confirm' => array(
			'We sent a confirmation link to {email}. Open it so {studio} can reply to you by email.',
			'We sent a confirmation link to {email}. Open it so {studio} can reply by email.',
			'A confirmation link was sent to {email}. Please open it so {studio} can reply by email.',
			'We sent a confirmation link to {email}. Please open it so {studio} can reply by email.',
			'Open the link sent to {email} so {studio} can reply.',
			'We sent a link to {email}. Open it so {studio} can reply by email.',
		),
	);
}

/**
 * Fills the {placeholders} of a template. A placeholder with no value is removed along with one space before it.
 *
 * @param string               $template Template text.
 * @param array<string,scalar> $vars     Placeholder name => value.
 * @return string
 */
function mankai_gchat_wording_fill( $template, array $vars ) {
	$out = (string) preg_replace_callback(
		'/\s?\{([a-z_]+)\}/',
		static function ( $m ) use ( $vars ) {
			$value = isset( $vars[ $m[1] ] ) ? trim( (string) $vars[ $m[1] ] ) : '';
			if ( '' === $value ) {
				return '';
			}
			return ( ' ' === substr( $m[0], 0, 1 ) ? ' ' : '' ) . $value;
		},
		(string) $template
	);
	return trim( (string) preg_replace( '/\s{2,}/', ' ', $out ) );
}

/**
 * What the assistant says for a line: the studio's edit or the default, with the placeholders filled in.
 *
 * Plain text. Callers show it as text (textContent), never as markup.
 *
 * @param string               $key  Line key (mankai_gchat_wording_defaults()).
 * @param array<string,scalar> $vars Placeholder name => value. {studio} is filled in when left out.
 * @return string Empty for an unknown key.
 */
function mankai_gchat_say( $key, array $vars = array() ) {
	$defaults = mankai_gchat_wording_defaults();
	$key      = sanitize_key( (string) $key );
	if ( ! isset( $defaults[ $key ] ) ) {
		return '';
	}
	$overrides = mankai_gchat_wording_overrides();
	$template  = $overrides[ $key ] ?? $defaults[ $key ]['text'];
	if ( ! isset( $vars['studio'] ) ) {
		$vars['studio'] = mankai_gchat_studio_name();
	}
	if ( ! isset( $vars['assistant'] ) && false !== strpos( $template, '{assistant}' ) ) {
		$vars['assistant'] = mankai_gchat_assistant_intro( (string) $vars['studio'] );
	}
	if ( ! isset( $vars['reply_by'] ) && false !== strpos( $template, '{reply_by}' ) ) {
		$vars['reply_by'] = mankai_gchat_reply_by_label();
	}
	return mankai_gchat_wording_fill( $template, $vars );
}

/**
 * Example values for each placeholder, for the live preview on the settings page.
 *
 * @return array<string,string>
 */
function mankai_gchat_wording_sample_vars() {
	return array(
		'studio'    => mankai_gchat_studio_name(),
		'assistant' => mankai_gchat_assistant_intro( mankai_gchat_studio_name() ),
		'date'      => __( 'Saturday, November 21', 'mankai-crm' ),
		'time'      => __( '10:00 AM', 'mankai-crm' ),
		'type'      => __( 'Family session', 'mankai-crm' ),
		'minutes'   => (string) mankai_gchat_get_settings()['hold_minutes'],
		'name'      => __( 'Jordan', 'mankai-crm' ),
		'email'     => __( 'jordan@example.com', 'mankai-crm' ),
		'reply_by'  => mankai_gchat_reply_by_label(),
		'amount'    => function_exists( 'mankai_fb_booking_picker_price_label' ) ? (string) mankai_fb_booking_picker_price_label( 150 ) : '150',
		'delivery'  => __( '2 weeks', 'mankai-crm' ),
		'notice'    => __( '3 days', 'mankai-crm' ),
		'policy'    => __( 'Free changes up to 48 hours before your session.', 'mankai-crm' ),
		'count'     => '3',
		'staff'     => __( 'Alex', 'mankai-crm' ),
		'seconds'   => '60',
	);
}

/**
 * Clean the lines posted from the settings page and store them. A line that is empty or the same as its
 * default is dropped, so it follows the default again if the default ever improves.
 *
 * @param array<string,mixed> $posted Line key => text (unslashed).
 * @return array<string,string> The stored lines.
 */
function mankai_gchat_wording_save( array $posted ) {
	$defaults = mankai_gchat_wording_defaults();
	$clean    = array();
	foreach ( $posted as $key => $text ) {
		$key = sanitize_key( (string) $key );
		if ( ! isset( $defaults[ $key ] ) || ! is_string( $text ) ) {
			continue;
		}
		$text = sanitize_textarea_field( $text );
		$text = trim( (string) preg_replace( '/\s*\R\s*/', ' ', $text ) );
		if ( function_exists( 'mankai_portal_replace_em_dashes' ) ) {
			$text = mankai_portal_replace_em_dashes( $text );
		}
		$text = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, MANKAI_GCHAT_WORDING_MAX ) : substr( $text, 0, MANKAI_GCHAT_WORDING_MAX );
		if ( '' === $text || $text === $defaults[ $key ]['text'] ) {
			continue;
		}
		$clean[ $key ] = $text;
	}
	update_option( MANKAI_GCHAT_WORDING_OPTION, $clean, false );
	return $clean;
}
