<?php
/**
 * Resource `expenses`: the Expense Records list (route `expenses`, src/features/expenses/) as data, its Add and Edit
 * expense dialog (`editor`, `form`), the details dialog and the writes (expense-writes.php).
 *
 * `list` reads through the page's own query, mankai_portal_expenses_get_list_wp_query_from_get(), with the address
 * arguments, and prints each row's values as the page's loop does. The column filters come from the arguments the PHP
 * page draws them from; the notices from the same address arguments.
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
require_once __DIR__ . '/expense-editor.php';
require_once __DIR__ . '/expense-writes.php';

/**
 * Permission for every operation here: the page's and its handlers', whoever may manage the studio's money.
 *
 * @param array<string,mixed> $args The operation's arguments.
 * @return bool
 */
function mankai_app_expenses_may_manage( array $args ) {
	unset( $args );
	return function_exists( 'mankai_portal_user_can_manage_finance' ) && mankai_portal_user_can_manage_finance()
		&& defined( 'MANKAI_PORTAL_EXPENSE_CPT' ) && post_type_exists( MANKAI_PORTAL_EXPENSE_CPT );
}

/**
 * `list`: one page of expenses, newest expense date first, with what the page draws around them.
 *
 * @param array<string,mixed> $args Address arguments (declared in screens/expenses.php).
 * @return array<string,mixed>
 */
function mankai_app_expenses_op_list( array $args ) {
	$args = mankai_app_list_memory_args( 'expenses', $args, (array) ( mankai_app_resources()['expenses']['ops']['list']['args'] ?? array() ) );
	$get  = array();
	foreach ( $args as $key => $value ) {
		if ( 0 === strpos( (string) $key, 'cp_ex_' ) && '' !== (string) $value ) {
			$get[ $key ] = (string) $value;
		}
	}
	$list = mankai_portal_expenses_get_list_wp_query_from_get( $get );
	$base = function_exists( 'mankai_portal_get_admin_expenses_page_url' ) ? mankai_portal_get_admin_expenses_page_url() : admin_url( 'admin.php?page=cp-ledger-portal-expenses' );
	$fa   = array(
		'search_use_portal' => defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ),
		'search'            => $list['search'],
		'df'                => $list['df'],
		'dt'                => $list['dt'],
		'cat_in'            => $list['cat_in'],
		'client_id'         => $list['client_id'],
		'account_in'        => $list['account_in'],
		'base_url'          => $base,
		'query'             => $list['filter_query'],
	);

	$rows   = array();
	$labels = mankai_portal_admin_expenses_category_labels();
	foreach ( (array) $list['query']->posts as $post ) {
		$rows[] = mankai_app_shape_expenses_row( (int) ( is_object( $post ) ? $post->ID : $post ), $labels );
	}
	$meta            = mankai_app_shape_expenses_meta( $list, $fa, $get );
	$meta['version'] = mankai_app_version_of( array( $rows, $meta['total'], $meta['columns'], $meta['search'] ) );
	$meta['params']  = (object) array_map( 'strval', (array) $list['filter_query'] + ( $list['paged'] > 1 ? array( 'cp_ex_page' => (string) $list['paged'] ) : array() ) );
	return mankai_app_ok( $rows, $meta );
}

/**
 * One expense, as the browser-drawn list prints a row.
 *
 * @param int                  $eid    Expense post ID.
 * @param array<string,string> $labels Category labels.
 * @return array<string,mixed>
 */
function mankai_app_shape_expenses_row( $eid, array $labels ) {
	$acc   = absint( get_post_meta( $eid, MANKAI_PORTAL_EXPENSE_META_INVOICE_ACCOUNT_ID, true ) );
	$amt   = mankai_portal_to_float( get_post_meta( $eid, MANKAI_PORTAL_EXPENSE_META_AMOUNT, true ) );
	$edate = sanitize_text_field( (string) get_post_meta( $eid, MANKAI_PORTAL_EXPENSE_META_EXPENSE_DATE, true ) );
	$cat   = sanitize_key( (string) get_post_meta( $eid, MANKAI_PORTAL_EXPENSE_META_CATEGORY, true ) );
	$cur   = $acc ? mankai_portal_get_currency( $acc ) : mankai_portal_get_default_currency();
	$cur   = mankai_portal_admin_effective_display_currency( $cur );
	$title = (string) get_the_title( $eid );
	if ( mb_strlen( $title ) > 56 ) {
		$title = mb_substr( $title, 0, 53 ) . '…';
	}
	return array(
		'id'       => (int) $eid,
		/* translators: %d: expense post ID */
		'label'    => sprintf( __( 'View expense #%d', 'mankai-crm' ), $eid ),
		'date'     => $edate ? (string) date_i18n( get_option( 'date_format' ), strtotime( $edate . ' 12:00:00' ) ) : '-',
		'amount'   => mankai_app_finance_money( $amt, (string) $cur ),
		'account'  => array(
			'title' => mankai_app_finance_text( $acc ? (string) get_the_title( $acc ) : '-' ),
			'id'    => $acc,
		),
		'category' => mankai_app_finance_text( $cat ? mankai_portal_admin_expenses_category_label( $cat, $labels ) : '-' ),
		'title'    => mankai_app_finance_text( '' !== $title ? $title : '-' ),
	);
}

