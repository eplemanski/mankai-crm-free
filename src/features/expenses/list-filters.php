<?php
/**
 * Expense records' filters, as data: the table's column filters (Date, Account, Category) in the shared
 * column filter's arguments (src/shell/column-filter.php), which the browser-drawn Expenses screen
 * (src/app/resources/expenses.php) draws. Account and Category offer what the expenses use; a column's choices
 * keep the search and the other filters and start from the first page.
 *
 * The date range form is Payment records' (src/features/payment-records/list-filters.php).
 *
 * Loaded from renderer.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The list's address with its filters and a change, on the first page.
 *
 * @param array<string,mixed>  $fa     Filter args: base_url and query (the list's filters).
 * @param array<string,string> $change Query arg => value; '' drops it.
 * @return string
 */
function mankai_portal_admin_expenses_filter_url( array $fa, array $change ) {
	$query = array_filter( array_map( 'strval', array_merge( (array) ( $fa['query'] ?? array() ), $change ) ), 'strlen' );
	return add_query_arg( array_map( 'rawurlencode', $query ), (string) ( $fa['base_url'] ?? '' ) );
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
function mankai_portal_admin_expenses_column_filter_args( $key, $label, $param, array $choices, $current, array $fa ) {
	$options = array();
	foreach ( $choices as $value => $name ) {
		$on        = (string) $value === $current;
		$options[] = array(
			'label'  => $name,
			'count'  => null,
			'active' => $on,
			'url'    => mankai_portal_admin_expenses_filter_url( $fa, array( $param => $on ? '' : (string) $value ) ),
		);
	}
	return array(
		'key'              => $key,
		'label'            => $label,
		'display'          => $choices[ $current ] ?? $label,
		'active'           => '' !== $current,
		'find_placeholder' => __( 'Search categories…', 'mankai-crm' ),
		'sections'         => array(
			array(
				'limit'   => count( $options ),
				'options' => $options,
			),
		),
		'clear_url'        => mankai_portal_admin_expenses_filter_url( $fa, array( $param => '' ) ),
	);
}

/**
 * The Date column's date range arguments (mankai_admin_portal_date_range_filter_html()), which the browser screen draws too.
 *
 * @param array<string,mixed> $fa Filter args: base_url, query, df, dt.
 * @return array<string,mixed>
 */
function mankai_portal_admin_expenses_date_filter_args( array $fa ) {
	return array(
		'key'       => 'ex-date',
		'label'     => __( 'Date', 'mankai-crm' ),
		'action'    => (string) ( $fa['base_url'] ?? '' ),
		'names'     => array(
			'from' => 'cp_ex_df',
			'to'   => 'cp_ex_dt',
		),
		'from'      => (string) ( $fa['df'] ?? '' ),
		'to'        => (string) ( $fa['dt'] ?? '' ),
		'carry'     => array_diff_key( (array) ( $fa['query'] ?? array() ), array_flip( array( 'cp_ex_df', 'cp_ex_dt' ) ) ),
		'clear_url' => mankai_portal_admin_expenses_filter_url(
			$fa,
			array(
				'cp_ex_df' => '',
				'cp_ex_dt' => '',
			)
		),
	);
}

/**
 * Names for the category slugs that an import, the quote conversion or an extension commonly stores beyond the
 * form's own list, so such an expense reads in the reader's language instead of its slug as English words.
 *
 * @return array<string,string> Slug (underscores) => label.
 */
function mankai_portal_admin_expenses_other_category_labels() {
	return array(
		'products'         => __( 'Products', 'mankai-crm' ),
		'supplies'         => __( 'Supplies', 'mankai-crm' ),
		'insurance'        => __( 'Insurance', 'mankai-crm' ),
		'quote_conversion' => __( 'Quote conversion', 'mankai-crm' ),
		'equipment'        => __( 'Equipment', 'mankai-crm' ),
		'marketing'        => __( 'Marketing', 'mankai-crm' ),
		'education'        => __( 'Education', 'mankai-crm' ),
		'rent'             => __( 'Rent', 'mankai-crm' ),
	);
}

/**
 * A category's name as the list, its filter, an expense's details, the form and the phone app say it: its label,
 * or its slug as words (sentence case, like the labels: "Quote conversion") for a category that has none (one an
 * import or an extension added).
 *
 * @param string                    $slug   Category slug.
 * @param array<string,string>|null $labels Category slug => label; the known labels when omitted.
 * @return string
 */
function mankai_portal_admin_expenses_category_label( $slug, $labels = null ) {
	$slug   = sanitize_key( (string) $slug );
	$labels = is_array( $labels ) ? $labels : mankai_portal_admin_expenses_category_labels();
	if ( isset( $labels[ $slug ] ) ) {
		return (string) $labels[ $slug ];
	}
	$known = mankai_portal_admin_expenses_other_category_labels();
	$under = str_replace( '-', '_', $slug );
	if ( isset( $known[ $under ] ) ) {
		return $known[ $under ];
	}
	$pretty = str_replace( array( '-', '_' ), ' ', $slug );
	return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $pretty, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $pretty, 1, null, 'UTF-8' ) : ucfirst( $pretty );
}

