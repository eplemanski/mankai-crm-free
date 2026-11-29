<?php
/**
 * Automation Engine - dispatch, match, evaluate conditions, execute actions, queue.
 *
 * Wires the TRIGGER -> CONDITIONS -> ACTIONS pipeline together.
 * Called by hooks registered in Phase 1 and by the cron scheduler in Phase 3.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/queue-context.php';
require_once __DIR__ . '/dispatch-scope.php';
require_once __DIR__ . '/trigger-types.php';
require_once __DIR__ . '/execute-graph.php';

// ─── Trigger Registry ────────────────────────────────────────

/**
 * Every workflow trigger: event triggers (fired from `hook`), scheduled ones,
 * and labels for stored trigger types that are not selectable. Other modules add theirs through the filter.
 *
 * `comm_thread_created` / `comm_reply_received` keep the keys saved workflows
 * store, but fire from Messages now (messages-triggers.php).
 *
 * @return array<string, array<string, mixed>>
 */
function mankai_portal_automation_get_trigger_types() {
	$types = array(
		'event'         => array_merge(
			mankai_portal_automation_event_triggers_sessions(),
			mankai_portal_automation_event_triggers_requests(),
			mankai_portal_automation_event_triggers_quotes()
		),
		'scheduled'     => mankai_portal_automation_scheduled_triggers(),
		// Stored trigger.type values of system email workflows (not selectable; labels match the Email Customizer).
		'label_aliases' => mankai_portal_automation_trigger_label_aliases(),
	);
	return apply_filters( 'mankai_portal_automation_trigger_types', $types );
}

/**
 * Human-readable label for a workflow trigger type (event, scheduled, or label_aliases).
 *
 * @param string $trigger_type Trigger slug.
 * @param string $when_empty   Label when $trigger_type is empty (e.g. Manual / Email Event).
 * @return string
 */
function mankai_portal_automation_get_trigger_label( $trigger_type, $when_empty = '' ) {
	$t = sanitize_key( (string) $trigger_type );
	if ( '' === $t ) {
		return is_string( $when_empty ) ? $when_empty : '';
	}
	$defs = mankai_portal_automation_get_trigger_types();
	if ( ! empty( $defs['event'][ $t ]['label'] ) ) {
		return $defs['event'][ $t ]['label'];
	}
	if ( ! empty( $defs['scheduled'][ $t ]['label'] ) ) {
		return $defs['scheduled'][ $t ]['label'];
	}
	if ( ! empty( $defs['label_aliases'][ $t ] ) && is_string( $defs['label_aliases'][ $t ] ) ) {
		return $defs['label_aliases'][ $t ];
	}
	return ucwords( str_replace( '_', ' ', $t ) );
}

/**
 * Returns condition operator labels keyed by operator slug.
 *
 * @return array Operator slug to label.
 */
function mankai_portal_automation_get_condition_operators() {
	return array(
		'equals'       => __( 'Equals', 'mankai-crm' ),
		'not_equals'   => __( 'Does Not Equal', 'mankai-crm' ),
		'contains'     => __( 'Contains', 'mankai-crm' ),
		'not_contains' => __( 'Does Not Contain', 'mankai-crm' ),
		'greater_than' => __( 'Greater Than', 'mankai-crm' ),
		'less_than'    => __( 'Less Than', 'mankai-crm' ),
		'is_empty'     => __( 'Is Empty', 'mankai-crm' ),
		'is_not_empty' => __( 'Is Not Empty', 'mankai-crm' ),
	);
}

// ─── Event Dispatcher ────────────────────────────────────────

/**
 * Run every enabled workflow on this trigger whose scope covers the record
 * (mankai_portal_wf_scope_runs_entity()).
 *
 * @param string              $event   Trigger key.
 * @param array<string,mixed> $context Trigger context: `entity_id` and `entity_type` pick the record.
 * @return void
 */
function mankai_portal_automation_dispatch( $event, $context = array() ) {
	$entity_id   = absint( $context['entity_id'] ?? 0 );
	$entity_type = sanitize_key( $context['entity_type'] ?? '' );

	if ( ! $entity_id || ! $entity_type ) {
		return;
	}

	// Request-scope dedup: same trigger + entity in one request (duplicate hooks).
	static $mankai_automation_dispatch_dedup = array();
	$dispatch_key                            = sanitize_key( (string) $event ) . '|' . $entity_id;
	if ( isset( $mankai_automation_dispatch_dedup[ $dispatch_key ] ) ) {
		return;
	}
	$mankai_automation_dispatch_dedup[ $dispatch_key ] = true;

	// Cross-request dedup (optional): same (event, entity_id) within TTL skips workflow execution again.
	// Default TTL 120s (recommended range 60–300). Set TTL to 0 via filter to disable. Legitimate rapid
	// re-triggers within the window are suppressed-narrow TTL or disable if that is a problem for a site.
	if ( apply_filters( 'mankai_portal_automation_dispatch_cross_request_dedupe', true, $event, $entity_id, $context ) ) {
		$ttl = (int) apply_filters( 'mankai_portal_automation_dispatch_dedupe_ttl', 120, $event, $entity_id, $context );
		if ( $ttl > 0 ) {
			$dedupe_key = 'mankai_auto_disp_' . md5( sanitize_key( (string) $event ) . '|' . $entity_id );
			$use_oc     = function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache();
			$seen       = false;

			if ( $use_oc ) {
				$seen = ! wp_cache_add( $dedupe_key, 1, 'mankai_portal_automation', $ttl );
			} elseif ( get_transient( $dedupe_key ) ) {
				$seen = true;
			} else {
				set_transient( $dedupe_key, 1, $ttl );
			}

			if ( $seen ) {
				if ( apply_filters( 'mankai_portal_automation_dispatch_log_dedupe_skip', ( defined( 'WP_DEBUG' ) && WP_DEBUG ), $event, $entity_id, $context ) ) {
					mankai_log(
						sprintf(
							'Mankai CRM: automation dispatch skipped (cross-request dedupe, event=%s entity_id=%d)',
							sanitize_key( (string) $event ),
							$entity_id
						),
						'debug'
					);
				}
				return;
			}
		}
	}

	$workflows = mankai_portal_automation_match_workflows( $event );

	foreach ( $workflows as $wf ) {
		$scope = $wf['scope'] ?? 'both';
		if ( ! mankai_portal_wf_scope_runs_entity( $scope, $entity_type ) ) {
			continue;
		}

		// REL-002: a throwing workflow must NEVER abort the parent business
		// transaction (payment capture, booking submit, webhook handling).
		// Failures are recorded and surfaced to operators instead.
		try {
			mankai_portal_automation_execute( $wf, $entity_id, $entity_type, null, $context );
		} catch ( \Throwable $e ) {
			mankai_portal_automation_record_workflow_failure( $wf, $entity_id, $entity_type, $e );
		}
	}
}

/**
 * Persist and surface a workflow-level failure without disturbing the caller
 * (REL-002). Writes a structured entry to the entity's workflow log, mirrors
 * to the PHP error log, and feeds the failure digest buffer when available.
 *
 * @param array      $workflow    Workflow definition.
 * @param int        $entity_id   Entity post ID.
 * @param string     $entity_type Entity type key.
 * @param \Throwable $e           The failure.
 */
function mankai_portal_automation_record_workflow_failure( $workflow, $entity_id, $entity_type, $e ) {
	$wf_id    = (string) ( is_array( $workflow ) ? ( $workflow['id'] ?? '' ) : '' );
	$wf_title = (string) ( is_array( $workflow ) ? ( $workflow['title'] ?? '' ) : '' );

	mankai_log(
		sprintf(
			'Mankai CRM: workflow "%s" (%s) threw %s for %s #%d: %s',
			$wf_title,
			$wf_id,
			get_class( $e ),
			sanitize_key( (string) $entity_type ),
			absint( $entity_id ),
			$e->getMessage()
		)
	);

	$entity_id = absint( $entity_id );
	if ( $entity_id ) {
		$log   = get_post_meta( $entity_id, '_mankai_workflow_log', true );
		$log   = is_array( $log ) ? $log : array();
		$log[] = array(
			'workflow_id'    => $wf_id,
			'workflow_title' => $wf_title,
			'trigger_type'   => 'error',
			'executed_at'    => current_time( 'mysql' ),
			'results'        => array(
				array(
					'ok'        => false,
					'error'     => $e->getMessage(),
					'exception' => get_class( $e ),
				),
			),
		);
		update_post_meta( $entity_id, '_mankai_workflow_log', $log );
	}

	if ( function_exists( 'mankai_portal_automation_email_digest_buffer_append' ) ) {
		mankai_portal_automation_email_digest_buffer_append(
			sprintf( /* translators: 1: workflow name, 2: error class, 3: error message. */ __( 'Workflow "%1$s" failed with %2$s: %3$s', 'mankai-crm' ), '' !== (string) $wf_title ? $wf_title : $wf_id, get_class( $e ), $e->getMessage() )
		);
	}
}

// ─── Workflow Matcher ────────────────────────────────────────

/**
 * Returns enabled custom workflows whose trigger type matches the event.
 *
 * System workflows are skipped: the plugin sends their emails itself.
 *
 * @param string $event Trigger event slug.
 * @return array Matching workflow arrays, oldest first.
 */
function mankai_portal_automation_match_workflows( $event ) {
	$all     = mankai_portal_wf_get_all_to_run(); // None while the update's step has not decided (paused-at-update.php).
	$matched = array();

	foreach ( $all as $wf ) {
		if ( empty( $wf['enabled'] ) ) {
			continue;
		}
		// System workflows are never dispatched via the custom matcher.
		// Required business emails use mankai_portal_email_events_send_event() instead.
		if ( ! empty( $wf['_system'] ) ) {
			continue;
		}
		$trigger_type = mankai_portal_automation_get_workflow_trigger_type( $wf );
		if ( $trigger_type === $event ) {
			$matched[] = $wf;
		}
	}

	return $matched;
}

/**
 * Extract trigger type from a workflow's node graph (or legacy trigger field).
 *
 * @param array $wf Workflow array.
 * @return string Trigger type key.
 */
function mankai_portal_automation_get_workflow_trigger_type( $wf ) {
	if ( ! empty( $wf['nodes'] ) && is_array( $wf['nodes'] ) ) {
		foreach ( $wf['nodes'] as $node ) {
			if ( 'trigger' === ( $node['type'] ?? '' ) ) {
				return $node['data']['trigger_type'] ?? '';
			}
		}
	}
	return $wf['trigger']['type'] ?? '';
}

/**
 * Extract trigger config from a workflow's node graph (or legacy trigger field).
 *
 * @param array $wf Workflow array.
 * @return array Trigger config.
 */
function mankai_portal_automation_get_workflow_trigger_config( $wf ) {
	if ( ! empty( $wf['nodes'] ) && is_array( $wf['nodes'] ) ) {
		foreach ( $wf['nodes'] as $node ) {
			if ( 'trigger' === ( $node['type'] ?? '' ) ) {
				return $node['data']['config'] ?? array();
			}
		}
	}
	return $wf['trigger']['config'] ?? array();
}

// ─── Condition Evaluator ─────────────────────────────────────

/**
 * Condition fields whose stored meta value is a money amount.
 *
 * 2026-09 multi-currency audit. Amount conditions used to be dimensionless: a
 * rule "total_amount > 500" compared one bare float against another with no
 * reference to the currency either side was denominated in, so it fired
 * identically on a $600 session and a ¥600 one - a ~100x error at the magnitudes
 * those two currencies normally live at. Workflow actions never move money
 * ({@see mankai_portal_wf_get_action_types()} is notifications, status changes, meta
 * writes and webhooks), so the damage was mis-fired automations - an "overdue
 * payment" nudge to the wrong clients at the wrong time - never a mis-charge.
 * Amount rules now only evaluate against entities in the rule's own currency;
 * see {@see mankai_portal_automation_evaluate_conditions()}.
 *
 * Keys beyond the two the builder offers (total_amount, paid_amount) are listed
 * because the evaluator reads whatever field key a stored rule carries, so a
 * legacy or hand-edited rule can name any money meta key (see MANKAI_SESSION_META_KEYS
 * / MANKAI_INVOICE_META_KEYS / MANKAI_PAYMENT_META_KEYS in core/constants.php).
 *
 * @return array<string, true> Money meta keys, keyed for isset() lookup.
 */
