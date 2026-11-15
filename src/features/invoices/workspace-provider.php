<?php
/**
 * Invoices provider for the Workspace (navigator views, list rows, counts,
 * the view pane and its action bar). Business logic stays in features/invoices/
 * (domain.php, document.php); this file adapts it to the
 * workspace contract. The list/data callbacks live in workspace-data.php, the
 * view pane (the invoice sheet under a staff strip) in workspace-detail.php.
 *
 * Record scope matches the classic hub: standalone mankai_crm_invoice plus
 * session ledger accounts. The pane has no edit mode: standalone
 * invoices open the full-screen editor (route invoices-edit, editor.php), job
 * accounts hand off to their own workspace, and an old `cp_edit_invoice` link
 * shows the invoice.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The session an invoice account belongs to: the account itself for a
 * session, the linked session for a standalone invoice made from one.
 *
 * A polymorphic `mankai_invoice_source_project_id` that points at anything but a
 * session (an old client project) has none.
 *
 * @param int    $pid  Invoice or ledger-account post ID.
 * @param string $kind Account kind: 'sess' or standalone.
 * @return int Session post ID, or 0.
 */
function mankai_workspace_invoices_source_session_id( $pid, $kind ) {
	$pid = absint( $pid );
	if ( 'sess' === $kind ) {
		return $pid;
	}
	$src = absint( get_post_meta( $pid, 'mankai_invoice_source_project_id', true ) );
	return ( $src && defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === get_post_type( $src ) ) ? $src : 0;
}

/**
 * A session in the sessions workspace.
 *
 * @param int $session_id Session post ID.
 * @return string
 */
function mankai_workspace_invoices_session_url( $session_id ) {
	return mankai_workspace_url(
		array(
			'entity' => 'session',
			'route'  => 'sessions',
		),
		array( 'cp_session_id' => absint( $session_id ) )
	);
}

/**
 * A client in the clients workspace.
 *
 * @param int $user_id Client user ID.
 * @return string
 */
function mankai_workspace_invoices_client_url( $user_id ) {
	return mankai_workspace_url(
		array(
			'entity' => 'client',
			'route'  => 'users',
		),
		array( 'cp_user_id' => absint( $user_id ) )
	);
}

/**
 * Resolve the "open the record this invoice belongs to" link.
 *
 * @param int    $pid  Invoice or ledger-account post ID.
 * @param string $kind Account kind: 'sess' or standalone.
 * @return array{0:string,1:string} URL and label; both empty when there is nowhere to go.
 */
function mankai_portal_invoice_source_open_link( $pid, $kind ) {
	$session_id = mankai_workspace_invoices_source_session_id( $pid, $kind );
	if ( ! $session_id ) {
		return array( '', '' );
	}
	return array(
		mankai_workspace_invoices_session_url( $session_id ),
		'sess' === $kind ? __( 'Open session', 'mankai-crm' ) : __( 'Open linked session', 'mankai-crm' ),
	);
}

/**
 * Provider config for invoices.
 *
 * @return array
 */
