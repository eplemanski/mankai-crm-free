<?php
/**
 * Mankai CRM - Form Builder Admin UI
 *
 * Full drag-and-drop form builder rendered via PHP + vanilla JS.
 * No React, no Vue, no jQuery UI. Pure JS with HTML5 Drag & Drop API.
 *
 * This file provides:
 *  1. mankai_portal_admin_forms_page() - the Forms route's PHP page: the builder with ?cp_edit_form= (the hub is drawn by the browser)
 *  2. The AJAX handler for saving forms
 *
 * The builder's data comes from form-builder-config.php and its script is assets/js/forms-builder.js.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/form-builder-config.php';
require_once __DIR__ . '/form-builder-save.php';
require_once __DIR__ . '/form-builder-assets.php';
require_once __DIR__ . '/forms-hub.php';

// ─────────────────────────────────────────────────────────────
// AJAX: Save form data
// ─────────────────────────────────────────────────────────────

/**
 * AJAX mankai_fb_save_form: saves the builder's form, an intake or contact form by post ID or a session
 * type's questionnaire by key. Refuses unknown field types before anything is written.
 *
 * @return void
 */
function mankai_fb_ajax_save_form() {
	check_ajax_referer( 'mankai_fb_nonce', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'mankai-crm' ) ) );
		return;
	}

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- form definition JSON: decoded and sanitized field by field by mankai_fb_sanitize_form_data() (forms/domain.php) on the same statement.
	$form = isset( $_POST['form_data'] ) && is_string( $_POST['form_data'] ) ? mankai_fb_sanitize_form_data( json_decode( wp_unslash( $_POST['form_data'] ), true ) ) : null;
	if ( ! is_array( $form ) || empty( $form['form_id'] ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid form data.', 'mankai-crm' ) ) );
		return;
	}

	$result = mankai_fb_save_builder_form(
		$form,
		absint( wp_unslash( $_POST['form_post_id'] ?? 0 ) ),
		sanitize_key( wp_unslash( $_POST['session_type_key'] ?? '' ) )
	);
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		return;
	}

	wp_send_json_success( $result );
}


// ─────────────────────────────────────────────────────────────
// OLD LINKS: ?page=mankai-crm-menu-intake-forms
// ─────────────────────────────────────────────────────────────

/**
 * Handles old intake-forms page links before headers are sent: ?cp_new_form opens the Forms hub, a
 * nonced ?cp_delete_form deletes that intake form (never the contact form), then redirects.
 *
 * @return void
 */
function mankai_portal_admin_intake_forms_early_actions() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
	if ( 'mankai-crm-menu-intake-forms' !== $page ) {
		return;
	}

	// A link never creates a form (that would need no nonce): the builder creates it on save.
	if ( isset( $_GET['cp_new_form'] ) ) {
		wp_safe_redirect( ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE ) ? mankai_admin_portal_url( 'forms' ) : admin_url( 'admin.php?page=mankai-crm-menu-forms' ) );
		exit;
	}

	if ( isset( $_GET['cp_delete_form'] ) && isset( $_GET['_wpnonce'] ) ) {
		$del_id = absint( $_GET['cp_delete_form'] );
		$notice = array( 'cp_form_deleted' => '1' );
		if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'mankai_fb_delete_' . $del_id ) ) {
			$is_contact_form = function_exists( 'mankai_fb_is_contact_form' ) && mankai_fb_is_contact_form( $del_id );
			if ( $is_contact_form ) {
				wp_safe_redirect( ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE ) ? mankai_admin_portal_url( 'forms', array( 'cp_notice' => 'system_form' ) ) : admin_url( 'admin.php?page=mankai-crm-menu-intake-forms&cp_notice=system_form' ) );
				exit;
			}
			$notice = mankai_fb_delete_with_undo( $del_id ) + $notice; // To the trash with an Undo offer instead of the notice, else for good (forms/delete-undo.php).
			if ( isset( $notice['cp_undo'] ) ) {
				unset( $notice['cp_form_deleted'] );
			}
		}
		wp_safe_redirect( ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE ) ? mankai_admin_portal_url( 'forms', $notice ) : admin_url( 'admin.php?page=mankai-crm-menu-intake-forms&' . http_build_query( $notice ) ) );
		exit;
	}
}


