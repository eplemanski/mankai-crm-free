<?php
/**
 * Pages saved ahead for the phone app.
 *
 * The pack is the list of canonical phone URLs. The service worker fetches
 * them. The account section and the status script live on the phone only.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The pack for this staff member: canonical phone URLs to save, with the user key.
 *
 * @return void
 */
function mankai_portal_pro_offline_pack_ajax() {
	check_ajax_referer( 'mankai_offline_pack', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error(
			array(
				'message' => __( 'You are not allowed to save pages for offline.', 'mankai-crm' ),
			),
			403
		);
	}
	wp_send_json_success(
		array(
			'generated_at' => time(),
			'key'          => mankai_portal_pro_offline_user_key(),
			'urls'         => mankai_portal_pro_offline_pack_urls(),
		)
	);
}

/**
 * Canonical phone URLs to save, unique, in pack order: at most 150, plus the lists' filter tabs.
 *
 * The tabs come right after the lists and ride on top of the 150, so a full pack never trades a
 * session or a client for a tab.
 *
 * @param int|null $now Unix timestamp. Null means now.
 * @return string[]
 */
function mankai_portal_pro_offline_pack_urls( $now = null ) {
	if ( null === $now ) {
		$now = time();
	}
	$entries = mankai_portal_pro_offline_pack_entries( (int) $now );
	$tabs    = mankai_portal_pro_offline_pack_filter_urls();
	$urls    = array_merge( mankai_portal_pro_offline_pack_fixed_urls(), $tabs );
	foreach ( $entries as $row ) {
		$urls[] = $row['url'];
	}
	foreach ( mankai_portal_pro_offline_pack_client_urls( $entries ) as $url ) {
		$urls[] = $url;
	}
	foreach ( mankai_portal_pro_offline_pack_conversation_urls() as $url ) {
		$urls[] = $url;
	}
	return array_slice( array_values( array_unique( $urls ) ), 0, 150 + count( $tabs ) );
}

/**
 * The filter tabs of the phone lists that get a saved page of their own: per route, the query key a tab
 * sets, the values it can take, and the value the list shows without the key.
 *
 * The service worker reads the same table (self.mankaiStaffSw.listFilters), so the address a tab asks for
 * and the page saved for it always match. Search and paging are not saved.
 *
 * @return array<string,array{param:string,values:string[],fallback:string}>
 */
function mankai_portal_pro_offline_list_filters() {
	$filters = array();
	if ( mankai_portal_pro_offline_pack_sessions_on() && function_exists( 'mankai_workspace_sessions_provider' ) ) {
		$provider            = mankai_workspace_sessions_provider();
		$views               = ( isset( $provider['views'] ) && is_array( $provider['views'] ) ) ? array_keys( $provider['views'] ) : array();
		$filters['sessions'] = mankai_portal_pro_offline_list_filter( 'cp_view', $views, (string) ( $provider['default_view'] ?? '' ) );
	}
	if ( function_exists( 'mankai_conv_staff_workspace_buckets' ) && function_exists( 'mankai_conv_staff_bucket_normalize' ) ) {
		$filters['communications'] = mankai_portal_pro_offline_list_filter( 'bucket', array_keys( mankai_conv_staff_workspace_buckets() ), mankai_conv_staff_bucket_normalize( '' ) );
	}
	// The Clients list's type tabs (mankai_mobile_data_users()). All is the list itself.
	$filters['users'] = mankai_portal_pro_offline_list_filter( 'cp_type', array( 'client', 'lead' ), '' );
	return $filters;
}

/**
 * One list's filter rule. Every value is a plain slug, as the lists read them.
 *
 * @param string   $param    Query key the tabs set.
 * @param string[] $values   Values the tabs can take.
 * @param string   $fallback Value the list shows without the key.
 * @return array{param:string,values:string[],fallback:string}
 */
