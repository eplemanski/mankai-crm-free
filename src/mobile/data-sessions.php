<?php
/**
 * The phone Sessions page's data: the list, and a session's page with its action buttons.
 *
 * Moved out of renderers.php (sweep 5, 2026-10) so each phone data builder there stays under 100 lines; the code is
 * the same code, in the same order.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the Sessions list screen's data.
 *
 * @param bool $use_portal Whether MkPortal URLs are available.
 * @return array<string, mixed>
 */
function mankai_mobile_sessions_list_data( $use_portal ) {
	$list = mankai_sessions_get_list_data();

	$entities = mankai_mobile_sessions_list_entities( $list['rows'] );

	$actions = array(
		array(
			'id'              => 'new_session',
			'label'           => __( 'New Session', 'mankai-crm' ),
			'url'             => '#',
			'primary'         => true,
			'mobile_behavior' => 'sheet',
			'sheet_target'    => 'cpm-sheet-new-session',
			'surface'         => array( 'bar' => true ),
		),
	);

	$search_url = $use_portal ? mankai_admin_portal_url( 'sessions', array( 'cp_surface' => 'mobile' ) ) : add_query_arg(
		array(
			'page'       => 'mankai-crm-menu-sessions',
			'cp_surface' => 'mobile',
		),
		admin_url( 'admin.php' )
	);

	$empty_message = __( 'No sessions yet.', 'mankai-crm' );
	if ( 'no_show' === (string) $list['view'] ) {
		$empty_message = __( 'No no-show sessions to review.', 'mankai-crm' );
	}

	return array(
		'view'          => 'list',
		'route_slug'    => 'sessions',
		'title'         => __( 'Sessions', 'mankai-crm' ),
		'route'         => 'sessions',
		'entities'      => $entities,
		'actions'       => $actions,
		'empty_message' => $empty_message,
		'list_view'     => $list['view'],
		'filter_action' => $list['filter_action'],
		'search_action' => $search_url,
		'list_ctx'      => $list['list_ctx'],
		'views'         => mankai_workspace_sessions_provider()['views'],
		// B5-21: the list query stops at list_limit rows; the partial says so when it did.
		'truncated'     => ! empty( $list['truncated'] ),
		'list_limit'    => isset( $list['list_limit'] ) ? (int) $list['list_limit'] : 100,
	);
}

/**
 * Shapes the sessions list rows into the phone's list entities.
 *
 * @param array<int, array<string, mixed>> $rows Rows from {@see mankai_sessions_get_list_data()}.
 * @return array<int, array<string, mixed>>
 */
function mankai_mobile_sessions_list_entities( $rows ) {
	$entities = array();
	foreach ( $rows as $row ) {
		$url        = isset( $row['url'] ) ? add_query_arg( 'cp_surface', 'mobile', $row['url'] ) : '';
		$raw        = isset( $row['status_raw'] ) ? sanitize_html_class( (string) $row['status_raw'] ) : 'booked';
		$client_n   = (string) ( $row['client_name'] ?? '' );
		$when       = function_exists( 'mankai_mobile_session_when_labels' )
			? mankai_mobile_session_when_labels( (int) ( $row['id'] ?? 0 ) )
			: array(
				'date' => '',
				'time' => '',
			);
		$entities[] = array(
			'id'         => (int) ( $row['id'] ?? 0 ),
			'title'      => (string) ( $row['title'] ?? '' ),
			'client'     => $client_n,
			'date_ymd'   => (string) ( $when['ymd'] ?? '' ),
			'date_label' => (string) ( $when['date'] ?? '' ),
			'time_label' => (string) ( $when['time'] ?? '' ),
			'status'     => (string) ( $row['status_label'] ?? '' ),
			'status_raw' => $raw,
			'url'        => $url,
		);
	}

	return $entities;
}

/**
 * Builds a session's page data: its details, action buttons and reschedule defaults.
 *
 * @param int  $eid        Session post ID.
 * @param bool $use_portal Whether MkPortal URLs are available.
 * @param bool $is_photo   Whether Sessions is on for this studio.
 * @return array<string, mixed>
 */
