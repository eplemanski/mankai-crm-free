<?php
/**
 * Phone app: the Expenses page (route `expenses`), a list of expense records with a search, a period
 * filter, a total, pages and the quick "Add expense" sheet. Moved from renderers.php, which had outgrown
 * its size limit. Registered in mankai_mobile_get_renderer_registry() (renderers.php); markup:
 * partials/expenses/list.php and partials/expenses/sheet-add.php.
 *
 * Loaded from bootstrap.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The first and last day of a period the list can be narrowed to.
 *
 * @param string $key   'month', 'last_month' or 'year'; anything else is no limit.
 * @param string $today Today, Y-m-d.
 * @return array{0:string,1:string} First day and last day, Y-m-d; both '' for no limit.
 */
function mankai_mobile_expense_period_range( $key, $today ) {
	$first = substr( (string) $today, 0, 8 ) . '01';
	$noon  = $first . ' 12:00:00 UTC';
	if ( 'month' === $key ) {
		return array( $first, gmdate( 'Y-m-t', (int) strtotime( $noon ) ) );
	}
	if ( 'last_month' === $key ) {
		$prev = gmdate( 'Y-m-01', (int) strtotime( $noon . ' -1 month' ) );
		return array( $prev, gmdate( 'Y-m-t', (int) strtotime( $prev . ' 12:00:00 UTC' ) ) );
	}
	if ( 'year' === $key ) {
		return array( substr( (string) $today, 0, 4 ) . '-01-01', substr( (string) $today, 0, 4 ) . '-12-31' );
	}
	return array( '', '' );
}

/**
 * The period chips above the list: each is the list's own address with a date range on it (the search
 * and any other filter stay), and the one whose range is the list's now is active.
 *
 * @param string               $base         The list's address.
 * @param array<string,string> $filter_query The filters on the list now (cp_ex_*).
 * @param string               $from         The list's first day now, Y-m-d or ''.
 * @param string               $to           The list's last day now, Y-m-d or ''.
 * @param string               $today        Today, Y-m-d.
 * @return array<int,array{key:string,label:string,url:string,active:bool}>
 */
function mankai_mobile_expense_period_chips( $base, array $filter_query, $from, $to, $today ) {
	$labels = array(
		'all'        => __( 'All', 'mankai-crm' ),
		'month'      => __( 'This month', 'mankai-crm' ),
		'last_month' => __( 'Last month', 'mankai-crm' ),
		'year'       => __( 'This year', 'mankai-crm' ),
	);
	$chips  = array();
	foreach ( $labels as $key => $label ) {
		list( $start, $end ) = mankai_mobile_expense_period_range( $key, $today );
		$chips[]             = array(
			'key'    => $key,
			'label'  => $label,
			// False takes a filter off the address.
			'url'    => add_query_arg(
				array_merge(
					$filter_query,
					array(
						'cp_ex_page' => 1,
						'cp_ex_df'   => '' === $start ? false : $start,
						'cp_ex_dt'   => '' === $end ? false : $end,
					)
				),
				$base
			),
			'active' => $start === (string) $from && $end === (string) $to,
		);
	}
	return $chips;
}

/**
 * The category choices of the Add expense sheet: the suggested categories (a filter adds to them).
 *
 * @param array<string,string> $labels Category slug => label.
 * @return array<int,array{value:string,label:string}>
 */
function mankai_mobile_expense_category_options( array $labels ) {
	$slugs = array();
	foreach ( (array) apply_filters( 'mankai_portal_expense_suggested_categories', array_keys( $labels ) ) as $slug ) {
		$key = sanitize_key( (string) $slug );
		if ( '' !== $key ) {
			$slugs[] = $key;
		}
	}
	$slugs = array_unique( $slugs );
	sort( $slugs );
	$options = array();
	foreach ( $slugs as $slug ) {
		$options[] = array(
			'value' => $slug,
			'label' => mankai_portal_admin_expenses_category_label( $slug, $labels ),
		);
	}
	return $options;
}

/**
 * The currency an expense is shown in: its invoice account's.
 *
 * @param int $account_id Invoice account post ID, 0 for none.
 * @return string ISO code.
 */
function mankai_mobile_expense_currency( $account_id ) {
	$currency = $account_id && function_exists( 'mankai_portal_get_currency' ) ? mankai_portal_get_currency( $account_id ) : mankai_portal_get_default_currency();
	return function_exists( 'mankai_portal_admin_effective_display_currency' ) ? mankai_portal_admin_effective_display_currency( $currency ) : $currency;
}

/**
 * An amount as the list shows it: "$54.99".
 *
 * @param float  $amount   Amount.
 * @param string $currency ISO code.
 * @return string
 */
function mankai_mobile_expense_money_text( $amount, $currency ) {
	return function_exists( 'mankai_portal_format_money' ) ? wp_strip_all_tags( (string) mankai_portal_format_money( (float) $amount, $currency ) ) : (string) $amount;
}

