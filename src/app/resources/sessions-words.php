<?php
/**
 * Resource `sessions`: the words the screen shows around the server-made view (the ones the PHP workspace's script
 * shows: loading, the side panel, delivering the gallery, running a workflow), the rail's compose label and the New
 * session choice dialog as data. Read with ./sessions.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the view's actions say, as cp-workspace.js says them (mankai_workspace_render_page()'s boot words).
 *
 * @return array<string,string>
 */
function mankai_app_sessions_action_words() {
	return array(
		'loading'       => __( 'Loading…', 'mankai-crm' ),
		'saved'         => __( 'Saved', 'mankai-crm' ),
		'error'         => __( 'Error', 'mankai-crm' ),
		'network_error' => __( 'Network error. Please try again.', 'mankai-crm' ),
		'open_full'     => __( 'Open the full page', 'mankai-crm' ),
		'copied'        => __( 'Copied', 'mankai-crm' ),
		'cancel'        => __( 'Cancel', 'mankai-crm' ),
		'wf_pick'       => __( 'Please select a workflow.', 'mankai-crm' ),
		'wf_running'    => __( 'Running…', 'mankai-crm' ),
		'wf_applied'    => __( 'Workflow applied.', 'mankai-crm' ),
		'wf_failed'     => __( 'Workflow failed.', 'mankai-crm' ),
		'wf_apply'      => __( 'Run custom workflow', 'mankai-crm' ),
		'wf_done'       => __( 'Done', 'mankai-crm' ),
		'deliver_title' => __( 'Deliver gallery', 'mankai-crm' ),
		'deliver_msg'   => __( 'Deliver this gallery? The client will receive an email notification and print orders will unlock.', 'mankai-crm' ),
		'deliver_btn'   => __( 'Deliver gallery', 'mankai-crm' ),
		'delivering'    => __( 'Delivering…', 'mankai-crm' ),
		'delivered'     => __( 'Gallery delivered', 'mankai-crm' ),
		'deliver_fail'  => _x( 'Delivery failed.', 'a gallery could not be delivered to the client', 'mankai-crm' ),
		'status_error'  => __( 'Could not update status', 'mankai-crm' ),
		'status_done'   => __( 'Status updated', 'mankai-crm' ),
		'remind_sent'   => __( 'Sent', 'mankai-crm' ),
		'reassign_fail' => __( 'The session could not be moved. Try again.', 'mankai-crm' ),
		'remind_failed' => __( 'Could not send reminder.', 'mankai-crm' ),
	);
}

/**
 * What the view's parts say (the cards the browser draws from data: src/features/sessions/view-parts.php prints the
 * same words).
 *
 * @return array<string,string>
 */
function mankai_app_sessions_view_words() {
	return array(
		'notes_title'       => __( 'Notes', 'mankai-crm' ),
		'notes_edit'        => __( 'Edit', 'mankai-crm' ),
		'notes_add'         => __( '+ Add a note', 'mankai-crm' ),
		'notes_none'        => __( 'No notes yet.', 'mankai-crm' ),
		'activity_title'    => __( 'Activity', 'mankai-crm' ),
		'activity_none'     => __( 'No activity yet.', 'mankai-crm' ),
		'gallery_title'     => __( 'Client gallery', 'mankai-crm' ),
		'gallery_lede'      => __( 'Deliver the finished photos in a private gallery.', 'mankai-crm' ),
		'gallery_create'    => __( 'Create gallery', 'mankai-crm' ),
		'gallery_open'      => __( 'Open gallery', 'mankai-crm' ),
		'gallery_deliver'   => __( 'Deliver', 'mankai-crm' ),
		'gallery_due_panel' => __( 'Edit session details', 'mankai-crm' ),
		'gallery_due_title' => __( 'Change the due date', 'mankai-crm' ),
		'overlap_pill'      => __( 'Conflict', 'mankai-crm' ),
		'overlap_move'      => __( 'Move this session', 'mankai-crm' ),
		'overlap_panel'     => __( 'Reschedule session', 'mankai-crm' ),
		'wanted_title'      => __( 'This session needs a time', 'mankai-crm' ),
		'wanted_pill'       => __( 'Not scheduled', 'mankai-crm' ),
		'wanted_pick'       => __( 'Pick a time', 'mankai-crm' ),
	);
}

/**
 * The rail's compose link's word (mankai_workspace_render_sessions_list_chrome()).
 *
 * @return array<string,string>
 */
function mankai_app_sessions_new_words() {
	return array(
		'compose' => __( 'Session', 'mankai-crm' ),
	);
}

/**
 * The New session choice dialog the compose link opens, as data.
 *
 * @return array<string,mixed>
 */
function mankai_app_sessions_new_choice() {
	return mankai_app_shape_choice_dialog( mankai_portal_sessions_new_choice_spec( mankai_workspace_sessions_new_url() ) );
}

if ( ! function_exists( 'mankai_app_shape_choice_dialog' ) ) {
	/**
	 * A shared choice dialog from its spec (src/shell/choice-dialog.php), for the kit's choiceDialog(): panes with
	 * their title and line, and their cards (title, text, the illustration's address, the cover's tone, where it
	 * goes, the attributes a script reads). Only what a spec of cards says; a pane drawn by a callable is left out.
	 * The same function as the Overview's (src/app/resources/dashboard-cards.php on its branch); one copy stays when
	 * the two meet.
	 *
	 * @param array<string,mixed> $spec The dialog's spec.
	 * @return array{id:string,label:string,close:string,panes:array<int,array<string,mixed>>}
	 */
	function mankai_app_shape_choice_dialog( array $spec ) {
		$panes = array();
		foreach ( (array) ( $spec['panes'] ?? array() ) as $name => $pane ) {
			$cards = array();
			foreach ( (array) ( $pane['cards'] ?? array() ) as $card ) {
				$attrs = array();
				foreach ( (array) ( $card['attrs'] ?? array() ) as $attr => $value ) {
					if ( 1 === preg_match( '/^data-[a-z0-9-]+$/', (string) $attr ) ) {
						$attrs[ (string) $attr ] = (string) $value;
					}
				}
				$cards[] = array(
					'title' => (string) ( $card['title'] ?? '' ),
					'text'  => (string) ( $card['text'] ?? '' ),
					'img'   => ! empty( $card['illust'] ) && function_exists( 'mankai_illust_url' ) ? mankai_app_url( (string) mankai_illust_url( (string) $card['illust'] ) ) : '',
					'tone'  => sanitize_key( (string) ( $card['tone'] ?? '' ) ),
					'href'  => mankai_app_url( (string) ( $card['href'] ?? '' ) ),
					'attrs' => (object) $attrs,
				);
			}
			$panes[] = array(
				'name'  => sanitize_key( (string) $name ),
				'title' => (string) ( $pane['title'] ?? '' ),
				'lede'  => is_string( $pane['lede'] ?? null ) ? (string) $pane['lede'] : '',
				'cards' => $cards,
			);
		}
		return array(
			'id'    => sanitize_key( (string) ( $spec['id'] ?? '' ) ),
			'label' => (string) ( $spec['label'] ?? '' ),
			'close' => __( 'Close', 'mankai-crm' ),
			'panes' => $panes,
		);
	}
}
