<?php
/**
 * Staff Messages tabs: which conversations each tab lists, and how many it holds.
 *
 * One rule per tab (mankai_conv_staff_bucket_sql()) feeds the list's rows (mankai_conv_staff_query_list()), the
 * tabs' counts (mankai_conv_staff_bucket_counts()) and every Messages badge
 * (mankai_conv_staff_needs_reply_count()), so a badge can never disagree with the list.
 *
 * Loaded on every request, not only staff ones: a push sent while a client posts carries the badge.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Workflow buckets. Keys are query values.
 *
 * @return array<string, string>
 */
function mankai_conv_staff_workspace_buckets() {
	// The tabs staff see. "All" and "Unclaimed" were dropped: Unclaimed only
	// repeated Needs Reply, and All buried the queue. Search still covers every
	// chat, and both keys still resolve (see mankai_conv_staff_bucket_keys()).
	return array(
		'needs_reply' => __( 'Needs Reply', 'mankai-crm' ),
		'waiting'     => __( 'Waiting on Client', 'mankai-crm' ),
		'closed'      => _x( 'Closed', 'conversation status: closed', 'mankai-crm' ),
	);
}

/**
 * Every bucket the list query understands, including the hidden ones that old
 * links, counts and search rely on.
 *
 * @return string[]
 */
function mankai_conv_staff_bucket_keys() {
	return array_values( array_unique( array_merge( array_keys( mankai_conv_staff_workspace_buckets() ), array( 'all', 'unclaimed' ) ) ) );
}

/**
 * Sanitize a bucket key. Empty becomes the default (`needs_reply`).
 *
 * @param string $bucket Raw bucket.
 * @return string
 */
function mankai_conv_staff_bucket_normalize( $bucket ) {
	$bucket = sanitize_key( (string) $bucket );
	$known  = mankai_conv_staff_bucket_keys();
	if ( in_array( $bucket, $known, true ) ) {
		return $bucket;
	}
	return 'needs_reply';
}

/**
 * Extra WHERE for a bucket. Empty string = no extra predicate.
 *
 * @param string $bucket Normalized bucket.
 * @return string
 */
function mankai_conv_staff_bucket_sql( $bucket ) {
	$bucket = sanitize_key( (string) $bucket );
	switch ( $bucket ) {
		case 'needs_reply':
			return "c.status = 'open' AND c.last_client_at IS NOT NULL AND (c.last_staff_at IS NULL OR c.last_client_at > c.last_staff_at)";
		case 'waiting':
			return "c.status = 'open' AND c.last_staff_at IS NOT NULL AND (c.last_client_at IS NULL OR c.last_staff_at >= c.last_client_at)";
		case 'unclaimed':
			return "c.status = 'open' AND c.last_staff_at IS NULL";
		case 'closed':
			return "c.status = 'closed'";
		case 'all':
			// Archived guest chats are records, not work; they stay off the rail.
			return "c.status NOT IN ('spam','archived')";
		default:
			return '';
	}
}

/**
 * Cheap per-bucket counts in one query. Scoped like the list when asked.
 *
 * Each count is its tab's own list rule (mankai_conv_staff_bucket_sql()), so a count and its rows cannot differ.
 *
 * @param int $scope_user_id When > 0, only conversations that user is on.
 * @return array<string, int>
 */