/**
 * What the page draws around the rows: the totals, the column filters, the search, the Export address, the pages, the
 * empty state and the notices its address asks for.
 *
 * @param array<string,mixed>  $found From mankai_portal_expenses_get_list_wp_query_from_get().
 * @param array<string,mixed>  $fa   The filter args the page draws from.
 * @param array<string,string> $get  The address arguments.
 * @return array<string,mixed>
 */
function mankai_app_shape_expenses_meta( array $found, array $fa, array $get ) {
	$query    = $found['query'];
	$total    = (int) $query->found_posts;
	$filtered = array() !== (array) $fa['query'];
	$category = (string) $found['cat_in'];
	$names    = array(
		'category' => __( 'Category', 'mankai-crm' ),
	);
	return array(
		'may'        => array( 'add' => true ),
		'work_mode'  => ! empty( mankai_admin_portal_get_context_command_bar_work_mode_contexts()['expenses'] ),
		'total'      => $total,
		'page'       => (int) $found['paged'],
		'columns'    => array(
			'date'     => mankai_app_finance_date_column( mankai_portal_admin_expenses_date_filter_args( $fa ) ),
			'account'  => mankai_app_finance_column( mankai_portal_admin_expenses_account_filter_args( $fa ) ),
			'category' => mankai_app_finance_column( mankai_portal_admin_expenses_column_filter_args( 'ex-category', $names['category'], 'cp_ex_cat', mankai_portal_admin_expenses_category_choices( $category ), $category, $fa ) ),
		),
		'search'     => array(
			'action' => mankai_app_url( (string) $fa['base_url'] ),
			'value'  => (string) $found['search'],
			'carry'  => (object) mankai_portal_admin_expenses_filter_carry_pairs( $fa, array( 'cp_ex_search' ) ),
		),
		'export_url' => mankai_app_url(
			wp_nonce_url(
				add_query_arg( array_merge( array( 'action' => 'mankai_bk_export_expenses_csv' ), (array) $found['filter_query'] ), admin_url( 'admin-post.php' ) ),
				'mankai_bk_export_expenses_csv'
			)
		),
		'pager'      => mankai_app_finance_pager(
			array(
				'paged'       => (int) $found['paged'],
				'per_page'    => (int) $found['per_page'],
				'total_items' => $total,
				'max_pages'   => max( 1, (int) $query->max_num_pages ),
				'aria_label'  => __( 'Expense list pagination', 'mankai-crm' ),
				'list_url'    => mankai_portal_admin_expenses_filter_url( $fa, array() ),
				'page_arg'    => 'cp_ex_page',
				'item_label'  => __( 'expenses', 'mankai-crm' ),
			)
		),
		'filtered'   => $filtered,
		'clear_url'  => mankai_app_url( (string) $fa['base_url'] ),
		'illust'     => mankai_app_expenses_illust( $filtered ),
		'notices'    => mankai_app_expenses_notices( $get ),
		'after'      => mankai_app_expenses_after_urls( (string) $fa['base_url'] ),
	);
}

/**
 * Where the page goes after a save or a delete, as the handlers' redirects name it: the list's own address (its
 * filters dropped) with the notice's argument.
 *
 * @param string $base The list's address.
 * @return array<string,string> saved, deleted, account (a refused account), save (a failed save), delete, base.
 */
function mankai_app_expenses_after_urls( $base ) {
	$urls = array( 'base' => mankai_app_url( $base ) );
	foreach ( array(
		'saved'   => array( 'cp_ex_saved', '1' ),
		'deleted' => array( 'cp_ex_deleted', '1' ),
		'account' => array( 'cp_ex_err', 'account' ),
		'save'    => array( 'cp_ex_err', 'save' ),
		'delete'  => array( 'cp_ex_err', 'delete' ),
	) as $name => $arg ) {
		$urls[ $name ] = mankai_app_url( add_query_arg( $arg[0], $arg[1], $base ) );
	}
	return $urls;
}

/**
 * The empty state's drawing (mankai_illust_empty_markup( 'expense-recorded', $filtered )) as the image's attributes,
 * or null when the catalog has none (the page then prints a dashicon).
 *
 * @param bool $filtered Whether filters are on.
 * @return array{src:string,cls:string,size:int}|null
 */
