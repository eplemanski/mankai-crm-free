<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/list-filters.php';
require_once __DIR__ . '/workflows-list-parts.php';
require_once __DIR__ . '/system-view.php';
require_once __DIR__ . '/custom-view.php';

/**
 * The Workflows route's PHP page: one workflow opened from the list, or a new one (the builder's addresses). The list
 * is a retired page (the browser draws it), so any other address ends in the retired card.
 *
 * Legacy history query args redirect to the list with the history popup.
 *
 * @return void
 */
function mankai_portal_admin_workflows_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mankai-crm' ) );
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only: which workflow or list to show.
	// Former run-history page / definition drill-down → list + open modal.
	$legacy_hist_id = '';
	if ( isset( $_GET['cp_wf_activity'] ) ) {
		$legacy_hist_id = sanitize_key( wp_unslash( (string) $_GET['cp_wf_activity'] ) );
	} elseif ( isset( $_GET['wf_id'] ) && ! isset( $_GET['cp_wf_edit'] ) && ! isset( $_GET['cp_wf_new'] ) ) {
		$legacy_hist_id = sanitize_key( wp_unslash( (string) $_GET['wf_id'] ) );
	}
	if ( '' !== $legacy_hist_id ) {
		wp_safe_redirect( mankai_admin_portal_url( 'workflows', array( 'cp_wf_hist' => $legacy_hist_id ) ) );
		exit;
	}

	$edit_id = isset( $_GET['cp_wf_edit'] ) ? sanitize_key( wp_unslash( $_GET['cp_wf_edit'] ) ) : '';
	$is_new  = isset( $_GET['cp_wf_new'] );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	if ( $edit_id || $is_new ) {
		mankai_portal_admin_workflows_render_detail( $edit_id );
		return;
	}

	mankai_app_retired_page(); // The list has no PHP page (src/app/retired.php).
}

/**
 * MkPortal: queue workflow builder shell bar (back | title | actions), reuses save triggers for AJAX.
 *
 * @param string $back_url        List URL.
 * @param string $center_title    Read-only center headline (system / view-only workflows).
 * @param string $actions_html    The right-hand column, already escaped: the view-only hint, or a workflow builder's save controls.
 * @param string $title_fallback  Placeholder context when title empty (unused for shell input; kept for API compat).
 * @param string $wf_title_value  Initial workflow title for the shell title field.
 * @return void
 */
function mankai_portal_workflows_queue_builder_shell_bar( $back_url, $center_title, $actions_html, $title_fallback = '', $wf_title_value = '' ) {
	$center_title = is_string( $center_title ) ? $center_title : '';
	if ( '' === $center_title ) {
		$center_title = __( 'Workflow', 'mankai-crm' );
	}
	$title_fallback = is_string( $title_fallback ) && '' !== $title_fallback ? $title_fallback : __( 'New workflow', 'mankai-crm' );
	$wf_title_value = is_string( $wf_title_value ) ? $wf_title_value : '';

	ob_start();

	echo '<div class="cp-ap-context-command-bar__flow-spacer" id="cp-ap-context-command-bar-spacer" aria-hidden="true"></div>';
	echo '<div class="cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--has-mobile-action-sheet cp-projects-hub--shell-profile" id="cp-ap-context-command-bar" data-cp-shell-context="workflow-builder">';
	mankai_admin_portal_echo_context_command_bar_motion_root_open();
	echo '<div class="cp-ap-context-command-bar__inner">';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--left">';
	mankai_admin_portal_echo_context_command_bar_back_link(
		array(
			'url'   => $back_url,
			'aria'  => __( 'Back to workflows', 'mankai-crm' ),
			'full'  => __( 'Back to workflows', 'mankai-crm' ),
			'short' => __( 'Back', 'mankai-crm' ),
		)
	);
	echo '</div>';

	$shell_heading = '' !== $wf_title_value ? $wf_title_value : $center_title;
	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading" role="status">';
	echo '<span class="cp-ap-context-command-bar__edit-heading-text" id="cp-wfb-shell-title" data-cp-wfb-shell-fallback="' . esc_attr( $title_fallback ) . '">' . esc_html( $shell_heading ) . '</span>';
	echo '</div>';

	echo wp_kses( $actions_html, mankai_portal_workflows_shell_actions_allowed_html() );

	echo '</div>';
	mankai_admin_portal_echo_context_command_bar_motion_root_close();
	echo '</div>';

	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_work_mode_script' ) ) {
		mankai_admin_portal_echo_context_command_bar_work_mode_script();
	}
	$bar_html = (string) ob_get_clean();
	mankai_admin_portal_set_context_command_bar( $bar_html );
}

