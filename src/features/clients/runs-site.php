<?php
/**
 * Which accounts the Clients screens never read or change: the ones that run the site.
 *
 * Loaded by list-hub.php (the hub's pane actions and Give portal access, and hub-people.php's read and save, which the
 * browser-drawn Clients screen's resource calls) and users-page.php (the password reset).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether an account runs the site: an administrator, anyone who can manage its options, or a network super admin.
 * Nothing narrower: booking placeholders and clients without a standard role are not refused.
 *
 * @param WP_User $user The account.
 * @return bool
 */
function mankai_admin_portal_clients_hub_runs_site( $user ) {
	$roles = array_map( 'strtolower', (array) $user->roles );
	return in_array( 'administrator', $roles, true )
		|| user_can( (int) $user->ID, 'manage_options' )
		|| ( function_exists( 'is_super_admin' ) && is_super_admin( (int) $user->ID ) );
}

/**
 * Why the hub may not open or change this person, or null when it may: a lead post that exists, or any account that
 * does not run the site. Refused: an administrator, anyone who can manage the site's options, a network super admin.
 * Nothing narrower: the Calendar's and Activity's links open placeholders and people without a client role here.
 *
 * @param string $kind user|lead.
 * @param int    $id   User or lead ID.
 * @return WP_Error|null
 */
function mankai_admin_portal_clients_hub_refusal( $kind, $id ) {
	$id = absint( $id );
	if ( 'lead' === $kind ) {
		$lead = $id && function_exists( 'mankai_fb_get_lead' ) ? mankai_fb_get_lead( $id ) : null;
		return $lead ? null : new WP_Error( 'missing', __( 'That lead could not be found.', 'mankai-crm' ) );
	}
	$user = $id ? get_userdata( $id ) : false;
	if ( ! $user ) {
		return new WP_Error( 'missing', __( 'That person could not be found.', 'mankai-crm' ) );
	}
	if ( mankai_admin_portal_clients_hub_runs_site( $user ) ) {
		return new WP_Error( 'not_client', __( 'Only clients and leads can be opened here.', 'mankai-crm' ) );
	}
	return null;
}

/**
 * Why the edit-user save may not change this account, or null when it may. The save changes an email, a password
 * and a role, so it needs WordPress's own permission to edit that user, and it refuses an account that runs the
 * site. A person may still save their own details.
 *
 * @param WP_User|false|null $user The account being saved.
 * @return WP_Error|null
 */
function mankai_admin_portal_user_edit_refusal( $user ) {
	if ( ! $user ) {
		return new WP_Error( 'save_failed', __( 'Invalid user.', 'mankai-crm' ) );
	}
	if ( get_current_user_id() === (int) $user->ID ) {
		return null;
	}
	if ( ! current_user_can( 'edit_user', (int) $user->ID ) || mankai_admin_portal_clients_hub_runs_site( $user ) ) {
		return new WP_Error( 'not_client', __( 'Only clients and leads can be opened here.', 'mankai-crm' ) );
	}
	return null;
}
