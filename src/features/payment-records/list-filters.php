<?php
/**
 * Payment records' filters: the table's column filters (Date, Status, Method, Client) in the shared
 * column filter (src/shell/column-filter.php), so they look and work like every other list's, and
 * the list's pages. A column's choices keep the search and the other columns' choices and start from
 * the first page; the list loads them in place (src/shell/live-list.php).
 *
 * The date range form here is Expense records' too (src/features/expenses/list-filters.php).
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Payment statuses the Status column filters by.
 *
 * @return array<string,string> Status => label.
 */
function mankai_portal_admin_payment_records_status_choices() {
	$statuses = array( 'completed', 'pending', 'processing', 'failed', 'refunded', 'cancelled' );
	return array_combine( $statuses, array_map( 'mankai_portal_admin_finance_pr_payment_status_label', $statuses ) );
}

/**
 * Payment methods the Method column filters by.
 *
 * @return array<string,string> Method => label.
 */
function mankai_portal_admin_payment_records_method_choices() {
	$methods = array( 'stripe', 'paypal', 'manual', 'bank_transfer', 'card', 'check', 'cash', 'gift_card', 'other' );
	return array_combine( $methods, array_map( 'mankai_portal_admin_finance_pr_payment_method_label', $methods ) );
}

/**
 * The date range's query clauses: on the post date a date_query, on the paid date paid_at meta
 * clauses. Either end alone narrows the list too.
 *
 * @param string $df   From, Y-m-d or ''.
 * @param string $dt   To, Y-m-d or ''.
 * @param string $dsrc Which date: 'post' or 'paid'.
 * @return array{date_query: array<int,array<string,mixed>>, meta_query: array<int,array<string,string>>}
 */
function mankai_portal_admin_payment_records_date_clauses( $df, $dt, $dsrc ) {
	$out = array(
		'date_query' => array(),
		'meta_query' => array(),
	);
	if ( 'paid' === $dsrc ) {
		$ends = array_filter(
			array(
				'>=' => (string) $df,
				'<=' => '' !== (string) $dt ? $dt . ' 23:59:59' : '',
			),
			'strlen'
		);
		foreach ( $ends as $compare => $value ) {
			$out['meta_query'][] = array(
				'key'     => 'mankai_paid_at',
				'value'   => $value,
				'compare' => $compare,
				'type'    => 'CHAR',
			);
		}
		return $out;
	}
	$range = array_filter(
		array(
			'after'  => '' !== (string) $df ? $df . ' 00:00:00' : '',
			'before' => '' !== (string) $dt ? $dt . ' 23:59:59' : '',
		),
		'strlen'
	);
	if ( $range ) {
		$out['date_query'][] = $range + array( 'inclusive' => true );
	}
	return $out;
}

/**
 * The list's address with its filters and a change, on the first page.
 *
 * @param array<string,mixed>  $fa     Filter args: records_base and query (the list's filters).
 * @param array<string,string> $change Query arg => value; '' drops it.
 * @return string
 */
function mankai_portal_admin_payment_records_filter_url( array $fa, array $change ) {
	$query = array_filter( array_map( 'strval', array_merge( (array) ( $fa['query'] ?? array() ), $change ) ), 'strlen' );
	return add_query_arg( array_map( 'rawurlencode', $query ), (string) ( $fa['records_base'] ?? '' ) );
}

/**
 * The Client column filter's arguments (mankai_admin_portal_column_filter_html()), which the browser screen draws too.
 *
 * @param array<string,mixed> $fa Filter args: records_base, query and client_id.
 * @return array<string,mixed>
 */