function mankai_portal_automation_amount_condition_fields() {
	return array(
		'total_amount'                  => true,
		'paid_amount'                   => true,
		'retainer_amount'               => true,
		'payment_amount'                => true,
		'original_monthly_amount'       => true,
		'mankai_appointment_fee_amount' => true,
		'amount'                        => true,
	);
}

/**
 * Whether a condition operator's outcome depends on the compared value's magnitude.
 *
 * Only the emptiness operators are currency-blind - "has an amount at all" reads
 * the same in every currency. Everything else is a magnitude question, `contains`
 * included (it matches digit strings), and an unrecognised operator is treated as
 * one too so any operator added later is guarded by default instead of silently
 * exempt.
 *
 * @param string $operator Operator key.
 * @return bool
 */
function mankai_portal_automation_operator_needs_currency( $operator ) {
	return ! in_array( (string) $operator, array( 'is_empty', 'is_not_empty' ), true );
}

/**
 * The currency a condition group's amount thresholds are written in.
 *
 * Rules carry no currency of their own, so the group's own `currency equals X`
 * rule supplies it - which couples the two condition fields the builder has
 * always offered side by side but never related. Only `equals` counts:
 * `not_equals` / `contains` / an emptiness check name no single basis.
 *
 * With no such rule the basis is the literal 'USD', matching
 * {@see mankai_portal_get_currency()}'s own no-meta fallback. Reading the site
 * default instead would silently re-denominate every existing rule the moment
 * that setting changed - the exact defect the 2026-09 currency audit removed from
 * the money readers - and every normal creation path writes literal 'USD' while
 * {@see mankai_portal_launch_usd_only()} is on, so 'USD' is the only safe assumption.
 *
 * @param array $conditions Condition group ('match' + 'rules').
 * @return string Uppercase ISO code, or '' when the group names more than one
 *                currency and no single basis can be assumed.
 */
function mankai_portal_automation_conditions_amount_currency( $conditions ) {
	$rules = ( is_array( $conditions ) && is_array( $conditions['rules'] ?? null ) ) ? $conditions['rules'] : array();
	$found = array();

	foreach ( $rules as $rule ) {
		if ( ! is_array( $rule ) ) {
			continue;
		}
		if ( 'currency' !== sanitize_key( (string) ( $rule['field'] ?? '' ) ) ) {
			continue;
		}
		if ( 'equals' !== sanitize_key( (string) ( $rule['operator'] ?? '' ) ) ) {
			continue;
		}
		$code = strtoupper( trim( (string) ( $rule['value'] ?? '' ) ) );
		if ( '' === $code || in_array( $code, $found, true ) ) {
			continue;
		}
		$found[] = $code;
	}

	if ( 1 === count( $found ) ) {
		return $found[0];
	}
	if ( count( $found ) > 1 ) {
		return '';
	}
	return 'USD';
}

/**
 * Log an amount condition skipped because the entity is priced in another currency.
 *
 * Scheduled scans evaluate one rule against many entities, so the message is
 * deduped on its own shape for the rest of the request: a real misconfiguration
 * leaves one actionable line instead of filling the log.
 *
 * @param int    $entity_id       Entity post ID.
 * @param string $field           Amount meta key.
 * @param string $entity_currency Entity's ISO code.
 * @param string $rule_currency   Rule's ISO code, or '' when the rule names several.
 * @return void
 */
function mankai_portal_automation_log_amount_currency_skip( $entity_id, $field, $entity_currency, $rule_currency ) {
	static $seen = array();
	$key         = $field . '|' . $entity_currency . '|' . $rule_currency;
	if ( isset( $seen[ $key ] ) ) {
		return;
	}
	$seen[ $key ] = true;

	mankai_log(
		sprintf(
			'Warning: Mankai CRM workflow condition on "%1$s" did not match - the threshold is written in %2$s but entity %3$d is priced in %4$s. Amount conditions only evaluate against their own currency; add a "Currency equals %4$s" rule to the same condition to target %4$s records.',
			$field,
			'' === $rule_currency ? 'no single currency (the condition names several)' : $rule_currency,
			(int) $entity_id,
			$entity_currency
		)
	);
}

/**
 * Returns whether the condition rules match the entity, treating an empty rule list as a match.
 *
 * @param array  $conditions  Condition set with a match mode and rules.
 * @param int    $entity_id   Entity post ID.
 * @param string $entity_type Entity type of the record.
 * @return bool               True when the rules match.
 */
function mankai_portal_automation_evaluate_conditions( $conditions, $entity_id, $entity_type ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- every caller passes the record type; kept for the conditions that will read it.
	if ( empty( $conditions ) || empty( $conditions['rules'] ) ) {
		return true;
	}

	$match_mode = ( $conditions['match'] ?? 'all' ) === 'any' ? 'any' : 'all';
	$results    = array();

	$amount_fields   = mankai_portal_automation_amount_condition_fields();
	$rule_currency   = null;
	$entity_currency = null;

	foreach ( $conditions['rules'] as $rule ) {
		$field    = sanitize_key( $rule['field'] ?? '' );
		$operator = sanitize_key( $rule['operator'] ?? '' );
		$value    = $rule['value'] ?? '';

		if ( ! $field || ! $operator ) {
			continue;
		}

		// Amounts are denominated: a threshold written in one currency says nothing about
		// an entity priced in another, so the rule simply does not match (fail closed)
		// rather than weighing 500 USD against 500 JPY as if they were the same number.
		if ( isset( $amount_fields[ $field ] ) && mankai_portal_automation_operator_needs_currency( $operator ) ) {
			if ( null === $rule_currency ) {
				$rule_currency = mankai_portal_automation_conditions_amount_currency( $conditions );
			}
			if ( null === $entity_currency ) {
				$entity_currency = function_exists( 'mankai_portal_get_currency' )
					? strtoupper( (string) mankai_portal_get_currency( $entity_id ) )
					: 'USD';
			}
			if ( '' === $rule_currency || $entity_currency !== $rule_currency ) {
				mankai_portal_automation_log_amount_currency_skip( $entity_id, $field, $entity_currency, $rule_currency );
				$results[] = false;
				continue;
			}
		}

		$actual = get_post_meta( $entity_id, mankai_portal_meta_key( $field ), true );
		if ( is_array( $actual ) ) {
			$actual = implode( ', ', $actual );
		}
		$actual = (string) $actual;

		$results[] = mankai_portal_automation_compare( $actual, $operator, $value );
	}

	// Rules were present but none ran (empty/incomplete rows or legacy bad data) - do not match everything.
	if ( empty( $results ) ) {
		return false;
	}

	return 'any' === $match_mode
		? in_array( true, $results, true )
		: ! in_array( false, $results, true );
}

/**
 * Raw, unit-less comparison of one meta value against one configured value.
 *
 * Deliberately knows nothing about currency: money conditions are screened for a
 * currency match by {@see mankai_portal_automation_evaluate_conditions()} before they
 * reach here, so by this point both sides are already the same denomination. Do
 * not add currency handling inside these operators - the caller owns it.
 *
 * @param string $actual   Stored meta value, stringified.
 * @param string $operator Operator key.
 * @param mixed  $value    Configured comparison value.
 * @return bool
 */
function mankai_portal_automation_compare( $actual, $operator, $value ) {
	$value = (string) $value;
	switch ( $operator ) {
		case 'equals':
			return $actual === $value;
		case 'not_equals':
			return $actual !== $value;
		case 'contains':
			return false !== strpos( $actual, $value );
		case 'not_contains':
			return false === strpos( $actual, $value );
		case 'greater_than':
			return is_numeric( $actual ) && is_numeric( $value ) && (float) $actual > (float) $value;
		case 'less_than':
			return is_numeric( $actual ) && is_numeric( $value ) && (float) $actual < (float) $value;
		case 'is_empty':
			return '' === trim( $actual );
		case 'is_not_empty':
			return '' !== trim( $actual );
		default:
			return false;
	}
}

// ─── Action Executor ─────────────────────────────────────────

/**
 * Execute a workflow's DAG against an entity.
 *
 * @param array       $workflow       Workflow array with 'nodes' and 'edges'.
 * @param int         $entity_id      Entity post ID.
 * @param string      $entity_type    'session' or 'lead'.
 * @param string|null $start_node_id  Node to resume from (null = start at trigger).
 * @param array       $context        Extra context.
 * @return array{ok:bool, results:array}
 */
function mankai_portal_automation_execute( $workflow, $entity_id, $entity_type, $start_node_id = null, $context = array() ) {
	$entity_id = absint( $entity_id );
	if ( '' !== mankai_portal_wf_execute_skip_reason( $workflow, $entity_id ) ) {
		return array(
			'ok'      => false,
			'skipped' => true,
			'reason'  => mankai_portal_wf_execute_skip_reason( $workflow, $entity_id ),
			'results' => array(),
		);
	}

	$GLOBALS['mankai_portal_current_workflow_id'] = (string) ( $workflow['id'] ?? '' );

	try {
		$nodes = $workflow['nodes'] ?? array();
		$edges = $workflow['edges'] ?? array();

		if ( empty( $nodes ) || ! is_array( $nodes ) ) {
			return array(
				'ok'      => false,
				'results' => array(),
			);
		}

		$graph    = mankai_portal_automation_graph_index( $nodes, $edges );
		$entry_id = mankai_portal_automation_graph_entry_id( $nodes, $start_node_id );

		if ( ! $entry_id || ! isset( $graph['node_map'][ $entry_id ] ) ) {
			return array(
				'ok'      => false,
				'results' => array(),
			);
		}

		$results = mankai_portal_automation_walk_graph( $workflow, $graph, $entry_id, $entity_id, $entity_type, ( null !== $start_node_id ), $context );

		mankai_portal_automation_log_run( $workflow, $entity_id, $start_node_id, $results );

		$failed = mankai_portal_automation_count_failed_steps( $results );

		return array(
			'ok'      => ( 0 === $failed ),
			'failed'  => $failed,
			'results' => $results,
		);
	} finally {
		unset( $GLOBALS['mankai_portal_current_workflow_id'] );
	}
}

/**
 * Run one workflow action and return its run-log row. A saved `move_comm_stage`
 * (the old inbox's pipeline stages, which Messages doesn't have) reports "Unknown action type".
 * Session-only actions skip any other record (mankai_portal_wf_action_record_skip()).
 *
 * @param array  $action      Action config: `type` picks the action.
 * @param int    $entity_id   The record the workflow runs against.
 * @param string $entity_type Its entity type.
 * @param array  $context     Trigger context.
 * @return array
 */
function mankai_portal_automation_run_single_action( $action, $entity_id, $entity_type, $context = array() ) {
	$type = sanitize_key( $action['type'] ?? '' );
	$skip = mankai_portal_wf_action_record_skip( $type, $entity_id );
	if ( null !== $skip ) {
		return $skip;
	}
	switch ( $type ) {
		case 'send_update':
			return mankai_portal_auto_action_send_update( $action, $entity_id );

		case 'send_email':
			return mankai_portal_auto_action_send_email( $action, $entity_id, $entity_type, $context );

		case 'change_status':
			return mankai_portal_auto_action_change_status( $action, $entity_id, $entity_type );

		case 'create_action_item':
			return mankai_portal_auto_action_create_action_item( $action, $entity_id );

		case 'notify_admin':
			return mankai_portal_auto_action_notify_admin( $action, $entity_id, $entity_type );

		case 'send_questionnaire':
			return mankai_portal_auto_action_send_questionnaire( $action, $entity_id, $entity_type );

		case 'set_meta_field':
			return mankai_portal_auto_action_set_meta_field( $action, $entity_id );

		case 'wait_delay':
			return array(
				'type'    => 'wait_delay',
				'success' => true,
				'label'   => __( 'Delay queued', 'mankai-crm' ),
			);

		case 'fire_webhook':
			return mankai_portal_auto_action_fire_webhook( $action, $entity_id, $entity_type, $context );

		case 'send_document':
			return mankai_portal_auto_action_send_document( $action, $entity_id, $entity_type );

		case 'send_message':
		case 'send_comm_reply': // The old inbox's reply, saved before Messages: the same action now.
			return mankai_portal_wf_messages_action_send( $action, $entity_id, $entity_type, $context );
		default: // A step another module adds (Pro's API steps) answers through the filter; anything else is unknown.
			$unknown = array(
				'type'    => $type,
				'success' => false,
				'label'   => __( 'Unknown action type', 'mankai-crm' ),
			);
			return apply_filters( 'mankai_portal_automation_run_custom_action', $unknown, $action, $entity_id, $entity_type, $context );
	}
}

