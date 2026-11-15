<?php
/**
 * Staff conversations list at /mkportal/conversations/.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/staff-thread.php';
require_once __DIR__ . '/message-chooser.php';
require_once __DIR__ . '/staff-list-query.php';

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Whether the current user may query the staff conversations list.
 *
 * @return bool
 */
function mankai_conv_staff_can_query() {
	return mankai_conv_user_is_staff()
		&& function_exists( 'mankai_conv_schema_ready' ) && mankai_conv_schema_ready();
}

/**
 * Whether the current staff member may see another participant's email.
 *
 * @return bool
 */
function mankai_conv_staff_can_see_participant_email() {
	return function_exists( 'current_user_can' ) && current_user_can( 'list_users' );
}

/**
 * Redirect the retired Inbox route to the conversations list. A notice about a live chat request opens this route
 * (the phone app's Messages address): its request and answer go along, so the list can show that request.
 *
 * @return void
 */
function mankai_conv_staff_communications_redirect() {
	if ( ! mankai_conv_user_is_staff() ) {
		echo '<p>' . esc_html__( 'You do not have permission to access this page.', 'mankai-crm' ) . '</p>';
		return;
	}

	$args = array();
	$cid  = 0;
	// Read-only: where a staff-only redirect goes, and what it carries to the list it opens.
	$cid = mankai_request_get_int( 'conversation' );
	foreach ( array( 'cp_conv_search', 'cp_conv_status', 'csearch', 'gchat_request', 'gchat_answer', 'gchat_key' ) as $key ) {
		$val = mankai_request_get_text( $key );
		if ( '' !== $val ) {
			$args[ $key ] = $val;
		}
	}

	if ( $cid && function_exists( 'mankai_conv_staff_thread_url' ) && empty( $args ) ) {
		$url = mankai_conv_staff_thread_url( $cid );
	} elseif ( function_exists( 'mankai_admin_portal_url' ) ) {
		if ( $cid ) {
			$args['conversation'] = $cid;
		}
		$url = mankai_admin_portal_url( 'conversations', $args );
	} else {
		if ( $cid ) {
			$args['conversation'] = $cid;
		}
		$url = admin_url( add_query_arg( $args, 'admin.php?page=cp-ledger-portal-communications' ) );
	}
	wp_safe_redirect( $url );
	exit;
}

/**
 * List URL for the conversations hub.
 *
 * @param array<string, scalar> $args Query args.
 * @return string
 */
function mankai_conv_staff_list_url( array $args = array() ) {
	if ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( 'conversations', $args );
	}
	return add_query_arg( array_merge( array( 'page' => 'cp-ledger-portal-communications' ), $args ), admin_url( 'admin.php' ) );
}

/**
 * Status labels for the staff list.
 *
 * @return array<string, string>
 */
function mankai_conv_staff_status_labels() {
	return array(
		'open'     => __( 'Open', 'mankai-crm' ),
		'closed'   => __( 'Closed', 'mankai-crm' ),
		'archived' => __( 'Archived', 'mankai-crm' ),
		'spam'     => __( 'Spam', 'mankai-crm' ),
	);
}

/**
 * Relative last-activity label.
 *
 * @param string $utc UTC datetime.
 * @return string
 */
function mankai_conv_staff_relative_time( $utc ) {
	$utc = trim( (string) $utc );
	if ( '' === $utc ) {
		return '-';
	}
	$ts = strtotime( $utc . ' UTC' );
	if ( ! $ts ) {
		return '-';
	}
	if ( ! function_exists( 'human_time_diff' ) ) {
		return $utc;
	}
	return sprintf(
		/* translators: %s: relative time, e.g. "3 hours" */
		__( '%s ago', 'mankai-crm' ),
		human_time_diff( $ts, time() )
	);
}

/**
 * Paginated staff conversation rows. Never loads the full table.
 *
 * @param string $status         Status filter, or ''.
 * @param string $search         Text search.
 * @param int    $page           1-based page.
 * @param int    $per_page       Page size.
 * @param int    $staff_user_id  Viewer for unread counts.
 * @param array  $args           Optional. `bucket`, `scope_user_id`, `ids`.
 * @return array{rows: array<int, array<string, mixed>>, total: int}
 */
function mankai_conv_staff_query_list( $status, $search, $page, $per_page, $staff_user_id, $args = array() ) {
	global $wpdb;

	$empty = array(
		'rows'  => array(),
		'total' => 0,
	);
	if ( ! mankai_conv_staff_can_query() ) {
		return $empty;
	}

	$q = mankai_conv_staff_query_list_args( $status, $search, $page, $per_page, $staff_user_id, $args );
	if ( null === $q ) {
		return $empty;
	}

	$convs = mankai_conv_table();
	$parts = mankai_conv_participants_table();
	$msgs  = mankai_conv_messages_table();

	$where      = mankai_conv_staff_query_list_where( $q, $parts, $msgs );
	$where_sql  = $where['sql'];
	$params     = $where['params'];
	$index_hint = mankai_conv_staff_query_list_index_hint( $q );

	$count_sql = "SELECT COUNT(*) FROM {$convs} c{$index_hint} WHERE {$where_sql}";
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$total = $params
		? (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $count_sql is built above from table helpers, fixed fragments and %d/%s placeholders; the values are in $params.
		: (int) $wpdb->get_var( $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- no values: with $params empty, $count_sql is only table helpers and fixed fragments.

	if ( $total < 1 ) {
		return $empty;
	}

	$list_sql = "SELECT c.id, c.contact_id, c.status, c.subject, c.last_message_at, c.last_client_at, c.last_staff_at, c.snooze_until, c.last_seq, c.identity_state
		FROM {$convs} c{$index_hint}
		WHERE {$where_sql}
		ORDER BY c.last_message_at DESC, c.id DESC
		LIMIT %d OFFSET %d";

	$list_params   = $params;
	$list_params[] = $q['per_page'];
	$list_params[] = $q['offset'];

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- $list_sql is built above from table helpers, fixed fragments and placeholders; the values are in $list_params.
	$rows = $wpdb->get_results( $wpdb->prepare( $list_sql, $list_params ), ARRAY_A );
	if ( ! is_array( $rows ) || ! $rows ) {
		return array(
			'rows'  => array(),
			'total' => $total,
		);
	}

	$found         = mankai_conv_staff_query_list_ids( $rows );
	$contact_names = mankai_conv_staff_query_list_contact_names( $found['contact_ids'] );
	$lookups       = mankai_conv_staff_query_list_row_lookups( $found['ids'], $parts, $msgs, $q['staff_user_id'] );
	$out           = mankai_conv_staff_query_list_build_rows( $rows, $contact_names, $lookups );

	if ( function_exists( 'mankai_conv_staff_workspace_hydrate_rows' ) ) {
		$out = mankai_conv_staff_workspace_hydrate_rows( $out );
	}

	return array(
		'rows'  => $out,
		'total' => $total,
	);
}