function mankai_portal_pro_offline_list_filter( $param, array $values, $fallback ) {
	$slugs = array();
	foreach ( $values as $value ) {
		$slug = sanitize_key( (string) $value );
		if ( '' !== $slug ) {
			$slugs[] = $slug;
		}
	}
	return array(
		'param'    => (string) $param,
		'values'   => array_values( array_unique( $slugs ) ),
		'fallback' => sanitize_key( (string) $fallback ),
	);
}

/**
 * One page per filter tab that is not its list's own view, in list order.
 *
 * @return string[]
 */
function mankai_portal_pro_offline_pack_filter_urls() {
	$urls = array();
	foreach ( mankai_portal_pro_offline_list_filters() as $route => $filter ) {
		foreach ( $filter['values'] as $value ) {
			if ( $value === $filter['fallback'] ) {
				continue;
			}
			$urls[] = mankai_portal_pro_offline_canonical_url(
				array(
					'route'          => (string) $route,
					$filter['param'] => $value,
				)
			);
		}
	}
	return $urls;
}

/**
 * Home, the four phone lists and the More page: More is where the account's settings are opened from on the
 * phone (this page's Offline section among them), so it has to open without a signal too.
 *
 * @return string[]
 */
function mankai_portal_pro_offline_pack_fixed_urls() {
	return array(
		mankai_portal_pro_offline_canonical_url( array() ),
		mankai_portal_pro_offline_canonical_url( array( 'route' => 'sessions' ) ),
		mankai_portal_pro_offline_canonical_url( array( 'route' => 'calendar' ) ),
		mankai_portal_pro_offline_canonical_url( array( 'route' => 'communications' ) ),
		mankai_portal_pro_offline_canonical_url( array( 'route' => 'users' ) ),
		mankai_portal_pro_offline_canonical_url( array( 'route' => 'more' ) ),
	);
}

/**
 * Origin and path of admin.php, without a query.
 *
 * @return string
 */
function mankai_portal_pro_offline_pack_admin_base() {
	$parts  = wp_parse_url( admin_url( 'admin.php' ) );
	$scheme = 'http';
	$host   = '';
	$port   = '';
	$path   = '';
	if ( is_array( $parts ) ) {
		if ( isset( $parts['scheme'] ) && is_string( $parts['scheme'] ) && '' !== $parts['scheme'] ) {
			$scheme = $parts['scheme'];
		}
		if ( isset( $parts['host'] ) && is_string( $parts['host'] ) ) {
			$host = $parts['host'];
		}
		if ( isset( $parts['port'] ) ) {
			$port = ':' . (string) absint( $parts['port'] );
		}
		if ( isset( $parts['path'] ) && is_string( $parts['path'] ) ) {
			$path = $parts['path'];
		}
	}
	return $scheme . '://' . $host . $port . $path;
}

/**
 * One canonical admin URL. Only the phone query keys are kept, sorted: the record ids, and the key of a
 * list's filter tab (mankai_portal_pro_offline_list_filters()).
 *
 * @param array<string,mixed> $query Query keys.
 * @return string
 */
function mankai_portal_pro_offline_canonical_url( array $query ) {
	$keep = array( 'route', 'cp_session_id', 'cp_user_id', 'cp_view_lead', 'conversation', 'cp_view', 'bucket', 'cp_type' );
	$q    = array( 'page' => 'mankai' );
	foreach ( $keep as $key ) {
		if ( ! array_key_exists( $key, $query ) || is_array( $query[ $key ] ) || is_object( $query[ $key ] ) ) {
			continue;
		}
		$value = (string) $query[ $key ];
		if ( '' === $value ) {
			continue;
		}
		$q[ $key ] = $value;
	}
	ksort( $q, SORT_STRING );
	return mankai_portal_pro_offline_pack_admin_base() . '?' . http_build_query( $q, '', '&' );
}

/**
 * Whether the Sessions module is on. Off means lead appointments.
 *
 * @return bool
 */
function mankai_portal_pro_offline_pack_sessions_on() {
	return function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );
}

/**
 * Session or lead post type.
 *
 * @param bool $sessions_on Sessions module.
 * @return string
 */
