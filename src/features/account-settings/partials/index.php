<?php
/**
 * Staff account profile editor — used inside the global account slide-over (loaded by
 * mankai_portal_account_settings_partial() in ../renderer.php). It works out what the person's account shows, then hands
 * it to the phone app's page (src/mobile/partials/account-settings/phone.php) or the desktop CRM's panel (desktop.php).
 *
 * @package Mankai_CRM
 *
 * @var WP_User $mankai_user
 * @var string  $mankai_avatar_url
 * @var string  $mankai_return_url
 * @var string  $mankai_nonce_account
 * @var string  $mankai_nonce_avatar
 * @var bool    $mankai_saved_account
 * @var bool    $mankai_saved_avatar
 * @var bool    $mankai_removed_avatar
 * @var bool    $mankai_avatar_error
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mankai_portal_acct_user          = isset( $mankai_user ) && $mankai_user instanceof WP_User ? $mankai_user : wp_get_current_user();
$mankai_portal_acct_avatar_url    = isset( $mankai_avatar_url ) ? (string) $mankai_avatar_url : '';
$mankai_portal_acct_return_url    = isset( $mankai_return_url ) ? (string) $mankai_return_url : '';
$mankai_portal_acct_nonce_account = isset( $mankai_nonce_account ) ? (string) $mankai_nonce_account : '';
$mankai_portal_acct_nonce_avatar  = isset( $mankai_nonce_avatar ) ? (string) $mankai_nonce_avatar : '';

$mankai_portal_acct_first   = sanitize_text_field( (string) $mankai_portal_acct_user->first_name );
$mankai_portal_acct_last    = sanitize_text_field( (string) $mankai_portal_acct_user->last_name );
$mankai_portal_acct_display = sanitize_text_field( (string) ( $mankai_portal_acct_user->display_name ?? '' ) );
if ( '' === $mankai_portal_acct_first && '' !== $mankai_portal_acct_display ) {
	$mankai_portal_acct_parts = preg_split( '/\s+/', $mankai_portal_acct_display, 2 );
	$mankai_portal_acct_first = (string) ( $mankai_portal_acct_parts[0] ?? '' );
	if ( '' === $mankai_portal_acct_last ) {
		$mankai_portal_acct_last = (string) ( $mankai_portal_acct_parts[1] ?? '' );
	}
}
$mankai_portal_acct_hero = mankai_i18n_full_name( $mankai_portal_acct_first, $mankai_portal_acct_last );
if ( '' === $mankai_portal_acct_hero ) {
	$mankai_portal_acct_hero = '' !== $mankai_portal_acct_display ? $mankai_portal_acct_display : (string) $mankai_portal_acct_user->user_login;
}

$mankai_portal_acct_phone = sanitize_text_field( mankai_portal_user_phone( $mankai_portal_acct_user->ID ) );

// Only the plugin-managed avatar is removable; the legacy profile-picture meta
// is not touched by mankai_portal_handle_mobile_avatar_remove().
$mankai_portal_acct_custom_avatar = '' !== (string) get_user_meta( $mankai_portal_acct_user->ID, '_mankai_portal_avatar', true );

$mankai_portal_acct_since = '';
if ( ! empty( $mankai_portal_acct_user->user_registered ) ) {
	$mankai_portal_acct_registered = strtotime( (string) $mankai_portal_acct_user->user_registered );
	if ( $mankai_portal_acct_registered ) {
		$mankai_portal_acct_since = mankai_portal_client_date_wall( 'month_year', $mankai_portal_acct_registered );
	}
}

$mankai_portal_acct_args = array(
	'user'              => $mankai_portal_acct_user,
	'hero_name'         => $mankai_portal_acct_hero,
	'first_name'        => $mankai_portal_acct_first,
	'last_name'         => $mankai_portal_acct_last,
	'phone'             => $mankai_portal_acct_phone,
	'member_since'      => $mankai_portal_acct_since,
	'has_avatar'        => '' !== $mankai_portal_acct_avatar_url,
	'has_custom_avatar' => $mankai_portal_acct_custom_avatar,
	'admin_post'        => admin_url( 'admin-post.php' ),
	'wp_profile'        => get_edit_profile_url( $mankai_portal_acct_user->ID ),
	'form_id'           => 'cpm-acct-save-form',
	'return_url'        => $mankai_portal_acct_return_url,
	'nonce_account'     => $mankai_portal_acct_nonce_account,
	'nonce_avatar'      => $mankai_portal_acct_nonce_avatar,
	'saved_account'     => ! empty( $mankai_saved_account ),
	'saved_avatar'      => ! empty( $mankai_saved_avatar ),
	'removed_avatar'    => ! empty( $mankai_removed_avatar ),
	'avatar_error'      => ! empty( $mankai_avatar_error ),
);

// The phone app has its own page (kit fields, one group per section); the desktop CRM's panel has its own, which is the
// only one a free install has.
if ( mankai_portal_account_panel_is_phone() && function_exists( 'mankai_mobile_partial' ) ) {
	mankai_mobile_partial( 'account-settings/phone', $mankai_portal_acct_args );
} else {
	mankai_portal_account_settings_partial( 'desktop', $mankai_portal_acct_args );
}
