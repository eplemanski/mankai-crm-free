<?php
/**
 * Workflow domain layer (CPT-backed with DAG node/edge model).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/run-picker-script.php';
require_once __DIR__ . '/legacy-graph.php';
require_once __DIR__ . '/graph-check.php';
require_once __DIR__ . '/delete-undo.php';
require_once __DIR__ . '/list-manage.php';

if ( ! defined( 'MANKAI_PORTAL_OPT_WORKFLOWS' ) ) {
	define( 'MANKAI_PORTAL_OPT_WORKFLOWS', 'mankai_portal_workflows' );
}

// ─── CPT-backed CRUD ────────────────────────────────────────

/**
 * Build a workflow array from a CPT post (same shape as legacy + nodes/edges).
 *
 * @param WP_Post $post Post object.
 * @return array Workflow array.
 */
function mankai_portal_wf_post_to_array( $post ) {
	$post_type = defined( 'MANKAI_PORTAL_WF_POST_TYPE' ) ? MANKAI_PORTAL_WF_POST_TYPE : 'mankai_crm_workflow';
	if ( ! $post || $post->post_type !== $post_type ) {
		return array();
	}

	$nodes_raw    = get_post_meta( $post->ID, '_mankai_wf_nodes', true );
	$edges_raw    = get_post_meta( $post->ID, '_mankai_wf_edges', true );
	$settings_raw = get_post_meta( $post->ID, '_mankai_wf_settings', true );
	$legacy_id    = get_post_meta( $post->ID, '_mankai_wf_legacy_id', true );

	$nodes    = is_string( $nodes_raw ) && '' !== $nodes_raw ? json_decode( $nodes_raw, true ) : array();
	$edges    = is_string( $edges_raw ) && '' !== $edges_raw ? json_decode( $edges_raw, true ) : array();
	$settings = is_string( $settings_raw ) && '' !== $settings_raw ? json_decode( $settings_raw, true ) : array();

	if ( ! is_array( $nodes ) ) {
		$nodes = array();
	}
	if ( ! is_array( $edges ) ) {
		$edges = array();
	}
	if ( ! is_array( $settings ) ) {
		$settings = array();
	}
	// A saved send_comm_reply reads (and runs, and saves) as "Send a message".
	$nodes = function_exists( 'mankai_portal_wf_messages_upgrade_nodes' ) ? mankai_portal_wf_messages_upgrade_nodes( $nodes ) : $nodes;

	$legacy = mankai_portal_wf_flatten_to_legacy( $nodes, $edges );

	$wf = array(
		'id'          => $legacy_id ? $legacy_id : (string) $post->ID,
		'post_id'     => $post->ID,
		'title'       => $post->post_title,
		'description' => $post->post_content,
		'enabled'     => 'publish' === $post->post_status,
		'scope'       => $settings['scope'] ?? 'both',
		'trigger'     => $legacy['trigger'],
		'conditions'  => $legacy['conditions'],
		'actions'     => $legacy['actions'],
		'nodes'       => $nodes,
		'edges'       => $edges,
		'created_at'  => $post->post_date,
		'updated_at'  => $post->post_modified,
	);

	if ( ! empty( $settings['_system'] ) ) {
		$wf['_system']    = true;
		$wf['_event_key'] = $settings['_event_key'] ?? '';
	}

	return $wf;
}

/**
 * Get all workflows.
 *
 * @return array[] List of workflow arrays.
 */
