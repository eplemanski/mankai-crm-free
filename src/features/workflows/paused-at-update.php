<?php
/**
 * Workflows paused once, at the update that lets the free version run every stored workflow.
 *
 * Some sites kept studio-written workflows that were switched on but were not running (the workflow builder that
 * ran them was not available). Without this step they would all start emailing clients the moment the site
 * updated. So the first request after the update looks at the switched-on custom workflows and switches off every
 * one with no run in its history: a run is stored on the record it ran for, so the history tells which workflows
 * were running, with or without any add-on. The off ones are remembered in one option
 * (MANKAI_PORTAL_WF_PAUSED_OPTION), and the Workflows list names them, with Turn on for each and Turn all on
 * (mankai_portal_wf_paused_notice_echo()). A workflow that has run keeps running.
 *
 * It runs to completion once per site, even when a request stops half way (mankai_portal_wf_pause_at_update()),
 * and whatever the studio switches on or off afterwards is never changed by it again. A workflow still in the
 * option older versions kept arrives switched off and joins the list (mankai_portal_wf_pause_migrated()). A fresh
 * install only gets the stamp. System workflows are never touched. Turning a paused workflow on writes its status
 * and nothing else (list-manage.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The step's record: whether it pauses on this site, whether it finished, the ids it switched off, the notice dismissed. */
const MANKAI_PORTAL_WF_PAUSED_OPTION = 'mankai_portal_wf_paused_at_update';

// After the workflow post type registers (init 5) and before anything on init can start a workflow.
add_action( 'init', 'mankai_portal_wf_pause_at_update', 6 );
add_action( 'admin_post_mankai_portal_wf_paused_turn_on_all', 'mankai_portal_wf_handle_paused_turn_on_all' );
add_action( 'admin_post_mankai_portal_wf_paused_dismiss', 'mankai_portal_wf_handle_paused_dismiss' );

/**
 * The one-time step: pause the switched-on custom workflows that had not been running.
 *
 * Resumable. The record is claimed first (`paused` says whether this site is paused at all: a fresh install is
 * not), each workflow's id is written as soon as it is switched off, and `done` is set only at the end. A request that finds the step started
 * and not done, and gets the short lock, carries on with the custom workflows still on. Once `done`, it never runs
 * again, so a workflow the studio turns on afterwards is never touched.
 *
 * @return void
 */
function mankai_portal_wf_pause_at_update() {
	$state = get_option( MANKAI_PORTAL_WF_PAUSED_OPTION, false );
	if ( ( is_array( $state ) && ! empty( $state['done'] ) ) || ( function_exists( 'wp_installing' ) && wp_installing() ) ) {
		return;
	}
	$post_type = defined( 'MANKAI_PORTAL_WF_POST_TYPE' ) ? MANKAI_PORTAL_WF_POST_TYPE : 'mankai_crm_workflow';
	if ( ! post_type_exists( $post_type ) ) {
		return; // Try again on a request where the workflows can be read.
	}
	if ( ! is_array( $state ) ) {
		delete_option( 'mankai_portal_wf_pause_waiting' ); // Left by an earlier release, which waited for an answer that is no longer asked.
		$fresh = function_exists( 'mankai_portal_install_kind' ) && 'fresh' === mankai_portal_install_kind();
		add_option( MANKAI_PORTAL_WF_PAUSED_OPTION, mankai_portal_wf_paused_record( array(), ! $fresh, $fresh ), '', false );
		if ( $fresh ) {
			return;
		}
	}
	$lock = 'mankai_portal_wf_pause_at_update';
	if ( function_exists( 'mankai_portal_lock_acquire' ) && ! mankai_portal_lock_acquire( $lock, 5 * MINUTE_IN_SECONDS ) ) {
		return; // Another request is carrying it out.
	}
	try {
		mankai_portal_wf_pause_carry_on();
	} finally {
		if ( function_exists( 'mankai_portal_lock_release' ) ) {
			mankai_portal_lock_release( $lock );
		}
	}
}

/**
 * Whether the studio's own (custom) workflows may run on this request. System workflows are not asked.
 *
 * Yes once the step has finished, and yes on a fresh install, which has nothing to pause. No while the step has
 * recorded nothing on a site that is not fresh, and no while it is half way through: the safe state while it is
 * undecided is paused, never running.
 *
 * @return bool
 */
function mankai_portal_wf_custom_may_run() {
	$state = get_option( MANKAI_PORTAL_WF_PAUSED_OPTION, false );
	if ( is_array( $state ) ) {
		return ! empty( $state['done'] ) || empty( $state['paused'] );
	}
	return function_exists( 'mankai_portal_install_kind' ) && 'fresh' === mankai_portal_install_kind();
}

