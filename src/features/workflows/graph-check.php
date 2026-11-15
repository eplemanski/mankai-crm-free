<?php
/**
 * What a workflow still needs before it can run, said in plain words.
 *
 * The engine starts at the first trigger and walks its connections (execute-graph.php): a trigger and an action
 * lead on from the dot underneath, a condition from its Yes or No dot. So a workflow can run when it has a
 * trigger, the trigger leads to at least one action, and every action it reaches has the one thing that action
 * cannot do without (the email to send, the status to set, ...). Turning a workflow on from the list
 * (list-manage.php) and saving one in a builder both refuse a workflow that cannot run, saying what is missing.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the workflow still needs before it can run, or '' when it can run.
 *
 * @param array $nodes Builder nodes (sanitized here).
 * @param array $edges Builder edges (sanitized here).
 * @return string
 */
function mankai_portal_wf_missing( $nodes, $edges ) {
	$nodes   = mankai_portal_wf_sanitize_nodes( $nodes );
	$edges   = mankai_portal_wf_sanitize_edges( $edges );
	$trigger = null;
	$actions = 0;
	foreach ( $nodes as $n ) {
		if ( null === $trigger && 'trigger' === $n['type'] ) {
			$trigger = $n;
		}
		$actions += ( 'action' === $n['type'] ) ? 1 : 0;
	}
	if ( null === $trigger ) {
		return __( 'Add a trigger with "+ Trigger": it is what starts the workflow.', 'mankai-crm' );
	}
	if ( 0 === $actions ) {
		return __( 'Add a step with "+ Action": it is what the workflow does.', 'mankai-crm' );
	}

	$reached = mankai_portal_wf_reached_actions( $nodes, $edges, $trigger['id'] );
	if ( array() === $reached ) {
		return __( 'Connect the trigger to an action: drag from the dot under one step to the dot on top of the next.', 'mankai-crm' );
	}
	foreach ( $reached as $action ) {
		$need = mankai_portal_wf_action_missing( $action['data'] );
		if ( '' !== $need ) {
			return $need;
		}
	}
	return '';
}

/**
 * The action nodes a run from the trigger can reach, in walking order.
 *
 * @param array  $nodes      Sanitized nodes.
 * @param array  $edges      Sanitized edges.
 * @param string $trigger_id The trigger's node id.
 * @return array<int, array>
 */
function mankai_portal_wf_reached_actions( $nodes, $edges, $trigger_id ) {
	$by_id = array();
	foreach ( $nodes as $n ) {
		$by_id[ $n['id'] ] = $n;
	}
	$next = array();
	foreach ( $edges as $e ) {
		$next[ $e['source'] ][] = $e['target'];
	}

	$reached = array();
	$seen    = array();
	$queue   = array( $trigger_id );
	while ( array() !== $queue ) {
		$id = array_shift( $queue );
		if ( isset( $seen[ $id ] ) || ! isset( $by_id[ $id ] ) ) {
			continue;
		}
		$seen[ $id ] = true;
		if ( 'action' === $by_id[ $id ]['type'] ) {
			$reached[] = $by_id[ $id ];
		}
		foreach ( $next[ $id ] ?? array() as $target ) {
			$queue[] = $target;
		}
	}
	return $reached;
}

/**
 * The one thing an action step cannot run without, as a sentence, or '' when it has it.
 *
 * @param array $data Sanitized action data.
 * @return string
 */
function mankai_portal_wf_action_missing( $data ) {
	$type  = (string) ( $data['action_type'] ?? '' );
	$types = mankai_portal_wf_get_action_types();
	if ( '' === $type || ! isset( $types[ $type ] ) ) {
		return __( 'Choose what each action step does.', 'mankai-crm' );
	}
	$needs = array(
		'send_email'         => array( 'event_key', __( 'the email to send', 'mankai-crm' ) ),
		'send_message'       => array( 'message', __( 'the message to post', 'mankai-crm' ) ),
		'change_status'      => array( 'status', __( 'the new status', 'mankai-crm' ) ),
		'send_questionnaire' => array( 'form_id', __( 'the questionnaire to send', 'mankai-crm' ) ),
		'set_meta_field'     => array( 'field', __( 'the field to set', 'mankai-crm' ) ),
		'fire_webhook'       => array( 'url', __( 'the web address to send to', 'mankai-crm' ) ),
		'send_document'      => array( 'template_id', __( 'the document to send', 'mankai-crm' ) ),
	);
	if ( ! isset( $needs[ $type ] ) || '' !== trim( (string) ( $data[ $needs[ $type ][0] ] ?? '' ) ) ) {
		return '';
	}
	/* translators: 1: an action's name, e.g. "Send Email"; 2: what it needs, e.g. "the email to send". */
	return sprintf( __( 'Choose %2$s in the "%1$s" step.', 'mankai-crm' ), $types[ $type ], $needs[ $type ][1] );
}
