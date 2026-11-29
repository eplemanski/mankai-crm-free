<?php
/**
 * The full-screen quote editor (route `quotes-edit`), built like the invoice
 * editor (src/features/invoices/editor.php).
 *
 * `admin.php?page=mankai&route=quotes-edit&quote=<id>` edits a quote;
 * `&quote=new` starts one, with `&client=<user id>` or `&lead=<lead id>` for
 * who it is for and `&from=<quote id>` to start from a copy. The Close bar
 * covers the nav; the page is a tabbed pane on the left (editor-panes.php) and
 * the quote sheet as a live preview on the right, re-rendered over AJAX as
 * fields change (editor-ajax.php). The frame's CSS is shared with the invoice
 * editor (assets/css/components/doc-editor.css).
 *
 * The old `cp_new_quote` / `cp_quote_pick` / `cp_edit_quote` links land here
 * through mankai_quote_editor_maybe_redirect().
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mankai_admin_portal_route_map', 'mankai_quote_editor_register_route' );
add_filter( 'mankai_admin_portal_workspace_registry', 'mankai_quote_editor_register_destination' );
add_filter( 'mankai_mobile_route_support_matrix', 'mankai_quote_editor_mobile_support' );
add_filter( 'mankai_admin_portal_route_titles', 'mankai_quote_editor_route_title' );
add_filter( 'mankai_admin_portal_mobile_active_routes', 'mankai_quote_editor_mobile_active_route' );
add_filter( 'admin_body_class', 'mankai_quote_editor_body_class', 20 );
add_action( 'admin_init', 'mankai_quote_editor_maybe_redirect', 5 );

/**
 * Add the `quotes-edit` route.
 *
 * @param array<string,array<string,mixed>> $routes Route slug => config.
 * @return array<string,array<string,mixed>>
 */
function mankai_quote_editor_register_route( $routes ) {
	if ( is_array( $routes ) && ! isset( $routes['quotes-edit'] ) ) {
		$routes['quotes-edit'] = array(
			'callback' => 'mankai_quote_editor_page',
			'title'    => __( 'Edit quote', 'mankai-crm' ),
		);
	}
	return $routes;
}

/**
 * Give `quotes-edit` its workspace home: a contextual page under Quotes.
 *
 * @param array<string,array<string,mixed>> $registry Destination id => entry.
 * @return array<string,array<string,mixed>>
 */
function mankai_quote_editor_register_destination( $registry ) {
	if ( ! is_array( $registry ) || isset( $registry['quotes-edit'] ) ) {
		return $registry;
	}
	$registry['quotes-edit'] = array(
		'route'             => 'quotes-edit',
		'cps_tab'           => null,
		'workspace'         => 'money',
		'treatment'         => 'contextual',
		'parent'            => 'quotes',
		'modes'             => array( 'both' ),
		'settings_group'    => null,
		'settings_parent'   => null,
		'settings_pageless' => false,
		'optional'          => false,
		'module'            => '',
		'highlight'         => 'quotes',
		'label'             => 'Edit quote',
		'notes'             => 'Full-screen quote editor (src/features/quotes/editor.php).',
	);
	return $registry;
}

/**
 * On the staff mobile surface the editor gets the quotes list's support level.
 *
 * @param array<string,string> $matrix Base route slug => mobile | desktop-interstitial | responsive-desktop.
 * @return array<string,string>
 */
function mankai_quote_editor_mobile_support( $matrix ) {
	if ( is_array( $matrix ) && ! isset( $matrix['quotes-edit'] ) ) {
		$matrix['quotes-edit'] = (string) ( $matrix['quotes'] ?? 'desktop-interstitial' );
	}
	return $matrix;
}

/**
 * The editor's page title (the header and the browser tab).
 *
 * @param array<string,string> $titles Route slug => title.
 * @return array<string,string>
 */
function mankai_quote_editor_route_title( $titles ) {
	$titles                = is_array( $titles ) ? $titles : array();
	$titles['quotes-edit'] = __( 'Edit quote', 'mankai-crm' );
	return $titles;
}

