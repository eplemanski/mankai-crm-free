<?php
/**
 * Staff record workspace - shell.
 *
 * One master-detail workspace (navigator rail + record list + view/edit content
 * pane) shared by Sessions, Clients, Quotes, Invoices and Print orders. Renders
 * at the existing canonical URLs (/mkportal/sessions/, ?cp_session_id=,
 * ?cp_edit_session=, and each entity's equivalents). The detail / edit panes
 * re-host the existing focused-view and edit-form bodies in an "embed" context
 * (no shell command bar, no per-page panel roots - the workspace owns one
 * shared copy).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/actions-menu.php';
require_once __DIR__ . '/row-date-col.php';

// ─────────────────────────────────────────────────────────────────────────────
// Availability + request detection
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Whether the workspace composition is enabled for desktop surfaces.
 *
 * The workspace is the sole desktop composition for its entities.
 * A per-request escape hatch (?mankai_workspace=classic) is honored ONLY while the
 * legacy compositions still exist in the codebase; once they are removed this
 * returns true unconditionally.
 *
 * @return bool
 */
function mankai_workspace_is_enabled() {
	return true;
}

/**
 * True when the current request renders the mobile staff surface (workspace never runs there).
 *
 * @return bool
 */
function mankai_workspace_is_mobile_surface() {
	return function_exists( 'mankai_admin_portal_is_mobile_surface' ) && mankai_admin_portal_is_mobile_surface();
}

/**
 * Sessions workspace uses the split shell: list rail + work pane. (It was
 * three panes until the chat column went, SV1; the client card now links to
 * the conversation on the Messages page.)
 *
 * @param array $provider Provider config.
 * @return bool
 */
function mankai_workspace_is_sessions_three_pane( array $provider ) {
	return 'session' === (string) ( $provider['entity'] ?? '' );
}

/**
 * Sessions workspace uses the same no-page-chrome shell as Today / Messages.
 * Sub-screens (archive, add, payment, …) keep the spanning chrome.
 *
 * @return bool
 */
function mankai_workspace_sessions_hides_page_chrome() {
	if ( ! mankai_workspace_is_enabled() || mankai_workspace_is_mobile_surface() ) {
		return false;
	}
	$route = isset( $GLOBALS['mankai_admin_portal_current_route'] ) ? (string) $GLOBALS['mankai_admin_portal_current_route'] : '';
	$route = trim( $route, '/' );
	if ( 'sessions' !== $route ) {
		return false;
	}
	return ! mankai_workspace_request_has_subview( 'session' );
}

/**
 * Clients workspace uses the Messages-style list rail (title + New + pills).
 *
 * @param array $provider Provider config.
 * @return bool
 */
function mankai_workspace_is_clients_rail( array $provider ) {
	if ( 'client' !== (string) ( $provider['entity'] ?? '' ) ) {
		return false;
	}
	if ( mankai_workspace_is_mobile_surface() ) {
		return false;
	}
	return ! mankai_workspace_request_has_subview( 'client' );
}

/**
 * Clients workspace uses the same no-page-chrome shell as Messages.
 * Classic / archive / add-client screens keep the spanning chrome.
 *
 * @return bool
 */
function mankai_workspace_clients_hides_page_chrome() {
	if ( function_exists( 'mankai_admin_portal_clients_hub_should_render' ) && mankai_admin_portal_clients_hub_should_render() ) {
		return false;
	}
	if ( ! mankai_workspace_is_enabled() ) {
		return false;
	}
	$route = isset( $GLOBALS['mankai_admin_portal_current_route'] ) ? (string) $GLOBALS['mankai_admin_portal_current_route'] : '';
	$route = trim( $route, '/' );
	if ( 'users' !== $route ) {
		return false;
	}
	return mankai_workspace_is_clients_rail( array( 'entity' => 'client' ) );
}

/**
 * Quotes / invoices / print orders use the Messages-style list rail.
 *
 * @param array $provider Provider config.
 * @return bool
 */
function mankai_workspace_is_list_rail( array $provider ) {
	$entity = (string) ( $provider['entity'] ?? '' );
	if ( ! in_array( $entity, array( 'quote', 'invoice', 'print_order' ), true ) ) {
		return false;
	}
	if ( mankai_workspace_is_mobile_surface() ) {
		return false;
	}
	return ! mankai_workspace_request_has_subview( $entity );
}

/**
 * Money / print-shop rails use the same no-page-chrome shell as Messages.
 * Full-page create / classic screens keep the spanning chrome.
 *
 * @return bool
 */
function mankai_workspace_list_rail_hides_page_chrome() {
	if ( ! mankai_workspace_is_enabled() ) {
		return false;
	}
	$route = isset( $GLOBALS['mankai_admin_portal_current_route'] ) ? (string) $GLOBALS['mankai_admin_portal_current_route'] : '';
	$route = trim( $route, '/' );
	$map   = array(
		'quotes'       => 'quote',
		'invoices'     => 'invoice',
		'print-orders' => 'print_order',
	);
	if ( ! isset( $map[ $route ] ) ) {
		return false;
	}
	return mankai_workspace_is_list_rail( array( 'entity' => $map[ $route ] ) );
}

/**
 * Query args that route to full-page sub-screens (docs, payments, updates, …).
 * When any of these are present the request is NOT a workspace view.
 *
 * @param string $entity session|client|quote|invoice|print_order.
 * @return bool
 */
function mankai_workspace_request_has_subview( $entity ) {
	// Note: cp_quick_session / cp_add_session are NOT sub-views — the
	// quick-create hub is an overlay on the workspace (see mankai_workspace_render_page).
	$common = array( 'cp_doc_manage', 'cp_doc_view' );
	$map    = array(
		'session'     => array_merge( $common, array( 'cp_session_archive', 'cp_session_payment', 'cp_session_post_update', 'cp_manage_session', 'cp_delete_session' ) ),
		// Clients: archives, lead sub-actions, and the classic escape hatch stay
		// full-page. cp_view_lead is workspace-handled (embedded lead detail);
		// cp_open_add_client opens the add modal over the workspace.
		'client'      => array( 'cp_user_archive', 'cp_edit_appointment', 'cp_convert_lead', 'cp_delete_lead', 'mankai_add_client', 'cp_debug_standing', 'cp_force_lead', 'cp_ws_classic' ),
		// Quotes: none. cp_new_quote, cp_quote_pick and cp_edit_quote are sent to the
		// quote editor (route quotes-edit) before the page renders.
		'quote'       => array(),
		// Invoices: cp_new_invoice goes to the editor (route invoices-edit); cp_invoice_id/cp_edit_invoice are workspace.
		'invoice'     => array( 'cp_new_invoice' ),
		// Print orders: no admin-side creation, and no classic screens since sweep 3.
		'print_order' => array(),
	);
	if ( empty( $map[ $entity ] ) ) {
		return false;
	}
	foreach ( $map[ $entity ] as $arg ) {
		if ( isset( $_GET[ $arg ] ) && '' !== $_GET[ $arg ] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}
	}
	return false;
}

/**
 * Whether the CURRENT mkportal request will render the workspace body.
 * Used by the shell (builder-route full-bleed, FAB suppression, the quick-create modules it prints).
 *
 * @param string|null $route A route to ask about with this request's query; null for the current route.
 * @return bool
 */
function mankai_workspace_is_workspace_view_request( $route = null ) {
	$route = null !== $route ? (string) $route : ( isset( $GLOBALS['mankai_admin_portal_current_route'] ) ? (string) $GLOBALS['mankai_admin_portal_current_route'] : '' );
	$route = trim( $route, '/' );
	$map   = array(
		'sessions'     => 'session',
		'users'        => 'client',
		'quotes'       => 'quote',
		'invoices'     => 'invoice',
		'print-orders' => 'print_order',
	);
	if ( ! isset( $map[ $route ] ) ) {
		return false;
	}
	if ( 'users' === $route
		&& function_exists( 'mankai_admin_portal_clients_hub_should_render' )
		&& mankai_admin_portal_clients_hub_should_render() ) {
		return false;
	}
	if ( ! mankai_workspace_is_enabled() || mankai_workspace_is_mobile_surface() ) {
		return false;
	}
	return ! mankai_workspace_request_has_subview( $map[ $route ] );
}

// ─────────────────────────────────────────────────────────────────────────────
// Embed context (existing view/edit renderers check this to skip page chrome)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * True while an existing view/edit body is being rendered inside the workspace
 * pane. Renderers use this to skip the shell command bar, per-page panel roots,
 * and the edit preview aside.
 *
 * @return bool
 */
function mankai_workspace_is_embed() {
	return ! empty( $GLOBALS['mankai_workspace_embed'] );
}

/**
 * Toggle the embed rendering context.
 *
 * @param bool $on On/off.
 */
function mankai_workspace_set_embed( $on ) {
	$GLOBALS['mankai_workspace_embed'] = (bool) $on;
}

// ─────────────────────────────────────────────────────────────────────────────
// Providers
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Provider config for an entity. Thin config arrays live in each feature's
 * workspace-provider.php (sessions, clients, quotes, invoices, print-orders).
 *
 * @param string $entity session|client|quote|invoice|print_order.
 * @return array|null
 */
function mankai_workspace_get_provider( $entity ) {
	if ( 'session' === $entity && function_exists( 'mankai_workspace_sessions_provider' ) ) {
		return mankai_workspace_sessions_provider();
	}
	if ( 'client' === $entity && function_exists( 'mankai_workspace_clients_provider' ) ) {
		return mankai_workspace_clients_provider();
	}
	if ( 'quote' === $entity && function_exists( 'mankai_quote_workspace_provider' ) ) {
		return mankai_quote_workspace_provider();
	}
	if ( 'invoice' === $entity && function_exists( 'mankai_workspace_invoices_provider' ) ) {
		return mankai_workspace_invoices_provider();
	}
	if ( 'print_order' === $entity && function_exists( 'mankai_workspace_porders_provider' ) ) {
		return mankai_workspace_porders_provider();
	}
	return null;
}

// ─────────────────────────────────────────────────────────────────────────────
// Record source (post-based defaults; providers may override for non-post records)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Whether an ID is a valid record for the provider.
 *
 * @param array  $provider Provider config.
 * @param int    $id       Record ID.
 * @param string $context  'state' (type check only) or 'ajax' (type + published).
 * @return bool
 */
function mankai_workspace_validate_record( array $provider, $id, $context = 'state' ) {
	$id = (int) $id;
	if ( 0 === $id ) {
		return false;
	}
	if ( ! empty( $provider['validate_record'] ) && is_callable( $provider['validate_record'] ) ) {
		return (bool) call_user_func( $provider['validate_record'], $id, $context );
	}
	if ( $id < 0 ) {
		return false;
	}
	if ( empty( $provider['cpt'] ) || $provider['cpt'] !== get_post_type( $id ) ) {
		return false;
	}
	if ( 'ajax' === $context && 'publish' !== get_post_status( $id ) ) {
		return false;
	}
	return true;
}

/**
 * Display title for a record (AJAX payloads, announcements).
 *
 * @param array $provider Provider config.
 * @param int   $id       Record ID.
 * @return string
 */
function mankai_workspace_record_title( array $provider, $id ) {
	if ( ! empty( $provider['record_title'] ) && is_callable( $provider['record_title'] ) ) {
		return (string) call_user_func( $provider['record_title'], $id );
	}
	return html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' );
}

// ─────────────────────────────────────────────────────────────────────────────
// URL + state
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Canonical workspace URL for an entity + args (mkportal when active, wp-admin fallback).
 *
 * @param array $provider Provider config.
 * @param array $args     Query args.
 * @return string
 */
function mankai_workspace_url( array $provider, array $args = array() ) {
	if ( defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && function_exists( 'mankai_admin_portal_url' ) ) {
		return mankai_admin_portal_url( $provider['route'], $args );
	}
	$args['page'] = 'cp-ledger-portal-' . $provider['route'];
	return add_query_arg( $args, admin_url( 'admin.php' ) );
}

/**
 * Parse workspace state from a request-args array.
 *
 * @param array $provider Provider config.
 * @param array $src      Source args (e.g. $_GET or AJAX POST).
 * @return array{id:int,mode:string,view:string,status:string,attention:string,search:string}
 */
function mankai_workspace_get_state( array $provider, array $src ) {
	$id   = 0;
	$mode = '';

	$edit_id = isset( $src[ $provider['edit_param'] ] ) ? absint( $src[ $provider['edit_param'] ] ) : 0;
	$view_id = isset( $src[ $provider['id_param'] ] ) ? absint( $src[ $provider['id_param'] ] ) : 0;

	if ( $edit_id > 0 && mankai_workspace_validate_record( $provider, $edit_id ) ) {
		$id   = $edit_id;
		$mode = 'edit';
		// Print orders (module panes) and providers with no edit pane (invoices): edit URLs show the record.
		if ( 'print_order' === (string) ( $provider['entity'] ?? '' ) || empty( $provider['render_edit'] ) ) {
			$mode = 'view';
		}
	} elseif ( $view_id > 0 && mankai_workspace_validate_record( $provider, $view_id ) ) {
		$id   = $view_id;
		$mode = 'view';
	}

	// Alternate record namespace (e.g. clients: cp_view_lead → negative lead IDs).
	if ( 0 === $id && ! empty( $provider['alt_id_param'] ) ) {
		$alt_id = isset( $src[ $provider['alt_id_param'] ] ) ? absint( $src[ $provider['alt_id_param'] ] ) : 0;
		if ( $alt_id > 0 && mankai_workspace_validate_record( $provider, -$alt_id ) ) {
			$id   = -$alt_id;
			$mode = 'view';
		}
	}

	$view = isset( $src['cp_view'] ) ? sanitize_key( (string) $src['cp_view'] ) : '';
	if ( '' !== $view && ! empty( $provider['view_aliases'] ) && is_array( $provider['view_aliases'] ) && isset( $provider['view_aliases'][ $view ] ) ) {
		$view = sanitize_key( (string) $provider['view_aliases'][ $view ] );
	}
	if ( ! in_array( $view, array_keys( $provider['views'] ), true ) ) {
		$view = '';
	}

	$status = isset( $src['cp_filter_status'] ) ? sanitize_key( (string) $src['cp_filter_status'] ) : '';
	if ( 'all' === $status ) {
		$status = '';
	}
	$attention = isset( $src['cp_filter_action'] ) ? sanitize_key( (string) $src['cp_filter_action'] ) : '';
	$search    = isset( $src['cp_search'] ) ? sanitize_text_field( wp_unslash( (string) $src['cp_search'] ) ) : '';

	if ( '' === $view && '' === $status && '' === $attention && '' === $search ) {
		$view = $provider['default_view'];
	}
	if ( '' === $view && ( '' !== $status || '' !== $attention || '' !== $search ) ) {
		$view = 'all';
	}

	return compact( 'id', 'mode', 'view', 'status', 'attention', 'search' );
}

