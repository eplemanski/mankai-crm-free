<?php
/**
 * The payment records list's data: the filters the request asks for, the query they build, and the filter args the
 * search, the column filters, the pages and the empty state work from. The browser-drawn Payment records screen
 * reads them (src/app/resources/payment-records.php).
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The list's filters from the request: the page, the search (120 characters at most), the date range (From and
 * To swapped when From is later) and which date it reads, the client, the single invoice account, and a status
 * and a method the Status and Method columns offer ('' for any other).
 *
 * @return array{paged: int, per_page: int, search: string, df_in: string, dt_in: string, dsrc: string, client_id: int, entity_in: int, status_in: string, method_in: string}
 */
function mankai_portal_admin_payment_records_request_filters() {
	$in = array();
	foreach ( array( 'cp_pr_page', 'cp_pr_search', 'cp_pr_df', 'cp_pr_dt', 'cp_pr_dsrc', 'cp_pr_client', 'cp_pr_entity', 'cp_pr_status', 'cp_pr_method' ) as $key ) {
		if ( isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the list's filters: nothing is saved.
			$in[ $key ] = sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the list's filters: nothing is saved.
		}
	}
	return mankai_portal_admin_payment_records_filters_from( $in );
}

/**
 * The list's filters from address arguments already read as text (the page's request, or the browser screen's
 * list operation): the same rules either way.
 *
 * @param array<string,string> $in cp_pr_page, cp_pr_search, cp_pr_df, cp_pr_dt, cp_pr_dsrc, cp_pr_client,
 *                                 cp_pr_entity, cp_pr_status, cp_pr_method; any may be missing.
 * @return array{paged: int, per_page: int, search: string, df_in: string, dt_in: string, dsrc: string, client_id: int, entity_in: int, status_in: string, method_in: string}
 */
function mankai_portal_admin_payment_records_filters_from( array $in ) {
	$paged    = isset( $in['cp_pr_page'] ) ? max( 1, absint( $in['cp_pr_page'] ) ) : 1;
	$per_page = 30;

	$search = isset( $in['cp_pr_search'] ) ? sanitize_text_field( (string) $in['cp_pr_search'] ) : '';
	if ( function_exists( 'mb_substr' ) ) {
		$search = mb_substr( $search, 0, 120 );
	} else {
		$search = substr( $search, 0, 120 );
	}

	$df_in = isset( $in['cp_pr_df'] ) ? mankai_portal_admin_finance_pr_sanitize_ymd( (string) $in['cp_pr_df'] ) : '';
	$dt_in = isset( $in['cp_pr_dt'] ) ? mankai_portal_admin_finance_pr_sanitize_ymd( (string) $in['cp_pr_dt'] ) : '';
	$dsrc  = isset( $in['cp_pr_dsrc'] ) ? sanitize_key( (string) $in['cp_pr_dsrc'] ) : 'post';
	if ( ! in_array( $dsrc, array( 'post', 'paid' ), true ) ) {
		$dsrc = 'post';
	}

	if ( $df_in && $dt_in && strcmp( $df_in, $dt_in ) > 0 ) {
		$t     = $df_in;
		$df_in = $dt_in;
		$dt_in = $t;
	}

	$client_raw = isset( $in['cp_pr_client'] ) ? sanitize_text_field( (string) $in['cp_pr_client'] ) : '';
	$client_id  = is_numeric( $client_raw ) ? (int) $client_raw : -1;

	/** Single invoice account (session / project / lead): payment meta `project_id`. Overrides client filter. */
	$entity_in = isset( $in['cp_pr_entity'] ) ? absint( $in['cp_pr_entity'] ) : 0;

	// Only what the Status and Method columns offer (list-filters.php).
	$status_in = isset( $in['cp_pr_status'] ) ? sanitize_key( (string) $in['cp_pr_status'] ) : '';
	if ( ! isset( mankai_portal_admin_payment_records_status_choices()[ $status_in ] ) ) {
		$status_in = '';
	}

	$method_in = isset( $in['cp_pr_method'] ) ? sanitize_key( (string) $in['cp_pr_method'] ) : '';
	if ( ! isset( mankai_portal_admin_payment_records_method_choices()[ $method_in ] ) ) {
		$method_in = '';
	}

	return array(
		'paged'     => $paged,
		'per_page'  => $per_page,
		'search'    => $search,
		'df_in'     => $df_in,
		'dt_in'     => $dt_in,
		'dsrc'      => $dsrc,
		'client_id' => $client_id,
		'entity_in' => $entity_in,
		'status_in' => $status_in,
		'method_in' => $method_in,
	);
}