function mankai_workspace_invoices_provider() {
	return array(
		'entity'              => 'invoice',
		'route'               => 'invoices',
		'cpt'                 => defined( 'MANKAI_PORTAL_INVOICE_CPT' ) ? MANKAI_PORTAL_INVOICE_CPT : 'mankai_crm_invoice',
		'id_param'            => 'cp_invoice_id',
		// No render_edit: the shell shows the invoice for a cp_edit_invoice link.
		'edit_param'          => 'cp_edit_invoice',
		// Read by the shell's boot data; no form in the pane carries it.
		'form_id'             => 'cp-gen-inv-form',
		'default_view'        => mankai_workspace_invoices_list_default_view(),
		'views'               => mankai_workspace_invoices_list_views(),
		'grouped_views'       => array_keys( mankai_workspace_invoices_list_views() ),
		'statuses'            => array(
			'draft'    => __( 'Draft', 'mankai-crm' ),
			'open'     => __( 'Open', 'mankai-crm' ),
			'partial'  => __( 'Partial', 'mankai-crm' ),
			'overdue'  => __( 'Overdue', 'mankai-crm' ),
			'paid'     => __( 'Paid', 'mankai-crm' ),
			'refunded' => __( 'Refunded', 'mankai-crm' ),
			'canceled' => __( 'Cancelled', 'mankai-crm' ),
			'inactive' => __( 'Inactive', 'mankai-crm' ),
		),
		'attention'           => array(
			'overdue'   => __( 'Overdue', 'mankai-crm' ),
			'due_today' => __( 'Payment due today', 'mankai-crm' ),
			'stale'     => __( 'Gone quiet', 'mankai-crm' ),
		),
		'hide_zero_attention' => true,
		'labels'              => array(
			'nav_aria'           => __( 'Invoice views', 'mankai-crm' ),
			'list_aria'          => __( 'Invoices list', 'mankai-crm' ),
			'main_aria'          => __( 'Selected invoice', 'mankai-crm' ),
			'new'                => __( '+ New invoice', 'mankai-crm' ),
			'search_placeholder' => __( 'Search invoices…', 'mankai-crm' ),
			'back_to_list'       => __( 'Back to invoices list', 'mankai-crm' ),
			'empty_title'        => __( 'Select an invoice', 'mankai-crm' ),
			'empty_text'         => __( 'Pick an invoice from the list to review its balance, payments, and next steps in one place.', 'mankai-crm' ),
			'empty_first_title'  => __( 'Create your first invoice', 'mankai-crm' ),
			'empty_first_text'   => __( 'Invoices track what clients owe you. Create one, and payments, balances, and reminders are handled here.', 'mankai-crm' ),
			'empty_first_cta'    => __( '+ Create your first invoice', 'mankai-crm' ),
			'list_empty_title'   => __( 'Nothing here', 'mankai-crm' ),
			'list_empty_text'    => __( 'No invoices match this view. Try another view or clear the filters.', 'mankai-crm' ),
			'gone'               => __( 'This invoice is no longer available. It may have been deleted.', 'mankai-crm' ),
			'saved'              => __( 'Invoice saved.', 'mankai-crm' ),
		),
		'panel_titles'        => array(),
		'empty_icon'          => 'dashicons-media-spreadsheet',
		'empty_illustration'  => 'retainer-due',
		'new_url'             => 'mankai_workspace_invoices_new_url',
		'validate_record'     => 'mankai_workspace_invoices_validate_record',
		'query_page'          => 'mankai_workspace_invoices_query_page',
		'row_group'           => 'mankai_workspace_invoices_row_group',
		'render_row'          => 'mankai_workspace_invoices_render_row',
		'counts'              => 'mankai_workspace_invoices_counts',
		'render_detail'       => 'mankai_workspace_invoices_render_detail',
		'header_meta'         => 'mankai_workspace_invoices_header_meta',
		// Edit goes to the invoice editor, so the bar's Edit is the provider's own.
		'view_actions'        => 'mankai_workspace_invoices_view_actions',
		'view_toolbar_edit'   => false,
		'action_sheet_args'   => 'mankai_workspace_invoices_action_sheet_args',
		'action_sheet_render' => 'mankai_workspace_invoices_action_sheet_render',
		'default_record'      => 'mankai_workspace_invoices_default_record',
	);
}

/**
 * Minimal provider slice for URL building.
 *
 * @return array
 */
function mankai_workspace_invoices_provider_min() {
	return array(
		'entity' => 'invoice',
		'route'  => 'invoices',
	);
}

/**
 * New-invoice URL (full-page create screen - a workspace subview).
 *
 * @return string
 */
function mankai_workspace_invoices_new_url() {
	return function_exists( 'mankai_portal_get_admin_new_invoice_job_url' )
		? mankai_portal_get_admin_new_invoice_job_url()
		: mankai_workspace_url( mankai_workspace_invoices_provider_min(), array( 'cp_new_invoice' => 1 ) );
}

/**
 * The validate_record provider callback: any billable account (standalone invoice
 * incl. drafts, or a published session ledger account).
 *
 * @param int    $id      Record ID.
 * @param string $context 'state' or 'ajax'.
 * @return bool
 */
function mankai_workspace_invoices_validate_record( $id, $context = 'state' ) {
	unset( $context );
	$id = (int) $id;
	if ( $id <= 0 ) {
		return false;
	}
	$pt = get_post_type( $id );
	if ( ! $pt ) {
		return false;
	}
	$status = get_post_status( $id );

	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $pt ) {
		return in_array( $status, array( 'publish', 'draft', 'pending' ), true );
	}
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $pt ) {
		return 'publish' === $status;
	}
	return false;
}

