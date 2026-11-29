<?php
/**
 * MkPortal Mobile Render Layer - Bootstrap
 *
 * Loaded by admin-portal-router.php when the mobile render layer is needed.
 * Provides: registry, partial helper, renderer dispatcher.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MANKAI_MOBILE_DIR', __DIR__ . '/' );
define( 'MANKAI_MOBILE_PARTIALS_DIR', MANKAI_MOBILE_DIR . 'partials/' );

require_once MANKAI_MOBILE_DIR . 'query-args.php';
require_once MANKAI_MOBILE_DIR . 'modules.php';
require_once MANKAI_MOBILE_DIR . 'allowed-html.php';
require_once MANKAI_MOBILE_DIR . 'icons.php';
require_once MANKAI_MOBILE_DIR . 'sheet-kit.php';
require_once MANKAI_MOBILE_DIR . 'dock.php';
require_once MANKAI_MOBILE_DIR . 'more-page.php';
require_once MANKAI_MOBILE_DIR . 'renderers.php';
require_once MANKAI_MOBILE_DIR . 'people-detail.php';
require_once MANKAI_MOBILE_DIR . 'calendar-blocks.php';
require_once MANKAI_MOBILE_DIR . 'calendar-month.php';
require_once MANKAI_MOBILE_DIR . 'expenses.php';
require_once MANKAI_MOBILE_DIR . 'expense-receipt-field.php';
require_once dirname( MANKAI_MOBILE_DIR ) . '/features/sessions/status-confirm.php';
require_once MANKAI_MOBILE_DIR . 'session-overlap.php';
require_once MANKAI_MOBILE_DIR . 'thread-messages.php';
require_once MANKAI_MOBILE_DIR . 'ajax.php';
require_once MANKAI_MOBILE_DIR . 'tasks-deck.php';
require_once MANKAI_MOBILE_DIR . 'chat-request.php';

/**
 * Include a mobile partial file with $data extracted into scope.
 *
 * @param string $name Partial path relative to partials/ dir, without .php.
 * @param array  $data Associative array - keys become local variables in the partial.
 */
function mankai_mobile_partial( $name, $data = array() ) {
	$name = ltrim( (string) $name, '/' );
	$file = MANKAI_MOBILE_PARTIALS_DIR . $name . '.php';
	if ( ! file_exists( $file ) ) {
		if ( 'shared/desktop-redirect' === $name ) {
			echo '<div class="cp-admin-card"><p>' . esc_html__( 'Mobile view unavailable.', 'mankai-crm' ) . '</p></div>';
			return;
		}
		mankai_mobile_partial( 'shared/desktop-redirect', $data );
		return;
	}
	// The partial reads each value as $mankai_<key> (a key that already starts with mankai_ keeps its name).
	foreach ( (array) $data as $mankai_key => $mankai_value ) {
		if ( is_string( $mankai_key ) && 1 === preg_match( '/^[A-Za-z_][A-Za-z0-9_]*$/', $mankai_key ) ) {
			${ 0 === strpos( $mankai_key, 'mankai_' ) ? $mankai_key : 'mankai_' . $mankai_key } = $mankai_value;
		}
	}
	unset( $mankai_key, $mankai_value );
	include $file;
}

/**
 * Soft cover used when a session or session type has no featured image.
 *
 * @return string
 */
function mankai_mobile_session_cover_placeholder_url() {
	if ( ! defined( 'MANKAI_PORTAL_FILE' ) ) {
		return '';
	}
	$url  = (string) plugins_url( 'assets/img/session-cover-placeholder.svg', MANKAI_PORTAL_FILE );
	$path = dirname( MANKAI_PORTAL_FILE ) . '/assets/img/session-cover-placeholder.svg';
	if ( file_exists( $path ) ) {
		$url = add_query_arg( 'ver', (string) filemtime( $path ), $url );
	}
	return $url;
}

/**
 * Render an action button per the Action Contract (R2).
 * Delegates to the shared/action-button.php partial.
 *
 * @param array $action Action structure per R2.
 */
function mankai_m_render_action_button( $action ) {
	if ( ! is_array( $action ) ) {
		return;
	}
	if ( empty( $action['icon'] ) ) {
		$action['icon'] = mankai_mobile_action_default_icon( (string) ( $action['id'] ?? '' ) );
	}
	if ( empty( $action['surface'] ) || ! is_array( $action['surface'] ) ) {
		$action['surface'] = array( 'overflow' => true );
	}
	if ( ! isset( $action['mobile_behavior'] ) || '' === (string) $action['mobile_behavior'] ) {
		$action['mobile_behavior'] = 'navigate';
	} else {
		$action['mobile_behavior'] = (string) $action['mobile_behavior'];
	}
	$action['primary'] = ! empty( $action['primary'] );
	mankai_mobile_partial( 'shared/action-button', array( 'action' => $action ) );
}