/**
 * The meta query clauses for the Status and Method filters and for the single invoice account, or else the
 * client's invoice accounts. A client with no invoice accounts matches no payment (force_no_row).
 *
 * @param string $status_in Status filter, or ''.
 * @param string $method_in Method filter, or ''.
 * @param int    $entity_in Invoice account ID, or 0.
 * @param int    $client_id Client user ID, 0 for unassigned, -1 for every client.
 * @return array{meta_query: array<int|string, mixed>, force_no_row: bool}
 */
function mankai_portal_admin_payment_records_meta_filters( $status_in, $method_in, $entity_in, $client_id ) {
	$meta_query   = array( 'relation' => 'AND' );
	$force_no_row = false;

	if ( '' !== $status_in ) {
		$meta_query[] = array(
			'key'     => 'mankai_payment_status',
			'value'   => $status_in,
			'compare' => '=',
		);
	}

	if ( '' !== $method_in ) {
		$meta_query[] = array(
			'key'     => 'mankai_payment_method',
			'value'   => $method_in,
			'compare' => '=',
		);
	}

	if ( $entity_in > 0 ) {
		$meta_query[] = array(
			'key'     => 'mankai_project_id',
			'value'   => (string) $entity_in,
			'compare' => '=',
		);
	} elseif ( $client_id >= 0 ) {
		$entity_ids = mankai_portal_admin_finance_pr_entity_ids_for_client( $client_id );
		if ( is_array( $entity_ids ) && empty( $entity_ids ) ) {
			$force_no_row = true;
		} elseif ( is_array( $entity_ids ) && ! empty( $entity_ids ) ) {
			$meta_query[] = array(
				'key'     => 'mankai_project_id',
				'value'   => array_map( 'strval', $entity_ids ),
				'compare' => 'IN',
			);
		}
	}

	return array(
		'meta_query'   => $meta_query,
		'force_no_row' => $force_no_row,
	);
}

/**
 * The payments the search finds: up to 300 by title and 300 by gateway transaction or PayPal order ID, 500 at
 * most, or array( 0 ) when it finds none (so the list shows none). Null without a search, or when the filters
 * already match no payment.
 *
 * @param string $search       Search text, or ''.
 * @param bool   $force_no_row Whether the filters match no payment.
 * @return int[]|null Payment IDs, or null for no search.
 */
