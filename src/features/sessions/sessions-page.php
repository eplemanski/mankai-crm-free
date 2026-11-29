<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/quick-session-hub.php';
require_once __DIR__ . '/view-shell.php';
require_once __DIR__ . '/list-data.php';
require_once __DIR__ . '/detail-data.php';
require_once __DIR__ . '/view-screen-state.php';
require_once __DIR__ . '/status-confirm.php';
require_once __DIR__ . '/documents-panel.php';
require_once __DIR__ . '/deliver-gallery.php';

if ( ! function_exists( 'mankai_portal_sessions_list_context_query' ) ) {
	/**
	 * Preserve sessions list filters in sub-page URLs (mobile back + deep links).
	 *
	 * @return array<string, string>
	 */
	function mankai_portal_sessions_list_context_query() {
		$out = array();
		if ( ! empty( $_GET['cp_filter_status'] ) ) {
			$v = sanitize_key( wp_unslash( $_GET['cp_filter_status'] ) );
			if ( $v && 'all' !== $v ) {
				$out['cp_filter_status'] = $v;
			}
		}
		if ( isset( $_GET['cp_search'] ) && '' !== $_GET['cp_search'] ) {
			$out['cp_search'] = sanitize_text_field( wp_unslash( $_GET['cp_search'] ) );
		}
		if ( ! empty( $_GET['cp_filter_action'] ) ) {
			$out['cp_filter_action'] = sanitize_key( wp_unslash( $_GET['cp_filter_action'] ) );
		}
		return $out;
	}
}

/**
 * Currency code for session admin UI: uppercase, default fallback, USD when launch lock is on.
 *
 * @param string $preference_code Preferred code (e.g. session meta or portal default).
 * @return string
 */
function mankai_portal_sessions_admin_effective_currency( $preference_code ) {
	if ( function_exists( 'mankai_portal_launch_usd_only' ) && mankai_portal_launch_usd_only() ) {
		return 'USD';
	}
	$c = strtoupper( sanitize_text_field( (string) $preference_code ) );
	if ( '' !== $c ) {
		return $c;
	}
	$d = function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : 'USD';
	return strtoupper( sanitize_text_field( (string) $d ) ) ?: 'USD';
}

if ( ! function_exists( 'mankai_portal_admin_print_edit_accordion_script' ) ) {
	/**
	 * Progressive-enhancement accordion for edit-screen left columns.
	 * Turns each ".cp-pe-edit-acc-stack > .cp-sv-section.cp-pe-edit-section"
	 * into a collapsible card using its existing ".cp-sv-section__title" as
	 * the clickable summary. The first section starts open. Safe: no markup
	 * changes, so all existing field ids / JS keep working.
	 */
	function mankai_portal_admin_print_edit_accordion_script() {
		mankai_portal_print_script_file( 'mankai-edit-accordion', 'assets/js/edit-accordion.js' );
	}
}

/**
 * Print shared JS i18n for session admin scripts (window.mankaiSeI18n): a data-only handle, once per request.
 */
function mankai_portal_sessions_admin_print_inline_i18n_script() {
	if ( wp_script_is( 'mankai-session-i18n', 'done' ) ) {
		return;
	}
	$i18n = array(
		'error'                  => __( 'Error', 'mankai-crm' ),
		'networkError'           => __( 'Network error.', 'mankai-crm' ),
		'networkErrorShort'      => __( 'Network error', 'mankai-crm' ),
		'saved'                  => __( 'Saved', 'mankai-crm' ),
		'notesSaved'             => __( 'Notes saved.', 'mankai-crm' ),
		'noteSaveFailed'         => __( 'Could not save notes.', 'mankai-crm' ),
		'mediaUnavailable'       => __( 'Media unavailable', 'mankai-crm' ),
		'mediaNotAvailable'      => __( 'Media library not available. Please reload the page.', 'mankai-crm' ),
		/* translators: %s: name of the item the files are uploaded to. */
		'uploadFilesTo'          => __( 'Upload Files to %s', 'mankai-crm' ),
		'entitySession'          => __( 'Session', 'mankai-crm' ),
		'addFiles'               => __( 'Add Files', 'mankai-crm' ),
		'done'                   => __( 'Done', 'mankai-crm' ),
		'filesUploaded'          => __( 'Files uploaded.', 'mankai-crm' ),
		'uploadFailed'           => __( 'Upload failed.', 'mankai-crm' ),
		'tryAgainOrRefresh'      => __( 'Try again or refresh.', 'mankai-crm' ),
		'sending'                => __( 'Sending…', 'mankai-crm' ),
		'sent'                   => __( 'Sent', 'mankai-crm' ),
		'documentSent'           => __( 'Document sent to client.', 'mankai-crm' ),
		'sendDocFailed'          => __( 'Could not send document.', 'mankai-crm' ),
		'sentDot'                => __( 'Sent.', 'mankai-crm' ),
		'reloading'              => __( ' Reloading…', 'mankai-crm' ),
		'renderAndSend'          => __( 'Send document', 'mankai-crm' ),
		'errorDot'               => __( 'Error.', 'mankai-crm' ),
		'removeDocTitle'         => __( 'Remove document', 'mankai-crm' ),
		'removeDocMessage'       => __( 'Remove this document?', 'mankai-crm' ),
		'remove'                 => __( 'Remove', 'mankai-crm' ),
		'cancel'                 => __( 'Cancel', 'mankai-crm' ),
		'removed'                => __( 'Removed', 'mankai-crm' ),
		'documentRemoved'        => __( 'Document removed.', 'mankai-crm' ),
		'removeDocFailed'        => __( 'Could not remove document.', 'mankai-crm' ),
		'processing'             => __( 'Processing…', 'mankai-crm' ),
		'running'                => __( 'Running…', 'mankai-crm' ),
		'apply'                  => __( 'Apply', 'mankai-crm' ),
		/* translators: %d: number of actions executed. */
		'workflowAppliedSummary' => __( 'Workflow applied: %d action(s) executed. Reload to see the log.', 'mankai-crm' ),
		'checkSent'              => __( '✓ Sent', 'mankai-crm' ),
		'failed'                 => __( 'Failed', 'mankai-crm' ),
	);
	mankai_portal_print_script_data( 'mankai-session-i18n', array( 'mankaiSeI18n' => $i18n ) );
}

/**
 * Trash a session from ?cp_delete_session= before output, and offer Undo (sessions/delete-undo.php). Hooked from lazy-staff-map.
 *
 * @return void
 */