// ─────────────────────────────────────────────────────────────
// UNIFIED FORMS PAGE
// ─────────────────────────────────────────────────────────────

/**
 * Forms route actions before headers are sent: ?cp_new_form opens the hub (the builder creates a form
 * when it saves), a nonced ?cp_delete_form deletes that intake form (never the contact form).
 *
 * @return void
 */
function mankai_portal_admin_forms_early_actions() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
	if ( 'mankai-crm-menu-forms' !== $page
		&& ! ( function_exists( 'mankai_admin_portal_is_legacy_page_or_staff_route' )
			&& mankai_admin_portal_is_legacy_page_or_staff_route( 'mankai-crm-menu-forms', 'forms' ) )
	) {
		return;
	}

	// ?cp_new_form=1 (an old deep link) opens the list; the builder creates a form when it saves.
	if ( isset( $_GET['cp_new_form'] ) ) {
		$forms_hub = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
			? mankai_admin_portal_url( 'forms' )
			: admin_url( 'admin.php?page=mankai-crm-menu-forms' );
		wp_safe_redirect( $forms_hub );
		exit;
	}

	if ( isset( $_GET['cp_delete_form'] ) && isset( $_GET['_wpnonce'] ) ) {
		$del_id    = absint( $_GET['cp_delete_form'] );
		$undo_args = array();
		if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'mankai_fb_delete_' . $del_id ) ) {
			$is_contact_form = function_exists( 'mankai_fb_is_contact_form' ) && mankai_fb_is_contact_form( $del_id );
			if ( ! $is_contact_form ) {
				$undo_args = mankai_fb_delete_with_undo( $del_id ); // To the trash with an Undo offer, else for good (forms/delete-undo.php).
			}
		}
		wp_safe_redirect( ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE ) ? mankai_admin_portal_url( 'forms', $undo_args ) : add_query_arg( $undo_args, admin_url( 'admin.php?page=mankai-crm-menu-forms' ) ) );
		exit;
	}
}

/**
 * What the builder opens for a ?cp_edit_form= value: an intake or contact form's post ID, or a session type key. The
 * form, and the context the builder is rendered with (mode, session type key, post ID, back address, page title);
 * or why there is nothing to open.
 *
 * @param string $st_key The value, as sanitize_key() leaves it.
 * @return array{form:array,context:array<string,mixed>}|array{error:string}
 */
function mankai_fb_builder_target( $st_key ) {
	$back_url = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE ) ? mankai_admin_portal_url( 'forms' ) : admin_url( 'admin.php?page=mankai-crm-menu-forms' );

	// A numeric ID is the contact form or an intake form in photographer mode.
	$numeric_id = absint( $st_key );
	if ( $numeric_id && get_post( $numeric_id ) && MANKAI_PORTAL_INTAKE_FORM_CPT === get_post_type( $numeric_id ) ) {
		$form = mankai_fb_get_intake_form( $numeric_id );
		if ( ! $form ) {
			return array( 'error' => __( 'Form not found.', 'mankai-crm' ) );
		}
		return array(
			'form'    => $form,
			'context' => array(
				'mode'                    => 'photographer',
				'session_type_key'        => '',
				'form_post_id'            => $numeric_id,
				'back_url'                => $back_url,
				/* translators: %s: form title */
				'page_title'              => sprintf( __( 'Edit: %s', 'mankai-crm' ), $form['title'] ?? __( 'Contact Form', 'mankai-crm' ) ),
				'breadcrumb_parent_label' => __( 'Forms', 'mankai-crm' ),
			),
		);
	}

	$form = mankai_fb_get_session_type_form( $st_key );
	if ( ! $form ) {
		return array( 'error' => __( 'Session type not found.', 'mankai-crm' ) );
	}
	$settings = mankai_portal_get_portal_foundation_settings();
	$st_label = $st_key;
	$types    = is_array( $settings['session_types'] ?? null ) ? $settings['session_types'] : array();
	foreach ( $types as $t ) {
		if ( ( $t['key'] ?? '' ) === $st_key ) {
			$st_label = $t['label'] ?? $st_key;
			break;
		}
	}
	return array(
		'form'    => $form,
		'context' => array(
			'mode'                    => 'photographer',
			'session_type_key'        => $st_key,
			'form_post_id'            => 0,
			'back_url'                => $back_url,
			/* translators: %s: session type name */
			'page_title'              => sprintf( __( 'Questionnaire: %s', 'mankai-crm' ), $st_label ),
			'breadcrumb_parent_label' => __( 'Forms', 'mankai-crm' ),
		),
	);
}

