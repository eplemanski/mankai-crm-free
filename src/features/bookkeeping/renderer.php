<?php
/**
 * Bookkeeping shared helpers + CSV export handlers.
 *
 * TECH-001: the retired /mkportal/bookkeeping page renderer
 * (cp_portal_admin_bookkeeping_page, ~2.3k lines) and its private helper
 * cluster were REMOVED — finance is served by Dashboard widgets, Payment
 * records, and Expense records pages. What remains here is only what other
 * features call:
 *  - Invoice entity helpers (mankai_portal_admin_bookkeeping_invoice_entity_label, etc.)
 *  - Asset/select helpers used by Assets & Files
 *  - CSV export admin-post handlers (mankai_bk_export_payments_csv, mankai_bk_export_expenses_csv)
 *    and their CSV cell escaping
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
REMOVED (TECH-001): this described a "Collect asset rows for the Assets &
 * Files admin surfaces" helper (params: int $project_limit, int
 * $single_project_id; returned array<int, array<string, mixed>>) that no
 * longer exists in this file. Left as a non-PHPDoc marker — not attached to
 * the function below — so it isn't mistaken for its documentation.
 */

/*
REMOVED (TECH-001): this described a "Project ID => title map for admin
 * selects (move / reassign), without loading assets" helper (param: int
 * $limit; returned array<int, string>) that no longer exists in this file.
 * Left as a non-PHPDoc marker — not attached to the function below — so it
 * isn't mistaken for its documentation.
 */

/**
 * Post types bookkeeping treats as invoice accounts: the action-entity types, else Sessions when that module is on.
 *
 * @return string[]
 */
function mankai_portal_admin_bookkeeping_invoice_post_types() {
	if ( function_exists( 'mankai_portal_action_entity_post_types' ) ) {
		$types = mankai_portal_action_entity_post_types();
		return array_values( array_unique( array_filter( array_map( 'sanitize_key', $types ) ) ) );
	}
	$types = array();
	if ( function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' ) && defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT ) {
		$types[] = MANKAI_PORTAL_SESSION_CPT;
	}
	return array_values( array_unique( array_filter( array_map( 'sanitize_key', $types ) ) ) );
}

/**
 * Status post meta key for a bookkeeping entity (session vs invoice).
 *
 * Always a real key: callers pass it straight to get_post_meta(), where an
 * empty key would return every meta row instead of one status.
 *
 * @param int $post_id Entity ID.
 * @return string
 */
function mankai_portal_admin_bookkeeping_status_meta_key_for_post( $post_id ) {
	$post_id = absint( $post_id );
	$pt      = $post_id ? get_post_type( $post_id ) : '';
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $pt ) {
		return 'mankai_session_status';
	}
	return 'mankai_invoice_status';
}

/**
 * Human label for invoice "type" column.
 *
 * @param int $post_id Entity ID.
 * @return string
 */
function mankai_portal_admin_bookkeeping_invoice_entity_label( $post_id ) {
	$pt = get_post_type( $post_id );
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $pt ) {
		return __( 'Session', 'mankai-crm' );
	}
	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $pt ) {
		$inv_type = sanitize_key( (string) get_post_meta( $post_id, 'mankai_invoice_type', true ) );
		if ( defined( 'MANKAI_PORTAL_INVOICE_TYPE_PRINT_ORDER' ) && MANKAI_PORTAL_INVOICE_TYPE_PRINT_ORDER === $inv_type ) {
			return __( 'Print order', 'mankai-crm' );
		}
		if ( defined( 'MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE' ) && MANKAI_PORTAL_INVOICE_TYPE_PROJECT_MILESTONE === $inv_type ) {
			// The constant name is D3-frozen but the type is shared: session
			// phase billing produces these too, so the label follows the source.
			$src = (int) get_post_meta( $post_id, 'mankai_invoice_source_project_id', true );
			return ( $src > 0 && defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === get_post_type( $src ) )
				? __( 'Session milestone', 'mankai-crm' )
				: __( 'Milestone', 'mankai-crm' );
		}
		$kind_key = defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_KIND_META_KEY' ) ? MANKAI_PORTAL_INVOICE_ACCOUNT_KIND_META_KEY : 'mankai_invoice_account_kind';
		$kind     = sanitize_key( (string) get_post_meta( $post_id, $kind_key, true ) );
		$appt     = defined( 'MANKAI_PORTAL_INVOICE_ACCOUNT_KIND_APPOINTMENT' ) ? MANKAI_PORTAL_INVOICE_ACCOUNT_KIND_APPOINTMENT : 'appointment';
		if ( $appt === $kind ) {
			return __( 'Appointment', 'mankai-crm' );
		}
		return __( 'General invoice', 'mankai-crm' );
	}
	// Catch-all: an old client-project row that still carries payments.
	return __( 'Record', 'mankai-crm' );
}

