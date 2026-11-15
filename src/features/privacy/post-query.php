<?php
/**
 * Finding a person's records among Mankai's post types.
 *
 * Every record Mankai keeps about a client is a post that names the client in its meta: the
 * account's user id (client_user_id) and/or the email address (client_email). One query finds
 * them all for a set of post types. Trashed posts are included, because a record in the trash is
 * still data about the person.
 *
 * Erasing marks each record it has made anonymous with a meta key (mankai_privacy_erased_key()), so the
 * next batch, and a second run of the same request, skip it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Meta key that marks a record the eraser has already made anonymous.
 *
 * @return string
 */
function mankai_privacy_erased_key() {
	return '_mankai_privacy_erased';
}

/**
 * Post ids that belong to the person.
 *
 * @param string[]            $types   Post types.
 * @param array<string,mixed> $subject From mankai_privacy_subject(): needs email and user_id.
 * @param array<string,mixed> $keys    user: meta key holding the account id. email: meta keys holding the
 *                                     address. extra: meta key => values, for records tied to the person
 *                                     through another record (a testimonial's session, say).
 * @param array<string,mixed> $args    limit (0 = all), offset, unerased (skip records already erased).
 * @return int[] Ascending.
 */
function mankai_privacy_post_ids( array $types, array $subject, array $keys, array $args = array() ) {
	global $wpdb;
	$types  = mankai_portal_post_types_with_legacy( $types ); // A site still moving its data has both names (core/stored-names.php).
	$conds  = array();
	$params = array_values( $types );
	$user   = (int) ( $subject['user_id'] ?? 0 );
	$email  = (string) ( $subject['email'] ?? '' );

	if ( $user > 0 && ! empty( $keys['user'] ) ) {
		$names    = mankai_portal_meta_keys_with_legacy( array( (string) $keys['user'] ) );
		$conds[]  = 'EXISTS ( SELECT 1 FROM %i mu WHERE mu.post_id = p.ID AND mu.meta_key IN (' . implode( ', ', array_fill( 0, count( $names ), '%s' ) ) . ') AND mu.meta_value = %s )';
		$params[] = $wpdb->postmeta;
		$params   = array_merge( $params, $names, array( (string) $user ) );
	}
	if ( '' !== $email && ! empty( $keys['email'] ) ) {
		$names    = mankai_portal_meta_keys_with_legacy( (array) $keys['email'] );
		$in       = implode( ', ', array_fill( 0, count( $names ), '%s' ) );
		$conds[]  = "EXISTS ( SELECT 1 FROM %i me WHERE me.post_id = p.ID AND me.meta_key IN ({$in}) AND LOWER( TRIM( me.meta_value ) ) = %s )";
		$params[] = $wpdb->postmeta;
		$params   = array_merge( $params, $names, array( $email ) );
	}
	foreach ( (array) ( $keys['extra'] ?? array() ) as $meta_key => $values ) {
		$values = array_values( array_unique( array_filter( array_map( 'strval', (array) $values ) ) ) );
		if ( ! $values ) {
			continue;
		}
		$in       = implode( ', ', array_fill( 0, count( $values ), '%s' ) );
		$conds[]  = "EXISTS ( SELECT 1 FROM %i mx WHERE mx.post_id = p.ID AND mx.meta_key = %s AND mx.meta_value IN ({$in}) )";
		$params[] = $wpdb->postmeta;
		$params[] = (string) $meta_key;
		$params   = array_merge( $params, $values );
	}
	if ( ! $conds ) {
		return array();
	}

	$types_in = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
	$sql      = "SELECT p.ID FROM %i p WHERE p.post_type IN ({$types_in}) AND p.post_status <> 'auto-draft' AND ( " . implode( ' OR ', $conds ) . ' )';
	// The posts table is the first placeholder in the statement, so it goes first in the list.
	array_unshift( $params, $wpdb->posts );
	if ( ! empty( $args['unerased'] ) ) {
		$sql     .= ' AND NOT EXISTS ( SELECT 1 FROM %i mg WHERE mg.post_id = p.ID AND mg.meta_key = %s )';
		$params[] = $wpdb->postmeta;
		$params[] = mankai_privacy_erased_key();
	}
	$sql  .= ' ORDER BY p.ID ASC';
	$limit = (int) ( $args['limit'] ?? 0 );
	if ( $limit > 0 ) {
		$sql     .= ' LIMIT %d OFFSET %d';
		$params[] = $limit;
		$params[] = max( 0, (int) ( $args['offset'] ?? 0 ) );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- core tables; the statement is built from placeholders only.
	$ids = $wpdb->get_col( $wpdb->prepare( $sql, $params ) );
	return array_values( array_map( 'intval', (array) $ids ) );
}
