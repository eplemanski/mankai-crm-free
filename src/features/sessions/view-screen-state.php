<?php
/**
 * Staff session view (mankai_portal_admin_render_session_view_screen(), also the sessions workspace's detail
 * pane): the values it shows, read in the order the screen has always read them, into one array keyed by the
 * screen's variable names.
 *
 * Loaded from sessions-page.php.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything the session view shows and its command bar links to, read in the order the screen has always
 * read it, keyed by the screen's variable names.
 *
 * @param int $session_id Session post ID.
 * @return array<string, mixed>
 */
function mankai_portal_admin_session_view_state( $session_id ) {
	$state = mankai_portal_admin_session_view_record_urls( $session_id );
	$state = array_merge( $state, mankai_portal_admin_session_view_manage_urls( $session_id, $state['sess_list_ctx'] ) );
	$state = array_merge( $state, mankai_portal_admin_session_view_documents_and_archives( $session_id, $state['sess_list_ctx'] ) );
	$state = array_merge( $state, mankai_portal_admin_session_view_status_client( $state['meta'] ) );
	$state = array_merge( $state, mankai_portal_admin_session_view_type_contract( $session_id, $state['meta'], $state['sv_doc_instances'] ) );
	$state = array_merge( $state, mankai_portal_admin_session_view_money( $session_id, $state['meta'] ) );
	$state = array_merge( $state, mankai_portal_admin_session_view_gallery( $session_id ) );
	$state = array_merge( $state, mankai_portal_admin_session_view_schedule( $state['meta'] ) );
	$state = array_merge(
		$state,
		mankai_portal_admin_session_view_questionnaire( $session_id, $state['meta'], $state['pay_primary_header'], $state['contract_req_sv'], $state['sv_is_signed'], $state['current_type_data'] )
	);
	return array_merge( $state, mankai_portal_admin_session_view_shell_links( $session_id, $state['meta'], $state['client_id'], $state['current_status'] ) );
}

/**
 * The session's stored fields, the list filters it was opened from, and its back, edit, payment and
 * add-expense links.
 *
 * @param int $session_id Session post ID.
 * @return array<string, mixed> meta, sess_list_ctx, back_url, edit_url, payment_url and expense_add_url.
 */
function mankai_portal_admin_session_view_record_urls( $session_id ) {
	$field_map = mankai_portal_get_session_admin_field_map();
	$meta      = array();
	foreach ( $field_map as $mk => $mt ) {
		$meta[ $mk ] = get_post_meta( $session_id, mankai_portal_meta_key( $mk ), true );
	}

	// ── URLs ──
	$sess_list_ctx = mankai_portal_sessions_list_context_query();
	$back_url      = mankai_admin_portal_url( 'sessions', $sess_list_ctx );

	$edit_url = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
		? mankai_admin_portal_url( 'sessions', array_merge( $sess_list_ctx, array( 'cp_edit_session' => $session_id ) ) )
		: add_query_arg(
			array_merge(
				$sess_list_ctx,
				array(
					'page'            => 'mankai-crm-menu',
					'cp_edit_session' => $session_id,
				)
			),
			admin_url( 'admin.php' )
		);

	$payment_url = mankai_portal_session_payment_panel_url( $session_id, $sess_list_ctx );

	$expense_add_url = '';
	if ( function_exists( 'mankai_portal_user_can_manage_finance' ) && mankai_portal_user_can_manage_finance() && function_exists( 'mankai_portal_get_admin_expenses_page_url' ) ) {
		$expense_add_url = mankai_portal_get_admin_expenses_page_url(
			array(
				'cp_ex_edit'    => '0',
				'cp_ex_account' => (string) $session_id,
			)
		);
	}

	return array(
		'meta'            => $meta,
		'sess_list_ctx'   => $sess_list_ctx,
		'back_url'        => $back_url,
		'edit_url'        => $edit_url,
		'payment_url'     => $payment_url,
		'expense_add_url' => $expense_add_url,
	);
}

