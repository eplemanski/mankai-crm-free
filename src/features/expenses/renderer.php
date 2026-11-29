<?php
/**
 * Staff admin: expense CRUD (Bookkeeping hub). wp-admin + mkportal.
 *
 * IDOR note: same scope as other finance screens - users with mankai_portal_user_can_manage_finance()
 * see all invoice accounts; per-client scoping is filter-only (not enforced by role).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
require_once __DIR__ . '/delete-undo.php'; // Delete expense and its Undo (the Undo request needs the kind on every admin request).

require_once __DIR__ . '/list-filters.php';
require_once __DIR__ . '/form-sections.php';
require_once __DIR__ . '/save-request.php';

add_action( 'admin_post_mankai_portal_save_expense', 'mankai_portal_handle_save_expense' );
add_action( 'admin_post_mankai_portal_delete_expense', 'mankai_portal_handle_delete_expense' );
add_action( 'wp_ajax_mankai_portal_expense_upload_receipt', 'mankai_portal_ajax_expense_upload_receipt' );

/*
 * Removed (audit B4-07): wp_ajax_cp_portal_bookkeeping_expense_form_html and its handler
 * cp_portal_ajax_bookkeeping_expense_form_html(), the removed Bookkeeping page's
 * slide-over loader. The action name appeared only in its own add_action, its gate nonce
 * 'cp_portal_bookkeeping_panel' was never minted, and no .js file or rendered script
 * posted it. The expense form itself stays live through the entity panel and the
 * quick-create modal.
 */
add_action( 'wp_ajax_mankai_portal_quick_save_expense', 'mankai_portal_ajax_quick_save_expense' );

/**
 * AJAX: save a new expense from the global quick-create modal (JSON, stay + toast).
 *
 * Mirrors {@see mankai_portal_handle_save_expense()} validation/persistence but returns
 * JSON instead of redirecting, so the shell-global modal can stay on the page.
 */
