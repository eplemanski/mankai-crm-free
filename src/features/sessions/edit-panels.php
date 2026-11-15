<?php
/**
 * Session workspace slide-in editors: basics, reschedule, value, addons.
 *
 * Replaces the full-page Edit session screen as the primary way to change those
 * fields. Field names match {@see mankai_portal_persist_session_edit_from_post()}.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * Edit-module slugs (not notes — that panel already exists).
 *
 * @return string[]
 */
function mankai_portal_session_edit_panel_slugs() {
	return array( 'basics', 'reschedule', 'value', 'addons', 'package' );
}

/**
 * Labels and dashicons for the session edit modules.
 *
 * @return array<string, array{label:string,icon:string}>
 */
function mankai_portal_session_edit_panel_catalog() {
	return array(
		'basics'     => array(
			'label' => __( 'Session basics', 'mankai-crm' ),
			'icon'  => 'id-alt',
		),
		'reschedule' => array(
			'label' => __( 'Reschedule session', 'mankai-crm' ),
			'icon'  => 'calendar-alt',
		),
		'value'      => array(
			'label' => __( 'Edit value', 'mankai-crm' ),
			'icon'  => 'money-alt',
		),
		'addons'     => array(
			'label' => __( 'Add-ons', 'mankai-crm' ),
			'icon'  => 'products',
		),
		// details-edit-panel.php: this session's own copy of its type's details.
		'package'    => array(
			'label' => __( 'Edit session details', 'mankai-crm' ),
			'icon'  => 'camera',
		),
	);
}

/**
 * Session view URL, optionally opening a slide-in panel.
 *
 * @param int    $session_id Session post ID.
 * @param string $panel      Optional panel key.
 * @return string
 */