/**
 * The session's delete, update and documents links.
 *
 * @param int                   $session_id    Session post ID.
 * @param array<string, string> $sess_list_ctx The list filters it was opened from.
 * @return array<string, string> delete_url, post_update_url (escaped) and doc_manage_url.
 */
function mankai_portal_admin_session_view_manage_urls( $session_id, $sess_list_ctx ) {
	$delete_url = mankai_admin_portal_url( 'sessions', array_merge( $sess_list_ctx, array( 'cp_delete_session' => $session_id ) ) );

	$post_update_url = esc_url( mankai_admin_portal_url( 'sessions', array_merge( $sess_list_ctx, array( 'cp_session_post_update' => $session_id ) ) ) );

	$doc_manage_url = mankai_admin_portal_url( 'sessions', array_merge( $sess_list_ctx, array( 'cp_doc_manage' => $session_id ) ) );

	return array(
		'delete_url'      => $delete_url,
		'post_update_url' => $post_update_url,
		'doc_manage_url'  => $doc_manage_url,
	);
}

/**
 * The session's documents and their button label, its payments and updates archive links (escaped), the
 * entity panels' nonce and whether quick file upload is on.
 *
 * @param int                   $session_id    Session post ID.
 * @param array<string, string> $sess_list_ctx The list filters it was opened from.
 * @return array<string, mixed>
 */
function mankai_portal_admin_session_view_documents_and_archives( $session_id, $sess_list_ctx ) {
	$sv_doc_instances = function_exists( 'mankai_portal_doc_get_project_instances' ) ? mankai_portal_doc_get_project_instances( $session_id ) : array();
	$sv_doc_btn_lbl   = function_exists( 'mankai_portal_doc_hub_button_label' ) ? mankai_portal_doc_hub_button_label( $sv_doc_instances ) : __( 'Documents', 'mankai-crm' );

	$documents = $sv_doc_instances;
	$doc_cats  = function_exists( 'mankai_portal_doc_get_categories' ) ? mankai_portal_doc_get_categories() : array();

	$arch_q_base       = array_merge( $sess_list_ctx, array( 'cp_session_id' => $session_id ) );
	$arch_payments_url = esc_url( mankai_admin_portal_url( 'sessions', array_merge( $arch_q_base, array( 'cp_session_archive' => 'payments' ) ) ) );
	$arch_updates_url  = esc_url( mankai_admin_portal_url( 'sessions', array_merge( $arch_q_base, array( 'cp_session_archive' => 'updates' ) ) ) );

	$entity_panel_nonce = wp_create_nonce( 'mankai_portal_entity_panel' );

	$is_photographer_portal  = function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' );
	$show_quick_upload_files = function_exists( 'mankai_portal_session_show_quick_upload_files' ) && mankai_portal_session_show_quick_upload_files();

	return array(
		'sv_doc_instances'        => $sv_doc_instances,
		'sv_doc_btn_lbl'          => $sv_doc_btn_lbl,
		'documents'               => $documents,
		'arch_payments_url'       => $arch_payments_url,
		'arch_updates_url'        => $arch_updates_url,
		'entity_panel_nonce'      => $entity_panel_nonce,
		'show_quick_upload_files' => $show_quick_upload_files,
	);
}

/**
 * The session's status, and its client: the Inbox link to write to them.
 *
 * @param array<string, mixed> $meta The session's stored fields.
 * @return array<string, mixed> current_status, status_label, client_id, client_mailto and sess_email_panel_url.
 */