function mankai_portal_pro_offline_pack_post_type( $sessions_on ) {
	if ( $sessions_on ) {
		return defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	}
	return defined( 'MANKAI_PORTAL_LEAD_CPT' ) ? MANKAI_PORTAL_LEAD_CPT : 'mankai_crm_lead';
}

/**
 * Yesterday through 30 calendar days ahead, from the Y-m-d string in UTC.
 *
 * @param int $now Unix timestamp.
 * @return array{today:string,from:string,to:string}
 */
function mankai_portal_pro_offline_pack_window( $now ) {
	$today = wp_date( 'Y-m-d', $now );
	if ( ! is_string( $today ) || 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $today, $match ) ) {
		$today = gmdate( 'Y-m-d', $now );
		preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $today, $match );
	}
	$year  = isset( $match[1] ) ? (int) $match[1] : 1970;
	$month = isset( $match[2] ) ? (int) $match[2] : 1;
	$day   = isset( $match[3] ) ? (int) $match[3] : 1;
	return array(
		'today' => $today,
		'from'  => gmdate( 'Y-m-d', gmmktime( 0, 0, 0, $month, $day - 1, $year ) ),
		'to'    => gmdate( 'Y-m-d', gmmktime( 0, 0, 0, $month, $day + 30, $year ) ),
	);
}

/**
 * Date meta clause. The end bound includes times on the last day.
 *
 * @param string $key  Meta key.
 * @param string $from Y-m-d.
 * @param string $to   Y-m-d.
 * @return array<string,mixed>
 */
function mankai_portal_pro_offline_pack_date_clause( $key, $from, $to ) {
	return array(
		'key'     => mankai_portal_meta_key( $key ),
		'value'   => array( $from, $to . ' 23:59:59' ),
		'compare' => 'BETWEEN',
		'type'    => 'CHAR',
	);
}

/**
 * Missing status, or a status that is not in the blocked list.
 *
 * @param string   $key     Meta key.
 * @param string[] $blocked Blocked status slugs.
 * @return array<string,mixed>
 */
function mankai_portal_pro_offline_pack_status_clause( $key, array $blocked ) {
	return array(
		'relation' => 'OR',
		array(
			'key'     => mankai_portal_meta_key( $key ),
			'compare' => 'NOT EXISTS',
		),
		array(
			'key'     => mankai_portal_meta_key( $key ),
			'value'   => $blocked,
			'compare' => 'NOT IN',
		),
	);
}

/**
 * Candidate post ids. The SQL filter is checked again in PHP.
 *
 * @param array{today:string,from:string,to:string} $window      Window.
 * @param bool                                      $sessions_on Sessions module.
 * @return int[]
 */
function mankai_portal_pro_offline_pack_query_ids( array $window, $sessions_on ) {
	$date_key   = $sessions_on ? 'mankai_session_date' : 'mankai_appointment_date';
	$status_key = $sessions_on ? 'mankai_session_status' : 'mankai_appointment_status';
	$blocked    = $sessions_on ? array( 'cancelled', 'canceled', 'archived' ) : array( 'cancelled', 'canceled' );
	$ids        = get_posts(
		array(
			'post_type'      => mankai_portal_pro_offline_pack_post_type( $sessions_on ),
			'post_status'    => 'publish',
			'fields'         => 'ids',
			'posts_per_page' => 300, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Pack keeps 80 after a PHP re-check; the query asks for 300.
			'no_found_rows'  => true,
			'orderby'        => array(
				'cp_offline_date' => 'ASC',
				'ID'              => 'ASC',
			),
			'meta_query'     => array(
				'relation'        => 'AND',
				'cp_offline_date' => mankai_portal_pro_offline_pack_date_clause( $date_key, $window['from'], $window['to'] ),
				mankai_portal_pro_offline_pack_status_clause( $status_key, $blocked ),
			),
		)
	);
	return is_array( $ids ) ? $ids : array();
}