function mankai_portal_wf_get_all() {
	$post_type = defined( 'MANKAI_PORTAL_WF_POST_TYPE' ) ? MANKAI_PORTAL_WF_POST_TYPE : 'mankai_crm_workflow';

	if ( ! post_type_exists( $post_type ) ) {
		return array();
	}

	// SCALE-002: page until exhausted instead of a silent 500-row cap that
	// made later automations invisible to matching/cron. The absolute safety
	// ceiling is generous, filterable, and LOGGED when reached.
	$per_page  = 200;
	$max_total = max( $per_page, (int) apply_filters( 'mankai_portal_wf_get_all_max', 5000 ) );
	$out       = array();
	$paged     = 1;

	do {
		$q = new WP_Query(
			array(
				'post_type'      => $post_type,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => $per_page,
				'paged'          => $paged,
				'orderby'        => 'date',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);

		foreach ( $q->posts as $post ) {
			$wf = mankai_portal_wf_post_to_array( $post );
			if ( ! empty( $wf ) ) {
				$out[] = $wf;
			}
		}

		$got = count( $q->posts );
		++$paged;

		if ( count( $out ) >= $max_total ) {
			mankai_log( sprintf( 'Mankai CRM: mankai_portal_wf_get_all() reached its %d-workflow safety ceiling; raise mankai_portal_wf_get_all_max if this site genuinely has more automations.', $max_total ) );
			break;
		}
	} while ( $got === $per_page );

	return $out;
}

/**
 * Get a single workflow by ID (post ID, legacy string ID, or system ID).
 *
 * @param string|int $workflow_id Workflow identifier.
 * @return array|null Workflow array or null.
 */
function mankai_portal_wf_get( $workflow_id ) {
	$workflow_id = trim( (string) $workflow_id );
	if ( '' === $workflow_id ) {
		return null;
	}

	$post_type = defined( 'MANKAI_PORTAL_WF_POST_TYPE' ) ? MANKAI_PORTAL_WF_POST_TYPE : 'mankai_crm_workflow';

	if ( ctype_digit( $workflow_id ) ) {
		$post = get_post( (int) $workflow_id );
		if ( $post && $post->post_type === $post_type && 'trash' !== $post->post_status ) { // A deleted workflow waiting out its Undo window (delete-undo.php) is gone to every reader.
			return mankai_portal_wf_post_to_array( $post );
		}
	}

	$q = new WP_Query(
		array(
			'post_type'      => $post_type,
			'post_status'    => array( 'publish', 'draft' ),
			'posts_per_page' => 1,
			'meta_key'       => '_mankai_wf_legacy_id',
			'meta_value'     => strtolower( $workflow_id ),
			'no_found_rows'  => true,
		)
	);

	if ( ! empty( $q->posts ) ) {
		return mankai_portal_wf_post_to_array( $q->posts[0] );
	}

	return null;
}

/**
 * Save (insert or update) a single workflow.
 *
 * @param array $data Workflow data with optional 'post_id' for update.
 * @return int|WP_Error Post ID on success.
 */
function mankai_portal_wf_save( $data ) {
	$post_type = defined( 'MANKAI_PORTAL_WF_POST_TYPE' ) ? MANKAI_PORTAL_WF_POST_TYPE : 'mankai_crm_workflow';
	$post_id   = ! empty( $data['post_id'] ) ? absint( $data['post_id'] ) : 0;

	$post_data = array(
		'post_type'    => $post_type,
		'post_title'   => sanitize_text_field( (string) ( $data['title'] ?? '' ) ),
		'post_content' => sanitize_text_field( (string) ( $data['description'] ?? '' ) ),
		'post_status'  => ! empty( $data['enabled'] ) ? 'publish' : 'draft',
	);

	if ( $post_id ) {
		$post_data['ID'] = $post_id;
		$result          = wp_update_post( $post_data, true );
	} else {
		$result = wp_insert_post( $post_data, true );
	}

	if ( is_wp_error( $result ) ) {
		return $result;
	}

	$post_id = (int) $result;

	$nodes = isset( $data['nodes'] ) && is_array( $data['nodes'] ) ? $data['nodes'] : array();
	$edges = isset( $data['edges'] ) && is_array( $data['edges'] ) ? $data['edges'] : array();

	$sanitized_nodes = mankai_portal_wf_sanitize_nodes( $nodes );
	$sanitized_edges = mankai_portal_wf_sanitize_edges( $edges );

	update_post_meta( $post_id, '_mankai_wf_nodes', wp_slash( wp_json_encode( $sanitized_nodes ) ) ); // Slashed: update_post_meta() unslashes, which turned \u00e9 into u00e9.
	update_post_meta( $post_id, '_mankai_wf_edges', wp_slash( wp_json_encode( $sanitized_edges ) ) );

	$settings = array(
		'scope' => in_array( ( $data['scope'] ?? 'both' ), array( 'session', 'both' ), true ) ? $data['scope'] : 'both',
	);
	if ( ! empty( $data['_system'] ) ) {
		$settings['_system']    = true;
		$settings['_event_key'] = sanitize_key( (string) ( $data['_event_key'] ?? '' ) );
	}
	update_post_meta( $post_id, '_mankai_wf_settings', wp_slash( wp_json_encode( $settings ) ) );

	if ( ! empty( $data['id'] ) && ! ctype_digit( (string) $data['id'] ) ) {
		update_post_meta( $post_id, '_mankai_wf_legacy_id', sanitize_key( (string) $data['id'] ) );
	}

	return $post_id;
}

/**
 * Delete a workflow by post ID or legacy ID.
 *
 * @param string|int $workflow_id Workflow identifier.
 * @return bool
 */
function mankai_portal_wf_delete( $workflow_id ) {
	$wf = mankai_portal_wf_get( $workflow_id );
	if ( ! $wf || empty( $wf['post_id'] ) ) {
		return false;
	}
	return (bool) wp_delete_post( $wf['post_id'], true );
}

// ─── Node / edge sanitizers ─────────────────────────────────

/**
 * Sanitizes workflow nodes to id, type, position, and data.
 *
 * @param mixed $nodes Raw node list.
 * @return array Sanitized nodes.
 */
function mankai_portal_wf_sanitize_nodes( $nodes ) {
	$out = array();
	if ( ! is_array( $nodes ) ) {
		return $out;
	}
	foreach ( $nodes as $n ) {
		if ( ! is_array( $n ) ) {
			continue;
		}
		$id   = sanitize_key( (string) ( $n['id'] ?? '' ) );
		$type = sanitize_key( (string) ( $n['type'] ?? '' ) );
		if ( ! $id || ! in_array( $type, array( 'trigger', 'condition', 'action' ), true ) ) {
			continue;
		}
		$pos            = array(
			'x' => isset( $n['position']['x'] ) ? (float) $n['position']['x'] : 0,
			'y' => isset( $n['position']['y'] ) ? (float) $n['position']['y'] : 0,
		);
		$data           = is_array( $n['data'] ?? null ) ? $n['data'] : array();
		$sanitized_data = mankai_portal_wf_sanitize_node_data( $type, $data );

		$out[] = array(
			'id'       => $id,
			'type'     => $type,
			'position' => $pos,
			'data'     => $sanitized_data,
		);
	}
	return $out;
}

/**
 * Sanitizes one node's data for its type.
 *
 * @param string $type Node type: trigger, condition, or action.
 * @param array  $data Raw node data for that type.
 * @return array Sanitized data for the node.
 */
function mankai_portal_wf_sanitize_node_data( $type, $data ) {
	switch ( $type ) {
		case 'trigger':
			$cfg = is_array( $data['config'] ?? null ) ? $data['config'] : array();
			return array(
				'trigger_type' => sanitize_key( (string) ( $data['trigger_type'] ?? '' ) ),
				'config'       => array(
					'days'       => absint( $cfg['days'] ?? 0 ),
					'date_field' => sanitize_key( $cfg['date_field'] ?? '' ),
				),
			);

		case 'condition':
			$match = in_array( ( $data['match'] ?? 'all' ), array( 'all', 'any' ), true ) ? $data['match'] : 'all';
			$rules = array();
			if ( ! empty( $data['rules'] ) && is_array( $data['rules'] ) ) {
				foreach ( $data['rules'] as $rule ) {
					if ( ! is_array( $rule ) ) {
						continue;
					}
					$field    = sanitize_key( (string) ( $rule['field'] ?? '' ) );
					$operator = sanitize_key( (string) ( $rule['operator'] ?? '' ) );
					if ( '' === $field && '' === $operator ) {
						continue;
					}
					$rules[] = array(
						'field'    => $field,
						'operator' => $operator,
						'value'    => sanitize_text_field( (string) ( $rule['value'] ?? '' ) ),
					);
				}
			}
			return array(
				'match' => $match,
				'rules' => $rules,
			);

		case 'action':
			$action_data = mankai_portal_wf_sanitize_action_data( $data );
			return $action_data;

		default:
			return array();
	}
}

/**
 * One action node's data as stored: its type, its delay, and the fields that
 * type uses. Anything else is dropped.
 *
 * @param array $data Action node data from the builder.
 * @return array
 */
function mankai_portal_wf_sanitize_action_data( $data ) {
	$action_type = sanitize_key( (string) ( $data['action_type'] ?? '' ) );
	$out         = array(
		'action_type'   => $action_type,
		'delay_minutes' => absint( $data['delay_minutes'] ?? 0 ),
	);

	switch ( $action_type ) {
		case 'send_update':
			$out['title']   = sanitize_text_field( (string) ( $data['title'] ?? '' ) );
			$out['message'] = wp_kses_post( (string) ( $data['message'] ?? '' ) );
			break;
		case 'send_email':
			$out['event_key'] = sanitize_key( (string) ( $data['event_key'] ?? '' ) );
			break;
		case 'send_comm_reply': // Saved before Messages: "Send a message" now (messages-actions.php).
		case 'send_message':
			$out['action_type'] = 'send_message';
			$out['message']     = sanitize_textarea_field( (string) ( $data['message'] ?? '' ) );
			break;
		case 'change_status':
			$out['status'] = sanitize_key( (string) ( $data['status'] ?? '' ) );
			break;
		case 'create_action_item':
			$out['title']       = sanitize_text_field( (string) ( $data['title'] ?? '' ) );
			$out['description'] = wp_kses_post( (string) ( $data['description'] ?? '' ) );
			$out['due_days']    = absint( $data['due_days'] ?? 0 );
			break;
		case 'notify_admin':
			$out['subject'] = sanitize_text_field( (string) ( $data['subject'] ?? '' ) );
			$out['message'] = wp_kses_post( (string) ( $data['message'] ?? '' ) );
			break;
		case 'send_questionnaire':
			$out['form_id'] = sanitize_key( (string) ( $data['form_id'] ?? '' ) );
			break;
		case 'set_meta_field':
			$out['field'] = sanitize_key( (string) ( $data['field'] ?? '' ) );
			$out['value'] = sanitize_text_field( (string) ( $data['value'] ?? '' ) );
			break;
		case 'wait_delay':
			$out['wait_minutes'] = absint( $data['wait_minutes'] ?? $data['delay_minutes'] ?? 0 );
			break;
		case 'fire_webhook':
			$out['url'] = esc_url_raw( (string) ( $data['url'] ?? '' ) );
			break;
		case 'send_document':
			$out['template_id'] = sanitize_text_field( (string) ( $data['template_id'] ?? '' ) );
			break;
	}
	// A step another module adds (Pro's API steps) keeps its own fields through this filter.
	return apply_filters( 'mankai_portal_wf_action_data', $out, $action_type, $data );
}

/**
 * Sanitizes workflow edges to id, source, target, and handles.
 *
 * @param mixed $edges Raw edge list.
 * @return array Sanitized edges.
 */
function mankai_portal_wf_sanitize_edges( $edges ) {
	$out = array();
	if ( ! is_array( $edges ) ) {
		return $out;
	}
	foreach ( $edges as $e ) {
		if ( ! is_array( $e ) ) {
			continue;
		}
		$id     = sanitize_key( (string) ( $e['id'] ?? '' ) );
		$source = sanitize_key( (string) ( $e['source'] ?? '' ) );
		$target = sanitize_key( (string) ( $e['target'] ?? '' ) );
		if ( ! $id || ! $source || ! $target || $source === $target ) {
			continue;
		}
		$out[] = array(
			'id'            => $id,
			'source'        => $source,
			'target'        => $target,
			'source_handle' => sanitize_key( (string) ( $e['source_handle'] ?? 'out' ) ),
			'target_handle' => sanitize_key( (string) ( $e['target_handle'] ?? 'in' ) ),
		);
	}
	return $out;
}

// ─── Legacy backward-compat bridge ──────────────────────────

/**
 * Flatten a DAG (nodes + edges) back to the legacy trigger/conditions/actions
 * shape so downstream code that reads $wf['trigger'], $wf['actions'], etc.
 * still works without changes.
 *
 * @param array $nodes Nodes array.
 * @param array $edges Edges array.
 * @return array{trigger:array, conditions:array, actions:array}
 */
function mankai_portal_wf_flatten_to_legacy( $nodes, $edges ) {
	$trigger    = array(
		'type'   => '',
		'config' => array(),
	);
	$conditions = array(
		'match' => 'all',
		'rules' => array(),
	);
	$actions    = array();

	if ( ! is_array( $nodes ) || ! is_array( $edges ) ) {
		return compact( 'trigger', 'conditions', 'actions' );
	}

	$node_map = array();
	foreach ( $nodes as $n ) {
		$node_map[ $n['id'] ] = $n;
	}

	$adj = array();
	foreach ( $edges as $e ) {
		$key           = $e['source'] . ':' . ( $e['source_handle'] ?? 'out' );
		$adj[ $key ][] = $e['target'];
	}

	$trigger_node = null;
	foreach ( $nodes as $n ) {
		if ( 'trigger' === ( $n['type'] ?? '' ) ) {
			$trigger_node = $n;
			break;
		}
	}

	if ( $trigger_node ) {
		$trigger = array(
			'type'   => $trigger_node['data']['trigger_type'] ?? '',
			'config' => $trigger_node['data']['config'] ?? array(),
		);
	}

	if ( ! $trigger_node ) {
		return compact( 'trigger', 'conditions', 'actions' );
	}

	$visited = array();
	$queue   = array( $trigger_node['id'] );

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

		if ( 'condition' === $type ) {
			$conditions   = array(
				'match' => $node['data']['match'] ?? 'all',
				'rules' => $node['data']['rules'] ?? array(),
			);
			$true_targets = $adj[ $current_id . ':true' ] ?? array();
			foreach ( $true_targets as $t ) {
				$queue[] = $t;
			}
		} elseif ( 'action' === $type ) {
			$action         = $node['data'];
			$action['type'] = $action['action_type'] ?? '';
			unset( $action['action_type'] );
			$actions[] = $action;

			$out_targets = $adj[ $current_id . ':out' ] ?? array();
			foreach ( $out_targets as $t ) {
				$queue[] = $t;
			}
		} elseif ( 'trigger' === $type ) {
			$out_targets = $adj[ $current_id . ':out' ] ?? array();
			foreach ( $out_targets as $t ) {
				$queue[] = $t;
			}
		}
	}

	return compact( 'trigger', 'conditions', 'actions' );
}

