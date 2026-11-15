<?php
/**
 * Pure client-portal work-route plan.
 *
 * Wired into src/portal/routing.php (Prompt 24). This began as a four-way plan
 * over the Sessions and Projects dimmers; Projects is gone, so one arm of it
 * survives: Sessions is canonical at `/account/sessions`, and the leftover
 * `/account/projects` URLs in years of client email redirect to it.
 *
 * Sessions is deliberately not switchable here. It is the portal's only work
 * surface, and the old plan already forced it on whenever Projects was off —
 * a studio that turned it off would be left with no work route at all, and
 * the alias below would have nowhere to point.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Canonical paths and alias rules for the portal work route.
 *
 * @param array{sessions?:bool}|null $mods Unused; retained for callers.
 * @param string                     $base Portal base slug (default account).
 * @return array<string, mixed>
 */
function mankai_portal_work_route_plan( $mods = null, $base = 'account' ) {
	unset( $mods );
	$base = trim( (string) $base, '/' );
	if ( '' === $base ) {
		$base = 'account';
	}

	return array(
		'base'                         => $base,
		'sessions'                     => array(
			'enabled'            => true,
			'route_key'          => 'sessions',
			'relative_path'      => 'sessions',
			'canonical'          => $base . '/sessions',
			'feature_key'        => 'sessions',
			'legacy_paths'       => array( 'projects' ),
			'view_route_key'     => 'session_view',
			'view_relative_path' => 'sessions/view-session',
			'view_canonical'     => $base . '/sessions/view-session',
		),
		'projects_aliases_to_sessions' => true,
		'appointments_redirect'        => $base . '/sessions',
		'distinct_sessions_route'      => true,
	);
}

/**
 * Whether a portal work route key is enabled.
 *
 * @param string                     $route_key sessions|session_view.
 * @param array{sessions?:bool}|null $mods      Unused; retained for callers.
 * @return bool
 */
function mankai_portal_work_route_enabled( $route_key, $mods = null ) {
	unset( $mods );
	return in_array( strtolower( (string) $route_key ), array( 'sessions', 'session_view' ), true );
}

/**
 * Whether a request path is a leftover Projects list or view URL.
 *
 * @param string $request_path URI without leading slash.
 * @param string $base         Portal base slug.
 * @return string ''|list|view
 */
function mankai_portal_projects_alias_request_kind( $request_path, $base = 'account' ) {
	$path = strtolower( trim( (string) $request_path, '/' ) );
	$base = trim( (string) $base, '/' );
	if ( '' === $path ) {
		return '';
	}

	$list_paths = array( 'projects' );
	if ( '' !== $base ) {
		$list_paths[] = $base . '/projects';
	}
	if ( defined( 'MANKAI_PORTAL_PATH_PROJECTS' ) ) {
		$list_paths[] = strtolower( trim( (string) MANKAI_PORTAL_PATH_PROJECTS, '/' ) );
	}
	if ( defined( 'MANKAI_PORTAL_SLUG_PROJECTS' ) ) {
		$list_paths[] = strtolower( trim( (string) MANKAI_PORTAL_SLUG_PROJECTS, '/' ) );
	}
	$list_paths = array_values( array_unique( array_filter( $list_paths ) ) );

	foreach ( $list_paths as $list ) {
		$view = $list . '/view-project';
		if ( $path === $view || 0 === strpos( $path, $view . '/' ) ) {
			return 'view';
		}
		if ( $path === $list ) {
			return 'list';
		}
	}

	return '';
}

/**
 * Canonical sessions path for a leftover Projects URL.
 *
 * @param string                     $request_path URI without leading slash.
 * @param array{sessions?:bool}|null $mods         Unused; retained for callers.
 * @param string                     $base         Portal base slug.
 * @return string Relative path without leading slash, or empty when not a Projects URL.
 */
function mankai_portal_projects_alias_redirect_path( $request_path, $mods = null, $base = 'account' ) {
	$plan = mankai_portal_work_route_plan( $mods, $base );

	$kind = mankai_portal_projects_alias_request_kind( $request_path, (string) ( $plan['base'] ?? $base ) );
	if ( '' === $kind ) {
		return '';
	}

	$canonical = trim( (string) ( $plan['sessions']['canonical'] ?? '' ), '/' );
	if ( '' !== $canonical ) {
		return $canonical;
	}

	$plan_base = trim( (string) ( $plan['base'] ?? $base ), '/' );
	if ( '' === $plan_base ) {
		$plan_base = 'account';
	}

	return $plan_base . '/sessions';
}