// ─── Individual Action Implementations ───────────────────────

/**
 * Appends a project update row from a workflow action.
 *
 * @param array $action    Action settings with title and message.
 * @param int   $entity_id Entity post ID.
 * @return array           Result with type, success, and label.
 */
function mankai_portal_auto_action_send_update( $action, $entity_id ) {
	$title   = $action['title'] ?? '';
	$message = $action['message'] ?? '';
	if ( ! $title || ! function_exists( 'mankai_portal_append_project_update_row' ) ) {
		return array(
			'type'    => 'send_update',
			'success' => false,
			'label'   => $title,
		);
	}
	$res = mankai_portal_append_project_update_row(
		$entity_id,
		array(
			'title'   => $title,
			'message' => $message,
			'date'    => current_time( 'Y-m-d' ),
		)
	);
	return array(
		'type'    => 'send_update',
		'success' => ! empty( $res['ok'] ),
		'label'   => $title,
	);
}

/**
 * Sends a workflow email event and queues a retry when that send fails.
 *
 * @param array  $action      Action settings. event_key selects the email.
 * @param int    $entity_id   Entity post ID.
 * @param string $entity_type session or lead.
 * @param array  $context     Extra context merged into the email.
 * @return array              Result with type, success, and label.
 */
function mankai_portal_auto_action_send_email( $action, $entity_id, $entity_type, $context = array() ) {
	$event_key = sanitize_key( $action['event_key'] ?? '' );
	if ( ! $event_key || ! function_exists( 'mankai_portal_email_events_send_event' ) ) {
		return array(
			'type'    => 'send_email',
			'success' => false,
			'label'   => $event_key,
		);
	}

	$email_context = mankai_portal_automation_build_send_email_context( $entity_id, $entity_type, $context );

	$result = mankai_portal_email_events_send_event( $event_key, $email_context );

	if ( empty( $result['ok'] ) && ! empty( $result['retryable'] ) && apply_filters( 'mankai_portal_automation_email_retry_enabled', true ) ) {
		mankai_portal_automation_enqueue_failed_workflow_email(
			$event_key,
			$entity_id,
			$entity_type,
			(string) ( $GLOBALS['mankai_portal_current_workflow_id'] ?? '' )
		);
		return array(
			'type'            => 'send_email',
			'success'         => false,
			'label'           => $event_key . ' - ' . __( 'send failed; retry scheduled', 'mankai-crm' ),
			'retry_scheduled' => true,
		);
	}

	if ( empty( $result['ok'] ) && ! empty( $result['retryable'] ) && ! apply_filters( 'mankai_portal_automation_email_retry_enabled', true ) ) {
		mankai_portal_automation_email_digest_buffer_append(
			sprintf(
				/* translators: 1: email event key, 2: entity post ID */
				__( 'Workflow email %1$s (entity #%2$s): wp_mail failed; retries disabled.', 'mankai-crm' ),
				$event_key,
				$entity_id
			)
		);
	}

	return array(
		'type'    => 'send_email',
		'success' => ! empty( $result['ok'] ) || ! empty( $result['deduped'] ), // A repeat held back in this request is not a failed send: the client has that email already.
		'label'   => $event_key,
	);
}

/**
 * Build email event context for an entity (workflow Send Email action + retry processor).
 *
 * @param int    $entity_id   Post ID.
 * @param string $entity_type session|lead.
 * @param array  $extra       Merged after base context.
 * @return array<string,mixed>
 */
function mankai_portal_automation_build_send_email_context( $entity_id, $entity_type, $extra = array() ) {
	$entity_id   = absint( $entity_id );
	$entity_type = sanitize_key( (string) $entity_type );

	$email_context = array_merge(
		(array) $extra,
		array(
			'entity_id'   => $entity_id,
			'entity_type' => $entity_type,
		)
	);

	if ( 'lead' === $entity_type ) {
		$email_context['project_id'] = 0;
		$email_context['session_id'] = 0;
	} else {
		$email_context['project_id'] = $entity_id;
		$email_context['session_id'] = $entity_id;
	}

	$client_uid = (int) get_post_meta( $entity_id, 'mankai_client_user_id', true );
	if ( $client_uid ) {
		$email_context['user_id']        = $client_uid;
		$email_context['client_user_id'] = $client_uid;
		$user                            = get_userdata( $client_uid );
		if ( $user ) {
			$email_context['email']        = $user->user_email;
			$email_context['client_email'] = $user->user_email;
		}
	}

	if ( 'lead' === $entity_type ) {
		$lead_email = sanitize_email( (string) get_post_meta( $entity_id, 'mankai_client_email', true ) );
		if ( is_email( $lead_email ) && empty( $email_context['client_email'] ) ) {
			$email_context['client_email'] = $lead_email;
		}
	}

	return $email_context;
}

/**
 * Queues a failed workflow email for a later retry.
 *
 * @param string $event_key   Email event key.
 * @param int    $entity_id   Entity post ID.
 * @param string $entity_type session|lead.
 * @param string $workflow_id Workflow id for logging (optional).
 */
function mankai_portal_automation_enqueue_failed_workflow_email( $event_key, $entity_id, $entity_type, $workflow_id = '' ) {
	$event_key   = sanitize_key( (string) $event_key );
	$entity_id   = absint( $entity_id );
	$entity_type = sanitize_key( (string) $entity_type );
	$workflow_id = sanitize_key( (string) $workflow_id );

	if ( ! $event_key || ! $entity_id || ! get_post( $entity_id ) ) {
		return;
	}

	$delay = (int) apply_filters( 'mankai_portal_automation_email_retry_first_delay_seconds', 5 * MINUTE_IN_SECONDS );
	if ( $delay < 60 ) {
		$delay = 60;
	}

	// DATA-001: durable jobs row. The idempotency key (event + entity)
	// replaces the old "drop older pending duplicate" behavior atomically.
	if ( function_exists( 'mankai_portal_jobs_enqueue' ) && mankai_portal_jobs_ready() ) {
		$max_failures = (int) apply_filters( 'mankai_portal_automation_email_retry_max_failures', 4 );
		mankai_portal_jobs_enqueue(
			'email_retry',
			array(
				'event_key'   => $event_key,
				'entity_type' => $entity_type,
				'workflow_id' => $workflow_id,
			),
			array(
				'delay_seconds'   => $delay,
				'entity_id'       => $entity_id,
				'max_attempts'    => max( 2, $max_failures ),
				'idempotency_key' => 'er_' . $event_key . '_' . $entity_id,
				'replace_pending' => true,
			)
		);
		return;
	}

	// Fallback (jobs table unavailable): legacy option queue.
	if ( ! defined( 'MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_RETRY_QUEUE' ) ) {
		return;
	}

	$queue = get_option( MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_RETRY_QUEUE, array() );
	if ( ! is_array( $queue ) ) {
		$queue = array();
	}

	$queue = array_values(
		array_filter(
			$queue,
			static function ( $row ) use ( $event_key, $entity_id ) {
				if ( 'pending' !== ( $row['status'] ?? '' ) ) {
					return true;
				}
				return ! ( (string) ( $row['event_key'] ?? '' ) === $event_key && absint( $row['entity_id'] ?? 0 ) === $entity_id );
			}
		)
	);

	$queue[] = array(
		'retry_id'      => 'er_' . substr( md5( wp_generate_password( 16, true, true ) . microtime() ), 0, 14 ),
		'event_key'     => $event_key,
		'entity_id'     => $entity_id,
		'entity_type'   => $entity_type,
		'workflow_id'   => $workflow_id,
		'failures'      => 1,
		'next_retry_at' => gmdate( 'Y-m-d H:i:s', time() + $delay ),
		'status'        => 'pending',
		'enqueued_at'   => gmdate( 'Y-m-d H:i:s' ),
	);

	$max = (int) apply_filters( 'mankai_portal_automation_email_retry_max_pending', 200 );
	if ( $max > 0 && count( $queue ) > $max ) {
		usort(
			$queue,
			static function ( $a, $b ) {
				return strcmp( (string) ( $a['next_retry_at'] ?? '' ), (string) ( $b['next_retry_at'] ?? '' ) );
			}
		);
		$queue = array_slice( $queue, -$max );
	}

	update_option( MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_RETRY_QUEUE, array_values( $queue ), false );
}

/**
 * Backoff after failure count (1 = first retry delay).
 *
 * @param int $failure_count Number of consecutive failures so far.
 */
function mankai_portal_automation_email_retry_backoff_seconds( $failure_count ) {
	$failure_count = max( 1, absint( $failure_count ) );
	$steps         = array(
		1 => 5 * MINUTE_IN_SECONDS,
		2 => 15 * MINUTE_IN_SECONDS,
		3 => HOUR_IN_SECONDS,
	);
	$idx           = min( $failure_count, 3 );
	return (int) apply_filters( 'mankai_portal_automation_email_retry_backoff_seconds', $steps[ $idx ], $failure_count );
}

/**
 * Append a line to the admin digest buffer (permanent automation email failures).
 *
 * @param string $line Plain-text line.
 */
function mankai_portal_automation_email_digest_buffer_append( $line ) {
	if ( ! defined( 'MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_DIGEST_BUFFER' ) ) {
		return;
	}
	if ( ! apply_filters( 'mankai_portal_automation_email_digest_enabled', true ) ) {
		return;
	}
	$line = sanitize_text_field( (string) $line );
	if ( '' === $line ) {
		return;
	}
	$buf = get_option( MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_DIGEST_BUFFER, array() );
	if ( ! is_array( $buf ) ) {
		$buf = array();
	}
	$buf[] = array(
		'at'   => current_time( 'mysql' ),
		'line' => $line,
	);
	$max   = (int) apply_filters( 'mankai_portal_automation_email_digest_max_lines', 100 );
	if ( $max > 0 && count( $buf ) > $max ) {
		$buf = array_slice( $buf, -$max );
	}
	update_option( MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_DIGEST_BUFFER, $buf, false );
}

/**
 * Send buffered failure lines to the studio (at most once per day while the buffer is not empty).
 */
function mankai_portal_automation_maybe_send_email_failure_digest() {
	if ( ! defined( 'MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_DIGEST_BUFFER' ) || ! defined( 'MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_DIGEST_LAST_SENT' ) ) {
		return;
	}
	if ( ! apply_filters( 'mankai_portal_automation_email_digest_enabled', true ) ) {
		return;
	}

	$buf = get_option( MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_DIGEST_BUFFER, array() );
	if ( ! is_array( $buf ) || empty( $buf ) ) {
		return;
	}

	$last         = (int) get_option( MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_DIGEST_LAST_SENT, 0 );
	$min_interval = (int) apply_filters( 'mankai_portal_automation_email_digest_min_interval_seconds', DAY_IN_SECONDS );
	if ( $min_interval < HOUR_IN_SECONDS ) {
		$min_interval = HOUR_IN_SECONDS;
	}
	if ( $last && ( time() - $last ) < $min_interval ) {
		return;
	}

	$to = apply_filters( 'mankai_portal_automation_email_digest_recipient', function_exists( 'mankai_portal_studio_email' ) ? mankai_portal_studio_email() : sanitize_email( (string) get_option( 'admin_email' ) ) );
	if ( ! is_email( $to ) ) {
		return;
	}

	$lines = array();
	foreach ( $buf as $row ) {
		if ( is_array( $row ) && ! empty( $row['line'] ) ) {
			$lines[] = '[' . (string) ( $row['at'] ?? '' ) . '] ' . (string) $row['line'];
		} elseif ( is_string( $row ) ) {
			$lines[] = $row;
		}
	}
	if ( empty( $lines ) ) {
		return;
	}

	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$subj = sprintf(
		/* translators: %s: site title */
		__( '[%s] Workflow email failures (digest)', 'mankai-crm' ),
		$site
	);
	$body  = __( 'The following workflow/automation email sends failed after retries (or were not retryable):', 'mankai-crm' ) . "\n\n";
	$body .= implode( "\n", $lines ) . "\n\n";
	$body .= home_url() . "\n";

	$sent = wp_mail( $to, $subj, $body );
	if ( $sent ) {
		update_option( MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_DIGEST_BUFFER, array(), false );
		update_option( MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_DIGEST_LAST_SENT, time(), false );
	}
}

