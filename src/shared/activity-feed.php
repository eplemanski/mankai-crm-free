<?php
/**
 * Studio-wide reads of the activity log: the feed the Overview's Activity card and the
 * Activity page list.
 *
 * Staff only: every caller checks manage_options before it reads. Amounts are left out of
 * each row's sentence for anyone who doesn't manage money (activity-lines.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The days a named range covers, in the site's own dates.
 *
 * @param string $range 7d, 30d or 12m. Anything else is 7d.
 * @return array{key:string,days:int,from:string,to:string,unit:string} from and to are Y-m-d;
 *         unit is how its chart is bucketed (day or month).
 */
function mankai_portal_activity_range( $range ) {
	$range = sanitize_key( (string) $range );
	$today = wp_date( 'Y-m-d' );
	$noon  = date_create( $today . ' 12:00', wp_timezone() );
	if ( '12m' === $range ) {
		$first = date_create( wp_date( 'Y-m-01' ) . ' 12:00', wp_timezone() );
		$first->modify( '-11 months' );
		return array(
			'key'  => '12m',
			'days' => (int) $first->diff( $noon )->days + 1,
			'from' => $first->format( 'Y-m-d' ),
			'to'   => $today,
			'unit' => 'month',
		);
	}
	$days = '30d' === $range ? 30 : 7;
	$from = clone $noon;
	$from->modify( '-' . ( $days - 1 ) . ' days' );
	return array(
		'key'  => 30 === $days ? '30d' : '7d',
		'days' => $days,
		'from' => $from->format( 'Y-m-d' ),
		'to'   => $today,
		'unit' => 'day',
	);
}

/**
 * A day or a date and time, as the log stores them (site-local "Y-m-d H:i:s").
 *
 * @param mixed  $value Y-m-d or Y-m-d H:i:s.
 * @param string $clock Time to give a bare day: 00:00:00 or 23:59:59.
 * @return string '' when it is neither.
 */
function mankai_portal_activity_feed_moment( $value, $clock ) {
	$value = trim( (string) $value );
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
		return $value . ' ' . $clock;
	}
	return preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value ) ? $value : '';
}

/**
 * The feed query, as SQL with a placeholder for every value and the values in order. Newest
 * first; asks for one row more than the limit so the caller knows whether more remain.
 *
 * @param array<string,mixed> $args Which rows, every key optional:
 *                                  range (7d, 30d or 12m; sets from and to);
 *                                  from, to (a day Y-m-d or a moment Y-m-d H:i:s, site-local);
 *                                  kind (one mankai_portal_activity_kinds() key, or several);
 *                                  level (lowest to show: 1 Activity page, the default; 2 Overview; 0 all);
 *                                  client (client user id);
 *                                  actor (who did it: client, staff or system);
 *                                  session_id (one session's rows);
 *                                  object_type with object_id (one record's rows: quote, lead, gallery...);
 *                                  before (the previous page's `next`, "Y-m-d H:i:s|id");
 *                                  limit (rows a page, 1 to 5000, default 50).
 * @return array{0:string,1:array<int,mixed>} SQL and its values (the table name first).
 */