function mankai_portal_admin_maybe_delete_session() {
	if ( empty( $_GET['cp_delete_session'] ) || empty( $_GET['_wpnonce'] ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$del_id = absint( $_GET['cp_delete_session'] );
	if ( $del_id > 0
		&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'mankai_delete_session_' . $del_id )
		&& defined( 'MANKAI_PORTAL_SESSION_CPT' )
		&& MANKAI_PORTAL_SESSION_CPT === get_post_type( $del_id )
	) {
		wp_safe_redirect( mankai_portal_session_trash_for_staff( $del_id ) );
		exit;
	}
}

// ── AJAX: Quick-update session status from the manage popup ──────────────────
/**
 * Updates a session status from the manage popup.
 *
 * @return void
 */
function mankai_portal_ajax_session_quick_status() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ) );
	}
	$session_id = absint( wp_unslash( $_POST['session_id'] ?? 0 ) );
	$nonce      = sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) );

	if ( ! wp_verify_nonce( $nonce, 'mankai_session_quick_' . $session_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'mankai-crm' ) ) );
	}

	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || get_post_type( $session_id ) !== MANKAI_PORTAL_SESSION_CPT ) {
		wp_send_json_error( array( 'message' => __( 'Invalid post type.', 'mankai-crm' ) ) );
	}

	// A status the client hears about comes back as the confirm's words until it is sent again confirmed; then the
	// transition check, the overlap guard and the announcement (status-confirm.php, schedule-guard-saves.php).
	$changed = mankai_portal_session_change_status_confirmed( $session_id, sanitize_key( (string) wp_unslash( $_POST['status'] ?? '' ) ), ! empty( $_POST['confirmed'] ) );
	if ( is_wp_error( $changed ) ) {
		wp_send_json_error( mankai_portal_session_slot_error_payload( $changed ) );
	}
	// { confirm } to ask first, or the new { status, old, label }.
	wp_send_json_success( $changed );
}

// ── AJAX: Deliver gallery from session manage popup ──────────────────────────
/**
 * Delivers a session gallery from the manage popup.
 *
 * @return void
 */
function mankai_portal_ajax_session_deliver_gallery() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ) );
	}
	$session_id = absint( wp_unslash( $_POST['session_id'] ?? 0 ) );
	$gallery_id = absint( wp_unslash( $_POST['gallery_id'] ?? 0 ) );
	$nonce      = sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) );

	if ( ! wp_verify_nonce( $nonce, 'mankai_session_deliver_gal_' . $session_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'mankai-crm' ) ) );
	}

	$result = mankai_portal_session_deliver_gallery( $session_id, $gallery_id );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ) );
	}
	wp_send_json_success( $result );
}

/**
 * Redirects the core session editor to the portal session screen.
 *
 * @return void
 */
function mankai_portal_intercept_session_edit_screen() {
	global $pagenow;
	if ( 'post.php' !== $pagenow ) {
		return;
	}
	$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: only decides where to redirect; nothing is saved.
	$action  = isset( $_GET['action'] ) ? sanitize_key( $_GET['action'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: only decides where to redirect; nothing is saved.
	if ( ! $post_id || 'edit' !== $action ) {
		return;
	}
	if ( MANKAI_PORTAL_SESSION_CPT !== get_post_type( $post_id ) ) {
		return;
	}
	$intercept_redir = function_exists( 'mankai_portal_admin_session_view_panel_url' )
		? mankai_portal_admin_session_view_panel_url( $post_id, 'basics' )
		: '';
	if ( '' === $intercept_redir ) {
		$intercept_redir = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
			? mankai_admin_portal_url( 'sessions', array( 'cp_edit_session' => $post_id ) )
			: add_query_arg(
				array(
					'page'            => 'mankai-crm-menu',
					'cp_edit_session' => $post_id,
				),
				admin_url( 'admin.php' )
			);
	}
	wp_safe_redirect( $intercept_redir );
	exit;
}

/**
 * Full-page destructive confirm for session trash (S-10). First hit uses no nonce; final action uses {@see wp_nonce_url()}.
 *
 * @param int $session_id Session post ID from `cp_delete_session`.
 */
function mankai_portal_admin_render_session_delete_confirm_screen( $session_id ) {
	$session_id = absint( $session_id );
	$list_ctx   = function_exists( 'mankai_portal_sessions_list_context_query' ) ? mankai_portal_sessions_list_context_query() : array();
	$view_url   = mankai_admin_portal_url( 'sessions', array_merge( $list_ctx, array( 'cp_session_id' => $session_id ) ) );
	$list_url   = mankai_admin_portal_url( 'sessions', $list_ctx );

	$post = get_post( $session_id );
	$ok   = $post && defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $post->post_type;

	echo '<div class="wrap admin-page-layout cp-admin-wrap cp-sv-wrap cp-admin-sessions cp-session-delete-confirm-page cp-native-update-page">';

	if ( ! $ok ) {
		$portal_close = function_exists( 'mankai_admin_portal_register_close_command_bar' )
			&& mankai_admin_portal_register_close_command_bar( $list_url, __( 'Session not found', 'mankai-crm' ), 'session-delete' );
		if ( ! $portal_close ) {
			mankai_portal_render_back_link( esc_html__( 'Close', 'mankai-crm' ), $list_url );
		}
		echo '<div class="crm-empty crm-empty--ap-list" role="alert"><p class="crm-empty__title">' . esc_html__( 'Session not found.', 'mankai-crm' ) . '</p></div></div>';
		return;
	}

	$title        = (string) $post->post_title;
	$client_id    = (int) get_post_meta( $session_id, 'mankai_client_user_id', true );
	$client       = $client_id ? get_user_by( 'id', $client_id ) : null;
	$client_name  = $client ? (string) $client->display_name : ( $client_id ? sprintf( /* translators: %d: WordPress user ID */ __( 'User #%d', 'mankai-crm' ), $client_id ) : __( '-', 'mankai-crm' ) );
	$status_raw   = function_exists( 'mankai_portal_session_status_display_slug' )
		? mankai_portal_session_status_display_slug( (string) get_post_meta( $session_id, 'mankai_session_status', true ) )
		: ( sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_status', true ) ) ? sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_status', true ) ) : 'booked' );
	$status_label = mankai_get_session_status_label( $status_raw );
	$status_slug  = preg_replace( '/[^a-z0-9_\-]/', '', (string) $status_raw );
	if ( '' === $status_slug ) {
		$status_slug = 'booked';
	}

	$portal_close = function_exists( 'mankai_admin_portal_register_close_command_bar' )
		&& mankai_admin_portal_register_close_command_bar( $view_url, __( 'Delete session?', 'mankai-crm' ), 'session-delete' );
	if ( ! $portal_close ) {
		mankai_portal_render_back_link( esc_html__( 'Close', 'mankai-crm' ), $view_url );
	}

	echo '<div class="crm-page-head crm-page-head--stack cp-ap-list-page-head cp-session-delete-confirm__head">';
	echo '<div class="cp-ap-list-title-stack">';
	echo '<h1 class="crm-page-head__title">' . esc_html__( 'Delete session?', 'mankai-crm' ) . '</h1>';
	echo '<p class="crm-page-head__subtitle">' . esc_html__( 'You are about to move this session to the trash.', 'mankai-crm' ) . '</p>';
	echo '</div></div>';

	echo '<div class="cp-session-delete-confirm__stack">';

	echo '<div class="crm-card cp-doc-manage-meta-card cp-session-delete-confirm__summary">';
	echo '<div class="cp-doc-manage-meta-strip" role="group" aria-label="' . esc_attr__( 'Session summary', 'mankai-crm' ) . '">';
	echo '<div class="cp-doc-manage-meta-item"><span class="cp-doc-manage-meta-item__label">' . esc_html__( 'Session', 'mankai-crm' ) . '</span>';
	echo '<span class="cp-doc-manage-meta-item__value"><strong>' . esc_html( '' !== $title ? $title : __( '(Untitled)', 'mankai-crm' ) ) . '</strong> <code class="cp-doc-manage-meta-item__code">#' . esc_html( (string) $session_id ) . '</code></span></div>';
	echo '<div class="cp-doc-manage-meta-item"><span class="cp-doc-manage-meta-item__label">' . esc_html__( 'Client', 'mankai-crm' ) . '</span>';
	echo '<span class="cp-doc-manage-meta-item__value"><strong>' . esc_html( $client_name ) . '</strong></span></div>';
	echo '<div class="cp-doc-manage-meta-item"><span class="cp-doc-manage-meta-item__label">' . esc_html__( 'Status', 'mankai-crm' ) . '</span>';
	echo '<span class="cp-doc-manage-meta-item__value"><span class="cp-admin-status cp-admin-status--' . esc_attr( $status_slug ) . '">' . esc_html( $status_label ) . '</span></span></div>';
	echo '</div></div>';

	echo '<div class="notice notice-warning cp-portal-notice cp-hub-inline-notice cp-admin-notice cp-admin-notice--warning cp-session-delete-confirm__notice" role="alert">';
	echo '<p>' . esc_html__( 'This session will be moved to the trash. Linked content may remain. You can restore it from the trash if you change your mind.', 'mankai-crm' ) . '</p>';
	echo '</div>';

	$delete_action_base = mankai_admin_portal_url( 'sessions', array_merge( $list_ctx, array( 'cp_delete_session' => $session_id ) ) );
	$delete_do_url      = wp_nonce_url( $delete_action_base, 'mankai_delete_session_' . $session_id );

	echo '<div class="cp-session-delete-confirm__actions">';
	echo '<a class="crm-btn crm-btn--secondary" href="' . esc_url( $view_url ) . '">' . esc_html__( 'Cancel', 'mankai-crm' ) . '</a>';
	echo '<a class="crm-btn crm-btn--danger" href="' . esc_url( $delete_do_url ) . '">' . esc_html__( 'Delete session', 'mankai-crm' ) . '</a>';
	echo '</div>';

	echo '</div></div>';
}

