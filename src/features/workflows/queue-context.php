<?php
/**
 * Delayed workflow steps keep their trigger's context.
 *
 * A step with "Delay before running", and the steps after a "Wait", are queued
 * by mankai_portal_automation_queue_item() and resumed by the cron in
 * mankai_portal_automation_process_queue(). The queue used to store only the
 * workflow, the record and the node, so a resumed step ran with no context: a
 * delayed "Send a message" could not answer in the conversation its trigger
 * came from, and every other action that reads the context lost it too.
 *
 * The context now rides in the job payload, in the fallback option row, and
 * through the move from one to the other: scalar values only, at most
 * MANKAI_PORTAL_WF_QUEUE_CONTEXT_MAX_BYTES of JSON. Values are packed smallest
 * first, so record IDs always fit and a long text (a quote decline message) is
 * what gets left out.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MANKAI_PORTAL_WF_QUEUE_CONTEXT_MAX_BYTES' ) ) {
	define( 'MANKAI_PORTAL_WF_QUEUE_CONTEXT_MAX_BYTES', 4096 );
}

/**
 * The part of a trigger's context a queued step keeps.
 *
 * @param mixed $context Trigger context.
 * @return array<string, bool|int|float|string> Scalars, in their original order.
 */
function mankai_portal_wf_queue_pack_context( $context ) {
	if ( ! is_array( $context ) ) {
		return array();
	}

	$scalars = array();
	foreach ( $context as $key => $value ) {
		$key = sanitize_key( (string) $key );
		if ( '' !== $key && is_scalar( $value ) ) {
			$scalars[ $key ] = $value;
		}
	}

	// Numbers and flags first, then text from the shortest up (a stable sort).
	$by_size = $scalars;
	uasort(
		$by_size,
		static function ( $a, $b ) {
			return ( is_string( $a ) ? strlen( $a ) : 0 ) <=> ( is_string( $b ) ? strlen( $b ) : 0 );
		}
	);

	$packed = array();
	foreach ( $by_size as $key => $value ) {
		$try         = $packed;
		$try[ $key ] = $value;
		$json        = wp_json_encode( $try );
		// A value JSON can't hold (NAN, INF) is left out, so it can't break the job's payload.
		if ( false !== $json && strlen( $json ) <= MANKAI_PORTAL_WF_QUEUE_CONTEXT_MAX_BYTES ) {
			$packed = $try;
		}
	}

	return array_intersect_key( $scalars, $packed );
}

/**
 * The context a queued step resumes with, from its job payload.
 *
 * @param mixed $payload Job payload.
 * @return array<string, bool|int|float|string>
 */
function mankai_portal_wf_queue_unpack_context( $payload ) {
	return mankai_portal_wf_queue_pack_context( is_array( $payload ) ? ( $payload['context'] ?? array() ) : array() );
}

/**
 * Queue a workflow step to resume later, with its trigger's context.
 *
 * DATA-001: a durable, atomically claimable jobs row. Without the jobs table
 * the step goes into the legacy option queue, which
 * mankai_portal_automation_migrate_option_queues() moves into the table later.
 *
 * @param string|int          $workflow_id    Workflow ID.
 * @param int                 $entity_id      The record the workflow runs against.
 * @param string              $entity_type    Its entity type.
 * @param string              $resume_node_id Node to resume at.
 * @param int                 $delay_minutes  Minutes from now.
 * @param array<string,mixed> $context        Trigger context (packed: mankai_portal_wf_queue_pack_context()).
 * @return void
 */
function mankai_portal_automation_queue_item( $workflow_id, $entity_id, $entity_type, $resume_node_id, $delay_minutes, $context = array() ) {
	// The idempotency key collapses duplicate schedules of the same workflow/node/entity that
	// land inside the same due minute (double-fired hooks, request retries).
	if ( function_exists( 'mankai_portal_jobs_enqueue' ) && mankai_portal_jobs_ready() ) {
		$delay_s = max( 0, (int) $delay_minutes * 60 );
		mankai_portal_jobs_enqueue(
			'automation',
			array(
				'workflow_id'    => (string) $workflow_id,
				'entity_type'    => (string) $entity_type,
				'resume_node_id' => (string) $resume_node_id,
				'context'        => mankai_portal_wf_queue_pack_context( $context ),
			),
			array(
				'delay_seconds'   => $delay_s,
				'entity_id'       => absint( $entity_id ),
				'idempotency_key' => 'aq_' . md5( (string) $workflow_id . '|' . absint( $entity_id ) . '|' . (string) $resume_node_id . '|' . gmdate( 'YmdHi', time() + $delay_s ) ),
				'replace_pending' => false,
			)
		);
		return;
	}

	// Fallback (jobs table unavailable): legacy option queue.
	$queue = get_option( MANKAI_PORTAL_OPT_AUTOMATION_QUEUE, array() );
	if ( ! is_array( $queue ) ) {
		$queue = array();
	}

	$queue[] = array(
		'queue_id'       => 'aq_' . substr( md5( wp_generate_password( 16, true, true ) . microtime() ), 0, 12 ),
		'workflow_id'    => $workflow_id,
		'entity_type'    => $entity_type,
		'entity_id'      => $entity_id,
		'resume_node_id' => (string) $resume_node_id,
		'scheduled_at'   => gmdate( 'Y-m-d H:i:s', time() + ( $delay_minutes * 60 ) ),
		'status'         => 'pending',
		'context'        => mankai_portal_wf_queue_pack_context( $context ),
	);

	update_option( MANKAI_PORTAL_OPT_AUTOMATION_QUEUE, $queue, false );
}