/**
 * The address key a link to a billing account uses. A record the workspace opens is linked the way the workspace
 * addresses it (cp_invoice_id), which its browser-drawn screen takes too; the PHP page reads the old account key
 * (cp_invoice_account) as the same record, so either opens the same thing there. A record the workspace refuses keeps
 * the old key, whose explanation screen only the PHP page prints.
 *
 * @param int $id Record ID (an invoice or a session).
 * @return string cp_invoice_id or cp_invoice_account.
 */
function mankai_workspace_invoices_link_key( $id ) {
	return mankai_workspace_invoices_validate_record( $id ) ? 'cp_invoice_id' : 'cp_invoice_account';
}

/**
 * Account kind: inv | sess | '' (invalid).
 *
 * @param int $pid Account ID.
 * @return string
 */
function mankai_workspace_invoices_record_kind( $pid ) {
	$pt = get_post_type( absint( $pid ) );
	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $pt ) {
		return 'inv';
	}
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $pt ) {
		return 'sess';
	}
	return '';
}

/**
 * Live status slug for one account (fresh, not from the cached snapshot -
 * used by the pane header + action sheet after mutations).
 *
 * @param int $pid Account ID.
 * @return string
 */
function mankai_workspace_invoices_live_status( $pid ) {
	$pid  = absint( $pid );
	$post = get_post( $pid );
	if ( ! $post ) {
		return '';
	}
	$paid = (float) mankai_portal_calc_paid_to_date( $pid );
	$rem  = (float) mankai_portal_calc_remaining( $pid );
	return mankai_workspace_invoices_rec_status_slug( $post, $paid, $rem );
}

/**
 * Whether the account's content may be edited in the invoice editor:
 * standalone invoices only, and never after completed payments (the editor
 * and its save enforce the same lock).
 *
 * @param int $pid Account ID.
 * @return bool
 */
function mankai_workspace_invoices_can_edit( $pid ) {
	$pid = absint( $pid );
	if ( 'inv' !== mankai_workspace_invoices_record_kind( $pid ) ) {
		return false;
	}
	if ( mankai_portal_entity_has_completed_payments( $pid ) ) {
		return false;
	}
	return true;
}

/**
 * Pane-header meta for an invoice account.
 *
 * @param int $pid Account ID.
 * @return array{title:string,status:string,status_label:string,can_edit:bool}
 */
function mankai_workspace_invoices_header_meta( $pid ) {
	$pid    = absint( $pid );
	$status = mankai_workspace_invoices_live_status( $pid );
	$pill   = function_exists( 'mankai_workspace_invoices_status_pill' ) ? mankai_workspace_invoices_status_pill( $status ) : array( 'label' => $status );
	return array(
		'title'        => html_entity_decode( get_the_title( $pid ), ENT_QUOTES, 'UTF-8' ),
		'status'       => $status,
		'status_label' => (string) ( $pill['label'] ?? $status ),
		'can_edit'     => mankai_workspace_invoices_can_edit( $pid ),
	);
}

/**
 * Default account to open on workspace landing: the first row of the default
 * view (the most overdue invoice, else the next one due, else the newest).
 *
 * @return int Account ID or 0.
 */
function mankai_workspace_invoices_default_record() {
	$state = array(
		'id'        => 0,
		'mode'      => '',
		'view'      => mankai_workspace_invoices_list_default_view(),
		'status'    => '',
		'attention' => '',
		'search'    => '',
	);
	$recs  = mankai_workspace_invoices_filtered_records( $state );
	return ! empty( $recs ) ? (int) $recs[0]['id'] : 0;
}

// ─────────────────────────────────────────────────────────────────────────────
// Action bar
// ─────────────────────────────────────────────────────────────────────────────

/**
 * The view_actions provider callback: the bar's primary Edit, a link to the
 * invoice editor for a standalone invoice that can still be edited. Sessions
 * get none; Actions > Open session hands them off.
 *
 * @param int $pid Account ID.
 * @return void
 */
function mankai_workspace_invoices_view_actions( $pid ) {
	$data = mankai_workspace_invoices_buttons_data( absint( $pid ) );
	if ( $data ) {
		mankai_workspace_record_part( 'record-buttons', $data, 'mankai_workspace_render_record_buttons' );
	}
}

/**
 * The bar's Edit button as data: a link to the invoice editor for a standalone invoice that can still be edited.
 *
 * @param int $pid Account ID.
 * @return array<string,mixed> { edit, next }, or an empty array when there is no button.
 */
