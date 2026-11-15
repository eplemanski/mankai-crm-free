<?php
/**
 * The one-time notice on Workflows about lead workflows the update changes.
 *
 * Until the 2026-09 fix (dispatch-scope.php) a workflow on a lead trigger never
 * ran if the builder saved it: every saved workflow has scope `session`, and a
 * lead trigger dispatched entity type `lead`. The fix switches on every such
 * workflow that was saved and enabled, and moves Lead Converted to Client
 * workflows with scope `both` from the lead to the session it became
 * (lead-triggers.php). So the first admin request after the update lists them
 * once (mankai_portal_wf_lead_notice_snapshot()), and the Workflows list shows that
 * list (mankai_portal_wf_lead_notice_echo()) until it is dismissed. A site with no
 * such workflow stores an empty, dismissed record, so the notice can never
 * appear there, and a workflow made later never adds to it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MANKAI_PORTAL_WF_LEAD_NOTICE_OPTION = 'mankai_portal_wf_lead_scope_notice';

add_action( 'admin_init', 'mankai_portal_wf_lead_notice_snapshot', 5 );
add_action( 'admin_init', 'mankai_portal_wf_lead_notice_handle_dismiss', 6 );

/**
 * Trigger keys that used to dispatch only a lead (Lead Converted to Client now
 * runs on its session, which a `session` workflow never matched either).
 *
 * @return string[]
 */
function mankai_portal_wf_lead_trigger_keys() {
	return array( 'lead_submitted', 'lead_appointment_scheduled', 'intake_submitted', 'lead_converted' );
}

/**
 * What the update changes for an enabled custom workflow: `starts` (a lead
 * trigger it never ran on: stored scope `session`), `moves` (Lead Converted
 * to Client with scope `both`: it ran on the lead and now runs on the session
 * the lead became), or '' (a `both` workflow on the other lead triggers ran
 * on the lead before and still does).
 *
 * @param mixed $wf Workflow.
 * @return string
 */
function mankai_portal_wf_lead_notice_change( $wf ) {
	if ( ! is_array( $wf ) || empty( $wf['enabled'] ) || ! empty( $wf['_system'] ) ) {
		return '';
	}
	$trigger = mankai_portal_automation_get_workflow_trigger_type( $wf );
	$scope   = (string) ( $wf['scope'] ?? '' );
	if ( 'session' === $scope && in_array( $trigger, mankai_portal_wf_lead_trigger_keys(), true ) ) {
		return 'starts';
	}
	return ( 'both' === $scope && 'lead_converted' === $trigger ) ? 'moves' : '';
}

/**
 * The workflows the update changes (mankai_portal_wf_lead_notice_change()).
 *
 * @param array<int, array<string,mixed>> $workflows Workflows (mankai_portal_wf_get_all()).
 * @return array<int, array<string,mixed>>
 */
function mankai_portal_wf_lead_notice_changed( array $workflows ) {
	return array_values(
		array_filter(
			$workflows,
			static function ( $wf ) {
				return '' !== mankai_portal_wf_lead_notice_change( $wf );
			}
		)
	);
}

/**
 * Take the list once, on the first admin request an administrator makes.
 *
 * @return void
 */
function mankai_portal_wf_lead_notice_snapshot() {
	if ( false !== get_option( MANKAI_PORTAL_WF_LEAD_NOTICE_OPTION, false ) || ! current_user_can( 'manage_options' ) || ! function_exists( 'mankai_portal_wf_get_all' ) ) {
		return;
	}
	$ids = array();
	foreach ( mankai_portal_wf_lead_notice_changed( mankai_portal_wf_get_all() ) as $wf ) {
		$ids[] = (string) ( $wf['id'] ?? '' );
	}
	$ids = array_values( array_filter( $ids, 'strlen' ) );
	add_option(
		MANKAI_PORTAL_WF_LEAD_NOTICE_OPTION,
		array(
			'ids'       => $ids,
			'dismissed' => $ids ? 0 : 1,
		),
		'',
		true
	);
}

