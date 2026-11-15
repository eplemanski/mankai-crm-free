<?php
/**
 * Website analytics: reads Koko Analytics through its own REST routes
 * (`koko-analytics/v1/*`), in-process with rest_do_request(), as the current
 * user. Never through Koko's tables: their shape changed in 2.0 and may again.
 *
 * Routes used (Koko 2.0.10+): totals {visitors, pageviews} as numeric strings,
 * stats [{date, visitors, pageviews}], posts [{path, post_id, label, visitors,
 * pageviews}], referrers [{url (bare host), visitors, pageviews}], realtime (int).
 * Dates are Y-m-d in the site's timezone.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether Koko Analytics has made its tables. Right after it is activated it has not: its routes then query tables
 * that are not there, the database complains once for every call, and the answer is an empty one.
 *
 * @return bool
 */
function mankai_portal_analytics_koko_tables_ready() {
	static $ready = false;
	if ( ! $ready ) {
		global $wpdb;
		$table = $wpdb->prefix . 'koko_analytics_site_stats';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- asks whether Koko's own table exists.
		$ready = $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}
	return $ready;
}

/**
 * One Koko REST call.
 *
 * @param string              $route  Route under koko-analytics/v1, e.g. 'totals'.
 * @param array<string,mixed> $params Query parameters.
 * @return mixed|null Decoded data (arrays, not objects), or null when Koko is
 *                    missing, too old, not set up yet, refuses the user, or errors.
 */
function mankai_portal_analytics_koko_get( $route, array $params = array() ) {
	if ( ! function_exists( 'rest_do_request' ) || ! function_exists( 'mankai_portal_analytics_connected' ) || ! mankai_portal_analytics_connected() || ! mankai_portal_analytics_koko_tables_ready() ) {
		return null;
	}
	$route = preg_replace( '/[^a-z]/', '', strtolower( (string) $route ) );
	if ( '' === $route ) {
		return null;
	}
	$request = new WP_REST_Request( 'GET', '/koko-analytics/v1/' . $route );
	$request->set_query_params( $params );
	$response = rest_do_request( $request );
	if ( ! $response instanceof WP_REST_Response || $response->is_error() ) {
		return null;
	}
	// Koko hands back stdClass rows; one JSON round trip turns them into arrays.
	return json_decode( (string) wp_json_encode( $response->get_data() ), true );
}

/**
 * Totals for a date range, optionally for one page path.
 *
 * @param string $start_ymd First day, Y-m-d.
 * @param string $end_ymd   Last day, Y-m-d.
 * @param string $path      Page path such as /book/ ('' for the whole site).
 * @return array{visitors:int,pageviews:int}|null
 */
function mankai_portal_analytics_koko_totals( $start_ymd, $end_ymd, $path = '' ) {
	$params = array(
		'start_date' => $start_ymd,
		'end_date'   => $end_ymd,
	);
	if ( '' !== $path ) {
		$params['page'] = $path;
	}
	$data = mankai_portal_analytics_koko_get( 'totals', $params );
	if ( ! is_array( $data ) ) {
		return null;
	}
	return array(
		'visitors'  => max( 0, (int) ( $data['visitors'] ?? 0 ) ),
		'pageviews' => max( 0, (int) ( $data['pageviews'] ?? 0 ) ),
	);
}

/**
 * Visitors per day (or per month) for a date range.
 *
 * @param string $start_ymd First day.
 * @param string $end_ymd   Last day.
 * @param bool   $monthly   One row per month instead of per day.
 * @return array<int,array{date:string,visitors:int,pageviews:int}>
 */
function mankai_portal_analytics_koko_series( $start_ymd, $end_ymd, $monthly = false ) {
	$params = array(
		'start_date' => $start_ymd,
		'end_date'   => $end_ymd,
	);
	if ( ! $monthly ) {
		// Koko groups by month unless monthly is exactly 'no', 'false' or '0'.
		$params['monthly'] = 'no';
	}
	$data = mankai_portal_analytics_koko_get( 'stats', $params );
	$rows = array();
	foreach ( is_array( $data ) ? $data : array() as $row ) {
		if ( ! is_array( $row ) || empty( $row['date'] ) ) {
			continue;
		}
		$rows[] = array(
			'date'      => substr( (string) $row['date'], 0, 10 ),
			'visitors'  => max( 0, (int) ( $row['visitors'] ?? 0 ) ),
			'pageviews' => max( 0, (int) ( $row['pageviews'] ?? 0 ) ),
		);
	}
	return $rows;
}

/**
 * Most visited pages.
 *
 * @param string $start_ymd First day.
 * @param string $end_ymd   Last day.
 * @param int    $limit     Rows (1-20).
 * @return array<int,array{label:string,path:string,visitors:int,pageviews:int}>
 */
function mankai_portal_analytics_koko_pages( $start_ymd, $end_ymd, $limit = 5 ) {
	$data = mankai_portal_analytics_koko_get(
		'posts',
		array(
			'start_date' => $start_ymd,
			'end_date'   => $end_ymd,
			'limit'      => max( 1, min( 20, (int) $limit ) ),
		)
	);
	$rows = array();
	foreach ( is_array( $data ) ? $data : array() as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$path  = (string) ( $row['path'] ?? '' );
		$label = trim( wp_strip_all_tags( (string) ( $row['label'] ?? '' ) ) );
		if ( '' === $label || $label === $path ) {
			$label = mankai_portal_analytics_path_label( $path );
		}
		$rows[] = array(
			'label'     => $label,
			'path'      => $path,
			'visitors'  => max( 0, (int) ( $row['visitors'] ?? 0 ) ),
			'pageviews' => max( 0, (int) ( $row['pageviews'] ?? 0 ) ),
		);
	}
	return $rows;
}

/**
 * Sites that sent visitors, by bare host.
 *
 * @param string $start_ymd First day.
 * @param string $end_ymd   Last day.
 * @param int    $limit     Rows (1-50).
 * @return array<int,array{host:string,visitors:int}>
 */
function mankai_portal_analytics_koko_referrers( $start_ymd, $end_ymd, $limit = 20 ) {
	$data = mankai_portal_analytics_koko_get(
		'referrers',
		array(
			'start_date' => $start_ymd,
			'end_date'   => $end_ymd,
			'limit'      => max( 1, min( 50, (int) $limit ) ),
		)
	);
	$rows = array();
	foreach ( is_array( $data ) ? $data : array() as $row ) {
		if ( ! is_array( $row ) || empty( $row['url'] ) ) {
			continue;
		}
		$rows[] = array(
			'host'     => strtolower( (string) $row['url'] ),
			'visitors' => max( 0, (int) ( $row['visitors'] ?? 0 ) ),
		);
	}
	return $rows;
}

/**
 * Pageviews in the last hour.
 *
 * @return int|null
 */
function mankai_portal_analytics_koko_last_hour() {
	$data = mankai_portal_analytics_koko_get( 'realtime', array( 'since' => '-1 hour' ) );
	return is_numeric( $data ) ? max( 0, (int) $data ) : null;
}

/**
 * A readable name for a page path Koko has no title for.
 *
 * @param string $path Page path.
 * @return string
 */
function mankai_portal_analytics_path_label( $path ) {
	$path = trim( (string) $path, '/' );
	if ( '' === $path ) {
		return __( 'Home', 'mankai-crm' );
	}
	$last = basename( $path );
	return ucfirst( str_replace( array( '-', '_' ), ' ', rawurldecode( $last ) ) );
}
