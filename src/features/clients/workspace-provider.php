<?php
/**
 * Clients provider for the Workspace (relationship views, list rows, counts,
 * profile/edit render callables). Business logic stays in the existing clients
 * feature files; this file adapts WP-user records to the workspace contract.
 *
 * Records are WP users in the client directory roles. Email-only leads (leads
 * CPT posts without an account) appear as static list rows that navigate to the
 * existing lead profile (cp_view_lead) - they are never workspace selections.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/profile-modules.php';

/**
 * Provider config for clients.
 *
 * @return array
 */
function mankai_workspace_clients_provider() {
	$attention = array(
		'overdue'        => __( 'Overdue payment', 'mankai-crm' ),
		'waiting_on_you' => __( 'Waiting on you', 'mankai-crm' ),
		'outstanding'    => __( 'Outstanding balance', 'mankai-crm' ),
		'inactive'       => __( 'No recent activity', 'mankai-crm' ),
	);
	if ( function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' ) ) {
		$attention['upcoming_session'] = __( 'Upcoming session', 'mankai-crm' );
	}

	return array(
		'entity'              => 'client',
		'route'               => 'users',
		'cpt'                 => '',
		'panel_entity'        => 'user',
		'panel_entity_alt'    => 'lead',
		'id_param'            => 'cp_user_id',
		'edit_param'          => 'cp_edit_user',
		'alt_id_param'        => 'cp_view_lead',
		'form_id'             => 'cp-ue-portal-edit-form',
		'save_id_param'       => 'cp_user_id',
		'nonce_action'        => 'mankai_portal_user_edit_save',
		'nonce_field'         => 'cp_portal_user_edit_nonce',
		'default_view'        => 'all',
		'empty_icon'          => 'dashicons-groups',
		'empty_illustration'  => 'no-clients',
		'views'               => array(
			'all'     => __( 'All people', 'mankai-crm' ),
			'clients' => __( 'Clients', 'mankai-crm' ),
			'leads'   => __( 'Leads', 'mankai-crm' ),
		),
		'grouped_views'       => array( 'all', 'clients', 'leads' ),
		'statuses'            => array(),
		'hide_zero_attention' => true,
		'attention'           => $attention,
		'labels'              => array(
			'nav_aria'           => __( 'Client views', 'mankai-crm' ),
			'list_aria'          => __( 'Clients list', 'mankai-crm' ),
			'main_aria'          => __( 'Selected client', 'mankai-crm' ),
			'new'                => __( '+ New client', 'mankai-crm' ),
			'search_placeholder' => __( 'Search clients…', 'mankai-crm' ),
			/* translators: %s: client or lead name being edited. */
			'editing'            => __( 'Editing: %s', 'mankai-crm' ),
			'edit_this'          => __( 'Edit this client', 'mankai-crm' ),
			'back_to_list'       => __( 'Back to clients list', 'mankai-crm' ),
			'empty_title'        => __( 'Select a client', 'mankai-crm' ),
			'empty_text'         => __( 'Pick a person from the list to see their details, work, money, and conversations in one place.', 'mankai-crm' ),
			'empty_first_title'  => __( 'Add your first client', 'mankai-crm' ),
			'empty_first_text'   => __( 'Clients and leads keep contact details, sessions, payments, and conversations together. Add your first one to get started.', 'mankai-crm' ),
			'empty_first_cta'    => __( '+ Add a client or lead', 'mankai-crm' ),
			/* translators: %d: number of clients that need attention. */
			'attn_summary'       => __( '%d clients need attention right now.', 'mankai-crm' ),
			'list_empty_title'   => __( 'Nothing here', 'mankai-crm' ),
			'list_empty_text'    => __( 'No people match this view. Try another view or clear the filters.', 'mankai-crm' ),
			'gone'               => __( 'This client is no longer available. The account may have been deleted.', 'mankai-crm' ),
			'saved'              => __( 'Account saved.', 'mankai-crm' ),
		),
		'panel_titles'        => array(
			'notes'       => __( 'Internal notes', 'mankai-crm' ),
			'status'      => __( 'Update status', 'mankai-crm' ),
			'appointment' => __( 'Create appointment', 'mankai-crm' ),
			'ratings'     => __( 'Chat ratings', 'mankai-crm' ),
		),
		'new_url'             => 'mankai_workspace_clients_new_url',
		'validate_record'     => 'mankai_workspace_clients_validate_record',
		'record_title'        => 'mankai_workspace_clients_record_title',
		'query_page'          => 'mankai_workspace_clients_query_page',
		'row_group'           => 'mankai_workspace_clients_row_group',
		'render_row'          => 'mankai_workspace_clients_render_row',
		'counts'              => 'mankai_workspace_clients_counts',
		'render_detail'       => 'mankai_workspace_clients_render_detail',
		'render_edit'         => 'mankai_workspace_clients_render_edit',
		'header_meta'         => 'mankai_workspace_clients_header_meta',
		'action_sheet_args'   => 'mankai_workspace_clients_action_sheet_args',
		'action_sheet_render' => 'mankai_workspace_clients_action_sheet_render',
		'default_record'      => 'mankai_workspace_clients_default_record',
		'persist'             => 'mankai_portal_persist_user_edit_from_post',
	);
}

