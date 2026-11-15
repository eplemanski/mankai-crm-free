<?php
/**
 * MkPortal workspace switcher registry (Rev 2.1).
 *
 * Source of truth for route → workspace / treatment / settings grouping.
 * Contribution rules: docs/WORKSPACE-REGISTRY-CONTRIBUTION.md
 * Authority: docs/WORKSPACE-SWITCHER-IA.md (Revision 2.1),
 * docs/WORKSPACE-SWITCHER-IMPL-MAP.md, docs/DESIGN-SYSTEM-NAVIGATION.md.
 *
 * Dual-chrome: when MANKAI_PORTAL_WORKSPACE_SWITCHER_UI is false (opt-out),
 * nav-builder.php still renders the Phase 1 Finance/Automations/Library path.
 * Do not delete that path until the flag defaults ON after soak + PO approval.
 *
 * @package Mankai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/workspace-registry-settings.php';
require_once __DIR__ . '/workspace-registry-routes.php';

/**
 * Settings side-panel group order (Rev 2.1). Account is intentionally omitted.
 *
 * @return array<int, array{id:string,label:string}>
 */
function mankai_admin_portal_get_settings_panel_groups() {
	$groups = array(
		array(
			'id'    => 'general',
			'label' => __( 'General', 'mankai-crm' ),
		),
		array(
			'id'    => 'business',
			'label' => __( 'Business', 'mankai-crm' ),
		),
		array(
			'id'    => 'features',
			'label' => __( 'Features', 'mankai-crm' ),
		),
		array(
			'id'    => 'system',
			'label' => __( 'System', 'mankai-crm' ),
		),
	);

	/**
	 * Filter Settings side-panel groups.
	 *
	 * @param array<int, array{id:string,label:string}> $groups Groups.
	 */
	return apply_filters( 'mankai_admin_portal_settings_panel_groups', $groups );
}

/**
 * Full destination registry keyed by stable destination id.
 *
 * Destination ids:
 * - Route slugs for mkportal routes ('' for dashboard stored as empty string key — use 'dashboard' alias via route field).
 * - `cps_tab:{tab}` for Settings tabs.
 * - Non-routed tokens: `bookkeeping`, `help-center`, `licensing`.
 *
 * Entry shape:
 * - route (string|null): mkportal route slug when applicable
 * - cps_tab (string|null): settings tab when applicable
 * - workspace (string): studio|store|money|website|tools|global
 * - treatment (string): direct|nested|tab|filter|contextual|settings|global|hidden|redirect|alias|removed
 * - parent (string|null): group or parent page key
 * - modes (string[]): photographer|developer|hybrid|both|theme
 * - module (string): sessions|galleries|print when a settings row follows a dimmer
 * - settings_group (string|null): general|business|features|system
 * - settings_parent (string|null): destination id this row nests under in the
 *   Settings rail (e.g. cps_tab:comm). Nesting is applied by the combined-tree
 *   builder in shell/settings-panel.php, not by the flat group tree.
 * - settings_pageless (bool): rail row that only expands its children — it has
 *   no page of its own, so the rail renders it as a disclosure, not a link.
 * - optional (bool): theme/companion — may be absent from live route map
 * - highlight (string|null): route that should appear active in nav
 * - label (string): human label
 *
 * @return array<string, array<string, mixed>>
 */
function mankai_admin_portal_get_workspace_registry() {
	if ( isset( $GLOBALS['mankai_admin_portal_workspace_registry_cache'] ) && is_array( $GLOBALS['mankai_admin_portal_workspace_registry_cache'] ) ) {
		return $GLOBALS['mankai_admin_portal_workspace_registry_cache'];
	}

	$e = static function ( $args ) {
		$defaults = array(
			'route'             => null,
			'cps_tab'           => null,
			'workspace'         => 'global',
			'treatment'         => 'direct',
			'parent'            => null,
			'modes'             => array( 'both' ),
			'settings_group'    => null,
			'settings_parent'   => null,
			'settings_pageless' => false,
			'optional'          => false,
			'module'            => '',
			'highlight'         => null,
			'label'             => '',
			'notes'             => '',
		);
		return array_merge( $defaults, $args );
	};

	// Page rows by workspace, in nav order (workspace-registry-routes.php).
	$registry = mankai_admin_portal_workspace_route_registry( $e );
	// Settings rail rows, last as before (workspace-registry-settings.php).
	$registry += mankai_admin_portal_settings_rail_registry( $e );

	/**
	 * Filter the workspace destination registry.
	 *
	 * @param array<string, array<string, mixed>> $registry Destinations keyed by id.
	 */
	$GLOBALS['mankai_admin_portal_workspace_registry_cache'] = apply_filters( 'mankai_admin_portal_workspace_registry', $registry );
	return $GLOBALS['mankai_admin_portal_workspace_registry_cache'];
}