function mankai_portal_activity_feed_sql( array $args ) {
	$where  = array();
	$values = array( mankai_portal_activity_log_table_name() );
	$range  = isset( $args['range'] ) && '' !== (string) $args['range'] ? mankai_portal_activity_range( $args['range'] ) : array();
	$from   = mankai_portal_activity_feed_moment( $args['from'] ?? ( $range['from'] ?? '' ), '00:00:00' );
	$to     = mankai_portal_activity_feed_moment( $args['to'] ?? ( $range['to'] ?? '' ), '23:59:59' );
	$level  = isset( $args['level'] ) ? max( 0, min( 2, (int) $args['level'] ) ) : 1;

	// The top level as an equality, so the Overview reads straight down the (level, created_at, id) key.
	if ( $level > 0 ) {
		$where[]  = 2 === $level ? 'level = %d' : 'level >= %d';
		$values[] = $level;
	}
	if ( '' !== $from ) {
		$where[]  = 'created_at >= %s';
		$values[] = $from;
	}
	if ( '' !== $to ) {
		$where[]  = 'created_at <= %s';
		$values[] = $to;
	}
	$kinds = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $args['kind'] ?? array() ) ), array_keys( mankai_portal_activity_kinds() ) ) );
	if ( $kinds ) {
		$where[] = 'kind IN (' . implode( ', ', array_fill( 0, count( $kinds ), '%s' ) ) . ')';
		$values  = array_merge( $values, $kinds );
	}
	$actors = array(
		'client' => 'client',
		'staff'  => 'user',
		'user'   => 'user',
		'system' => 'system',
	);
	$actor  = sanitize_key( (string) ( $args['actor'] ?? '' ) );
	if ( isset( $actors[ $actor ] ) ) {
		$where[]  = 'actor_type = %s';
		$values[] = $actors[ $actor ];
	}
	foreach ( array( 'client' => 'client_user_id', 'session_id' => 'session_id' ) as $arg => $column ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- two fixed pairs.
		if ( absint( $args[ $arg ] ?? 0 ) > 0 ) {
			$where[]  = $column . ' = %d';
			$values[] = absint( $args[ $arg ] );
		}
	}
	$object = sanitize_key( (string) ( $args['object_type'] ?? '' ) );
	if ( '' !== $object && absint( $args['object_id'] ?? 0 ) > 0 ) {
		$where[] = 'object_type = %s AND object_id = %d';
		array_push( $values, $object, absint( $args['object_id'] ) );
	}
	$before = explode( '|', (string) ( $args['before'] ?? '' ) );
	$moment = mankai_portal_activity_feed_moment( $before[0], '00:00:00' );
	if ( '' !== $moment && absint( $before[1] ?? 0 ) > 0 ) {
		$where[] = '( created_at < %s OR ( created_at = %s AND id < %d ) )';
		array_push( $values, $moment, $moment, absint( $before[1] ) );
	}

	$values[] = mankai_portal_activity_feed_limit( $args ) + 1;
	return array( 'SELECT * FROM %i WHERE ' . ( $where ? implode( ' AND ', $where ) : '1 = 1' ) . ' ORDER BY created_at DESC, id DESC LIMIT %d', $values );
}

/**
 * Rows a page of the feed holds.
 *
 * @param array<string,mixed> $args Feed args.
 * @return int 1 to 5000.
 */
function mankai_portal_activity_feed_limit( array $args ) {
	return isset( $args['limit'] ) ? max( 1, min( 5000, absint( $args['limit'] ) ) ) : 50;
}

/**
 * One page of the studio's activity, newest first, each row with its sentence.
 *
 * @param array<string,mixed> $args mankai_portal_activity_feed_sql() args, plus `lines` (false to
 *                                  skip the sentences) and `finance` (bool, see mankai_portal_activity_line()).
 * @return array{rows:array<int,array<string,mixed>>,has_more:bool,next:string} Each row is its
 *         log columns (ids as ints, metadata decoded) plus timestamp (Unix), day (site-local
 *         Y-m-d) and line (mankai_portal_activity_line()). next is the `before` cursor for the page
 *         after this one, '' on the last. Empty until the table has its version 2 columns.
 */