/**
 * Process pending workflow email retries (SMTP transient recovery).
 * DATA-001: consumes the durable jobs table with atomic claims.
 */
function mankai_portal_automation_process_email_retry_queue() {
	if ( ! function_exists( 'mankai_portal_email_events_send_event' ) ) {
		return;
	}
	if ( ! apply_filters( 'mankai_portal_automation_email_retry_enabled', true ) ) {
		return;
	}
	if ( ! function_exists( 'mankai_portal_jobs_claim' ) || ! mankai_portal_jobs_ready() ) {
		return;
	}

	mankai_portal_automation_migrate_option_queues();

	$batch = mankai_portal_jobs_claim( 'email_retry', (int) apply_filters( 'mankai_portal_automation_email_retry_batch_size', 25 ) );

	foreach ( $batch as $job ) {
		$payload = $job['payload'];
		$eid     = absint( $job['entity_id'] );

		if ( ! $eid || ! get_post( $eid ) ) {
			mankai_portal_jobs_complete( $job['id'], $job['claim_token'] ?? '' );
			continue;
		}

		$event_key   = sanitize_key( (string) ( $payload['event_key'] ?? '' ) );
		$entity_type = sanitize_key( (string) ( $payload['entity_type'] ?? 'session' ) );
		if ( ! $event_key ) {
			mankai_portal_jobs_fail( $job['id'], 'missing event key', 0, false, $job['claim_token'] ?? '' );
			continue;
		}

		try {
			$ctx = mankai_portal_automation_build_send_email_context( $eid, $entity_type );
			$res = mankai_portal_email_events_send_event( $event_key, $ctx );
		} catch ( \Throwable $e ) {
			$res = array(
				'ok'        => false,
				'retryable' => true,
				'message'   => $e->getMessage(),
			);
		}

		if ( ! empty( $res['ok'] ) ) {
			mankai_portal_jobs_complete( $job['id'], $job['claim_token'] ?? '' );
			continue;
		}

		$attempts  = (int) $job['attempts'];
		$exhausted = $attempts >= (int) $job['max_attempts'];
		$retryable = ! empty( $res['retryable'] );

		if ( $exhausted || ! $retryable ) {
			mankai_portal_jobs_fail( $job['id'], (string) ( $res['message'] ?? 'send failed' ), 0, false, $job['claim_token'] ?? '' );
			$wf  = (string) ( $payload['workflow_id'] ?? '' );
			$rec = isset( $res['recipient'] ) ? (string) $res['recipient'] : '';
			$msg = isset( $res['message'] ) ? (string) $res['message'] : '';
			mankai_portal_automation_email_digest_buffer_append(
				sprintf(
					/* translators: 1: event key, 2: entity id, 3: recipient, 4: reason */
					__( 'Event %1$s - entity #%2$s - %3$s - %4$s', 'mankai-crm' ),
					$event_key,
					$eid,
					$rec ? $rec : '-',
					$msg ? $msg : __( 'send failed', 'mankai-crm' )
				) . ( $wf ? ' (workflow ' . $wf . ')' : '' )
			);
			continue;
		}

		mankai_portal_jobs_fail(
			$job['id'],
			(string) ( $res['message'] ?? 'send failed' ),
			mankai_portal_automation_email_retry_backoff_seconds( $attempts ),
			true,
			$job['claim_token'] ?? ''
		);
	}
}

/**
 * Drop stale / oversize email retry rows.
 */
function mankai_portal_automation_prune_email_retry_queue() {
	if ( ! defined( 'MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_RETRY_QUEUE' ) ) {
		return;
	}
	// Durable jobs retention is handled once in mankai_portal_automation_prune_queue().
	// Below: legacy option queue only (pre-migration installs).
	$queue = get_option( MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_RETRY_QUEUE, array() );
	if ( ! is_array( $queue ) || empty( $queue ) ) {
		return;
	}

	$stale_days = (int) apply_filters( 'mankai_portal_automation_email_retry_stale_days', 7 );
	if ( $stale_days < 1 ) {
		$stale_days = 7;
	}
	$cutoff = gmdate( 'Y-m-d H:i:s', time() - $stale_days * DAY_IN_SECONDS );

	$kept = array();
	foreach ( $queue as $item ) {
		if ( 'pending' !== ( $item['status'] ?? '' ) ) {
			continue;
		}
		$enq = (string) ( $item['enqueued_at'] ?? '' );
		if ( '' !== $enq && $enq < $cutoff ) {
			continue;
		}
		$kept[] = $item;
	}

	if ( count( $kept ) !== count( $queue ) ) {
		update_option( MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_RETRY_QUEUE, array_values( $kept ), false );
	}
}

/**
 * Remove pending email retries targeting a deleted entity.
 *
 * @param int $entity_id Post ID.
 */
function mankai_portal_automation_remove_email_retry_items_for_entity( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id || ! defined( 'MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_RETRY_QUEUE' ) ) {
		return 0;
	}

	if ( function_exists( 'mankai_portal_jobs_cancel_for_entity' ) && mankai_portal_jobs_ready() ) {
		mankai_portal_jobs_cancel_for_entity( $entity_id, 'email_retry' );
	}

	// Legacy option queue (pre-migration installs).
	$queue = get_option( MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_RETRY_QUEUE, array() );
	if ( ! is_array( $queue ) || empty( $queue ) ) {
		return 0;
	}

	$before  = count( $queue );
	$queue   = array_values(
		array_filter(
			$queue,
			static function ( $item ) use ( $entity_id ) {
				return absint( $item['entity_id'] ?? 0 ) !== $entity_id;
			}
		)
	);
	$removed = $before - count( $queue );
	if ( $removed > 0 ) {
		update_option( MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_RETRY_QUEUE, $queue, false );
	}
	return $removed;
}

/**
 * Workflow action: set a session's status (or cancel an invoice).
 *
 * @param array  $action      Action config ('status').
 * @param int    $entity_id   Entity post ID.
 * @param string $entity_type 'session' or 'invoice'.
 * @return array{type:string, success:bool, label:string}
 */
function mankai_portal_auto_action_change_status( $action, $entity_id, $entity_type ) {
	static $guard = array();

	$status = sanitize_key( $action['status'] ?? '' );
	if ( ! $status ) {
		return array(
			'type'    => 'change_status',
			'success' => false,
			'label'   => '',
		);
	}

	// A session status belongs on a session only. Triggers that run another post as a 'session'
	// entity (a lead for contact_form_submitted and the Messages triggers, a quote) would otherwise
	// get session_status written onto it and fire the status hooks, and their client email, with its ID.
	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	if ( 'session' === $entity_type && get_post_type( $entity_id ) !== $session_cpt ) {
		return array(
			'type'    => 'change_status',
			'success' => false,
			'label'   => __( 'skipped: not a session', 'mankai-crm' ),
		);
	}

	if ( 'session' === $entity_type && function_exists( 'mankai_portal_normalize_session_status_slug' ) ) {
		$status = mankai_portal_normalize_session_status_slug( $status );
	}
	$valid_session_statuses = function_exists( 'mankai_portal_get_valid_session_status_slugs' )
		? mankai_portal_get_valid_session_status_slugs()
		: array( 'payment_pending', 'booked', 'shoot_completed', 'delivered', 'cancelled', 'no_show' );
	// Invoices: only manual cancellation is allowed here; paid/open/partial/overdue/draft are derived from the ledger.
	$valid_invoice_statuses = array( 'canceled', 'cancelled' );

	$from_status = '';
	if ( 'session' === $entity_type && ! in_array( $status, $valid_session_statuses, true ) ) {
		return array(
			'type'    => 'change_status',
			'success' => false,
			'label'   => /* translators: %s: the status that was asked for */ sprintf( __( 'invalid status: %s', 'mankai-crm' ), $status ),
		);
	}
	if ( 'session' === $entity_type && function_exists( 'mankai_portal_validate_session_status_transition' ) ) {
		$from_status = mankai_portal_normalize_session_status_slug( (string) get_post_meta( $entity_id, 'mankai_session_status', true ) );
		if ( ! mankai_portal_validate_session_status_transition( $from_status, $status ) ) {
			return array(
				'type'    => 'change_status',
				'success' => false,
				'label'   => /* translators: 1: the session's current status, 2: the status that was asked for */ sprintf( __( 'invalid transition: %1$s → %2$s', 'mankai-crm' ), $from_status, $status ),
			);
		}
	}
	if ( 'invoice' === $entity_type && ! in_array( $status, $valid_invoice_statuses, true ) ) {
		return array(
			'type'    => 'change_status',
			'success' => false,
			'label'   => /* translators: %s: the status that was asked for */ sprintf( __( 'invalid status: %s', 'mankai-crm' ), $status ),
		);
	}

	$guard_key = $entity_type . '_' . $entity_id . '_' . $status;
	if ( isset( $guard[ $guard_key ] ) ) {
		return array(
			'type'    => 'change_status',
			'success' => false,
			'label'   => __( 'skipped: recursion guard', 'mankai-crm' ),
		);
	}
	$guard[ $guard_key ] = true;

	$meta_key = 'session' === $entity_type ? 'mankai_session_status' : 'mankai_invoice_status';
	update_post_meta( $entity_id, $meta_key, $status );

	if ( 'session' === $entity_type && $status !== $from_status ) {
		do_action( 'mankai_portal_session_status_changed', $entity_id, $status );
	}

	unset( $guard[ $guard_key ] );

	return array(
		'type'    => 'change_status',
		'success' => true,
		'label'   => $status,
	);
}

/**
 * Creates a conversation action card on the entity when a conversation exists.
 *
 * @param array $action    Action settings with title, description, and due_days.
 * @param int   $entity_id Entity post ID.
 * @return array           Result with type, success, and label.
 */