/**
 * Renders the sessions admin page for the current request.
 *
 * @return void
 */
function mankai_portal_admin_sessions_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$edit_session_id = isset( $_GET['cp_edit_session'] ) ? absint( $_GET['cp_edit_session'] ) : 0;
	if ( $edit_session_id > 0 && defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === get_post_type( $edit_session_id )
		&& function_exists( 'mankai_portal_admin_session_redirect_edit_to_panels' ) ) {
		mankai_portal_admin_session_redirect_edit_to_panels( $edit_session_id );
	}

	if ( ! empty( $_GET['cp_add_session'] ) && function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' ) && defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
		$hub_args = array( 'cp_quick_session' => '1' );
		if ( ! empty( $_GET['cp_user_id'] ) ) {
			$hub_args['cp_user_id'] = absint( $_GET['cp_user_id'] );
		}
		$hub_url = mankai_admin_portal_url( 'sessions', array_merge( mankai_portal_sessions_list_context_query(), $hub_args ) );
		// Front-host / leftover slugs can 302 before output. page=mankai has
		// already started the admin document, so remap in-place and print the hub.
		if ( ! headers_sent() ) {
			wp_safe_redirect( $hub_url );
			exit;
		}
		$_GET['cp_quick_session'] = '1';
		unset( $_GET['cp_add_session'] );
	}

	$view_session_id = isset( $_GET['cp_session_id'] ) ? absint( $_GET['cp_session_id'] ) : 0;
	$session_archive = isset( $_GET['cp_session_archive'] ) ? sanitize_key( (string) wp_unslash( $_GET['cp_session_archive'] ) ) : '';

	if ( $view_session_id > 0 && $session_archive && MANKAI_PORTAL_SESSION_CPT === get_post_type( $view_session_id ) ) {
		mankai_portal_admin_render_session_archive_screen( $view_session_id, $session_archive );
		return;
	}

	$doc_session_id = isset( $_GET['cp_doc_manage'] ) ? absint( $_GET['cp_doc_manage'] ) : 0;
	if ( $doc_session_id > 0 && MANKAI_PORTAL_SESSION_CPT === get_post_type( $doc_session_id ) ) {
		mankai_portal_admin_render_session_documents_panel( $doc_session_id );
		return;
	}

	$doc_view_id   = isset( $_GET['cp_doc_view'] ) ? absint( $_GET['cp_doc_view'] ) : 0;
	$doc_view_inst = isset( $_GET['cp_doc_instance'] ) ? sanitize_key( (string) $_GET['cp_doc_instance'] ) : '';
	if ( $doc_view_id > 0 && '' !== $doc_view_inst && MANKAI_PORTAL_SESSION_CPT === get_post_type( $doc_view_id ) ) {
		mankai_portal_admin_render_document_view( $doc_view_id, $doc_view_inst );
		return;
	}

	$session_post_update_id = isset( $_GET['cp_session_post_update'] ) ? absint( $_GET['cp_session_post_update'] ) : 0;
	$session_manage_alias   = isset( $_GET['cp_manage_session'] ) ? absint( $_GET['cp_manage_session'] ) : 0;
	$session_update_id      = $session_post_update_id ? $session_post_update_id : $session_manage_alias;
	if ( $session_update_id > 0 && defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === get_post_type( $session_update_id ) ) {
		mankai_portal_admin_render_session_update_subpage( $session_update_id );
		return;
	}

	$del_session_id = isset( $_GET['cp_delete_session'] ) ? absint( $_GET['cp_delete_session'] ) : 0;
	if ( $del_session_id > 0 ) {
		mankai_portal_admin_render_session_delete_confirm_screen( $del_session_id );
		return;
	}

	// List / view / edit are one composition: the Session Workspace.
	if ( function_exists( 'mankai_workspace_render_entity_request' ) && mankai_workspace_render_entity_request( 'session' ) ) {
		return;
	}

	if ( function_exists( 'mankai_workspace_render_entity_request' ) ) {
		mankai_workspace_render_entity_request( 'session', true );
	}
}