/**
 * One expense's amount as a number.
 *
 * @param int $expense_id Expense post ID.
 * @return float
 */
function mankai_mobile_expense_amount( $expense_id ) {
	$amount = get_post_meta( $expense_id, MANKAI_PORTAL_EXPENSE_META_AMOUNT, true );
	return function_exists( 'mankai_portal_to_float' ) ? (float) mankai_portal_to_float( $amount ) : (float) $amount;
}

/**
 * This page of expenses as rows for the list: the day, what it was, where it was filed, the amount, and
 * whether a receipt is attached. An expense that still has the title the form gives it ("Expense -
 * account") says its category instead, so the account is not said twice.
 *
 * @param WP_Query             $query  The page's expenses.
 * @param array<string,string> $labels Category slug => label.
 * @return array<int,array<string,mixed>>
 */
function mankai_mobile_expense_rows( WP_Query $query, array $labels ) {
	$rows = array();
	while ( $query->have_posts() ) {
		$query->the_post();
		$id       = (int) get_the_ID();
		$account  = absint( get_post_meta( $id, MANKAI_PORTAL_EXPENSE_META_INVOICE_ACCOUNT_ID, true ) );
		$slug     = sanitize_key( (string) get_post_meta( $id, MANKAI_PORTAL_EXPENSE_META_CATEGORY, true ) );
		$category = '' === $slug ? '' : mankai_portal_admin_expenses_category_label( $slug, $labels );
		$filed_in = $account ? (string) get_the_title( $account ) : '';
		$name     = (string) get_the_title();
		// The stored title, not the one WordPress dresses up for a page (it turns " - " into a dash).
		$stored   = trim( (string) get_post_field( 'post_title', $id, 'raw' ) );
		$untitled = '' === $stored || mankai_portal_admin_expenses_build_title( $account ) === $stored;
		$receipts = mankai_portal_expense_sanitize_receipt_attachment_ids( get_post_meta( $id, MANKAI_PORTAL_EXPENSE_META_RECEIPT_IDS, true ) );
		$rows[]   = array(
			'date_ymd' => sanitize_text_field( (string) get_post_meta( $id, MANKAI_PORTAL_EXPENSE_META_EXPENSE_DATE, true ) ),
			'title'    => $untitled ? ( '' !== $category ? $category : __( 'Expense', 'mankai-crm' ) ) : $name,
			'meta'     => implode( ' · ', array_filter( $untitled ? array( $filed_in ) : array( $category, $filed_in ) ) ),
			'amount'   => mankai_mobile_expense_money_text( mankai_mobile_expense_amount( $id ), mankai_mobile_expense_currency( $account ) ),
			'receipts' => ! empty( $receipts ),
		);
	}
	wp_reset_postdata();
	return $rows;
}

/**
 * The sum of some expenses, when it can be one: it is only given when they are all in one currency (the
 * list shows each in its account's, and adding dollars to euros says nothing).
 *
 * @param array<int,array{amount:float,currency:string}> $items Each expense's amount and currency.
 * @return array{amount:float,currency:string} The sum and its currency; the currency is '' for none or several.
 */
function mankai_mobile_expense_sum( array $items ) {
	$sum        = 0.0;
	$currencies = array();
	foreach ( $items as $item ) {
		$sum                                     += (float) $item['amount'];
		$currencies[ (string) $item['currency'] ] = true;
	}
	return array(
		'amount'   => round( $sum, 2 ),
		'currency' => 1 === count( $currencies ) ? (string) key( $currencies ) : '',
	);
}

/**
 * The arguments of the query that finds every expense on the list, not just the page on screen: the page's
 * own search and filters with no paging at all. WordPress stores what it ran with (paged, an offset, a
 * nopaging that says false), and a stored "nopaging => false" next to "posts_per_page => -1" is what writes
 * LIMIT 0, -1, so every paging var is dropped and the query says "everything" in both ways.
 *
 * @param array<string,mixed> $page_vars The page's query vars (WP_Query::$query_vars).
 * @return array<string,mixed>
 */
function mankai_mobile_expense_totals_args( array $page_vars ) {
	unset( $page_vars['paged'], $page_vars['page'], $page_vars['offset'] );
	return array_merge(
		$page_vars,
		array(
			'fields'         => 'ids',
			'posts_per_page' => -1,
			'nopaging'       => true,
			'no_found_rows'  => true,
		)
	);
}

/**
 * How many expenses the list holds across all its pages, and what they add up to.
 *
 * @param WP_Query $page The list's query for the page on screen (every page has the same search and filters).
 * @return array{count:int,amount:float,currency:string}
 */
