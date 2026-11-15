<?php
/**
 * WordPress's own session editor is retired: only the CRM's screens create,
 * move, cancel or re-book a session, because only they announce a move
 * (reschedule.php) and keep a client's newer change (stale-forms.php).
 *
 * The session post type still has show_ui, so WordPress's screens exist, but
 * they open the CRM instead (the old "Mankai Session Details" box and its save
 * are removed):
 * - post.php?post=<id>&action=edit goes to the session in the CRM
 *   (mankai_portal_intercept_session_edit_screen(), sessions-page.php, lazy on
 *   admin_init for post.php). Trash, restore and delete links (other actions)
 *   are left alone.
 * - post-new.php?post_type=<session type> goes to the CRM's new-session screen
 *   ({@see mankai_portal_redirect_classic_session_new_screen()}). WordPress's "Add
 *   New" would save a session with no session code, billing or "session
 *   created" workflows.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where WordPress's "Add New" for sessions sends staff: the CRM's New session,
 * as the dashboard links it.
 *
 * @return string
 */
function mankai_portal_classic_session_new_screen_url() {
	return (string) mankai_admin_portal_url( 'sessions', array( 'cp_add_session' => '1' ) );
}

/**
 * Send post-new.php?post_type=<session type> to the CRM's New session before
 * WordPress draws its own editor.
 *
 * @return void
 */
function mankai_portal_redirect_classic_session_new_screen() {
	global $pagenow;
	if ( 'post-new.php' !== $pagenow || ! defined( 'MANKAI_PORTAL_SESSION_CPT' ) ) {
		return;
	}
	$post_type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen this is; nothing is read or written.
	if ( MANKAI_PORTAL_SESSION_CPT !== $post_type ) {
		return;
	}
	wp_safe_redirect( mankai_portal_classic_session_new_screen_url() );
	exit;
}
add_action( 'admin_init', 'mankai_portal_redirect_classic_session_new_screen', 0 );