function mankai_portal_admin_session_view_status_client( $meta ) {
	// ── Status ──
	$status_options = mankai_get_session_status_options();
	$current_status = function_exists( 'mankai_portal_session_status_display_slug' )
		? mankai_portal_session_status_display_slug( (string) $meta['session_status'] )
		: sanitize_key( (string) $meta['session_status'] );
	if ( '' === $current_status ) {
		$current_status = 'booked'; }
	$status_label = mankai_get_session_status_label( $current_status );

	$status_color_map = array(
		'payment_pending' => '#b45309',
		'booked'          => '#1d4ed8',
		'shoot_completed' => '#0f766e',
		'delivered'       => '#166534',
		'cancelled'       => '#dc2626',
		'no_show'         => '#b45309',
	);
	$status_bg        = $status_color_map[ $current_status ] ?? '#525252';

	// ── Client ──
	$client_id            = absint( $meta['client_user_id'] );
	$client               = $client_id ? get_user_by( 'id', $client_id ) : null;
	$client_label         = $client ? esc_html( $client->display_name ) : ( $client_id ? 'User #' . $client_id : '-' );
	$client_email_raw     = ( $client && is_email( $client->user_email ) ) ? $client->user_email : '';
	$client_mailto        = '';
	$sess_email_panel_url = '';
	if ( $client_id > 0 || $client_email_raw ) {
		// Actions pane: open the client's Inbox conversation (not mailto / compose).
		if ( function_exists( 'mankai_crm_ux_get_inbox_conversation_url' ) ) {
			$client_mailto = mankai_crm_ux_get_inbox_conversation_url( $client_email_raw, $client_id );
		} elseif ( $client_email_raw ) {
			$comm_base     = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
				? mankai_admin_portal_url( 'communications' )
				: admin_url( 'admin.php?page=mankai-crm-menu-communications' );
			$client_mailto = add_query_arg( 'csearch', $client_email_raw, $comm_base );
		}
	}

	$client_profile_url = ( $client_id > 0 && function_exists( 'mankai_portal_client_profile_url' ) )
		? mankai_portal_client_profile_url( $client_id )
		: '';

	return array(
		'current_status'       => $current_status,
		'status_label'         => $status_label,
		'client_id'            => $client_id,
		'client_mailto'        => $client_mailto,
		'sess_email_panel_url' => $sess_email_panel_url,
	);
}

/**
 * The session's type (what it was booked with), its contract (required, attached, signed) and the workflows.
 *
 * @param int                  $session_id       Session post ID.
 * @param array<string, mixed> $meta             The session's stored fields.
 * @param array<int, mixed>    $sv_doc_instances The session's documents.
 * @return array<string, mixed>
 */
function mankai_portal_admin_session_view_type_contract( $session_id, $meta, $sv_doc_instances ) {
	// ── Session type ──
	$settings         = function_exists( 'mankai_portal_get_portal_foundation_settings' ) ? mankai_portal_get_portal_foundation_settings() : array();
	$session_types    = is_array( $settings['session_types'] ?? null ) ? $settings['session_types'] : array();
	$session_type_map = array();
	foreach ( $session_types as $st ) {
		$stkey = sanitize_key( (string) ( $st['key'] ?? '' ) );
		if ( $stkey ) {
			$session_type_map[ $stkey ] = $st; }
	}
	$current_type_key   = sanitize_key( (string) $meta['session_type'] );
	$current_type_data  = function_exists( 'mankai_portal_session_type_row' ) ? mankai_portal_session_type_row( $session_id ) : ( $session_type_map[ $current_type_key ] ?? array() );
	$current_type_label = sanitize_text_field( (string) mankai_get_session_type_label( $current_type_key ) );

	$sv_has_contract_list = '0';
	foreach ( $sv_doc_instances as $sdi ) {
		if ( ! empty( $sdi['signed'] ) || ! empty( $sdi['signed_at'] ) ) {
			$sv_has_contract_list = 'signed';
			break;
		}
		$sv_has_contract_list = 'attached';
	}
	$sv_contract_signed_meta = get_post_meta( $session_id, 'mankai_contract_signed', true );
	$sv_is_signed            = ( $sv_contract_signed_meta && '0' !== (string) $sv_contract_signed_meta ) || 'signed' === $sv_has_contract_list;
	$contract_req_sv         = function_exists( 'mankai_portal_session_is_contract_required' )
		? mankai_portal_session_is_contract_required( $session_id )
		: ! empty( $current_type_data['contract_required'] );
	$needs_contract_row      = $contract_req_sv && ! $sv_is_signed;
	$wf_list                 = function_exists( 'mankai_portal_wf_get_all' ) ? mankai_portal_wf_get_all() : array();

	return array(
		'current_type_data'       => $current_type_data,
		'sv_has_contract_list'    => $sv_has_contract_list,
		'sv_contract_signed_meta' => $sv_contract_signed_meta,
		'sv_is_signed'            => $sv_is_signed,
		'contract_req_sv'         => $contract_req_sv,
		'wf_list'                 => $wf_list,
	);
}