/**
 * The icon a page-level button gets when its action names none: by action id, so one list says what
 * each button looks like (New and Add: plus, Actions: more-horizontal).
 *
 * @param string $action_id Action id (the `id` key of an R2 action).
 * @return string A mankai_mobile_icon() name, or '' for an action with no default.
 */
function mankai_mobile_action_default_icon( $action_id ) {
	$icons = array(
		'new_session'     => 'plus',
		'add_session'     => 'plus',
		'add_expense'     => 'plus',
		'add-client'      => 'user-plus',
		'create_client'   => 'user-plus',
		'log_trip'        => 'car',
		'compose'         => 'edit',
		'compose_send'    => 'send',
		'today'           => 'calendar',
		'session-actions' => 'more-horizontal',
		'client-actions'  => 'more-horizontal',
		'cal-actions'     => 'more-horizontal',
	);
	return $icons[ $action_id ] ?? '';
}

/**
 * Render a bottom sheet (Pattern D): the one frame every phone sheet uses (partials/shared/sheet.php).
 *
 * @param string   $id               Sheet DOM id.
 * @param string   $title            Sheet heading text.
 * @param callable $content_callback Echoes sheet body content.
 * @param array    $data             Passed to callback.
 * @param array    $attrs            Optional extra attributes on the sheet, name => value (the data-*
 *                                   hooks a sheet's script reads).
 */
function mankai_mobile_sheet( $id, $title, $content_callback, $data = array(), $attrs = array() ) {
	mankai_mobile_partial(
		'shared/sheet',
		array(
			'sheet_id'    => $id,
			'sheet_title' => $title,
			'sheet_cb'    => $content_callback,
			'sheet_data'  => $data,
			'sheet_attrs' => $attrs,
		)
	);
}

/**
 * Render the standardized mobile route header (back / title / primary / profile).
 *
 * @param array $config Keys: title, show_back, back_url (the Close pill's destination),
 *                      primary_action (array|null), title_extra_html (optional), subtitle (optional),
 *                      golden_hour (optional array{morning?: string, evening?: string}),
 *                      show_tasks (optional, default true: the Today's Tasks button).
 */
function mankai_mobile_header( array $config ) {
	mankai_mobile_partial( 'shared/mobile-header', $config );
}

/**
 * First R2 action marked for the bar (single primary slot in the mobile header).
 *
 * @param array<int, array<string, mixed>> $actions Route actions to scan for a header bar slot.
 * @return array<string, mixed>|null
 */
function mankai_mobile_header_first_bar_action( array $actions ) {
	foreach ( $actions as $a ) {
		if ( ! empty( $a['surface']['bar'] ) ) {
			return $a;
		}
	}
	return null;
}

/**
 * Registry of mobile renderer entries, keyed by base route slug.
 *
 * Each entry: [ 'data_prep' => callable, 'render' => callable ]
 *
 * @return array
 */
function mankai_admin_portal_get_mobile_renderers() {
	static $renderers = null;
	if ( null === $renderers ) {
		$renderers = mankai_mobile_get_renderer_registry();
		$renderers = apply_filters( 'mankai_admin_portal_mobile_renderers', $renderers );
	}
	return $renderers;
}

/**
 * Get the mobile renderer entry for a route slug, or null.
 *
 * @param string $route_slug Route slug to look up.
 * @return array|null [ 'data_prep' => callable, 'render' => callable ]
 */
function mankai_admin_portal_get_mobile_renderer_for( $route_slug ) {
	$registry = mankai_admin_portal_get_mobile_renderers();
	$base     = explode( '/', trim( (string) $route_slug, '/' ) )[0] ?? '';
	return $registry[ $base ] ?? null;
}

/**
 * MOBILE-001: explicit per-route mobile support matrix.
 *
 * Every built-in route declares how it behaves on the mobile surface:
 *
 *  - 'mobile'               dedicated mobile renderer (registry above).
 *  - 'desktop-interstitial' not in the phone app: the shell shows the "best on
 *                           a bigger screen" page (partials/shared/desktop-redirect.php)
 *                           instead of the desktop UI, with an "Open the full page" link
 *                           to the same page on the desktop CRM.
 *  - 'responsive-desktop'   the desktop callback is served on the mobile
 *                           surface: only for routes that just redirect.
 *
 * The phone app is deliberately small (the owner, 2026-09-24): only the routes
 * with a mobile renderer are phone pages. Every other route, including ones
 * registered later or by companion software, defaults to
 * 'desktop-interstitial'; the filter can still classify a route.
 *
 * @return array<string, string> base route slug => support level.
 */
