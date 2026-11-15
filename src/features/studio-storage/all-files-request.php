<?php
/**
 * Files › All files: what the address asks for.
 *
 * The list's view lives in the address, as on every records page: a search, the kind of file, the area it is
 * stored in, the client it belongs to, the days it was added between, the order, and the page. Anything the
 * page does not offer is dropped, so a hand-edited address cannot ask for more. The same filters drive the
 * list (all-files-page.php), its column filters (all-files-columns.php) and the CSV.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rows a page of the list holds.
 *
 * @return int
 */
function mankai_portal_storage_all_page_size() {
	return 50;
}

/**
 * The address argument each filter goes by.
 *
 * @return array<string,string> Filter => argument.
 */
function mankai_portal_storage_all_args() {
	return array(
		'search' => 'q',
		'kind'   => 'kind',
		'area'   => 'in',
		'client' => 'client',
		'from'   => 'from',
		'to'     => 'to',
		'order'  => 'order',
		'dir'    => 'dir',
		'paged'  => 'cp_files_page',
	);
}

/**
 * The list's filters from a request.
 *
 * @param array<string,mixed> $src The request's arguments, unslashed ($_GET).
 * @return array{search:string,kind:string,area:string,client:int,from:string,to:string,order:string,dir:string,paged:int}
 */
function mankai_portal_storage_all_filters( array $src ) {
	$args = mankai_portal_storage_all_args();
	$get  = static function ( $filter ) use ( $src, $args ) {
		return isset( $src[ $args[ $filter ] ] ) && is_scalar( $src[ $args[ $filter ] ] ) ? (string) $src[ $args[ $filter ] ] : '';
	};

	$search = sanitize_text_field( $get( 'search' ) );
	$search = function_exists( 'mb_substr' ) ? mb_substr( $search, 0, 100 ) : substr( $search, 0, 100 );
	$day    = function_exists( 'mankai_admin_portal_date_range_day' ) ? 'mankai_admin_portal_date_range_day' : 'mankai_portal_storage_all_day';
	$from   = (string) call_user_func( $day, $get( 'from' ) );
	$to     = (string) call_user_func( $day, $get( 'to' ) );
	if ( '' !== $from && '' !== $to && strcmp( $from, $to ) > 0 ) {
		list( $from, $to ) = array( $to, $from );
	}
	$kind  = sanitize_key( $get( 'kind' ) );
	$area  = sanitize_key( $get( 'area' ) );
	$order = sanitize_key( $get( 'order' ) );

	return array(
		'search' => $search,
		'kind'   => isset( mankai_portal_storage_kinds()[ $kind ] ) ? $kind : '',
		'area'   => isset( mankai_portal_storage_areas()[ $area ] ) ? $area : '',
		'client' => max( 0, (int) $get( 'client' ) ),
		'from'   => $from,
		'to'     => $to,
		// Newest first unless the Size column was asked to sort.
		'order'  => 'bytes' === $order ? 'bytes' : 'added_ts',
		'dir'    => 'asc' === sanitize_key( $get( 'dir' ) ) ? 'asc' : 'desc',
		'paged'  => max( 1, (int) $get( 'paged' ) ),
	);
}

/**
 * A day written Y-m-d, or '' when it is not one (used where the shared date range is not loaded).
 *
 * @param mixed $value Requested day.
 * @return string
 */
function mankai_portal_storage_all_day( $value ) {
	$value = trim( (string) $value );
	$day   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? DateTimeImmutable::createFromFormat( '!Y-m-d', $value ) : false;
	return ( $day && $day->format( 'Y-m-d' ) === $value ) ? $value : '';
}

/**
 * The list's filters from the current request.
 *
 * @return array<string,mixed>
 */
function mankai_portal_storage_all_request() {
	// Read-only view of the list (a search, filters, an order and a page); nothing is changed, so no nonce.
	$src = isset( $_GET ) ? wp_unslash( $_GET ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is checked by mankai_portal_storage_all_filters().
	return mankai_portal_storage_all_filters( (array) $src );
}

/**
 * Whether the search or a filter narrows the list (the order does not).
 *
 * @param array<string,mixed> $filters From mankai_portal_storage_all_filters().
 * @return bool
 */
function mankai_portal_storage_all_is_filtered( array $filters ) {
	return '' !== (string) ( $filters['search'] ?? '' )
		|| '' !== (string) ( $filters['kind'] ?? '' )
		|| '' !== (string) ( $filters['area'] ?? '' )
		|| '' !== (string) ( $filters['from'] ?? '' )
		|| '' !== (string) ( $filters['to'] ?? '' )
		|| (int) ( $filters['client'] ?? 0 ) > 0;
}

/**
 * The address arguments of a view: only what differs from the plain list.
 *
 * @param array<string,mixed> $filters Filters, or part of them.
 * @return array<string,string> Argument => value, not yet encoded.
 */
function mankai_portal_storage_all_query( array $filters ) {
	$plain = array(
		'client' => '0',
		'order'  => 'added_ts',
		'dir'    => 'desc',
		'paged'  => '1',
	);
	$query = array();
	foreach ( mankai_portal_storage_all_args() as $filter => $name ) {
		$value = (string) ( $filters[ $filter ] ?? '' );
		if ( '' !== $value && ( $plain[ $filter ] ?? '' ) !== $value ) {
			$query[ $name ] = $value;
		}
	}
	return $query;
}

/**
 * Link to All files, on a view.
 *
 * @param array<string,mixed> $filters Filters, or part of them; none for the plain list.
 * @return string
 */
function mankai_portal_storage_all_url( array $filters = array() ) {
	// add_query_arg() leaves values as they are, so a search with a space or an ampersand is encoded here.
	return mankai_portal_storage_url( 'all', array_map( 'rawurlencode', mankai_portal_storage_all_query( $filters ) ) );
}

/**
 * The list's address with its filters changed, on the first page.
 *
 * @param array<string,mixed> $filters The view's filters.
 * @param array<string,mixed> $change  Filter => new value; '' (or 0) drops it.
 * @return string
 */
function mankai_portal_storage_all_list_url( array $filters, array $change = array() ) {
	return mankai_portal_storage_all_url( array_merge( $filters, array( 'paged' => 1 ), $change ) );
}

/**
 * The rows of a view, from the index.
 *
 * @param array<string,mixed> $filters  The view's filters.
 * @param int                 $per_page Rows a page (the CSV asks for more).
 * @param int                 $page     Page; 0 for the view's own.
 * @return array{rows:array<int,array<string,mixed>>,total:int,bytes:int}
 */
function mankai_portal_storage_all_list( array $filters, $per_page = 0, $page = 0 ) {
	$zone  = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	$start = '' !== (string) $filters['from'] ? ( new DateTimeImmutable( $filters['from'] . ' 00:00:00', $zone ) )->getTimestamp() : 0;
	$end   = '' !== (string) $filters['to'] ? ( new DateTimeImmutable( $filters['to'] . ' 00:00:00', $zone ) )->modify( '+1 day' )->getTimestamp() : 0;
	return mankai_portal_storage_items(
		array(
			'area'       => (string) $filters['area'],
			'kind'       => (string) $filters['kind'],
			'client'     => (int) $filters['client'],
			'search'     => (string) $filters['search'],
			'added_from' => $start,
			'added_to'   => $end,
			'order'      => (string) $filters['order'],
			'dir'        => (string) $filters['dir'],
			'page'       => $page > 0 ? (int) $page : (int) $filters['paged'],
			'per_page'   => $per_page > 0 ? (int) $per_page : mankai_portal_storage_all_page_size(),
		)
	);
}
