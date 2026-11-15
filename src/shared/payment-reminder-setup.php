<?php
/**
 * Automatic payment reminders: how a site starts, and the Overview's offer to turn them on.
 *
 * A new site starts with reminders on (the `invoicing.reminders` default).
 * A site that already had sessions or invoices when this arrived starts with
 * them off: it has sent no payment reminders since the old runner went on
 * 2026-09-24, and switching on unasked could email clients about old
 * balances. While reminders are off, on any site, the Overview's Quick actions
 * end with a row offering to turn them on.
 *
 * mankai_portal_pay_reminders_maybe_setup() decides once, on the first web
 * request after the update (init), before anything can send, and records the
 * answer in option `mankai_portal_pay_reminders_install` ('new' or 'existing').
 * The runner decides first if it gets there before any web request, and
 * refuses to send until it is decided.
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', 'mankai_portal_pay_reminders_setup_on_init', 20 );

/**
 * Decide on the first web request. WP-CLI commands pass through without
 * writing settings; one that needs the answer (the runner) decides itself.
 *
 * @return void
 */
function mankai_portal_pay_reminders_setup_on_init() {
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		return;
	}
	mankai_portal_pay_reminders_maybe_setup();
}
add_action( 'mankai_dashboard_overview_quick_actions_footer', 'mankai_portal_pay_reminders_render_quick_action' );
add_action( 'admin_post_mankai_portal_pay_reminders_notice', 'mankai_portal_pay_reminders_handle_notice' );

/**
 * How this site started with payment reminders: 'new', 'existing', or '' before it's decided.
 *
 * @return string
 */
function mankai_portal_pay_reminders_install_state() {
	return (string) get_option( 'mankai_portal_pay_reminders_install', '' );
}

/**
 * The studio's own last answer, 'on' or 'off' ('' when it never gave one).
 *
 * Kept apart from `invoicing.reminders.enabled` on purpose: a settings rebuild
 * or migration that puts the defaults back (reminders on) can't answer for the
 * studio. mankai_portal_pay_reminders_settings() reads reminders as off when the
 * answer is 'off', and on a site that already had records until it is 'on'.
 *
 * @return string
 */
function mankai_portal_pay_reminders_choice() {
	$choice = (string) get_option( 'mankai_portal_pay_reminders_choice', '' );
	return in_array( $choice, array( 'on', 'off' ), true ) ? $choice : '';
}

/**
 * Record the studio's answer: the Payment reminders switch saved in Settings,
 * or "Turn on" in the Overview's Quick actions.
 *
 * @param bool $on On.
 * @return void
 */
function mankai_portal_pay_reminders_record_choice( $on ) {
	update_option( 'mankai_portal_pay_reminders_choice', $on ? 'on' : 'off', true );
}

/**
 * Decide once whether this site starts with reminders on or off.
 *
 * A site with no sessions or invoices is new: the default (on) stands. One
 * with records is existing: reminders are saved off, so the Overview offers
 * to turn them on. While the settings option doesn't exist yet (the first
 * admin load writes it), a site with records waits for a later request.
 *
 * @return void
 */
function mankai_portal_pay_reminders_maybe_setup() {
	if ( '' !== mankai_portal_pay_reminders_install_state() ) {
		return;
	}
	if ( ! mankai_portal_pay_reminders_site_has_records() ) {
		update_option( 'mankai_portal_pay_reminders_install', 'new', true );
		return;
	}
	$key    = defined( 'MANKAI_PORTAL_OPT_PORTAL_FOUNDATION' ) ? MANKAI_PORTAL_OPT_PORTAL_FOUNDATION : 'mankai_portal_portal_foundation_settings';
	$stored = get_option( $key, false );
	if ( ! is_array( $stored ) ) {
		return;
	}
	mankai_portal_pay_reminders_save_enabled( false );
	update_option( 'mankai_portal_pay_reminders_install', 'existing', true );
}

/**
 * Whether the site has any session or invoice (any status but trash and auto-draft).
 *
 * @return bool
 */