/**
 * Clear registry cache (tests / mid-request filters).
 */
function mankai_admin_portal_reset_workspace_registry_cache() {
	unset( $GLOBALS['mankai_admin_portal_workspace_registry_cache'] );
}

/**
 * Whether a registry modes list applies to the active shell mode.
 *
 * @param array<int, string> $modes Entry modes.
 * @param string             $mode  photographer|hybrid.
 * @return bool
 */
function mankai_admin_portal_workspace_entry_matches_mode( array $modes, $mode ) {
	$mode = sanitize_key( (string) $mode );
	if ( in_array( 'both', $modes, true ) ) {
		return true;
	}
	if ( in_array( $mode, $modes, true ) ) {
		return true;
	}
	// Theme-marked entries are available in any shell when the route exists.
	if ( in_array( 'theme', $modes, true ) && ( 'photographer' === $mode || 'hybrid' === $mode ) ) {
		return true;
	}
	return false;
}

/**
 * Resolve registry entry for a mkportal route slug (base segment).
 *
 * @param string $route Route slug (may include nested path).
 * @return array<string, mixed>|null
 */
function mankai_admin_portal_get_workspace_registry_entry_for_route( $route ) {
	$route = (string) $route;
	if ( function_exists( 'mankai_admin_portal_base_nav_route_from_slug' ) ) {
		$route = mankai_admin_portal_base_nav_route_from_slug( $route );
	} else {
		$route = strtolower( trim( $route, '/' ) );
		if ( false !== strpos( $route, '/' ) ) {
			$parts = explode( '/', $route );
			$route = (string) $parts[0];
		}
	}

	$registry = mankai_admin_portal_get_workspace_registry();
	if ( isset( $registry[ $route ] ) ) {
		return $registry[ $route ];
	}

	// Match by route field (dashboard '' already keyed).
	foreach ( $registry as $entry ) {
		if ( ! is_array( $entry ) ) {
			continue;
		}
		if ( array_key_exists( 'route', $entry ) && (string) $entry['route'] === (string) $route && null === ( $entry['cps_tab'] ?? null ) ) {
			return $entry;
		}
	}
	return null;
}

/**
 * Resolve workspace id for a route.
 *
 * Route → workspace mapping is mode-agnostic in Rev 2.1 (hard-blocks / list filtering
 * are separate). `$mode_context` is accepted for API symmetry with state helpers and
 * reserved for future entitlement-aware overrides.
 *
 * @param string      $route         Route slug.
 * @param string|null $mode_context  photographer|developer|hybrid|null (optional).
 * @return string Workspace id or 'global'.
 */
function mankai_admin_portal_resolve_workspace_for_route( $route, $mode_context = null ) {
	unset( $mode_context );
	$entry = mankai_admin_portal_get_workspace_registry_entry_for_route( $route );
	if ( ! $entry ) {
		return 'global';
	}
	return isset( $entry['workspace'] ) ? (string) $entry['workspace'] : 'global';
}

/**
 * Settings side-panel tree (Account excluded).
 *
 * @param string $mode photographer|developer|hybrid.
 * @return array<int, array{id:string,label:string,items:array<int,array<string,mixed>>}>
 */
