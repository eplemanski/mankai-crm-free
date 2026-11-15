<?php
/**
 * Which records a workflow runs on, and which of its steps run on a lead.
 *
 * Scope: the builder saves every workflow with scope `session` (the Sessions
 * module is the only entity), and the engine compared that stored scope with
 * the dispatched entity type. The lead triggers (Lead Form Submitted, Lead
 * Appointment Scheduled, Intake Form Submitted) dispatch entity type `lead`, so
 * no workflow the builder saved ever ran on them. A stored `session` scope now
 * covers leads too: a lead is the session-to-be (mankai_portal_wf_scope_runs_entity()).
 *
 * Steps: Send Update, Change Status and Send Document only work on a session
 * (they write session fields, post on the session's page, or attach a document,
 * which only sessions carry), so they skip any other record. Request from
 * client and Send Questionnaire also work on a quote, an invoice or a gallery
 * (the quote, payment and gallery triggers run those as a `session`), but not
 * on a lead, whether it is dispatched as a `lead` or, by the Messages and
 * contact-form triggers, as a `session`. A skipped step is logged
 * (mankai_portal_wf_action_record_skip()) instead of writing session fields onto the
 * record or sending the client a link that opens nothing.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Whether the studio's own workflows may run yet (the update's one-time step, paused-at-update.php); the engine asks.
require_once __DIR__ . '/paused-at-update.php';

/**
 * Whether a workflow with this stored scope runs on this entity type.
 *
 * `both` runs on everything and a scope runs on its own entity type, as
 * before; `session` also runs on `lead`. Anything else (a leftover `project`,
 * an empty scope) runs nowhere, as before.
 *
 * @param string $scope       Stored workflow scope.
 * @param string $entity_type Dispatched entity type.
 * @return bool
 */
function mankai_portal_wf_scope_runs_entity( $scope, $entity_type ) {
	$scope       = (string) $scope;
	$entity_type = (string) $entity_type;
	if ( 'both' === $scope || $scope === $entity_type ) {
		return true;
	}
	return 'session' === $scope && 'lead' === $entity_type;
}

/**
 * The steps that need a session: `session` ones run only on a session,
 * `not_lead` ones anywhere but on a lead. `send_update` and
 * `send_questionnaire` are also the two the builder marks as session actions
 * (mankai_portal_wf_get_action_types()).
 *
 * @return array<string,string> Action type => session|not_lead.
 */
function mankai_portal_wf_session_only_actions() {
	return array(
		'send_update'        => 'session',
		'change_status'      => 'session',
		'send_document'      => 'session',
		'create_action_item' => 'not_lead',
		'send_questionnaire' => 'not_lead',
	);
}

/**
 * The run-history row for a step that needs a session, on a record it can't
 * run on, or null when the step may run.
 *
 * @param string $type      Action type.
 * @param int    $entity_id The record the workflow runs against.
 * @return array<string,mixed>|null
 */
function mankai_portal_wf_action_record_skip( $type, $entity_id ) {
	$type  = sanitize_key( (string) $type );
	$rules = mankai_portal_wf_session_only_actions();
	if ( ! isset( $rules[ $type ] ) ) {
		return null;
	}
	$post_type = (string) get_post_type( absint( $entity_id ) );
	$runs      = 'session' === $rules[ $type ]
		? ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session' ) === $post_type
		: ( defined( 'MANKAI_PORTAL_LEAD_CPT' ) ? MANKAI_PORTAL_LEAD_CPT : 'mankai_crm_lead' ) !== $post_type;
	if ( $runs ) {
		return null;
	}
	return array(
		'type'    => $type,
		'success' => false,
		'skipped' => true,
		'reason'  => 'not_a_session',
		'label'   => __( 'Skipped: this step needs a session', 'mankai-crm' ),
	);
}