/**
 * The session's money: currency, total, paid, remaining, the retainer with its sales tax, and whether payment
 * leads the header or a retainer is still owed.
 *
 * @param int                  $session_id Session post ID.
 * @param array<string, mixed> $meta       The session's stored fields.
 * @return array<string, mixed>
 */
function mankai_portal_admin_session_view_money( $session_id, $meta ) {
	// ── Financial data ──
	$sv_cur_def = function_exists( 'mankai_portal_get_default_currency' ) ? mankai_portal_get_default_currency() : 'USD';
	$currency   = mankai_portal_sessions_admin_effective_currency(
		// phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- moved unchanged (sweep 5).
		strtoupper( sanitize_text_field( (string) $meta['currency'] ) ) ?: $sv_cur_def
	);
	$total    = function_exists( 'mankai_portal_get_billable_total_amount' )
		? (float) mankai_portal_get_billable_total_amount( $session_id )
		: (float) mankai_portal_sanitize_decimal( (string) $meta['total_amount'] );
	$retainer = (float) mankai_portal_sanitize_decimal( (string) $meta['retainer_amount'] );

	$paid = mankai_portal_calc_paid_to_date( $session_id );

	$remaining          = function_exists( 'mankai_portal_calc_remaining' )
		? max( 0.0, (float) mankai_portal_calc_remaining( $session_id ) )
		: max( 0.0, $total - $paid );
	$pct_paid           = $total > 0 ? min( 100, round( ( $paid / $total ) * 100 ) ) : 0;
	$tol                = defined( 'MANKAI_PORTAL_TOLERANCE' ) ? (float) MANKAI_PORTAL_TOLERANCE : 0.01;
	$pay_primary_header = ( $remaining > $tol );
	$retainer_display   = $retainer;
	if ( $retainer > 0 && function_exists( 'mankai_portal_entity_sales_tax_enabled' ) && mankai_portal_entity_sales_tax_enabled( $session_id ) ) {
		$_se_rate = function_exists( 'mankai_portal_get_effective_tax_rate' ) ? (float) mankai_portal_get_effective_tax_rate( $session_id ) : 0.0;
		if ( $_se_rate > 0 ) {
			$_se_tax          = function_exists( 'mankai_portal_round_money' ) ? mankai_portal_round_money( $retainer * ( $_se_rate / 100 ) ) : round( $retainer * ( $_se_rate / 100 ), 2 );
			$retainer_display = $retainer + $_se_tax;
		}
	}
	$needs_retainer_row = mankai_portal_session_retainer_still_owed( $session_id, $retainer_display, $paid, $tol );

	return array(
		'currency'           => $currency,
		'total'              => $total,
		'paid'               => $paid,
		'remaining'          => $remaining,
		'tol'                => $tol,
		'pay_primary_header' => $pay_primary_header,
		'retainer_display'   => $retainer_display,
		'needs_retainer_row' => $needs_retainer_row,
	);
}

/**
 * The session's gallery: its status, title, delivery date, edit link and mode, and the deliver nonce.
 *
 * @param int $session_id Session post ID.
 * @return array<string, mixed>
 */