/**
 * First ten characters when they are a Y-m-d, else ''.
 *
 * @param mixed $raw Meta value.
 * @return string
 */
function mankai_portal_pro_offline_pack_ymd( $raw ) {
	$text = substr( (string) $raw, 0, 10 );
	if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $text ) ) {
		return '';
	}
	return $text;
}

/**
 * Whether a Y-m-d sits inside the window, including both ends.
 *
 * @param string $date Y-m-d or ''.
 * @param string $from Y-m-d.
 * @param string $to   Y-m-d.
 * @return bool
 */
function mankai_portal_pro_offline_pack_in_window( $date, $from, $to ) {
	return '' !== $date && $from <= $date && $to >= $date;
}

/**
 * Whether a status slug is one we do not save.
 *
 * @param mixed    $raw     Meta value.
 * @param string[] $blocked Blocked slugs.
 * @return bool
 */
function mankai_portal_pro_offline_pack_status_blocked( $raw, array $blocked ) {
	return in_array( sanitize_key( (string) $raw ), $blocked, true );
}

/**
 * One session row, or null when the date or status fails the re-check.
 *
 * @param int    $id   Post id.
 * @param string $from Y-m-d.
 * @param string $to   Y-m-d.
 * @return array{id:int,date:string,time:string,client:int,url:string}|null
 */
function mankai_portal_pro_offline_pack_session_row( $id, $from, $to ) {
	$date = mankai_portal_pro_offline_pack_ymd( get_post_meta( $id, 'mankai_session_date', true ) );
	if ( ! mankai_portal_pro_offline_pack_in_window( $date, $from, $to ) ) {
		return null;
	}
	if ( mankai_portal_pro_offline_pack_status_blocked( get_post_meta( $id, 'mankai_session_status', true ), array( 'cancelled', 'canceled', 'archived' ) ) ) {
		return null;
	}
	$post_id = absint( $id );
	return array(
		'id'     => $post_id,
		'date'   => $date,
		'time'   => (string) get_post_meta( $id, 'mankai_session_time', true ),
		'client' => absint( get_post_meta( $id, 'mankai_client_user_id', true ) ),
		'url'    => mankai_portal_pro_offline_canonical_url(
			array(
				'route'         => 'sessions',
				'cp_session_id' => (string) $post_id,
			)
		),
	);
}

/**
 * One lead row, or null when the date or status fails the re-check.
 *
 * @param int    $id   Post id.
 * @param string $from Y-m-d.
 * @param string $to   Y-m-d.
 * @return array{id:int,date:string,time:string,client:int,url:string}|null
 */
function mankai_portal_pro_offline_pack_lead_row( $id, $from, $to ) {
	$date = mankai_portal_pro_offline_pack_ymd( get_post_meta( $id, 'mankai_appointment_date', true ) );
	if ( ! mankai_portal_pro_offline_pack_in_window( $date, $from, $to ) ) {
		return null;
	}
	if ( mankai_portal_pro_offline_pack_status_blocked( get_post_meta( $id, 'mankai_appointment_status', true ), array( 'cancelled', 'canceled' ) ) ) {
		return null;
	}
	if ( 'archived' === sanitize_key( (string) get_post_meta( $id, 'mankai_lead_status', true ) ) ) {
		return null;
	}
	$post_id = absint( $id );
	return array(
		'id'     => $post_id,
		'date'   => $date,
		'time'   => (string) get_post_meta( $id, 'mankai_appointment_time', true ),
		'client' => absint( get_post_meta( $id, 'mankai_client_user_id', true ) ),
		'url'    => mankai_portal_pro_offline_canonical_url(
			array(
				'route'        => 'users',
				'cp_view_lead' => (string) $post_id,
			)
		),
	);
}

/**
 * Rows that passed the PHP re-check.
 *
 * @param int[]  $ids  Candidate ids.
 * @param string $from Y-m-d.
 * @param string $to   Y-m-d.
 * @param bool   $sessions_on Sessions module.
 * @return array<int,array{id:int,date:string,time:string,client:int,url:string}>
 */