/**
 * The listed workflows that still exist and still change.
 *
 * @return array<int, array<string,mixed>>
 */
function mankai_portal_wf_lead_notice_rows() {
	$state = get_option( MANKAI_PORTAL_WF_LEAD_NOTICE_OPTION, array() );
	if ( ! is_array( $state ) || ! empty( $state['dismissed'] ) || empty( $state['ids'] ) || ! function_exists( 'mankai_portal_wf_get' ) ) {
		return array();
	}
	$workflows = array();
	foreach ( (array) $state['ids'] as $id ) {
		$wf = mankai_portal_wf_get( (string) $id );
		if ( is_array( $wf ) ) {
			$workflows[] = $wf;
		}
	}
	return mankai_portal_wf_lead_notice_changed( $workflows );
}

/**
 * What the notice says, or null while there is nothing to say: its title, one group per kind of change (the sentence
 * that introduces it and the workflows in it, each with its address and trigger), the closing note and the Got it link.
 *
 * @return array{title:string,groups:array<int,array{intro:string,items:array<int,array{title:string,url:string,trigger:string}>}>,note:string,dismiss:array{url:string,label:string}}|null
 */
function mankai_portal_wf_lead_notice_parts() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return null;
	}
	$rows = mankai_portal_wf_lead_notice_rows();
	if ( ! $rows ) {
		return null;
	}
	$intros = array(
		'starts' => __( 'These were switched on but never ran. From now on they run whenever their trigger happens:', 'mankai-crm' ),
		'moves'  => __( 'These ran on the lead. They now run on the session the lead became:', 'mankai-crm' ),
	);
	$groups = array();
	foreach ( $intros as $change => $intro ) {
		$items = array();
		foreach ( $rows as $wf ) {
			if ( mankai_portal_wf_lead_notice_change( $wf ) !== $change ) {
				continue;
			}
			$title   = trim( (string) ( $wf['title'] ?? '' ) );
			$items[] = array(
				'title'   => '' !== $title ? $title : __( 'Untitled', 'mankai-crm' ),
				'url'     => mankai_admin_portal_url( 'workflows', array( 'cp_wf_edit' => (string) ( $wf['id'] ?? '' ) ) ),
				'trigger' => mankai_portal_automation_get_trigger_label( mankai_portal_automation_get_workflow_trigger_type( $wf ) ),
			);
		}
		if ( $items ) {
			$groups[] = array(
				'intro' => $intro,
				'items' => $items,
			);
		}
	}
	return array(
		'title'   => __( 'Lead workflows changed with this update', 'mankai-crm' ),
		'groups'  => $groups,
		'note'    => __( 'On a lead, steps that need a session are skipped: Send Update, Change Status, Send Document / Contract, Request from client and Send Questionnaire. Lead Converted to Client runs on the new session, so all its steps run.', 'mankai-crm' ),
		'dismiss' => array(
			'url'   => wp_nonce_url( mankai_admin_portal_url( 'workflows', array( 'cp_wf_lead_notice' => 'dismiss' ) ), 'mankai_wf_lead_notice_dismiss' ),
			'label' => __( 'Got it', 'mankai-crm' ),
		),
	);
}

/**
 * Dismiss the notice (the "Got it" link), then come back to the list.
 *
 * @return void
 */
function mankai_portal_wf_lead_notice_handle_dismiss() {
	if ( ! isset( $_GET['cp_wf_lead_notice'] ) || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence only; the nonce is checked next.
		return;
	}
	check_admin_referer( 'mankai_wf_lead_notice_dismiss' );
	$state              = get_option( MANKAI_PORTAL_WF_LEAD_NOTICE_OPTION, array() );
	$state              = is_array( $state ) ? $state : array();
	$state['dismissed'] = 1;
	update_option( MANKAI_PORTAL_WF_LEAD_NOTICE_OPTION, $state, true );
	wp_safe_redirect( mankai_admin_portal_url( 'workflows' ) );
	exit;
}