function mankai_portal_auto_action_create_action_item( $action, $entity_id ) {
	$title       = sanitize_text_field( (string) ( $action['title'] ?? '' ) );
	$description = isset( $action['description'] ) ? (string) $action['description'] : '';
	if ( function_exists( 'wp_kses_post' ) ) {
		$description = wp_kses_post( $description );
	}
	$due_days  = absint( $action['due_days'] ?? 0 );
	$entity_id = absint( $entity_id );

	if ( ! $title || ! $entity_id ) {
		return array(
			'type'    => 'create_action_item',
			'success' => false,
			'label'   => $title,
		);
	}

	$due_date = '';
	if ( $due_days > 0 ) {
		$due_date = function_exists( 'mankai_portal_local_ymd_plus_days' )
			? mankai_portal_local_ymd_plus_days( $due_days )
			: wp_date( 'Y-m-d', strtotime( '+' . $due_days . ' days' ) ); // wp_date() puts the UTC moment into the site's time zone.
	}

	$conversation_id = 0;
	if ( function_exists( 'mankai_portal_obligation_conversation_id' ) ) {
		$conversation_id = absint( mankai_portal_obligation_conversation_id( $entity_id ) );
	}
	if ( $conversation_id < 1 ) {
		return array(
			'type'    => 'create_action_item',
			'success' => false,
			'label'   => $title,
		);
	}

	$session_cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';
	$pt          = function_exists( 'get_post_type' ) ? (string) get_post_type( $entity_id ) : '';
	$session_id  = ( $session_cpt === $pt ) ? $entity_id : 0;

	$card_id = 0;
	$create  = array(
		'action_type' => 'custom',
		'title'       => $title,
		'body'        => $description,
		'due_at'      => ( '' !== $due_date ) ? $due_date : null,
		'cta_label'   => __( 'Mark done', 'mankai-crm' ),
		'session_id'  => $session_id,
		'project_id'  => $entity_id,
		'notify_mode' => 'now',
	);
	if ( function_exists( 'mankai_conv_card_staff_create' ) ) {
		$made    = mankai_conv_card_staff_create( $conversation_id, $create );
		$card_id = absint( is_array( $made ) ? ( $made['card_id'] ?? 0 ) : 0 );
	} elseif ( function_exists( 'mankai_conv_card_create' ) ) {
		$card_id = absint(
			mankai_conv_card_create(
				$conversation_id,
				array(
					'action_type'     => 'custom',
					'title'           => $title,
					'body'            => $description,
					'due_at'          => ( '' !== $due_date ) ? $due_date : null,
					'cta_label'       => __( 'Mark done', 'mankai-crm' ),
					'session_id'      => $session_id,
					'project_id'      => $entity_id,
					'notify'          => 1,
					'created_by_type' => 'workflow',
					'meta'            => array( 'source' => 'workflow' ),
				)
			)
		);
	}

	return array(
		'type'    => 'create_action_item',
		'success' => $card_id > 0,
		'label'   => $title,
	);
}

/**
 * Emails the studio address with the action subject and message.
 *
 * @param array  $action      Action settings with subject and message.
 * @param int    $entity_id   Entity post ID.
 * @param string $entity_type Entity type substituted into the message.
 * @return array              Result with type, success, and label.
 */
function mankai_portal_auto_action_notify_admin( $action, $entity_id, $entity_type ) {
	$subject = $action['subject'] ?? __( 'CRM Notification', 'mankai-crm' );
	$message = $action['message'] ?? '';

	if ( ! $message ) {
		return array(
			'type'    => 'notify_admin',
			'success' => false,
			'label'   => $subject,
		);
	}

	$entity_title = get_the_title( $entity_id );
	$subject      = str_replace( '{entity_title}', $entity_title, $subject );
	$message      = str_replace( '{entity_title}', $entity_title, $message );
	$message      = str_replace( '{entity_type}', $entity_type, $message );

	$admin_email = function_exists( 'mankai_portal_studio_email' ) ? mankai_portal_studio_email() : sanitize_email( (string) get_option( 'admin_email' ) );
	$headers     = array( 'Content-Type: text/html; charset=UTF-8' );
	$sent        = is_email( $admin_email ) ? wp_mail( $admin_email, $subject, wpautop( $message ), $headers ) : false;

	return array(
		'type'    => 'notify_admin',
		'success' => $sent,
		'label'   => $subject,
	);
}

/**
 * Workflow action: attach a questionnaire and email it once, as the free send on attach does (shared/questionnaire-emails.php).
 *
 * @param array<string, mixed> $action      Action settings (form_id).
 * @param int                  $entity_id   Session or lead post ID.
 * @param string               $entity_type session or lead.
 * @return array<string, mixed>
 */
function mankai_portal_auto_action_send_questionnaire( $action, $entity_id, $entity_type ) {
	$form_id = sanitize_key( $action['form_id'] ?? '' );
	if ( ! $form_id ) {
		return array(
			'type'    => 'send_questionnaire',
			'success' => false,
			'label'   => '',
		);
	}

	update_post_meta( $entity_id, '_mankai_questionnaire_form_id', $form_id );
	update_post_meta( $entity_id, 'mankai_questionnaire_completed', 0 );

	$client_uid = (int) get_post_meta( $entity_id, 'mankai_client_user_id', true );
	if ( $client_uid && function_exists( 'mankai_portal_questionnaire_email_once' ) ) {
		$fill_url = function_exists( 'mankai_portal_get_portal_route_url' ) ? mankai_portal_get_portal_route_url( 'questionnaire_fill' ) : home_url( '/account/questionnaire/' );
		// A4-06 / A4-07: the recipient is client_user_id (or project_id); resolve_live_recipient() ignores user_id.
		mankai_portal_questionnaire_email_once(
			$entity_id,
			$form_id,
			array(
				'entity_id'         => $entity_id,
				'entity_type'       => $entity_type,
				'project_id'        => ( 'lead' === $entity_type ) ? 0 : absint( $entity_id ),
				'session_id'        => ( 'lead' === $entity_type ) ? 0 : absint( $entity_id ),
				'user_id'           => $client_uid,
				'client_user_id'    => $client_uid,
				'form_id'           => $form_id,
				'questionnaire_url' => add_query_arg( 'id', $entity_id, $fill_url ),
			)
		);
	}

	return array(
		'type'    => 'send_questionnaire',
		'success' => true,
		'label'   => $form_id,
	);
}

/**
 * Writes one post meta field from the action onto the entity.
 *
 * @param array $action    Action settings with field and value.
 * @param int   $entity_id Entity post ID.
 * @return array           Result with type, success, and label.
 */
function mankai_portal_auto_action_set_meta_field( $action, $entity_id ) {
	$field = sanitize_key( $action['field'] ?? '' );
	$value = $action['value'] ?? '';

	if ( ! $field ) {
		return array(
			'type'    => 'set_meta_field',
			'success' => false,
			'label'   => '',
		);
	}

	update_post_meta( $entity_id, mankai_portal_meta_key( $field ), sanitize_text_field( $value ) );

	return array(
		'type'    => 'set_meta_field',
		'success' => true,
		'label'   => $field . ' = ' . $value,
	);
}

/**
 * Reserved IPv6 prefixes that filter_var() does not reject.
 *
 * FILTER_FLAG_NO_RES_RANGE understands IPv4 reserved space and a handful of
 * IPv6 specials, but it does not treat an address that *embeds* an IPv4 one as
 * reaching that IPv4 destination. ::ffff:169.254.169.254 is the cloud metadata
 * service; 64:ff9b::7f00:1 is 127.0.0.1 via NAT64. Both used to pass (audit
 * A7-01), so no DNS rebinding was needed - the very first request reached
 * internal space.
 *
 * @return array<int,array{0:string,1:int}> prefix => bit length.
 */
function mankai_portal_webhook_reserved_ipv6_prefixes() {
	return array(
		array( '::', 128 ),           // unspecified
		array( '::1', 128 ),          // loopback
		array( '::ffff:0:0', 96 ),    // IPv4-mapped
		array( '::', 96 ),            // IPv4-compatible (deprecated)
		array( '64:ff9b::', 96 ),     // NAT64 well-known
		array( '64:ff9b:1::', 48 ),   // NAT64 local-use
		array( '100::', 64 ),         // discard-only
		array( '2001::', 32 ),        // Teredo
		array( '2001:db8::', 32 ),    // documentation
		array( '2002::', 16 ),        // 6to4 (embeds IPv4)
		array( 'fc00::', 7 ),         // unique-local
		array( 'fe80::', 10 ),        // link-local
		array( 'ff00::', 8 ),         // multicast
	);
}

/**
 * Whether a packed address falls inside a packed prefix.
 *
 * @param string $packed_ip     inet_pton() output.
 * @param string $packed_prefix inet_pton() output.
 * @param int    $bits          Prefix length.
 * @return bool
 */
function mankai_portal_webhook_ip_in_prefix( $packed_ip, $packed_prefix, $bits ) {
	if ( strlen( $packed_ip ) !== strlen( $packed_prefix ) ) {
		return false;
	}
	$whole = intdiv( $bits, 8 );
	$rest  = $bits % 8;
	if ( $whole > 0 && strncmp( $packed_ip, $packed_prefix, $whole ) !== 0 ) {
		return false;
	}
	if ( 0 === $rest ) {
		return true;
	}
	if ( ! isset( $packed_ip[ $whole ], $packed_prefix[ $whole ] ) ) {
		return false;
	}
	$mask = 0xFF << ( 8 - $rest ) & 0xFF;
	return ( ord( $packed_ip[ $whole ] ) & $mask ) === ( ord( $packed_prefix[ $whole ] ) & $mask );
}

/**
 * Extract the IPv4 address embedded in an IPv6 one, if any.
 *
 * Covers IPv4-mapped (::ffff:a.b.c.d), IPv4-compatible (::a.b.c.d), NAT64
 * (64:ff9b::a.b.c.d) and 6to4 (2002:aabb:ccdd::/48), all of which reach the
 * embedded IPv4 destination.
 *
 * @param string $ip IPv6 address.
 * @return string IPv4 dotted quad, or '' when none is embedded.
 */