function mankai_portal_pro_offline_pack_rows( array $ids, $from, $to, $sessions_on ) {
	$rows = array();
	foreach ( $ids as $id ) {
		$row = $sessions_on ? mankai_portal_pro_offline_pack_session_row( $id, $from, $to ) : mankai_portal_pro_offline_pack_lead_row( $id, $from, $to );
		if ( is_array( $row ) ) {
			$rows[] = $row;
		}
	}
	return $rows;
}

/**
 * UTC midnight for a Y-m-d, or 0.
 *
 * @param string $ymd Y-m-d.
 * @return int
 */
function mankai_portal_pro_offline_pack_day_stamp( $ymd ) {
	if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $ymd, $match ) ) {
		return 0;
	}
	return (int) gmmktime( 0, 0, 0, (int) $match[2], (int) $match[3], (int) $match[1] );
}

/**
 * Whole days between a date and today. Invalid dates sort last.
 *
 * @param string $date  Y-m-d.
 * @param string $today Y-m-d.
 * @return int
 */
function mankai_portal_pro_offline_pack_day_distance( $date, $today ) {
	$one = mankai_portal_pro_offline_pack_day_stamp( $date );
	$two = mankai_portal_pro_offline_pack_day_stamp( $today );
	if ( ! $one || ! $two ) {
		return 99999;
	}
	return (int) abs( ( $one - $two ) / 86400 );
}

/**
 * Nearest day, then date, then time, then id.
 *
 * @param array{distance:int,date:string,time:string,id:int} $a Row.
 * @param array{distance:int,date:string,time:string,id:int} $b Row.
 * @return int
 */
function mankai_portal_pro_offline_pack_compare_rows( $a, $b ) {
	$distance = (int) $a['distance'] - (int) $b['distance'];
	if ( 0 !== $distance ) {
		return $distance;
	}
	$date = strcmp( (string) $a['date'], (string) $b['date'] );
	if ( 0 !== $date ) {
		return $date;
	}
	$time = strcmp( (string) $a['time'], (string) $b['time'] );
	if ( 0 !== $time ) {
		return $time;
	}
	return (int) $a['id'] - (int) $b['id'];
}

/**
 * Attach the day distance and sort.
 *
 * @param array<int,array{id:int,date:string,time:string,client:int,url:string}> $rows  Rows.
 * @param string                                                                 $today Y-m-d.
 * @return array<int,array{id:int,date:string,time:string,client:int,url:string,distance:int}>
 */
function mankai_portal_pro_offline_pack_sort_rows( array $rows, $today ) {
	$out = array();
	foreach ( $rows as $row ) {
		$row['distance'] = mankai_portal_pro_offline_pack_day_distance( $row['date'], $today );
		$out[]           = $row;
	}
	usort( $out, 'mankai_portal_pro_offline_pack_compare_rows' );
	return $out;
}

/**
 * Sessions or leads inside the window, nearest first, at most 80.
 *
 * @param int $now Unix timestamp.
 * @return array<int,array{id:int,date:string,time:string,client:int,url:string,distance:int}>
 */
function mankai_portal_pro_offline_pack_entries( $now ) {
	$window = mankai_portal_pro_offline_pack_window( $now );
	$on     = mankai_portal_pro_offline_pack_sessions_on();
	$ids    = mankai_portal_pro_offline_pack_query_ids( $window, $on );
	$rows   = mankai_portal_pro_offline_pack_rows( $ids, $window['from'], $window['to'], $on );
	return array_slice( mankai_portal_pro_offline_pack_sort_rows( $rows, $window['today'] ), 0, 80 );
}

/**
 * Client page of each entry, in entry order, with no duplicates.
 *
 * @param array<int,array{client:int}> $entries Entries.
 * @return string[]
 */
