<?php
/**
 * Nothing goes to Freemius unless the site owner chose "Allow & Continue".
 *
 * Skipping the opt-in leaves the site anonymous, and the readme promises Freemius receives nothing from an anonymous
 * site. Out of the box the SDK breaks that promise through its Quick Feedback dialog: it shows on Deactivate for a
 * skipped site, stores the reason the person picks, and when the plugin is deleted later it posts that reason (and,
 * unless the person ticked the anonymous box, the administrator's name and email and the site address) to
 * wp.freemius.com. The stored reason also outlives the delete and a reinstall.
 *
 * So, without touching the SDK:
 *
 * - the dialog is not offered until the site has opted in;
 * - a reason that is stored on a site that has not opted in is dropped just before the SDK's own uninstall step reads it,
 *   so nothing is sent and nothing stale stays behind.
 *
 * An opted-in site keeps both: its owner chose to share this.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the site owner chose "Allow & Continue" (a skipped, anonymous site is not opted in).
 *
 * @return bool
 */
function mankai_portal_freemius_site_opted_in() {
	$fs = function_exists( 'mankai_fs' ) ? mankai_fs() : null;
	return is_object( $fs ) && method_exists( $fs, 'is_registered' ) && $fs->is_registered();
}

/**
 * Filters whether the Freemius deactivation feedback dialog is offered: only on a site that has opted in.
 *
 * @param bool $show Whether the SDK would show it.
 * @return bool
 */
function mankai_portal_freemius_filter_deactivation_feedback( $show ) {
	return $show && mankai_portal_freemius_site_opted_in();
}

/**
 * Forgets the Freemius uninstall reason of a site that has not opted in, so the SDK has nothing to send.
 *
 * Runs on the plugin's uninstall hook ahead of the SDK's own callback (priority 1, the SDK's is 10).
 *
 * @return bool True when a stored reason was dropped.
 */
function mankai_portal_freemius_drop_unsent_uninstall_reason() {
	if ( mankai_portal_freemius_site_opted_in() ) {
		return false;
	}
	$fs      = function_exists( 'mankai_fs' ) ? mankai_fs() : null;
	$storage = is_object( $fs ) && method_exists( $fs, 'get_storage' ) ? $fs->get_storage() : null;
	if ( ! is_object( $storage ) || ! isset( $storage->uninstall_reason ) || ! method_exists( $storage, 'remove' ) ) {
		return false;
	}
	$storage->remove( 'uninstall_reason' );
	return true;
}