/**
 * The Forms route's PHP page: the builder for ?cp_edit_form= (an intake or contact form's post ID, or a session
 * type key). The hub is a retired page (the browser draws it), so any other address ends in the retired card.
 *
 * @return void
 */
function mankai_portal_admin_forms_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$st_key = sanitize_key( wp_unslash( $_GET['cp_edit_form'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: picks which form the builder shows; saving checks its own nonce.
	if ( $st_key ) {
		$target = mankai_fb_builder_target( $st_key );
		if ( isset( $target['error'] ) ) {
			echo '<div class="wrap"><p>' . esc_html( $target['error'] ) . '</p></div>';
			return;
		}
		mankai_fb_render_builder_ui( $target['form'], $target['context'] );
		return;
	}
	mankai_app_retired_page();
}

// ─────────────────────────────────────────────────────────────
// THE FORM BUILDER UI
// ─────────────────────────────────────────────────────────────

/**
 * What the builder's command bar says: where Close goes, its words, and the heading ("Editing: <form name>").
 *
 * @param string $back_url         URL for back control.
 * @param string $form_title_value Form title (empty reads "Untitled form").
 * @param string $back_label_full  Visible long back label.
 * @param string $back_label_short Short back label (mobile).
 * @param string $back_aria        aria-label for the back link.
 * @return array{url:string,heading:string,full:string,short:string,aria:string}
 */
function mankai_fb_builder_bar_facts( $back_url, $form_title_value, $back_label_full = '', $back_label_short = '', $back_aria = '' ) {
	$form_title_value = is_string( $form_title_value ) ? trim( $form_title_value ) : '';
	if ( '' === $form_title_value ) {
		$form_title_value = __( 'Untitled form', 'mankai-crm' );
	}
	$full  = is_string( $back_label_full ) && '' !== $back_label_full ? $back_label_full : __( 'Back to forms', 'mankai-crm' );
	$short = is_string( $back_label_short ) && '' !== $back_label_short ? $back_label_short : __( 'Back', 'mankai-crm' );
	$aria  = is_string( $back_aria ) && '' !== $back_aria ? $back_aria : $full;
	return array(
		'url'     => is_string( $back_url ) ? $back_url : '',
		'heading' => sprintf(
			/* translators: %s: form title */
			__( 'Editing: %s', 'mankai-crm' ),
			$form_title_value
		),
		'full'    => $full,
		'short'   => $short,
		'aria'    => $aria,
	);
}

/**
 * MkPortal: queue form builder shell bar (back | Editing: title | save).
 * Form name is edited in Settings, not in the header.
 *
 * @param string $back_url          URL for back control.
 * @param string $form_title_value  Initial form title for the shell display.
 * @param string $back_label_full   Visible long back label.
 * @param string $back_label_short  Short back label (mobile).
 * @param string $back_aria         aria-label for back link (plain text).
 * @return bool Whether the bar was queued.
 */
function mankai_fb_queue_form_builder_portal_shell_bar( $back_url, $form_title_value, $back_label_full, $back_label_short = '', $back_aria = '' ) {
	if ( ! defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) || ! MANKAI_ADMIN_PORTAL_ACTIVE || ! function_exists( 'mankai_admin_portal_set_context_command_bar' ) ) {
		return false;
	}
	$bar = mankai_fb_builder_bar_facts( $back_url, $form_title_value, $back_label_full, $back_label_short, $back_aria );
	if ( '' === $bar['url'] ) {
		return false;
	}
	$shell_heading    = $bar['heading'];
	$back_label_full  = $bar['full'];
	$back_label_short = $bar['short'];
	$back_aria        = $bar['aria'];
	$back_url         = $bar['url'];

	ob_start();

	echo '<div class="cp-ap-context-command-bar__flow-spacer" id="cp-ap-context-command-bar-spacer" aria-hidden="true"></div>';
	echo '<div class="cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--has-mobile-action-sheet cp-projects-hub--shell-profile" id="cp-ap-context-command-bar" data-cp-shell-context="form-builder">';
	mankai_admin_portal_echo_context_command_bar_motion_root_open();
	echo '<div class="cp-ap-context-command-bar__inner">';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--left">';
	mankai_admin_portal_echo_context_command_bar_back_link(
		array(
			'url'   => $back_url,
			'aria'  => $back_aria,
			'full'  => $back_label_full,
			'short' => $back_label_short,
		)
	);
	echo '</div>';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading cp-fb-shell-title-block" role="status">';
	echo '<span class="cp-ap-context-command-bar__edit-heading-text" id="cp-fb-shell-title-text">' . esc_html( $shell_heading ) . '</span>';
	echo '</div>';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--right cp-fb-shell-actions">';
	echo '<span id="cp-fb-save-status" class="cp-fb-save-status cp-fb-save-status--shell" aria-live="polite"></span>';
	echo '<button type="button" class="crm-btn crm-btn--success cp-fb-btn-save" id="cp-fb-btn-save">';
	echo '<span class="dashicons dashicons-saved" aria-hidden="true"></span>';
	echo '<span class="cp-ap-context-command-bar__label">' . esc_html__( 'Save form', 'mankai-crm' ) . '</span>';
	echo '</button>';
	echo '</div>';

	echo '</div>';
	mankai_admin_portal_echo_context_command_bar_motion_root_close();
	echo '</div>';

	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_work_mode_script' ) ) {
		mankai_admin_portal_echo_context_command_bar_work_mode_script();
	}
	mankai_admin_portal_set_context_command_bar( ob_get_clean() );

	return true;
}

