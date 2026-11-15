<?php
/**
 * Resource `payment-records`: the Payment Records list (route `payment-records`, src/features/payment-records/) as
 * data, its details dialog and refunds (payment-detail.php), and Record a payment (payment-chooser.php).
 *
 * `list` reads through the page's own functions, so the filters, paging and order are the page's for the same address:
 * mankai_portal_admin_payment_records_filters_from() over the arguments, then the page's meta filters, search and query,
 * and each row from mankai_portal_admin_payment_records_row_data(). Amounts are the row's own formatter's text. The
 * column filters come from the arguments the PHP page draws them from.
 *
 * Read only when an operation of this resource is asked for (src/app/dispatch.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/finance-shapes.php';
require_once __DIR__ . '/payment-detail.php';
require_once __DIR__ . '/payment-chooser.php';

/**
 * Permission for every operation here: the page's and its handlers', whoever may manage the studio's money.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_payments_may_manage( array $args ) {
	unset( $args );
	return function_exists( 'mankai_portal_user_can_manage_finance' ) && mankai_portal_user_can_manage_finance();
}

/**
 * The address arguments the list reads, as the page reads them.
 *
 * @return string[]
 */
function mankai_app_payments_list_keys() {
	return array( 'cp_pr_search', 'cp_pr_df', 'cp_pr_dt', 'cp_pr_dsrc', 'cp_pr_client', 'cp_pr_status', 'cp_pr_method', 'cp_pr_entity', 'cp_pr_page' );
}

/**
 * `list`: one page of payments, newest first, with what the page draws around them.
 *
 * @param array<string,mixed> $args Address arguments (declared in screens/payment-records.php).
 * @return array<string,mixed>
 */
function mankai_app_payments_op_list( array $args ) {
	if ( ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		return mankai_app_fail( 'not_found', __( 'Payments are not available.', 'mankai-crm' ) );
	}
	$args = mankai_app_list_memory_args( 'payment-records', $args, (array) ( mankai_app_resources()['payment-records']['ops']['list']['args'] ?? array() ) );
	$in   = array();
	foreach ( mankai_app_payments_list_keys() as $key ) {
		if ( isset( $args[ $key ] ) && '' !== (string) $args[ $key ] ) {
			$in[ $key ] = (string) $args[ $key ];
		}
	}
	$req      = mankai_portal_admin_payment_records_filters_from( $in );
	$filters  = mankai_portal_admin_payment_records_meta_filters( $req['status_in'], $req['method_in'], $req['entity_in'], $req['client_id'] );
	$post__in = mankai_portal_admin_payment_records_search_ids( $req['search'], $filters['force_no_row'] );
	$query    = mankai_portal_admin_payment_records_query( $req, $filters['meta_query'], $filters['force_no_row'], $post__in );
	$fa       = mankai_portal_admin_payment_records_filters_args( $req );

	$rows = array();
	foreach ( (array) $query->posts as $post ) {
		$rows[] = mankai_app_shape_payments_row( (int) ( is_object( $post ) ? $post->ID : $post ) );
	}
	$meta            = mankai_app_shape_payments_meta( $query, $req, $fa );
	$meta['version'] = mankai_app_version_of( array( $rows, $meta['total'], $meta['columns'], $meta['search'] ) );
	$meta['params']  = (object) array_map( 'strval', (array) $fa['query'] + ( $req['paged'] > 1 ? array( 'cp_pr_page' => (string) $req['paged'] ) : array() ) );
	return mankai_app_ok( $rows, $meta );
}

/**
 * One payment, as its row prints it (mankai_portal_admin_payment_records_echo_row()).
 *
 * @param int $pay_id Payment post ID.
 * @return array<string,mixed>
 */
function mankai_app_shape_payments_row( $pay_id ) {
	$row   = mankai_portal_admin_payment_records_row_data( $pay_id );
	$cid   = (int) $row['cid'];
	$cname = (string) $row['cname'];
	$named = $cname && '-' !== $cname ? $cname : '';
	$raw   = (string) $row['pst_raw'];
	$mth   = (string) get_post_meta( $pay_id, 'mankai_payment_method', true );
	return array(
		'id'     => (int) $pay_id,
		/* translators: %d: payment post ID */
		'label'  => sprintf( __( 'View payment #%d', 'mankai-crm' ), $pay_id ),
		'date'   => (string) $row['date_txt'],
		'amount' => mankai_app_finance_money( mankai_portal_payment_get_net_applied_amount( $pay_id ), (string) $row['cur'] ),
		'tax'    => mankai_app_finance_money( (float) $row['sales_tax_amt'], (string) $row['cur'] ),
		'status' => array(
			'raw'     => $raw,
			'text'    => (string) $row['pst_disp'],
			'variant' => mankai_payment_status_to_v2_variant( $raw ),
		),
		'method' => array(
			'icon' => '' !== sanitize_text_field( $mth ) ? mankai_portal_admin_finance_pr_normalize_payment_method( $mth ) : '',
			'text' => (string) $row['mth_disp'],
		),
		'client' => array(
			'name'   => mankai_app_finance_text( $cname ),
			'avatar' => mankai_app_shape_person_avatar(
				$cid > 0 ? mankai_ui_person_avatar_user_parts( $cid, $named, 'sm' ) : mankai_ui_person_avatar_parts( $named, $cname, 'sm' )
			),
		),
		'source' => array(
			'title' => mankai_app_finance_text( $row['src_title'] ),
			'meta'  => mankai_app_finance_text( $row['src_meta'] ),
		),
		'tip'    => mankai_portal_payment_is_tip( $pay_id ) ? __( 'Tip', 'mankai-crm' ) : '',
	);
}

