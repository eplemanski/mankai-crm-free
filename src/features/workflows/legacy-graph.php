<?php
/**
 * The nodes and edges of a legacy flat workflow, built one piece at a time.
 *
 * The converter in domain.php, mankai_portal_wf_convert_legacy_to_graph(), lays them out in a
 * column: the trigger, a condition when the workflow has usable rules, then each action.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the trigger node of a legacy workflow.
 *
 * @param array $wf Legacy workflow array.
 * @param int   $y  Vertical position of the node.
 * @return array The trigger node.
 */
function mankai_portal_wf_legacy_trigger_node( $wf, $y ) {
	$trigger     = is_array( $wf['trigger'] ?? null ) ? $wf['trigger'] : array();
	$trigger_cfg = is_array( $trigger['config'] ?? null ) ? $trigger['config'] : array(
		'days'       => 0,
		'date_field' => '',
	);

	$trigger_id = mankai_portal_wf_generate_node_id();
	return array(
		'id'       => $trigger_id,
		'type'     => 'trigger',
		'position' => array(
			'x' => 300,
			'y' => $y,
		),
		'data'     => array(
			'trigger_type' => $trigger['type'] ?? '',
			'config'       => $trigger_cfg,
		),
	);
}

/**
 * Returns whether a legacy workflow's conditions hold at least one rule with a field and an operator.
 *
 * @param mixed $conditions The legacy `conditions` value.
 * @return bool
 */
function mankai_portal_wf_legacy_has_condition_rules( $conditions ) {
	if ( empty( $conditions['rules'] ) || ! is_array( $conditions['rules'] ) ) {
		return false;
	}
	foreach ( $conditions['rules'] as $r ) {
		if ( is_array( $r ) && ! empty( $r['field'] ) && ! empty( $r['operator'] ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Builds the condition node of a legacy workflow.
 *
 * @param array $conditions The legacy `conditions` value, with a match mode and rules.
 * @param int   $y          Vertical position of the node.
 * @return array The condition node.
 */
function mankai_portal_wf_legacy_condition_node( $conditions, $y ) {
	$cond_id = mankai_portal_wf_generate_node_id();
	return array(
		'id'       => $cond_id,
		'type'     => 'condition',
		'position' => array(
			'x' => 300,
			'y' => $y,
		),
		'data'     => array(
			'match' => $conditions['match'] ?? 'all',
			'rules' => $conditions['rules'],
		),
	);
}

/**
 * Builds the action node for one legacy action.
 *
 * @param array $a Legacy action: `type` becomes `action_type`.
 * @param int   $y Vertical position of the node.
 * @return array The action node.
 */
function mankai_portal_wf_legacy_action_node( $a, $y ) {
	$action_id                  = mankai_portal_wf_generate_node_id();
	$action_data                = $a;
	$action_data['action_type'] = $a['type'];
	unset( $action_data['type'] );

	return array(
		'id'       => $action_id,
		'type'     => 'action',
		'position' => array(
			'x' => 300,
			'y' => $y,
		),
		'data'     => $action_data,
	);
}

/**
 * Builds the edge joining two nodes of a legacy workflow's graph.
 *
 * @param string $source Id of the node the edge leaves.
 * @param string $target Id of the node it enters.
 * @param string $handle Output handle it leaves by.
 * @return array The edge.
 */
function mankai_portal_wf_legacy_edge( $source, $target, $handle ) {
	return array(
		'id'            => mankai_portal_wf_generate_edge_id(),
		'source'        => $source,
		'target'        => $target,
		'source_handle' => $handle,
		'target_handle' => 'in',
	);
}