// Removed (audit A6-48): cp_portal_wf_sanitize() - no references; mankai_portal_wf_save() sanitizes via mankai_portal_wf_sanitize_nodes() / mankai_portal_wf_sanitize_edges().

// ─── Helpers (unchanged) ────────────────────────────────────

/**
 * Workflow entity scope from the Sessions module.
 *
 * Sessions on → session. Off → empty (do not invent a second entity). Does not
 * use portal_mode.
 *
 * @param array{sessions?:bool}|null $mods Optional override for tests.
 * @return string 'session' or ''.
 */
function mankai_portal_wf_scope_from_modules( $mods = null ) {
	if ( is_array( $mods ) ) {
		$sessions = ! empty( $mods['sessions'] );
	} elseif ( function_exists( 'mankai_portal_module_enabled' ) ) {
		$sessions = (bool) mankai_portal_module_enabled( 'sessions' );
	} else {
		$sessions = false;
	}

	return $sessions ? 'session' : '';
}

/**
 * Stored workflow scope for the current studio (modules, not portal_mode).
 *
 * @return string 'session' or ''.
 */
function mankai_portal_wf_scope_for_current_portal_mode() {
	return mankai_portal_wf_scope_from_modules();
}

/**
 * Map a leftover identity to a workflow scope. Sessions is the only entity.
 *
 * @param string $mode Unused (kept for signature BC).
 * @return string Always 'session'.
 */