/**
 * Minimal provider slice for URL building.
 *
 * @return array
 */
function mankai_workspace_clients_provider_min() {
	return array(
		'entity' => 'client',
		'route'  => 'users',
	);
}

/**
 * New client URL - opens the add client/lead modal over the workspace.
 *
 * @return string
 */
function mankai_workspace_clients_new_url() {
	return mankai_workspace_url( mankai_workspace_clients_provider_min(), array( 'cp_open_add_client' => '1' ) );
}

/**
 * A valid client record is a WP user in the directory roles (positive IDs), or
 * an email-only lead post addressed through the negative namespace.
 *
 * @param int    $id      User ID (positive) or -lead_id (negative).
 * @param string $context 'state'|'ajax' (same rules for both).
 * @return bool
 */
function mankai_workspace_clients_validate_record( $id, $context = 'state' ) {
	unset( $context );
	$id = (int) $id;

	if ( $id < 0 ) {
		$lead_id = -$id;
		if ( ! defined( 'MANKAI_PORTAL_LEAD_CPT' ) || MANKAI_PORTAL_LEAD_CPT !== get_post_type( $lead_id ) ) {
			return false;
		}
		return 'publish' === get_post_status( $lead_id );
	}

	$user = get_userdata( $id );
	if ( ! $user ) {
		return false;
	}
	if ( function_exists( 'mankai_admin_portal_user_excluded_from_clients_list' ) && mankai_admin_portal_user_excluded_from_clients_list( $user ) ) {
		return false;
	}
	$roles = function_exists( 'mankai_admin_portal_get_client_directory_roles' ) ? mankai_admin_portal_get_client_directory_roles() : array();
	if ( ! empty( $roles ) && empty( array_intersect( $roles, (array) $user->roles ) ) ) {
		return false;
	}
	return true;
}

/**
 * Display title (full name / lead name).
 *
 * @param int $id User ID or -lead_id.
 * @return string
 */
function mankai_workspace_clients_record_title( $id ) {
	$id = (int) $id;
	if ( $id < 0 ) {
		$lead = function_exists( 'mankai_fb_get_lead' ) ? mankai_fb_get_lead( -$id ) : null;
		if ( $lead ) {
			$name = trim( (string) ( $lead['client_name'] ?: $lead['post_title'] ) );
			return '' !== $name ? $name : __( 'Untitled lead', 'mankai-crm' );
		}
		return (string) get_the_title( -$id );
	}
	$user = get_userdata( $id );
	if ( ! $user ) {
		return '';
	}
	$name = mankai_i18n_full_name( (string) $user->first_name, (string) $user->last_name );
	return '' !== $name ? $name : (string) $user->display_name;
}

/**
 * Pane-header meta for a client / lead record.
 *
 * @param int $id User ID or -lead_id.
 * @return array{title:string,status:string,status_label:string,can_edit:bool}
 */
function mankai_workspace_clients_header_meta( $id ) {
	return array(
		'title'        => mankai_workspace_clients_record_title( $id ),
		'status'       => '',
		'status_label' => '',
		'can_edit'     => ( (int) $id > 0 ),
	);
}

/**
 * Detail fragment body: client profile (users) or lead detail (negative IDs),
 * both in embed context.
 *
 * @param int $id User ID or -lead_id.
 */
