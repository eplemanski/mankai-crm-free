<?php
/**
 * Session & Project Workspace - AJAX endpoints.
 *
 * Transport contract: admin-ajax, `manage_options` + `mankai_workspace` nonce,
 * JSON payloads whose HTML fields are server-rendered fragments (house pattern:
 * mankai_portal_entity_panel_html / cp_comm_load_thread_detail).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a workspace entity holds money (its rows, panes and counts show amounts and who paid): invoices, quotes and
 * print orders, the screens src/app/resources/invoices.php, quotes.php and print-orders.php guard with the finance
 * check.
 *
 * @param string $entity The provider's entity.
 * @return bool
 */
function mankai_workspace_entity_is_money( $entity ) {
	return in_array( (string) $entity, array( 'invoice', 'quote', 'print_order' ), true );
}

/**
 * Shared guard for workspace endpoints.
 *
 * @return array Provider config (sends JSON error + exits on failure).
 */
function mankai_workspace_ajax_guard() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Not allowed.', 'mankai-crm' ) ), 403 );
	}
	check_ajax_referer( 'mankai_workspace', 'nonce' );

	$entity   = isset( $_POST['entity'] ) ? sanitize_key( (string) $_POST['entity'] ) : '';
	$provider = mankai_workspace_get_provider( $entity );
	if ( ! $provider ) {
		wp_send_json_error( array( 'message' => __( 'Unknown entity.', 'mankai-crm' ) ), 400 );
	}
	// Money: the person must pass the finance check, as the money pages and the browser-drawn money screens ask.
	if ( mankai_workspace_entity_is_money( (string) ( $provider['entity'] ?? '' ) ) && ! mankai_portal_user_can_manage_finance() ) {
		wp_send_json_error(
			array(
				'code'    => 'forbidden',
				'message' => __( 'This page is unavailable.', 'mankai-crm' ),
			),
			403
		);
	}

	// Lazy page bodies (render_detail, persist, etc.) are not loaded on admin-ajax
	// unless we require the entity route here — each AJAX request is a fresh boot.
	if ( function_exists( 'mankai_portal_lazy_require_for_route' ) && ! empty( $provider['route'] ) ) {
		mankai_portal_lazy_require_for_route( (string) $provider['route'] );
	}

	return $provider;
}

/**
 * Mirror posted filter args into $_GET for the duration of a fragment render,
 * so existing renderers (list-context URL builders) keep their behavior.
 *
 * @param array $state Workspace state.
 */
function mankai_workspace_shim_request_filters( array $state ) {
	foreach ( array(
		'cp_filter_status' => 'status',
		'cp_filter_action' => 'attention',
		'cp_search'        => 'search',
		'cp_view'          => 'view',
	) as $get_key => $state_key ) {
		if ( '' !== (string) $state[ $state_key ] ) {
			$_GET[ $get_key ] = $state[ $state_key ];
		} else {
			unset( $_GET[ $get_key ] );
		}
	}
	unset( $_GET['cp_session_saved'] );
}

add_action( 'wp_ajax_mankai_workspace_list', 'mankai_workspace_ajax_list' );
/**
 * One page of list rows (+ refreshed counts on page 1).
 */