/**
 * Prefix CSV text that could be interpreted as a formula when opened in Excel/Sheets.
 *
 * @param mixed $value Cell value.
 * @return string
 */
function mankai_portal_admin_bookkeeping_csv_escape_cell( $value ) {
	$s = is_scalar( $value ) ? (string) $value : '';
	if ( preg_match( '/^[=+\-@\t\r]/u', $s ) ) {
		return "'" . $s;
	}
	return $s;
}

/**
 * Truncate long text for CSV cells (export size guard).
 *
 * @param mixed $value Raw value.
 * @param int   $max   Max characters.
 * @return string
 */
function mankai_portal_admin_bookkeeping_csv_truncate_text( $value, $max = 2000 ) {
	$s = is_scalar( $value ) ? (string) $value : '';
	if ( function_exists( 'mb_strlen' ) && mb_strlen( $s ) > $max ) {
		return mb_substr( $s, 0, $max );
	}
	if ( strlen( $s ) > $max ) {
		return substr( $s, 0, $max );
	}
	return $s;
}

/** Most rows one CSV export writes (memory / abuse guard). */
const MANKAI_PORTAL_BOOKKEEPING_EXPORT_MAX_ROWS = 25000;

/**
 * Start a CSV download: no-cache headers, a file name with the site's date and time, the UTF-8 mark and the
 * header row.
 *
 * @param string   $prefix  File name start, e.g. bookkeeping-payments.
 * @param string[] $headers Column names.
 * @return resource The php://output stream.
 */
function mankai_portal_admin_bookkeeping_csv_start( $prefix, array $headers ) {
	$filename = preg_replace( '/[^a-zA-Z0-9._-]/', '', $prefix . '-' . wp_date( 'Ymd-His' ) . '.csv' );
	nocache_headers();
	header( 'Content-Type: text/csv; charset=UTF-8' );
	header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
	$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- the download stream, not a file.
	fprintf( $out, chr( 0xEF ) . chr( 0xBB ) . chr( 0xBF ) );
	fputcsv( $out, $headers );
	return $out;
}

/**
 * End a CSV download and stop. SCALE-002: a capped export must never look complete, so when the row cap cut
 * it short its last row says so, and the log tells ops.
 *
 * @param resource $out       The php://output stream.
 * @param bool     $truncated Whether the row cap was reached.
 * @param int      $columns   How many columns a row has.
 * @param string   $what      What was exported, for the log line.
 * @return void
 */
function mankai_portal_admin_bookkeeping_csv_finish( $out, $truncated, $columns, $what ) {
	if ( $truncated ) {
		fputcsv( $out, array_pad( array( 'TRUNCATED_EXPORT', __( 'Row cap reached. Narrow the filters and export again to get the rest.', 'mankai-crm' ) ), (int) $columns, '' ) );
		mankai_log( sprintf( 'Mankai CRM: %s CSV export truncated at %d rows for user %d.', $what, MANKAI_PORTAL_BOOKKEEPING_EXPORT_MAX_ROWS, get_current_user_id() ) );
	}
	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the php://output stream, not a file.
	exit;
}

