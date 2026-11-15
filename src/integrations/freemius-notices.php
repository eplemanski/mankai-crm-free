<?php
/**
 * Which Freemius notices may print where.
 *
 * The Freemius SDK is the plugin's licensing and updates authority, and out of the box it can print three kinds
 * of notice on every WordPress admin screen: the opt-in prompt (a "You are just one step away" bar until the
 * site opts in or skips, and a "We made a few tweaks" note), a free-trial promotion and an affiliate promotion.
 * WordPress.org's plugin guidelines (11) ask a plugin not to nag across the admin, so:
 *
 * - the opt-in prompts print only on the Plugins screen (where the plugin was just activated) and on the
 *   plugin's own License and Account screens, never on Posts, Pages, Settings or the Dashboard;
 * - the trial and affiliate promotions never print (this plugin offers neither);
 * - everything else Freemius says, such as the result of something the administrator just did on the Account
 *   screen, is left alone.
 *
 * The CRM's own screens already remove every foreign notice (src/shell/notices.php).
 *
 * @package Mankai_CRM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the current admin request is a screen where an opt-in prompt belongs: the Plugins list, or the
 * plugin's own License / Account screen.
 *
 * @return bool
 */
function mankai_portal_freemius_is_prompt_screen() {
	global $pagenow;
	if ( 'plugins.php' === (string) $pagenow ) {
		return true;
	}
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen this is; nothing is saved.
	return in_array( $page, array( 'mankai-license', 'cp-ledger-portal-account' ), true );
}

/**
 * Filters whether one Freemius admin notice prints.
 *
 * @param bool                $show Whether the SDK would print it.
 * @param array<string,mixed> $msg  The notice: id, type, message.
 * @return bool
 */
function mankai_portal_freemius_filter_admin_notice( $show, $msg ) {
	if ( true !== $show || ! is_array( $msg ) ) {
		return $show;
	}
	$id   = (string) ( $msg['id'] ?? '' );
	$type = (string) ( $msg['type'] ?? '' );

	if ( in_array( $id, array( 'trial_promotion', 'affiliate_program' ), true ) ) {
		return false;
	}
	if ( 'connect_account' === $id || 'update-nag' === $type ) {
		return mankai_portal_freemius_is_prompt_screen();
	}
	return $show;
}
