<?php
/**
 * Booking / intake / contact registrar (eager). Body stays in booking-form.php.
 *
 * Architecture (SLS-08): shortcodes, priv+nopriv AJAX, and the public portal.css
 * helper register here. The 287 KB renderer loads on shortcode render or AJAX.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Load portal.css on singular pages that render booking / intake / contact
 * shortcodes (PT-22; no full portal shell).
 */
function mankai_fb_public_shortcodes_need_portal_css() {
	if ( ! is_singular() ) {
		return false;
	}
	$post = get_queried_object();
	if ( ! ( $post instanceof WP_Post ) ) {
		return false;
	}
	$content = (string) $post->post_content;
	$tags    = array( 'mankai_crm_booking_form', 'mankai_crm_intake_form', 'mankai_crm_contact_form', 'booking_form', 'intake_form', 'contact_form' );
	foreach ( $tags as $tag ) {
		if ( function_exists( 'has_shortcode' ) && has_shortcode( $content, $tag ) ) {
			return true;
		}
		if ( false !== stripos( $content, '[' . $tag ) ) {
			return true;
		}
	}
	$needles = array(
		'mankai-booking-form',
		'mankai-contact-form',
	);
	foreach ( $needles as $needle ) {
		if ( false !== stripos( $content, $needle ) ) {
			return true;
		}
	}
	$elementor_data = get_post_meta( (int) $post->ID, '_elementor_data', true );
	if ( is_string( $elementor_data ) && '' !== $elementor_data ) {
		foreach ( array_merge( $tags, $needles ) as $needle ) {
			if ( false !== stripos( $elementor_data, $needle ) ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * Enqueue portal.css for public booking / contact surfaces.
 *
 * @param bool $force Skip the post-content scan (renderers already know they need it).
 */
function mankai_fb_enqueue_portal_css_for_public_forms( $force = false ) {
	if ( is_admin() ) {
		return;
	}
	if ( wp_style_is( 'mankai-portal-frontend-style', 'enqueued' ) ) {
		return;
	}
	if ( ! $force && ! mankai_fb_public_shortcodes_need_portal_css() ) {
		return;
	}
	$style_rel     = 'assets/css/portal.css';
	$style_path    = trailingslashit( MANKAI_PORTAL_DIR ) . $style_rel;
	$style_url     = trailingslashit( MANKAI_PORTAL_URL ) . $style_rel;
	$style_version = function_exists( 'mankai_portal_get_asset_version' )
		? mankai_portal_get_asset_version( $style_rel, defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '' )
		: ( defined( 'MANKAI_PORTAL_VERSION' ) ? MANKAI_PORTAL_VERSION : '1.0.0' );
	if ( file_exists( $style_path ) ) {
		$deps = array();
		if ( function_exists( 'mankai_portal_enqueue_montserrat_google_font' ) ) {
			$deps[] = mankai_portal_enqueue_montserrat_google_font();
		}
		wp_enqueue_style( 'mankai-portal-frontend-style', $style_url, $deps, $style_version );
	}
}

add_action( 'wp_enqueue_scripts', 'mankai_fb_enqueue_portal_css_for_public_forms', 12 );

/**
 * Tell page caches not to store a booking page.
 *
 * A cached booking page carries a security token that expires after 12-24
 * hours and a calendar missing every session booked since it was cached. The
 * page also refreshes both on load, but not caching it avoids the round trip
 * and the flash of stale times. Covers WP Rocket / W3TC / WP Super Cache /
 * SG Optimizer (DONOTCACHEPAGE), LiteSpeed, and header-driven host caches.
 */
function mankai_fb_booking_page_nocache() {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the constant cache plugins read to skip a page; its name is their contract.
	}
	if ( ! headers_sent() ) {
		nocache_headers();
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
	}
	do_action( 'litespeed_control_set_nocache', 'mankai booking form' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own action, fired to keep the booking page out of its cache.
}

/**
 * Whether the current singular page hosts the booking / intake form.
 *
 * @return bool
 */
function mankai_fb_current_page_has_booking_form() {
	if ( ! is_singular() ) {
		return false;
	}
	$post = get_queried_object();
	if ( ! ( $post instanceof WP_Post ) ) {
		return false;
	}
	$content = (string) $post->post_content;
	foreach ( array( '[mankai_crm_booking_form', '[mankai_crm_intake_form', '[booking_form', '[intake_form', 'mankai-booking-form' ) as $needle ) {
		if ( false !== stripos( $content, $needle ) ) {
			return true;
		}
	}
	$elementor_data = get_post_meta( (int) $post->ID, '_elementor_data', true );
	if ( is_string( $elementor_data ) && ( false !== stripos( $elementor_data, 'booking_form' ) || false !== stripos( $elementor_data, 'mankai-booking-form' ) ) ) {
		return true;
	}
	return false;
}

/**
 * Send no-cache headers before output on pages that host the booking form
 * (the form's own render is too late for header-driven host caches).
 */
function mankai_fb_maybe_nocache_booking_page() {
	if ( mankai_fb_current_page_has_booking_form() ) {
		mankai_fb_booking_page_nocache();
	}
}
add_action( 'template_redirect', 'mankai_fb_maybe_nocache_booking_page', 1 );

/**
 * The old, unprefixed shortcode tags and this plugin's own render function for each.
 *
 * The prefixed tags (mankai_crm_booking_form, mankai_crm_intake_form, mankai_crm_contact_form) are the documented
 * names. These three were the plugin's first names and sit in pages that studios published, so they keep working on
 * a site that had the plugin before November 2026, and only where no other theme or plugin has registered the same
 * tag. A new install registers none of them.
 *
 * @return array<string,string> Old tag => the plugin's render function.
 */
function mankai_fb_legacy_shortcode_aliases() {
	return array(
		'booking_form' => 'mankai_fb_render_booking_form_shortcode',
		'intake_form'  => 'mankai_fb_render_booking_form_shortcode',
		'contact_form' => 'mankai_fb_render_contact_form_shortcode',
	);
}

/**
 * Whether this site keeps the old tags: it had the plugin before the prefixed names (decided once, when the site
 * first ran this version: src/core/stored-names-migration.php). Never on a new install.
 *
 * @return bool
 */
function mankai_fb_keeps_legacy_shortcodes() {
	return function_exists( 'mankai_portal_stored_names_state' ) && ! empty( mankai_portal_stored_names_state()['legacy_shortcodes'] );
}

/**
 * Registers each old tag on a site that keeps them, unless some other theme or plugin already owns that tag.
 *
 * It runs late on init, after themes and plugins have registered theirs, so a tag somebody else owns stays theirs. The
 * callback is always this plugin's own render function, loaded on first use: an alias never borrows whatever another
 * tag happens to point at.
 *
 * @return void
 */
function mankai_fb_register_legacy_shortcodes() {
	if ( ! mankai_fb_keeps_legacy_shortcodes() ) {
		return;
	}
	foreach ( mankai_fb_legacy_shortcode_aliases() as $legacy => $render ) {
		if ( shortcode_exists( $legacy ) ) {
			continue;
		}
		add_shortcode(
			$legacy,
			static function () use ( $render ) {
				if ( function_exists( 'mankai_portal_lazy_require' ) ) {
					mankai_portal_lazy_require( 'portal/booking-form.php' );
				}
				return function_exists( $render ) ? (string) call_user_func_array( $render, func_get_args() ) : '';
			}
		);
	}
}
add_action( 'init', 'mankai_fb_register_legacy_shortcodes', 99 );

if ( ! function_exists( 'mankai_portal_lazy_register' ) ) {
	return;
}

$mankai_bf_ajax = array(
	'mankai_bf_pp_create_order'        => 'mankai_bf_ajax_pp_create_order',
	'mankai_bf_golden_hour'            => 'mankai_bf_ajax_golden_hour',
	'mankai_bf_refresh_payment_config' => 'mankai_bf_refresh_payment_config',
	'mankai_bf_submit_form'            => 'mankai_bf_ajax_submit_form',
	'mankai_bf_claim_confirm'          => 'mankai_bf_ajax_claim_confirm',
	'mankai_bf_session'                => 'mankai_bf_ajax_session',
	'mankai_bf_release_hold'           => 'mankai_bf_ajax_release_hold',
	'mankai_bf_contract_preview'       => 'mankai_bf_ajax_contract_preview',
	'mankai_contact_form_submit'       => 'mankai_fb_ajax_contact_form_submit',
);

mankai_portal_lazy_register(
	'portal/booking-form.php',
	array(
		'shortcodes'  => array(
			'mankai_crm_booking_form' => 'mankai_fb_render_booking_form_shortcode',
			'mankai_crm_intake_form'  => 'mankai_fb_render_booking_form_shortcode',
			'mankai_crm_contact_form' => 'mankai_fb_render_contact_form_shortcode',
		),
		'ajax'        => $mankai_bf_ajax,
		'ajax_nopriv' => $mankai_bf_ajax,
	)
);

// A booking made with a client's email waits for that client (booking-claim.php): the sign-in code that confirms it,
// mail that waits for the client (a receipt, a gift card's balance), and the address a staff page or a contract shows for the placeholder (the one the guest typed).
mankai_portal_lazy_register(
	'portal/booking-claim.php',
	array(
		'hooks'   => array(
			array(
				'hook'          => 'mankai_portal_login_code_verified',
				'callback'      => 'mankai_bf_claim_on_code_verified',
				'accepted_args' => 2,
			),
			array(
				'hook'     => 'mankai_portal_automation_cron',
				'callback' => 'mankai_bf_claim_expire_old',
				'priority' => 40,
			),
			array(
				'hook'          => 'mankai_portal_mail_held_for_placeholder',
				'callback'      => 'mankai_bf_claim_hold_mail',
				'accepted_args' => 3,
			),
		),
		'filters' => array(
			array(
				'hook'          => 'mankai_workspace_sessions_chat_identity_email',
				'callback'      => 'mankai_bf_claim_identity_email',
				'accepted_args' => 2,
			),
			array(
				'hook'          => 'mankai_portal_doc_client_email',
				'callback'      => 'mankai_bf_claim_identity_email',
				'accepted_args' => 2,
			),
		),
	)
);
