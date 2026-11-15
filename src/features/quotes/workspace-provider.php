<?php
/**
 * Quotes provider for the Workspace: the list (views, rows, counts: see
 * workspace-data.php), the view (the quote sheet, workspace-detail.php) and
 * the view's action bar and menu (here). A quote is written on the full-screen
 * quote editor (route quotes-edit, editor.php); the pane has no edit mode.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provider config for quotes.
 *
 * @return array
 */
function mankai_quote_workspace_provider() {
	$views = mankai_quote_workspace_list_views();
	return array(
		'entity'              => 'quote',
		'route'               => 'quotes',
		'cpt'                 => MANKAI_QUOTE_CPT,
		'id_param'            => 'cp_quote_id',
		'edit_param'          => 'cp_edit_quote',
		// No edit form or side panels in the pane: quotes are written in the editor.
		'form_id'             => '',
		'panel_titles'        => array(),
		'default_view'        => mankai_quote_workspace_list_default_view(),
		'views'               => $views,
		'grouped_views'       => array_keys( $views ),
		'statuses'            => mankai_quote_workspace_status_options(),
		'attention'           => array(),
		'labels'              => array(
			'nav_aria'           => __( 'Quote views', 'mankai-crm' ),
			'list_aria'          => __( 'Quotes list', 'mankai-crm' ),
			'main_aria'          => __( 'Selected quote', 'mankai-crm' ),
			'new'                => __( '+ New quote', 'mankai-crm' ),
			'search_placeholder' => __( 'Search quotes…', 'mankai-crm' ),
			'back_to_list'       => __( 'Back to quotes list', 'mankai-crm' ),
			'empty_title'        => __( 'Select a quote', 'mankai-crm' ),
			'empty_text'         => __( 'Pick a quote from the list to see it as your client does.', 'mankai-crm' ),
			'empty_first_title'  => __( 'Send your first quote', 'mankai-crm' ),
			'empty_first_text'   => __( 'Quotes turn enquiries into booked work. Write a quote, send it to a client or lead, and it becomes a booked session the moment they accept.', 'mankai-crm' ),
			'empty_first_cta'    => __( '+ Create your first quote', 'mankai-crm' ),
			'list_empty_title'   => __( 'Nothing here', 'mankai-crm' ),
			'list_empty_text'    => __( 'No quotes match this view. Try another view or clear the search.', 'mankai-crm' ),
			'gone'               => __( 'This quote is no longer available. It may have been deleted.', 'mankai-crm' ),
			'saved'              => __( 'Quote saved.', 'mankai-crm' ),
		),
		'empty_icon'          => 'dashicons-media-text',
		'empty_illustration'  => 'new-client-inquiry',
		'new_url'             => 'mankai_quote_workspace_new_url',
		'query_page'          => 'mankai_quote_workspace_query_page',
		'row_group'           => 'mankai_quote_workspace_row_group',
		'render_row'          => 'mankai_quote_workspace_render_row',
		'counts'              => 'mankai_quote_workspace_counts',
		'render_detail'       => 'mankai_quote_workspace_render_detail',
		'header_meta'         => 'mankai_quote_workspace_header_meta',
		'view_actions'        => 'mankai_quote_workspace_view_actions',
		'view_toolbar_edit'   => false,
		'action_sheet_args'   => 'mankai_quote_workspace_action_sheet_args',
		'action_sheet_render' => 'mankai_quote_workspace_action_sheet_render',
		'default_record'      => 'mankai_quote_workspace_default_record',
	);
}

/**
 * Minimal provider slice for URL building.
 *
 * @return array
 */
function mankai_quote_workspace_provider_min() {
	return array(
		'entity' => 'quote',
		'route'  => 'quotes',
	);
}

/**
 * The stored statuses with their labels.
 *
 * @return array<string,string>
 */
function mankai_quote_workspace_status_options() {
	$out = array();
	foreach ( array_keys( MANKAI_QUOTE_STATUSES ) as $key ) {
		$out[ $key ] = mankai_quote_status_label( $key );
	}
	return $out;
}

/**
 * The list's "+ New quote": the quote editor, with a client picked there.
 *
 * @return string
 */
