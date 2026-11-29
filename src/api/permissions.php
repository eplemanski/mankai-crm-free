<?php
/**
 * The studio's AI and apps permissions (Settings > AI and apps): for every area and every ability, whether connected
 * apps may do it automatically, must ask first, or may not do it at all, and one switch that pauses every app.
 *
 * A mode is `auto` (it runs), `ask` (a change becomes a draft on the Approvals list, approvals.php) or `off` (refused).
 * The most specific setting wins: an app's own setting for the ability, then its setting for the area, then the
 * studio's setting for the ability, then for the area, then the default for the ability's risk level:
 * - `read` and `write`: `auto` (a change is written to the activity log);
 * - `sends-to-clients`: `ask`, unless the app was switched to send without asking;
 * - `money` and `destructive`: `auto` for an outside service that holds the area's scope.
 *
 * Some things no setting opens (hard blocks): an AI assistant never runs a `money` or `destructive` ability, so it
 * never moves money, refunds, changes an amount or deletes anything. There are no abilities that change staff, roles,
 * keys, these settings or the licence, and none that show a password or card details.
 *
 * Modes apply to add-ons, outside services and AI assistants. Mankai's own code and a signed-in person are not limited
 * by them.
 *
 * Stored in the `mankai_api_permissions` option (not autoloaded): `paused` (bool), `emails` (whether the studio is
 * emailed when a draft waits or a new app asks to connect; on unless turned off), `areas` (area => mode),
 * `abilities` (ability name => mode). An app's own settings are its connection's `modes` (same keys).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The modes, with the words the settings page shows.
 *
 * @return array<string,string>
 */
function mankai_api_modes() {
	return array(
		'auto' => __( 'Automatic', 'mankai-crm' ),
		'ask'  => __( 'Ask first', 'mankai-crm' ),
		'off'  => __( 'Off', 'mankai-crm' ),
	);
}

/**
 * The option the studio's permissions are kept in.
 *
 * @return string
 */
function mankai_api_permissions_option() {
	return 'mankai_api_permissions';
}

/**
 * The studio's permissions, cleaned.
 *
 * @return array{paused:bool,emails:bool,areas:array<string,string>,abilities:array<string,string>}
 */
function mankai_api_permissions() {
	$stored = get_option( mankai_api_permissions_option(), array() );
	$stored = is_array( $stored ) ? $stored : array();
	return array(
		'paused'    => ! empty( $stored['paused'] ),
		'emails'    => ! array_key_exists( 'emails', $stored ) || ! empty( $stored['emails'] ),
		'areas'     => mankai_api_clean_modes( $stored['areas'] ?? array() ),
		'abilities' => mankai_api_clean_modes( $stored['abilities'] ?? array() ),
	);
}

/**
 * Save the studio's permissions.
 *
 * @param array<string,mixed> $permissions `paused`, `emails` (on unless false), `areas`, `abilities`.
 * @return void
 */
function mankai_api_permissions_save( array $permissions ) {
	update_option(
		mankai_api_permissions_option(),
		array(
			'paused'    => ! empty( $permissions['paused'] ),
			'emails'    => ! array_key_exists( 'emails', $permissions ) || ! empty( $permissions['emails'] ),
			'areas'     => mankai_api_clean_modes( $permissions['areas'] ?? array() ),
			'abilities' => mankai_api_clean_modes( $permissions['abilities'] ?? array() ),
		),
		false
	);
}

/**
 * Keep only real modes, keyed by an area or ability name.
 *
 * @param mixed $modes As given.
 * @return array<string,string>
 */
function mankai_api_clean_modes( $modes ) {
	$out = array();
	foreach ( is_array( $modes ) ? $modes : array() as $key => $mode ) {
		$key = (string) $key;
		if ( 1 === preg_match( '/^[a-z][a-z0-9.-]*$/', $key ) && isset( mankai_api_modes()[ (string) $mode ] ) ) {
			$out[ $key ] = (string) $mode;
		}
	}
	return $out;
}

/**
 * Whether every connected app is paused.
 *
 * @return bool
 */
function mankai_api_all_paused() {
	return mankai_api_permissions()['paused'];
}

/**
 * Whether a kind of caller is held to the modes.
 *
 * @param string $kind `site`, `addon`, `service` or `assistant`.
 * @return bool
 */
function mankai_api_modes_apply_to( $kind ) {
	return in_array( (string) $kind, array( 'addon', 'service', 'assistant' ), true );
}

/**
 * The default mode of an ability, before any setting.
 *
 * @param array<string,mixed> $ability    The ability.
 * @param array<string,mixed> $connection The connection, or an empty array.
 * @return string
 */
function mankai_api_default_mode( array $ability, array $connection = array() ) {
	if ( 'sends-to-clients' === $ability['risk'] ) {
		return empty( $connection['send_without_asking'] ) ? 'ask' : 'auto';
	}
	return 'auto';
}

/**
 * The mode an ability runs in for a connection (see the head of this file). A read never asks: `ask` reads as `auto`.
 *
 * @param array<string,mixed> $ability    The ability.
 * @param array<string,mixed> $connection The connection, or an empty array.
 * @return string `auto`, `ask` or `off`.
 */
function mankai_api_mode_for( array $ability, array $connection = array() ) {
	$area  = explode( '.', (string) $ability['scope'] )[0];
	$name  = (string) $ability['name'];
	$own   = mankai_api_clean_modes( $connection['modes'] ?? array() );
	$site  = mankai_api_permissions();
	$found = $own[ $name ] ?? $own[ $area ] ?? $site['abilities'][ $name ] ?? $site['areas'][ $area ] ?? mankai_api_default_mode( $ability, $connection );
	if ( 'ask' === $found && 'read' === $ability['risk'] ) {
		return 'auto';
	}
	return $found;
}

/**
 * Whether an AI assistant may never run an ability, whatever the settings say (a hard block).
 *
 * @param array<string,mixed> $ability The ability.
 * @return bool
 */
function mankai_api_hard_blocked_for_ai( array $ability ) {
	return in_array( $ability['risk'], array( 'money', 'destructive' ), true );
}