function mankai_portal_admin_payment_records_client_filter_args( array $fa ) {
	$client     = (int) ( $fa['client_id'] ?? -1 );
	$label      = __( 'Client', 'mankai-crm' );
	$clear      = mankai_portal_admin_payment_records_filter_url( $fa, array( 'cp_pr_client' => '' ) );
	$display    = $label;
	$chosen     = array();
	$sections   = array();
	$unassigned = __( 'Unassigned user', 'mankai-crm' );
	if ( $client > 0 ) {
		$person = mankai_admin_portal_column_filter_person( $client );
		/* translators: %d: user ID */
		$display = $person ? $person['name'] : sprintf( __( 'User #%d', 'mankai-crm' ), $client );
		$chosen  = array(
			'id'         => $client,
			'name'       => $display,
			'sub'        => $person ? $person['email'] : '',
			'avatar_url' => $person ? $person['avatar_url'] : '',
			'url'        => $clear,
		);
	} elseif ( 0 === $client ) {
		$display = $unassigned;
	}
	if ( 0 === $client || mankai_portal_admin_payment_records_has_unassigned_accounts() ) {
		$sections[] = array(
			'limit'   => 1,
			'options' => array(
				array(
					'label'  => $unassigned,
					'count'  => null,
					'active' => 0 === $client,
					'url'    => mankai_portal_admin_payment_records_filter_url( $fa, array( 'cp_pr_client' => 0 === $client ? '' : '0' ) ),
				),
			),
		);
	}
	return array(
		'key'       => 'pr-client',
		'label'     => $label,
		'display'   => $display,
		'active'    => $client >= 0,
		'kind'      => 'search',
		'sections'  => $sections,
		'search'    => array(
			'source'      => 'payment-clients',
			'url'         => mankai_portal_admin_payment_records_filter_url( $fa, array( 'cp_pr_client' => '__ID__' ) ),
			'label'       => __( 'Find a client', 'mankai-crm' ),
			'placeholder' => __( 'Search clients…', 'mankai-crm' ),
			'list_label'  => __( 'Clients', 'mankai-crm' ),
			'chosen'      => $chosen,
		),
		'clear_url' => $clear,
	);
}

/**
 * Whether an invoice account has no client (the Client column's "Unassigned user" then has payments to show).
 *
 * @return bool
 */
function mankai_portal_admin_payment_records_has_unassigned_accounts() {
	global $wpdb;
	$types = mankai_portal_admin_finance_pr_invoice_entity_types();
	if ( ! $types ) {
		return false;
	}
	$marks = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one indexed read per list view; $marks is only placeholders.
	return null !== $wpdb->get_var(
		$wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'mankai_client_user_id' WHERE p.post_status = 'publish' AND p.post_type IN ( {$marks} ) AND ( pm.meta_id IS NULL OR pm.meta_value IN ( '', '0' ) ) LIMIT 1",
			$types
		)
	);
	// phpcs:enable
}

/**
 * Register the Client column's people search (src/shell/column-filter-search.php): who may ask (finance),
 * the clients who paid most recently, and a search over the clients who have invoice accounts.
 *
 * @param array<string,array<string,mixed>> $sources Sources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_admin_payment_records_register_search_source( $sources ) {
	$sources['payment-clients'] = array(
		'capability'   => 'mankai_portal_user_can_manage_finance',
		'recent_label' => __( 'Recent clients', 'mankai-crm' ),
		'recent'       => 'mankai_portal_admin_payment_records_recent_clients',
		'search'       => 'mankai_portal_admin_payment_records_find_clients',
	);
	return $sources;
}
add_filter( 'mankai_admin_portal_column_filter_search_sources', 'mankai_portal_admin_payment_records_register_search_source' );

/**
 * Every client who has an invoice account, as user IDs.
 *
 * @return int[]
 */
function mankai_portal_admin_payment_records_client_ids() {
	global $wpdb;
	$types = mankai_portal_admin_finance_pr_invoice_entity_types();
	if ( ! $types ) {
		return array();
	}
	$marks = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one read per search; $marks is only placeholders.
	$found = (array) $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT CAST( pm.meta_value AS UNSIGNED ) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = 'mankai_client_user_id' AND p.post_status = 'publish' AND p.post_type IN ( {$marks} ) AND pm.meta_value REGEXP '^[1-9][0-9]*$'",
			$types
		)
	);
	// phpcs:enable
	return array_values( array_filter( array_map( 'absint', $found ) ) );
}

/**
 * The clients who paid most recently, newest first (then others, so a young studio's list is not bare).
 *
 * @param int $limit Most rows.
 * @return array<int,array<string,mixed>> Picker rows.
 */