/**
 * Archive lists for a single session (photographer mode).
 *
 * @param int    $session_id  Session post ID.
 * @param string $archive_key payments|updates.
 */
function mankai_portal_admin_render_session_archive_screen( $session_id, $archive_key ) {
	$session_id  = absint( $session_id );
	$archive_key = sanitize_key( (string) $archive_key );
	$allowed     = array( 'payments', 'updates' );

	if ( ! $session_id || ! in_array( $archive_key, $allowed, true ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) ) {
		echo '<div class="wrap admin-page-layout cp-admin-wrap cp-sv-wrap cp-session-archive-screen">';
		echo '<div class="crm-empty crm-empty--ap-list" role="status">';
		echo '<p class="crm-empty__title">' . esc_html__( 'Nothing to show.', 'mankai-crm' ) . '</p>';
		echo '</div></div>';
		return;
	}

	$post = get_post( $session_id );
	if ( ! $post ) {
		echo '<div class="wrap admin-page-layout cp-admin-wrap cp-sv-wrap cp-session-archive-screen">';
		echo '<div class="crm-empty crm-empty--ap-list" role="status">';
		echo '<p class="crm-empty__title">' . esc_html__( 'Session not found.', 'mankai-crm' ) . '</p>';
		echo '</div></div>';
		return;
	}

	$list_ctx = mankai_portal_sessions_list_context_query();
	$view_url = mankai_admin_portal_url( 'sessions', array_merge( $list_ctx, array( 'cp_session_id' => $session_id ) ) );

	$arch_q_base       = array_merge( $list_ctx, array( 'cp_session_id' => $session_id ) );
	$arch_payments_url = mankai_admin_portal_url( 'sessions', array_merge( $arch_q_base, array( 'cp_session_archive' => 'payments' ) ) );
	$arch_updates_url  = mankai_admin_portal_url( 'sessions', array_merge( $arch_q_base, array( 'cp_session_archive' => 'updates' ) ) );

	$titles        = array(
		'payments' => __( 'Payment history', 'mankai-crm' ),
		'updates'  => __( 'Session updates archive', 'mankai-crm' ),
	);
	$page_title    = $titles[ $archive_key ] ?? _x( 'Archive', 'name of the archive area, tab or badge', 'mankai-crm' );
	$arch_list_url = ( 'updates' === $archive_key ) ? $arch_updates_url : $arch_payments_url;

	$archive_shell_on        = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE
		&& function_exists( 'mankai_admin_portal_register_entity_archive_shell_command_bar' );
	$session_title_for_shell = sanitize_text_field( (string) get_the_title( $session_id ) );
	if ( $archive_shell_on ) {
		mankai_admin_portal_register_entity_archive_shell_command_bar(
			array(
				'shell_context'     => 'session-archive',
				'view_url'          => $view_url,
				'back_aria'         => sprintf(
					/* translators: %s: session title */
					__( 'Return to session view: %s', 'mankai-crm' ),
					$session_title_for_shell
				),
				'back_full'         => __( 'Go back', 'mankai-crm' ),
				'back_short'        => __( 'Go back', 'mankai-crm' ),
				'entity_title'      => $session_title_for_shell,
				'surface_title'     => $page_title,
				'archive_key'       => $archive_key,
				'arch_payments_url' => $arch_payments_url,
				'arch_updates_url'  => $arch_updates_url,
			)
		);
	}

	$wrap_classes = 'wrap admin-page-layout cp-admin-wrap cp-sv-wrap cp-ap-list-page cp-session-archive-screen';
	if ( $archive_shell_on ) {
		$wrap_classes .= ' cp-session-archive-screen--portal-shell';
	}
	echo '<div class="' . esc_attr( $wrap_classes ) . '">';
	if ( ! $archive_shell_on ) {
		mankai_portal_render_back_link( esc_html__( 'Go back', 'mankai-crm' ), $view_url );
	}
	if ( $archive_shell_on ) {
		echo '<h1 class="screen-reader-text">' . esc_html( mankai_admin_portal_format_entity_archive_title_line( $page_title, $session_title_for_shell ) ) . '</h1>';
	} else {
		echo '<div class="crm-page-head crm-page-head--stack cp-ap-list-page-head cp-session-archive-screen__head">';
		echo '<div class="cp-ap-list-title-stack">';
		echo '<p class="crm-page-head__subtitle">' . esc_html( $session_title_for_shell ) . '</p>';
		echo '<div class="cp-session-archive-screen__title-row">';
		echo '<h1 class="crm-page-head__title">' . esc_html( $page_title ) . '</h1>';
		echo '<span class="cp-admin-status cp-admin-status--archived cp-session-archive-screen__badge">' . esc_html_x( 'Archive', 'name of the archive area, tab or badge', 'mankai-crm' ) . '</span>';
		echo '</div></div></div>';
	}

	if ( 'payments' === $archive_key ) {
		$arch_cur_def = function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : 'USD';
		$currency     = mankai_portal_sessions_admin_effective_currency(
			strtoupper( sanitize_text_field( (string) get_post_meta( $session_id, 'mankai_currency', true ) ) ) ? strtoupper( sanitize_text_field( (string) get_post_meta( $session_id, 'mankai_currency', true ) ) ) : $arch_cur_def
		);
		$pay_q        = new WP_Query(
			array(
				'post_type'      => MANKAI_PORTAL_PAYMENT_CPT,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'meta_query'     => array(
					array(
						'key'     => 'mankai_project_id',
						'value'   => $session_id,
						'compare' => '=',
					),
				),
			)
		);
		if ( empty( $pay_q->posts ) ) {
			mankai_portal_admin_session_payments_echo_empty( $session_id );
		} else {
			$arch_page = function_exists( 'mankai_ap_paginate_items' ) ? mankai_ap_paginate_items( $pay_q->posts, 'cp_arch_page', 20 ) : null;
			$pay_rows  = is_array( $arch_page ) ? $arch_page['items'] : $pay_q->posts;
			$dl_date   = esc_attr__( 'Date', 'mankai-crm' );
			$dl_amount = esc_attr__( 'Amount', 'mankai-crm' );
			$dl_status = esc_attr__( 'Status', 'mankai-crm' );
			$dl_method = esc_attr__( 'Method', 'mankai-crm' );
			echo '<div class="crm-table-wrap cp-ap-card-list-wrap"><table class="crm-table crm-table--hover crm-table--responsive cp-ap-card-table cp-ap-card-table--project-archive cp-ap-card-table--entity-archive"><thead><tr>';
			echo '<th class="cp-admin-col-date" scope="col">' . mankai_portal_admin_table_th_inner( 'date', __( 'Date', 'mankai-crm' ) ) . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner().
			echo '<th class="cp-admin-col-total" scope="col">' . mankai_portal_admin_table_th_inner( 'amount', __( 'Amount', 'mankai-crm' ) ) . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner().
			echo '<th class="cp-admin-col-status" scope="col">' . mankai_portal_admin_table_th_inner( 'status', __( 'Status', 'mankai-crm' ) ) . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner().
			echo '<th class="cp-admin-col-method" scope="col">' . mankai_portal_admin_table_th_inner( 'method', __( 'Method', 'mankai-crm' ) ) . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner().
			echo '</tr></thead><tbody>';
			foreach ( $pay_rows as $pay ) {
				$p_id      = (int) $pay->ID;
				$p_status  = sanitize_key( (string) get_post_meta( $p_id, 'mankai_payment_status', true ) );
				$p_amount  = mankai_portal_payment_get_net_applied_amount( $p_id );
				$p_cur_raw = (string) get_post_meta( $p_id, 'mankai_currency', true );
				$p_cur     = mankai_portal_sessions_admin_effective_currency( '' !== $p_cur_raw ? $p_cur_raw : $currency );
				$p_date    = (string) get_post_meta( $p_id, 'mankai_paid_at', true ) ? (string) get_post_meta( $p_id, 'mankai_paid_at', true ) : $pay->post_date;
				$p_method  = (string) get_post_meta( $p_id, 'mankai_payment_method', true );
				$dlabel    = esc_html( mankai_portal_local_date_label( $p_date, 'M j, Y', '-' ) );
				$amt_html  = '<span class="cp-project-archive-screen__amount">' . esc_html( $p_cur . ' ' . number_format( $p_amount, 2 ) ) . '</span>';
				$st_html   = '-';
				if ( $p_status ) {
					$st_html = '<span class="cp-admin-status cp-admin-status--' . esc_attr( $p_status ) . '">' . esc_html( ucfirst( $p_status ) ) . '</span>';
				}
				echo '<tr>';
				echo '<td class="cp-admin-col-date" data-label="' . esc_attr( $dl_date ) . '">' . $dlabel . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $dlabel is esc_html()ed (or '-') where it is set in this loop.
				echo '<td class="cp-admin-col-total" data-label="' . esc_attr( $dl_amount ) . '">' . $amt_html . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in mankai_portal_admin_render_session_archive_screen().
				echo '<td class="cp-admin-col-status" data-label="' . esc_attr( $dl_status ) . '">' . $st_html . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in mankai_portal_admin_render_session_archive_screen().
				echo '<td class="cp-admin-col-method" data-label="' . esc_attr( $dl_method ) . '">' . esc_html( $p_method ?: '-' ) . '</td>';
				echo '</tr>';
			}
			echo '</tbody></table>';
			if ( is_array( $arch_page ) && function_exists( 'mankai_ap_echo_list_pagination' ) ) {
				mankai_ap_echo_list_pagination(
					$arch_page,
					$arch_list_url,
					array(
						'aria_label' => __( 'Archive pagination', 'mankai-crm' ),
						'item_label' => __( 'payments', 'mankai-crm' ),
					)
				);
			}
			echo '</div>';
		}
		wp_reset_postdata();
	} elseif ( 'updates' === $archive_key ) {
		$raw = function_exists( 'mankai_portal_get_project_updates_rows' ) ? mankai_portal_get_project_updates_rows( $session_id ) : array();
		$raw = is_array( $raw ) ? $raw : array();
		if ( empty( $raw ) ) {
			echo '<div class="crm-empty crm-empty--ap-list" role="status">';
			echo '<span class="dashicons dashicons-megaphone crm-empty__icon-dash" aria-hidden="true"></span>';
			echo '<p class="crm-empty__title">' . esc_html__( 'No session updates yet', 'mankai-crm' ) . '</p>';
			echo '<p class="crm-empty__text">' . esc_html__( 'Posted updates for this session will appear here.', 'mankai-crm' ) . '</p>';
			echo '</div>';
		} else {
			$arch_page  = function_exists( 'mankai_ap_paginate_items' ) ? mankai_ap_paginate_items( $raw, 'cp_arch_page', 20 ) : null;
			$raw        = is_array( $arch_page ) ? $arch_page['items'] : $raw;
			$dl_date    = esc_attr__( 'Date', 'mankai-crm' );
			$dl_title   = esc_attr__( 'Title', 'mankai-crm' );
			$dl_message = esc_attr__( 'Message', 'mankai-crm' );
			echo '<div class="crm-table-wrap cp-ap-card-list-wrap"><table class="crm-table crm-table--hover crm-table--responsive cp-ap-card-table cp-ap-card-table--project-archive cp-ap-card-table--entity-archive"><thead><tr>';
			echo '<th class="cp-admin-col-date" scope="col">' . mankai_portal_admin_table_th_inner( 'date', __( 'Date', 'mankai-crm' ) ) . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner().
			echo '<th class="cp-admin-col-title" scope="col">' . mankai_portal_admin_table_th_inner( 'title', __( 'Title', 'mankai-crm' ) ) . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner().
			echo '<th class="cp-admin-col-message" scope="col">' . mankai_portal_admin_table_th_inner( 'message', __( 'Message', 'mankai-crm' ) ) . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_admin_table_th_inner().
			echo '</tr></thead><tbody>';
			foreach ( $raw as $upd ) {
				$d_raw = isset( $upd['date'] ) ? (string) $upd['date'] : '';
				$ud    = esc_html( mankai_portal_local_date_label( $d_raw, 'M j, Y', '-' ) );
				$ut    = esc_html( (string) ( $upd['title'] ?? '' ) );
				$um    = wp_trim_words( wp_strip_all_tags( (string) ( $upd['message'] ?? '' ) ), 40, '…' );
				echo '<tr>';
				echo '<td class="cp-admin-col-date" data-label="' . esc_attr( $dl_date ) . '">' . $ud . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $ud is esc_html()ed (or '-') where it is set in this loop.
				echo '<td class="cp-admin-col-title" data-label="' . esc_attr( $dl_title ) . '"><strong>' . $ut . '</strong></td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $ut is esc_html()ed where it is set in this loop.
				echo '<td class="cp-admin-col-message" data-label="' . esc_attr( $dl_message ) . '">' . esc_html( $um ) . '</td>';
				echo '</tr>';
			}
			echo '</tbody></table>';
			if ( is_array( $arch_page ) && function_exists( 'mankai_ap_echo_list_pagination' ) ) {
				mankai_ap_echo_list_pagination(
					$arch_page,
					$arch_list_url,
					array(
						'aria_label' => __( 'Archive pagination', 'mankai-crm' ),
						'item_label' => __( 'updates', 'mankai-crm' ),
					)
				);
			}
			echo '</div>';
		}
	}

	echo '</div>';
}


