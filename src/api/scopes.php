<?php
/**
 * Scopes and risk levels.
 *
 * A scope is what a connection may touch: an area and `read` or `write` (`clients.read`, `sessions.write`). Every
 * ability names the one scope it needs. A connection never gets more than the staff member it acts as: the ability's
 * own capability check runs for that person as well.
 *
 * A risk level is what an ability can do, and decides the defaults (plan section 4.4):
 * - `read`: allowed once the scope is granted;
 * - `write`: allowed, written to the activity log;
 * - `sends-to-clients`: reaches a client (an email, a text, a post). A draft on the Approvals list, unless the studio
 *   set it to run automatically (permissions.php);
 * - `money`: refunds, charges, amounts. Never for AI assistants; outside services only with the area's write scope;
 * - `destructive`: deletes. Never for AI assistants.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The risk levels, from least to most.
 *
 * @return string[]
 */
function mankai_api_risk_levels() {
	return array( 'read', 'write', 'sends-to-clients', 'money', 'destructive' );
}

/**
 * The areas a scope can name, with the words the Connected apps page shows.
 *
 * @return array<string,string> Area => label.
 */
function mankai_api_scope_areas() {
	$areas = array(
		'studio'    => __( 'Studio profile and brand', 'mankai-crm' ),
		'clients'   => __( 'Clients and leads', 'mankai-crm' ),
		'sessions'  => __( 'Sessions, bookings and calendar', 'mankai-crm' ),
		'money'     => __( 'Invoices, quotes and payments', 'mankai-crm' ),
		'galleries' => __( 'Galleries and photos', 'mankai-crm' ),
		'messages'  => __( 'Messages and email', 'mankai-crm' ),
		'forms'     => __( 'Forms, questionnaires and contracts', 'mankai-crm' ),
		'website'   => __( 'Website content', 'mankai-crm' ),
		'marketing' => __( 'Marketing', 'mankai-crm' ),
		'reports'   => __( 'Reports and activity', 'mankai-crm' ),
	);
	/**
	 * Filters the areas a scope can name. An add-on adds its own area here (`area => label`).
	 *
	 * @param array<string,string> $areas Area => label.
	 */
	$areas = apply_filters( 'mankai_api_scope_areas', $areas );
	$out   = array();
	foreach ( is_array( $areas ) ? $areas : array() as $area => $label ) {
		$area = sanitize_key( (string) $area );
		if ( '' !== $area && 1 === preg_match( '/^[a-z][a-z0-9-]*$/', $area ) ) {
			$out[ $area ] = (string) $label;
		}
	}
	return $out;
}

/**
 * Every scope there is: each area's `read` and `write` (reports only read).
 *
 * @return string[]
 */
function mankai_api_scopes() {
	$scopes = array();
	foreach ( array_keys( mankai_api_scope_areas() ) as $area ) {
		$scopes[] = $area . '.read';
		if ( 'reports' !== $area ) {
			$scopes[] = $area . '.write';
		}
	}
	return $scopes;
}

/**
 * Whether a string is a scope that exists.
 *
 * @param mixed $scope Scope.
 * @return bool
 */
function mankai_api_is_scope( $scope ) {
	return is_string( $scope ) && in_array( $scope, mankai_api_scopes(), true );
}

/**
 * Keep only real scopes, each once, in catalog order.
 *
 * @param mixed $scopes Scopes as given.
 * @return string[]
 */
function mankai_api_clean_scopes( $scopes ) {
	$given = array_map( 'strval', is_array( $scopes ) ? $scopes : array() );
	return array_values( array_intersect( mankai_api_scopes(), $given ) );
}

/**
 * Whether a set of granted scopes covers a scope: the scope itself, or the area's `write` for its `read`.
 *
 * @param string[] $granted Granted scopes.
 * @param string   $scope   The scope an ability needs.
 * @return bool
 */
function mankai_api_scopes_cover( array $granted, $scope ) {
	$scope = (string) $scope;
	if ( in_array( $scope, $granted, true ) ) {
		return true;
	}
	$parts = explode( '.', $scope );
	return 2 === count( $parts ) && 'read' === $parts[1] && in_array( $parts[0] . '.write', $granted, true );
}

/**
 * Whether the caller of a running ability may also see another area: a signed-in person or Mankai's own code (no
 * scope limit) always may, a connection only when its scopes cover it. An ability that answers across areas (search,
 * the attention list) leaves out what the caller's scopes do not cover.
 *
 * @param array<string,mixed> $context The call's context, with `caller`.
 * @param string              $scope   A scope, such as `money.read`.
 * @return bool
 */
function mankai_api_context_covers( array $context, $scope ) {
	$scopes = $context['caller']['scopes'] ?? null;
	return ! is_array( $scopes ) || mankai_api_scopes_cover( $scopes, (string) $scope );
}

/**
 * A scope in words, for the Connected apps page and the documentation.
 *
 * @param string $scope Scope.
 * @return string
 */
function mankai_api_scope_label( $scope ) {
	$parts = explode( '.', (string) $scope );
	$areas = mankai_api_scope_areas();
	$area  = $areas[ $parts[0] ] ?? $parts[0];
	return 'write' === ( $parts[1] ?? '' )
		/* translators: %s: an area of the studio, such as "Clients and leads". */
		? sprintf( __( '%s: see and change', 'mankai-crm' ), $area )
		/* translators: %s: an area of the studio, such as "Clients and leads". */
		: sprintf( __( '%s: see', 'mankai-crm' ), $area );
}

/**
 * Whether a kind of caller may ever run an ability of a risk level, whatever its scopes and the studio's settings (a
 * hard block, plan section 4.4). What reaches a client, and asking first, are settled by permissions.php.
 *
 * @param string $kind `addon`, `service`, `assistant`, or `site` (Mankai's own code, a signed-in person).
 * @param string $risk The ability's risk level.
 * @return true|string True, or the refusal's code.
 */
function mankai_api_risk_allows( $kind, $risk ) {
	if ( 'assistant' === $kind && in_array( $risk, array( 'money', 'destructive' ), true ) ) {
		return 'not_for_assistants';
	}
	return true;
}