function mankai_portal_wf_scope_from_legacy_mode( $mode ) {
	unset( $mode );
	return 'session';
}

/**
 * Whether an item scoped session|both is visible under the active module scope.
 *
 * Empty item scope is treated as both. Empty active scope (Sessions off) allows
 * nothing. Items still scoped `project` never show.
 *
 * @param string $item_scope   session|both|''.
 * @param string $active_scope session|'' from mankai_portal_wf_scope_from_modules().
 * @return bool
 */
function mankai_portal_wf_scope_allows( $item_scope, $active_scope ) {
	$item   = sanitize_key( (string) $item_scope );
	$active = sanitize_key( (string) $active_scope );
	if ( 'session' !== $active ) {
		return false;
	}
	return '' === $item || 'both' === $item || 'session' === $item;
}

/**
 * Checks whether a workflow is a system workflow.
 *
 * @param array $wf Workflow array.
 * @return bool True when the workflow is marked system.
 */
function mankai_portal_wf_is_system( $wf ) {
	return ! empty( $wf['_system'] );
}

/**
 * Custom (non-system) workflows available for manual run.
 *
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_wf_get_custom() {
	$all = function_exists( 'mankai_portal_wf_get_all' ) ? mankai_portal_wf_get_all() : array();
	if ( empty( $all ) ) {
		return array();
	}
	$out = array();
	foreach ( $all as $wf ) {
		if ( mankai_portal_wf_is_system( $wf ) ) {
			continue;
		}
		$out[] = $wf;
	}
	return $out;
}

/**
 * Searchable radio-card picker for Run custom workflow (session + project embeds).
 *
 * @param array<int, array<string, mixed>> $workflows Custom workflows.
 * @param array<string, string>            $args      rid, hidden_id, radio_name.
 */
function mankai_portal_render_workflow_run_picker( $workflows, $args = array() ) {
	$workflows  = is_array( $workflows ) ? $workflows : array();
	$args       = is_array( $args ) ? $args : array();
	$rid        = sanitize_html_class( (string) ( $args['rid'] ?? 'cp-sv-wf' ) );
	$hidden_id  = sanitize_html_class( (string) ( $args['hidden_id'] ?? 'cp-sv-wf-select' ) );
	$radio_name = sanitize_key( (string) ( $args['radio_name'] ?? 'cp_sv_wf' ) );
	if ( '' === $rid ) {
		$rid = 'cp-sv-wf';
	}
	if ( '' === $hidden_id ) {
		$hidden_id = 'cp-sv-wf-select';
	}
	if ( '' === $radio_name ) {
		$radio_name = 'cp_sv_wf';
	}

	echo '<input type="hidden" id="' . esc_attr( $hidden_id ) . '" value="" />';
	echo '<div class="cp-sv-q-attach-picker" data-cp-wf-picker="' . esc_attr( $rid ) . '" data-cp-wf-hidden="' . esc_attr( $hidden_id ) . '">';
	echo '<input id="' . esc_attr( $rid ) . '-search" class="cp-sv-q-attach-search" type="search" placeholder="' . esc_attr__( 'Search workflows…', 'mankai-crm' ) . '" autocomplete="off" aria-label="' . esc_attr__( 'Search workflows', 'mankai-crm' ) . '" />';
	echo '<div class="cp-sv-q-attach-list" role="radiogroup" aria-label="' . esc_attr__( 'Custom workflows', 'mankai-crm' ) . '">';
	foreach ( $workflows as $i => $wf ) {
		if ( ! is_array( $wf ) ) {
			continue;
		}
		$wf_id = (string) ( $wf['id'] ?? '' );
		if ( '' === $wf_id ) {
			continue;
		}
		$title = trim( (string) ( $wf['title'] ?? '' ) );
		if ( '' === $title ) {
			$title = __( 'Untitled', 'mankai-crm' );
		}
		$act_count = count( $wf['actions'] ?? array() );
		$hint      = sprintf(
			/* translators: %d: number of workflow actions */
			_n( '%d action', '%d actions', $act_count, 'mankai-crm' ),
			$act_count
		);
		$desc = function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( (string) ( $wf['description'] ?? '' ) ) : (string) ( $wf['description'] ?? '' );
		$hay  = strtolower( trim( $title . ' ' . $hint . ' ' . $wf_id . ' ' . $desc ) );
		$oid  = $rid . '-opt-' . sanitize_html_class( $wf_id );
		if ( $oid === $rid . '-opt-' ) {
			$oid = $rid . '-opt-' . (string) $i;
		}
		echo '<label class="cp-sv-q-attach-opt" for="' . esc_attr( $oid ) . '" data-search="' . esc_attr( $hay ) . '">';
		echo '<input id="' . esc_attr( $oid ) . '" class="cp-sv-q-attach-opt__input cp-wf-panel__radio" type="radio" name="' . esc_attr( $radio_name ) . '" value="' . esc_attr( $wf_id ) . '" />';
		echo '<span class="cp-sv-q-attach-opt__mark" aria-hidden="true"></span>';
		echo '<span class="cp-sv-q-attach-opt__body">';
		echo '<span class="cp-sv-q-attach-opt__title">' . esc_html( $title ) . '</span>';
		echo '<span class="cp-sv-q-attach-opt__hint">' . esc_html( $hint ) . '</span>';
		echo '</span></label>';
	}
	echo '</div>';
	echo '<p class="cp-sv-q-attach-none" hidden>' . esc_html__( 'No workflows match.', 'mankai-crm' ) . '</p>';
	echo '</div>';

	mankai_portal_print_workflow_run_picker_script();
}