function mankai_mobile_get_route_support_matrix() {
	$matrix = array(
		// Redirect-only routes: they redirect on admin_init, before any page renders.
		'billing-status'    => 'responsive-desktop',
		'leads'             => 'responsive-desktop',
		'action-requests'   => 'responsive-desktop',
		// Desktop-required builders and bulk editors.
		'session-types'     => 'desktop-interstitial',
		'appointment-types' => 'desktop-interstitial',
		'print-products'    => 'desktop-interstitial',
		'forms'             => 'desktop-interstitial',
		'workflows'         => 'desktop-interstitial',
		'doc-templates'     => 'desktop-interstitial',
		'email-customizer'  => 'desktop-interstitial',
		'studio-storage'    => 'desktop-interstitial',
		// Dense financial / configuration tables without a mobile renderer.
		'galleries'         => 'desktop-interstitial',
		'print-orders'      => 'desktop-interstitial',
		'payment-records'   => 'desktop-interstitial',
		'quotes'            => 'desktop-interstitial',
		'invoices'          => 'desktop-interstitial',
		'coupons'           => 'desktop-interstitial',
		'gift-cards'        => 'desktop-interstitial',
		'assets'            => 'desktop-interstitial',
		'filebase'          => 'desktop-interstitial',
		'quick-emails'      => 'desktop-interstitial',
		'comm-settings'     => 'desktop-interstitial',
		'settings'          => 'desktop-interstitial',
		'system-health'     => 'desktop-interstitial',
	);

	foreach ( array_keys( mankai_admin_portal_get_mobile_renderers() ) as $slug ) {
		$matrix[ $slug ] = 'mobile';
	}

	/**
	 * Filters the mobile route support matrix.
	 *
	 * @param array<string, string> $matrix base route slug => 'mobile' | 'desktop-interstitial' | 'responsive-desktop'.
	 */
	return apply_filters( 'mankai_mobile_route_support_matrix', $matrix );
}

/**
 * Support level for one route on the mobile surface.
 *
 * @param string $route_slug Route slug (may contain slashes).
 * @return string 'mobile' | 'desktop-interstitial' | 'responsive-desktop'
 */
function mankai_mobile_route_support( $route_slug ) {
	$base   = explode( '/', trim( (string) $route_slug, '/' ) )[0] ?? '';
	$matrix = mankai_mobile_get_route_support_matrix();
	return isset( $matrix[ $base ] ) ? (string) $matrix[ $base ] : 'desktop-interstitial';
}

/**
 * The address of the page being shown, on the desktop CRM: the same route and query, with ?cp_surface=desktop.
 * The "Open the full page" link of a page the phone app does not have. Empty for a page that does not exist.
 *
 * @return string
 */
function mankai_mobile_desktop_page_url() {
	if ( ! empty( $GLOBALS['mankai_admin_portal_is_404'] ) || ! function_exists( 'mankai_admin_portal_url' ) ) {
		return '';
	}
	$route = isset( $GLOBALS['mankai_admin_portal_current_route'] ) ? (string) $GLOBALS['mankai_admin_portal_current_route'] : '';
	$args  = array();
	foreach ( mankai_request_query_raw() as $key => $value ) { // The cleaned copy of the query; this only rebuilds the page's own address for a link.
		$key = sanitize_key( (string) $key );
		if ( '' === $key || 'page' === $key || 'route' === $key || 'cp_surface' === $key || ! is_scalar( $value ) ) {
			continue;
		}
		$args[ $key ] = sanitize_text_field( wp_unslash( (string) $value ) );
	}
	$args['cp_surface'] = 'desktop';
	return mankai_admin_portal_url( trim( $route, '/' ), $args );
}

/**
 * Centralized dispatch helper - detect which sub-view a route is requesting.
 * (Refinement §2: single source of truth for dispatch conditions)
 *
 * Used by BOTH data_prep and render functions for the same route.
 * Prevents dispatch logic duplication across mobile renderers.
 *
 * @param array $get_args Query arguments, typically $_GET.
 * @return array{view: string, entity_id: int, sub_view: string}
 */