function mankai_portal_activity_feed( array $args = array() ) {
	global $wpdb;

	$page = array(
		'rows'     => array(),
		'has_more' => false,
		'next'     => '',
	);
	if ( ! function_exists( 'mankai_portal_activity_log_schema_ready' ) || ! mankai_portal_activity_log_schema_ready() ) {
		return $page;
	}

	list( $sql, $values ) = mankai_portal_activity_feed_sql( $args );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- the plugin's own table; the SQL is fixed fragments and every value a placeholder (mankai_portal_activity_feed_sql()).
	$found = $wpdb->get_results( $wpdb->prepare( $sql, $values ), ARRAY_A );
	$found = is_array( $found ) ? $found : array();
	$limit = mankai_portal_activity_feed_limit( $args );

	$page['has_more'] = count( $found ) > $limit;
	$found            = array_slice( $found, 0, $limit );
	$rows             = array_map( 'mankai_portal_activity_feed_row', $found );
	if ( $page['has_more'] && $rows ) {
		$last         = end( $rows );
		$page['next'] = $last['created_at'] . '|' . $last['id'];
	}

	if ( ! isset( $args['lines'] ) || $args['lines'] ) {
		mankai_portal_activity_feed_prime( $rows );
		$line_args = isset( $args['finance'] ) ? array( 'finance' => (bool) $args['finance'] ) : array();
		foreach ( $rows as $i => $row ) {
			$rows[ $i ]['line'] = mankai_portal_activity_line( $row, $line_args );
		}
	}
	$page['rows'] = $rows;
	return $page;
}

/**
 * A log row as the feed hands it out: ids as ints, metadata decoded, its Unix time and day.
 *
 * @param array<string,mixed> $row Raw row.
 * @return array<string,mixed>
 */
function mankai_portal_activity_feed_row( $row ) {
	$row = mankai_portal_activity_log_normalize_row( $row );
	foreach ( array( 'id', 'project_id', 'session_id', 'actor_user_id', 'client_user_id', 'object_id', 'level' ) as $column ) {
		$row[ $column ] = (int) ( $row[ $column ] ?? 0 );
	}
	$row['created_at'] = (string) ( $row['created_at'] ?? '' );
	$row['timestamp']  = mankai_portal_activity_local_to_unix( $row['created_at'] );
	$row['day']        = substr( $row['created_at'], 0, 10 );
	return $row;
}

/**
 * Load, in one query each, the posts, the users and the conversation names a page of rows
 * will be read from, so building the sentences asks the database nothing more.
 *
 * @param array<int,array<string,mixed>> $rows Feed rows.
 * @return void
 */
function mankai_portal_activity_feed_prime( array $rows ) {
	$posts = array();
	$users = array();
	$talks = array();
	foreach ( $rows as $row ) {
		$meta    = isset( $row['metadata'] ) && is_array( $row['metadata'] ) ? $row['metadata'] : array();
		$posts[] = absint( $row['session_id'] ?? 0 );
		$users[] = absint( $row['actor_user_id'] ?? 0 );
		$users[] = absint( $row['client_user_id'] ?? 0 );
		if ( in_array( (string) ( $row['object_type'] ?? '' ), array( 'session', 'lead', 'quote', 'invoice', 'gallery', 'payment' ), true ) ) {
			$posts[] = absint( $row['object_id'] ?? 0 );
		}
		$posts[] = absint( $meta['gallery_id'] ?? 0 );
		$talks[] = absint( $meta['conversation_id'] ?? 0 );
	}
	$posts = array_values( array_unique( array_filter( $posts ) ) );
	$users = array_values( array_unique( array_filter( $users ) ) );
	$talks = array_values( array_unique( array_filter( $talks ) ) );
	if ( $posts && function_exists( '_prime_post_caches' ) ) {
		_prime_post_caches( $posts, false, true );
		// A post that one query didn't find is gone: note it, so no row asks for it again.
		foreach ( function_exists( 'wp_cache_get' ) ? $posts : array() as $id ) {
			if ( false === wp_cache_get( $id, 'posts' ) ) {
				mankai_portal_activity_post_live( $id, true );
			}
		}
	}
	if ( $users && function_exists( 'cache_users' ) ) {
		cache_users( $users );
	}
	if ( $talks ) {
		mankai_portal_activity_conversation_people( $talks );
	}
}