/**
 * The markup the bar's right-hand column may hold: the read-only hint, or a builder's Enabled toggle, save
 * status and Save button.
 *
 * @return array<string, array<string, bool>> Tags and their attributes, for wp_kses().
 */
function mankai_portal_workflows_shell_actions_allowed_html() {
	$common = array(
		'class'       => true,
		'id'          => true,
		'aria-hidden' => true,
		'aria-live'   => true,
		'aria-label'  => true,
	);
	return array(
		'div'    => $common,
		'span'   => $common,
		'label'  => $common + array( 'for' => true ),
		'button' => $common + array( 'type' => true ),
		'input'  => $common + array(
			'type'    => true,
			'name'    => true,
			'value'   => true,
			'form'    => true,
			'checked' => true,
		),
	);
}

/**
 * The bar's right-hand column for a workflow shown read-only: a hint saying what it is.
 *
 * @param string $hint The hint; the system workflow's when empty.
 * @return string HTML, escaped.
 */
function mankai_portal_workflows_readonly_shell_actions_html( $hint = '' ) {
	$hint = '' !== (string) $hint ? (string) $hint : __( 'System workflow (view only)', 'mankai-crm' );
	return '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--right cp-wfb-shell-actions cp-wfb-shell-actions--readonly">'
		. '<span class="cp-wfb-shell-readonly-hint"><span class="dashicons dashicons-lock" aria-hidden="true"></span> ' . esc_html( $hint ) . '</span>'
		. '</div>';
}

// ====== LIST VIEW ======

/**
 * The one line that says a feature is part of the separate Pro plugin. The free build says it as is; the Pro
 * plugin answers the filter when its files are installed but do not run.
 *
 * @param string $feature What is asked about: `workflows`.
 * @return string Plain text.
 */
function mankai_portal_separate_pro_notice( $feature ) {
	$text = __( 'Writing and editing workflows is part of the separate Mankai Pro plugin.', 'mankai-crm' );
	/**
	 * Filters the line saying a feature is part of the separate Pro plugin.
	 *
	 * @param string $text    The line.
	 * @param string $feature What it is about.
	 */
	return (string) apply_filters( 'mankai_portal_separate_pro_notice', $text, (string) $feature );
}

// ====== DETAIL VIEW (a workflow opened from the list, or New) ======

/**
 * Opens one workflow, or a new one. A workflow builder, where one is installed, draws it through the
 * `mankai_portal_wf_render_builder` filter. Otherwise a workflow gets a plain read-only summary (system-view.php,
 * custom-view.php), and a new one, which needs the builder, or one that no longer exists gets the list. A workflow
 * the studio's mode does not use goes back to the list.
 *
 * @param string $edit_id Workflow id to open. Empty starts a new workflow.
 * @return void
 */
function mankai_portal_admin_workflows_render_detail( $edit_id = '' ) {
	$workflow = $edit_id ? mankai_portal_wf_get( $edit_id ) : null;
	$back_url = mankai_admin_portal_url( 'workflows' );

	if ( $workflow && empty( $workflow['_system'] ) && function_exists( 'mankai_portal_wf_scope_allows' ) ) {
		$stored_scope = $workflow['scope'] ?? 'both';
		$mode_scope   = function_exists( 'mankai_portal_wf_scope_from_modules' )
			? mankai_portal_wf_scope_from_modules()
			: 'both';
		if ( ! mankai_portal_wf_scope_allows( $stored_scope, $mode_scope ) ) {
			wp_safe_redirect( $back_url );
			exit;
		}
	}

	/**
	 * Lets a workflow builder draw the page.
	 *
	 * @param bool       $drawn    True once a callback has printed the page.
	 * @param array|null $workflow The stored workflow, or null for a new one.
	 * @param string     $edit_id  The workflow id asked for, '' for a new one.
	 */
	if ( apply_filters( 'mankai_portal_wf_render_builder', false, $workflow, (string) $edit_id ) ) {
		return;
	}

	if ( ! $workflow ) {
		// mankai_portal_wf_redirect_unopenable() (list-manage.php) sends these requests to the list before the page starts.
		mankai_app_retired_page();
		return;
	}
	if ( ! empty( $workflow['_system'] ) ) {
		mankai_portal_admin_workflows_render_system_view( $workflow, $back_url );
		return;
	}
	mankai_portal_admin_workflows_render_custom_view( $workflow, $back_url );
}