function mankai_portal_admin_session_view_panel_url( $session_id, $panel = '' ) {
	$session_id = absint( $session_id );
	$panel      = sanitize_key( (string) $panel );
	$ctx        = function_exists( 'mankai_portal_sessions_list_context_query' ) ? mankai_portal_sessions_list_context_query() : array();
	if ( ! is_array( $ctx ) ) {
		$ctx = array();
	}
	$args = array_merge( $ctx, array( 'cp_session_id' => $session_id ) );
	if ( in_array( $panel, mankai_portal_session_edit_panel_slugs(), true ) ) {
		$args['cp_open_panel'] = $panel;
	}
	foreach ( array( 'cp_session_saved', 'cp_payment_added', 'cp_notice', 'cp_native_notice' ) as $keep ) {
		if ( empty( $_GET[ $keep ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			continue;
		}
		$args[ $keep ] = sanitize_text_field( wp_unslash( (string) $_GET[ $keep ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
	return (string) mankai_admin_portal_url( 'sessions', $args );
}

/**
 * Send ?cp_edit_session= to the session view and open a panel.
 *
 * Prefer {@see mankai_portal_admin_session_redirect_edit_to_panels_early()} so this
 * never runs after admin HTML has started (headers already sent). If headers
 * are already out, remap the query and return so the workspace can render.
 *
 * @param int $session_id Session post ID.
 * @return void
 */
function mankai_portal_admin_session_redirect_edit_to_panels( $session_id ) {
	$session_id = absint( $session_id );
	if ( $session_id < 1 ) {
		return;
	}
	$panel = isset( $_GET['cp_open_panel'] ) ? sanitize_key( (string) wp_unslash( $_GET['cp_open_panel'] ) ) : 'basics'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! in_array( $panel, mankai_portal_session_edit_panel_slugs(), true ) ) {
		$panel = 'basics';
	}
	$dest = mankai_portal_admin_session_view_panel_url( $session_id, $panel );
	if ( '' === $dest ) {
		return;
	}
	if ( function_exists( 'headers_sent' ) && headers_sent() ) {
		$_GET['cp_session_id']     = $session_id; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$_REQUEST['cp_session_id'] = $session_id;
		$_GET['cp_open_panel']     = $panel; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$_REQUEST['cp_open_panel'] = $panel;
		unset( $_GET['cp_edit_session'], $_REQUEST['cp_edit_session'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	if ( ! function_exists( 'wp_safe_redirect' ) ) {
		return;
	}
	wp_safe_redirect( $dest );
	exit;
}

/**
 * Move ?cp_edit_session= to the view + panel before admin HTML starts.
 *
 * The page=mankai screen prints styles in the header; a 302 from the route callback
 * becomes "Cannot modify header information".
 *
 * @return void
 */
function mankai_portal_admin_session_redirect_edit_to_panels_early() {
	if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
		return;
	}
	if ( ! function_exists( 'is_admin' ) || ! is_admin() ) {
		return;
	}
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
	if ( 'GET' !== $method && 'HEAD' !== $method ) {
		return;
	}
	if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$edit_session_id = isset( $_GET['cp_edit_session'] ) ? absint( $_GET['cp_edit_session'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( $edit_session_id < 1 ) {
		return;
	}
	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $edit_session_id ) ) {
		return;
	}
	$page = isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! in_array( $page, array( 'mankai', 'cp-ledger-portal', 'cp-ledger-portal-sessions' ), true ) ) {
		return;
	}
	if ( 'mankai' === $page ) {
		$route = isset( $_GET['route'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['route'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$route = strtolower( trim( $route, '/' ) );
		if ( '' !== $route && 'sessions' !== $route && 0 !== strpos( $route, 'sessions/' ) ) {
			return;
		}
	}
	mankai_portal_admin_session_redirect_edit_to_panels( $edit_session_id );
}

/**
 * Catalog rows for one or more edit-module slugs.
 *
 * @param string[]|null $slugs Slugs to keep, or null for all five.
 * @return array<string, array{label:string,icon:string}>
 */
function mankai_portal_session_edit_module_rows( $slugs = null ) {
	$catalog = mankai_portal_session_edit_panel_catalog();
	// The Add-ons panel's form is the add-ons module's: no menu row opens it without one.
	if ( ! function_exists( 'mankai_session_addons_offered' ) || ! mankai_session_addons_offered() ) {
		unset( $catalog['addons'] );
	}
	if ( null === $slugs ) {
		return $catalog;
	}
	$out = array();
	foreach ( (array) $slugs as $slug ) {
		$slug = sanitize_key( (string) $slug );
		if ( isset( $catalog[ $slug ] ) ) {
			$out[ $slug ] = $catalog[ $slug ];
		}
	}
	return $out;
}

/**
 * Native details-menu items for edit modules.
 *
 * @param string[]|null $slugs Slugs to print, or null for all five.
 * @return void
 */
function mankai_portal_session_render_edit_module_menupop_items( $slugs = null ) {
	if ( ! function_exists( 'mankai_workspace_render_sessions_menupop_item' ) ) {
		return;
	}
	foreach ( mankai_portal_session_edit_module_rows( $slugs ) as $slug => $row ) {
		mankai_workspace_render_sessions_menupop_item(
			'button',
			(string) $row['label'],
			(string) $row['icon'],
			array(
				'class'               => 'cp-sv-panel-trigger',
				'data-cp-panel'       => $slug,
				'data-cp-panel-title' => (string) $row['label'],
			)
		);
	}
}

/**
 * Action-sheet tiles for one or more edit modules (no section heading).
 *
 * @param string[]|null $slugs Slugs to print, or null for all five.
 * @return void
 */
function mankai_portal_session_render_edit_module_action_sheet_items( $slugs = null ) {
	foreach ( mankai_portal_session_edit_module_rows( $slugs ) as $slug => $row ) {
		echo '<li class="cp-ap-action-sheet__grid-item"><button type="button" class="cp-ap-action-sheet__row cp-ap-action-sheet__tile cp-ap-action-sheet__row--panel cp-sv-panel-trigger" data-cp-panel="' . esc_attr( $slug ) . '" data-cp-panel-title="' . esc_attr( (string) $row['label'] ) . '">';
		echo '<span class="dashicons dashicons-' . esc_attr( (string) $row['icon'] ) . '" aria-hidden="true"></span><span class="cp-ap-action-sheet__row-text">' . esc_html( (string) $row['label'] ) . '</span></button></li>';
	}
}

// Removed (audit A6-48): cp_portal_session_render_edit_module_action_sheet_section() - no references.

/**
 * AJAX: save one session edit module.
 *
 * @return void
 */
function mankai_portal_ajax_save_session_panel() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ) );
	}
	check_ajax_referer( 'mankai_portal_session_meta_save', 'cp_portal_session_meta_nonce' );

	$post_id = isset( $_POST['post_ID'] ) ? absint( wp_unslash( $_POST['post_ID'] ) ) : 0;
	$panel   = isset( $_POST['cp_portal_session_panel'] ) ? sanitize_key( (string) wp_unslash( $_POST['cp_portal_session_panel'] ) ) : '';
	if ( $post_id < 1 || ! in_array( $panel, mankai_portal_session_edit_panel_slugs(), true ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'mankai-crm' ) ) );
	}
	if ( ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) || MANKAI_PORTAL_SESSION_CPT !== get_post_type( $post_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Session not found.', 'mankai-crm' ) ) );
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mankai-crm' ) ) );
	}
	if ( 'package' === $panel ) {
		$result = function_exists( 'mankai_portal_persist_session_package_from_post' ) ? mankai_portal_persist_session_package_from_post( $post_id ) : new WP_Error( 'cp_unavailable', __( 'Save is unavailable.', 'mankai-crm' ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'message' => __( 'Session details saved.', 'mankai-crm' ) ) );
	}
	if ( 'addons' === $panel ) {
		if ( ! function_exists( 'mankai_portal_persist_session_addons_from_post' ) ) {
			wp_send_json_error( array( 'message' => __( 'Save is unavailable.', 'mankai-crm' ) ) );
		}
		// A longer session that would run into another one is refused with that session in the answer, and nothing is
		// saved: assets/js/session-slot-conflict.js then offers a new time (schedule-guard-addons.php).
		$result = mankai_portal_persist_session_addons_from_post( $post_id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( mankai_portal_session_slot_error_payload( $result ) );
		}
		$notice = ( is_array( $result ) && ! empty( $result['notice'] ) ) ? (string) $result['notice'] : '';
		$msg    = ( is_array( $result ) && ! empty( $result['message'] ) ) ? (string) $result['message'] : ( $notice ? $notice : __( 'Add-ons saved.', 'mankai-crm' ) );
		wp_send_json_success(
			array(
				'message' => $msg,
				'notice'  => $notice,
			)
		);
	}

	if ( ! function_exists( 'mankai_portal_persist_session_edit_from_post' ) ) {
		wp_send_json_error( array( 'message' => __( 'Save is unavailable.', 'mankai-crm' ) ) );
	}

	// A move from a panel opened before the session changed writes nothing, not its length or add-ons either (stale-forms.php).
	$posted = isset( $_POST['cp_portal_session_meta'] ) && is_array( $_POST['cp_portal_session_meta'] ) ? wp_unslash( $_POST['cp_portal_session_meta'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared with the session; the save below sanitizes each field.
	if ( 'reschedule' === $panel && mankai_portal_session_form_is_stale( $post_id, $posted ) ) {
		wp_send_json_error( array( 'message' => mankai_portal_session_stale_drop_message() ) );
	}

	// Refused, with nothing written, when the session's new time, length or type would put it on top of another
	// session. Add-ons that came with a reschedule are saved with the move (schedule-guard-saves.php).
	$result = mankai_portal_session_panel_guarded_save( $post_id, $panel );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( mankai_portal_session_slot_error_payload( $result ) );
	}
	$notice = ( is_array( $result ) && ! empty( $result['notice'] ) ) ? (string) $result['notice'] : '';
	if ( is_array( $result ) && ! empty( $result['stale'] ) ) {
		// The date, time or status was left out (stale-forms.php): an error keeps the panel open and the message up.
		wp_send_json_error( array( 'message' => $notice ) );
	}
	wp_send_json_success(
		array(
			'message' => $notice ? $notice : __( 'Session saved.', 'mankai-crm' ),
			'notice'  => $notice,
		)
	);
}

/**
 * Shared context for session edit panels.
 *
 * @param int $session_id Session post ID.
 * @return array<string, mixed>|null
 */
function mankai_portal_admin_session_panel_edit_context( $session_id ) {
	$session_id = absint( $session_id );
	$post       = get_post( $session_id );
	if ( ! $post || ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT !== get_post_type( $session_id ) ) ) {
		return null;
	}

	$field_map = function_exists( 'mankai_portal_get_session_admin_field_map' ) ? mankai_portal_get_session_admin_field_map() : array();
	$meta      = array();
	foreach ( $field_map as $mk => $mt ) {
		unset( $mt );
		$meta[ $mk ] = get_post_meta( $session_id, mankai_portal_meta_key( $mk ), true );
	}

	$settings         = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$session_types    = is_array( $settings['session_types'] ?? null ) ? $settings['session_types'] : array();
	$session_type_map = array();
	foreach ( $session_types as $st ) {
		$stkey = sanitize_key( (string) ( $st['key'] ?? '' ) );
		if ( $stkey ) {
			$session_type_map[ $stkey ] = $st;
		}
	}

	$current_type_key  = sanitize_key( (string) ( $meta['session_type'] ?? '' ) );
	$current_type_data = function_exists( 'mankai_portal_session_type_row' ) ? mankai_portal_session_type_row( $session_id ) : ( $session_type_map[ $current_type_key ] ?? array() );

	$photo_billing = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );

	return array(
		'session_id'        => $session_id,
		'post'              => $post,
		'meta'              => $meta,
		'client_id'         => absint( $meta['client_user_id'] ?? 0 ),
		'session_type_map'  => $session_type_map,
		'current_type_key'  => $current_type_key,
		'current_type_data' => $current_type_data,
		'photo_billing'     => $photo_billing,
		'ajax_url'          => function_exists( 'admin_url' ) ? admin_url( 'admin-ajax.php' ) : '',
	);
}

/**
 * Open a session edit-panel form shell.
 *
 * @param array  $ctx      Context from {@see mankai_portal_admin_session_panel_edit_context()}.
 * @param string $panel    Panel slug.
 * @param string $form_id  Form element id.
 * @param string $css_base basics|billing — reuse project drawer field chrome.
 * @param string $title    Visible heading (hidden by drawer CSS; used for a11y).
 * @param string $lede     Short description.
 * @return void
 */
function mankai_portal_admin_session_panel_form_open( array $ctx, $panel, $form_id, $css_base, $title, $lede ) {
	$session_id = (int) $ctx['session_id'];
	$ajax_url   = (string) $ctx['ajax_url'];
	$panel      = sanitize_key( (string) $panel );
	$form_id    = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $form_id );
	$css_base   = ( 'billing' === $css_base ) ? 'billing' : 'basics';

	echo '<div class="cp-entity-panel-embed cp-entity-panel-embed--' . esc_attr( $css_base ) . ' cp-entity-panel-embed--session-' . esc_attr( $panel ) . '">';
	echo '<div class="cp-ep-' . esc_attr( $css_base ) . '-panel">';
	echo '<header class="cp-ep-' . esc_attr( $css_base ) . '-panel__header">';
	echo '<h2 class="cp-ep-' . esc_attr( $css_base ) . '-panel__title">' . esc_html( $title ) . '</h2>';
	echo '</header>';
	echo '<form id="' . esc_attr( $form_id ) . '" class="cp-pu-update-shell cp-pu-update-shell--embed cp-pe-job-panel-form" method="post" action="' . esc_url( $ajax_url ) . '">';
	if ( function_exists( 'wp_nonce_field' ) ) {
		wp_nonce_field( 'mankai_portal_session_meta_save', 'cp_portal_session_meta_nonce' );
	}
	echo '<input type="hidden" name="action" value="mankai_portal_save_session_panel" />';
	echo '<input type="hidden" name="cp_portal_session_panel" value="' . esc_attr( $panel ) . '" />';
	echo '<input type="hidden" name="post_ID" value="' . esc_attr( (string) $session_id ) . '" />';
	if ( '' !== $lede ) {
		echo '<p class="cp-ep-panel-lede">' . esc_html( $lede ) . '</p>';
	}
	echo '<div class="cp-pe-job-panel-fields">';
}

/**
 * Close a session edit-panel form shell and print the save script.
 *
 * @param array  $ctx           Panel context.
 * @param string $form_id       Form element id.
 * @param string $submit_label  Optional submit label. Default Save.
 * @param string $footer_before Optional HTML printed above the submit button.
 * @return void
 */
function mankai_portal_admin_session_panel_form_close( array $ctx, $form_id, $submit_label = '', $footer_before = '' ) {
	echo '</div>';
	echo '<div class="cp-pu-form-actions cp-ep-panel-footer">';
	if ( '' !== $footer_before ) {
		echo $footer_before; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- caller-built markup.
	}
	$label = '' !== $submit_label ? $submit_label : __( 'Save', 'mankai-crm' );
	echo '<button type="submit" class="crm-btn crm-btn--success">' . esc_html( $label ) . '</button>';
	echo '</div>';
	echo '</form></div></div>';
	mankai_portal_admin_print_session_panel_save_script( $form_id, (string) $ctx['ajax_url'] );
}

/**
 * AJAX submit for a session edit-panel form. Reloads the session view on success. The script prints inline,
 * so it is listening the moment the workspace injects the panel (a save pressed before an external file
 * loaded would post the form natively).
 *
 * @param string $form_id  Form element id.
 * @param string $ajax_url admin-ajax.php URL.
 * @return void
 */
function mankai_portal_admin_print_session_panel_save_script( $form_id, $ajax_url ) {
	$form_id  = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $form_id );
	$ajax_url = (string) $ajax_url;
	if ( '' === $form_id || '' === $ajax_url ) {
		return;
	}
	mankai_portal_print_script_file_inline(
		'cp-session-panel-save',
		'assets/js/session-panel-save.js',
		array(
			'cpSessionPanelSave' => array(
				'formId'       => $form_id,
				'ajaxUrl'      => $ajax_url,
				'saved'        => __( 'Saved', 'mankai-crm' ),
				'sessionSaved' => __( 'Session saved.', 'mankai-crm' ),
				'saveFailed'   => __( 'Save failed.', 'mankai-crm' ),
				'error'        => __( 'Error', 'mankai-crm' ),
				'networkError' => __( 'Network error.', 'mankai-crm' ),
			),
		)
	);
}