/**
 * Published record count for an entity (used to decide first-run empty vs auto-open).
 *
 * @param array $provider Provider config.
 * @return int
 */
function mankai_workspace_total_records( array $provider ) {
	$counts = mankai_workspace_get_counts( $provider );
	return isset( $counts['views']['all'] ) ? (int) $counts['views']['all'] : 0;
}

/**
 * When landing without a selected record, open the next / default record automatically.
 * The right pane stays empty only when there are zero records.
 *
 * Alternate namespaces (e.g. clients: negative IDs for `cp_view_lead`) are already
 * a selection — never overwrite them with the default/first record.
 *
 * @param array $provider Provider config.
 * @param array $state    Workspace state from mankai_workspace_get_state().
 * @return array
 */
function mankai_workspace_apply_default_selection( array $provider, array $state ) {
	if ( 0 !== (int) $state['id'] || mankai_workspace_total_records( $provider ) <= 0 ) {
		return $state;
	}

	$id = 0;
	if ( ! empty( $provider['default_record'] ) && is_callable( $provider['default_record'] ) ) {
		$id = (int) call_user_func( $provider['default_record'] );
	} elseif ( ! empty( $provider['next_up'] ) && is_callable( $provider['next_up'] ) ) {
		$next = call_user_func( $provider['next_up'] );
		$id   = ( $next && ! empty( $next['id'] ) ) ? (int) $next['id'] : 0;
	}

	if ( $id > 0 && mankai_workspace_validate_record( $provider, $id ) ) {
		$state['id']   = $id;
		$state['mode'] = 'view';
	}

	return $state;
}

/**
 * Query args representing the current filters (used to build shareable URLs).
 *
 * @param array $provider Provider config.
 * @param array $state    Workspace state.
 * @return array
 */
function mankai_workspace_state_query_args( array $provider, array $state ) {
	$out = array();
	if ( $state['view'] && $state['view'] !== $provider['default_view'] ) {
		$out['cp_view'] = $state['view'];
	}
	if ( $state['status'] ) {
		$out['cp_filter_status'] = $state['status'];
	}
	if ( $state['attention'] ) {
		$out['cp_filter_action'] = $state['attention'];
	}
	if ( '' !== $state['search'] ) {
		$out['cp_search'] = $state['search'];
	}
	return $out;
}

/**
 * Query args that address the current selection (view/edit param, or the
 * alternate namespace param for negative IDs).
 *
 * @param array $provider Provider config.
 * @param array $state    Workspace state.
 * @return array
 */
function mankai_workspace_selection_args( array $provider, array $state ) {
	if ( empty( $state['id'] ) ) {
		return array();
	}
	if ( $state['id'] < 0 && ! empty( $provider['alt_id_param'] ) ) {
		return array( $provider['alt_id_param'] => -$state['id'] );
	}
	return array( ( 'edit' === $state['mode'] ? $provider['edit_param'] : $provider['id_param'] ) => $state['id'] );
}

// ─────────────────────────────────────────────────────────────────────────────
// wp-admin → workspace redirect (list/view/edit only; sub-screens keep working)
// ─────────────────────────────────────────────────────────────────────────────

// admin_menu (late) runs before wp-admin/includes/menu.php's access check, so the
// redirect also covers ledger pages that are not registered in the current mode.
// admin_page_access_denied is the final net right before core's wp_die;
// admin_init covers the legacy generic slug.
add_action( 'admin_menu', 'mankai_workspace_maybe_redirect_wp_admin', PHP_INT_MAX );
add_action( 'admin_page_access_denied', 'mankai_workspace_maybe_redirect_wp_admin', 0 );
add_action( 'admin_init', 'mankai_workspace_maybe_redirect_wp_admin' );
/**
 * Classic wp-admin ledger pages stop being a second desktop UI: list/view/edit
 * requests are redirected into the staff workspace before any output.
 * Sub-screens (payments, docs, updates, …) are left alone.
 */