// ====== AJAX: RUN HISTORY (last 5) ======

/**
 * Sends the last five run-history rows and a CSV URL for one workflow.
 *
 * @return void
 */
function mankai_portal_ajax_wf_run_history() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Not allowed.', 'mankai-crm' ) ), 403 );
	}
	check_ajax_referer( 'mankai_portal_wf_run_history', 'nonce' );

	$workflow_id = isset( $_POST['workflow_id'] ) ? sanitize_key( wp_unslash( (string) $_POST['workflow_id'] ) ) : '';
	if ( '' === $workflow_id ) {
		wp_send_json_error( array( 'message' => __( 'Missing workflow.', 'mankai-crm' ) ), 400 );
	}

	wp_send_json_success( mankai_portal_wf_run_history_data( $workflow_id ) );
}

/**
 * The run history dialog's data for one workflow: its title, the last five runs as the dialog prints them (every
 * time and outcome formatted here), how many runs there are and the full CSV's address.
 *
 * @param string $workflow_id The workflow's id.
 * @return array{title:string,rows:array<int,array<string,mixed>>,total:int,csv_url:string}
 */
function mankai_portal_wf_run_history_data( $workflow_id ) {
	$wf    = function_exists( 'mankai_portal_wf_get' ) ? mankai_portal_wf_get( $workflow_id ) : null;
	$title = $wf ? (string) ( $wf['title'] ?? $workflow_id ) : $workflow_id;

	$all_rows = function_exists( 'mankai_portal_wf_get_activity_rows' ) ? mankai_portal_wf_get_activity_rows( $workflow_id ) : array();
	$total    = count( $all_rows );
	$recent   = array_slice( $all_rows, 0, 5 );
	$ui_rows  = array();
	foreach ( $recent as $r ) {
		$ui_rows[] = function_exists( 'mankai_portal_wf_format_activity_row_for_ui' )
			? mankai_portal_wf_format_activity_row_for_ui( $r )
			: $r;
	}

	$csv_url = add_query_arg(
		array(
			'action'   => 'mankai_portal_wf_run_history_csv',
			'wf_id'    => $workflow_id,
			'_wpnonce' => wp_create_nonce( 'mankai_portal_wf_run_history_csv_' . $workflow_id ),
		),
		admin_url( 'admin-post.php' )
	);

	return array(
		'title'   => $title,
		'rows'    => $ui_rows,
		'total'   => $total,
		'csv_url' => $csv_url,
	);
}

// ====== CSV: FULL RUN HISTORY ======

/**
 * Streams the full run history of one workflow as a CSV download.
 *
 * @return void
 */