function mankai_workspace_invoices_buttons_data( $pid ) {
	if ( ! function_exists( 'mankai_portal_invoice_editor_url' ) || ! mankai_workspace_invoices_can_edit( $pid ) ) {
		return array();
	}
	return array(
		'edit' => mankai_workspace_bar_button( __( 'Edit invoice', 'mankai-crm' ), 'primary', array( 'href' => mankai_portal_invoice_editor_url( $pid ) ) ),
		'next' => null,
	);
}

/**
 * The action_sheet_args provider callback.
 *
 * @param int $pid Account ID.
 * @return array<string,mixed>
 */
function mankai_workspace_invoices_action_sheet_args( $pid ) {
	$pid  = absint( $pid );
	$kind = mankai_workspace_invoices_record_kind( $pid );
	if ( '' === $kind ) {
		return array( 'invoice_id' => $pid );
	}

	$st   = mankai_workspace_invoices_live_status( $pid );
	$uid  = (int) get_post_meta( $pid, 'mankai_client_user_id', true );
	$user = $uid > 0 ? get_userdata( $uid ) : null;

	$inbox_url    = '';
	$email_mailto = '';
	if ( $user && is_email( (string) $user->user_email ) ) {
		$subject      = sprintf( /* translators: %s: invoice title */ __( 'Re: %s', 'mankai-crm' ), html_entity_decode( get_the_title( $pid ), ENT_QUOTES, 'UTF-8' ) );
		$email_mailto = 'mailto:' . rawurlencode( (string) $user->user_email ) . '?subject=' . rawurlencode( $subject );
		if ( function_exists( 'mankai_crm_ux_get_inbox_conversation_url' ) ) {
			$inbox_url = (string) mankai_crm_ux_get_inbox_conversation_url( (string) $user->user_email, $uid );
		}
	}

	list( $job_url, $job_label ) = mankai_portal_invoice_source_open_link( $pid, $kind );

	$is_overdue = ( 'overdue' === $st );
	$has_pay    = mankai_portal_entity_has_completed_payments( $pid );

	return array(
		'invoice_id'      => $pid,
		'kind'            => $kind,
		'status'          => $st,
		'can_edit'        => mankai_workspace_invoices_can_edit( $pid ),
		'can_pay'         => ( 'canceled' !== $st ),
		'can_remind'      => $is_overdue,
		'can_cancel'      => ( 'inv' === $kind && ! in_array( $st, array( 'canceled', 'paid' ), true ) ),
		'can_reopen'      => ( 'inv' === $kind && 'canceled' === $st ),
		'can_delete'      => ( 'inv' === $kind && ! $has_pay ),
		'undo_delete'     => ( 'inv' === $kind && ! $has_pay && mankai_invoice_delete_undo_eligible( $pid ) ),
		'edit_url'        => ( 'inv' === $kind && function_exists( 'mankai_portal_invoice_editor_url' ) ) ? mankai_portal_invoice_editor_url( $pid ) : '',
		'pdf_url'         => mankai_portal_invoice_pdf_url( $pid ),
		'open_client_url' => $uid > 0 ? mankai_workspace_invoices_client_url( $uid ) : '',
		'job_url'         => $job_url,
		'job_label'       => $job_label,
		'inbox_url'       => $inbox_url,
		'email_mailto'    => $email_mailto,
		'remind_nonce'    => wp_create_nonce( 'mankai_portal_invoice_reminder' ),
		'action_nonce'    => wp_create_nonce( 'mankai_ws_invoice_action' ),
	);
}

/**
 * The rows of the invoice's Actions menu, in order, from the action sheet args.
 *
 * @param array $a Args from mankai_workspace_invoices_action_sheet_args().
 * @return array<int,array<string,mixed>>
 */