function mankai_portal_admin_payment_records_recent_clients( $limit ) {
	$clients = array();
	if ( defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		$payments = get_posts(
			array(
				'post_type'     => MANKAI_PORTAL_PAYMENT_CPT,
				'post_status'   => 'publish',
				'numberposts'   => 60,
				'fields'        => 'ids',
				'orderby'       => 'date',
				'order'         => 'DESC',
				'no_found_rows' => true,
			)
		);
		foreach ( (array) $payments as $payment_id ) {
			$account = (int) get_post_meta( (int) $payment_id, 'mankai_project_id', true );
			$client  = $account > 0 ? (int) get_post_meta( $account, 'mankai_client_user_id', true ) : 0;
			if ( $client > 0 ) {
				$clients[ $client ] = true;
			}
			if ( count( $clients ) >= (int) $limit ) {
				break;
			}
		}
	}
	if ( count( $clients ) < (int) $limit ) {
		foreach ( array_slice( mankai_portal_admin_payment_records_client_ids(), 0, (int) $limit * 2 ) as $client ) {
			$clients[ $client ] = true;
		}
	}
	return mankai_admin_portal_column_filter_person_rows( array_keys( $clients ), $limit );
}

/**
 * The clients with invoice accounts whose name or email holds what was typed.
 *
 * @param string $term  What was typed.
 * @param int    $limit Most rows.
 * @return array<int,array<string,mixed>> Picker rows.
 */
function mankai_portal_admin_payment_records_find_clients( $term, $limit ) {
	$found = mankai_admin_portal_column_filter_find_users( $term );
	return mankai_admin_portal_column_filter_person_rows( array_values( array_intersect( $found, mankai_portal_admin_payment_records_client_ids() ) ), $limit );
}

/**
 * One list column filter's arguments (mankai_admin_portal_column_filter_html()), which the browser screen draws too.
 *
 * @param string               $key     The column's key.
 * @param string               $label   The column's name.
 * @param string               $param   The query arg it sets.
 * @param array<string,string> $choices Value => label.
 * @param string               $current The chosen value, or ''.
 * @param array<string,mixed>  $fa      Filter args.
 * @return array<string,mixed>
 */
function mankai_portal_admin_payment_records_column_filter_args( $key, $label, $param, array $choices, $current, array $fa ) {
	$options = array();
	foreach ( $choices as $value => $name ) {
		$on        = (string) $value === $current;
		$options[] = array(
			'label'  => $name,
			'count'  => null,
			'active' => $on,
			'url'    => mankai_portal_admin_payment_records_filter_url( $fa, array( $param => $on ? '' : (string) $value ) ),
		);
	}
	return array(
		'key'       => $key,
		'label'     => $label,
		'display'   => $choices[ $current ] ?? $label,
		'active'    => '' !== $current,
		'sections'  => array(
			array(
				'limit'   => count( $options ),
				'options' => $options,
			),
		),
		'clear_url' => mankai_portal_admin_payment_records_filter_url( $fa, array( $param => '' ) ),
	);
}

/**
 * The Date column's date range arguments (mankai_admin_portal_date_range_filter_html()), which the browser screen draws too.
 *
 * @param array<string,mixed> $fa Filter args: records_base, query, df_in, dt_in, dsrc.
 * @return array<string,mixed>
 */
function mankai_portal_admin_payment_records_date_filter_args( array $fa ) {
	$dsrc = (string) ( $fa['dsrc'] ?? 'post' );
	return array(
		'key'       => 'pr-date',
		'label'     => __( 'Date', 'mankai-crm' ),
		'idle'      => 'paid' === $dsrc ? __( 'Paid date', 'mankai-crm' ) : __( 'Date', 'mankai-crm' ),
		'active'    => 'paid' === $dsrc,
		'action'    => (string) ( $fa['records_base'] ?? '' ),
		'names'     => array(
			'from' => 'cp_pr_df',
			'to'   => 'cp_pr_dt',
		),
		'from'      => (string) ( $fa['df_in'] ?? '' ),
		'to'        => (string) ( $fa['dt_in'] ?? '' ),
		'carry'     => array_diff_key( (array) ( $fa['query'] ?? array() ), array_flip( array( 'cp_pr_df', 'cp_pr_dt', 'cp_pr_dsrc' ) ) ),
		'field'     => array(
			'name'    => 'cp_pr_dsrc',
			'label'   => __( 'Date field', 'mankai-crm' ),
			'value'   => $dsrc,
			'options' => array(
				'post' => __( 'Post date', 'mankai-crm' ),
				'paid' => __( 'Paid date', 'mankai-crm' ),
			),
		),
		'clear_url' => mankai_portal_admin_payment_records_filter_url(
			$fa,
			array(
				'cp_pr_df'   => '',
				'cp_pr_dt'   => '',
				'cp_pr_dsrc' => '',
			)
		),
	);
}