function mankai_conv_staff_bucket_counts( $scope_user_id = 0 ) {
	$zero = array_fill_keys( mankai_conv_staff_bucket_keys(), 0 );
	// The `mankai_conv_pre_staff_bucket_counts` filter may give the counts in place of the query (test suite only: MANKAI_PHPUNIT_SEAMS,
	// so a test without a database can set them). Read before the schema check.
	$pre = defined( 'MANKAI_PHPUNIT_SEAMS' ) ? apply_filters( 'mankai_conv_pre_staff_bucket_counts', null, absint( $scope_user_id ) ) : null;
	if ( is_array( $pre ) ) {
		return array_merge( $zero, $pre );
	}
	if ( ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return $zero;
	}

	global $wpdb;
	$convs = mankai_conv_table();
	$parts = mankai_conv_participants_table();
	$scope = absint( $scope_user_id );
	$join  = '';
	$args  = array();
	if ( $scope ) {
		$join   = " INNER JOIN {$parts} pscope ON pscope.conversation_id = c.id
			AND pscope.party_type = 'staff' AND pscope.revoked_at IS NULL AND pscope.user_id = %d ";
		$args[] = $scope;
	}

	$sums = array();
	foreach ( array_keys( $zero ) as $key ) {
		$sums[] = 'SUM(CASE WHEN ' . mankai_conv_staff_bucket_sql( $key ) . ' THEN 1 ELSE 0 END) AS `' . $key . '`';
	}
	$sql = 'SELECT ' . implode( ', ', $sums ) . " FROM {$convs} c{$join} WHERE c.merged_into_conversation_id = 0 AND c.deleted_at IS NULL";

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$row = $args
		? $wpdb->get_row( $wpdb->prepare( $sql, $args ), ARRAY_A ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is built above from table helpers, the fixed tab rules and the fixed scope JOIN; its only value (%d) is in $args.
		: $wpdb->get_row( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- no values: without a scope, $sql is only table helpers and the fixed tab rules.
	if ( ! is_array( $row ) ) {
		return $zero;
	}
	foreach ( $zero as $key => $unused ) {
		unset( $unused );
		$zero[ $key ] = absint( $row[ $key ] ?? 0 );
	}
	return $zero;
}

/**
 * How many conversations need the studio's reply: the rows the Needs Reply tab lists.
 *
 * Every Messages number outside the list reads this: the phone's bottom bar and Messages title, the
 * desktop navigation, the Overview's Inbox tile, and the phone app's icon (through a push). It is the
 * Needs Reply tab's own count, so the badge always equals the rows behind it. Waiting on Client and
 * Closed never count, and neither does a message somebody has not opened yet in a thread that was answered.
 *
 * @param int $scope_user_id When > 0, only conversations that user is on, as the list scopes them.
 * @return int
 */
function mankai_conv_staff_needs_reply_count( $scope_user_id = 0 ) {
	$counts = mankai_conv_staff_bucket_counts( $scope_user_id );
	return isset( $counts['needs_reply'] ) ? absint( $counts['needs_reply'] ) : 0;
}

/**
 * Which of some waiting conversations are only waiting because the client ticked a task card: every client row since
 * the studio last wrote is an event (a card done or declined), none is a message. Nothing was written to them, so
 * Today's Tasks does not ask for a reply.
 *
 * @param int[] $ids Conversation IDs from the Needs Reply tab.
 * @return int[] The ones among them that are card-only.
 */
function mankai_conv_staff_card_only_waiting_ids( array $ids ) {
	$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
	if ( ! $ids || ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return array();
	}
	global $wpdb;
	$holders  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	$messages = mankai_conv_messages_table();
	$sql      = 'SELECT c.id FROM ' . mankai_conv_table() . ' c WHERE c.id IN (' . $holders . ')'
		. " AND NOT EXISTS ( SELECT 1 FROM {$messages} m WHERE m.conversation_id = c.id AND m.author_type = 'client' AND m.kind <> 'event' AND ( c.last_staff_at IS NULL OR m.created_at > c.last_staff_at ) )";
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $sql is the table helpers, a fixed rule and one %d for each ID.
	return array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare( $sql, $ids ) ) );
}

/**
 * The conversations the Needs Reply tab lists, the one waiting longest first (the Overview's To do card
 * names the first few, Today's Tasks goes through all). It is the tab's own rule
 * (mankai_conv_staff_bucket_sql()), so these rows are always in the list and in its count.
 *
 * @param int $limit How many to bring (1 to 500).
 * @return int[] Conversation IDs.
 */
function mankai_conv_staff_oldest_waiting_ids( $limit = 3 ) {
	if ( ! function_exists( 'mankai_conv_schema_ready' ) || ! mankai_conv_schema_ready() ) {
		return array();
	}
	global $wpdb;
	$sql = 'SELECT c.id FROM ' . mankai_conv_table() . ' c WHERE c.merged_into_conversation_id = 0 AND c.deleted_at IS NULL AND ' . mankai_conv_staff_bucket_sql( 'needs_reply' ) . ' ORDER BY c.last_client_at ASC, c.id ASC LIMIT %d';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- $sql is the table helper, the tab's fixed rule and one %d placeholder.
	$ids = $wpdb->get_col( $wpdb->prepare( $sql, max( 1, min( 500, absint( $limit ) ) ) ) );
	return array_map( 'absint', (array) $ids );
}