/**
 * Slide-in: name, client, then type and location side by side.
 *
 * @param int $session_id Session post ID.
 * @return void
 */
function mankai_portal_admin_session_render_basics_panel( $session_id ) {
	$ctx = mankai_portal_admin_session_panel_edit_context( $session_id );
	if ( ! $ctx ) {
		echo '<p class="description">' . esc_html__( 'Session not found.', 'mankai-crm' ) . '</p>';
		return;
	}

	$post             = $ctx['post'];
	$meta             = $ctx['meta'];
	$client_id        = (int) $ctx['client_id'];
	$session_type_map = $ctx['session_type_map'];
	$current_type_key = (string) $ctx['current_type_key'];

	mankai_portal_admin_session_panel_form_open(
		$ctx,
		'basics',
		'cp-se-panel-basics-form',
		'basics',
		__( 'Session basics', 'mankai-crm' ),
		''
	);

	// No status here: it changes from the pill in Booking details.
	echo '<div class="cp-ep-field">';
	echo '<label class="cp-ep-field__label" for="cp-se-edit-title">' . esc_html__( 'Name', 'mankai-crm' ) . '</label>';
	echo '<input type="text" id="cp-se-edit-title" class="cp-ep-input" name="post_title" value="' . esc_attr( (string) $post->post_title ) . '" placeholder="' . esc_attr__( 'Smith wedding', 'mankai-crm' ) . '" autocomplete="off" />';
	echo '</div>';

	// The invoice and quote editors' client picker; Clear inside the field leaves the session without one.
	echo '<div class="cp-ep-field">';
	echo '<label class="cp-ep-field__label" for="cp-se-basics-client-search">' . esc_html__( 'Client', 'mankai-crm' ) . '</label>';
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_admin_portal_person_picker_html() returns escaped markup.
	echo mankai_admin_portal_person_picker_html(
		mankai_admin_portal_person_picker_clients( $client_id ),
		array(
			'name'        => 'cp_portal_session_meta[client_user_id]',
			'id'          => 'cp-se-basics-client',
			'value'       => $client_id ? (string) $client_id : '',
			'input_class' => 'cp-ep-input',
			'placeholder' => __( 'Search your clients', 'mankai-crm' ),
			'list_label'  => __( 'Clients', 'mankai-crm' ),
			'empty'       => __( 'No client matches that.', 'mankai-crm' ),
		)
	);
	echo '</div>';

	echo '<div class="cp-se-basics-row">';
	echo '<div class="cp-ep-field">';
	echo '<label class="cp-ep-field__label" for="cp-se-type">' . esc_html__( 'Type', 'mankai-crm' ) . '</label>';
	echo '<select id="cp-se-type" class="cp-ep-input" name="cp_portal_session_meta[session_type]" data-cp-se-type-saved="' . esc_attr( $current_type_key ) . '">';
	echo '<option value="">' . esc_html__( 'Select', 'mankai-crm' ) . '</option>';
	foreach ( $session_type_map as $stkey => $stdata ) {
		// Archived types leave the picker, but the one this session already uses
		// stays listed so re-saving cannot clear it. The map itself is left whole
		// because the panel resolves $current_type_data from it.
		if ( is_array( $stdata ) && ! empty( $stdata['archived'] ) && $stkey !== $current_type_key ) {
			continue;
		}
		$stlabel = sanitize_text_field( (string) ( $stdata['label'] ?? ( function_exists( 'mankai_get_session_type_label' ) ? mankai_get_session_type_label( $stkey ) : $stkey ) ) );
		echo '<option value="' . esc_attr( $stkey ) . '"' . selected( $current_type_key, $stkey, false ) . '>' . esc_html( $stlabel ) . '</option>';
	}
	echo '</select></div>';

	echo '<div class="cp-ep-field">';
	echo '<label class="cp-ep-field__label" for="cp-se-location">' . esc_html__( 'Location', 'mankai-crm' ) . '</label>';
	echo '<input id="cp-se-location" class="cp-ep-input" type="text" name="cp_portal_session_meta[session_location]" value="' . esc_attr( (string) ( $meta['session_location'] ?? '' ) ) . '" placeholder="' . esc_attr__( 'Studio or address', 'mankai-crm' ) . '" />';
	echo '</div>';
	// Another type re-copies its details over this session's own (package-lock.php); assets/js/session-basics-panel.js shows this then.
	echo '<p class="cp-se-basics-row__note" role="status" hidden>' . esc_html__( 'Saving brings in this type’s package, photos and notes.', 'mankai-crm' ) . '</p>';
	echo '</div>';

	mankai_portal_admin_session_panel_form_close( $ctx, 'cp-se-panel-basics-form' );
}