function mankai_portal_pro_offline_pack_client_urls( array $entries ) {
	$urls = array();
	$seen = array();
	foreach ( $entries as $row ) {
		$id = absint( $row['client'] ?? 0 );
		if ( $id < 1 || isset( $seen[ $id ] ) || ! get_userdata( $id ) ) {
			continue;
		}
		$seen[ $id ] = true;
		$urls[]      = mankai_portal_pro_offline_canonical_url(
			array(
				'route'      => 'users',
				'cp_user_id' => (string) $id,
			)
		);
	}
	return $urls;
}

/**
 * The 20 most recently active conversations for the current staff member.
 *
 * @return string[]
 */
function mankai_portal_pro_offline_pack_conversation_urls() {
	if ( ! function_exists( 'mankai_conv_staff_query_list' ) ) {
		return array();
	}
	$user = get_current_user_id();
	$list = mankai_conv_staff_query_list( '', '', 1, 20, $user, array( 'scope_user_id' => $user ) );
	$rows = ( is_array( $list ) && isset( $list['rows'] ) && is_array( $list['rows'] ) ) ? $list['rows'] : array();
	$urls = array();
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$id = absint( $row['id'] ?? 0 );
		if ( $id < 1 ) {
			continue;
		}
		$urls[] = mankai_portal_pro_offline_canonical_url(
			array(
				'route'        => 'communications',
				'conversation' => (string) $id,
			)
		);
	}
	return $urls;
}

/**
 * File version from its modification time.
 *
 * @param string $path Absolute path.
 * @return string
 */
function mankai_portal_pro_offline_asset_ver( $path ) {
	return is_readable( $path ) ? (string) filemtime( $path ) : '1';
}

/**
 * Sentences for the status script. None of them live in the script file.
 *
 * @return array<string,string>
 */
function mankai_portal_pro_offline_strings() {
	return array(
		/* translators: %s: time the pages were saved. */
		'offline'        => __( 'You\'re offline. Showing what was saved at %s.', 'mankai-crm' ),
		/* translators: %s: time the pages were saved. */
		'savedCopy'      => __( 'This is a saved copy from %s.', 'mankai-crm' ),
		'refresh'        => __( 'Refresh', 'mankai-crm' ),
		'blockedOffline' => __( 'You\'re offline. This needs a connection, so nothing was saved.', 'mankai-crm' ),
		'needsNet'       => __( 'You\'re offline. This needs a connection.', 'mankai-crm' ),
		'blockedStale'   => __( 'This page is out of date. Refresh it, then try again.', 'mankai-crm' ),
		/* translators: %s: time the pages were saved. */
		'summaryOne'     => __( 'Saved for offline: 1 page, last saved %s.', 'mankai-crm' ),
		/* translators: 1: number of pages, 2: time the pages were saved. */
		'summaryMany'    => __( 'Saved for offline: %1$s pages, last saved %2$s.', 'mankai-crm' ),
		'nothingSaved'   => __( 'Nothing saved yet.', 'mankai-crm' ),
		/* translators: %s: megabytes used on this phone, with one decimal. */
		'storage'        => __( 'Using %s MB on this phone.', 'mankai-crm' ),
		/* translators: 1: pages saved so far, 2: pages in this save. */
		'saving'         => __( 'Saving %1$s of %2$s…', 'mankai-crm' ),
		'saved'          => __( 'Saved', 'mankai-crm' ),
	);
}

/**
 * Data for the status script.
 *
 * @return array<string,mixed>
 */
function mankai_portal_pro_offline_script_data() {
	return array(
		'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
		'packNonce'   => wp_create_nonce( 'mankai_offline_pack' ),
		'renderedAt'  => time(),
		'key'         => mankai_portal_pro_offline_user_key(),
		'strings'     => mankai_portal_pro_offline_strings(),
		// A search, a later page, another month: nothing is saved for these, so offline they say so.
		'unsavedKeys' => function_exists( 'mankai_portal_pro_offline_unsaved_keys' ) ? mankai_portal_pro_offline_unsaved_keys() : array(),
	);
}

/**
 * Phone styles and the status script, after the phone sheet is queued.
 *
 * @return void
 */