/**
 * Shared inner chrome for the Run custom workflow side panel.
 *
 * @param array<int, array<string, mixed>> $workflows Custom workflows.
 * @param array<string, string>            $args      lede, rid, hidden_id, radio_name, result_id, apply_id.
 */
function mankai_portal_render_workflow_run_panel_inner( $workflows, $args = array() ) {
	$args      = is_array( $args ) ? $args : array();
	$lede      = (string) ( $args['lede'] ?? '' );
	$result_id = sanitize_html_class( (string) ( $args['result_id'] ?? 'cp-sv-wf-result' ) );
	$apply_id  = sanitize_html_class( (string) ( $args['apply_id'] ?? 'cp-sv-wf-modal-apply' ) );
	if ( '' === $result_id ) {
		$result_id = 'cp-sv-wf-result';
	}
	if ( '' === $apply_id ) {
		$apply_id = 'cp-sv-wf-modal-apply';
	}

	echo '<div class="cp-entity-panel-embed cp-entity-panel-embed--workflow-picker">';
	echo '<div class="cp-ep-workflow-picker-panel">';
	echo '<div class="cp-pu-update-shell cp-pu-update-shell--embed">';
	if ( '' !== $lede ) {
		echo '<p class="cp-ep-panel-lede cp-wf-panel__lede">' . esc_html( $lede ) . '</p>';
	}
	mankai_portal_render_workflow_run_picker( $workflows, $args );
	echo '<div class="cp-wf-panel__result cp-wf-panel__result--hidden" id="' . esc_attr( $result_id ) . '" role="status" aria-live="polite"></div>';
	echo '<div class="cp-wf-panel__footer cp-ep-panel-footer">';
	echo '<button type="button" class="crm-btn crm-btn--primary" id="' . esc_attr( $apply_id ) . '">' . esc_html__( 'Run custom workflow', 'mankai-crm' ) . '</button>';
	echo '</div>';
	echo '</div></div></div>';
}

/**
 * The actions the builder offers, as key => label.
 *
 * @param string $mode Scope the studio works in (a legacy portal mode is mapped); '' for every action.
 * @return array<string,string>
 */
function mankai_portal_wf_get_action_types( $mode = '' ) {
	// Each action: its label, and the scope it needs ('' for any). Other modules add steps through the filter.
	$all = array(
		'send_update'        => array( __( 'Send Update', 'mankai-crm' ), 'session' ),
		'send_email'         => array( __( 'Send Email', 'mankai-crm' ), '' ),
		'send_message'       => array( __( 'Send a message (Messages)', 'mankai-crm' ), '' ),
		'change_status'      => array( __( 'Change Status', 'mankai-crm' ), '' ),
		'create_action_item' => array( __( 'Request from client', 'mankai-crm' ), '' ),
		'notify_admin'       => array( __( 'Notify Admin', 'mankai-crm' ), '' ),
		'send_questionnaire' => array( __( 'Send Questionnaire', 'mankai-crm' ), 'session' ),
		'set_meta_field'     => array( __( 'Set Meta Field', 'mankai-crm' ), '' ),
		'wait_delay'         => array( __( 'Wait / Delay', 'mankai-crm' ), '' ),
		'fire_webhook'       => array( __( 'Send Webhook', 'mankai-crm' ), '' ),
		'send_document'      => array( __( 'Send Document / Contract', 'mankai-crm' ), '' ),
	);
	$all = apply_filters( 'mankai_portal_wf_action_type_defs', $all );
	if ( ! $mode ) {
		$flat = array();
		foreach ( $all as $k => $v ) {
			$flat[ $k ] = $v[0];
		}
		return $flat;
	}

	$active = sanitize_key( (string) $mode );
	if ( in_array( $active, array( 'photographer', 'developer' ), true ) ) {
		$active = mankai_portal_wf_scope_from_legacy_mode( $active );
	}

	$filtered = array();
	foreach ( $all as $k => $v ) {
		$item_scope = sanitize_key( (string) $v[1] );
		if ( $item_scope && ! mankai_portal_wf_scope_allows( $item_scope, $active ) ) {
			continue;
		}
		$filtered[ $k ] = $v[0];
	}
	return $filtered;
}

// ─── System workflow seeder (CPT-backed) ────────────────────

/**
 * Returns email event keys mapped to workflow trigger types.
 *
 * @return array Map of event key to trigger type.
 */