function mankai_portal_admin_payment_records_search_ids( $search, $force_no_row ) {
	$post__in = null;
	if ( ! $force_no_row && '' !== $search ) {
		$ids_title = new WP_Query(
			array(
				'post_type'              => MANKAI_PORTAL_PAYMENT_CPT,
				'post_status'            => 'publish',
				's'                      => $search,
				'posts_per_page'         => 300,
				'fields'                 => 'ids',
				'suppress_filters'       => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- WP_Query runs posts_* filters and get_posts() does not; another plugin must not narrow what these money figures add up.
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		$ids_meta  = new WP_Query(
			array(
				'post_type'              => MANKAI_PORTAL_PAYMENT_CPT,
				'post_status'            => 'publish',
				'posts_per_page'         => 300,
				'fields'                 => 'ids',
				'suppress_filters'       => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- WP_Query runs posts_* filters and get_posts() does not; another plugin must not narrow what these money figures add up.
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => array(
					'relation' => 'OR',
					array(
						'key'     => 'mankai_gateway_transaction_id',
						'value'   => $search,
						'compare' => 'LIKE',
					),
					array(
						'key'     => 'mankai_paypal_order_id',
						'value'   => $search,
						'compare' => 'LIKE',
					),
				),
			)
		);
		$merged    = array_unique( array_merge( (array) $ids_title->posts, (array) $ids_meta->posts ) );
		$merged    = array_slice( array_values( array_filter( array_map( 'absint', $merged ) ) ), 0, 500 );
		$post__in  = ! empty( $merged ) ? $merged : array( 0 );
	}

	return $post__in;
}

/**
 * The list's query: one page of published payments, newest first, narrowed by the date range, the meta filters
 * and the search.
 *
 * @param array<string, mixed>     $req          The request's filters (mankai_portal_admin_payment_records_request_filters()).
 * @param array<int|string, mixed> $meta_query   Meta query clauses (mankai_portal_admin_payment_records_meta_filters()).
 * @param bool                     $force_no_row Whether the filters match no payment.
 * @param int[]|null               $post__in     Payment IDs the search found, or null.
 * @return WP_Query
 */
function mankai_portal_admin_payment_records_query( array $req, array $meta_query, $force_no_row, $post__in ) {
	$df_in    = $req['df_in'];
	$dt_in    = $req['dt_in'];
	$dsrc     = $req['dsrc'];
	$per_page = $req['per_page'];
	$paged    = $req['paged'];

	// Either end of the range narrows the list (it used to take both).
	$date_clauses = mankai_portal_admin_payment_records_date_clauses( $df_in, $dt_in, $dsrc );
	$date_query   = $date_clauses['date_query'];
	$meta_query   = array_merge( $meta_query, $date_clauses['meta_query'] );

	$query_args = array(
		'post_type'              => MANKAI_PORTAL_PAYMENT_CPT,
		'post_status'            => 'publish',
		'posts_per_page'         => $per_page,
		'paged'                  => $paged,
		'orderby'                => 'date',
		'order'                  => 'DESC',
		'suppress_filters'       => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- WP_Query runs posts_* filters and get_posts() does not; another plugin must not narrow what these money figures add up.
		'update_post_meta_cache' => true,
		'update_post_term_cache' => false,
	);

	if ( ! empty( $date_query ) ) {
		$query_args['date_query'] = $date_query;
	}

	$meta_clause_count = 0;
	foreach ( $meta_query as $k => $v ) {
		if ( 'relation' === $k ) {
			continue;
		}
		++$meta_clause_count;
	}
	if ( $meta_clause_count > 0 ) {
		$query_args['meta_query'] = $meta_query;
	}

	if ( $force_no_row ) {
		$query_args['post__in'] = array( 0 );
	} elseif ( is_array( $post__in ) ) {
		$query_args['post__in'] = $post__in;
	}

	$pay_q = new WP_Query( $query_args );

	return $pay_q;
}

/**
 * The filter args the search form, the column filters, the pages and the empty state work from: the list's
 * address, each filter and the query args that keep the filters.
 *
 * @param array<string, mixed> $req The request's filters (mankai_portal_admin_payment_records_request_filters()).
 * @return array<string, mixed>
 */
function mankai_portal_admin_payment_records_filters_args( array $req ) {
	$search    = $req['search'];
	$df_in     = $req['df_in'];
	$dt_in     = $req['dt_in'];
	$dsrc      = $req['dsrc'];
	$entity_in = $req['entity_in'];
	$client_id = $req['client_id'];
	$status_in = $req['status_in'];
	$method_in = $req['method_in'];

	$records_base = function_exists( 'mankai_portal_get_admin_payment_records_page_url' )
		? mankai_portal_get_admin_payment_records_page_url()
		: admin_url( 'admin.php?page=cp-ledger-portal-payment-records' );

	$filter_query = array();
	if ( '' !== $search ) {
		$filter_query['cp_pr_search'] = $search;
	}
	if ( $df_in ) {
		$filter_query['cp_pr_df'] = $df_in;
	}
	if ( $dt_in ) {
		$filter_query['cp_pr_dt'] = $dt_in;
	}
	if ( 'post' !== $dsrc ) {
		$filter_query['cp_pr_dsrc'] = $dsrc;
	}
	if ( $entity_in > 0 ) {
		$filter_query['cp_pr_entity'] = (string) $entity_in;
	}
	if ( $client_id >= 0 ) {
		$filter_query['cp_pr_client'] = (string) $client_id;
	}
	if ( '' !== $status_in ) {
		$filter_query['cp_pr_status'] = $status_in;
	}
	if ( '' !== $method_in ) {
		$filter_query['cp_pr_method'] = $method_in;
	}

	$form_action = $records_base;

	$fpr_filters_args = array(
		'form_action'  => $form_action,
		'entity_in'    => $entity_in,
		'search'       => $search,
		'df_in'        => $df_in,
		'dt_in'        => $dt_in,
		'dsrc'         => $dsrc,
		'client_id'    => $client_id,
		'status_in'    => $status_in,
		'method_in'    => $method_in,
		'records_base' => $records_base,
		'query'        => $filter_query,
	);

	return $fpr_filters_args;
}