function mankai_workspace_maybe_redirect_wp_admin() {
	if ( wp_doing_ajax() || ! is_admin() || ! mankai_workspace_is_enabled() ) {
		return;
	}
	if ( ! defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) || ! MANKAI_ADMIN_PORTAL_ACTIVE || ! function_exists( 'mankai_admin_portal_url' ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$page = isset( $_GET['page'] ) ? sanitize_key( (string) $_GET['page'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( '' === $page || 'mankai' === $page ) {
		return;
	}

	$targets = array(
		'session'     => array( 'cp-ledger-portal-sessions' ),
		'client'      => array( 'cp-ledger-portal-users' ),
		'quote'       => array( 'cp-ledger-portal-quotes' ),
		'invoice'     => array( 'cp-ledger-portal-invoices' ),
		'print_order' => array( 'cp-ledger-portal-print-orders' ),
	);

	foreach ( $targets as $entity => $pages ) {
		$provider = mankai_workspace_get_provider( $entity );
		if ( ! $provider ) {
			continue;
		}
		$is_entity_page = in_array( $page, $pages, true );
		// Legacy generic page (page=cp-ledger-portal&cp_edit_session=…).
		$is_legacy_edit = ( 'cp-ledger-portal' === $page )
			&& ( ! empty( $_GET[ $provider['edit_param'] ] ) || ! empty( $_GET[ $provider['id_param'] ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $is_entity_page && ! $is_legacy_edit ) {
			continue;
		}
		if ( mankai_workspace_request_has_subview( $entity ) ) {
			return; // Sub-screen: keep rendering where requested.
		}
		$state = mankai_workspace_get_state( $provider, $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$state = mankai_workspace_apply_default_selection( $provider, $state );
		$args  = array_merge( mankai_workspace_state_query_args( $provider, $state ), mankai_workspace_selection_args( $provider, $state ) );
		wp_safe_redirect( mankai_workspace_url( $provider, $args ) );
		exit;
	}
}

// ─────────────────────────────────────────────────────────────────────────────
// Entity-page dispatch entry
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Render the workspace for the current list/view/edit request.
 * Called from the entity page dispatchers after all sub-screen params were handled.
 *
 * @param string $entity session|client|quote|invoice|print_order.
 * @param bool   $force  Render even on the mobile surface (list fallback: the
 *                       mobile renderer registry normally intercepts these URLs
 *                       before the desktop callback runs).
 * @return bool True when the workspace rendered (caller must return).
 */
function mankai_workspace_render_entity_request( $entity, $force = false ) {
	$provider = mankai_workspace_get_provider( $entity );
	if ( ! $provider ) {
		return false;
	}
	if ( ! $force && ( ! mankai_workspace_is_enabled() || mankai_workspace_is_mobile_surface() ) ) {
		return false;
	}

	// Legacy delegation (e.g. /mkportal/?cp_edit_session=…): normalize to the
	// canonical workspace route so the URL, shell nav highlight, and full-bleed
	// layout all agree. The route callback runs before any output is sent.
	$current_route = isset( $GLOBALS['mankai_admin_portal_current_route'] ) ? trim( (string) $GLOBALS['mankai_admin_portal_current_route'], '/' ) : null;
	if ( null !== $current_route && $current_route !== $provider['route']
		&& defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) && MANKAI_ADMIN_PORTAL_ACTIVE && ! headers_sent() ) {
		$state = mankai_workspace_get_state( $provider, $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$state = mankai_workspace_apply_default_selection( $provider, $state );
		$args  = array_merge( mankai_workspace_state_query_args( $provider, $state ), mankai_workspace_selection_args( $provider, $state ) );
		wp_safe_redirect( mankai_workspace_url( $provider, $args ) );
		exit;
	}

	mankai_workspace_render_page( $provider );
	return true;
}

// ─────────────────────────────────────────────────────────────────────────────
// Query building (shared by SSR + AJAX list endpoint)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Workspace list page size (initial load + each Load more batch).
 *
 * @return int
 */
function mankai_workspace_list_page_size() {
	return 15;
}

/**
 * Build WP_Query args for a workspace list page (without pagination applied).
 *
 * @param array $provider Provider config.
 * @param array $state    Workspace state.
 * @return array|\WP_Error Query args, or WP_Error when search matches nothing.
 */
function mankai_workspace_build_query_args( array $provider, array $state ) {
	$args = array(
		'post_type'        => $provider['cpt'],
		'post_status'      => 'publish',
		'no_found_rows'    => true,
		'fields'           => 'ids',
		'orderby'          => 'date',
		'order'            => 'DESC',
		'suppress_filters' => false,
	);

	$date_meta  = $provider['date_meta'];
	$meta_query = mankai_workspace_view_meta_query( $provider, $state['view'] );

	switch ( $state['view'] ) {
		case 'upcoming':
			$args['meta_key'] = mankai_portal_meta_key( $date_meta );
			$args['orderby']  = 'meta_value';
			$args['order']    = 'ASC';
			break;
		case 'past':
			$args['meta_key'] = mankai_portal_meta_key( $date_meta );
			$args['orderby']  = 'meta_value';
			$args['order']    = 'DESC';
			break;
		case 'no_show':
			$args['meta_key'] = mankai_portal_meta_key( $date_meta );
			$args['orderby']  = 'meta_value';
			$args['order']    = 'DESC';
			break;
		case 'nodate':
		case 'all':
		default:
			break;
	}

	if ( $state['status'] ) {
		$status_value = $state['status'];
		$compare      = '=';
		if ( 'session' === ( $provider['entity'] ?? '' ) && function_exists( 'mankai_portal_session_status_query_values' ) ) {
			$status_value = mankai_portal_session_status_query_values( $state['status'] );
			$compare      = count( $status_value ) > 1 ? 'IN' : '=';
		}
		$meta_query[] = array(
			'key'     => mankai_portal_meta_key( $provider['status_meta'] ),
			'value'   => $status_value,
			'compare' => $compare,
		);
	}

	if ( $state['attention'] && ! empty( $provider['attention_query'] ) && is_callable( $provider['attention_query'] ) ) {
		$frag = call_user_func( $provider['attention_query'], $state['attention'] );
		if ( is_array( $frag ) && ! empty( $frag ) ) {
			$meta_query[] = array(
				'key'     => 'mankai_client_user_id',
				'value'   => '0',
				'compare' => '>',
				'type'    => 'NUMERIC',
			);
			foreach ( $frag as $clause ) {
				$meta_query[] = $clause;
			}
		}
	}

	if ( '' !== $state['search'] ) {
		$title_ids = get_posts(
			array(
				'post_type'      => $provider['cpt'],
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				's'              => $state['search'],
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		$client_post_ids = array();
		$user_search     = new WP_User_Query(
			array(
				'search'         => '*' . $state['search'] . '*',
				'search_columns' => array( 'display_name', 'user_email' ),
				'fields'         => 'ID',
				'number'         => 20,
			)
		);
		$matched_users   = $user_search->get_results();
		if ( ! empty( $matched_users ) ) {
			$client_post_ids = get_posts(
				array(
					'post_type'      => $provider['cpt'],
					'post_status'    => 'publish',
					'posts_per_page' => 200,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'meta_query'     => array(
						array(
							'key'     => 'mankai_client_user_id',
							'value'   => array_map( 'intval', $matched_users ),
							'compare' => 'IN',
							'type'    => 'NUMERIC',
						),
					),
				)
			);
		}
		$merged = array_unique( array_merge( $title_ids, $client_post_ids ) );
		if ( empty( $merged ) ) {
			return new WP_Error( 'no_search_matches' );
		}
		$args['post__in'] = $merged;
		$args['orderby']  = 'post__in';
	}

	if ( ! empty( $meta_query ) ) {
		$args['meta_query'] = $meta_query;
	}

	return $args;
}

/**
 * Prime post/user caches for a page of list rows.
 *
 * @param array<int> $ids Post IDs.
 */
function mankai_workspace_prime_row_caches( array $ids ) {
	if ( empty( $ids ) ) {
		return;
	}
	update_meta_cache( 'post', $ids );
	_prime_post_caches( $ids, false, false );
	mankai_workspace_prime_ledger_cache( $ids );
}

/**
 * Fetch matching record IDs when attention filters need PHP refinement.
 *
 * @param array $provider Provider config.
 * @param array $state    Workspace state.
 * @param int   $limit    Page size.
 * @param int   $offset   Rows already shown.
 * @return array{ids:array<int>,has_more:bool}
 */
function mankai_workspace_query_page_post_filtered( array $provider, array $state, $limit, $offset ) {
	$base = mankai_workspace_build_query_args( $provider, $state );
	if ( is_wp_error( $base ) ) {
		return array(
			'ids'      => array(),
			'has_more' => false,
		);
	}

	$batch_size    = max( $limit * 3, 30 );
	$sql_offset    = 0;
	$skipped       = 0;
	$collected     = array();
	$filter_cb     = $provider['attention_post_filter'];
	$attention_key = $state['attention'];

	while ( count( $collected ) <= $limit ) {
		$args                   = $base;
		$args['posts_per_page'] = $batch_size;
		$args['offset']         = $sql_offset;

		$raw = get_posts( $args );
		if ( empty( $raw ) ) {
			break;
		}

		foreach ( $raw as $pid ) {
			if ( ! call_user_func( $filter_cb, $attention_key, $pid ) ) {
				continue;
			}
			if ( $skipped < $offset ) {
				++$skipped;
				continue;
			}
			$collected[] = (int) $pid;
			if ( count( $collected ) > $limit ) {
				break 2;
			}
		}

		$sql_offset += count( $raw );
		if ( count( $raw ) < $batch_size ) {
			break;
		}
	}

	$has_more = count( $collected ) > $limit;
	if ( $has_more ) {
		$collected = array_slice( $collected, 0, $limit );
	}

	mankai_workspace_prime_row_caches( $collected );

	return array(
		'ids'      => $collected,
		'has_more' => $has_more,
	);
}

/**
 * Fetch matching record IDs for a workspace state (one page + has_more flag).
 *
 * @param array $provider Provider config.
 * @param array $state    Workspace state.
 * @param int   $limit    Page size.
 * @param int   $offset   Offset.
 * @return array{ids:array<int>,has_more:bool}
 */
function mankai_workspace_query_page( array $provider, array $state, $limit = 0, $offset = 0 ) {
	$limit  = $limit > 0 ? absint( $limit ) : mankai_workspace_list_page_size();
	$offset = max( 0, absint( $offset ) );

	// Non-post providers (e.g. clients = WP users) supply their own pager.
	if ( ! empty( $provider['query_page'] ) && is_callable( $provider['query_page'] ) ) {
		$page = call_user_func( $provider['query_page'], $state, $limit, $offset );
		return is_array( $page ) ? $page : array(
			'ids'      => array(),
			'has_more' => false,
		);
	}

	$needs_post_filter = $state['attention']
		&& ! empty( $provider['attention_post_filter'] )
		&& is_callable( $provider['attention_post_filter'] );

	if ( $needs_post_filter ) {
		return mankai_workspace_query_page_post_filtered( $provider, $state, $limit, $offset );
	}

	$base = mankai_workspace_build_query_args( $provider, $state );
	if ( is_wp_error( $base ) ) {
		return array(
			'ids'      => array(),
			'has_more' => false,
		);
	}

	// Offset + (limit+1) detects has_more. Using paged with page size
	// limit+1 skips one row at every page boundary.
	$args                   = $base;
	$args['posts_per_page'] = $limit + 1;
	$args['offset']         = $offset;

	$ids = get_posts( $args );

	$has_more = count( $ids ) > $limit;
	if ( $has_more ) {
		$ids = array_slice( $ids, 0, $limit );
	}

	mankai_workspace_prime_row_caches( $ids );

	return array(
		'ids'      => $ids,
		'has_more' => $has_more,
	);
}

/**
 * Batch-prime the request-scoped ledger summary cache for a page of records so
 * per-row mankai_portal_calc_remaining() calls do not each run their own aggregate
 * query. Mirrors mankai_portal_get_ledger_summary()'s SQL with GROUP BY entity.
 * Phase-billed (milestone-mode) sessions are skipped (they roll up from linked invoices).
 *
 * Entries written here are read back by mankai_portal_get_ledger_summary() as its
 * own, so the shape and the numbers MUST match what that function would have
 * computed - including the currency dimension the 2026-09 multi-currency audit
 * added there. A payment only counts toward an entity's paid_to_date when the
 * payment's own `currency` meta matches the ENTITY's currency; the rest are
 * reported additively in `currency_mismatch_count`. See the long comment in
 * src/shared/ledger.php for why under-counting is the deliberate choice, and
 * {@see mankai_portal_ledger_payment_currency_counts()} for the same rule in PHP.
 *
 * Because that predicate is relative to each entity's own currency and this
 * query groups many entities at once, the page is bucketed by resolved entity
 * currency and one aggregate runs per distinct currency - normally exactly one
 * (mankai_portal_launch_usd_only() is on by default, so every entity is USD), and
 * never one per entity: mankai_workspace_invoices_snapshot() primes every invoice
 * in the install through here, so per-entity queries are not an option.
 *
 * @param array<int> $ids Session and invoice post IDs.
 */
function mankai_workspace_prime_ledger_cache( array $ids ) {
	if ( ! defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) || ! function_exists( 'mankai_portal_round_money' ) || ! function_exists( 'mankai_portal_get_currency' ) ) {
		// No currency resolver means no way to match this function's sibling;
		// prime nothing rather than cache a currency-blind number under a key
		// mankai_portal_get_ledger_summary() cannot tell apart from its own.
		return;
	}
	if ( ! isset( $GLOBALS['mankai_portal_ledger_summary_cache'] ) || ! is_array( $GLOBALS['mankai_portal_ledger_summary_cache'] ) ) {
		$GLOBALS['mankai_portal_ledger_summary_cache'] = array();
	}

	// Entity id lists keyed by the entity's own uppercase currency code.
	$want = array();
	foreach ( $ids as $id ) {
		$id = absint( $id );
		if ( ! $id || isset( $GLOBALS['mankai_portal_ledger_summary_cache'][ $id ] ) ) {
			continue;
		}
		// Phase-billed sessions use the invoice rollup path - leave to the domain helper.
		if ( function_exists( 'mankai_portal_project_entity_uses_milestone_billing' ) && mankai_portal_project_entity_uses_milestone_billing( $id ) ) {
			continue;
		}
		// Same resolution (and same pinned 'USD' fallback) as the direct call.
		$entity_currency = strtoupper( trim( (string) mankai_portal_get_currency( $id ) ) );
		if ( '' === $entity_currency ) {
			$entity_currency = 'USD';
		}
		$want[ $entity_currency ][] = $id;
	}
	if ( empty( $want ) ) {
		return;
	}

	global $wpdb;
	$refund_total_key  = defined( 'MANKAI_PORTAL_STRIPE_REFUND_TOTAL_META' ) ? MANKAI_PORTAL_STRIPE_REFUND_TOTAL_META : 'mankai_stripe_refund_total';
	$paypal_refund_key = defined( 'MANKAI_PORTAL_PAYPAL_REFUND_TOTAL_META' ) ? MANKAI_PORTAL_PAYPAL_REFUND_TOTAL_META : 'mankai_paypal_refund_total';

	foreach ( $want as $entity_currency => $bucket ) {
		// Array keys narrow a numeric-looking code to int; the SQL binds a string.
		$entity_currency = (string) $entity_currency;
		$in              = implode( ',', array_map( 'absint', $bucket ) );

		/*
		 * Character-for-character the predicate mankai_portal_get_ledger_summary()
		 * builds, so the two aggregates cannot disagree: on a USD entity an
		 * absent or blank payment currency counts (legacy money is USD), on any
		 * other currency it is a mismatch. Every bucket member shares one
		 * currency, which is what lets a scalar predicate serve a GROUP BY.
		 */
		$cur_ok = ( 'USD' === $entity_currency )
			? "( mcur.meta_value IS NULL OR TRIM(mcur.meta_value) = '' OR UPPER(TRIM(mcur.meta_value)) = %s )"
			: '( mcur.meta_value IS NOT NULL AND UPPER(TRIM(mcur.meta_value)) = %s )';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is absint()-sanitized; $cur_ok is a literal whose only variable is a %s placeholder.
		$sql = $wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- ten values for ten placeholders: five are written in the query, the other five arrive in $cur_ok (one per currency predicate), which the sniff cannot see.
			"
			SELECT mp.meta_value AS entity_id,
				COALESCE(SUM(CASE WHEN ms.meta_value = 'completed' AND (mb.meta_value IS NULL OR mb.meta_value = '' OR mb.meta_value = '1') AND {$cur_ok} THEN CAST(ma.meta_value AS DECIMAL(18,2)) - COALESCE(CAST(mref.meta_value AS DECIMAL(18,2)), 0) - COALESCE(CAST(mrefp.meta_value AS DECIMAL(18,2)), 0) ELSE 0 END), 0) AS paid_to_date,
				COALESCE(SUM(CASE WHEN ms.meta_value = 'completed' AND (mb.meta_value IS NULL OR mb.meta_value = '' OR mb.meta_value = '1') AND {$cur_ok} THEN 1 ELSE 0 END), 0) AS count_completed,
				COALESCE(SUM(CASE WHEN ms.meta_value = 'completed' AND (mb.meta_value IS NULL OR mb.meta_value = '' OR mb.meta_value = '1') AND (mt.meta_value = 'installment' OR mt.meta_value = 'payoff' OR mt.meta_value = 'pay_in_full') AND {$cur_ok} THEN 1 ELSE 0 END), 0) AS count_installments,
				COALESCE(SUM(CASE WHEN ms.meta_value = 'completed' AND mt.meta_value = 'deposit' AND {$cur_ok} THEN 1 ELSE 0 END), 0) AS count_deposit,
				COALESCE(SUM(CASE WHEN ms.meta_value = 'completed' AND (mb.meta_value IS NULL OR mb.meta_value = '' OR mb.meta_value = '1') AND NOT {$cur_ok} THEN 1 ELSE 0 END), 0) AS currency_mismatch_count
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} mp ON mp.post_id = p.ID AND mp.meta_key = 'mankai_project_id' AND mp.meta_value IN ({$in})
				AND mp.meta_id = (SELECT MAX(pm0.meta_id) FROM {$wpdb->postmeta} pm0 WHERE pm0.post_id = p.ID AND pm0.meta_key = 'mankai_project_id')
			LEFT JOIN {$wpdb->postmeta} ma ON ma.post_id = p.ID AND ma.meta_key = 'mankai_amount'
				AND ma.meta_id = (SELECT MAX(pm_a.meta_id) FROM {$wpdb->postmeta} pm_a WHERE pm_a.post_id = p.ID AND pm_a.meta_key = 'mankai_amount')
			LEFT JOIN {$wpdb->postmeta} ms ON ms.post_id = p.ID AND ms.meta_key = 'mankai_payment_status'
				AND ms.meta_id = (SELECT MAX(pm_s.meta_id) FROM {$wpdb->postmeta} pm_s WHERE pm_s.post_id = p.ID AND pm_s.meta_key = 'mankai_payment_status')
			LEFT JOIN {$wpdb->postmeta} mt ON mt.post_id = p.ID AND mt.meta_key = 'mankai_payment_type'
				AND mt.meta_id = (SELECT MAX(pm_t.meta_id) FROM {$wpdb->postmeta} pm_t WHERE pm_t.post_id = p.ID AND pm_t.meta_key = 'mankai_payment_type')
			LEFT JOIN {$wpdb->postmeta} mb ON mb.post_id = p.ID AND mb.meta_key = 'mankai_applies_to_project_balance'
				AND mb.meta_id = (SELECT MAX(pm_b.meta_id) FROM {$wpdb->postmeta} pm_b WHERE pm_b.post_id = p.ID AND pm_b.meta_key = 'mankai_applies_to_project_balance')
			LEFT JOIN {$wpdb->postmeta} mref ON mref.post_id = p.ID AND mref.meta_key = %s
				AND mref.meta_id = (SELECT MAX(pm_r.meta_id) FROM {$wpdb->postmeta} pm_r WHERE pm_r.post_id = p.ID AND pm_r.meta_key = %s)
			LEFT JOIN {$wpdb->postmeta} mrefp ON mrefp.post_id = p.ID AND mrefp.meta_key = %s
				AND mrefp.meta_id = (SELECT MAX(pm_rp.meta_id) FROM {$wpdb->postmeta} pm_rp WHERE pm_rp.post_id = p.ID AND pm_rp.meta_key = %s)
			LEFT JOIN {$wpdb->postmeta} mcur ON mcur.post_id = p.ID AND mcur.meta_key = 'mankai_currency'
				AND mcur.meta_id = (SELECT MAX(pm_cu.meta_id) FROM {$wpdb->postmeta} pm_cu WHERE pm_cu.post_id = p.ID AND pm_cu.meta_key = 'mankai_currency')
			WHERE p.post_type = %s AND p.post_status = 'publish'
			GROUP BY mp.meta_value
			",
			// SELECT-clause placeholders come first: one per currency predicate above.
			$entity_currency,
			$entity_currency,
			$entity_currency,
			$entity_currency,
			$entity_currency,
			$refund_total_key,
			$refund_total_key,
			$paypal_refund_key,
			$paypal_refund_key,
			MANKAI_PORTAL_PAYMENT_CPT
		);
		// phpcs:enable

		$rows  = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is the $wpdb->prepare() result just above.
		$by_id = array();
		foreach ( (array) $rows as $row ) {
			$by_id[ absint( $row['entity_id'] ) ] = $row;
		}
		foreach ( $bucket as $id ) {
			$row = $by_id[ $id ] ?? null;
			$GLOBALS['mankai_portal_ledger_summary_cache'][ $id ] = array(
				'paid_to_date'            => mankai_portal_round_money( max( 0.0, $row ? (float) $row['paid_to_date'] : 0.0 ) ),
				'count_completed'         => $row ? (int) $row['count_completed'] : 0,
				'count_installments'      => $row ? (int) $row['count_installments'] : 0,
				'has_deposit_payment'     => $row ? ( (int) $row['count_deposit'] > 0 ) : false,
				// Additive, and part of the shape a direct call returns: completed
				// payments left out of every figure above for being in another
				// currency. Never add it to a total.
				'currency_mismatch_count' => $row ? max( 0, (int) $row['currency_mismatch_count'] ) : 0,
			);
		}
	}
}

/**
 * Rows HTML (with date-bucket group headings) for one page of records.
 *
 * @param array  $provider   Provider config.
 * @param array  $state      Workspace state.
 * @param int    $offset     Offset.
 * @param string $prev_group Group label already emitted by the previous page ('' on page 1).
 * @return array{html:string,has_more:bool,count:int,last_group:string,next_offset:int}
 */
function mankai_workspace_render_rows( array $provider, array $state, $offset = 0, $prev_group = '' ) {
	$offset = max( 0, absint( $offset ) );
	$page   = mankai_workspace_query_page( $provider, $state, mankai_workspace_list_page_size(), $offset );
	$ids    = $page['ids'];

	if ( empty( $ids ) && 0 === $offset ) {
		$html = '<div class="cp-ws-list-empty" role="status">';
		if ( function_exists( 'mankai_illust_empty_markup' ) ) {
			$html .= mankai_illust_empty_markup( 'no-search-results', true );
		}
		$html .= '<p class="cp-ws-list-empty__title">' . esc_html( $provider['labels']['list_empty_title'] ) . '</p>';
		$html .= '<p class="cp-ws-list-empty__text">' . esc_html( $provider['labels']['list_empty_text'] ) . '</p>';
		$html .= '</div>';
		return array(
			'html'        => $html,
			'has_more'    => false,
			'count'       => 0,
			'last_group'  => '',
			'next_offset' => 0,
		);
	}

	// Prime client users for the page in one query (post-based providers only;
	// custom query_page providers prime their own row caches).
	if ( empty( $provider['query_page'] ) ) {
		$client_ids = array();
		foreach ( $ids as $pid ) {
			$cid = (int) get_post_meta( $pid, 'mankai_client_user_id', true );
			if ( $cid > 0 ) {
				$client_ids[] = $cid;
			}
		}
		if ( ! empty( $client_ids ) ) {
			new WP_User_Query(
				array(
					'include' => array_unique( $client_ids ),
					'fields'  => 'all',
				)
			);
		}
	}

	$html          = '';
	$last_group    = (string) $prev_group;
	$grouped_views = isset( $provider['grouped_views'] ) && is_array( $provider['grouped_views'] )
		? $provider['grouped_views']
		: array( 'upcoming', 'past' );
	$grouped       = in_array( $state['view'], $grouped_views, true );
	$group_cb      = ( ! empty( $provider['row_group'] ) && is_callable( $provider['row_group'] ) )
		? $provider['row_group']
		: 'mankai_workspace_row_group_label';

	foreach ( $ids as $pid ) {
		if ( $grouped ) {
			$group = call_user_func( $group_cb, $provider, $state, $pid );
			if ( '' !== $group && $group !== $last_group ) {
				$html      .= '<div class="cp-ws-group" role="presentation">' . esc_html( $group ) . '</div>';
				$last_group = $group;
			}
		}
		$html .= call_user_func( $provider['render_row'], $pid, $state );
	}

	$row_count = count( $ids );

	return array(
		'html'        => $html,
		'has_more'    => (bool) $page['has_more'],
		'count'       => $row_count,
		'last_group'  => $last_group,
		'next_offset' => $offset + $row_count,
	);
}

/**
 * Date bucket label for grouped list views.
 *
 * @param array $provider Provider config.
 * @param array $state    Workspace state.
 * @param int   $pid      Post ID.
 * @return string
 */
function mankai_workspace_row_group_label( array $provider, array $state, $pid ) {
	$raw = (string) get_post_meta( $pid, mankai_portal_meta_key( $provider['date_meta'] ), true );
	$ts  = $raw ? strtotime( $raw ) : 0;
	if ( ! $ts ) {
		return __( 'No date', 'mankai-crm' );
	}
	$today_ymd = current_time( 'Y-m-d' );
	$today_ts  = strtotime( $today_ymd );
	$d         = gmdate( 'Y-m-d', $ts );

	if ( 'past' === $state['view'] ) {
		return date_i18n( 'F, Y', $ts );
	}

	if ( $d === $today_ymd ) {
		return __( 'Today', 'mankai-crm' );
	}
	if ( $d === gmdate( 'Y-m-d', strtotime( $today_ymd . ' +1 day' ) ) ) {
		return __( 'Tomorrow', 'mankai-crm' );
	}
	if ( $ts < strtotime( $today_ymd . ' +7 days' ) && $ts > $today_ts ) {
		return __( 'This week', 'mankai-crm' );
	}
	return __( 'Later', 'mankai-crm' );
}

/**
 * Compact money label for list rows ("$800" / "EUR 1,200").
 *
 * @param float  $amount   Amount.
 * @param string $currency Currency code.
 * @return string
 */
function mankai_workspace_money_short( $amount, $currency ) {
	$symbols = array(
		'USD' => '$',
		'EUR' => '€',
		'GBP' => '£',
		'AUD' => 'A$',
		'CAD' => 'C$',
		'NZD' => 'NZ$',
	);
	$cur     = strtoupper( (string) $currency );
	$num     = number_format_i18n( (float) $amount, 2 );
	$num     = preg_replace( '/[.,]00$/', '', $num );
	if ( isset( $symbols[ $cur ] ) ) {
		return $symbols[ $cur ] . $num;
	}
	return $cur . ' ' . $num;
}

// ─────────────────────────────────────────────────────────────────────────────
// Counts (transient-cached, single scan)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Quick-view / status / attention counts for the navigator. Cached 60s.
 *
 * @param array $provider Provider config.
 * @param bool  $force    Skip the transient.
 * @return array{views:array,statuses:array,attention:array}
 */
function mankai_workspace_get_counts( array $provider, $force = false ) {
	$key = 'mankai_ws_counts_' . $provider['entity'];
	if ( ! $force ) {
		$cached = get_transient( $key );
		if ( is_array( $cached ) && isset( $cached['views'] ) ) {
			return $cached;
		}
	}
	$counts = call_user_func( $provider['counts'] );
	set_transient( $key, $counts, 60 );
	return $counts;
}

/**
 * Drop cached navigator counts (all entities when none given).
 *
 * @param string $entity session|client|quote|invoice|print_order|''.
 */
function mankai_workspace_invalidate_counts( $entity = '' ) {
	if ( '' === $entity || 'session' === $entity ) {
		delete_transient( 'mankai_ws_counts_session' );
	}
	if ( '' === $entity || 'client' === $entity ) {
		delete_transient( 'mankai_ws_counts_client' );
		if ( function_exists( 'mankai_workspace_clients_invalidate_snapshot' ) ) {
			mankai_workspace_clients_invalidate_snapshot();
		}
	}
	if ( '' === $entity || 'quote' === $entity ) {
		delete_transient( 'mankai_ws_counts_quote' );
		if ( function_exists( 'mankai_quote_workspace_invalidate_snapshot' ) ) {
			mankai_quote_workspace_invalidate_snapshot();
		}
	}
	if ( '' === $entity || 'invoice' === $entity ) {
		delete_transient( 'mankai_ws_counts_invoice' );
		if ( function_exists( 'mankai_workspace_invoices_invalidate_snapshot' ) ) {
			mankai_workspace_invoices_invalidate_snapshot();
		}
	}
	if ( '' === $entity || 'print_order' === $entity ) {
		delete_transient( 'mankai_ws_counts_print_order' );
		if ( function_exists( 'mankai_workspace_porders_invalidate_snapshot' ) ) {
			mankai_workspace_porders_invalidate_snapshot();
		}
	}
}

add_action( 'save_post', 'mankai_workspace_counts_on_save_post', 20, 2 );
/**
 * Invalidate counts when a session/lead/quote/invoice/payment post changes.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post.
 */
function mankai_workspace_counts_on_save_post( $post_id, $post ) {
	$types = array();
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
		$types[ MANKAI_PORTAL_SESSION_CPT ] = 'session';
	}
	if ( defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) ) {
		$types[ MANKAI_PORTAL_PAYMENT_CPT ] = '';
	}
	if ( defined( 'MANKAI_PORTAL_LEAD_CPT' ) ) {
		$types[ MANKAI_PORTAL_LEAD_CPT ] = 'client';
	}
	if ( defined( 'MANKAI_QUOTE_CPT' ) ) {
		$types[ MANKAI_QUOTE_CPT ] = 'quote';
	}
	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) ) {
		$types[ MANKAI_PORTAL_INVOICE_CPT ] = 'invoice';
	}
	if ( isset( $types[ $post->post_type ] ) ) {
		mankai_workspace_invalidate_counts( $types[ $post->post_type ] );
		// Sessions also drive client classification + attention flags, and are
		// ledger accounts on the invoices workspace.
		if ( 'session' === $types[ $post->post_type ] ) {
			mankai_workspace_invalidate_counts( 'client' );
			mankai_workspace_invalidate_counts( 'invoice' );
		}
	}
}

add_action( 'trashed_post', 'mankai_workspace_counts_on_trash' );
add_action( 'added_post_meta', 'mankai_workspace_counts_on_meta', 20, 4 );
add_action( 'updated_post_meta', 'mankai_workspace_counts_on_meta', 20, 4 );
add_action( 'deleted_post_meta', 'mankai_workspace_counts_on_meta', 20, 4 );
/**
 * Invalidate counts when a tracked post is trashed.
 *
 * @param int $post_id Post ID.
 */
function mankai_workspace_counts_on_trash( $post_id ) {
	$type = get_post_type( $post_id );
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $type ) {
		mankai_workspace_invalidate_counts( 'session' );
		mankai_workspace_invalidate_counts( 'client' );
		mankai_workspace_invalidate_counts( 'invoice' );
	} elseif ( defined( 'MANKAI_PORTAL_LEAD_CPT' ) && MANKAI_PORTAL_LEAD_CPT === $type ) {
		mankai_workspace_invalidate_counts( 'client' );
	} elseif ( defined( 'MANKAI_QUOTE_CPT' ) && MANKAI_QUOTE_CPT === $type ) {
		mankai_workspace_invalidate_counts( 'quote' );
	} elseif ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $type ) {
		mankai_workspace_invalidate_counts( 'invoice' );
	} elseif ( defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) && MANKAI_PORTAL_PAYMENT_CPT === $type ) {
		// Payments back both the invoices ledger and the print shop lanes.
		mankai_workspace_invalidate_counts( 'invoice' );
		mankai_workspace_invalidate_counts( 'print_order' );
	}
}