function mankai_portal_pro_offline_enqueue_assets() {
	if ( ! wp_style_is( 'mankai-mobile-render', 'enqueued' ) || ! defined( 'MANKAI_PORTAL_URL' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$base = trailingslashit( (string) MANKAI_PORTAL_URL ) . 'src/phone-app/offline/';
	$css  = __DIR__ . '/offline-phone.css';
	$js   = __DIR__ . '/offline-status.js';
	wp_enqueue_style( 'mankai-phone-offline-phone', $base . 'offline-phone.css', array( 'mankai-mobile-render' ), mankai_portal_pro_offline_asset_ver( $css ) );
	wp_enqueue_script( 'mankai-phone-offline-status', $base . 'offline-status.js', array(), mankai_portal_pro_offline_asset_ver( $js ), true );
	$json = wp_json_encode( mankai_portal_pro_offline_script_data(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
	if ( is_string( $json ) ) {
		wp_add_inline_script( 'mankai-phone-offline-status', 'window.mankaiOfflineStatus = ' . $json . ';', 'before' );
	}
}

/**
 * Phone account section. Desktop prints nothing.
 *
 * @param mixed $user WP_User or user id. Unused: the section is this device.
 * @return void
 */
function mankai_portal_pro_offline_account_section( $user ) {
	unset( $user );
	if ( ! function_exists( 'mankai_admin_portal_is_mobile_surface' ) || ! mankai_admin_portal_is_mobile_surface() || ! function_exists( 'mankai_mobile_button_inner' ) || ! function_exists( 'mankai_mobile_account_section_open' ) ) {
		return;
	}
	echo wp_kses( mankai_mobile_account_section_open( 'offline', __( 'Offline', 'mankai-crm' ) ), mankai_phone_app_allowed_html() );
	echo '<section class="cpm-offline" data-cp-offline-section>';
	echo '<p class="cpm-form-intro">' . esc_html__( 'Keep your next sessions, clients and messages on this phone so they open without a signal.', 'mankai-crm' ) . '</p>';
	echo '<p class="cpm-offline__line cpm-offline__line--main" data-cp-offline-summary>' . esc_html__( 'Nothing saved yet.', 'mankai-crm' ) . '</p>';
	echo '<p class="cpm-offline__line" data-cp-offline-storage hidden></p>';
	echo '<div class="cpm-offline__actions">';
	echo wp_kses( '<button type="button" class="cpm-action-primary" data-cp-offline-save>' . mankai_mobile_button_inner( __( 'Save now', 'mankai-crm' ), 'refresh' ) . '</button>', mankai_phone_app_allowed_html() );
	// Asks first (the app's dialog, the data-cp-confirm attributes the script reads): the pages stop opening without a signal until the next save.
	echo wp_kses( '<button type="button" class="cpm-action-secondary" data-cp-offline-clear data-cp-confirm="' . esc_attr__( 'The pages saved on this phone are removed. They stop opening without a signal until you save them again.', 'mankai-crm' ) . '" data-cp-confirm-title="' . esc_attr__( 'Clear saved data?', 'mankai-crm' ) . '" data-cp-confirm-ok="' . esc_attr__( 'Clear saved data', 'mankai-crm' ) . '">' . mankai_mobile_button_inner( __( 'Clear saved data', 'mankai-crm' ), 'trash' ) . '</button>', mankai_phone_app_allowed_html() );
	echo '</div>';
	echo '<p class="cpm-offline__status" data-cp-offline-progress role="status" aria-live="polite" hidden></p>';
	echo '</section>';
	echo wp_kses( mankai_mobile_account_section_close(), mankai_phone_app_allowed_html() );
}

add_action( 'wp_ajax_mankai_offline_pack', 'mankai_portal_pro_offline_pack_ajax' );
add_action( 'admin_enqueue_scripts', 'mankai_portal_pro_offline_enqueue_assets', 30 );
add_action( 'mankai_mobile_account_settings_sections', 'mankai_portal_pro_offline_account_section' );
