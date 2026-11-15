<?php
/**
 * Conversation audit log.
 *
 * Every security-relevant transition writes a row here: token issue/use/revoke,
 * claim lifecycle, merges, notification decisions, purges. IP addresses are
 * stored **hashed only** (SEC-12), and no message body, token, or URL ever
 * reaches this table.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Hash the requesting IP for storage.
 *
 * Salted with the site's auth salt so the digests are not a rainbow-table lookup
 * across installs, and so they cannot be correlated with any other system.
 *
 * @param string $ip Optional explicit IP; defaults to REMOTE_ADDR.
 * @return string 64-char hex digest, or '' when no IP is available.
 */
function mankai_conv_hash_ip( $ip = null ) {
	if ( null === $ip ) {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}
	$ip = trim( (string) $ip );
	if ( '' === $ip ) {
		return '';
	}
	$salt = function_exists( 'wp_salt' ) ? wp_salt( 'cp_conv_ip_v1' ) : '';
	return hash( 'sha256', $salt . '|' . $ip );
}

/**
 * Write one audit row.
 *
 * @param int                 $conversation_id Conversation ID (0 for global events).
 * @param string              $event           Event name; see DATA_MODEL.md §9.
 * @param array<string,mixed> $meta            Small JSON-able detail. **Never** a body, token, or full URL.
 * @param array<string,mixed> $args            actor_type, actor_id, ip.
 * @return int Row ID, or 0.
 */
function mankai_conv_log_event( $conversation_id, $event, array $meta = array(), array $args = array() ) {
	global $wpdb;

	$event = sanitize_key( (string) $event );
	if ( '' === $event || ! mankai_conv_schema_ready() ) {
		return 0;
	}

	$actor_type = (string) ( $args['actor_type'] ?? 'system' );
	if ( ! in_array( $actor_type, array( 'staff', 'client', 'system', 'automation', 'assistant' ), true ) ) {
		$actor_type = 'system';
	}

	$ok = $wpdb->insert(
		mankai_conv_events_table(),
		array(
			'conversation_id' => absint( $conversation_id ),
			'event'           => substr( $event, 0, 48 ),
			'actor_type'      => $actor_type,
			'actor_id'        => absint( $args['actor_id'] ?? 0 ),
			'ip_hash'         => mankai_conv_hash_ip( $args['ip'] ?? null ),
			'meta'            => empty( $meta ) ? null : wp_json_encode( $meta ),
			'created_at'      => gmdate( 'Y-m-d H:i:s' ),
		),
		array( '%d', '%s', '%s', '%d', '%s', '%s', '%s' )
	);

	return $ok ? (int) $wpdb->insert_id : 0;
}