// Quotes and invoices are hard-deleted (no trash step), so deleted_post must invalidate too.
add_action( 'deleted_post', 'mankai_workspace_counts_on_delete', 10, 2 );
/**
 * Invalidate counts when a tracked post is permanently deleted.
 *
 * @param int          $post_id Post ID.
 * @param WP_Post|null $post    Post object (WP ≥5.5 passes it).
 */
function mankai_workspace_counts_on_delete( $post_id, $post = null ) {
	$type = $post instanceof WP_Post ? $post->post_type : get_post_type( $post_id );
	if ( defined( 'MANKAI_QUOTE_CPT' ) && MANKAI_QUOTE_CPT === $type ) {
		mankai_workspace_invalidate_counts( 'quote' );
	}
	if ( defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === $type ) {
		mankai_workspace_invalidate_counts( 'invoice' );
	}
	if ( defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) && MANKAI_PORTAL_PAYMENT_CPT === $type ) {
		mankai_workspace_invalidate_counts( '' );
	}
}

// User lifecycle: the clients navigator counts + list snapshot key off WP users.
add_action( 'user_register', 'mankai_workspace_counts_on_user_change' );
add_action( 'profile_update', 'mankai_workspace_counts_on_user_change' );
add_action( 'deleted_user', 'mankai_workspace_counts_on_user_change' );
add_action( 'set_user_role', 'mankai_workspace_counts_on_user_change' );
/**
 * Invalidate client counts/snapshot when any user record changes.
 */
function mankai_workspace_counts_on_user_change() {
	mankai_workspace_invalidate_counts( 'client' );
}

/**
 * Invalidate counts on status/date meta changes (quick status endpoints update meta only).
 *
 * @param int    $meta_id  Meta row ID.
 * @param int    $post_id  Post ID.
 * @param string $meta_key Meta key.
 * @param mixed  $value    New value.
 */
function mankai_workspace_counts_on_meta( $meta_id, $post_id, $meta_key, $value ) {
	if ( in_array( $meta_key, array( 'mankai_client_user_id', 'mankai_lead_status' ), true ) ) {
		mankai_workspace_invalidate_counts( 'client' );
	}
	// Quote status/valid_until flips happen via update_post_meta only (no save_post).
	if ( in_array( $meta_key, array( 'mankai_quote_status', 'mankai_valid_until', 'mankai_sent_at', 'mankai_total_price', 'mankai_viewed_at' ), true )
		&& defined( 'MANKAI_QUOTE_CPT' ) && MANKAI_QUOTE_CPT === get_post_type( $post_id ) ) {
		mankai_workspace_invalidate_counts( 'quote' );
		return;
	}
	// Invoice billing meta flips (cancel/reopen, due dates, reminders) are meta-only.
	if ( in_array( $meta_key, array( 'mankai_invoice_status', 'mankai_next_due_date_override', 'mankai_invoice_line_items', 'mankai_total_amount' ), true )
		&& defined( 'MANKAI_PORTAL_INVOICE_CPT' ) && MANKAI_PORTAL_INVOICE_CPT === get_post_type( $post_id ) ) {
		mankai_workspace_invalidate_counts( 'invoice' );
		return;
	}
	// Payment ledger meta (status/amount/entity link/refund totals) drives every
	// money-derived count; refunds especially arrive as meta-only updates.
	if ( defined( 'MANKAI_PORTAL_PAYMENT_CPT' ) && MANKAI_PORTAL_PAYMENT_CPT === get_post_type( $post_id ) ) {
		// Print order fulfillment meta lives on the payment post too.
		$porder_keys = array( 'mankai_print_order_status', 'mankai_print_order_tracking_url', 'mankai_print_order_shipping_address', 'mankai_print_order_items' );
		foreach ( array( 'MANKAI_PRINT_ORDER_RUSH_META', 'MANKAI_PRINT_ORDER_PROBLEM_META', 'MANKAI_PRINT_ORDER_ARCHIVED_META', 'MANKAI_PRINT_ORDER_NOTES_META' ) as $const ) {
			if ( defined( $const ) ) {
				$porder_keys[] = constant( $const );
			}
		}
		if ( in_array( $meta_key, $porder_keys, true ) ) {
			mankai_workspace_invalidate_counts( 'print_order' );
			return;
		}
		$pay_keys = array( 'mankai_payment_status', 'mankai_amount', 'mankai_project_id', 'mankai_applies_to_project_balance' );
		if ( defined( 'MANKAI_PORTAL_STRIPE_REFUND_TOTAL_META' ) ) {
			$pay_keys[] = MANKAI_PORTAL_STRIPE_REFUND_TOTAL_META;
		}
		if ( defined( 'MANKAI_PORTAL_PAYPAL_REFUND_TOTAL_META' ) ) {
			$pay_keys[] = MANKAI_PORTAL_PAYPAL_REFUND_TOTAL_META;
		}
		if ( in_array( $meta_key, $pay_keys, true ) ) {
			mankai_workspace_invalidate_counts( 'invoice' );
			// Refund/amount changes on a print-order payment move its lane totals too.
			if ( 'print_order' === get_post_meta( $post_id, 'mankai_payment_category', true ) ) {
				mankai_workspace_invalidate_counts( 'print_order' );
			}
		}
		return;
	}
	if ( ! in_array( $meta_key, array( 'mankai_session_status', 'mankai_session_date', 'mankai_contract_signed', 'mankai_questionnaire_completed', 'mankai_retainer_paid' ), true ) ) {
		return;
	}
	$type = get_post_type( $post_id );
	if ( defined( 'MANKAI_PORTAL_SESSION_CPT' ) && MANKAI_PORTAL_SESSION_CPT === $type ) {
		mankai_workspace_invalidate_counts( 'session' );
		mankai_workspace_invalidate_counts( 'client' );
		if ( in_array( $meta_key, array( 'mankai_session_status', 'mankai_session_date' ), true ) ) {
			mankai_workspace_invalidate_counts( 'invoice' );
		}
	}
}

// ─────────────────────────────────────────────────────────────────────────────
// Page render
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Render the full workspace page body (inside the MkPortal shell / wp-admin wrap).
 *
 * @param array $provider Provider config.
 */