function mankai_portal_wf_get_system_trigger_map() {
	// Ledger keys installment_paid_in_full / upcoming_payment_reminder / overdue_payment_reminder
	// are sent for sessions and invoices. EMV-01 removed the project_status_change / project_completed /
	// manual_project_update_published / revision_requested_client / revision_requested_admin rows with
	// their templates; their stored trigger types ('project_status_changed', 'project_update_published',
	// 'revision_requested') were never dispatched by the engine anyway.
	return array(
		'booking_confirmed'         => 'session_created',
		'new_document_available'    => 'document_attached',
		'document_signed'           => 'document_signed',
		'gallery_proofs_ready'      => 'gallery_published',
		'gallery_delivered'         => 'gallery_delivered',
		'installment_paid_in_full'  => 'payment_received',
		'upcoming_payment_reminder' => 'payment_reminder',
		'overdue_payment_reminder'  => 'payment_overdue',
		'quote_sent'                => 'quote_sent',
		'quote_changes_requested'   => 'quote_changes_requested',
		'quote_declined'            => 'quote_declined',
		'gift_card_purchased'       => 'gift_card_purchased',
		'gift_card_balance_update'  => 'gift_card_used',
		'payment_receipt'           => 'payment_received',
		'session_status_change'     => 'session_status_changed',
	);
}

/**
 * Build a minimal DAG (trigger node -> action node) for a system workflow.
 *
 * @param string $trigger_type Trigger type key.
 * @param string $event_key    Email event key for the send_email action.
 * @return array{nodes:array, edges:array}
 */
function mankai_portal_wf_build_system_graph( $trigger_type, $event_key ) {
	$trigger_id = mankai_portal_wf_generate_node_id();
	$action_id  = mankai_portal_wf_generate_node_id();

	$nodes = array(
		array(
			'id'       => $trigger_id,
			'type'     => 'trigger',
			'position' => array(
				'x' => 300,
				'y' => 80,
			),
			'data'     => array(
				'trigger_type' => $trigger_type,
				'config'       => array(
					'days'       => 0,
					'date_field' => '',
				),
			),
		),
		array(
			'id'       => $action_id,
			'type'     => 'action',
			'position' => array(
				'x' => 300,
				'y' => 260,
			),
			'data'     => array(
				'action_type'   => 'send_email',
				'event_key'     => $event_key,
				'delay_minutes' => 0,
			),
		),
	);

	$edges = array(
		array(
			'id'            => mankai_portal_wf_generate_edge_id(),
			'source'        => $trigger_id,
			'target'        => $action_id,
			'source_handle' => 'out',
			'target_handle' => 'in',
		),
	);

	return array(
		'nodes' => $nodes,
		'edges' => $edges,
	);
}

/**
 * Creates missing system workflows from email event definitions.
 *
 * @return bool True when every missing one was created (or none was missing), false when seeding could not run or a save failed.
 */
function mankai_portal_wf_seed_system_workflows() {
	if ( ! function_exists( 'mankai_portal_email_events_get_event_definitions' ) ) {
		return false;
	}

	$post_type = defined( 'MANKAI_PORTAL_WF_POST_TYPE' ) ? MANKAI_PORTAL_WF_POST_TYPE : 'mankai_crm_workflow';
	if ( ! post_type_exists( $post_type ) ) {
		return false;
	}

	$defs        = mankai_portal_email_events_get_event_definitions();
	$trigger_map = mankai_portal_wf_get_system_trigger_map();

	$existing_keys = mankai_portal_wf_existing_system_event_keys( $post_type );
	$all_saved     = true;

	foreach ( $defs as $event_key => $def ) {
		if ( ! empty( $def['_custom'] ) ) {
			continue;
		}
		if ( isset( $existing_keys[ $event_key ] ) ) {
			continue;
		}

		$trigger_type = isset( $trigger_map[ $event_key ] ) ? $trigger_map[ $event_key ] : $event_key;
		$graph        = mankai_portal_wf_build_system_graph( $trigger_type, $event_key );

		$save_result = mankai_portal_wf_save(
			array(
				'id'          => 'sys_' . $event_key,
				'title'       => $def['label'] ?? $event_key,
				'description' => sprintf(
				/* translators: %s: email / event label. */
					__( 'System workflow that sends the "%s" email automatically.', 'mankai-crm' ),
					(string) ( $def['label'] ?? $event_key )
				),
				'enabled'     => true,
				'scope'       => 'both',
				'nodes'       => $graph['nodes'],
				'edges'       => $graph['edges'],
				'_system'     => true,
				'_event_key'  => $event_key,
			)
		);
		if ( is_wp_error( $save_result ) ) {
			$all_saved = false;
			mankai_log( 'Mankai CRM: failed to seed system workflow "' . $event_key . '": ' . $save_result->get_error_message() );
		}
	}

	return $all_saved;
}

// ─── Migration from legacy option to CPT ────────────────────

/**
 * Migrates legacy option workflows onto the workflow post type.
 *
 * @return void
 */