function mankai_mobile_resolve_sessions_view( $get_args ) {
	// Mirrors mankai_portal_admin_sessions_page() dispatch order for session routes.
	$result = array(
		'view'      => 'list',
		'entity_id' => 0,
		'sub_view'  => '',
	);

	if ( ! is_array( $get_args ) ) {
		$get_args = array();
	}

	$cpt = defined( 'MANKAI_PORTAL_SESSION_CPT' ) ? MANKAI_PORTAL_SESSION_CPT : 'mankai_crm_session';

	if ( ! empty( $get_args['cp_add_session'] ) ) {
		$result['view'] = 'add';
		return $result;
	}

	$vid  = isset( $get_args['cp_session_id'] ) ? absint( $get_args['cp_session_id'] ) : 0;
	$arch = isset( $get_args['cp_session_archive'] ) ? sanitize_key( (string) wp_unslash( $get_args['cp_session_archive'] ?? '' ) ) : '';

	if ( $vid > 0 && $arch && get_post_type( $vid ) === $cpt ) {
		// Action requests archive retired — open session detail instead.
		if ( 'action_items' === $arch ) {
			$result['view']      = 'detail';
			$result['entity_id'] = $vid;
			return $result;
		}
		$result['view']      = 'archive';
		$result['entity_id'] = $vid;
		$result['sub_view']  = $arch;
		return $result;
	}

	if ( $vid > 0 && get_post_type( $vid ) === $cpt ) {
		$result['view']      = 'detail';
		$result['entity_id'] = $vid;
		return $result;
	}

	$eid = isset( $get_args['cp_edit_session'] ) ? absint( $get_args['cp_edit_session'] ) : 0;
	if ( $eid > 0 && get_post_type( $eid ) === $cpt ) {
		$result['view']      = 'edit';
		$result['entity_id'] = $eid;
		return $result;
	}

	$doc_id = isset( $get_args['cp_doc_manage'] ) ? absint( $get_args['cp_doc_manage'] ) : 0;
	if ( $doc_id > 0 && get_post_type( $doc_id ) === $cpt ) {
		$result['view']      = 'docs';
		$result['entity_id'] = $doc_id;
		return $result;
	}

	$dv_id = isset( $get_args['cp_doc_view'] ) ? absint( $get_args['cp_doc_view'] ) : 0;
	$dvi   = isset( $get_args['cp_doc_instance'] ) ? sanitize_key( (string) ( $get_args['cp_doc_instance'] ?? '' ) ) : '';
	if ( $dv_id > 0 && '' !== $dvi && get_post_type( $dv_id ) === $cpt ) {
		$result['view']      = 'doc_view';
		$result['entity_id'] = $dv_id;
		$result['sub_view']  = $dvi;
		return $result;
	}

	$pay_id = isset( $get_args['cp_session_payment'] ) ? absint( $get_args['cp_session_payment'] ) : 0;
	if ( $pay_id > 0 && get_post_type( $pay_id ) === $cpt ) {
		$result['view']      = 'payment';
		$result['entity_id'] = $pay_id;
		return $result;
	}

	$upd = isset( $get_args['cp_session_post_update'] ) ? absint( $get_args['cp_session_post_update'] ) : 0;
	$mng = isset( $get_args['cp_manage_session'] ) ? absint( $get_args['cp_manage_session'] ) : 0;
	$uid = $upd ? $upd : $mng;
	if ( $uid > 0 && defined( 'MANKAI_PORTAL_SESSION_CPT' ) && get_post_type( $uid ) === $cpt ) {
		$result['view']      = 'post_update';
		$result['entity_id'] = $uid;
		return $result;
	}

	$ai = isset( $get_args['cp_action_items'] ) ? absint( $get_args['cp_action_items'] ) : 0;
	if ( $ai > 0 && get_post_type( $ai ) === $cpt ) {
		// Standalone Action requests page retired — open session detail.
		$result['view']      = 'detail';
		$result['entity_id'] = $ai;
		return $result;
	}

	$del = isset( $get_args['cp_delete_session'] ) ? absint( $get_args['cp_delete_session'] ) : 0;
	if ( $del > 0 ) {
		$result['view']      = 'delete';
		$result['entity_id'] = $del;
		return $result;
	}

	return $result;
}

/**
 * Mirrors {@see mankai_admin_portal_users_page()} dispatch for the clients hub (users route).
 *
 * @param array $get_args Typically $_GET.
 * @return array{view: string, entity_id: int, sub_view: string}
 */