// ====== SESSION VIEW SCREEN (Read-Only Detail Hub) ======

/**
 * Mobile session-type sheet payload for session detail.
 *
 * @param int    $session_id Session post ID.
 * @param string $type_key   Session type key.
 * @param string $currency   Display currency code.
 * @return array<string, mixed>|null
 */
function mankai_sessions_mobile_session_type_sheet( $session_id, $type_key, $currency = 'USD' ) {
	$session_id = absint( $session_id );
	$type_key   = sanitize_key( (string) $type_key );
	if ( '' === $type_key ) {
		return null;
	}

	$label = function_exists( 'mankai_get_session_type_label' ) ? mankai_get_session_type_label( $type_key ) : $type_key;
	// What this session was booked with, not the type as it reads today.
	$type_data = function_exists( 'mankai_portal_session_type_row' ) ? mankai_portal_session_type_row( $session_id ) : array();

	$blocks   = array();
	$add_text = static function ( $heading, $body ) use ( &$blocks ) {
		$body = trim( wp_strip_all_tags( (string) $body ) );
		if ( '' === $body ) {
			return;
		}
		$blocks[] = array(
			'type'    => 'text',
			'heading' => (string) $heading,
			'body'    => $body,
		);
	};

	$tagline = trim( (string) ( $type_data['tagline'] ?? '' ) );
	$add_text( __( 'Overview', 'mankai-crm' ), $type_data['description'] ?? '' );
	$add_text( __( 'What to expect', 'mankai-crm' ), $type_data['what_to_expect'] ?? '' );
	$add_text( __( 'Preparation', 'mankai-crm' ), $type_data['preparation_notes'] ?? '' );
	$add_text( __( 'Included deliverables', 'mankai-crm' ), $type_data['deliverables_included'] ?? '' );
	$add_text( __( 'Location notes', 'mankai-crm' ), $type_data['location_notes'] ?? '' );
	$add_text( __( 'Cancellation policy', 'mankai-crm' ), $type_data['cancellation_policy'] ?? '' );

	return array(
		'label'   => (string) $label,
		'tagline' => $tagline,
		'blocks'  => $blocks,
	);
}