function mankai_portal_wf_maybe_migrate_from_option() {
	$post_type = defined( 'MANKAI_PORTAL_WF_POST_TYPE' ) ? MANKAI_PORTAL_WF_POST_TYPE : 'mankai_crm_workflow';
	if ( ! post_type_exists( $post_type ) ) {
		return;
	}

	$legacy = get_option( MANKAI_PORTAL_OPT_WORKFLOWS, null );
	if ( null === $legacy || ! is_array( $legacy ) || empty( $legacy ) ) {
		return;
	}

	/*
	 * DATA-005: the old early-bail ("any CPT row exists → delete the option")
	 * could permanently discard definitions after a PARTIAL earlier migration.
	 * Instead, rows already present by legacy id are skipped individually and
	 * only fully-migrated sets release the option.
	 */
	$failed = array();

	foreach ( $legacy as $old_wf ) {
		if ( ! is_array( $old_wf ) ) {
			continue;
		}

		// Idempotent retry: skip definitions that already migrated.
		$legacy_id = sanitize_key( (string) ( $old_wf['id'] ?? '' ) );
		if ( '' !== $legacy_id && ! ctype_digit( $legacy_id ) && mankai_portal_wf_get( $legacy_id ) ) {
			continue;
		}

		$graph = mankai_portal_wf_convert_legacy_to_graph( $old_wf );

		$save_data = array(
			'id'          => $old_wf['id'] ?? '',
			'title'       => $old_wf['title'] ?? '',
			'description' => $old_wf['description'] ?? '',
			'enabled'     => ! empty( $old_wf['enabled'] ),
			'scope'       => $old_wf['scope'] ?? 'both',
			'nodes'       => $graph['nodes'],
			'edges'       => $graph['edges'],
		);

		if ( ! empty( $old_wf['_system'] ) ) {
			$save_data['_system']    = true;
			$save_data['_event_key'] = $old_wf['_event_key'] ?? '';
		}

		try {
			$mig_result = mankai_portal_wf_save( function_exists( 'mankai_portal_wf_pause_migrated' ) ? mankai_portal_wf_pause_migrated( $save_data ) : $save_data ); // Held back like the rest where the update paused workflows (paused-at-update.php).
		} catch ( \Throwable $e ) {
			$mig_result = new WP_Error( 'cp_wf_migrate_exception', $e->getMessage() );
		}
		if ( is_wp_error( $mig_result ) ) {
			mankai_log( 'Mankai CRM: failed to migrate workflow "' . ( $old_wf['id'] ?? '?' ) . '": ' . $mig_result->get_error_message() );
			$failed[] = $old_wf;
		}
	}

	/*
	 * DATA-005: the legacy option is the ONLY copy of these definitions, so it
	 * is deleted exclusively after every workflow saved successfully. On
	 * partial failure the unmigrated rows stay in the option (already-migrated
	 * rows are skipped next run by mankai_portal_wf_save's legacy-id dedup), a
	 * versioned backup of the full original set is retained either way, and a
	 * migration report records what happened for support/retry.
	 */
	update_option( MANKAI_PORTAL_OPT_WORKFLOWS . '_migrated_backup', $legacy, false );
	update_option(
		MANKAI_PORTAL_OPT_WORKFLOWS . '_migration_report',
		array(
			'at'       => gmdate( 'Y-m-d H:i:s' ),
			'total'    => count( $legacy ),
			'failed'   => count( $failed ),
			'complete' => empty( $failed ),
		),
		false
	);

	if ( empty( $failed ) ) {
		delete_option( MANKAI_PORTAL_OPT_WORKFLOWS );
	} else {
		update_option( MANKAI_PORTAL_OPT_WORKFLOWS, array_values( $failed ), false );
		mankai_log( sprintf( 'Mankai CRM: workflow migration incomplete — %d of %d definitions retained in the legacy option for retry.', count( $failed ), count( $legacy ) ) );
	}
}

/**
 * Convert a legacy flat workflow to DAG nodes+edges.
 *
 * @param array $wf Legacy workflow array.
 * @return array{nodes:array, edges:array}
 */
function mankai_portal_wf_convert_legacy_to_graph( $wf ) {
	$nodes = array();
	$edges = array();
	$y     = 80;

	$trigger_node = mankai_portal_wf_legacy_trigger_node( $wf, $y );
	$nodes[]      = $trigger_node;

	$last_id     = $trigger_node['id'];
	$last_handle = 'out';
	$y          += 160;

	$conditions = $wf['conditions'] ?? array();
	if ( mankai_portal_wf_legacy_has_condition_rules( $conditions ) ) {
		$cond_node   = mankai_portal_wf_legacy_condition_node( $conditions, $y );
		$nodes[]     = $cond_node;
		$edges[]     = mankai_portal_wf_legacy_edge( $last_id, $cond_node['id'], $last_handle );
		$last_id     = $cond_node['id'];
		$last_handle = 'true';
		$y          += 160;
	}

	$old_actions = $wf['actions'] ?? array();
	if ( is_array( $old_actions ) ) {
		foreach ( $old_actions as $a ) {
			if ( ! is_array( $a ) || empty( $a['type'] ) ) {
				continue;
			}
			$action_node = mankai_portal_wf_legacy_action_node( $a, $y );
			$nodes[]     = $action_node;
			$edges[]     = mankai_portal_wf_legacy_edge( $last_id, $action_node['id'], $last_handle );
			$last_id     = $action_node['id'];
			$last_handle = 'out';
			$y          += 160;
		}
	}

	return array(
		'nodes' => $nodes,
		'edges' => $edges,
	);
}

add_action( 'admin_init', 'mankai_portal_wf_maybe_migrate_from_option', 5 );

// ─── Execute (delegates to automation engine) ───────────────

/**
 * Runs one custom workflow through the automation engine.
 *
 * @param string|int $workflow_id Workflow identifier.
 * @param int        $project_id  Record ID the engine runs against.
 * @return array Result with ok and results.
 */
function mankai_portal_wf_execute( $workflow_id, $project_id ) {
	$project_id = absint( $project_id );
	$wf         = mankai_portal_wf_get( $workflow_id );
	if ( ! $wf || ! $project_id ) {
		return array(
			'ok'      => false,
			'results' => array(),
		);
	}
	if ( ! empty( $wf['_system'] ) ) {
		return array(
			'ok'      => false,
			'results' => array(),
			'message' => __( 'System workflows cannot be manually executed.', 'mankai-crm' ),
		);
	}

	if ( function_exists( 'mankai_portal_automation_execute' ) ) {
		return mankai_portal_automation_execute( $wf, $project_id, 'session', null );
	}

	return array(
		'ok'      => false,
		'results' => array(),
	);
}

// ─── Run stats / activity (unchanged) ───────────────────────

/**
 * Counts workflow runs, last run time, and errors from stored logs.
 *
 * @param int $posts_per_type Maximum posts read per post type.
 * @return array Stats keyed by workflow id.
 */