function mankai_quote_workspace_new_url() {
	return mankai_quote_portal_new_quote_url();
}

/**
 * Pane-header meta for a quote.
 *
 * @param int $qid Quote ID.
 * @return array{title:string,status:string,status_label:string,can_edit:bool}
 */
function mankai_quote_workspace_header_meta( $qid ) {
	$quote  = mankai_quote_get( $qid );
	$status = $quote ? mankai_quote_display_status( $quote ) : 'draft';
	return array(
		'title'        => $quote ? html_entity_decode( (string) $quote['title'], ENT_QUOTES, 'UTF-8' ) : '',
		'status'       => $status,
		'status_label' => mankai_quote_status_label( $status ),
		'can_edit'     => $quote && mankai_quote_is_editable( $quote ),
	);
}

/**
 * The quote the list opens on: the first in the default view.
 *
 * @return int Quote ID or 0.
 */
function mankai_quote_workspace_default_record() {
	$recs = mankai_quote_workspace_filtered_records(
		array(
			'id'        => 0,
			'mode'      => '',
			'view'      => mankai_quote_workspace_list_default_view(),
			'status'    => '',
			'attention' => '',
			'search'    => '',
		)
	);
	return ! empty( $recs ) ? (int) $recs[0]['id'] : 0;
}

/**
 * The session an accepted quote became, in the sessions workspace ('' when none).
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @return string
 */
function mankai_quote_workspace_session_url( array $quote ) {
	if ( 'session' !== mankai_quote_conversion_resolved_kind( $quote ) ) {
		return '';
	}
	return mankai_workspace_url(
		array(
			'entity' => 'session',
			'route'  => 'sessions',
		),
		array( 'cp_session_id' => absint( $quote['converted_to'] ) )
	);
}

/**
 * The client's record in Clients ('' when the quote is for an email-only lead).
 *
 * @param array<string,mixed> $quote mankai_quote_get() row.
 * @return array{0:string,1:string} URL and label.
 */
function mankai_quote_workspace_person_link( array $quote ) {
	$uid     = absint( $quote['client_user_id'] ?? 0 );
	$lid     = absint( $quote['lead_id'] ?? 0 );
	$clients = array(
		'entity' => 'client',
		'route'  => 'users',
	);
	if ( $uid ) {
		return array( mankai_workspace_url( $clients, array( 'cp_user_id' => $uid ) ), __( 'Open client', 'mankai-crm' ) );
	}
	if ( $lid ) {
		return array( mankai_workspace_url( $clients, array( 'cp_view_lead' => $lid ) ), __( 'Open lead', 'mankai-crm' ) );
	}
	return array( '', '' );
}

/**
 * Everything the bar and the menu need about one quote.
 *
 * @param int $qid Quote ID.
 * @return array<string,mixed>
 */
function mankai_quote_workspace_action_sheet_args( $qid ) {
	$qid   = absint( $qid );
	$quote = mankai_quote_get( $qid );
	if ( ! $quote ) {
		return array( 'quote_id' => $qid );
	}

	$status  = mankai_quote_stored_status( $quote );
	$display = mankai_quote_display_status( $quote );
	$uid     = absint( $quote['client_user_id'] ?? 0 );
	$lid     = absint( $quote['lead_id'] ?? 0 );
	$person  = mankai_quote_workspace_person_link( $quote );

	return array(
		'quote_id'        => $qid,
		'status'          => $status,
		'display'         => $display,
		'editable'        => mankai_quote_is_editable( $quote ),
		'can_send'        => in_array( $status, array( 'draft', 'changes_requested' ), true ),
		'can_resend'      => 'sent' === $status,
		'can_answer'      => mankai_quote_awaits_answer( $quote ),
		'can_delete'      => 'approved' !== $status,
		'edit_url'        => mankai_quote_editor_url( $qid ),
		'duplicate_url'   => mankai_quote_editor_url( 0, array_filter( array( 'from' => $qid ) ) ),
		'pdf_url'         => function_exists( 'mankai_portal_quote_pdf_url' ) ? (string) mankai_portal_quote_pdf_url( $qid ) : '',
		'client_view_url' => mankai_quote_client_url( $qid ),
		'person_url'      => $person[0],
		'person_label'    => $person[1],
		'session_url'     => 'approved' === $status ? mankai_quote_workspace_session_url( $quote ) : '',
		'client_or_lead'  => $uid || $lid,
		'nonce'           => wp_create_nonce( mankai_quote_actions_nonce_action() ),
	);
}

