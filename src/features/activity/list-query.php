<?php
/**
 * What the Activity list reads: one page of the log, newest first, and how many events match the
 * search and filters in all.
 *
 * The rules are the feed's (src/shared/activity-feed.php): level 1 and up, which is what clients did,
 * what the studio did and the automatic emails, and the rows are normalized, primed and turned into
 * sentences by the feed's own functions. What the feed can't do lives here, as prepared SQL against
 * the same table: a page number with a total, and a search.
 * The filters come from list-request.php; the markup is list-columns.php and list-rows.php.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The WHERE of the list for some filters: its clauses joined, and what fills them, in order.
 *
 * @param array<string,mixed> $filters From mankai_portal_activity_list_filters().
 * @param bool                $finance Whether the viewer may see amounts (the search never reaches them if not).
 * @return array{0:string,1:array<int,mixed>}
 */
function mankai_portal_activity_list_where( array $filters, $finance ) {
	// Level 1 and up: what the Activity page shows. Level 0 is the session page's own.
	$where  = array( 'level >= %d' );
	$values = array( 1 );
	if ( '' !== (string) ( $filters['from'] ?? '' ) ) {
		$where[]  = 'created_at >= %s';
		$values[] = $filters['from'] . ' 00:00:00';
	}
	if ( '' !== (string) ( $filters['to'] ?? '' ) ) {
		$where[]  = 'created_at <= %s';
		$values[] = $filters['to'] . ' 23:59:59';
	}
	if ( '' !== (string) ( $filters['kind'] ?? '' ) ) {
		$where[]  = 'kind = %s';
		$values[] = $filters['kind'];
	}
	// The log keeps who did it as client, user (the studio) or system; the page says client, staff or system.
	$actors = array(
		'client' => 'client',
		'staff'  => 'user',
		'system' => 'system',
	);
	if ( isset( $actors[ (string) ( $filters['by'] ?? '' ) ] ) ) {
		$where[]  = 'actor_type = %s';
		$values[] = $actors[ $filters['by'] ];
	}
	if ( (int) ( $filters['client'] ?? 0 ) > 0 ) {
		$where[]  = 'client_user_id = %d';
		$values[] = (int) $filters['client'];
	}
	$search = mankai_portal_activity_list_search_clause( (string) ( $filters['search'] ?? '' ), $finance );
	if ( $search ) {
		$where[] = $search[0];
		$values  = array_merge( $values, $search[1] );
	}
	return array( implode( ' AND ', $where ), $values );
}

/**
 * The clause a search adds: an event matches when its headline or notes hold the words, or when it
 * is about, or was done by, a person whose name, login or email does, or about a session, lead, quote,
 * invoice or gallery whose title (or client's name) does.
 *
 * @param string $search  The words.
 * @param bool   $finance Whether the viewer may see amounts. A money event's stored headline holds its
 *                        amount, so for anyone else the words are not looked for in money events at all.
 * @return array{0:string,1:array<int,mixed>}|array{} The clause and its values; empty without a search.
 */
function mankai_portal_activity_list_search_clause( $search, $finance ) {
	global $wpdb;

	$search = trim( (string) $search );
	if ( '' === $search ) {
		return array();
	}
	$like   = '%' . $wpdb->esc_like( $search ) . '%';
	$text   = '( title LIKE %s OR description LIKE %s )';
	$parts  = array( $finance ? $text : "( kind <> 'money' AND " . $text . ' )' );
	$values = array( $like, $like );

	$found = mankai_portal_activity_list_search_ids( $search );
	if ( $found['users'] ) {
		$in      = implode( ', ', array_fill( 0, count( $found['users'] ), '%d' ) );
		$parts[] = 'client_user_id IN (' . $in . ')';
		$parts[] = 'actor_user_id IN (' . $in . ')';
		$values  = array_merge( $values, $found['users'], $found['users'] );
	}
	if ( $found['posts'] ) {
		$in      = implode( ', ', array_fill( 0, count( $found['posts'] ), '%d' ) );
		$parts[] = 'session_id IN (' . $in . ')';
		$parts[] = "( object_type IN ( 'session', 'lead', 'quote', 'invoice', 'gallery' ) AND object_id IN (" . $in . ') )';
		$values  = array_merge( $values, $found['posts'], $found['posts'] );
	}
	return array( '( ' . implode( ' OR ', $parts ) . ' )', $values );
}

