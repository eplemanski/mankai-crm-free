<?php
/**
 * Looking after the custom workflows a studio already has, from the Workflows list: turning one on or off, and
 * deleting one (to the trash with an Undo offer, delete-undo.php). Writing or editing a workflow is not here: that
 * is the workflow builder, a separate plugin that adds Edit and New workflow through the list's hooks.
 *
 * Turning a workflow on or off changes nothing but its status (published = on, draft = off): its nodes, edges and
 * settings stay exactly as the builder saved them. A workflow that cannot run yet (graph-check.php) is not turned on.
 *
 * Loaded by domain.php on every request, so the two admin-post handlers are always registered.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_post_mankai_portal_wf_set_enabled', 'mankai_portal_wf_handle_set_enabled' );
add_action( 'admin_post_mankai_portal_delete_workflow', 'mankai_portal_wf_handle_delete' );
add_action( 'admin_init', 'mankai_portal_wf_redirect_unopenable', 6 );

// The workflows the update that made every workflow run paused once, and the list's notice about them.
require_once __DIR__ . '/paused-at-update.php';

/**
 * Whether a workflow builder is installed: something draws the builder page. Decides only what opening a new
 * workflow does and whether the list says where writing workflows lives; every stored workflow runs either way.
 *
 * @return bool
 */
function mankai_portal_wf_builder_present() {
	return (bool) has_filter( 'mankai_portal_wf_render_builder' );
}

/**
 * A record's title as plain text, for data the page draws itself (the run history). get_the_title() hands back
 * typographic entities already encoded (an en dash as &#8211;), and the script escapes what it draws, so the
 * entity would show as typed. The script's escaping stays: the plain title is shown once-escaped.
 *
 * @param int $post_id Record ID.
 * @return string
 */