/**
 * The payments CSV's columns. Times are on the site's clock, its time zone in the header.
 *
 * @return string[]
 */
function mankai_portal_admin_bookkeeping_payment_csv_headers() {
	$tz = function_exists( 'mankai_portal_export_time_zone_label' ) ? mankai_portal_export_time_zone_label() : 'UTC';
	return array( 'record_id', 'status', 'amount', 'sales_tax', 'currency', 'method', 'paid_at (' . $tz . ')', 'recorded_at (' . $tz . ')', 'job_id', 'job_name', 'job_type', 'client' );
}

/**
 * One payment as a CSV row, from the Payment Records list's own row (its status, currency, method and client)
 * and the amount the list shows, so the file says what the list says.
 *
 * @param int $pid Payment post ID.
 * @return array<int,mixed>
 */
function mankai_portal_admin_bookkeeping_payment_csv_row( $pid ) {
	$row  = mankai_portal_admin_payment_records_row_data( $pid );
	$eid  = absint( get_post_meta( $pid, 'mankai_project_id', true ) );
	$paid = sanitize_text_field( (string) get_post_meta( $pid, 'mankai_paid_at', true ) );
	return array(
		$pid,
		mankai_portal_admin_bookkeeping_csv_escape_cell( $row['pst_raw'] ),
		mankai_portal_payment_get_net_applied_amount( $pid ),
		mankai_portal_round_money( (float) $row['sales_tax_amt'] ),
		mankai_portal_admin_bookkeeping_csv_escape_cell( $row['cur'] ),
		mankai_portal_admin_bookkeeping_csv_escape_cell( '-' !== $row['mth_disp'] ? $row['mth_disp'] : '' ),
		mankai_portal_admin_bookkeeping_csv_escape_cell( mankai_portal_export_site_time( $paid ) ),
		mankai_portal_admin_bookkeeping_csv_escape_cell( (string) get_post_time( 'Y-m-d H:i:s', false, $pid ) ),
		$eid,
		mankai_portal_admin_bookkeeping_csv_escape_cell( $eid ? html_entity_decode( get_the_title( $eid ), ENT_QUOTES, 'UTF-8' ) : '' ),
		mankai_portal_admin_bookkeeping_csv_escape_cell( $eid ? mankai_portal_admin_bookkeeping_invoice_entity_label( $eid ) : '' ),
		mankai_portal_admin_bookkeeping_csv_escape_cell( (int) $row['cid'] > 0 ? (string) $row['cname'] : __( 'Unassigned', 'mankai-crm' ) ),
	);
}

/**
 * Stream a CSV of exactly the payments the Payment Records list shows for the filters in the request (the list's
 * search, date range, client, invoice, status and method, which its Export CSV link carries), every page of them
 * (admin-post + nonce). It used to look only at payments on sessions, so a standalone invoice's payments were left
 * out and the file could come back with its header row alone.
 */
