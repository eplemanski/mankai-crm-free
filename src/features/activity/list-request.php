<?php
/**
 * The Activity list's filters: what a request may ask for, the address a view has, and the words
 * the kinds and the "done by" choices go by.
 *
 * The page is one of the records pages (Payment records, Expense records): one row per event, newest
 * first, a page at a time, narrowed from the column headers and the search. Every filter lives in the
 * address, so a view can be linked to and the Back button steps through them.
 * What the list reads: list-query.php. What it prints: activity-page.php, list-columns.php, list-rows.php.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Events a page of the list holds (the Payment records list's page size).
 *
 * @return int
 */
function mankai_portal_activity_list_page_size() {
	return 30;
}

/**
 * The address argument each filter goes by.
 *
 * @return array<string,string> Filter => argument.
 */
function mankai_portal_activity_list_args() {
	return array(
		'search' => 'cp_act_q',
		'from'   => 'cp_act_from',
		'to'     => 'cp_act_to',
		'kind'   => 'cp_act_kind',
		'by'     => 'cp_act_by',
		'client' => 'cp_act_client',
		'paged'  => 'cp_act_page',
	);
}

/**
 * What each kind of event is called on the page and in the export: the log's own names, except that
 * new clients are not "Clients", which is also who did something (the Who column's choices).
 *
 * @return array<string,string> Kind => label.
 */
function mankai_portal_activity_kind_labels() {
	return array_merge( mankai_portal_activity_kinds(), array( 'client' => __( 'New clients', 'mankai-crm' ) ) );
}

/**
 * Who did it, as the Who column filters by it.
 *
 * @return array<string,string> Choice => label.
 */
function mankai_portal_activity_who_choices() {
	return array(
		'client' => __( 'Clients', 'mankai-crm' ),
		'staff'  => __( 'Studio', 'mankai-crm' ),
		'system' => __( 'Automatic', 'mankai-crm' ),
	);
}

/**
 * A day as the log's date filter takes it: a real date written Y-m-d.
 *
 * @param mixed $value Requested day.
 * @return string The day, or '' when it isn't one.
 */
function mankai_portal_activity_list_day( $value ) {
	$value = trim( (string) $value );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
		return '';
	}
	$day = DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
	return ( $day && $day->format( 'Y-m-d' ) === $value ) ? $value : '';
}

/**
 * The list's filters from a request. Anything the page doesn't offer is dropped, so a hand-edited
 * address can't ask for more.
 *
 * @param array<string,mixed> $src The request's arguments, unslashed ($_GET).
 * @return array{search:string,from:string,to:string,kind:string,by:string,client:int,paged:int}
 */
function mankai_portal_activity_list_filters( array $src ) {
	$args = mankai_portal_activity_list_args();
	$get  = static function ( $filter ) use ( $src, $args ) {
		return isset( $src[ $args[ $filter ] ] ) && is_scalar( $src[ $args[ $filter ] ] ) ? (string) $src[ $args[ $filter ] ] : '';
	};

	$search = sanitize_text_field( $get( 'search' ) );
	$search = function_exists( 'mb_substr' ) ? mb_substr( $search, 0, 100 ) : substr( $search, 0, 100 );
	$from   = mankai_portal_activity_list_day( $get( 'from' ) );
	$to     = mankai_portal_activity_list_day( $get( 'to' ) );
	if ( '' !== $from && '' !== $to && strcmp( $from, $to ) > 0 ) {
		list( $from, $to ) = array( $to, $from );
	}
	$kind = sanitize_key( $get( 'kind' ) );
	$by   = sanitize_key( $get( 'by' ) );

	return array(
		'search' => $search,
		'from'   => $from,
		'to'     => $to,
		'kind'   => isset( mankai_portal_activity_kinds()[ $kind ] ) ? $kind : '',
		'by'     => isset( mankai_portal_activity_who_choices()[ $by ] ) ? $by : '',
		'client' => max( 0, (int) $get( 'client' ) ),
		'paged'  => max( 1, (int) $get( 'paged' ) ),
	);
}

/**
 * The list's filters from the current request.
 *
 * @return array{search:string,from:string,to:string,kind:string,by:string,client:int,paged:int}
 */
function mankai_portal_activity_list_request() {
	// Read-only view of the list (a search, filters and a page); nothing is changed, so no nonce.
	$src = isset( $_GET ) ? wp_unslash( $_GET ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is checked by mankai_portal_activity_list_filters().
	return mankai_portal_activity_list_filters( (array) $src );
}

/**
 * Whether the search or a filter narrows the list.
 *
 * @param array<string,mixed> $filters From mankai_portal_activity_list_filters().
 * @return bool
 */
function mankai_portal_activity_list_is_filtered( array $filters ) {
	return '' !== (string) ( $filters['search'] ?? '' )
		|| '' !== (string) ( $filters['from'] ?? '' )
		|| '' !== (string) ( $filters['to'] ?? '' )
		|| '' !== (string) ( $filters['kind'] ?? '' )
		|| '' !== (string) ( $filters['by'] ?? '' )
		|| (int) ( $filters['client'] ?? 0 ) > 0;
}

/**
 * The address arguments of a view: only what differs from the plain list.
 *
 * @param array<string,mixed> $filters Filters (mankai_portal_activity_list_filters()), or part of them.
 * @return array<string,string> Argument => value, not yet encoded.
 */
function mankai_portal_activity_list_query( array $filters ) {
	// A client or a page is a number that has to be above its floor to count: no client is 0, the first page is 1.
	$floors = array(
		'client' => 0,
		'paged'  => 1,
	);
	$query  = array();
	foreach ( mankai_portal_activity_list_args() as $filter => $name ) {
		$value = (string) ( $filters[ $filter ] ?? '' );
		$on    = isset( $floors[ $filter ] ) ? (int) $value > $floors[ $filter ] : '' !== $value;
		if ( $on ) {
			$query[ $name ] = $value;
		}
	}
	return $query;
}

/**
 * Link to the page, on a view.
 *
 * @param array<string,mixed> $filters Filters (mankai_portal_activity_list_filters()), or part of them.
 *                                     Left out, the plain list: the Overview's "All activity" link.
 * @return string
 */
function mankai_portal_activity_url( array $filters = array() ) {
	// add_query_arg() leaves values as they are, so a search with a space or an ampersand is encoded here.
	$query = array_map( 'rawurlencode', mankai_portal_activity_list_query( $filters ) );
	if ( function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'activity', $query );
	}
	return add_query_arg( $query, admin_url( 'admin.php?page=mankai&route=activity' ) );
}

/**
 * The list's address with its filters changed, on the first page.
 *
 * @param array<string,mixed> $filters The view's filters.
 * @param array<string,mixed> $change  Filter => new value; '' (or 0) drops it.
 * @return string
 */
function mankai_portal_activity_list_url( array $filters, array $change = array() ) {
	return mankai_portal_activity_url( array_merge( $filters, array( 'paged' => 1 ), $change ) );
}