/**
 * The people and records a search words point at, as ids, with the names and titles WordPress
 * itself searches (up to 100 people and 100 records each way).
 *
 * @param string $search The words.
 * @return array{users:int[],posts:int[]}
 */
function mankai_portal_activity_list_search_ids( $search ) {
	$users = get_users(
		array(
			'search'         => '*' . $search . '*',
			'search_columns' => array( 'user_login', 'user_email', 'user_nicename', 'display_name' ),
			'fields'         => 'ID',
			'number'         => 100,
		)
	);

	$types = array();
	foreach ( array( 'MANKAI_PORTAL_SESSION_CPT', 'MANKAI_PORTAL_LEAD_CPT', 'MANKAI_QUOTE_CPT', 'MANKAI_PORTAL_INVOICE_CPT', 'MANKAI_PORTAL_GALLERY_CPT' ) as $constant ) {
		if ( defined( $constant ) ) {
			$types[] = constant( $constant );
		}
	}
	$posts = array();
	if ( $types ) {
		$base = array(
			'post_type'              => $types,
			'post_status'            => 'any',
			'fields'                 => 'ids',
			'posts_per_page'         => 100,
			'no_found_rows'          => true,
			'suppress_filters'       => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- WP_Query runs posts_* filters and get_posts() does not; another plugin must not change what the activity search finds.
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);
		// A lead or a quote with no account names its person in its own details.
		$named    = array(
			array(
				'key'     => 'mankai_client_name',
				'value'   => $search,
				'compare' => 'LIKE',
			),
		);
		$by_title = new WP_Query( $base + array( 's' => $search ) );
		$by_name  = new WP_Query( $base + array( 'meta_query' => $named ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the search words only, 100 records at most.
		$posts    = array_merge( (array) $by_title->posts, (array) $by_name->posts );
	}
	return array(
		'users' => array_values( array_unique( array_filter( array_map( 'absint', (array) $users ) ) ) ),
		'posts' => array_values( array_unique( array_filter( array_map( 'absint', $posts ) ) ) ),
	);
}

/**
 * The list's two statements for a WHERE, as SQL with a placeholder for every value and the values in order.
 *
 * @param array{0:string,1:array<int,mixed>} $where  From mankai_portal_activity_list_where().
 * @param int                                $limit  Events a page holds.
 * @param int                                $offset Events before the page.
 * @return array{count:array{0:string,1:array<int,mixed>},rows:array{0:string,1:array<int,mixed>}}
 *         count is how many events match; rows is the page, newest first.
 */
function mankai_portal_activity_list_statements( array $where, $limit, $offset ) {
	list( $clauses, $values ) = $where;
	$table                    = mankai_portal_activity_log_table_name();
	return array(
		'count' => array( 'SELECT COUNT(*) FROM %i WHERE ' . $clauses, array_merge( array( $table ), $values ) ),
		'rows'  => array(
			'SELECT * FROM %i WHERE ' . $clauses . ' ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d',
			array_merge( array( $table ), $values, array( max( 1, (int) $limit ), max( 0, (int) $offset ) ) ),
		),
	);
}

/**
 * One page of the list: the events that match, newest first, each with its sentence, and the totals
 * the pages are drawn from.
 *
 * @param array<string,mixed> $filters  From mankai_portal_activity_list_filters().
 * @param bool|null           $finance  Whether amounts may show; the viewer's right to manage money by default.
 * @param int|null            $per_page Events a page holds; the list's page size by default (the export asks for its whole cap).
 * @return array{rows:array<int,array<string,mixed>>,total:int,paged:int,per_page:int,max_pages:int}
 *         Each row is the feed's (mankai_portal_activity_feed()): its log columns, `timestamp`, `day` and `line`.
 *         Empty until the log table has its version 2 columns.
 */
function mankai_portal_activity_list( array $filters, $finance = null, $per_page = null ) {
	global $wpdb;

	$per_page = null === $per_page ? mankai_portal_activity_list_page_size() : max( 1, (int) $per_page );
	$page     = array(
		'rows'      => array(),
		'total'     => 0,
		'paged'     => 1,
		'per_page'  => $per_page,
		'max_pages' => 1,
	);
	if ( ! function_exists( 'mankai_portal_activity_log_schema_ready' ) || ! mankai_portal_activity_log_schema_ready() ) {
		return $page;
	}
	$finance = null === $finance ? ( function_exists( 'mankai_portal_user_can_manage_finance' ) && mankai_portal_user_can_manage_finance() ) : (bool) $finance;

	// The WHERE, and with it the search's lookups of people and records, is built once for both statements.
	$where                  = mankai_portal_activity_list_where( $filters, $finance );
	list( $query, $values ) = mankai_portal_activity_list_statements( $where, $per_page, 0 )['count'];
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- the plugin's own table; the SQL is fixed fragments and every value a placeholder (mankai_portal_activity_list_where()).
	$page['total'] = (int) $wpdb->get_var( $wpdb->prepare( $query, $values ) );
	if ( $page['total'] < 1 ) {
		return $page;
	}
	$page['max_pages'] = max( 1, (int) ceil( $page['total'] / $per_page ) );
	$page['paged']     = min( max( 1, (int) ( $filters['paged'] ?? 1 ) ), $page['max_pages'] );

	list( $query, $values ) = mankai_portal_activity_list_statements( $where, $per_page, ( $page['paged'] - 1 ) * $per_page )['rows'];
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- as above.
	$found = $wpdb->get_results( $wpdb->prepare( $query, $values ), ARRAY_A );
	$rows  = array_map( 'mankai_portal_activity_feed_row', is_array( $found ) ? $found : array() );
	mankai_portal_activity_feed_prime( $rows );
	foreach ( $rows as $i => $row ) {
		$rows[ $i ]['line'] = mankai_portal_activity_line( $row, array( 'finance' => $finance ) );
	}
	$page['rows'] = $rows;
	return $page;
}

/**
 * The clients the Who column's menu offers: those with the most recent activity, as the page lists
 * it. Counted at most every five minutes: the list of who is active changes slowly, and a count
 * over the whole log shouldn't be part of every visit.
 *
 * @return array<int,string> Client user ID => name, most recently active first (40 at most).
 */
function mankai_portal_activity_list_people() {
	global $wpdb;

	if ( ! function_exists( 'mankai_portal_activity_log_schema_ready' ) || ! mankai_portal_activity_log_schema_ready() ) {
		return array();
	}
	$ids = get_transient( 'mankai_portal_activity_people' );
	if ( ! is_array( $ids ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; the result is kept in a transient.
		$found = $wpdb->get_col( $wpdb->prepare( 'SELECT client_user_id FROM %i WHERE level >= 1 AND client_user_id > 0 GROUP BY client_user_id ORDER BY MAX(created_at) DESC LIMIT %d', mankai_portal_activity_log_table_name(), 40 ) );
		$ids   = array_map( 'absint', (array) $found );
		set_transient( 'mankai_portal_activity_people', $ids, 5 * MINUTE_IN_SECONDS );
	}
	if ( $ids && function_exists( 'cache_users' ) ) {
		cache_users( $ids );
	}
	$people = array();
	foreach ( $ids as $id ) {
		$name = mankai_portal_activity_user_name( $id );
		if ( '' !== $name ) {
			$people[ $id ] = $name;
		}
	}
	return $people;
}

/**
 * Which of some users the log has events about (the Who column's client search keeps these), in the
 * order given.
 *
 * @param int[] $ids User IDs.
 * @return int[] The ones the list has an event about.
 */
function mankai_portal_activity_people_with_events( array $ids ) {
	global $wpdb;

	$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	if ( ! $ids || ! function_exists( 'mankai_portal_activity_log_schema_ready' ) || ! mankai_portal_activity_log_schema_ready() ) {
		return array();
	}
	$marks = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the plugin's own table; $marks is only placeholders and every value is one.
	$found = (array) $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT client_user_id FROM %i WHERE level >= 1 AND client_user_id IN ( {$marks} )",
			array_merge( array( mankai_portal_activity_log_table_name() ), $ids )
		)
	);
	// phpcs:enable
	return array_values( array_intersect( $ids, array_map( 'absint', $found ) ) );
}