function mankai_portal_admin_session_view_gallery( $session_id ) {
	// ── Gallery ──
	$gallery_id     = absint( get_post_meta( $session_id, 'mankai_gallery_id', true ) );
	$gallery_status = $gallery_id ? (string) get_post_meta( $gallery_id, 'mankai_gallery_status', true ) : '';
	// phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- moved unchanged (sweep 5).
	$gallery_title        = $gallery_id ? ( get_the_title( $gallery_id ) ?: __( 'Gallery', 'mankai-crm' ) ) : '';
	$gallery_images       = $gallery_id ? absint( get_post_meta( $gallery_id, 'mankai_image_count', true ) ) : 0;
	$gallery_delivered_at = $gallery_id ? (string) get_post_meta( $gallery_id, 'mankai_delivered_at', true ) : '';
	$gallery_url          = '';
	if ( $gallery_id ) {
		$gal_args = array( 'cp_edit_gallery' => $gallery_id );
		if ( function_exists( 'mankai_admin_portal_merge_continuity_args' ) ) {
			$gal_args = mankai_admin_portal_merge_continuity_args( $gal_args, 'session', $session_id );
		}
		$gallery_url = ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) )
			? mankai_admin_portal_url( 'galleries', $gal_args )
			: add_query_arg(
				array(
					'page'            => 'mankai-crm-menu-galleries',
					'cp_edit_gallery' => $gallery_id,
				),
				admin_url( 'admin.php' )
			);
	}
	// phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- moved unchanged (sweep 5).
	$gallery_mode  = $gallery_id ? ( (string) get_post_meta( $gallery_id, 'mankai_gallery_mode', true ) ?: 'standard' ) : '';
	$deliver_nonce = wp_create_nonce( 'mankai_session_deliver_gal_' . $session_id );

	return array(
		'gallery_id'           => $gallery_id,
		'gallery_status'       => $gallery_status,
		'gallery_title'        => $gallery_title,
		'gallery_delivered_at' => $gallery_delivered_at,
		'gallery_url'          => $gallery_url,
		'gallery_mode'         => $gallery_mode,
		'deliver_nonce'        => $deliver_nonce,
	);
}

/**
 * The session's date, time, length and place, as stored and as the screen shows them.
 *
 * @param array<string, mixed> $meta The session's stored fields.
 * @return array<string, mixed> session_date_raw, session_date_fmt, session_time_raw, duration_min and location_fmt.
 */
function mankai_portal_admin_session_view_schedule( $meta ) {
	// ── Date formatting helpers ──
	$session_date_raw = (string) $meta['session_date'];
	$session_date_fmt = $session_date_raw ? mankai_portal_client_date_wall( 'long_weekday', strtotime( $session_date_raw ) ) : '-';
	$session_time_raw = (string) ( $meta['session_time'] ?? '' );
	$duration_min     = absint( $meta['session_duration'] );
	// phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- moved unchanged (sweep 5).
	$location_fmt = sanitize_text_field( (string) $meta['session_location'] ) ?: '-';

	return array(
		'session_date_raw' => $session_date_raw,
		'session_date_fmt' => $session_date_fmt,
		'session_time_raw' => $session_time_raw,
		'duration_min'     => $duration_min,
		'location_fmt'     => $location_fmt,
	);
}

/**
 * The session's questionnaire: done or not, its form, the client's fill link, the answers, and whether the
 * type requires one.
 *
 * @param int                  $session_id         Session post ID.
 * @param array<string, mixed> $meta               The session's stored fields.
 * @param bool                 $pay_primary_header Whether a balance is still due (payment leads the header).
 * @param bool                 $contract_req_sv    Whether the session needs a signed contract.
 * @param bool                 $sv_is_signed       Whether the contract is signed.
 * @param array<string, mixed> $current_type_data  The session's type, as it was booked.
 * @return array<string, mixed>
 */