/**
 * Every workflow the engine may match an event against: all of them, or none while the update's step holds the
 * custom ones (the matcher skips system workflows anyway).
 *
 * @return array[]
 */
function mankai_portal_wf_get_all_to_run() {
	return mankai_portal_wf_custom_may_run() ? mankai_portal_wf_get_all() : array();
}

/**
 * Why the engine will not run this workflow now, or '' when it may: the record is missing, or a custom workflow is
 * held while the update's step is under way.
 *
 * @param array $workflow  Workflow array.
 * @param int   $entity_id Entity post ID.
 * @return string '', 'entity_missing' or 'workflows_held'.
 */
function mankai_portal_wf_execute_skip_reason( $workflow, $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id || ! get_post( $entity_id ) ) {
		return 'entity_missing';
	}
	return empty( $workflow['_system'] ) && ! mankai_portal_wf_custom_may_run() ? 'workflows_held' : '';
}

/**
 * Switches off the custom workflows still on that have never run, recording each id as it goes, then marks the step
 * done.
 *
 * @return void
 */
function mankai_portal_wf_pause_carry_on() {
	$state = get_option( MANKAI_PORTAL_WF_PAUSED_OPTION, false );
	if ( ! is_array( $state ) || ! empty( $state['done'] ) ) {
		return;
	}
	$ids = array_map( 'strval', (array) ( $state['ids'] ?? array() ) );
	foreach ( mankai_portal_wf_get_all() as $wf ) {
		if ( empty( $wf['_system'] ) && ! empty( $wf['enabled'] ) && ! mankai_portal_wf_has_run( (string) $wf['id'] ) && mankai_portal_wf_set_enabled( $wf, false ) ) {
			$ids = array_values( array_unique( array_merge( $ids, array( (string) $wf['id'] ) ) ) );
			update_option( MANKAI_PORTAL_WF_PAUSED_OPTION, mankai_portal_wf_paused_record( $ids, true, false ), false );
		}
	}
	update_option( MANKAI_PORTAL_WF_PAUSED_OPTION, mankai_portal_wf_paused_record( $ids, true, true ), false );
}

/**
 * Whether the workflow has run before: its history holds at least one run.
 *
 * @param string $workflow_id Workflow id.
 * @return bool
 */
function mankai_portal_wf_has_run( $workflow_id ) {
	return function_exists( 'mankai_portal_wf_get_activity_rows' ) && (bool) mankai_portal_wf_get_activity_rows( $workflow_id, 800, 1 );
}

/**
 * What the option holds.
 *
 * @param string[] $ids    Workflow ids the step switched off.
 * @param bool     $paused Whether the step pauses on this site (not a fresh install).
 * @param bool     $done   Whether the step has finished.
 * @return array{ids:string[],dismissed:int,paused:int,done:int}
 */
function mankai_portal_wf_paused_record( array $ids, $paused, $done ) {
	return array(
		'ids'       => array_values( $ids ),
		'dismissed' => $ids ? 0 : 1,
		'paused'    => $paused ? 1 : 0,
		'done'      => $done ? 1 : 0,
	);
}

/**
 * A workflow brought over from the option older versions kept (domain.php, mankai_portal_wf_maybe_migrate_from_option())
 * arrives switched off and joins the paused list, on a site where the step paused: it was held back like the rest.
 *
 * @param array<string,mixed> $data The workflow as the migration is about to save it.
 * @return array<string,mixed>
 */
function mankai_portal_wf_pause_migrated( array $data ) {
	$state = get_option( MANKAI_PORTAL_WF_PAUSED_OPTION, false );
	if ( ! empty( $data['_system'] ) || empty( $data['enabled'] ) || ! is_array( $state ) || empty( $state['paused'] ) ) {
		return $data;
	}
	$data['enabled'] = false;
	$id              = sanitize_key( (string) ( $data['id'] ?? '' ) );
	$ids             = array_map( 'strval', (array) ( $state['ids'] ?? array() ) );
	if ( '' !== $id && ! in_array( $id, $ids, true ) ) {
		$state['ids']       = array_merge( $ids, array( $id ) );
		$state['dismissed'] = 0;
		update_option( MANKAI_PORTAL_WF_PAUSED_OPTION, $state, false );
	}
	return $data;
}

/**
 * The paused workflows still waiting for the studio: listed by the step, still there, still off.
 *
 * @return array<int, array<string,mixed>>
 */
function mankai_portal_wf_paused_rows() {
	$state = get_option( MANKAI_PORTAL_WF_PAUSED_OPTION, array() );
	if ( ! is_array( $state ) || ! empty( $state['dismissed'] ) || empty( $state['ids'] ) ) {
		return array();
	}
	$rows = array();
	foreach ( (array) $state['ids'] as $id ) {
		$wf = mankai_portal_wf_get( (string) $id );
		if ( is_array( $wf ) && empty( $wf['_system'] ) && empty( $wf['enabled'] ) ) {
			$rows[] = $wf;
		}
	}
	return $rows;
}