function mankai_portal_admin_bookkeeping_export_payments_csv_handler() {
	if ( ! mankai_portal_user_can_manage_finance() ) {
		wp_die( esc_html__( 'You are not allowed to export.', 'mankai-crm' ), esc_html__( 'Error', 'mankai-crm' ), array( 'response' => 403 ) );
	}
	check_admin_referer( 'mankai_bk_export_payments_csv' );
	if ( ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) || ! function_exists( 'mankai_portal_admin_payment_records_query' ) ) {
		wp_die( esc_html__( 'Payments are not available.', 'mankai-crm' ), esc_html__( 'Error', 'mankai-crm' ), array( 'response' => 400 ) );
	}

	// The list's own filters and query (payment-records/list-page-data.php), read page by page.
	$req      = mankai_portal_admin_payment_records_request_filters();
	$filters  = mankai_portal_admin_payment_records_meta_filters( $req['status_in'], $req['method_in'], $req['entity_in'], $req['client_id'] );
	$post__in = mankai_portal_admin_payment_records_search_ids( $req['search'], $filters['force_no_row'] );
	$headers  = mankai_portal_admin_bookkeeping_payment_csv_headers();
	$out      = mankai_portal_admin_bookkeeping_csv_start( 'bookkeeping-payments', $headers );

	$req['per_page'] = 500;
	$rows            = 0;
	for ( $req['paged'] = 1; ; ++$req['paged'] ) {
		$pay_q = mankai_portal_admin_payment_records_query( $req, $filters['meta_query'], $filters['force_no_row'], $post__in );
		foreach ( (array) $pay_q->posts as $post ) {
			if ( $rows >= MANKAI_PORTAL_BOOKKEEPING_EXPORT_MAX_ROWS ) {
				break 2;
			}
			fputcsv( $out, mankai_portal_admin_bookkeeping_payment_csv_row( (int) $post->ID ) );
			++$rows;
		}
		if ( count( (array) $pay_q->posts ) < $req['per_page'] ) {
			break;
		}
	}
	mankai_portal_admin_bookkeeping_csv_finish( $out, $rows >= MANKAI_PORTAL_BOOKKEEPING_EXPORT_MAX_ROWS, count( $headers ), 'payments' );
}

add_action( 'admin_post_mankai_bk_export_payments_csv', 'mankai_portal_admin_bookkeeping_export_payments_csv_handler' );

/**
 * One expense as a CSV row: what the Expense Records list shows (date, amount in its account's currency, the
 * account and its client, category, title) plus the notes.
 *
 * @param int $eid Expense post ID.
 * @return array<int,mixed>
 */
function mankai_portal_admin_bookkeeping_expense_csv_row( $eid ) {
	$acc  = absint( get_post_meta( $eid, MANKAI_PORTAL_EXPENSE_META_INVOICE_ACCOUNT_ID, true ) );
	$cur  = $acc && function_exists( 'mankai_portal_get_currency' ) ? mankai_portal_get_currency( $acc ) : mankai_portal_get_default_currency();
	$cur  = function_exists( 'mankai_portal_admin_effective_display_currency' ) ? mankai_portal_admin_effective_display_currency( $cur ) : $cur;
	$uid  = $acc ? absint( get_post_meta( $acc, 'mankai_client_user_id', true ) ) : 0;
	$user = $uid > 0 ? get_user_by( 'id', $uid ) : null;
	$rel  = defined( 'MANKAI_PORTAL_EXPENSE_META_RELATED_NOTE' ) ? mankai_portal_expense_sanitize_related_note_meta( get_post_meta( $eid, MANKAI_PORTAL_EXPENSE_META_RELATED_NOTE, true ) ) : '';
	return array(
		$eid,
		mankai_portal_admin_bookkeeping_csv_escape_cell( sanitize_text_field( (string) get_post_meta( $eid, MANKAI_PORTAL_EXPENSE_META_EXPENSE_DATE, true ) ) ),
		mankai_portal_to_float( get_post_meta( $eid, MANKAI_PORTAL_EXPENSE_META_AMOUNT, true ) ),
		mankai_portal_admin_bookkeeping_csv_escape_cell( $cur ),
		$acc,
		mankai_portal_admin_bookkeeping_csv_escape_cell( $acc ? html_entity_decode( get_the_title( $acc ), ENT_QUOTES, 'UTF-8' ) : '' ),
		mankai_portal_admin_bookkeeping_csv_escape_cell( $user ? (string) $user->display_name : ( $uid > 0 ? __( 'Unknown client', 'mankai-crm' ) : __( 'Unassigned', 'mankai-crm' ) ) ),
		mankai_portal_admin_bookkeeping_csv_escape_cell( sanitize_key( (string) get_post_meta( $eid, MANKAI_PORTAL_EXPENSE_META_CATEGORY, true ) ) ),
		mankai_portal_admin_bookkeeping_csv_escape_cell( mankai_portal_admin_bookkeeping_csv_truncate_text( html_entity_decode( get_the_title( $eid ), ENT_QUOTES, 'UTF-8' ), 500 ) ),
		mankai_portal_admin_bookkeeping_csv_escape_cell( mankai_portal_admin_bookkeeping_csv_truncate_text( $rel, 500 ) ),
		mankai_portal_admin_bookkeeping_csv_escape_cell( mankai_portal_admin_bookkeeping_csv_truncate_text( sanitize_textarea_field( (string) get_post_meta( $eid, MANKAI_PORTAL_EXPENSE_META_NOTES, true ) ), 2000 ) ),
	);
}