function mankai_app_expenses_illust( $filtered ) {
	$key = $filtered ? 'no-search-results' : 'expense-recorded';
	$url = function_exists( 'mankai_illust_url' ) ? (string) mankai_illust_url( $key ) : '';
	if ( '' === $url ) {
		return null;
	}
	$placement = $filtered ? 'search' : 'empty';
	return array(
		'src'  => mankai_app_url( $url ),
		'cls'  => 'cp-illust cp-illust--' . $placement . ' crm-empty__illust',
		'size' => (int) mankai_illust_placement_size( $placement ),
	);
}

/**
 * The notices the page prints from its address (after a save, a delete, a refused save or delete, and an expense that
 * cannot be opened for editing), in the page's order, each with where it goes (`top`, before the heading; `head`,
 * after it).
 *
 * @param array<string,string> $get The address arguments.
 * @return array<int,array{tone:string,text:string,place:string}>
 */
function mankai_app_expenses_notices( array $get ) {
	$out = array();
	if ( '1' === ( $get['cp_ex_saved'] ?? '' ) ) {
		$out[] = array(
			'tone'  => 'success',
			'text'  => __( 'Expense saved.', 'mankai-crm' ),
			'place' => 'top',
		);
	}
	if ( '1' === ( $get['cp_ex_deleted'] ?? '' ) ) {
		$out[] = array(
			'tone'  => 'success',
			'text'  => __( 'Expense moved to trash.', 'mankai-crm' ),
			'place' => 'top',
		);
	}
	if ( '' !== ( $get['cp_ex_err'] ?? '' ) ) {
		$out[] = array(
			'tone'  => 'error',
			'text'  => __( 'Could not complete that action. Check the invoice account and try again.', 'mankai-crm' ),
			'place' => 'top',
		);
	}
	$edit = absint( $get['cp_ex_edit'] ?? 0 );
	if ( $edit > 0 && ! mankai_app_expense_editable( $edit ) ) {
		$out[] = array(
			'tone'  => 'error',
			'text'  => __( 'That expense could not be opened for editing.', 'mankai-crm' ),
			'place' => 'head',
		);
	}
	return $out;
}

/**
 * Whether the person may open an expense in the editor (the page's check before it fills the dialog).
 *
 * @param int $id Expense post ID.
 * @return bool
 */
function mankai_app_expense_editable( $id ) {
	$post = get_post( $id );
	return $post instanceof WP_Post && MANKAI_PORTAL_EXPENSE_CPT === $post->post_type && current_user_can( 'edit_post', $id );
}

/**
 * `strings`: the words the page, its dialogs and its forms print that are not in the data.
 *
 * @param array<string,mixed> $args None.
 * @return array<string,mixed>
 */
function mankai_app_expenses_op_strings( array $args ) {
	unset( $args );
	return mankai_app_ok(
		array_merge(
			array(
				'title'                => __( 'Expense Records', 'mankai-crm' ),
				'heading'              => __( 'Expense records', 'mankai-crm' ),
				'search'               => __( 'Search', 'mankai-crm' ),
				'search_label'         => __( 'Search expenses', 'mankai-crm' ),
				'search_placeholder'   => __( 'Search expenses…', 'mankai-crm' ),
				'export'               => __( 'Export CSV', 'mankai-crm' ),
				'export_title'         => __( 'Download a CSV of the expenses this list shows', 'mankai-crm' ),
				'new'                  => __( 'New expense', 'mankai-crm' ),
				'new_short'            => __( '+ New', 'mankai-crm' ),
				'col_date'             => __( 'Date', 'mankai-crm' ),
				'col_amount'           => __( 'Amount', 'mankai-crm' ),
				'col_account'          => __( 'Account', 'mankai-crm' ),
				'col_category'         => __( 'Category', 'mankai-crm' ),
				'col_title'            => __( 'Title', 'mankai-crm' ),
				'col_id'               => __( 'ID', 'mankai-crm' ),
				'empty_filtered_title' => __( 'No expenses match your filters', 'mankai-crm' ),
				'empty_filtered_text'  => __( 'Try a different search or clear the filters.', 'mankai-crm' ),
				'clear_filters'        => __( 'Clear filters', 'mankai-crm' ),
				'empty_title'          => __( 'No expenses yet', 'mankai-crm' ),
				'empty_text'           => __( 'Record job costs with + New expense.', 'mankai-crm' ),
				'load_failed'          => __( 'The list did not load', 'mankai-crm' ),
				'retry'                => __( 'Try again', 'mankai-crm' ),
				'detail_error'         => __( 'Unable to load this expense.', 'mankai-crm' ),
				'deleted'              => __( 'Expense moved to trash.', 'mankai-crm' ),
				'saved'                => __( 'Expense saved.', 'mankai-crm' ),
				'save_failed'          => __( 'Could not complete that action. Check the invoice account and try again.', 'mankai-crm' ),
			),
			mankai_app_finance_dialog_words(),
			mankai_app_expense_editor_words()
		),
		array( 'writes' => mankai_app_resource_writes( 'expenses' ) )
	);
}