function mankai_workspace_clients_render_detail( $id ) {
	$id = (int) $id;
	if ( $id < 0 ) {
		if ( function_exists( 'mankai_portal_admin_render_lead_detail' ) ) {
			mankai_portal_admin_render_lead_detail( -$id );
		}
		return;
	}
	if ( function_exists( 'mankai_admin_portal_render_user_profile' ) ) {
		mankai_admin_portal_render_user_profile( $id );
	}
}

/**
 * Edit fragment body: account edit screen (WP users only; leads are view-only).
 *
 * @param int $id User ID.
 */
function mankai_workspace_clients_render_edit( $id ) {
	$id = (int) $id;
	if ( $id <= 0 ) {
		echo '<p class="description">' . esc_html__( 'Leads without an account cannot be edited here. Convert the lead first.', 'mankai-crm' ) . '</p>';
		return;
	}
	if ( function_exists( 'mankai_admin_portal_render_user_edit_screen' ) ) {
		mankai_admin_portal_render_user_edit_screen( $id );
	}
}

/**
 * Action-sheet context for the client detail pane. Dispatches between the user
 * profile sheet and the lead sheet (negative IDs).
 *
 * @param int $id User ID or -lead_id.
 * @return array<string, mixed>
 */
function mankai_workspace_clients_action_sheet_args( $id ) {
	$id = (int) $id;
	if ( $id < 0 ) {
		return mankai_workspace_clients_lead_action_sheet_args( -$id );
	}
	return mankai_workspace_clients_user_action_sheet_args( $id );
}

/**
 * Render the record-appropriate action sheet (kind flag set by the args builders).
 *
 * @param array $args Sheet args.
 */
function mankai_workspace_clients_action_sheet_render( array $args ) {
	$kind = isset( $args['_cp_ws_kind'] ) ? $args['_cp_ws_kind'] : 'user';
	unset( $args['_cp_ws_kind'] );

	if ( 'lead' === $kind && function_exists( 'mankai_portal_admin_render_lead_profile_shell_mobile_action_sheet' ) ) {
		mankai_portal_admin_render_lead_profile_shell_mobile_action_sheet( $args );
		return;
	}
	if ( function_exists( 'mankai_portal_admin_render_user_profile_shell_mobile_action_sheet' ) ) {
		mankai_portal_admin_render_user_profile_shell_mobile_action_sheet( $args );
	}
}

/**
 * Lead action-sheet args (mirrors the classic lead detail computation).
 *
 * @param int $lead_id Lead post ID.
 * @return array<string, mixed>
 */
function mankai_workspace_clients_lead_action_sheet_args( $lead_id ) {
	$lead_id = absint( $lead_id );
	$lead    = function_exists( 'mankai_fb_get_lead' ) ? mankai_fb_get_lead( $lead_id ) : null;
	if ( ! $lead ) {
		return array();
	}

	$status         = sanitize_key( $lead['lead_status'] ?? 'new' );
	$lead_email_raw = sanitize_email( (string) ( $lead['client_email'] ?? '' ) );
	$lead_uid       = absint( $lead['client_user_id'] ?? 0 );
	$has_no_account = ( 0 === $lead_uid );
	$proj           = absint( $lead['converted_to'] ?? 0 );

	$inbox_url = function_exists( 'mankai_crm_ux_get_inbox_conversation_url' )
		? mankai_crm_ux_get_inbox_conversation_url( $lead_email_raw, $lead_uid )
		: ( ( $lead_email_raw && function_exists( 'mankai_admin_portal_url' ) )
			? mankai_admin_portal_url( 'communications', array( 'csearch' => $lead_email_raw ) )
			: '' );

	$is_sessions_mode = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );
	$can_schedule     = $has_no_account && is_email( $lead_email_raw );

	$create_session_url = '';
	if ( $is_sessions_mode && function_exists( 'mankai_admin_portal_url' ) ) {
		$create_session_url = mankai_admin_portal_url(
			'sessions',
			array(
				'cp_quick_session' => '1',
				'cp_lead_id'       => $lead_id,
			)
		);
	}

	$lead_quote_url = ( 'converted' !== $status && 'archived' !== $status && function_exists( 'mankai_quote_portal_new_quote_url' ) )
		? mankai_quote_portal_new_quote_url( $lead_uid, $lead_id )
		: '';

	$conv_url = '';
	if ( 'converted' !== $status && function_exists( 'mankai_admin_portal_url' ) ) {
		$conv_url = wp_nonce_url( mankai_admin_portal_url( 'leads', array( 'cp_convert_lead' => $lead_id ) ), 'mankai_fb_convert_' . $lead_id );
	}

	$del_url = function_exists( 'mankai_admin_portal_url' )
		? wp_nonce_url( mankai_admin_portal_url( 'leads', array( 'cp_delete_lead' => $lead_id ) ), 'mankai_fb_delete_' . $lead_id )
		: '';

	$comm_url = $inbox_url;

	// B4-17: `converted_to` may be a live session or an old client project
	// with no staff screen at all. Reuse the single resolver leads-page.php
	// already got right; it returns '' for anything but a session.
	$proj_detail_url = ( $proj && function_exists( 'mankai_portal_admin_converted_lead_entity_url' ) )
		? mankai_portal_admin_converted_lead_entity_url( $proj )
		: '';

	return array(
		'_cp_ws_kind'        => 'lead',
		'lead_id'            => $lead_id,
		'inbox_url'          => $inbox_url,
		'show_appointment'   => ( $can_schedule && ! $is_sessions_mode ),
		'create_session_url' => ( $can_schedule && $is_sessions_mode ) ? $create_session_url : '',
		'lead_quote_url'     => $lead_quote_url,
		'status'             => $status,
		'proj_detail_url'    => $proj_detail_url,
		'conv_url'           => $conv_url,
		'comm_url'           => $comm_url,
		'del_url'            => $del_url,
	);
}