function mankai_mobile_resolve_users_view( $get_args ) {
	$result = array(
		'view'      => 'list',
		'entity_id' => 0,
		'sub_view'  => '',
	);

	if ( ! is_array( $get_args ) ) {
		$get_args = array();
	}

	if ( function_exists( 'mankai_portal_admin_leads_page' ) ) {
		if ( ! empty( $get_args['cp_edit_appointment'] ) && absint( $get_args['cp_edit_appointment'] ) > 0 ) {
			$result['view'] = 'leads_delegate';
			return $result;
		}
		if ( ! empty( $get_args['cp_view_lead'] ) && absint( $get_args['cp_view_lead'] ) > 0 ) {
			$result['view']      = 'lead_detail';
			$result['entity_id'] = absint( $get_args['cp_view_lead'] );
			return $result;
		}
		if ( ! empty( $get_args['cp_convert_lead'] ) || ! empty( $get_args['cp_delete_lead'] ) ) {
			$result['view'] = 'leads_delegate';
			return $result;
		}
	}

	if ( ! empty( $get_args['cp_edit_user'] ) ) {
		$result['view'] = 'desktop_delegate';
		return $result;
	}

	if ( ! empty( $get_args['mankai_add_client'] ) || ! empty( $get_args['cp_open_add_client'] ) ) {
		$result['view']                  = 'list';
		$result['open_add_client_sheet'] = true;
		return $result;
	}

	$uid  = isset( $get_args['cp_user_id'] ) ? absint( $get_args['cp_user_id'] ) : 0;
	$arch = isset( $get_args['cp_user_archive'] ) ? sanitize_key( (string) wp_unslash( $get_args['cp_user_archive'] ?? '' ) ) : '';

	if ( $uid > 0 && $arch ) {
		$result['view']      = 'archive';
		$result['entity_id'] = $uid;
		$result['sub_view']  = $arch;
		return $result;
	}

	if ( $uid > 0 ) {
		$result['view']      = 'detail';
		$result['entity_id'] = $uid;
		return $result;
	}

	$legacy = isset( $get_args['cp_view_user'] ) ? absint( $get_args['cp_view_user'] ) : 0;
	if ( $legacy > 0 ) {
		$result['view']      = 'detail';
		$result['entity_id'] = $legacy;
		return $result;
	}

	return $result;
}



/**
 * Communications / Inbox: list, conversation, or compose.
 *
 * Accepts `conversation` / `cp_conversation_id` for the new person-centric model,
 * and still accepts `thread` / `cp_thread_id` for backward compat (resolves to conversation).
 *
 * @param array $get_args Typically $_GET.
 * @return array{view: string, entity_id: int, sub_view: string}
 */
function mankai_mobile_resolve_communications_view( $get_args ) {
	$result = array(
		'view'      => 'list',
		'entity_id' => 0,
		'sub_view'  => '',
	);

	if ( ! is_array( $get_args ) ) {
		$get_args = array();
	}

	$cid = 0;
	if ( ! empty( $get_args['conversation'] ) ) {
		$cid = absint( $get_args['conversation'] );
	} elseif ( ! empty( $get_args['cp_conversation_id'] ) ) {
		$cid = absint( $get_args['cp_conversation_id'] );
	}

	if ( ! $cid ) {
		$tid = 0;
		if ( ! empty( $get_args['thread'] ) ) {
			$tid = absint( $get_args['thread'] );
		} elseif ( ! empty( $get_args['cp_thread_id'] ) ) {
			$tid = absint( $get_args['cp_thread_id'] );
		}
		if ( $tid > 0 ) {
			$cid = absint( get_post_meta( $tid, 'mankai_conversation_id', true ) );
		}
	}

	if ( $cid > 0 ) {
		$result['view']      = 'conversation';
		$result['entity_id'] = $cid;
		return $result;
	}

	if ( isset( $get_args['cp_compose'] ) && '1' === (string) wp_unslash( $get_args['cp_compose'] ) ) {
		$result['view'] = 'compose';
		return $result;
	}

	return $result;
}

/**
 * Resolves the mobile sub-view for a route from the request arguments.
 *
 * @param string $route     Base route slug ('sessions', 'users' or 'communications').
 * @param array  $get_args  Typically $_GET.
 * @return array{view: string, entity_id: int, sub_view: string}
 */
function mankai_mobile_resolve_view( $route, $get_args = array() ) {
	if ( empty( $get_args ) ) {
		$get_args = mankai_mobile_view_query_args();
	}

	if ( 'sessions' === $route ) {
		return mankai_mobile_resolve_sessions_view( $get_args );
	}

	if ( 'users' === $route ) {
		return mankai_mobile_resolve_users_view( $get_args );
	}

	if ( 'communications' === $route ) {
		return mankai_mobile_resolve_communications_view( $get_args );
	}

	$result = array(
		'view'      => 'list',
		'entity_id' => 0,
		'sub_view'  => '',
	);

	return $result;
}