function mankai_mobile_sessions_detail_data( $eid, $use_portal, $is_photo ) {
	$detail = mankai_sessions_get_detail_data( $eid );
	if ( ! $detail ) {
		return array(
			'view'            => 'detail',
			'route_slug'      => 'sessions',
			'missing_session' => true,
		);
	}

	$actions = mankai_mobile_sessions_detail_actions( $detail, $eid );

	$resched_session_type = (string) get_post_meta( $eid, 'mankai_session_type', true );
	$resched_duration     = absint( get_post_meta( $eid, 'mankai_session_duration', true ) );
	if ( ! $resched_duration ) {
		$resched_duration = function_exists( 'mankai_cal_session_type_default_duration' ) && $resched_session_type
			? mankai_cal_session_type_default_duration( $resched_session_type )
			: 60;
	}

	return array(
		'view'                 => 'detail',
		'route_slug'           => 'sessions',
		'detail'               => $detail,
		'actions'              => $actions,
		'is_photo'             => $is_photo,
		'resched_session_type' => $resched_session_type,
		'resched_duration'     => $resched_duration,
		'return_mobile_url'    => $use_portal
			? mankai_admin_portal_url(
				'sessions',
				array_merge(
					$detail['list_context_query'],
					array(
						'cp_session_id' => $detail['session_id'],
						'cp_surface'    => 'mobile',
					)
				)
			)
			: add_query_arg(
				array_merge(
					$detail['list_context_query'],
					array(
						'page'          => 'mankai-crm-menu-sessions',
						'cp_session_id' => $detail['session_id'],
						'cp_surface'    => 'mobile',
					)
				),
				admin_url( 'admin.php' )
			),
	);
}

/**
 * Builds the action buttons of a session's page: Actions, the sheet buttons, and Delete.
 *
 * @param array<string, mixed> $detail Session detail data.
 * @param int                  $eid    Session post ID.
 * @return array<int, array<string, mixed>>
 */
function mankai_mobile_sessions_detail_actions( $detail, $eid ) {
	$confirm_msg = __( 'This session will be moved to the trash. Continue?', 'mankai-crm' );
	$del_url     = ! empty( $detail['delete_execute_url'] ) ? $detail['delete_execute_url'] : $detail['delete_url'];

	$actions = array();

	$actions[] = array(
		'id'              => 'session-actions',
		'label'           => __( 'Actions', 'mankai-crm' ),
		'url'             => '#',
		'primary'         => true,
		'mobile_behavior' => 'sheet',
		'sheet_target'    => 'cpm-sheet-session-actions',
		'surface'         => array( 'bar' => true ),
	);

	$grid_actions = mankai_mobile_sessions_detail_grid_actions( $detail, $eid );

	$actions = array_merge( $actions, $grid_actions );

	$actions[] = array(
		'id'              => 'delete_session',
		'label'           => __( 'Delete', 'mankai-crm' ),
		'icon'            => 'trash',
		'url'             => $del_url,
		'primary'         => false,
		'destructive'     => true,
		'mobile_behavior' => 'dialog',
		'confirm'         => $confirm_msg,
		'confirm_title'   => __( 'Delete session?', 'mankai-crm' ),
		'confirm_ok'      => __( 'Delete', 'mankai-crm' ),
		'surface'         => array( 'overflow' => true ),
	);

	return $actions;
}

/**
 * Builds a session's sheet buttons, then lets other features add or drop buttons.
 *
 * @param array<string, mixed> $detail Session detail data.
 * @param int                  $eid    Session post ID.
 * @return array<int, array<string, mixed>>
 */