function mankai_portal_admin_wf_run_history_csv_handler() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'mankai-crm' ), esc_html__( 'Error', 'mankai-crm' ), array( 'response' => 403 ) );
	}

	$workflow_id = isset( $_GET['wf_id'] ) ? sanitize_key( wp_unslash( (string) $_GET['wf_id'] ) ) : '';
	check_admin_referer( 'mankai_portal_wf_run_history_csv_' . $workflow_id );

	if ( '' === $workflow_id ) {
		wp_die( esc_html__( 'Missing workflow.', 'mankai-crm' ), esc_html__( 'Error', 'mankai-crm' ), array( 'response' => 400 ) );
	}

	$throttle_key = 'mankai_wf_hist_csv_' . get_current_user_id();
	if ( get_transient( $throttle_key ) ) {
		wp_die( esc_html__( 'Please wait a few seconds before exporting again.', 'mankai-crm' ), esc_html__( 'Too many requests', 'mankai-crm' ), array( 'response' => 429 ) );
	}
	set_transient( $throttle_key, 1, 15 );

	$wf    = function_exists( 'mankai_portal_wf_get' ) ? mankai_portal_wf_get( $workflow_id ) : null;
	$title = $wf ? (string) ( $wf['title'] ?? $workflow_id ) : $workflow_id;
	$rows  = function_exists( 'mankai_portal_wf_get_activity_rows' ) ? mankai_portal_wf_get_activity_rows( $workflow_id ) : array();

	$slug = sanitize_title( $title );
	if ( '' === $slug ) {
		$slug = $workflow_id;
	}

	// The sender makes every cell safe for a spreadsheet: a lead's title is whatever its visitor typed.
	mankai_portal_report_csv_send( mankai_portal_wf_run_history_csv_rows( $rows ), 'workflow-runs-' . $slug . '-' . gmdate( 'Y-m-d' ) );
}

/**
 * The run history as CSV rows, heading first.
 *
 * @param array<int,array<string,mixed>> $rows Activity rows of one workflow.
 * @return array<int,array<int,string>>
 */
function mankai_portal_wf_run_history_csv_rows( array $rows ) {
	$table = array(
		array(
			__( 'When', 'mankai-crm' ),
			__( 'Applied to', 'mankai-crm' ),
			__( 'Record ID', 'mankai-crm' ),
			__( 'Record type', 'mankai-crm' ),
			__( 'Outcome', 'mankai-crm' ),
			__( 'Details', 'mankai-crm' ),
		),
	);
	foreach ( $rows as $r ) {
		$ui      = function_exists( 'mankai_portal_wf_format_activity_row_for_ui' )
			? mankai_portal_wf_format_activity_row_for_ui( $r )
			: $r;
		$table[] = array(
			(string) ( $ui['when'] ?? '' ),
			(string) ( $ui['record_title'] ?? '' ),
			(string) ( $ui['post_id'] ?? '' ),
			(string) ( $ui['post_type'] ?? '' ),
			(string) ( $ui['outcome'] ?? '' ),
			(string) ( $ui['results_line'] ?? '' ),
		);
	}
	return $table;
}

// ====== AJAX: EXECUTE WORKFLOW ON AN EXISTING ENTITY ======

/**
 * Runs a workflow on the session posted with the request.
 *
 * @return void
 */
function mankai_portal_ajax_apply_workflow() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( __( 'Not allowed.', 'mankai-crm' ) );
	}
	check_ajax_referer( 'mankai_portal_apply_workflow', 'nonce' );

	// Both posters (the session view and the workspace panel) send session_id.
	$entity_id   = isset( $_POST['session_id'] ) ? absint( wp_unslash( $_POST['session_id'] ) ) : 0;
	$workflow_id = isset( $_POST['workflow_id'] ) ? sanitize_key( wp_unslash( $_POST['workflow_id'] ) ) : '';

	$result = mankai_portal_apply_workflow_to_session( $entity_id, $workflow_id );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( $result->get_error_message() );
	}
	wp_send_json_success( $result );
}

/**
 * Runs a custom workflow on a session, by hand. The admin-ajax handler and the browser-drawn sessions screen
 * (src/app/resources/sessions.php) both call it.
 *
 * @param int    $entity_id   Session ID.
 * @param string $workflow_id Workflow key.
 * @return array<string,mixed>|WP_Error mankai_portal_wf_execute()'s result, or why it did not run.
 */
function mankai_portal_apply_workflow_to_session( $entity_id, $workflow_id ) {
	$entity_id   = absint( $entity_id );
	$workflow_id = sanitize_key( (string) $workflow_id );
	if ( ! $entity_id || ! $workflow_id || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $entity_id ) ) {
		return new WP_Error( 'invalid', __( 'Missing entity or workflow.', 'mankai-crm' ) );
	}

	$result = mankai_portal_wf_execute( $workflow_id, $entity_id );
	if ( empty( $result['ok'] ) ) {
		return new WP_Error( 'failed', __( 'Workflow execution failed.', 'mankai-crm' ) );
	}
	return $result;
}