function mankai_portal_webhook_embedded_ipv4( $ip ) {
	$packed = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- it warns on a malformed address or a failed lookup; the false that follows is handled.
	if ( false === $packed || 16 !== strlen( $packed ) ) {
		return '';
	}

	$embeds_last_four = false;
	foreach ( array( array( '::ffff:0:0', 96 ), array( '::', 96 ), array( '64:ff9b::', 96 ), array( '64:ff9b:1::', 48 ) ) as $prefix ) {
		$packed_prefix = @inet_pton( $prefix[0] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- it warns on a malformed address or a failed lookup; the false that follows is handled.
		if ( false !== $packed_prefix && mankai_portal_webhook_ip_in_prefix( $packed, $packed_prefix, $prefix[1] ) ) {
			$embeds_last_four = true;
			break;
		}
	}
	if ( $embeds_last_four ) {
		$v4 = @inet_ntop( substr( $packed, 12, 4 ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- it warns on a malformed address or a failed lookup; the false that follows is handled.
		return is_string( $v4 ) ? $v4 : '';
	}

	// 6to4 carries the IPv4 address in bytes 2-5.
	$packed_6to4 = @inet_pton( '2002::' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- it warns on a malformed address or a failed lookup; the false that follows is handled.
	if ( false !== $packed_6to4 && mankai_portal_webhook_ip_in_prefix( $packed, $packed_6to4, 16 ) ) {
		$v4 = @inet_ntop( substr( $packed, 2, 4 ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- it warns on a malformed address or a failed lookup; the false that follows is handled.
		return is_string( $v4 ) ? $v4 : '';
	}

	return '';
}

/**
 * Whether an IP string is acceptable for outbound workflow webhooks.
 *
 * Blocks RFC1918, loopback, link-local and reserved space - and, unlike
 * filter_var() alone, blocks IPv6 addresses that *reach* those destinations by
 * embedding an IPv4 address or by sitting in reserved IPv6 space (audit A7-01).
 *
 * @param string $ip IPv4 or IPv6 address.
 * @return bool True if the IP is safe to request.
 */
function mankai_portal_webhook_ip_is_public_safe( $ip ) {
	$ip = trim( (string) $ip );
	if ( '' === $ip ) {
		return false;
	}

	// Strip a zone index (fe80::1%eth0) before any comparison.
	$percent = strpos( $ip, '%' );
	if ( false !== $percent ) {
		$ip = substr( $ip, 0, $percent );
	}

	if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_IPV6 ) ) {
		return false;
	}

	if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
		$packed = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- it warns on a malformed address or a failed lookup; the false that follows is handled.
		if ( false === $packed ) {
			return false;
		}
		foreach ( mankai_portal_webhook_reserved_ipv6_prefixes() as $prefix ) {
			$packed_prefix = @inet_pton( $prefix[0] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- it warns on a malformed address or a failed lookup; the false that follows is handled.
			if ( false === $packed_prefix ) {
				continue;
			}
			if ( mankai_portal_webhook_ip_in_prefix( $packed, $packed_prefix, $prefix[1] ) ) {
				// ::ffff:203.0.113.5 is a genuine public host reached over v4,
				// so judge it by the address it actually reaches rather than
				// refusing every mapped address outright.
				$embedded = mankai_portal_webhook_embedded_ipv4( $ip );
				if ( '' !== $embedded ) {
					return mankai_portal_webhook_ip_is_public_safe( $embedded );
				}
				return false;
			}
		}
		return (bool) filter_var(
			$ip,
			FILTER_VALIDATE_IP,
			FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
		);
	}

	return (bool) filter_var(
		$ip,
		FILTER_VALIDATE_IP,
		FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
	);
}

/**
 * Validate webhook URL against SSRF: scheme/host checks plus resolution to non-private IPs.
 *
 * @param string $url Full URL after sanitization.
 * @return bool True if the URL may be requested.
 */
function mankai_portal_webhook_url_passes_ssrf_check( $url ) {
	if ( ! function_exists( 'wp_http_validate_url' ) || ! wp_http_validate_url( $url ) ) {
		return false;
	}

	$host = wp_parse_url( $url, PHP_URL_HOST );
	if ( ! is_string( $host ) || '' === $host ) {
		return false;
	}

	$host_lower = strtolower( $host );
	if ( 'localhost' === $host_lower ) {
		return false;
	}
	// Link-local / mDNS style names that never resolve to public endpoints.
	if ( preg_match( '/\\.local$/', $host_lower ) ) {
		return false;
	}

	$as_ip = filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_IPV6 );
	if ( false !== $as_ip ) {
		return mankai_portal_webhook_ip_is_public_safe( $as_ip );
	}

	$ipv4_list = function_exists( 'gethostbynamel' ) ? gethostbynamel( $host ) : false;
	if ( false !== $ipv4_list && is_array( $ipv4_list ) ) {
		foreach ( $ipv4_list as $resolved ) {
			if ( ! mankai_portal_webhook_ip_is_public_safe( $resolved ) ) {
				return false;
			}
		}
	}

	$has_any_record = ( false !== $ipv4_list && is_array( $ipv4_list ) && array() !== $ipv4_list );
	if ( function_exists( 'dns_get_record' ) ) {
		$aaaa = @dns_get_record( $host, DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- it warns on a malformed address or a failed lookup; the false that follows is handled.
		if ( is_array( $aaaa ) ) {
			foreach ( $aaaa as $rec ) {
				if ( empty( $rec['ipv6'] ) ) {
					continue;
				}
				$has_any_record = true;
				if ( ! mankai_portal_webhook_ip_is_public_safe( $rec['ipv6'] ) ) {
					return false;
				}
			}
		}
		if ( ! $has_any_record ) {
			$a = @dns_get_record( $host, DNS_A ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- it warns on a malformed address or a failed lookup; the false that follows is handled.
			if ( is_array( $a ) ) {
				foreach ( $a as $rec ) {
					if ( empty( $rec['ip'] ) ) {
						continue;
					}
					$has_any_record = true;
					if ( ! mankai_portal_webhook_ip_is_public_safe( $rec['ip'] ) ) {
						return false;
					}
				}
			}
		}
	}

	return $has_any_record;
}

/**
 * Posts a JSON payload about the entity to the action URL when that URL passes the SSRF check.
 *
 * @param array  $action      Action settings. url is the destination.
 * @param int    $entity_id   Entity post ID.
 * @param string $entity_type Entity type included in the payload.
 * @param array  $context     Trigger context.
 * @return array              Result with type, success, label, and sometimes http_code.
 */
function mankai_portal_auto_action_fire_webhook( $action, $entity_id, $entity_type, $context = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- the shared signature of every action runner.
	$url = esc_url_raw( (string) ( $action['url'] ?? '' ) );
	if ( ! $url ) {
		return array(
			'type'    => 'fire_webhook',
			'success' => false,
			'label'   => __( 'URL empty', 'mankai-crm' ),
		);
	}

	if ( ! mankai_portal_webhook_url_passes_ssrf_check( $url ) ) {
		mankai_log( 'Mankai CRM: Webhook URL blocked by SSRF protection: ' . $url );
		return array(
			'type'    => 'fire_webhook',
			'success' => false,
			'label'   => __( 'URL blocked by SSRF protection', 'mankai-crm' ),
		);
	}

	$post         = get_post( $entity_id );
	$client_id    = $post ? (int) get_post_meta( $entity_id, 'mankai_client_user_id', true ) : 0;
	$client_email = '';
	if ( $client_id ) {
		$user = get_userdata( $client_id );
		if ( $user ) {
			$client_email = $user->user_email;
		}
	}

	$payload = array(
		'event'        => 'workflow_webhook',
		'entity_id'    => $entity_id,
		'entity_type'  => $entity_type,
		'title'        => $post ? $post->post_title : '',
		'client_id'    => $client_id,
		'client_email' => $client_email,
		'timestamp'    => gmdate( DATE_ATOM ),
		'site_url'     => home_url(),
	);

	$response = wp_remote_post(
		$url,
		array(
			'timeout'     => 5,
			'blocking'    => true,
			// The SSRF check runs once, before the request. WordPress follows up
			// to five redirects by default and nothing re-validates the new
			// destination, so a public host could bounce us into internal space
			// (audit A7-01). Refuse redirects outright.
			'redirection' => 0,
			'headers'     => array( 'Content-Type' => 'application/json' ),
			'body'        => wp_json_encode( $payload ),
			'data_format' => 'body',
		)
	);

	if ( is_wp_error( $response ) ) {
		$msg = $response->get_error_message();
		mankai_log( 'Mankai CRM: workflow webhook failed (entity ' . (int) $entity_id . '): ' . $msg );
		return array(
			'type'    => 'fire_webhook',
			'success' => false,
			'label'   => /* translators: %s: the error the webhook call returned */ sprintf( __( 'Webhook failed: %s', 'mankai-crm' ), $msg ),
		);
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	$ok   = $code >= 200 && $code < 300;

	if ( ! $ok ) {
		mankai_log(
			'Mankai CRM: workflow webhook HTTP ' . $code . ' (entity ' . (int) $entity_id . ') ' . $url
		);
		return array(
			'type'      => 'fire_webhook',
			'success'   => false,
			'label'     => /* translators: %s: the HTTP status code the webhook answered with */ sprintf( __( 'Webhook HTTP %s', 'mankai-crm' ), $code ),
			'http_code' => $code,
		);
	}

	return array(
		'type'      => 'fire_webhook',
		'success'   => true,
		'label'     => $url,
		'http_code' => $code,
	);
}

/**
 * Sends a document template to the entity through the document module.
 *
 * @param array  $action      Action settings. template_id selects the document.
 * @param int    $entity_id   Project or entity post ID.
 * @param string $entity_type Entity type supplied by the caller.
 * @return array              Result with type, success, and label.
 */
function mankai_portal_auto_action_send_document( $action, $entity_id, $entity_type ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- the shared signature of every action runner.
	$template_id = sanitize_text_field( $action['template_id'] ?? '' );
	if ( ! $template_id ) {
		return array(
			'type'    => 'send_document',
			'success' => false,
			'label'   => __( 'No template_id', 'mankai-crm' ),
		);
	}
	if ( ! function_exists( 'mankai_portal_doc_send_to_project' ) ) {
		return array(
			'type'    => 'send_document',
			'success' => false,
			'label'   => __( 'Document module not loaded', 'mankai-crm' ),
		);
	}
	$result = mankai_portal_doc_send_to_project( $template_id, $entity_id );
	$ok     = ! is_wp_error( $result );
	return array(
		'type'    => 'send_document',
		'success' => $ok,
		'label'   => $template_id,
	);
}

// ─── Delay Queue (durable jobs table — DATA-001) ─────────────
// Steps are queued with their trigger's context by mankai_portal_automation_queue_item() (queue-context.php).

/**
 * DATA-001: one-time, idempotent migration of the legacy serialized-option
 * queues into the durable jobs table. The legacy options are deleted only
 * AFTER every pending row was inserted; a verified backup copy is retained
 * under *_migrated_backup for manual rollback (DATA-005 discipline).
 */
function mankai_portal_automation_migrate_option_queues() {
	if ( ! function_exists( 'mankai_portal_jobs_enqueue' ) || ! mankai_portal_jobs_ready() ) {
		return;
	}
	if ( get_option( 'mankai_portal_automation_queues_migrated' ) ) {
		return;
	}

	$all_ok = true;

	$legacy = get_option( MANKAI_PORTAL_OPT_AUTOMATION_QUEUE, array() );
	if ( is_array( $legacy ) && ! empty( $legacy ) ) {
		foreach ( $legacy as $item ) {
			if ( 'pending' !== ( $item['status'] ?? '' ) ) {
				continue;
			}
			$due   = strtotime( (string) ( $item['scheduled_at'] ?? '' ) . ' UTC' );
			$delay = $due ? max( 0, $due - time() ) : 0;
			$id    = mankai_portal_jobs_enqueue(
				'automation',
				array(
					'workflow_id'    => (string) ( $item['workflow_id'] ?? '' ),
					'entity_type'    => (string) ( $item['entity_type'] ?? '' ),
					'resume_node_id' => (string) ( $item['resume_node_id'] ?? '' ),
					'context'        => mankai_portal_wf_queue_pack_context( $item['context'] ?? array() ),
				),
				array(
					'delay_seconds'   => $delay,
					'entity_id'       => absint( $item['entity_id'] ?? 0 ),
					'idempotency_key' => 'legacy_' . (string) ( $item['queue_id'] ?? md5( wp_json_encode( $item ) ) ),
					'replace_pending' => false,
				)
			);
			if ( ! $id ) {
				$all_ok = false;
			}
		}
		update_option( MANKAI_PORTAL_OPT_AUTOMATION_QUEUE . '_migrated_backup', $legacy, false );
	}

	$legacy_er = get_option( MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_RETRY_QUEUE, array() );
	if ( is_array( $legacy_er ) && ! empty( $legacy_er ) ) {
		foreach ( $legacy_er as $item ) {
			if ( 'pending' !== ( $item['status'] ?? '' ) ) {
				continue;
			}
			$due   = strtotime( (string) ( $item['next_retry_at'] ?? '' ) . ' UTC' );
			$delay = $due ? max( 0, $due - time() ) : 60;
			$id    = mankai_portal_jobs_enqueue(
				'email_retry',
				array(
					'event_key'   => (string) ( $item['event_key'] ?? '' ),
					'entity_type' => (string) ( $item['entity_type'] ?? 'session' ),
					'workflow_id' => (string) ( $item['workflow_id'] ?? '' ),
					'failures'    => absint( $item['failures'] ?? 1 ),
				),
				array(
					'delay_seconds'   => $delay,
					'entity_id'       => absint( $item['entity_id'] ?? 0 ),
					'max_attempts'    => (int) apply_filters( 'mankai_portal_automation_email_retry_max_failures', 4 ),
					'idempotency_key' => 'er_' . sanitize_key( (string) ( $item['event_key'] ?? '' ) ) . '_' . absint( $item['entity_id'] ?? 0 ),
					'replace_pending' => false,
				)
			);
			if ( ! $id ) {
				$all_ok = false;
			}
		}
		update_option( MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_RETRY_QUEUE . '_migrated_backup', $legacy_er, false );
	}

	// DATA-005 discipline: only clear the source once EVERY row landed.
	if ( $all_ok ) {
		delete_option( MANKAI_PORTAL_OPT_AUTOMATION_QUEUE );
		delete_option( MANKAI_PORTAL_OPT_AUTOMATION_EMAIL_RETRY_QUEUE );
		update_option( 'mankai_portal_automation_queues_migrated', '1', false );
	} else {
		mankai_log( 'Mankai CRM: automation queue migration incomplete; legacy options retained for next attempt.' );
	}
}

/**
 * Drop automation queue rows targeting a post that is being deleted or trashed.
 *
 * @param int $entity_id Post ID removed from the queue when matched as entity_id.
 * @return int Number of queue items removed.
 */
function mankai_portal_automation_remove_queue_items_for_entity( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return 0;
	}

	$removed = 0;
	if ( function_exists( 'mankai_portal_jobs_cancel_for_entity' ) ) {
		// Cancels BOTH automation and email_retry jobs for the entity.
		$removed = (int) mankai_portal_jobs_cancel_for_entity( $entity_id );
	}

	// Legacy option queue (pre-migration installs).
	if ( defined( 'MANKAI_PORTAL_OPT_AUTOMATION_QUEUE' ) ) {
		$queue = get_option( MANKAI_PORTAL_OPT_AUTOMATION_QUEUE, array() );
		if ( is_array( $queue ) && ! empty( $queue ) ) {
			$before = count( $queue );
			$queue  = array_values(
				array_filter(
					$queue,
					function ( $item ) use ( $entity_id ) {
						return absint( $item['entity_id'] ?? 0 ) !== $entity_id;
					}
				)
			);
			if ( count( $queue ) !== $before ) {
				update_option( MANKAI_PORTAL_OPT_AUTOMATION_QUEUE, $queue, false );
				$removed += $before - count( $queue );
			}
		}
	}

	if ( function_exists( 'mankai_portal_automation_remove_email_retry_items_for_entity' ) ) {
		mankai_portal_automation_remove_email_retry_items_for_entity( $entity_id );
	}

	return $removed;
}

/**
 * Remove stale pending rows (scheduled time &gt; N days ago) and enforce a max pending count.
 * Keeps the earliest-due items when over cap. Logs a warning when anything is removed.
 *
 * @return void
 */
function mankai_portal_automation_prune_queue() {
	// DATA-001: durable jobs prune (retention for done/failed/stale rows).
	if ( function_exists( 'mankai_portal_jobs_prune' ) && mankai_portal_jobs_ready() ) {
		mankai_portal_jobs_prune();
	}

	if ( ! defined( 'MANKAI_PORTAL_OPT_AUTOMATION_QUEUE' ) ) {
		return;
	}

	// Legacy option queue (pre-migration installs only).
	$queue = get_option( MANKAI_PORTAL_OPT_AUTOMATION_QUEUE, array() );
	if ( ! is_array( $queue ) || empty( $queue ) ) {
		return;
	}

	$max_pending = (int) apply_filters( 'mankai_portal_automation_queue_max_pending', (int) MANKAI_PORTAL_AUTOMATION_QUEUE_MAX_PENDING );
	if ( $max_pending < 1 ) {
		$max_pending = (int) MANKAI_PORTAL_AUTOMATION_QUEUE_MAX_PENDING;
	}

	$stale_days = (int) apply_filters( 'mankai_portal_automation_queue_stale_days', (int) MANKAI_PORTAL_AUTOMATION_QUEUE_STALE_DAYS );
	if ( $stale_days < 1 ) {
		$stale_days = (int) MANKAI_PORTAL_AUTOMATION_QUEUE_STALE_DAYS;
	}

	$stale_cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $stale_days * DAY_IN_SECONDS ) );

	$pruned_stale = 0;
	$kept         = array();
	foreach ( $queue as $item ) {
		$sched = (string) ( $item['scheduled_at'] ?? '' );
		if ( '' !== $sched && $sched < $stale_cutoff ) {
			++$pruned_stale;
			continue;
		}
		$kept[] = $item;
	}

	$capped = 0;
	if ( count( $kept ) > $max_pending ) {
		usort(
			$kept,
			function ( $a, $b ) {
				return strcmp( (string) ( $a['scheduled_at'] ?? '' ), (string) ( $b['scheduled_at'] ?? '' ) );
			}
		);
		$capped = count( $kept ) - $max_pending;
		$kept   = array_slice( $kept, 0, $max_pending );
	}

	if ( $pruned_stale > 0 || $capped > 0 ) {
		update_option( MANKAI_PORTAL_OPT_AUTOMATION_QUEUE, array_values( $kept ), false );
		mankai_log(
			sprintf(
				'Warning: Mankai CRM automation queue pruned %d stale item(s) (scheduled before %s) and dropped %d item(s) over pending cap (%d).',
				$pruned_stale,
				$stale_cutoff,
				$capped,
				$max_pending
			)
		);
	}
}

/**
 * Process due automation queue rows (durable jobs table — DATA-001).
 *
 * Rows for entities that are not in allowed post statuses (default: publish only) are cancelled without executing.
 * Filter: `mankai_portal_automation_queue_allowed_post_statuses`.
 */
function mankai_portal_automation_process_queue() {
	if ( ! function_exists( 'mankai_portal_jobs_claim' ) || ! mankai_portal_jobs_ready() ) {
		return;
	}

	mankai_portal_automation_migrate_option_queues();

	$batch = mankai_portal_jobs_claim( 'automation', (int) apply_filters( 'mankai_portal_automation_queue_batch_size', 50 ) );

	foreach ( $batch as $job ) {
		$payload     = $job['payload'];
		$q_entity_id = absint( $job['entity_id'] );
		$entity_post = $q_entity_id ? get_post( $q_entity_id ) : null;

		if ( ! $q_entity_id || ! $entity_post ) {
			mankai_portal_jobs_complete( $job['id'], $job['claim_token'] ?? '' );
			continue;
		}

		// Defense-in-depth: do not run delayed actions against trashed/draft/non-active posts (cleanup on delete remains primary).
		$allowed_statuses = apply_filters( 'mankai_portal_automation_queue_allowed_post_statuses', array( 'publish' ), $payload, $q_entity_id );
		if ( ! is_array( $allowed_statuses ) || empty( $allowed_statuses ) ) {
			$allowed_statuses = array( 'publish' );
		}
		$allowed_statuses = array_map( 'strval', $allowed_statuses );
		$post_status      = get_post_status( $entity_post );
		if ( ! $post_status || ! in_array( $post_status, $allowed_statuses, true ) ) {
			mankai_portal_jobs_complete( $job['id'], $job['claim_token'] ?? '' );
			continue;
		}

		$wf = mankai_portal_wf_get( (string) ( $payload['workflow_id'] ?? '' ) );
		if ( ! $wf ) {
			mankai_portal_jobs_fail( $job['id'], 'workflow missing', 0, false, $job['claim_token'] ?? '' );
			continue;
		}
		if ( empty( $wf['enabled'] ) || ( empty( $wf['_system'] ) && ! mankai_portal_wf_custom_may_run() ) ) {
			mankai_portal_jobs_complete( $job['id'], $job['claim_token'] ?? '' ); // Off, or held by the update's step.
			continue;
		}

		$resume = isset( $payload['resume_node_id'] ) && '' !== $payload['resume_node_id'] ? (string) $payload['resume_node_id'] : null;

		// REL-002: a throwing workflow fails THIS job with a bounded retry;
		// the rest of the batch continues.
		try {
			mankai_portal_automation_execute(
				$wf,
				$q_entity_id,
				(string) ( $payload['entity_type'] ?? '' ),
				$resume,
				mankai_portal_wf_queue_unpack_context( $payload )
			);
			mankai_portal_jobs_complete( $job['id'], $job['claim_token'] ?? '' );
		} catch ( \Throwable $e ) {
			mankai_portal_automation_record_workflow_failure( $wf, $q_entity_id, (string) ( $payload['entity_type'] ?? '' ), $e );
			mankai_portal_jobs_fail( $job['id'], $e->getMessage(), 5 * MINUTE_IN_SECONDS, true, $job['claim_token'] ?? '' );
		}
	}
}

// ─── Scheduled Trigger Evaluator ─────────────────────────────

/**
 * Whether a workflow should run through the scheduled-trigger evaluator: every workflow that is on, custom or
 * system (a system row carries an event trigger, so no scheduled evaluator picks it up).
 *
 * @param array $wf Workflow array.
 * @return bool
 */
function mankai_portal_automation_should_evaluate_scheduled_workflow( $wf ) {
	return ! empty( $wf['enabled'] ) && ( ! empty( $wf['_system'] ) || mankai_portal_wf_custom_may_run() );
}

require_once __DIR__ . '/scheduled-triggers.php';

// ─── Hook Wiring ─────────────────────────────────────────────
// Each event hook dispatches to the automation engine with the appropriate context.

add_action(
	'mankai_portal_session_created',
	function ( $post_id, $source ) {
		mankai_portal_automation_dispatch(
			'session_created',
			array(
				'entity_id'   => $post_id,
				'entity_type' => 'session',
				'source'      => $source,
			)
		);
	},
	20,
	2
);

add_action(
	'mankai_portal_session_status_changed',
	function ( $post_id, $new_status ) {
		mankai_portal_automation_dispatch(
			'session_status_changed',
			array(
				'entity_id'   => $post_id,
				'entity_type' => 'session',
				'new_status'  => $new_status,
			)
		);
	},
	20,
	2
);

add_action(
	'mankai_portal_booking_submitted',
	function ( $session_id, $user_id, $values ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- the hook passes all three.
		mankai_portal_automation_dispatch(
			'session_booked',
			array(
				'entity_id'   => $session_id,
				'entity_type' => 'session',
				'user_id'     => $user_id,
			)
		);
	},
	20,
	3
);

add_action(
	'mankai_portal_payment_recorded',
	function ( $pay_id, $entity_id, $user_id ) {
		mankai_portal_automation_dispatch(
			'payment_received',
			array(
				'entity_id'   => $entity_id,
				'entity_type' => 'session',
				'payment_id'  => $pay_id,
				'user_id'     => $user_id,
			)
		);
	},
	20,
	3
);

add_action(
	'mankai_portal_document_sent',
	function ( $instance, $entity_id ) {
		mankai_portal_automation_dispatch(
			'contract_sent',
			array(
				'entity_id'   => $entity_id,
				'entity_type' => 'session',
			)
		);
	},
	20,
	2
);

add_action(
	'mankai_portal_document_signed',
	function ( $instance_id, $entity_id, $user_id = 0 ) {
		mankai_portal_automation_dispatch(
			'contract_signed',
			array(
				'entity_id'   => $entity_id,
				'entity_type' => 'session',
				'user_id'     => $user_id,
			)
		);
	},
	20,
	3
);

add_action(
	'mankai_portal_gallery_created',
	function ( $post_id, $data ) {
		$session_id = absint( $data['session_id'] ?? 0 );
		mankai_portal_automation_dispatch(
			'gallery_created',
			array(
				'entity_id'   => $session_id ? $session_id : $post_id,
				'entity_type' => 'session',
				'gallery_id'  => $post_id,
			)
		);
	},
	20,
	2
);

add_action(
	'mankai_portal_gallery_published',
	function ( $gallery_id ) {
		$session_id = (int) get_post_meta( $gallery_id, 'mankai_session_id', true );
		mankai_portal_automation_dispatch(
			'gallery_published',
			array(
				'entity_id'   => $session_id ? $session_id : $gallery_id,
				'entity_type' => 'session',
				'gallery_id'  => $gallery_id,
			)
		);
	},
	20,
	1
);

add_action(
	'mankai_portal_gallery_delivered',
	function ( $gallery_id, $session_id = 0, $user_id = 0 ) {
		if ( ! $session_id ) {
			$session_id = (int) get_post_meta( $gallery_id, 'mankai_session_id', true );
		}
		mankai_portal_automation_dispatch(
			'gallery_delivered',
			array(
				'entity_id'   => $session_id ? $session_id : $gallery_id,
				'entity_type' => 'session',
				'gallery_id'  => $gallery_id,
				'user_id'     => $user_id,
			)
		);
	},
	20,
	3
);

// Lead Form Submitted, Lead Appointment Scheduled, Intake Form Submitted, Lead Converted to Client.
require_once __DIR__ . '/lead-triggers.php';

// Custom task cards: same trigger key saved workflows already use.
add_action(
	'mankai_conv_card_completed',
	function ( $card, $source = '' ) {
		unset( $source );
		if ( ! is_array( $card ) ) {
			return;
		}
		if ( 'custom' !== sanitize_key( (string) ( $card['action_type'] ?? '' ) ) ) {
			return;
		}
		$entity_id = absint( $card['session_id'] ?? 0 );
		if ( $entity_id < 1 ) {
			$entity_id = absint( $card['project_id'] ?? 0 );
		}
		$meta    = function_exists( 'mankai_conv_card_meta_array' ) ? mankai_conv_card_meta_array( $card ) : array();
		$item_id = sanitize_key( (string) ( $meta['legacy_item_id'] ?? ( $meta['item_id'] ?? '' ) ) );
		if ( '' === $item_id ) {
			$item_id = 'card_' . absint( $card['id'] ?? 0 );
		}
		mankai_portal_automation_dispatch(
			'action_item_completed',
			array(
				'entity_id'   => $entity_id,
				'entity_type' => 'session',
				'item_id'     => $item_id,
				'title'       => sanitize_text_field( (string) ( $card['title'] ?? '' ) ),
				'card_id'     => absint( $card['id'] ?? 0 ),
			)
		);
	},
	20,
	2
);

add_action(
	'mankai_portal_gallery_selections_submitted',
	function ( $gallery_id, $user_id ) {
		$session_id = (int) get_post_meta( $gallery_id, 'mankai_session_id', true );
		mankai_portal_automation_dispatch(
			'form_completed',
			array(
				'entity_id'   => $session_id ? $session_id : $gallery_id,
				'entity_type' => 'session',
				'gallery_id'  => $gallery_id,
				'user_id'     => $user_id,
			)
		);
	},
	20,
	2
);

// ─── Messages Hooks ──────────────────────────────────────────
// comm_thread_created and comm_reply_received fire from Messages (the inbox's
// hooks went with it), and "Send a message" replies there.

require_once __DIR__ . '/messages-triggers.php';
require_once __DIR__ . '/messages-actions.php';

// ─── Quote Hooks ─────────────────────────────────────────────

add_action(
	'mankai_quote_sent',
	function ( $quote_id ) {
		$quote_id = absint( $quote_id );
		if ( ! $quote_id ) {
			return;
		}
		mankai_portal_automation_dispatch(
			'quote_sent',
			array(
				'entity_id'   => $quote_id,
				'entity_type' => 'session',
				'quote_id'    => $quote_id,
			)
		);
	},
	20,
	1
);

add_action(
	'mankai_quote_approved',
	function ( $quote_id, $entity_id ) {
		$quote_id  = absint( $quote_id );
		$entity_id = absint( $entity_id );
		if ( ! $entity_id ) {
			return;
		}
		mankai_portal_automation_dispatch(
			'quote_approved',
			array(
				'entity_id'   => $entity_id,
				'entity_type' => 'session',
				'quote_id'    => $quote_id,
			)
		);
	},
	20,
	2
);

add_action(
	'mankai_quote_changes_requested',
	function ( $quote_id, $message ) {
		$quote_id = absint( $quote_id );
		if ( ! $quote_id ) {
			return;
		}
		mankai_portal_automation_dispatch(
			'quote_changes_requested',
			array(
				'entity_id'   => $quote_id,
				'entity_type' => 'session',
				'quote_id'    => $quote_id,
				'message'     => $message,
			)
		);
	},
	20,
	2
);

add_action(
	'mankai_quote_declined',
	function ( $quote_id, $message ) {
		$quote_id = absint( $quote_id );
		if ( ! $quote_id ) {
			return;
		}
		mankai_portal_automation_dispatch(
			'quote_declined',
			array(
				'entity_id'   => $quote_id,
				'entity_type' => 'session',
				'quote_id'    => $quote_id,
				'message'     => $message,
			)
		);
	},
	20,
	2
);

// ─── Contact Form Hook ──────────────────────────────────────

add_action(
	'mankai_portal_contact_form_submitted',
	function ( $lead_id, $email, $fields, $form_mode ) {
		$lead_id = absint( $lead_id );
		if ( ! $lead_id ) {
			return;
		}
		mankai_portal_automation_dispatch(
			'contact_form_submitted',
			array(
				'entity_id'   => $lead_id,
				'entity_type' => 'session',
				'lead_id'     => $lead_id,
				'email'       => $email,
				'form_mode'   => $form_mode,
			)
		);
	},
	20,
	4
);

// ─── Questionnaire Completed Hook ────────────────────────────

add_action(
	'mankai_portal_questionnaire_completed',
	function ( $entity_id ) {
		$entity_id = absint( $entity_id );
		if ( ! $entity_id ) {
			return;
		}
		mankai_portal_automation_dispatch(
			'questionnaire_completed',
			array(
				'entity_id'   => $entity_id,
				'entity_type' => 'session',
			)
		);
	},
	20,
	1
);

// ─── Update Added Hook ───────────────────────────────────────

add_action(
	'mankai_portal_project_update_added',
	function ( $entity_id ) {
		$entity_id = absint( $entity_id );
		if ( ! $entity_id ) {
			return;
		}
		mankai_portal_automation_dispatch(
			'project_update_added',
			array(
				'entity_id'   => $entity_id,
				'entity_type' => 'session',
			)
		);
	},
	20,
	1
);

// ─── Session Type Presets ────────────────────────────────────

/**
 * Apply a new session's type presets once. Its workflow runs only when on, through mankai_portal_wf_execute(),
 * which refuses a system workflow (it repeats an email the plugin sends anyway).
 *
 * @param int    $session_id Session post ID.
 * @param string $source     admin, booking, calendar_quick or quote.
 * @return void
 */
function mankai_portal_automation_apply_session_presets( $session_id, $source = 'admin' ) {
	$session_id = absint( $session_id );
	if ( ! $session_id || get_post_meta( $session_id, '_mankai_presets_applied', true ) ) {
		return;
	}

	$session_type_key = (string) get_post_meta( $session_id, 'mankai_session_type', true );
	if ( ! $session_type_key ) {
		return;
	}

	$foundation = get_option( MANKAI_PORTAL_OPT_PORTAL_FOUNDATION, array() );
	$types      = $foundation['session_types'] ?? array();
	$st_data    = null;
	foreach ( $types as $st ) {
		if ( ( $st['key'] ?? '' ) === $session_type_key ) {
			$st_data = $st;
			break;
		}
	}

	if ( ! $st_data ) {
		return;
	}

	update_post_meta( $session_id, '_mankai_presets_applied', current_time( 'mysql' ) );

	$wf_id = (string) ( $st_data['preset_workflow_id'] ?? '' );
	$wf    = '' !== $wf_id ? mankai_portal_wf_get( $wf_id ) : null;
	if ( $wf && ! empty( $wf['enabled'] ) ) {
		mankai_portal_wf_execute( $wf_id, $session_id );
	}

	$contract_tpl            = $st_data['preset_contract_template_id'] ?? '';
	$contract_already_signed = ! empty( get_post_meta( $session_id, 'mankai_contract_signed', true ) );
	$send_unsigned           = function_exists( 'mankai_fb_should_send_unsigned_preset_contract' )
		? mankai_fb_should_send_unsigned_preset_contract( (string) $source, (bool) $contract_already_signed )
		: ( 'booking' !== $source && ! $contract_already_signed );
	if ( $contract_tpl && function_exists( 'mankai_portal_doc_send_to_project' ) && $send_unsigned ) {
		mankai_portal_doc_send_to_project( $contract_tpl, $session_id );
	}

	$form_id = $st_data['preset_form_id'] ?? '';
	if ( $form_id ) {
		$existing_form    = (string) get_post_meta( $session_id, '_mankai_questionnaire_form_id', true );
		$existing_answers = get_post_meta( $session_id, '_mankai_questionnaire_answers', true );
		$already_answered = ! empty( $existing_answers ) && $existing_form === (string) $form_id;

		update_post_meta( $session_id, '_mankai_questionnaire_form_id', $form_id );
		if ( ! $already_answered ) {
			update_post_meta( $session_id, 'mankai_questionnaire_completed', 0 );
		}
	}

	$auto_gallery = ! empty( $st_data['preset_gallery_enabled'] );
	if ( $auto_gallery && function_exists( 'mankai_portal_create_gallery' ) ) {
		$client_uid = (int) get_post_meta( $session_id, 'mankai_client_user_id', true );
		$included   = absint( $st_data['preset_included_images'] ?? $st_data['max_gallery_images'] ?? 0 );

		$gallery_data = array(
			'title'        => /* translators: %s: the session's title */ sprintf( __( '%s Gallery', 'mankai-crm' ), get_the_title( $session_id ) ),
			'session_id'   => $session_id,
			'client_uid'   => $client_uid,
			'status'       => 'draft',
			'gallery_mode' => 'standard',
		);

		$gallery_id = mankai_portal_create_gallery( $gallery_data );
		if ( $gallery_id && ! is_wp_error( $gallery_id ) && $included ) {
			update_post_meta( $gallery_id, 'mankai_selection_limit', $included );
			update_post_meta( $session_id, 'mankai_included_images', $included );
		}
	}
}

add_action( 'mankai_portal_session_created', 'mankai_portal_automation_apply_session_presets', 30, 2 );

// ─── Cron Registration ───────────────────────────────────────

add_filter( 'cron_schedules', 'mankai_portal_automation_register_cron_schedules' );
/**
 * Adds the hourly automation interval when cron schedules do not already include it.
 *
 * Registered here so the interval is available independent of webhooks-cron.php load order.
 *
 * @param array $schedules Registered cron schedules.
 * @return array Schedules, including the hourly automation interval.
 */
function mankai_portal_automation_register_cron_schedules( $schedules ) {
	if ( ! is_array( $schedules ) ) {
		$schedules = array();
	}
	if ( ! isset( $schedules['mankai_every_hour'] ) ) {
		$schedules['mankai_every_hour'] = array(
			'interval' => HOUR_IN_SECONDS,
			'display'  => did_action( 'init' ) ? __( 'Every Hour (Mankai Automation)', 'mankai-crm' ) : 'Every Hour (Mankai Automation)', // Translated after init only: WordPress 6.7+ warns about earlier loads (another plugin may ask before init).
		);
	}
	return $schedules;
}

add_action( 'init', 'mankai_portal_automation_schedule_cron', 20 );

/**
 * Schedules the hourly automation cron event when it is not already scheduled.
 *
 * Falls back to the core hourly schedule when the custom interval is missing or scheduling fails. Hooked to `init` so admin, AJAX, and wp-cron requests can register the event (the `wp` hook alone misses some load paths).
 *
 * @return void
 */
function mankai_portal_automation_schedule_cron() {
	if ( wp_next_scheduled( MANKAI_PORTAL_AUTOMATION_CRON ) ) {
		return;
	}

	$schedules  = wp_get_schedules();
	$recurrence = isset( $schedules['mankai_every_hour'] ) ? 'mankai_every_hour' : 'hourly';
	$result     = wp_schedule_event( time() + 60, $recurrence, MANKAI_PORTAL_AUTOMATION_CRON );
	$failed     = ( false === $result || ( function_exists( 'is_wp_error' ) && is_wp_error( $result ) ) );

	if ( $failed ) {
		mankai_log(
			sprintf(
				'Mankai CRM: wp_schedule_event failed for %s (recurrence=%s).',
				MANKAI_PORTAL_AUTOMATION_CRON,
				$recurrence
			)
		);
	}

	// Core "hourly" if custom label is missing or scheduling failed (e.g. schedule stripped by another plugin).
	if ( $failed && 'hourly' !== $recurrence ) {
		$result2 = wp_schedule_event( time() + 60, 'hourly', MANKAI_PORTAL_AUTOMATION_CRON );
		$failed2 = ( false === $result2 || ( function_exists( 'is_wp_error' ) && is_wp_error( $result2 ) ) );
		if ( $failed2 ) {
			mankai_log(
				sprintf(
					'Mankai CRM: wp_schedule_event hourly fallback failed for %s.',
					MANKAI_PORTAL_AUTOMATION_CRON
				)
			);
		}
	}
}

add_action( MANKAI_PORTAL_AUTOMATION_CRON, 'mankai_portal_automation_cron_handler' );

/**
 * Prunes and processes automation queues, then runs scheduled triggers.
 *
 * @return void
 */
function mankai_portal_automation_cron_handler() {
	mankai_portal_automation_prune_queue();
	mankai_portal_automation_prune_email_retry_queue();
	mankai_portal_automation_process_queue();
	mankai_portal_automation_process_email_retry_queue();
	mankai_portal_automation_maybe_send_email_failure_digest();
	mankai_portal_automation_evaluate_scheduled_triggers();
}