// The Reschedule panel; the Edit value panel's Tax group and plan preset; the panels' scripts (sessions route).
require_once __DIR__ . '/reschedule-panel.php';
require_once __DIR__ . '/value-panel.php';
require_once __DIR__ . '/panel-scripts.php';

/**
 * Slide-in: Billing (type and phases), Price (retainer and total), Tax (the
 * locked rate) and Summary. assets/js/session-value-panel.js keeps the
 * Summary in step with the fields.
 *
 * @param int $session_id Session post ID.
 * @return void
 */
function mankai_portal_admin_session_render_value_panel( $session_id ) {
	$ctx = mankai_portal_admin_session_panel_edit_context( $session_id );
	if ( ! $ctx ) {
		echo '<p class="description">' . esc_html__( 'Session not found.', 'mankai-crm' ) . '</p>';
		return;
	}

	$session_id    = (int) $ctx['session_id'];
	$meta          = $ctx['meta'];
	$photo_billing = (bool) $ctx['photo_billing'];
	$type_key      = (string) $ctx['current_type_key'];
	$default_cur   = function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : 'USD';
	$global_cur    = function_exists( 'mankai_portal_sessions_admin_effective_currency' ) ? mankai_portal_sessions_admin_effective_currency( $default_cur ) : 'USD';
	$from_meta_cur = strtoupper( sanitize_text_field( (string) ( $meta['currency'] ?? '' ) ) );
	$currency      = function_exists( 'mankai_portal_sessions_admin_effective_currency' )
		? mankai_portal_sessions_admin_effective_currency( '' !== $from_meta_cur ? $from_meta_cur : $default_cur )
		: $global_cur;

	$se_pm_saved   = sanitize_key( (string) ( $meta['payment_mode'] ?? '' ) );
	$se_pm_visible = ( 'deposit_and_plan' === $se_pm_saved ) ? 'deposit_and_plan' : 'pay_in_full';

	mankai_portal_admin_session_panel_form_open(
		$ctx,
		'value',
		'cp-se-panel-value-form',
		'billing',
		__( 'Edit value', 'mankai-crm' ),
		''
	);

	// No control in this panel: posted back as they are.
	echo '<input type="hidden" name="cp_portal_session_meta[currency]" value="' . esc_attr( $currency ) . '" />';
	if ( ! $photo_billing ) {
		echo '<input type="hidden" id="cp-se-payment-plan" name="cp_portal_session_meta[payment_plan_preset]" value="' . esc_attr( mankai_portal_admin_session_value_plan_preset( $meta ) ) . '" />';
	}
	echo '<input type="hidden" id="cp-se-mode" name="cp_portal_session_meta[payment_mode]" value="' . esc_attr( $se_pm_visible ) . '" />';
	echo '<input type="hidden" id="cp-se-plan-months" name="cp_portal_session_meta[plan_months]" value="' . esc_attr( (string) (int) ( $meta['plan_months'] ?? 0 ) ) . '" />';
	echo '<input type="hidden" id="cp-se-deposit-pct" name="cp_portal_session_meta[deposit_percent]" value="' . esc_attr( (string) ( $meta['deposit_percent'] ?? '0' ) ) . '" />';
	echo '<input type="hidden" id="cp-se-finance-pct" name="cp_portal_session_meta[finance_charge_percent]" value="' . esc_attr( (string) ( $meta['finance_charge_percent'] ?? '0' ) ) . '" />';

	$se_phase_locked = function_exists( 'mankai_portal_session_milestone_billing_is_locked' ) && mankai_portal_session_milestone_billing_is_locked( $session_id );
	$se_is_phases    = $se_phase_locked;
	if ( ! $se_is_phases && function_exists( 'mankai_portal_project_get_billing_mode' ) ) {
		$se_is_phases = ( 'milestones' === mankai_portal_project_get_billing_mode( $session_id ) );
	}

	$se_retainer_val = (string) ( $meta['retainer_amount'] ?? '' );
	$se_total_val    = (string) ( $meta['total_amount'] ?? '' );
	if ( $se_is_phases && function_exists( 'mankai_portal_session_phase_derived_amounts' ) && function_exists( 'mankai_portal_get_project_milestones' ) ) {
		$se_derived      = mankai_portal_session_phase_derived_amounts( (array) mankai_portal_get_project_milestones( $session_id ) );
		$se_retainer_val = function_exists( 'mankai_portal_sanitize_decimal' )
			? mankai_portal_sanitize_decimal( (string) $se_derived['retainer'] )
			: number_format( (float) $se_derived['retainer'], 2, '.', '' );
		$se_total_val    = function_exists( 'mankai_portal_sanitize_decimal' )
			? mankai_portal_sanitize_decimal( (string) $se_derived['total'] )
			: number_format( (float) $se_derived['total'], 2, '.', '' );
	}

	// The panel's groups use the Edit session details panel's section look.
	echo '<div class="cp-se-value-module cp-sv-details cp-sv-details-edit">';
	echo '<section class="cp-sv-details__group">';
	echo '<h3 class="cp-sv-details__label">' . esc_html__( 'Billing', 'mankai-crm' ) . '</h3>';
	if ( function_exists( 'mankai_portal_session_render_edit_phase_billing_fields' ) ) {
		mankai_portal_session_render_edit_phase_billing_fields( $session_id, $se_phase_locked );
	}
	echo '</section>';

	// Hidden under phase billing: the phases set both amounts (next-action.php).
	echo '<section class="cp-sv-details__group cp-se-value-amounts"' . ( $se_is_phases ? ' hidden' : '' ) . '>';
	echo '<h3 class="cp-sv-details__label">' . esc_html__( 'Price', 'mankai-crm' ) . '</h3>';
	echo '<div class="cp-sv-details-edit__row">';
	echo '<div class="cp-ep-field">';
	echo '<label class="cp-ep-field__label" for="cp-se-retainer">' . esc_html__( 'Retainer', 'mankai-crm' ) . '</label>';
	mankai_portal_admin_session_render_money_input( 'cp-se-retainer', 'cp_portal_session_meta[retainer_amount]', $se_retainer_val, $currency );
	echo '</div>';
	echo '<div class="cp-ep-field">';
	echo '<label class="cp-ep-field__label" for="cp-se-total">' . esc_html__( 'Total', 'mankai-crm' ) . '</label>';
	mankai_portal_admin_session_render_money_input( 'cp-se-total', 'cp_portal_session_meta[total_amount]', $se_total_val, $currency );
	echo '</div>';
	echo '</div></section>';

	mankai_portal_admin_session_render_value_tax( $session_id, $type_key );
	mankai_portal_admin_session_render_value_summary(
		$session_id,
		function_exists( 'mankai_portal_calc_remaining' ) ? (float) mankai_portal_calc_remaining( $session_id ) : 0.0,
		defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01,
		$currency
	);
	echo '</div>';

	mankai_portal_admin_session_panel_form_close( $ctx, 'cp-se-panel-value-form' );
}