/**
 * Categories the Category column filters by: the ones expenses use, and the chosen one, named as
 * the table names them.
 *
 * @param string $current The chosen category, or ''.
 * @return array<string,string> Slug => name, by name.
 */
function mankai_portal_admin_expenses_category_choices( $current ) {
	$labels  = mankai_portal_admin_expenses_category_labels();
	$choices = array();
	foreach ( array_merge( mankai_portal_admin_expenses_used_meta_values( MANKAI_PORTAL_EXPENSE_META_CATEGORY ), array( $current ) ) as $slug ) {
		$slug = sanitize_key( (string) $slug );
		if ( '' !== $slug ) {
			$choices[ $slug ] = mankai_portal_admin_expenses_category_label( $slug, $labels );
		}
	}
	natcasesort( $choices );
	return $choices;
}

/**
 * The Account column filter's arguments (mankai_admin_portal_column_filter_html()), which the browser screen draws too.
 *
 * @param array<string,mixed> $fa Filter args: base_url, query, account_in.
 * @return array<string,mixed>
 */
function mankai_portal_admin_expenses_account_filter_args( array $fa ) {
	$account = (int) ( $fa['account_in'] ?? 0 );
	$label   = __( 'Account', 'mankai-crm' );
	$clear   = mankai_portal_admin_expenses_filter_url( $fa, array( 'cp_ex_account' => '' ) );
	$display = $label;
	$chosen  = array();
	if ( $account > 0 ) {
		$rows    = mankai_portal_admin_expenses_account_rows( array( $account ) );
		$display = $rows ? $rows[0]['name'] : '#' . $account;
		$chosen  = array(
			'id'         => $account,
			'name'       => $display,
			'sub'        => $rows ? $rows[0]['email'] : '',
			'avatar_url' => $rows ? $rows[0]['avatar_url'] : '',
			'url'        => $clear,
		);
	}
	return array(
		'key'       => 'ex-account',
		'label'     => $label,
		'display'   => $display,
		'active'    => $account > 0,
		'kind'      => 'search',
		'search'    => array(
			'source'      => 'expense-accounts',
			'url'         => mankai_portal_admin_expenses_filter_url( $fa, array( 'cp_ex_account' => '__ID__' ) ),
			'label'       => __( 'Find an account', 'mankai-crm' ),
			'placeholder' => __( 'Search accounts…', 'mankai-crm' ),
			'list_label'  => __( 'Accounts', 'mankai-crm' ),
			'chosen'      => $chosen,
		),
		'clear_url' => $clear,
	);
}

/**
 * Register the Account column's search (src/shell/column-filter-search.php): the accounts expenses were
 * filed under most recently, and a search over every account that has expenses. Finance only, like the page.
 *
 * @param array<string,array<string,mixed>> $sources Sources so far.
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_admin_expenses_register_search_source( $sources ) {
	$sources['expense-accounts'] = array(
		'capability'   => 'mankai_portal_user_can_manage_finance',
		'recent_label' => __( 'Recent accounts', 'mankai-crm' ),
		'recent'       => 'mankai_portal_admin_expenses_recent_accounts',
		'search'       => 'mankai_portal_admin_expenses_find_accounts',
	);
	return $sources;
}
add_filter( 'mankai_admin_portal_column_filter_search_sources', 'mankai_portal_admin_expenses_register_search_source' );

/**
 * Invoice accounts as rows of the client picker: the name the expense form gives the account, the client
 * it is for on the second line, and a round document mark where a person's picture would be. Only
 * accounts the list accepts (published sessions and invoices, mankai_portal_expense_validate_invoice_account()).
 *
 * @param int[] $ids Account post IDs.
 * @return array<int,array<string,mixed>> Picker rows, in the order of $ids.
 */