function mankai_workspace_ajax_list() {
	$provider = mankai_workspace_ajax_guard();
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_workspace_ajax_guard() earlier in this function.
	$state    = mankai_workspace_get_state( $provider, mankai_request_post_all() );
	$offset   = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
	$last     = isset( $_POST['last_group'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['last_group'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Missing

	mankai_workspace_shim_request_filters( $state );
	$rows = mankai_workspace_render_rows( $provider, $state, $offset, $last );

	$payload = array(
		'rows_html'  => $rows['html'],
		'has_more'   => ! empty( $rows['has_more'] ),
		'count'      => $rows['count'],
		'last_group' => $rows['last_group'],
		'offset'     => isset( $rows['next_offset'] ) ? (int) $rows['next_offset'] : ( $offset + $rows['count'] ),
	);
	if ( 0 === $offset ) {
		$payload['counts'] = mankai_workspace_get_counts( $provider );
	}
	wp_send_json_success( $payload );
}

add_action( 'wp_ajax_mankai_workspace_detail', 'mankai_workspace_ajax_detail' );
/**
 * Detail fragment (pane toolbar + embedded focused view) for one record.
 */
function mankai_workspace_ajax_detail() {
	$provider = mankai_workspace_ajax_guard();
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_workspace_ajax_guard() earlier in this function.
	$id       = isset( $_POST['id'] ) ? intval( $_POST['id'] ) : 0;

	if ( ! $id || ! mankai_workspace_validate_record( $provider, $id, 'ajax' ) ) {
		wp_send_json_error(
			array(
				'code'    => 'not_found',
				'message' => $provider['labels']['gone'],
			),
			404
		);
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_workspace_ajax_guard() earlier in this function.
	$state = mankai_workspace_get_state( $provider, mankai_request_post_all() );
	mankai_workspace_shim_request_filters( $state );

	ob_start();
	mankai_workspace_render_detail_fragment( $provider, $id );
	$html = ob_get_clean();

	$payload = array(
		'html'  => $html,
		'id'    => $id,
		'title' => mankai_workspace_record_title( $provider, $id ),
	);
	if ( 'session' === (string) ( $provider['entity'] ?? '' ) && function_exists( 'mankai_workspace_sessions_header_meta' ) ) {
		$sv_meta                 = mankai_workspace_sessions_header_meta( $id );
		$payload['status']       = (string) ( $sv_meta['status'] ?? '' );
		$payload['status_label'] = (string) ( $sv_meta['status_label'] ?? '' );
	}
	wp_send_json_success( $payload );
}

add_action( 'wp_ajax_mankai_workspace_edit', 'mankai_workspace_ajax_edit' );
/**
 * Edit fragment (pane toolbar + embedded edit form) for one record.
 */
function mankai_workspace_ajax_edit() {
	$provider = mankai_workspace_ajax_guard();
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_workspace_ajax_guard() earlier in this function.
	$id       = isset( $_POST['id'] ) ? intval( $_POST['id'] ) : 0;

	// Alternate-namespace records (negative IDs) are view-only.
	if ( $id <= 0 || ! mankai_workspace_validate_record( $provider, $id, 'ajax' ) ) {
		wp_send_json_error(
			array(
				'code'    => 'not_found',
				'message' => $provider['labels']['gone'],
			),
			404
		);
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified by mankai_workspace_ajax_guard() earlier in this function.
	$state = mankai_workspace_get_state( $provider, mankai_request_post_all() );
	mankai_workspace_shim_request_filters( $state );

	ob_start();
	// Print orders (module panes) and providers with no edit pane (invoices) show the record.
	if ( 'print_order' === (string) ( $provider['entity'] ?? '' ) || empty( $provider['render_edit'] ) ) {
		mankai_workspace_render_detail_fragment( $provider, $id );
	} else {
		mankai_workspace_render_edit_fragment( $provider, $id );
	}
	$html = ob_get_clean();

	wp_send_json_success(
		array(
			'html'  => $html,
			'id'    => $id,
			'title' => mankai_workspace_record_title( $provider, $id ),
		)
	);
}

add_action( 'wp_ajax_mankai_workspace_save', 'mankai_workspace_ajax_save' );
/**
 * Persist an edit-form submission via the shared persist core, then return the
 * refreshed view fragment + list row + counts so the client can update in place.
 */
function mankai_workspace_ajax_save() {
	$provider = mankai_workspace_ajax_guard();

	// A provider with no edit pane (invoices: route invoices-edit) has nothing to save here.
	if ( empty( $provider['persist'] ) || ! is_callable( $provider['persist'] ) ) {
		wp_send_json_error( array( 'message' => __( 'This record is not edited here.', 'mankai-crm' ) ), 400 );
	}

	// Second factor: the edit form's own nonce (same one the admin-post wrapper checks).
	check_ajax_referer( $provider['nonce_action'], $provider['nonce_field'] );

	$id_param = ! empty( $provider['save_id_param'] ) ? $provider['save_id_param'] : 'post_ID';
	$post_id  = isset( $_POST[ $id_param ] ) ? absint( $_POST[ $id_param ] ) : 0;
	if ( ! $post_id || ! mankai_workspace_validate_record( $provider, $post_id, 'ajax' ) ) {
		wp_send_json_error(
			array(
				'code'    => 'not_found',
				'message' => $provider['labels']['gone'],
			),
			404
		);
	}

	$result = call_user_func( $provider['persist'], $post_id );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
	}

	mankai_workspace_invalidate_counts( $provider['entity'] );

	$state = mankai_workspace_get_state( $provider, mankai_request_post_all() );
	mankai_workspace_shim_request_filters( $state );

	ob_start();
	mankai_workspace_render_detail_fragment( $provider, $post_id );
	$detail_html = ob_get_clean();

	$row_html = call_user_func( $provider['render_row'], $post_id, $state );

	$args                          = mankai_workspace_state_query_args( $provider, $state );
	$args[ $provider['id_param'] ] = $post_id;

	$save_payload = array(
		'id'             => $post_id,
		'title'          => mankai_workspace_record_title( $provider, $post_id ),
		'detail_html'    => $detail_html,
		'row_html'       => $row_html,
		'counts'         => mankai_workspace_get_counts( $provider, true ),
		'view_url'       => mankai_workspace_url( $provider, $args ),
		'notice'         => is_array( $result ) && ! empty( $result['notice'] ) ? (string) $result['notice'] : '',
		// A notice can ask for another toast than "Saved" (a session's stale date or status, sessions/stale-forms.php).
		'notice_variant' => is_array( $result ) && ! empty( $result['notice_variant'] ) ? sanitize_key( (string) $result['notice_variant'] ) : '',
		'notice_title'   => is_array( $result ) && ! empty( $result['notice_title'] ) ? (string) $result['notice_title'] : '',
	);
	wp_send_json_success( $save_payload );
}

add_action( 'wp_ajax_mankai_workspace_counts', 'mankai_workspace_ajax_counts' );
/**
 * Counts only (refresh after mutations).
 */
function mankai_workspace_ajax_counts() {
	$provider = mankai_workspace_ajax_guard();
	wp_send_json_success( array( 'counts' => mankai_workspace_get_counts( $provider, true ) ) );
}