/**
 * User (client account) action-sheet args - mirrors the profile shell command
 * bar's argument set so the same sheet renderer can be reused.
 *
 * @param int $uid User ID.
 * @return array<string, mixed>
 */
function mankai_workspace_clients_user_action_sheet_args( $uid ) {
	$uid  = absint( $uid );
	$user = get_userdata( $uid );
	if ( ! $user ) {
		return array();
	}

	$email     = (string) $user->user_email;
	$work_args = function_exists( 'mankai_admin_portal_profile_work_action_args' ) ? mankai_admin_portal_profile_work_action_args( $uid ) : array();
	$is_photo  = ! empty( $work_args['is_photo'] );

	$quote_url = function_exists( 'mankai_quote_portal_new_quote_url' )
		? mankai_quote_portal_new_quote_url( $uid, 0 )
		: ( function_exists( 'mankai_admin_portal_url' )
			? mankai_admin_portal_url(
				'quotes',
				array(
					'cp_new_quote' => 1,
					'cp_user_id'   => $uid,
				)
			)
			: '' );

	$create_entity_url = (string) ( $work_args['create_entity_url'] ?? '' );
	if ( '' === $create_entity_url && function_exists( 'mankai_admin_portal_url' ) ) {
		$create_entity_url = mankai_admin_portal_url(
			'sessions',
			array(
				'cp_quick_session' => '1',
				'cp_user_id'       => $uid,
			)
		);
	}

	$inbox_url = function_exists( 'mankai_crm_ux_get_inbox_conversation_url' )
		? mankai_crm_ux_get_inbox_conversation_url( $email, $uid )
		: ( function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'communications' ) : '#' );

	$out = array(
		'inbox_url'            => $inbox_url,
		'comm_base'            => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'communications' ) : '#',
		'wp_edit_url'          => get_edit_user_link( $uid ),
		'edit_account_url'     => mankai_workspace_url( mankai_workspace_clients_provider_min(), array( 'cp_edit_user' => $uid ) ),
		'user_id'              => $uid,
		'pw_reset_nonce'       => wp_create_nonce( 'mankai_portal_send_password_reset' ),
		'quote_url'            => $quote_url,
		'create_entity_url'    => $create_entity_url,
		'is_photo'             => $is_photo,
		'all_entities_url'     => (string) ( $work_args['all_entities_url'] ?? ( function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'sessions' ) : '' ) ),
		'bookkeeping_url'      => function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'payment-records' ) : '',
		'activity_archive_url' => '',
		'payments_archive_url' => function_exists( 'mankai_portal_get_admin_payment_records_page_url' )
			? mankai_portal_get_admin_payment_records_page_url( array( 'cp_pr_client' => $uid ) )
			: ( function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url( 'payment-records', array( 'cp_pr_client' => $uid ) ) : '' ),
	);
	if ( function_exists( 'mankai_admin_portal_profile_work_action_args' ) ) {
		$out = array_merge( $out, mankai_admin_portal_profile_work_action_args( $uid ) );
	}
	return $out;
}
