<?php
/**
 * The steps of running a workflow's graph.
 *
 * The execute function in engine.php, mankai_portal_automation_execute(), indexes the graph, walks
 * it from its entry node, writes the run into the record's workflow log and counts the failed
 * steps. The pieces live here, each small enough to read at a glance.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Indexes a workflow's nodes by id and its edges by source and handle.
 *
 * @param array $nodes Workflow nodes.
 * @param array $edges Workflow edges.
 * @return array{node_map:array, adj:array} The node for each id, and the target ids for each "source:handle".
 */
function mankai_portal_automation_graph_index( $nodes, $edges ) {
	$node_map = array();
	foreach ( $nodes as $n ) {
		$node_map[ $n['id'] ] = $n;
	}

	$adj = array();
	foreach ( $edges as $e ) {
		$key = $e['source'] . ':' . ( $e['source_handle'] ?? 'out' );
		if ( ! isset( $adj[ $key ] ) ) {
			$adj[ $key ] = array();
		}
		$adj[ $key ][] = $e['target'];
	}

	return array(
		'node_map' => $node_map,
		'adj'      => $adj,
	);
}

/**
 * Returns the node a run starts at: the one it resumes from, else the first trigger node.
 *
 * @param array       $nodes         Workflow nodes.
 * @param string|null $start_node_id Node to resume from, or null to start at the trigger.
 * @return mixed The entry node id, or null when there is no trigger node.
 */
function mankai_portal_automation_graph_entry_id( $nodes, $start_node_id ) {
	$entry_id = $start_node_id;
	if ( null === $entry_id ) {
		foreach ( $nodes as $n ) {
			if ( 'trigger' === ( $n['type'] ?? '' ) ) {
				$entry_id = $n['id'];
				break;
			}
		}
	}
	return $entry_id;
}

/**
 * Walks the graph from the entry node and runs each action it reaches.
 *
 * A trigger node leads on by its `out` handle, a condition by its `true` or `false` handle. An
 * action with a delay is queued instead of run, unless the run resumes at it.
 *
 * @param array  $workflow    Workflow array.
 * @param array  $graph       The graph from mankai_portal_automation_graph_index().
 * @param mixed  $entry_id    Node to start at.
 * @param int    $entity_id   The record the workflow runs against.
 * @param string $entity_type Its entity type.
 * @param bool   $is_resume   Whether the run resumes at a queued node.
 * @param array  $context     Trigger context.
 * @return array The run-log row of each action that ran.
 */
function mankai_portal_automation_walk_graph( $workflow, $graph, $entry_id, $entity_id, $entity_type, $is_resume, $context ) {
	$node_map = $graph['node_map'];
	$adj      = $graph['adj'];
	$results  = array();
	$visited  = array();
	$queue    = array( $entry_id );

	while ( ! empty( $queue ) ) {
		$current_id = array_shift( $queue );
		if ( isset( $visited[ $current_id ] ) ) {
			continue;
		}
		$visited[ $current_id ] = true;

		if ( ! isset( $node_map[ $current_id ] ) ) {
			continue;
		}

		$node = $node_map[ $current_id ];
		$type = $node['type'] ?? '';

		if ( 'trigger' === $type ) {
			$next = $adj[ $current_id . ':out' ] ?? array();
		} elseif ( 'condition' === $type ) {
			$handle = mankai_portal_automation_condition_handle( $node, $entity_id, $entity_type );
			$next   = $adj[ $current_id . ':' . $handle ] ?? array();
		} elseif ( 'action' === $type ) {
			$step      = mankai_portal_automation_step_action_node( $workflow, $node, $current_id, $adj, $entity_id, $entity_type, $is_resume, $context );
			$is_resume = false;
			if ( null !== $step['result'] ) {
				$results[] = $step['result'];
			}
			$next = $step['next'];
		} else {
			continue;
		}

		foreach ( $next as $t ) {
			$queue[] = $t;
		}
	}

	return $results;
}

/**
 * Returns which handle a condition node leads on by.
 *
 * @param array  $node        The condition node.
 * @param int    $entity_id   The record the workflow runs against.
 * @param string $entity_type Its entity type.
 * @return string `true` when the record passes the condition, else `false`.
 */
function mankai_portal_automation_condition_handle( $node, $entity_id, $entity_type ) {
	$cond_data = $node['data'] ?? array();
	$cond      = array(
		'match' => $cond_data['match'] ?? 'all',
		'rules' => $cond_data['rules'] ?? array(),
	);
	$passed    = mankai_portal_automation_evaluate_conditions( $cond, $entity_id, $entity_type );
	return $passed ? 'true' : 'false';
}

