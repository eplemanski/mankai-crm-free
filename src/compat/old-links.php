<?php
/**
 * Links that are already out in the world, under the action names they were created with.
 *
 * Before 1.1.0 every AJAX and admin-post action name began with cp_. Three kinds of link carry that name and
 * outlive the request that made them: they sit in emails already sent, in post and page content, and in calendar
 * apps. Renaming the actions would turn each into a dead "0" response, so the old names stay registered here, on
 * the same handlers. A handler does its own check (an HMAC signature, a token, a hash), and none of them reads the
 * action name, so an old link is held to exactly the rule a new one is.
 *
 *  - cp_private_media: signed private-media URLs in post content, emails and galleries (the signature scheme
 *    kept its name, so they still verify; see mankai_private_media_sign()).
 *  - cp_email_optout: the unsubscribe link and RFC 8058 one-click POST target of every email sent before.
 *  - cp_cal_ics_feed: the secret calendar feed URL subscribed in Google, Apple and Outlook calendars.
 *
 * Permanent, not a one-release shim, and part of the free build, on a site that had the plugin before 1.1.0 (a new
 * install never sent such a link, so it registers none of them). Nothing else is listed on purpose: any other
 * action name was only ever in a page, a button or a nonce link that is drawn again on the next visit (the
 * premium build also rewrites every other old action name, see legacy-names-actions__premium_only.php).
 *
 * Loaded from mankai-crm.php after the module bootstrap. Each handler is registered by its own module, so the
 * callbacks below exist whenever one of these actions runs.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( function_exists( 'mankai_portal_prefixed_names_legacy_site' ) && mankai_portal_prefixed_names_legacy_site() ) {
	add_action( 'wp_ajax_cp_private_media', 'mankai_private_media_serve' );
	add_action( 'wp_ajax_nopriv_cp_private_media', 'mankai_private_media_serve' );

	add_action( 'admin_post_cp_email_optout', 'mankai_portal_email_events_handle_optout' );
	add_action( 'admin_post_nopriv_cp_email_optout', 'mankai_portal_email_events_handle_optout' );

	add_action( 'wp_ajax_cp_cal_ics_feed', 'mankai_cal_ajax_ics_feed' );
	add_action( 'wp_ajax_nopriv_cp_cal_ics_feed', 'mankai_cal_ajax_ics_feed' );
}