/**
 * The notice at the top of the Workflows list, while a paused workflow is waiting and it is not dismissed.
 *
 * @return void
 */
function mankai_portal_wf_paused_notice_echo() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$rows = mankai_portal_wf_paused_rows();
	if ( ! $rows ) {
		return;
	}
	$post_url = admin_url( 'admin-post.php' );
	echo '<div class="notice notice-warning inline cp-portal-notice cp-hub-inline-notice cp-hub-inline-notice--stack cp-admin-notice cp-admin-notice--warning cp-wf-paused-notice" role="status">';
	echo '<p class="cp-wf-paused-notice__title"><strong>' . esc_html( _n( 'This workflow is paused', 'These workflows are paused', count( $rows ), 'mankai-crm' ) ) . '</strong></p>';
	echo '<p>' . esc_html__( 'They were switched on, but they had never run. This version runs every workflow that is on, so they were paused rather than starting on their own after the update. Turn on the ones you still want.', 'mankai-crm' ) . '</p>';
	echo '<ul class="cp-wf-paused-notice__list">';
	foreach ( $rows as $wf ) {
		$title = trim( (string) ( $wf['title'] ?? '' ) );
		echo '<li><span class="cp-wf-paused-notice__name">' . esc_html( '' !== $title ? $title : __( 'Untitled', 'mankai-crm' ) ) . '</span> ';
		echo '<span class="cp-wf-paused-notice__trigger">' . esc_html( mankai_portal_automation_get_trigger_label( mankai_portal_automation_get_workflow_trigger_type( $wf ) ) ) . '</span> ';
		echo '<a class="cp-wf-paused-notice__pill" href="' . esc_url( mankai_portal_wf_set_enabled_url( (string) $wf['id'], true ) ) . '">' . esc_html__( 'Turn on', 'mankai-crm' ) . '</a></li>';
	}
	echo '</ul><p class="cp-wf-paused-notice__actions">';
	echo '<a class="cp-wf-paused-notice__pill cp-wf-paused-notice__pill--primary" href="' . esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'mankai_portal_wf_paused_turn_on_all' ), $post_url ), 'mankai_portal_wf_paused_turn_on_all' ) ) . '">' . esc_html__( 'Turn all on', 'mankai-crm' ) . '</a> ';
	echo '<a class="cp-wf-paused-notice__pill" href="' . esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'mankai_portal_wf_paused_dismiss' ), $post_url ), 'mankai_portal_wf_paused_dismiss' ) ) . '">' . esc_html__( 'Keep them off', 'mankai-crm' ) . '</a>';
	echo '</p></div>';
}

/**
 * Checks the administrator and the nonce of a notice action; stops the request otherwise.
 *
 * @param string $nonce_action Nonce action.
 * @return void
 */
function mankai_portal_wf_paused_request_check( $nonce_action ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mankai-crm' ), esc_html__( 'Error', 'mankai-crm' ), array( 'response' => 403 ) );
	}
	check_admin_referer( $nonce_action );
}

/**
 * Turn all on: each paused workflow that can run is switched on (its status only); one that cannot run yet stays
 * off and stays in the notice, where its own Turn on says what it needs.
 *
 * @return void
 */
function mankai_portal_wf_handle_paused_turn_on_all() {
	mankai_portal_wf_paused_request_check( 'mankai_portal_wf_paused_turn_on_all' );
	$on = 0;
	foreach ( mankai_portal_wf_paused_rows() as $wf ) {
		if ( '' === mankai_portal_wf_missing( $wf['nodes'] ?? array(), $wf['edges'] ?? array() ) && mankai_portal_wf_set_enabled( $wf, true ) ) {
			++$on;
		}
	}
	wp_safe_redirect( mankai_admin_portal_url( 'workflows', array( 'cp_wf_paused_on' => (string) $on ) ) );
	exit;
}

/**
 * Keep them off: the notice goes for good; the workflows stay as they are.
 *
 * @return void
 */
function mankai_portal_wf_handle_paused_dismiss() {
	mankai_portal_wf_paused_request_check( 'mankai_portal_wf_paused_dismiss' );
	$state = get_option( MANKAI_PORTAL_WF_PAUSED_OPTION, array() );
	$state = is_array( $state ) ? $state : array();
	update_option( MANKAI_PORTAL_WF_PAUSED_OPTION, array_merge( $state, array( 'dismissed' => 1 ) ), false );
	wp_safe_redirect( mankai_admin_portal_url( 'workflows' ) );
	exit;
}