/**
 * Handles one action node: queues it when it has a delay, else runs it.
 *
 * After a Wait / Delay action that has steps behind it, those steps are queued with the wait
 * instead of being followed now.
 *
 * @param array  $workflow    Workflow array.
 * @param array  $node        The action node.
 * @param mixed  $current_id  Its id in the walk.
 * @param array  $adj         Target ids for each "source:handle".
 * @param int    $entity_id   The record the workflow runs against.
 * @param string $entity_type Its entity type.
 * @param bool   $is_resume   Whether the run resumes at this node.
 * @param array  $context     Trigger context.
 * @return array{result:?array, next:array} The run-log row (null when the node was queued) and the ids to walk on to.
 */
function mankai_portal_automation_step_action_node( $workflow, $node, $current_id, $adj, $entity_id, $entity_type, $is_resume, $context ) {
	$action_data = $node['data'] ?? array();
	$delay       = absint( $action_data['delay_minutes'] ?? 0 );

	if ( $delay > 0 && ! $is_resume ) {
		mankai_portal_automation_queue_item( $workflow['id'], $entity_id, $entity_type, $current_id, $delay, $context );
		return array(
			'result' => null,
			'next'   => array(),
		);
	}

	$legacy_action         = $action_data;
	$legacy_action['type'] = $action_data['action_type'] ?? '';
	unset( $legacy_action['action_type'] );

	$result            = mankai_portal_automation_run_action_guarded( $legacy_action, $entity_id, $entity_type, $context );
	$result['node_id'] = $current_id;

	$out_targets = $adj[ $current_id . ':out' ] ?? array();
	if ( 'wait_delay' === ( $action_data['action_type'] ?? '' ) ) {
		$wait = absint( $action_data['wait_minutes'] ?? $action_data['delay_minutes'] ?? 0 );
		if ( $wait > 0 && ! empty( $out_targets ) ) {
			foreach ( $out_targets as $t ) {
				mankai_portal_automation_queue_item( $workflow['id'], $entity_id, $entity_type, $t, $wait, $context );
			}
			$out_targets = array();
		}
	}

	return array(
		'result' => $result,
		'next'   => $out_targets,
	);
}

/**
 * Runs one action and returns its run-log row; a throwing action is recorded, not rethrown.
 *
 * REL-002: one throwing action must not abort the rest of the DAG (or the parent request).
 *
 * @param array  $legacy_action Action config: `type` picks the action.
 * @param int    $entity_id     The record the workflow runs against.
 * @param string $entity_type   Its entity type.
 * @param array  $context       Trigger context.
 * @return array The action's row, or ok, error and exception when it threw.
 */
function mankai_portal_automation_run_action_guarded( $legacy_action, $entity_id, $entity_type, $context ) {
	try {
		return mankai_portal_automation_run_single_action( $legacy_action, $entity_id, $entity_type, $context );
	} catch ( \Throwable $action_e ) {
		mankai_log(
			sprintf(
				'Mankai CRM: workflow action "%s" threw %s for %s #%d: %s',
				sanitize_key( (string) ( $legacy_action['type'] ?? '' ) ),
				get_class( $action_e ),
				sanitize_key( (string) $entity_type ),
				absint( $entity_id ),
				$action_e->getMessage()
			)
		);
		return array(
			'ok'        => false,
			'error'     => $action_e->getMessage(),
			'exception' => get_class( $action_e ),
		);
	}
}

/**
 * Appends this run to the record's workflow log.
 *
 * @param array       $workflow      Workflow array.
 * @param int         $entity_id     The record the workflow ran against.
 * @param string|null $start_node_id Node the run resumed from, or null.
 * @param array       $results       The run-log row of each action that ran.
 * @return void
 */
function mankai_portal_automation_log_run( $workflow, $entity_id, $start_node_id, $results ) {
	$trigger_type = mankai_portal_automation_get_workflow_trigger_type( $workflow );

	$log   = get_post_meta( $entity_id, '_mankai_workflow_log', true );
	$log   = is_array( $log ) ? $log : array();
	$log[] = array(
		'workflow_id'    => $workflow['id'],
		'workflow_title' => $workflow['title'] ?? '',
		'trigger_type'   => $trigger_type ? $trigger_type : 'manual',
		'executed_at'    => current_time( 'mysql' ),
		'start_node_id'  => $start_node_id,
		'results'        => $results,
	);
	update_post_meta( $entity_id, '_mankai_workflow_log', $log );
}

/**
 * Counts the actions of a run that reported failure.
 *
 * Audit B5-12: a run used to return ok:true unconditionally, so a workflow whose every action
 * failed - an email that never sent, an unknown action type, a status change refused - still
 * reported success to the staff member who ran it. Each action already records its own
 * 'success' flag; they are aggregated instead of ignored.
 *
 * @param array $results The run-log row of each action that ran.
 * @return int Rows with a `success` flag that is empty.
 */
function mankai_portal_automation_count_failed_steps( $results ) {
	$failed = 0;
	foreach ( $results as $result_row ) {
		if ( is_array( $result_row ) && array_key_exists( 'success', $result_row ) && empty( $result_row['success'] ) ) {
			++$failed;
		}
	}
	return $failed;
}
