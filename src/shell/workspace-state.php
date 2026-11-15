<?php
/**
 * MkPortal workspace navigation state (Rev 2.1 Prompt 3).
 *
 * The switcher UI flag and continuity query args.
 * Does NOT change sidebar markup — nav-builder remains the rendered SoT.
 *
 * {@see mankai_admin_portal_get_nav_mode_context()} returns the one surviving
 * historical registry key. Do not invent a portal_mode value.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the workspace switcher UI may render. Default on (ships live).
 *
 * @return bool
 */
function mankai_admin_portal_is_workspace_switcher_ui_enabled() {
	$enabled = defined( 'MANKAI_PORTAL_WORKSPACE_SWITCHER_UI' ) && MANKAI_PORTAL_WORKSPACE_SWITCHER_UI;
	/**
	 * Filter workspace switcher UI enablement (QA / staged rollout).
	 *
	 * @param bool $enabled Whether UI is enabled.
	 */
	return (bool) apply_filters( 'mankai_admin_portal_workspace_switcher_ui_enabled', $enabled );
}

/**
 * Whether the shell renders workspace nav as a horizontal top bar (flyout submenus).
 *
 * @return bool
 */
function mankai_admin_portal_shell_uses_top_nav() {
	return mankai_admin_portal_is_workspace_switcher_ui_enabled();
}

/**
 * Active nav mode context for landings / Work lists.
 *
 * One mode survives (PRM-14), so the registry only ever matches against the
 * historical `photographer` key.
 *
 * @return string Always 'photographer'.
 */
function mankai_admin_portal_get_nav_mode_context() {
	return 'photographer';
}

/**
 * Continuity query-arg keys (Prompt 14). Explicit referrer context for optional back chips.
 *
 * @return array<int, string>
 */
function mankai_admin_portal_continuity_query_keys() {
	return array( 'cp_from_client', 'cp_from_session', 'cp_from_gallery', 'cp_from_invoice', 'cp_from_route' );
}

/**
 * Merge a continuity referrer into portal URL args (no-op when switcher UI is off).
 *
 * @param array<string, mixed> $args  Existing query args.
 * @param string               $type  client|session|gallery|invoice|route.
 * @param int|string           $value Entity id or route slug.
 * @return array<string, mixed>
 */
function mankai_admin_portal_merge_continuity_args( $args, $type, $value ) {
	$args = is_array( $args ) ? $args : array();
	if ( ! function_exists( 'mankai_admin_portal_is_workspace_switcher_ui_enabled' )
		|| ! mankai_admin_portal_is_workspace_switcher_ui_enabled() ) {
		return $args;
	}
	$type = sanitize_key( (string) $type );
	if ( 'route' === $type ) {
		$route = sanitize_key( (string) $value );
		if ( '' !== $route ) {
			$args['cp_from_route'] = $route;
		}
		return $args;
	}
	$id = absint( $value );
	if ( $id < 1 ) {
		return $args;
	}
	$map = array(
		'client'  => 'cp_from_client',
		'session' => 'cp_from_session',
		'gallery' => 'cp_from_gallery',
		'invoice' => 'cp_from_invoice',
	);
	if ( isset( $map[ $type ] ) ) {
		$args[ $map[ $type ] ] = $id;
	}
	return $args;
}

/**
 * Resolve optional continuity context from the current request.
 *
 * @return array{type:string,id:int,route:string,label:string,url:string,workspace:string}|null
 */
function mankai_admin_portal_get_continuity_context() {
	if ( ! function_exists( 'mankai_admin_portal_is_workspace_switcher_ui_enabled' )
		|| ! mankai_admin_portal_is_workspace_switcher_ui_enabled() ) {
		return null;
	}
	if ( ! function_exists( 'mankai_admin_portal_url' ) ) {
		return null;
	}

	$from_client = isset( $_GET['cp_from_client'] ) ? absint( wp_unslash( $_GET['cp_from_client'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( $from_client > 0 ) {
		return array(
			'type'      => 'client',
			'id'        => $from_client,
			'route'     => 'users',
			'label'     => __( '← Back to client', 'mankai-crm' ),
			'url'       => mankai_admin_portal_url( 'users', array( 'cp_user_id' => $from_client ) ),
			'workspace' => 'studio',
		);
	}

	$from_session = isset( $_GET['cp_from_session'] ) ? absint( wp_unslash( $_GET['cp_from_session'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( $from_session > 0 ) {
		return array(
			'type'      => 'session',
			'id'        => $from_session,
			'route'     => 'sessions',
			'label'     => __( '← Back to session', 'mankai-crm' ),
			'url'       => mankai_admin_portal_url( 'sessions', array( 'cp_session_id' => $from_session ) ),
			'workspace' => 'studio',
		);
	}

	$from_gallery = isset( $_GET['cp_from_gallery'] ) ? absint( wp_unslash( $_GET['cp_from_gallery'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( $from_gallery > 0 ) {
		return array(
			'type'      => 'gallery',
			'id'        => $from_gallery,
			'route'     => 'galleries',
			'label'     => __( '← Back to gallery', 'mankai-crm' ),
			'url'       => mankai_admin_portal_url( 'galleries', array( 'cp_edit_gallery' => $from_gallery ) ),
			'workspace' => 'studio',
		);
	}

	$from_invoice = isset( $_GET['cp_from_invoice'] ) ? absint( wp_unslash( $_GET['cp_from_invoice'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( $from_invoice > 0 ) {
		return array(
			'type'      => 'invoice',
			'id'        => $from_invoice,
			'route'     => 'invoices',
			'label'     => __( '← Back to invoice', 'mankai-crm' ),
			'url'       => mankai_admin_portal_url( 'invoices', array( 'cp_invoice_id' => $from_invoice ) ),
			'workspace' => 'money',
		);
	}

	$from_route = isset( $_GET['cp_from_route'] ) ? sanitize_key( (string) wp_unslash( $_GET['cp_from_route'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( '' !== $from_route ) {
		$labels = array(
			'galleries' => __( '← Return to Galleries', 'mankai-crm' ),
			'sessions'  => __( '← Return to Sessions', 'mankai-crm' ),
			'users'     => __( '← Return to Clients', 'mankai-crm' ),
		);
		$label  = isset( $labels[ $from_route ] )
			? $labels[ $from_route ]
			: sprintf(
				/* translators: %s: route slug */
				__( '← Return to %s', 'mankai-crm' ),
				$from_route
			);
		$workspace = function_exists( 'mankai_admin_portal_resolve_workspace_for_route' )
			? mankai_admin_portal_resolve_workspace_for_route( $from_route )
			: '';
		return array(
			'type'      => 'route',
			'id'        => 0,
			'route'     => $from_route,
			'label'     => $label,
			'url'       => mankai_admin_portal_url( $from_route ),
			'workspace' => $workspace,
		);
	}

	return null;
}

/**
 * Continuity is header-only. Query args still resolve via
 * {@see mankai_admin_portal_get_continuity_context()} so Close can return to the
 * parent record. This never prints an in-page back row.
 *
 * @return string
 */
function mankai_admin_portal_render_continuity_chip_html() {
	return '';
}