/**
 * Mobile session add-ons sheet payload for session detail.
 *
 * @param int    $session_id Session post ID.
 * @param string $type_key   Session type key.
 * @param string $currency   Display currency code.
 * @return array<string, mixed>|null Null when the type has no catalog add-ons.
 */
function mankai_sessions_mobile_session_addons_sheet( $session_id, $type_key, $currency = 'USD' ) {
	$session_id = absint( $session_id );
	$type_key   = sanitize_key( (string) $type_key );
	if ( $session_id < 1 || '' === $type_key ) {
		return null;
	}

	// Without the add-ons module there is no sheet, and the phone shows nothing in its place.
	// The sheet itself is the add-on's.
	$sheet = apply_filters( 'mankai_sessions_mobile_session_addons_sheet', null, $session_id, $type_key, $currency );
	return is_array( $sheet ) ? $sheet : null;
}

/**
 * Session detail hub data for mobile / API consumers (no HTML).
 *
 * Each part is read by a helper in detail-data.php, in the order it always was.
 *
 * @param int $session_id Session post ID.
 * @return array<string, mixed>|null Null when session is missing or invalid.
 */
function mankai_sessions_get_detail_data( $session_id ) {
	$session_id = absint( $session_id );
	$post       = get_post( $session_id );
	if ( ! $post || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== $post->post_type ) {
		return null;
	}

	$data = mankai_portal_sessions_detail_links( $session_id );
	$data = array_merge( $data, mankai_portal_sessions_detail_summary( $session_id, $data['meta'], $data['sess_list_ctx'] ) );
	$data = array_merge( $data, mankai_portal_sessions_detail_money( $session_id, $data['sess_list_ctx'], $data['use_portal'] ) );
	$data = array_merge( $data, mankai_portal_sessions_detail_gallery( $session_id ) );
	$data = array_merge( $data, mankai_portal_sessions_detail_client_links( $data['client'], $data['client_id'], $data['use_portal'] ) );
	$data = array_merge( $data, mankai_portal_sessions_detail_related( $session_id, $data['meta'], $post ) );

	$data['recent_activity'] = mankai_portal_sessions_detail_recent_activity( $session_id );

	$data = array_merge( $data, mankai_portal_sessions_detail_actions( $session_id, $data['sess_list_ctx'], $data['use_portal'] ) );
	$data = array_merge( $data, mankai_portal_sessions_detail_type( $session_id, $data['meta'] ) );

	return mankai_portal_sessions_detail_payload( $session_id, $data );
}

/**
 * Staff session view (the sessions workspace's detail pane). Its values come from
 * view-screen-state.php, read in the order the screen always read them;
 * view-focused-body.php then renders the page from this function's scope.
 *
 * @param int $session_id Session post ID.
 * @return void
 */