function mankai_workspace_invoices_menu_rows( array $a ) {
	$pid  = (string) (int) ( $a['invoice_id'] ?? 0 );
	$rows = array();

	// A plain link to the invoice editor (no data-ws-edit: the pane has no edit mode).
	if ( ! empty( $a['can_edit'] ) && ! empty( $a['edit_url'] ) ) {
		$rows[] = mankai_workspace_menu_row( 'link', __( 'Edit invoice', 'mankai-crm' ), 'edit', array( 'href' => (string) $a['edit_url'] ) );
	}
	if ( ! empty( $a['can_pay'] ) ) {
		$rows[] = mankai_workspace_menu_row(
			'button',
			__( 'Record payment', 'mankai-crm' ),
			'money-alt',
			array(
				'data-cp-open-quick-payment' => '1',
				'data-cp-ws-payment-prefill' => $pid,
			)
		);
	}
	if ( ! empty( $a['can_remind'] ) ) {
		$rows[] = mankai_workspace_menu_row(
			'button',
			__( 'Send payment reminder', 'mankai-crm' ),
			'bell',
			array(
				'data-cp-ws-invoice-remind' => $pid,
				'data-cp-nonce'             => (string) ( $a['remind_nonce'] ?? '' ),
			)
		);
	}
	if ( ! empty( $a['open_client_url'] ) ) {
		$rows[] = mankai_workspace_menu_row( 'link', __( 'Open client', 'mankai-crm' ), 'admin-users', array( 'href' => (string) $a['open_client_url'] ) );
	}
	if ( ! empty( $a['job_url'] ) ) {
		$rows[] = mankai_workspace_menu_row( 'link', (string) ( $a['job_label'] ?? __( 'Open job', 'mankai-crm' ) ), 'portfolio', array( 'href' => (string) $a['job_url'] ) );
	}
	return array_merge( $rows, mankai_workspace_invoices_menu_danger_rows( $a, $pid ) );
}

/**
 * The destructive rows of the invoice's Actions menu (after a divider): Cancel or Reopen, and Delete.
 *
 * @param array  $a   Args from mankai_workspace_invoices_action_sheet_args().
 * @param string $pid The invoice's ID.
 * @return array<int,array<string,mixed>>
 */
function mankai_workspace_invoices_menu_danger_rows( array $a, $pid ) {
	if ( empty( $a['can_cancel'] ) && empty( $a['can_reopen'] ) && empty( $a['can_delete'] ) ) {
		return array();
	}
	$rows = array( mankai_workspace_menu_sep() );
	if ( ! empty( $a['can_cancel'] ) ) {
		$rows[] = mankai_workspace_menu_row(
			'button',
			__( 'Cancel invoice', 'mankai-crm' ),
			'dismiss',
			array(
				'data-cp-ws-invoice-cancel' => $pid,
				'data-cp-mode'              => 'cancel',
				'data-cp-nonce'             => (string) ( $a['action_nonce'] ?? '' ),
				'data-cp-undo'              => mankai_undo_available() ? '1' : '0', // Undo replaces the question: cp-undo.js cancels at once and offers Undo.
			)
		);
	}
	if ( ! empty( $a['can_reopen'] ) ) {
		$rows[] = mankai_workspace_menu_row(
			'button',
			__( 'Reopen invoice', 'mankai-crm' ),
			'update',
			array(
				'data-cp-ws-invoice-cancel' => $pid,
				'data-cp-mode'              => 'reopen',
				'data-cp-nonce'             => (string) ( $a['action_nonce'] ?? '' ),
			)
		);
	}
	if ( ! empty( $a['can_delete'] ) ) {
		$rows[] = mankai_workspace_menu_row(
			'button',
			__( 'Delete invoice', 'mankai-crm' ),
			'trash',
			array(
				'data-cp-ws-invoice-delete' => $pid,
				'data-cp-nonce'             => (string) ( $a['action_nonce'] ?? '' ),
				'data-cp-undo'              => ! empty( $a['undo_delete'] ) ? '1' : '0', // Undo replaces the question: cp-undo.js deletes at once and offers Undo.
			),
			true
		);
	}
	return $rows;
}

/**
 * The bar's Download link and Actions menu as data.
 *
 * @param array $a Args from mankai_workspace_invoices_action_sheet_args().
 * @return array<string,mixed> mankai_workspace_record_menu_data().
 */
function mankai_workspace_invoices_menu_data( array $a ) {
	return mankai_workspace_record_menu_data( (string) ( $a['pdf_url'] ?? '' ), mankai_workspace_invoices_menu_rows( $a ) );
}

/**
 * The action_sheet_render provider callback (same chrome as the other workspaces): Download on the bar and the
 * Actions menu to its right.
 *
 * @param array $a Args from mankai_workspace_invoices_action_sheet_args().
 */
function mankai_workspace_invoices_action_sheet_render( array $a ) {
	mankai_workspace_record_part( 'record-menu', mankai_workspace_invoices_menu_data( $a ), 'mankai_workspace_render_record_menu' );
}