function mankai_mobile_expense_totals( WP_Query $page ) {
	$all   = new WP_Query( mankai_mobile_expense_totals_args( $page->query_vars ) );
	$items = array();
	$cache = array();
	// One query for every expense's meta, not one for each.
	update_meta_cache( 'post', $all->posts );
	foreach ( $all->posts as $id ) {
		$account = absint( get_post_meta( $id, MANKAI_PORTAL_EXPENSE_META_INVOICE_ACCOUNT_ID, true ) );
		if ( ! isset( $cache[ $account ] ) ) {
			$cache[ $account ] = mankai_mobile_expense_currency( $account );
		}
		$items[] = array(
			'amount'   => mankai_mobile_expense_amount( $id ),
			'currency' => $cache[ $account ],
		);
	}
	return array_merge( array( 'count' => (int) $page->found_posts ), mankai_mobile_expense_sum( $items ) );
}

/**
 * The Expenses page's data: this page of expense records, the search, period chips and pages, and what the
 * Add expense sheet needs.
 *
 * @param string $route_slug   Raw mkportal route.
 * @param array  $route_config Resolved route config.
 * @return array<string, mixed>
 */
function mankai_mobile_data_expenses( $route_slug, $route_config ) {
	unset( $route_slug, $route_config );

	if ( ! function_exists( 'mankai_portal_user_can_manage_finance' ) || ! mankai_portal_user_can_manage_finance() ) {
		return array( 'route_slug' => 'expenses' );
	}

	if ( ! defined( 'MANKAI_PORTAL_EXPENSE_CPT' ) || ! post_type_exists( MANKAI_PORTAL_EXPENSE_CPT )
		|| ! function_exists( 'mankai_portal_admin_expenses_query_invoice_accounts' )
		|| ! function_exists( 'mankai_portal_expenses_get_list_wp_query_from_get' ) ) {
		return array( 'route_slug' => 'expenses' );
	}

	$base = function_exists( 'mankai_portal_get_admin_expenses_page_url' )
		? mankai_portal_get_admin_expenses_page_url( array( 'cp_surface' => 'mobile' ) )
		: add_query_arg(
			array(
				'page'       => 'cp-ledger-portal-expenses',
				'cp_surface' => 'mobile',
			),
			admin_url( 'admin.php' )
		);

	$list     = mankai_portal_expenses_get_list_wp_query_from_get( mankai_mobile_expense_query_args() );
	$labels   = mankai_portal_admin_expenses_category_labels();
	$today    = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
	$chips    = mankai_mobile_expense_period_chips( $base, $list['filter_query'], $list['df'], $list['dt'], $today );
	$paged    = $list['paged'];
	$max      = max( 1, (int) $list['query']->max_num_pages );
	$page_url = static function ( $page ) use ( $list, $base ) {
		return add_query_arg( array_merge( $list['filter_query'], array( 'cp_ex_page' => $page ) ), $base );
	};

	return array(
		'view'             => 'list',
		'route_slug'       => 'expenses',
		'title'            => __( 'Expenses', 'mankai-crm' ),
		'route'            => 'expenses',
		'rows'             => mankai_mobile_expense_rows( $list['query'], $labels ),
		'expense_totals'   => mankai_mobile_expense_totals( $list['query'] ),
		'chips'            => $chips,
		'search_term'      => $list['search'],
		'filtered'         => $list['filters_query_active'] || '' !== $list['search'],
		'search_action'    => $base,
		'filter_preserve'  => $list['filter_query'],
		'clear_search_url' => add_query_arg( array_merge( $list['filter_query'], array( 'cp_ex_search' => false ) ), $base ),
		'pagination'       => array(
			'paged'     => $paged,
			'max_pages' => $max,
			'prev_url'  => $max > 1 && $paged > 1 ? $page_url( $paged - 1 ) : '',
			'next_url'  => $max > 1 && $paged < $max ? $page_url( $paged + 1 ) : '',
		),
		'err_code'         => mankai_request_get_key( 'cp_ex_err' ),
		'sheet'            => array(
			'expense_nonce'        => wp_create_nonce( 'mankai_portal_save_expense' ),
			'account_choices'      => $list['account_choices'],
			'expense_return_url'   => $base,
			'category_options'     => mankai_mobile_expense_category_options( $labels ),
			'default_expense_date' => $today,
		),
	);
}

/**
 * The Expenses page: the list, or the "best on a bigger screen" page.
 *
 * @param string $route_slug Raw mkportal route.
 * @param array  $data       Output of {@see mankai_mobile_data_expenses}.
 */
function mankai_mobile_render_expenses( $route_slug, $data ) {
	unset( $route_slug );

	if ( isset( $data['view'] ) && 'list' === $data['view'] ) {
		mankai_mobile_partial( 'expenses/list', $data );
		return;
	}

	$back = function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'expenses', array( 'cp_surface' => 'mobile' ) ) : '';
	mankai_mobile_partial(
		'shared/desktop-redirect',
		array(
			'back_url' => $back,
		)
	);
}