function mankai_portal_admin_render_session_view_screen( $session_id ) {
	$session_id = absint( $session_id );
	$post       = get_post( $session_id );
	if ( ! $post ) {
		echo '<div class="wrap"><p>' . esc_html__( 'Session not found.', 'mankai-crm' ) . '</p></div>';
		return;
	}

	$sv_state = mankai_portal_admin_session_view_state( $session_id );

	// view-focused-body.php reads these from this scope: every variable of this screen it names.
	list(
		'meta'                    => $meta,
		'back_url'                => $back_url,
		'documents'               => $documents,
		'entity_panel_nonce'      => $entity_panel_nonce,
		'current_status'          => $current_status,
		'status_label'            => $status_label,
		'current_type_data'       => $current_type_data,
		'sv_has_contract_list'    => $sv_has_contract_list,
		'sv_contract_signed_meta' => $sv_contract_signed_meta,
		'sv_is_signed'            => $sv_is_signed,
		'contract_req_sv'         => $contract_req_sv,
		'wf_list'                 => $wf_list,
		'currency'                => $currency,
		'total'                   => $total,
		'paid'                    => $paid,
		'remaining'               => $remaining,
		'tol'                     => $tol,
		'retainer_display'        => $retainer_display,
		'needs_retainer_row'      => $needs_retainer_row,
		'gallery_id'              => $gallery_id,
		'gallery_status'          => $gallery_status,
		'gallery_title'           => $gallery_title,
		'gallery_delivered_at'    => $gallery_delivered_at,
		'gallery_url'             => $gallery_url,
		'deliver_nonce'           => $deliver_nonce,
		'session_date_raw'        => $session_date_raw,
		'session_date_fmt'        => $session_date_fmt,
		'session_time_raw'        => $session_time_raw,
		'duration_min'            => $duration_min,
		'location_fmt'            => $location_fmt,
		'questionnaire_done'      => $questionnaire_done,
		'sv_q_form_ref'           => $sv_q_form_ref,
		'sv_q_fill'               => $sv_q_fill,
		'sv_q_answers'            => $sv_q_answers,
		'sv_q_form_struct'        => $sv_q_form_struct,
		'sv_q_req_type'           => $sv_q_req_type,
		'sv_show_q_card'          => $sv_show_q_card,
		'sv_shell_terminal'       => $sv_shell_terminal,
	) = $sv_state;

	require __DIR__ . '/view-focused-body.php';
}


// ====== SESSION POST UPDATE (photographer) ======

/**
 * Renders the session update form as a page or an embedded panel.
 *
 * @param int  $session_id Session post ID.
 * @param bool $embed      Whether to render inside an entity panel.
 * @return void
 */
function mankai_portal_admin_render_session_update_subpage( $session_id, $embed = false ) {
	$session_id = absint( $session_id );
	if ( ! $session_id || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) ) {
		if ( ! $embed ) {
			echo '<div class="wrap admin-page-layout cp-admin-wrap cp-sv-wrap cp-admin-sessions cp-session-post-update-page cp-native-update-page">';
			echo '<div class="crm-empty crm-empty--ap-list" role="alert"><p class="crm-empty__title">' . esc_html__( 'Session not found.', 'mankai-crm' ) . '</p></div></div>';
		} else {
			echo '<div class="crm-empty crm-empty--ap-list" role="alert"><p class="crm-empty__title">' . esc_html__( 'Session not found.', 'mankai-crm' ) . '</p></div>';
		}
		return;
	}

	$title             = (string) get_the_title( $session_id );
	$list_ctx          = mankai_portal_sessions_list_context_query();
	$view_url          = mankai_admin_portal_url( 'sessions', array_merge( $list_ctx, array( 'cp_session_id' => $session_id ) ) );
	$sessions_list_url = mankai_admin_portal_url( 'sessions', $list_ctx );

	$client_id   = (int) get_post_meta( $session_id, 'mankai_client_user_id', true );
	$client      = $client_id ? get_user_by( 'id', $client_id ) : null;
	$client_name = $client ? (string) $client->display_name : ( $client_id ? 'User #' . $client_id : '-' );
	$status      = sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_status', true ) ) ? sanitize_key( (string) get_post_meta( $session_id, 'mankai_session_status', true ) ) : 'booked';

	if ( ! $embed ) {
		echo '<div class="wrap admin-page-layout cp-admin-wrap cp-sv-wrap cp-admin-sessions cp-admin-session-update cp-session-post-update-page cp-native-update-page">';
		$portal_close = function_exists( 'mankai_admin_portal_register_close_command_bar' )
			&& mankai_admin_portal_register_close_command_bar( $view_url, __( 'Update Session', 'mankai-crm' ), 'session-update' );
		if ( ! $portal_close ) {
			mankai_portal_render_back_link( esc_html__( 'Close', 'mankai-crm' ), $view_url );
		}
		echo '<div class="crm-page-head crm-page-head--stack cp-ap-list-page-head cp-pu-page-head">';
		echo '<div class="cp-ap-list-title-stack">';
		echo '<h1 class="crm-page-head__title cp-pu-page-head__title">' . esc_html__( 'Update Session', 'mankai-crm' ) . '</h1>';
		echo '</div></div>';

		if ( isset( $_GET['cp_native_notice'] ) ) {
			mankai_portal_admin_render_native_notice( sanitize_key( wp_unslash( $_GET['cp_native_notice'] ) ) );
		}
	} else {
		echo '<div class="cp-entity-panel-embed cp-entity-panel-embed--session-update">';
		echo '<div class="cp-ep-update-panel">';
		echo '<header class="cp-ep-update-panel__header">';
		echo '<h2 class="cp-ep-update-panel__title">' . esc_html__( 'Update Session', 'mankai-crm' ) . '</h2>';
		echo '</header>';
	}

	echo '<div class="cp-pu-update-shell' . ( $embed ? ' cp-pu-update-shell--embed' : '' ) . '" data-cp-session-context data-session-id="' . esc_attr( (string) $session_id ) . '" data-session-title="' . esc_attr( $title ) . '" data-session-client="' . esc_attr( $client_name ) . '" data-session-status="' . esc_attr( $status ) . '">';
	echo function_exists( 'mankai_portal_render_admin_session_update_native_form' ) ? mankai_portal_render_admin_session_update_native_form( $session_id, array( 'embed' => $embed ) ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where the form is built.
	echo '</div>';

	if ( ! $embed ) {
		echo '</div>';
	} else {
		echo '</div>'; // .cp-ep-update-panel
		echo '</div>'; // .cp-entity-panel-embed
	}
}


// ====== SESSIONS LIST ======

/**
 * Sessions list query and filter state (no HTML). Used by the mobile sessions
 * list (mankai_mobile_data_sessions); the desktop hub is the Session Workspace.
 *
 * Rows stop at `list_limit` (100). `truncated` is true when older sessions
 * exist beyond it (B5-21: detected by fetching limit+1, never by a count).
 *
 * Its query, counts, labels, filter state and rows come from list-data.php, in the order they always ran.
 *
 * @param array|null $get_args Optional GET-like array; defaults to {@see $_GET}.
 * @return array<string, mixed>
 */
