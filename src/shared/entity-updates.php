<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Session manual updates - stored only in the unified activity log (`manual_update`).

/**
 * Legacy row shape for manual updates (formerly `project_updates` post meta).
 *
 * @param int $entity_id Session post ID.
 * @return array<int, array<string,mixed>>
 */
function mankai_portal_get_project_updates_rows( $entity_id ) {
	if ( function_exists( 'mankai_portal_activity_get_manual_update_rows_legacy' ) ) {
		return mankai_portal_activity_get_manual_update_rows_legacy( $entity_id );
	}
	return array();
}

/**
 * Appends a manual session update to the activity log.
 *
 * @param int   $project_id Session post ID.
 * @param array $data       Update fields: date, title, message, and progress.
 * @param array $context    Optional source context.
 * @return array Result with ok, error, project_id, and row.
 */
function mankai_portal_append_project_update_row( $project_id, $data = array(), $context = array() ) {
	$project_id = absint( $project_id );
	if ( ! $project_id ) {
		return array(
			'ok'         => false,
			'error'      => 'missing_project_id',
			'project_id' => 0,
			'row'        => array(),
		);
	}

	$post_type = get_post_type( $project_id );
	if ( MANKAI_PORTAL_SESSION_CPT !== $post_type ) {
		return array(
			'ok'         => false,
			'error'      => 'invalid_project_type',
			'project_id' => $project_id,
			'row'        => array(),
		);
	}

	$data = is_array( $data ) ? $data : array();

	$date_raw = isset( $data['date'] ) ? mankai_portal_jfb_extract_scalar_value( $data['date'] ) : '';
	$date_raw = sanitize_text_field( (string) $date_raw );
	if ( '' === $date_raw ) {
		$date_raw = wp_date( 'Y-m-d' );
	}

	$title = isset( $data['title'] ) ? mankai_portal_jfb_extract_scalar_value( $data['title'] ) : '';
	$title = sanitize_text_field( (string) $title );
	if ( '' === $title ) {
		$title = __( 'Session Update', 'mankai-crm' );
	}

	$message = isset( $data['message'] ) ? mankai_portal_jfb_extract_scalar_value( $data['message'] ) : '';
	$message = wp_kses_post( (string) $message );

	$progress = isset( $data['progress'] ) ? mankai_portal_jfb_extract_scalar_value( $data['progress'] ) : '';
	$progress = sanitize_text_field( (string) $progress );
	if ( '' !== $progress && is_numeric( $progress ) ) {
		$progress = (string) ( 0 + $progress );
	}

	$default_titles = array( 'project update', 'session update' );
	if ( '' === trim( wp_strip_all_tags( $message ) ) && '' === $progress && ( in_array( strtolower( $title ), $default_titles, true ) || __( 'Session Update', 'mankai-crm' ) === $title ) ) {
		return array(
			'ok'         => false,
			'error'      => 'empty_update',
			'project_id' => $project_id,
			'row'        => array(),
		);
	}

	$update_id = 'upd_' . substr( md5( $project_id . '_' . microtime( true ) . wp_rand( 1000, 999999 ) ), 0, 12 );

	$scope     = function_exists( 'mankai_portal_activity_entity_to_scope' )
		? mankai_portal_activity_entity_to_scope( $project_id )
		: array(
			'project_id' => 0,
			'session_id' => 0,
		);
	$pid_scope = (int) $scope['project_id'];
	$sid_scope = (int) $scope['session_id'];

	$context = is_array( $context ) ? $context : array();
	$meta    = array(
		'progress'    => $progress,
		'update_id'   => $update_id,
		'posted_date' => $date_raw,
		'source'      => isset( $context['source'] ) ? sanitize_key( (string) $context['source'] ) : '',
	);

	$insert_id = false;
	if ( function_exists( 'mankai_portal_log_activity' ) ) {
		$insert_id = mankai_portal_log_activity(
			array(
				'type'        => 'manual_update',
				'title'       => $title,
				'description' => $message,
				'project_id'  => $pid_scope,
				'session_id'  => $sid_scope,
				'metadata'    => $meta,
			)
		);
	}

	if ( ! $insert_id ) {
		return array(
			'ok'         => false,
			'error'      => 'activity_log_failed',
			'project_id' => $project_id,
			'row'        => array(),
		);
	}

	$row = array(
		'date'      => $date_raw,
		'title'     => $title,
		'message'   => $message,
		'progress'  => $progress,
		'update_id' => $update_id,
	);

	do_action( 'mankai_portal_project_update_added', $project_id, $row, $context );

	return array(
		'ok'         => true,
		'error'      => '',
		'project_id' => $project_id,
		'row'        => $row,
		'update_id'  => $update_id,
	);
}

/**
 * Generic action hook for adding a project update from custom code.
 *
 * Usage:
 * do_action( 'mankai_portal_add_project_update', array(
 *   'project_id' => 123,
 *   'title'      => 'Milestone reached',
 *   'message'    => 'Homepage build complete.',
 *   'date'       => '2026-03-08',
 *   'progress'   => 75,
 * ) );
 *
 * @param int|array $project_or_payload Project ID or payload array.
 * @param array     $row                Optional row array when first arg is project ID.
 * @param array     $context            Optional context array.
 * @return array Result payload from mankai_portal_append_project_update_row().
 */
function mankai_portal_handle_add_project_update_action( $project_or_payload = 0, $row = array(), $context = array() ) {
	$project_id = 0;
	$data       = array();

	if ( is_array( $project_or_payload ) ) {
		$payload    = $project_or_payload;
		$project_id = absint( mankai_portal_jfb_pick_request_value( $payload, array( 'project_id', 'project-id', 'cp_project_id' ), '' ) );
		$data       = array(
			'date'     => mankai_portal_jfb_pick_request_value( $payload, array( 'date', 'update_date', 'posted_date', 'submitted_at', 'submitted_date' ), '' ),
			'title'    => mankai_portal_jfb_pick_request_value( $payload, array( 'title', 'update_title', 'headline', 'subject' ), '' ),
			'message'  => mankai_portal_jfb_pick_request_value( $payload, array( 'message', 'update_message', 'note', 'notes', 'content', 'text' ), '' ),
			'progress' => mankai_portal_jfb_pick_request_value( $payload, array( 'progress', 'update_progress', 'percent', 'percentage' ), '' ),
		);
		if ( isset( $payload['row'] ) && is_array( $payload['row'] ) ) {
			$data = array_merge( $data, $payload['row'] );
		}
		if ( isset( $payload['context'] ) && is_array( $payload['context'] ) ) {
			$context = array_merge( $payload['context'], is_array( $context ) ? $context : array() );
		}
	} else {
		$project_id = absint( $project_or_payload );
		$row        = is_array( $row ) ? $row : array();
		$data       = array(
			'date'     => isset( $row['date'] ) ? $row['date'] : '',
			'title'    => isset( $row['title'] ) ? $row['title'] : '',
			'message'  => isset( $row['message'] ) ? $row['message'] : '',
			'progress' => isset( $row['progress'] ) ? $row['progress'] : '',
		);
	}

	$context = array_merge(
		array( 'source' => 'action' ),
		is_array( $context ) ? $context : array()
	);

	return mankai_portal_append_project_update_row( $project_id, $data, $context );
}
add_action( 'mankai_portal_add_project_update', 'mankai_portal_handle_add_project_update_action', 10, 3 );
