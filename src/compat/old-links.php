<?php
/**
 * Links that are already out in the world, under the action names they were created with.
 *
 * Before 1.1.0 every AJAX and admin-post action name began with cp_. Three kinds of link carry that name and
 * outlive the request that made them: they sit in emails already sent, in post and page content, and in calendar
 * apps. No hook is registered under an old name. On a site that had the plugin before 1.1.0, a request that arrives
 * at admin-ajax.php or admin-post.php with one of these old action names is answered as the prefixed action, on
 * admin_init (both files read the action name after admin_init): the request is renamed, the same handler runs, and
 * it does its own check (an HMAC signature, a token, a hash), so an old link is held to exactly the rule a new one is.
 * When anything else on the site handles the old name itself, the request is left alone.
 *
 *  - cp_private_media: signed private-media URLs in post content, emails and galleries (the signature scheme
 *    kept its name, so they still verify; see mankai_private_media_sign()).
 *  - cp_email_optout: the unsubscribe link and RFC 8058 one-click POST target of every email sent before.
 *  - cp_cal_ics_feed: the secret calendar feed URL subscribed in Google, Apple and Outlook calendars.
 *
 * A new install never sent such a link, so nothing is renamed there. Nothing else is listed on purpose: any other
 * action name was only ever in a page, a button or a nonce link that is drawn again on the next visit.
 *
 * Loaded from mankai-crm.php after the module bootstrap.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The old action names links already sent may carry => the prefixed action that answers them.
 *
 * @return array<string,string>
 */
function mankai_portal_old_link_actions() {
	return array(
		'cp_private_media' => 'mankai_private_media',
		'cp_email_optout'  => 'mankai_email_optout',
		'cp_cal_ics_feed'  => 'mankai_cal_ics_feed',
	);
}

/**
 * On an older site, an AJAX or admin-post request under an old action name is answered as its prefixed action.
 *
 * @return void
 */
function mankai_portal_old_link_rename_action() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- routing only: the request is renamed, and the handler it reaches checks its own signature or token as before.
	if ( ! isset( $_REQUEST['action'] ) || ! is_string( $_REQUEST['action'] ) ) {
		return;
	}
	$old = sanitize_key( wp_unslash( $_REQUEST['action'] ) );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing
	$map = mankai_portal_old_link_actions();
	if ( ! isset( $map[ $old ] ) || ! function_exists( 'mankai_portal_prefixed_names_legacy_site' ) || ! mankai_portal_prefixed_names_legacy_site() ) {
		return;
	}
	$door = wp_doing_ajax() ? 'wp_ajax_' : 'admin_post_';
	if ( has_action( $door . $old ) || has_action( $door . 'nopriv_' . $old ) ) {
		return; // Something else on this site answers the old name itself: it stays theirs.
	}
	$_REQUEST['action'] = $map[ $old ];
	if ( isset( $_GET['action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- see above.
		$_GET['action'] = $map[ $old ];
	}
	if ( isset( $_POST['action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- see above.
		$_POST['action'] = $map[ $old ];
	}
}
add_action( 'admin_init', 'mankai_portal_old_link_rename_action', 0 );
