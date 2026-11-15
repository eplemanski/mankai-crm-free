<?php
/**
 * Deleting a custom workflow, and taking it back (src/shared/undo-delete.php).
 *
 * The workflow moves to the WordPress trash, which keeps its post, its nodes, its edges and its settings (including
 * whether it was on) exactly as they were. A trashed workflow is gone to everything that runs or lists workflows:
 * mankai_portal_wf_get() returns nothing for it and the lists, the trigger matching and the cron read published and
 * draft workflows only, so it can start no new run while its Undo window counts down (a delayed step of an earlier run
 * that comes due in the window finds no workflow, as after a delete). Nothing is sent to anyone by a workflow delete.
 *
 * The permanent delete the workflow always had happens when the window closes with nobody having taken it back. Undo
 * untrashes it with the status it had, so a workflow that was off stays off and one that was on is on again.
 *
 * System workflows are never deleted (the handler in list-manage.php refuses them before it gets here). Needs
 * manage_options. Loaded by domain.php on every request: the scheduled finalise that makes a delete final runs in cron.
 * The Undo kind keeps its name, workflow_delete, so an Undo offered before an update still finds it.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_undo_kinds', 'mankai_portal_wf_undo_kinds' );

/**
 * Add the workflow delete kind to the kinds Undo can restore.
 *
 * @param array<string,array<string,mixed>> $kinds Registered kinds.
 * @return array<string,array<string,mixed>>
 */
function mankai_portal_wf_undo_kinds( $kinds ) {
	$kinds['workflow_delete'] = mankai_undo_post_kind(
		array(
			'post_types' => array( defined( 'MANKAI_PORTAL_WF_POST_TYPE' ) ? (string) MANKAI_PORTAL_WF_POST_TYPE : 'mankai_crm_workflow' ),
			'purge'      => true,
			'after'      => 'clean_post_cache',
			'url'        => 'mankai_portal_wf_undo_url',
			'message'    => __( 'Workflow restored.', 'mankai-crm' ),
		)
	);
	return $kinds;
}

/**
 * The question the Delete workflow link asks first: only where the delete cannot be taken back. The PHP list prints
 * it as attributes (mankai_portal_wf_delete_confirm_attrs()) and the browser-drawn list draws it from the same words.
 *
 * @return array{title:string,message:string,ok:string}|null Null where Undo works.
 */
function mankai_portal_wf_delete_confirm() {
	if ( mankai_undo_available() ) {
		return null;
	}
	return array(
		'title'   => __( 'Delete workflow', 'mankai-crm' ),
		'message' => __( 'Delete this workflow? This cannot be undone.', 'mankai-crm' ),
		'ok'      => __( 'Delete', 'mankai-crm' ),
	);
}

/**
 * The attributes that make the Delete workflow link ask first (mankai_portal_wf_delete_confirm()).
 *
 * @return array<string,string> Attribute name => value, not yet escaped (empty where Undo works).
 */
function mankai_portal_wf_delete_confirm_attrs() {
	$confirm = mankai_portal_wf_delete_confirm();
	if ( null === $confirm ) {
		return array();
	}
	return array(
		'data-cp-confirm'        => $confirm['message'],
		'data-cp-confirm-title'  => $confirm['title'],
		'data-cp-confirm-danger' => '1',
		'data-cp-confirm-ok'     => $confirm['ok'],
	);
}

/**
 * Delete a custom workflow for staff: to the trash with an Undo offer where the site keeps a trash, for good where it does not.
 *
 * @param array<string,mixed> $wf The workflow (mankai_portal_wf_get()), not a system one.
 * @return array{ok:bool,undo:array<string,mixed>|null} Whether it is gone, and the Undo offer (null where it was deleted for good).
 */
function mankai_portal_wf_delete_offer( array $wf ) {
	$post_id = absint( $wf['post_id'] ?? 0 );
	if ( $post_id && mankai_undo_available() && 'trash' !== get_post_status( $post_id ) ) {
		wp_trash_post( $post_id );
		$undo = 'trash' === get_post_status( $post_id ) ? mankai_undo_register_trashed_posts( 'workflow_delete', array( $post_id ), __( 'Workflow deleted', 'mankai-crm' ) ) : null;
		if ( null !== $undo ) {
			return array(
				'ok'   => true,
				'undo' => $undo,
			);
		}
	}
	// Nothing can finish it later: finish it now, as the old delete did.
	return array(
		'ok'   => (bool) mankai_portal_wf_delete( (string) ( $wf['id'] ?? '' ) ),
		'undo' => null,
	);
}

/**
 * Delete a custom workflow for staff and say where the redirect goes (mankai_portal_wf_delete_offer()).
 *
 * @param array<string,mixed> $wf The workflow (mankai_portal_wf_get()), not a system one.
 * @return array<string,string>|false Query arguments for the redirect (the Undo offer, or the old "deleted" flag), or false when it could not be deleted.
 */
function mankai_portal_wf_delete_with_undo( array $wf ) {
	$result = mankai_portal_wf_delete_offer( $wf );
	if ( ! $result['ok'] ) {
		return false;
	}
	return null !== $result['undo'] ? mankai_undo_url_args( $result['undo'] ) : array( 'cp_wf_deleted' => '1' );
}

/**
 * Where staff land after Undo: the Workflows list, with the workflow back in it.
 *
 * @param int[] $ids The workflow (one).
 * @return string
 */
function mankai_portal_wf_undo_url( array $ids ) {
	unset( $ids );
	return function_exists( 'mankai_admin_portal_url' ) ? (string) mankai_admin_portal_url( 'workflows' ) : '';
}