function mankai_sessions_get_list_data( $get_args = null ) {
	if ( null === $get_args ) {
		$get_args = mankai_request_get_source(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: the list filter and search come from the address; this function only returns rows and saves nothing.
	}

	$view          = mankai_workspace_resolve_requested_view( mankai_workspace_sessions_provider(), $get_args );
	$search_term   = isset( $get_args['cp_search'] ) ? sanitize_text_field( wp_unslash( $get_args['cp_search'] ) ) : '';
	$filter_action = isset( $get_args['cp_filter_action'] ) ? sanitize_key( $get_args['cp_filter_action'] ) : '';

	/*
	 * B5-21: this is the busiest session query, so it stays one no_found_rows
	 * page (no FOUND_ROWS, no COUNT). One row past the cap is fetched only to
	 * learn whether older sessions exist; it is trimmed off right after the
	 * query, before anything reads $q, so no row, count or filter sees it.
	 */
	$list_limit = 100;
	$query_args = mankai_portal_sessions_list_query_args( $view, $filter_action, $list_limit );
	$query_args = mankai_portal_sessions_list_search_query_args( $query_args, $search_term );

	list( $q, $truncated ) = mankai_portal_sessions_list_query( $query_args, $list_limit, $filter_action );

	$types    = mankai_portal_sessions_list_type_data();
	$urls     = mankai_portal_sessions_list_urls();
	$counts   = mankai_portal_sessions_list_action_counts();
	$labels   = mankai_portal_sessions_list_labels( $counts['action_counts'] );
	$filters  = mankai_portal_sessions_list_filter_state( ( 'upcoming' === $view ? '' : $view ), $search_term, $filter_action, $urls['search_use_portal'] );
	$list_ctx = mankai_portal_sessions_list_ctx( $view, $search_term, $filter_action );
	$rows     = mankai_portal_sessions_list_rows( $q, $list_ctx );

	return array_merge(
		compact( 'view', 'search_term', 'filter_action', 'q' ),
		$types,
		$urls,
		$counts,
		$labels,
		$filters,
		compact( 'list_ctx', 'rows', 'list_limit', 'truncated' )
	);
}

/**
 * Map a raw session status slug to a Desktop V2 status-pill variant.
 *
 * Variant names align with the V2 design system catalogued in
 * docs/V2-EXEC-DESIGN-SYSTEM.md §2 and the soft/solid token families
 * in assets/css/desktop/_foundation.css §5. Renderers append the
 * returned variant as a second class on the pill so the legacy raw
 * class stays available for backward compatibility per the markup-
 * ownership rule (A3 of DESKTOP-V2-TOTAL-COMPLETION-PACK §A).
 *
 * @param string $status Raw session status (one of mankai_get_session_status_options() keys).
 * @return string Variant: success | warning | danger | info | neutral | accent.
 */
function mankai_session_status_to_v2_variant( $status ) {
	$map = array(
		'payment_pending'  => 'warning',
		'booked'           => 'info',
		'confirmed'        => 'info',
		'shoot_completed'  => 'success',
		'completed'        => 'success',
		'editing'          => 'info',
		'culling'          => 'info',
		'awaiting_gallery' => 'warning',
		'delivered'        => 'success',
		'cancelled'        => 'danger',
		'canceled'         => 'danger',
		'no_show'          => 'warning',
	);
	$key = function_exists( 'mankai_portal_session_status_display_slug' )
		? mankai_portal_session_status_display_slug( $status )
		: sanitize_key( (string) $status );
	return isset( $map[ $key ] ) ? $map[ $key ] : 'neutral';
}


// The session Documents page and side panel: documents-panel.php (required above).

// Removed (audit A6-48): cp_portal_render_session_workflow_panel() - no references; the reminder button is handled by assets/js/session-booking-reminders.js.

/**
 * Sends a questionnaire reminder for one session.
 *
 * @return void
 */
function mankai_portal_ajax_send_questionnaire_reminder() {
	$session_id = absint( $_POST['session_id'] ?? 0 );
	if ( ! $session_id ) {
		wp_send_json_error( array( 'message' => __( 'Missing session.', 'mankai-crm' ) ) );
	}
	if ( ! check_ajax_referer( 'mankai_send_q_reminder_' . $session_id, '_wpnonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'mankai-crm' ) ) );
	}
	if ( ! function_exists( 'mankai_portal_user_can_staff_access_entity' ) || ! mankai_portal_user_can_staff_access_entity( get_current_user_id(), $session_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ), 403 );
	}

	$form_ref = get_post_meta( $session_id, '_mankai_questionnaire_form_id', true );
	if ( ! $form_ref ) {
		wp_send_json_error( array( 'message' => __( 'No questionnaire assigned.', 'mankai-crm' ) ) );
	}

	if ( function_exists( 'mankai_portal_obligation_is_done' ) && mankai_portal_obligation_is_done( 'questionnaire', $session_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Questionnaire is already complete.', 'mankai-crm' ) ) );
	}

	if ( ! function_exists( 'mankai_portal_obligation_remind' ) ) {
		wp_send_json_error( array( 'message' => __( 'Reminder system unavailable.', 'mankai-crm' ) ) );
	}

	$result = mankai_portal_obligation_remind(
		'questionnaire',
		$session_id,
		array(
			'force' => true,
		)
	);

	if ( empty( $result['ok'] ) ) {
		wp_send_json_error(
			array(
				'message'  => (string) ( $result['message'] ?? __( 'Could not send reminder.', 'mankai-crm' ) ),
				'cooldown' => ! empty( $result['cooldown'] ),
			),
			400
		);
	}

	$ts       = function_exists( 'mankai_portal_obligation_last_sent' )
		? (int) mankai_portal_obligation_last_sent( 'questionnaire', $session_id, (string) ( $result['fingerprint'] ?? '' ) )
		: 0;
	$date_str = $ts ? mankai_portal_client_date( 'long', $ts ) . ' ' . mankai_portal_client_date( 'time', $ts ) : '';

	wp_send_json_success(
		array(
			'message'   => __( 'Reminder sent.', 'mankai-crm' ),
			'subtext'   => $date_str
				? sprintf(
					/* translators: %s: localized date/time of last reminder. */
					__( 'Reminder sent - %s', 'mankai-crm' ),
					$date_str
				)
				: '',
			'timestamp' => $ts,
			'event'     => (string) ( $result['event'] ?? 'questionnaire_reminder' ),
		)
	);
}