/**
 * The bar's buttons right of Actions: Edit quote while it can change, and the
 * one next step, in blue: Send (a draft or a quote the client asked to
 * change), Resend (sent), Extend (expired), Open session (accepted) or
 * Duplicate (declined or archived).
 *
 * @param int $qid Quote ID.
 * @return void
 */
function mankai_quote_workspace_view_actions( $qid ) {
	$data = mankai_quote_workspace_buttons_data( mankai_quote_workspace_action_sheet_args( $qid ) );
	if ( $data ) {
		mankai_workspace_record_part( 'record-buttons', $data, 'mankai_workspace_render_record_buttons' );
	}
}

/**
 * The bar's Edit and next-step buttons as data.
 *
 * @param array<string,mixed> $a mankai_quote_workspace_action_sheet_args().
 * @return array<string,mixed> { edit, next }, or an empty array when the bar has neither.
 */
function mankai_quote_workspace_buttons_data( array $a ) {
	if ( empty( $a['status'] ) ) {
		return array();
	}
	$edit = ! empty( $a['editable'] ) ? mankai_workspace_bar_button( __( 'Edit quote', 'mankai-crm' ), 'secondary', array( 'href' => (string) $a['edit_url'] ) ) : null;
	$next = null;
	$step = mankai_quote_workspace_next_step( $a );
	if ( null !== $step ) {
		$attrs = isset( $step['href'] ) ? array( 'href' => $step['href'] ) : array(
			'data-cp-quote-action' => (string) $step['action'],
			'data-cp-quote-id'     => (string) $a['quote_id'],
			'data-cp-nonce'        => (string) $a['nonce'],
		);
		$next  = mankai_workspace_bar_button( $step['label'], 'primary', $attrs );
	}
	return ( $edit || $next ) ? array(
		'edit' => $edit,
		'next' => $next,
	) : array();
}

/**
 * The one next step for a quote, as a link (href) or an action (action).
 *
 * @param array<string,mixed> $a mankai_quote_workspace_action_sheet_args().
 * @return array{label:string,href?:string,action?:string}|null
 */
function mankai_quote_workspace_next_step( array $a ) {
	if ( ! empty( $a['can_send'] ) ) {
		return array(
			'label'  => __( 'Send quote', 'mankai-crm' ),
			'action' => 'send',
		);
	}
	if ( 'expired' === $a['display'] ) {
		return array(
			'label'  => __( 'Extend', 'mankai-crm' ),
			'action' => 'extend',
		);
	}
	if ( ! empty( $a['can_resend'] ) ) {
		return array(
			'label'  => __( 'Resend', 'mankai-crm' ),
			'action' => 'resend',
		);
	}
	if ( ! empty( $a['session_url'] ) ) {
		return array(
			'label' => __( 'Open session', 'mankai-crm' ),
			'href'  => (string) $a['session_url'],
		);
	}
	if ( in_array( $a['status'], array( 'declined', 'archived' ), true ) && ! empty( $a['duplicate_url'] ) ) {
		return array(
			'label' => __( 'Duplicate', 'mankai-crm' ),
			'href'  => (string) $a['duplicate_url'],
		);
	}
	return null;
}

/**
 * One menu row that runs a quote action (quote-workspace.js).
 *
 * @param array<string,mixed> $a      mankai_quote_workspace_action_sheet_args().
 * @param string              $action send | resend | extend | accept | decline | delete.
 * @param string              $label  Label.
 * @param string              $icon   Dashicon name.
 * @param bool                $danger Red item.
 * @return array<string,mixed> mankai_workspace_menu_row().
 */