/**
 * Stream a CSV of exactly the expenses the Expense Records list shows for the filters in the request (search,
 * dates, category, client, account: the cp_ex_* query args its Export CSV link carries), every page of them
 * (admin-post + nonce, short per-user cooldown). It used to look only at expenses on sessions and the overhead
 * account, so an expense tied to a client's invoice was left out.
 */
function mankai_portal_admin_bookkeeping_export_expenses_csv_handler() {
	if ( ! mankai_portal_user_can_manage_finance() ) {
		wp_die( esc_html__( 'You are not allowed to export.', 'mankai-crm' ), esc_html__( 'Error', 'mankai-crm' ), array( 'response' => 403 ) );
	}
	check_admin_referer( 'mankai_bk_export_expenses_csv' );

	$throttle_key = 'mankai_bk_exp_csv_' . get_current_user_id();
	if ( get_transient( $throttle_key ) ) {
		wp_die( esc_html__( 'Please wait a few seconds before exporting again.', 'mankai-crm' ), esc_html__( 'Too many requests', 'mankai-crm' ), array( 'response' => 429 ) );
	}
	set_transient( $throttle_key, 1, 30 );

	if ( ! defined( 'MANKAI_PORTAL_EXPENSE_CPT' ) || ! post_type_exists( MANKAI_PORTAL_EXPENSE_CPT ) || ! function_exists( 'mankai_portal_expenses_get_list_wp_query_from_get' ) ) {
		wp_die( esc_html__( 'Expenses are not available.', 'mankai-crm' ), esc_html__( 'Error', 'mankai-crm' ), array( 'response' => 400 ) );
	}

	// The list's own filters and query (expenses/renderer.php), read page by page.
	$get     = wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each filter is sanitized by mankai_portal_expenses_get_list_wp_query_from_get().
	$headers = array( 'expense_id', 'expense_date', 'amount', 'currency', 'invoice_account_id', 'job_name', 'client', 'category', 'title', 'related_note', 'notes' );
	$out     = mankai_portal_admin_bookkeeping_csv_start( 'bookkeeping-expenses', $headers );
	$rows    = 0;
	for ( $get['cp_ex_page'] = 1; ; ++$get['cp_ex_page'] ) {
		$ex_q = mankai_portal_expenses_get_list_wp_query_from_get( $get, 500 )['query'];
		foreach ( (array) $ex_q->posts as $post ) {
			if ( $rows >= MANKAI_PORTAL_BOOKKEEPING_EXPORT_MAX_ROWS ) {
				break 2;
			}
			fputcsv( $out, mankai_portal_admin_bookkeeping_expense_csv_row( (int) $post->ID ) );
			++$rows;
		}
		if ( count( (array) $ex_q->posts ) < 500 ) {
			break;
		}
	}
	mankai_portal_admin_bookkeeping_csv_finish( $out, $rows >= MANKAI_PORTAL_BOOKKEEPING_EXPORT_MAX_ROWS, count( $headers ), 'expenses' );
}

add_action( 'admin_post_mankai_bk_export_expenses_csv', 'mankai_portal_admin_bookkeeping_export_expenses_csv_handler' );