function mankai_workspace_render_page( array $provider ) {
	$state = mankai_workspace_get_state( $provider, $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$state = mankai_workspace_apply_default_selection( $provider, $state );

	// Assets: CSS is registered in the shared desktop maps; JS is page-scoped.
	if ( defined( 'MANKAI_PORTAL_DIR' ) && defined( 'MANKAI_PORTAL_URL' ) ) {
		wp_enqueue_media(); // The profile-photo picker opens the media modal.
		$js_rel  = 'assets/js/cp-workspace.js';
		$js_path = trailingslashit( MANKAI_PORTAL_DIR ) . $js_rel;
		if ( file_exists( $js_path ) ) {
			wp_enqueue_script(
				'mankai-workspace',
				trailingslashit( MANKAI_PORTAL_URL ) . $js_rel,
				array(),
				( defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1' ) . '.' . filemtime( $js_path ),
				true
			);
		}
		$css_rel  = 'assets/css/surfaces/workspace.css';
		$css_path = trailingslashit( MANKAI_PORTAL_DIR ) . $css_rel;
		// Audit B3-12: wp_style_is( 'enqueued' ) is false for a handle inside a dist BUNDLE, so this
		// guard never fired in bundled mode and the sheet was downloaded twice, the second copy also
		// landing after the bundle and winning the cascade. Test bundle membership instead.
		$ws_in_chunk = function_exists( 'mankai_portal_staff_css_route_chunk_handles' )
			&& in_array( 'mankai-surfaces-workspace', mankai_portal_staff_css_route_chunk_handles(), true );
		if ( file_exists( $css_path ) && ! $ws_in_chunk && ! wp_style_is( 'mankai-surfaces-workspace', 'enqueued' ) ) {
			wp_enqueue_style(
				'mankai-surfaces-workspace',
				trailingslashit( MANKAI_PORTAL_URL ) . $css_rel,
				array(),
				( defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1' ) . '.' . filemtime( $css_path )
			);
		}
	}

	// Shared inline i18n (once per page; fragments re-print their own copies on
	// AJAX responses, which is harmless). The session view's styles ship with the
	// route's staff CSS bundle, like the clients profile's.
	if ( 'session' === $provider['entity'] && function_exists( 'mankai_portal_sessions_admin_print_inline_i18n_script' ) ) {
		mankai_portal_sessions_admin_print_inline_i18n_script();
	}

	$counts     = mankai_workspace_get_counts( $provider );
	$rows       = mankai_workspace_render_rows( $provider, $state, 0 );
	$state_args = mankai_workspace_state_query_args( $provider, $state );

	mankai_workspace_register_unified_chrome( $provider, $state );

	$boot = array(
		'entity'      => $provider['entity'],
		'route'       => $provider['route'],
		'idParam'     => $provider['id_param'],
		'editParam'   => $provider['edit_param'],
		'altIdParam'  => ! empty( $provider['alt_id_param'] ) ? $provider['alt_id_param'] : '',
		'defaultView' => $provider['default_view'],
		'formId'      => $provider['form_id'],
		'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
		'nonce'       => wp_create_nonce( 'mankai_workspace' ),
		'panelNonce'  => wp_create_nonce( 'mankai_portal_entity_panel' ),
		'wfNonce'     => wp_create_nonce( 'mankai_portal_apply_workflow' ),
		'baseUrl'     => mankai_workspace_url( $provider ),
		'panelTitles' => $provider['panel_titles'],
		'i18n'        => array(
			'selectPrompt'       => $provider['labels']['empty_text'],
			'loading'            => __( 'Loading…', 'mankai-crm' ),
			/* translators: %s: title of the record being loaded. */
			'loadingName'        => __( 'Loading %s…', 'mankai-crm' ),
			'loaded'             => __( 'Loaded', 'mankai-crm' ),
			'loadFailed'         => __( 'Couldn’t load this record.', 'mankai-crm' ),
			'tryAgain'           => __( 'Try again', 'mankai-crm' ),
			'gone'               => $provider['labels']['gone'],
			'saved'              => $provider['labels']['saved'],
			'saveFailed'         => __( 'Save failed. Check the highlighted fields and try again.', 'mankai-crm' ),
			'networkError'       => __( 'Network error. Please try again.', 'mankai-crm' ),
			// Audit B2-02: a failed panel offers the trigger's own href as a way
			// forward instead of leaving the user in a modal with one sentence.
			'openFullPage'       => __( 'Open the full page', 'mankai-crm' ),
			'stay'               => __( 'Keep editing', 'mankai-crm' ),
			'error'              => __( 'Error', 'mankai-crm' ),
			'copied'             => __( 'Copied', 'mankai-crm' ),
			'wfPick'             => __( 'Please select a workflow.', 'mankai-crm' ),
			'wfRunning'          => __( 'Running…', 'mankai-crm' ),
			'wfApplied'          => __( 'Workflow applied.', 'mankai-crm' ),
			'wfFailed'           => __( 'Workflow failed.', 'mankai-crm' ),
			'wfApply'            => __( 'Run custom workflow', 'mankai-crm' ),
			'wfDone'             => __( 'Done', 'mankai-crm' ),
			'deliverTitle'       => __( 'Deliver gallery', 'mankai-crm' ),
			'deliverMsg'         => __( 'Deliver this gallery? The client will receive an email notification and print orders will unlock.', 'mankai-crm' ),
			'deliverBtn'         => __( 'Deliver gallery', 'mankai-crm' ),
			'delivering'         => __( 'Delivering…', 'mankai-crm' ),
			'delivered'          => __( 'Gallery delivered', 'mankai-crm' ),
			'deliverFail'        => __( 'Delivery failed.', 'mankai-crm' ),
			'cancel'             => __( 'Cancel', 'mankai-crm' ),
			'pwResetTitle'       => __( 'Password reset', 'mankai-crm' ),
			'pwResetMsg'         => __( 'Send a password reset email to this person?', 'mankai-crm' ),
			'pwResetSend'        => __( 'Send email', 'mankai-crm' ),
			'pwResetSent'        => __( 'Password reset email sent.', 'mankai-crm' ),
			'pwResetFail'        => __( 'Could not send reset email.', 'mankai-crm' ),
			'avatarPick'         => __( 'Select profile photo', 'mankai-crm' ),
			'avatarUse'          => __( 'Use photo', 'mankai-crm' ),
			'avatarSaved'        => __( 'Profile photo updated.', 'mankai-crm' ),
			'avatarFail'         => __( 'Could not save profile photo.', 'mankai-crm' ),
			'invRemindTitle'     => __( 'Send payment reminder', 'mankai-crm' ),
			'invRemindMsg'       => __( 'Email the client a reminder about this overdue balance?', 'mankai-crm' ),
			'invRemind'          => __( 'Send reminder', 'mankai-crm' ),
			'invReminded'        => __( 'Payment reminder sent.', 'mankai-crm' ),
			'invCancelTitle'     => __( 'Cancel invoice', 'mankai-crm' ),
			'invCancelMsg'       => __( 'Stop collecting on this invoice? The record and its payment history are kept.', 'mankai-crm' ),
			'invCancel'          => __( 'Cancel invoice', 'mankai-crm' ),
			'invCancelled'       => __( 'Invoice cancelled.', 'mankai-crm' ),
			'invReopenTitle'     => __( 'Reopen invoice', 'mankai-crm' ),
			'invReopenMsg'       => __( 'Make this invoice collectable again? Its status is recalculated from payments.', 'mankai-crm' ),
			'invReopen'          => __( 'Reopen', 'mankai-crm' ),
			'invReopened'        => __( 'Invoice reopened.', 'mankai-crm' ),
			'invDeleteTitle'     => __( 'Delete invoice', 'mankai-crm' ),
			'invDeleteMsg'       => __( 'Permanently delete this invoice? This cannot be undone.', 'mankai-crm' ),
			'invDelete'          => __( 'Delete', 'mankai-crm' ),
			'invDeleted'         => __( 'Invoice deleted.', 'mankai-crm' ),
		) + mankai_workspace_porders_script_strings(),
	);
	// cp-workspace.js reads this; it prints just before the script in the footer.
	wp_add_inline_script( 'mankai-workspace', 'window.cpWorkspaceBoot = ' . wp_json_encode( $boot ) . ';', 'before' );

	echo '<div class="wrap admin-page-layout cp-ws-wrap" id="cp-ws-wrap">';

	$ws_class = 'cp-ws';
	if ( mankai_workspace_is_sessions_three_pane( $provider ) ) {
		$ws_class .= ' cp-ws--sessions-shell';
	}
	if ( mankai_workspace_is_clients_rail( $provider ) ) {
		$ws_class .= ' cp-ws--clients-rail';
	}
	if ( mankai_workspace_is_list_rail( $provider ) ) {
		$ws_class .= ' cp-ws--list-rail';
	}
	echo '<div class="' . esc_attr( $ws_class ) . '"
		id="cp-ws"
		data-entity="' . esc_attr( $provider['entity'] ) . '"
		data-selected-id="' . esc_attr( (string) $state['id'] ) . '"
		data-mode="' . esc_attr( $state['mode'] ) . '"
		data-view="' . esc_attr( $state['view'] ) . '"
		data-status="' . esc_attr( $state['status'] ) . '"
		data-attention="' . esc_attr( $state['attention'] ) . '"
		data-search="' . esc_attr( $state['search'] ) . '">';

	if ( ! mankai_workspace_is_sessions_three_pane( $provider ) && ! mankai_workspace_is_clients_rail( $provider ) && ! mankai_workspace_is_list_rail( $provider ) ) {
		mankai_workspace_render_navigator( $provider, $state, $counts );
	}
	mankai_workspace_render_list_pane( $provider, $state, $counts, $rows );
	mankai_workspace_render_main_pane( $provider, $state );

	echo '</div>'; // .cp-ws

	mankai_workspace_render_panel_root( $provider );

	echo '</div>'; // .cp-ws-wrap

	// Permanent quick-create modules: the shell prints them outside `<main>` on a workspace view
	// (`shell_on_workspace` in quick-create-modules-registry.php).

	// Clients: page-bound add client/lead modal (the shell skips its global copy
	// on the users route), opened at once for ?cp_open_add_client=1 deep links.
	if ( 'client' === $provider['entity'] && function_exists( 'mankai_render_quick_create_client_modal' ) ) {
		mankai_render_quick_create_client_modal( ! empty( $_GET['cp_open_add_client'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a view flag; nothing is saved.
	}
}

// Removed (audit A6-48): cp_workspace_render_nav_accordion() - no references.

/**
 * Left navigator rail: quick views, attention views, statuses (wide screens).
 *
 * @param array $provider Provider config.
 * @param array $state    Workspace state.
 * @param array $counts   Counts payload.
 */
function mankai_workspace_render_navigator( array $provider, array $state, array $counts ) {
	$views = mankai_workspace_view_defs( $provider );

	echo '<nav class="cp-ws-nav" id="cp-ws-nav" aria-label="' . esc_attr( $provider['labels']['nav_aria'] ) . '">';
	echo '<div class="cp-ws-nav__scroll">';

	echo '<a href="' . esc_url( call_user_func( $provider['new_url'] ) ) . '" class="crm-btn crm-btn--primary cp-ws-new-btn cp-ws-nav__new">' . esc_html( $provider['labels']['new'] ) . '</a>';

	echo '<div class="cp-ws-nav__group" data-ws-nav-group="views">';
	foreach ( $views as $vk => $vl ) {
		$active = ( $state['view'] === $vk && '' === $state['status'] && '' === $state['attention'] );
		$count  = isset( $counts['views'][ $vk ] ) ? (int) $counts['views'][ $vk ] : 0;
		echo '<button type="button" class="cp-ws-nav__item' . ( $active ? ' is-active' : '' ) . '" data-ws-view="' . esc_attr( $vk ) . '" aria-pressed="' . ( $active ? 'true' : 'false' ) . '">';
		echo '<span class="cp-ws-nav__label">' . esc_html( $vl ) . '</span>';
		echo '<span class="cp-ws-nav__count" data-ws-count="view:' . esc_attr( $vk ) . '">' . esc_html( $count > 200 ? '200+' : (string) $count ) . '</span>';
		echo '</button>';
	}
	echo '</div>';

	echo '</div>'; // __scroll
	echo '</nav>';
}

/**
 * Quick-view keys → labels for an entity.
 *
 * @param array $provider Provider config.
 * @return array<string,string>
 */
/**
 * Register unified shell chrome for workspace: search + filters left, title center, New right.
 * Entity Actions/Edit/Cancel/Save hoist into chrome hosts via cp-workspace.js.
 *
 * @param array $provider Provider config.
 * @param array $state    Workspace state.
 */
function mankai_workspace_register_unified_chrome( array $provider, array $state ) {
	if ( mankai_workspace_is_sessions_three_pane( $provider ) || mankai_workspace_is_clients_rail( $provider ) || mankai_workspace_is_list_rail( $provider ) ) {
		return;
	}
	if ( ! defined( 'MANKAI_ADMIN_PORTAL_ACTIVE' ) || ! MANKAI_ADMIN_PORTAL_ACTIVE || ! function_exists( 'mankai_admin_portal_set_context_command_bar' ) ) {
		return;
	}

	$route_title  = function_exists( 'mankai_admin_portal_get_route_title' )
		? mankai_admin_portal_get_route_title( $provider['route'] )
		: (string) ( $provider['labels']['list_aria'] ?? '' );
	$center_title = $route_title;
	if ( ! empty( $state['id'] ) && function_exists( 'mankai_workspace_record_title' ) ) {
		$rec = mankai_workspace_record_title( $provider, (int) $state['id'] );
		if ( '' !== (string) $rec ) {
			$center_title = ( 'edit' === ( $state['mode'] ?? '' ) && ! empty( $provider['labels']['editing'] ) )
				? sprintf( $provider['labels']['editing'], $rec )
				: $rec;
		}
	}

	ob_start();
	echo '<div class="cp-ap-context-command-bar__flow-spacer" id="cp-ap-context-command-bar-spacer" aria-hidden="true"></div>';
	echo '<div class="cp-ap-context-command-bar cp-ap-context-command-bar--shell-dark cp-ap-context-command-bar--unified cp-ap-context-command-bar--workspace" id="cp-ap-context-command-bar" data-cp-shell-context="workspace-' . esc_attr( $provider['entity'] ) . '" data-cp-unified-chrome="1">';
	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_motion_root_open' ) ) {
		mankai_admin_portal_echo_context_command_bar_motion_root_open();
	}
	echo '<div class="cp-ap-context-command-bar__inner">';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--left">';
	echo '<div class="cp-ws-chrome-search">';
	echo '<span class="cp-ws-chrome-search__glyph" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" focusable="false"><circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="2"/><path d="M20 20l-3.5-3.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></span>';
	echo '<input type="search" id="cp-ws-search" class="cp-ws-chrome-search__input" placeholder="' . esc_attr( $provider['labels']['search_placeholder'] ) . '" value="' . esc_attr( $state['search'] ) . '" aria-label="' . esc_attr( $provider['labels']['search_placeholder'] ) . '" autocomplete="off" />';
	echo '</div>';

	mankai_workspace_render_filterpop( $provider, $state );
	echo '</div>';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--center cp-ap-context-command-bar__edit-heading" role="status">';
	echo '<span class="cp-ap-context-command-bar__edit-heading-text" id="cp-ws-chrome-title" data-cp-chrome-ws-title data-cp-chrome-default-title="' . esc_attr( $route_title ) . '">' . esc_html( $center_title ) . '</span>';
	echo '</div>';

	echo '<div class="cp-ap-context-command-bar__col cp-ap-context-command-bar__col--right">';
	echo '<div class="cp-ws-chrome-primary" id="cp-ws-chrome-primary" data-cp-chrome-ws-primary>';
	echo '</div>';
	echo '</div>';

	echo '</div>';
	if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_motion_root_close' ) ) {
		mankai_admin_portal_echo_context_command_bar_motion_root_close();
	}
	echo '</div>';

	mankai_admin_portal_set_context_command_bar( ob_get_clean() );
}
/**
 * Returns the view labels from a workspace provider.
 *
 * @param array $provider Provider config.
 * @return array View slug to label.
 */
function mankai_workspace_view_defs( array $provider ) {
	return $provider['views'];
}

/**
 * Filter popover (View / Status / Needs attention). Used in the spanning
 * command bar for other entities. Sessions and Clients put views on rail pills.
 *
 * @param array $provider Provider config.
 * @param array $state    Workspace state.
 * @param array $opts     Optional flags. skip_view omits the View select.
 * @return void
 */
function mankai_workspace_render_filterpop( array $provider, array $state, array $opts = array() ) {
	$views     = mankai_workspace_view_defs( $provider );
	$skip_view = ! empty( $opts['skip_view'] );

	echo '<details class="cp-ws-filterpop" id="cp-ws-filterpop">';
	echo '<summary class="cp-ws-filterpop__btn crm-btn crm-btn--secondary crm-btn--sm crm-btn--icon" aria-label="' . esc_attr__( 'Filters', 'mankai-crm' ) . '" title="' . esc_attr__( 'Filters', 'mankai-crm' ) . '">';
	echo '<svg class="cp-ws-filterpop__icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><path d="M4 5h16l-6.5 7.5V19l-3 1.5v-8L4 5z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>';
	echo '<span class="cp-ws-filterpop__badge" id="cp-ws-filter-badge" hidden></span>';
	echo '</summary>';
	echo '<div class="cp-ws-filterpop__panel" role="dialog" aria-label="' . esc_attr__( 'Filters', 'mankai-crm' ) . '">';
	echo '<p class="cp-ws-filterpop__title">' . esc_html__( 'Filters', 'mankai-crm' ) . '</p>';
	if ( ! $skip_view ) {
		echo '<label class="cp-ws-filterpop__field"><span>' . esc_html__( 'View', 'mankai-crm' ) . '</span>';
		echo '<select id="cp-ws-view-select">';
		foreach ( $views as $vk => $vl ) {
			echo '<option value="' . esc_attr( $vk ) . '"' . selected( $state['view'], $vk, false ) . '>' . esc_html( $vl ) . '</option>';
		}
		echo '</select></label>';
	}
	if ( ! empty( $provider['statuses'] ) ) {
		echo '<label class="cp-ws-filterpop__field"><span>' . esc_html__( 'Status', 'mankai-crm' ) . '</span>';
		echo '<select id="cp-ws-status-select">';
		echo '<option value="">' . esc_html__( 'Any status', 'mankai-crm' ) . '</option>';
		foreach ( $provider['statuses'] as $sk => $sl ) {
			if ( '' === (string) $sk ) {
				continue;
			}
			echo '<option value="' . esc_attr( $sk ) . '"' . selected( $state['status'], $sk, false ) . '>' . esc_html( $sl ) . '</option>';
		}
		echo '</select></label>';
	}
	if ( ! empty( $provider['attention'] ) ) {
		echo '<label class="cp-ws-filterpop__field"><span>' . esc_html__( 'Needs attention', 'mankai-crm' ) . '</span>';
		echo '<select id="cp-ws-attention-select">';
		echo '<option value="">' . esc_html__( 'Anything', 'mankai-crm' ) . '</option>';
		foreach ( $provider['attention'] as $ak => $al ) {
			echo '<option value="' . esc_attr( $ak ) . '"' . selected( $state['attention'], $ak, false ) . '>' . esc_html( $al ) . '</option>';
		}
		echo '</select></label>';
	}
	$has_filter = ! empty( mankai_workspace_state_query_args( $provider, $state ) );
	echo '<button type="button" class="crm-btn crm-btn--ghost crm-btn--sm" id="cp-ws-filters-clear"' . ( $has_filter ? '' : ' hidden' ) . '>' . esc_html__( 'Clear filters', 'mankai-crm' ) . '</button>';
	echo '</div></details>';
}

/**
 * Sessions list rail: Messages-style title + "+ Session" (a client session or a session type) + view pills + search.
 *
 * @param array $provider Provider config.
 * @param array $state    Workspace state.
 * @param array $counts   Counts payload.
 * @return void
 */
function mankai_workspace_render_sessions_list_chrome( array $provider, array $state, array $counts = array() ) {
	$views   = mankai_workspace_view_defs( $provider );
	$new_url = ( ! empty( $provider['new_url'] ) && is_callable( $provider['new_url'] ) )
		? (string) call_user_func( $provider['new_url'] )
		: '';
	$title   = function_exists( 'mankai_admin_portal_get_route_title' )
		? (string) mankai_admin_portal_get_route_title( $provider['route'] )
		: __( 'Sessions', 'mankai-crm' );
	if ( '' === $title ) {
		$title = __( 'Sessions', 'mankai-crm' );
	}

	echo '<div class="cp-ws-rail">';
	echo '<div class="cp-ws-rail__masthead">';
	echo '<h2 class="cp-ws-rail__title">' . esc_html( $title ) . '</h2>';
	echo '<a href="' . esc_url( $new_url ) . '" class="cp-ws-rail__compose" data-cp-choice-dialog-open="cp-sessions-new-choice" aria-haspopup="dialog">';
	echo '<svg viewBox="0 0 20 20" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M10 4v12M4 10h12"/></svg><span>' . esc_html__( 'Session', 'mankai-crm' ) . '</span></a>';
	echo '</div>';

	echo '<div class="cp-ws-rail__buckets-wrap is-at-start">';
	echo '<ul class="cp-ws-rail__buckets">';
	foreach ( $views as $vk => $vl ) {
		$active = ( $state['view'] === $vk && '' === $state['status'] && '' === $state['attention'] );
		$count  = isset( $counts['views'][ $vk ] ) ? (int) $counts['views'][ $vk ] : 0;
		echo '<li>';
		echo '<button type="button" class="cp-ws-rail__bucket' . ( $active ? ' is-active' : '' ) . '" data-ws-view="' . esc_attr( $vk ) . '" aria-pressed="' . ( $active ? 'true' : 'false' ) . '">';
		echo '<span class="cp-ws-rail__bucket-label">' . esc_html( $vl ) . '</span>';
		echo '<span class="cp-ws-rail__bucket-count" data-ws-count="view:' . esc_attr( $vk ) . '">' . esc_html( $count > 200 ? '200+' : (string) $count ) . '</span>';
		echo '</button></li>';
	}
	echo '</ul></div>';

	echo '<div class="cp-ws-rail__search"><svg class="cp-ws-rail__search-icon" viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><circle cx="9" cy="9" r="5.5"/><path d="m13.4 13.4 3.2 3.2"/></svg>';
	echo '<label class="screen-reader-text" for="cp-ws-search">' . esc_html( $provider['labels']['search_placeholder'] ) . '</label>';
	echo '<input type="text" role="searchbox" inputmode="search" id="cp-ws-search" value="' . esc_attr( $state['search'] ) . '" placeholder="' . esc_attr( $provider['labels']['search_placeholder'] ) . '" autocomplete="off" />';
	echo '</div>';
	mankai_portal_sessions_new_choice_dialog( $new_url ); // The "+ Session" choice: a client session or a session type (sessions/new-session-choice.php).
	echo '</div>';
}

/**
 * Clients list rail: Messages-style title + New client + view pills + search.
 *
 * @param array $provider Provider config.
 * @param array $state    Workspace state.
 * @param array $counts   Counts payload.
 * @return void
 */
function mankai_workspace_render_clients_list_chrome( array $provider, array $state, array $counts ) {
	$views   = mankai_workspace_view_defs( $provider );
	$new_url = ( ! empty( $provider['new_url'] ) && is_callable( $provider['new_url'] ) )
		? (string) call_user_func( $provider['new_url'] )
		: '';
	$title   = function_exists( 'mankai_admin_portal_get_route_title' )
		? (string) mankai_admin_portal_get_route_title( $provider['route'] )
		: __( 'Clients', 'mankai-crm' );
	if ( '' === $title ) {
		$title = __( 'Clients', 'mankai-crm' );
	}

	echo '<div class="cp-ws-rail">';
	echo '<div class="cp-ws-rail__masthead">';
	echo '<h2 class="cp-ws-rail__title">' . esc_html( $title ) . '</h2>';
	echo '<a href="' . esc_url( $new_url ) . '" class="cp-ws-rail__compose cp-ws-new-btn">';
	echo '<svg viewBox="0 0 20 20" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M10 4v12M4 10h12"/></svg>';
	echo '<span>' . esc_html__( 'New client', 'mankai-crm' ) . '</span>';
	echo '</a>';
	echo '</div>';

	echo '<div class="cp-ws-rail__buckets-wrap is-at-start">';
	echo '<ul class="cp-ws-rail__buckets">';
	foreach ( $views as $vk => $vl ) {
		$active = ( $state['view'] === $vk && '' === $state['status'] && '' === $state['attention'] );
		$count  = isset( $counts['views'][ $vk ] ) ? (int) $counts['views'][ $vk ] : 0;
		echo '<li>';
		echo '<button type="button" class="cp-ws-rail__bucket' . ( $active ? ' is-active' : '' ) . '" data-ws-view="' . esc_attr( $vk ) . '" aria-pressed="' . ( $active ? 'true' : 'false' ) . '">';
		echo '<span class="cp-ws-rail__bucket-label">' . esc_html( $vl ) . '</span>';
		echo '<span class="cp-ws-rail__bucket-count" data-ws-count="view:' . esc_attr( $vk ) . '">' . esc_html( $count > 200 ? '200+' : (string) $count ) . '</span>';
		echo '</button></li>';
	}
	echo '</ul></div>';

	echo '<div class="cp-ws-rail__search">';
	echo '<svg class="cp-ws-rail__search-icon" viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><circle cx="9" cy="9" r="5.5"/><path d="m13.4 13.4 3.2 3.2"/></svg>';
	echo '<label class="screen-reader-text" for="cp-ws-search">' . esc_html( $provider['labels']['search_placeholder'] ) . '</label>';
	echo '<input type="text" role="searchbox" inputmode="search" id="cp-ws-search" value="' . esc_attr( $state['search'] ) . '" placeholder="' . esc_attr( $provider['labels']['search_placeholder'] ) . '" autocomplete="off" />';
	echo '</div></div>';
}

/**
 * Returns the list-rail compose button label for a provider.
 *
 * Uses labels.compose when set, otherwise the new label without a leading plus.
 *
 * @param array $provider Provider config.
 * @return string Compose button label.
 */
function mankai_workspace_list_rail_compose_label( array $provider ) {
	if ( ! empty( $provider['labels']['compose'] ) ) {
		return (string) $provider['labels']['compose'];
	}
	$new = (string) ( $provider['labels']['new'] ?? '' );
	return ltrim( $new, "+ \t" );
}

/**
 * Quotes / invoices / print orders list rail: title + compose + view pills + search.
 *
 * @param array $provider Provider config.
 * @param array $state    Workspace state.
 * @param array $counts   Counts payload.
 * @return void
 */
function mankai_workspace_render_list_rail_chrome( array $provider, array $state, array $counts = array() ) {
	$views    = mankai_workspace_view_defs( $provider );
	$new_url  = ( ! empty( $provider['new_url'] ) && is_callable( $provider['new_url'] ) )
		? (string) call_user_func( $provider['new_url'] )
		: '';
	$fallback = array(
		'quote'       => __( 'Quotes', 'mankai-crm' ),
		'invoice'     => __( 'Invoices', 'mankai-crm' ),
		'print_order' => __( 'Print Orders', 'mankai-crm' ),
	);
	$entity   = (string) ( $provider['entity'] ?? '' );
	$title    = function_exists( 'mankai_admin_portal_get_route_title' )
		? (string) mankai_admin_portal_get_route_title( $provider['route'] )
		: (string) ( $fallback[ $entity ] ?? '' );
	if ( '' === $title ) {
		$title = (string) ( $fallback[ $entity ] ?? $provider['labels']['list_aria'] );
	}
	$compose = mankai_workspace_list_rail_compose_label( $provider );

	echo '<div class="cp-ws-rail">';
	echo '<div class="cp-ws-rail__masthead">';
	echo '<h2 class="cp-ws-rail__title">' . esc_html( $title ) . '</h2>';
	echo '<a href="' . esc_url( $new_url ) . '" class="cp-ws-rail__compose cp-ws-new-btn">';
	echo '<svg viewBox="0 0 20 20" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M10 4v12M4 10h12"/></svg>';
	echo '<span>' . esc_html( $compose ) . '</span>';
	echo '</a>';
	echo '</div>';

	echo '<div class="cp-ws-rail__buckets-wrap is-at-start">';
	echo '<ul class="cp-ws-rail__buckets">';
	foreach ( $views as $vk => $vl ) {
		$active = ( $state['view'] === $vk && '' === $state['status'] && '' === $state['attention'] );
		$count  = isset( $counts['views'][ $vk ] ) ? (int) $counts['views'][ $vk ] : 0;
		echo '<li>';
		echo '<button type="button" class="cp-ws-rail__bucket' . ( $active ? ' is-active' : '' ) . '" data-ws-view="' . esc_attr( $vk ) . '" aria-pressed="' . ( $active ? 'true' : 'false' ) . '">';
		echo '<span class="cp-ws-rail__bucket-label">' . esc_html( $vl ) . '</span>';
		echo '<span class="cp-ws-rail__bucket-count" data-ws-count="view:' . esc_attr( $vk ) . '">' . esc_html( $count > 200 ? '200+' : (string) $count ) . '</span>';
		echo '</button></li>';
	}
	echo '</ul></div>';

	echo '<div class="cp-ws-rail__search">';
	echo '<svg class="cp-ws-rail__search-icon" viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><circle cx="9" cy="9" r="5.5"/><path d="m13.4 13.4 3.2 3.2"/></svg>';
	echo '<label class="screen-reader-text" for="cp-ws-search">' . esc_html( $provider['labels']['search_placeholder'] ) . '</label>';
	echo '<input type="text" role="searchbox" inputmode="search" id="cp-ws-search" value="' . esc_attr( $state['search'] ) . '" placeholder="' . esc_attr( $provider['labels']['search_placeholder'] ) . '" autocomplete="off" />';
	echo '</div></div>';
}

/**
 * Whether entity actions render as a toolbar menupop (not the slide-in action sheet).
 *
 * @param array $provider Provider config.
 * @return bool
 */
function mankai_workspace_uses_menupop_actions( array $provider ) {
	$entity = (string) ( $provider['entity'] ?? '' );
	return in_array( $entity, array( 'quote', 'invoice', 'print_order' ), true );
}

/**
 * Print entity Actions menupop in the detail toolbar.
 *
 * @param array $provider Provider config.
 * @param int   $id       Record ID.
 * @return void
 */
function mankai_workspace_render_entity_actions_menupop( array $provider, $id ) {
	if ( empty( $provider['action_sheet_render'] ) || ! is_callable( $provider['action_sheet_render'] ) ) {
		return;
	}
	$args_cb = $provider['action_sheet_args'] ?? '';
	if ( ! is_callable( $args_cb ) ) {
		return;
	}
	$args = call_user_func( $args_cb, $id );
	if ( ! is_array( $args ) ) {
		return;
	}
	call_user_func( $provider['action_sheet_render'], $args );
}

/**
 * Session Actions menu (edit modules live inside it).
 *
 * Reuses action-sheet args, panels, URLs, nonces, and permissions. No new endpoints.
 *
 * @param array $provider Provider config.
 * @param int   $id       Session ID.
 * @return bool True when the menu was printed.
 */
function mankai_workspace_render_sessions_split_menus( array $provider, $id ) {
	$id = absint( $id );
	if ( ! $id ) {
		return false;
	}
	$args_cb = $provider['action_sheet_args'] ?? '';
	if ( ! is_callable( $args_cb ) ) {
		return false;
	}
	$a = call_user_func( $args_cb, $id );
	if ( ! is_array( $a ) ) {
		return false;
	}
	require_once dirname( __DIR__ ) . '/sessions/actions-menu-rows.php';

	echo '<div class="cp-ws-split-menus" data-cp-ws-split-menus="1">';

	echo '<details class="cp-ws-menupop">';
	mankai_workspace_render_sessions_menupop_summary( __( 'Actions', 'mankai-crm' ) );
	echo '<div class="cp-ws-menupop__panel" role="menu">';
	// The rows come from their data (src/features/sessions/actions-menu-rows.php); a screen that draws them itself fills the
	// placeholders. The rows a module adds are its own markup, in between.
	echo mankai_portal_session_view_part( 'session-menu-before', array( 'rows' => mankai_portal_session_menu_rows_before( $id, $a ) ), 'mankai_portal_session_render_menu_rows' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	// Rows a module adds for this session, given its ID (Pro mileage: Log a trip).
	do_action( 'mankai_portal_session_actions_menu', $id );
	echo mankai_portal_session_view_part( 'session-menu-after', array( 'rows' => mankai_portal_session_menu_rows_after( $a ) ), 'mankai_portal_session_render_menu_rows' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</div></details>';

	echo '</div>';
	return true;
}

/**
 * Middle 56px work chrome (title + Actions).
 *
 * @param array $provider Provider config.
 * @param array $state    Workspace state.
 */
function mankai_workspace_render_sessions_work_chrome( array $provider, array $state ) {
	$route_title  = function_exists( 'mankai_admin_portal_get_route_title' )
		? mankai_admin_portal_get_route_title( $provider['route'] )
		: (string) ( $provider['labels']['list_aria'] ?? '' );
	$center_title = $route_title;
	if ( ! empty( $state['id'] ) && function_exists( 'mankai_workspace_record_title' ) ) {
		$rec = mankai_workspace_record_title( $provider, (int) $state['id'] );
		if ( '' !== (string) $rec ) {
			$center_title = ( 'edit' === ( $state['mode'] ?? '' ) && ! empty( $provider['labels']['editing'] ) )
				? sprintf( $provider['labels']['editing'], $rec )
				: $rec;
		}
	}

	echo '<div class="cp-job-chrome cp-ws-work-chrome" id="cp-ws-work-chrome">';
	echo '<div class="cp-ws-work-chrome__lead">';
	echo '<h2 class="cp-ws-work-chrome__title" id="cp-ws-chrome-title" data-cp-chrome-ws-title data-cp-chrome-default-title="' . esc_attr( $route_title ) . '">' . esc_html( $center_title ) . '</h2>';
	$sv_chrome_status       = '';
	$sv_chrome_status_label = '';
	if ( ! empty( $state['id'] ) && 'edit' !== ( $state['mode'] ?? '' ) && function_exists( 'mankai_workspace_sessions_header_meta' ) ) {
		$sv_chrome_meta         = mankai_workspace_sessions_header_meta( (int) $state['id'] );
		$sv_chrome_status       = sanitize_key( (string) ( $sv_chrome_meta['status'] ?? '' ) );
		$sv_chrome_status_label = trim( (string) ( $sv_chrome_meta['status_label'] ?? '' ) );
	}
	$sv_chrome_variant = ( '' !== $sv_chrome_status && function_exists( 'mankai_session_status_to_v2_variant' ) )
		? mankai_session_status_to_v2_variant( $sv_chrome_status )
		: $sv_chrome_status;
	echo '<span id="cp-sv-chrome-status" class="cp-admin-status' . ( '' !== $sv_chrome_variant ? ' cp-admin-status--' . esc_attr( $sv_chrome_variant ) : '' ) . '" role="status"' . ( '' === $sv_chrome_status_label ? ' hidden' : '' ) . '>';
	echo esc_html( $sv_chrome_status_label );
	echo '</span>';
	echo '</div>';
	echo '<div class="cp-job-chrome__acts cp-ws-work-chrome__acts" id="cp-ws-chrome-primary" data-cp-chrome-ws-primary';
	if ( ! empty( $state['id'] ) ) {
		$ctx = mankai_workspace_panel_ctx( $provider, (int) $state['id'] );
		echo ' data-cp-ws-entity-ctx data-cp-entity-panel-nonce="' . esc_attr( $ctx['nonce'] ) . '" data-cp-entity-type="' . esc_attr( $ctx['entity'] ) . '" data-cp-entity-id="' . esc_attr( (string) $ctx['id'] ) . '"';
	}
	echo '>';
	if ( ! empty( $state['id'] ) && 'edit' !== ( $state['mode'] ?? '' ) ) {
		mankai_workspace_render_sessions_split_menus( $provider, (int) $state['id'] );
	}
	echo '</div>';
	echo '</div>';
}

/**
 * Client identity for a Session (the Session view's client card). Name falls
 * back to "Client".
 *
 * @param int $sid Session ID.
 * @return array{name:string,email:string,initials:string,phone:string,phone_tel:string}
 */
function mankai_workspace_sessions_chat_identity( $sid ) {
	$sid = absint( $sid );
	$out = array(
		'name'      => '',
		'email'     => '',
		'initials'  => '',
		'phone'     => '',
		'phone_tel' => '',
	);
	if ( $sid && function_exists( 'get_post_meta' ) ) {
		$client_id = (int) get_post_meta( $sid, 'mankai_client_user_id', true );
		$client    = ( $client_id && function_exists( 'get_user_by' ) ) ? get_user_by( 'id', $client_id ) : null;
		if ( $client ) {
			$out['name'] = trim( (string) ( $client->display_name ?? '' ) );
			$email       = trim( (string) apply_filters( 'mankai_workspace_sessions_chat_identity_email', $client->user_email ?? '', $client_id ) );
			if ( $email && ( ! function_exists( 'is_email' ) || is_email( $email ) ) ) {
				$out['email'] = $email;
			}
			$phone_raw = '';
			if ( function_exists( 'get_user_meta' ) ) {
				$phone_raw = mankai_portal_user_phone( $client_id );
				if ( '' === $phone_raw ) {
					$phone_raw = trim( (string) get_user_meta( $client_id, '_mankai_portal_phone', true ) );
				}
			}
			if ( '' !== $phone_raw ) {
				$out['phone'] = function_exists( 'mankai_portal_admin_format_phone_for_display' )
					? (string) mankai_portal_admin_format_phone_for_display( $phone_raw )
					: $phone_raw;
				$digits       = preg_replace( '/\D+/', '', $phone_raw );
				if ( is_string( $digits ) && '' !== $digits ) {
					$out['phone_tel'] = ( 10 === strlen( $digits ) ) ? ( '+1' . $digits ) : ( '+' . $digits );
				}
			}
		}
	}
	if ( '' === $out['name'] ) {
		$out['name'] = __( 'Client', 'mankai-crm' );
	}
	$parts = preg_split( '/\s+/', $out['name'] );
	$ini   = '';
	if ( is_array( $parts ) ) {
		foreach ( $parts as $part ) {
			$part = trim( (string) $part );
			if ( '' === $part ) {
				continue;
			}
			$ini .= strtoupper( substr( $part, 0, 1 ) );
			if ( strlen( $ini ) >= 2 ) {
				break;
			}
		}
	}
	$out['initials'] = $ini;
	return $out;
}

/**
 * Client-first conversation for a Session (the "Message client" button).
 * Reuses the flat-view conversation lookup (contact thread, never a per-Session inbox);
 * like the chat it replaced, it starts the client's thread if there is none.
 *
 * @param int $sid Session ID.
 * @return int
 */
function mankai_workspace_sessions_conversation_id( $sid ) {
	$sid = absint( $sid );
	if ( $sid < 1 || mankai_portal_user_is_unconfirmed_placeholder( get_post_meta( $sid, 'mankai_client_user_id', true ) ) ) {
		return 0;
	}
	if ( function_exists( 'mankai_portal_admin_project_view_flat_conversation_id' ) ) {
		$found = absint( mankai_portal_admin_project_view_flat_conversation_id( $sid ) );
		if ( $found > 0 ) {
			return $found;
		}
	}
	$who   = mankai_workspace_sessions_chat_identity( $sid );
	$email = isset( $who['email'] ) ? (string) $who['email'] : '';
	if ( '' !== $email && function_exists( 'mankai_portal_admin_project_view_flat_conversation_id_for_email' ) ) {
		return absint( mankai_portal_admin_project_view_flat_conversation_id_for_email( $email ) );
	}
	return 0;
}

/**
 * Middle pane: toolbar (new / search / compact filters) + scrollable rows.
 *
 * @param array $provider Provider config.
 * @param array $state    Workspace state.
 * @param array $counts   Counts payload.
 * @param array $rows     Rows payload from mankai_workspace_render_rows().
 */
function mankai_workspace_render_list_pane( array $provider, array $state, array $counts, array $rows ) {
	echo '<section class="cp-ws-list" id="cp-ws-list" aria-label="' . esc_attr( $provider['labels']['list_aria'] ) . '">';
	if ( mankai_workspace_is_sessions_three_pane( $provider ) ) {
		mankai_workspace_render_sessions_list_chrome( $provider, $state, $counts );
	} elseif ( mankai_workspace_is_clients_rail( $provider ) ) {
		mankai_workspace_render_clients_list_chrome( $provider, $state, $counts );
	} elseif ( mankai_workspace_is_list_rail( $provider ) ) {
		mankai_workspace_render_list_rail_chrome( $provider, $state, $counts );
	}

	echo '<div class="cp-ws-list__scroll" id="cp-ws-list-scroll" tabindex="-1">';
	$next_offset   = isset( $rows['next_offset'] ) ? (int) $rows['next_offset'] : (int) $rows['count'];
	$list_has_more = ! empty( $rows['has_more'] );
	echo '<div class="cp-ws-rows" id="cp-ws-rows" role="list" data-last-group="' . esc_attr( $rows['last_group'] ) . '" data-offset="' . esc_attr( (string) $next_offset ) . '">';
	echo $rows['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped row renderers.
	echo '</div>';
	echo '<div class="cp-ws-list__foot" id="cp-ws-list-foot"' . ( $list_has_more ? '' : ' hidden' ) . '>';
	echo '<button type="button" class="cp-ws-load-more" id="cp-ws-load-more"' . ( $list_has_more ? '' : ' hidden' ) . '>';
	echo '<span class="cp-ws-load-more__label">' . esc_html__( 'Load more', 'mankai-crm' ) . '</span>';
	echo '<span class="cp-ws-load-more__icon" aria-hidden="true"></span>';
	echo '</button>';
	echo '</div>';
	echo '</div>';

	echo '</section>';
}
/**
 * Renders the workspace main pane for the selected record, or the empty state.
 *
 * @param array $provider Provider config.
 * @param array $state    Workspace state.
 * @return void
 */
function mankai_workspace_render_main_pane( array $provider, array $state ) {
	echo '<section class="cp-ws-main" id="cp-ws-main" aria-label="' . esc_attr( $provider['labels']['main_aria'] ) . '">';
	if ( mankai_workspace_is_sessions_three_pane( $provider ) ) {
		mankai_workspace_render_sessions_work_chrome( $provider, $state );
	}
	echo '<div class="cp-ws-main__scroll" id="cp-ws-main-scroll">';
	echo '<div class="cp-ws-main__body" id="cp-ws-main-body" aria-live="off">';

	if ( $state['id'] && 'edit' === $state['mode'] ) {
		mankai_workspace_render_edit_fragment( $provider, $state['id'] );
	} elseif ( $state['id'] ) {
		mankai_workspace_render_detail_fragment( $provider, $state['id'] );
	} else {
		mankai_workspace_render_empty_state( $provider, $state );
	}

	echo '</div>';
	echo '</div>';
	echo '<div class="cp-ws-live screen-reader-text" id="cp-ws-live" aria-live="polite"></div>';
	echo '</section>';
}

/**
 * Detail fragment: pane toolbar + the existing focused view body (embed context).
 * Also used verbatim as the AJAX detail payload.
 *
 * @param array $provider Provider config.
 * @param int   $id       Record ID.
 */
function mankai_workspace_render_detail_fragment( array $provider, $id ) {
	mankai_workspace_render_detail_toolbar( $provider, $id, 'view' );
	if ( ! mankai_workspace_uses_menupop_actions( $provider ) ) {
		mankai_workspace_render_action_sheet( $provider, $id );
	}
	echo '<div class="cp-ws-embed cp-ws-embed--view">';
	mankai_workspace_set_embed( true );
	call_user_func( $provider['render_detail'], $id );
	mankai_workspace_set_embed( false );
	echo '</div>';
}

/**
 * Edit fragment: pane toolbar (Cancel / Editing / Save) + the existing edit form (embed context).
 *
 * @param array $provider Provider config.
 * @param int   $id       Record ID.
 */
function mankai_workspace_render_edit_fragment( array $provider, $id ) {
	mankai_workspace_render_detail_toolbar( $provider, $id, 'edit' );
	echo '<div class="cp-ws-embed cp-ws-embed--edit">';
	mankai_workspace_set_embed( true );
	call_user_func( $provider['render_edit'], $id );
	mankai_workspace_set_embed( false );
	echo '</div>';
}

/**
 * Whether the view-mode toolbar prints the Edit link.
 *
 * On unless the provider turns it off with `view_toolbar_edit`.
 *
 * @param array $provider Provider config.
 * @return bool
 */
function mankai_workspace_view_toolbar_shows_edit( array $provider ) {
	if ( array_key_exists( 'view_toolbar_edit', $provider ) ) {
		return ! empty( $provider['view_toolbar_edit'] );
	}
	return true;
}

/**
 * Entity-panel context for workspace chrome / toolbar.
 *
 * @param array $provider Provider config.
 * @param int   $id       Record ID (negative = alternate namespace).
 * @return array{nonce:string,entity:string,id:int}
 */
function mankai_workspace_panel_ctx( array $provider, $id ) {
	$panel_nonce  = wp_create_nonce( 'mankai_portal_entity_panel' );
	$panel_entity = ! empty( $provider['panel_entity'] ) ? $provider['panel_entity'] : $provider['entity'];
	$ctx_id       = (int) $id;
	if ( $ctx_id < 0 ) {
		$panel_entity = ! empty( $provider['panel_entity_alt'] ) ? $provider['panel_entity_alt'] : $panel_entity;
		$ctx_id       = -$ctx_id;
	}
	return array(
		'nonce'  => $panel_nonce,
		'entity' => (string) $panel_entity,
		'id'     => $ctx_id,
	);
}

/**
 * View-mode toolbar controls: Actions, optional Edit.
 *
 * @param array $provider Provider config.
 * @param int   $id       Record ID.
 * @return void
 */
function mankai_workspace_render_view_toolbar_controls( array $provider, $id ) {
	if ( function_exists( 'mankai_workspace_is_sessions_three_pane' ) && mankai_workspace_is_sessions_three_pane( $provider ) ) {
		if ( mankai_workspace_render_sessions_split_menus( $provider, $id ) ) {
			return;
		}
	}

	$meta     = call_user_func( $provider['header_meta'], $id );
	$can_edit = ! array_key_exists( 'can_edit', $meta ) || ! empty( $meta['can_edit'] );

	if ( ! empty( $provider['action_sheet_render'] ) && is_callable( $provider['action_sheet_render'] ) ) {
		if ( mankai_workspace_uses_menupop_actions( $provider ) ) {
			mankai_workspace_render_entity_actions_menupop( $provider, $id );
		} else {
			echo '<button type="button" class="crm-btn crm-btn--accent crm-btn--sm cp-ap-action-sheet__open cp-ws-action-sheet__open" aria-expanded="false" aria-controls="cp-ap-action-sheet-panel" aria-haspopup="dialog" aria-label="' . esc_attr__( 'Actions', 'mankai-crm' ) . '">';
			echo '<span class="cp-ws-action-sheet__icon" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" focusable="false"><circle cx="5" cy="12" r="2" fill="currentColor"/><circle cx="12" cy="12" r="2" fill="currentColor"/><circle cx="19" cy="12" r="2" fill="currentColor"/></svg></span>';
			echo '<span class="cp-ws-action-sheet__label">' . esc_html__( 'Actions', 'mankai-crm' ) . '</span>';
			echo '</button>';
		}
	}

	if ( ! empty( $provider['view_actions'] ) && is_callable( $provider['view_actions'] ) ) {
		call_user_func( $provider['view_actions'], $id );
	}

	$edit_label = ! empty( $provider['labels']['edit_this'] ) ? $provider['labels']['edit_this'] : __( 'Edit', 'mankai-crm' );
	if ( $can_edit && mankai_workspace_view_toolbar_shows_edit( $provider ) ) {
		echo '<a href="' . esc_url( mankai_workspace_url( $provider, array( $provider['edit_param'] => $id ) ) ) . '" class="crm-btn crm-btn--primary crm-btn--sm cp-ws-edit-btn" data-ws-edit="' . esc_attr( (string) $id ) . '">' . esc_html( $edit_label ) . '</a>';
	}
}

/**
 * Sticky pane toolbar. View mode: Actions / Edit.
 * Edit mode: Cancel / heading / Save.
 *
 * @param array  $provider Provider config.
 * @param int    $id       Record ID.
 * @param string $mode     view|edit.
 */
function mankai_workspace_render_detail_toolbar( array $provider, $id, $mode ) {
	$ctx = mankai_workspace_panel_ctx( $provider, $id );

	echo '<div class="cp-ws-ptoolbar" data-cp-ws-entity-ctx data-cp-entity-panel-nonce="' . esc_attr( $ctx['nonce'] ) . '" data-cp-entity-type="' . esc_attr( $ctx['entity'] ) . '" data-cp-entity-id="' . esc_attr( (string) $ctx['id'] ) . '" data-ws-toolbar-mode="' . esc_attr( $mode ) . '">';

	if ( 'edit' === $mode ) {
		$meta = call_user_func( $provider['header_meta'], $id );
		echo '<div class="cp-ws-ptoolbar__start">';
		echo '<button type="button" class="crm-link-action cp-nav-back cp-ws-cancel-btn" data-ws-cancel aria-label="' . esc_attr__( 'Cancel and go back', 'mankai-crm' ) . '">';
		if ( function_exists( 'mankai_admin_portal_echo_context_command_bar_back_chevron' ) ) {
			mankai_admin_portal_echo_context_command_bar_back_chevron();
		}
		echo '<span class="cp-ws-cancel-btn__label">' . esc_html__( 'Cancel', 'mankai-crm' ) . '</span>';
		echo '</button>';
		echo '</div>';
		echo '<div class="cp-ws-ptoolbar__center cp-ws-ptoolbar__edit-heading" role="status">';
		echo '<span class="cp-ws-ptoolbar__title cp-ws-ptoolbar__edit-heading-text">' . esc_html( sprintf( $provider['labels']['editing'], $meta['title'] ) ) . '</span>';
		echo '</div>';
		echo '<div class="cp-ws-ptoolbar__end">';
		echo '<span class="cp-ws-ptoolbar__savestate" data-ws-save-state role="status" aria-live="polite"></span>';
		if ( ! empty( $provider['edit_actions'] ) && is_callable( $provider['edit_actions'] ) ) {
			// Provider-supplied commit buttons (e.g. quotes: Save draft / Send
			// delegating to the embedded editor's own save flow).
			call_user_func( $provider['edit_actions'], $id );
		} else {
			echo '<button type="submit" form="' . esc_attr( $provider['form_id'] ) . '" class="crm-btn crm-btn--success cp-ap-context-command-bar__save-cta cp-ws-save-btn">';
			echo '<span class="cp-ap-context-command-bar__label">' . esc_html__( 'Save changes', 'mankai-crm' ) . '</span>';
			echo '</button>';
		}
		echo '</div>';
	} else {
		// Stacked mode (≤1024px) back-to-list control; hidden on wide layouts via CSS.
		echo '<button type="button" class="cp-ws-back-btn" data-ws-back aria-label="' . esc_attr( ! empty( $provider['labels']['back_to_list'] ) ? $provider['labels']['back_to_list'] : __( 'Back to list', 'mankai-crm' ) ) . '">';
		echo '<span aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" focusable="false"><path d="M15 18l-6-6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>';
		echo '<span class="cp-ws-back-btn__label">' . esc_html__( 'Back', 'mankai-crm' ) . '</span>';
		echo '</button>';

		if ( 'print_order' === (string) ( $provider['entity'] ?? '' ) && ! empty( $provider['header_meta'] ) && is_callable( $provider['header_meta'] ) ) {
			$po_meta = call_user_func( $provider['header_meta'], $id );
			echo '<div class="cp-ws-ptoolbar__lead">';
			echo '<span class="cp-ws-ptoolbar__title">' . esc_html( (string) ( $po_meta['title'] ?? '' ) ) . '</span>';
			if ( ! empty( $po_meta['subtitle'] ) ) {
				echo '<span class="cp-ws-ptoolbar__meta">' . esc_html( (string) $po_meta['subtitle'] ) . '</span>';
			}
			echo '</div>';
		}

		echo '<span class="cp-ws-ptoolbar__spacer"></span>';

		mankai_workspace_render_view_toolbar_controls( $provider, $id );
	}

	echo '</div>';
}

/**
 * Entity action sheet (right-side slide-in; same markup as the session view shell).
 *
 * @param array $provider Provider config.
 * @param int   $id       Record ID.
 */
function mankai_workspace_render_action_sheet( array $provider, $id ) {
	if ( empty( $provider['action_sheet_render'] ) || ! is_callable( $provider['action_sheet_render'] ) ) {
		return;
	}
	$args_cb = $provider['action_sheet_args'] ?? '';
	if ( ! is_callable( $args_cb ) ) {
		return;
	}
	$args = call_user_func( $args_cb, $id );
	if ( ! is_array( $args ) ) {
		return;
	}

	// Panel triggers in the sheet must resolve entity context (nonce/type/id) for
	// cp-workspace.js openPanel - the sheet is a sibling of the embed, not inside .cp-sv-wrap.
	$panel_nonce  = wp_create_nonce( 'mankai_portal_entity_panel' );
	$panel_entity = ! empty( $provider['panel_entity'] ) ? $provider['panel_entity'] : $provider['entity'];
	$ctx_id       = (int) $id;
	if ( $ctx_id < 0 ) {
		$panel_entity = ! empty( $provider['panel_entity_alt'] ) ? $provider['panel_entity_alt'] : $panel_entity;
		$ctx_id       = -$ctx_id;
	}
	echo '<div class="cp-ws-action-sheet-ctx" data-cp-ws-entity-ctx data-cp-entity-panel-nonce="' . esc_attr( $panel_nonce ) . '" data-cp-entity-type="' . esc_attr( $panel_entity ) . '" data-cp-entity-id="' . esc_attr( (string) $ctx_id ) . '">';
	call_user_func( $provider['action_sheet_render'], $args );
	echo '</div>';
}

/**
 * Empty main pane - only shown when there are zero records (first-run welcome).
 *
 * @param array $provider Provider config.
 * @param array $state    Workspace state.
 */
function mankai_workspace_render_empty_state( array $provider, array $state ) {
	unset( $state );
	$labels = $provider['labels'];
	$title  = $labels['empty_first_title'] ?? $labels['empty_title'];
	$text   = $labels['empty_first_text'] ?? $labels['empty_text'];
	$cta    = $labels['empty_first_cta'] ?? $labels['new'];

	echo '<div class="cp-ws-empty cp-ws-empty--first" data-ws-empty>';
	echo '<div class="cp-ws-empty__inner">';
	$empty_illust = ! empty( $provider['empty_illustration'] ) ? sanitize_key( str_replace( '_', '-', (string) $provider['empty_illustration'] ) ) : '';
	if ( $empty_illust && function_exists( 'mankai_illust_markup' ) && mankai_illust_url( $empty_illust ) ) {
		echo mankai_illust_markup( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_illust_markup().
			$empty_illust,
			array(
				'placement' => 'empty',
				'class'     => 'cp-ws-empty__illust',
			)
		);
	} else {
		$empty_icon = ! empty( $provider['empty_icon'] ) ? $provider['empty_icon'] : 'dashicons-calendar-alt';
		echo '<span class="cp-ws-empty__icon dashicons ' . esc_attr( $empty_icon ) . '" aria-hidden="true"></span>';
	}
	echo '<h2 class="cp-ws-empty__title">' . esc_html( $title ) . '</h2>';
	echo '<p class="cp-ws-empty__text">' . esc_html( $text ) . '</p>';
	echo '<a href="' . esc_url( call_user_func( $provider['new_url'] ) ) . '" class="crm-btn crm-btn--primary cp-ws-new-btn cp-ws-empty__new">' . esc_html( $cta ) . '</a>';
	echo '</div>';
	echo '</div>';
}

// ─────────────────────────────────────────────────────────────────────────────
// Shared entity-panel root (one copy per page; the embedded view bodies skip theirs)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Slide-in panel + workflow panel markup, rendered once per workspace page.
 * Behavior lives in assets/js/cp-workspace.js (delegated, idempotent).
 *
 * @param array $provider Provider config.
 */
function mankai_workspace_render_panel_root( array $provider ) {
	echo '<div class="cp-sv-entity-panel-root cp-ws-panel-root cp-ws-panel-root--' . esc_attr( sanitize_html_class( $provider['entity'] ) ) . '">';
	echo '<div class="cp-sv-side-panel-backdrop" id="cp-sv-side-panel-backdrop" aria-hidden="true"></div>';
	// The panel asks before it closes (X, backdrop, Esc), another panel replaces it, or the page is left with edits in it.
	echo '<aside class="cp-sv-side-panel" id="cp-sv-side-panel" aria-hidden="true"' . mankai_portal_unsaved_guard_panel_attrs( '.cp-sv-side-panel__close', '#cp-sv-side-panel-backdrop' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mankai_portal_unsaved_guard_attrs().
	echo '<div class="cp-sv-side-panel__header">';
	echo '<h2 class="cp-sv-side-panel__title" id="cp-sv-side-panel-title"></h2>';
	echo '<button type="button" class="cp-sv-side-panel__close" aria-label="' . esc_attr__( 'Close', 'mankai-crm' ) . '">&times;</button>';
	echo '</div>';
	echo '<div class="cp-sv-side-panel__body" id="cp-sv-side-panel-body"></div>';
	echo '</aside>';

	$wf_list = function_exists( 'mankai_portal_wf_get_custom' ) ? mankai_portal_wf_get_custom() : array();
	if ( ! empty( $wf_list ) ) {
		$wf_lede = __( 'Run one of your custom workflows on this session.', 'mankai-crm' );
		echo '<div class="cp-sv-side-panel-backdrop" id="cp-sv-wf-backdrop" aria-hidden="true"></div>';
		echo '<aside class="cp-sv-side-panel" id="cp-sv-wf-panel" aria-labelledby="cp-sv-wf-panel-heading" aria-hidden="true">';
		echo '<div class="cp-sv-side-panel__header">';
		echo '<h2 class="cp-sv-side-panel__title" id="cp-sv-wf-panel-heading">' . esc_html__( 'Run custom workflow', 'mankai-crm' ) . '</h2>';
		echo '<button type="button" class="cp-sv-side-panel__close" id="cp-sv-wf-modal-close" aria-label="' . esc_attr__( 'Close', 'mankai-crm' ) . '">&times;</button>';
		echo '</div>';
		echo '<div class="cp-sv-side-panel__body" id="cp-sv-wf-panel-body">';
		if ( function_exists( 'mankai_portal_render_workflow_run_panel_inner' ) ) {
			mankai_portal_render_workflow_run_panel_inner(
				$wf_list,
				array(
					'lede' => $wf_lede,
				)
			);
		}
		echo '</div>';
		echo '</aside>';
	}

	echo '</div>';
}
