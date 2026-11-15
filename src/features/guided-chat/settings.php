<?php
/**
 * Guided chat settings: one small option, smart defaults, nothing required.
 *
 * The guided chat lives inside the public chat bubble (features/conversations/widget.php). The bubble itself stays
 * off until the studio turns it on; this option only says whether that bubble opens on the guided topics (the
 * default) or goes straight to the plain message box.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option that stores the guided chat settings. */
if ( ! defined( 'MANKAI_GCHAT_OPTION' ) ) {
	define( 'MANKAI_GCHAT_OPTION', 'mankai_gchat_settings' );
}

/** Longest name the studio can give its chat assistant. */
if ( ! defined( 'MANKAI_GCHAT_NAME_MAX' ) ) {
	define( 'MANKAI_GCHAT_NAME_MAX', 60 );
}

/** Seconds a live chat request waits for a person before the visitor is sent back to the topics. */
if ( ! defined( 'MANKAI_GCHAT_LIVE_WAIT' ) ) {
	define( 'MANKAI_GCHAT_LIVE_WAIT', 60 );
}

/**
 * The topics the guided chat can offer, in the order they show. A topic with no data behind it never shows,
 * whatever its switch says (mankai_gchat_topics()).
 *
 * @return string[] Topic keys.
 */
function mankai_gchat_topic_keys() {
	return array( 'dates', 'packages', 'how', 'where', 'hours', 'portal', 'message', 'live' );
}

/**
 * Defaults for every setting.
 *
 * @return array<string,mixed>
 */
function mankai_gchat_default_settings() {
	return array(
		'enabled'      => true,
		'topics'       => array_fill_keys( mankai_gchat_topic_keys(), true ),
		'reply_days'   => 1,
		'live_handoff' => true,
		'hold_minutes' => 10,
		'name'         => '',
		'photo'        => 0,
		'live_staff'   => array(),
		'preset'       => '',
	);
}

/**
 * The stored settings laid over the defaults.
 *
 * @return array<string,mixed> enabled, topics (key => bool), reply_days (business days), live_handoff, hold_minutes, name (the
 *                             assistant's own name, '' for the standard one), photo (its picture, an attachment ID or 0),
 *                             live_staff (who gets live chat requests: user IDs, empty for everyone who answers Messages),
 *                             preset (the wording preset applied last, '' for none: wording-presets.php).
 */
function mankai_gchat_get_settings() {
	$stored   = get_option( MANKAI_GCHAT_OPTION, array() );
	$stored   = is_array( $stored ) ? $stored : array();
	$defaults = mankai_gchat_default_settings();
	$out      = array_merge( $defaults, array_intersect_key( $stored, $defaults ) );

	$topics = is_array( $stored['topics'] ?? null ) ? $stored['topics'] : array();
	foreach ( $defaults['topics'] as $key => $on ) {
		$defaults['topics'][ $key ] = array_key_exists( $key, $topics ) ? ! empty( $topics[ $key ] ) : $on;
	}
	$out['topics']       = $defaults['topics'];
	$out['enabled']      = ! empty( $out['enabled'] );
	$out['live_handoff'] = ! empty( $out['live_handoff'] );
	$out['reply_days']   = max( 1, min( 7, absint( $out['reply_days'] ) ) );
	$out['hold_minutes'] = max( 5, min( 30, absint( $out['hold_minutes'] ) ) );
	$out['name']         = mankai_gchat_clean_name( $out['name'] );
	$out['photo']        = is_scalar( $out['photo'] ) ? absint( $out['photo'] ) : 0;
	$out['live_staff']   = mankai_gchat_clean_ids( $out['live_staff'] );
	$out['preset']       = is_scalar( $out['preset'] ) ? sanitize_key( (string) $out['preset'] ) : '';
	return $out;
}

/**
 * Clean posted settings and store them. Only the keys the form owns are read.
 *
 * @param array<string,mixed> $posted Unslashed form values: enabled, topics (key => any), reply_days, live_handoff, hold_minutes,
 *                                    name, photo, live_staff, preset.
 * @return array<string,mixed> The stored settings.
 */
function mankai_gchat_save_settings( array $posted ) {
	$topics = array();
	$given  = is_array( $posted['topics'] ?? null ) ? $posted['topics'] : array();
	foreach ( mankai_gchat_topic_keys() as $key ) {
		$topics[ $key ] = ! empty( $given[ $key ] );
	}
	$clean = array(
		'enabled'      => ! empty( $posted['enabled'] ),
		'topics'       => $topics,
		'reply_days'   => max( 1, min( 7, absint( $posted['reply_days'] ?? 1 ) ) ),
		'live_handoff' => ! empty( $posted['live_handoff'] ),
		'hold_minutes' => max( 5, min( 30, absint( $posted['hold_minutes'] ?? 10 ) ) ),
		'name'         => mankai_gchat_clean_name( $posted['name'] ?? '' ),
		'photo'        => is_scalar( $posted['photo'] ?? 0 ) ? absint( $posted['photo'] ?? 0 ) : 0,
		'live_staff'   => mankai_gchat_clean_ids( $posted['live_staff'] ?? array() ),
		'preset'       => is_scalar( $posted['preset'] ?? '' ) ? sanitize_key( (string) ( $posted['preset'] ?? '' ) ) : '',
	);
	update_option( MANKAI_GCHAT_OPTION, $clean, false );
	return $clean;
}

/**
 * The assistant's name as stored: plain text on one line, cut to MANKAI_GCHAT_NAME_MAX characters.
 *
 * @param mixed $name Raw name.
 * @return string
 */
function mankai_gchat_clean_name( $name ) {
	$name = is_scalar( $name ) ? sanitize_text_field( (string) $name ) : '';
	return trim( function_exists( 'mb_substr' ) ? mb_substr( $name, 0, MANKAI_GCHAT_NAME_MAX ) : substr( $name, 0, MANKAI_GCHAT_NAME_MAX ) );
}

/**
 * A list of user IDs: positive whole numbers, each once.
 *
 * @param mixed $ids Raw list.
 * @return int[]
 */
function mankai_gchat_clean_ids( $ids ) {
	$ids = is_array( $ids ) ? array_filter( $ids, 'is_scalar' ) : array();
	return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
}

/**
 * Whether the public chat bubble opens on the guided topics.
 *
 * Needs the bubble itself to be on (features/conversations/widget.php decides that); this is only the guided switch.
 *
 * @return bool
 */
function mankai_gchat_enabled() {
	$settings = mankai_gchat_get_settings();
	return ! empty( $settings['enabled'] );
}