/**
 * What the page draws around the rows: who may record, the totals, the column filters, the search, the Export
 * address, the pages, the empty state.
 *
 * @param WP_Query            $query The page of payments.
 * @param array<string,mixed> $req   The list's filters.
 * @param array<string,mixed> $fa    The filter args the page draws from.
 * @return array<string,mixed>
 */
function mankai_app_shape_payments_meta( $query, array $req, array $fa ) {
	$total    = (int) $query->found_posts;
	$filtered = array() !== array_diff_key( (array) $fa['query'], array( 'cp_pr_entity' => '' ) );
	$entity   = (int) $req['entity_in'];
	$base     = (string) $fa['records_base'];
	return array(
		'may'        => array( 'record' => mankai_portal_user_can_manage_finance() ),
		'work_mode'  => ! empty( mankai_admin_portal_get_context_command_bar_work_mode_contexts()['payment-records'] ),
		'total'      => $total,
		'page'       => (int) $req['paged'],
		'columns'    => array(
			'date'   => mankai_app_finance_date_column( mankai_portal_admin_payment_records_date_filter_args( $fa ) ),
			'status' => mankai_app_finance_column( mankai_portal_admin_payment_records_column_filter_args( 'pr-status', __( 'Status', 'mankai-crm' ), 'cp_pr_status', mankai_portal_admin_payment_records_status_choices(), (string) $req['status_in'], $fa ) ),
			'method' => mankai_app_finance_column( mankai_portal_admin_payment_records_column_filter_args( 'pr-method', __( 'Method', 'mankai-crm' ), 'cp_pr_method', mankai_portal_admin_payment_records_method_choices(), (string) $req['method_in'], $fa ) ),
			'client' => mankai_app_finance_column( mankai_portal_admin_payment_records_client_filter_args( $fa ) ),
		),
		'search'     => array(
			'action' => mankai_app_url( $base ),
			'value'  => (string) $req['search'],
			'carry'  => (object) mankai_portal_admin_payment_records_filter_carry_pairs( $fa, array( 'cp_pr_search' ) ),
		),
		'export_url' => mankai_app_url(
			wp_nonce_url(
				add_query_arg( array_merge( array( 'action' => 'mankai_bk_export_payments_csv' ), (array) $fa['query'] ), admin_url( 'admin-post.php' ) ),
				'mankai_bk_export_payments_csv'
			)
		),
		'pager'      => mankai_app_finance_pager(
			array(
				'paged'       => (int) $req['paged'],
				'per_page'    => (int) $req['per_page'],
				'total_items' => $total,
				'max_pages'   => max( 1, (int) $query->max_num_pages ),
				'aria_label'  => __( 'Payment list pagination', 'mankai-crm' ),
				'list_url'    => mankai_portal_admin_payment_records_filter_url( $fa, array() ),
				'page_arg'    => 'cp_pr_page',
				'item_label'  => __( 'payments', 'mankai-crm' ),
			)
		),
		'filtered'   => $filtered,
		'clear_url'  => mankai_app_url( $entity > 0 ? add_query_arg( 'cp_pr_entity', (string) $entity, $base ) : $base ),
	);
}

/**
 * `strings`: the words the page, its dialogs and its forms print that are not in the data.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_payments_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		array_merge(
			array(
				'title'                => __( 'Payment Records', 'mankai-crm' ),
				'search'               => __( 'Search', 'mankai-crm' ),
				'search_label'         => __( 'Search transactions', 'mankai-crm' ),
				'search_placeholder'   => __( 'Search title or gateway ID…', 'mankai-crm' ),
				'export'               => __( 'Export CSV', 'mankai-crm' ),
				'export_title'         => __( 'Download a CSV of the payments this list shows', 'mankai-crm' ),
				'record'               => __( 'Record payment', 'mankai-crm' ),
				'record_short'         => __( '+ Record', 'mankai-crm' ),
				'col_date'             => __( 'Date', 'mankai-crm' ),
				'col_amount'           => __( 'Amount', 'mankai-crm' ),
				'col_tax'              => __( 'Sales tax', 'mankai-crm' ),
				'col_status'           => __( 'Status', 'mankai-crm' ),
				'col_method'           => __( 'Method', 'mankai-crm' ),
				'col_client'           => __( 'Client', 'mankai-crm' ),
				'col_source'           => __( 'Source', 'mankai-crm' ),
				'col_id'               => __( 'ID', 'mankai-crm' ),
				'empty_filtered_title' => __( 'No payments match your filters', 'mankai-crm' ),
				'empty_filtered_text'  => __( 'Try a different search or clear the filters.', 'mankai-crm' ),
				'clear_filters'        => __( 'Clear filters', 'mankai-crm' ),
				'empty_title'          => __( 'No payment records yet', 'mankai-crm' ),
				'empty_text'           => __( 'Payments will appear here as clients pay invoices or you record manual payments.', 'mankai-crm' ),
				'load_failed'          => __( 'The list did not load', 'mankai-crm' ),
				'retry'                => __( 'Try again', 'mankai-crm' ),
				'recorded_title'       => __( 'Done', 'mankai-crm' ),
				'recorded'             => __( 'Payment recorded.', 'mankai-crm' ),
				'recorded_clamped'     => __( 'The amount was reduced to the remaining balance because it exceeded what was owed.', 'mankai-crm' ),
			),
			mankai_app_finance_dialog_words(),
			mankai_app_payment_detail_words(),
			mankai_app_payment_chooser_words()
		),
		array( 'writes' => mankai_app_resource_writes( 'payment-records' ) )
	);
}