function mankai_admin_portal_get_settings_panel_tree( $mode = 'photographer' ) {
	$mode = sanitize_key( (string) $mode );
	$tree = array();
	$reg  = mankai_admin_portal_get_workspace_registry();

	foreach ( mankai_admin_portal_get_settings_panel_groups() as $group ) {
		$gid   = (string) ( $group['id'] ?? '' );
		$items = array();
		foreach ( $reg as $id => $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			if ( (string) ( $entry['settings_group'] ?? '' ) !== $gid ) {
				continue;
			}
			// Account is avatar-only; comm-settings is a redirect alias, not a panel row.
			if ( 'account-settings' === $id || 'comm-settings' === $id ) {
				continue;
			}
			if ( 'contextual' === (string) ( $entry['treatment'] ?? '' ) ) {
				continue;
			}
			// Panel lists authoritative settings destinations only.
			// `system-health` is the pageless parent; `system-health-checks` is the
			// Diagnostics page it expands into (its Data Management sibling is a
			// cps_tab and is already covered by the prefix test).
			$is_panel_row = ( 0 === strpos( (string) $id, 'cps_tab:' ) )
				|| in_array( (string) $id, array( 'system-health', 'system-health-checks' ), true );
			if ( ! $is_panel_row ) {
				continue;
			}
			$modes = isset( $entry['modes'] ) && is_array( $entry['modes'] ) ? $entry['modes'] : array( 'both' );
			if ( ! mankai_admin_portal_workspace_entry_matches_mode( $modes, $mode ) ) {
				continue;
			}
			$mod = isset( $entry['module'] ) ? sanitize_key( (string) $entry['module'] ) : '';
			if ( '' !== $mod && ( ! function_exists( 'mankai_portal_module_enabled' ) || ! mankai_portal_module_enabled( $mod ) ) ) {
				continue;
			}
			$entry['_id'] = $id;
			$items[]      = $entry;
		}
		$tree[] = array(
			'id'    => $gid,
			'label' => (string) ( $group['label'] ?? $gid ),
			'items' => $items,
		);
	}

	return $tree;
}

/**
 * Whether the Website workspace is available.
 *
 * True when any plugin content route is on the map (Offerings, Portfolio,
 * Blog, Testimonials). Engine settings (`website`) can still be absent if
 * the theme did not register that route.
 *
 * @return bool
 */
function mankai_admin_portal_is_website_workspace_available() {
	if ( ! function_exists( 'mankai_admin_portal_get_route_map' ) ) {
		return false;
	}
	$map = mankai_admin_portal_get_route_map();
	return isset( $map['website'] )
		|| isset( $map['website-testimonials'] )
		|| isset( $map['website-blog'] )
		|| isset( $map['website-public-galleries'] )
		|| isset( $map['website-session-offerings'] );
}

/**
 * Offerings nav: Sessions module on and Website workspace available.
 * Blog / Portfolio / Testimonials follow the plugin content route map.
 *
 * @param array{sessions?:bool}|null $mods               Optional override for tests.
 * @param bool|null                  $website_available  Optional override for tests.
 * @return bool
 */
function mankai_admin_portal_website_offerings_visible( $mods = null, $website_available = null ) {
	if ( ! is_array( $mods ) ) {
		$mods = array(
			'sessions' => function_exists( 'mankai_portal_module_enabled' ) && mankai_portal_module_enabled( 'sessions' ),
		);
	}
	if ( empty( $mods['sessions'] ) ) {
		return false;
	}
	if ( is_bool( $website_available ) ) {
		return $website_available;
	}
	return function_exists( 'mankai_admin_portal_is_website_workspace_available' )
		&& mankai_admin_portal_is_website_workspace_available();
}

/**
 * Whether a Website section (Offerings / Portfolio) is locked behind a
 * "Elementor Pro" badge because no page builder is exposing it.
 *
 * D15 §1.6. Delegates to the WP-1 gate; defaults to not-locked (no badge) when
 * that gate is not loaded, so nothing changes on a partial boot. Legacy theme
 * mode is never locked — the gate itself returns `full` there before any
 * consumer check runs.
 *
 * "Locked" only means the public pages are not published yet: the editors, the
 * card grid and the Add button all work either way.
 *
 * @param string $post_type `mankai_session` or `mankai_portfolio`.
 * @return bool
 */
function mankai_admin_portal_website_builder_section_locked( $post_type ) {
	if ( ! function_exists( 'mankai_website_builder_section_state' ) ) {
		return false;
	}
	return 'locked' === mankai_website_builder_section_state( (string) $post_type );
}