function mankai_portal_wf_record_plain_title( $post_id ) {
	return html_entity_decode( (string) get_post_field( 'post_title', absint( $post_id ), 'raw' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

/**
 * Without a builder, a link to a new workflow, or to one that no longer exists, opens the Workflows list. Runs
 * before the page starts, where a redirect still works.
 *
 * @return void
 */
function mankai_portal_wf_redirect_unopenable() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only: which page to show.
	$is_new  = isset( $_GET['cp_wf_new'] );
	$edit_id = isset( $_GET['cp_wf_edit'] ) ? sanitize_key( wp_unslash( $_GET['cp_wf_edit'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	if ( ( ! $is_new && '' === $edit_id ) || mankai_portal_wf_builder_present() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( ! function_exists( 'mankai_admin_portal_is_legacy_page_or_staff_route' ) || ! mankai_admin_portal_is_legacy_page_or_staff_route( 'cp-ledger-portal-workflows', 'workflows' ) ) {
		return;
	}
	if ( $is_new || ! mankai_portal_wf_get( $edit_id ) ) {
		wp_safe_redirect( mankai_admin_portal_url( 'workflows' ) );
		exit;
	}
}

/**
 * The custom workflow an admin-post request names, after the permission and nonce checks. Stops the request when
 * the user may not manage workflows, the nonce is wrong, or the workflow is missing or a system one.
 *
 * @param string $nonce_action Nonce action, completed with the workflow ID.
 * @return array<string,mixed> The workflow.
 */
function mankai_portal_wf_request_custom_workflow( $nonce_action ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mankai-crm' ), esc_html__( 'Error', 'mankai-crm' ), array( 'response' => 403 ) );
	}
	$wf_id = isset( $_GET['wf_id'] ) ? sanitize_key( wp_unslash( $_GET['wf_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce names this workflow, so it is read first and checked on the next line.
	check_admin_referer( $nonce_action . $wf_id );

	$wf = '' !== $wf_id ? mankai_portal_wf_get( $wf_id ) : null;
	if ( ! $wf ) {
		wp_die( esc_html__( 'Workflow not found. It may have been deleted.', 'mankai-crm' ), esc_html__( 'Error', 'mankai-crm' ), array( 'response' => 404 ) );
	}
	if ( ! empty( $wf['_system'] ) ) {
		wp_die( esc_html__( 'System workflows cannot be changed.', 'mankai-crm' ), esc_html__( 'Error', 'mankai-crm' ), array( 'response' => 400 ) );
	}
	return $wf;
}

/**
 * Turns a custom workflow on or off (the list's Turn on / Turn off), then back to the list.
 *
 * @return void
 */
function mankai_portal_wf_handle_set_enabled() {
	$wf = mankai_portal_wf_request_custom_workflow( 'mankai_portal_wf_set_enabled_' );
	$on = isset( $_GET['on'] ) && '1' === sanitize_key( wp_unslash( $_GET['on'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce was checked in mankai_portal_wf_request_custom_workflow().

	$args = array( 'cp_wf_toggled' => $on ? 'on' : 'off' );
	if ( $on && '' !== mankai_portal_wf_missing( $wf['nodes'] ?? array(), $wf['edges'] ?? array() ) ) {
		$args = array( 'cp_wf_cannot_run' => (string) $wf['id'] );
	} elseif ( ! mankai_portal_wf_set_enabled( $wf, $on ) ) {
		wp_die( esc_html__( 'Workflow could not be changed.', 'mankai-crm' ), esc_html__( 'Error', 'mankai-crm' ), array( 'response' => 500 ) );
	}

	wp_safe_redirect( mankai_admin_portal_url( 'workflows', $args ) );
	exit;
}

/**
 * Deletes a custom workflow (to the trash with an Undo offer where the site keeps a trash), then back to the list.
 *
 * @return void
 */
function mankai_portal_wf_handle_delete() {
	$wf     = mankai_portal_wf_request_custom_workflow( 'mankai_portal_delete_workflow_' );
	$notice = mankai_portal_wf_delete_with_undo( $wf );
	if ( false === $notice ) {
		wp_die( esc_html__( 'Workflow could not be deleted.', 'mankai-crm' ), esc_html__( 'Error', 'mankai-crm' ), array( 'response' => 500 ) );
	}
	wp_safe_redirect( mankai_admin_portal_url( 'workflows', $notice ) );
	exit;
}

/**
 * Sets a stored workflow's status and nothing else.
 *
 * @param array<string,mixed> $wf The workflow (mankai_portal_wf_get()).
 * @param bool                $on True for on (published), false for off (draft).
 * @return bool Whether the workflow now has that status.
 */
function mankai_portal_wf_set_enabled( array $wf, $on ) {
	$post_id = absint( $wf['post_id'] ?? 0 );
	if ( ! $post_id ) {
		return false;
	}
	$status = $on ? 'publish' : 'draft';
	if ( get_post_status( $post_id ) === $status ) {
		return true;
	}
	$result = wp_update_post(
		array(
			'ID'          => $post_id,
			'post_status' => $status,
		),
		true
	);
	return ! is_wp_error( $result ) && $result;
}

/**
 * The nonced link that turns a workflow on or off (mankai_portal_wf_handle_set_enabled()).
 *
 * @param string $wf_id Workflow id.
 * @param bool   $on    True for Turn on, false for Turn off.
 * @return string
 */
function mankai_portal_wf_set_enabled_url( $wf_id, $on ) {
	$wf_id = sanitize_key( (string) $wf_id );
	return wp_nonce_url(
		add_query_arg(
			array(
				'action' => 'mankai_portal_wf_set_enabled',
				'wf_id'  => $wf_id,
				'on'     => $on ? '1' : '0',
			),
			admin_url( 'admin-post.php' )
		),
		'mankai_portal_wf_set_enabled_' . $wf_id
	);
}

/**
 * A custom workflow's Turn on / Turn off and Delete, as data: their words and links. The list's row and the custom
 * workflow's summary print them (mankai_portal_wf_echo_row_manage_actions()), and the browser-drawn Workflows screen
 * draws them from the same parts.
 *
 * @param array<string,mixed> $wf The workflow.
 * @return array{toggle:array{label:string,url:string},delete:array{label:string,url:string}}
 */
function mankai_portal_wf_row_manage_parts( array $wf ) {
	$wf_id = sanitize_key( (string) ( $wf['id'] ?? '' ) );
	$is_on = ! empty( $wf['enabled'] );
	return array(
		'toggle' => array(
			'label' => $is_on ? __( 'Turn off', 'mankai-crm' ) : __( 'Turn on', 'mankai-crm' ),
			'url'   => mankai_portal_wf_set_enabled_url( $wf_id, ! $is_on ),
		),
		'delete' => array(
			'label' => __( 'Delete', 'mankai-crm' ),
			'url'   => wp_nonce_url(
				add_query_arg(
					array(
						'action' => 'mankai_portal_delete_workflow',
						'wf_id'  => $wf_id,
					),
					admin_url( 'admin-post.php' )
				),
				'mankai_portal_delete_workflow_' . $wf_id
			),
		),
	);
}

/**
 * Prints a custom workflow's Turn on / Turn off and Delete on its row of the list.
 *
 * @param array<string,mixed> $wf The workflow.
 * @return void
 */
function mankai_portal_wf_echo_row_manage_actions( array $wf ) {
	$parts = mankai_portal_wf_row_manage_parts( $wf );
	echo '<a href="' . esc_url( $parts['toggle']['url'] ) . '" class="crm-btn crm-btn--secondary crm-btn--sm cp-wf-action-btn cp-wf-toggle-btn">' . esc_html( $parts['toggle']['label'] ) . '</a>';
	echo '<a href="' . esc_url( $parts['delete']['url'] ) . '" class="crm-btn crm-btn--danger crm-btn--sm cp-wf-action-btn"';
	foreach ( mankai_portal_wf_delete_confirm_attrs() as $name => $value ) {
		echo ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
	}
	echo '>' . esc_html( $parts['delete']['label'] ) . '</a>';
}

/**
 * The notice for the redirect's arguments, read already (mankai_portal_wf_list_manage_notice(), or the browser-drawn
 * list's own address arguments), or null.
 *
 * @param array{deleted:int,toggled:string,cannot_id:string,all_on:int} $q The redirect's arguments.
 * @return array{type:string,text:string}|null
 */
function mankai_portal_wf_list_manage_notice_for( array $q ) {
	$deleted   = (int) ( $q['deleted'] ?? 0 );
	$toggled   = (string) ( $q['toggled'] ?? '' );
	$cannot_id = (string) ( $q['cannot_id'] ?? '' );
	$all_on    = (int) ( $q['all_on'] ?? -1 );

	if ( $deleted ) {
		return array(
			'type' => 'success',
			'text' => __( 'Workflow deleted.', 'mankai-crm' ),
		);
	}
	if ( 'on' === $toggled || 'off' === $toggled ) {
		return array(
			'type' => 'success',
			'text' => 'on' === $toggled ? __( 'Workflow turned on.', 'mankai-crm' ) : __( 'Workflow turned off.', 'mankai-crm' ),
		);
	}
	if ( $all_on >= 0 ) {
		return array(
			'type' => 'success',
			/* translators: %d: how many paused workflows were turned on. */
			'text' => sprintf( _n( '%d workflow turned on.', '%d workflows turned on.', $all_on, 'mankai-crm' ), $all_on ),
		);
	}
	$wf = '' !== $cannot_id ? mankai_portal_wf_get( $cannot_id ) : null;
	if ( $wf ) {
		return array(
			'type' => 'warning',
			/* translators: 1: workflow title; 2: what it still needs, a sentence. */
			'text' => sprintf( __( '"%1$s" was left off: it cannot run yet. %2$s', 'mankai-crm' ), (string) ( $wf['title'] ?? '' ), mankai_portal_wf_missing( $wf['nodes'] ?? array(), $wf['edges'] ?? array() ) ),
		);
	}
	return null;
}
