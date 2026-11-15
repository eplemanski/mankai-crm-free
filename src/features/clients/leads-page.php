<?php
/**
 * Mankai CRM - the lead profile: the Clients workspace's lead pane (embedded) and its classic full-page
 * fallback (?cp_view_lead=), with their status, notes and appointment panels. The profile's data and the
 * sections it prints are in lead-detail-data.php and lead-detail-sections.php. The actions they post or
 * link to run before the page starts (lead-actions.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/lead-actions.php';
require_once __DIR__ . '/lead-detail-data.php';
require_once __DIR__ . '/lead-detail-sections.php';

/**
 * The classic lead profile (?cp_view_lead=), where the Clients workspace doesn't show it.
 */
function mankai_portal_admin_leads_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$view_id = absint( $_GET['cp_view_lead'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view parameter; nothing is saved here.
	if ( $view_id ) {
		mankai_portal_admin_render_lead_detail( $view_id );
	}
}

/**
 * Confirm-dialog copy for converting a lead to a client.
 *
 * @return array{title:string,message:string,detail_html:string,ok:string}
 */
function mankai_portal_lead_convert_confirm_copy() {
	$steps = array(
		__( 'Create their client account', 'mankai-crm' ),
		__( 'Open a linked session', 'mankai-crm' ),
		__( 'Mark the lead as Converted', 'mankai-crm' ),
	);

	$lis = '';
	foreach ( $steps as $step ) {
		$lis .= '<li>' . esc_html( $step ) . '</li>';
	}

	$detail = '<ol class="cp-portal-dialog__steps">' . $lis . '</ol>';

	return array(
		'title'       => __( 'Convert lead to client', 'mankai-crm' ),
		'message'     => __( 'Convert this lead to a client. This will:', 'mankai-crm' ),
		'detail_html' => $detail,
		'ok'          => __( 'Yes, convert to client', 'mankai-crm' ),
	);
}

/**
 * HTML attributes string for lead convert confirm controls.
 *
 * @return string Attribute markup (already escaped).
 */
function mankai_portal_lead_convert_confirm_attrs() {
	$c = mankai_portal_lead_convert_confirm_copy();
	return ' data-cp-confirm="' . esc_attr( $c['message'] ) . '"'
		. ' data-cp-confirm-title="' . esc_attr( $c['title'] ) . '"'
		. ' data-cp-confirm-ok="' . esc_attr( $c['ok'] ) . '"'
		. ' data-cp-confirm-detail="' . esc_attr( $c['detail_html'] ) . '"';
}

/**
 * Mobile action sheet for portal lead profile (mirrors lead sidebar quick + elsewhere).
 *
 * @param array<string, mixed> $a URLs and flags (same sources as former sidebar).
 */
function mankai_portal_admin_render_lead_profile_shell_mobile_action_sheet( array $a ) {
	$a      = wp_parse_args(
		$a,
		array(
			'inbox_url'          => '',
			'show_appointment'   => false,
			'create_session_url' => '',
			'lead_id'            => 0,
			'lead_quote_url'     => '',
			'status'             => '',
			'proj_detail_url'    => '',
			'conv_url'           => '',
			'comm_url'           => '',
			'del_url'            => '',
		)
	);
	$status = sanitize_key( (string) $a['status'] );
	// Prefer deep conversation link; fall back to legacy search Inbox URL.
	$inbox_url = ! empty( $a['inbox_url'] ) ? (string) $a['inbox_url'] : (string) $a['comm_url'];

	mankai_context_action_sheet_open( array( 'shell_context' => 'lead-profile' ) );

	$mankai_lead_menu_chevron = '<span class="cp-ap-action-sheet__menu-chevron dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>';

	echo '<div class="cp-ap-action-sheet__body-stack cp-ap-action-sheet__body-stack--lead-menu">';

	echo '<div class="cp-ap-action-sheet__menu-group">';
	echo '<p class="cp-ap-action-sheet__menu-label">' . esc_html__( 'Work on this lead', 'mankai-crm' ) . '</p>';
	echo '<ul class="cp-ap-action-sheet__menu" role="list" aria-label="' . esc_attr__( 'Work on this lead', 'mankai-crm' ) . '">';
	echo '<li><button type="button" class="cp-ap-action-sheet__menu-item cp-sv-panel-trigger" data-cp-panel="status">';
	echo '<span class="cp-ap-action-sheet__menu-icon cp-ap-action-sheet__menu-icon--amber" aria-hidden="true"><span class="dashicons dashicons-flag"></span></span>';
	echo '<span class="cp-ap-action-sheet__menu-text">' . esc_html__( 'Update status', 'mankai-crm' ) . '</span>' . $mankai_lead_menu_chevron . '</button></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $mankai_lead_menu_chevron is the fixed span literal set above.
	echo '<li><button type="button" class="cp-ap-action-sheet__menu-item cp-sv-panel-trigger" data-cp-panel="notes">';
	echo '<span class="cp-ap-action-sheet__menu-icon cp-ap-action-sheet__menu-icon--violet" aria-hidden="true"><span class="dashicons dashicons-edit"></span></span>';
	echo '<span class="cp-ap-action-sheet__menu-text">' . esc_html__( 'Internal notes', 'mankai-crm' ) . '</span>' . $mankai_lead_menu_chevron . '</button></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $mankai_lead_menu_chevron is the fixed span literal set above.
	if ( $inbox_url ) {
		echo '<li><a href="' . esc_url( $inbox_url ) . '" class="cp-ap-action-sheet__menu-item cp-ap-action-sheet__menu-item--nav">';
		echo '<span class="cp-ap-action-sheet__menu-icon cp-ap-action-sheet__menu-icon--blue" aria-hidden="true"><span class="dashicons dashicons-email"></span></span>';
		echo '<span class="cp-ap-action-sheet__menu-text">' . esc_html__( 'Open conversation', 'mankai-crm' ) . '</span>' . $mankai_lead_menu_chevron . '</a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $mankai_lead_menu_chevron is the fixed span literal set above.
	}
	if ( ! empty( $a['show_appointment'] ) ) {
		echo '<li><button type="button" class="cp-ap-action-sheet__menu-item cp-sv-panel-trigger" data-cp-panel="appointment">';
		echo '<span class="cp-ap-action-sheet__menu-icon cp-ap-action-sheet__menu-icon--teal" aria-hidden="true"><span class="dashicons dashicons-calendar-alt"></span></span>';
		echo '<span class="cp-ap-action-sheet__menu-text">' . esc_html__( 'Create appointment', 'mankai-crm' ) . '</span>' . $mankai_lead_menu_chevron . '</button></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $mankai_lead_menu_chevron is the fixed span literal set above.
	} elseif ( ! empty( $a['create_session_url'] ) ) {
		$lead_id_attr = ! empty( $a['lead_id'] ) ? absint( $a['lead_id'] ) : 0;
		echo '<li><a href="' . esc_url( $a['create_session_url'] ) . '" class="cp-ap-action-sheet__menu-item cp-ap-action-sheet__menu-item--nav" data-cp-open-quick-session="1"' . ( $lead_id_attr ? ' data-cp-lead-id="' . esc_attr( (string) $lead_id_attr ) . '"' : '' ) . '>';
		echo '<span class="cp-ap-action-sheet__menu-icon cp-ap-action-sheet__menu-icon--teal" aria-hidden="true"><span class="dashicons dashicons-camera"></span></span>';
		echo '<span class="cp-ap-action-sheet__menu-text">' . esc_html__( 'Create session', 'mankai-crm' ) . '</span>' . $mankai_lead_menu_chevron . '</a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $mankai_lead_menu_chevron is the fixed span literal set above.
	}
	echo '</ul></div>';

	ob_start();
	if ( ! empty( $a['lead_quote_url'] ) ) {
		echo '<li><a href="' . esc_url( $a['lead_quote_url'] ) . '" class="cp-ap-action-sheet__menu-item cp-ap-action-sheet__menu-item--nav">';
		echo '<span class="cp-ap-action-sheet__menu-icon cp-ap-action-sheet__menu-icon--indigo" aria-hidden="true"><span class="dashicons dashicons-media-text"></span></span>';
		echo '<span class="cp-ap-action-sheet__menu-text">' . esc_html__( 'Create quote', 'mankai-crm' ) . '</span>' . $mankai_lead_menu_chevron . '</a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $mankai_lead_menu_chevron is the fixed span literal set above.
	}
	if ( 'converted' === $status && ! empty( $a['proj_detail_url'] ) ) {
		echo '<li><a href="' . esc_url( $a['proj_detail_url'] ) . '" class="cp-ap-action-sheet__menu-item cp-ap-action-sheet__menu-item--nav">';
		echo '<span class="cp-ap-action-sheet__menu-icon cp-ap-action-sheet__menu-icon--green" aria-hidden="true"><span class="dashicons dashicons-portfolio"></span></span>';
		echo '<span class="cp-ap-action-sheet__menu-text">' . esc_html__( 'View session', 'mankai-crm' ) . '</span>' . $mankai_lead_menu_chevron . '</a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $mankai_lead_menu_chevron is the fixed span literal set above.
	} elseif ( ! empty( $a['conv_url'] ) ) {
		echo '<li><a href="' . esc_url( $a['conv_url'] ) . '" class="cp-ap-action-sheet__menu-item cp-ap-action-sheet__menu-item--nav"' . mankai_portal_lead_convert_confirm_attrs() . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_portal_lead_convert_confirm_attrs() (this file) esc_attr()s every attribute value.
		echo '<span class="cp-ap-action-sheet__menu-icon cp-ap-action-sheet__menu-icon--green" aria-hidden="true"><span class="dashicons dashicons-update"></span></span>';
		echo '<span class="cp-ap-action-sheet__menu-text">' . esc_html__( 'Convert to client', 'mankai-crm' ) . '</span>' . $mankai_lead_menu_chevron . '</a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $mankai_lead_menu_chevron is the fixed span literal set above.
	}
	if ( ! empty( $a['del_url'] ) ) {
		echo '<li><a href="' . esc_url( $a['del_url'] ) . '" class="cp-ap-action-sheet__menu-item cp-ap-action-sheet__menu-item--nav cp-ap-action-sheet__menu-item--danger"' . mankai_lead_delete_confirm_attrs( (int) $a['lead_id'] ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mankai_lead_delete_confirm_attrs() (lead-delete-undo.php) esc_attr()s every attribute value.
		echo '<span class="cp-ap-action-sheet__menu-icon" aria-hidden="true"><span class="dashicons dashicons-trash"></span></span>';
		echo '<span class="cp-ap-action-sheet__menu-text">' . esc_html__( 'Delete lead', 'mankai-crm' ) . '</span>' . $mankai_lead_menu_chevron . '</a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $mankai_lead_menu_chevron is the fixed span literal set above.
	}
	$mankai_lead_sheet_elsewhere_lis = ob_get_clean();
	if ( '' !== $mankai_lead_sheet_elsewhere_lis ) {
		echo '<div class="cp-ap-action-sheet__menu-group">';
		echo '<p class="cp-ap-action-sheet__menu-label">' . esc_html__( 'Jump to', 'mankai-crm' ) . '</p>';
		echo '<ul class="cp-ap-action-sheet__menu" role="list" aria-label="' . esc_attr__( 'Jump to', 'mankai-crm' ) . '">';
		echo $mankai_lead_sheet_elsewhere_lis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- list items built with esc_url/esc_html/esc_attr above.
		echo '</ul></div>';
	}

	echo '</div>';

	mankai_context_action_sheet_close();
}

/**
 * Queue shell context command bar for portal lead detail (?cp_type=lead&cp_view_lead=).
 *
 * @param array<string, mixed> $a Context URLs, profile_title, status_badge_html, and flags (view session / project shell pattern).
 */
function mankai_portal_admin_register_lead_profile_shell_command_bar( array $a ) {
	$a = wp_parse_args(
		$a,
		array(
			'back_url'           => '',
			'lead_id'            => 0,
			'profile_title'      => '',
			'status_badge_html'  => '',
			'inbox_url'          => '',
			'show_appointment'   => false,
			'create_session_url' => '',
			'lead_quote_url'     => '',
			'status'             => '',
			'proj_detail_url'    => '',
			'conv_url'           => '',
			'comm_url'           => '',
			'del_url'            => '',
		)
	);

	$back = (string) $a['back_url'];
	if ( '' === $back && function_exists( 'mankai_admin_portal_url' ) ) {
		$back = mankai_admin_portal_url( 'users', array( 'cp_type' => 'lead' ) );
	}
	if ( '' === $back ) {
		return;
	}

	$lid = (string) (int) $a['lead_id'];

	ob_start();

	echo '<div class="cp-ap-context-command-bar__flow-spacer" id="cp-ap-context-command-bar-spacer" aria-hidden="true"></div>';
	echo '<div class="cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--has-mobile-action-sheet cp-projects-hub--shell-profile" id="cp-ap-context-command-bar" data-cp-shell-context="lead-profile" data-cp-entity-type="lead" data-cp-entity-id="' . esc_attr( $lid ) . '">';
	mankai_admin_portal_echo_context_command_bar_motion_root_open();
	echo '<div class="cp-ap-context-command-bar__inner">';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--left">';
	mankai_admin_portal_echo_context_command_bar_back_link(
		array(
			'url'   => $back,
			'aria'  => __( 'Back to Leads', 'mankai-crm' ),
			'full'  => __( 'Back to Leads', 'mankai-crm' ),
			'short' => __( 'Back', 'mankai-crm' ),
		)
	);
	echo '</div>';

	$profile_title = trim( (string) $a['profile_title'] );
	if ( '' === $profile_title ) {
		$profile_title = __( 'Untitled lead', 'mankai-crm' );
	}
	$status_badge_html = (string) $a['status_badge_html'];

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading cp-ap-context-command-bar__entity-view-title cp-ap-profile-shell-title" role="status">';
	echo '<span class="cp-ap-profile-shell-title__row">';
	echo '<span class="cp-ap-context-command-bar__edit-heading-text">' . esc_html( $profile_title ) . '</span>';
	if ( '' !== $status_badge_html ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built in mankai_portal_admin_lead_detail_heading() (lead-detail-data.php) with esc_attr/esc_html.
		echo '<span class="cp-ap-profile-shell-title__badge">' . $status_badge_html . '</span>';
	}
	echo '</span>';
	echo '</div>';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--right">';
	echo '<div class="cp-project-view-shell-actions-row">';
	echo '<div class="cp-sv-entity-view-shell-actions">';
	echo '<button type="button" class="cp-ap-context-command-bar__item cp-ap-action-sheet__open cp-ap-projects-view-actions-trigger" aria-expanded="false" aria-controls="cp-ap-action-sheet-panel" aria-haspopup="dialog" aria-label="' . esc_attr__( 'Actions', 'mankai-crm' ) . '">';
	echo '<span class="cp-ap-projects-view-actions-trigger__icon" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" focusable="false"><circle cx="5" cy="12" r="2" fill="currentColor"/><circle cx="12" cy="12" r="2" fill="currentColor"/><circle cx="19" cy="12" r="2" fill="currentColor"/></svg></span>';
	echo '<span class="cp-ap-context-command-bar__label">' . esc_html__( 'Actions', 'mankai-crm' ) . '</span></button>';
	echo '</div>';
	echo '</div>';
	echo '</div>';

	echo '</div>';

	mankai_admin_portal_echo_context_command_bar_motion_root_close();

	mankai_portal_admin_render_lead_profile_shell_mobile_action_sheet( $a );

	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_work_mode_script' ) ) {
		mankai_admin_portal_echo_context_command_bar_work_mode_script();
	}
	if ( function_exists( 'mankai_portal_admin_print_project_shell_mobile_action_sheet_script' ) ) {
		mankai_portal_admin_print_project_shell_mobile_action_sheet_script();
	}

	echo '</div>';

	mankai_admin_portal_set_context_command_bar( ob_get_clean() );
}

/**
 * The lead profile: in the Clients workspace's lead pane (mankai_workspace_is_embed()) or as the classic full page.
 *
 * @param int $lead_id Lead post ID.
 */
function mankai_portal_admin_render_lead_detail( int $lead_id ) {
	$lead     = mankai_fb_get_lead( $lead_id );
	$back_url = mankai_admin_portal_url( 'users', array( 'cp_type' => 'lead' ) );

	if ( ! $lead ) {
		mankai_portal_admin_render_lead_detail_not_found( $back_url );
		return;
	}

	// A lead with a portal user shows the Clients profile in place (a redirect can't leave from inside the page); &cp_force_lead=1 shows the classic lead admin.
	$mankai_lead_is_embed = function_exists( 'mankai_workspace_is_embed' ) && mankai_workspace_is_embed();
	if ( ! $mankai_lead_is_embed && empty( $_GET['cp_force_lead'] ) && function_exists( 'mankai_cal_resolve_portal_user_id_for_lead' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view parameter; nothing is saved here.
		$profile_uid = mankai_cal_resolve_portal_user_id_for_lead( $lead );
		if ( $profile_uid && function_exists( 'mankai_admin_portal_render_user_profile' ) ) {
			mankai_admin_portal_render_user_profile( $profile_uid );
			return;
		}
	}

	$view = mankai_portal_admin_lead_detail_view( $lead_id, $lead );

	if ( ! $mankai_lead_is_embed ) {
		mankai_portal_admin_register_lead_profile_shell_command_bar( mankai_portal_admin_lead_detail_command_bar_args( $lead_id, $back_url, $view ) );
	}

	echo '<div class="wrap admin-page-layout cp-sv-wrap cp-sv-view cp-sv-view--flat cp-lead-profile" data-cp-entity-type="lead" data-cp-entity-id="' . esc_attr( (string) $lead_id ) . '">';

	mankai_portal_admin_render_lead_detail_notices();

	echo '<div class="cp-sv-grid">';

	// Left: info + answers
	echo '<div class="cp-sv-main">';

	// Lead overview: identity + snap + internal notes (client profile parity)
	mankai_portal_admin_render_lead_detail_overview( $lead_id, $lead, $view );

	if ( function_exists( 'mankai_crm_ux_render_lead_timeline' ) ) {
		mankai_crm_ux_render_lead_timeline( $lead_id, $lead );
	}

	// Contact form answers
	if ( ! empty( $view['answers'] ) ) {
		mankai_portal_admin_render_lead_detail_answers( $view['answers'], $view['form_id'] );
	}

	echo '</div><!-- /.cp-sv-main -->';

	if ( $mankai_lead_is_embed ) {
		// Workspace pane: the workspace owns the slide-in panel root; the status /
		// notes / appointment panels render server-side via the entity-panel AJAX.
		echo '</div><!-- /.cp-sv-grid -->';
		echo '</div><!-- /.cp-lead-profile wrap -->';
		return;
	}

	mankai_portal_admin_render_lead_detail_side_panel( $lead_id, $view );

	echo '</div><!-- /.cp-sv-grid -->';
	echo '</div><!-- /.cp-lead-profile wrap -->';
}

/**
 * Staff URL for the entity a lead was converted into.
 *
 * New conversions create Sessions. Rows converted before the Projects removal
 * still point at an old client project post, and that has no live
 * destination (B4-17): client projects have no staff screen, not even the
 * plain WP editor at post.php?post=X&action=edit. Both callers already gate on a
 * non-empty return, so '' just omits the button rather than dead-ending.
 *
 * @param int $entity_id Converted post ID.
 * @return string Empty when there is nothing to link to.
 */
function mankai_portal_admin_converted_lead_entity_url( $entity_id ) {
	$entity_id = absint( $entity_id );
	if ( ! $entity_id ) {
		return '';
	}

	$is_session = defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === get_post_type( $entity_id );
	if ( ! $is_session ) {
		return '';
	}

	return mankai_admin_portal_url( 'sessions', array( 'cp_session_id' => $entity_id ) );
}

/**
 * Saves a lead's internal notes when the lazy loader routes a cp_lead_save_notes request here
 * (src/core/lazy-staff-map.php); on the staff CRM, lead-actions.php saves them and redirects first.
 */
function mankai_portal_admin_handle_lead_notes_save() {
	if ( ! isset( $_POST['cp_lead_save_notes'] ) || ! isset( $_POST['_wpnonce'] ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'mankai_lead_notes' ) ) {
		return;
	}
	$lid   = absint( $_POST['cp_lead_id'] ?? 0 );
	$notes = sanitize_textarea_field( wp_unslash( $_POST['mankai_lead_notes'] ?? '' ) );
	if ( $lid ) {
		mankai_fb_update_lead( $lid, array( 'notes' => $notes ) );
	}
}