function mankai_mobile_sessions_detail_grid_actions( $detail, $eid ) {
	$grid_actions = mankai_mobile_sessions_detail_sheet_actions( $detail );
	$grid_actions = array_values(
		array_filter(
			(array) apply_filters( 'mankai_mobile_session_grid_actions', $grid_actions, $eid ), // A feature adds its own actions (an add-on's mileage action: Trip).
			function ( $a ) {
				if ( 'sheet' === ( $a['mobile_behavior'] ?? '' ) ) {
					return true;
				}
				return ! empty( $a['url'] ) && '#' !== $a['url'];
			}
		)
	);

	return $grid_actions;
}

/**
 * Builds the sheet buttons every session page has, plus Documents and Add-ons when they apply.
 *
 * @param array<string, mixed> $detail Session detail data.
 * @return array<int, array<string, mixed>>
 */
function mankai_mobile_sessions_detail_sheet_actions( $detail ) {
	$grid_actions = array(
		array(
			'id'              => 'edit_session',
			'label'           => __( 'Edit', 'mankai-crm' ),
			'icon'            => 'edit-3',
			'url'             => '#',
			'mobile_behavior' => 'sheet',
			'sheet_target'    => 'cpm-sheet-edit',
			'surface'         => array( 'overflow' => true ),
		),
		array(
			'id'              => 'reschedule',
			'label'           => __( 'Reschedule', 'mankai-crm' ),
			'icon'            => 'calendar',
			'url'             => '#',
			'mobile_behavior' => 'sheet',
			'sheet_target'    => 'cpm-sheet-reschedule',
			'surface'         => array( 'overflow' => true ),
		),
	);
	// B2-15: sheet-send-document.php was built, styled and wired to the live
	// mankai_portal_doc_send_to_project handler, and nothing on the mobile
	// session ever opened it - the only occurrence of its sheet id in src/
	// was its own default. Desktop has offered "Send document" all along.
	if ( function_exists( 'mankai_portal_user_can_manage_document_templates' )
		&& mankai_portal_user_can_manage_document_templates() ) {
		$grid_actions[] = array(
			'id'              => 'send_document',
			'label'           => __( 'Documents', 'mankai-crm' ),
			'icon'            => 'file-text',
			'url'             => '#',
			'mobile_behavior' => 'sheet',
			'sheet_target'    => 'cpm-sheet-send-document',
			'surface'         => array( 'overflow' => true ),
		);
	}
	$addons_sheet = isset( $detail['session_addons_sheet'] ) && is_array( $detail['session_addons_sheet'] )
		? $detail['session_addons_sheet']
		: null;
	if ( ! empty( $addons_sheet['has_catalog'] ) ) {
		$grid_actions[] = array(
			'id'              => 'session_addons',
			'label'           => __( 'Add-ons', 'mankai-crm' ),
			'icon'            => 'plus-circle',
			'url'             => '#',
			'mobile_behavior' => 'sheet',
			'sheet_target'    => 'cpm-sheet-session-addons',
			'surface'         => array( 'overflow' => true ),
		);
	}
	$grid_actions = array_merge(
		$grid_actions,
		array(
			array(
				'id'              => 'record_payment',
				'label'           => __( 'Payment', 'mankai-crm' ),
				'icon'            => 'dollar',
				'url'             => '#',
				'mobile_behavior' => 'sheet',
				'sheet_target'    => 'cpm-sheet-record-payment',
				'surface'         => array( 'overflow' => true ),
			),
			array(
				'id'              => 'log_expense',
				'label'           => __( 'Expense', 'mankai-crm' ),
				'icon'            => 'receipt',
				'url'             => '#',
				'mobile_behavior' => 'sheet',
				'sheet_target'    => 'cpm-sheet-log-expense',
				'surface'         => array( 'overflow' => true ),
			),
			array(
				'id'              => 'add_note',
				'label'           => __( 'Add note', 'mankai-crm' ),
				'icon'            => 'edit-3',
				'url'             => '#',
				'mobile_behavior' => 'sheet',
				'sheet_target'    => 'cpm-sheet-add-note',
				'surface'         => array( 'overflow' => true ),
			),
		)
	);

	return $grid_actions;
}