function mankai_portal_admin_expenses_account_rows( array $ids ) {
	$ids   = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	$types = function_exists( 'mankai_portal_expense_get_allowed_invoice_account_post_types' ) ? mankai_portal_expense_get_allowed_invoice_account_post_types() : array();
	if ( ! $ids || ! $types ) {
		return array();
	}
	$posts  = get_posts(
		array(
			'post_type'      => $types,
			'post_status'    => 'publish',
			'post__in'       => $ids,
			'orderby'        => 'post__in',
			'posts_per_page' => count( $ids ),
		)
	);
	$labels = mankai_portal_admin_expenses_account_choice_labels_from_posts( $posts );
	$rows   = array();
	foreach ( $posts as $post ) {
		$client = mankai_admin_portal_column_filter_person( (int) get_post_meta( (int) $post->ID, 'mankai_client_user_id', true ) );
		$rows[] = array(
			'id'         => (string) $post->ID,
			'name'       => (string) ( $labels[ (int) $post->ID ] ?? $post->post_title ),
			'email'      => $client ? $client['name'] : '',
			'avatar_url' => mankai_admin_portal_column_filter_mark_url( 'document' ),
			'palette'    => 0,
		);
	}
	return $rows;
}

/**
 * The accounts expenses were filed under most recently, newest first.
 *
 * @param int $limit Most rows.
 * @return array<int,array<string,mixed>> Picker rows.
 */
function mankai_portal_admin_expenses_recent_accounts( $limit ) {
	$ids      = array();
	$expenses = get_posts(
		array(
			'post_type'     => MANKAI_PORTAL_EXPENSE_CPT,
			'post_status'   => 'publish',
			'numberposts'   => 80,
			'fields'        => 'ids',
			'orderby'       => 'date',
			'order'         => 'DESC',
			'no_found_rows' => true,
		)
	);
	foreach ( (array) $expenses as $expense_id ) {
		$account = (int) get_post_meta( (int) $expense_id, MANKAI_PORTAL_EXPENSE_META_INVOICE_ACCOUNT_ID, true );
		if ( $account > 0 ) {
			$ids[ $account ] = true;
		}
	}
	return array_slice( mankai_portal_admin_expenses_account_rows( array_keys( $ids ) ), 0, (int) $limit );
}

/**
 * The accounts with expenses whose name or client holds every word that was typed.
 *
 * @param string $term  What was typed.
 * @param int    $limit Most rows.
 * @return array<int,array<string,mixed>> Picker rows.
 */
function mankai_portal_admin_expenses_find_accounts( $term, $limit ) {
	$words = array_values( array_filter( explode( ' ', strtolower( trim( (string) $term ) ) ) ) );
	$rows  = array();
	foreach ( mankai_portal_admin_expenses_account_rows( array_map( 'absint', mankai_portal_admin_expenses_used_meta_values( MANKAI_PORTAL_EXPENSE_META_INVOICE_ACCOUNT_ID ) ) ) as $row ) {
		$hay   = strtolower( $row['name'] . ' ' . $row['email'] );
		$every = true;
		foreach ( $words as $word ) {
			$every = $every && false !== strpos( $hay, $word );
		}
		if ( $words && $every ) {
			$rows[] = $row;
		}
	}
	return array_slice( $rows, 0, (int) $limit );
}

/**
 * The distinct values one meta key holds across published expenses.
 *
 * @param string $key Meta key.
 * @return string[]
 */
function mankai_portal_admin_expenses_used_meta_values( $key ) {
	global $wpdb;
	return (array) $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one small read per list view; the list itself is uncached too.
		$wpdb->prepare(
			"SELECT DISTINCT pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = %s AND p.post_status = 'publish' AND pm.meta_key = %s AND pm.meta_value <> ''",
			MANKAI_PORTAL_EXPENSE_CPT,
			(string) $key
		)
	);
}
