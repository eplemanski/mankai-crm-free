<?php
/**
 * The addresses typed into website chats: email claims.
 *
 * When a visitor types an address into a chat, Mankai stores it in an email claim and mails a
 * confirmation link to it. The claim holds the address and the name the visitor gave. It is the
 * visitor's statement, not proof: a claim for somebody's address can sit in a conversation that has
 * another client in it. So a claim never makes a conversation the person's (see messages.php); the
 * claim row itself, the address that was typed, is the person's data wherever it was typed. It is
 * exported on its own, and erased on its own (with the confirmation links sent for it), without
 * touching the conversation it sits in.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

mankai_privacy_load( 'subject.php' );
mankai_privacy_load( 'messages-erase.php' );

/**
 * SQL that matches a claim row to the person: their address, or the contact the claim was resolved to.
 *
 * @param array<string,mixed> $subject From mankai_privacy_subject().
 * @param string              $alias   Table alias of the claims table.
 * @return array{0:string,1:array<int,mixed>} The condition and its values; never matches when the person has no identity.
 */
function mankai_privacy_claim_match_sql( array $subject, $alias ) {
	$parts  = array();
	$params = array();
	if ( '' !== $subject['hash'] ) {
		$parts[]  = "{$alias}.email_hash = %s";
		$params[] = $subject['hash'];
	}
	if ( $subject['contact_ids'] ) {
		$parts[] = "{$alias}.matched_contact_id IN (" . implode( ', ', array_fill( 0, count( $subject['contact_ids'] ), '%d' ) ) . ')';
		$params  = array_merge( $params, $subject['contact_ids'] );
	}
	return array( $parts ? '(' . implode( ' OR ', $parts ) . ')' : '( 1 = 0 )', $params );
}

/**
 * The export item for the addresses typed into chats that are the person's.
 *
 * @param array<string,mixed> $subject From mankai_privacy_subject().
 * @return array<string,mixed>|null Null when there are none.
 */
function mankai_privacy_claim_item( array $subject ) {
	global $wpdb;
	if ( ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return null;
	}
	list( $match, $params ) = mankai_privacy_claim_match_sql( $subject, 'k' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the plugin's own table; $match is built from %d and %s only.
	$claims = (array) $wpdb->get_results( $wpdb->prepare( "SELECT k.email, k.claimed_name, k.state, k.created_at FROM %i k WHERE {$match} ORDER BY k.id ASC", array_merge( array( mankai_conv_claims_table() ), $params ) ), ARRAY_A );
	if ( ! $claims ) {
		return null;
	}
	$rows = array();
	foreach ( $claims as $claim ) {
		$given  = '' !== (string) $claim['claimed_name'] ? ' (' . (string) $claim['claimed_name'] . ')' : '';
		$rows[] = array(
			'name'  => mankai_privacy_export_time( (string) $claim['created_at'], true ) . ' - ' . __( 'address given in a website chat', 'mankai-crm' ),
			'value' => (string) $claim['email'] . $given . ' - ' . (string) $claim['state'],
		);
	}
	return array(
		'group_id'    => 'mankai-chat-claims',
		'group_label' => __( 'Mankai website chat addresses', 'mankai-crm' ),
		'item_id'     => 'mankai-chat-claims',
		'data'        => $rows,
	);
}

/**
 * Deletes the addresses typed into chats that are the person's, and the confirmation links sent for
 * them, in every conversation, without changing the conversations.
 *
 * @param array<string,mixed> $subject From mankai_privacy_subject().
 * @return int Claims deleted.
 */
function mankai_privacy_erase_claims( array $subject ) {
	global $wpdb;
	if ( ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return 0;
	}
	list( $match, $params ) = mankai_privacy_claim_match_sql( $subject, 'k' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the plugin's own table; $match is built from %d and %s only.
	$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT k.id FROM %i k WHERE {$match}", array_merge( array( mankai_conv_claims_table() ), $params ) ) ) );
	mankai_privacy_query_ids( 'DELETE FROM %i WHERE claim_id IN ({IDS})', array( mankai_conv_tokens_table() ), $ids );
	mankai_privacy_query_ids( 'DELETE FROM %i WHERE id IN ({IDS})', array( mankai_conv_claims_table() ), $ids );
	return count( $ids );
}