function mankai_portal_wf_collect_run_stats( $posts_per_type = 400 ) {
	$posts_per_type = max( 50, min( 800, absint( $posts_per_type ) ) );
	$out            = array();

	$types = array_filter(
		array(
			defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : '',
			( defined( 'MANKAI_PORTAL_LEAD_CPT' ) && post_type_exists( MANKAI_PORTAL_LEAD_CPT ) ) ? MANKAI_PORTAL_LEAD_CPT : '',
		)
	);

	foreach ( $types as $pt ) {
		if ( ! $pt || ! post_type_exists( $pt ) ) {
			continue;
		}
		$q = new WP_Query(
			array(
				'post_type'              => $pt,
				'post_status'            => 'publish',
				'posts_per_page'         => $posts_per_type,
				'fields'                 => 'ids',
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => '_mankai_workflow_log',
						'compare' => 'EXISTS',
					),
				),
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
			)
		);

		foreach ( (array) $q->posts as $pid ) {
			$pid = (int) $pid;
			$log = get_post_meta( $pid, '_mankai_workflow_log', true );
			if ( ! is_array( $log ) ) {
				continue;
			}
			foreach ( $log as $entry ) {
				$wid = isset( $entry['workflow_id'] ) ? (string) $entry['workflow_id'] : '';
				if ( '' === $wid ) {
					continue;
				}
				if ( ! isset( $out[ $wid ] ) ) {
					$out[ $wid ] = array(
						'runs'    => 0,
						'last_ts' => 0,
						'errors'  => 0,
					);
				}
				++$out[ $wid ]['runs'];
				$ex = isset( $entry['executed_at'] ) ? strtotime( (string) $entry['executed_at'] ) : 0;
				if ( $ex > $out[ $wid ]['last_ts'] ) {
					$out[ $wid ]['last_ts'] = $ex;
				}
				if ( ! empty( $entry['results'] ) && is_array( $entry['results'] ) ) {
					foreach ( $entry['results'] as $r ) {
						if ( is_array( $r ) && array_key_exists( 'success', $r ) && ! $r['success'] ) {
							++$out[ $wid ]['errors'];
						}
					}
				}
			}
		}
	}

	return $out;
}

/**
 * Collect run-history rows for one workflow (newest first).
 *
 * @param string $workflow_id    Workflow id.
 * @param int    $posts_per_type Max posts scanned per CPT (50–800).
 * @param int    $limit          Max rows to return (0 = all).
 * @return array<int, array<string, mixed>>
 */
function mankai_portal_wf_get_activity_rows( $workflow_id, $posts_per_type = 400, $limit = 0 ) {
	$workflow_id = strtolower( trim( (string) $workflow_id ) );
	if ( '' === $workflow_id ) {
		return array();
	}

	$posts_per_type = max( 50, min( 800, absint( $posts_per_type ) ) );
	$limit          = max( 0, absint( $limit ) );
	$rows           = array();

	$types = array_filter(
		array(
			defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : '',
			( defined( 'MANKAI_PORTAL_LEAD_CPT' ) && post_type_exists( MANKAI_PORTAL_LEAD_CPT ) ) ? MANKAI_PORTAL_LEAD_CPT : '',
		)
	);

	foreach ( $types as $pt ) {
		if ( ! $pt || ! post_type_exists( $pt ) ) {
			continue;
		}
		$q = new WP_Query(
			array(
				'post_type'              => $pt,
				'post_status'            => 'publish',
				'posts_per_page'         => $posts_per_type,
				'fields'                 => 'ids',
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => '_mankai_workflow_log',
						'compare' => 'EXISTS',
					),
				),
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
			)
		);

		foreach ( (array) $q->posts as $pid ) {
			$pid = (int) $pid;
			$log = get_post_meta( $pid, '_mankai_workflow_log', true );
			if ( ! is_array( $log ) ) {
				continue;
			}
			$title = mankai_portal_wf_record_plain_title( $pid );
			$ptype = get_post_type( $pid );
			foreach ( $log as $entry ) {
				$ewid = isset( $entry['workflow_id'] ) ? strtolower( trim( (string) $entry['workflow_id'] ) ) : '';
				if ( $ewid !== $workflow_id ) {
					continue;
				}
				$had_error = false;
				$parts     = array();
				if ( ! empty( $entry['results'] ) && is_array( $entry['results'] ) ) {
					foreach ( $entry['results'] as $r ) {
						if ( ! is_array( $r ) ) {
							continue;
						}
						$lab = (string) ( $r['label'] ?? ( $r['type'] ?? '' ) );
						$ok  = ! empty( $r['success'] );
						if ( ! $ok ) {
							$had_error = true;
						}
						$parts[] = $lab . ( $ok ? ' ✓' : ' ✗' );
					}
				}
				$ex     = isset( $entry['executed_at'] ) ? (string) $entry['executed_at'] : '';
				$ts     = $ex ? strtotime( $ex ) : 0;
				$rows[] = array(
					'post_id'      => $pid,
					'post_type'    => $ptype ? $ptype : '',
					'record_title' => $title,
					'executed_at'  => $ex,
					'ts'           => $ts,
					'had_error'    => $had_error,
					'results_line' => implode( ', ', $parts ),
				);
			}
		}
	}

	usort(
		$rows,
		static function ( $a, $b ) {
			return ( (int) ( $b['ts'] ?? 0 ) ) <=> ( (int) ( $a['ts'] ?? 0 ) );
		}
	);

	if ( $limit > 0 && count( $rows ) > $limit ) {
		$rows = array_slice( $rows, 0, $limit );
	}

	return $rows;
}

/**
 * Format an activity row for UI / AJAX payloads.
 *
 * @param array<string, mixed> $r Raw row from mankai_portal_wf_get_activity_rows().
 * @return array<string, mixed>
 */
function mankai_portal_wf_format_activity_row_for_ui( array $r ) {
	$when = '-';
	if ( ! empty( $r['executed_at'] ) ) {
		$ran  = (int) strtotime( (string) $r['executed_at'] );
		$when = mankai_portal_client_date_wall( 'long', $ran ) . ' ' . mankai_portal_client_date_wall( 'time', $ran );
	}
	$post_id = (int) ( $r['post_id'] ?? 0 );
	$plink   = $post_id ? get_edit_post_link( $post_id, 'raw' ) : '';
	$had_err = ! empty( $r['had_error'] );

	return array(
		'when'         => $when,
		'record_title' => (string) ( $r['record_title'] ?? __( 'Record', 'mankai-crm' ) ),
		'record_url'   => is_string( $plink ) ? $plink : '',
		'post_id'      => $post_id,
		'post_type'    => (string) ( $r['post_type'] ?? '' ),
		'had_error'    => $had_err,
		'outcome'      => $had_err ? __( 'Had failures', 'mankai-crm' ) : _x( 'OK', 'status: a check passed', 'mankai-crm' ),
		'results_line' => (string) ( $r['results_line'] ?? '' ),
		'executed_at'  => (string) ( $r['executed_at'] ?? '' ),
	);
}