function mankai_quote_workspace_menu_action( array $a, $action, $label, $icon, $danger = false ) {
	return mankai_workspace_menu_row(
		'button',
		$label,
		$icon,
		array(
			'data-cp-quote-action' => $action,
			'data-cp-quote-id'     => (string) (int) $a['quote_id'],
			'data-cp-quote-status' => (string) $a['status'],
			'data-cp-nonce'        => (string) $a['nonce'],
		),
		$danger
	);
}

/**
 * One menu row that is a link.
 *
 * @param string $href  URL ('' = no row).
 * @param string $label Label.
 * @param string $icon  Dashicon name.
 * @param bool   $tab   Open in a new tab.
 * @return array<int,array<string,mixed>> The row, or none.
 */
function mankai_quote_workspace_menu_link( $href, $label, $icon, $tab = false ) {
	if ( '' === (string) $href ) {
		return array();
	}
	$attrs = array( 'href' => (string) $href );
	if ( $tab ) {
		$attrs['target'] = '_blank';
		$attrs['rel']    = 'noopener';
	}
	return array( mankai_workspace_menu_row( 'link', $label, $icon, $attrs ) );
}

/**
 * The rows of the quote's Actions menu, in order.
 *
 * @param array $a Args from mankai_quote_workspace_action_sheet_args().
 * @return array<int,array<string,mixed>>
 */
function mankai_quote_workspace_menu_rows( array $a ) {
	$rows = array();
	if ( ! empty( $a['editable'] ) ) {
		$rows = array_merge( $rows, mankai_quote_workspace_menu_link( (string) $a['edit_url'], __( 'Edit quote', 'mankai-crm' ), 'edit' ) );
	}
	if ( ! empty( $a['can_resend'] ) ) {
		$rows[] = mankai_quote_workspace_menu_action( $a, 'resend', __( 'Resend quote', 'mankai-crm' ), 'email-alt' );
	}
	if ( ! empty( $a['can_answer'] ) ) {
		$rows[] = mankai_quote_workspace_menu_action( $a, 'extend', __( 'Extend validity', 'mankai-crm' ), 'calendar-alt' );
		$rows[] = mankai_quote_workspace_menu_action( $a, 'accept', __( 'Mark accepted', 'mankai-crm' ), 'yes-alt' );
		$rows[] = mankai_quote_workspace_menu_action( $a, 'decline', __( 'Mark declined', 'mankai-crm' ), 'dismiss' );
	}
	$rows = array_merge(
		$rows,
		mankai_quote_workspace_menu_link( (string) $a['duplicate_url'], __( 'Duplicate quote', 'mankai-crm' ), 'admin-page' ),
		mankai_quote_workspace_menu_link( (string) $a['client_view_url'], __( 'Preview client page', 'mankai-crm' ), 'visibility', true ),
		mankai_quote_workspace_menu_link( (string) $a['session_url'], __( 'Open session', 'mankai-crm' ), 'portfolio' ),
		mankai_quote_workspace_menu_link( (string) $a['person_url'], (string) $a['person_label'], 'admin-users' )
	);
	if ( ! empty( $a['can_delete'] ) ) {
		$rows[] = mankai_workspace_menu_sep();
		$rows[] = mankai_quote_workspace_menu_action( $a, 'delete', __( 'Delete quote', 'mankai-crm' ), 'trash', true );
	}
	return $rows;
}

/**
 * The bar's Download link and Actions menu as data.
 *
 * @param array $a Args from mankai_quote_workspace_action_sheet_args().
 * @return array<string,mixed> mankai_workspace_record_menu_data(), or an empty array for a quote that is not there.
 */
function mankai_quote_workspace_menu_data( array $a ) {
	if ( empty( $a['status'] ) ) {
		return array();
	}
	return mankai_workspace_record_menu_data( (string) ( $a['pdf_url'] ?? '' ), mankai_quote_workspace_menu_rows( $a ) );
}

/**
 * The Actions menu, with Download on the bar to its left.
 *
 * @param array $a Args from mankai_quote_workspace_action_sheet_args().
 * @return void
 */
function mankai_quote_workspace_action_sheet_render( array $a ) {
	$data = mankai_quote_workspace_menu_data( $a );
	if ( $data ) {
		mankai_workspace_record_part( 'record-menu', $data, 'mankai_workspace_render_record_menu' );
	}
}