function mankai_portal_ajax_quick_save_expense() {
	if ( ! function_exists( 'mankai_portal_user_can_manage_finance' ) || ! mankai_portal_user_can_manage_finance() ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to save expenses.', 'mankai-crm' ) ), 403 );
	}
	if ( ! check_ajax_referer( 'mankai_portal_quick_expense', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed. Please reload and try again.', 'mankai-crm' ) ), 400 );
	}
	if ( ! defined( 'MANKAI_PORTAL_EXPENSE_CPT' ) || ! post_type_exists( MANKAI_PORTAL_EXPENSE_CPT ) ) {
		wp_send_json_error( array( 'message' => __( 'Expenses are not available.', 'mankai-crm' ) ), 400 );
	}

	$account_id = isset( $_POST['cp_expense_invoice_account_id'] ) ? absint( $_POST['cp_expense_invoice_account_id'] ) : 0;
	if ( ! $account_id || ! function_exists( 'mankai_portal_expense_validate_invoice_account' ) || ! mankai_portal_expense_validate_invoice_account( $account_id ) ) {
		// No (valid) account chosen → file it under General/Overhead instead of blocking.
		$account_id = function_exists( 'mankai_portal_expense_get_general_account_id' ) ? mankai_portal_expense_get_general_account_id() : 0;
	}
	if ( ! $account_id || ! function_exists( 'mankai_portal_expense_validate_invoice_account' ) || ! mankai_portal_expense_validate_invoice_account( $account_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Please choose a valid account.', 'mankai-crm' ) ), 400 );
	}

	$amount_raw = isset( $_POST['cp_expense_amount'] ) ? mankai_portal_to_float( sanitize_text_field( wp_unslash( $_POST['cp_expense_amount'] ) ) ) : '';
	$amount     = function_exists( 'mankai_portal_expense_sanitize_amount_meta' ) ? mankai_portal_expense_sanitize_amount_meta( $amount_raw ) : (string) (float) $amount_raw;
	if ( '' === $amount || (float) $amount <= 0 ) {
		wp_send_json_error( array( 'message' => __( 'Please enter an amount greater than zero.', 'mankai-crm' ) ), 400 );
	}

	$date_raw = isset( $_POST['cp_expense_date'] ) ? sanitize_text_field( wp_unslash( $_POST['cp_expense_date'] ) ) : '';
	$date     = function_exists( 'mankai_portal_expense_sanitize_expense_date_meta' ) ? mankai_portal_expense_sanitize_expense_date_meta( $date_raw ) : '';
	if ( '' === $date ) {
		$date = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
	}

	$category = isset( $_POST['cp_expense_category'] ) ? sanitize_key( wp_unslash( $_POST['cp_expense_category'] ) ) : '';
	$notes    = isset( $_POST['cp_expense_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['cp_expense_notes'] ) ) : '';

	$title_in = isset( $_POST['cp_expense_title'] ) ? sanitize_text_field( wp_unslash( $_POST['cp_expense_title'] ) ) : '';
	$title_in = trim( $title_in );
	if ( function_exists( 'mb_strlen' ) && mb_strlen( $title_in ) > 120 ) {
		$title_in = mb_substr( $title_in, 0, 120 );
	} elseif ( strlen( $title_in ) > 120 ) {
		$title_in = substr( $title_in, 0, 120 );
	}
	$title = '' !== $title_in ? $title_in : mankai_portal_admin_expenses_build_title( $account_id );

	$post_id = wp_insert_post(
		array(
			'post_type'   => MANKAI_PORTAL_EXPENSE_CPT,
			'post_status' => 'publish',
			'post_title'  => $title,
		),
		true
	);
	if ( is_wp_error( $post_id ) || ! $post_id ) {
		wp_send_json_error( array( 'message' => __( 'Could not save the expense.', 'mankai-crm' ) ), 500 );
	}

	update_post_meta( $post_id, MANKAI_PORTAL_EXPENSE_META_INVOICE_ACCOUNT_ID, $account_id );
	update_post_meta( $post_id, MANKAI_PORTAL_EXPENSE_META_AMOUNT, $amount );
	update_post_meta( $post_id, MANKAI_PORTAL_EXPENSE_META_EXPENSE_DATE, $date );
	update_post_meta( $post_id, MANKAI_PORTAL_EXPENSE_META_CATEGORY, $category );
	update_post_meta( $post_id, MANKAI_PORTAL_EXPENSE_META_NOTES, $notes );
	update_post_meta( $post_id, MANKAI_PORTAL_EXPENSE_META_RECEIPT_IDS, wp_slash( wp_json_encode( array() ) ) );

	wp_send_json_success(
		array(
			'id'      => (int) $post_id,
			'message' => __( 'Expense added.', 'mankai-crm' ),
		)
	);
}

/**
 * AJAX: upload a single receipt (image or PDF) to the Media Library for expense forms.
 */
function mankai_portal_ajax_expense_upload_receipt() {
	if ( ! function_exists( 'mankai_portal_user_can_manage_finance' ) || ! mankai_portal_user_can_manage_finance() ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to upload files.', 'mankai-crm' ) ), 403 );
	}
	check_ajax_referer( 'mankai_portal_expense_receipt_upload', 'nonce' );

	if ( empty( $_FILES['file'] ) || ! is_array( $_FILES['file'] ) ) {
		wp_send_json_error( array( 'message' => __( 'No file uploaded.', 'mankai-crm' ) ), 400 );
	}
	if ( ! empty( $_FILES['file']['error'] ) && UPLOAD_ERR_OK !== (int) $_FILES['file']['error'] ) {
		wp_send_json_error( array( 'message' => __( 'Upload failed.', 'mankai-crm' ) ), 400 );
	}

	$allowed_mimes = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'gif'          => 'image/gif',
		'png'          => 'image/png',
		'webp'         => 'image/webp',
		'pdf'          => 'application/pdf',
	);

	if ( ! function_exists( 'wp_handle_upload' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}

	$uploaded = wp_handle_upload(
		mankai_request_file( 'file' ),
		array(
			'test_form' => false,
			'mimes'     => $allowed_mimes,
		)
	);

	if ( isset( $uploaded['error'] ) || empty( $uploaded['file'] ) ) {
		$err = isset( $uploaded['error'] ) ? (string) $uploaded['error'] : __( 'Upload failed.', 'mankai-crm' );
		wp_send_json_error( array( 'message' => $err ), 400 );
	}

	$wp_filetype = wp_check_filetype( basename( $uploaded['file'] ), $allowed_mimes );
	if ( empty( $wp_filetype['type'] ) || ! in_array( $wp_filetype['type'], array_values( $allowed_mimes ), true ) ) {
		wp_delete_file( $uploaded['file'] );
		wp_send_json_error( array( 'message' => __( 'That file type is not allowed.', 'mankai-crm' ) ), 400 );
	}

	$attachment = array(
		'post_mime_type' => $wp_filetype['type'],
		'post_title'     => sanitize_file_name( pathinfo( $uploaded['file'], PATHINFO_FILENAME ) ),
		'post_content'   => '',
		'post_status'    => 'inherit',
	);

	$attach_id = wp_insert_attachment( $attachment, $uploaded['file'] );
	if ( is_wp_error( $attach_id ) || ! $attach_id ) {
		wp_delete_file( $uploaded['file'] );
		wp_send_json_error( array( 'message' => __( 'Could not save attachment.', 'mankai-crm' ) ), 500 );
	}

	if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}
	$meta = wp_generate_attachment_metadata( $attach_id, $uploaded['file'] );
	if ( ! empty( $meta ) ) {
		wp_update_attachment_metadata( $attach_id, $meta );
	}

	if ( function_exists( 'mankai_private_media_mark_confidential' ) ) {
		mankai_private_media_mark_confidential( $attach_id, 0, 'expense_receipt' );
	}

	$url = function_exists( 'mankai_private_media_delivery_url' )
		? mankai_private_media_delivery_url( $attach_id )
		: wp_get_attachment_url( $attach_id );
	if ( ! $url ) {
		wp_send_json_error( array( 'message' => __( 'Could not read attachment URL.', 'mankai-crm' ) ), 500 );
	}

	wp_send_json_success(
		array(
			'id'       => (int) $attach_id,
			'url'      => $url,
			'filename' => wp_basename( $uploaded['file'] ),
		)
	);
}

/**
 * Invoice accounts (sessions and invoices) an expense can be filed under, General/Overhead first.
 *
 * @param int   $client_id Same semantics as payment records (-1 all, 0 unassigned, >0 user).
 * @param array $extra_query Optional WP_Query args merged in.
 * @return WP_Post[]|int[] Posts or IDs depending on fields.
 */
function mankai_portal_admin_expenses_query_invoice_accounts( $client_id = -1, $extra_query = array() ) {
	$types = function_exists( 'mankai_portal_admin_finance_pr_invoice_entity_types' )
		? mankai_portal_admin_finance_pr_invoice_entity_types()
		: array();
	if ( empty( $types ) ) {
		return array();
	}
	$post_type = count( $types ) === 1 ? $types[0] : $types;
	$args      = array_merge(
		array(
			'post_type'              => $post_type,
			'post_status'            => 'publish',
			'posts_per_page'         => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- every account an expense can be filed under, for the picker.
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'suppress_filters'       => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- WP_Query runs posts_* filters and get_posts() does not; another plugin must not narrow what these money figures add up.
			'update_post_meta_cache' => false,
			'update_term_meta_cache' => false,
		),
		$extra_query
	);

	$client_id = (int) $client_id;
	if ( $client_id >= 0 && function_exists( 'mankai_portal_admin_finance_pr_entity_ids_for_client' ) ) {
		$eids = mankai_portal_admin_finance_pr_entity_ids_for_client( $client_id );
		if ( is_array( $eids ) && empty( $eids ) ) {
			$args['post__in'] = array( 0 );
		} elseif ( is_array( $eids ) ) {
			$args['post__in'] = $eids;
		}
	}

	$q     = new WP_Query( $args );
	$posts = (array) $q->posts;

	// Surface the General/Overhead bucket first on full-post lists (skip raw-ID sum queries,
	// whose callers add the overhead account themselves).
	$wants_ids = isset( $args['fields'] ) && 'ids' === $args['fields'];
	if ( ! $wants_ids && function_exists( 'mankai_portal_expense_get_general_account_id' ) ) {
		$oh_id = mankai_portal_expense_get_general_account_id();
		if ( $oh_id ) {
			$oh_post = null;
			foreach ( $posts as $k => $p ) {
				if ( $p instanceof WP_Post && (int) $p->ID === (int) $oh_id ) {
					$oh_post = $p;
					unset( $posts[ $k ] );
					break;
				}
			}
			if ( ! $oh_post instanceof WP_Post ) {
				$maybe = get_post( $oh_id );
				if ( $maybe instanceof WP_Post && 'publish' === $maybe->post_status ) {
					$oh_post = $maybe;
				}
			}
			if ( $oh_post instanceof WP_Post ) {
				array_unshift( $posts, $oh_post );
			}
			$posts = array_values( $posts );
		}
	}

	return $posts;
}

/**
 * Invoice account ID => label for expense dropdowns (title + milestone caption when applicable).
 * Primes postmeta for mankai_crm_invoice in one batch.
 *
 * @param WP_Post[] $account_posts Posts from {@see mankai_portal_admin_expenses_query_invoice_accounts()}.
 * @return array<int,string>
 */
function mankai_portal_admin_expenses_account_choice_labels_from_posts( $account_posts ) {
	$account_posts = is_array( $account_posts ) ? $account_posts : array();
	if ( function_exists( 'mankai_portal_finance_prime_invoice_milestone_meta_cache' ) ) {
		mankai_portal_finance_prime_invoice_milestone_meta_cache( $account_posts );
	}
	$out = array();
	foreach ( $account_posts as $ap ) {
		if ( ! $ap instanceof WP_Post ) {
			continue;
		}
		$aid = (int) $ap->ID;
		if ( function_exists( 'mankai_portal_expense_is_overhead_account_id' ) && mankai_portal_expense_is_overhead_account_id( $aid ) ) {
			$out[ $aid ] = mankai_portal_expense_general_account_label();
			continue;
		}
		$t = function_exists( 'mankai_portal_finance_post_title_raw' )
			? mankai_portal_finance_post_title_raw( $aid )
			: get_post_field( 'post_title', $aid, 'raw' );
		if ( ! is_string( $t ) || '' === $t ) {
			$t = (string) $aid;
		}
		if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $ap->post_type && function_exists( 'mankai_portal_finance_invoice_milestone_label_suffix' ) ) {
			$t .= mankai_portal_finance_invoice_milestone_label_suffix( $aid );
		}
		$out[ $aid ] = $t;
	}
	return $out;
}

/**
 * A new expense's title from its invoice account: "Expense - <account>".
 *
 * @param int $account_id Invoice account post ID.
 * @return string
 */
function mankai_portal_admin_expenses_build_title( $account_id ) {
	$account_id = absint( $account_id );
	$label      = $account_id ? get_the_title( $account_id ) : __( 'Unknown account', 'mankai-crm' );
	$label      = $label ? $label : __( 'Invoice account', 'mankai-crm' );
	if ( function_exists( 'mb_substr' ) ) {
		$label = mb_substr( $label, 0, 80 );
	} else {
		$label = substr( $label, 0, 80 );
	}
	/* translators: %s: invoice account title */
	return sprintf( __( 'Expense - %s', 'mankai-crm' ), $label );
}

/**
 * Save or create expense (admin-post). The checks and writes are mankai_portal_expense_store_request()
 * (save-request.php); this handler checks the permission and the nonce and sends the browser on.
 */
function mankai_portal_handle_save_expense() {
	if ( ! function_exists( 'mankai_portal_user_can_manage_finance' ) || ! mankai_portal_user_can_manage_finance() ) {
		wp_die( esc_html__( 'You are not allowed to save expenses.', 'mankai-crm' ), esc_html__( 'Error', 'mankai-crm' ), array( 'response' => 403 ) );
	}
	check_admin_referer( 'mankai_portal_save_expense', 'cp_portal_expense_nonce' );

	if ( ! defined( 'MANKAI_PORTAL_EXPENSE_CPT' ) || ! post_type_exists( MANKAI_PORTAL_EXPENSE_CPT ) ) {
		wp_die( esc_html__( 'Expenses are not available.', 'mankai-crm' ), esc_html__( 'Error', 'mankai-crm' ), array( 'response' => 400 ) );
	}

	$redirect_base = function_exists( 'mankai_portal_get_admin_expenses_page_url' )
		? mankai_portal_get_admin_expenses_page_url()
		: admin_url( 'admin.php?page=mankai-crm-menu-expenses' );
	$ctx_key       = isset( $_POST['cp_expense_context'] ) ? sanitize_key( wp_unslash( $_POST['cp_expense_context'] ) ) : '';
	if ( 'bookkeeping' === $ctx_key && function_exists( 'mankai_portal_get_admin_bookkeeping_page_url' ) ) {
		$redirect_base = mankai_portal_get_admin_bookkeeping_page_url();
	} elseif ( 'entity_panel' === $ctx_key && ! empty( $_POST['cp_expense_return_url'] ) ) {
		$ret_in = esc_url_raw( wp_unslash( (string) $_POST['cp_expense_return_url'] ) );
		$ret_ok = $ret_in ? wp_validate_redirect( $ret_in, false ) : false;
		if ( $ret_ok ) {
			$redirect_base = $ret_ok;
		}
	}

	$saved = mankai_portal_expense_store_request( mankai_portal_expense_request_fields() );
	if ( 'invalid_id' === $saved['code'] ) {
		wp_die( esc_html__( 'Invalid expense.', 'mankai-crm' ), esc_html__( 'Error', 'mankai-crm' ), array( 'response' => 400 ) );
	}
	if ( 'forbidden' === $saved['code'] ) {
		wp_die( esc_html__( 'You cannot edit this expense.', 'mankai-crm' ), esc_html__( 'Error', 'mankai-crm' ), array( 'response' => 403 ) );
	}
	wp_safe_redirect( add_query_arg( $saved['ok'] ? 'cp_ex_saved' : 'cp_ex_err', $saved['ok'] ? '1' : $saved['code'], $redirect_base ) );
	exit;
}

/**
 * Trash an expense and offer Undo (expenses/delete-undo.php, save-request.php).
 */
function mankai_portal_handle_delete_expense() {
	if ( ! function_exists( 'mankai_portal_user_can_manage_finance' ) || ! mankai_portal_user_can_manage_finance() ) {
		wp_die( esc_html__( 'You are not allowed to delete expenses.', 'mankai-crm' ), esc_html__( 'Error', 'mankai-crm' ), array( 'response' => 403 ) );
	}
	$pid = isset( $_POST['cp_expense_delete_id'] ) ? absint( $_POST['cp_expense_delete_id'] ) : 0;
	check_admin_referer( 'mankai_portal_delete_expense_' . $pid, 'cp_portal_expense_delete_nonce' );

	$redirect_base = function_exists( 'mankai_portal_get_admin_expenses_page_url' )
		? mankai_portal_get_admin_expenses_page_url()
		: admin_url( 'admin.php?page=mankai-crm-menu-expenses' );

	$done = mankai_portal_expense_delete_request( $pid );
	if ( 'forbidden' === $done['code'] ) {
		wp_die( esc_html__( 'You cannot delete this expense.', 'mankai-crm' ), esc_html__( 'Error', 'mankai-crm' ), array( 'response' => 403 ) );
	}
	wp_safe_redirect( add_query_arg( $done['ok'] ? $done['args'] : array( 'cp_ex_err' => 'delete' ), $redirect_base ) );
	exit;
}

/**
 * Shared expense list WP_Query + filter context for desktop and mobile render layers (R1).
 * Does not echo. Caller must wp_reset_postdata() after looping the query if needed.
 *
 * @param array $get      Request args (typically wp_unslash( $_GET ) ).
 * @param int   $per_page Expenses per page: 30 on the list, more for its CSV export (bookkeeping/renderer.php).
 * @return array<string, mixed>
 */
function mankai_portal_expenses_get_list_wp_query_from_get( array $get, $per_page = 30 ) {
	$paged = isset( $get['cp_ex_page'] ) ? max( 1, absint( $get['cp_ex_page'] ) ) : 1;

	$df = isset( $get['cp_ex_df'] ) && function_exists( 'mankai_portal_admin_finance_pr_sanitize_ymd' )
		? mankai_portal_admin_finance_pr_sanitize_ymd( (string) wp_unslash( $get['cp_ex_df'] ) )
		: '';
	$dt = isset( $get['cp_ex_dt'] ) && function_exists( 'mankai_portal_admin_finance_pr_sanitize_ymd' )
		? mankai_portal_admin_finance_pr_sanitize_ymd( (string) wp_unslash( $get['cp_ex_dt'] ) )
		: '';

	if ( $df && $dt && strcmp( $df, $dt ) > 0 ) {
		$t  = $df;
		$df = $dt;
		$dt = $t;
	}

	$cat_in = isset( $get['cp_ex_cat'] ) ? sanitize_key( (string) wp_unslash( $get['cp_ex_cat'] ) ) : '';

	$client_raw = isset( $get['cp_ex_client'] ) ? (string) wp_unslash( $get['cp_ex_client'] ) : '';
	$client_id  = is_numeric( $client_raw ) ? (int) $client_raw : -1;

	$account_in = isset( $get['cp_ex_account'] ) ? absint( $get['cp_ex_account'] ) : 0;

	$search = isset( $get['cp_ex_search'] ) ? sanitize_text_field( (string) wp_unslash( $get['cp_ex_search'] ) ) : '';
	if ( function_exists( 'mb_substr' ) ) {
		$search = mb_substr( $search, 0, 120 );
	} else {
		$search = substr( $search, 0, 120 );
	}

	$account_posts   = mankai_portal_admin_expenses_query_invoice_accounts( $client_id, array( 'fields' => 'all' ) );
	$account_choices = mankai_portal_admin_expenses_account_choice_labels_from_posts( $account_posts );

	$meta_query = array( 'relation' => 'AND' );
	if ( $df && $dt ) {
		$meta_query[] = array(
			'key'     => MANKAI_PORTAL_EXPENSE_META_EXPENSE_DATE,
			'value'   => array( $df, $dt ),
			'compare' => 'BETWEEN',
			'type'    => 'DATE',
		);
	} elseif ( $df ) {
		$meta_query[] = array(
			'key'     => MANKAI_PORTAL_EXPENSE_META_EXPENSE_DATE,
			'value'   => $df,
			'compare' => '>=',
			'type'    => 'DATE',
		);
	} elseif ( $dt ) {
		$meta_query[] = array(
			'key'     => MANKAI_PORTAL_EXPENSE_META_EXPENSE_DATE,
			'value'   => $dt,
			'compare' => '<=',
			'type'    => 'DATE',
		);
	}
	if ( '' !== $cat_in ) {
		$meta_query[] = array(
			'key'     => MANKAI_PORTAL_EXPENSE_META_CATEGORY,
			'value'   => $cat_in,
			'compare' => '=',
		);
	}

	$force_none = false;
	if ( $account_in > 0 ) {
		if ( function_exists( 'mankai_portal_expense_validate_invoice_account' ) && mankai_portal_expense_validate_invoice_account( $account_in ) ) {
			$meta_query[] = array(
				'key'     => MANKAI_PORTAL_EXPENSE_META_INVOICE_ACCOUNT_ID,
				'value'   => (string) $account_in,
				'compare' => '=',
			);
		} else {
			$force_none = true;
		}
	} elseif ( $client_id >= 0 && function_exists( 'mankai_portal_admin_finance_pr_entity_ids_for_client' ) ) {
		$eids = mankai_portal_admin_finance_pr_entity_ids_for_client( $client_id );
		if ( is_array( $eids ) && empty( $eids ) ) {
			$force_none = true;
		} elseif ( is_array( $eids ) && ! empty( $eids ) ) {
			$meta_query[] = array(
				'key'     => MANKAI_PORTAL_EXPENSE_META_INVOICE_ACCOUNT_ID,
				'value'   => array_map( 'strval', $eids ),
				'compare' => 'IN',
			);
		}
	}

	$query_args = array(
		'post_type'              => MANKAI_PORTAL_EXPENSE_CPT,
		'post_status'            => 'publish',
		'posts_per_page'         => $per_page,
		'paged'                  => $paged,
		'suppress_filters'       => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- WP_Query runs posts_* filters and get_posts() does not; another plugin must not narrow what these money figures add up.
		'update_post_meta_cache' => true,
		'update_term_meta_cache' => false,
	);

	$mq_count = 0;
	foreach ( $meta_query as $k => $v ) {
		if ( 'relation' === $k ) {
			continue;
		}
		++$mq_count;
	}
	if ( $mq_count > 0 ) {
		$query_args['meta_query'] = $meta_query;
	}

	if ( $force_none ) {
		$query_args['post__in'] = array( 0 );
	} elseif ( '' !== $search ) {
		$query_args['s'] = $search;
	}

	$ex_q = new WP_Query( mankai_portal_expenses_list_order_args( $query_args ) ); // Newest expense date first, not newest record.

	$filter_query = array();
	if ( '' !== $search ) {
		$filter_query['cp_ex_search'] = $search;
	}
	if ( $df ) {
		$filter_query['cp_ex_df'] = $df;
	}
	if ( $dt ) {
		$filter_query['cp_ex_dt'] = $dt;
	}
	if ( '' !== $cat_in ) {
		$filter_query['cp_ex_cat'] = $cat_in;
	}
	if ( $client_id >= 0 ) {
		$filter_query['cp_ex_client'] = (string) $client_id;
	}
	if ( $account_in > 0 ) {
		$filter_query['cp_ex_account'] = (string) $account_in;
	}

	$filters_query_active = $df || $dt || ( '' !== $cat_in ) || ( -1 !== $client_id ) || ( $account_in > 0 );

	return array(
		'paged'                => $paged,
		'per_page'             => $per_page,
		'df'                   => $df,
		'dt'                   => $dt,
		'cat_in'               => $cat_in,
		'client_id'            => $client_id,
		'account_in'           => $account_in,
		'search'               => $search,
		'account_posts'        => $account_posts,
		'account_choices'      => $account_choices,
		'query'                => $ex_q,
		'filter_query'         => $filter_query,
		'filters_query_active' => $filters_query_active,
	);
}

/**
 * The hidden fields a per-control GET form carries so the other filters stay, in the order the form prints them
 * (the browser screen's search form carries the same): back to the first page, and every filter in force.
 *
 * @param array    $fa      Filter args.
 * @param string[] $exclude Query keys to omit.
 * @return array<string,string> Name => value.
 */
function mankai_portal_admin_expenses_filter_carry_pairs( array $fa, array $exclude = array() ) {
	$search_use_portal = ! empty( $fa['search_use_portal'] );
	$client_id         = isset( $fa['client_id'] ) ? (int) $fa['client_id'] : -1;
	$account_in        = isset( $fa['account_in'] ) ? (int) $fa['account_in'] : 0;

	$pairs = array();
	if ( ! $search_use_portal ) {
		$pairs['page'] = 'mankai-crm-menu-expenses';
	}
	$pairs['cp_ex_page'] = '1';

	$map = array(
		'cp_ex_search'  => (string) ( $fa['search'] ?? '' ),
		'cp_ex_df'      => (string) ( $fa['df'] ?? '' ),
		'cp_ex_dt'      => (string) ( $fa['dt'] ?? '' ),
		'cp_ex_cat'     => (string) ( $fa['cat_in'] ?? '' ),
		'cp_ex_client'  => ( -1 !== $client_id ) ? (string) $client_id : '',
		'cp_ex_account' => ( $account_in > 0 ) ? (string) $account_in : '',
	);
	foreach ( $map as $key => $val ) {
		if ( in_array( $key, $exclude, true ) || '' === $val ) {
			continue;
		}
		$pairs[ $key ] = $val;
	}
	return $pairs;
}

/**
 * Expense category slug → label map.
 *
 * @return array<string,string>
 */
function mankai_portal_admin_expenses_category_labels() {
	return array(
		'travel'     => __( 'Travel', 'mankai-crm' ),
		'gear'       => __( 'Gear', 'mankai-crm' ),
		'software'   => __( 'Software', 'mankai-crm' ),
		'mileage'    => __( 'Mileage paid to others', 'mankai-crm' ),
		'meals'      => __( 'Meals', 'mankai-crm' ),
		'contractor' => __( 'Contractor', 'mankai-crm' ),
		'other'      => __( 'Other', 'mankai-crm' ),
	);
}

/**
 * The receipt uploader's settings for one expense form, as the data-cp-ex-receipts attribute of its drop
 * zone: the ids of the elements it works with and the receipts the expense already has (attachment ID,
 * delivery URL, file name). Read by assets/js/expense-receipts.js.
 *
 * @param array<string,string> $ids  Element ids: list, inputs, file, error, uploaded.
 * @param int[]                $rids The expense's receipt attachment IDs.
 * @return string The attribute, escaped, with a leading space.
 */
function mankai_portal_admin_expenses_receipts_attr( array $ids, array $rids ) {
	return ' data-cp-ex-receipts="' . esc_attr( (string) wp_json_encode( array_merge( $ids, array( 'rows' => mankai_portal_admin_expenses_receipt_rows( $rids ) ) ) ) ) . '"';
}

/**
 * The receipts an expense has, as the uploader lists them: attachment ID, delivery URL, file name (the browser-drawn
 * editor lists the same).
 *
 * @param int[] $rids The expense's receipt attachment IDs.
 * @return array<int,array{0:int,1:string,2:string}>
 */
function mankai_portal_admin_expenses_receipt_rows( array $rids ) {
	$rows = array();
	foreach ( $rids as $rid ) {
		if ( ! $rid ) {
			continue;
		}
		$url  = function_exists( 'mankai_private_media_delivery_url' )
			? mankai_private_media_delivery_url( absint( $rid ) )
			: wp_get_attachment_url( $rid );
		$path = get_attached_file( $rid );
		if ( ! $url ) {
			continue;
		}
		$rows[] = array( (int) $rid, $url, $path ? wp_basename( $path ) : '#' . $rid );
	}
	return $rows;
}

/**
 * Add / edit form: modal overlay for new and edit on the expenses list; the session panel's embed (new only).
 * Its sections are printed by the functions in form-sections.php.
 *
 * @param int                 $edit_id         Expense ID or 0 for new.
 * @param int                 $prefill_account Invoice account ID from query string.
 * @param string              $base_url        List URL without edit args.
 * @param array<int,string>   $account_choices Account dropdown options.
 * @param array<string,mixed> $args layout: modal|entity_panel. Optional return_url for entity_panel.
 *                                    (The expenses list uses modal for add and edit.)
 *                                    Optional account_posts (WP_Post[]) to avoid re-query and power the user→account picker.
 */
function mankai_portal_admin_expenses_render_form( $edit_id, $prefill_account, $base_url, $account_choices, $args = array() ) {
	static $mankai_expense_upload_cfg = null;
	if ( null === $mankai_expense_upload_cfg ) {
		$mankai_expense_upload_cfg = array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'mankai_portal_expense_receipt_upload' ),
		);
	}

	$args                 = wp_parse_args(
		$args,
		array(
			'layout'      => 'modal',
			'entity_type' => '',
			'entity_id'   => 0,
		)
	);
	$layout               = (string) $args['layout'];
	$is_modal             = ( 'modal' === $layout );
	$is_entity_panel      = ( 'entity_panel' === $layout );
	$is_bookkeeping_panel = $is_entity_panel;

	$edit_id = absint( $edit_id );
	$is_new  = ! $edit_id;

	if ( $is_bookkeeping_panel && ! $is_new ) {
		return;
	}

	$form = mankai_portal_admin_expenses_form_values( $edit_id, $is_new, $prefill_account, $is_entity_panel );
	if ( null === $form ) {
		return;
	}

	list( $form['category_slugs'], $form['expense_category_labels'] ) = mankai_portal_admin_expenses_form_categories( $form['category'] );

	$form['ix'] = $is_modal ? '_modal' : '_bk';

	list( $form['picker_payload'], $form['use_expense_account_picker'] ) = mankai_portal_admin_expenses_form_account_picker( $args );
	$form['account_choices'] = $account_choices;

	$form_title = $is_new ? __( 'Add expense', 'mankai-crm' ) : __( 'Edit expense', 'mankai-crm' );

	mankai_portal_admin_expenses_form_echo_frame_open( $is_modal, $is_bookkeeping_panel, $is_entity_panel, $form_title );

	$form_id                   = $is_modal ? 'cp-expense-form-modal' : 'cp-expense-form-bk';
	$form_classes              = 'cp-expense-form' . ( $is_bookkeeping_panel ? ' cp-expense-form--embed' : '' );
	$form['notes_placeholder'] = __( 'Optional. Vendor, receipt details, etc.', 'mankai-crm' );
	mankai_portal_admin_expenses_form_echo_form_open( $form_id, $form_classes, $is_modal, $edit_id, $layout, $args );

	if ( $is_modal ) {
		echo '<div class="cp-pay-detail-modal__body cp-shell-popup__body" id="cp-ex-expense-modal-body">';
	}

	mankai_portal_admin_expenses_form_echo_fields( $form, $args, $is_modal, $is_bookkeeping_panel, $is_entity_panel );

	mankai_portal_admin_expenses_form_echo_actions( $is_modal, $is_bookkeeping_panel, $is_entity_panel );

	mankai_portal_admin_expenses_form_print_receipts_script( $mankai_expense_upload_cfg );
}