function mankai_portal_pay_reminders_site_has_records() {
	foreach ( mankai_portal_pay_reminders_post_types() as $post_type ) {
		$ids = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		if ( ! empty( $ids ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Save reminders on or off in `invoicing.reminders`, leaving every other stored
 * setting exactly as it is. Only that one key is written: this can run on a
 * cron or front-end request, where the whole-option sanitizer's optional
 * helpers may not be loaded, and every read sanitizes anyway.
 *
 * @param bool $on On.
 * @return void
 */
function mankai_portal_pay_reminders_save_enabled( $on ) {
	$key      = defined( 'MANKAI_PORTAL_OPT_PORTAL_FOUNDATION' ) ? MANKAI_PORTAL_OPT_PORTAL_FOUNDATION : 'mankai_portal_portal_foundation_settings';
	$settings = get_option( $key, array() );
	$settings = is_array( $settings ) ? $settings : array();

	$settings['invoicing']                         = is_array( $settings['invoicing'] ?? null ) ? $settings['invoicing'] : array();
	$settings['invoicing']['reminders']            = is_array( $settings['invoicing']['reminders'] ?? null ) ? $settings['invoicing']['reminders'] : array();
	$settings['invoicing']['reminders']['enabled'] = $on ? 1 : 0;
	update_option( $key, $settings, false );
	if ( function_exists( 'mankai_portal_invalidate_foundation_option_cache' ) ) {
		mankai_portal_invalidate_foundation_option_cache();
	}
	if ( function_exists( 'mankai_portal_get_portal_foundation_settings' ) ) {
		mankai_portal_get_portal_foundation_settings( true );
	}
}

/**
 * Whether the Overview's Quick actions offer to turn reminders on: they're off
 * (a site that had records when this arrived, or a studio that switched them
 * off), and this user can change settings.
 *
 * @return bool
 */
function mankai_portal_pay_reminders_offer_due() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}
	$cfg = mankai_portal_pay_reminders_settings();
	return empty( $cfg['enabled'] );
}

/**
 * The last row of the Overview's Quick actions while reminders are off (the
 * mankai_dashboard_overview_quick_actions_footer action): what they do, and Turn on,
 * which posts to mankai_portal_pay_reminders_handle_notice().
 *
 * @return void
 */
function mankai_portal_pay_reminders_render_quick_action() {
	$offer = mankai_portal_pay_reminders_quick_action_parts();
	if ( null === $offer || ! function_exists( 'mankai_dashboard_overview_render_remind_row' ) ) {
		return;
	}
	mankai_dashboard_overview_render_remind_row(
		array(
			'id'    => 'cp-ov-pay-reminders',
			'icon'  => 'bell',
			'title' => $offer['title'],
			'desc'  => $offer['desc'],
		),
		static function () use ( $offer ) {
			echo '<form class="cp-ov-remind__form" method="post" action="' . esc_url( $offer['action_url'] ) . '">';
			echo '<input type="hidden" name="action" value="' . esc_attr( $offer['action'] ) . '" />';
			// The nonce without wp_nonce_field()'s id, which another form on the page may print too.
			echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( $offer['nonce'] ) . '" />';
			wp_referer_field();
			echo '<button type="submit" class="crm-btn crm-btn--success crm-btn--sm" name="cp_choice" value="on" aria-label="' . esc_attr( $offer['aria'] ) . '">' . esc_html( $offer['button'] ) . '</button>';
			echo '</form>';
		}
	);
}

/**
 * The offer as data while it is due (null otherwise): its words, and the form it posts (admin-post's address, the
 * action, its nonce). "Turn on" posts to mankai_portal_pay_reminders_handle_notice(), which checks the nonce and
 * the permission.
 *
 * @return array{title:string,desc:string,action_url:string,action:string,nonce:string,button:string,aria:string}|null
 */
function mankai_portal_pay_reminders_quick_action_parts() {
	if ( ! mankai_portal_pay_reminders_offer_due() ) {
		return null;
	}
	return array(
		'title'      => __( 'Automatic payment reminders are off', 'mankai-crm' ),
		'desc'       => __( 'Clients get a nudge before and after a payment is due.', 'mankai-crm' ),
		'action_url' => admin_url( 'admin-post.php' ),
		'action'     => 'mankai_portal_pay_reminders_notice',
		'nonce'      => wp_create_nonce( 'mankai_portal_pay_reminders_notice' ),
		'button'     => __( 'Turn on', 'mankai-crm' ),
		'aria'       => __( 'Turn on automatic payment reminders', 'mankai-crm' ),
	);
}

/**
 * "Turn on" in the Overview's Quick actions. Staff with settings access only.
 *
 * @return void
 */
function mankai_portal_pay_reminders_handle_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unauthorized', 'mankai-crm' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'mankai_portal_pay_reminders_notice' );

	mankai_portal_pay_reminders_apply_notice_choice( isset( $_POST['cp_choice'] ) ? sanitize_key( wp_unslash( $_POST['cp_choice'] ) ) : '' );

	$back = wp_get_referer();
	wp_safe_redirect( $back ? $back : ( function_exists( 'mankai_admin_portal_url' ) ? mankai_admin_portal_url() : admin_url() ) );
	exit;
}

/**
 * Act on the posted answer: "on" turns reminders on and records the studio's
 * choice; anything else changes nothing.
 *
 * @param string $choice The posted cp_choice ("on").
 * @return void
 */
function mankai_portal_pay_reminders_apply_notice_choice( $choice ) {
	if ( 'on' === $choice ) {
		mankai_portal_pay_reminders_save_enabled( true );
		mankai_portal_pay_reminders_record_choice( true );
	}
}