function mankai_portal_admin_session_view_questionnaire( $session_id, $meta, $pay_primary_header, $contract_req_sv, $sv_is_signed, $current_type_data ) {
	// ── Questionnaire (session view + checklist) ──
	$questionnaire_done = function_exists( 'mankai_portal_is_session_questionnaire_done_for_ui' )
		? mankai_portal_is_session_questionnaire_done_for_ui( $session_id )
		: ! empty( $meta['questionnaire_completed'] );
	$sv_q_form_ref      = get_post_meta( $session_id, '_mankai_questionnaire_form_id', true );
	$sv_q_fill          = '';
	if ( ! $questionnaire_done && $sv_q_form_ref && function_exists( 'mankai_fb_get_session_questionnaire_fill_url' ) ) {
		$sv_q_fill = mankai_fb_get_session_questionnaire_fill_url( $session_id );
	}
	$sv_q_main_cta    = $sv_q_fill && ! $pay_primary_header && ! ( $contract_req_sv && ! $sv_is_signed );
	$sv_q_answers     = function_exists( 'mankai_fb_get_questionnaire_answers' ) ? mankai_fb_get_questionnaire_answers( $session_id ) : array();
	$sv_q_form_struct = function_exists( 'mankai_fb_get_form_for_post' ) ? mankai_fb_get_form_for_post( $session_id ) : null;
	$sv_q_req_type    = ! empty( $current_type_data['questionnaire_required'] );
	// Always offer the row + panel so staff can attach a form after booking,
	// even when the session type does not require a questionnaire.
	$sv_show_q_card = true;

	return array(
		'questionnaire_done' => $questionnaire_done,
		'sv_q_form_ref'      => $sv_q_form_ref,
		'sv_q_fill'          => $sv_q_fill,
		'sv_q_answers'       => $sv_q_answers,
		'sv_q_form_struct'   => $sv_q_form_struct,
		'sv_q_req_type'      => $sv_q_req_type,
		'sv_show_q_card'     => $sv_show_q_card,
	);
}

/**
 * The command bar's client and quote links, and whether the session is over (delivered, cancelled, no-show).
 *
 * @param int                  $session_id     Session post ID.
 * @param array<string, mixed> $meta           The session's stored fields.
 * @param int                  $client_id      The client's user ID (0 for none).
 * @param string               $current_status The session's status slug.
 * @return array<string, mixed> sv_open_client_url, sv_shell_terminal and sv_source_quote_view_url.
 */
function mankai_portal_admin_session_view_shell_links( $session_id, $meta, $client_id, $current_status ) {
	$session_code_display = sanitize_text_field( (string) ( $meta['session_code'] ?? '' ) );

	$sv_open_client_url = '';
	if ( $client_id ) {
		if ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) ) {
			$sv_open_client_url = mankai_admin_portal_url( 'users', array( 'cp_user_id' => $client_id ) );
		} else {
			$sv_open_client_url = add_query_arg(
				array(
					'page'       => 'mankai-crm-menu-users',
					'cp_user_id' => $client_id,
				),
				admin_url( 'admin.php' )
			);
		}
	}

	$sv_shell_terminal = in_array( $current_status, array( 'delivered', 'cancelled', 'canceled', 'no_show' ), true );

	$sv_source_quote_view_url = '';
	$sv_source_quote_id_shell = absint( get_post_meta( $session_id, '_mankai_source_quote_id', true ) );
	if ( $sv_source_quote_id_shell && function_exists( 'mankai_quote_portal_view_url' ) ) {
		$sv_source_quote_view_url = mankai_quote_portal_view_url( $sv_source_quote_id_shell );
	}

	return array(
		'sv_open_client_url'       => $sv_open_client_url,
		'sv_shell_terminal'        => $sv_shell_terminal,
		'sv_source_quote_view_url' => $sv_source_quote_view_url,
	);
}
