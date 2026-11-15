<?php
/**
 * A skipped Freemius opt-in stays skipped when the plugin is deactivated and activated again.
 *
 * The Freemius SDK asks again by design: on every activation of the same plugin version it forgets that the site
 * skipped ("Reset skipped click cache", _activate_plugin_event_hook() in vendor/freemius/wordpress-sdk), so the opt-in
 * screen came back after every Deactivate and Activate, and after every delete and reinstall that kept the SDK's
 * stored state. A studio that chose Skip is not asked a second time.
 *
 * Without touching the SDK, using only its public methods and the activation action it hooks itself to:
 *
 * - at priority 5, before the SDK's own activation step (priority 10), note whether the site is skipped;
 * - at priority 20, after it, skip again with skip_connection() if the SDK forgot.
 *
 * A site that opted in (Allow & Continue) is not touched, and a site that never decided is still asked once. The
 * choice can be changed any time from the Opt In link on the Plugins screen or Mankai CRM > Account.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Holds, for the length of one activation request, whether the site had skipped the opt-in.
 *
 * @param bool|null $set True or false to store the answer; null to read it.
 * @return bool
 */
function mankai_portal_freemius_skip_held( $set = null ) {
	static $held = false;
	if ( null !== $set ) {
		$held = (bool) $set;
	}
	return $held;
}

/**
 * Whether the SDK is on this request in the network admin, which is where it skips for the whole network.
 *
 * @return bool
 */
function mankai_portal_freemius_skip_is_network() {
	return function_exists( 'fs_is_network_admin' ) && fs_is_network_admin();
}

/**
 * Activation, before the SDK's step: note that the site skipped the opt-in (and has not opted in).
 *
 * @return bool True when a skipped site was noted.
 */
function mankai_portal_freemius_hold_skip_before_activation() {
	mankai_portal_freemius_skip_held( false );
	$fs = function_exists( 'mankai_fs' ) ? mankai_fs() : null;
	if ( ! is_object( $fs ) || ! method_exists( $fs, 'is_anonymous' ) || ! method_exists( $fs, 'is_registered' ) ) {
		return false;
	}
	$skipped = $fs->is_anonymous() && ! $fs->is_registered();
	mankai_portal_freemius_skip_held( $skipped );
	return $skipped;
}

/**
 * Activation, after the SDK's step: skip again when the SDK forgot the skip that was noted.
 *
 * @return bool True when the skip was put back.
 */
function mankai_portal_freemius_restore_skip_after_activation() {
	if ( ! mankai_portal_freemius_skip_held() ) {
		return false;
	}
	mankai_portal_freemius_skip_held( false );
	$fs = function_exists( 'mankai_fs' ) ? mankai_fs() : null;
	if ( ! is_object( $fs ) || ! method_exists( $fs, 'skip_connection' ) || ! method_exists( $fs, 'is_anonymous' ) || $fs->is_anonymous() ) {
		return false;
	}
	$fs->skip_connection( mankai_portal_freemius_skip_is_network() );
	return true;
}