/**
 * The builder: toolbar, palette/steps/settings sidebar, canvas and field inspector, then its config
 * and script.
 *
 * @param array $form    The form definition.
 * @param array $context mode, session_type_key, form_post_id, back_url, page_title, breadcrumb labels,
 *                       shell back-link labels.
 * @return void
 */
function mankai_fb_render_builder_ui( array $form, array $context ) {
	$back_url          = $context['back_url'] ?? '';
	$page_title        = $context['page_title'] ?? __( 'Form Builder', 'mankai-crm' );
	$breadcrumb_parent = $context['breadcrumb_parent_label'] ?? '';

	$shell_back_full  = isset( $context['shell_back_label_full'] ) ? (string) $context['shell_back_label_full'] : __( 'Back to forms', 'mankai-crm' );
	$shell_back_short = isset( $context['shell_back_label_short'] ) ? (string) $context['shell_back_label_short'] : __( 'Back', 'mankai-crm' );
	$shell_back_aria  = isset( $context['shell_back_aria'] ) ? (string) $context['shell_back_aria'] : $shell_back_full;

	$fb_portal           = defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE;
	$is_mkportal_builder = $fb_portal && function_exists( 'mankai_admin_portal_is_staff_screen' ) && mankai_admin_portal_is_staff_screen();
	$fb_builder_shell    = false;
	if ( $is_mkportal_builder && is_string( $back_url ) && '' !== $back_url ) {
		$fb_builder_shell = mankai_fb_queue_form_builder_portal_shell_bar(
			$back_url,
			isset( $form['title'] ) ? (string) $form['title'] : '',
			$shell_back_full,
			$shell_back_short,
			$shell_back_aria
		);
	}
	$back_link_text = __( 'Close', 'mankai-crm' );

	?>
	<div class="wrap cp-admin-wrap cp-fb-wrap cp-fb-builder<?php echo $fb_portal ? ' cp-fb-portal-page' : ''; ?><?php echo ! empty( $fb_builder_shell ) ? ' cp-fb-wrap--shell-command-bar' : ''; ?>" id="cp-fb-app"<?php echo mankai_portal_unsaved_guard_attrs( array( 'save_event' => true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_unsaved_guard_attrs(). ?>>

		<?php if ( empty( $fb_builder_shell ) ) : ?>
		<div class="cp-fb-toolbar cp-fb-toolbar--a5" id="cp-fb-toolbar" role="region" aria-label="<?php echo esc_attr__( 'Form builder toolbar', 'mankai-crm' ); ?>">
			<?php
			$mankai_fb_show_back = ( $fb_portal && $back_url && $breadcrumb_parent && $is_mkportal_builder )
				|| ( $back_url && ! $is_mkportal_builder );
			if ( $mankai_fb_show_back ) :
				?>
			<div class="cp-fb-toolbar__navrow">
				<?php
				echo mankai_portal_render_back_link( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_render_back_link().
					$back_link_text,
					$back_url,
					array(
						'wrap'   => false,
						'return' => true,
					)
				);
				?>
			</div>
			<?php endif; ?>
			<div class="cp-fb-toolbar__row">
				<div class="cp-fb-toolbar__title-wrap" role="status">
					<?php
					$mankai_fb_toolbar_title = isset( $form['title'] ) ? trim( (string) $form['title'] ) : '';
					if ( '' === $mankai_fb_toolbar_title ) {
						$mankai_fb_toolbar_title = __( 'Untitled form', 'mankai-crm' );
					}
					$mankai_fb_toolbar_heading = sprintf(
						/* translators: %s: form title */
						__( 'Editing: %s', 'mankai-crm' ),
						$mankai_fb_toolbar_title
					);
					?>
					<span class="cp-fb-toolbar__title-text" id="cp-fb-shell-title-text"><?php echo esc_html( $mankai_fb_toolbar_heading ); ?></span>
				</div>
				<div class="cp-fb-toolbar__end">
					<span id="cp-fb-save-status" class="cp-fb-save-status" aria-live="polite"></span>
					<button type="button" id="cp-fb-btn-save" class="crm-btn crm-btn--success cp-fb-btn-save cp-fb-save--header"><?php echo esc_html__( 'Save form', 'mankai-crm' ); ?></button>
				</div>
			</div>
		</div>
		<?php endif; ?>
		<h1 class="screen-reader-text"><?php echo esc_html( $page_title ); ?></h1>

		<!-- ═══ BUILDER (Fields / Steps / Settings in left rail) ═══ -->
		<div class="cp-fb-view cp-fb-view--active" id="cp-fb-view-builder">
			<?php if ( ! empty( $fb_builder_shell ) ) : ?>
			<div class="cp-fb-editor-surface">
			<?php endif; ?>
			<div class="cp-fb-layout">
				<!-- Mobile palette toggle -->
				<button type="button" class="cp-fb-palette-toggle" id="cp-fb-palette-toggle" aria-expanded="false" aria-controls="cp-fb-sidebar">
					<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
					<?php esc_html_e( 'Field palette', 'mankai-crm' ); ?>
				</button>
				<!-- Left sidebar: field palette -->
				<div class="cp-fb-sidebar" id="cp-fb-sidebar">
					<div class="cp-fb-sidebar__tabs">
						<button type="button" class="cp-fb-sidebar__tab is-active" data-tab="fields"><?php esc_html_e( 'Fields', 'mankai-crm' ); ?></button>
						<button type="button" class="cp-fb-sidebar__tab" data-tab="steps"><?php esc_html_e( 'Steps', 'mankai-crm' ); ?></button>
						<button type="button" class="cp-fb-sidebar__tab" data-tab="settings"><?php esc_html_e( 'Settings', 'mankai-crm' ); ?></button>
					</div>

					<div class="cp-fb-sidebar__panel" id="cp-fb-panel-fields">
						<div class="cp-fb-sidebar__search">
							<label for="cp-fb-field-search" class="screen-reader-text"><?php esc_html_e( 'Search fields', 'mankai-crm' ); ?></label>
						<input type="text" id="cp-fb-field-search" placeholder="<?php echo esc_attr__( 'Search fields…', 'mankai-crm' ); ?>" />
						</div>
						<div id="cp-fb-field-palette"></div>
					</div>

					<div class="cp-fb-sidebar__panel" id="cp-fb-panel-steps" style="display:none;">
						<div id="cp-fb-steps-list"></div>
						<?php do_action( 'mankai_fb_builder_steps_panel' ); ?>
					</div>

					<div class="cp-fb-sidebar__panel" id="cp-fb-panel-settings" style="display:none;">
						<div id="cp-fb-settings-body"></div>
					</div>
				</div>

				<!-- Center: form canvas -->
				<div class="cp-fb-canvas-wrap">
					<div class="cp-fb-step-nav" id="cp-fb-step-nav"></div>
					<div class="cp-fb-canvas" id="cp-fb-canvas">
						<div class="cp-fb-canvas__empty" id="cp-fb-empty-msg">
							<div class="cp-fb-canvas__empty-icon">
								<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" width="40" height="40"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
							</div>
							<p><?php echo esc_html__( 'Drag fields from the left panel or click to add them here.', 'mankai-crm' ); ?></p>
						</div>
					</div>
				</div>

				<!-- Right sidebar: field editor -->
				<div class="cp-fb-inspector" id="cp-fb-inspector" style="display:none;">
					<div class="cp-fb-inspector__header">
						<h3 id="cp-fb-inspector-title"><?php esc_html_e( 'Field Settings', 'mankai-crm' ); ?></h3>
						<button type="button" id="cp-fb-inspector-close" class="cp-fb-inspector__close" aria-label="<?php echo esc_attr__( 'Close inspector', 'mankai-crm' ); ?>">&times;</button>
					</div>
					<div class="cp-fb-inspector__body" id="cp-fb-inspector-body"></div>
				</div>
			</div>
			<?php if ( ! empty( $fb_builder_shell ) ) : ?>
			</div>
			<?php endif; ?>
		</div>

		<?php if ( $fb_portal && empty( $fb_builder_shell ) ) : ?>
		<div class="cp-fb-sticky-save cp-fb-sticky-save--portal" id="cp-fb-sticky-save">
			<button type="button" class="crm-btn crm-btn--success cp-fb-btn-save"><?php echo esc_html__( 'Save form', 'mankai-crm' ); ?></button>
		</div>
		<?php endif; ?>

	</div>

	<?php mankai_fb_print_builder_config( $form, $context ); ?>
	<?php do_action( 'mankai_fb_builder_after_config' ); ?>
	<?php mankai_fb_print_builder_script(); ?>
	<?php
}

/**
 * Prints the builder's scripts (mankai_fb_builder_base_scripts(): its helpers, assets/js/forms-builder.js, then the
 * unsaved-changes guard) where the inline engine was: after the config and the mankai_fb_builder_after_config seam,
 * so window.MANKAI_FB_CONFIG and window.MANKAI_FB_FIELD_PLUGINS exist when it runs.
 *
 * @return void
 */
function mankai_fb_print_builder_script() {
	foreach ( mankai_fb_builder_base_scripts() as $handle => $rel ) {
		mankai_portal_print_script_file( $handle, $rel );
	}
}