/**
 * Slide-in: session-type catalog add-ons (no custom rows).
 *
 * @param int $session_id Session post ID.
 * @return void
 */
function mankai_portal_admin_session_render_addons_panel( $session_id ) {
	$ctx = mankai_portal_admin_session_panel_edit_context( $session_id );
	if ( ! $ctx ) {
		echo '<p class="description">' . esc_html__( 'Session not found.', 'mankai-crm' ) . '</p>';
		return;
	}

	// Without the add-ons module (no menu row opens this then, but an old link can): the add-ons booked on this
	// session, as the session page lists them, and no form.
	if ( function_exists( 'mankai_session_addons_offered' ) && ! mankai_session_addons_offered() ) {
		echo '<div class="cp-entity-panel-embed cp-entity-panel-embed--basics cp-entity-panel-embed--session-addons">';
		echo '<div class="cp-ep-basics-panel">';
		echo '<header class="cp-ep-basics-panel__header">';
		echo '<h2 class="cp-ep-basics-panel__title">' . esc_html__( 'Add-ons', 'mankai-crm' ) . '</h2>';
		echo '</header>';
		echo '<div class="cp-ep-panel-body">';
		ob_start();
		mankai_portal_session_render_booking_addons_block( (int) $session_id, $ctx['current_type_data'] );
		$booked = (string) ob_get_clean();
		echo '' !== $booked ? $booked : '<p class="description">' . esc_html__( 'No add-ons on this booking.', 'mankai-crm' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup printed by mankai_portal_session_render_booking_addons_block(), which escapes every value.
		echo '</div></div></div>';
		return;
	}

	// The form: the catalog's add-ons to tick, and Save (the Pro module's, src/pro/session-addons/panel.php).
	do_action( 'mankai_portal_session_addons_panel', $ctx );
}