/**
 * On phones the editor highlights the same nav item as the quotes list.
 *
 * @param array<string,string> $map Route slug => mobile nav route.
 * @return array<string,string>
 */
function mankai_quote_editor_mobile_active_route( $map ) {
	$map                = is_array( $map ) ? $map : array();
	$map['quotes-edit'] = (string) ( $map['quotes'] ?? 'quotes' );
	return $map;
}

/**
 * The shared editor frame's body class (assets/css/components/doc-editor.css).
 *
 * @param string $classes Admin body classes.
 * @return string
 */
function mankai_quote_editor_body_class( $classes ) {
	return 'quotes-edit' === mankai_quote_workspace_current_route() ? $classes . ' cp-doc-editor-page' : $classes;
}

/**
 * One query-string value, unslashed and sanitized. Routing only: nothing is stored.
 *
 * @param string $key Query key.
 * @return string
 */
function mankai_quote_editor_get_arg( $key ) {
	if ( ! isset( $_GET[ $key ] ) || ! is_scalar( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		return '';
	}
	return sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
}

/**
 * Whether the current user may open this quote in the editor.
 *
 * @param int $quote_id Quote post ID.
 * @return bool
 */
function mankai_quote_editor_can_open( $quote_id ) {
	$quote_id = absint( $quote_id );
	return $quote_id && MANKAI_QUOTE_CPT === get_post_type( $quote_id )
		&& mankai_portal_user_can_staff_access_entity( get_current_user_id(), $quote_id );
}

/**
 * Where an old quote link goes now: `cp_new_quote` and `cp_quote_pick` start
 * a quote here (keeping the client, lead or source quote they carried), and
 * `cp_edit_quote` opens one.
 *
 * @param array<string,string> $args Query values.
 * @return string '' when the request is not an old editor link.
 */
function mankai_quote_editor_legacy_target( array $args ) {
	if ( ! empty( $args['cp_new_quote'] ) || ! empty( $args['cp_quote_pick'] ) ) {
		$carry = array_filter(
			array(
				'client' => absint( $args['cp_user_id'] ?? 0 ),
				'lead'   => absint( $args['cp_lead_id'] ?? 0 ),
				'from'   => absint( $args['cp_from_quote'] ?? 0 ),
			)
		);
		return mankai_quote_editor_url( 0, $carry );
	}
	$quote_id = absint( $args['cp_edit_quote'] ?? 0 );
	return $quote_id && MANKAI_QUOTE_CPT === get_post_type( $quote_id ) ? mankai_quote_editor_url( $quote_id ) : '';
}

/**
 * Where a `quotes-edit` request that can't be edited goes: the quotes list.
 * A new quote can always be opened.
 *
 * @param string $key The `quote` query value.
 * @return string '' when the editor can open it.
 */
function mankai_quote_editor_invalid_target( $key ) {
	if ( 'new' === $key ) {
		return '';
	}
	return mankai_quote_editor_can_open( absint( $key ) ) ? '' : mankai_quote_portal_view_url( 0 );
}

/**
 * Early redirects (admin_init 5): old editor links to this editor, and
 * unknown or foreign quotes to the list.
 *
 * @return void
 */
function mankai_quote_editor_maybe_redirect() {
	$is_staff_page = function_exists( 'mankai_admin_portal_is_mankai_admin_request' )
		? mankai_admin_portal_is_mankai_admin_request()
		: ( is_admin() && ! wp_doing_ajax() && 'mankai' === mankai_quote_editor_get_arg( 'page' ) );
	if ( ! $is_staff_page || ! mankai_portal_user_can_manage_finance() ) {
		return;
	}

	$route = mankai_quote_workspace_current_route();
	if ( 'quotes' === $route ) {
		$args = array();
		foreach ( array( 'cp_new_quote', 'cp_quote_pick', 'cp_edit_quote', 'cp_user_id', 'cp_lead_id', 'cp_from_quote' ) as $key ) {
			$args[ $key ] = mankai_quote_editor_get_arg( $key );
		}
		$target = mankai_quote_editor_legacy_target( $args );
	} elseif ( 'quotes-edit' === $route ) {
		$target = mankai_quote_editor_invalid_target( sanitize_key( mankai_quote_editor_get_arg( 'quote' ) ) );
	} else {
		return;
	}

	if ( '' !== $target ) {
		wp_safe_redirect( $target );
		exit;
	}
}

/**
 * A new quote's starting fields: for the client or lead the link names, or a
 * copy of another quote (a fresh draft, with no valid-until date of its own).
 *
 * @param array<string,int> $args The address's `from`, `client` and `lead` (the request's when not given).
 * @return array<string,mixed>
 */
function mankai_quote_editor_new_quote( $args = null ) {
	if ( ! is_array( $args ) ) {
		$args = array();
		foreach ( array( 'from', 'client', 'lead' ) as $key ) {
			$args[ $key ] = absint( mankai_quote_editor_get_arg( $key ) );
		}
	}
	$quote = array(
		'id'           => 0,
		'title'        => '',
		'quote_status' => 'draft',
		'date'         => current_time( 'mysql' ),
		'currency'     => mankai_portal_get_default_currency(),
		'line_items'   => array(),
	);
	$from  = absint( $args['from'] ?? 0 );
	$copy  = $from && mankai_quote_editor_can_open( $from ) ? mankai_quote_get( $from ) : null;
	if ( $copy ) {
		$keep  = array( 'title', 'client_user_id', 'lead_id', 'client_email', 'client_name', 'currency', 'line_items', 'discount_type', 'discount_value', 'session_type', 'session_date', 'session_time', 'session_duration', 'session_location', 'retainer_amount', 'notes', 'internal_note' );
		$quote = array_merge( $quote, array_intersect_key( $copy, array_flip( $keep ) ) );
	}

	$client = absint( $args['client'] ?? 0 );
	$lead   = absint( $args['lead'] ?? 0 );
	if ( $client || $lead ) {
		$quote = array_merge( $quote, mankai_quote_input_client( $client ? 'u:' . $client : 'l:' . $lead ) );
	}
	return $quote;
}

/**
 * Everything the editor page needs, or null when the quote can't be opened.
 *
 * @return array<string,mixed>|null
 */
function mankai_quote_editor_context() {
	return mankai_quote_editor_context_for( mankai_quote_editor_get_arg( 'quote' ), null );
}

/**
 * Everything the editor needs for one address's `quote` (and, for a new one, `from`, `client`, `lead`), or null
 * when the quote can't be opened: what the page prints from, and what the app's `editor` read answers
 * (src/app/resources/quote-editor.php).
 *
 * @param string                 $quote The `quote` value: a quote ID, or `new`.
 * @param array<string,int>|null $args  A new quote's `from`, `client` and `lead`; null reads the request's.
 * @return array<string,mixed>|null
 */
function mankai_quote_editor_context_for( $quote, $args ) {
	$key    = sanitize_key( (string) $quote );
	$is_new = 'new' === $key;
	$id     = $is_new ? 0 : absint( $key );
	if ( ! $is_new && ! mankai_quote_editor_can_open( $id ) ) {
		return null;
	}
	$quote = $is_new ? mankai_quote_editor_new_quote( $args ) : mankai_quote_get( $id );
	$title = trim( (string) ( $quote['title'] ?? '' ) );

	return array(
		'id'         => $id,
		'is_new'     => $is_new,
		'quote'      => $quote,
		'status'     => mankai_quote_stored_status( $quote ),
		'locked'     => ! $is_new && ! mankai_quote_is_editable( $quote ),
		'client_key' => mankai_quote_editor_client_key( $quote ),
		'currency'   => mankai_quote_currency( $quote ),
		'list_url'   => mankai_quote_portal_view_url( 0 ),
		'close_url'  => mankai_quote_portal_view_url( $id ),
		'heading'    => $is_new ? __( 'New quote', 'mankai-crm' ) : ( '' !== $title ? $title : __( 'Edit quote', 'mankai-crm' ) ),
	);
}

/**
 * The client field's value for a quote: "u:<user id>", "l:<lead id>" or ''.
 *
 * @param array<string,mixed> $quote Quote row.
 * @return string
 */
function mankai_quote_editor_client_key( array $quote ) {
	$uid = absint( $quote['client_user_id'] ?? 0 );
	$lid = absint( $quote['lead_id'] ?? 0 );
	if ( $uid ) {
		return 'u:' . $uid;
	}
	return $lid ? 'l:' . $lid : '';
}

/**
 * The sheet the preview starts with: the quote as it is saved.
 *
 * @param array<string,mixed> $ctx mankai_quote_editor_context().
 * @return string Complete HTML document.
 */
function mankai_quote_editor_initial_sheet( array $ctx ) {
	$model = mankai_quote_sheet_model_from_quote( $ctx['quote'], ! empty( $ctx['is_new'] ) );
	return mankai_quote_sheet_html( $model, 'screen' );
}

/**
 * Queue the Close bar: Close on the left, the heading, then Save & send (or
 * resend) and the green Save on the right.
 *
 * @param array<string,mixed> $ctx mankai_quote_editor_context().
 * @return void
 */
function mankai_quote_editor_register_bar( array $ctx ) {
	if ( ! function_exists( 'mankai_admin_portal_register_close_command_bar' ) ) {
		return;
	}
	$right = '';
	if ( empty( $ctx['locked'] ) ) {
		$send   = 'sent' === $ctx['status'] ? __( 'Save & resend', 'mankai-crm' ) : __( 'Save & send', 'mankai-crm' );
		$right .= '<button type="button" class="crm-btn crm-btn--primary cp-doc-editor__send" id="cp-doc-editor-send">' . esc_html( $send ) . '</button>';
		$right .= '<button type="button" class="crm-btn crm-btn--success cp-doc-editor__save" id="cp-doc-editor-save">'
			. '<span class="dashicons dashicons-saved" aria-hidden="true"></span>'
			. '<span class="cp-doc-editor__save-label">' . esc_html__( 'Save', 'mankai-crm' ) . '</span></button>';
	}
	mankai_admin_portal_register_close_command_bar(
		(string) $ctx['close_url'],
		(string) $ctx['heading'],
		'quotes-edit',
		array(
			'replaces_nav' => true,
			// Close | Save stay one row at every desktop width (shell/command-bar.css).
			'class'        => 'cp-ap-context-command-bar--one-row',
			'right_html'   => $right,
		)
	);
}

/**
 * Enqueue the editor script and its data. Its CSS comes with the route's staff bundle.
 *
 * @param array<string,mixed> $ctx mankai_quote_editor_context().
 * @return void
 */
function mankai_quote_editor_enqueue( array $ctx ) {
	if ( ! defined( 'MANKAI_PORTAL_FILE' ) ) {
		return;
	}
	$frame = 'assets/js/invoice-sheet-frame.js';
	wp_enqueue_script( 'mankai-invoice-sheet-frame', plugins_url( $frame, MANKAI_PORTAL_FILE ), array(), mankai_quote_workspace_asset_version( $frame ), true );

	$deps = array( 'mankai-invoice-sheet-frame' );
	foreach ( array( 'mankai-portal-toast', 'mankai-portal-dialog', 'mankai-portal-unsaved-guard' ) as $dep ) {
		if ( wp_script_is( $dep, 'registered' ) || wp_script_is( $dep, 'enqueued' ) ) {
			$deps[] = $dep;
		}
	}
	$rel = 'assets/js/quote-editor.js';
	wp_enqueue_script( 'mankai-quote-editor', plugins_url( $rel, MANKAI_PORTAL_FILE ), $deps, mankai_quote_workspace_asset_version( $rel ), true );
	wp_localize_script( 'mankai-quote-editor', 'mankaiQuoteEditor', mankai_quote_editor_script_data( $ctx ) );
}

/**
 * The page: the tabbed pane (a form posting the fields input.php reads) and the preview.
 *
 * @param array<string,mixed> $ctx mankai_quote_editor_context().
 * @return void
 */
function mankai_quote_editor_render( array $ctx ) {
	$locked = ! empty( $ctx['locked'] );

	echo '<div class="cp-doc-editor' . ( $locked ? ' is-locked' : '' ) . '" id="cp-doc-editor">';
	echo '<h1 class="screen-reader-text">' . esc_html( (string) $ctx['heading'] ) . '</h1>';
	echo '<form class="cp-doc-editor__rail" id="cp-doc-editor-form" novalidate autocomplete="off" aria-label="' . esc_attr__( 'Quote fields', 'mankai-crm' ) . '">';
	echo '<input type="hidden" name="cp_quote_id" id="cp-doc-editor-id" value="' . esc_attr( (string) $ctx['id'] ) . '" />';
	mankai_quote_editor_echo_tabs();
	if ( $locked ) {
		mankai_quote_editor_echo_locked_note( $ctx );
	}
	echo '<div class="cp-doc-editor__alert" id="cp-doc-editor-alert" role="alert" hidden></div>';
	echo '<fieldset class="cp-doc-editor__fields"' . ( $locked ? ' disabled' : '' ) . '>';
	echo '<legend class="screen-reader-text">' . esc_html__( 'Quote fields', 'mankai-crm' ) . '</legend>';
	mankai_quote_editor_echo_items_panel( $ctx );
	mankai_quote_editor_echo_details_panel( $ctx );
	mankai_quote_editor_echo_session_panel( $ctx );
	mankai_quote_editor_echo_notes_panel( $ctx );
	echo '</fieldset>';
	echo '</form>';

	echo '<section class="cp-doc-editor__preview" id="cp-doc-editor-preview" aria-label="' . esc_attr__( 'Quote preview', 'mankai-crm' ) . '">';
	echo '<div class="cp-doc-editor__preview-bar"><span class="cp-doc-editor__preview-title">' . esc_html__( 'Preview: what your client sees', 'mankai-crm' ) . '</span>';
	echo '<span class="cp-doc-editor__preview-state" id="cp-doc-editor-preview-state" aria-live="polite"></span></div>';
	echo '<div class="cp-doc-editor__stage" id="cp-doc-editor-stage"><div class="cp-doc-editor__paper" id="cp-doc-editor-paper">';
	// srcdoc holds a whole document, so it is encoded once more: esc_attr() alone keeps the entities
	// already in it (a client's "&lt;b&gt;"), and the browser would decode them into markup.
	$sheet = htmlspecialchars( mankai_quote_editor_initial_sheet( $ctx ), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	echo '<iframe class="cp-doc-editor__frame" id="cp-doc-editor-frame" title="' . esc_attr__( 'Quote preview', 'mankai-crm' ) . '" sandbox="allow-same-origin" srcdoc="' . esc_attr( $sheet ) . '"></iframe>';
	echo '</div></div></section>';
	echo '</div>';
}

/**
 * Route callback for `quotes-edit`.
 *
 * @return void
 */
function mankai_quote_editor_page() {
	if ( ! mankai_portal_user_can_manage_finance() ) {
		echo '<div class="cp-admin-card"><p>' . esc_html__( 'You are not allowed to manage quotes.', 'mankai-crm' ) . '</p></div>';
		return;
	}
	$ctx = mankai_quote_editor_context();
	if ( null === $ctx ) {
		echo '<div class="cp-admin-card"><p>' . esc_html__( 'This quote is not available.', 'mankai-crm' ) . ' <a href="' . esc_url( mankai_quote_portal_view_url( 0 ) ) . '">' . esc_html__( 'Back to quotes', 'mankai-crm' ) . '</a></p></div>';
		return;
	}
	mankai_quote_editor_register_bar( $ctx );
	mankai_quote_editor_enqueue( $ctx );
	mankai_quote_editor_render( $ctx );
}
